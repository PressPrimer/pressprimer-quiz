<?php
/**
 * Email Opt-In Tests
 *
 * The opt-in service and its REST handler (feature 10): the intake URL and
 * its overrides, the eligibility matrix, first answer wins, dismissals per
 * surface, and an opt-in that records first, then relays only the address
 * and the surface's tag. The HTTP call is a stub: nothing is ever sent.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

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

if ( ! function_exists( 'pressprimer_quiz_show_prompts' ) ) {
	/**
	 * Stub: the prompt switch, on unless $GLOBALS['pressprimer_quiz_test_prompts_off'] is set.
	 *
	 * @param string $type Prompt type.
	 * @return bool
	 */
	function pressprimer_quiz_show_prompts( $type = 'upsell' ) {
		return empty( $GLOBALS['pressprimer_quiz_test_prompts_off'] );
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

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Stub: a URL for storage or requests (returned as given).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}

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

if ( ! function_exists( 'wp_remote_post' ) ) {
	/**
	 * Stub: records the request in $GLOBALS['pressprimer_quiz_test_remote_posts']
	 * (with the consent record as it stood), and sends nothing.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request arguments.
	 * @return array
	 */
	function wp_remote_post( $url, $args = array() ) {
		$GLOBALS['pressprimer_quiz_test_remote_posts'][] = array(
			'url'             => $url,
			'args'            => $args,
			'consent_at_send' => isset( $GLOBALS['pressprimer_quiz_test_user_meta'][9][ PressPrimer_Quiz_Email_Optin_Service::META_CONSENT ] )
				? $GLOBALS['pressprimer_quiz_test_user_meta'][9][ PressPrimer_Quiz_Email_Optin_Service::META_CONSENT ]
				: null,
		);
		return array();
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Stub: records the action in $GLOBALS['pressprimer_quiz_test_actions'].
	 *
	 * @param string $hook_name Action name.
	 * @param mixed  ...$args   Arguments.
	 */
	function do_action( $hook_name, ...$args ) {
		$GLOBALS['pressprimer_quiz_test_actions'][] = array_merge( array( $hook_name ), $args );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Stub: the user in $GLOBALS['pressprimer_quiz_test_current_user'].
	 *
	 * @return int
	 */
	function get_current_user_id() {
		return isset( $GLOBALS['pressprimer_quiz_test_current_user'] ) ? (int) $GLOBALS['pressprimer_quiz_test_current_user'] : 0;
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	/**
	 * Stub: logged in when there's a current user.
	 *
	 * @return bool
	 */
	function is_user_logged_in() {
		return get_current_user_id() > 0;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Double: WP_Error (code, message, data).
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

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Double: a REST request built from its parameters.
	 */
	class WP_REST_Request {
		/**
		 * Parameters.
		 *
		 * @var array
		 */
		private $params;

		/**
		 * Constructor.
		 *
		 * @param array $params Parameters.
		 */
		public function __construct( $params = array() ) {
			$this->params = $params;
		}

		/**
		 * A parameter.
		 *
		 * @param string $key Name.
		 * @return mixed
		 */
		public function get_param( $key ) {
			return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Double: a REST response (data and status).
	 */
	class WP_REST_Response {
		/**
		 * Data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Constructor.
		 *
		 * @param mixed $data   Data.
		 * @param int   $status Status.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data = $data;
		}

		/**
		 * The data.
		 *
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}
	}
}

/**
 * Email opt-in test case.
 *
 * @since 3.2.0
 */
class Test_Email_Optin extends TestCase {

	/**
	 * Controller under test.
	 *
	 * @var PressPrimer_Quiz_REST_Email_Optin_Controller
	 */
	private $controller;

	/**
	 * User 9 is a site admin; the intake points at a test URL; nothing
	 * recorded, sent or fired yet.
	 */
	protected function setUp(): void {
		$GLOBALS['pressprimer_quiz_test_current_user'] = 9;
		$GLOBALS['pressprimer_quiz_test_caps']         = array( 'manage_options' );
		$GLOBALS['pressprimer_quiz_test_user_meta']    = array();
		$GLOBALS['pressprimer_quiz_test_remote_posts'] = array();
		$GLOBALS['pressprimer_quiz_test_actions']      = array();
		$GLOBALS['pressprimer_quiz_test_filters']      = array(
			'pressprimer_quiz_email_intake_url' => static function () {
				return 'https://intake.test.example/webhook';
			},
		);
		unset( $GLOBALS['pressprimer_quiz_test_prompts_off'] );

		$this->controller = new PressPrimer_Quiz_REST_Email_Optin_Controller();
	}

	/**
	 * Clean up the globals.
	 */
	protected function tearDown(): void {
		unset(
			$GLOBALS['pressprimer_quiz_test_current_user'],
			$GLOBALS['pressprimer_quiz_test_caps'],
			$GLOBALS['pressprimer_quiz_test_user_meta'],
			$GLOBALS['pressprimer_quiz_test_remote_posts'],
			$GLOBALS['pressprimer_quiz_test_actions'],
			$GLOBALS['pressprimer_quiz_test_filters'],
			$GLOBALS['pressprimer_quiz_test_prompts_off']
		);
	}

	/**
	 * Quiz's webhook is its own: never the address Certificate's or
	 * Assignment's opt-in posts to (each tags its own plugin and starts its
	 * own emails). 3.2 shipped to develop with Assignment's by mistake.
	 */
	public function test_intake_url_is_not_a_sibling_plugins_webhook() {
		// The webhook hashes in Certificate's and Assignment's DEFAULT_INTAKE_URL.
		$siblings = array(
			'Certificate' => '819ed174-c993-48d2-8e16-168639c277a4',
			'Assignment'  => '1fe25022-837e-4707-9fb6-db67769f71e5',
		);

		foreach ( $siblings as $plugin => $hash ) {
			$this->assertStringNotContainsString( $hash, PressPrimer_Quiz_Email_Optin_Service::DEFAULT_INTAKE_URL, "not {$plugin}'s webhook" );
		}
		$this->assertStringEndsWith( '&hash=ad7d1e79-92ab-43ef-bfb7-c83884e574c8', PressPrimer_Quiz_Email_Optin_Service::DEFAULT_INTAKE_URL, 'the Quiz Free Signup webhook' );
	}

	/**
	 * The default is Quiz's FluentCRM webhook; the filter can change it, and
	 * an empty or false result turns everything off.
	 */
	public function test_intake_url_and_filter() {
		$GLOBALS['pressprimer_quiz_test_filters'] = array();
		$this->assertSame( PressPrimer_Quiz_Email_Optin_Service::DEFAULT_INTAKE_URL, PressPrimer_Quiz_Email_Optin_Service::get_intake_url() );
		$this->assertStringContainsString( 'pressprimer.com/?fluentcrm=1', PressPrimer_Quiz_Email_Optin_Service::get_intake_url() );
		$this->assertStringContainsString( 'ad7d1e79-92ab-43ef-bfb7-c83884e574c8', PressPrimer_Quiz_Email_Optin_Service::get_intake_url(), 'Quiz’s own webhook' );

		foreach ( array( '', false ) as $off ) {
			$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_email_intake_url'] = static function () use ( $off ) {
				return $off;
			};
			$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_enabled() );
			$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'wizard' ) );
		}
	}

	/**
	 * The constant overrides the default, and the filter still runs after it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_intake_url_constant() {
		define( 'PRESSPRIMER_QUIZ_EMAIL_INTAKE_URL', 'http://quiz.local/?ppq-test-intake=1' );

		$GLOBALS['pressprimer_quiz_test_filters'] = array();
		$this->assertSame( 'http://quiz.local/?ppq-test-intake=1', PressPrimer_Quiz_Email_Optin_Service::get_intake_url() );

		$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_email_intake_url'] = static function ( $url ) {
			return $url . '&seen=1';
		};
		$this->assertSame( 'http://quiz.local/?ppq-test-intake=1&seen=1', PressPrimer_Quiz_Email_Optin_Service::get_intake_url() );
	}

	/**
	 * Eligibility: site admins only; off with prompts off (white-label or the
	 * switch) or no intake; the first answer silences every surface;
	 * dismissals are per surface.
	 */
	public function test_eligibility_matrix() {
		$this->assertTrue( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'wizard' ) );
		$this->assertTrue( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'dashboard-card' ) );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'review-notice' ), 'Unknown surface' );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 0, 'wizard' ), 'No user' );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'pressprimer_quiz_manage_all', 'pressprimer_quiz_manage_own' );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'wizard' ), 'Not a site admin' );
		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'manage_options' );

		$GLOBALS['pressprimer_quiz_test_prompts_off'] = true;
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'wizard' ), 'Prompts off (white-label, or the switch)' );
		unset( $GLOBALS['pressprimer_quiz_test_prompts_off'] );

		PressPrimer_Quiz_Email_Optin_Service::record_dismissal( 9, 'dashboard-card' );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'dashboard-card' ), 'Dismissed here' );
		$this->assertTrue( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'wizard' ), 'Not dismissed there' );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::has_answered( 9 ), 'A dismissal isn’t an answer' );

		PressPrimer_Quiz_Email_Optin_Service::record_decline( 9, 'wizard' );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'wizard' ) );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 9, 'dashboard-card' ) );

		// Another admin is asked separately.
		$this->assertTrue( PressPrimer_Quiz_Email_Optin_Service::is_eligible( 10, 'wizard' ) );
	}

	/**
	 * The first answer is kept; a later one doesn't overwrite it.
	 */
	public function test_first_answer_wins() {
		$this->assertTrue( PressPrimer_Quiz_Email_Optin_Service::record_opt_in( 9, 'wizard' ) );
		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::record_decline( 9, 'dashboard-card' ) );

		$consent = PressPrimer_Quiz_Email_Optin_Service::get_consent( 9 );
		$this->assertSame( 'opted_in', $consent['status'] );
		$this->assertSame( 'wizard', $consent['source'] );
		$this->assertIsInt( $consent['timestamp'] );

		$this->assertFalse( PressPrimer_Quiz_Email_Optin_Service::record_opt_in( 9, 'nowhere' ), 'Unknown surface' );
		$GLOBALS['pressprimer_quiz_test_user_meta'][9][ PressPrimer_Quiz_Email_Optin_Service::META_CONSENT ] = array( 'status' => 'maybe' );
		$this->assertNull( PressPrimer_Quiz_Email_Optin_Service::get_consent( 9 ), 'A bad record reads as unanswered' );
	}

	/**
	 * An opt-in records consent first, then relays the address and the tag
	 * and nothing else, without waiting, then fires the action.
	 */
	public function test_rest_opt_in_records_then_relays() {
		$response = $this->controller->handle(
			new WP_REST_Request(
				array(
					'decision' => 'opt_in',
					'source'   => 'wizard',
					'email'    => ' ryan@example.com ',
				)
			)
		);

		$this->assertSame( 'opted_in', $response->get_data()['status'] );
		$this->assertSame( 'opted_in', PressPrimer_Quiz_Email_Optin_Service::get_consent( 9 )['status'] );

		$this->assertCount( 1, $GLOBALS['pressprimer_quiz_test_remote_posts'] );
		$post = $GLOBALS['pressprimer_quiz_test_remote_posts'][0];
		$this->assertSame( 'https://intake.test.example/webhook', $post['url'] );
		$this->assertSame(
			array(
				'email'  => 'ryan@example.com',
				'source' => 'wizard',
			),
			$post['args']['body'],
			'Only the address and the tag'
		);
		$this->assertFalse( $post['args']['blocking'], 'Non-blocking' );
		$this->assertSame( 2, $post['args']['timeout'] );
		$this->assertSame( 'opted_in', $post['consent_at_send']['status'], 'Consent was recorded before the relay' );

		$this->assertSame( array( array( 'pressprimer_quiz_email_optin_submitted', 9, 'wizard' ) ), $GLOBALS['pressprimer_quiz_test_actions'] );
	}

	/**
	 * A missing or invalid address is refused, with nothing recorded or sent.
	 */
	public function test_rest_opt_in_needs_a_valid_address() {
		foreach ( array( 'not-an-email', '', null ) as $email ) {
			$response = $this->controller->handle(
				new WP_REST_Request(
					array(
						'decision' => 'opt_in',
						'source'   => 'dashboard-card',
						'email'    => $email,
					)
				)
			);

			$this->assertInstanceOf( 'WP_Error', $response );
			$this->assertSame( 'ppq_optin_invalid_email', $response->get_error_code() );
			$this->assertSame( 400, $response->get_error_data()['status'] );
		}

		$this->assertNull( PressPrimer_Quiz_Email_Optin_Service::get_consent( 9 ) );
		$this->assertCount( 0, $GLOBALS['pressprimer_quiz_test_remote_posts'] );
		$this->assertCount( 0, $GLOBALS['pressprimer_quiz_test_actions'] );
	}

	/**
	 * A dismissal and a decline send nothing; after an answer, another one
	 * reports the first.
	 */
	public function test_rest_dismiss_and_decline() {
		$dismiss = $this->controller->handle(
			new WP_REST_Request(
				array(
					'decision' => 'dismiss',
					'source'   => 'dashboard-card',
				)
			)
		);
		$this->assertSame( 'dismissed', $dismiss->get_data()['status'] );
		$this->assertNull( PressPrimer_Quiz_Email_Optin_Service::get_consent( 9 ), 'A dismissal isn’t an answer' );
		$this->assertTrue( PressPrimer_Quiz_Email_Optin_Service::is_dismissed( 9, 'dashboard-card' ) );

		$decline = $this->controller->handle(
			new WP_REST_Request(
				array(
					'decision' => 'decline',
					'source'   => 'wizard',
				)
			)
		);
		$this->assertSame( 'declined', $decline->get_data()['status'] );

		$again = $this->controller->handle(
			new WP_REST_Request(
				array(
					'decision' => 'opt_in',
					'source'   => 'wizard',
					'email'    => 'ryan@example.com',
				)
			)
		);
		$this->assertSame( 'declined', $again->get_data()['status'] );
		$this->assertTrue( $again->get_data()['already_answered'] );

		$this->assertCount( 0, $GLOBALS['pressprimer_quiz_test_remote_posts'], 'Nothing sent' );
		$this->assertCount( 0, $GLOBALS['pressprimer_quiz_test_actions'] );
	}

	/**
	 * With the intake off, the route refuses and records nothing.
	 */
	public function test_rest_refuses_when_off() {
		$GLOBALS['pressprimer_quiz_test_filters']['pressprimer_quiz_email_intake_url'] = static function () {
			return '';
		};

		$response = $this->controller->handle(
			new WP_REST_Request(
				array(
					'decision' => 'opt_in',
					'source'   => 'wizard',
					'email'    => 'ryan@example.com',
				)
			)
		);

		$this->assertInstanceOf( 'WP_Error', $response );
		$this->assertSame( 'ppq_optin_disabled', $response->get_error_code() );
		$this->assertNull( PressPrimer_Quiz_Email_Optin_Service::get_consent( 9 ) );
		$this->assertCount( 0, $GLOBALS['pressprimer_quiz_test_remote_posts'] );
	}

	/**
	 * The route is for logged-in site admins.
	 */
	public function test_permission() {
		$this->assertTrue( $this->controller->check_permission() );

		$GLOBALS['pressprimer_quiz_test_caps'] = array( 'pressprimer_quiz_manage_own' );
		$this->assertFalse( $this->controller->check_permission(), 'A teacher' );

		$GLOBALS['pressprimer_quiz_test_caps']         = array( 'manage_options' );
		$GLOBALS['pressprimer_quiz_test_current_user'] = 0;
		$this->assertFalse( $this->controller->check_permission(), 'Logged out' );
	}
}
