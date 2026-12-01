<?php
/**
 * Attempt Model
 *
 * Represents a user's attempt at taking a quiz.
 *
 * @package PressPrimer_Quiz
 * @subpackage Models
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attempt model class
 *
 * Manages quiz attempts including creation, answer saving, submission,
 * and scoring. Supports both logged-in users and guests.
 *
 * @since 1.0.0
 */
class PressPrimer_Quiz_Attempt extends PressPrimer_Quiz_Model {

	/**
	 * Attempt UUID
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $uuid;

	/**
	 * Quiz ID
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public $quiz_id;

	/**
	 * User ID (NULL for guests)
	 *
	 * @since 1.0.0
	 * @var int|null
	 */
	public $user_id;

	/**
	 * Guest email
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $guest_email;

	/**
	 * Guest name
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $guest_name;

	/**
	 * Guest token (for session/resume)
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $guest_token;

	/**
	 * Token expiration timestamp
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $token_expires_at;

	/**
	 * Guest marketing-consent state (tri-state)
	 *
	 * Recorded when a guest attempt is created: 1 (consent checkbox shown and
	 * checked), 0 (shown and left unchecked), or NULL (checkbox not shown —
	 * feature off, or a pre-3.0 attempt). Downstream consumers must treat only
	 * 1 as consent; NULL means it was never offered.
	 *
	 * @since 3.0.0
	 * @var int|null
	 */
	public $guest_consent;

	/**
	 * Guest consent timestamp
	 *
	 * DATETIME of submission when guest_consent is 1, otherwise NULL.
	 *
	 * @since 3.0.0
	 * @var string|null
	 */
	public $guest_consent_at;

	/**
	 * Source URL where the quiz was taken
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $source_url;

	/**
	 * Start timestamp
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $started_at;

	/**
	 * Finish timestamp
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $finished_at;

	/**
	 * Elapsed time in milliseconds (wall-clock time)
	 *
	 * @since 1.0.0
	 * @var int|null
	 */
	public $elapsed_ms;

	/**
	 * Active elapsed time in milliseconds (actual engagement time)
	 *
	 * Tracks time when the browser tab is visible/active.
	 * Pauses when tab is hidden, browser is minimized, or device is locked.
	 *
	 * @since 1.0.0
	 * @var int|null
	 */
	public $active_elapsed_ms;

	/**
	 * Score in points
	 *
	 * @since 1.0.0
	 * @var float|null
	 */
	public $score_points;

	/**
	 * Maximum possible points
	 *
	 * @since 1.0.0
	 * @var float|null
	 */
	public $max_points;

	/**
	 * Score as percentage
	 *
	 * @since 1.0.0
	 * @var float|null
	 */
	public $score_percent;

	/**
	 * Whether attempt passed
	 *
	 * @since 1.0.0
	 * @var int|null
	 */
	public $passed;

	/**
	 * Curved score percentage (set by School addon curve grading)
	 *
	 * @since 2.2.0
	 * @var float|null
	 */
	public $curved_score;

	/**
	 * Resolved multiple-answer scoring mode at submission
	 *
	 * The MA scoring mode that actually scored this attempt, written at
	 * submission so results explanations stay truthful even if the quiz or
	 * site default changes later. NULL for pre-3.0 attempts (no recorded mode).
	 *
	 * @since 3.0.0
	 * @var string|null right_minus_wrong|proportional|partial_no_wrong|all_or_nothing
	 */
	public $ma_scoring_mode;

	/**
	 * Practice flag
	 *
	 * Copied from the quiz's is_practice flag at creation time; the attempt
	 * flag is the source of truth for all downstream consumers, so a quiz
	 * later toggled off does not retroactively change history (v3.1
	 * feature 001).
	 *
	 * @since 3.1.0
	 * @var int 0|1
	 */
	public $is_practice = 0;

	/**
	 * Attempt status
	 *
	 * @since 1.0.0
	 * @var string in_progress|submitted|abandoned
	 */
	public $status = 'in_progress';

	/**
	 * Current question position
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public $current_position = 0;

	/**
	 * Questions JSON (array of question revision IDs and order)
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $questions_json;

	/**
	 * Metadata JSON
	 *
	 * @since 1.0.0
	 * @var string|null
	 */
	public $meta_json;

	/**
	 * Cached attempt items
	 *
	 * @since 1.0.0
	 * @var array|null
	 */
	private $_items = null;

	/**
	 * Cached quiz object
	 *
	 * @since 1.0.0
	 * @var PressPrimer_Quiz_Quiz|null
	 */
	private $_quiz = null;

	/**
	 * Get table name
	 *
	 * @since 1.0.0
	 *
	 * @return string Table name without prefix.
	 */
	protected static function get_table_name() {
		return 'ppq_attempts';
	}

	/**
	 * Get fillable fields
	 *
	 * @since 1.0.0
	 *
	 * @return array Field names that can be mass-assigned.
	 */
	protected static function get_fillable_fields() {
		return [
			'uuid',
			'quiz_id',
			'user_id',
			'guest_email',
			'guest_name',
			'guest_token',
			'token_expires_at',
			'guest_consent',
			'guest_consent_at',
			'source_url',
			'started_at',
			'finished_at',
			'elapsed_ms',
			'active_elapsed_ms',
			'score_points',
			'max_points',
			'score_percent',
			'passed',
			'curved_score',
			'ma_scoring_mode',
			'is_practice',
			'status',
			'current_position',
			'questions_json',
			'meta_json',
		];
	}

	/**
	 * Create attempt for logged-in user
	 *
	 * Validates permissions, attempt limits, and generates question set.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $quiz_id    Quiz ID.
	 * @param int    $user_id    User ID.
	 * @param string $source_url Optional. URL of the page where the quiz was started.
	 * @return int|WP_Error Attempt ID on success, WP_Error on failure.
	 */
	public static function create_for_user( int $quiz_id, int $user_id, string $source_url = '' ) {
		// Load quiz
		$quiz = PressPrimer_Quiz_Quiz::get( $quiz_id );
		if ( ! $quiz ) {
			return new WP_Error(
				'ppq_quiz_not_found',
				__( 'Quiz not found.', 'pressprimer-quiz' )
			);
		}

		// Check quiz is published
		if ( 'published' !== $quiz->status ) {
			return new WP_Error(
				'ppq_quiz_not_published',
				__( 'This quiz is not available.', 'pressprimer-quiz' )
			);
		}

		// Check for existing in-progress attempt
		$existing_in_progress = static::get_user_in_progress( $quiz_id, $user_id );
		if ( $existing_in_progress ) {
			// If the attempt can be resumed, return it so the user can continue
			if ( $existing_in_progress->can_resume() ) {
				return $existing_in_progress;
			}

			// If it can't be resumed (timed out or quiz doesn't allow resume), abandon it
			$existing_in_progress->status = 'abandoned';
			$existing_in_progress->save();
		}

		// Check attempt limits. Practice quizzes waive the attempt limit and
		// the retake delay below (v3.1 feature 001 FR-003) — all other gates
		// (login, availability, access mode) apply unchanged.
		if ( $quiz->max_attempts && ! $quiz->is_practice ) {
			$previous_attempts = static::get_user_attempts( $quiz_id, $user_id );
			if ( count( $previous_attempts ) >= $quiz->max_attempts ) {
				return new WP_Error(
					'ppq_attempt_limit_reached',
					sprintf(
						/* translators: %d: maximum number of attempts allowed */
						__( 'You have reached the maximum number of attempts (%d) for this quiz.', 'pressprimer-quiz' ),
						$quiz->max_attempts
					)
				);
			}
		}

		// Check attempt delay
		if ( $quiz->attempt_delay_minutes && ! $quiz->is_practice ) {
			$last_attempt = static::get_last_user_attempt( $quiz_id, $user_id );
			if ( $last_attempt && $last_attempt->finished_at ) {
				$elapsed_minutes = ( time() - PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $last_attempt->finished_at ) ) / 60;
				if ( $elapsed_minutes < $quiz->attempt_delay_minutes ) {
					$wait_minutes = ceil( $quiz->attempt_delay_minutes - $elapsed_minutes );
					return new WP_Error(
						'ppq_attempt_too_soon',
						sprintf(
							/* translators: %d: number of minutes to wait */
							_n(
								'Please wait %d minute before retaking this quiz.',
								'Please wait %d minutes before retaking this quiz.',
								$wait_minutes,
								'pressprimer-quiz'
							),
							$wait_minutes
						)
					);
				}
			}
		}

		// Generate questions for this attempt
		$question_ids = $quiz->get_questions_for_attempt( $user_id );

		if ( empty( $question_ids ) ) {
			return new WP_Error(
				'ppq_no_questions',
				__( 'This quiz has no questions configured.', 'pressprimer-quiz' )
			);
		}

		// Build questions JSON with revision IDs
		$questions_data = [];
		foreach ( $question_ids as $index => $question_id ) {
			$question = PressPrimer_Quiz_Question::get( $question_id );
			if ( ! $question || $question->deleted_at || ! $question->current_revision_id ) {
				continue;
			}

			$questions_data[] = [
				'revision_id' => $question->current_revision_id,
				'order'       => $index + 1,
			];
		}

		if ( empty( $questions_data ) ) {
			return new WP_Error(
				'ppq_no_valid_questions',
				__( 'No valid questions found for this quiz.', 'pressprimer-quiz' )
			);
		}

		// Build meta data including any integration context
		$meta = [];
		if ( ! empty( $GLOBALS['pressprimer_quiz_context'] ) && is_array( $GLOBALS['pressprimer_quiz_context'] ) ) {
			$meta = $GLOBALS['pressprimer_quiz_context'];
			unset( $GLOBALS['pressprimer_quiz_context'] );
		}

		// Create attempt
		$attempt_data = [
			'uuid'             => wp_generate_uuid4(),
			'quiz_id'          => $quiz_id,
			'user_id'          => $user_id,
			'guest_email'      => null,
			'guest_token'      => null,
			'source_url'       => $source_url ?: null,
			'is_practice'      => $quiz->is_practice ? 1 : 0,
			'status'           => 'in_progress',
			'current_position' => 0,
			'questions_json'   => wp_json_encode( $questions_data ),
			'meta_json'        => ! empty( $meta ) ? wp_json_encode( $meta ) : null,
			'started_at'       => current_time( 'mysql' ),
		];

		$attempt_id = static::create( $attempt_data );

		if ( is_wp_error( $attempt_id ) ) {
			return $attempt_id;
		}

		// Create attempt items for each question
		global $wpdb;
		$items_table = $wpdb->prefix . 'ppq_attempt_items';

		foreach ( $questions_data as $question_data ) {
			$item_data = [
				'attempt_id'            => $attempt_id,
				'question_revision_id'  => $question_data['revision_id'],
				'order_index'           => $question_data['order'],
				'selected_answers_json' => '[]',
			];
			$formats   = [ '%d', '%d', '%d', '%s' ];

			// Generate answer_order_json when the quiz randomizes answer order
			// or when a max_answers_per_question cap forces a per-attempt subset.
			// Both paths route through generate_answer_order, which handles the
			// "all correct answers always shown" rule and falls back to a full
			// shuffled range when the cap is null or larger than the question.
			if ( $quiz->randomize_answers || ! empty( $quiz->max_answers_per_question ) ) {
				$answer_order = static::generate_answer_order(
					$question_data['revision_id'],
					empty( $quiz->max_answers_per_question ) ? null : (int) $quiz->max_answers_per_question
				);
				if ( $answer_order ) {
					$item_data['answer_order_json'] = $answer_order;
					$formats[]                      = '%s';
				}
			}

			$result = $wpdb->insert( $items_table, $item_data, $formats );

			// Check for insert error
			if ( false === $result ) {
				// Delete the attempt we just created since items failed
				$wpdb->delete(
					static::get_full_table_name(),
					[ 'id' => $attempt_id ],
					[ '%d' ]
				);

				return new WP_Error(
					'ppq_item_creation_failed',
					sprintf(
						/* translators: %s: database error message */
						__( 'Failed to create quiz questions: %s', 'pressprimer-quiz' ),
						$wpdb->last_error
					)
				);
			}
		}

		// Load and return the attempt object
		$attempt = static::get( $attempt_id );

		if ( $attempt ) {
			/**
			 * Fires after a quiz attempt is started.
			 *
			 * @since 2.0.0
			 *
			 * @param PressPrimer_Quiz_Attempt $attempt The attempt object.
			 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
			 */
			do_action( 'pressprimer_quiz_attempt_started', $attempt, $quiz );
		}

		return $attempt;
	}

	/**
	 * Whether a visitor may start a quiz under its access mode
	 *
	 * The landing page hides its Start button for these cases; this is the
	 * server-side rule (Amendment A8). A login-required quiz refuses guests,
	 * and a guest-required quiz needs a valid email. The messages match the
	 * landing page's.
	 *
	 * @since 3.2.0
	 *
	 * @param PressPrimer_Quiz_Quiz $quiz      The quiz.
	 * @param bool                  $logged_in Whether the visitor is logged in.
	 * @param string                $email     The guest's email ('' for none).
	 * @return true|WP_Error True when allowed.
	 */
	public static function check_guest_access( $quiz, $logged_in, $email = '' ) {
		if ( $logged_in ) {
			return true;
		}

		if ( 'login_required' === $quiz->get_effective_access_mode() ) {
			return new WP_Error(
				'ppq_login_required',
				__( 'Please log in to take this quiz.', 'pressprimer-quiz' )
			);
		}

		if ( $quiz->is_guest_email_required() ) {
			$email = sanitize_email( $email );

			if ( '' === $email || ! is_email( $email ) ) {
				return new WP_Error(
					'ppq_guest_email_required',
					__( 'Please enter a valid email address.', 'pressprimer-quiz' )
				);
			}
		}

		return true;
	}

	/**
	 * Create attempt for guest
	 *
	 * Creates attempt with guest email and secure token.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $quiz_id      Quiz ID.
	 * @param string $email        Guest email address.
	 * @param string $source_url   Optional. URL of the page where the quiz was started.
	 * @param array  $consent_args Optional. Guest marketing-consent fields to record on the new
	 *                             attempt: { guest_consent: 1|0|null, guest_consent_at: ?string }.
	 *                             Applied only when a new attempt is created (a resumed in-progress
	 *                             attempt keeps its original consent — consent is captured once).
	 * @return int|WP_Error Attempt ID on success, WP_Error on failure.
	 */
	public static function create_for_guest( int $quiz_id, string $email, string $source_url = '', array $consent_args = array() ) {
		// Validate email only if provided (email is optional for guests)
		$email = sanitize_email( $email );
		if ( ! empty( $email ) && ! is_email( $email ) ) {
			return new WP_Error(
				'ppq_invalid_email',
				__( 'Please provide a valid email address.', 'pressprimer-quiz' )
			);
		}

		// Load quiz
		$quiz = PressPrimer_Quiz_Quiz::get( $quiz_id );
		if ( ! $quiz ) {
			return new WP_Error(
				'ppq_quiz_not_found',
				__( 'Quiz not found.', 'pressprimer-quiz' )
			);
		}

		// Check quiz is published
		if ( 'published' !== $quiz->status ) {
			return new WP_Error(
				'ppq_quiz_not_published',
				__( 'This quiz is not available.', 'pressprimer-quiz' )
			);
		}

		// The quiz's access mode: no guests on a login-required quiz, and an
		// email on a guest-required one.
		$access = static::check_guest_access( $quiz, false, $email );
		if ( is_wp_error( $access ) ) {
			return $access;
		}

		// Check for existing in-progress attempt
		// First check by token from cookie (in case user started without email)
		// Then check by email if provided
		$existing_in_progress = null;
		$email_backfilled     = false;

		// Check cookie for existing token
		$cookie_token = isset( $_COOKIE['pressprimer_quiz_guest_token'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['pressprimer_quiz_guest_token'] ) ) : '';

		if ( $cookie_token ) {
			$token_attempt = static::get_by_token( $cookie_token );
			if ( $token_attempt && (int) $token_attempt->quiz_id === $quiz_id && 'in_progress' === $token_attempt->status ) {
				$existing_in_progress = $token_attempt;

				// If user is now providing email and old attempt didn't have one, update it
				if ( ! empty( $email ) && empty( $existing_in_progress->guest_email ) ) {
					$existing_in_progress->guest_email = $email;
					$existing_in_progress->save();
					$email_backfilled = true;
				}
			}
		}

		// If no attempt found by token, check by email
		if ( ! $existing_in_progress && ! empty( $email ) ) {
			$existing_in_progress = static::get_guest_in_progress( $quiz_id, $email );
		}

		// Process existing attempt if found
		if ( $existing_in_progress ) {
			// Auto-abandon stale attempts (no answers and older than 1 hour)
			$should_abandon_stale = false;
			$items                = $existing_in_progress->get_items();
			$has_any_answer       = false;

			foreach ( $items as $item ) {
				if ( ! empty( $item->get_selected_answers() ) ) {
					$has_any_answer = true;
					break;
				}
			}

			if ( ! $has_any_answer ) {
				$started_timestamp = PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $existing_in_progress->started_at );
				$one_hour_ago      = time() - 3600;
				if ( $started_timestamp < $one_hour_ago ) {
					$should_abandon_stale = true;
				}
			}

			if ( $should_abandon_stale ) {
				// Abandon stale attempt with no answers
				$existing_in_progress->status = 'abandoned';
				$existing_in_progress->save();
			} elseif ( $existing_in_progress->can_resume() ) {
				// If the attempt can be resumed, return it so the user can continue
				// Set cookie for returning guest so they can access their attempt
				if ( $existing_in_progress->guest_token ) {
					setcookie(
						'pressprimer_quiz_guest_token',
						$existing_in_progress->guest_token,
						[
							'expires'  => time() + WEEK_IN_SECONDS,
							'path'     => COOKIEPATH,
							'domain'   => COOKIE_DOMAIN,
							'secure'   => is_ssl(),
							'httponly' => true,
							'samesite' => 'Strict',
						]
					);
				}

				// The guest just supplied an email for an attempt that had none —
				// that is a capture. Fired only on the actual resume so a stale
				// attempt that gets abandoned below doesn't double-fire (the
				// replacement attempt fires on creation instead). The resumed
				// attempt keeps its original consent state, so report what is
				// stored, not what this request submitted.
				if ( $email_backfilled ) {
					/**
					 * Fires when a guest email is captured on a quiz attempt.
					 *
					 * Emitted from the single guest-capture choke point,
					 * `create_for_guest()`: once when a new guest attempt is
					 * created with a non-empty email, and once when a returning
					 * guest supplies an email for a resumed attempt that had
					 * none. Never fires for logged-in users or empty-email
					 * guest starts.
					 *
					 * @since 3.1.0
					 *
					 * @param int         $attempt_id Attempt ID.
					 * @param int         $quiz_id    Quiz ID.
					 * @param string      $email      Captured guest email.
					 * @param int|null    $consent    Marketing consent: 1 opted in, 0 declined, null not asked.
					 * @param string|null $consent_at Site-local datetime consent was given (as stored), or null.
					 */
					do_action(
						'pressprimer_quiz_guest_email_captured',
						(int) $existing_in_progress->id,
						$quiz_id,
						$email,
						null === $existing_in_progress->guest_consent ? null : (int) $existing_in_progress->guest_consent,
						empty( $existing_in_progress->guest_consent_at ) ? null : (string) $existing_in_progress->guest_consent_at
					);
				}

				return $existing_in_progress;
			} else {
				// If it can't be resumed (timed out or quiz doesn't allow resume), abandon it
				$existing_in_progress->status = 'abandoned';
				$existing_in_progress->save();
			}
		}

		// Generate questions for this attempt
		$question_ids = $quiz->get_questions_for_attempt( 0 );

		if ( empty( $question_ids ) ) {
			return new WP_Error(
				'ppq_no_questions',
				__( 'This quiz has no questions configured.', 'pressprimer-quiz' )
			);
		}

		// Build questions JSON with revision IDs
		$questions_data = [];
		foreach ( $question_ids as $index => $question_id ) {
			$question = PressPrimer_Quiz_Question::get( $question_id );
			if ( ! $question || $question->deleted_at || ! $question->current_revision_id ) {
				continue;
			}

			$questions_data[] = [
				'revision_id' => $question->current_revision_id,
				'order'       => $index + 1,
			];
		}

		if ( empty( $questions_data ) ) {
			return new WP_Error(
				'ppq_no_valid_questions',
				__( 'No valid questions found for this quiz.', 'pressprimer-quiz' )
			);
		}

		// Generate secure token (64 character random string)
		$token = bin2hex( random_bytes( 32 ) );

		// Set token expiration to 30 days from now
		$token_expires = gmdate( 'Y-m-d H:i:s', strtotime( '+30 days' ) );

		// Marketing-consent state captured at creation (tri-state). Defaults to
		// NULL ("not offered") when the caller passes nothing.
		$guest_consent    = array_key_exists( 'guest_consent', $consent_args ) ? $consent_args['guest_consent'] : null;
		$guest_consent_at = array_key_exists( 'guest_consent_at', $consent_args ) ? $consent_args['guest_consent_at'] : null;
		$guest_consent    = ( null === $guest_consent ) ? null : (int) $guest_consent;

		// Create attempt
		$attempt_data = [
			'uuid'             => wp_generate_uuid4(),
			'quiz_id'          => $quiz_id,
			'user_id'          => null,
			'guest_email'      => $email,
			'guest_token'      => $token,
			'token_expires_at' => $token_expires,
			'guest_consent'    => $guest_consent,
			'guest_consent_at' => $guest_consent_at,
			'source_url'       => $source_url ?: null,
			'is_practice'      => $quiz->is_practice ? 1 : 0,
			'status'           => 'in_progress',
			'current_position' => 0,
			'questions_json'   => wp_json_encode( $questions_data ),
			'started_at'       => current_time( 'mysql' ),
		];

		$attempt_id = static::create( $attempt_data );

		if ( is_wp_error( $attempt_id ) ) {
			return $attempt_id;
		}

		// Create attempt items for each question
		global $wpdb;
		$items_table = $wpdb->prefix . 'ppq_attempt_items';

		foreach ( $questions_data as $question_data ) {
			$item_data = [
				'attempt_id'            => $attempt_id,
				'question_revision_id'  => $question_data['revision_id'],
				'order_index'           => $question_data['order'],
				'selected_answers_json' => '[]',
			];
			$formats   = [ '%d', '%d', '%d', '%s' ];

			// Generate answer_order_json when the quiz randomizes answer order
			// or when a max_answers_per_question cap forces a per-attempt subset.
			// Both paths route through generate_answer_order, which handles the
			// "all correct answers always shown" rule and falls back to a full
			// shuffled range when the cap is null or larger than the question.
			if ( $quiz->randomize_answers || ! empty( $quiz->max_answers_per_question ) ) {
				$answer_order = static::generate_answer_order(
					$question_data['revision_id'],
					empty( $quiz->max_answers_per_question ) ? null : (int) $quiz->max_answers_per_question
				);
				if ( $answer_order ) {
					$item_data['answer_order_json'] = $answer_order;
					$formats[]                      = '%s';
				}
			}

			$result = $wpdb->insert( $items_table, $item_data, $formats );

			// Check for insert error
			if ( false === $result ) {
				// Delete the attempt we just created since items failed
				$wpdb->delete(
					static::get_full_table_name(),
					[ 'id' => $attempt_id ],
					[ '%d' ]
				);

				return new WP_Error(
					'ppq_item_creation_failed',
					sprintf(
						/* translators: %s: database error message */
						__( 'Failed to create quiz questions: %s', 'pressprimer-quiz' ),
						$wpdb->last_error
					)
				);
			}
		}

		// Set guest token cookie (7 days)
		setcookie(
			'pressprimer_quiz_guest_token',
			$token,
			[
				'expires'  => time() + WEEK_IN_SECONDS,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			]
		);

		// Load and return the attempt object
		$attempt = static::get( $attempt_id );

		if ( $attempt ) {
			/**
			 * Fires after a guest quiz attempt is started.
			 *
			 * @since 2.0.0
			 *
			 * @param PressPrimer_Quiz_Attempt $attempt The attempt object.
			 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
			 */
			do_action( 'pressprimer_quiz_attempt_started', $attempt, $quiz );

			if ( ! empty( $email ) ) {
				/** This action is documented in includes/models/class-ppq-attempt.php */
				do_action(
					'pressprimer_quiz_guest_email_captured',
					(int) $attempt_id,
					$quiz_id,
					$email,
					$guest_consent,
					empty( $guest_consent_at ) ? null : (string) $guest_consent_at
				);
			}
		}

		return $attempt;
	}

	/**
	 * Get attempt items
	 *
	 * Returns all attempt items for this attempt.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $force_refresh Force refresh from database.
	 * @return array Array of PressPrimer_Quiz_Attempt_Item objects.
	 */
	public function get_items( bool $force_refresh = false ) {
		// Return cached items if available
		if ( null !== $this->_items && ! $force_refresh ) {
			return $this->_items;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for attempt items
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}ppq_attempt_items WHERE attempt_id = %d ORDER BY order_index ASC",
				$this->id
			)
		);

		$this->_items = [];

		if ( $rows ) {
			foreach ( $rows as $row ) {
				$this->_items[] = PressPrimer_Quiz_Attempt_Item::from_row( $row );
			}
		}

		return $this->_items;
	}

	/**
	 * Get the attempt items to include in results
	 *
	 * Returns the items the student's results are built from: the correct
	 * count, category breakdown, and question review on the results page and
	 * in results emails. This is every item unless an addon removes some.
	 *
	 * @since 3.1.4
	 *
	 * @return array Array of PressPrimer_Quiz_Attempt_Item objects.
	 */
	public function get_result_items() {
		$items = $this->get_items();

		/**
		 * Filters the attempt items included in results.
		 *
		 * Lets addons leave out questions the student was never shown, such
		 * as the ones an Enterprise branching rule skipped, so the results
		 * match what the student actually answered.
		 *
		 * @since 3.1.4
		 *
		 * @param array                    $items   Array of PressPrimer_Quiz_Attempt_Item objects.
		 * @param PressPrimer_Quiz_Attempt $attempt The attempt.
		 */
		$result_items = apply_filters( 'pressprimer_quiz_attempt_result_items', $items, $this );

		return is_array( $result_items ) ? array_values( $result_items ) : $items;
	}

	/**
	 * Save answer for a question
	 *
	 * Saves student's selected answer(s) for a specific question.
	 * Accepts either an attempt_item_id or question_revision_id.
	 *
	 * @since 1.0.0
	 * @since 3.1.4 Leaves the stored confidence rating unchanged when no
	 *              rating is passed, so saving an answer no longer clears it.
	 *
	 * @param int           $item_or_revision_id Attempt item ID or question revision ID.
	 * @param array         $selected_answers    Array of selected answer indices.
	 * @param int|bool|null $confidence          Optional. Confidence rating (1 low, 2 medium,
	 *                                           3 high). Null leaves the stored rating
	 *                                           unchanged; update_confidence() clears it.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function save_answer( int $item_or_revision_id, array $selected_answers, $confidence = null ) {
		$save_confidence = null !== $confidence;

		// v3.1 three-level confidence: 1 low, 2 medium, 3 high, NULL not
		// captured. Legacy boolean callers are normalized (true was the
		// binary "confident" checkbox, which the value migration maps to
		// high; false meant the default unchecked state, now "not captured").
		if ( true === $confidence ) {
			$confidence = 3;
		}
		$confidence = in_array( (int) $confidence, [ 1, 2, 3 ], true ) ? (int) $confidence : null;
		// Validate attempt is in progress
		if ( 'in_progress' !== $this->status ) {
			return new WP_Error(
				'ppq_attempt_completed',
				__( 'This attempt has already been submitted.', 'pressprimer-quiz' )
			);
		}

		global $wpdb;
		$items_table = $wpdb->prefix . 'ppq_attempt_items';

		// First, try to find by attempt_item_id (this is what the frontend sends)
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$items_table} WHERE id = %d AND attempt_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$item_or_revision_id,
				$this->id
			)
		);

		// If not found by item ID, try by question_revision_id (backwards compatibility)
		if ( ! $existing ) {
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$items_table} WHERE attempt_id = %d AND question_revision_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$this->id,
					$item_or_revision_id
				)
			);
		}

		if ( ! $existing ) {
			return new WP_Error(
				'ppq_invalid_question',
				__( 'This question is not part of this quiz attempt.', 'pressprimer-quiz' )
			);
		}

		// Block answer changes for already-checked items in tutorial mode.
		if ( $this->is_checked_item_locked( $existing ) ) {
			return new WP_Error(
				'ppq_answer_locked',
				__( 'This answer has already been checked and cannot be changed.', 'pressprimer-quiz' )
			);
		}

		$answer_data = [
			'selected_answers_json' => wp_json_encode( $selected_answers ),
			'last_answer_at'        => current_time( 'mysql' ),
		];
		$formats     = [ '%s', '%s' ];

		if ( $save_confidence ) {
			$answer_data['confidence'] = $confidence;
			$formats[]                 = null === $confidence ? null : '%d';
		}

		// Update the existing item
		$wpdb->update(
			$items_table,
			$answer_data,
			[ 'id' => $existing->id ],
			$formats,
			[ '%d' ]
		);

		// Clear cached items
		$this->_items = null;

		return true;
	}

	/**
	 * Update confidence only for an attempt item
	 *
	 * Updates just the confidence value without changing the answer.
	 *
	 * @since 1.0.0
	 *
	 * @param int           $item_id    Attempt item ID.
	 * @param int|bool|null $confidence Confidence value (1-3, null to clear;
	 *                                  legacy booleans are normalized).
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function update_confidence( int $item_id, $confidence ) {
		if ( true === $confidence ) {
			$confidence = 3;
		}
		$confidence = in_array( (int) $confidence, [ 1, 2, 3 ], true ) ? (int) $confidence : null;
		// Validate attempt is in progress
		if ( 'in_progress' !== $this->status ) {
			return new WP_Error(
				'ppq_attempt_completed',
				__( 'This attempt has already been submitted.', 'pressprimer-quiz' )
			);
		}

		global $wpdb;
		$items_table = $wpdb->prefix . 'ppq_attempt_items';

		// Verify the item belongs to this attempt
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$items_table} WHERE id = %d AND attempt_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$item_id,
				$this->id
			)
		);

		if ( ! $existing ) {
			return new WP_Error(
				'ppq_invalid_item',
				__( 'This question is not part of this quiz attempt.', 'pressprimer-quiz' )
			);
		}

		// Checking an answer also locks its rating: the rating at check time
		// is the captured value (v3.1 feature 003 FR-005).
		if ( $this->is_checked_item_locked( $existing ) ) {
			return new WP_Error(
				'ppq_confidence_locked',
				__( 'This answer has already been checked, so its confidence rating cannot be changed.', 'pressprimer-quiz' )
			);
		}

		// Update confidence (1-3, or NULL to clear)
		$wpdb->update(
			$items_table,
			[ 'confidence' => $confidence ],
			[ 'id' => $item_id ],
			[ null === $confidence ? null : '%d' ],
			[ '%d' ]
		);

		// Clear cached items
		$this->_items = null;

		return true;
	}

	/**
	 * Whether an attempt item's checked answer is locked
	 *
	 * Checking an answer locks it and its confidence rating in tutorial-mode
	 * quizzes and in practice attempts, which run tutorial-style whatever
	 * the quiz's stored mode.
	 *
	 * @since 3.1.4
	 *
	 * @param object $item Attempt item row.
	 * @return bool True when the item was checked and can no longer change.
	 */
	private function is_checked_item_locked( $item ) {
		if ( empty( $item->answer_checked_at ) ) {
			return false;
		}

		if ( ! empty( $this->is_practice ) ) {
			return true;
		}

		$quiz = $this->get_quiz();

		return $quiz && 'tutorial' === $quiz->mode;
	}

	/**
	 * Submit attempt
	 *
	 * Finalizes attempt, calculates score, and marks as submitted.
	 *
	 * @since 1.0.0
	 *
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function submit() {
		// Validate attempt is in progress
		if ( 'in_progress' !== $this->status ) {
			return new WP_Error(
				'ppq_attempt_already_submitted',
				__( 'This attempt has already been submitted.', 'pressprimer-quiz' )
			);
		}

		// Note: We don't check is_timed_out() here because we want to allow
		// submission even if time has expired - this saves the user's answers.
		// The timeout check is enforced when resuming attempts or saving new answers.

		// Calculate elapsed time using WordPress timezone-aware functions
		// started_at is stored in WordPress local time via current_time('mysql')
		$started_timestamp = PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $this->started_at );
		$now               = time(); // UTC timestamp
		$elapsed_seconds   = $now - $started_timestamp;
		$elapsed_ms        = $elapsed_seconds * 1000;

		// Score the attempt - this updates scores in the database
		$scoring_result = $this->score_attempt();

		if ( is_wp_error( $scoring_result ) ) {
			return $scoring_result;
		}

		// Reload from database to get values written by score_attempt() (the
		// scoring service updates the row directly), so the save() below does
		// not overwrite them with this instance's stale values. ma_scoring_mode
		// must be carried over too, or the resolved scoring mode is lost.
		$refreshed = static::get( $this->id );
		if ( $refreshed ) {
			$this->score_points    = $refreshed->score_points;
			$this->max_points      = $refreshed->max_points;
			$this->score_percent   = $refreshed->score_percent;
			$this->passed          = $refreshed->passed;
			$this->ma_scoring_mode = $refreshed->ma_scoring_mode;
		}

		// Get quiz to check passing percentage
		$quiz   = $this->get_quiz();
		$passed = $this->score_percent >= $quiz->pass_percent ? 1 : 0;

		// Update attempt
		$this->status      = 'submitted';
		$this->finished_at = current_time( 'mysql' );
		$this->elapsed_ms  = $elapsed_ms;
		$this->passed      = $passed;

		$result = $this->save();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		/**
		 * Fires after a quiz attempt is submitted.
		 *
		 * @since 1.0.0
		 *
		 * @param PressPrimer_Quiz_Attempt $attempt The submitted attempt object.
		 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
		 */
		do_action( 'pressprimer_quiz_attempt_submitted', $this, $quiz );

		/**
		 * Fires when a user completes a quiz (pass or fail).
		 *
		 * @since 1.0.0
		 *
		 * @param PressPrimer_Quiz_Attempt $attempt The submitted attempt object.
		 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
		 */
		do_action( 'pressprimer_quiz_quiz_completed', $this, $quiz );

		// Fire pass/fail specific hooks
		if ( $passed ) {
			/**
			 * Fires when a user passes a quiz.
			 *
			 * @since 1.0.0
			 *
			 * @param PressPrimer_Quiz_Attempt $attempt The submitted attempt object.
			 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
			 */
			do_action( 'pressprimer_quiz_quiz_passed', $this, $quiz );
		} else {
			/**
			 * Fires when a user fails a quiz.
			 *
			 * @since 1.0.0
			 *
			 * @param PressPrimer_Quiz_Attempt $attempt The submitted attempt object.
			 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
			 */
			do_action( 'pressprimer_quiz_quiz_failed', $this, $quiz );
		}

		return true;
	}

	/**
	 * Score attempt
	 *
	 * Calculates score for all questions using the scoring service.
	 *
	 * @since 1.0.0
	 *
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function score_attempt() {
		$scoring_service = PressPrimer_Quiz_Scoring_Service::instance();
		$result          = $scoring_service->calculate_attempt_score( $this->id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Scores are already updated by the service
		return true;
	}

	/**
	 * Check if attempt has timed out
	 *
	 * Compares elapsed time to quiz time limit.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if timed out, false otherwise.
	 */
	public function is_timed_out() {
		$quiz = $this->get_quiz();

		// No time limit
		if ( ! $quiz || ! $quiz->time_limit_seconds ) {
			return false;
		}

		// Already submitted
		if ( 'in_progress' !== $this->status ) {
			return false;
		}

		// Calculate elapsed time using WordPress timezone-aware functions
		// started_at is stored in WordPress local time via current_time('mysql')
		$started_timestamp = PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $this->started_at );
		$now               = time(); // UTC timestamp
		$elapsed_seconds   = $now - $started_timestamp;

		// 30 second grace period for network latency
		$grace_period = 30;

		return $elapsed_seconds > ( $quiz->time_limit_seconds + $grace_period );
	}

	/**
	 * Check if attempt can be resumed
	 *
	 * Determines if user can continue this attempt.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if resumable, false otherwise.
	 */
	public function can_resume() {
		// Must be in progress
		if ( 'in_progress' !== $this->status ) {
			return false;
		}

		// Check quiz allows resume
		$quiz = $this->get_quiz();
		if ( ! $quiz || ! $quiz->allow_resume ) {
			return false;
		}

		// Check if timed out
		if ( $this->is_timed_out() ) {
			return false;
		}

		return true;
	}

	/**
	 * Get quiz for this attempt
	 *
	 * @since 1.0.0
	 *
	 * @return PressPrimer_Quiz_Quiz|null Quiz object or null.
	 */
	public function get_quiz() {
		if ( null === $this->_quiz ) {
			$this->_quiz = PressPrimer_Quiz_Quiz::get( $this->quiz_id );
		}

		return $this->_quiz;
	}

	/**
	 * Whether the guest gave marketing consent on this attempt.
	 *
	 * Strict by design: only a recorded value of 1 counts as consent. A 0
	 * (offered and declined) and NULL (never offered, or a pre-3.0 attempt)
	 * both return false. This is the documented contract downstream marketing
	 * integrations (e.g. School's WP Fusion sync) gate on — "no consent, no
	 * sync" (feature 007, FR-004).
	 *
	 * @since 3.0.0
	 *
	 * @return bool True only when guest_consent is 1.
	 */
	public function has_marketing_consent(): bool {
		return 1 === (int) $this->guest_consent;
	}

	/**
	 * The timestamp marketing consent was recorded, if any.
	 *
	 * @since 3.0.0
	 *
	 * @return string|null DATETIME string when consent was given, otherwise null.
	 */
	public function get_consent_timestamp(): ?string {
		if ( empty( $this->guest_consent_at ) ) {
			return null;
		}

		return (string) $this->guest_consent_at;
	}

	/**
	 * Get all meta data for this attempt
	 *
	 * @since 2.0.0
	 *
	 * @return array Meta data as associative array.
	 */
	public function get_all_meta() {
		if ( empty( $this->meta_json ) ) {
			return array();
		}

		$meta = json_decode( $this->meta_json, true );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Get a specific meta value
	 *
	 * @since 2.0.0
	 *
	 * @param string $key     Meta key.
	 * @param mixed  $default Default value if key doesn't exist.
	 * @return mixed Meta value or default.
	 */
	public function get_meta( $key, $default = null ) {
		$meta = $this->get_all_meta();
		return isset( $meta[ $key ] ) ? $meta[ $key ] : $default;
	}

	/**
	 * Set a meta value
	 *
	 * Note: This only updates the object. Call save() to persist.
	 *
	 * @since 2.0.0
	 *
	 * @param string $key   Meta key.
	 * @param mixed  $value Meta value (must be JSON serializable).
	 * @return $this For chaining.
	 */
	public function set_meta( $key, $value ) {
		$meta            = $this->get_all_meta();
		$meta[ $key ]    = $value;
		$this->meta_json = wp_json_encode( $meta );
		return $this;
	}

	/**
	 * Check if attempt is marked as late
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if late, false otherwise.
	 */
	public function is_late() {
		return (bool) $this->get_meta( 'is_late', false );
	}

	/**
	 * Mark attempt as late
	 *
	 * Note: This only updates the object. Call save() to persist.
	 *
	 * @since 2.0.0
	 *
	 * @param bool $is_late Whether the attempt is late.
	 * @return $this For chaining.
	 */
	public function mark_as_late( $is_late = true ) {
		return $this->set_meta( 'is_late', $is_late );
	}

	/**
	 * Get user's attempts for a quiz
	 *
	 * @since 1.0.0
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 * @return array Array of PressPrimer_Quiz_Attempt objects.
	 */
	public static function get_user_attempts( int $quiz_id, int $user_id ) {
		global $wpdb;
		$table = static::get_full_table_name();

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE quiz_id = %d AND user_id = %d ORDER BY started_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$quiz_id,
				$user_id
			)
		);

		$attempts = [];
		if ( $rows ) {
			foreach ( $rows as $row ) {
				$attempts[] = static::from_row( $row );
			}
		}

		return $attempts;
	}

	/**
	 * Get user's in-progress attempt for a quiz
	 *
	 * @since 1.0.0
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 * @return PressPrimer_Quiz_Attempt|null Attempt object or null.
	 */
	public static function get_user_in_progress( int $quiz_id, int $user_id ) {
		global $wpdb;
		$table = static::get_full_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE quiz_id = %d AND user_id = %d AND status = 'in_progress' ORDER BY started_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$quiz_id,
				$user_id
			)
		);

		return $row ? static::from_row( $row ) : null;
	}

	/**
	 * Get last user attempt for a quiz
	 *
	 * @since 1.0.0
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 * @return PressPrimer_Quiz_Attempt|null Attempt object or null.
	 */
	public static function get_last_user_attempt( int $quiz_id, int $user_id ) {
		global $wpdb;
		$table = static::get_full_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE quiz_id = %d AND user_id = %d AND status = 'submitted' ORDER BY finished_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$quiz_id,
				$user_id
			)
		);

		return $row ? static::from_row( $row ) : null;
	}

	/**
	 * Get user's best submitted attempt for a quiz
	 *
	 * Returns the submitted attempt with the highest score_percent
	 * for a given user and quiz. Includes the curved_score field.
	 *
	 * @since 2.2.0
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id User ID.
	 * @return PressPrimer_Quiz_Attempt|null Attempt object or null.
	 */
	public static function get_user_best_attempt( int $quiz_id, int $user_id ) {
		global $wpdb;
		$table = static::get_full_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for best attempt
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE quiz_id = %d AND user_id = %d AND status = 'submitted' ORDER BY score_percent DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$quiz_id,
				$user_id
			)
		);

		return $row ? static::from_row( $row ) : null;
	}

	/**
	 * Get guest's in-progress attempt for a quiz
	 *
	 * @since 1.0.0
	 *
	 * @param int    $quiz_id Quiz ID.
	 * @param string $email Guest email.
	 * @return PressPrimer_Quiz_Attempt|null Attempt object or null.
	 */
	public static function get_guest_in_progress( int $quiz_id, string $email ) {
		global $wpdb;
		$table = static::get_full_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE quiz_id = %d AND guest_email = %s AND status = 'in_progress' ORDER BY started_at DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$quiz_id,
				$email
			)
		);

		return $row ? static::from_row( $row ) : null;
	}

	/**
	 * Get attempt by guest token
	 *
	 * @since 1.0.0
	 *
	 * @param string $token Guest token.
	 * @return PressPrimer_Quiz_Attempt|null Attempt object or null.
	 */
	public static function get_by_token( string $token ) {
		global $wpdb;
		$table = static::get_full_table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE guest_token = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$token
			)
		);

		return $row ? static::from_row( $row ) : null;
	}

	/**
	 * Check if guest token is expired
	 *
	 * @since 1.0.0
	 *
	 * @return bool True if token is expired, false otherwise.
	 */
	public function is_token_expired() {
		// Logged-in users don't have token expiration
		if ( $this->user_id ) {
			return false;
		}

		// No expiration date set
		if ( ! $this->token_expires_at ) {
			return false;
		}

		// Check if current time is past expiration. token_expires_at is stored
		// in UTC (written with gmdate()), so strtotime() — which parses it as
		// UTC — yields the real expiry instant; compare against time(), not
		// current_time( 'timestamp' ), which is shifted by the site offset.
		$now     = time();
		$expires = strtotime( $this->token_expires_at );

		return $now > $expires;
	}

	/**
	 * Get results URL for this attempt
	 *
	 * Returns a URL that can be used to view results for this attempt.
	 * For guests, includes the secure token. For logged-in users, uses attempt ID.
	 *
	 * @since 1.0.0
	 *
	 * @param string $base_url Optional base URL. Defaults to current page.
	 * @return string Results URL.
	 */
	public function get_results_url( $base_url = '' ) {
		// Use home URL as fallback
		if ( empty( $base_url ) ) {
			$base_url = home_url( '/' );
		}

		// For logged-in users, use attempt ID
		if ( $this->user_id ) {
			return add_query_arg( 'attempt', $this->id, $base_url );
		}

		// For guests, use secure token
		if ( $this->guest_token ) {
			return add_query_arg(
				[
					'attempt' => $this->id,
					'token'   => $this->guest_token,
				],
				$base_url
			);
		}

		// Fallback to attempt ID only
		return add_query_arg( 'attempt', $this->id, $base_url );
	}

	/**
	 * Regenerate guest token with new expiration
	 *
	 * Useful for extending access to results.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True on success, false on failure.
	 */
	public function regenerate_token() {
		// Only for guest attempts
		if ( $this->user_id ) {
			return false;
		}

		// Generate new token
		$this->guest_token      = bin2hex( random_bytes( 32 ) );
		$this->token_expires_at = gmdate( 'Y-m-d H:i:s', strtotime( '+30 days' ) );

		return $this->save();
	}

	/**
	 * Generate randomized answer order for a question
	 *
	 * Creates a shuffled array of answer indices to use for display order.
	 * When $max_answers is set and the question has more answers than the
	 * cap, the returned array is a subset: every correct answer is always
	 * included, and distractors are randomly sampled to fill up to the cap.
	 * The combined subset is then shuffled.
	 *
	 * Edge cases:
	 * - $max_answers null or >= total: full range shuffled (existing behavior).
	 * - correct_count >= $max_answers: all correct answers shown, no
	 *   distractors. The subset length exceeds the cap because the spec
	 *   forbids hiding a correct answer.
	 * - Fewer than 2 total answers: returns null (nothing to randomize).
	 *
	 * @since 1.0.0
	 * @since 2.3.0 Added $max_answers parameter for random distractor subsets.
	 *
	 * @param int      $revision_id Question revision ID.
	 * @param int|null $max_answers Optional. Maximum answers to include in the
	 *                               subset. NULL means use the full range.
	 * @return string|null JSON-encoded answer order, or null if not applicable.
	 */
	private static function generate_answer_order( int $revision_id, $max_answers = null ) {
		$revision = PressPrimer_Quiz_Question_Revision::get( $revision_id );
		if ( ! $revision ) {
			return null;
		}

		$answers = $revision->get_answers();
		if ( empty( $answers ) || count( $answers ) < 2 ) {
			return null;
		}

		$total_answers = count( $answers );
		$cap           = ( null === $max_answers ) ? null : (int) $max_answers;

		// No cap, or cap covers everything: full range shuffled.
		if ( null === $cap || $cap >= $total_answers ) {
			$order = range( 0, $total_answers - 1 );
			shuffle( $order );
			return wp_json_encode( $order );
		}

		// Build correct vs distractor index buckets.
		$correct_indices    = array();
		$distractor_indices = array();
		foreach ( $answers as $index => $answer ) {
			if ( ! empty( $answer['is_correct'] ) ) {
				$correct_indices[] = (int) $index;
			} else {
				$distractor_indices[] = (int) $index;
			}
		}

		$correct_count = count( $correct_indices );

		// If the question has at least as many correct answers as the cap,
		// show all corrects and skip distractors. The subset may exceed the
		// cap; the spec forbids hiding a correct answer.
		if ( $correct_count >= $cap ) {
			shuffle( $correct_indices );
			return wp_json_encode( $correct_indices );
		}

		// Sample the distractors needed to reach the cap.
		$distractors_needed = $cap - $correct_count;
		shuffle( $distractor_indices );
		$sampled_distractors = array_slice( $distractor_indices, 0, $distractors_needed );

		// Combine corrects + sampled distractors, then shuffle the union.
		$subset = array_merge( $correct_indices, $sampled_distractors );
		shuffle( $subset );

		return wp_json_encode( $subset );
	}

	/**
	 * Delete attempt
	 *
	 * Removes the attempt record with hook for addons.
	 *
	 * @since 2.0.0
	 *
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public function delete() {
		// Capture attempt data before deletion for the hook.
		$attempt_id = $this->id;
		$quiz_id    = $this->quiz_id;
		$user_id    = $this->user_id;

		$result = parent::delete();

		// Fire action hook for addons (e.g., audit logging).
		if ( true === $result ) {
			/**
			 * Fires after a quiz attempt is deleted.
			 *
			 * @since 2.0.0
			 *
			 * @param int $attempt_id The attempt ID.
			 * @param int $quiz_id    The quiz ID.
			 * @param int $user_id    The user ID (may be null for guests).
			 */
			do_action( 'pressprimer_quiz_attempt_deleted', $attempt_id, $quiz_id, $user_id );
		}

		return $result;
	}
}
