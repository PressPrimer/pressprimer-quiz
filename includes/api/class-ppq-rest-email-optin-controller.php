<?php
/**
 * REST API: Email opt-in
 *
 * One route for the plugin's one email ask: records an opt-in (and relays
 * it to pressprimer.com), a decline, or a dismissal of one surface. Ported
 * from PressPrimer Certificate's controller (feature 10 FR-002).
 *
 * @package PressPrimer_Quiz
 * @subpackage API
 * @since 3.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email opt-in REST controller class
 *
 * Registers POST /ppq/v1/email-optin.
 *
 * @since 3.2.0
 */
class PressPrimer_Quiz_REST_Email_Optin_Controller {

	/**
	 * Initialize REST API routes
	 *
	 * @since 3.2.0
	 */
	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST API routes
	 *
	 * @since 3.2.0
	 */
	public function register_routes() {
		register_rest_route(
			'ppq/v1',
			'/email-optin',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'decision' => [
						'required' => true,
						'type'     => 'string',
						'enum'     => [ 'opt_in', 'decline', 'dismiss' ],
					],
					'source'   => [
						'required' => true,
						'type'     => 'string',
						'enum'     => PressPrimer_Quiz_Email_Optin_Service::SOURCES,
					],
					'email'    => [
						'required' => false,
						'type'     => 'string',
					],
				],
			]
		);
	}

	/**
	 * Site administrators only: the audience the ask shows to.
	 *
	 * @since 3.2.0
	 *
	 * @return bool True when the user may answer.
	 */
	public function check_permission() {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Record an opt-in, a decline or a dismissal.
	 *
	 * For an opt-in the order matters: the local consent record is written
	 * first (the source of truth), then the non-blocking relay, then the
	 * action. An unreachable pressprimer.com changes nothing the admin sees
	 * or what's recorded.
	 *
	 * @since 3.2.0
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error Response.
	 */
	public function handle( $request ) {
		if ( ! PressPrimer_Quiz_Email_Optin_Service::is_enabled() ) {
			return new WP_Error(
				'ppq_optin_disabled',
				__( 'The email sign-up isn’t available on this site.', 'pressprimer-quiz' ),
				[ 'status' => 400 ]
			);
		}

		$decision = sanitize_key( $request->get_param( 'decision' ) );
		$source   = sanitize_key( $request->get_param( 'source' ) );
		$user_id  = get_current_user_id();

		if ( ! PressPrimer_Quiz_Email_Optin_Service::is_valid_source( $source ) ) {
			return new WP_Error(
				'ppq_optin_invalid_source',
				__( 'Unknown sign-up surface.', 'pressprimer-quiz' ),
				[ 'status' => 400 ]
			);
		}

		// A dismissal hides this one surface for good. It isn't an answer:
		// the other surfaces stay available.
		if ( 'dismiss' === $decision ) {
			PressPrimer_Quiz_Email_Optin_Service::record_dismissal( $user_id, $source );

			return new WP_REST_Response(
				[
					'success' => true,
					'status'  => 'dismissed',
				],
				200
			);
		}

		// One answer per user: a second one changes nothing and reports the
		// first.
		$existing = PressPrimer_Quiz_Email_Optin_Service::get_consent( $user_id );

		if ( $existing ) {
			return new WP_REST_Response(
				[
					'success'          => true,
					'status'           => $existing['status'],
					'already_answered' => true,
				],
				200
			);
		}

		if ( 'decline' === $decision ) {
			PressPrimer_Quiz_Email_Optin_Service::record_decline( $user_id, $source );

			return new WP_REST_Response(
				[
					'success' => true,
					'status'  => 'declined',
				],
				200
			);
		}

		// An opt-in needs a typed, valid address.
		$email = sanitize_email( wp_unslash( (string) $request->get_param( 'email' ) ) );

		if ( empty( $email ) || ! is_email( $email ) ) {
			return new WP_Error(
				'ppq_optin_invalid_email',
				__( 'Please enter a valid email address.', 'pressprimer-quiz' ),
				[ 'status' => 400 ]
			);
		}

		PressPrimer_Quiz_Email_Optin_Service::record_opt_in( $user_id, $source );
		PressPrimer_Quiz_Email_Optin_Service::relay_opt_in( $email, $source );

		/**
		 * Fires after an email opt-in is recorded on the site and relayed.
		 *
		 * @since 3.2.0
		 *
		 * @param int    $user_id User ID.
		 * @param string $source  Surface: wizard or dashboard-card.
		 */
		do_action( 'pressprimer_quiz_email_optin_submitted', $user_id, $source );

		return new WP_REST_Response(
			[
				'success' => true,
				'status'  => 'opted_in',
			],
			200
		);
	}
}
