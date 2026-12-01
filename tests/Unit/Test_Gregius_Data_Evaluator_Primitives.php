<?php

use Brain\Monkey;

require_once __DIR__ . '/../../includes/rag/class-gregius-data-rag-service.php';

/**
 * Evaluator primitive unit tests (GD-1).
 *
 * Exercises the pure question-building, config-validation, and answer-
 * interpretation helpers of Gregius_Data_RAG_Service without a WordPress
 * environment (the class is instantiated without its constructor).
 */
class Test_Gregius_Data_Evaluator_Primitives extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		gregius_data_test_stub_common_functions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function new_rag_service() {
		$reflection = new ReflectionClass( Gregius_Data_RAG_Service::class );

		return $reflection->newInstanceWithoutConstructor();
	}

	private function invoke_private( $instance, $method, array $args = array() ) {
		$reflection = new ReflectionMethod( get_class( $instance ), $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $instance, $args );
	}

	public function test_default_noul_question_matches_golden_fixture() {
		$rag = $this->new_rag_service();

		$questions = $this->invoke_private(
			$rag,
			'build_evaluation_questions',
			array( 'Test instructions', null, null )
		);

		$expected = array(
			'sufficient' => array(
				'type'         => 'noul',
				'instructions' => 'Test instructions',
				'criteria'     => array(
					'true'  => 'The retrieved context contains enough relevant information to answer the user\'s question.',
					'false' => 'The retrieved context is missing key information needed to answer the user\'s question.',
				),
			),
		);

		$this->assertSame( $expected, $questions );
	}

	public function test_noul_question_with_custom_criteria() {
		$rag = $this->new_rag_service();

		$questions = $this->invoke_private(
			$rag,
			'build_evaluation_questions',
			array(
				'Check the context',
				'noul',
				array(
					'true'  => 'It is complete.',
					'false' => 'It is not complete.',
				),
			)
		);

		$this->assertSame( 'noul', $questions['sufficient']['type'] );
		$this->assertSame( 'Check the context', $questions['sufficient']['instructions'] );
		$this->assertSame( 'It is complete.', $questions['sufficient']['criteria']['true'] );
		$this->assertSame( 'It is not complete.', $questions['sufficient']['criteria']['false'] );
	}

	public function test_noul_question_without_criteria_uses_default() {
		$rag = $this->new_rag_service();

		$questions = $this->invoke_private(
			$rag,
			'build_evaluation_questions',
			array( 'Check', 'noul', null )
		);

		$this->assertSame( 'noul', $questions['sufficient']['type'] );
		$this->assertSame( 'The retrieved context contains enough relevant information to answer the user\'s question.', $questions['sufficient']['criteria']['true'] );
	}

	public function test_choice_question_forwarded_verbatim() {
		$rag = $this->new_rag_service();

		$criteria = array(
			'satisfied' => 'Fully answers.',
			'partial'   => 'Partially answers.',
			'missing'   => 'Does not answer.',
		);

		$questions = $this->invoke_private(
			$rag,
			'build_evaluation_questions',
			array( 'Grade this', 'choice', $criteria )
		);

		$this->assertSame( 'choice', $questions['sufficient']['type'] );
		$this->assertSame( 'Grade this', $questions['sufficient']['instructions'] );
		$this->assertSame( $criteria, $questions['sufficient']['criteria'] );
	}

	public function test_score_question_preserves_level_order() {
		$rag = $this->new_rag_service();

		$criteria = array( 'poor', 'fair', 'good', 'excellent' );

		$questions = $this->invoke_private(
			$rag,
			'build_evaluation_questions',
			array( 'Score this', 'score', $criteria )
		);

		$this->assertSame( 'score', $questions['sufficient']['type'] );
		$this->assertSame( $criteria, $questions['sufficient']['criteria'] );
	}

	public function test_noul_verdict_threshold_mapping() {
		$rag = $this->new_rag_service();

		$result    = array(
			'answers' => array(
				'sufficient' => array(
					'type' => 'noul',
					'noul' => 0.8,
				),
			),
			'usage'   => array( 'input_tokens' => 3 ),
			'model'   => 'jev',
		);
		$evaluator = array( 'model' => 'jev' );

		$correct = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $result['answers']['sufficient'], null, 0.5, null, null, $result, $evaluator ) );
		$this->assertSame( 'correct', $correct['verdict'] );
		$this->assertSame( 0.8, $correct['score'] );

		$low_answer   = array(
			'type' => 'noul',
			'noul' => 0.3,
		);
		$insufficient = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $low_answer, null, 0.5, null, null, $result, $evaluator ) );
		$this->assertSame( 'insufficient', $insufficient['verdict'] );
		$this->assertSame( 0.3, $insufficient['score'] );
	}

	public function test_choice_verdict_mapping() {
		$rag = $this->new_rag_service();

		$criteria    = array(
			'satisfied' => 'x',
			'partial'   => 'y',
			'missing'   => 'z',
		);
		$sufficiency = array( 'option' => 'satisfied' );
		$result      = array(
			'usage' => array(),
			'model' => 'jev',
		);
		$evaluator   = array( 'model' => 'jev' );

		$designated = array(
			'type'          => 'choice',
			'choice'        => 'satisfied',
			'confidence'    => 0.9,
			'probabilities' => array(
				'satisfied' => 0.9,
				'partial'   => 0.07,
				'missing'   => 0.03,
			),
		);
		$verdict    = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $designated, 'choice', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'correct', $verdict['verdict'] );
		$this->assertSame( 0.9, $verdict['score'] );

		$partial = array(
			'type'          => 'choice',
			'choice'        => 'partial',
			'confidence'    => 0.6,
			'probabilities' => array(
				'satisfied' => 0.2,
				'partial'   => 0.6,
				'missing'   => 0.2,
			),
		);
		$verdict = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $partial, 'choice', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'insufficient', $verdict['verdict'] );
		$this->assertSame( 0.6, $verdict['score'] );

		$missing = array(
			'type'          => 'choice',
			'choice'        => 'missing',
			'confidence'    => 0.5,
			'probabilities' => array(
				'satisfied' => 0.1,
				'partial'   => 0.4,
				'missing'   => 0.5,
			),
		);
		$verdict = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $missing, 'choice', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'insufficient', $verdict['verdict'] );
	}

	public function test_score_verdict_mapping_with_fractional_boundary() {
		$rag = $this->new_rag_service();

		$criteria    = array( 'l0', 'l1', 'l2', 'l3' );
		$sufficiency = array( 'level' => 2 );
		$result      = array(
			'usage' => array(),
			'model' => 'jev',
		);
		$evaluator   = array( 'model' => 'jev' );

		$above   = array(
			'type'       => 'score',
			'score'      => 2.4,
			'confidence' => 0.8,
		);
		$verdict = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $above, 'score', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'correct', $verdict['verdict'] );
		$this->assertSame( 2.4, $verdict['score'] );

		$below   = array(
			'type'       => 'score',
			'score'      => 1.5,
			'confidence' => 0.7,
		);
		$verdict = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $below, 'score', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'insufficient', $verdict['verdict'] );
		$this->assertSame( 1.5, $verdict['score'] );
	}

	public function test_choice_config_validation() {
		$rag = $this->new_rag_service();

		// Empty criteria.
		$this->assertSame( 'invalid_choice_criteria', $this->invoke_private( $rag, 'evaluation_config_error', array( 'choice', array(), array( 'option' => 'a' ) ) ) );
		// List criteria (not a map).
		$this->assertSame( 'invalid_choice_criteria', $this->invoke_private( $rag, 'evaluation_config_error', array( 'choice', array( 'a', 'b' ), array( 'option' => 'a' ) ) ) );
		// Sufficient option missing.
		$this->assertSame(
			'invalid_choice_sufficiency',
			$this->invoke_private(
				$rag,
				'evaluation_config_error',
				array(
					'choice',
					array(
						'a' => 'x',
						'b' => 'y',
					),
					null,
				)
			)
		);
		// Sufficient option not a key.
		$this->assertSame( 'invalid_choice_sufficiency', $this->invoke_private( $rag, 'evaluation_config_error', array( 'choice', array( 'a' => 'x' ), array( 'option' => 'zzz' ) ) ) );
		// More than 255 options.
		$criteria = array();
		for ( $i = 0; $i < 256; $i++ ) {
			$criteria[ 'opt' . $i ] = 'd';
		}
		$this->assertSame( 'too_many_choice_options', $this->invoke_private( $rag, 'evaluation_config_error', array( 'choice', $criteria, array( 'option' => 'opt0' ) ) ) );
		// Valid.
		$this->assertSame(
			'',
			$this->invoke_private(
				$rag,
				'evaluation_config_error',
				array(
					'choice',
					array(
						'a' => 'x',
						'b' => 'y',
					),
					array( 'option' => 'a' ),
				)
			)
		);
	}

	public function test_score_config_validation() {
		$rag = $this->new_rag_service();

		// Too few levels.
		$this->assertSame( 'invalid_score_criteria', $this->invoke_private( $rag, 'evaluation_config_error', array( 'score', array( 'only' ), array( 'level' => 0 ) ) ) );
		// Too many levels.
		$levels = array_fill( 0, 11, 'x' );
		$this->assertSame( 'invalid_score_criteria', $this->invoke_private( $rag, 'evaluation_config_error', array( 'score', $levels, array( 'level' => 0 ) ) ) );
		// Level out of range.
		$this->assertSame( 'invalid_score_sufficiency', $this->invoke_private( $rag, 'evaluation_config_error', array( 'score', array( 'a', 'b', 'c' ), array( 'level' => 3 ) ) ) );
		// Missing level.
		$this->assertSame( 'invalid_score_sufficiency', $this->invoke_private( $rag, 'evaluation_config_error', array( 'score', array( 'a', 'b', 'c' ), null ) ) );
		// Valid.
		$this->assertSame( '', $this->invoke_private( $rag, 'evaluation_config_error', array( 'score', array( 'a', 'b', 'c' ), array( 'level' => 2 ) ) ) );
	}

	public function test_noul_config_validation() {
		$rag = $this->new_rag_service();

		// Criteria absent -> valid.
		$this->assertSame( '', $this->invoke_private( $rag, 'evaluation_config_error', array( 'noul', null, null ) ) );
		// Valid criteria -> valid.
		$this->assertSame(
			'',
			$this->invoke_private(
				$rag,
				'evaluation_config_error',
				array(
					'noul',
					array(
						'true'  => 'y',
						'false' => 'n',
					),
					null,
				)
			)
		);
		// Malformed criteria -> invalid.
		$this->assertSame( 'invalid_noul_criteria', $this->invoke_private( $rag, 'evaluation_config_error', array( 'noul', array( 'yes' => 'y' ), null ) ) );
	}

	public function test_missing_answer_key_returns_error() {
		$rag         = $this->new_rag_service();
		$result      = array(
			'usage' => array(),
			'model' => 'jev',
		);
		$evaluator   = array( 'model' => 'jev' );
		$sufficiency = array( 'option' => 'a' );
		$criteria    = array( 'a' => 'x' );

		$noul = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( array(), 'noul', 0.5, null, null, $result, $evaluator ) );
		$this->assertSame( 'error', $noul['verdict'] );
		$this->assertSame( 'missing_noul', $noul['reason'] );

		$choice = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( array(), 'choice', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'error', $choice['verdict'] );
		$this->assertSame( 'invalid_choice_answer', $choice['reason'] );

		$score = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( array(), 'score', 0.5, array( 'a', 'b' ), array( 'level' => 0 ), $result, $evaluator ) );
		$this->assertSame( 'error', $score['verdict'] );
		$this->assertSame( 'missing_score', $score['reason'] );
	}

	public function test_choice_answer_not_in_map_returns_error() {
		$rag         = $this->new_rag_service();
		$result      = array(
			'usage' => array(),
			'model' => 'jev',
		);
		$evaluator   = array( 'model' => 'jev' );
		$criteria    = array(
			'a' => 'x',
			'b' => 'y',
		);
		$sufficiency = array( 'option' => 'a' );

		$answer  = array(
			'type'          => 'choice',
			'choice'        => 'zzz',
			'confidence'    => 0.5,
			'probabilities' => array( 'zzz' => 0.5 ),
		);
		$verdict = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $answer, 'choice', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'error', $verdict['verdict'] );
		$this->assertSame( 'invalid_choice_answer', $verdict['reason'] );
	}

	public function test_score_answer_out_of_range_returns_error() {
		$rag         = $this->new_rag_service();
		$result      = array(
			'usage' => array(),
			'model' => 'jev',
		);
		$evaluator   = array( 'model' => 'jev' );
		$criteria    = array( 'a', 'b', 'c' );
		$sufficiency = array( 'level' => 1 );

		$answer  = array(
			'type'       => 'score',
			'score'      => 5.0,
			'confidence' => 0.5,
		);
		$verdict = $this->invoke_private( $rag, 'interpret_evaluation_answer', array( $answer, 'score', 0.5, $criteria, $sufficiency, $result, $evaluator ) );
		$this->assertSame( 'error', $verdict['verdict'] );
		$this->assertSame( 'invalid_score_answer', $verdict['reason'] );
	}
}
