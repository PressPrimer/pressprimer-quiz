<?php
/**
 * LearnPress Integration
 *
 * Integrates PressPrimer Quiz with LearnPress LMS.
 * Adds PPQ quiz support to LearnPress lessons with optional completion tracking.
 *
 * @package PressPrimer_Quiz
 * @subpackage Integrations
 * @since 2.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LearnPress Integration Class
 *
 * Handles all LearnPress integration functionality including:
 * - Settings in LearnPress lesson settings meta box
 * - Quiz display in lesson content
 * - Completion tracking on quiz pass
 * - Access control respecting LearnPress enrollment
 *
 * @since 2.0.0
 */
class PressPrimer_Quiz_LearnPress {

	/**
	 * Minimum LearnPress version required
	 *
	 * @since 2.0.0
	 * @var string
	 */
	const MIN_VERSION = '4.0.0';

	/**
	 * Meta key for storing the PPQ quiz ID on lessons
	 *
	 * @since 2.0.0
	 * @var string
	 */
	const META_KEY_QUIZ_ID = '_ppq_quiz_id';

	/**
	 * Meta key for storing require pass setting
	 *
	 * @since 2.0.0
	 * @var string
	 */
	const META_KEY_REQUIRE_PASS = '_ppq_require_pass';

	/**
	 * Initialize the integration
	 *
	 * @since 2.0.0
	 */
	public function init() {
		// Only initialize if LearnPress is active and meets version requirement.
		if ( ! $this->is_learnpress_active() ) {
			return;
		}

		// Admin hooks - inject into LP's native lesson settings panel.
		add_action( 'learnpress/lesson-settings/after', array( $this, 'render_lesson_settings' ) );
		add_action( 'save_post_lp_lesson', array( $this, 'save_lesson_meta' ), 10, 2 );

		// AJAX handler for classic editor quiz search.
		add_action( 'wp_ajax_pressprimer_quiz_search_quizzes_learnpress', array( $this, 'ajax_search_quizzes' ) );

		// Register meta fields for REST API / Gutenberg support.
		add_action( 'init', array( $this, 'register_meta_fields' ) );

		// Frontend hooks - add quiz after lesson content, before materials (priority 9).
		add_action( 'learn-press/after-content-item-summary/lp_lesson', array( $this, 'render_quiz_in_lesson' ), 9 );

		// Hide LearnPress complete button when quiz with require_pass is attached (runs before LP's button at priority 11).
		add_action( 'learn-press/after-content-item-summary/lp_lesson', array( $this, 'maybe_hide_complete_button' ), 10 );

		// Quiz completion hooks.
		add_action( 'pressprimer_quiz_attempt_submitted', array( $this, 'handle_quiz_completion' ), 10, 2 );
		add_action( 'pressprimer_quiz_quiz_passed', array( $this, 'handle_quiz_passed' ), 10, 2 );

		// REST API endpoints.
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		// Enqueue frontend styles.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );

		// Map LearnPress instructor capabilities.
		$this->map_instructor_capabilities();
		add_filter( 'pressprimer_quiz_user_has_teacher_capability', array( $this, 'check_instructor_capability' ), 10, 2 );
	}

	/**
	 * Check if LearnPress is active and meets version requirement
	 *
	 * @since 2.0.0
	 *
	 * @return bool True if LearnPress is active and compatible.
	 */
	public function is_learnpress_active() {
		if ( ! defined( 'LEARNPRESS_VERSION' ) ) {
			return false;
		}

		return version_compare( LEARNPRESS_VERSION, self::MIN_VERSION, '>=' );
	}

	/**
	 * Render PPQ settings in LearnPress lesson settings meta box
	 *
	 * Hooks into: learnpress/lesson-settings/after
	 * This integrates with LP's native meta box rather than adding a separate one.
	 *
	 * @since 2.0.0
	 */
	public function render_lesson_settings() {
		global $post;

		if ( ! $post || ! defined( 'LP_LESSON_CPT' ) || LP_LESSON_CPT !== $post->post_type ) {
			return;
		}

		wp_nonce_field( 'ppq_learnpress_meta', 'ppq_learnpress_nonce' );

		$quiz_id      = get_post_meta( $post->ID, self::META_KEY_QUIZ_ID, true );
		$require_pass = get_post_meta( $post->ID, self::META_KEY_REQUIRE_PASS, true );

		// Get quiz display label if one is selected.
		$quiz_display = '';
		if ( $quiz_id ) {
			$quiz         = PressPrimer_Quiz_Quiz::get( $quiz_id );
			$quiz_display = $quiz ? sprintf( '%d - %s', $quiz->id, $quiz->title ) : '';
		}

		?>
		<div class="lp-meta-box__field ppq-learnpress-settings">
			<h4 style="margin: 20px 0 10px; padding-top: 15px; border-top: 1px solid #ddd;">
				<?php echo esc_html( apply_filters( 'pressprimer_quiz_plugin_name', __( 'PressPrimer Quiz', 'pressprimer-quiz' ) ) ); ?>
			</h4>

			<div class="lp-meta-box__field-input ppq-quiz-selector-wrapper" style="margin-bottom: 15px;">
				<label for="ppq_quiz_search" style="display: block; margin-bottom: 5px; font-weight: 600;">
					<?php esc_html_e( 'Embed Quiz', 'pressprimer-quiz' ); ?>
				</label>
				<div class="ppq-quiz-selector" style="position: relative; display: flex; align-items: center; gap: 4px;">
					<input
						type="text"
						id="ppq_quiz_search"
						class="ppq-quiz-search"
						placeholder="<?php esc_attr_e( 'Click to browse or type to search...', 'pressprimer-quiz' ); ?>"
						value="<?php echo esc_attr( $quiz_display ); ?>"
						autocomplete="off"
						style="width: 100%; max-width: 400px;"
						<?php echo $quiz_id ? 'readonly' : ''; ?>
					/>
					<input
						type="hidden"
						id="ppq_quiz_id"
						name="ppq_quiz_id"
						value="<?php echo esc_attr( $quiz_id ); ?>"
					/>
					<div id="ppq_quiz_results" class="ppq-quiz-results" style="display: none; position: absolute; top: 100%; left: 0; right: 30px; background: #fff; border: 1px solid #ddd; border-top: none; max-height: 250px; overflow-y: auto; z-index: 1000; box-shadow: 0 2px 4px rgba(0,0,0,0.1);"></div>
					<?php if ( $quiz_id ) : ?>
						<button type="button" class="ppq-remove-quiz button-link" aria-label="<?php esc_attr_e( 'Remove quiz', 'pressprimer-quiz' ); ?>" title="<?php esc_attr_e( 'Remove quiz', 'pressprimer-quiz' ); ?>">
							<span class="dashicons dashicons-no-alt"></span>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<div class="lp-meta-box__field-input">
				<label style="display: flex; align-items: center; gap: 8px;">
					<input type="checkbox" name="ppq_require_pass" value="1" <?php checked( $require_pass, '1' ); ?> />
					<?php esc_html_e( 'Require quiz pass to complete lesson', 'pressprimer-quiz' ); ?>
				</label>
			</div>
		</div>

		<?php
		$this->enqueue_lesson_settings_assets();
	}

	/**
	 * Enqueue the lesson settings' quiz picker (script, styles, strings)
	 *
	 * Called while the settings render, as the Tutor LMS meta box does: the
	 * script prints in the footer and the styles with it.
	 *
	 * @since 3.2.0 Replaces the inline style and script tags.
	 */
	private function enqueue_lesson_settings_assets() {
		// The admin styles may not be on LearnPress's lesson screen.
		wp_enqueue_style(
			'ppq-admin',
			PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			PRESSPRIMER_QUIZ_VERSION
		);

		wp_enqueue_script(
			'ppq-learnpress-editor',
			PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/js/learnpress-editor.js',
			array( 'jquery' ),
			PRESSPRIMER_QUIZ_VERSION,
			true
		);

		wp_localize_script(
			'ppq-learnpress-editor',
			'pressPrimerQuizLearnPressMetaBox',
			array(
				'nonce'   => wp_create_nonce( 'ppq_learnpress_search' ),
				'strings' => array(
					'noQuizzesFound' => __( 'No quizzes found', 'pressprimer-quiz' ),
					'removeQuiz'     => __( 'Remove quiz', 'pressprimer-quiz' ),
				),
			)
		);

		wp_add_inline_style(
			'ppq-admin',
			'.ppq-learnpress-settings .ppq-quiz-search[readonly] { background: #f0f6fc; cursor: default; }
			.ppq-learnpress-settings .ppq-quiz-result-item { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f0; }
			.ppq-learnpress-settings .ppq-quiz-result-item:hover { background: #f0f0f0; }
			.ppq-learnpress-settings .ppq-quiz-result-item:last-child { border-bottom: none; }
			.ppq-learnpress-settings .ppq-quiz-result-item .ppq-quiz-id { color: #666; font-weight: 600; margin-right: 4px; }
			.ppq-learnpress-settings .ppq-no-results { padding: 12px; color: #666; font-style: italic; }
			.ppq-learnpress-settings .ppq-remove-quiz { color: #d63638; text-decoration: none; padding: 4px; border: none; background: none; cursor: pointer; display: flex; align-items: center; }
			.ppq-learnpress-settings .ppq-remove-quiz:hover { color: #b32d2e; }'
		);
	}

	/**
	 * Save lesson meta
	 *
	 * @since 2.0.0
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_lesson_meta( $post_id, $post ) {
		// Verify nonce.
		if ( ! isset( $_POST['ppq_learnpress_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ppq_learnpress_nonce'] ) ), 'ppq_learnpress_meta' ) ) {
			return;
		}

		// Check autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Save quiz ID.
		if ( isset( $_POST['ppq_quiz_id'] ) ) {
			$quiz_id = absint( wp_unslash( $_POST['ppq_quiz_id'] ) );
			if ( $quiz_id > 0 ) {
				update_post_meta( $post_id, self::META_KEY_QUIZ_ID, $quiz_id );
			} else {
				delete_post_meta( $post_id, self::META_KEY_QUIZ_ID );
			}
		}

		// Save require pass.
		$require_pass = isset( $_POST['ppq_require_pass'] ) ? '1' : '0';
		update_post_meta( $post_id, self::META_KEY_REQUIRE_PASS, $require_pass );
	}

	/**
	 * Register meta fields for REST API / Gutenberg
	 *
	 * @since 2.0.0
	 */
	public function register_meta_fields() {
		if ( ! defined( 'LP_LESSON_CPT' ) ) {
			return;
		}

		register_post_meta(
			LP_LESSON_CPT,
			self::META_KEY_QUIZ_ID,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		register_post_meta(
			LP_LESSON_CPT,
			self::META_KEY_REQUIRE_PASS,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/**
	 * AJAX handler for searching quizzes
	 *
	 * @since 2.0.0
	 */
	public function ajax_search_quizzes() {
		// Verify nonce.
		if ( ! check_ajax_referer( 'ppq_learnpress_search', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'pressprimer-quiz' ) ) );
		}

		// Check permissions.
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'pressprimer-quiz' ) ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'ppq_quizzes';

		// Users with manage_all see every published quiz; teacher-scoped users
		// see only their own. Same rule applies to both recent and search.
		$can_see_all = current_user_can( 'pressprimer_quiz_manage_all' );

		// Check if requesting recent quizzes.
		$recent = isset( $_POST['recent'] ) && rest_sanitize_boolean( wp_unslash( $_POST['recent'] ) );

		if ( $recent ) {
			if ( $can_see_all ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AJAX search results, not suitable for caching
				$quizzes = $wpdb->get_results(
					"SELECT id, title FROM {$table} WHERE status = 'published' ORDER BY id DESC LIMIT 50" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AJAX search results, not suitable for caching
				$quizzes = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, title FROM {$table} WHERE status = 'published' AND owner_id = %d ORDER BY id DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						get_current_user_id()
					)
				);
			}

			wp_send_json_success( array( 'quizzes' => $quizzes ) );
			return;
		}

		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		if ( strlen( $search ) < 2 ) {
			wp_send_json_success( array( 'quizzes' => array() ) );
		}

		if ( $can_see_all ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AJAX search results, not suitable for caching
			$quizzes = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, title FROM {$table} WHERE title LIKE %s AND status = 'published' ORDER BY title ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'%' . $wpdb->esc_like( $search ) . '%'
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- AJAX search results, not suitable for caching
			$quizzes = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, title FROM {$table} WHERE title LIKE %s AND status = 'published' AND owner_id = %d ORDER BY title ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'%' . $wpdb->esc_like( $search ) . '%',
					get_current_user_id()
				)
			);
		}

		wp_send_json_success( array( 'quizzes' => $quizzes ) );
	}

	/**
	 * Render quiz in lesson frontend
	 *
	 * Hooks into: learn-press/after-content-item-summary/lp_lesson at priority 9
	 * This places the quiz after lesson content but before:
	 * - Materials (priority 10)
	 * - Complete button (priority 11)
	 * - Finish course button (priority 15)
	 *
	 * @since 2.0.0
	 */
	public function render_quiz_in_lesson() {
		// Get current lesson from LearnPress global.
		if ( ! class_exists( 'LP_Global' ) ) {
			return;
		}

		$lesson = LP_Global::course_item();

		if ( ! $lesson || ! is_a( $lesson, 'LP_Lesson' ) ) {
			return;
		}

		$lesson_id = $lesson->get_id();
		$quiz_id   = get_post_meta( $lesson_id, self::META_KEY_QUIZ_ID, true );

		if ( empty( $quiz_id ) ) {
			return;
		}

		// Get course from LearnPress global.
		$course    = function_exists( 'learn_press_get_course' ) ? learn_press_get_course() : null;
		$course_id = $course ? $course->get_id() : 0;

		// Preview lessons are viewable without enrollment — skip the check.
		$is_preview = get_post_meta( $lesson_id, '_lp_preview', true );

		if ( 'yes' !== $is_preview && $course_id && ! $this->is_user_enrolled( $course_id ) ) {
			return;
		}

		// Build context data for navigation.
		$context_data = array(
			'learnpress_lesson_id' => $lesson_id,
			'learnpress_course_id' => $course_id,
		);

		// Render the quiz via shortcode.
		$quiz_shortcode = sprintf(
			'[pressprimer_quiz id="%d" context="%s"]',
			absint( $quiz_id ),
			esc_attr( base64_encode( wp_json_encode( $context_data ) ) )
		);

		// Output with wrapper. (enqueue_styles() hides LearnPress's "lesson
		// content is empty" notice while it's on the page.)
		echo '<div class="ppq-learnpress-quiz" data-lesson-id="' . esc_attr( $lesson_id ) . '" data-course-id="' . esc_attr( $course_id ) . '">';
		echo do_shortcode( $quiz_shortcode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shortcode output
		echo '</div>';
	}

	/**
	 * Maybe hide the LearnPress complete button
	 *
	 * When a quiz is attached with require_pass enabled, we remove the LearnPress
	 * complete button so the only way to complete the lesson is by passing the quiz.
	 *
	 * This runs at priority 10, just before LearnPress adds the button at priority 11.
	 *
	 * @since 2.0.0
	 */
	public function maybe_hide_complete_button() {
		// Get current lesson from LearnPress global.
		if ( ! class_exists( 'LP_Global' ) ) {
			return;
		}

		$lesson = LP_Global::course_item();

		if ( ! $lesson || ! is_a( $lesson, 'LP_Lesson' ) ) {
			return;
		}

		$lesson_id    = $lesson->get_id();
		$quiz_id      = get_post_meta( $lesson_id, self::META_KEY_QUIZ_ID, true );
		$require_pass = get_post_meta( $lesson_id, self::META_KEY_REQUIRE_PASS, true );

		// Only hide if quiz is attached AND require_pass is enabled.
		if ( ! empty( $quiz_id ) && '1' === $require_pass ) {
			$user_id = get_current_user_id();

			// If the lesson is already marked complete, don't hide the button.
			if ( $user_id && function_exists( 'learn_press_get_user' ) ) {
				$user = learn_press_get_user( $user_id );
				if ( $user && method_exists( $user, 'has_completed_item' ) ) {
					$course_id = $this->get_lesson_course_id( $lesson_id );
					if ( $course_id && $user->has_completed_item( $lesson_id, $course_id ) ) {
						return;
					}
				}
			}

			// If the user has already passed this quiz, show the button so they
			// can click Complete to mark the lesson done and navigate back.
			if ( $user_id && $this->user_has_passed_quiz( (int) $quiz_id, $user_id ) ) {
				return;
			}

			// Remove LearnPress complete button (added at priority 11).
			$lp_template = LearnPress::instance()->template( 'course' );
			if ( $lp_template ) {
				remove_action(
					'learn-press/after-content-item-summary/lp_lesson',
					$lp_template->func( 'item_lesson_complete_button' ),
					11
				);
			}
		}
	}

	/**
	 * Handle quiz attempt submission
	 *
	 * Called on pressprimer_quiz_attempt_submitted hook.
	 * This runs for all quiz submissions (pass or fail) when require_pass is disabled.
	 *
	 * @since 2.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Quiz attempt.
	 * @param array                    $data    Submission data.
	 */
	public function handle_quiz_completion( $attempt, $data ) {
		// Find the lesson with this quiz.
		$lesson_id = $this->find_lesson_by_quiz( $attempt->quiz_id );
		if ( ! $lesson_id ) {
			return;
		}

		// Check if pass is required.
		$require_pass = get_post_meta( $lesson_id, self::META_KEY_REQUIRE_PASS, true );
		if ( '1' === $require_pass ) {
			// Let handle_quiz_passed handle this case.
			return;
		}

		// No pass required, mark as complete on any submission.
		$course_id = $this->get_lesson_course_id( $lesson_id );
		if ( $course_id && $attempt->user_id ) {
			$this->complete_lesson( $lesson_id, $course_id, $attempt->user_id );
		}
	}

	/**
	 * Handle quiz passed event
	 *
	 * Called on pressprimer_quiz_quiz_passed hook.
	 * When require_pass is enabled, the Complete button is hidden until the quiz
	 * is passed. Once passed, the button reappears so the user can click it to
	 * complete the lesson and navigate back to the course. We intentionally do NOT
	 * auto-complete here — the LearnPress Complete button handles both lesson
	 * completion and navigation in one click.
	 *
	 * For lessons without require_pass, handle_quiz_completion() auto-completes
	 * on any submission.
	 *
	 * @since 2.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @param PressPrimer_Quiz_Quiz    $quiz    Quiz object.
	 */
	public function handle_quiz_passed( $attempt, $quiz ) {
		// Intentionally empty — lesson completion is handled by the user clicking
		// the LearnPress Complete button, which reappears after the quiz is passed
		// (see maybe_hide_complete_button).
	}

	/**
	 * Mark a LearnPress lesson as complete
	 *
	 * Uses LearnPress API: $user->complete_lesson($lesson_id, $course_id)
	 *
	 * @since 2.0.0
	 *
	 * @param int $lesson_id Lesson post ID.
	 * @param int $course_id Course post ID.
	 * @param int $user_id   User ID.
	 */
	private function complete_lesson( $lesson_id, $course_id, $user_id ) {
		if ( ! $user_id || ! $course_id ) {
			return;
		}

		// Use LearnPress API to complete the lesson.
		if ( function_exists( 'learn_press_get_user' ) ) {
			$user = learn_press_get_user( $user_id );
			if ( $user && method_exists( $user, 'complete_lesson' ) ) {
				$result = $user->complete_lesson( $lesson_id, $course_id );

				if ( ! is_wp_error( $result ) ) {
					/**
					 * Fires after PPQ marks a LearnPress lesson complete.
					 *
					 * @since 2.0.0
					 *
					 * @param int $lesson_id Lesson post ID.
					 * @param int $course_id Course post ID.
					 * @param int $user_id   User ID.
					 */
					do_action( 'pressprimer_quiz_learnpress_lesson_completed', $lesson_id, $course_id, $user_id );

					// Trigger auto-course-completion if all lessons are now complete.
					$this->maybe_finish_course( $course_id, $user_id );
				}
			}
		}
	}

	/**
	 * Get course ID for a lesson
	 *
	 * LearnPress stores lesson-course relationships in:
	 * - {prefix}learnpress_sections (section_id, section_course_id)
	 * - {prefix}learnpress_section_items (section_id, item_id)
	 *
	 * @since 2.0.0
	 *
	 * @param int $lesson_id Lesson post ID.
	 * @return int|null Course post ID or null.
	 */
	private function get_lesson_course_id( $lesson_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dynamic lesson lookup, not suitable for caching
		$course_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT s.section_course_id
				 FROM {$wpdb->prefix}learnpress_section_items AS si
				 INNER JOIN {$wpdb->prefix}learnpress_sections AS s ON si.section_id = s.section_id
				 WHERE si.item_id = %d
				 LIMIT 1",
				$lesson_id
			)
		);

		return $course_id ? absint( $course_id ) : null;
	}

	/**
	 * Trigger LearnPress course completion if all lessons are done
	 *
	 * LearnPress does not automatically cascade lesson completion to course
	 * completion. This method checks if all items in the course are complete
	 * and, if so, programmatically finishes the course for the user.
	 *
	 * @since 2.1.0
	 *
	 * @param int $course_id Course post ID.
	 * @param int $user_id   User ID.
	 */
	private function maybe_finish_course( $course_id, $user_id ) {
		if ( ! function_exists( 'learn_press_get_user' ) || ! function_exists( 'learn_press_get_course' ) ) {
			return;
		}

		$user   = learn_press_get_user( $user_id );
		$course = learn_press_get_course( $course_id );

		if ( ! $user || ! $course ) {
			return;
		}

		// Don't re-finish an already-completed course.
		if ( method_exists( $user, 'has_finished_course' ) && $user->has_finished_course( $course_id ) ) {
			return;
		}

		// Get all curriculum items (lessons, LP quizzes, etc.).
		$items = array();
		if ( method_exists( $course, 'get_items' ) ) {
			$items = $course->get_items();
		}

		if ( empty( $items ) ) {
			return;
		}

		// Check if every item is completed.
		$all_complete = true;
		foreach ( $items as $item_id ) {
			if ( method_exists( $user, 'has_completed_item' ) ) {
				if ( ! $user->has_completed_item( $item_id, $course_id ) ) {
					$all_complete = false;
					break;
				}
			}
		}

		if ( ! $all_complete ) {
			return;
		}

		// All items complete — finish the course.
		if ( method_exists( $user, 'finish_course' ) ) {
			$user->finish_course( $course_id );
		}
	}

	/**
	 * Check if user has access to a LearnPress course
	 *
	 * Checks open enrollment setting, admin/instructor status, and enrollment
	 * (including completed enrollments).
	 *
	 * @since 2.0.0
	 *
	 * @param int $course_id Course ID.
	 * @return bool True if user has access or if enrollment can't be checked.
	 */
	private function is_user_enrolled( $course_id ) {
		$user_id = get_current_user_id();

		// Admins always have access.
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		// Check if the course has "No enrollment required" enabled.
		// Note: Do NOT use $course->is_no_required_enroll() — that method
		// returns false for logged-in users, which is not what we want here.
		$no_enroll = get_post_meta( $course_id, '_lp_no_required_enroll', true );
		if ( 'yes' === $no_enroll ) {
			return true;
		}

		if ( ! $user_id ) {
			return false;
		}

		// Check if user is an instructor for this course.
		if ( function_exists( 'learn_press_get_course' ) ) {
			$course = learn_press_get_course( $course_id );
			if ( $course && method_exists( $course, 'get_author' ) ) {
				$author_id = $course->get_author( 'id' );
				if ( $author_id && (int) $author_id === $user_id ) {
					return true;
				}
			}

			// Check co-instructors if the method exists.
			if ( $course && method_exists( $course, 'get_instructors' ) ) {
				$instructors = $course->get_instructors();
				if ( is_array( $instructors ) ) {
					foreach ( $instructors as $instructor ) {
						$inst_id = is_object( $instructor ) && isset( $instructor->ID ) ? $instructor->ID : 0;
						if ( $inst_id && (int) $inst_id === $user_id ) {
							return true;
						}
					}
				}
			}
		}

		// Check enrollment (includes completed/finished enrollments).
		if ( function_exists( 'learn_press_get_user' ) ) {
			$user = learn_press_get_user( $user_id );
			if ( $user && method_exists( $user, 'has_enrolled_or_finished' ) ) {
				return (bool) $user->has_enrolled_or_finished( $course_id );
			}
			// Fallback for older LearnPress versions without has_enrolled_or_finished.
			if ( $user && method_exists( $user, 'has_enrolled_course' ) ) {
				return (bool) $user->has_enrolled_course( $course_id );
			}
		}

		// Default to allowing if we can't check enrollment.
		return true;
	}

	/**
	 * Check if a user has passed a specific quiz
	 *
	 * @since 2.1.0
	 *
	 * @param int $quiz_id PPQ Quiz ID.
	 * @param int $user_id User ID.
	 * @return bool True if user has at least one passing submitted attempt.
	 */
	private function user_has_passed_quiz( int $quiz_id, int $user_id ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'ppq_attempts';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off check, not suitable for persistent caching.
		$passed = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE quiz_id = %d AND user_id = %d AND status = 'submitted' AND passed = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is constructed from $wpdb->prefix.
				$quiz_id,
				$user_id
			)
		);

		return $passed > 0;
	}

	/**
	 * Find lesson that has a specific quiz attached
	 *
	 * @since 2.0.0
	 *
	 * @param int $quiz_id PPQ Quiz ID.
	 * @return int|null Lesson post ID or null.
	 */
	private function find_lesson_by_quiz( $quiz_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dynamic quiz lookup, not suitable for caching
		$lesson_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				 WHERE meta_key = %s AND meta_value = %s
				 LIMIT 1",
				self::META_KEY_QUIZ_ID,
				$quiz_id
			)
		);

		return $lesson_id ? absint( $lesson_id ) : null;
	}

	/**
	 * Enqueue frontend styles
	 *
	 * @since 2.0.0
	 */
	public function enqueue_styles() {
		// Check if we're in a LearnPress lesson context.
		if ( ! class_exists( 'LP_Global' ) ) {
			return;
		}

		$item = LP_Global::course_item();
		if ( ! $item || ! is_a( $item, 'LP_Lesson' ) ) {
			return;
		}

		// Check if this lesson has a quiz.
		$quiz_id = get_post_meta( $item->get_id(), self::META_KEY_QUIZ_ID, true );
		if ( ! $quiz_id ) {
			return;
		}

		// Add inline styles for LearnPress context. LearnPress's "lesson
		// content is empty" notice hides while the quiz is on the page (it
		// isn't for students who aren't enrolled).
		wp_add_inline_style(
			'ppq-quiz',
			'
			.ppq-learnpress-quiz {
				margin-top: 2rem;
				padding-top: 2rem;
				border-top: 1px solid #e0e0e0;
			}
			body:has(.ppq-learnpress-quiz) .learn-press-message.notice {
				display: none;
			}
		'
		);
	}

	/**
	 * Map LearnPress Instructor role to PPQ teacher capabilities
	 *
	 * Grants pressprimer_quiz_manage_own and related capabilities to the
	 * lp_teacher role so instructors can create and manage their own
	 * quizzes, questions, and banks.
	 *
	 * @since 2.1.0
	 */
	private function map_instructor_capabilities() {
		$instructor = get_role( 'lp_teacher' );

		if ( ! $instructor ) {
			return;
		}

		// Only add capabilities if the role doesn't already have them.
		if ( ! $instructor->has_cap( 'pressprimer_quiz_manage_own' ) ) {
			$instructor->add_cap( 'pressprimer_quiz_manage_own' );
			$instructor->add_cap( 'pressprimer_quiz_view_results_own' );
			$instructor->add_cap( 'pressprimer_quiz_take_quiz' );
		}
	}

	/**
	 * Check if user is a LearnPress Instructor
	 *
	 * @since 2.1.0
	 *
	 * @param bool $has_capability Whether user has teacher capability.
	 * @param int  $user_id        User ID.
	 * @return bool Modified capability.
	 */
	public function check_instructor_capability( $has_capability, $user_id ) {
		if ( $has_capability ) {
			return $has_capability;
		}

		// Check if user is a LearnPress Instructor.
		$user = get_userdata( $user_id );
		if ( $user && in_array( 'lp_teacher', (array) $user->roles, true ) ) {
			return true;
		}

		return $has_capability;
	}

	/**
	 * Register REST routes
	 *
	 * @since 2.0.0
	 */
	public function register_rest_routes() {
		register_rest_route(
			'ppq/v1',
			'/learnpress/quizzes/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_search_quizzes' ),
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'search' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'recent' => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'ppq/v1',
			'/learnpress/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_get_status' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * REST endpoint: Search quizzes
	 *
	 * @since 2.0.0
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function rest_search_quizzes( $request ) {
		global $wpdb;

		$table  = $wpdb->prefix . 'ppq_quizzes';
		$recent = $request->get_param( 'recent' );

		// Users with manage_all see every published quiz; teacher-scoped users
		// see only their own. Same rule applies to both recent and search.
		$can_see_all = current_user_can( 'pressprimer_quiz_manage_all' );

		if ( $recent ) {
			if ( $can_see_all ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- REST search results, not suitable for caching
				$quizzes = $wpdb->get_results(
					"SELECT id, title FROM {$table} WHERE status = 'published' ORDER BY id DESC LIMIT 50" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- REST search results, not suitable for caching
				$quizzes = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, title FROM {$table} WHERE status = 'published' AND owner_id = %d ORDER BY id DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						get_current_user_id()
					)
				);
			}

			return new WP_REST_Response(
				array(
					'success' => true,
					'quizzes' => $quizzes,
				)
			);
		}

		$search = $request->get_param( 'search' );

		if ( empty( $search ) || strlen( $search ) < 2 ) {
			return new WP_REST_Response(
				array(
					'success' => true,
					'quizzes' => array(),
				)
			);
		}

		if ( $can_see_all ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- REST search results, not suitable for caching
			$quizzes = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, title FROM {$table} WHERE title LIKE %s AND status = 'published' ORDER BY title ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'%' . $wpdb->esc_like( $search ) . '%'
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- REST search results, not suitable for caching
			$quizzes = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, title FROM {$table} WHERE title LIKE %s AND status = 'published' AND owner_id = %d ORDER BY title ASC LIMIT 20", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'%' . $wpdb->esc_like( $search ) . '%',
					get_current_user_id()
				)
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'quizzes' => $quizzes,
			)
		);
	}

	/**
	 * REST endpoint: Get LearnPress integration status
	 *
	 * @since 2.0.0
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function rest_get_status( $request ) {
		$status = array(
			'active'      => defined( 'LEARNPRESS_VERSION' ),
			'version'     => defined( 'LEARNPRESS_VERSION' ) ? LEARNPRESS_VERSION : null,
			'min_version' => self::MIN_VERSION,
			'compatible'  => $this->is_learnpress_active(),
			'integration' => 'working',
		);

		// Count how many LearnPress lessons have PPQ quizzes attached.
		if ( $status['active'] ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Status count query, not suitable for caching
			$count                      = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''",
					self::META_KEY_QUIZ_ID
				)
			);
			$status['attached_quizzes'] = (int) $count;
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'status'  => $status,
			)
		);
	}
}
