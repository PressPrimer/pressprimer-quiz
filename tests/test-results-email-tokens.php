<?php
/**
 * Results Email Token Help Tests
 *
 * Amendment A17: add-ons list the tokens they add to the results email
 * through pressprimer_quiz_results_email_token_help; the list feeds the
 * Email tab's help and the test email's samples.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Results email token help test case.
 */
class Test_PressPrimer_Quiz_Results_Email_Tokens extends TestCase {

	/**
	 * Clear test filters.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_results_email_token_help'] );
		parent::tearDown();
	}

	/**
	 * No add-on tokens by default.
	 */
	public function test_empty_by_default() {
		$this->assertSame( array(), PressPrimer_Quiz_Email_Service::get_results_token_help() );
	}

	/**
	 * An add-on's tokens: the array form, the plain-string form, and
	 * entries that aren't tokens.
	 */
	public function test_addon_tokens_are_listed() {
		$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_results_email_token_help'] = static function ( $help ) {
			$help['{test_token}']  = array(
				'description' => 'A test token',
				'sample'      => '640',
			);
			$help['{plain_token}'] = 'Plain description';
			$help['']              = 'No token';
			return $help;
		};

		$this->assertSame(
			array(
				array(
					'token'       => '{test_token}',
					'description' => 'A test token',
					'sample'      => '640',
				),
				array(
					'token'       => '{plain_token}',
					'description' => 'Plain description',
					'sample'      => '',
				),
			),
			PressPrimer_Quiz_Email_Service::get_results_token_help()
		);
	}

	/**
	 * A filter that returns something other than an array lists nothing.
	 */
	public function test_non_array_filter_result() {
		$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_results_email_token_help'] = static function () {
			return 'not an array';
		};

		$this->assertSame( array(), PressPrimer_Quiz_Email_Service::get_results_token_help() );
	}
}
