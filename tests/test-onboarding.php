<?php
/**
 * Onboarding Tests
 *
 * The tour gate (site admins only), the step id (validated against the
 * list), the run record's sanitizing, continuing a closed tour, and which
 * attempts get the results page's "close this tab" note. Run validation
 * against real records is covered by the live check.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'user_can' ) ) {
	/**
	 * Stub: capability check for any user, driven by $GLOBALS['pressprimer_quiz_test_caps'].
	 *
	 * @param int    $user_id    User ID.
	 * @param string $capability Capability.
	 * @return bool
	 */
	function user_can( $user_id, $capability ) {
		return in_array( $capability, isset( $GLOBALS['pressprimer_quiz_test_caps'] ) ? (array) $GLOBALS['pressprimer_quiz_test_caps'] : array(), true );
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	/**
	 * Stub: user meta from $GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ].
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param bool   $single  Unused.
	 * @return mixed
	 */
	function get_user_meta( $user_id, $key = '', $single = false ) {
		return isset( $GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ][ $key ] ) ? $GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ][ $key ] : '';
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * Stub: user meta into $GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ].
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @return true
	 */
	function update_user_meta( $user_id, $key, $value ) {
		$GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_user_meta' ) ) {
	/**
	 * Stub: remove user meta from $GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ].
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Meta key.
	 * @return true
	 */
	function delete_user_meta( $user_id, $key ) {
		unset( $GLOBALS['pressprimer_quiz_test_user_meta'][ $user_id ][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Stub: WordPress's key sanitizer.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Stub: hooks are not run in unit tests.
	 *
	 * @return true
	 */
	function add_action() {
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Stub: hooks are not run in unit tests.
	 *
	 * @return true
	 */
	function add_filter() {
		return true;
	}
}

/**
 * Onboarding test case.
 *
 * @since 3.2.0
 */
class Test_Onboarding extends TestCase {

	/**
	 * No capabilities, no meta.
	 */
	protected function setUp(): void {
		$GLOBALS['pressprimer_quiz_test_caps']      = array();
		$GLOBALS['pressprimer_quiz_test_user_meta'] = array();
	}

	/**
	 * Clean up the globals.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['pressprimer_quiz_test_caps'], $GLOBALS['pressprimer_quiz_test_user_meta'] );
	}

	/**
	 * Site admins with the plugin's manage-all capability only.
	 */
	public function test_tour_gate() {
		$this->assertFalse( PressPrimer_Quiz_Onboarding::user_can_use_tour( 0 ), 'No user' );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'pressprimer_quiz_manage_own' );
		$this->assertFalse( PressPrimer_Quiz_Onboarding::user_can_use_tour( 5 ), 'Teacher' );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'manage_options' );
		$this->assertFalse( PressPrimer_Quiz_Onboarding::user_can_use_tour( 5 ), 'Admin without the plugin capability' );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'pressprimer_quiz_manage_all', 'pressprimer_quiz_manage_own' );
		$this->assertFalse( PressPrimer_Quiz_Onboarding::user_can_use_tour( 5 ), 'Plugin manager without manage_options' );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'manage_options', 'pressprimer_quiz_manage_all' );
		$this->assertTrue( PressPrimer_Quiz_Onboarding::user_can_use_tour( 5 ), 'Site admin' );
	}

	/**
	 * Only listed step ids are stored; anything else reads as the welcome.
	 */
	public function test_step_ids_are_validated() {
		$onboarding = PressPrimer_Quiz_Onboarding::get_instance();

		$this->assertSame( 'welcome', $onboarding->get_step_id( 9 ), 'Nothing stored' );

		$this->assertTrue( $onboarding->update_step_id( 'connect-ai', 9 ), 'Connecting a provider' );
		$this->assertTrue( $onboarding->update_step_id( 'add-questions', 9 ) );
		$this->assertSame( 'add-questions', $onboarding->get_step_id( 9 ) );

		$this->assertFalse( $onboarding->update_step_id( 'menu', 9 ), 'A 1.0 step' );
		$this->assertSame( 'add-questions', $onboarding->get_step_id( 9 ), 'Unchanged' );

		$GLOBALS['pressprimer_quiz_test_user_meta'][9][ PressPrimer_Quiz_Onboarding::META_STEP_ID ] = '<script>';
		$this->assertSame( 'welcome', $onboarding->get_step_id( 9 ), 'A bad stored value' );

		// The 1.0 numeric step is ignored.
		$GLOBALS['pressprimer_quiz_test_user_meta'][10][ PressPrimer_Quiz_Onboarding::META_STEP ] = 5;
		$this->assertSame( 'welcome', $onboarding->get_step_id( 10 ) );
	}

	/**
	 * The run keeps its six fields, each its own type.
	 */
	public function test_run_is_sanitized() {
		$empty = array(
			'path'         => '',
			'bank_id'      => 0,
			'question_ids' => array(),
			'quiz_id'      => 0,
			'page_id'      => 0,
			'attempt_id'   => 0,
		);

		$this->assertSame( $empty, PressPrimer_Quiz_Onboarding::sanitize_run( null ) );
		$this->assertSame( $empty, PressPrimer_Quiz_Onboarding::sanitize_run( 'path=ai' ) );

		$this->assertSame(
			array(
				'path'         => 'ai',
				'bank_id'      => 4,
				'question_ids' => array( 7, 3, 2 ),
				'quiz_id'      => 12,
				'page_id'      => 30,
				'attempt_id'   => 55,
			),
			PressPrimer_Quiz_Onboarding::sanitize_run(
				array(
					'path'         => 'AI',
					'bank_id'      => '4',
					'question_ids' => array( '7', 3, 'x', 7, -2, 0 ), // absint( -2 ) is 2; it fails ownership on read.
					'quiz_id'      => 12.0,
					'page_id'      => '30abc',
					'attempt_id'   => '55',
					'extra'        => 'dropped',
				)
			)
		);

		$this->assertSame( '', PressPrimer_Quiz_Onboarding::sanitize_run( array( 'path' => 'teacher' ) )['path'], 'Unknown path' );
		$this->assertSame( 'ai_key', PressPrimer_Quiz_Onboarding::sanitize_run( array( 'path' => 'ai_key' ) )['path'], 'Connecting a provider first' );
		$this->assertSame( array(), PressPrimer_Quiz_Onboarding::sanitize_run( array( 'question_ids' => '2' ) )['question_ids'], 'A string is not a list' );
	}

	/**
	 * Continuing a tour closed partway keeps its step and run; a finished
	 * or unstarted tour isn't reopened (relaunch starts those fresh).
	 */
	public function test_resume_keeps_the_step_and_run() {
		$onboarding = PressPrimer_Quiz_Onboarding::get_instance();
		$run        = array( 'path' => 'manual', 'question_ids' => array( 7 ), 'quiz_id' => 12 );

		$GLOBALS['pressprimer_quiz_test_user_meta'][5] = array(
			PressPrimer_Quiz_Onboarding::META_STARTED   => 100,
			PressPrimer_Quiz_Onboarding::META_STEP_ID   => 'add-questions',
			PressPrimer_Quiz_Onboarding::META_RUN       => $run,
			PressPrimer_Quiz_Onboarding::META_COMPLETED => true, // Closed with the X.
			PressPrimer_Quiz_Onboarding::META_SKIPPED   => true, // "Don't show this again".
		);

		$this->assertTrue( $onboarding->resume_onboarding( 5 ) );
		$this->assertSame(
			array(
				PressPrimer_Quiz_Onboarding::META_STARTED => 100,
				PressPrimer_Quiz_Onboarding::META_STEP_ID => 'add-questions',
				PressPrimer_Quiz_Onboarding::META_RUN     => $run,
			),
			$GLOBALS['pressprimer_quiz_test_user_meta'][5]
		);

		// Finished: stays finished.
		$GLOBALS['pressprimer_quiz_test_user_meta'][6] = array(
			PressPrimer_Quiz_Onboarding::META_STEP_ID   => 'complete',
			PressPrimer_Quiz_Onboarding::META_COMPLETED => true,
		);
		$this->assertFalse( $onboarding->resume_onboarding( 6 ) );
		$this->assertTrue( $GLOBALS['pressprimer_quiz_test_user_meta'][6][ PressPrimer_Quiz_Onboarding::META_COMPLETED ] );

		// Closed at the welcome: nothing to continue.
		$GLOBALS['pressprimer_quiz_test_user_meta'][7] = array( PressPrimer_Quiz_Onboarding::META_COMPLETED => true );
		$this->assertFalse( $onboarding->resume_onboarding( 7 ) );
		$this->assertTrue( $GLOBALS['pressprimer_quiz_test_user_meta'][7][ PressPrimer_Quiz_Onboarding::META_COMPLETED ] );
	}

	/**
	 * The results page's note is for the admin taking the tour, on their
	 * own attempt at the tour's quiz, while the tour is in progress.
	 */
	public function test_tour_attempt() {
		$onboarding = PressPrimer_Quiz_Onboarding::get_instance();
		$attempt    = (object) array( 'user_id' => 5, 'quiz_id' => 12 );

		$GLOBALS['pressprimer_quiz_test_caps']         = array( 'manage_options', 'pressprimer_quiz_manage_all' );
		$GLOBALS['pressprimer_quiz_test_user_meta'][5] = array(
			PressPrimer_Quiz_Onboarding::META_STARTED => 100,
			PressPrimer_Quiz_Onboarding::META_STEP_ID => 'page',
			PressPrimer_Quiz_Onboarding::META_RUN     => array( 'quiz_id' => 12 ),
		);

		$this->assertTrue( $onboarding->is_tour_attempt( $attempt, 5 ), 'Their attempt at the tour quiz' );
		$this->assertFalse( $onboarding->is_tour_attempt( (object) array( 'user_id' => 5, 'quiz_id' => 13 ), 5 ), 'Another quiz' );
		$this->assertFalse( $onboarding->is_tour_attempt( (object) array( 'user_id' => 8, 'quiz_id' => 12 ), 5 ), 'Someone else’s attempt' );
		$this->assertFalse( $onboarding->is_tour_attempt( $attempt, 0 ), 'Logged out' );
		$this->assertFalse( $onboarding->is_tour_attempt( null, 5 ), 'No attempt' );

		$GLOBALS['pressprimer_quiz_test_user_meta'][5][ PressPrimer_Quiz_Onboarding::META_COMPLETED ] = true;
		$this->assertFalse( $onboarding->is_tour_attempt( $attempt, 5 ), 'Tour closed or finished' );
		unset( $GLOBALS['pressprimer_quiz_test_user_meta'][5][ PressPrimer_Quiz_Onboarding::META_COMPLETED ] );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'pressprimer_quiz_manage_own' );
		$this->assertFalse( $onboarding->is_tour_attempt( $attempt, 5 ), 'Not a tour user' );
	}

	/**
	 * The tour's logo: PressPrimer's by default, none under white-label
	 * (a filter, Enterprise's custom logo, can supply one).
	 */
	public function test_logo_url() {
		if ( ! defined( 'PRESSPRIMER_QUIZ_PLUGIN_URL' ) ) {
			define( 'PRESSPRIMER_QUIZ_PLUGIN_URL', 'https://example.test/wp-content/plugins/pressprimer-quiz/' );
		}

		$this->assertSame( PRESSPRIMER_QUIZ_PLUGIN_URL . 'assets/images/PressPrimer-Logo.svg', PressPrimer_Quiz_Onboarding::get_logo_url( false ) );
		$this->assertSame( '', PressPrimer_Quiz_Onboarding::get_logo_url( true ) );
	}

	/**
	 * Every step id is a key sanitize_key() keeps.
	 */
	public function test_step_ids_survive_sanitize_key() {
		foreach ( PressPrimer_Quiz_Onboarding::STEP_IDS as $step_id ) {
			$this->assertSame( $step_id, sanitize_key( $step_id ) );
		}
	}
}
