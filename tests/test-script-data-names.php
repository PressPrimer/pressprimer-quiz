<?php
/**
 * Script Data Name Tests
 *
 * PHP hands data to a script under a global name (wp_localize_script), and the
 * script reads it as window.<name>. The two are plain strings in different
 * places, so a rename on one side breaks the script without any error: the
 * LearnDash Classic Editor quiz picker read window.ppqLearnDash while PHP
 * provided pressprimerQuizLearnDash, from 1.0.0 until 3.2.3.
 *
 * This reads the plugin's source and checks that every such name a script
 * reads is provided somewhere.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.3
 */

use PHPUnit\Framework\TestCase;

/**
 * Names read as window.<name> are provided.
 */
class PressPrimer_Quiz_Script_Data_Names_Test extends TestCase {

	/**
	 * Names read by the plugin's scripts that the plugin itself doesn't provide.
	 *
	 * @var array<string, string> Name => why it's allowed.
	 */
	const PROVIDED_ELSEWHERE = array(
		// The React editors now build questions; this script's markup is gone.
		'ppqAdmin'            => 'assets/js/question-builder.js is legacy and its form is no longer rendered',
		// The launcher's old name, mentioned in a comment only.
		'ppqLaunchOnboarding' => 'a comment in src/onboarding/index.js',
	);

	/**
	 * Names provided and names read, from the source.
	 *
	 * @return array{provided: array<string, true>, reads: array<string, string[]>}
	 */
	private function scan() {
		$root  = rtrim( PRESSPRIMER_QUIZ_PLUGIN_PATH, '/' );
		$files = array( $root . '/pressprimer-quiz.php' );

		foreach ( array( 'includes', 'src', 'blocks', 'assets/js' ) as $dir ) {
			if ( ! is_dir( $root . '/' . $dir ) ) {
				continue;
			}

			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS )
			);

			foreach ( $iterator as $file ) {
				$path = (string) $file;

				if ( preg_match( '/\.(php|jsx?)$/', $path ) && ! preg_match( '/\.min\.js$|\/build\/|\/vendor\//', $path ) ) {
					$files[] = $path;
				}
			}
		}

		$name     = '((?:ppq|pressprimer)[A-Za-z0-9_]*)';
		$provided = array();
		$reads    = array();

		foreach ( $files as $path ) {
			$source = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local source file.

			// Provided by PHP.
			if ( preg_match_all( '/wp_localize_script\(\s*[^,]+,\s*\'([A-Za-z0-9_]+)\'/', $source, $matches ) ) {
				$provided += array_fill_keys( $matches[1], true );
			}

			// Provided by a script: window.name = ..., or a top-level var/const.
			if ( preg_match_all( '/window\.' . $name . '\s*=(?!=)/i', $source, $matches ) ) {
				$provided += array_fill_keys( $matches[1], true );
			}
			if ( preg_match_all( '/\b(?:var|let|const)\s+' . $name . '\s*=/i', $source, $matches ) ) {
				$provided += array_fill_keys( $matches[1], true );
			}

			// Read by a script.
			if ( preg_match_all( '/window\.' . $name . '/i', $source, $matches ) ) {
				foreach ( array_unique( $matches[1] ) as $read ) {
					$reads[ $read ][] = substr( $path, strlen( $root ) + 1 );
				}
			}
		}

		return array(
			'provided' => $provided,
			'reads'    => $reads,
		);
	}

	/**
	 * Every name a script reads is provided.
	 */
	public function test_every_name_read_is_provided() {
		$scan    = $this->scan();
		$missing = array();

		foreach ( $scan['reads'] as $name => $paths ) {
			if ( isset( $scan['provided'][ $name ] ) || isset( self::PROVIDED_ELSEWHERE[ $name ] ) ) {
				continue;
			}

			$missing[] = 'window.' . $name . ' (read in ' . implode( ', ', $paths ) . ')';
		}

		$this->assertSame(
			array(),
			$missing,
			'These names are read by a script but never provided. Check for a rename on one side.'
		);
	}

	/**
	 * The scan sees the plugin's script data, so an empty result isn't a silent pass.
	 */
	public function test_scan_finds_the_known_names() {
		$scan = $this->scan();

		foreach ( array( 'pressprimerQuizLearnDash', 'pressPrimerQuizTutorLMSMetaBox', 'pressPrimerQuizLifterLMSMetaBox', 'pressPrimerQuizLearnPressMetaBox', 'pressprimerQuizAdmin' ) as $name ) {
			$this->assertArrayHasKey( $name, $scan['provided'], $name . ' should be provided.' );
			$this->assertArrayHasKey( $name, $scan['reads'], $name . ' should be read.' );
		}
	}

	/**
	 * The allowed names are still read, so the list doesn't keep stale entries.
	 */
	public function test_allowed_names_are_still_read() {
		$scan = $this->scan();

		foreach ( array_keys( self::PROVIDED_ELSEWHERE ) as $name ) {
			$this->assertArrayHasKey( $name, $scan['reads'], $name . ' is no longer read: remove it from PROVIDED_ELSEWHERE.' );
			$this->assertArrayNotHasKey( $name, $scan['provided'], $name . ' is now provided: remove it from PROVIDED_ELSEWHERE.' );
		}
	}
}
