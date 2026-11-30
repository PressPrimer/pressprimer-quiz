<?php
/**
 * Privacy Policy Guide Tests
 *
 * The suggested policy text (feature 10 FR-004.2): what Quiz stores, and the
 * note about the email sign-up, left out under white-label (A21 item 4).
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'pressprimer_quiz_white_label_active' ) ) {
	/**
	 * Stub: white-label, on when $GLOBALS['pressprimer_quiz_test_white_label'] is set.
	 *
	 * @return bool
	 */
	function pressprimer_quiz_white_label_active() {
		return ! empty( $GLOBALS['pressprimer_quiz_test_white_label'] );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Stub: escape text for HTML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Stub: translate and escape.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( $text );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	/**
	 * Stub: allowed post HTML (returned as given).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	function wp_kses_post( $html ) {
		return (string) $html;
	}
}

/**
 * Privacy policy guide test case.
 *
 * @since 3.2.0
 */
class Test_Privacy_Policy extends TestCase {

	/**
	 * White-label off.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['pressprimer_quiz_test_white_label'], $GLOBALS['pressprimer_quiz_test_filters'] );
	}

	/**
	 * The guide covers attempts, guests, consent, results emails and rights,
	 * with the notes marked as tutorial text.
	 */
	public function test_content_covers_what_quiz_stores() {
		$content = PressPrimer_Quiz_Privacy::policy_content();

		foreach ( array( 'Quiz attempts', 'Taking a quiz without an account', 'Results emails', 'Your rights', '30 days', 'when you gave it' ) as $part ) {
			$this->assertStringContainsString( $part, $content, $part );
		}

		$this->assertStringContainsString( '<p class="privacy-policy-tutorial">', $content );
		$this->assertStringContainsString( 'pressprimer.com', $content, 'The sign-up note' );
	}

	/**
	 * Under white-label the sign-up note is left out (A21 item 4).
	 */
	public function test_white_label_leaves_out_the_sign_up_note() {
		$GLOBALS['pressprimer_quiz_test_white_label'] = true;

		$content = PressPrimer_Quiz_Privacy::policy_content();

		$this->assertStringNotContainsString( 'pressprimer.com', $content );
		$this->assertStringNotContainsString( 'email sign-up', $content );
		$this->assertStringContainsString( 'Quiz attempts', $content );
	}

	/**
	 * Addons can add to it.
	 */
	public function test_filter_appends() {
		$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_privacy_policy_content'] = static function ( $content ) {
			return $content . '<p>Groups.</p>';
		};

		$this->assertStringEndsWith( '<p>Groups.</p>', PressPrimer_Quiz_Privacy::policy_content() );
	}
}
