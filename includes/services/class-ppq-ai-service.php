<?php
/**
 * AI Service
 *
 * Handles AI-powered question generation using OpenAI API.
 *
 * @package PressPrimer_Quiz
 * @subpackage Services
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The provider interface ships under services/ai/ with an interface- filename
// the class autoloader does not map, so load it explicitly. Provider classes
// (class-ppq-ai-provider-*.php) autoload normally once instantiated through the
// orchestrator, by which point this interface is already defined.
require_once __DIR__ . '/ai/interface-ppq-ai-provider.php';

/**
 * AI Service class
 *
 * Orchestrates AI question generation: prompts, JSON parsing/repair, retries,
 * timeouts, content limits, and the per-user rate limit are provider-neutral
 * here; transport is delegated to a provider implementing
 * PressPrimer_Quiz_AI_Provider_Interface, resolved per request (feature 004).
 *
 * @since 1.0.0
 */
class PressPrimer_Quiz_AI_Service {

	/**
	 * OpenAI API base URL
	 *
	 * External service usage is documented in readme.txt under "External Services".
	 * Data is only sent when users explicitly trigger AI generation.
	 *
	 * @var string
	 */
	const API_BASE_URL = 'https://api.openai.com/v1';

	/**
	 * Default model to use
	 *
	 * @var string
	 */
	const DEFAULT_MODEL = 'gpt-6.1-terra';

	/**
	 * Transient prefix for a provider's automatic default model.
	 *
	 * @since 3.2.3
	 * @var string
	 */
	const AUTO_MODEL_TRANSIENT = 'pressprimer_quiz_ai_auto_model_';

	/**
	 * Stored model value for the Automatic choice.
	 *
	 * @since 3.2.3
	 * @var string
	 */
	const AUTOMATIC_MODEL = 'automatic';

	/**
	 * Maximum content length for generation (250,000 characters)
	 *
	 * @var int
	 */
	const MAX_CONTENT_LENGTH = 250000;

	/**
	 * Rate limit per hour
	 *
	 * @var int
	 */
	const RATE_LIMIT_PER_HOUR = 100;

	/**
	 * Transient name for the site-wide AI request counter.
	 *
	 * @since 3.0.0
	 * @since 3.2.0 A prefix: each clock hour has its own counter (get_rate_limit_key()).
	 * @var string
	 */
	const RATE_LIMIT_TRANSIENT = 'pressprimer_quiz_ai_requests';

	/**
	 * API timeout in seconds
	 *
	 * Extended timeout to handle large content and slow responses.
	 * OpenAI can take several minutes for complex generation tasks.
	 *
	 * @var int
	 */
	const API_TIMEOUT = 300;

	/**
	 * Maximum retry attempts for transient failures
	 *
	 * @var int
	 */
	const MAX_RETRIES = 2;

	/**
	 * Delay between retries in seconds
	 *
	 * @var int
	 */
	const RETRY_DELAY = 5;

	/**
	 * API key for current request
	 *
	 * @var string
	 */
	private $api_key = '';

	/**
	 * Model to use for generation
	 *
	 * @var string
	 */
	private $model = '';

	/**
	 * Last API response
	 *
	 * @var array
	 */
	private $last_response = [];

	/**
	 * Token usage from last request
	 *
	 * @var array
	 */
	private $last_token_usage = [];

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key Optional API key to use.
	 */
	public function __construct( $api_key = '' ) {
		if ( $api_key ) {
			$this->api_key = $api_key;
		}
		$this->model = '';
	}

	/**
	 * Set API key
	 *
	 * Sets the API key for the current instance.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key OpenAI API key.
	 * @return self
	 */
	public function set_api_key( $api_key ) {
		$this->api_key = sanitize_text_field( $api_key );
		return $this;
	}

	/**
	 * Set model
	 *
	 * Sets the OpenAI model to use for generation.
	 *
	 * @since 1.0.0
	 *
	 * @param string $model Model identifier.
	 * @return self
	 */
	public function set_model( $model ) {
		$this->model = sanitize_text_field( $model );
		return $this;
	}

	/**
	 * Save API key for user
	 *
	 * Encrypts and stores the API key in user meta.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $api_key API key to save.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public static function save_api_key( $user_id, $api_key ) {
		// Keys are site-level (feature 004). $user_id is retained only for the
		// backward-compatible signature; storage is no longer per-user.
		return self::save_site_api_key( 'openai', $api_key );
	}

	/**
	 * Save a site-level API key for a provider.
	 *
	 * Stores the key encrypted in the per-provider site option (feature 004),
	 * mirroring PressPrimer Assignment's site-level key model. An empty value
	 * clears it.
	 *
	 * @since 3.0.0
	 *
	 * @param string $provider Provider id ('openai', 'anthropic').
	 * @param string $api_key  API key to save (empty clears it).
	 * @return bool|WP_Error True on success, WP_Error on encryption failure.
	 */
	public static function save_site_api_key( $provider, $api_key ) {
		$provider = sanitize_key( $provider );
		$option   = 'pressprimer_quiz_site_' . $provider . '_api_key';

		// Another key can reach other models.
		self::clear_automatic_model( $provider );

		if ( empty( $api_key ) ) {
			delete_option( $option );
			return true;
		}

		$encrypted = PressPrimer_Quiz_Helpers::encrypt( $api_key );

		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}

		update_option( $option, $encrypted );

		return true;
	}

	/**
	 * Get the site-level OpenAI API key.
	 *
	 * @since 1.0.0
	 *
	 * @param int|null $user_id User ID (retained for signature compatibility).
	 * @return string Decrypted API key, or '' when none.
	 */
	public static function get_api_key( $user_id = null ) {
		return self::get_api_key_for_provider( 'openai', $user_id );
	}

	/**
	 * Save model preference (site-level per provider).
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id  User ID (retained for signature compatibility).
	 * @param string $model    Model identifier.
	 * @param string $provider Provider id.
	 * @return bool True on success.
	 */
	public static function save_model_preference( $user_id, $model, $provider = 'openai' ) {
		return self::save_site_model( $provider, $model );
	}

	/**
	 * Get model preference
	 *
	 * Site-level per provider (feature 004). $user_id is retained for the
	 * backward-compatible signature only.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id  User ID (retained for signature compatibility).
	 * @param string $provider Provider id (defaults to the active provider).
	 * @return string Model identifier.
	 */
	public static function get_model_preference( $user_id, $provider = '' ) {
		return self::get_site_model( $provider );
	}

	/**
	 * Save the site-level model preference for a provider.
	 *
	 * @since 3.0.0
	 *
	 * @param string $provider Provider id.
	 * @param string $model    Model identifier (empty clears it).
	 * @return bool True on success.
	 */
	public static function save_site_model( $provider, $model ) {
		$provider = sanitize_key( $provider );
		$model    = sanitize_text_field( $model );
		$option   = 'pressprimer_quiz_site_' . $provider . '_model';

		if ( '' === $model ) {
			delete_option( $option );
			return true;
		}

		update_option( $option, $model );
		return true;
	}

	/**
	 * Get the model a provider's requests use.
	 *
	 * The model chosen in Settings. With none chosen, the provider's built-in
	 * default; with Automatic chosen, the automatic model.
	 *
	 * @since 3.0.0
	 * @since 3.2.3 Resolves the Automatic choice (get_automatic_model()).
	 *
	 * @param string $provider Provider id (defaults to the active provider).
	 * @return string Model identifier.
	 */
	public static function get_site_model( $provider = '' ) {
		$provider = ( is_string( $provider ) && '' !== $provider ) ? sanitize_key( $provider ) : self::resolve_provider_id();
		$model    = self::get_stored_site_model( $provider );

		if ( self::AUTOMATIC_MODEL === $model ) {
			return self::get_automatic_model( $provider );
		}

		return '' !== $model ? $model : self::get_default_site_model( $provider );
	}

	/**
	 * Get the model a provider uses when none is chosen in Settings.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider Provider id.
	 * @return string Model identifier.
	 */
	public static function get_default_site_model( $provider ) {
		$provider  = sanitize_key( $provider );
		$providers = self::get_providers();
		$model     = isset( $providers[ $provider ] ) ? $providers[ $provider ]->get_default_model() : self::DEFAULT_MODEL;

		return self::filter_default_model( $model, $provider );
	}

	/**
	 * Get the model chosen in Settings for a provider.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider Provider id.
	 * @return string Model identifier, AUTOMATIC_MODEL for the Automatic choice,
	 *                or '' when none is chosen.
	 */
	public static function get_stored_site_model( $provider ) {
		$model = get_option( 'pressprimer_quiz_site_' . sanitize_key( $provider ) . '_model', '' );

		return is_string( $model ) ? $model : '';
	}

	/**
	 * Get the model the Automatic choice uses for a provider.
	 *
	 * The newest model of the provider's default line (Sonnet for Anthropic,
	 * the standard GPT tier for OpenAI) that the site's key can use, read from
	 * the provider's model list and remembered for 12 hours. Falls back to the
	 * provider's built-in default when the list can't be read.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider Provider id (defaults to the active provider).
	 * @return string Model identifier.
	 */
	public static function get_automatic_model( $provider = '' ) {
		$provider  = ( is_string( $provider ) && '' !== $provider ) ? sanitize_key( $provider ) : self::resolve_provider_id();
		$providers = self::get_providers();
		$fallback  = isset( $providers[ $provider ] ) ? $providers[ $provider ]->get_default_model() : self::DEFAULT_MODEL;
		$cached    = get_transient( self::AUTO_MODEL_TRANSIENT . $provider );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$model = '';

		if ( isset( $providers[ $provider ] ) && method_exists( $providers[ $provider ], 'pick_default_model' ) ) {
			$api_key = self::get_api_key_for_provider( $provider );
			$models  = null;

			if ( ! empty( $api_key ) && ! is_wp_error( $api_key ) ) {
				if ( 'openai' === $provider ) {
					$models = self::get_available_models( $api_key );
				} elseif ( method_exists( $providers[ $provider ], 'fetch_models' ) ) {
					$models = $providers[ $provider ]->fetch_models( $api_key );
				}
			}

			if ( is_array( $models ) ) {
				$model = (string) $providers[ $provider ]->pick_default_model( $models );
			}
		}

		if ( '' === $model ) {
			// The list couldn't be read: use the built-in default, and look
			// again soon.
			set_transient( self::AUTO_MODEL_TRANSIENT . $provider, $fallback, 15 * MINUTE_IN_SECONDS );

			return $fallback;
		}

		set_transient( self::AUTO_MODEL_TRANSIENT . $provider, $model, 12 * HOUR_IN_SECONDS );

		return $model;
	}

	/**
	 * Get the Automatic model for display, without a request to the provider
	 * unless the site is on Automatic.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider Provider id.
	 * @return string Model identifier, or '' when it isn't known yet.
	 */
	public static function get_automatic_model_label( $provider ) {
		$provider = sanitize_key( $provider );

		if ( self::AUTOMATIC_MODEL === self::get_stored_site_model( $provider ) ) {
			return self::get_automatic_model( $provider );
		}

		$cached = get_transient( self::AUTO_MODEL_TRANSIENT . $provider );

		return is_string( $cached ) ? $cached : '';
	}

	/**
	 * Remember the automatic default from a model list that was just fetched.
	 *
	 * Saves get_automatic_model() a second request for the same list.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider Provider id.
	 * @param array  $models   Model ids from the provider's live list.
	 */
	public static function prime_automatic_model( $provider, $models ) {
		$provider  = sanitize_key( $provider );
		$providers = self::get_providers();

		if ( ! is_array( $models ) || ! isset( $providers[ $provider ] ) || ! method_exists( $providers[ $provider ], 'pick_default_model' ) ) {
			return;
		}

		$model = (string) $providers[ $provider ]->pick_default_model( $models );

		if ( '' !== $model ) {
			set_transient( self::AUTO_MODEL_TRANSIENT . $provider, $model, 12 * HOUR_IN_SECONDS );
		}
	}

	/**
	 * Get a model to use in place of one the provider no longer offers.
	 *
	 * The built-in default, or the automatic model when the built-in default is
	 * the one that failed. A site on Automatic looks at the provider's list
	 * again first.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider     Provider id.
	 * @param string $failed_model The model the provider refused.
	 * @return string Model identifier, or '' when there is nothing else to try.
	 */
	public static function get_replacement_model( $provider, $failed_model ) {
		$provider = sanitize_key( $provider );
		$default  = self::get_default_site_model( $provider );

		if ( self::AUTOMATIC_MODEL !== self::get_stored_site_model( $provider ) && '' !== $default && $default !== $failed_model ) {
			return $default;
		}

		self::clear_automatic_model( $provider );
		$automatic = self::get_automatic_model( $provider );

		if ( '' !== $automatic && $automatic !== $failed_model ) {
			return $automatic;
		}

		return ( '' !== $default && $default !== $failed_model ) ? $default : '';
	}

	/**
	 * Forget the remembered automatic default for a provider.
	 *
	 * @since 3.2.3
	 *
	 * @param string $provider Provider id.
	 */
	public static function clear_automatic_model( $provider ) {
		delete_transient( self::AUTO_MODEL_TRANSIENT . sanitize_key( $provider ) );
	}

	/**
	 * Apply the pressprimer_quiz_ai_default_model filter.
	 *
	 * @since 3.2.3
	 *
	 * @param string $model    Model identifier.
	 * @param string $provider Provider id.
	 * @return string Model identifier.
	 */
	private static function filter_default_model( $model, $provider ) {
		/**
		 * Filters the model used when no model is chosen in Settings.
		 *
		 * The Automatic choice and a chosen model are not filtered.
		 *
		 * @since 3.2.3
		 *
		 * @param string $model    Model identifier.
		 * @param string $provider Provider id ('openai', 'anthropic').
		 */
		$filtered = apply_filters( 'pressprimer_quiz_ai_default_model', $model, $provider );

		return ( is_string( $filtered ) && '' !== $filtered ) ? $filtered : $model;
	}

	/**
	 * Get / set the active AI provider id (site-level).
	 *
	 * @since 3.0.0
	 *
	 * @return string Active provider id.
	 */
	public static function get_active_provider() {
		return self::resolve_provider_id();
	}

	/**
	 * Set the active AI provider (site-level).
	 *
	 * Only a registered provider id is accepted.
	 *
	 * @since 3.0.0
	 *
	 * @param string $provider Provider id.
	 * @return bool True if stored, false if not a registered provider.
	 */
	public static function set_active_provider( $provider ) {
		$provider  = sanitize_key( $provider );
		$providers = self::get_providers();

		if ( ! isset( $providers[ $provider ] ) ) {
			return false;
		}

		update_option( 'pressprimer_quiz_default_ai_provider', $provider );
		return true;
	}

	/**
	 * Validate API key
	 *
	 * Tests if the API key is valid by making a request to the models endpoint.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key API key to validate.
	 * @return bool|WP_Error True if valid, WP_Error if invalid.
	 */
	public static function validate_api_key( $api_key ) {
		if ( empty( $api_key ) ) {
			return new WP_Error(
				'ppq_empty_key',
				__( 'API key cannot be empty.', 'pressprimer-quiz' )
			);
		}

		$response = wp_remote_get(
			self::API_BASE_URL . '/models',
			[
				'timeout' => 15,
				'headers' => [
					'Authorization' => 'Bearer ' . $api_key,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'ppq_api_error',
				sprintf(
					/* translators: %s: error message */
					__( 'Failed to connect to OpenAI: %s', 'pressprimer-quiz' ),
					$response->get_error_message()
				)
			);
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 401 === $code ) {
			return new WP_Error(
				'ppq_invalid_key',
				__( 'Invalid API key. Please check your key and try again.', 'pressprimer-quiz' )
			);
		}

		if ( 429 === $code ) {
			return new WP_Error(
				'ppq_rate_limited',
				__( 'API rate limit exceeded. Please try again later.', 'pressprimer-quiz' )
			);
		}

		if ( 200 !== $code ) {
			$body    = json_decode( wp_remote_retrieve_body( $response ), true );
			$message = isset( $body['error']['message'] )
				? $body['error']['message']
				: __( 'Unknown error occurred.', 'pressprimer-quiz' );

			return new WP_Error( 'ppq_api_error', $message );
		}

		return true;
	}

	/**
	 * Get available models
	 *
	 * Fetches list of available models from OpenAI.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key API key to use.
	 * @return array|WP_Error Array of models or WP_Error.
	 */
	public static function get_available_models( $api_key ) {
		if ( empty( $api_key ) ) {
			return new WP_Error(
				'ppq_no_key',
				__( 'API key is required.', 'pressprimer-quiz' )
			);
		}

		$response = wp_remote_get(
			self::API_BASE_URL . '/models',
			[
				'timeout' => 15,
				'headers' => [
					'Authorization' => 'Bearer ' . $api_key,
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			return new WP_Error(
				'ppq_api_error',
				__( 'Failed to fetch models.', 'pressprimer-quiz' )
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			return new WP_Error(
				'ppq_invalid_response',
				__( 'Invalid response from OpenAI.', 'pressprimer-quiz' )
			);
		}

		// Filter to GPT-5+ models only (5, 6, 7, etc.)
		$gpt_models = [];
		foreach ( $body['data'] as $model ) {
			if ( ! isset( $model['id'] ) ) {
				continue;
			}

			$id = $model['id'];

			// Only include gpt-5 and above (skip gpt-3.x, gpt-4.x)
			if ( ! preg_match( '/^gpt-([5-9]|\d{2,})/', $id ) ) {
				continue;
			}

			// Skip dated/snapshot versions (contain date patterns like -2024, -2025, -0125, etc.)
			if ( preg_match( '/-\d{4}/', $id ) || preg_match( '/-\d{6}/', $id ) ) {
				continue;
			}

			// Skip non-text models (audio, image, vision-specific, realtime, transcription, search)
			if ( preg_match( '/(audio|image|vision|realtime|transcribe|tts|whisper|dall|search)/i', $id ) ) {
				continue;
			}

			// Skip preview/experimental versions
			if ( preg_match( '/(preview|experimental)/i', $id ) ) {
				continue;
			}

			$gpt_models[] = $id;
		}

		// Remove duplicates
		$gpt_models = array_unique( $gpt_models );

		// Helper to extract version for sorting
		$get_version = function ( $model ) {
			preg_match( '/gpt-(\d+)\.?(\d*)/', $model, $matches );
			$major = isset( $matches[1] ) ? (int) $matches[1] : 0;
			$minor = isset( $matches[2] ) && $matches[2] !== '' ? (int) $matches[2] : 0;
			return [ $major, $minor ];
		};

		// The default model goes first.
		$default_model = '';
		$providers     = self::get_providers();
		if ( isset( $providers['openai'] ) && method_exists( $providers['openai'], 'pick_default_model' ) ) {
			$default_model = (string) $providers['openai']->pick_default_model( $gpt_models );
		}

		// Sort models
		usort(
			$gpt_models,
			function ( $a, $b ) use ( $default_model, $get_version ) {
				// Default model always first
				if ( $a === $default_model ) {
					return -1;
				}
				if ( $b === $default_model ) {
					return 1;
				}

				// Extract versions
				$version_a = $get_version( $a );
				$version_b = $get_version( $b );

				// Higher major version first (gpt-6 > gpt-5)
				if ( $version_a[0] !== $version_b[0] ) {
					return $version_b[0] - $version_a[0];
				}

				// Higher minor version first (5.2 > 5.1 > 5)
				if ( $version_a[1] !== $version_b[1] ) {
					return $version_b[1] - $version_a[1];
				}

				return strcmp( $a, $b );
			}
		);

		return $gpt_models;
	}

	/**
	 * Check rate limit
	 *
	 * Checks if user has exceeded the rate limit for AI generation.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 * @return bool|WP_Error True if within limits, WP_Error if exceeded.
	 */
	public static function check_rate_limit( $user_id ) {
		// Site-wide budget (feature 004): one shared pool across all users, since
		// the API key is now site-level rather than per-user. The $user_id
		// parameter is retained for backward-compatible call sites.
		$count = (int) get_transient( self::get_rate_limit_key() );

		if ( $count >= self::RATE_LIMIT_PER_HOUR ) {
			return new WP_Error(
				'ppq_rate_limited',
				sprintf(
					/* translators: %d: rate limit */
					__( 'AI generation limit reached (%d requests per hour). Please wait and try again later.', 'pressprimer-quiz' ),
					self::RATE_LIMIT_PER_HOUR
				)
			);
		}

		return true;
	}

	/**
	 * Increment rate limit counter
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID (retained for signature compatibility).
	 */
	private static function increment_rate_limit( $user_id ) {
		$key   = self::get_rate_limit_key();
		$count = (int) get_transient( $key );

		// Kept for two hours, so it outlives its own hour.
		set_transient( $key, $count + 1, 2 * HOUR_IN_SECONDS );
	}

	/**
	 * The hourly cap's counter for the current clock hour (UTC).
	 *
	 * Each hour has its own counter, so the cap resets on the hour instead of
	 * an hour after the last request.
	 *
	 * @since 3.2.0
	 *
	 * @return string Transient key.
	 */
	public static function get_rate_limit_key() {
		return self::RATE_LIMIT_TRANSIENT . '_' . gmdate( 'YmdH' );
	}

	/**
	 * The site's AI requests this clock hour, for Settings' meter.
	 *
	 * @since 3.2.0
	 *
	 * @return array requests_this_hour, requests_remaining, rate_limit, usage_percent.
	 */
	public static function get_hourly_usage() {
		$requests = (int) get_transient( self::get_rate_limit_key() );
		$limit    = self::RATE_LIMIT_PER_HOUR;

		return [
			'requests_this_hour' => $requests,
			'requests_remaining' => max( 0, $limit - $requests ),
			'rate_limit'         => $limit,
			'usage_percent'      => min( 100, ( $requests / $limit ) * 100 ),
		];
	}

	/**
	 * Generate questions
	 *
	 * Main method to generate questions from content using AI.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Source content to generate questions from.
	 * @param array  $params  Generation parameters {
	 *     @type int      $count      Number of questions to generate (1-50).
	 *     @type array    $types      Question types ('mc', 'ma', 'tf').
	 *     @type array    $difficulty Difficulty levels ('easy', 'medium', 'hard').
	 *     @type int|null $user_id    User ID for rate limiting.
	 * }
	 * @return array|WP_Error Array of generated questions or WP_Error.
	 */
	public function generate_questions( $content, $params = [] ) {
		// Validate API key
		if ( empty( $this->api_key ) ) {
			return new WP_Error(
				'ppq_no_api_key',
				__( 'No AI API key is configured. Add one in Settings → Integrations.', 'pressprimer-quiz' )
			);
		}

		// Check rate limit if user_id provided
		if ( ! empty( $params['user_id'] ) ) {
			$rate_check = self::check_rate_limit( $params['user_id'] );
			if ( is_wp_error( $rate_check ) ) {
				return $rate_check;
			}
		}

		// Validate and sanitize content
		$content = $this->sanitize_content( $content );

		if ( empty( $content ) ) {
			return new WP_Error(
				'ppq_empty_content',
				__( 'Content is required for question generation.', 'pressprimer-quiz' )
			);
		}

		// Truncate if too long
		if ( mb_strlen( $content ) > self::MAX_CONTENT_LENGTH ) {
			$content = mb_substr( $content, 0, self::MAX_CONTENT_LENGTH );
		}

		// Validate and set default parameters
		$params = $this->validate_params( $params );

		// Build the prompt
		$prompt = $this->build_prompt( $content, $params );

		// Make API call
		$response = $this->call_api( $prompt );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Increment rate limit after successful call
		if ( ! empty( $params['user_id'] ) ) {
			self::increment_rate_limit( $params['user_id'] );
		}

		// Parse the response
		$questions = $this->parse_response( $response );

		if ( is_wp_error( $questions ) ) {
			return $questions;
		}

		// Validate questions
		$validated = $this->validate_questions( $questions );

		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		// Extract questions array from validation result
		// validate_questions now returns an array with metadata
		if ( isset( $validated['questions'] ) ) {
			return $validated;
		}

		// Fallback for simple array return
		return [
			'questions'       => $validated,
			'valid_count'     => count( $validated ),
			'invalid_count'   => 0,
			'partial_success' => false,
		];
	}

	/**
	 * Sanitize content
	 *
	 * Cleans and prepares content for generation.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Raw content.
	 * @return string Sanitized content.
	 */
	private function sanitize_content( $content ) {
		// Strip HTML tags
		$content = wp_strip_all_tags( $content );

		// Normalize whitespace
		$content = preg_replace( '/\s+/', ' ', $content );

		// Trim
		$content = trim( $content );

		return $content;
	}

	/**
	 * Validate parameters
	 *
	 * Validates and sets defaults for generation parameters.
	 *
	 * @since 1.0.0
	 *
	 * @param array $params Raw parameters.
	 * @return array Validated parameters.
	 */
	private function validate_params( $params ) {
		$defaults = [
			'count'             => 5,
			'types'             => [ 'mc' ],
			'difficulty'        => [ 'medium' ],
			'answer_count'      => 4,
			'generate_feedback' => true,
			'user_id'           => 0,
		];

		$params = wp_parse_args( $params, $defaults );

		// Validate count (1-50)
		$params['count'] = max( 1, min( 50, absint( $params['count'] ) ) );

		// Validate types
		$valid_types = [ 'mc', 'ma', 'tf' ];
		if ( ! is_array( $params['types'] ) ) {
			$params['types'] = [ $params['types'] ];
		}
		$params['types'] = array_intersect( $params['types'], $valid_types );
		if ( empty( $params['types'] ) ) {
			$params['types'] = [ 'mc' ];
		}

		// Validate difficulty (including expert)
		$valid_difficulties = [ 'easy', 'medium', 'hard', 'expert' ];
		if ( ! is_array( $params['difficulty'] ) ) {
			$params['difficulty'] = [ $params['difficulty'] ];
		}
		$params['difficulty'] = array_intersect( $params['difficulty'], $valid_difficulties );
		if ( empty( $params['difficulty'] ) ) {
			$params['difficulty'] = [ 'medium' ];
		}

		// Validate answer count (3-6 for MC/MA)
		$params['answer_count'] = max( 3, min( 6, absint( $params['answer_count'] ) ) );

		// Validate generate_feedback (boolean)
		$params['generate_feedback'] = (bool) $params['generate_feedback'];

		return $params;
	}

	/**
	 * Build prompt
	 *
	 * Constructs optimized prompts for OpenAI API with examples for better results.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Source content.
	 * @param array  $params  Generation parameters.
	 * @return array Prompt with system and user messages.
	 */
	private function build_prompt( $content, $params ) {
		$types_str         = implode( ', ', array_map( 'strtoupper', $params['types'] ) );
		$answer_count      = isset( $params['answer_count'] ) ? $params['answer_count'] : 4;
		$generate_feedback = isset( $params['generate_feedback'] ) ? $params['generate_feedback'] : true;

		// Build type instructions with answer count
		$type_instructions = [];
		if ( in_array( 'mc', $params['types'], true ) ) {
			$type_instructions[] = '- MC (Multiple Choice): exactly ONE correct answer, exactly ' . $answer_count . ' options total. VARY which position contains the correct answer across questions.';
		}
		if ( in_array( 'ma', $params['types'], true ) ) {
			$min_correct         = 1;
			$max_correct         = $answer_count - 1;
			$type_instructions[] = '- MA (Multiple Answer): VARY the number of correct answers between ' . $min_correct . ' and ' . $max_correct . ' across questions (do NOT always use the same count), exactly ' . $answer_count . ' options total. Randomize positions of correct answers.';
		}
		if ( in_array( 'tf', $params['types'], true ) ) {
			$type_instructions[] = '- TF (True/False): exactly 2 options with text "True" and "False"';
		}

		$type_instructions_str = implode( "\n", $type_instructions );

		// Build difficulty instructions
		$difficulty_instructions = $this->build_difficulty_instructions( $params['difficulty'], $params['count'] );

		// Build examples based on requested types
		$examples = $this->build_example_questions( $params['types'], $generate_feedback );

		// Build JSON structure based on feedback setting
		if ( $generate_feedback ) {
			$json_structure      = '{
  "questions": [
    {
      "type": "mc|ma|tf",
      "difficulty": "easy|medium|hard|expert",
      "stem": "Clear, unambiguous question text",
      "answers": [
        {"text": "Answer option text", "is_correct": true, "feedback": "Explanation of why this is correct/incorrect"}
      ],
      "feedback_correct": "Encouraging feedback when answered correctly",
      "feedback_incorrect": "Helpful feedback explaining the correct answer when answered incorrectly"
    }
  ]
}';
			$feedback_guidelines = '3. **Feedback**:
   - Provide educational value explaining WHY an answer is correct/incorrect
   - Reference specific concepts from the content
   - Help learners understand their mistakes';
		} else {
			$json_structure      = '{
  "questions": [
    {
      "type": "mc|ma|tf",
      "difficulty": "easy|medium|hard|expert",
      "stem": "Clear, unambiguous question text",
      "answers": [
        {"text": "Answer option text", "is_correct": true}
      ]
    }
  ]
}';
			$feedback_guidelines = '3. **No Feedback Required**: Do not include feedback fields - only stem, type, difficulty, and answers with text and is_correct.';
		}

		$system = 'You are an expert educational assessment designer specializing in creating effective quiz questions that test genuine understanding, not mere recall.' . "\n\n" .
			'Your task is to generate ' . $params['count'] . ' high-quality quiz questions from the provided educational content.' . "\n\n" .
			'## Output Format' . "\n\n" .
			'You MUST output ONLY valid JSON with no markdown formatting, no code blocks, and no additional text. The response must start with { and end with }.' . "\n\n" .
			'## JSON Structure' . "\n\n" .
			$json_structure . "\n\n" .
			'## Question Type Requirements' . "\n\n" .
			$type_instructions_str . "\n\n" .
			'## Difficulty Distribution' . "\n\n" .
			$difficulty_instructions . "\n\n" .
			'## Quality Guidelines' . "\n\n" .
			'1. **Question Stems**:' . "\n" .
			'   - Write clear, concise questions that test understanding' . "\n" .
			'   - Avoid negative phrasing (e.g., "Which is NOT...")' . "\n" .
			'   - Ensure one unambiguous correct answer (or correct set for MA)' . "\n" .
			'   - Test application and comprehension, not just memorization' . "\n\n" .
			'2. **Answer Options**:' . "\n" .
			'   - Make distractors plausible but clearly incorrect' . "\n" .
			'   - Avoid "all of the above" or "none of the above"' . "\n" .
			'   - Keep options similar in length and structure' . "\n" .
			'   - Avoid grammatical clues that give away the answer' . "\n" .
			'   - CRITICAL: Randomize correct answer positions - do NOT always put correct answers first' . "\n" .
			'   - For MC: vary which position (1st, 2nd, 3rd, 4th, etc.) contains the correct answer across questions' . "\n" .
			'   - For MA: vary both the NUMBER of correct answers (from 1 to n-1) AND their positions' . "\n\n" .
			$feedback_guidelines . "\n\n" .
			'4. **Difficulty Levels** (IMPORTANT - distractors must match difficulty):' . "\n" .
			'   - **Easy**: Tests direct recall or basic understanding' . "\n" .
			'     * Distractors should be obviously wrong to anyone who read the material' . "\n" .
			'     * Use clearly unrelated or contradictory options' . "\n" .
			'     * Questions focus on key definitions, main concepts, or explicit facts' . "\n" .
			'   - **Medium**: Requires application or analysis' . "\n" .
			'     * Distractors are plausible but distinguishable with careful thought' . "\n" .
			'     * May include common misconceptions' . "\n" .
			'     * Questions require connecting concepts or applying knowledge' . "\n" .
			'   - **Hard**: Demands synthesis, evaluation, or complex application' . "\n" .
			'     * Distractors are highly plausible and require deep understanding to eliminate' . "\n" .
			'     * Include subtle distinctions and near-correct options' . "\n" .
			'     * Questions may involve multiple concepts or edge cases' . "\n" .
			'   - **Expert**: Tests advanced mastery and professional-level knowledge' . "\n" .
			'     * Distractors are extremely plausible, often true in other contexts' . "\n" .
			'     * Require nuanced understanding of exceptions, limitations, or advanced applications' . "\n" .
			'     * Questions target expert-level distinctions that novices would miss' . "\n\n" .
			'## Examples' . "\n\n" .
			$examples . "\n\n" .
			'## Important' . "\n\n" .
			'- Generate EXACTLY ' . $params['count'] . ' questions - not fewer, not more' . "\n" .
			'- Use ONLY the question types specified: ' . $types_str . "\n" .
			'- Base ALL questions on the provided content' . "\n" .
			'- Output raw JSON only - no markdown, no code fences' . "\n" .
			'- Do NOT stop early - you must generate all ' . $params['count'] . ' questions';

		$user = "Generate EXACTLY {$params['count']} quiz questions from this educational content:\n\n---\n\n" . $content . "\n\n---\n\nCRITICAL: You must generate exactly {$params['count']} questions. Do not stop until you have generated all {$params['count']} questions. Output only valid JSON, starting with { and ending with }.";

		return [
			'system' => $system,
			'user'   => $user,
		];
	}

	/**
	 * Build difficulty instructions
	 *
	 * Creates distribution instructions for difficulty levels.
	 *
	 * @since 1.0.0
	 *
	 * @param array $difficulties Selected difficulty levels.
	 * @param int   $count        Total question count.
	 * @return string Difficulty distribution instructions.
	 */
	private function build_difficulty_instructions( $difficulties, $count ) {
		$difficulty_count = count( $difficulties );

		if ( 1 === $difficulty_count ) {
			return 'All questions should be ' . ucfirst( $difficulties[0] ) . ' difficulty.';
		}

		$per_difficulty = ceil( $count / $difficulty_count );
		$distribution   = [];

		foreach ( $difficulties as $diff ) {
			$distribution[] = ucfirst( $diff ) . ': approximately ' . $per_difficulty . ' questions';
		}

		return "Distribute questions across difficulty levels:\n- " . implode( "\n- ", $distribution );
	}

	/**
	 * Build example questions
	 *
	 * Creates example questions to guide AI output format.
	 *
	 * @since 1.0.0
	 *
	 * @param array $types             Requested question types.
	 * @param bool  $generate_feedback Whether to include feedback in examples.
	 * @return string Example questions in JSON format.
	 */
	private function build_example_questions( $types, $generate_feedback = true ) {
		$examples = [];

		if ( in_array( 'mc', $types, true ) ) {
			if ( $generate_feedback ) {
				// Example shows correct answer in 3rd position to demonstrate randomization
				$examples[] = 'Multiple Choice (MC) example (note: correct answer is NOT first):' . "\n" .
					'{' . "\n" .
					'  "type": "mc",' . "\n" .
					'  "difficulty": "medium",' . "\n" .
					'  "stem": "What is the primary function of mitochondria in a cell?",' . "\n" .
					'  "answers": [' . "\n" .
					'    {"text": "Protein synthesis", "is_correct": false, "feedback": "Incorrect. Protein synthesis occurs in ribosomes, not mitochondria."},' . "\n" .
					'    {"text": "Cell division", "is_correct": false, "feedback": "Incorrect. Cell division is controlled by the nucleus and involves structures like the centrosome."},' . "\n" .
					'    {"text": "Energy production through ATP synthesis", "is_correct": true, "feedback": "Correct! Mitochondria are often called the \'powerhouse of the cell\' because they produce ATP through cellular respiration."},' . "\n" .
					'    {"text": "Waste storage", "is_correct": false, "feedback": "Incorrect. Waste storage is primarily handled by vacuoles, especially in plant cells."}' . "\n" .
					'  ],' . "\n" .
					'  "feedback_correct": "Excellent! You understand the crucial role mitochondria play in cellular energy production.",' . "\n" .
					'  "feedback_incorrect": "Mitochondria are responsible for producing ATP through cellular respiration. They convert nutrients into usable energy for the cell."' . "\n" .
					'}';
			} else {
				// Example shows correct answer in 3rd position to demonstrate randomization
				$examples[] = 'Multiple Choice (MC) example (note: correct answer is NOT first):' . "\n" .
					'{' . "\n" .
					'  "type": "mc",' . "\n" .
					'  "difficulty": "medium",' . "\n" .
					'  "stem": "What is the primary function of mitochondria in a cell?",' . "\n" .
					'  "answers": [' . "\n" .
					'    {"text": "Protein synthesis", "is_correct": false},' . "\n" .
					'    {"text": "Cell division", "is_correct": false},' . "\n" .
					'    {"text": "Energy production through ATP synthesis", "is_correct": true},' . "\n" .
					'    {"text": "Waste storage", "is_correct": false}' . "\n" .
					'  ]' . "\n" .
					'}';
			}
		}

		if ( in_array( 'ma', $types, true ) ) {
			if ( $generate_feedback ) {
				// Example shows only 2 correct answers in positions 2 and 5 to demonstrate variation
				$examples[] = 'Multiple Answer (MA) example (note: only 2 correct answers, not in first positions):' . "\n" .
					'{' . "\n" .
					'  "type": "ma",' . "\n" .
					'  "difficulty": "hard",' . "\n" .
					'  "stem": "Which of the following are characteristics of effective feedback in education? Select all that apply.",' . "\n" .
					'  "answers": [' . "\n" .
					'    {"text": "Always positive to maintain motivation", "is_correct": false, "feedback": "Incorrect. Effective feedback should be honest and constructive, not just positive."},' . "\n" .
					'    {"text": "Timely delivery after the performance", "is_correct": true, "feedback": "Correct! Timely feedback allows students to connect it with their actions."},' . "\n" .
					'    {"text": "Delivered publicly to increase accountability", "is_correct": false, "feedback": "Incorrect. Feedback is often more effective when delivered privately to avoid embarrassment."},' . "\n" .
					'    {"text": "Should be lengthy and comprehensive", "is_correct": false, "feedback": "Incorrect. Feedback should be concise and focused, not overwhelming."},' . "\n" .
					'    {"text": "Focused on specific behaviors or outcomes", "is_correct": true, "feedback": "Correct! Specific feedback is more actionable than general comments."}' . "\n" .
					'  ],' . "\n" .
					'  "feedback_correct": "Great job! You correctly identified the key characteristics of effective educational feedback.",' . "\n" .
					'  "feedback_incorrect": "Effective feedback should be timely and specific. It doesn\'t need to be always positive, public, or lengthy."' . "\n" .
					'}';
			} else {
				// Example shows only 2 correct answers in positions 2 and 5 to demonstrate variation
				$examples[] = 'Multiple Answer (MA) example (note: only 2 correct answers, not in first positions):' . "\n" .
					'{' . "\n" .
					'  "type": "ma",' . "\n" .
					'  "difficulty": "hard",' . "\n" .
					'  "stem": "Which of the following are characteristics of effective feedback in education? Select all that apply.",' . "\n" .
					'  "answers": [' . "\n" .
					'    {"text": "Always positive to maintain motivation", "is_correct": false},' . "\n" .
					'    {"text": "Timely delivery after the performance", "is_correct": true},' . "\n" .
					'    {"text": "Delivered publicly to increase accountability", "is_correct": false},' . "\n" .
					'    {"text": "Should be lengthy and comprehensive", "is_correct": false},' . "\n" .
					'    {"text": "Focused on specific behaviors or outcomes", "is_correct": true}' . "\n" .
					'  ]' . "\n" .
					'}';
			}
		}

		if ( in_array( 'tf', $types, true ) ) {
			if ( $generate_feedback ) {
				$examples[] = 'True/False (TF) example:' . "\n" .
					'{' . "\n" .
					'  "type": "tf",' . "\n" .
					'  "difficulty": "easy",' . "\n" .
					'  "stem": "The Earth revolves around the Sun in approximately 365 days.",' . "\n" .
					'  "answers": [' . "\n" .
					'    {"text": "True", "is_correct": true, "feedback": "Correct! Earth\'s orbital period around the Sun is approximately 365.25 days, which is why we have leap years."},' . "\n" .
					'    {"text": "False", "is_correct": false, "feedback": "Incorrect. Earth does complete one orbit around the Sun in about 365 days."}' . "\n" .
					'  ],' . "\n" .
					'  "feedback_correct": "Correct! This is the basis for our calendar year.",' . "\n" .
					'  "feedback_incorrect": "Earth\'s orbit around the Sun takes approximately 365.25 days, which we round to 365 days for our calendar."' . "\n" .
					'}';
			} else {
				$examples[] = 'True/False (TF) example:' . "\n" .
					'{' . "\n" .
					'  "type": "tf",' . "\n" .
					'  "difficulty": "easy",' . "\n" .
					'  "stem": "The Earth revolves around the Sun in approximately 365 days.",' . "\n" .
					'  "answers": [' . "\n" .
					'    {"text": "True", "is_correct": true},' . "\n" .
					'    {"text": "False", "is_correct": false}' . "\n" .
					'  ]' . "\n" .
					'}';
			}
		}

		return implode( "\n\n", $examples );
	}

	/**
	 * Call API
	 *
	 * Resolves the active provider and runs the provider-neutral retry loop,
	 * delegating transport to the provider's send(). Returns the assistant text
	 * (a JSON string for generation) or a WP_Error. Token usage and the raw
	 * response from the last successful call are retained for the existing
	 * get_last_token_usage()/get_last_response() accessors. AI generation can
	 * take several minutes for complex tasks, so providers use an extended
	 * timeout.
	 *
	 * @since 1.0.0
	 *
	 * @param array $prompt Prompt with 'system' and 'user' messages.
	 * @return string|WP_Error Response content or WP_Error.
	 */
	private function call_api( $prompt ) {
		$provider = $this->resolve_provider();

		if ( ! $provider instanceof PressPrimer_Quiz_AI_Provider_Interface ) {
			return new WP_Error(
				'ppq_no_provider',
				__( 'No AI provider is available.', 'pressprimer-quiz' )
			);
		}

		$messages = [
			[
				'role'    => 'system',
				'content' => $prompt['system'],
			],
			[
				'role'    => 'user',
				'content' => $prompt['user'],
			],
		];

		// The model set on this instance, else the provider's configured model.
		$model = '' !== (string) $this->model ? $this->model : self::get_site_model( $provider->get_id() );

		$options = [
			'api_key'     => $this->api_key,
			'model'       => $model,
			'max_tokens'  => 64000,
			'temperature' => 0.7,
			'timeout'     => self::API_TIMEOUT,
		];

		return $this->dispatch_to_provider( $provider, $messages, $options );
	}

	/**
	 * Run the provider-neutral retry loop and return the assistant content.
	 *
	 * Transport only: retries transient failures, retains the raw response and
	 * token usage for the accessors, and returns the content string (or the last
	 * WP_Error). Rate limiting and provider/model resolution are handled by the
	 * callers (call_api, generate_text) so each can apply its own policy.
	 *
	 * @since 3.0.0
	 * @since 3.2.3 A request for a model the provider no longer offers is sent
	 *              once more with a replacement (get_replacement_model()); a
	 *              chosen model that is gone goes back to the default.
	 *
	 * @param PressPrimer_Quiz_AI_Provider_Interface $provider Provider instance.
	 * @param array                                  $messages Neutral message array.
	 * @param array                                  $options  Request options.
	 * @return string|WP_Error Response content, or WP_Error on failure.
	 */
	private function dispatch_to_provider( $provider, $messages, $options ) {
		$last_error     = null;
		$model_replaced = false;

		// Retry loop for transient failures (provider-neutral).
		for ( $attempt = 0; $attempt <= self::MAX_RETRIES; $attempt++ ) {
			// Wait before retry (not on first attempt)
			if ( $attempt > 0 ) {
				sleep( self::RETRY_DELAY );
			}

			$result = $provider->send( $messages, $options );

			// The provider no longer offers the model (a retired model, say):
			// send the request once more with a replacement.
			if ( is_wp_error( $result ) && 'ppq_model_not_found' === $result->get_error_code() && ! $model_replaced ) {
				$model_replaced = true;
				$failed_model   = isset( $options['model'] ) ? (string) $options['model'] : '';
				$replacement    = self::get_replacement_model( $provider->get_id(), $failed_model );

				if ( '' !== $replacement ) {
					$options['model'] = $replacement;
					$retry            = $provider->send( $messages, $options );

					if ( ! is_wp_error( $retry ) ) {
						// A chosen model that is gone goes back to the default.
						if ( '' !== $failed_model && self::get_stored_site_model( $provider->get_id() ) === $failed_model ) {
							self::save_site_model( $provider->get_id(), '' );
						}
					}

					$result = $retry;
				}
			}

			// If successful, retain debugging/usage state and return the content.
			if ( ! is_wp_error( $result ) ) {
				$this->last_response    = ( isset( $result['raw'] ) && is_array( $result['raw'] ) ) ? $result['raw'] : [];
				$this->last_token_usage = ( isset( $result['usage'] ) && is_array( $result['usage'] ) ) ? $result['usage'] : [];

				return isset( $result['content'] ) ? $result['content'] : '';
			}

			$last_error = $result;

			// Check if error is retryable
			if ( ! $this->is_retryable_error( $result ) ) {
				return $result;
			}
		}

		// All retries exhausted
		return $last_error;
	}

	/**
	 * Generate text from a system/user prompt via the active provider.
	 *
	 * Provider-neutral transport for callers that build their own prompts and
	 * parse their own output (e.g. Educator distractor generation, future AI
	 * feedback). Resolves the active provider, its site-level key, and its
	 * configured model; checks the shared rate limit when a user id is given;
	 * runs the retry loop; and returns the raw assistant text or a WP_Error with
	 * a provider-specific message. Callers do their own response parsing.
	 *
	 * @since 3.0.0
	 *
	 * @since 3.2.0 Honours 'feature' and 'usage_units': with 'feature', the
	 *              units are reserved against the user's monthly limit before
	 *              the call and recorded after it (released on failure).
	 *
	 * @param string $system_prompt System prompt ('' to send only a user turn).
	 * @param string $user_prompt   User prompt.
	 * @param array  $args          Optional: 'user_id', 'model', 'max_tokens',
	 *                              'temperature', 'timeout', 'feature' (e.g.
	 *                              'feedback'), 'usage_units' (default 1).
	 * @return string|WP_Error Assistant text, or WP_Error on failure (ppq_ai_limit_reached at the limit).
	 */
	public function generate_text( $system_prompt, $user_prompt, $args = [] ) {
		$provider = $this->resolve_provider();

		if ( ! $provider instanceof PressPrimer_Quiz_AI_Provider_Interface ) {
			return new WP_Error( 'ppq_no_provider', __( 'No AI provider is available.', 'pressprimer-quiz' ) );
		}

		// Use an explicitly set instance key, else the active provider's site key.
		$api_key = $this->api_key ? $this->api_key : self::get_api_key_for_provider();
		if ( empty( $api_key ) ) {
			return new WP_Error( 'ppq_no_api_key', __( 'No AI API key is configured. Add one in Settings → Integrations.', 'pressprimer-quiz' ) );
		}

		// Shared (site-wide) rate limit when a user is provided.
		if ( ! empty( $args['user_id'] ) ) {
			$rate_check = self::check_rate_limit( $args['user_id'] );
			if ( is_wp_error( $rate_check ) ) {
				return $rate_check;
			}
		}

		// Model: explicit override, else the active provider's configured model.
		$model = ( isset( $args['model'] ) && '' !== $args['model'] )
			? $args['model']
			: self::get_site_model( $provider->get_id() );

		$messages = [];
		if ( is_string( $system_prompt ) && '' !== $system_prompt ) {
			$messages[] = [
				'role'    => 'system',
				'content' => $system_prompt,
			];
		}
		$messages[] = [
			'role'    => 'user',
			'content' => (string) $user_prompt,
		];

		$options = [
			'api_key'     => $api_key,
			'model'       => $model,
			'max_tokens'  => isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : 64000,
			'temperature' => isset( $args['temperature'] ) ? (float) $args['temperature'] : 0.7,
			'timeout'     => isset( $args['timeout'] ) ? (int) $args['timeout'] : self::API_TIMEOUT,
		];

		// The monthly limit counts only callers that say what the units are
		// for, so callers from before 3.2 (Educator 3.1's distractors) aren't
		// metered.
		$reservation = null;
		if ( ! empty( $args['feature'] ) ) {
			$reservation = PressPrimer_Quiz_AI_Usage_Service::reserve(
				! empty( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id(),
				isset( $args['usage_units'] ) ? max( 1, absint( $args['usage_units'] ) ) : 1,
				(string) $args['feature']
			);

			if ( is_wp_error( $reservation ) ) {
				return $reservation;
			}
		}

		$result = $this->dispatch_to_provider( $provider, $messages, $options );

		if ( ! is_wp_error( $result ) && ! empty( $args['user_id'] ) ) {
			self::increment_rate_limit( $args['user_id'] );
		}

		if ( $reservation ) {
			if ( is_wp_error( $result ) ) {
				PressPrimer_Quiz_AI_Usage_Service::release( $reservation );
			} else {
				PressPrimer_Quiz_AI_Usage_Service::settle( $reservation, $reservation['units'], PressPrimer_Quiz_AI_Usage_Service::count_tokens( $this->get_last_token_usage() ) );
			}
		}

		return $result;
	}

	/**
	 * Get the registered AI providers, keyed by id.
	 *
	 * Applies the internal/unstable pressprimer_quiz_ai_providers filter and
	 * guarantees a built-in OpenAI provider is present. Resolved per request,
	 * never cached across requests.
	 *
	 * @since 3.0.0
	 *
	 * @return PressPrimer_Quiz_AI_Provider_Interface[] Providers keyed by id.
	 */
	public static function get_providers() {
		/**
		 * Filters the registered AI providers.
		 *
		 * Internal/unstable in 3.0: used to register first-party providers, not a
		 * public extension promise. Each entry is an id => provider-instance pair
		 * (instances implement PressPrimer_Quiz_AI_Provider_Interface).
		 *
		 * @since 3.0.0
		 *
		 * @param array $providers Map of provider id => provider instance.
		 */
		$providers = apply_filters( 'pressprimer_quiz_ai_providers', [] );

		if ( ! is_array( $providers ) ) {
			$providers = [];
		}

		// Keep only valid id => provider-instance pairs.
		foreach ( $providers as $id => $provider ) {
			if ( ! is_string( $id ) || ! $provider instanceof PressPrimer_Quiz_AI_Provider_Interface ) {
				unset( $providers[ $id ] );
			}
		}

		// Guarantee the built-in providers (the filter may override either).
		if ( ! isset( $providers['openai'] ) ) {
			$providers['openai'] = self::get_builtin_openai_provider();
		}

		if ( ! isset( $providers['anthropic'] ) ) {
			$providers['anthropic'] = self::get_builtin_anthropic_provider();
		}

		return $providers;
	}

	/**
	 * Resolve the active provider id.
	 *
	 * Site-level: the pressprimer_quiz_default_ai_provider option, defaulting to
	 * 'openai'. Keys and provider selection are site-wide (feature 004), so there
	 * is no per-user override.
	 *
	 * @since 3.0.0
	 *
	 * @param int|null $user_id User ID (retained for signature compatibility).
	 * @return string Provider id.
	 */
	public static function resolve_provider_id( $user_id = null ) {
		$default = get_option( 'pressprimer_quiz_default_ai_provider', 'openai' );

		return ( is_string( $default ) && '' !== $default ) ? $default : 'openai';
	}

	/**
	 * Resolve the active provider instance for this request.
	 *
	 * Falls back to OpenAI, then to any registered provider.
	 *
	 * @since 3.0.0
	 *
	 * @return PressPrimer_Quiz_AI_Provider_Interface|null Provider, or null if none.
	 */
	private function resolve_provider() {
		$providers = self::get_providers();
		$id        = self::resolve_provider_id();

		if ( isset( $providers[ $id ] ) ) {
			return $providers[ $id ];
		}

		if ( isset( $providers['openai'] ) ) {
			return $providers['openai'];
		}

		$first = reset( $providers );

		return $first ? $first : null;
	}

	/**
	 * Build the built-in OpenAI provider.
	 *
	 * Returns the extracted OpenAI provider (feature 004, FR-002). Behavior is
	 * identical to the prior inline transport; this named class is the
	 * regression anchor for the abstraction. Addons may still override 'openai'
	 * via the pressprimer_quiz_ai_providers filter.
	 *
	 * @since 3.0.0
	 *
	 * @return PressPrimer_Quiz_AI_Provider_Interface The OpenAI provider.
	 */
	private static function get_builtin_openai_provider() {
		return new PressPrimer_Quiz_AI_Provider_OpenAI();
	}

	/**
	 * Build the built-in Anthropic provider.
	 *
	 * Anthropic Messages API support (feature 004, FR-003), mirroring the
	 * PressPrimer Assignment conventions. Addons may override 'anthropic' via the
	 * pressprimer_quiz_ai_providers filter.
	 *
	 * @since 3.0.0
	 *
	 * @return PressPrimer_Quiz_AI_Provider_Interface The Anthropic provider.
	 */
	private static function get_builtin_anthropic_provider() {
		return new PressPrimer_Quiz_AI_Provider_Anthropic();
	}

	/**
	 * Check if error is retryable
	 *
	 * Determines if an error is transient and worth retrying.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Error $error The error to check.
	 * @return bool True if the error is retryable.
	 */
	private function is_retryable_error( $error ) {
		$retryable_codes = [
			'ppq_api_timeout',
			'ppq_api_server_error',
			'ppq_api_connection_error',
		];

		return in_array( $error->get_error_code(), $retryable_codes, true );
	}

	/**
	 * Parse response
	 *
	 * Extracts questions from the API response using multiple parsing strategies.
	 * Handles various formats including markdown code blocks, nested JSON, and
	 * malformed responses.
	 *
	 * @since 1.0.0
	 *
	 * @param string $response Raw response content.
	 * @return array|WP_Error Parsed questions or WP_Error.
	 */
	private function parse_response( $response ) {
		// Store original for error reporting
		$original_response = $response;

		// Strategy 1: Try to extract JSON from markdown code blocks (```json ... ```)
		if ( preg_match( '/```(?:json)?\s*([\s\S]*?)\s*```/', $response, $matches ) ) {
			$response = $matches[1];
		}

		// Strategy 2: Try to find JSON object boundaries
		$response = trim( $response );

		// If response doesn't start with {, try to find the JSON start
		if ( substr( $response, 0, 1 ) !== '{' ) {
			$json_start = strpos( $response, '{' );
			if ( $json_start !== false ) {
				$response = substr( $response, $json_start );
			}
		}

		// Find matching closing brace
		if ( substr( $response, 0, 1 ) === '{' ) {
			$depth       = 0;
			$in_string   = false;
			$escape_next = false;
			$json_end    = strlen( $response );

			for ( $i = 0; $i < strlen( $response ); $i++ ) {
				$char = $response[ $i ];

				if ( $escape_next ) {
					$escape_next = false;
					continue;
				}

				if ( '\\' === $char && $in_string ) {
					$escape_next = true;
					continue;
				}

				if ( '"' === $char ) {
					$in_string = ! $in_string;
					continue;
				}

				if ( ! $in_string ) {
					if ( '{' === $char ) {
						++$depth;
					} elseif ( '}' === $char ) {
						--$depth;
						if ( 0 === $depth ) {
							$json_end = $i + 1;
							break;
						}
					}
				}
			}

			$response = substr( $response, 0, $json_end );
		}

		// Strategy 3: Parse JSON
		$data = json_decode( $response, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			// Strategy 4: Try to fix common JSON issues
			$fixed_response = $this->attempt_json_fix( $response );

			if ( $fixed_response !== $response ) {
				$data = json_decode( $fixed_response, true );
			}

			if ( json_last_error() !== JSON_ERROR_NONE ) {
				return new WP_Error(
					'ppq_json_error',
					sprintf(
						/* translators: %s: error message */
						__( 'Failed to parse AI response: %s. The AI may have returned an invalid format. Please try again.', 'pressprimer-quiz' ),
						json_last_error_msg()
					),
					[
						'response_preview' => substr( $original_response, 0, 500 ),
						'json_error'       => json_last_error_msg(),
					]
				);
			}
		}

		// Strategy 5: Handle various response structures
		$questions = $this->extract_questions_from_data( $data );

		if ( is_wp_error( $questions ) ) {
			return $questions;
		}

		if ( empty( $questions ) ) {
			return new WP_Error(
				'ppq_no_questions',
				__( 'The AI response did not contain any questions. Please try again with different content.', 'pressprimer-quiz' )
			);
		}

		return $questions;
	}

	/**
	 * Attempt to fix common JSON issues
	 *
	 * Tries to repair malformed JSON from AI responses.
	 *
	 * @since 1.0.0
	 *
	 * @param string $json Potentially malformed JSON.
	 * @return string Fixed JSON or original if unfixable.
	 */
	private function attempt_json_fix( $json ) {
		// Remove trailing commas before ] or }
		$json = preg_replace( '/,\s*([}\]])/', '$1', $json );

		// Fix unescaped newlines in strings
		$json = preg_replace( '/([^\\\\])\\n/', '$1\\\\n', $json );

		// Fix single quotes to double quotes (risky but sometimes works)
		// Only do this if there are no double quotes in the response
		if ( strpos( $json, '"' ) === false && strpos( $json, "'" ) !== false ) {
			$json = str_replace( "'", '"', $json );
		}

		// Remove control characters except newlines and tabs
		$json = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $json );

		return $json;
	}

	/**
	 * Extract questions from parsed data
	 *
	 * Handles various data structures that AI might return.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $data Parsed JSON data.
	 * @return array|WP_Error Array of questions or WP_Error.
	 */
	private function extract_questions_from_data( $data ) {
		// Most common: { "questions": [...] }
		if ( isset( $data['questions'] ) && is_array( $data['questions'] ) ) {
			return $data['questions'];
		}

		// Alternative: { "quiz": { "questions": [...] } }
		if ( isset( $data['quiz']['questions'] ) && is_array( $data['quiz']['questions'] ) ) {
			return $data['quiz']['questions'];
		}

		// Alternative: Direct array of questions
		if ( is_array( $data ) && isset( $data[0] ) && is_array( $data[0] ) ) {
			// Check if first item looks like a question
			if ( isset( $data[0]['stem'] ) || isset( $data[0]['question'] ) || isset( $data[0]['type'] ) ) {
				return $data;
			}
		}

		// Alternative: { "data": { "questions": [...] } }
		if ( isset( $data['data']['questions'] ) && is_array( $data['data']['questions'] ) ) {
			return $data['data']['questions'];
		}

		// Try to find any array that looks like questions
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) && ! empty( $value ) ) {
				$first = reset( $value );
				if ( is_array( $first ) && ( isset( $first['stem'] ) || isset( $first['question'] ) ) ) {
					return $value;
				}
			}
		}

		return new WP_Error(
			'ppq_invalid_format',
			__( 'AI response does not contain questions in a recognized format. Please try again.', 'pressprimer-quiz' ),
			[ 'data_keys' => is_array( $data ) ? array_keys( $data ) : 'not_array' ]
		);
	}

	/**
	 * Validation errors from last validation
	 *
	 * @var array
	 */
	private $last_validation_errors = [];

	/**
	 * Validate questions
	 *
	 * Validates the structure of generated questions with detailed error tracking.
	 * Handles partial failures gracefully - returns valid questions even if some fail.
	 *
	 * @since 1.0.0
	 *
	 * @param array $questions Array of questions to validate.
	 * @return array|WP_Error Valid questions array with metadata or WP_Error.
	 */
	private function validate_questions( $questions ) {
		$valid_questions              = [];
		$this->last_validation_errors = [];
		$total_count                  = count( $questions );

		foreach ( $questions as $index => $question ) {
			// Handle alternative field names that AI might use
			$question = $this->normalize_question_fields( $question );

			$validation = $this->validate_single_question( $question, $index );

			if ( is_wp_error( $validation ) ) {
				$this->last_validation_errors[] = [
					'index'   => $index + 1,
					'message' => $validation->get_error_message(),
					'code'    => $validation->get_error_code(),
				];
				continue;
			}

			$valid_questions[] = $validation;
		}

		// If no valid questions, return error with details
		if ( empty( $valid_questions ) ) {
			$error_summary = [];
			foreach ( $this->last_validation_errors as $error ) {
				$error_summary[] = sprintf( 'Q%d: %s', $error['index'], $error['message'] );
			}

			return new WP_Error(
				'ppq_no_valid_questions',
				sprintf(
					/* translators: %s: list of validation errors */
					__( 'No valid questions could be generated. Issues: %s', 'pressprimer-quiz' ),
					implode( '; ', array_slice( $error_summary, 0, 3 ) ) // Show first 3 errors
				),
				[
					'total_generated'   => $total_count,
					'validation_errors' => $this->last_validation_errors,
				]
			);
		}

		// Return questions with validation metadata
		return [
			'questions'         => $valid_questions,
			'total_generated'   => $total_count,
			'valid_count'       => count( $valid_questions ),
			'invalid_count'     => count( $this->last_validation_errors ),
			'validation_errors' => $this->last_validation_errors,
			'partial_success'   => count( $this->last_validation_errors ) > 0,
		];
	}

	/**
	 * Normalize question fields
	 *
	 * Handles alternative field names that AI might use.
	 *
	 * @since 1.0.0
	 *
	 * @param array $question Raw question data.
	 * @return array Normalized question data.
	 */
	private function normalize_question_fields( $question ) {
		if ( ! is_array( $question ) ) {
			return $question;
		}

		// Normalize stem field
		if ( ! isset( $question['stem'] ) ) {
			if ( isset( $question['question'] ) ) {
				$question['stem'] = $question['question'];
			} elseif ( isset( $question['text'] ) ) {
				$question['stem'] = $question['text'];
			} elseif ( isset( $question['prompt'] ) ) {
				$question['stem'] = $question['prompt'];
			}
		}

		// Normalize type field
		if ( isset( $question['type'] ) ) {
			$type_map = [
				'multiple_choice' => 'mc',
				'multiple-choice' => 'mc',
				'multiplechoice'  => 'mc',
				'single_choice'   => 'mc',
				'multiple_answer' => 'ma',
				'multiple-answer' => 'ma',
				'multipleanswer'  => 'ma',
				'multi_select'    => 'ma',
				'true_false'      => 'tf',
				'true-false'      => 'tf',
				'truefalse'       => 'tf',
				'boolean'         => 'tf',
			];

			$normalized_type = strtolower( $question['type'] );
			if ( isset( $type_map[ $normalized_type ] ) ) {
				$question['type'] = $type_map[ $normalized_type ];
			}
		}

		// Normalize answers field
		if ( ! isset( $question['answers'] ) ) {
			if ( isset( $question['options'] ) ) {
				$question['answers'] = $question['options'];
			} elseif ( isset( $question['choices'] ) ) {
				$question['answers'] = $question['choices'];
			}
		}

		// Normalize answer structure
		if ( isset( $question['answers'] ) && is_array( $question['answers'] ) ) {
			$normalized_answers = [];
			foreach ( $question['answers'] as $answer ) {
				if ( is_string( $answer ) ) {
					// Simple string answer (shouldn't happen but handle it)
					$normalized_answers[] = [
						'text'       => $answer,
						'is_correct' => false,
						'feedback'   => '',
					];
				} elseif ( is_array( $answer ) ) {
					$norm_answer = [];

					// Normalize text
					if ( isset( $answer['text'] ) ) {
						$norm_answer['text'] = $answer['text'];
					} elseif ( isset( $answer['answer'] ) ) {
						$norm_answer['text'] = $answer['answer'];
					} elseif ( isset( $answer['content'] ) ) {
						$norm_answer['text'] = $answer['content'];
					} elseif ( isset( $answer['option'] ) ) {
						$norm_answer['text'] = $answer['option'];
					}

					// Normalize is_correct
					if ( isset( $answer['is_correct'] ) ) {
						$norm_answer['is_correct'] = (bool) $answer['is_correct'];
					} elseif ( isset( $answer['correct'] ) ) {
						$norm_answer['is_correct'] = (bool) $answer['correct'];
					} elseif ( isset( $answer['isCorrect'] ) ) {
						$norm_answer['is_correct'] = (bool) $answer['isCorrect'];
					} else {
						$norm_answer['is_correct'] = false;
					}

					// Normalize feedback
					if ( isset( $answer['feedback'] ) ) {
						$norm_answer['feedback'] = $answer['feedback'];
					} elseif ( isset( $answer['explanation'] ) ) {
						$norm_answer['feedback'] = $answer['explanation'];
					} else {
						$norm_answer['feedback'] = '';
					}

					if ( isset( $norm_answer['text'] ) ) {
						$normalized_answers[] = $norm_answer;
					}
				}
			}
			$question['answers'] = $normalized_answers;
		}

		// Normalize feedback fields
		if ( ! isset( $question['feedback_correct'] ) ) {
			if ( isset( $question['correct_feedback'] ) ) {
				$question['feedback_correct'] = $question['correct_feedback'];
			} elseif ( isset( $question['feedbackCorrect'] ) ) {
				$question['feedback_correct'] = $question['feedbackCorrect'];
			}
		}

		if ( ! isset( $question['feedback_incorrect'] ) ) {
			if ( isset( $question['incorrect_feedback'] ) ) {
				$question['feedback_incorrect'] = $question['incorrect_feedback'];
			} elseif ( isset( $question['feedbackIncorrect'] ) ) {
				$question['feedback_incorrect'] = $question['feedbackIncorrect'];
			} elseif ( isset( $question['explanation'] ) ) {
				$question['feedback_incorrect'] = $question['explanation'];
			}
		}

		return $question;
	}

	/**
	 * Get last validation errors
	 *
	 * Returns validation errors from the last validation run.
	 *
	 * @since 1.0.0
	 *
	 * @return array Validation errors.
	 */
	public function get_last_validation_errors() {
		return $this->last_validation_errors;
	}

	/**
	 * Validate single question
	 *
	 * Validates and normalizes a single question structure.
	 *
	 * @since 1.0.0
	 * @since 3.2.0 Only a blank answer is dropped: an answer reading "0" is kept.
	 *
	 * @param array $question Question data.
	 * @param int   $index    Question index for error messages.
	 * @return array|WP_Error Normalized question or WP_Error.
	 */
	private function validate_single_question( $question, $index ) {
		// Check required fields
		$required = [ 'type', 'stem', 'answers' ];
		foreach ( $required as $field ) {
			if ( empty( $question[ $field ] ) ) {
				return new WP_Error(
					'ppq_missing_field',
					sprintf(
						/* translators: 1: question number, 2: field name */
						__( 'Question %1$d is missing required field: %2$s', 'pressprimer-quiz' ),
						$index + 1,
						$field
					)
				);
			}
		}

		// Validate type
		$valid_types = [ 'mc', 'ma', 'tf' ];
		$type        = strtolower( $question['type'] );
		if ( ! in_array( $type, $valid_types, true ) ) {
			return new WP_Error(
				'ppq_invalid_type',
				sprintf(
					/* translators: %d: question number */
					__( 'Question %d has an invalid type.', 'pressprimer-quiz' ),
					$index + 1
				)
			);
		}

		// Validate answers
		if ( ! is_array( $question['answers'] ) || count( $question['answers'] ) < 2 ) {
			return new WP_Error(
				'ppq_invalid_answers',
				sprintf(
					/* translators: %d: question number */
					__( 'Question %d must have at least 2 answers.', 'pressprimer-quiz' ),
					$index + 1
				)
			);
		}

		// Count correct answers
		$correct_count = 0;
		foreach ( $question['answers'] as $answer ) {
			if ( ! empty( $answer['is_correct'] ) ) {
				++$correct_count;
			}
		}

		// Validate correct answer count based on type
		if ( 'mc' === $type || 'tf' === $type ) {
			if ( 1 !== $correct_count ) {
				return new WP_Error(
					'ppq_incorrect_count',
					sprintf(
						/* translators: %d: question number */
						__( 'Question %d must have exactly one correct answer.', 'pressprimer-quiz' ),
						$index + 1
					)
				);
			}
		} elseif ( 'ma' === $type ) {
			if ( $correct_count < 1 ) {
				return new WP_Error(
					'ppq_no_correct',
					sprintf(
						/* translators: %d: question number */
						__( 'Question %d must have at least one correct answer.', 'pressprimer-quiz' ),
						$index + 1
					)
				);
			}
		}

		// Normalize the question structure
		$normalized = [
			'type'               => $type,
			'difficulty'         => isset( $question['difficulty'] ) ? strtolower( $question['difficulty'] ) : 'medium',
			'stem'               => sanitize_textarea_field( $question['stem'] ),
			'answers'            => [],
			'feedback_correct'   => isset( $question['feedback_correct'] ) ? sanitize_textarea_field( $question['feedback_correct'] ) : '',
			'feedback_incorrect' => isset( $question['feedback_incorrect'] ) ? sanitize_textarea_field( $question['feedback_incorrect'] ) : '',
		];

		// Normalize answers. An answer is dropped only when it is blank: "0" is an
		// answer (empty() would drop it).
		foreach ( $question['answers'] as $answer ) {
			$answer_text = isset( $answer['text'] ) && is_scalar( $answer['text'] ) ? trim( (string) $answer['text'] ) : '';
			if ( '' === $answer_text ) {
				continue;
			}

			$normalized['answers'][] = [
				'text'       => sanitize_textarea_field( $answer_text ),
				'is_correct' => ! empty( $answer['is_correct'] ),
				'feedback'   => isset( $answer['feedback'] ) ? sanitize_textarea_field( $answer['feedback'] ) : '',
			];
		}

		// Validate difficulty (including expert)
		$valid_difficulties = [ 'easy', 'medium', 'hard', 'expert' ];
		if ( ! in_array( $normalized['difficulty'], $valid_difficulties, true ) ) {
			$normalized['difficulty'] = 'medium';
		}

		return $normalized;
	}

	/**
	 * Get last token usage
	 *
	 * Returns token usage information from the last API call.
	 *
	 * @since 1.0.0
	 *
	 * @return array Token usage data.
	 */
	public function get_last_token_usage() {
		return $this->last_token_usage;
	}

	/**
	 * Get last response
	 *
	 * Returns the full response from the last API call.
	 *
	 * @since 1.0.0
	 *
	 * @return array Last API response.
	 */
	public function get_last_response() {
		return $this->last_response;
	}

	/**
	 * Get API key status
	 *
	 * Returns the configuration status of a provider's site-level API key.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $user_id  Deprecated user id, OR a provider id string.
	 * @param string     $provider Provider id (defaults to the active provider).
	 * @return array Status information.
	 */
	public static function get_api_key_status( $user_id = null, $provider = '' ) {
		// Back-compat: callers historically passed a user id (now ignored). Allow
		// passing the provider id as the first argument too.
		if ( '' === $provider && is_string( $user_id ) && '' !== $user_id ) {
			$provider = $user_id;
		}

		$api_key = self::get_api_key_for_provider( ( '' !== $provider ) ? $provider : null );

		if ( empty( $api_key ) ) {
			return [
				'configured' => false,
				'valid'      => false,
				'message'    => __( 'API key not configured.', 'pressprimer-quiz' ),
			];
		}

		// Key is configured, masked for display.
		$masked = substr( $api_key, 0, 7 ) . '...' . substr( $api_key, -4 );

		return [
			'configured' => true,
			'valid'      => null, // We don't validate on every status check for performance
			'message'    => sprintf(
				/* translators: %s: masked API key */
				__( 'API key configured: %s', 'pressprimer-quiz' ),
				$masked
			),
			'masked_key' => $masked,
		];
	}

	/**
	 * Get the registered providers as an id => label map.
	 *
	 * For building the Settings provider selector without exposing instances.
	 *
	 * @since 3.0.0
	 *
	 * @return array<string,string> Provider id => label.
	 */
	public static function get_provider_labels() {
		$labels = [];

		foreach ( self::get_providers() as $id => $provider ) {
			$labels[ $id ] = $provider->get_label();
		}

		return $labels;
	}

	/**
	 * Get the site-level Anthropic API key.
	 *
	 * @since 3.0.0
	 *
	 * @param int|null $user_id User ID (retained for signature compatibility).
	 * @return string Decrypted API key, or '' when none.
	 */
	public static function get_anthropic_api_key( $user_id = null ) {
		return self::get_api_key_for_provider( 'anthropic', $user_id );
	}

	/**
	 * Get the site-level API key for a provider.
	 *
	 * Reads the encrypted per-provider site option. For backward compatibility
	 * with pre-3.0 installs that stored a key in the first admin's user meta, a
	 * legacy key is used as a fallback and best-effort promoted to the site
	 * option on read (so it works even if the promotion write fails).
	 *
	 * @since 3.0.0
	 *
	 * @param string|null $provider Provider id (defaults to the active provider).
	 * @param int|null    $user_id  User ID (retained for signature compatibility).
	 * @return string Decrypted API key, or '' when none.
	 */
	public static function get_api_key_for_provider( $provider = null, $user_id = null ) {
		$provider = ( is_string( $provider ) && '' !== $provider ) ? $provider : self::resolve_provider_id( $user_id );
		$provider = sanitize_key( $provider );

		$option   = 'pressprimer_quiz_site_' . $provider . '_api_key';
		$site_key = get_option( $option, '' );

		if ( ! empty( $site_key ) ) {
			$decrypted = PressPrimer_Quiz_Helpers::decrypt( $site_key );

			if ( ! is_wp_error( $decrypted ) && ! empty( $decrypted ) ) {
				return $decrypted;
			}
		}

		// Legacy fallback: a key stored in the first admin's user meta (pre-3.0).
		// Promote it to the site option on read (best-effort); if the write
		// fails, the decrypted fallback value is still returned.
		$admin_users = get_users(
			[
				'role'   => 'administrator',
				'number' => 1,
			]
		);

		if ( ! empty( $admin_users ) ) {
			$encrypted = get_user_meta( $admin_users[0]->ID, 'pressprimer_quiz_' . $provider . '_api_key', true );

			if ( ! empty( $encrypted ) ) {
				$decrypted = PressPrimer_Quiz_Helpers::decrypt( $encrypted );

				if ( ! is_wp_error( $decrypted ) && ! empty( $decrypted ) ) {
					update_option( $option, $encrypted );
					return $decrypted;
				}
			}
		}

		return '';
	}

	/**
	 * Estimate token count
	 *
	 * Provides a rough estimate of tokens for content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Content to estimate.
	 * @return int Estimated token count.
	 */
	public static function estimate_tokens( $content ) {
		// Rough estimation: ~4 characters per token for English
		return (int) ceil( mb_strlen( $content ) / 4 );
	}

	/**
	 * Prepare content for generation
	 *
	 * Prepares and validates content from various sources for AI generation.
	 * Handles text, extracted PDF content, and extracted Word content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content      Raw content to prepare.
	 * @param string $content_type Type of content ('text', 'pdf', 'docx').
	 * @return string|WP_Error Prepared content or WP_Error.
	 */
	public function prepare_content( $content, $content_type = 'text' ) {
		if ( empty( $content ) ) {
			return new WP_Error(
				'ppq_empty_content',
				__( 'No content provided for question generation.', 'pressprimer-quiz' )
			);
		}

		// Clean content based on type
		switch ( $content_type ) {
			case 'pdf':
				$content = $this->clean_pdf_content( $content );
				break;

			case 'docx':
				$content = $this->clean_docx_content( $content );
				break;

			case 'text':
			default:
				$content = $this->sanitize_content( $content );
				break;
		}

		// Check minimum content length
		$min_length = 100; // Minimum characters for meaningful generation
		if ( mb_strlen( $content ) < $min_length ) {
			return new WP_Error(
				'ppq_content_too_short',
				sprintf(
					/* translators: %d: minimum character count */
					__( 'Content is too short for question generation. Please provide at least %d characters.', 'pressprimer-quiz' ),
					$min_length
				)
			);
		}

		// Check if content appears to be meaningful text
		if ( ! $this->is_meaningful_content( $content ) ) {
			return new WP_Error(
				'ppq_invalid_content',
				__( 'The provided content does not appear to contain meaningful text for question generation.', 'pressprimer-quiz' )
			);
		}

		// Truncate if exceeds maximum
		$was_truncated = false;
		if ( mb_strlen( $content ) > self::MAX_CONTENT_LENGTH ) {
			$content       = mb_substr( $content, 0, self::MAX_CONTENT_LENGTH );
			$was_truncated = true;

			// Try to truncate at a sentence boundary
			$last_period = mb_strrpos( $content, '.' );
			if ( $last_period !== false && $last_period > self::MAX_CONTENT_LENGTH * 0.9 ) {
				$content = mb_substr( $content, 0, $last_period + 1 );
			}
		}

		// Return content with truncation flag
		return [
			'content'        => $content,
			'was_truncated'  => $was_truncated,
			'char_count'     => mb_strlen( $content ),
			'token_estimate' => self::estimate_tokens( $content ),
		];
	}

	/**
	 * Clean PDF content
	 *
	 * Cleans text extracted from PDF files.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Raw PDF text.
	 * @return string Cleaned content.
	 */
	private function clean_pdf_content( $content ) {
		// Remove common PDF artifacts
		$content = preg_replace( '/\f/', "\n\n", $content ); // Form feeds to paragraphs
		$content = preg_replace( '/[^\S\n]+/', ' ', $content ); // Multiple spaces to single
		$content = preg_replace( '/\n{3,}/', "\n\n", $content ); // Multiple newlines to double

		// Remove page numbers that stand alone on a line
		$content = preg_replace( '/^\s*\d+\s*$/m', '', $content );

		// Remove common header/footer patterns (page X of Y)
		$content = preg_replace( '/page\s+\d+\s+(of|\/)\s+\d+/i', '', $content );

		// Clean up hyphenation at line breaks
		$content = preg_replace( '/(\w)-\n(\w)/', '$1$2', $content );

		return $this->sanitize_content( $content );
	}

	/**
	 * Clean DOCX content
	 *
	 * Cleans text extracted from Word documents.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Raw DOCX text.
	 * @return string Cleaned content.
	 */
	private function clean_docx_content( $content ) {
		// Remove multiple spaces
		$content = preg_replace( '/[^\S\n]+/', ' ', $content );

		// Normalize line breaks
		$content = preg_replace( '/\r\n?/', "\n", $content );
		$content = preg_replace( '/\n{3,}/', "\n\n", $content );

		// Remove empty lines with only whitespace
		$content = preg_replace( '/^\s+$/m', '', $content );

		return $this->sanitize_content( $content );
	}

	/**
	 * Check if content is meaningful
	 *
	 * Validates that content contains meaningful text for question generation.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Content to check.
	 * @return bool True if content appears meaningful.
	 */
	private function is_meaningful_content( $content ) {
		// Check word count
		$words = str_word_count( $content );
		if ( $words < 20 ) {
			return false;
		}

		// Check ratio of letters to total characters
		$letters = preg_match_all( '/[a-zA-Z]/', $content );
		$total   = mb_strlen( $content );

		if ( $total > 0 && ( $letters / $total ) < 0.5 ) {
			return false;
		}

		// Check for repetitive content (might be corrupted)
		$lines = explode( "\n", $content );
		if ( count( $lines ) > 10 ) {
			$unique_lines = array_unique( $lines );
			if ( count( $unique_lines ) < count( $lines ) * 0.5 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Generate questions from prepared content
	 *
	 * Convenience method that prepares content and generates questions in one call.
	 * Returns comprehensive metadata including content info, token usage, and validation results.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content      Raw content.
	 * @param string $content_type Content type ('text', 'pdf', 'docx').
	 * @param array  $params       Generation parameters.
	 * @return array|WP_Error Generated questions with metadata or WP_Error.
	 */
	public function generate_from_content( $content, $content_type, $params = [] ) {
		// Prepare the content
		$prepared = $this->prepare_content( $content, $content_type );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		// Generate questions
		$result = $this->generate_questions( $prepared['content'], $params );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Build comprehensive response
		$response = [
			'questions'    => isset( $result['questions'] ) ? $result['questions'] : $result,
			'content_info' => [
				'was_truncated'  => $prepared['was_truncated'],
				'char_count'     => $prepared['char_count'],
				'token_estimate' => $prepared['token_estimate'],
			],
			'token_usage'  => $this->get_last_token_usage(),
		];

		// Add validation metadata if available
		if ( isset( $result['valid_count'] ) ) {
			$response['validation'] = [
				'total_generated'   => isset( $result['total_generated'] ) ? $result['total_generated'] : count( $response['questions'] ),
				'valid_count'       => $result['valid_count'],
				'invalid_count'     => $result['invalid_count'],
				'partial_success'   => $result['partial_success'],
				'validation_errors' => isset( $result['validation_errors'] ) ? $result['validation_errors'] : [],
			];
		}

		return $response;
	}

	/**
	 * Get generation estimate
	 *
	 * Provides an estimate of the generation request before making the API call.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Content to generate from.
	 * @param array  $params  Generation parameters.
	 * @return array Estimation data.
	 */
	public static function get_generation_estimate( $content, $params = [] ) {
		$content_length = mb_strlen( $content );
		$content_tokens = self::estimate_tokens( $content );

		// Estimate prompt tokens (system prompt + content)
		$prompt_tokens = $content_tokens + 1500; // ~1500 tokens for system prompt with examples

		// Estimate completion tokens based on question count
		$count             = isset( $params['count'] ) ? absint( $params['count'] ) : 5;
		$completion_tokens = $count * 200; // ~200 tokens per question

		$total_tokens = $prompt_tokens + $completion_tokens;

		// Will content be truncated?
		$will_truncate = $content_length > self::MAX_CONTENT_LENGTH;

		return [
			'content_length'    => $content_length,
			'will_truncate'     => $will_truncate,
			'truncated_length'  => $will_truncate ? self::MAX_CONTENT_LENGTH : $content_length,
			'prompt_tokens'     => $prompt_tokens,
			'completion_tokens' => $completion_tokens,
			'total_tokens'      => $total_tokens,
			'question_count'    => $count,
		];
	}
}
