<?php
/**
 * Database Clock Tests
 *
 * Unit tests for PressPrimer_Quiz_Database_Clock::get_shift_periods(), which
 * works out how far times the database clock wrote must move to be site time,
 * period by period across the site's daylight-saving changes.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests for the database clock's shift periods.
 */
class Test_Database_Clock extends TestCase {

	/**
	 * Unix time of a UTC wall time.
	 *
	 * @param string $utc 'Y-m-d H:i:s' in UTC.
	 * @return int Unix time.
	 */
	private function ts( $utc ) {
		return ( new DateTime( $utc, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}

	/**
	 * A UTC database and a site with daylight saving: one period per change.
	 */
	public function test_utc_database_and_a_daylight_saving_site() {
		$periods = PressPrimer_Quiz_Database_Clock::get_shift_periods(
			new DateTimeZone( 'America/Toronto' ),
			0,
			$this->ts( '2026-01-01 00:00:00' ),
			$this->ts( '2026-12-31 00:00:00' )
		);

		$this->assertSame(
			array(
				array(
					'from'  => '2026-01-01 00:00:00',
					'shift' => -18000,
				),
				array(
					'from'  => '2026-03-08 07:00:00',
					'shift' => -14400,
				),
				array(
					'from'  => '2026-11-01 06:00:00',
					'shift' => -18000,
				),
			),
			$periods
		);
	}

	/**
	 * Period starts are database-clock wall times: a +02:00 database sees the
	 * same instants two hours later.
	 */
	public function test_period_starts_follow_the_database_clock() {
		$periods = PressPrimer_Quiz_Database_Clock::get_shift_periods(
			new DateTimeZone( 'America/Toronto' ),
			7200,
			$this->ts( '2026-03-01 00:00:00' ),
			$this->ts( '2026-04-01 00:00:00' )
		);

		$this->assertSame( '2026-03-08 09:00:00', $periods[1]['from'] );
		$this->assertSame( -18000 - 7200, $periods[0]['shift'] );
		$this->assertSame( -14400 - 7200, $periods[1]['shift'] );
	}

	/**
	 * A fixed-offset site zone (+hh:mm) has one period.
	 */
	public function test_fixed_offset_site() {
		$periods = PressPrimer_Quiz_Database_Clock::get_shift_periods(
			new DateTimeZone( '+05:30' ),
			0,
			$this->ts( '2020-01-01 00:00:00' ),
			$this->ts( '2026-12-31 00:00:00' )
		);

		$this->assertCount( 1, $periods );
		$this->assertSame( 19800, $periods[0]['shift'] );
	}

	/**
	 * Database and site both UTC: nothing moves.
	 */
	public function test_same_clock_has_no_shift() {
		$periods = PressPrimer_Quiz_Database_Clock::get_shift_periods(
			new DateTimeZone( 'UTC' ),
			0,
			$this->ts( '2015-01-01 00:00:00' ),
			$this->ts( '2026-12-31 00:00:00' )
		);

		$this->assertSame(
			array(
				array(
					'from'  => '2015-01-01 00:00:00',
					'shift' => 0,
				),
			),
			$periods
		);
	}

	/**
	 * Years of transitions keep one period per change of shift, in order.
	 */
	public function test_many_years_alternate_shifts() {
		$periods = PressPrimer_Quiz_Database_Clock::get_shift_periods(
			new DateTimeZone( 'Europe/Paris' ),
			0,
			$this->ts( '2015-01-01 00:00:00' ),
			$this->ts( '2026-12-31 00:00:00' )
		);

		$this->assertCount( 25, $periods );
		$count = count( $periods );
		for ( $i = 1; $i < $count; $i++ ) {
			$this->assertNotSame( $periods[ $i - 1 ]['shift'], $periods[ $i ]['shift'] );
			$this->assertLessThan( $periods[ $i ]['from'], $periods[ $i - 1 ]['from'] );
		}
	}
}
