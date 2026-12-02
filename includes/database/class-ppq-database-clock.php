<?php
/**
 * Database clock
 *
 * Question, quiz, bank and other times hold WordPress local time: since 3.2.0
 * the code writes them with current_time( 'mysql' ). Before 3.2.0 the column
 * defaults filled them in (DEFAULT / ON UPDATE CURRENT_TIMESTAMP), which use
 * the database server's clock. Where the database runs in another time zone
 * than the site (commonly UTC), those rows are off by the difference.
 *
 * This converts such rows once, from the database's clock to the site's, when
 * the database clock's offset can be known for every row: a fixed offset
 * (UTC, or +hh:mm). The site's own daylight saving is applied row by row.
 *
 * @package PressPrimer_Quiz
 * @since 3.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database clock class
 *
 * @since 3.2.0
 */
class PressPrimer_Quiz_Database_Clock {

	/**
	 * MySQL lock name: one conversion at a time across requests.
	 *
	 * @since 3.2.0
	 * @var string
	 */
	const LOCK = 'pressprimer_quiz_database_clock';

	/**
	 * Zone names a database reports for UTC.
	 *
	 * @since 3.2.0
	 * @var string[]
	 */
	const UTC_NAMES = [ 'utc', 'gmt', 'etc/utc', 'etc/gmt', 'universal', 'zulu', 'coordinated universal time' ];

	/**
	 * Read the database server's clock.
	 *
	 * @since 3.2.0
	 *
	 * @return array {
	 *     @type string $time_zone The zone the database reports (the system zone for SYSTEM).
	 *     @type int    $offset    Its offset from UTC now, in seconds.
	 *     @type bool   $fixed     Whether that offset holds at every date (UTC or +hh:mm).
	 * }
	 */
	public static function describe() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Server settings, read once per conversion.
		$row = $wpdb->get_row( 'SELECT @@session.time_zone AS session_zone, @@system_time_zone AS system_zone, TIMESTAMPDIFF( SECOND, UTC_TIMESTAMP(), NOW() ) AS db_offset', ARRAY_A );

		$session_zone = isset( $row['session_zone'] ) ? (string) $row['session_zone'] : '';
		$zone         = 'SYSTEM' === strtoupper( $session_zone ) && isset( $row['system_zone'] ) ? (string) $row['system_zone'] : $session_zone;

		return [
			'time_zone' => $zone,
			'offset'    => isset( $row['db_offset'] ) ? (int) $row['db_offset'] : 0,
			'fixed'     => 1 === preg_match( '/^[+-]\d{1,2}:\d{2}$/', $zone ) || in_array( strtolower( $zone ), self::UTC_NAMES, true ),
		];
	}

	/**
	 * Work out how far to move database-clock times to make them site times.
	 *
	 * Pure: the database clock has a fixed offset, the site's may change with
	 * daylight saving. Each period starts at a database-clock wall time and
	 * carries the seconds to add to times from there until the next period.
	 *
	 * @since 3.2.0
	 *
	 * @param DateTimeZone $site      The site's time zone.
	 * @param int          $db_offset The database clock's offset from UTC, in seconds.
	 * @param int          $from      First instant to cover (Unix time).
	 * @param int          $to        Last instant to cover (Unix time).
	 * @return array[] Periods of { from: 'Y-m-d H:i:s' (database clock), shift: seconds }, in order.
	 */
	public static function get_shift_periods( DateTimeZone $site, $db_offset, $from, $to ) {
		$db_offset   = (int) $db_offset;
		$transitions = $site->getTransitions( (int) $from, (int) $to );

		// A fixed-offset site zone (+hh:mm) reports no transitions.
		if ( empty( $transitions ) ) {
			$transitions = [
				[
					'ts'     => (int) $from,
					'offset' => $site->getOffset( new DateTime( '@' . (int) $from ) ),
				],
			];
		}

		$periods = [];
		foreach ( $transitions as $transition ) {
			$shift = (int) $transition['offset'] - $db_offset;

			// Keep one period per run of the same shift.
			if ( ! empty( $periods ) && end( $periods )['shift'] === $shift ) {
				continue;
			}

			$periods[] = [
				'from'  => gmdate( 'Y-m-d H:i:s', (int) $transition['ts'] + $db_offset ),
				'shift' => $shift,
			];
		}

		return $periods;
	}

	/**
	 * Convert columns from the database clock to site time, once.
	 *
	 * Takes a MySQL lock, so a second request waits and then finds the work
	 * done. Each table changes in one UPDATE, in a transaction with its
	 * progress, so a table is never converted twice. Assigning updated_at in
	 * that UPDATE keeps ON UPDATE CURRENT_TIMESTAMP from restamping it.
	 *
	 * The result is stored in $marker, which also marks the work done:
	 * converted, same_clock (the database already keeps site time, or near
	 * enough that it can't be told apart) or unknown_clock (a database zone
	 * with its own daylight saving, which can't be undone reliably; rows stay
	 * as they are).
	 *
	 * @since 3.2.0
	 *
	 * @param string  $marker   Option that records the result.
	 * @param array[] $columns  Full table name => column names.
	 * @param bool    $autoload Whether to autoload the marker (callers that read it on every request).
	 * @return array|null The result, or null when another request held the lock throughout.
	 */
	public static function convert_columns( $marker, array $columns, $autoload = false ) {
		global $wpdb;

		$done = self::read_option( $marker );
		if ( null !== $done ) {
			return $done;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::LOCK, 60 ) ) ) {
			return null;
		}

		try {
			// Another request may have finished while this one waited.
			$done = self::read_option( $marker );
			if ( null !== $done ) {
				return $done;
			}

			$clock  = self::describe();
			$site   = wp_timezone();
			$now    = time();
			$result = [
				'status'         => 'converted',
				'db_time_zone'   => $clock['time_zone'],
				'db_offset'      => $clock['offset'],
				'site_time_zone' => wp_timezone_string(),
				'tables'         => [],
				'at'             => current_time( 'mysql' ),
			];

			if ( ! $clock['fixed'] ) {
				$result['status'] = $site->getOffset( new DateTime( '@' . $now ) ) === $clock['offset'] ? 'same_clock' : 'unknown_clock';
				self::write_option( $marker, $result, $autoload );
				return $result;
			}

			// The site keeps the database's offset at every date since 2000 (both UTC, say).
			$probe = self::get_shift_periods( $site, $clock['offset'], 946684800, $now + DAY_IN_SECONDS );
			if ( 1 === count( $probe ) && 0 === $probe[0]['shift'] ) {
				$result['status'] = 'same_clock';
				self::write_option( $marker, $result, $autoload );
				return $result;
			}

			$progress_option = $marker . '_progress';
			$progress        = self::read_option( $progress_option );
			$progress        = is_array( $progress ) ? $progress : [];

			foreach ( $columns as $table => $table_columns ) {
				if ( isset( $progress[ $table ] ) ) {
					$result['tables'][ $table ] = $progress[ $table ];
					continue;
				}

				$progress[ $table ]         = self::convert_table( $table, (array) $table_columns, $site, $clock['offset'], $now, $progress_option, $progress );
				$result['tables'][ $table ] = $progress[ $table ];
			}

			self::write_option( $marker, $result, $autoload );
			delete_option( $progress_option );

			return $result;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::LOCK ) );
		}
	}

	/**
	 * Convert one table's columns, recording its progress in the same transaction.
	 *
	 * @since 3.2.0
	 *
	 * @param string       $table           Full table name.
	 * @param string[]     $table_columns   Columns to convert.
	 * @param DateTimeZone $site            The site's time zone.
	 * @param int          $db_offset       The database clock's offset, in seconds.
	 * @param int          $now             Current Unix time.
	 * @param string       $progress_option Option holding finished tables.
	 * @param array        $progress        Finished tables so far.
	 * @return int Rows changed (0 when nothing needed to move).
	 */
	private static function convert_table( $table, array $table_columns, DateTimeZone $site, $db_offset, $now, $progress_option, array $progress ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- One-time conversion; identifiers through %i, expressions built from placeholders.
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( ! $table_exists ) {
			return 0;
		}

		// The earliest stored time bounds the daylight-saving periods needed.
		$earliest = null;
		foreach ( $table_columns as $column ) {
			$min = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN( %i ) FROM %i WHERE %i >= %s', $column, $table, $column, '1971-01-01' ) );
			if ( $min && ( null === $earliest || $min < $earliest ) ) {
				$earliest = $min;
			}
		}

		if ( null === $earliest ) {
			return 0;
		}

		$from    = (int) strtotime( $earliest . ' UTC' ) - (int) $db_offset - DAY_IN_SECONDS;
		$periods = self::get_shift_periods( $site, $db_offset, $from, $now + DAY_IN_SECONDS );

		if ( 1 === count( $periods ) && 0 === $periods[0]['shift'] ) {
			return 0;
		}

		// One CASE per column: each period's shift applies from its start
		// until the next period's. Empty and zero dates stay as they are.
		$assignments = [];
		$values      = [];
		$count       = count( $periods );
		foreach ( $table_columns as $column ) {
			$sql  = '%i = CASE WHEN %i IS NULL OR %i < %s THEN %i';
			$args = [ $column, $column, $column, '1971-01-01', $column ];

			foreach ( $periods as $i => $period ) {
				if ( $i + 1 < $count ) {
					$sql   .= ' WHEN %i < %s THEN DATE_ADD( %i, INTERVAL %d SECOND )';
					$args[] = $column;
					$args[] = $periods[ $i + 1 ]['from'];
				} else {
					$sql .= ' ELSE DATE_ADD( %i, INTERVAL %d SECOND ) END';
				}
				$args[] = $column;
				$args[] = $period['shift'];
			}

			$assignments[] = $sql;
			$values        = array_merge( $values, $args );
		}

		$wpdb->query( 'START TRANSACTION' );

		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $assignments ), array_merge( [ $table ], $values ) ) );

		if ( false === $changed ) {
			$wpdb->query( 'ROLLBACK' );
			return 0;
		}

		$progress[ $table ] = (int) $changed;
		self::write_option( $progress_option, $progress, false );

		$wpdb->query( 'COMMIT' );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return (int) $changed;
	}

	/**
	 * Read an option straight from the table (no cache: another request may have just written it).
	 *
	 * @since 3.2.0
	 *
	 * @param string $name Option name.
	 * @return mixed|null The value, or null when there's none.
	 */
	private static function read_option( $name ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Must see other requests' writes.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );

		return null === $value ? null : maybe_unserialize( $value );
	}

	/**
	 * Store an option and drop its cached copy.
	 *
	 * @since 3.2.0
	 *
	 * @param string $name     Option name.
	 * @param mixed  $value    Value.
	 * @param bool   $autoload Whether to autoload it.
	 */
	private static function write_option( $name, $value, $autoload ) {
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $name, 'options' );

		if ( null === self::read_option( $name ) ) {
			add_option( $name, $value, '', $autoload );
		} else {
			update_option( $name, $value, $autoload );
		}
	}
}
