<?php
/**
 * Uninstall handler
 *
 * Handles complete removal of plugin data when uninstalled.
 * This file is called by WordPress when the user deletes the plugin.
 *
 * IMPORTANT: By default, this script preserves ALL data to prevent accidental
 * data loss. Data is only removed for a site when that site has explicitly
 * enabled "Remove all data on uninstall" in the plugin settings. On multisite,
 * each site is evaluated independently (per-site opt-in). Removable data:
 * - Database tables
 * - Options
 * - User meta
 * - Post meta
 * - Capabilities and roles
 * - Transients
 *
 * Quiz add-ons that are still installed keep their options, transients and
 * meta, and the shared license (since 3.2.0).
 *
 * @package PressPrimer_Quiz
 * @since 1.0.0
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Define plugin path constant if not already defined.
if ( ! defined( 'PRESSPRIMER_QUIZ_PLUGIN_PATH' ) ) {
	define( 'PRESSPRIMER_QUIZ_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}

/**
 * Remove plugin data.
 *
 * On multisite, each site is evaluated independently: a site's data is removed
 * only if that site has explicitly opted in. Network-global data (user meta and
 * network options) is shared across all sites and cannot be attributed to one
 * site, so it is removed once if at least one site opted in. By default all data
 * is preserved to prevent accidental loss.
 *
 * @since 1.0.0
 * @since 3.2.0 Every site of the network, not the first 100.
 */
function pressprimer_quiz_uninstall() {
	if ( is_multisite() ) {
		// Every site: get_sites() returns the first 100 unless 'number' is 0.
		$site_ids    = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		$any_removed = false;

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );

			if ( pressprimer_quiz_site_wants_removal() ) {
				pressprimer_quiz_remove_site_data();
				$any_removed = true;
			}

			restore_current_blog();
		}

		// User meta and network options are network-global, so remove them once
		// if any site opted in.
		if ( $any_removed ) {
			pressprimer_quiz_remove_user_meta();
			pressprimer_quiz_remove_network_options();
		}
	} elseif ( pressprimer_quiz_site_wants_removal() ) {
		pressprimer_quiz_remove_site_data();
		pressprimer_quiz_remove_user_meta();
	}
}

/**
 * Whether the current site has explicitly opted in to full data removal.
 *
 * Must be evaluated in the target site's context (e.g. after switch_to_blog()).
 * Defaults to false so data is preserved unless explicitly enabled.
 *
 * @since 1.0.0
 *
 * @return bool True if the current site opted in, false otherwise.
 */
function pressprimer_quiz_site_wants_removal() {
	$settings = get_option( 'pressprimer_quiz_settings', array() );

	if ( ! is_array( $settings ) || ! isset( $settings['remove_data_on_uninstall'] ) ) {
		return false;
	}

	$value = $settings['remove_data_on_uninstall'];

	return ( true === $value || '1' === $value || 1 === $value );
}

/**
 * Remove all of the current site's plugin data.
 *
 * Operates on the current blog only; the caller is responsible for the site
 * context (switch_to_blog() on multisite).
 *
 * @since 1.0.0
 */
function pressprimer_quiz_remove_site_data() {
	pressprimer_quiz_drop_tables();
	pressprimer_quiz_remove_options();
	pressprimer_quiz_remove_post_meta();
	pressprimer_quiz_remove_capabilities();
	pressprimer_quiz_clear_transients();
}

/**
 * Drop the current site's plugin database tables.
 *
 * Keep this list in sync with includes/database/class-ppq-schema.php.
 *
 * @since 1.0.0
 */
function pressprimer_quiz_drop_tables() {
	global $wpdb;

	$table_names = array(
		'ppq_questions',
		'ppq_question_revisions',
		'ppq_categories',
		'ppq_question_tax',
		'ppq_banks',
		'ppq_bank_questions',
		'ppq_quizzes',
		'ppq_quiz_items',
		'ppq_quiz_rules',
		'ppq_quiz_templates',
		'ppq_groups',
		'ppq_group_members',
		'ppq_assignments',
		'ppq_attempts',
		'ppq_attempt_items',
		'ppq_events',
	);

	foreach ( $table_names as $table_name ) {
		$full_table_name = $wpdb->prefix . $table_name;
		$wpdb->query( "DROP TABLE IF EXISTS {$full_table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}

/**
 * The patterns that keep installed add-ons' data.
 *
 * Every removal below deletes rows named pressprimer_quiz_*. The Quiz
 * add-ons store theirs under pressprimer_quiz_educator_*, _school_* and
 * _enterprise_*, and share the license (pressprimer_quiz_license_*: Educator
 * writes it, School and Enterprise read it). An add-on that is still
 * installed keeps its rows, and any of them keeps the license. Always four
 * patterns, so each query stays fixed: '' (keeps nothing) for an add-on that
 * isn't installed. An add-on is found by its main file, in any folder.
 *
 * @since 3.2.0
 *
 * @return string[] Four NOT LIKE patterns: Educator, School, Enterprise, license.
 */
function pressprimer_quiz_kept_addon_patterns() {
	global $wpdb;

	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$installed = array_map( 'basename', array_keys( get_plugins() ) );
	$addons    = array(
		'pressprimer-quiz-educator.php'   => 'pressprimer_quiz_educator_',
		'pressprimer-quiz-school.php'     => 'pressprimer_quiz_school_',
		'pressprimer-quiz-enterprise.php' => 'pressprimer_quiz_enterprise_',
	);

	$patterns = array();
	$any      = false;
	foreach ( $addons as $main_file => $prefix ) {
		$kept       = in_array( $main_file, $installed, true );
		$any        = $any || $kept;
		$patterns[] = $kept ? '%' . $wpdb->esc_like( $prefix ) . '%' : '';
	}
	$patterns[] = $any ? '%' . $wpdb->esc_like( 'pressprimer_quiz_license_' ) . '%' : '';

	return $patterns;
}

/**
 * Remove the current site's plugin options.
 *
 * Installed add-ons keep theirs (pressprimer_quiz_kept_addon_patterns()).
 *
 * @since 1.0.0
 * @since 3.2.0 Keeps installed add-ons' options and the shared license.
 */
function pressprimer_quiz_remove_options() {
	global $wpdb;

	$kept = pressprimer_quiz_kept_addon_patterns();

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s",
			$wpdb->esc_like( 'pressprimer_quiz_' ) . '%',
			$kept[0],
			$kept[1],
			$kept[2],
			$kept[3]
		)
	);
}

/**
 * Remove the current site's plugin post meta.
 *
 * Free's own keys start with an underscore, so the pattern below never
 * matched them: they're removed by name. They tie question images and LMS
 * lessons to questions and quizzes that go with the tables; left behind, a
 * lesson would point at whatever quiz reuses its ID after a reinstall. The
 * images themselves stay in the Media Library.
 *
 * @since 1.0.0
 * @since 3.2.0 Keeps installed add-ons' post meta, and removes free's own keys.
 */
function pressprimer_quiz_remove_post_meta() {
	global $wpdb;

	$keys = array(
		// Question images.
		'_ppq_question_id',
		'_pressprimer_quiz_uploaded_by',
		// LearnDash courses, lessons and topics.
		'_ppq_learndash_quiz_id',
		'_ppq_learndash_restrict_until_complete',
		// LifterLMS lessons.
		'_ppq_lifterlms_quiz_id',
		'_ppq_lifterlms_require_pass',
		// Tutor LMS lessons and topics.
		'_ppq_tutorlms_quiz_id',
		'_ppq_tutorlms_require_pass',
		'_ppq_tutorlms_topic_quiz_id',
		// LearnPress lessons.
		'_ppq_quiz_id',
		'_ppq_require_pass',
	);
	foreach ( $keys as $key ) {
		delete_post_meta_by_key( $key );
	}

	$kept = pressprimer_quiz_kept_addon_patterns();

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s",
			$wpdb->esc_like( 'pressprimer_quiz_' ) . '%',
			$kept[0],
			$kept[1],
			$kept[2],
			$kept[3]
		)
	);
}

/**
 * Remove plugin capabilities and roles from the current site.
 *
 * @since 1.0.0
 */
function pressprimer_quiz_remove_capabilities() {
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->remove_cap( 'pressprimer_quiz_manage_all' );
		$admin->remove_cap( 'pressprimer_quiz_manage_own' );
		$admin->remove_cap( 'pressprimer_quiz_view_results_all' );
		$admin->remove_cap( 'pressprimer_quiz_view_results_own' );
		$admin->remove_cap( 'pressprimer_quiz_take_quiz' );
		$admin->remove_cap( 'pressprimer_quiz_manage_settings' );
	}

	$subscriber = get_role( 'subscriber' );
	if ( $subscriber ) {
		$subscriber->remove_cap( 'pressprimer_quiz_take_quiz' );
	}

	remove_role( 'pressprimer_quiz_teacher' );

	// The LMS roles the integrations grant free's capabilities to: LearnDash
	// group leaders, Tutor LMS instructors (Tutor can rename the role),
	// LifterLMS instructors and assistants, and LearnPress instructors.
	$lms_roles = array( 'group_leader', 'tutor_instructor', 'instructor', 'instructors_assistant', 'lp_teacher' );
	if ( function_exists( 'tutor' ) && ! empty( tutor()->instructor_role ) ) {
		$lms_roles[] = (string) tutor()->instructor_role;
	}

	foreach ( array_unique( $lms_roles ) as $role_name ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}

		$role->remove_cap( 'pressprimer_quiz_manage_own' );
		$role->remove_cap( 'pressprimer_quiz_view_results_own' );
		$role->remove_cap( 'pressprimer_quiz_take_quiz' );
	}
}

/**
 * Clear the current site's plugin transients.
 *
 * @since 1.0.0
 * @since 3.2.0 Keeps installed add-ons' transients.
 */
function pressprimer_quiz_clear_transients() {
	global $wpdb;

	$kept = pressprimer_quiz_kept_addon_patterns();

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s",
			$wpdb->esc_like( '_transient_pressprimer_quiz_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_pressprimer_quiz_' ) . '%',
			$kept[0],
			$kept[1],
			$kept[2],
			$kept[3]
		)
	);
}

/**
 * Remove network-global plugin user meta.
 *
 * User meta is shared across all sites in a network, so this runs once.
 *
 * @since 1.0.0
 * @since 3.2.0 Keeps installed add-ons' user meta.
 */
function pressprimer_quiz_remove_user_meta() {
	global $wpdb;

	$kept = pressprimer_quiz_kept_addon_patterns();

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s",
			$wpdb->esc_like( 'pressprimer_quiz_' ) . '%',
			$kept[0],
			$kept[1],
			$kept[2],
			$kept[3]
		)
	);
}

/**
 * Remove network-wide plugin options and site transients (multisite).
 *
 * @since 1.0.0
 * @since 3.2.0 Keeps installed add-ons' network options and site transients.
 */
function pressprimer_quiz_remove_network_options() {
	global $wpdb;

	$kept = pressprimer_quiz_kept_addon_patterns();

	// Network-wide site options.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s",
			$wpdb->esc_like( 'pressprimer_quiz_' ) . '%',
			$kept[0],
			$kept[1],
			$kept[2],
			$kept[3]
		)
	);

	// Network site transients.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE ( meta_key LIKE %s OR meta_key LIKE %s ) AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s",
			$wpdb->esc_like( '_site_transient_pressprimer_quiz_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_pressprimer_quiz_' ) . '%',
			$kept[0],
			$kept[1],
			$kept[2],
			$kept[3]
		)
	);
}

// Run the uninstall.
pressprimer_quiz_uninstall();
