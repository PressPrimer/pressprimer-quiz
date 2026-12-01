<?php
/**
 * Uninstall Tests
 *
 * Amendment A16: with "remove data on uninstall" on, free's removal keeps the
 * options, transients and meta of the Quiz add-ons still installed, and the
 * license they share. The queries run against a fake $wpdb that applies
 * their LIKE and NOT LIKE patterns to sample rows.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'PressPrimer_Quiz_Test_Uninstall_DB' ) ) {
	/**
	 * Fake $wpdb: prepared DELETE queries remove the matching rows from
	 * in-memory tables.
	 */
	class PressPrimer_Quiz_Test_Uninstall_DB {

		/**
		 * Table names.
		 *
		 * @var string
		 */
		public $options  = 'wp_options';
		public $postmeta = 'wp_postmeta'; // phpcs:ignore Squiz.Commenting.VariableComment.Missing
		public $usermeta = 'wp_usermeta'; // phpcs:ignore Squiz.Commenting.VariableComment.Missing
		public $sitemeta = 'wp_sitemeta'; // phpcs:ignore Squiz.Commenting.VariableComment.Missing

		/**
		 * Rows: table => names.
		 *
		 * @var array
		 */
		public $rows = array();

		/**
		 * As wpdb::esc_like().
		 *
		 * @param string $text Text.
		 * @return string
		 */
		public function esc_like( $text ) {
			return addcslashes( $text, '_%\\' );
		}

		/**
		 * Keep the query and its arguments for query().
		 *
		 * @param string $query   Query with %s placeholders.
		 * @param mixed  ...$args Arguments.
		 * @return string
		 */
		public function prepare( $query, ...$args ) {
			return wp_json_encode( array( $query, $args ) );
		}

		/**
		 * Run a prepared DELETE: a row goes when it matches a LIKE pattern
		 * and no NOT LIKE pattern.
		 *
		 * @param string $prepared From prepare().
		 * @return int Rows deleted.
		 */
		public function query( $prepared ) {
			list( $query, $args ) = json_decode( $prepared, true );

			preg_match( '/FROM (\w+)/', $query, $table );
			preg_match_all( '/(NOT )?LIKE %s/', $query, $likes, PREG_SET_ORDER );

			$match  = array();
			$except = array();
			foreach ( $likes as $i => $like ) {
				if ( empty( $like[1] ) ) {
					$match[] = $args[ $i ];
				} else {
					$except[] = $args[ $i ];
				}
			}

			$before                   = $this->rows[ $table[1] ];
			$this->rows[ $table[1] ] = array_values(
				array_filter(
					$before,
					function ( $name ) use ( $match, $except ) {
						return ! ( $this->any_like( $name, $match ) && ! $this->any_like( $name, $except ) );
					}
				)
			);

			return count( $before ) - count( $this->rows[ $table[1] ] );
		}

		/**
		 * Whether a name matches any LIKE pattern.
		 *
		 * @param string   $name     Name.
		 * @param string[] $patterns LIKE patterns.
		 * @return bool
		 */
		private function any_like( $name, $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( preg_match( $this->like_regex( $pattern ), $name ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * A LIKE pattern as a regular expression.
		 *
		 * @param string $pattern LIKE pattern.
		 * @return string
		 */
		private function like_regex( $pattern ) {
			$regex  = '';
			$length = strlen( $pattern );
			for ( $i = 0; $i < $length; $i++ ) {
				$char = $pattern[ $i ];
				if ( '\\' === $char && $i + 1 < $length ) {
					$regex .= preg_quote( $pattern[ ++$i ], '/' );
				} elseif ( '%' === $char ) {
					$regex .= '.*';
				} elseif ( '_' === $char ) {
					$regex .= '.';
				} else {
					$regex .= preg_quote( $char, '/' );
				}
			}

			return '/^' . $regex . '$/s';
		}
	}
}

/**
 * Uninstall test case.
 */
class Test_PressPrimer_Quiz_Uninstall extends TestCase {

	/**
	 * Sample rows: free's, each add-on's, the license, and others'.
	 *
	 * @return array
	 */
	private function rows() {
		return array(
			'wp_options'  => array(
				'blogname',
				'ppqs_sr_scheduler',
				'pressprimer_quiz_settings',
				'pressprimer_quiz_db_version',
				'pressprimer_quiz_license_key',
				'pressprimer_quiz_license_status',
				'pressprimer_quiz_educator_db_version',
				'pressprimer_quiz_school_db_version',
				'pressprimer_quiz_school_session_page_id',
				'pressprimer_quiz_enterprise_white_label_enabled',
				'_transient_pressprimer_quiz_dashboard_stats',
				'_transient_timeout_pressprimer_quiz_dashboard_stats',
				'_transient_pressprimer_quiz_educator_campaign_lock_3',
				'_transient_pressprimer_quiz_school_sr_review_page_url',
				'_transient_timeout_pressprimer_quiz_school_sr_review_page_url',
			),
			'wp_postmeta' => array(
				'_edit_lock',
				'pressprimer_quiz_school_example',
			),
			'wp_usermeta' => array(
				'first_name',
				'pressprimer_quiz_ai_usage',
				'pressprimer_quiz_educator_groups_per_page',
				'pressprimer_quiz_school_xapi_failure_notice_dismissed',
			),
		);
	}

	/**
	 * Load uninstall.php (it removes nothing on load: the stubbed site has
	 * no opt-in), with the given plugins installed.
	 *
	 * @param string[] $plugins Plugin files, relative to the plugins folder.
	 */
	private function load_uninstall( $plugins ) {
		if ( ! function_exists( 'is_multisite' ) ) {
			/**
			 * Stub: single site.
			 *
			 * @return bool
			 */
			function is_multisite() {
				return false;
			}
		}
		if ( ! function_exists( 'get_option' ) ) {
			/**
			 * Stub: no options.
			 *
			 * @param string $option        Option name.
			 * @param mixed  $default_value Default.
			 * @return mixed
			 */
			function get_option( $option, $default_value = false ) {
				return $default_value;
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			/**
			 * Stub: the installed plugins from $GLOBALS['pressprimer_quiz_test_plugins'].
			 *
			 * @return array
			 */
			function get_plugins() {
				return array_fill_keys( $GLOBALS['pressprimer_quiz_test_plugins'], array() );
			}
		}

		if ( ! function_exists( 'delete_post_meta_by_key' ) ) {
			/**
			 * Stub: record the post meta keys removed by name.
			 *
			 * @param string $post_meta_key Meta key.
			 * @return bool
			 */
			function delete_post_meta_by_key( $post_meta_key ) {
				$GLOBALS['pressprimer_quiz_test_deleted_post_meta'][] = $post_meta_key;
				return true;
			}
		}

		$GLOBALS['pressprimer_quiz_test_deleted_post_meta'] = array();
		$GLOBALS['pressprimer_quiz_test_plugins']           = $plugins;
		$GLOBALS['wpdb']                          = new PressPrimer_Quiz_Test_Uninstall_DB();
		$GLOBALS['wpdb']->rows                    = $this->rows();

		define( 'WP_UNINSTALL_PLUGIN', 'pressprimer-quiz/pressprimer-quiz.php' );
		require PRESSPRIMER_QUIZ_PLUGIN_PATH . 'uninstall.php';
	}

	/**
	 * Remove the options, transients and user meta.
	 *
	 * @return array Rows left.
	 */
	private function remove() {
		pressprimer_quiz_remove_options();
		pressprimer_quiz_clear_transients();
		pressprimer_quiz_remove_user_meta();

		return $GLOBALS['wpdb']->rows;
	}

	/**
	 * School installed (in a renamed folder): School's rows and the license
	 * stay; free's go, and so do those of add-ons not installed.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_installed_addon_keeps_its_data() {
		$this->load_uninstall(
			array(
				'pressprimer-quiz/pressprimer-quiz.php',
				'pressprimer-quiz-school-3.1.2/pressprimer-quiz-school.php',
				'akismet/akismet.php',
			)
		);

		$left = $this->remove();

		$this->assertSame(
			array(
				'blogname',
				'ppqs_sr_scheduler',
				'pressprimer_quiz_license_key',
				'pressprimer_quiz_license_status',
				'pressprimer_quiz_school_db_version',
				'pressprimer_quiz_school_session_page_id',
				'_transient_pressprimer_quiz_school_sr_review_page_url',
				'_transient_timeout_pressprimer_quiz_school_sr_review_page_url',
			),
			$left['wp_options']
		);
		$this->assertSame( array( 'first_name', 'pressprimer_quiz_school_xapi_failure_notice_dismissed' ), $left['wp_usermeta'] );
	}

	/**
	 * No add-on installed: every pressprimer_quiz_ row goes, as before 3.2.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_no_addon_removes_everything() {
		$this->load_uninstall( array( 'pressprimer-quiz/pressprimer-quiz.php' ) );

		$left = $this->remove();

		$this->assertSame( array( 'blogname', 'ppqs_sr_scheduler' ), $left['wp_options'] );
		$this->assertSame( array( 'first_name' ), $left['wp_usermeta'] );
	}

	/**
	 * Free's post meta keys start with an underscore, so they're removed by
	 * name: question images and the four LMS integrations' lesson settings.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_free_post_meta_removed_by_name() {
		$this->load_uninstall( array( 'pressprimer-quiz/pressprimer-quiz.php', 'pressprimer-quiz-school/pressprimer-quiz-school.php' ) );

		pressprimer_quiz_remove_post_meta();

		$this->assertSame(
			array(
				'_ppq_question_id',
				'_pressprimer_quiz_uploaded_by',
				'_ppq_learndash_quiz_id',
				'_ppq_learndash_restrict_until_complete',
				'_ppq_lifterlms_quiz_id',
				'_ppq_lifterlms_require_pass',
				'_ppq_tutorlms_quiz_id',
				'_ppq_tutorlms_require_pass',
				'_ppq_tutorlms_topic_quiz_id',
				'_ppq_quiz_id',
				'_ppq_require_pass',
			),
			$GLOBALS['pressprimer_quiz_test_deleted_post_meta']
		);
		$this->assertSame( array( '_edit_lock', 'pressprimer_quiz_school_example' ), $GLOBALS['wpdb']->rows['wp_postmeta'], 'Others\' keys and an installed add-on\'s stay' );
	}
}
