<?php
/**
 * Database migrator
 *
 * Handles database schema migrations and updates.
 *
 * @package PressPrimer_Quiz
 * @subpackage Database
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Migrator class
 *
 * Manages database schema creation and updates using WordPress dbDelta.
 * Checks version and only runs migrations when needed.
 *
 * @since 1.0.0
 */
class PressPrimer_Quiz_Migrator {

	/**
	 * Option name for storing database version
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'pressprimer_quiz_db_version';

	/**
	 * Maybe run migrations
	 *
	 * Checks if database needs to be updated and runs migrations if necessary.
	 * Safe to call multiple times - only runs when version changes.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_migrate() {
		$current_version = get_option( self::DB_VERSION_OPTION, '0' );
		$target_version  = PRESSPRIMER_QUIZ_DB_VERSION;

		// Check if migration is needed
		if ( version_compare( $current_version, $target_version, '<' ) ) {
			self::run_migrations( $current_version, $target_version );
		}
	}

	/**
	 * Run migrations
	 *
	 * Executes database migrations from current version to target version.
	 *
	 * @since 1.0.0
	 *
	 * @param string $from_version Current database version.
	 * @param string $to_version   Target database version.
	 */
	private static function run_migrations( $from_version, $to_version ) {
		// Create or update all tables (idempotent). dbDelta adds any new tables;
		// the verified per-step data migrations below handle column adds, which
		// dbDelta cannot be relied upon to perform.
		self::update_schema();

		// Apply data-migration steps, verifying each and advancing the stored
		// version one step at a time. A step that fails verification leaves the
		// version at the last verified step so the chain retries from there on the
		// next load, instead of stranding the site on an advanced version with a
		// half-applied schema (FR-004).
		$result = self::run_data_migrations( $from_version, $to_version );

		if ( ! $result['ok'] ) {
			// Verification failed mid-chain: do not finalize and do not re-arm
			// self-healing. The next load retries the failed step.
			return;
		}

		// A target bump may add only tables (no data step). Advance to the exact
		// target version only after confirming the full schema is healthy.
		if ( version_compare( $result['version'], $to_version, '<' ) ) {
			$report = PressPrimer_Quiz_Schema_Verifier::check();

			if ( ! $report['healthy'] ) {
				PressPrimer_Quiz_Schema_Verifier::record_migration_problem(
					$to_version,
					self::missing_from_report( $report )
				);
				return;
			}

			update_option( self::DB_VERSION_OPTION, $to_version );
		}

		// Whole chain complete: re-verify immediately on the next admin load and
		// record the migration in the history log.
		PressPrimer_Quiz_Schema_Verifier::clear_self_heal_throttle();
		self::log_migration( $from_version, $to_version );
	}

	/**
	 * Update database schema
	 *
	 * Runs dbDelta to create or update all database tables.
	 * Loads wp-admin/includes/upgrade.php and immediately calls dbDelta().
	 *
	 * @since 1.0.0
	 */
	private static function update_schema() {
		// Get schema SQL
		$sql = PressPrimer_Quiz_Schema::get_schema();

		// Load WordPress upgrade functions and immediately use dbDelta
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Verify critical tables exist
		self::verify_tables();
	}

	/**
	 * Run data migrations
	 *
	 * Runs version-specific data migrations for upgrades.
	 * This is where we handle data transformations between versions.
	 *
	 * @since 1.0.0
	 *
	 * @param string $from_version Version migrating from.
	 * @param string $to_version   Version migrating to.
	 */
	private static function run_data_migrations( $from_version, $to_version ) {
		$current = $from_version;

		foreach ( self::get_migration_steps() as $step ) {
			// Skip steps already applied.
			if ( version_compare( $current, $step['version'], '>=' ) ) {
				continue;
			}

			// Run the (idempotent) step.
			call_user_func( $step['callback'] );

			// Verify the tables/columns this step adds BEFORE advancing the version.
			$missing = PressPrimer_Quiz_Schema_Verifier::verify_targets( $step['targets'] );

			if ( ! empty( $missing ) ) {
				// Do not advance. Log the cause and bail; the chain retries from
				// $current (this same step) on the next load.
				PressPrimer_Quiz_Schema_Verifier::record_migration_problem( $step['version'], $missing );

				return array(
					'ok'      => false,
					'version' => $current,
				);
			}

			// Step verified: advance the stored DB version to this step.
			$current = $step['version'];
			update_option( self::DB_VERSION_OPTION, $current );
		}

		return array(
			'ok'      => true,
			'version' => $current,
		);
	}

	/**
	 * Get the ordered data-migration chain.
	 *
	 * Each step pairs a target version with its (idempotent) migration callback
	 * and the tables/columns it must produce. run_data_migrations() runs and
	 * verifies them in order, advancing the stored DB version one verified step
	 * at a time. A new schema version appends a step here.
	 *
	 * @since 3.0.0
	 *
	 * @return array[] Ordered steps, each [ 'version', 'callback', 'targets' ].
	 */
	private static function get_migration_steps() {
		global $wpdb;

		$quizzes       = $wpdb->prefix . 'ppq_quizzes';
		$attempts      = $wpdb->prefix . 'ppq_attempts';
		$attempt_items = $wpdb->prefix . 'ppq_attempt_items';
		$templates     = $wpdb->prefix . 'ppq_quiz_templates';
		$assignments   = $wpdb->prefix . 'ppq_assignments';
		$quiz_items    = $wpdb->prefix . 'ppq_quiz_items';
		$questions     = $wpdb->prefix . 'ppq_questions';

		return array(
			array(
				'version'  => '2.0.1',
				'callback' => array( __CLASS__, 'migrate_to_2_0_1' ),
				'targets'  => array( $quizzes => array( 'access_mode', 'login_message' ) ),
			),
			array(
				'version'  => '2.2.0',
				'callback' => array( __CLASS__, 'migrate_to_2_2_0' ),
				'targets'  => array( $quizzes => array( 'pool_enabled', 'max_questions' ) ),
			),
			array(
				'version'  => '2.2.1',
				'callback' => array( __CLASS__, 'migrate_to_2_2_1' ),
				'targets'  => array( $attempt_items => array( 'answer_checked_at' ) ),
			),
			array(
				'version'  => '2.2.2',
				'callback' => array( __CLASS__, 'migrate_to_2_2_2' ),
				'targets'  => array( $quizzes => array( 'show_points' ) ),
			),
			array(
				'version'  => '2.2.3',
				'callback' => array( __CLASS__, 'migrate_to_2_2_3' ),
				'targets'  => array( $quizzes => array( 'enable_sr', 'is_review_quiz' ) ),
			),
			array(
				'version'  => '2.2.4',
				'callback' => array( __CLASS__, 'migrate_to_2_2_4' ),
				'targets'  => array( $attempts => array( 'curved_score' ) ),
			),
			array(
				'version'  => '2.3.0',
				'callback' => array( __CLASS__, 'migrate_to_2_3_0' ),
				'targets'  => array( $quizzes => array( 'ma_scoring_mode', 'display_settings_json', 'max_answers_per_question' ) ),
			),
			array(
				'version'  => '3.0.0',
				'callback' => array( __CLASS__, 'migrate_to_3_0_0' ),
				// Empty column list for the templates table = "verify the table
				// exists" (see verify_targets()); the attempts columns are verified by name.
				'targets'  => array(
					$templates => array(),
					$attempts  => array( 'ma_scoring_mode', 'guest_consent', 'guest_consent_at' ),
				),
			),
			array(
				'version'  => '3.0.1',
				'callback' => array( __CLASS__, 'migrate_to_3_0_1' ),
				// Enum widening on an existing column. verify_targets() only checks
				// table/column existence, so target the table; the callback is
				// idempotent and self-checks the enum definition.
				'targets'  => array(
					$assignments => array(),
				),
			),
			array(
				'version'  => '3.1.0',
				'callback' => array( __CLASS__, 'migrate_to_3_1_0' ),
				'targets'  => array(
					$quizzes  => array( 'is_practice', 'exposure_control' ),
					$attempts => array( 'is_practice' ),
				),
			),
			array(
				'version'  => '3.1.0.1',
				'callback' => array( __CLASS__, 'migrate_to_3_1_0_1' ),
				// Value-only migration (confidence scale mapping) — no schema
				// targets, so this step advances immediately after running. It is
				// deliberately its OWN step, ordered after the 3.1.0 column step:
				// the mapping is not naturally idempotent (a re-run would promote
				// post-3.1 "1" = low to "3" = high), so it must never share a step
				// with retry-prone ALTERs. The callback also self-guards with a
				// one-time marker option, honoring this chain's idempotent-callback
				// contract.
				'targets'  => array(
					$attempt_items => array(),
				),
			),
			array(
				'version'  => '3.1.0.2',
				'callback' => array( __CLASS__, 'migrate_to_3_1_0_2' ),
				// Adds the use_measured_difficulty quiz column (amendment: the
				// School 3.1 measured-difficulty generation toggle rides a free
				// quiz column like enable_sr, so templates and duplication carry
				// it). Guarded ALTER; idempotent.
				'targets'  => array(
					$quizzes => array( 'use_measured_difficulty' ),
				),
			),
			array(
				'version'  => '3.1.2',
				'callback' => array( __CLASS__, 'migrate_to_3_1_2' ),
				// Data-only cleanup (no schema targets): purges quiz item and
				// bank membership rows that reference soft-deleted or missing
				// questions — references that question deletion left behind
				// before the 3.1.2 delete cascade. Idempotent (the DELETEs
				// match nothing on a re-run).
				'targets'  => array(
					$quiz_items => array(),
				),
			),
			// 3.2.0 chain: data-only steps, appended in this order as they land.
			// PRESSPRIMER_QUIZ_DB_VERSION moves to each step's version when it is
			// added (the constant tracks the LAST chain step).
			array(
				'version'  => '3.2.0.1',
				'callback' => array( __CLASS__, 'migrate_to_3_2_0_1' ),
				// Data-only (no schema targets): publishes the draft questions
				// that existed before 3.2, when rules still drew drafts. Runs
				// once per site (a marker option guards it), so drafts made in
				// 3.2 are never published by a re-run.
				'targets'  => array(
					$questions => array(),
				),
			),
			array(
				'version'  => '3.2.0.2',
				'callback' => array( __CLASS__, 'migrate_to_3_2_0_2' ),
				// Options only (no schema targets); deleting is idempotent.
				'targets'  => array(),
			),
			array(
				'version'  => '3.2.0.3',
				'callback' => array( __CLASS__, 'migrate_to_3_2_0_3' ),
				// Data-only (no schema targets): moves times the database
				// clock wrote to site time. Runs once per site (a marker
				// option and a lock guard it), so it never moves a time twice.
				'targets'  => array(),
			),
		);
	}

	/**
	 * Convert a verifier check() report into a [ table => missing columns ] map.
	 *
	 * @since 3.0.0
	 *
	 * @param array $report A PressPrimer_Quiz_Schema_Verifier::check() report.
	 * @return array Map of table => [ missing columns ] ('*' = missing table).
	 */
	private static function missing_from_report( $report ) {
		$missing = array();

		if ( empty( $report['tables'] ) || ! is_array( $report['tables'] ) ) {
			return $missing;
		}

		foreach ( $report['tables'] as $table => $entry ) {
			$status = isset( $entry['status'] ) ? $entry['status'] : '';

			if ( 'missing_table' === $status ) {
				$missing[ $table ] = array( '*' );
			} elseif ( 'missing_columns' === $status ) {
				$missing[ $table ] = isset( $entry['missing_columns'] ) ? $entry['missing_columns'] : array();
			}
		}

		return $missing;
	}

	/**
	 * Migration to version 2.0.1
	 *
	 * Adds access_mode and login_message columns to quizzes table.
	 *
	 * @since 2.0.1
	 */
	private static function migrate_to_2_0_1() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_quizzes';

		// Check if access_mode column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'access_mode'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add access_mode column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN access_mode VARCHAR(20) NOT NULL DEFAULT %s',
					$table_name,
					'default'
				)
			);
		}

		// Check if login_message column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'login_message'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add login_message column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN login_message TEXT DEFAULT NULL',
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 2.2.0
	 *
	 * Adds pool_enabled and max_questions columns to quizzes table.
	 *
	 * @since 2.2.0
	 */
	private static function migrate_to_2_2_0() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_quizzes';

		// Check if pool_enabled column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'pool_enabled'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add pool_enabled column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN pool_enabled TINYINT(1) NOT NULL DEFAULT 0',
					$table_name
				)
			);
		}

		// Check if max_questions column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'max_questions'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add max_questions column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN max_questions INT UNSIGNED DEFAULT NULL',
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 2.2.1
	 *
	 * Adds answer_checked_at column to attempt items table for tutorial mode
	 * answer locking. This column tracks when an answer was validated via
	 * "Check Answer" so it cannot be changed on page reload.
	 *
	 * @since 2.2.1
	 *
	 * @return void
	 */
	private static function migrate_to_2_2_1() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_attempt_items';

		// Check if answer_checked_at column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'answer_checked_at'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add answer_checked_at column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN answer_checked_at DATETIME DEFAULT NULL',
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 2.2.2
	 *
	 * Adds show_points column to quizzes table. When enabled, point values
	 * are displayed per question during the quiz and on the results page.
	 *
	 * @since 2.2.2
	 *
	 * @return void
	 */
	private static function migrate_to_2_2_2() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_quizzes';

		// Check if show_points column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'show_points'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add show_points column after enable_confidence
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN show_points TINYINT(1) NOT NULL DEFAULT 0 AFTER enable_confidence',
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 2.2.3
	 *
	 * Adds enable_sr and is_review_quiz columns to quizzes table.
	 * enable_sr controls whether spaced repetition tracks questions from
	 * this quiz. is_review_quiz marks quizzes generated by the SR service.
	 *
	 * @since 2.2.3
	 *
	 * @return void
	 */
	private static function migrate_to_2_2_3() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_quizzes';

		// Check if enable_sr column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'enable_sr'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add enable_sr column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN enable_sr TINYINT(1) NOT NULL DEFAULT 0',
					$table_name
				)
			);
		}

		// Check if is_review_quiz column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'is_review_quiz'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add is_review_quiz column
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN is_review_quiz TINYINT(1) NOT NULL DEFAULT 0',
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 2.2.4
	 *
	 * Adds curved_score column to attempts table. This column is used by the
	 * School addon's curve grading feature, but must exist in the free plugin's
	 * schema because the Attempt model includes it in get_fillable_fields().
	 *
	 * @since 2.2.4
	 *
	 * @return void
	 */
	private static function migrate_to_2_2_4() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_attempts';

		// Check if curved_score column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'curved_score'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add curved_score column after passed
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN curved_score DECIMAL(5,2) DEFAULT NULL AFTER passed',
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 2.3.0
	 *
	 * Adds the v2.3 quiz columns: ma_scoring_mode (per-quiz override of the
	 * multiple-answer scoring mode), display_settings_json (per-quiz defaults
	 * for the 15 Start/Results display toggles), and max_answers_per_question
	 * (cap on answer options shown per question per attempt). Each column
	 * check is independent so the migration is safe to re-run for
	 * partially-migrated installations.
	 *
	 * @since 2.3.0
	 *
	 * @return void
	 */
	private static function migrate_to_2_3_0() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_quizzes';

		// Check if ma_scoring_mode column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'ma_scoring_mode'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add ma_scoring_mode column after login_message
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN ma_scoring_mode VARCHAR(32) DEFAULT NULL AFTER login_message',
					$table_name
				)
			);
		}

		// Check if display_settings_json column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'display_settings_json'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add display_settings_json column after ma_scoring_mode
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN display_settings_json TEXT DEFAULT NULL AFTER ma_scoring_mode',
					$table_name
				)
			);
		}

		// Check if max_answers_per_question column exists
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'max_answers_per_question'
			)
		);

		if ( empty( $column_exists ) ) {
			// Add max_answers_per_question column after display_settings_json
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN max_answers_per_question SMALLINT UNSIGNED DEFAULT NULL AFTER display_settings_json',
					$table_name
				)
			);
		}

		// Pin every pre-2.3 quiz to right_minus_wrong. Under 2.2.x there was
		// only one MA scoring behavior, equivalent to right_minus_wrong, so a
		// NULL value here would otherwise resolve to the site default and
		// silently rescore historic quizzes when an admin changes the default.
		// The IS NULL guard makes this idempotent and a no-op for quizzes
		// authored under 2.3 where the editor leaves the column NULL on
		// purpose so they can inherit future site-default changes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET ma_scoring_mode = %s WHERE ma_scoring_mode IS NULL',
				$table_name,
				'right_minus_wrong'
			)
		);
	}

	/**
	 * Migration to version 3.0.0
	 *
	 * Creates the quiz settings templates table (wp_ppq_quiz_templates) and adds
	 * three columns to the attempts table: ma_scoring_mode (Score Transparency,
	 * recording the scoring mode each attempt was graded under) and the
	 * guest_consent / guest_consent_at pair (Guest Consent Capture, recording a
	 * guest's marketing-consent state and timestamp). The full-schema dbDelta in
	 * update_schema() already creates the table during an upgrade; this step
	 * re-runs dbDelta on the single CREATE TABLE statement and adds each column
	 * with a guarded ALTER so it is self-contained and idempotent.
	 * verify-before-advance then confirms all of them before the DB version moves to 3.0.0.
	 *
	 * @since 3.0.0
	 */
	private static function migrate_to_3_0_0() {
		global $wpdb;

		if ( ! class_exists( 'PressPrimer_Quiz_Schema' ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = PressPrimer_Quiz_Schema::get_table_sql( $wpdb->prefix . 'ppq_quiz_templates' );

		if ( '' !== $sql ) {
			dbDelta( $sql );
		}

		// Add the attempts ma_scoring_mode column (idempotent).
		$attempts = $wpdb->prefix . 'ppq_attempts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$attempts,
				'ma_scoring_mode'
			)
		);

		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN ma_scoring_mode VARCHAR(32) DEFAULT NULL AFTER curved_score',
					$attempts
				)
			);
		}

		// Add the attempts guest_consent column (idempotent).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$attempts,
				'guest_consent'
			)
		);

		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN guest_consent TINYINT(1) DEFAULT NULL AFTER token_expires_at',
					$attempts
				)
			);
		}

		// Add the attempts guest_consent_at column (idempotent).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$attempts,
				'guest_consent_at'
			)
		);

		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN guest_consent_at DATETIME DEFAULT NULL AFTER guest_consent',
					$attempts
				)
			);
		}
	}

	/**
	 * Migration to version 3.0.1
	 *
	 * Widens the assignments assignee_type enum to include 'ld_group', the
	 * assignee type the Educator addon writes for LearnDash-group assignments.
	 * The free plugin owns this table, so the enum lives here — the same pattern
	 * as enable_sr / is_review_quiz carrying addon-driven features. Idempotent:
	 * the column is only modified when the new value is missing.
	 *
	 * @since 3.0.1
	 *
	 * @return void
	 */
	private static function migrate_to_3_0_1() {
		global $wpdb;

		$table_name = $wpdb->prefix . 'ppq_assignments';

		// Read the current assignee_type definition (array form to avoid
		// referencing MySQL's PascalCase "Type" as an object property).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column = $wpdb->get_row(
			$wpdb->prepare(
				'SHOW COLUMNS FROM %i LIKE %s',
				$table_name,
				'assignee_type'
			),
			ARRAY_A
		);

		// Only widen the enum when the column exists and lacks 'ld_group'.
		if ( is_array( $column ) && isset( $column['Type'] ) && false === strpos( (string) $column['Type'], 'ld_group' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i MODIFY COLUMN assignee_type ENUM('group', 'user', 'ld_group') NOT NULL",
					$table_name
				)
			);
		}
	}

	/**
	 * Migration to version 3.1.0
	 *
	 * Adds the v3.1 columns: is_practice and exposure_control on quizzes
	 * (Practice Mode and Question Exposure Control settings), and is_practice
	 * on attempts with its index (the per-attempt flag grade-bearing surfaces
	 * filter on). Each column check is independent so the migration is safe
	 * to re-run for partially-migrated installations.
	 *
	 * @since 3.1.0
	 *
	 * @return void
	 */
	private static function migrate_to_3_1_0() {
		global $wpdb;

		$quizzes  = $wpdb->prefix . 'ppq_quizzes';
		$attempts = $wpdb->prefix . 'ppq_attempts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $quizzes, 'is_practice' )
		);
		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN is_practice TINYINT(1) NOT NULL DEFAULT 0 AFTER is_review_quiz',
					$quizzes
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $quizzes, 'exposure_control' )
		);
		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN exposure_control TINYINT(1) NOT NULL DEFAULT 0 AFTER is_practice',
					$quizzes
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $attempts, 'is_practice' )
		);
		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN is_practice TINYINT(1) NOT NULL DEFAULT 0 AFTER ma_scoring_mode',
					$attempts
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$index_exists = $wpdb->get_results(
			$wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $attempts, 'is_practice' )
		);
		if ( empty( $index_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD KEY is_practice (is_practice)',
					$attempts
				)
			);
		}
	}

	/**
	 * Migration to version 3.1.0.1
	 *
	 * One-time confidence scale mapping (v3.1 feature 003 FR-002). The shipped
	 * binary checkbox stored 1 (checked) and 0 (the default unchecked state).
	 * The 3.1 scale is NULL = not captured, 1 = low, 2 = medium, 3 = high:
	 * legacy 1 becomes 3 (high); legacy 0 becomes NULL (the unchecked default
	 * expressed nothing, so it is "not captured" rather than "low").
	 *
	 * NOT naturally idempotent: once this has run, a stored "1" means low —
	 * a re-run would promote it to high. Two guards: the chain isolates this
	 * as its own step ordered after the 3.1.0 column step (no schema targets,
	 * so it advances immediately after running and a column-step retry can
	 * never reach it), and the marker option below makes the callback itself
	 * run-once, honoring the chain's idempotent-callback contract.
	 *
	 * @since 3.1.0
	 *
	 * @return void
	 */
	private static function migrate_to_3_1_0_1() {
		global $wpdb;

		if ( get_option( 'pressprimer_quiz_confidence_scale_migrated' ) ) {
			return;
		}

		$attempt_items = $wpdb->prefix . 'ppq_attempt_items';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET confidence = CASE confidence WHEN 1 THEN 3 WHEN 0 THEN NULL ELSE confidence END WHERE confidence IS NOT NULL',
				$attempt_items
			)
		);

		// Not autoloaded: only read during migration.
		add_option( 'pressprimer_quiz_confidence_scale_migrated', 1, '', false );
	}

	/**
	 * Migration step 3.1.0.2: the use_measured_difficulty quiz column.
	 *
	 * Backs the School 3.1 "Use measured difficulty for rule matching"
	 * per-quiz toggle. A free quiz column (like enable_sr) so the setting
	 * rides templates, duplication, and the standard editor save path.
	 * Guarded ALTER; safe to re-run.
	 *
	 * @since 3.1.0
	 */
	public static function migrate_to_3_1_0_2() {
		global $wpdb;

		$quizzes = $wpdb->prefix . 'ppq_quizzes';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$column_exists = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $quizzes, 'use_measured_difficulty' )
		);
		if ( empty( $column_exists ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN use_measured_difficulty TINYINT(1) NOT NULL DEFAULT 0 AFTER exposure_control',
					$quizzes
				)
			);
		}
	}

	/**
	 * Migration step 3.1.2: purge quiz/bank references to deleted questions.
	 *
	 * Before 3.1.2, soft-deleting a question left its quiz item and bank
	 * membership rows behind; fixed-mode quizzes then kept serving the
	 * deleted question (the Questions list hides it, so the reference was
	 * undiscoverable). 3.1.2's delete cascade prevents new strays; this step
	 * removes the historical ones — including rows whose question no longer
	 * exists at all — and refreshes bank counts. Data-only and idempotent:
	 * the DELETEs match nothing on a re-run.
	 *
	 * @since 3.1.2
	 */
	public static function migrate_to_3_1_2() {
		global $wpdb;

		$questions      = $wpdb->prefix . 'ppq_questions';
		$quiz_items     = $wpdb->prefix . 'ppq_quiz_items';
		$bank_questions = $wpdb->prefix . 'ppq_bank_questions';
		$banks          = $wpdb->prefix . 'ppq_banks';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables; one-time data cleanup.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE qi FROM %i qi
				LEFT JOIN %i q ON q.id = qi.question_id
				WHERE q.id IS NULL OR q.deleted_at IS NOT NULL',
				$quiz_items,
				$questions
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				'DELETE bq FROM %i bq
				LEFT JOIN %i q ON q.id = bq.question_id
				WHERE q.id IS NULL OR q.deleted_at IS NOT NULL',
				$bank_questions,
				$questions
			)
		);

		// Refresh bank counts with the same live-question semantics the Bank
		// model's own recount uses.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i b SET question_count = (
					SELECT COUNT(*)
					FROM %i bq
					INNER JOIN %i q ON q.id = bq.question_id
					WHERE bq.bank_id = b.id AND q.deleted_at IS NULL
				)',
				$banks,
				$bank_questions,
				$questions
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Migration step 3.2.0.1: publish existing draft questions.
	 *
	 * From 3.2, dynamic rules draw published questions only (feature 006).
	 * Before 3.2 they drew drafts too, and every existing draft came from
	 * Duplicate (nothing else made one, and nothing could change it), so
	 * publishing them keeps every quiz serving what it served before.
	 *
	 * The result is kept in a non-autoloaded option, which is also the
	 * run-once marker: the question IDs published, how many of them are in a
	 * bank (School grants practice per bank) and how many are items of a quiz
	 * with spaced repetition on. School's planner and review queues use
	 * published questions only, so those become eligible there.
	 *
	 * @since 3.2.0
	 */
	public static function migrate_to_3_2_0_1() {
		global $wpdb;

		if ( false !== get_option( 'pressprimer_quiz_drafts_published' ) ) {
			return;
		}

		$questions      = $wpdb->prefix . 'ppq_questions';
		$bank_questions = $wpdb->prefix . 'ppq_bank_questions';
		$quiz_items     = $wpdb->prefix . 'ppq_quiz_items';
		$quizzes        = $wpdb->prefix . 'ppq_quizzes';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables; one-time data step.
		$question_ids = array_map(
			'absint',
			$wpdb->get_col(
				$wpdb->prepare( 'SELECT id FROM %i WHERE status = %s ORDER BY id', $questions, 'draft' )
			)
		);

		$in_banks = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT( DISTINCT q.id ) FROM %i q
				INNER JOIN %i bq ON bq.question_id = q.id
				WHERE q.status = %s AND q.deleted_at IS NULL',
				$questions,
				$bank_questions,
				'draft'
			)
		);

		$in_sr_quizzes = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT( DISTINCT q.id ) FROM %i q
				INNER JOIN %i qi ON qi.question_id = q.id
				INNER JOIN %i qz ON qz.id = qi.quiz_id
				WHERE q.status = %s AND q.deleted_at IS NULL AND qz.enable_sr = 1',
				$questions,
				$quiz_items,
				$quizzes,
				'draft'
			)
		);

		// Keeping updated_at: publishing these is the upgrade's doing, not an edit.
		$published = $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET status = %s, updated_at = updated_at WHERE status = %s', $questions, 'published', 'draft' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( false === $published ) {
			// Leave no marker, so the next load tries again.
			return;
		}

		add_option(
			'pressprimer_quiz_drafts_published',
			array(
				'count'         => (int) $published,
				'question_ids'  => $question_ids,
				'in_banks'      => $in_banks,
				'in_sr_quizzes' => $in_sr_quizzes,
				'migrated_at'   => current_time( 'mysql' ),
			),
			'',
			false
		);
	}

	/**
	 * Migration step 3.2.0.2: delete the activation and deactivation times.
	 *
	 * Activation and deactivation wrote these with current_time( 'timestamp' )
	 * (a shifted, not real, epoch), overwrote them each time, and nothing read
	 * them. The writes are gone in 3.2.0; this removes the stored values.
	 *
	 * @since 3.2.0
	 */
	public static function migrate_to_3_2_0_2() {
		delete_option( 'pressprimer_quiz_activation_time' );
		delete_option( 'pressprimer_quiz_deactivation_time' );
	}

	/**
	 * Migration step 3.2.0.3: move times the database clock wrote to site time.
	 *
	 * Before 3.2.0, the created and updated times of questions, revisions,
	 * categories, banks, bank memberships, quizzes and templates came from the
	 * column defaults, which use the database server's clock. Since 3.2.0
	 * the code writes them in site time. Where the database runs at a fixed
	 * offset that differs from the site's (commonly UTC), this moves the
	 * existing times to site time; see PressPrimer_Quiz_Database_Clock. The
	 * result is kept in pressprimer_quiz_database_clock (not autoloaded).
	 *
	 * Educator's groups and assignments are Educator's to convert, so a site
	 * still on an older Educator never mixes the two clocks in one table.
	 *
	 * @since 3.2.0
	 */
	public static function migrate_to_3_2_0_3() {
		global $wpdb;

		PressPrimer_Quiz_Database_Clock::convert_columns(
			'pressprimer_quiz_database_clock',
			array(
				$wpdb->prefix . 'ppq_questions'          => array( 'created_at', 'updated_at' ),
				$wpdb->prefix . 'ppq_question_revisions' => array( 'created_at' ),
				$wpdb->prefix . 'ppq_categories'         => array( 'created_at' ),
				$wpdb->prefix . 'ppq_banks'              => array( 'created_at', 'updated_at' ),
				$wpdb->prefix . 'ppq_bank_questions'     => array( 'added_at' ),
				$wpdb->prefix . 'ppq_quizzes'            => array( 'created_at', 'updated_at' ),
				$wpdb->prefix . 'ppq_quiz_templates'     => array( 'created_at', 'updated_at' ),
			)
		);
	}

	/**
	 * Verify tables exist
	 *
	 * Checks that all critical database tables were created successfully.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if all tables exist, false otherwise.
	 */
	private static function verify_tables() {
		global $wpdb;

		$required_tables = [
			$wpdb->prefix . 'ppq_questions',
			$wpdb->prefix . 'ppq_question_revisions',
			$wpdb->prefix . 'ppq_categories',
			$wpdb->prefix . 'ppq_question_tax',
			$wpdb->prefix . 'ppq_banks',
			$wpdb->prefix . 'ppq_bank_questions',
			$wpdb->prefix . 'ppq_quizzes',
			$wpdb->prefix . 'ppq_quiz_items',
			$wpdb->prefix . 'ppq_quiz_rules',
			$wpdb->prefix . 'ppq_groups',
			$wpdb->prefix . 'ppq_group_members',
			$wpdb->prefix . 'ppq_assignments',
			$wpdb->prefix . 'ppq_attempts',
			$wpdb->prefix . 'ppq_attempt_items',
			$wpdb->prefix . 'ppq_events',
			$wpdb->prefix . 'ppq_quiz_templates',
		];

		$missing_tables = [];

		foreach ( $required_tables as $table ) {
			$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

			if ( $table !== $table_exists ) {
				$missing_tables[] = $table;
			}
		}

		if ( ! empty( $missing_tables ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Log migration
	 *
	 * Records migration in WordPress log and plugin options.
	 *
	 * @since 1.0.0
	 *
	 * @param string $from_version Version migrated from.
	 * @param string $to_version   Version migrated to.
	 */
	private static function log_migration( $from_version, $to_version ) {
		// Get migration history
		$history = get_option( 'pressprimer_quiz_migration_history', [] );

		// Add this migration
		$history[] = [
			'from'      => $from_version,
			'to'        => $to_version,
			'timestamp' => current_time( 'mysql' ),
		];

		// Keep last 10 migrations
		$history = array_slice( $history, -10 );

		// Save history
		update_option( 'pressprimer_quiz_migration_history', $history );
	}

	/**
	 * Get current database version
	 *
	 * Returns the currently installed database version.
	 *
	 * @since 1.0.0
	 *
	 * @return string Database version.
	 */
	public static function get_current_version() {
		return get_option( self::DB_VERSION_OPTION, '0' );
	}

	/**
	 * Get migration history
	 *
	 * Returns array of past migrations.
	 *
	 * @since 1.0.0
	 *
	 * @return array Migration history.
	 */
	public static function get_migration_history() {
		return get_option( 'pressprimer_quiz_migration_history', [] );
	}

	/**
	 * Force migration
	 *
	 * Forces a migration to run regardless of version.
	 * Useful for debugging or manual repairs.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if migration successful.
	 */
	public static function force_migration() {
		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$current_version = self::get_current_version();
		$target_version  = PRESSPRIMER_QUIZ_DB_VERSION;

		self::run_migrations( $current_version, $target_version );

		return true;
	}

	/**
	 * Get list of required tables
	 *
	 * Returns array of all table names required by the plugin.
	 *
	 * @since 1.0.0
	 *
	 * @return array List of table names with wpdb prefix.
	 */
	public static function get_required_tables() {
		global $wpdb;

		return [
			$wpdb->prefix . 'ppq_questions',
			$wpdb->prefix . 'ppq_question_revisions',
			$wpdb->prefix . 'ppq_categories',
			$wpdb->prefix . 'ppq_question_tax',
			$wpdb->prefix . 'ppq_banks',
			$wpdb->prefix . 'ppq_bank_questions',
			$wpdb->prefix . 'ppq_quizzes',
			$wpdb->prefix . 'ppq_quiz_items',
			$wpdb->prefix . 'ppq_quiz_rules',
			$wpdb->prefix . 'ppq_groups',
			$wpdb->prefix . 'ppq_group_members',
			$wpdb->prefix . 'ppq_assignments',
			$wpdb->prefix . 'ppq_attempts',
			$wpdb->prefix . 'ppq_attempt_items',
			$wpdb->prefix . 'ppq_events',
			$wpdb->prefix . 'ppq_quiz_templates',
		];
	}

	/**
	 * Get table status
	 *
	 * Returns status information for all plugin tables.
	 * Addons can register their own tables via the
	 * `pressprimer_quiz_status_tables` filter.
	 *
	 * @since 1.0.0
	 * @since 2.2.0 Added pressprimer_quiz_status_tables filter for addon tables.
	 *
	 * @return array Array of table status info with keys: name, exists, row_count.
	 */
	public static function get_table_status() {
		global $wpdb;

		$tables = self::get_required_tables();

		/**
		 * Filter the list of database tables shown on the Status page.
		 *
		 * Addons can append their own table names (with $wpdb->prefix)
		 * so they appear alongside the core tables.
		 *
		 * @since 2.2.0
		 *
		 * @param string[] $tables Array of full table names including prefix.
		 */
		$tables = apply_filters( 'pressprimer_quiz_status_tables', $tables );

		$results = [];

		foreach ( $tables as $table ) {
			// Check if table exists
			$table_exists = $wpdb->get_var(
				$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
			);

			$status = [
				'name'      => $table,
				'exists'    => ( $table === $table_exists ),
				'row_count' => 0,
			];

			// Get row count if table exists
			if ( $status['exists'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is from our controlled list
				$count               = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
				$status['row_count'] = (int) $count;
			}

			$results[] = $status;
		}

		return $results;
	}

	/**
	 * Check if any tables are missing
	 *
	 * Returns true if any required tables do not exist.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if tables are missing.
	 */
	public static function has_missing_tables() {
		$table_status = self::get_table_status();

		foreach ( $table_status as $table ) {
			if ( ! $table['exists'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Repair tables
	 *
	 * Recreates any missing database tables.
	 * Does not modify existing tables or data.
	 *
	 * @since 1.0.0
	 *
	 * @return array Array with 'success' boolean and 'repaired' array of table names.
	 */
	public static function repair_tables() {
		// Verify capability
		if ( ! current_user_can( 'manage_options' ) ) {
			return [
				'success'  => false,
				'repaired' => [],
				'error'    => __( 'Permission denied.', 'pressprimer-quiz' ),
			];
		}

		// Get current status to know what's missing
		$before_status = self::get_table_status();
		$was_missing   = [];

		foreach ( $before_status as $table ) {
			if ( ! $table['exists'] ) {
				$was_missing[] = $table['name'];
			}
		}

		// Run dbDelta to create missing tables
		if ( class_exists( 'PressPrimer_Quiz_Schema' ) ) {
			$sql = PressPrimer_Quiz_Schema::get_schema();

			// Load WordPress upgrade functions and immediately use dbDelta
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );
		}

		// Check which tables were actually repaired
		$after_status = self::get_table_status();
		$repaired     = [];

		foreach ( $after_status as $table ) {
			if ( $table['exists'] && in_array( $table['name'], $was_missing, true ) ) {
				$repaired[] = $table['name'];
			}
		}

		// Update database version if tables were repaired
		if ( ! empty( $repaired ) ) {
			update_option( self::DB_VERSION_OPTION, PRESSPRIMER_QUIZ_DB_VERSION );
		}

		return [
			'success'  => count( $repaired ) === count( $was_missing ),
			'repaired' => $repaired,
		];
	}
}
