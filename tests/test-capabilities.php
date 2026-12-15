<?php
/**
 * Capabilities Tests
 *
 * The teacher role on activation and the capabilities uninstall removes
 * (Amendment A9): reactivating keeps an existing teacher role and every
 * capability other plugins added to it, and uninstall leaves no
 * pressprimer_quiz_* capability on any role, the LMS roles included.
 * Roles are stubs; no WordPress is loaded.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'PressPrimer_Quiz_Test_Role' ) ) {
	/**
	 * Stub of WP_Role: a name and a capability map.
	 */
	class PressPrimer_Quiz_Test_Role {

		/**
		 * Role name.
		 *
		 * @var string
		 */
		public $name;

		/**
		 * Capabilities (name => granted).
		 *
		 * @var array
		 */
		public $capabilities;

		/**
		 * Constructor.
		 *
		 * @param string $name         Role name.
		 * @param array  $capabilities Capabilities.
		 */
		public function __construct( $name, $capabilities ) {
			$this->name         = $name;
			$this->capabilities = $capabilities;
		}

		/**
		 * Whether the role has a capability.
		 *
		 * @param string $cap Capability.
		 * @return bool
		 */
		public function has_cap( $cap ) {
			return ! empty( $this->capabilities[ $cap ] );
		}

		/**
		 * Add a capability.
		 *
		 * @param string $cap Capability.
		 */
		public function add_cap( $cap ) {
			$this->capabilities[ $cap ] = true;
		}

		/**
		 * Remove a capability.
		 *
		 * @param string $cap Capability.
		 */
		public function remove_cap( $cap ) {
			unset( $this->capabilities[ $cap ] );
		}
	}
}

if ( ! function_exists( 'get_role' ) ) {
	/**
	 * Stub: a role from $GLOBALS['pressprimer_quiz_test_roles'].
	 *
	 * @param string $role Role name.
	 * @return PressPrimer_Quiz_Test_Role|null
	 */
	function get_role( $role ) {
		return isset( $GLOBALS['pressprimer_quiz_test_roles'][ $role ] ) ? $GLOBALS['pressprimer_quiz_test_roles'][ $role ] : null;
	}
}

if ( ! function_exists( 'add_role' ) ) {
	/**
	 * Stub: add a role (none when it exists, as in WordPress).
	 *
	 * @param string $role         Role name.
	 * @param string $display_name Display name.
	 * @param array  $capabilities Capabilities.
	 * @return PressPrimer_Quiz_Test_Role|null
	 */
	function add_role( $role, $display_name, $capabilities = array() ) {
		if ( isset( $GLOBALS['pressprimer_quiz_test_roles'][ $role ] ) ) {
			return null;
		}

		$GLOBALS['pressprimer_quiz_test_roles'][ $role ] = new PressPrimer_Quiz_Test_Role( $role, $capabilities );
		return $GLOBALS['pressprimer_quiz_test_roles'][ $role ];
	}
}

if ( ! function_exists( 'remove_role' ) ) {
	/**
	 * Stub: remove a role.
	 *
	 * @param string $role Role name.
	 */
	function remove_role( $role ) {
		unset( $GLOBALS['pressprimer_quiz_test_roles'][ $role ] );
	}
}

/**
 * Capabilities test case.
 */
class Test_PressPrimer_Quiz_Capabilities extends TestCase {

	/**
	 * Free's teacher capabilities.
	 *
	 * @var string[]
	 */
	const TEACHER_CAPS = array( 'read', 'pressprimer_quiz_manage_own', 'pressprimer_quiz_view_results_own', 'pressprimer_quiz_take_quiz' );

	/**
	 * Start each test with no roles.
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['pressprimer_quiz_test_roles'] = array();
	}

	/**
	 * A missing teacher role is created with free's capabilities.
	 */
	public function test_teacher_role_created_when_missing() {
		PressPrimer_Quiz_Capabilities::create_teacher_role();

		$teacher = get_role( 'pressprimer_quiz_teacher' );
		$this->assertNotNull( $teacher );
		$this->assertSame( self::TEACHER_CAPS, array_keys( array_filter( $teacher->capabilities ) ) );
	}

	/**
	 * Reactivating keeps the role and what other plugins added (Educator,
	 * School, Assignment), and restores a missing free capability.
	 */
	public function test_reactivation_keeps_added_capabilities() {
		$GLOBALS['pressprimer_quiz_test_roles']['pressprimer_quiz_teacher'] = new PressPrimer_Quiz_Test_Role(
			'pressprimer_quiz_teacher',
			array(
				'read'                                        => true,
				'pressprimer_quiz_manage_own'                 => true,
				'pressprimer_quiz_view_results_own'           => true,
				'pressprimer_quiz_educator_manage_own_groups' => true,
				'pressprimer_quiz_school_view_item_analysis'  => true,
				'pressprimer_assignment_manage_own'           => true,
			)
		);
		$before = $GLOBALS['pressprimer_quiz_test_roles']['pressprimer_quiz_teacher'];

		PressPrimer_Quiz_Capabilities::create_teacher_role();

		$teacher = get_role( 'pressprimer_quiz_teacher' );
		$this->assertSame( $before, $teacher, 'The same role, not a re-created one' );
		foreach ( array( 'pressprimer_quiz_educator_manage_own_groups', 'pressprimer_quiz_school_view_item_analysis', 'pressprimer_assignment_manage_own' ) as $cap ) {
			$this->assertTrue( $teacher->has_cap( $cap ), $cap . ' kept' );
		}
		foreach ( self::TEACHER_CAPS as $cap ) {
			$this->assertTrue( $teacher->has_cap( $cap ), $cap . ' present' );
		}
	}

	/**
	 * Uninstall (with data removal) leaves no pressprimer_quiz_* capability
	 * on any role, the LMS roles the integrations grant to included, and
	 * leaves other capabilities alone.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_uninstall_removes_every_capability() {
		if ( ! function_exists( 'is_multisite' ) ) {
			/**
			 * Stub: single site.
			 *
			 * @return bool
			 */
			function is_multisite() {
				return false;
			}
		}
		if ( ! function_exists( 'get_option' ) ) {
			/**
			 * Stub: no options (so loading uninstall.php removes nothing).
			 *
			 * @param string $option        Option name.
			 * @param mixed  $default_value Default.
			 * @return mixed
			 */
			function get_option( $option, $default_value = false ) {
				return $default_value;
			}
		}

		$granted = array(
			'pressprimer_quiz_manage_own'       => true,
			'pressprimer_quiz_view_results_own' => true,
			'pressprimer_quiz_take_quiz'        => true,
		);

		$roles = array(
			'administrator'            => array(
				'manage_options'                    => true,
				'pressprimer_quiz_manage_all'       => true,
				'pressprimer_quiz_manage_own'       => true,
				'pressprimer_quiz_view_results_all' => true,
				'pressprimer_quiz_view_results_own' => true,
				'pressprimer_quiz_take_quiz'        => true,
				'pressprimer_quiz_manage_settings'  => true,
			),
			'subscriber'               => array(
				'read'                       => true,
				'pressprimer_quiz_take_quiz' => true,
			),
			'pressprimer_quiz_teacher' => array( 'read' => true ) + $granted,
			'group_leader'             => array( 'group_leader' => true ) + $granted,
			'tutor_instructor'         => array( 'tutor_instructor' => true ) + $granted,
			'instructor'               => array( 'lifterlms_instructor' => true ) + $granted,
			'instructors_assistant'    => array( 'lifterlms_instructor' => true ) + $granted,
			'lp_teacher'               => array( 'lp_teacher' => true ) + $granted,
			'editor'                   => array( 'edit_posts' => true ),
		);
		$GLOBALS['pressprimer_quiz_test_roles'] = array();
		foreach ( $roles as $name => $caps ) {
			$GLOBALS['pressprimer_quiz_test_roles'][ $name ] = new PressPrimer_Quiz_Test_Role( $name, $caps );
		}

		define( 'WP_UNINSTALL_PLUGIN', 'pressprimer-quiz/pressprimer-quiz.php' );
		require PRESSPRIMER_QUIZ_PLUGIN_PATH . 'uninstall.php';

		// Loading it removed nothing: the site didn't opt in.
		$this->assertTrue( get_role( 'lp_teacher' )->has_cap( 'pressprimer_quiz_manage_own' ), 'No opt-in, no removal' );

		pressprimer_quiz_remove_capabilities();

		$this->assertNull( get_role( 'pressprimer_quiz_teacher' ), 'The teacher role is removed' );
		foreach ( $GLOBALS['pressprimer_quiz_test_roles'] as $name => $role ) {
			$left = array_filter(
				array_keys( $role->capabilities ),
				static function ( $cap ) {
					return 0 === strpos( $cap, 'pressprimer_quiz_' );
				}
			);
			$this->assertSame( array(), array_values( $left ), $name . ' keeps no pressprimer_quiz_* capability' );
		}
		$this->assertTrue( get_role( 'administrator' )->has_cap( 'manage_options' ), 'Other capabilities stay' );
		$this->assertTrue( get_role( 'lp_teacher' )->has_cap( 'lp_teacher' ), 'Other capabilities stay' );
		$this->assertTrue( get_role( 'editor' )->has_cap( 'edit_posts' ), 'Other roles untouched' );
	}
}
