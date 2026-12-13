<?php
/**
 * AJAX Handler
 *
 * Handles all frontend AJAX requests for quiz functionality.
 *
 * @package PressPrimer_Quiz
 * @subpackage Frontend
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AJAX Handler class
 *
 * Processes AJAX requests for starting quizzes, saving answers,
 * and submitting attempts.
 *
 * Nonce Strategy:
 * ---------------
 * This plugin uses grouped nonces by functional area for security:
 *
 * Frontend (quiz-taking):
 * - 'pressprimer_quiz_nonce'    : Quiz flow operations (start, save, sync, submit, check_answer)
 *                         Shared because these are sequential operations in a single session.
 * - 'pressprimer_quiz_email_results' : Email results only (separate as it's a post-completion action)
 *
 * Admin operations use separate nonces per sensitive action:
 * - 'pressprimer_quiz_admin_nonce'   : General admin operations
 * - 'pressprimer_quiz_ai_generation' : AI question generation
 * - 'pressprimer_quiz_save_bank'     : Bank creation/editing
 * - etc.
 *
 * This grouped approach balances security with usability - quiz flow operations
 * share a nonce because they occur within the same user session, while distinct
 * admin actions have separate nonces to prevent CSRF across different operations.
 *
 * @since 1.0.0
 */
class PressPrimer_Quiz_AJAX_Handler {

	/**
	 * Initialize AJAX handlers
	 *
	 * Registers AJAX actions for both logged-in users and guests.
	 * All handlers verify the 'pressprimer_quiz_nonce' except email_results
	 * which uses 'pressprimer_quiz_email_results'.
	 *
	 * @since 1.0.0
	 */
	public function init() {
		// Start quiz (logged in and guests)
		add_action( 'wp_ajax_pressprimer_quiz_start_quiz', [ $this, 'start_quiz' ] );
		add_action( 'wp_ajax_nopriv_pressprimer_quiz_start_quiz', [ $this, 'start_quiz' ] );

		// Save answers (logged in and guests)
		add_action( 'wp_ajax_pressprimer_quiz_save_answers', [ $this, 'save_answers' ] );
		add_action( 'wp_ajax_nopriv_pressprimer_quiz_save_answers', [ $this, 'save_answers' ] );

		// Sync active time (logged in and guests)
		add_action( 'wp_ajax_pressprimer_quiz_sync_time', [ $this, 'sync_time' ] );
		add_action( 'wp_ajax_nopriv_pressprimer_quiz_sync_time', [ $this, 'sync_time' ] );

		// Submit quiz (logged in and guests)
		add_action( 'wp_ajax_pressprimer_quiz_submit_quiz', [ $this, 'submit_quiz' ] );
		add_action( 'wp_ajax_nopriv_pressprimer_quiz_submit_quiz', [ $this, 'submit_quiz' ] );

		// Email results (logged in and guests)
		add_action( 'wp_ajax_pressprimer_quiz_email_results', [ $this, 'email_results' ] );
		add_action( 'wp_ajax_nopriv_pressprimer_quiz_email_results', [ $this, 'email_results' ] );

		// Check answer - Tutorial Mode (logged in and guests)
		add_action( 'wp_ajax_pressprimer_quiz_check_answer', [ $this, 'check_answer' ] );
		add_action( 'wp_ajax_nopriv_pressprimer_quiz_check_answer', [ $this, 'check_answer' ] );

		// Load more previous attempts (logged in only)
		add_action( 'wp_ajax_pressprimer_quiz_load_more_attempts', [ $this, 'load_more_attempts' ] );
	}

	/**
	 * Start a new quiz attempt
	 *
	 * Creates a new attempt for the specified quiz and returns the attempt ID.
	 *
	 * @since 1.0.0
	 */
	public function start_quiz() {
		// Verify nonce
		if ( ! check_ajax_referer( 'pressprimer_quiz_nonce', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get quiz ID
		$quiz_id = isset( $_POST['quiz_id'] ) ? absint( wp_unslash( $_POST['quiz_id'] ) ) : 0;

		if ( ! $quiz_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid quiz ID.', 'pressprimer-quiz' ),
				]
			);
		}

		// Load quiz
		$quiz = PressPrimer_Quiz_Quiz::get( $quiz_id );

		if ( ! $quiz ) {
			wp_send_json_error(
				[
					'message' => __( 'Quiz not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Check if quiz is published
		if ( 'published' !== $quiz->status ) {
			wp_send_json_error(
				[
					'message' => __( 'This quiz is not available.', 'pressprimer-quiz' ),
				]
			);
		}

		/**
		 * Filter whether the user can start this quiz.
		 *
		 * Allows addons to block quiz start at the server level. Return true
		 * to allow, or a WP_Error to block. This is the AJAX-level enforcement
		 * of the same filter used on the landing page.
		 *
		 * @since 2.1.0
		 *
		 * @param true|WP_Error          $can_start True if allowed, WP_Error to block.
		 * @param PressPrimer_Quiz_Quiz   $quiz      The quiz object.
		 */
		$can_start = apply_filters( 'pressprimer_quiz_can_start', true, $quiz );

		if ( is_wp_error( $can_start ) ) {
			wp_send_json_error(
				[
					'message' => $can_start->get_error_message(),
				]
			);
		}

		// Get guest email if provided
		$guest_email = isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : '';

		// The quiz's access mode, enforced here and not only by the landing
		// page hiding its Start button: a login-required quiz refuses guests,
		// and a guest-required one needs a valid email. Same messages as the
		// landing page.
		$access = PressPrimer_Quiz_Attempt::check_guest_access( $quiz, is_user_logged_in(), $guest_email );

		if ( is_wp_error( $access ) ) {
			wp_send_json_error(
				[
					'message' => $access->get_error_message(),
				]
			);
		}

		// Capture source URL from POST (nonce-protected) or referer as fallback
		// This stores where the quiz was taken for analytics and redirect purposes
		$source_url = isset( $_POST['source_url'] ) ? esc_url_raw( wp_unslash( $_POST['source_url'] ) ) : '';

		// Only use HTTP_REFERER as fallback, and validate it's from the same domain
		if ( empty( $source_url ) && isset( $_SERVER['HTTP_REFERER'] ) ) {
			$referer      = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
			$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
			$site_host    = wp_parse_url( home_url(), PHP_URL_HOST );

			// Only accept referer from same domain to prevent spoofing
			if ( $referer_host === $site_host ) {
				$source_url = $referer;
			}
		}

		// Drop the query string (the retake flag, attempt IDs and so on),
		// keeping only the arguments the page needs to show the quiz again.
		if ( ! empty( $source_url ) ) {
			$source_url = self::trim_source_url( $source_url, $quiz );
		}

		// The LMS context from the landing page (signed by sign_context()), so
		// the results page can link back to the lesson or course.
		$context = isset( $_POST['context'] ) ? self::verify_context( sanitize_text_field( wp_unslash( $_POST['context'] ) ), $quiz_id ) : null;
		if ( $context ) {
			$GLOBALS['pressprimer_quiz_context'] = $context;
		}

		// Create attempt
		$user_id = get_current_user_id();

		if ( $user_id > 0 ) {
			// Logged-in user
			$attempt = PressPrimer_Quiz_Attempt::create_for_user( $quiz_id, $user_id, $source_url );
		} else {
			// Resolve the guest marketing-consent state. Whether the checkbox was
			// shown is decided server-side by the option, not by the request, so a
			// "shown but unchecked" (0) is distinguishable from "not offered"
			// (NULL). Unchecked checkboxes submit no value, hence the option gate.
			$consent_args = [
				'guest_consent'    => null,
				'guest_consent_at' => null,
			];

			if ( get_option( 'pressprimer_quiz_guest_consent_enabled', false ) ) {
				$consent_given = isset( $_POST['guest_consent'] )
					&& filter_var( wp_unslash( $_POST['guest_consent'] ), FILTER_VALIDATE_BOOLEAN );

				$consent_args['guest_consent']    = $consent_given ? 1 : 0;
				$consent_args['guest_consent_at'] = $consent_given ? current_time( 'mysql' ) : null;
			}

			/**
			 * Filters the guest consent fields recorded on a new guest attempt.
			 *
			 * Lets edge integrations adjust the captured consent state and
			 * timestamp before they are written.
			 *
			 * @since 3.0.0
			 *
			 * @param array $consent_args { guest_consent: 1|0|null, guest_consent_at: ?string }.
			 * @param int   $quiz_id      Quiz being started.
			 */
			$consent_args = apply_filters( 'pressprimer_quiz_guest_consent_args', $consent_args, $quiz_id );

			// Guest user
			$attempt = PressPrimer_Quiz_Attempt::create_for_guest( $quiz_id, $guest_email, $source_url, $consent_args );
		}

		if ( is_wp_error( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => $attempt->get_error_message(),
				]
			);
		}

		// Build response data
		$response_data = [
			'attempt_id' => $attempt->id,
			'message'    => __( 'Quiz started successfully.', 'pressprimer-quiz' ),
		];

		// Include guest token for URL building (guests need this for access)
		if ( ! $user_id && ! empty( $attempt->guest_token ) ) {
			$response_data['guest_token'] = $attempt->guest_token;
		}

		// Return success with attempt ID
		wp_send_json_success( $response_data );
	}

	/**
	 * A quiz's LMS context, signed for the start request
	 *
	 * An LMS integration renders the quiz with a context (the lesson, topic or
	 * course it sits in). The attempt is created later, by the start request,
	 * so the landing page carries the context there: signed, so the browser
	 * can pass it on but not change it.
	 *
	 * @since 3.2.0
	 *
	 * @param array $context Context from the shortcode.
	 * @param int   $quiz_id Quiz ID.
	 * @return string "payload.signature", or '' when there's no context.
	 */
	public static function sign_context( $context, $quiz_id ) {
		if ( empty( $context ) || ! is_array( $context ) ) {
			return '';
		}

		$payload = base64_encode( wp_json_encode( $context ) );

		return $payload . '.' . wp_hash( 'pressprimer_quiz_context|' . absint( $quiz_id ) . '|' . $payload );
	}

	/**
	 * A signed LMS context, checked
	 *
	 * @since 3.2.0
	 *
	 * @param string $token   From sign_context().
	 * @param int    $quiz_id Quiz being started.
	 * @return array|null The context (scalar values only), or null when it's
	 *                    missing, for another quiz, or changed.
	 */
	public static function verify_context( $token, $quiz_id ) {
		$parts = explode( '.', (string) $token );

		if ( 2 !== count( $parts ) || '' === $parts[0] ) {
			return null;
		}

		$expected = wp_hash( 'pressprimer_quiz_context|' . absint( $quiz_id ) . '|' . $parts[0] );

		if ( ! hash_equals( $expected, $parts[1] ) ) {
			return null;
		}

		$context = json_decode( (string) base64_decode( $parts[0], true ), true );

		if ( ! is_array( $context ) ) {
			return null;
		}

		$clean = [];
		foreach ( $context as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$clean[ sanitize_key( $key ) ] = is_numeric( $value ) ? absint( $value ) : sanitize_text_field( (string) $value );
			}
		}

		return $clean ? $clean : null;
	}

	/**
	 * The page an attempt was started on, without its query string
	 *
	 * Resume, results and retake links are built on it, so it keeps only the
	 * query arguments named by pressprimer_quiz_source_url_query_args (none by
	 * default), such as the quiz argument of a player page that shows quizzes
	 * by query argument.
	 *
	 * @since 3.2.0
	 *
	 * @param string                $url  The page's URL (already esc_url_raw()'d).
	 * @param PressPrimer_Quiz_Quiz $quiz The quiz being started.
	 * @return string The URL to store.
	 */
	private static function trim_source_url( $url, $quiz ) {
		$base = strtok( $url, '?#' );

		/**
		 * Filters the query arguments an attempt's source page keeps.
		 *
		 * The page a quiz was started on is stored without its query string,
		 * and My Attempts, My Results and the results email link back to it.
		 * A page that needs query arguments to show the quiz (a player page
		 * such as /take/?quiz=12) names them here so those links work.
		 *
		 * @since 3.2.0
		 *
		 * @param string[]              $keys Query argument names to keep (default none).
		 * @param PressPrimer_Quiz_Quiz $quiz The quiz being started.
		 */
		$keys = apply_filters( 'pressprimer_quiz_source_url_query_args', array(), $quiz );

		if ( ! is_array( $keys ) || empty( $keys ) ) {
			return $base;
		}

		$query = wp_parse_url( $url, PHP_URL_QUERY );
		if ( empty( $query ) ) {
			return $base;
		}

		wp_parse_str( $query, $args );

		$kept = array();
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( '' !== $key && isset( $args[ $key ] ) && is_scalar( $args[ $key ] ) ) {
				$kept[ $key ] = rawurlencode( (string) $args[ $key ] );
			}
		}

		return empty( $kept ) ? $base : esc_url_raw( add_query_arg( $kept, $base ) );
	}

	/**
	 * Save answers (auto-save)
	 *
	 * Saves one or more answers to attempt items.
	 *
	 * @since 1.0.0
	 */
	public function save_answers() {
		// Verify nonce
		if ( ! check_ajax_referer( 'pressprimer_quiz_nonce', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get attempt ID
		$attempt_id = isset( $_POST['attempt_id'] ) ? absint( wp_unslash( $_POST['attempt_id'] ) ) : 0;

		if ( ! $attempt_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid attempt ID.', 'pressprimer-quiz' ),
				]
			);
		}

		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );

		if ( ! $attempt ) {
			wp_send_json_error(
				[
					'message' => __( 'Attempt not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify user can access this attempt
		if ( ! $this->can_access_attempt( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => __( 'You do not have permission to access this attempt.', 'pressprimer-quiz' ),
				]
			);
		}

		// Check if attempt is in progress
		if ( 'in_progress' !== $attempt->status ) {
			wp_send_json_error(
				[
					'message' => __( 'This attempt is not in progress.', 'pressprimer-quiz' ),
				]
			);
		}

		// Check if timed out
		if ( $attempt->is_timed_out() ) {
			wp_send_json_error(
				[
					'message' => __( 'This attempt has timed out.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get and sanitize answers - sanitized by sanitize_answers_array()
		$answers = $this->sanitize_answers_array(
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by helper method
			isset( $_POST['answers'] ) ? wp_unslash( $_POST['answers'] ) : []
		);

		// Get and sanitize confidence values - sanitized by sanitize_confidence_array()
		$confidence_values = $this->sanitize_confidence_array(
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by helper method
			isset( $_POST['confidence'] ) ? wp_unslash( $_POST['confidence'] ) : []
		);

		// If no answers and no confidence values, return error
		if ( empty( $answers ) && empty( $confidence_values ) ) {
			wp_send_json_error(
				[
					'message' => __( 'No answers provided.', 'pressprimer-quiz' ),
				]
			);
		}

		// Save each answer. Confidence ratings are saved separately below,
		// because the player sends a rating only when it changes, and an
		// answer saved without one keeps the stored rating.
		$saved_count = 0;
		foreach ( $answers as $item_id => $selected_answers ) {
			$result = $attempt->save_answer( $item_id, $selected_answers );

			if ( ! is_wp_error( $result ) ) {
				++$saved_count;
			}
		}

		// Save confidence ratings (1-3, or NULL to clear).
		foreach ( $confidence_values as $item_id => $confidence_value ) {
			$result = $attempt->update_confidence( $item_id, $confidence_value );

			// An item saved with its answer above is already counted.
			if ( ! is_wp_error( $result ) && ! isset( $answers[ $item_id ] ) ) {
				++$saved_count;
			}
		}

		// Update active elapsed time if provided
		$active_elapsed_ms = isset( $_POST['active_elapsed_ms'] ) ? absint( wp_unslash( $_POST['active_elapsed_ms'] ) ) : 0;
		if ( $active_elapsed_ms > 0 ) {
			$attempt->active_elapsed_ms = $active_elapsed_ms;
			$attempt->save();
		}

		// Return success
		wp_send_json_success(
			[
				'message'     => sprintf(
					/* translators: %d: number of answers saved */
					_n( '%d answer saved.', '%d answers saved.', $saved_count, 'pressprimer-quiz' ),
					$saved_count
				),
				'saved_count' => $saved_count,
			]
		);
	}

	/**
	 * Sync active time
	 *
	 * Lightweight endpoint to update active elapsed time without saving answers.
	 * Called periodically as a heartbeat when no answers are being saved.
	 *
	 * @since 1.0.0
	 */
	public function sync_time() {
		// Verify nonce
		if ( ! check_ajax_referer( 'pressprimer_quiz_nonce', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get attempt ID
		$attempt_id = isset( $_POST['attempt_id'] ) ? absint( wp_unslash( $_POST['attempt_id'] ) ) : 0;

		if ( ! $attempt_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid attempt ID.', 'pressprimer-quiz' ),
				]
			);
		}

		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );

		if ( ! $attempt ) {
			wp_send_json_error(
				[
					'message' => __( 'Attempt not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify user can access this attempt
		if ( ! $this->can_access_attempt( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => __( 'You do not have permission to access this attempt.', 'pressprimer-quiz' ),
				]
			);
		}

		// Check if attempt is in progress
		if ( 'in_progress' !== $attempt->status ) {
			wp_send_json_error(
				[
					'message' => __( 'This attempt is not in progress.', 'pressprimer-quiz' ),
				]
			);
		}

		// Update active elapsed time
		$active_elapsed_ms = isset( $_POST['active_elapsed_ms'] ) ? absint( wp_unslash( $_POST['active_elapsed_ms'] ) ) : 0;

		if ( $active_elapsed_ms > 0 ) {
			$attempt->active_elapsed_ms = $active_elapsed_ms;
			$attempt->save();
		}

		// Return success (minimal response for efficiency)
		wp_send_json_success(
			[
				'synced' => true,
			]
		);
	}

	/**
	 * Submit quiz attempt
	 *
	 * Finalizes the attempt, scores it, and returns the results URL.
	 *
	 * @since 1.0.0
	 */
	public function submit_quiz() {
		// Verify nonce
		if ( ! check_ajax_referer( 'pressprimer_quiz_nonce', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get attempt ID
		$attempt_id = isset( $_POST['attempt_id'] ) ? absint( wp_unslash( $_POST['attempt_id'] ) ) : 0;

		if ( ! $attempt_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid attempt ID.', 'pressprimer-quiz' ),
				]
			);
		}

		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );

		if ( ! $attempt ) {
			wp_send_json_error(
				[
					'message' => __( 'Attempt not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify user can access this attempt
		if ( ! $this->can_access_attempt( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => __( 'You do not have permission to access this attempt.', 'pressprimer-quiz' ),
				]
			);
		}

		// Check if attempt is in progress
		if ( 'in_progress' !== $attempt->status ) {
			wp_send_json_error(
				[
					'message' => __( 'This attempt has already been submitted.', 'pressprimer-quiz' ),
				]
			);
		}

		// Save final active elapsed time before submission
		$active_elapsed_ms = isset( $_POST['active_elapsed_ms'] ) ? absint( wp_unslash( $_POST['active_elapsed_ms'] ) ) : 0;
		if ( $active_elapsed_ms > 0 ) {
			$attempt->active_elapsed_ms = $active_elapsed_ms;
		}

		// Check if this is a deadline-triggered submission (from JavaScript).
		$deadline_submit = isset( $_POST['deadline_submit'] ) && rest_sanitize_boolean( wp_unslash( $_POST['deadline_submit'] ) );

		/**
		 * Filter to validate and modify attempt before submission.
		 *
		 * Addons can use this to:
		 * 1. Reject late submissions (return WP_Error)
		 * 2. Mark submissions as late (set meta on attempt)
		 * 3. Track assignment-specific data
		 *
		 * @since 2.0.0
		 *
		 * @param PressPrimer_Quiz_Attempt|WP_Error $attempt         Attempt object or WP_Error to reject.
		 * @param bool                              $deadline_submit Whether this was triggered by deadline.
		 */
		$attempt = apply_filters( 'pressprimer_quiz_before_submit', $attempt, $deadline_submit );

		// If filter returned an error, reject the submission.
		if ( is_wp_error( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => $attempt->get_error_message(),
				]
			);
		}

		// Submit attempt (this handles scoring via PressPrimer_Quiz_Scoring_Service)
		$result = $attempt->submit();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				[
					'message' => $result->get_error_message(),
				]
			);
		}

		// Send email if auto-send is enabled
		if ( class_exists( 'PressPrimer_Quiz_Email_Service' ) ) {
			PressPrimer_Quiz_Email_Service::maybe_send_on_completion( $attempt->id );
		}

		// Build results URL (includes token for guests)
		$current_url = isset( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( $_POST['current_url'] ) ) : '';

		// Remove any existing attempt/token parameters and rebuild clean URL
		if ( $current_url ) {
			$base_url = remove_query_arg( [ 'attempt', 'token' ], $current_url );
		} else {
			// Fallback: try to use HTTP referer, but validate same domain
			$referer  = wp_get_referer();
			$base_url = '';

			if ( $referer ) {
				$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
				$site_host    = wp_parse_url( home_url(), PHP_URL_HOST );

				if ( $referer_host === $site_host ) {
					$base_url = remove_query_arg( [ 'attempt', 'token' ], $referer );
				}
			}
		}

		// Use attempt's get_results_url which handles tokens for guests
		$redirect_url = $attempt->get_results_url( $base_url );

		// Add timed_out flag if applicable
		if ( isset( $_POST['timed_out'] ) && rest_sanitize_boolean( wp_unslash( $_POST['timed_out'] ) ) ) {
			$redirect_url = add_query_arg( 'timed_out', '1', $redirect_url );
		}

		// Return success with redirect URL
		wp_send_json_success(
			[
				'message'      => __( 'Quiz submitted successfully.', 'pressprimer-quiz' ),
				'redirect_url' => $redirect_url,
				'score'        => [
					'score_percent' => $attempt->score_percent,
					'passed'        => (bool) $attempt->passed,
				],
			]
		);
	}

	/**
	 * Check if current user can access attempt
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return bool True if user can access.
	 */
	private function can_access_attempt( $attempt ) {
		// Check if user owns this attempt.
		// Cast to int for comparison since database values are strings.
		if ( is_user_logged_in() && absint( $attempt->user_id ) === get_current_user_id() ) {
			return true;
		}

		// Check if guest with a valid token. Both the cookie and the POST body are
		// considered, and either matching is enough: the results page authorizes a
		// guest by the URL token, so the button must still work when the cookie is
		// missing, blocked by a strict cookie policy, or has been overwritten by a
		// later attempt's token.
		if ( ! is_user_logged_in() && $attempt->guest_token ) {
			$candidate_tokens = array();

			if ( isset( $_COOKIE['pressprimer_quiz_guest_token'] ) ) {
				$candidate_tokens[] = sanitize_text_field( wp_unslash( $_COOKIE['pressprimer_quiz_guest_token'] ) );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in the calling AJAX handler.
			if ( isset( $_POST['guest_token'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in the calling AJAX handler.
				$candidate_tokens[] = sanitize_text_field( wp_unslash( $_POST['guest_token'] ) );
			}

			foreach ( $candidate_tokens as $candidate ) {
				if ( ! empty( $candidate ) && hash_equals( (string) $attempt->guest_token, $candidate ) ) {
					return true;
				}
			}
		}

		// Check if admin
		if ( current_user_can( 'pressprimer_quiz_manage_all' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Email quiz results
	 *
	 * Sends quiz results to specified email address.
	 *
	 * @since 1.0.0
	 */
	public function email_results() {
		// Verify nonce
		if ( ! check_ajax_referer( 'pressprimer_quiz_email_results', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get parameters
		$attempt_id = isset( $_POST['attempt_id'] ) ? absint( wp_unslash( $_POST['attempt_id'] ) ) : 0;
		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		// Validate parameters
		if ( ! $attempt_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid attempt ID.', 'pressprimer-quiz' ),
				]
			);
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid email address.', 'pressprimer-quiz' ),
				]
			);
		}

		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );

		if ( ! $attempt ) {
			wp_send_json_error(
				[
					'message' => __( 'Attempt not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify user can access this attempt
		if ( ! $this->can_access_attempt( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => __( 'You do not have permission to email these results.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify attempt is submitted
		if ( 'submitted' !== $attempt->status ) {
			wp_send_json_error(
				[
					'message' => __( 'Results are not available for this attempt.', 'pressprimer-quiz' ),
				]
			);
		}

		// Send email
		if ( ! class_exists( 'PressPrimer_Quiz_Email_Service' ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Email service is not available.', 'pressprimer-quiz' ),
				]
			);
		}

		$sent = PressPrimer_Quiz_Email_Service::send_results( $attempt_id, $email );

		if ( $sent ) {
			wp_send_json_success(
				[
					'message' => __( 'Results emailed successfully!', 'pressprimer-quiz' ),
				]
			);
		} else {
			wp_send_json_error(
				[
					'message' => __( 'Failed to send email. Please try again later.', 'pressprimer-quiz' ),
				]
			);
		}
	}

	/**
	 * Check answer for a single question (Tutorial Mode)
	 *
	 * Validates the answer, saves it, and returns feedback including
	 * which answers are correct/incorrect.
	 *
	 * @since 1.0.0
	 */
	public function check_answer() {
		// Verify nonce
		if ( ! check_ajax_referer( 'pressprimer_quiz_nonce', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get parameters
		$attempt_id = isset( $_POST['attempt_id'] ) ? absint( wp_unslash( $_POST['attempt_id'] ) ) : 0;
		$item_id    = isset( $_POST['item_id'] ) ? absint( wp_unslash( $_POST['item_id'] ) ) : 0;

		if ( ! $attempt_id || ! $item_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid parameters.', 'pressprimer-quiz' ),
				]
			);
		}

		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );

		if ( ! $attempt ) {
			wp_send_json_error(
				[
					'message' => __( 'Attempt not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify user can access this attempt
		if ( ! $this->can_access_attempt( $attempt ) ) {
			wp_send_json_error(
				[
					'message' => __( 'You do not have permission to access this attempt.', 'pressprimer-quiz' ),
				]
			);
		}

		// Check if attempt is in progress
		if ( 'in_progress' !== $attempt->status ) {
			wp_send_json_error(
				[
					'message' => __( 'This attempt is not in progress.', 'pressprimer-quiz' ),
				]
			);
		}

		// Verify this is a tutorial mode quiz or a practice attempt — practice
		// attempts deliver tutorial-style regardless of the stored mode (v3.1
		// feature 001 FR-004).
		$quiz = $attempt->get_quiz();
		if ( ! $quiz || ( 'tutorial' !== $quiz->mode && empty( $attempt->is_practice ) ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Answer checking is only available in tutorial mode.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get the attempt item
		$item = PressPrimer_Quiz_Attempt_Item::get( $item_id );

		if ( ! $item || (int) $item->attempt_id !== $attempt_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Question not found.', 'pressprimer-quiz' ),
				]
			);
		}

		// Block re-checking an already checked answer
		if ( ! empty( $item->answer_checked_at ) ) {
			wp_send_json_error(
				[
					'message' => __( 'This answer has already been checked.', 'pressprimer-quiz' ),
				]
			);
		}

		// Get selected answers from POST and sanitize immediately
		// Handle both array (multiple choice) and scalar (single choice) inputs
		if ( isset( $_POST['answers'] ) && is_array( $_POST['answers'] ) ) {
			$answers_raw = array_map( 'sanitize_text_field', wp_unslash( $_POST['answers'] ) );
		} elseif ( isset( $_POST['answers'] ) ) {
			$answers_raw = [ sanitize_text_field( wp_unslash( $_POST['answers'] ) ) ];
		} else {
			$answers_raw = [];
		}

		// Convert to integers and filter non-empty values
		$selected_answers = array_map(
			'absint',
			array_filter(
				$answers_raw,
				function ( $v ) {
					return '' !== $v && null !== $v;
				}
			)
		);

		// Save the answer
		$attempt->save_answer( $item_id, $selected_answers );

		// Save the confidence rating the student had when checking: it is
		// the captured value (v3.1 feature 003 FR-005), and the check locks
		// it with the answer. Players from before 3.1.4 don't send it, so
		// the rating the autosave stored is kept.
		if ( isset( $_POST['confidence'] ) && ! is_array( $_POST['confidence'] ) ) {
			$attempt->update_confidence( $item_id, absint( wp_unslash( $_POST['confidence'] ) ) );
		}

		// Mark answer as checked (locks it from future changes)
		global $wpdb;
		$items_table = $wpdb->prefix . 'ppq_attempt_items';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$items_table,
			[ 'answer_checked_at' => current_time( 'mysql' ) ],
			[ 'id' => $item_id ],
			[ '%s' ],
			[ '%d' ]
		);

		// Get question revision for correct answers and feedback
		$revision = $item->get_question_revision();

		if ( ! $revision ) {
			wp_send_json_error(
				[
					'message' => __( 'Question data not found.', 'pressprimer-quiz' ),
				]
			);
		}

		$answers = $revision->get_answers();

		// Determine correct answer indices
		$correct_indices = [];
		foreach ( $answers as $answer_index => $answer ) {
			if ( ! empty( $answer['is_correct'] ) ) {
				$correct_indices[] = $answer_index;
			}
		}

		// Check if the answer is correct
		$sorted_selected = $selected_answers;
		$sorted_correct  = $correct_indices;
		sort( $sorted_selected );
		sort( $sorted_correct );
		$is_correct = ( $sorted_selected === $sorted_correct );

		// Get appropriate feedback text. Sanitized here as well as on save:
		// quiz.js inserts it as HTML, and content saved before 3.1.3 may not
		// have been sanitized.
		$feedback_text = '';
		if ( $is_correct && ! empty( $revision->feedback_correct ) ) {
			$feedback_text = wp_kses_post( $revision->feedback_correct );
		} elseif ( ! $is_correct && ! empty( $revision->feedback_incorrect ) ) {
			$feedback_text = wp_kses_post( $revision->feedback_incorrect );
		}

		// Return response with correct answers revealed
		wp_send_json_success(
			[
				'is_correct'       => $is_correct,
				'correct_indices'  => $correct_indices,
				'selected_indices' => $selected_answers,
				'feedback_text'    => $feedback_text,
			]
		);
	}

	/**
	 * Sanitize answers array from POST data
	 *
	 * Validates and sanitizes the complex nested answers array structure.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $raw_answers Raw POST data for answers.
	 * @return array Sanitized answers array with integer keys and values.
	 */
	private function sanitize_answers_array( $raw_answers ) {
		if ( ! is_array( $raw_answers ) ) {
			return [];
		}

		$sanitized = [];
		foreach ( $raw_answers as $item_id => $selected_answers ) {
			$item_id = absint( $item_id );

			if ( 0 === $item_id ) {
				continue;
			}

			if ( ! is_array( $selected_answers ) ) {
				$selected_answers = [ $selected_answers ];
			}

			$sanitized[ $item_id ] = array_map( 'intval', $selected_answers );
		}

		return $sanitized;
	}

	/**
	 * Sanitize confidence values array from POST data
	 *
	 * Validates and sanitizes the confidence values array structure.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $raw_confidence Raw POST data for confidence values.
	 * @return array Sanitized confidence array with integer keys and boolean values.
	 */
	private function sanitize_confidence_array( $raw_confidence ) {
		if ( ! is_array( $raw_confidence ) ) {
			return [];
		}

		$sanitized = [];
		foreach ( $raw_confidence as $item_id => $confidence_value ) {
			$item_id = absint( $item_id );

			if ( 0 === $item_id ) {
				continue;
			}

			// v3.1 three-level scale: 1 low, 2 medium, 3 high. Anything else
			// (including 0 from stale page-cached pre-3.1 player JS and an
			// explicit clear) drops to NULL — never a save failure; only the
			// confidence value degrades (feature 003 FR-004).
			$confidence_value      = absint( $confidence_value );
			$sanitized[ $item_id ] = in_array( $confidence_value, [ 1, 2, 3 ], true ) ? $confidence_value : null;
		}

		return $sanitized;
	}

	/**
	 * Handle AJAX request to load more previous attempts.
	 *
	 * Returns paginated attempt rows as HTML for the quiz landing page.
	 *
	 * @since 2.2.0
	 *
	 * @return void
	 */
	public function load_more_attempts() {
		// Verify nonce.
		if ( ! check_ajax_referer( 'pressprimer_quiz_nonce', 'nonce', false ) ) {
			wp_send_json_error(
				[
					'message' => __( 'Security check failed. Please refresh the page and try again.', 'pressprimer-quiz' ),
				]
			);
		}

		$quiz_id = isset( $_POST['quiz_id'] ) ? absint( wp_unslash( $_POST['quiz_id'] ) ) : 0;
		$offset  = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$limit   = isset( $_POST['limit'] ) ? absint( wp_unslash( $_POST['limit'] ) ) : 5;

		// Cap limit to prevent abuse.
		$limit = min( $limit, 20 );

		if ( ! $quiz_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Invalid quiz ID.', 'pressprimer-quiz' ),
				]
			);
		}

		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			wp_send_json_error(
				[
					'message' => __( 'Not logged in.', 'pressprimer-quiz' ),
				]
			);
		}

		$attempts = $this->get_user_attempts_paginated( $user_id, $quiz_id, $limit, $offset );
		$total    = $this->count_user_attempts( $user_id, $quiz_id );

		$renderer = new PressPrimer_Quiz_Quiz_Renderer();

		ob_start();
		foreach ( $attempts as $attempt ) {
			$renderer->render_attempt_row( $attempt );
		}
		$html = ob_get_clean();

		$next_offset = $offset + count( $attempts );

		wp_send_json_success(
			[
				'html'        => $html,
				'loaded'      => count( $attempts ),
				'total'       => $total,
				'has_more'    => $next_offset < $total,
				'next_offset' => $next_offset,
			]
		);
	}

	/**
	 * Get paginated submitted attempts for a user.
	 *
	 * @since 2.2.0
	 *
	 * @param int $user_id User ID.
	 * @param int $quiz_id Quiz ID.
	 * @param int $limit   Number of attempts to return.
	 * @param int $offset  Offset for pagination.
	 * @return PressPrimer_Quiz_Attempt[] Array of attempt objects.
	 */
	private function get_user_attempts_paginated( $user_id, $quiz_id, $limit, $offset ) {
		global $wpdb;
		$table = $wpdb->prefix . 'ppq_attempts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated query for AJAX
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE quiz_id = %d AND user_id = %d AND status = 'submitted' ORDER BY started_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from controlled prefix
				$quiz_id,
				$user_id,
				$limit,
				$offset
			)
		);

		$attempts = [];
		if ( $rows ) {
			foreach ( $rows as $row ) {
				$attempts[] = PressPrimer_Quiz_Attempt::from_row( $row );
			}
		}

		return $attempts;
	}

	/**
	 * Count total submitted attempts for a user on a quiz.
	 *
	 * @since 2.2.0
	 *
	 * @param int $user_id User ID.
	 * @param int $quiz_id Quiz ID.
	 * @return int Total count.
	 */
	private function count_user_attempts( $user_id, $quiz_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'ppq_attempts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Count query for AJAX
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE quiz_id = %d AND user_id = %d AND status = 'submitted'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from controlled prefix
				$quiz_id,
				$user_id
			)
		);
	}
}
