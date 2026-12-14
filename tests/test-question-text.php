<?php
/**
 * Question Text Validation Tests
 *
 * A question or answer is empty only when its visible text is blank. PHP's
 * empty() treats the string "0" as empty, which refused questions with an
 * answer of "0" (in the editor, and in School's Tutor LMS import).
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * Stub: Strip all HTML tags.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) );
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
 * Question text validation test case.
 */
class Test_PressPrimer_Quiz_Question_Text extends TestCase {

	/**
	 * Run the revision's validation on a question.
	 *
	 * @param string $stem    Question text.
	 * @param array  $answers Answer texts; the first is correct.
	 * @return true|WP_Error
	 */
	private function validate( $stem, array $answers ) {
		$rows = array();
		foreach ( $answers as $i => $text ) {
			$rows[] = array(
				'text'       => $text,
				'is_correct' => 0 === $i,
			);
		}

		$method = new ReflectionMethod( PressPrimer_Quiz_Question_Revision::class, 'validate_data' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke(
			null,
			array(
				'stem'    => $stem,
				'answers' => $rows,
			)
		);
	}

	/**
	 * The error code of a result, or '' when it passed.
	 *
	 * @param true|WP_Error $result Result.
	 * @return string
	 */
	private function code( $result ) {
		return true === $result ? '' : $result->get_error_code();
	}

	/**
	 * An answer of "0" is text.
	 */
	public function test_zero_answer_is_valid() {
		$this->assertTrue( $this->validate( 'What is 5 - 5?', array( '0', '10' ) ) );
		$this->assertTrue( $this->validate( 'What is 5 - 5?', array( '<p>0</p>', '<p>10</p>' ) ) );
		$this->assertTrue( $this->validate( 'Which values are falsy?', array( 'false', 'null', '0.0' ) ) );
	}

	/**
	 * A question reading "0" is text.
	 */
	public function test_zero_stem_is_valid() {
		$this->assertTrue( $this->validate( '0', array( 'Zero', 'One' ) ) );
		$this->assertTrue( $this->validate( '<p>0</p>', array( 'Zero', 'One' ) ) );
	}

	/**
	 * Blank answers are still refused.
	 */
	public function test_blank_answer_is_refused() {
		foreach ( array( '', '   ', '<p> </p>', '<img src="x.png" alt="">' ) as $blank ) {
			$this->assertSame( 'ppq_empty_answer', $this->code( $this->validate( 'A question', array( 'Right', $blank ) ) ), "Answer: {$blank}" );
		}
	}

	/**
	 * Blank questions are still refused.
	 */
	public function test_blank_stem_is_refused() {
		$this->assertSame( 'ppq_missing_stem', $this->code( $this->validate( '', array( 'A', 'B' ) ) ) );
		$this->assertSame( 'ppq_empty_stem', $this->code( $this->validate( '<p>  </p>', array( 'A', 'B' ) ) ) );
	}
}
