<?php
/**
 * AI Question Answer Tests
 *
 * AI question generation drops an answer only when it is blank. PHP's empty()
 * treats "0" as empty, so a generated answer of "0" (or the number 0) was
 * dropped from the question.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	/**
	 * Stub: Sanitize a textarea value.
	 *
	 * @param string $str Text.
	 * @return string
	 */
	function sanitize_textarea_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Double: WP_Error (code and data), as in test-email-optin.php, which
	 * needs get_error_data() whichever test file loads first.
	 */
	class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		private $code;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code = $code;
			$this->data = $data;
		}

		/**
		 * The error code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * The error data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

/**
 * Tests for the answers kept by AI question validation.
 */
class Test_PressPrimer_Quiz_AI_Question_Answers extends TestCase {

	/**
	 * Validate one generated question.
	 *
	 * @param array  $answer_texts Answer texts; the first is correct.
	 * @param string $type         Question type.
	 * @return array|WP_Error
	 */
	private function validate( array $answer_texts, $type = 'mc' ) {
		$answers = array();
		foreach ( $answer_texts as $i => $text ) {
			$answers[] = array(
				'text'       => $text,
				'is_correct' => 0 === $i,
			);
		}

		$service = ( new ReflectionClass( PressPrimer_Quiz_AI_Service::class ) )->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod( PressPrimer_Quiz_AI_Service::class, 'validate_single_question' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}

		return $method->invoke(
			$service,
			array(
				'type'    => $type,
				'stem'    => 'What is 5 - 5?',
				'answers' => $answers,
			),
			0
		);
	}

	/**
	 * The texts of the answers a validated question kept.
	 *
	 * @param array|WP_Error $result Validation result.
	 * @return array
	 */
	private function texts( $result ) {
		$this->assertIsArray( $result );
		return array_column( $result['answers'], 'text' );
	}

	/**
	 * An answer reading "0", as a string or a number, is kept.
	 */
	public function test_zero_answer_is_kept() {
		$this->assertSame( array( '0', '10', '5' ), $this->texts( $this->validate( array( '0', '10', '5' ) ) ) );
		$this->assertSame( array( '0', '1' ), $this->texts( $this->validate( array( 0, 1 ) ) ) );
		$this->assertSame( array( '0.0', '-1' ), $this->texts( $this->validate( array( '0.0', '-1' ) ) ) );
	}

	/**
	 * The correct "0" answer stays marked correct.
	 */
	public function test_zero_answer_keeps_its_correct_flag() {
		$result = $this->validate( array( '0', '10' ) );
		$this->assertIsArray( $result );
		$this->assertTrue( $result['answers'][0]['is_correct'] );
		$this->assertFalse( $result['answers'][1]['is_correct'] );
	}

	/**
	 * Blank answers are still dropped.
	 */
	public function test_blank_answers_are_dropped() {
		$this->assertSame( array( 'Right', 'Wrong' ), $this->texts( $this->validate( array( 'Right', '', '   ', null, 'Wrong' ) ) ) );
	}
}
