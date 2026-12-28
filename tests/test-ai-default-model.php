<?php
/**
 * AI Default Model Tests
 *
 * With no model chosen in Settings, requests use the newest model of the
 * provider's default line that the site's key can use: the newest Sonnet for
 * Anthropic, the newest model of the standard GPT tier for OpenAI.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.3
 */

use PHPUnit\Framework\TestCase;

/**
 * The providers' pick_default_model().
 */
class PressPrimer_Quiz_AI_Default_Model_Test extends TestCase {

	/**
	 * Load the provider classes (their file names don't follow the autoloader's map).
	 */
	public static function setUpBeforeClass(): void {
		$dir = PRESSPRIMER_QUIZ_PLUGIN_PATH . 'includes/services/ai/';

		require_once $dir . 'interface-ppq-ai-provider.php';
		require_once $dir . 'class-ppq-ai-provider-openai.php';
		require_once $dir . 'class-ppq-ai-provider-anthropic.php';
	}

	/**
	 * OpenAI: the newest model of the first default tier the list has.
	 *
	 * @dataProvider openai_lists
	 *
	 * @param array  $ids      Model ids.
	 * @param string $expected Expected default.
	 */
	public function test_openai_default( array $ids, string $expected ) {
		$provider = new PressPrimer_Quiz_AI_Provider_OpenAI();

		$this->assertSame( $expected, $provider->pick_default_model( $ids ) );
	}

	/**
	 * OpenAI model lists.
	 *
	 * @return array
	 */
	public function openai_lists(): array {
		return array(
			'newest terra'             => array( array( 'gpt-5.4-mini', 'gpt-6-luna', 'gpt-5.6-terra', 'gpt-6.1-terra', 'gpt-6.2-sol', 'gpt-6.3-astra' ), 'gpt-6.1-terra' ),
			'a later release'          => array( array( 'gpt-6.1-terra', 'gpt-7-terra', 'gpt-6.4-terra' ), 'gpt-7-terra' ),
			'two-digit versions'       => array( array( 'gpt-9.2-terra', 'gpt-10-terra', 'gpt-9.10-terra' ), 'gpt-10-terra' ),
			'no terra: mini'           => array( array( 'gpt-5.2-mini', 'gpt-5.4-mini', 'gpt-6.2-sol' ), 'gpt-5.4-mini' ),
			'no terra or mini: sol'    => array( array( 'gpt-6.1-sol', 'gpt-6.2-sol', 'gpt-6.3-astra' ), 'gpt-6.2-sol' ),
			'dated ids are left out'   => array( array( 'gpt-6.1-terra-2026-09-01', 'gpt-6-terra' ), 'gpt-6-terra' ),
			'other names are left out' => array( array( 'gpt-6.3-astra', 'gpt-6-luna', 'gpt-5.3-codex-mini', 'o3' ), '' ),
			'empty list'               => array( array(), '' ),
		);
	}

	/**
	 * Anthropic: the newest Sonnet model in the list.
	 *
	 * @dataProvider anthropic_lists
	 *
	 * @param array  $ids      Model ids.
	 * @param string $expected Expected default.
	 */
	public function test_anthropic_default( array $ids, string $expected ) {
		$provider = new PressPrimer_Quiz_AI_Provider_Anthropic();

		$this->assertSame( $expected, $provider->pick_default_model( $ids ) );
	}

	/**
	 * Anthropic model lists.
	 *
	 * @return array
	 */
	public function anthropic_lists(): array {
		return array(
			'newest sonnet'               => array( array( 'claude-fable-5-2', 'claude-opus-5-6', 'claude-sonnet-5-5', 'claude-sonnet-5-6', 'claude-sonnet-5', 'claude-sonnet-4-6' ), 'claude-sonnet-5-6' ),
			'a later release'             => array( array( 'claude-sonnet-5-6', 'claude-sonnet-6', 'claude-opus-6-1' ), 'claude-sonnet-6' ),
			'two-digit versions'          => array( array( 'claude-sonnet-5-9', 'claude-sonnet-5-10' ), 'claude-sonnet-5-10' ),
			'a date is not a version'     => array( array( 'claude-sonnet-4-20250514', 'claude-sonnet-4-6' ), 'claude-sonnet-4-6' ),
			'dated id of a newer version' => array( array( 'claude-sonnet-4-6', 'claude-sonnet-5-20260301' ), 'claude-sonnet-5-20260301' ),
			'no sonnet'                   => array( array( 'claude-opus-5-6', 'claude-haiku-5-5', 'claude-3-5-sonnet-20241022' ), '' ),
			'empty list'                  => array( array(), '' ),
		);
	}

	/**
	 * The built-in defaults are models of the default lines.
	 */
	public function test_built_in_defaults_are_of_the_default_lines() {
		$openai    = new PressPrimer_Quiz_AI_Provider_OpenAI();
		$anthropic = new PressPrimer_Quiz_AI_Provider_Anthropic();

		$this->assertSame( $openai->get_default_model(), $openai->pick_default_model( array( $openai->get_default_model() ) ) );
		$this->assertSame( $anthropic->get_default_model(), $anthropic->pick_default_model( array( $anthropic->get_default_model() ) ) );
	}
}
