<?php
/**
 * Score Band Feedback Tests
 *
 * Amendment A18: the score is rounded to a whole number before matching
 * bands, as the band editor says, so a score between two bands gets
 * feedback.
 *
 * @package PressPrimer_Quiz
 * @subpackage Tests
 * @since 3.2.0
 */

use PHPUnit\Framework\TestCase;

/**
 * Score band feedback test case.
 */
class Test_PressPrimer_Quiz_Band_Feedback extends TestCase {

	/**
	 * A quiz with the default bands (60–79, 80–100).
	 *
	 * @return PressPrimer_Quiz_Quiz
	 */
	private function quiz() {
		$quiz                     = new PressPrimer_Quiz_Quiz();
		$quiz->band_feedback_json = wp_json_encode(
			array(
				array(
					'min'     => 60,
					'max'     => 79,
					'message' => 'Good',
				),
				array(
					'min'     => 80,
					'max'     => 100,
					'message' => 'Great',
				),
			)
		);

		return $quiz;
	}

	/**
	 * Scores between two bands round half up to the nearer band.
	 */
	public function test_score_between_bands_rounds_half_up() {
		$quiz = $this->quiz();

		$this->assertSame( 'Great', $quiz->get_feedback_for_score( 79.5 ) );
		$this->assertSame( 'Good', $quiz->get_feedback_for_score( 79.4 ) );
		$this->assertSame( 'Great', $quiz->get_feedback_for_score( 79.9 ) );
	}

	/**
	 * Band edges and scores outside every band.
	 */
	public function test_band_edges() {
		$quiz = $this->quiz();

		$this->assertSame( 'Good', $quiz->get_feedback_for_score( 60.0 ) );
		$this->assertSame( 'Great', $quiz->get_feedback_for_score( 100.0 ) );
		$this->assertSame( 'Good', $quiz->get_feedback_for_score( 59.5 ), '59.5 rounds to 60' );
		$this->assertSame( '', $quiz->get_feedback_for_score( 59.4 ), 'Below every band' );
	}
}
