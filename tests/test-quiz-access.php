<?php
/**
 * Quiz Access Tests
 *
 * Amendment A8: a quiz's access mode is enforced when an attempt starts,
 * not only by the landing page hiding its Start button, and the page an
 * attempt started on keeps only the query arguments a filter names.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_email' ) ) {
	/**
	 * Stub: an email address, or '' when it isn't one.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	function sanitize_email( $email ) {
		$email = trim( (string) $email );
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}
}

if ( ! function_exists( 'is_email' ) ) {
	/**
	 * Stub: whether a string is an email address.
	 *
	 * @param string $email Email address.
	 * @return string|false
	 */
	function is_email( $email ) {
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Stub: the URL unchanged.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Stub: parse_url().
	 *
	 * @param string $url       URL.
	 * @param int    $component Component.
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub of wp_parse_url().
	}
}

if ( ! function_exists( 'wp_parse_str' ) ) {
	/**
	 * Stub: parse_str().
	 *
	 * @param string $input_string Query string.
	 * @param array  $result       Parsed arguments.
	 */
	function wp_parse_str( $input_string, &$result ) {
		parse_str( (string) $input_string, $result );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * Stub: add_query_arg( array $args, string $url ) for a URL without a query.
	 *
	 * @param array  $args Arguments (values already encoded).
	 * @param string $url  URL.
	 * @return string
	 */
	function add_query_arg( $args, $url ) {
		$pairs = array();
		foreach ( $args as $key => $value ) {
			$pairs[] = $key . '=' . $value;
		}
		return $url . '?' . implode( '&', $pairs );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Double: WP_Error (code and message).
	 */
	class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		private $code;

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 */
		public function __construct( $code = '', $message = '' ) {
			$this->code = $code;
		}

		/**
		 * The error code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}
	}
}

/**
 * Quiz access test case.
 */
class Test_PressPrimer_Quiz_Access extends TestCase {

	/**
	 * A quiz double with an access mode.
	 *
	 * @param string $mode Effective access mode.
	 * @return PressPrimer_Quiz_Quiz
	 */
	private function quiz( $mode ) {
		$quiz = $this->getMockBuilder( PressPrimer_Quiz_Quiz::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'get_effective_access_mode', 'is_guest_email_required' ) )
			->getMock();
		$quiz->method( 'get_effective_access_mode' )->willReturn( $mode );
		$quiz->method( 'is_guest_email_required' )->willReturn( 'guest_required' === $mode );

		return $quiz;
	}

	/**
	 * Clear test filters.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_source_url_query_args'] );
		parent::tearDown();
	}

	/**
	 * Login required: guests are refused; logged-in users start.
	 */
	public function test_login_required_refuses_guests() {
		$quiz = $this->quiz( 'login_required' );

		$refused = PressPrimer_Quiz_Attempt::check_guest_access( $quiz, false, 'guest@example.com' );
		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertSame( 'ppq_login_required', $refused->get_error_code(), 'An email doesn\'t help a guest' );

		$this->assertTrue( PressPrimer_Quiz_Attempt::check_guest_access( $quiz, true ) );
	}

	/**
	 * Guest required: an email, and a valid one.
	 */
	public function test_guest_required_needs_a_valid_email() {
		$quiz = $this->quiz( 'guest_required' );

		foreach ( array( '', 'not-an-email', '   ' ) as $email ) {
			$refused = PressPrimer_Quiz_Attempt::check_guest_access( $quiz, false, $email );
			$this->assertInstanceOf( WP_Error::class, $refused, var_export( $email, true ) );
			$this->assertSame( 'ppq_guest_email_required', $refused->get_error_code() );
		}

		$this->assertTrue( PressPrimer_Quiz_Attempt::check_guest_access( $quiz, false, 'guest@example.com' ) );
		$this->assertTrue( PressPrimer_Quiz_Attempt::check_guest_access( $quiz, true ), 'Logged-in users need no email' );
	}

	/**
	 * Guest optional: anyone starts, with or without an email.
	 */
	public function test_guest_optional_allows_guests() {
		$quiz = $this->quiz( 'guest_optional' );

		$this->assertTrue( PressPrimer_Quiz_Attempt::check_guest_access( $quiz, false, '' ) );
		$this->assertTrue( PressPrimer_Quiz_Attempt::check_guest_access( $quiz, false, 'guest@example.com' ) );
	}

	/**
	 * The source page drops its query string, keeping only the arguments the
	 * filter names.
	 */
	public function test_source_url_keeps_only_filtered_arguments() {
		$trim = new ReflectionMethod( PressPrimer_Quiz_AJAX_Handler::class, 'trim_source_url' );
		if ( PHP_VERSION_ID < 80100 ) {
			// Needed before PHP 8.1; deprecated (a no-op) from 8.5.
			$trim->setAccessible( true );
		}
		$quiz = $this->quiz( 'guest_optional' );
		$url  = 'https://example.com/take/?quiz=12&attempt=99&pressprimer_quiz_retake=1#top';

		$this->assertSame( 'https://example.com/take/', $trim->invoke( null, $url, $quiz ), 'None kept by default' );

		$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_source_url_query_args'] = static function () {
			return array( 'quiz', 'missing' );
		};
		$this->assertSame( 'https://example.com/take/?quiz=12', $trim->invoke( null, $url, $quiz ), 'Only the named argument, when present' );

		$this->assertSame( 'https://example.com/take/', $trim->invoke( null, 'https://example.com/take/', $quiz ), 'No query string' );
	}
}
