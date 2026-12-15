<?php
/**
 * REST API: Guided first-quiz tour
 *
 * The tour's page step: one click puts the admin's new quiz on a published
 * page. Repeat-safe, so running the step again reuses the page.
 *
 * @package PressPrimer_Quiz
 * @subpackage API
 * @since 3.2.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding REST controller class
 *
 * @since 3.2.0
 */
class PressPrimer_Quiz_REST_Onboarding_Controller {

	/**
	 * Option mapping quiz IDs to the pages the tour made for them.
	 *
	 * Autoload off; uninstall's pressprimer_quiz_% sweep removes it.
	 *
	 * @since 3.2.0
	 * @var string
	 */
	const SETUP_PAGES_OPTION = 'pressprimer_quiz_setup_pages';

	/**
	 * Initialize REST API routes
	 *
	 * @since 3.2.0
	 */
	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register REST API routes
	 *
	 * @since 3.2.0
	 */
	public function register_routes() {
		register_rest_route(
			'ppq/v1',
			'/onboarding/quiz-page',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_quiz_page' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'quiz_id' => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	/**
	 * The tour gate, plus permission to publish pages
	 *
	 * @since 3.2.0
	 *
	 * @return bool|WP_Error True, or why not.
	 */
	public function check_permission() {
		if ( ! class_exists( 'PressPrimer_Quiz_Onboarding' ) || ! PressPrimer_Quiz_Onboarding::user_can_use_tour() ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to do that.', 'pressprimer-quiz' ), [ 'status' => rest_authorization_required_code() ] );
		}

		if ( ! current_user_can( 'publish_pages' ) ) {
			return new WP_Error( 'ppq_cannot_publish_pages', __( 'You need permission to publish pages to do this.', 'pressprimer-quiz' ), [ 'status' => 403 ] );
		}

		return true;
	}

	/**
	 * Put a quiz on a published page, or return the page the tour made before
	 *
	 * POST /ppq/v1/onboarding/quiz-page { quiz_id }
	 *
	 * @since 3.2.0
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error { page_id, page_url, edit_url, created }.
	 */
	public function create_quiz_page( $request ) {
		$quiz_id = absint( $request->get_param( 'quiz_id' ) );
		$quiz    = $quiz_id ? PressPrimer_Quiz_Quiz::get( $quiz_id ) : null;
		$user_id = get_current_user_id();

		if ( ! $quiz ) {
			return new WP_Error( 'ppq_quiz_not_found', __( 'Quiz not found.', 'pressprimer-quiz' ), [ 'status' => 404 ] );
		}

		if ( (int) $quiz->owner_id !== $user_id && ! current_user_can( 'pressprimer_quiz_manage_all' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to do that.', 'pressprimer-quiz' ), [ 'status' => 403 ] );
		}

		if ( 'published' !== $quiz->status ) {
			return new WP_Error( 'ppq_quiz_not_published', __( 'Publish the quiz first, then put it on a page.', 'pressprimer-quiz' ), [ 'status' => 409 ] );
		}

		$has_questions = 'dynamic' === $quiz->generation_mode ? ! empty( $quiz->get_rules() ) : ! empty( $quiz->get_items() );

		if ( ! $has_questions ) {
			return new WP_Error( 'ppq_quiz_empty', __( 'Add at least one question to the quiz first.', 'pressprimer-quiz' ), [ 'status' => 409 ] );
		}

		$pages = get_option( self::SETUP_PAGES_OPTION, [] );
		$pages = is_array( $pages ) ? $pages : [];

		// Reuse the page made for this quiz while it's still a live page.
		$existing = isset( $pages[ $quiz_id ] ) ? get_post( absint( $pages[ $quiz_id ] ) ) : null;

		if ( $existing && 'page' === $existing->post_type && 'trash' !== $existing->post_status ) {
			return $this->page_response( $existing->ID, false );
		}

		$content = use_block_editor_for_post_type( 'page' )
			? '<!-- wp:pressprimer-quiz/quiz {"quizId":' . $quiz_id . '} /-->'
			: '[pressprimer_quiz id="' . $quiz_id . '"]';

		$page_id = wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $quiz->title,
				'post_content' => $content,
				'post_author'  => $user_id,
			],
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return new WP_Error( 'ppq_page_not_created', __( 'The page could not be created. Please try again.', 'pressprimer-quiz' ), [ 'status' => 500 ] );
		}

		$pages[ $quiz_id ] = (int) $page_id;
		update_option( self::SETUP_PAGES_OPTION, $pages, false );

		return $this->page_response( (int) $page_id, true );
	}

	/**
	 * The route's response, and the page kept on the tour's run
	 *
	 * @since 3.2.0
	 *
	 * @param int  $page_id Page ID.
	 * @param bool $created Whether this request made the page.
	 * @return WP_REST_Response Response.
	 */
	private function page_response( $page_id, $created ) {
		PressPrimer_Quiz_Onboarding::get_instance()->update_run( [ 'page_id' => $page_id ] );

		return new WP_REST_Response(
			[
				'page_id'  => (int) $page_id,
				'page_url' => (string) get_permalink( $page_id ),
				'edit_url' => (string) get_edit_post_link( $page_id, 'raw' ),
				'created'  => (bool) $created,
			],
			$created ? 201 : 200
		);
	}
}
