<?php
/**
 * Email Service
 *
 * Handles sending quiz results via email.
 *
 * @package PressPrimer_Quiz
 * @subpackage Services
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email Service class
 *
 * Provides email functionality for quiz results.
 *
 * @since 1.0.0
 */
class PressPrimer_Quiz_Email_Service {

	/**
	 * Send results email
	 *
	 * Sends quiz results to specified email address.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $attempt_id Attempt ID.
	 * @param string $to_email Recipient email address.
	 * @return bool True on success, false on failure.
	 */
	public static function send_results( $attempt_id, $to_email ) {
		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );
		if ( ! $attempt || 'submitted' !== $attempt->status ) {
			return false;
		}

		// Load quiz
		$quiz = $attempt->get_quiz();
		if ( ! $quiz ) {
			return false;
		}

		// Validate email
		if ( ! is_email( $to_email ) ) {
			return false;
		}

		// Get email settings
		$settings   = get_option( 'pressprimer_quiz_settings', [] );
		$from_name  = isset( $settings['email_from_name'] ) && $settings['email_from_name']
			? $settings['email_from_name']
			: get_bloginfo( 'name' );
		$from_email = isset( $settings['email_from_email'] ) && $settings['email_from_email']
			? $settings['email_from_email']
			: get_bloginfo( 'admin_email' );

		// Get subject and body templates
		$subject_template = isset( $settings['email_results_subject'] ) && $settings['email_results_subject']
			? $settings['email_results_subject']
			: __( 'Your results for {quiz_title}', 'pressprimer-quiz' );
		$body_template    = isset( $settings['email_results_body'] ) && $settings['email_results_body']
			? $settings['email_results_body']
			: self::get_default_body_template();

		// Get student names
		$first_name   = self::get_first_name( $attempt );
		$student_name = self::get_student_name( $attempt );

		// Build token replacements
		$tokens = [
			'{first_name}'   => $first_name,
			'{student_name}' => $student_name, // Keep for backwards compatibility
			'{quiz_title}'   => $quiz->title,
			'{score}'        => round( (float) $attempt->score_percent, 1 ) . '%',
			'{passed}'       => $attempt->passed ? __( 'Passed', 'pressprimer-quiz' ) : __( 'Failed', 'pressprimer-quiz' ),
			'{date}'         => PressPrimer_Quiz_Helpers::format_local_datetime( $attempt->finished_at ),
			'{points}'       => number_format_i18n( $attempt->score_points, 2 ),
			'{max_points}'   => number_format_i18n( $attempt->max_points, 2 ),
			'{site_name}'    => get_bloginfo( 'name' ),
			'{site_url}'     => home_url(),
		];

		// Get results URL and build button HTML for token
		$results_url = self::get_results_url( $attempt );
		if ( $results_url ) {
			$tokens['{results_url}'] = self::build_results_button_html( $results_url );
		} else {
			$tokens['{results_url}'] = '';
		}

		// Build results summary HTML for token
		$results_summary_html        = self::build_results_summary_html( $attempt );
		$tokens['{results_summary}'] = $results_summary_html;

		// Per-question recap for the {answers_summary} token (gated on the
		// quiz's review display settings — may resolve to '').
		$tokens['{answers_summary}'] = self::build_answers_summary_html( $attempt, $quiz );

		/**
		 * Filters the results email's tokens before they are replaced.
		 *
		 * Add a token as '{name}' => value. Values are used as given: the
		 * subject is plain text, and the body is filtered through
		 * wp_kses_post(), so a value may hold the HTML that allows. List added
		 * tokens in the template help with
		 * pressprimer_quiz_results_email_token_help.
		 *
		 * @since 3.2.0
		 *
		 * @param array                    $tokens  Token => value.
		 * @param PressPrimer_Quiz_Attempt $attempt The submitted attempt.
		 * @param PressPrimer_Quiz_Quiz    $quiz    The attempt's quiz.
		 */
		$filtered = apply_filters( 'pressprimer_quiz_results_email_tokens', $tokens, $attempt, $quiz );
		if ( is_array( $filtered ) ) {
			$tokens = $filtered;
		}

		// Replace tokens in subject
		$subject = str_replace( array_keys( $tokens ), array_values( $tokens ), $subject_template );

		// Replace tokens in body
		$body_text = str_replace( array_keys( $tokens ), array_values( $tokens ), $body_template );

		// v2.3 image support — strip embedded <img> tags from the body so
		// uploaded question images are not sent as inline image references.
		// Recipients behind paywalls or with strict email clients would
		// otherwise see broken images; instead we substitute an "[Image]"
		// placeholder linking back to the site for full content. Only the
		// body content is affected — the email scaffold's logo and other
		// plugin-controlled imagery added by build_html_email() below are
		// untouched because they are inserted after this substitution.
		$body_text = preg_replace(
			'/<img\b[^>]*>/i',
			'<em>[' . esc_html__( 'Image', 'pressprimer-quiz' ) . ']</em>',
			$body_text
		);

		// Build HTML email
		$html_body = self::build_html_email( $body_text, $attempt, $quiz, $tokens );

		// Set headers
		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $from_name . ' <' . $from_email . '>',
		];

		// Send email
		$sent = wp_mail( $to_email, $subject, $html_body, $headers );

		// Log event if sent successfully
		if ( $sent ) {
			do_action( 'pressprimer_quiz_results_email_sent', $attempt_id, $to_email );
		}

		return $sent;
	}

	/**
	 * Tokens add-ons supply to the results email, for the template help
	 *
	 * Free's own tokens are listed by the Email tab itself. The sample is
	 * what the test email shows for the token.
	 *
	 * @since 3.2.0
	 *
	 * @return array[] List of { token, description, sample }.
	 */
	public static function get_results_token_help() {
		/**
		 * Filters the add-on tokens listed in the results email template help.
		 *
		 * Add each token that pressprimer_quiz_results_email_tokens supplies,
		 * as '{name}' => array( 'description' => ..., 'sample' => ... ). The
		 * sample (optional) is the value the test email shows; a plain string
		 * is taken as the description.
		 *
		 * @since 3.2.0
		 *
		 * @param array $help Token => array( 'description', 'sample' ). Empty by default.
		 */
		$help = apply_filters( 'pressprimer_quiz_results_email_token_help', [] );

		$items = [];
		if ( ! is_array( $help ) ) {
			return $items;
		}

		foreach ( $help as $token => $entry ) {
			$token = sanitize_text_field( (string) $token );
			if ( '' === $token ) {
				continue;
			}

			$entry   = is_array( $entry ) ? $entry : [ 'description' => $entry ];
			$items[] = [
				'token'       => $token,
				'description' => isset( $entry['description'] ) ? sanitize_text_field( (string) $entry['description'] ) : '',
				'sample'      => isset( $entry['sample'] ) ? (string) $entry['sample'] : '',
			];
		}

		return $items;
	}

	/**
	 * Get student first name from attempt
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return string Student first name.
	 */
	private static function get_first_name( $attempt ) {
		if ( $attempt->user_id ) {
			$user = get_userdata( $attempt->user_id );
			if ( $user ) {
				// Try first_name, fall back to display_name
				$first_name = get_user_meta( $attempt->user_id, 'first_name', true );
				if ( $first_name ) {
					return $first_name;
				}
				// Try to get first word of display name
				$parts = explode( ' ', $user->display_name );
				return $parts[0];
			}
		}

		if ( $attempt->guest_name ) {
			// Try to get first word of guest name
			$parts = explode( ' ', $attempt->guest_name );
			return $parts[0];
		}

		/* translators: Used in email greeting "Hi there" when name is unknown */
		return __( 'there', 'pressprimer-quiz' );
	}

	/**
	 * Get student display name from attempt
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return string Student display name.
	 */
	private static function get_student_name( $attempt ) {
		if ( $attempt->user_id ) {
			$user = get_userdata( $attempt->user_id );
			if ( $user ) {
				return $user->display_name;
			}
		}

		if ( $attempt->guest_name ) {
			return $attempt->guest_name;
		}

		if ( $attempt->guest_email ) {
			return $attempt->guest_email;
		}

		/* translators: Default name when student name is unknown */
		return __( 'Student', 'pressprimer-quiz' );
	}

	/**
	 * Get results URL for attempt
	 *
	 * Generates a secure URL for viewing quiz results.
	 * For guests, includes the secure token that expires after 30 days.
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return string Results URL.
	 */
	private static function get_results_url( $attempt ) {
		$base_url = '';

		// 1. The exact page where THIS attempt was started. It is recorded per
		// attempt (with the query string stripped), so it points at the specific
		// quiz instance that produced this email — regardless of whether the quiz
		// was placed with the block or the shortcode, and even when the same quiz
		// appears on more than one page.
		//
		// A source page of just the site root means the ?page_id=N was stripped
		// at capture on a site using "plain" permalinks; skip it and let the
		// content search below resolve the page's real permalink instead.
		if ( ! empty( $attempt->source_url )
			&& untrailingslashit( $attempt->source_url ) !== untrailingslashit( home_url() ) ) {
			$base_url = $attempt->source_url;
		}

		// 2. Fallback for attempts with no recorded source page (e.g. created
		// before source capture, or where no referrer was available): find a
		// published page that embeds the quiz, matching both the block and the
		// shortcode.
		if ( empty( $base_url ) ) {
			$quiz = $attempt->get_quiz();
			if ( $quiz ) {
				$base_url = self::find_quiz_page_url( (int) $quiz->id );
			}
		}

		// 3. Last resort: the site home.
		if ( empty( $base_url ) ) {
			$base_url = home_url( '/' );
		}

		// Appends ?attempt=N (plus the secure token for guests) so the page
		// renders this attempt's results.
		return $attempt->get_results_url( $base_url );
	}

	/**
	 * Find a published page/post that embeds a quiz.
	 *
	 * Matches the quiz block (pressprimer-quiz/quiz with "quizId":N) and the
	 * shortcode in every form — double-quoted, single-quoted, and unquoted
	 * (id="N" / id='N' / id=N) — so a "view results" link resolves however the
	 * quiz was placed. Pages are preferred over posts, and the lowest ID wins for
	 * determinism. This is only a fallback — get_results_url() uses the attempt's
	 * own source page first.
	 *
	 * @since 3.0.5
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return string Page permalink, or '' when none is found.
	 */
	private static function find_quiz_page_url( $quiz_id ) {
		global $wpdb;

		$quiz_id = (int) $quiz_id;
		if ( $quiz_id <= 0 ) {
			return '';
		}

		// Block form: quizId is serialized first as the block's primary attribute,
		// so it is followed by either '}' (only attribute) or ',' (more follow).
		$block_end = '%' . $wpdb->esc_like( 'pressprimer-quiz/quiz {"quizId":' . $quiz_id . '}' ) . '%';
		$block_mid = '%' . $wpdb->esc_like( 'pressprimer-quiz/quiz {"quizId":' . $quiz_id . ',' ) . '%';

		// Shortcode form: double-quoted, single-quoted, or unquoted. The unquoted
		// value is anchored to its terminator (a closing ']' or a space before the
		// next attribute) so that id=1 cannot also match id=10 or id=100.
		$sc_double     = '%' . $wpdb->esc_like( '[pressprimer_quiz id="' . $quiz_id . '"' ) . '%';
		$sc_single     = '%' . $wpdb->esc_like( "[pressprimer_quiz id='" . $quiz_id . "'" ) . '%';
		$sc_bare_close = '%' . $wpdb->esc_like( '[pressprimer_quiz id=' . $quiz_id . ']' ) . '%';
		$sc_bare_space = '%' . $wpdb->esc_like( '[pressprimer_quiz id=' . $quiz_id . ' ' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Content scan for the embedding page; fallback only, values bound through prepare().
		$page_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_status = 'publish'
				AND post_type IN ( 'post', 'page' )
				AND (
					post_content LIKE %s OR post_content LIKE %s
					OR post_content LIKE %s OR post_content LIKE %s
					OR post_content LIKE %s OR post_content LIKE %s
				)
				ORDER BY ( post_type = 'page' ) DESC, ID ASC
				LIMIT 1",
				$block_end,
				$block_mid,
				$sc_double,
				$sc_single,
				$sc_bare_close,
				$sc_bare_space
			)
		);

		return $page_id ? (string) get_permalink( (int) $page_id ) : '';
	}

	/**
	 * Build HTML email body
	 *
	 * Creates formatted HTML email with results summary.
	 *
	 * @since 1.0.0
	 *
	 * @param string                   $body_text Body text with tokens replaced.
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @param PressPrimer_Quiz_Quiz    $quiz Quiz object.
	 * @param array                    $tokens Token replacements.
	 * @return string HTML email body.
	 */
	private static function build_html_email( $body_text, $attempt, $quiz, $tokens ) {
		$settings = get_option( 'pressprimer_quiz_settings', [] );
		$logo_url = isset( $settings['email_logo_url'] ) ? $settings['email_logo_url'] : '';

		$passed_status = $attempt->passed
			? __( 'PASSED', 'pressprimer-quiz' )
			: __( 'FAILED', 'pressprimer-quiz' );
		$passed_color  = $attempt->passed ? '#10b981' : '#ef4444';
		$passed_bg     = $attempt->passed ? '#f0fdf4' : '#fef2f2';

		// Get counts
		$correct_count = 0;
		$total_count   = 0;
		$items         = $attempt->get_result_items();
		foreach ( $items as $item ) {
			++$total_count;
			if ( $item->is_correct ) {
				++$correct_count;
			}
		}

		// Build header HTML
		$header_html = self::build_email_header( $logo_url, $attempt, $quiz );

		// Build footer HTML
		$footer_html = self::build_email_footer( $attempt, $quiz );

		// Inline styles required: Email clients do not support external stylesheets.
		ob_start();
		?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<style>
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
			line-height: 1.6;
			color: #333333;
			background-color: #f5f5f5;
			margin: 0;
			padding: 0;
		}
		.email-container {
			max-width: 600px;
			margin: 20px auto;
			background-color: #ffffff;
			border-radius: 8px;
			overflow: hidden;
			box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
		}
		.email-header {
			background-color: #ffffff;
			padding: 30px 20px;
			text-align: center;
			border-bottom: 1px solid #e5e5e5;
		}
		.email-header img {
			max-width: 400px;
			max-height: 150px;
			height: auto;
		}
		.email-header h1 {
			margin: 0;
			font-size: 24px;
			font-weight: 700;
			color: #1a1a1a;
		}
		.email-body {
			padding: 30px 20px;
		}
		.message-content {
			line-height: 1.8;
			color: #4b5563;
		}
		.message-content p {
			margin: 0 0 15px;
		}
		.cta-button {
			display: inline-block;
			padding: 12px 30px;
			background-color: #3b82f6;
			color: #ffffff;
			text-decoration: none;
			border-radius: 6px;
			font-weight: 600;
			margin: 20px 0;
		}
		.email-footer {
			background-color: #f9fafb;
			padding: 20px;
			text-align: center;
			color: #6b7280;
			font-size: 14px;
			border-top: 1px solid #e5e5e5;
		}
		.email-footer p {
			margin: 5px 0;
		}
	</style>
</head>
<body>
	<div class="email-container">
		<?php echo wp_kses_post( $header_html ); ?>

		<div class="email-body">
			<div class="message-content">
				<?php echo wp_kses_post( nl2br( $body_text ) ); ?>
			</div>
		</div>

		<?php echo wp_kses_post( $footer_html ); ?>
	</div>
</body>
</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * Build results summary HTML for token
	 *
	 * Creates the visual score box HTML that can be inserted via {results_summary} token.
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @return string HTML for results summary.
	 */
	private static function build_results_summary_html( $attempt ) {
		$passed_status = $attempt->passed
			? __( 'PASSED', 'pressprimer-quiz' )
			: __( 'FAILED', 'pressprimer-quiz' );
		$passed_color  = $attempt->passed ? '#10b981' : '#ef4444';
		$passed_bg     = $attempt->passed ? '#f0fdf4' : '#fef2f2';

		// Get counts
		$correct_count = 0;
		$total_count   = 0;
		$items         = $attempt->get_result_items();
		foreach ( $items as $item ) {
			++$total_count;
			if ( $item->is_correct ) {
				++$correct_count;
			}
		}

		$details_text = sprintf(
			/* translators: 1: correct count, 2: total count */
			__( '%1$d / %2$d correct', 'pressprimer-quiz' ),
			(int) $correct_count,
			(int) $total_count
		);

		// Build inline-styled HTML (email-safe)
		$html  = '<div style="background-color: ' . esc_attr( $passed_bg ) . '; border: 2px solid ' . esc_attr( $passed_color ) . '; border-radius: 8px; padding: 20px; text-align: center; margin-bottom: 20px;">';
		$html .= '<div style="font-size: 48px; font-weight: 700; color: #1a1a1a; margin: 0 0 10px;">' . esc_html( round( (float) $attempt->score_percent, 1 ) ) . '%</div>';
		$html .= '<div style="font-size: 16px; color: #666666; margin-bottom: 15px;">' . esc_html( $details_text ) . '</div>';
		$html .= '<div style="display: inline-block; padding: 10px 20px; background-color: ' . esc_attr( $passed_color ) . '; color: #ffffff; border-radius: 4px; font-weight: 600; font-size: 14px;">' . esc_html( $passed_status ) . '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Build test results summary HTML for test emails
	 *
	 * Creates sample visual score box HTML for test emails.
	 *
	 * @since 1.0.0
	 *
	 * @return string HTML for results summary.
	 */
	private static function build_test_results_summary_html() {
		$passed_color = '#10b981';
		$passed_bg    = '#f0fdf4';

		$details_text = sprintf(
			/* translators: 1: correct count, 2: total count */
			__( '%1$d / %2$d correct', 'pressprimer-quiz' ),
			17,
			20
		);

		// Build inline-styled HTML (email-safe)
		$html  = '<div style="background-color: ' . esc_attr( $passed_bg ) . '; border: 2px solid ' . esc_attr( $passed_color ) . '; border-radius: 8px; padding: 20px; text-align: center; margin-bottom: 20px;">';
		$html .= '<div style="font-size: 48px; font-weight: 700; color: #1a1a1a; margin: 0 0 10px;">85%</div>';
		$html .= '<div style="font-size: 16px; color: #666666; margin-bottom: 15px;">' . esc_html( $details_text ) . '</div>';
		$html .= '<div style="display: inline-block; padding: 10px 20px; background-color: ' . esc_attr( $passed_color ) . '; color: #ffffff; border-radius: 4px; font-weight: 600; font-size: 14px;">' . esc_html__( 'PASSED', 'pressprimer-quiz' ) . '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Build answers summary HTML for the {answers_summary} token
	 *
	 * Per-question recap: stem, the student's selected answer(s), and a
	 * correct/incorrect/not-answered marker, in attempt order. Correct-answer
	 * text is never included — the recap shows what the student chose and
	 * whether it was right, nothing an email leak could turn into an answer
	 * key beyond the stems themselves.
	 *
	 * Exam-security gate: renders only what the on-site review would show.
	 * Requires the quiz's resolved show_question_review AND a show_answers
	 * policy that permits review for this attempt (after_pass honors the
	 * passed flag). Returns '' when gated, matching the {results_url}
	 * empty-token precedent.
	 *
	 * @since 3.1.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @param PressPrimer_Quiz_Quiz    $quiz    Quiz object.
	 * @return string HTML for the recap, or '' when gated or empty.
	 */
	private static function build_answers_summary_html( $attempt, $quiz ) {
		if ( ! $quiz->resolve_display_option( 'show_question_review' ) ) {
			return '';
		}

		if ( 'never' === $quiz->show_answers ) {
			return '';
		}

		if ( 'after_pass' === $quiz->show_answers && ! $attempt->passed ) {
			return '';
		}

		$items = $attempt->get_result_items();
		if ( empty( $items ) ) {
			return '';
		}

		$rows   = '';
		$number = 0;

		foreach ( $items as $item ) {
			$revision = $item->get_question_revision();
			if ( ! $revision ) {
				continue;
			}

			++$number;

			$stem = wp_strip_all_tags( $revision->stem );

			// Resolve selected revision indices to answer text.
			$selected       = $item->get_selected_answers();
			$answers        = $revision->get_answers();
			$selected_texts = [];
			foreach ( $selected as $answer_index ) {
				if ( isset( $answers[ $answer_index ]['text'] ) ) {
					$selected_texts[] = wp_strip_all_tags( $answers[ $answer_index ]['text'] );
				}
			}

			if ( empty( $selected_texts ) ) {
				$marker_label = __( 'Not answered', 'pressprimer-quiz' );
				$marker_color = '#666666';
				$answer_text  = '&#8212;';
			} else {
				$answer_text = esc_html( implode( ', ', $selected_texts ) );
				if ( $item->is_correct ) {
					$marker_label = __( 'Correct', 'pressprimer-quiz' );
					$marker_color = '#10b981';
				} else {
					$marker_label = __( 'Incorrect', 'pressprimer-quiz' );
					$marker_color = '#ef4444';
				}
			}

			$rows .= '<div style="padding: 10px 0; border-bottom: 1px solid #eeeeee;">';
			$rows .= '<div style="font-weight: 600; color: #1a1a1a; margin-bottom: 4px;">' . esc_html( $number . '. ' ) . esc_html( $stem ) . '</div>';
			$rows .= '<div style="font-size: 14px; color: #666666;">' . esc_html__( 'Your answer:', 'pressprimer-quiz' ) . ' ' . $answer_text;
			$rows .= ' <span style="color: ' . esc_attr( $marker_color ) . '; font-weight: 600;">&#8226; ' . esc_html( $marker_label ) . '</span></div>';
			$rows .= '</div>';
		}

		if ( '' === $rows ) {
			return '';
		}

		$html  = '<div style="margin-bottom: 20px;">';
		$html .= '<div style="font-size: 16px; font-weight: 700; color: #1a1a1a; margin-bottom: 6px;">' . esc_html__( 'Your Answers', 'pressprimer-quiz' ) . '</div>';
		$html .= $rows;
		$html .= '</div>';

		return $html;
	}

	/**
	 * Build test answers summary HTML for test emails
	 *
	 * Seeded three-row preview of the {answers_summary} token.
	 *
	 * @since 3.1.0
	 *
	 * @return string HTML for the sample recap.
	 */
	private static function build_test_answers_summary_html() {
		$sample_rows = [
			[
				'stem'   => __( 'Which planet is known as the Red Planet?', 'pressprimer-quiz' ),
				'answer' => __( 'Mars', 'pressprimer-quiz' ),
				'label'  => __( 'Correct', 'pressprimer-quiz' ),
				'color'  => '#10b981',
			],
			[
				'stem'   => __( 'What is the boiling point of water at sea level?', 'pressprimer-quiz' ),
				'answer' => __( '90°C', 'pressprimer-quiz' ),
				'label'  => __( 'Incorrect', 'pressprimer-quiz' ),
				'color'  => '#ef4444',
			],
			[
				'stem'   => __( 'True or false: sound travels faster in water than in air.', 'pressprimer-quiz' ),
				'answer' => __( 'True', 'pressprimer-quiz' ),
				'label'  => __( 'Correct', 'pressprimer-quiz' ),
				'color'  => '#10b981',
			],
		];

		$rows   = '';
		$number = 0;
		foreach ( $sample_rows as $row ) {
			++$number;
			$rows .= '<div style="padding: 10px 0; border-bottom: 1px solid #eeeeee;">';
			$rows .= '<div style="font-weight: 600; color: #1a1a1a; margin-bottom: 4px;">' . esc_html( $number . '. ' ) . esc_html( $row['stem'] ) . '</div>';
			$rows .= '<div style="font-size: 14px; color: #666666;">' . esc_html__( 'Your answer:', 'pressprimer-quiz' ) . ' ' . esc_html( $row['answer'] );
			$rows .= ' <span style="color: ' . esc_attr( $row['color'] ) . '; font-weight: 600;">&#8226; ' . esc_html( $row['label'] ) . '</span></div>';
			$rows .= '</div>';
		}

		$html  = '<div style="margin-bottom: 20px;">';
		$html .= '<div style="font-size: 16px; font-weight: 700; color: #1a1a1a; margin-bottom: 6px;">' . esc_html__( 'Your Answers', 'pressprimer-quiz' ) . '</div>';
		$html .= $rows;
		$html .= '</div>';

		return $html;
	}

	/**
	 * Build results button HTML for token
	 *
	 * Creates the "View Full Results" button HTML.
	 *
	 * @since 1.0.0
	 *
	 * @param string $url   The URL.
	 * @param string $label Optional button label. Default 'View Full Results'.
	 * @return string HTML for button.
	 */
	private static function build_results_button_html( $url, $label = '' ) {
		if ( empty( $label ) ) {
			$label = __( 'View Full Results', 'pressprimer-quiz' );
		}
		$html  = '<div style="text-align: center; margin: 20px 0;">';
		$html .= '<a href="' . esc_url( $url ) . '" style="display: inline-block; padding: 12px 30px; background-color: #3b82f6; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: 600;">';
		$html .= esc_html( $label );
		$html .= '</a>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Build email header HTML
	 *
	 * @since 1.0.0
	 *
	 * @param string                   $logo_url Logo URL.
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @param PressPrimer_Quiz_Quiz    $quiz Quiz object.
	 * @return string Header HTML.
	 */
	private static function build_email_header( $logo_url, $attempt, $quiz ) {
		ob_start();
		?>
		<div class="email-header">
			<?php if ( $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
			<?php else : ?>
				<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
			<?php endif; ?>
		</div>
		<?php
		$header = ob_get_clean();

		/**
		 * Filter the email header HTML.
		 *
		 * @since 1.0.0
		 *
		 * @param string      $header Header HTML.
		 * @param string      $logo_url Logo URL.
		 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
		 * @param PressPrimer_Quiz_Quiz    $quiz Quiz object.
		 */
		return apply_filters( 'pressprimer_quiz_email_header', $header, $logo_url, $attempt, $quiz );
	}

	/**
	 * Build email footer HTML
	 *
	 * @since 1.0.0
	 *
	 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
	 * @param PressPrimer_Quiz_Quiz    $quiz Quiz object.
	 * @return string Footer HTML.
	 */
	private static function build_email_footer( $attempt, $quiz ) {
		$footer = '<div class="email-footer">' . self::build_footer_inner() . '</div>';

		/**
		 * Filter the email footer HTML.
		 *
		 * @since 1.0.0
		 *
		 * @param string      $footer Footer HTML.
		 * @param PressPrimer_Quiz_Attempt $attempt Attempt object.
		 * @param PressPrimer_Quiz_Quiz    $quiz Quiz object.
		 */
		return apply_filters( 'pressprimer_quiz_email_footer', $footer, $attempt, $quiz );
	}

	/**
	 * Build the footer's inner content.
	 *
	 * When the email_footer_text setting is set, its text renders instead of
	 * the default "sent from" paragraphs: tokens are replaced, the result is
	 * sanitized with wp_kses_post(), and line breaks become <br>. Text that
	 * sanitizes to nothing falls back to the default so the footer is never
	 * an empty block. Shared by the results email and the settings-page test
	 * email; the pressprimer_quiz_email_footer filter runs on the wrapped
	 * result afterwards (results path only, matching pre-3.1 behavior).
	 *
	 * @since 3.1.0
	 *
	 * @return string Footer inner HTML (without the .email-footer wrapper).
	 */
	private static function build_footer_inner() {
		$settings = get_option( 'pressprimer_quiz_settings', [] );
		$custom   = isset( $settings['email_footer_text'] ) ? trim( (string) $settings['email_footer_text'] ) : '';

		if ( '' !== $custom ) {
			$tokens = [
				'{site_name}' => get_bloginfo( 'name' ),
				'{site_url}'  => home_url(),
				'{year}'      => wp_date( 'Y' ),
			];

			$custom = str_replace( array_keys( $tokens ), array_values( $tokens ), $custom );
			$custom = trim( wp_kses_post( $custom ) );

			if ( '' !== $custom ) {
				return nl2br( $custom );
			}
		}

		ob_start();
		?>
		<p>
			<?php
			printf(
				/* translators: %s: site name */
				esc_html__( 'This email was sent from %s', 'pressprimer-quiz' ),
				esc_html( get_bloginfo( 'name' ) )
			);
			?>
		</p>
		<p><?php echo esc_html( home_url() ); ?></p>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get default email body template
	 *
	 * @since 1.0.0
	 *
	 * @return string Default body template.
	 */
	private static function get_default_body_template() {
		return __(
			'{results_summary}

Hi {first_name},

You recently completed the quiz "{quiz_title}".

Here are your results:
- Score: {score}
- Status: {passed}
- Date: {date}

Good luck with your studies!

{results_url}',
			'pressprimer-quiz'
		);
	}

	/**
	 * Send test email
	 *
	 * Sends a test email using the current template settings.
	 *
	 * @since 1.0.0
	 *
	 * @param string $to_email Recipient email address.
	 * @param string $type     Email type ('results' or 'welcome'). Default 'results'.
	 * @return bool True on success, false on failure.
	 */
	public static function send_test_email( $to_email, $type = 'results' ) {
		// Validate email.
		if ( ! is_email( $to_email ) ) {
			return false;
		}

		// Get current user info for test data.
		$current_user = wp_get_current_user();
		$first_name   = $current_user->first_name ?: $current_user->display_name;
		$parts        = explode( ' ', $first_name );
		$first_name   = $parts[0];

		// Get email settings.
		$settings   = get_option( 'pressprimer_quiz_settings', [] );
		$from_name  = isset( $settings['email_from_name'] ) && $settings['email_from_name']
			? $settings['email_from_name']
			: get_bloginfo( 'name' );
		$from_email = isset( $settings['email_from_email'] ) && $settings['email_from_email']
			? $settings['email_from_email']
			: get_bloginfo( 'admin_email' );

		// Get subject and body templates based on type.
		if ( 'welcome' === $type ) {
			// Welcome email template.
			$default_subject  = __( 'Welcome to {site_name}', 'pressprimer-quiz' );
			$default_body     = self::get_default_welcome_body_template();
			$subject_template = isset( $settings['educator_welcome_email_subject'] ) && $settings['educator_welcome_email_subject']
				? $settings['educator_welcome_email_subject']
				: $default_subject;
			$body_template    = isset( $settings['educator_welcome_email_body'] ) && $settings['educator_welcome_email_body']
				? $settings['educator_welcome_email_body']
				: $default_body;

			// Build sample token replacements for welcome email.
			$tokens = [
				'{student_name}'  => $current_user->display_name ?: __( 'Test Student', 'pressprimer-quiz' ),
				'{student_email}' => $to_email,
				'{teacher_name}'  => $current_user->display_name ?: __( 'Test Teacher', 'pressprimer-quiz' ),
				'{group_name}'    => __( 'Sample Group', 'pressprimer-quiz' ),
				'{site_name}'     => get_bloginfo( 'name' ),
				'{reset_link}'    => wp_lostpassword_url(),
				'{login_url}'     => wp_login_url(),
			];
		} elseif ( 'reminder' === $type ) {
			// Assignment reminder email template.
			$default_subject  = __( 'Reminder: {quiz_title} is {due_timing}', 'pressprimer-quiz' );
			$default_body     = self::get_default_reminder_body_template();
			$subject_template = isset( $settings['educator_reminder_email_subject'] ) && $settings['educator_reminder_email_subject']
				? $settings['educator_reminder_email_subject']
				: $default_subject;
			$body_template    = isset( $settings['educator_reminder_email_body'] ) && $settings['educator_reminder_email_body']
				? $settings['educator_reminder_email_body']
				: $default_body;

			// Build sample token replacements for reminder email.
			$tokens = [
				'{first_name}'   => $first_name ?: __( 'there', 'pressprimer-quiz' ),
				'{student_name}' => $current_user->display_name ?: __( 'Test Student', 'pressprimer-quiz' ),
				'{quiz_title}'   => __( 'Sample Quiz', 'pressprimer-quiz' ),
				'{due_date}'     => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( '+3 days' ) ),
				'{due_timing}'   => __( 'due in 3 days', 'pressprimer-quiz' ),
				'{quiz_url}'     => self::build_results_button_html( home_url( '/sample-quiz/' ), __( 'Take Quiz Now', 'pressprimer-quiz' ) ),
				'{site_name}'    => get_bloginfo( 'name' ),
			];
		} elseif ( 'sr_reminder' === $type ) {
			// Spaced repetition review reminder email template.
			$default_subject  = __( 'You have questions due for review', 'pressprimer-quiz' );
			$default_body     = self::get_default_sr_reminder_body_template();
			$subject_template = isset( $settings['school_sr_reminder_email_subject'] ) && $settings['school_sr_reminder_email_subject']
				? $settings['school_sr_reminder_email_subject']
				: $default_subject;
			$body_template    = isset( $settings['school_sr_reminder_email_body'] ) && $settings['school_sr_reminder_email_body']
				? $settings['school_sr_reminder_email_body']
				: $default_body;

			// Build sample token replacements for SR reminder email.
			$tokens = [
				'{first_name}'   => $first_name ?: __( 'there', 'pressprimer-quiz' ),
				'{student_name}' => $current_user->display_name ?: __( 'Test Student', 'pressprimer-quiz' ),
				'{due_count}'    => '12',
				'{review_url}'   => self::build_results_button_html( home_url( '/review/' ), __( 'Start Review', 'pressprimer-quiz' ) ),
				'{site_name}'    => get_bloginfo( 'name' ),
			];
		} else {
			// Results email template (default).
			$subject_template = isset( $settings['email_results_subject'] ) && $settings['email_results_subject']
				? $settings['email_results_subject']
				: __( 'Your results for {quiz_title}', 'pressprimer-quiz' );
			$body_template    = isset( $settings['email_results_body'] ) && $settings['email_results_body']
				? $settings['email_results_body']
				: self::get_default_body_template();

			// Build sample token replacements for results email.
			$tokens = [
				'{first_name}'   => $first_name ?: __( 'there', 'pressprimer-quiz' ),
				'{student_name}' => $current_user->display_name ?: __( 'Test Student', 'pressprimer-quiz' ),
				'{quiz_title}'   => __( 'Sample Quiz', 'pressprimer-quiz' ),
				'{score}'        => '85%',
				'{passed}'       => __( 'Passed', 'pressprimer-quiz' ),
				'{date}'         => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'{points}'       => '17.00',
				'{max_points}'   => '20.00',
				'{site_name}'    => get_bloginfo( 'name' ),
				'{site_url}'     => home_url(),
			];

			// Build sample results summary HTML for test email.
			$tokens['{results_summary}'] = self::build_test_results_summary_html();

			// Build sample answers recap HTML for test email.
			$tokens['{answers_summary}'] = self::build_test_answers_summary_html();

			// Build results button HTML for test email.
			$tokens['{results_url}'] = self::build_results_button_html( home_url( '/sample-quiz-results/' ) );

			// Add-on tokens show their samples.
			foreach ( self::get_results_token_help() as $item ) {
				if ( ! isset( $tokens[ $item['token'] ] ) ) {
					$tokens[ $item['token'] ] = $item['sample'];
				}
			}
		}

		// Replace tokens in subject.
		$subject = str_replace( array_keys( $tokens ), array_values( $tokens ), $subject_template );
		$subject = '[' . __( 'TEST', 'pressprimer-quiz' ) . '] ' . $subject;

		// Replace tokens in body.
		$body_text = str_replace( array_keys( $tokens ), array_values( $tokens ), $body_template );

		// Build HTML email.
		$html_body = self::build_test_html_email( $body_text, $tokens );

		// Set headers.
		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'From: ' . $from_name . ' <' . $from_email . '>',
		];

		// Send email.
		return wp_mail( $to_email, $subject, $html_body, $headers );
	}

	/**
	 * Get default SR reminder email body template
	 *
	 * @since 2.2.3
	 *
	 * @return string Default SR reminder email body.
	 */
	private static function get_default_sr_reminder_body_template() {
		return 'Hi {first_name},

You have {due_count} questions due for review across your quizzes.

Practice makes perfect! Review these questions to strengthen your long-term retention.

{review_url}

Keep up the great work!';
	}

	/**
	 * Get default welcome email body template
	 *
	 * @since 1.0.0
	 *
	 * @return string Default welcome email body.
	 */
	private static function get_default_welcome_body_template() {
		return 'Hello {student_name},

{teacher_name} has added you to the group "{group_name}".

If you\'re a new user, or don\'t remember your current password, you can set a password by clicking the link below:

{reset_link}

After setting your password, you can log in to access your quizzes and assignments. Use this link to log in:

{login_url}

Best regards,
The {site_name} Team';
	}

	/**
	 * Get default reminder email body template
	 *
	 * @since 2.2.0
	 *
	 * @return string Default reminder email body.
	 */
	private static function get_default_reminder_body_template() {
		return 'Hi {student_name},

This is a friendly reminder about an upcoming assignment:

Quiz: {quiz_title}
Due: {due_date}

{quiz_url}

You are receiving this email because you have an incomplete assignment.';
	}

	/**
	 * Build test HTML email body
	 *
	 * Creates formatted HTML email for testing.
	 *
	 * @since 1.0.0
	 *
	 * @param string $body_text Body text with tokens replaced.
	 * @param array  $tokens Token replacements.
	 * @return string HTML email body.
	 */
	private static function build_test_html_email( $body_text, $tokens ) {
		$settings = get_option( 'pressprimer_quiz_settings', [] );
		$logo_url = isset( $settings['email_logo_url'] ) ? $settings['email_logo_url'] : '';

		// Build header HTML
		ob_start();
		?>
		<div class="email-header">
			<?php if ( $logo_url ) : ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
			<?php else : ?>
				<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
			<?php endif; ?>
		</div>
		<?php
		$header_html = ob_get_clean();

		// Build footer HTML — shared inner builder so the test email previews
		// the custom footer setting exactly like a real send.
		$footer_html = '<div class="email-footer">' . self::build_footer_inner() . '</div>';

		// Inline styles required: Email clients do not support external stylesheets.
		ob_start();
		?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<style>
		body {
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
			line-height: 1.6;
			color: #333333;
			background-color: #f5f5f5;
			margin: 0;
			padding: 0;
		}
		.email-container {
			max-width: 600px;
			margin: 20px auto;
			background-color: #ffffff;
			border-radius: 8px;
			overflow: hidden;
			box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
		}
		.email-header {
			background-color: #ffffff;
			padding: 30px 20px;
			text-align: center;
			border-bottom: 1px solid #e5e5e5;
		}
		.email-header img {
			max-width: 400px;
			max-height: 150px;
			height: auto;
		}
		.email-header h1 {
			margin: 0;
			font-size: 24px;
			font-weight: 700;
			color: #1a1a1a;
		}
		.email-body {
			padding: 30px 20px;
		}
		.test-banner {
			background-color: #fef3c7;
			border: 1px solid #f59e0b;
			border-radius: 6px;
			padding: 12px 16px;
			margin-bottom: 20px;
			text-align: center;
			color: #92400e;
			font-weight: 600;
		}
		.message-content {
			line-height: 1.8;
			color: #4b5563;
			margin: 20px 0;
		}
		.message-content p {
			margin: 0 0 15px;
		}
		.cta-button {
			display: inline-block;
			padding: 12px 30px;
			background-color: #3b82f6;
			color: #ffffff;
			text-decoration: none;
			border-radius: 6px;
			font-weight: 600;
			margin: 20px 0;
		}
		.email-footer {
			background-color: #f9fafb;
			padding: 20px;
			text-align: center;
			color: #6b7280;
			font-size: 14px;
			border-top: 1px solid #e5e5e5;
		}
		.email-footer p {
			margin: 5px 0;
		}
	</style>
</head>
<body>
	<div class="email-container">
		<?php echo wp_kses_post( $header_html ); ?>

		<div class="email-body">
			<div class="test-banner">
				<?php esc_html_e( 'This is a test email with sample data', 'pressprimer-quiz' ); ?>
			</div>

			<div class="message-content">
				<?php echo wp_kses_post( nl2br( $body_text ) ); ?>
			</div>
		</div>

		<?php echo wp_kses_post( $footer_html ); ?>
	</div>
</body>
</html>
		<?php
		return ob_get_clean();
	}

	/**
	 * Send results automatically on quiz completion
	 *
	 * Hooked to quiz submission if auto-send is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @param int $attempt_id Attempt ID.
	 */
	public static function maybe_send_on_completion( $attempt_id ) {
		$settings  = get_option( 'pressprimer_quiz_settings', [] );
		$auto_send = isset( $settings['email_results_auto_send'] ) && $settings['email_results_auto_send'];

		if ( ! $auto_send ) {
			return;
		}

		// Load attempt
		$attempt = PressPrimer_Quiz_Attempt::get( $attempt_id );
		if ( ! $attempt ) {
			return;
		}

		// Determine recipient
		$to_email = null;
		if ( $attempt->user_id ) {
			$user = get_userdata( $attempt->user_id );
			if ( $user ) {
				$to_email = $user->user_email;
			}
		} elseif ( $attempt->guest_email ) {
			$to_email = $attempt->guest_email;
		}

		if ( $to_email ) {
			self::send_results( $attempt_id, $to_email );
		}
	}
}
