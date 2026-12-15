<?php
/**
 * Email opt-in service
 *
 * Consent state, eligibility and the outbound relay for the plugin's one
 * email ask (the onboarding email course), ported from PressPrimer
 * Certificate's service (feature 10). The hard rules:
 *
 * - Nothing leaves the site until an administrator types an email address
 *   and clicks the button. The relay carries the address and the source
 *   surface's tag ONLY: no site, user or environment data.
 * - One answer, remembered: opting in or declining on any surface silences
 *   every surface, tour relaunches included. Per-surface dismissals are
 *   stored separately and are just as permanent.
 * - A relay failure is silent: the local consent record is written first
 *   and every surface finishes the same way.
 *
 * Consent and dismissals are user meta, so one person answers once, even
 * across a multisite network; the administrator check is per site.
 *
 * @package PressPrimer_Quiz
 * @subpackage Services
 * @since 3.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email opt-in service class
 *
 * @since 3.2.0
 */
class PressPrimer_Quiz_Email_Optin_Service {

	/**
	 * User meta key: the consent record.
	 *
	 * One record per user: [ 'status' => 'opted_in'|'declined', 'source' =>
	 * surface, 'timestamp' => time() ]. The first answer wins; it's never
	 * overwritten.
	 *
	 * @since 3.2.0
	 * @var string
	 */
	const META_CONSENT = 'pressprimer_quiz_email_optin';

	/**
	 * User meta key: per-surface dismissals.
	 *
	 * Map of surface => time(). Dismissing a surface (closing it without
	 * answering) hides that surface for good and leaves the others.
	 *
	 * @since 3.2.0
	 * @var string
	 */
	const META_DISMISSALS = 'pressprimer_quiz_email_optin_dismissals';

	/**
	 * Default intake endpoint on pressprimer.com.
	 *
	 * FluentCRM's "Quiz Free Signup" incoming webhook; its list, tag and
	 * status are set on the webhook itself, as Certificate's and Assignment's
	 * are. Each plugin has its own webhook: never Certificate's or
	 * Assignment's address here.
	 *
	 * @since 3.2.0
	 * @var string
	 */
	const DEFAULT_INTAKE_URL = 'https://pressprimer.com/?fluentcrm=1&route=contact&hash=ad7d1e79-92ab-43ef-bfb7-c83884e574c8';

	/**
	 * The surfaces that ask (the same tags as Certificate's, so FluentCRM
	 * sources line up across the plugins).
	 *
	 * @since 3.2.0
	 * @var string[]
	 */
	const SOURCES = [ 'wizard', 'dashboard-card' ];

	/**
	 * Get the intake endpoint URL.
	 *
	 * The PRESSPRIMER_QUIZ_EMAIL_INTAKE_URL constant overrides the default,
	 * then the filter runs. An empty result turns every surface off.
	 *
	 * @since 3.2.0
	 *
	 * @return string Intake URL, or '' when off.
	 */
	public static function get_intake_url() {
		$url = defined( 'PRESSPRIMER_QUIZ_EMAIL_INTAKE_URL' )
			? PRESSPRIMER_QUIZ_EMAIL_INTAKE_URL
			: self::DEFAULT_INTAKE_URL;

		/**
		 * Filters the email opt-in's intake endpoint.
		 *
		 * Return an empty string (or false) to turn off every opt-in
		 * surface.
		 *
		 * @since 3.2.0
		 *
		 * @param string $url Intake endpoint URL.
		 */
		$url = apply_filters( 'pressprimer_quiz_email_intake_url', $url );

		if ( empty( $url ) || ! is_string( $url ) ) {
			return '';
		}

		return esc_url_raw( $url );
	}

	/**
	 * Whether the opt-in is on at all.
	 *
	 * @since 3.2.0
	 *
	 * @return bool True when an intake URL is set.
	 */
	public static function is_enabled() {
		return '' !== self::get_intake_url();
	}

	/**
	 * Whether a surface slug is known.
	 *
	 * @since 3.2.0
	 *
	 * @param string $source Surface slug.
	 * @return bool
	 */
	public static function is_valid_source( $source ) {
		return in_array( $source, self::SOURCES, true );
	}

	/**
	 * Get a user's consent record.
	 *
	 * @since 3.2.0
	 *
	 * @param int $user_id User ID.
	 * @return array|null [ status, source, timestamp ], or null when unanswered.
	 */
	public static function get_consent( $user_id ) {
		$user_id = absint( $user_id );

		if ( ! $user_id ) {
			return null;
		}

		$consent = get_user_meta( $user_id, self::META_CONSENT, true );

		if (
			! is_array( $consent )
			|| empty( $consent['status'] )
			|| ! in_array( $consent['status'], [ 'opted_in', 'declined' ], true )
		) {
			return null;
		}

		return $consent;
	}

	/**
	 * Whether the user has answered the ask anywhere.
	 *
	 * @since 3.2.0
	 *
	 * @param int $user_id User ID.
	 * @return bool True when opted in or declined.
	 */
	public static function has_answered( $user_id ) {
		return null !== self::get_consent( $user_id );
	}

	/**
	 * Record an opt-in (first answer wins).
	 *
	 * @since 3.2.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $source  Surface the answer came from.
	 * @return bool True when the record was written.
	 */
	public static function record_opt_in( $user_id, $source ) {
		return self::record_answer( $user_id, 'opted_in', $source );
	}

	/**
	 * Record a decline (first answer wins).
	 *
	 * As permanent as an opt-in: no surface asks this user again, tour
	 * relaunches included.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $source  Surface the answer came from.
	 * @return bool True when the record was written.
	 */
	public static function record_decline( $user_id, $source ) {
		return self::record_answer( $user_id, 'declined', $source );
	}

	/**
	 * Write the consent record, unless the user has answered already.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $status  'opted_in' or 'declined'.
	 * @param string $source  Surface slug.
	 * @return bool True when written.
	 */
	private static function record_answer( $user_id, $status, $source ) {
		$user_id = absint( $user_id );

		if ( ! $user_id || ! self::is_valid_source( $source ) ) {
			return false;
		}

		if ( self::has_answered( $user_id ) ) {
			return false;
		}

		update_user_meta(
			$user_id,
			self::META_CONSENT,
			[
				'status'    => $status,
				'source'    => $source,
				'timestamp' => time(),
			]
		);

		return true;
	}

	/**
	 * Record a dismissal of one surface.
	 *
	 * Hides that surface for good; the others stay available.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $surface Surface slug.
	 * @return bool True when written.
	 */
	public static function record_dismissal( $user_id, $surface ) {
		$user_id = absint( $user_id );

		if ( ! $user_id || ! self::is_valid_source( $surface ) ) {
			return false;
		}

		$dismissals = get_user_meta( $user_id, self::META_DISMISSALS, true );

		if ( ! is_array( $dismissals ) ) {
			$dismissals = [];
		}

		$dismissals[ $surface ] = time();
		update_user_meta( $user_id, self::META_DISMISSALS, $dismissals );

		return true;
	}

	/**
	 * Whether the user dismissed a surface.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $surface Surface slug.
	 * @return bool
	 */
	public static function is_dismissed( $user_id, $surface ) {
		$user_id = absint( $user_id );

		if ( ! $user_id ) {
			return false;
		}

		$dismissals = get_user_meta( $user_id, self::META_DISMISSALS, true );

		return is_array( $dismissals ) && isset( $dismissals[ $surface ] );
	}

	/**
	 * Whether a surface may ask a user.
	 *
	 * Site administrators only, on every surface, so no surface, now or
	 * later, can show the ask to a teacher or student. The in-product prompt
	 * switch covers both its site-wide off switch and white-label (feature
	 * 11); Certificate's service never had that check.
	 *
	 * @since 3.2.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $surface Surface slug.
	 * @return bool True when the surface may ask.
	 */
	public static function is_eligible( $user_id, $surface ) {
		$user_id = absint( $user_id );

		if ( ! $user_id || ! self::is_valid_source( $surface ) ) {
			return false;
		}

		if ( ! user_can( $user_id, 'manage_options' ) ) {
			return false;
		}

		if ( ! self::is_enabled() ) {
			return false;
		}

		if ( ! function_exists( 'pressprimer_quiz_show_prompts' ) || ! pressprimer_quiz_show_prompts( 'email-optin' ) ) {
			return false;
		}

		if ( self::has_answered( $user_id ) ) {
			return false;
		}

		if ( self::is_dismissed( $user_id, $surface ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Relay an opt-in to the pressprimer.com intake.
	 *
	 * Non-blocking and silent on failure: the local consent record is the
	 * source of truth. The receiving side is a FluentCRM incoming webhook
	 * (the subscription starts there, and every email has an unsubscribe
	 * link). The payload is the address and the surface's tag, nothing else.
	 *
	 * @since 3.2.0
	 *
	 * @param string $email  Opted-in email address (already validated).
	 * @param string $source Surface the opt-in came from.
	 */
	public static function relay_opt_in( $email, $source ) {
		$url = self::get_intake_url();

		if ( '' === $url ) {
			return;
		}

		wp_remote_post(
			$url,
			[
				'timeout'  => 2,
				'blocking' => false,
				'body'     => [
					'email'  => $email,
					'source' => $source,
				],
			]
		);
	}
}
