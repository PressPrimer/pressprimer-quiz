<?php
/**
 * Quiz Renderer
 *
 * Handles rendering of quiz landing pages and quiz interfaces.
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
 * Quiz Renderer class
 *
 * Renders quiz landing pages, quiz interfaces, and manages
 * the quiz-taking experience.
 *
 * @since 1.0.0
 */
class PressPrimer_Quiz_Quiz_Renderer {

	/**
	 * Current quiz being rendered.
	 *
	 * @var PressPrimer_Quiz_Quiz|null
	 */
	private $current_quiz = null;

	/**
	 * Get allowed HTML tags for quiz question output.
	 *
	 * Returns an array of allowed HTML tags and attributes for use with wp_kses().
	 * Extends wp_kses_post allowed tags to include form elements required for quizzes.
	 *
	 * @since 1.0.0
	 *
	 * @return array Allowed HTML tags and attributes.
	 */
	private function get_question_allowed_html() {
		// Start with post kses allowed tags.
		$allowed = wp_kses_allowed_html( 'post' );

		// Add form elements required for quiz functionality.
		$allowed['input'] = [
			'type'     => true,
			'id'       => true,
			'name'     => true,
			'value'    => true,
			'class'    => true,
			'checked'  => true,
			'data-*'   => true,
			'aria-*'   => true,
			'disabled' => true,
			'readonly' => true,
			'required' => true,
			'tabindex' => true,
		];

		$allowed['label'] = [
			'for'      => true,
			'class'    => true,
			'id'       => true,
			'data-*'   => true,
			'aria-*'   => true,
			'tabindex' => true,
		];

		$allowed['button'] = [
			'type'     => true,
			'class'    => true,
			'id'       => true,
			'name'     => true,
			'value'    => true,
			'disabled' => true,
			'data-*'   => true,
			'aria-*'   => true,
			'tabindex' => true,
		];

		// Ensure div and span have data attributes and style.
		// Note: We add to existing arrays to preserve defaults from wp_kses_allowed_html('post').
		if ( ! isset( $allowed['div'] ) ) {
			$allowed['div'] = [];
		}
		$allowed['div']['data-*']   = true;
		$allowed['div']['aria-*']   = true;
		$allowed['div']['tabindex'] = true;
		$allowed['div']['style']    = true;

		if ( ! isset( $allowed['span'] ) ) {
			$allowed['span'] = [];
		}
		$allowed['span']['data-*']   = true;
		$allowed['span']['aria-*']   = true;
		$allowed['span']['tabindex'] = true;
		$allowed['span']['style']    = true;

		return $allowed;
	}

	/**
	 * Conditionally enqueue the math (KaTeX) assets for a block of rendered HTML.
	 *
	 * Loads nothing unless math notation is enabled site-wide AND the given HTML
	 * actually contains math delimiters, so quizzes without math add no assets.
	 *
	 * @since 3.0.0
	 *
	 * @param string $html Rendered HTML to scan for math notation.
	 */
	private function maybe_enqueue_math( $html ) {
		if ( pressprimer_quiz_math_enabled() && PressPrimer_Quiz_Helpers::content_has_math( $html ) ) {
			pressprimer_quiz_enqueue_math_assets();
		}
	}

	/**
	 * Get default display options for Start page
	 *
	 * Retained for backward compatibility with any third-party caller that
	 * builds its own display array. The shortcode and renderer now resolve
	 * display values via PressPrimer_Quiz_Quiz::resolve_all_display_options()
	 * which returns all 15 keys.
	 *
	 * @since 2.1.0
	 * @deprecated 2.3.0 Use $quiz->resolve_all_display_options() instead.
	 *
	 * @return array Default display options.
	 */
	private function get_default_start_display_options() {
		return [
			'show_description'     => true,
			'show_question_count'  => true,
			'show_quiz_type'       => true,
			'show_time_limit'      => true,
			'show_pass_percentage' => true,
			'show_attempt_count'   => true,
			'show_attempt_history' => true,
		];
	}

	/**
	 * Check if meta section should be shown
	 *
	 * Returns true if any meta item should be displayed based on
	 * display options and quiz settings.
	 *
	 * @since 2.1.0
	 *
	 * @param PressPrimer_Quiz_Quiz $quiz    Quiz object.
	 * @param array                 $display Display options.
	 * @return bool True if meta section should be shown.
	 */
	private function should_show_meta( $quiz, $display ) {
		// Show meta if quiz type should display.
		if ( $display['show_quiz_type'] ) {
			return true;
		}

		// Show meta if question count should display.
		if ( $display['show_question_count'] ) {
			return true;
		}

		// Show meta if time limit should display and quiz has time limit.
		// Practice quizzes never advertise a time limit — it is waived at
		// delivery (v3.1 feature 001).
		if ( $display['show_time_limit'] && $quiz->time_limit_seconds > 0 && ! $quiz->is_practice ) {
			return true;
		}

		// Show meta if pass percentage should display.
		if ( $display['show_pass_percentage'] ) {
			return true;
		}

		// Show meta if attempt count should display and quiz has max attempts set.
		if ( $display['show_attempt_count'] && $quiz->max_attempts > 0 && ! $quiz->is_practice ) {
			return true;
		}

		return false;
	}

	/**
	 * Render quiz landing page
	 *
	 * Displays quiz information, previous attempts, and start/resume buttons.
	 *
	 * @since 1.0.0
	 * @since 2.1.0 Added display options parameter.
	 * @since 2.3.0 Third parameter is now a sparse map of instance overrides
	 *              (block/shortcode attributes that were explicitly set). Final
	 *              display values resolve through the quiz model so LMS embeds
	 *              and explicit attributes share one resolution path.
	 *
	 * @param PressPrimer_Quiz_Quiz $quiz               Quiz object.
	 * @param bool                  $is_retake          Whether this is a retake request.
	 * @param array                 $instance_overrides Sparse map of display keys explicitly set
	 *                                                   by the block or shortcode. Keys absent here
	 *                                                   fall through to the quiz default, then to
	 *                                                   the hard-coded default.
	 * @return string Rendered HTML.
	 */
	public function render_landing( $quiz, $is_retake = false, $instance_overrides = [] ) {
		// Resolve all 15 display options using the three-tier precedence:
		// instance override > quiz default (display_settings_json) > hard default.
		$display = $quiz->resolve_all_display_options( $instance_overrides );
		// Enqueue assets
		$this->enqueue_assets( $quiz );

		$user_id      = get_current_user_id();
		$is_logged_in = $user_id > 0;

		// Check access mode
		$access_mode          = $quiz->get_effective_access_mode();
		$login_required       = 'login_required' === $access_mode && ! $is_logged_in;
		$guest_email_required = $quiz->is_guest_email_required() && ! $is_logged_in;

		// Get user's attempts
		$previous_attempts   = [];
		$in_progress_attempt = null;

		if ( $is_logged_in ) {
			$previous_attempts   = PressPrimer_Quiz_Attempt::get_user_attempts( $quiz->id, $user_id );
			$in_progress_attempt = PressPrimer_Quiz_Attempt::get_user_in_progress( $quiz->id, $user_id );

			// If this is a retake, abandon any in-progress attempt
			if ( $is_retake && $in_progress_attempt ) {
				$in_progress_attempt->status = 'abandoned';
				$in_progress_attempt->save();
				$in_progress_attempt = null;
			}

			// Auto-abandon stale in-progress attempts (no answers, older than 1 hour)
			if ( $in_progress_attempt ) {
				$items          = $in_progress_attempt->get_items();
				$has_any_answer = false;
				foreach ( $items as $item ) {
					if ( ! empty( $item->get_selected_answers() ) ) {
						$has_any_answer = true;
						break;
					}
				}

				// If no answers and started more than 1 hour ago, abandon it
				if ( ! $has_any_answer ) {
					$started_timestamp = PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $in_progress_attempt->started_at );
					$one_hour_ago      = time() - 3600;
					if ( $started_timestamp < $one_hour_ago ) {
						$in_progress_attempt->status = 'abandoned';
						$in_progress_attempt->save();
						$in_progress_attempt = null; // Clear so we don't show resume
					}
				}
			}
		}

		// Check attempt limits
		$can_start     = true;
		$limit_message = '';

		if ( $quiz->max_attempts ) {
			$submitted_count = count(
				array_filter(
					$previous_attempts,
					function ( $a ) {
						return 'submitted' === $a->status;
					}
				)
			);

			if ( $submitted_count >= $quiz->max_attempts ) {
				$can_start     = false;
				$limit_message = sprintf(
					/* translators: %d: maximum number of attempts */
					__( 'You have reached the maximum number of attempts (%d) for this quiz.', 'pressprimer-quiz' ),
					intval( $quiz->max_attempts )
				);
			}
		}

		// Check attempt delay
		if ( $can_start && $quiz->attempt_delay_minutes && ! empty( $previous_attempts ) ) {
			$last_attempt = $previous_attempts[0];
			if ( $last_attempt && 'submitted' === $last_attempt->status && $last_attempt->finished_at ) {
				$elapsed_minutes = ( time() - PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $last_attempt->finished_at ) ) / 60;
				if ( $elapsed_minutes < $quiz->attempt_delay_minutes ) {
					$can_start     = false;
					$wait_minutes  = ceil( $quiz->attempt_delay_minutes - $elapsed_minutes );
					$limit_message = sprintf(
						/* translators: %d: minutes to wait */
						_n(
							'Please wait %d minute before retaking this quiz.',
							'Please wait %d minutes before retaking this quiz.',
							$wait_minutes,
							'pressprimer-quiz'
						),
						intval( $wait_minutes )
					);
				}
			}
		}

		/**
		 * Filter whether the user can start this quiz.
		 *
		 * Allows addons to block quiz start on the landing page. Return true
		 * to allow, or a WP_Error to block (the error message is displayed
		 * as a warning notice in place of the start button).
		 *
		 * @since 2.1.0
		 *
		 * @param true|WP_Error          $can_start_result True if allowed, WP_Error to block.
		 * @param PressPrimer_Quiz_Quiz   $quiz             The quiz object.
		 */
		$can_start_result = apply_filters( 'pressprimer_quiz_can_start', true, $quiz );

		if ( $can_start && is_wp_error( $can_start_result ) ) {
			$can_start     = false;
			$limit_message = $can_start_result->get_error_message();
		}

		// Count questions
		$question_count = 0;
		if ( 'fixed' === $quiz->generation_mode ) {
			$items          = $quiz->get_items();
			$question_count = count( $items );
		} else {
			$rules = $quiz->get_rules();
			foreach ( $rules as $rule ) {
				$question_count += $rule->question_count;
			}
		}

		// If pool is enabled, show how many questions the user will actually see.
		if ( $quiz->pool_enabled && $quiz->max_questions && $quiz->max_questions < $question_count ) {
			$question_count = $quiz->max_questions;
		}

		// Get theme class
		$theme_class = PressPrimer_Quiz_Theme_Loader::get_theme_class( PressPrimer_Quiz_Theme_Loader::get_quiz_theme( $quiz ) );

		// Get display density class
		$density       = $quiz->get_effective_display_density();
		$density_class = 'condensed' === $density ? 'ppq-quiz--condensed' : '';

		// Start output buffering
		ob_start();

		?>
		<div class="ppq-quiz-landing <?php echo esc_attr( $theme_class ); ?> <?php echo esc_attr( $density_class ); ?>" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>" data-density="<?php echo esc_attr( $density ); ?>" data-context="<?php echo esc_attr( isset( $GLOBALS['pressprimer_quiz_context_token'] ) ? (string) $GLOBALS['pressprimer_quiz_context_token'] : '' ); ?>">

			<?php if ( $quiz->featured_image_id ) : ?>
				<div class="ppq-quiz-header-image">
					<?php echo wp_get_attachment_image( $quiz->featured_image_id, 'large', false, [ 'class' => 'ppq-featured-image' ] ); ?>
				</div>
			<?php endif; ?>

			<div class="ppq-quiz-content">

				<header class="ppq-quiz-header">
					<h1 class="ppq-quiz-title"><?php echo esc_html( $quiz->title ); ?><?php if ( $quiz->is_practice ) : ?>
						<span class="ppq-practice-badge"><?php esc_html_e( 'Practice', 'pressprimer-quiz' ); ?></span>
					<?php endif; ?></h1>

					<?php if ( $display['show_description'] && ! empty( $quiz->description ) ) : ?>
						<div class="ppq-quiz-description">
							<?php echo wp_kses_post( wpautop( $quiz->description ) ); ?>
						</div>
					<?php endif; ?>
				</header>

				<?php
				/**
				 * Fires before the quiz meta section on the landing page.
				 *
				 * @since 1.0.0
				 *
				 * @param PressPrimer_Quiz_Quiz $quiz The quiz object.
				 */
				do_action( 'pressprimer_quiz_before_quiz_meta', $quiz );
				?>

				<?php if ( $this->should_show_meta( $quiz, $display ) ) : ?>
				<div class="ppq-quiz-meta">
					<div class="ppq-quiz-meta-grid">

						<?php
						// Quiz mode information for tooltip.
						// translators: Quiz type labels - Fixed means same questions for everyone,
						// Random means questions are randomly selected, Adaptive adjusts difficulty.
						$mode_label   = '';
						$mode_tooltip = '';
						if ( 'fixed' === $quiz->generation_mode ) {
							$mode_label   = __( 'Fixed Quiz', 'pressprimer-quiz' );
							$mode_tooltip = __( 'All participants will receive the same questions in the same order.', 'pressprimer-quiz' );
						} elseif ( 'random' === $quiz->generation_mode ) {
							$mode_label   = __( 'Random Quiz', 'pressprimer-quiz' );
							$mode_tooltip = __( 'Questions are randomly selected from question pools each time you take the quiz.', 'pressprimer-quiz' );
						} elseif ( 'adaptive' === $quiz->generation_mode ) {
							$mode_label   = __( 'Adaptive Quiz', 'pressprimer-quiz' );
							$mode_tooltip = __( 'Question difficulty adapts based on your performance.', 'pressprimer-quiz' );
						}
						?>

						<?php if ( $display['show_quiz_type'] && $mode_label ) : ?>
							<div class="ppq-meta-item ppq-has-tooltip" title="<?php echo esc_attr( $mode_tooltip ); ?>">
								<span class="ppq-meta-icon" aria-hidden="true">●</span>
								<div class="ppq-meta-content">
									<span class="ppq-meta-label"><?php esc_html_e( 'Type', 'pressprimer-quiz' ); ?></span>
									<span class="ppq-meta-value"><?php echo esc_html( $mode_label ); ?></span>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( $display['show_question_count'] ) : ?>
						<div class="ppq-meta-item">
							<span class="ppq-meta-icon" aria-hidden="true">#</span>
							<div class="ppq-meta-content">
								<span class="ppq-meta-label"><?php esc_html_e( 'Questions', 'pressprimer-quiz' ); ?></span>
								<span class="ppq-meta-value"><?php echo esc_html( $question_count ); ?></span>
							</div>
						</div>
						<?php endif; ?>

						<?php if ( $display['show_time_limit'] && $quiz->time_limit_seconds && ! $quiz->is_practice ) : ?>
							<div class="ppq-meta-item">
								<span class="ppq-meta-icon" aria-hidden="true">⏰</span>
								<div class="ppq-meta-content">
									<span class="ppq-meta-label"><?php esc_html_e( 'Time Limit', 'pressprimer-quiz' ); ?></span>
									<span class="ppq-meta-value">
										<?php
										$minutes = floor( $quiz->time_limit_seconds / 60 );
										/* translators: %d: number of minutes for time limit */
										echo esc_html( sprintf( _n( '%d minute', '%d minutes', $minutes, 'pressprimer-quiz' ), $minutes ) );
										?>
									</span>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( $display['show_pass_percentage'] ) : ?>
						<div class="ppq-meta-item">
							<span class="ppq-meta-icon" aria-hidden="true">%</span>
							<div class="ppq-meta-content">
								<span class="ppq-meta-label"><?php esc_html_e( 'Passing Score', 'pressprimer-quiz' ); ?></span>
								<span class="ppq-meta-value"><?php echo esc_html( $quiz->pass_percent . '%' ); ?></span>
							</div>
						</div>
						<?php endif; ?>

						<?php if ( $display['show_attempt_count'] && $quiz->max_attempts && ! $quiz->is_practice ) : ?>
							<div class="ppq-meta-item">
								<span class="ppq-meta-icon" aria-hidden="true">✓</span>
								<div class="ppq-meta-content">
									<span class="ppq-meta-label"><?php esc_html_e( 'Attempts', 'pressprimer-quiz' ); ?></span>
									<span class="ppq-meta-value">
										<?php
										$submitted_count = count(
											array_filter(
												$previous_attempts,
												function ( $a ) {
													return 'submitted' === $a->status;
												}
											)
										);
										printf(
											/* translators: 1: attempts used, 2: max attempts */
											esc_html__( '%1$d of %2$d', 'pressprimer-quiz' ),
											intval( $submitted_count ),
											intval( $quiz->max_attempts )
										);
										?>
									</span>
								</div>
							</div>
						<?php endif; ?>

						<?php
						/**
						 * Fires after the default quiz meta items, inside the meta grid.
						 *
						 * Use this to add custom meta items to the quiz landing page.
						 * Each item should use the ppq-meta-item class structure.
						 *
						 * @since 1.0.0
						 *
						 * @param PressPrimer_Quiz_Quiz $quiz           The quiz object.
						 * @param int      $question_count Number of questions in the quiz.
						 */
						do_action( 'pressprimer_quiz_quiz_meta_items', $quiz, $question_count );
						?>

					</div>
				</div>
				<?php endif; ?>

				<?php
				/**
				 * Fires after the quiz meta section on the landing page.
				 *
				 * @since 1.0.0
				 *
				 * @param PressPrimer_Quiz_Quiz $quiz The quiz object.
				 */
				do_action( 'pressprimer_quiz_after_quiz_meta', $quiz );

				// Count submitted attempts for display.
				$submitted_attempts = array_filter(
					$previous_attempts,
					function ( $a ) {
						return 'submitted' === $a->status;
					}
				);
				?>

				<?php
				$total_submitted = count( $submitted_attempts );
				$initial_limit   = 5;
				?>
				<?php if ( $display['show_attempt_history'] && ! empty( $submitted_attempts ) && $is_logged_in ) : ?>
					<div class="ppq-previous-attempts" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>" data-total="<?php echo esc_attr( $total_submitted ); ?>">
						<h2 class="ppq-section-title"><?php esc_html_e( 'Your Previous Attempts', 'pressprimer-quiz' ); ?></h2>
						<div class="ppq-sr-only" aria-live="polite" id="ppq-attempts-status"></div>
						<div class="ppq-attempts-list">
							<?php
							$shown = 0;
							foreach ( $submitted_attempts as $attempt ) {
								if ( $shown >= $initial_limit ) {
									break;
								}
								++$shown;
								$this->render_attempt_row( $attempt );
							}
							?>
						</div>
						<?php if ( $total_submitted > $initial_limit ) : ?>
							<div class="ppq-attempts-footer">
								<button type="button" class="ppq-button ppq-button-secondary ppq-load-more" data-offset="<?php echo esc_attr( $initial_limit ); ?>">
									<?php
									printf(
										/* translators: %d: total number of attempts */
										esc_html__( 'Show more (%d total)', 'pressprimer-quiz' ),
										absint( $total_submitted )
									);
									?>
								</button>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="ppq-quiz-actions">

					<?php if ( ! $can_start ) : ?>
						<div class="ppq-notice ppq-notice-warning">
							<p><?php echo esc_html( $limit_message ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( $login_required ) : ?>
						<div class="ppq-login-required">
							<div class="ppq-login-required-icon" aria-hidden="true">🔒</div>
							<div class="ppq-login-required-message">
								<?php echo wp_kses_post( wpautop( $quiz->get_login_message() ) ); ?>
							</div>
							<?php
							$login_url = wp_login_url( get_permalink() );
							/**
							 * Filter the login URL shown when login is required for a quiz.
							 *
							 * Use this to customize the login URL, for example to redirect to
							 * WooCommerce, MemberPress, or another membership plugin login page.
							 *
							 * @since 2.0.0
							 *
							 * @param string                $login_url The login URL.
							 * @param PressPrimer_Quiz_Quiz $quiz      The quiz object.
							 */
							$login_url = apply_filters( 'pressprimer_quiz_login_url', $login_url, $quiz );
							?>
							<a href="<?php echo esc_url( $login_url ); ?>"
								class="ppq-button ppq-button-primary ppq-button-large ppq-login-button">
								<span class="ppq-button-icon" aria-hidden="true">🔐</span>
								<?php esc_html_e( 'Log In to Take Quiz', 'pressprimer-quiz' ); ?>
							</a>
							<?php if ( get_option( 'users_can_register' ) ) : ?>
								<?php
								$register_url = wp_registration_url();
								/**
								 * Filter the registration URL shown when login is required for a quiz.
								 *
								 * @since 2.0.0
								 *
								 * @param string                $register_url The registration URL.
								 * @param PressPrimer_Quiz_Quiz $quiz         The quiz object.
								 */
								$register_url = apply_filters( 'pressprimer_quiz_register_url', $register_url, $quiz );
								?>
								<p class="ppq-register-prompt">
									<?php
									printf(
										/* translators: %s: registration link */
										esc_html__( "Don't have an account? %s", 'pressprimer-quiz' ),
										'<a href="' . esc_url( $register_url ) . '">' . esc_html__( 'Register here', 'pressprimer-quiz' ) . '</a>'
									);
									?>
								</p>
							<?php endif; ?>
						</div>

					<?php elseif ( $in_progress_attempt && $in_progress_attempt->can_resume() ) : ?>
						<div class="ppq-notice ppq-notice-info ppq-resume-notice">
							<p>
								<?php esc_html_e( 'You have an in-progress attempt. You can resume where you left off.', 'pressprimer-quiz' ); ?>
							</p>
						</div>
						<?php
						// Build the resume URL from the CURRENT request so existing
						// query args survive (the study-session page needs its plan
						// parameter; matches the JS buildAttemptUrl behavior). The
						// stale retake flag is dropped like the JS does.
						$resume_url = remove_query_arg( 'pressprimer_quiz_retake', add_query_arg( 'attempt', $in_progress_attempt->id ) );
						?>
						<a href="<?php echo esc_url( $resume_url ); ?>"
							class="ppq-button ppq-button-primary ppq-button-large ppq-resume-button">
							<span class="ppq-button-icon" aria-hidden="true">▶️</span>
							<?php esc_html_e( 'Resume Quiz', 'pressprimer-quiz' ); ?>
						</a>
					<?php elseif ( $can_start ) : ?>

						<?php if ( ! $is_logged_in ) : ?>
							<div class="ppq-guest-email-form" data-email-required="<?php echo esc_attr( $guest_email_required ? '1' : '0' ); ?>">
								<label for="ppq-guest-email" class="ppq-form-label">
									<?php
									if ( $guest_email_required ) {
										esc_html_e( 'Email Address (Required)', 'pressprimer-quiz' );
									} else {
										esc_html_e( 'Email Address (Optional)', 'pressprimer-quiz' );
									}
									?>
								</label>
								<p class="ppq-form-help">
									<?php
									if ( $guest_email_required ) {
										esc_html_e( 'Please enter your email address to take this quiz.', 'pressprimer-quiz' );
									} else {
										esc_html_e( 'Enter your email to save your progress and receive your results.', 'pressprimer-quiz' );
									}
									?>
								</p>
								<input type="email"
										id="ppq-guest-email"
										class="ppq-input ppq-email-input"
										placeholder="<?php esc_attr_e( 'your@email.com', 'pressprimer-quiz' ); ?>"
										autocomplete="email"
										<?php echo $guest_email_required ? 'required' : ''; ?>>
								<?php
								if ( get_option( 'pressprimer_quiz_guest_consent_enabled', false ) ) :
									$consent_label = get_option( 'pressprimer_quiz_guest_consent_label', '' );
									if ( '' === trim( (string) $consent_label ) ) {
										$consent_label = __( 'Add me to the newsletter. I understand that I can unsubscribe at any time.', 'pressprimer-quiz' );
									}
									// Build the privacy link ourselves so it opens in a new
									// tab (core's get_the_privacy_policy_link() does not).
									$consent_privacy_url  = get_privacy_policy_url();
									$consent_privacy_link = '';
									if ( $consent_privacy_url ) {
										$consent_privacy_title = get_the_title( (int) get_option( 'wp_page_for_privacy_policy' ) );
										if ( '' === trim( (string) $consent_privacy_title ) ) {
											$consent_privacy_title = __( 'Privacy Policy', 'pressprimer-quiz' );
										}
										$consent_privacy_link = ' <a href="' . esc_url( $consent_privacy_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $consent_privacy_title ) . '</a>';
									}
									?>
									<div class="ppq-guest-consent">
										<input type="checkbox"
												id="ppq-guest-consent"
												class="ppq-checkbox ppq-consent-checkbox"
												value="1">
										<label for="ppq-guest-consent" class="ppq-consent-label">
											<?php
											echo esc_html( $consent_label );
											if ( $consent_privacy_link ) {
												echo wp_kses(
													$consent_privacy_link,
													array(
														'a' => array(
															'href'   => true,
															'class'  => true,
															'rel'    => true,
															'target' => true,
														),
													)
												);
											}
											?>
										</label>
									</div>
									<?php
								endif;
								?>
							</div>
						<?php endif; ?>

						<button type="button"
								class="ppq-button ppq-button-primary ppq-button-large ppq-start-quiz-button"
								data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>">
							<span class="ppq-button-icon" aria-hidden="true">🚀</span>
							<?php esc_html_e( 'Start Quiz', 'pressprimer-quiz' ); ?>
						</button>

					<?php endif; ?>

				</div>

			</div>

		</div>
		<?php

		return ob_get_clean();
	}

	/**
	 * Render quiz interface (in progress)
	 *
	 * Displays the quiz-taking interface with current question.
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return string Rendered HTML.
	 */
	public function render_quiz( $attempt ) {
		// Get quiz first for asset loading
		$quiz = $attempt->get_quiz();

		// Enqueue assets
		$this->enqueue_assets( $quiz );

		// Check if attempt is valid
		if ( 'in_progress' !== $attempt->status ) {
			return '<div class="ppq-error ppq-notice ppq-notice-error"><p>' .
				esc_html__( 'This quiz attempt is not in progress.', 'pressprimer-quiz' ) .
				'</p></div>';
		}

		// Check if timed out - auto-submit and show helpful options
		if ( $attempt->is_timed_out() ) {
			// Submit the attempt
			$submit_result = $attempt->submit();

			// Build results URL using current page as base
			$results_url = add_query_arg( 'attempt', $attempt->id, get_permalink() );

			// Build helpful message with options
			ob_start();
			?>
			<div class="ppq-quiz-content">
				<div class="ppq-notice ppq-notice-warning" style="margin-bottom: 20px;">
					<p><strong><?php esc_html_e( 'Time Expired', 'pressprimer-quiz' ); ?></strong></p>
					<p><?php esc_html_e( 'The time limit for this quiz has expired. Your quiz has been automatically submitted with your current answers.', 'pressprimer-quiz' ); ?></p>
				</div>

				<?php if ( ! is_wp_error( $submit_result ) ) : ?>
					<div class="ppq-quiz-actions" style="text-align: center;">
						<a href="<?php echo esc_url( $results_url ); ?>" class="ppq-button ppq-button-primary" style="display: inline-block; padding: 12px 24px; background: #3b82f6; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: 600;">
							<?php esc_html_e( 'View Your Results', 'pressprimer-quiz' ); ?>
						</a>
					</div>
				<?php else : ?>
					<div class="ppq-notice ppq-notice-error">
						<p><?php echo esc_html( $submit_result->get_error_message() ); ?></p>
					</div>
				<?php endif; ?>
			</div>
			<?php
			return ob_get_clean();
		}

		// Verify quiz was loaded (already loaded earlier for asset enqueuing)
		if ( ! $quiz ) {
			return '<div class="ppq-error ppq-notice ppq-notice-error"><p>' .
				esc_html__( 'Quiz not found.', 'pressprimer-quiz' ) .
				'</p></div>';
		}

		// Store current quiz for use in render_question
		$this->current_quiz = $quiz;

		// Get all attempt items
		$items = $attempt->get_items();

		if ( empty( $items ) ) {
			return '<div class="ppq-error ppq-notice ppq-notice-error"><p>' .
				esc_html__( 'No questions found for this attempt.', 'pressprimer-quiz' ) .
				'</p></div>';
		}

		// Practice attempts always deliver tutorial-style with no timer,
		// regardless of the quiz's stored mode/time limit — the stored
		// settings are never mutated (v3.1 feature 001 FR-004). The attempt
		// flag (not the quiz flag) decides, so in-progress attempts keep
		// their creation-time semantics if the quiz is toggled mid-attempt.
		$is_practice_attempt = ! empty( $attempt->is_practice );
		$effective_mode      = $is_practice_attempt ? 'tutorial' : $quiz->mode;

		// Calculate time remaining (if timed)
		$time_remaining = null;
		$time_limit     = null;
		if ( $quiz->time_limit_seconds && ! $is_practice_attempt ) {
			$time_limit = $quiz->time_limit_seconds;
			// Use timezone-aware calculation - started_at is in WordPress local time
			$started_timestamp = PressPrimer_Quiz_Helpers::local_datetime_to_timestamp( $attempt->started_at );
			$elapsed           = time() - $started_timestamp;
			$time_remaining    = max( 0, $time_limit - $elapsed );
		}

		// Get theme class
		$theme_class = PressPrimer_Quiz_Theme_Loader::get_theme_class( PressPrimer_Quiz_Theme_Loader::get_quiz_theme( $quiz ) );

		// Get display density class
		$density       = $quiz->get_effective_display_density();
		$density_class = 'condensed' === $density ? 'ppq-quiz--condensed' : '';

		// Find first unanswered question (for resume functionality)
		$first_unanswered = 0;
		foreach ( $items as $index => $item ) {
			$selected = $item->get_selected_answers();
			if ( empty( $selected ) ) {
				$first_unanswered = $index;
				break;
			}
			// If we've checked all questions and they're all answered, stay on last question
			if ( $index === count( $items ) - 1 ) {
				$first_unanswered = $index;
			}
		}

		/**
		 * Fires before the quiz interface is rendered.
		 *
		 * @since 1.0.0
		 *
		 * @param PressPrimer_Quiz_Attempt $attempt The current attempt object.
		 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
		 */
		do_action( 'pressprimer_quiz_before_quiz_interface', $attempt, $quiz );

		/**
		 * Filter extra data attributes for the quiz interface container.
		 *
		 * Allows addons (e.g., Educator) to pass additional data to the quiz JavaScript.
		 * Keys should be attribute names WITHOUT the 'data-' prefix. Values must be scalar.
		 *
		 * Example usage for assignment deadlines:
		 *   return array(
		 *       'deadline-timestamp'  => $deadline_timestamp,
		 *       'allow-late'          => $allow_late ? '1' : '0',
		 *       'auto-submit-deadline'=> '1',
		 *   );
		 *
		 * @since 2.0.0
		 *
		 * @param array                    $extra_data Empty array to add attributes to.
		 * @param PressPrimer_Quiz_Attempt $attempt    The current attempt object.
		 * @param PressPrimer_Quiz_Quiz    $quiz       The quiz object.
		 */
		$extra_data_attributes = apply_filters( 'pressprimer_quiz_interface_data_attributes', array(), $attempt, $quiz );

		// Build extra data attributes string.
		$extra_attrs_html = '';
		if ( is_array( $extra_data_attributes ) ) {
			foreach ( $extra_data_attributes as $key => $value ) {
				// Skip non-scalar values.
				if ( ! is_scalar( $value ) ) {
					continue;
				}
				// Sanitize key (letters, numbers, hyphens only).
				$key               = preg_replace( '/[^a-z0-9-]/', '', strtolower( $key ) );
				$extra_attrs_html .= ' data-' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
			}
		}

		/**
		 * Filters whether backward navigation is allowed for this quiz.
		 *
		 * Addons can override this — for example, the Enterprise addon disables
		 * backward navigation when branching rules are active.
		 *
		 * @since 2.2.0
		 *
		 * @param bool                     $allow_backward Whether backward nav is allowed.
		 * @param PressPrimer_Quiz_Quiz    $quiz           The quiz object.
		 * @param PressPrimer_Quiz_Attempt $attempt        The current attempt object.
		 */
		$allow_backward = (bool) apply_filters( 'pressprimer_quiz_allow_backward', $quiz->allow_backward, $quiz, $attempt );

		/**
		 * Filters the page mode for this quiz.
		 *
		 * Addons can override this — for example, the Enterprise addon forces
		 * paginated mode when branching rules are active.
		 *
		 * @since 2.2.0
		 *
		 * @param string                   $page_mode Page mode ('single' or 'paged').
		 * @param PressPrimer_Quiz_Quiz    $quiz      The quiz object.
		 * @param PressPrimer_Quiz_Attempt $attempt   The current attempt object.
		 */
		$page_mode = apply_filters( 'pressprimer_quiz_page_mode', $quiz->page_mode ?: 'single', $quiz, $attempt );

		// Start output buffering
		ob_start();

		?>
		<!-- Skip link for keyboard users -->
		<a href="#ppq-questions-container" class="ppq-skip-link"><?php esc_html_e( 'Skip to questions', 'pressprimer-quiz' ); ?></a>

		<div class="ppq-quiz-interface <?php echo esc_attr( $theme_class ); ?> <?php echo esc_attr( $density_class ); ?>"
			role="main"
			aria-label="<?php esc_attr_e( 'Quiz', 'pressprimer-quiz' ); ?>"
			data-attempt-id="<?php echo esc_attr( $attempt->id ); ?>"
			data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>"
			data-quiz-mode="<?php echo esc_attr( $effective_mode ); ?>"
			data-is-practice="<?php echo esc_attr( $is_practice_attempt ? '1' : '0' ); ?>"
			data-allow-skip="<?php echo esc_attr( $quiz->allow_skip ? '1' : '0' ); ?>"
			data-allow-backward="<?php echo esc_attr( $allow_backward ? '1' : '0' ); ?>"
			data-page-mode="<?php echo esc_attr( $page_mode ); ?>"
			data-questions-per-page="<?php echo esc_attr( $quiz->questions_per_page ?: 1 ); ?>"
			data-time-limit="<?php echo esc_attr( $time_limit ); ?>"
			data-time-remaining="<?php echo esc_attr( $time_remaining ); ?>"
			data-start-question="<?php echo esc_attr( $first_unanswered ); ?>"
			data-active-elapsed-ms="<?php echo esc_attr( $attempt->active_elapsed_ms ?? 0 ); ?>"
			data-density="<?php echo esc_attr( $density ); ?>"
			<?php echo $extra_attrs_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All attributes escaped in loop above. ?>>

			<?php
			/**
			 * Fires at the start of the quiz interface, inside the container.
			 *
			 * Use this to add custom content at the top of the quiz interface.
			 *
			 * @since 1.0.0
			 *
			 * @param PressPrimer_Quiz_Attempt $attempt The current attempt object.
			 * @param PressPrimer_Quiz_Quiz    $quiz    The quiz object.
			 */
			do_action( 'pressprimer_quiz_quiz_interface_start', $attempt, $quiz );
			?>

			<!-- Quiz Header -->
			<div class="ppq-quiz-interface-header">
				<div class="ppq-quiz-interface-header-content">
					<h1 class="ppq-quiz-interface-title"><?php echo esc_html( $quiz->title ); ?><?php if ( $is_practice_attempt ) : ?>
						<span class="ppq-practice-badge"><?php esc_html_e( 'Practice', 'pressprimer-quiz' ); ?></span>
					<?php endif; ?></h1>

					<?php
					$total_questions    = count( $items );
					$is_paginated       = 'paged' === $page_mode;
					$questions_per_page = max( 1, (int) $quiz->questions_per_page );
					$total_pages        = $is_paginated ? (int) ceil( $total_questions / $questions_per_page ) : $total_questions;
					$progress_label     = $is_paginated ? __( 'Page progress', 'pressprimer-quiz' ) : __( 'Question progress', 'pressprimer-quiz' );
					$sr_label           = $is_paginated ? __( 'pages', 'pressprimer-quiz' ) : __( 'questions', 'pressprimer-quiz' );
					?>
					<div class="ppq-quiz-interface-meta">
						<span class="ppq-quiz-interface-meta-item" aria-label="<?php echo esc_attr( $progress_label ); ?>">
							<span class="ppq-meta-icon" aria-hidden="true">📝</span>
							<span class="ppq-progress-text">
								<span class="ppq-current-question">1</span> / <?php echo esc_html( $total_pages ); ?>
								<span class="ppq-sr-only"><?php echo esc_html( $sr_label ); ?></span>
							</span>
						</span>

						<?php if ( $time_limit ) : ?>
							<span class="ppq-quiz-interface-meta-item ppq-timer-container" role="timer" aria-live="off" aria-label="<?php esc_attr_e( 'Time remaining', 'pressprimer-quiz' ); ?>">
								<span class="ppq-meta-icon" aria-hidden="true">⏱️</span>
								<span class="ppq-timer" id="ppq-timer" data-remaining="<?php echo esc_attr( $time_remaining ); ?>">
									<?php echo esc_html( $this->format_time( $time_remaining ) ); ?>
								</span>
							</span>
						<?php endif; ?>
					</div>
				</div>

				<!-- Progress Bar -->
				<div class="ppq-progress-bar-container" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-label="<?php esc_attr_e( 'Quiz progress', 'pressprimer-quiz' ); ?>">
					<div class="ppq-progress-bar" style="width: 0%;" id="ppq-progress-bar"></div>
				</div>
			</div>

			<!-- Questions Container -->
			<div class="ppq-questions-container" id="ppq-questions-container" role="region" aria-label="<?php esc_attr_e( 'Quiz questions', 'pressprimer-quiz' ); ?>">
				<?php
				// Render all questions first, then load math rendering only when
				// it is enabled and the questions actually contain math notation.
				$questions_html = '';
				foreach ( $items as $index => $item ) {
					$questions_html .= $this->render_question( $item, $index, count( $items ) );
				}

				$this->maybe_enqueue_math( $questions_html );

				// Use wp_kses with custom allowed tags that include form elements.
				// wp_kses_post cannot be used because it strips <input>, <label>, and <button>.
				echo wp_kses( $questions_html, $this->get_question_allowed_html() );
				?>
			</div>

			<!-- Navigation and Submit -->
			<nav class="ppq-quiz-navigation" role="navigation" aria-label="<?php esc_attr_e( 'Quiz navigation', 'pressprimer-quiz' ); ?>">
				<button type="button"
						class="ppq-button ppq-button-secondary ppq-nav-button ppq-prev-button"
						id="ppq-prev-button"
						aria-label="<?php esc_attr_e( 'Previous question', 'pressprimer-quiz' ); ?>"
						disabled>
					<span class="ppq-button-icon" aria-hidden="true">←</span>
					<?php esc_html_e( 'Previous', 'pressprimer-quiz' ); ?>
				</button>

				<div class="ppq-nav-center">
					<button type="button"
							class="ppq-button ppq-button-primary ppq-submit-quiz-button"
							id="ppq-submit-button"
							aria-label="<?php esc_attr_e( 'Submit quiz', 'pressprimer-quiz' ); ?>"
							style="display: none;">
						<?php esc_html_e( 'Submit Quiz', 'pressprimer-quiz' ); ?>
					</button>
				</div>

				<button type="button"
						class="ppq-button ppq-button-secondary ppq-nav-button ppq-next-button"
						id="ppq-next-button"
						aria-label="<?php esc_attr_e( 'Next question', 'pressprimer-quiz' ); ?>">
					<?php esc_html_e( 'Next', 'pressprimer-quiz' ); ?>
					<span class="ppq-button-icon" aria-hidden="true">→</span>
				</button>
			</nav>

			<!-- Auto-save indicator -->
			<div class="ppq-autosave-indicator" id="ppq-autosave-indicator" role="status" aria-live="polite" style="display: none;">
				<span class="ppq-autosave-icon" aria-hidden="true">💾</span>
				<span class="ppq-autosave-text"><?php esc_html_e( 'Saved', 'pressprimer-quiz' ); ?></span>
			</div>

		</div>
		<?php

		return ob_get_clean();
	}

	/**
	 * Render a single question
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt_Item $item Attempt item object.
	 * @param int                           $index Question index (0-based).
	 * @param int                           $total Total number of questions.
	 * @return string Rendered HTML.
	 */
	private function render_question( $item, $index, $total ) {
		// Validate item has a valid ID (required for answer saving)
		if ( empty( $item->id ) ) {
			return '';
		}

		$question = $item->get_question();
		$revision = $item->get_question_revision();

		if ( ! $question || ! $revision ) {
			return '';
		}

		$selected_answers = $item->get_selected_answers();
		$answers          = $revision->get_answers();
		$answer_order     = $item->get_answer_order();
		$question_number  = $index + 1;

		// If no custom order, use default order [0, 1, 2, ...]
		if ( null === $answer_order ) {
			$answer_order = range( 0, count( $answers ) - 1 );
		}

		// Determine input type based on question type
		$input_type = 'radio';
		$input_name = 'ppq_answer_' . $item->id;

		if ( 'multiple_answer' === $question->type || 'ma' === $question->type ) {
			$input_type  = 'checkbox';
			$input_name .= '[]';
		}

		ob_start();
		?>
		<?php
		$is_answer_checked = ! empty( $item->answer_checked_at );
		$question_classes  = 'ppq-question';
		if ( $is_answer_checked ) {
			$question_classes .= ' ppq-feedback-shown';
		}
		?>
		<div class="<?php echo esc_attr( $question_classes ); ?>"
			data-question-index="<?php echo esc_attr( $index ); ?>"
			data-item-id="<?php echo esc_attr( $item->id ); ?>"
			data-question-type="<?php echo esc_attr( $question->type ); ?>"
			<?php if ( $is_answer_checked ) : ?>
			data-answer-checked="1"
			<?php endif; ?>
			style="<?php echo esc_attr( 0 === $index ? '' : 'display: none;' ); ?>">

			<div class="ppq-question-header">
				<span class="ppq-question-number">
					<?php
					printf(
						/* translators: 1: current question number, 2: total questions */
						esc_html__( 'Question %1$d of %2$d', 'pressprimer-quiz' ),
						intval( $question_number ),
						intval( $total )
					);
					?>
				</span>
				<?php if ( $this->current_quiz->show_points ) : ?>
					<span class="ppq-question-points">
						<?php
						if ( 1.0 === (float) $question->max_points ) {
							echo esc_html__( '1 point', 'pressprimer-quiz' );
						} else {
							$decimals = ( (float) $question->max_points === floor( (float) $question->max_points ) ) ? 0 : 1;
							printf(
								/* translators: %s: points value */
								esc_html__( '%s points', 'pressprimer-quiz' ),
								esc_html( number_format_i18n( $question->max_points, $decimals ) )
							);
						}
						?>
					</span>
				<?php endif; ?>
			</div>

			<div class="ppq-question-text">
				<?php echo wp_kses_post( wpautop( $revision->stem ) ); ?>
			</div>

			<?php
			// Build correct indices for already-checked answers (tutorial mode resume).
			$correct_indices = [];
			if ( $is_answer_checked ) {
				foreach ( $answers as $ci => $ca ) {
					if ( ! empty( $ca['is_correct'] ) ) {
						$correct_indices[] = $ci;
					}
				}
			}
			?>
			<div class="ppq-answers">
				<?php foreach ( $answer_order as $answer_index ) : ?>
					<?php
					// Skip if answer index is invalid
					if ( ! isset( $answers[ $answer_index ] ) ) {
						continue;
					}
					$answer     = $answers[ $answer_index ];
					$answer_id  = 'ppq_answer_' . $item->id . '_' . $answer_index;
					$is_checked = in_array( $answer_index, $selected_answers, true );

					// Build CSS classes for answer option.
					$option_classes = 'ppq-answer-option';
					if ( $is_checked ) {
						$option_classes .= ' ppq-selected';
					}
					if ( $is_answer_checked ) {
						$is_this_correct = in_array( $answer_index, $correct_indices, true );
						if ( $is_this_correct ) {
							$option_classes .= ' ppq-correct';
						} elseif ( $is_checked && ! $is_this_correct ) {
							$option_classes .= ' ppq-incorrect';
						}
					}
					?>
					<div class="<?php echo esc_attr( $option_classes ); ?>"
							data-input-id="<?php echo esc_attr( $answer_id ); ?>">
						<input type="<?php echo esc_attr( $input_type ); ?>"
								id="<?php echo esc_attr( $answer_id ); ?>"
								name="<?php echo esc_attr( $input_name ); ?>"
								value="<?php echo esc_attr( $answer_index ); ?>"
								class="ppq-answer-input"
								data-item-id="<?php echo esc_attr( $item->id ); ?>"
								aria-labelledby="<?php echo esc_attr( $answer_id . '_label' ); ?>"
								<?php checked( $is_checked ); ?>
								<?php disabled( $is_answer_checked ); ?>>
						<span class="ppq-answer-radio-check" aria-hidden="true"></span>
						<div class="ppq-answer-text" id="<?php echo esc_attr( $answer_id . '_label' ); ?>">
							<?php echo pressprimer_quiz_render_answer_html( $answer['text'] ); ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( 'multiple_answer' === $question->type || 'ma' === $question->type ) : ?>
				<p class="ppq-question-hint">
					<?php esc_html_e( 'Select all that apply', 'pressprimer-quiz' ); ?>
				</p>
			<?php endif; ?>

			<?php if ( $this->current_quiz && $this->current_quiz->enable_confidence ) : ?>
				<?php
				// v3.1 three-level confidence capture (feature 003 FR-003).
				// Native radios provide radiogroup semantics and arrow-key
				// navigation; the JS layer adds click-again-to-clear so the
				// capture stays optional (NULL is a valid state).
				$confidence_value  = in_array( (int) $item->confidence, [ 1, 2, 3 ], true ) ? (int) $item->confidence : 0;
				$confidence_levels = [
					1 => __( 'Low', 'pressprimer-quiz' ),
					2 => __( 'Medium', 'pressprimer-quiz' ),
					3 => __( 'High', 'pressprimer-quiz' ),
				];
				?>
				<fieldset class="ppq-confidence-container ppq-confidence-levels" data-item-id="<?php echo esc_attr( $item->id ); ?>">
					<legend class="ppq-confidence-text"><?php esc_html_e( 'How confident are you?', 'pressprimer-quiz' ); ?></legend>
					<div class="ppq-confidence-segments" role="presentation">
						<?php foreach ( $confidence_levels as $level_value => $level_label ) : ?>
							<?php $level_id = 'ppq_confidence_' . $item->id . '_' . $level_value; ?>
							<label class="ppq-confidence-segment" for="<?php echo esc_attr( $level_id ); ?>">
								<input type="radio"
										id="<?php echo esc_attr( $level_id ); ?>"
										name="ppq_confidence_<?php echo esc_attr( $item->id ); ?>"
										class="ppq-confidence-level-input"
										value="<?php echo esc_attr( $level_value ); ?>"
										data-item-id="<?php echo esc_attr( $item->id ); ?>"
										<?php checked( $confidence_value, $level_value ); ?>
										<?php disabled( $is_answer_checked ); ?>>
								<span class="ppq-confidence-segment-label"><?php echo esc_html( $level_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			<?php endif; ?>

			<!-- Check Answer button for tutorial mode (hidden when already checked or in timed mode) -->
			<div class="ppq-check-answer-container ppq-hidden">
				<button type="button" class="ppq-button ppq-button-primary ppq-check-answer-button">
					<?php esc_html_e( 'Check Answer', 'pressprimer-quiz' ); ?>
				</button>
			</div>

			<!-- Feedback container for tutorial mode -->
			<?php
			if ( $is_answer_checked ) :
				// Determine correctness for server-rendered feedback.
				$sorted_selected = $selected_answers;
				$sorted_correct  = $correct_indices;
				sort( $sorted_selected );
				sort( $sorted_correct );
				$was_correct = ( $sorted_selected === $sorted_correct );

				$feedback_class = $was_correct ? 'ppq-feedback-correct' : 'ppq-feedback-incorrect';
				$feedback_label = $was_correct
					? __( 'Correct!', 'pressprimer-quiz' )
					: __( 'Incorrect', 'pressprimer-quiz' );

				// Get feedback text from revision if available.
				$feedback_text = '';
				if ( $was_correct && ! empty( $revision->feedback_correct ) ) {
					$feedback_text = $revision->feedback_correct;
				} elseif ( ! $was_correct && ! empty( $revision->feedback_incorrect ) ) {
					$feedback_text = $revision->feedback_incorrect;
				}
				?>
				<div class="ppq-feedback">
					<div class="ppq-feedback-result <?php echo esc_attr( $feedback_class ); ?>">
						<strong><?php echo esc_html( $feedback_label ); ?></strong>
					</div>
					<?php if ( $feedback_text ) : ?>
						<div class="ppq-feedback-text">
							<?php echo wp_kses_post( $feedback_text ); ?>
						</div>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="ppq-feedback ppq-hidden">
					<div class="ppq-feedback-result"></div>
					<div class="ppq-feedback-text"></div>
					<button type="button" class="ppq-button ppq-button-primary ppq-continue-button">
						<?php esc_html_e( 'Continue', 'pressprimer-quiz' ); ?>
					</button>
				</div>
			<?php endif; ?>

		</div>
		<?php

		$output = ob_get_clean();

		/**
		 * Filter the rendered question HTML.
		 *
		 * Allows modification of individual question output including stem,
		 * answers, and hint text.
		 *
		 * @since 1.0.0
		 *
		 * @param string           $output   The rendered question HTML.
		 * @param PressPrimer_Quiz_Attempt_Item $item     The attempt item object.
		 * @param PressPrimer_Quiz_Question     $question The question object.
		 * @param int              $index    The question index (0-based).
		 * @param int              $total    Total number of questions.
		 */
		return apply_filters( 'pressprimer_quiz_render_question', $output, $item, $question, $index, $total );
	}

	/**
	 * Format time in MM:SS format
	 *
	 * @since 1.0.0
	 *
	 * @param int $seconds Seconds to format.
	 * @return string Formatted time.
	 */
	private function format_time( $seconds ) {
		$minutes = floor( $seconds / 60 );
		$seconds = $seconds % 60;
		return sprintf( '%02d:%02d', $minutes, $seconds );
	}

	/**
	 * Enqueue frontend assets
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Quiz|null $quiz Quiz object for theme loading.
	 */
	private function enqueue_assets( $quiz = null ) {
		// Enqueue quiz CSS
		wp_enqueue_style(
			'ppq-quiz',
			PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/css/quiz.css',
			[],
			PRESSPRIMER_QUIZ_VERSION
		);

		// Enqueue condensed mode CSS (loaded but only applied via .ppq-quiz--condensed class)
		wp_enqueue_style(
			'ppq-condensed',
			PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/css/condensed.css',
			[ 'ppq-quiz' ],
			PRESSPRIMER_QUIZ_VERSION
		);

		// Enqueue theme CSS
		if ( $quiz ) {
			PressPrimer_Quiz_Theme_Loader::enqueue_quiz_theme( $quiz );
			PressPrimer_Quiz_Theme_Loader::output_custom_css( $quiz );
		} else {
			// Fallback to default theme if no quiz provided
			PressPrimer_Quiz_Theme_Loader::enqueue_theme( 'default' );
		}

		// Enqueue quiz JavaScript
		wp_enqueue_script(
			'ppq-quiz',
			PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/js/quiz.js',
			[ 'jquery' ],
			PRESSPRIMER_QUIZ_VERSION,
			true
		);

		// Enqueue image lightbox (v2.3). Vanilla JS, no jQuery dependency.
		// Registered first so its capture-phase click handler can preempt
		// the answer-option click handler in quiz.js.
		wp_enqueue_script(
			'ppq-lightbox',
			PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/js/lightbox.js',
			[],
			PRESSPRIMER_QUIZ_VERSION,
			true
		);

		// Build strings array with core strings.
		$strings = [
			'startingQuiz'              => __( 'Starting quiz...', 'pressprimer-quiz' ),
			'error'                     => __( 'An error occurred. Please try again.', 'pressprimer-quiz' ),
			'emailRequired'             => __( 'Please enter a valid email address.', 'pressprimer-quiz' ),
			'submittingQuiz'            => __( 'Submitting quiz...', 'pressprimer-quiz' ),
			'confirmSubmit'             => __( 'Are you sure you want to submit your quiz? You cannot change your answers after submitting.', 'pressprimer-quiz' ),
			'timeExpired'               => __( 'Time has expired. Your quiz is being submitted automatically.', 'pressprimer-quiz' ),
			'deadlineExpired'           => __( 'The submission deadline has passed. Your quiz is being submitted automatically.', 'pressprimer-quiz' ),
			'saved'                     => __( 'Saved', 'pressprimer-quiz' ),
			'saving'                    => __( 'Saving...', 'pressprimer-quiz' ),
			'saveFailed'                => __( 'Save failed', 'pressprimer-quiz' ),
			'unansweredTitle'           => __( 'Unanswered Questions', 'pressprimer-quiz' ),
			'unansweredSingle'          => __( 'Question {question} has not been answered.', 'pressprimer-quiz' ),
			'unansweredMultiple'        => __( 'Questions {questions} have not been answered.', 'pressprimer-quiz' ),
			'unansweredMany'            => __( 'You have {count} unanswered questions.', 'pressprimer-quiz' ),
			'goToQuestion'              => __( 'Go to Question {question}', 'pressprimer-quiz' ),
			'submitAnyway'              => __( 'Submit Anyway', 'pressprimer-quiz' ),
			'skipNotAllowedTooltip'     => __( 'You must answer this question to proceed.', 'pressprimer-quiz' ),
			'skipNotAllowedTooltipPage' => __( 'You must answer all questions on this page to proceed.', 'pressprimer-quiz' ),
			'pageOf'                    => __( 'Page {current} of {total}', 'pressprimer-quiz' ),
			'backwardNotAllowed'        => __( 'You cannot go back to previous questions in this quiz.', 'pressprimer-quiz' ),
			'correct'                   => __( 'Correct!', 'pressprimer-quiz' ),
			// Accessibility strings for screen readers.
			'fiveMinuteWarning'         => __( 'Warning: Five minutes remaining!', 'pressprimer-quiz' ),
			'oneMinuteWarning'          => __( 'Warning: One minute remaining!', 'pressprimer-quiz' ),
			'deadlineWarning'           => __( 'Warning: The submission deadline is approaching!', 'pressprimer-quiz' ),
			/* translators: %1$s: current question number, %2$s: total questions */
			'questionOf'                => __( 'Question {current} of {total}', 'pressprimer-quiz' ),
			'incorrect'                 => __( 'Incorrect', 'pressprimer-quiz' ),
			'checkAnswer'               => __( 'Check Answer', 'pressprimer-quiz' ),
			'checking'                  => __( 'Checking...', 'pressprimer-quiz' ),
			// Browser confirmation dialogs.
			'unsavedChanges'            => __( 'You have unsaved answers. Are you sure you want to leave?', 'pressprimer-quiz' ),
			'confirmLeave'              => __( 'Are you sure you want to leave this quiz? Your progress is saved, but you can only resume if the time limit allows.', 'pressprimer-quiz' ),
			'offlineMessage'            => __( 'You are offline. Answers will be saved when connection is restored.', 'pressprimer-quiz' ),
			'loadingText'               => __( 'Loading...', 'pressprimer-quiz' ),
			'showMore'                  => __( 'Show more', 'pressprimer-quiz' ),
			'total'                     => __( 'total', 'pressprimer-quiz' ),
		];

		/**
		 * Filter the strings passed to the quiz JavaScript.
		 *
		 * Allows addons to add or modify localized strings.
		 *
		 * @since 2.0.0
		 *
		 * @param array $strings Localized strings.
		 */
		$strings = apply_filters( 'pressprimer_quiz_localize_strings', $strings );

		// Localize script with data.
		wp_localize_script(
			'ppq-quiz',
			'pressprimerQuiz',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'pressprimer_quiz_nonce' ),
				'strings' => $strings,
			]
		);
	}

	/**
	 * Render a single attempt row card.
	 *
	 * Used by both the initial page render and the AJAX load-more handler.
	 *
	 * @since 2.2.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return void
	 */
	public function render_attempt_row( $attempt ) {
		?>
		<div class="ppq-attempt-card">
			<div class="ppq-attempt-info">
				<span class="ppq-attempt-date">
					<?php echo esc_html( PressPrimer_Quiz_Helpers::format_local_datetime( $attempt->started_at, get_option( 'date_format' ) ) ); ?>
				</span>
				<?php if ( null !== $attempt->score_percent ) : ?>
					<span class="ppq-attempt-score <?php echo esc_attr( $attempt->passed ? 'ppq-passed' : 'ppq-failed' ); ?>">
						<?php echo esc_html( number_format_i18n( $attempt->score_percent, 1 ) . '%' ); ?>
						<?php if ( $attempt->passed ) : ?>
							<span class="ppq-pass-badge" aria-label="<?php esc_attr_e( 'Passed', 'pressprimer-quiz' ); ?>">✓</span>
						<?php endif; ?>
					</span>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
