<?php
/**
 * Tier 3 Full WP — Evaluator primitive integration tests (GD-1).
 *
 * Exercises the retrieval-sufficiency evaluator end-to-end: the no-primitive
 * golden path, the fail-open guarantee, and the postmeta → resolver →
 * evaluator → verdict flow for choice and score primitives.
 */

/**
 * Stub provider whose evaluate() returns a canned result and records the
 * question map it received.
 */
class Gregius_Data_Test_Evaluator_Provider {
	public $result;

	public $wp_error = null;

	public $last_state = '';

	public $last_questions = array();

	public function evaluate( $state, $questions, $options = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $options mirrors the provider evaluate() signature.
		$this->last_state     = $state;
		$this->last_questions = $questions;

		if ( null !== $this->wp_error ) {
			return $this->wp_error;
		}

		return $this->result;
	}
}

class Test_Gregius_Data_Evaluator_Wp extends WP_UnitTestCase {

	private function make_provider( array $answer ) {
		$provider         = new Gregius_Data_Test_Evaluator_Provider();
		$provider->result = array(
			'answers' => array( 'sufficient' => $answer ),
			'model'   => 'jev-latest',
			'usage'   => array(
				'input_tokens'  => 5,
				'output_tokens' => 1,
			),
		);

		return $provider;
	}

	private function make_evaluator( $provider, array $extra = array() ) {
		return array_merge(
			array(
				'provider'     => $provider,
				'model'        => 'jev-latest',
				'api_key'      => 'test-key',
				'instructions' => 'Grade this context.',
			),
			$extra
		);
	}

	private function run_sufficiency( array $evaluator, array $chunks = array() ) {
		$rag        = new Gregius_Data_RAG_Service( 'default', 'hashingtf-murmur3-1024' );
		$reflection = new ReflectionMethod( Gregius_Data_RAG_Service::class, 'evaluate_retrieval_sufficiency' );
		$reflection->setAccessible( true );

		if ( empty( $chunks ) ) {
			$chunks = array( array( 'content' => 'Relevant context chunk.' ) );
		}

		return $reflection->invoke( $rag, 'test query', $chunks, $evaluator, array() );
	}

	public function test_no_primitive_emits_golden_noul_question() {
		$provider  = $this->make_provider(
			array(
				'type' => 'noul',
				'noul' => 0.8,
			)
		);
		$evaluator = $this->make_evaluator( $provider );

		$verdict = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'correct', $verdict['verdict'] );
		$this->assertSame( 0.8, $verdict['score'] );

		$this->assertSame(
			array(
				'sufficient' => array(
					'type'         => 'noul',
					'instructions' => 'Grade this context.',
					'criteria'     => array(
						'true'  => 'The retrieved context contains enough relevant information to answer the user\'s question.',
						'false' => 'The retrieved context is missing key information needed to answer the user\'s question.',
					),
				),
			),
			$provider->last_questions
		);
	}

	public function test_no_primitive_below_threshold_is_insufficient() {
		$provider  = $this->make_provider(
			array(
				'type' => 'noul',
				'noul' => 0.3,
			)
		);
		$evaluator = $this->make_evaluator( $provider );

		$verdict = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'insufficient', $verdict['verdict'] );
		$this->assertSame( 0.3, $verdict['score'] );
	}

	public function test_no_primitive_missing_noul_fails_open() {
		$provider  = $this->make_provider( array( 'type' => 'noul' ) );
		$evaluator = $this->make_evaluator( $provider );

		$verdict = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'error', $verdict['verdict'] );
		$this->assertSame( 'missing_noul', $verdict['reason'] );
		$this->assertNull( $verdict['score'] );
	}

	public function test_evaluator_wp_error_fails_open() {
		$provider           = new Gregius_Data_Test_Evaluator_Provider();
		$provider->wp_error = new WP_Error( 'gregius_data_typesafe_api_error', 'boom' );
		$evaluator          = $this->make_evaluator( $provider );

		$verdict = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'error', $verdict['verdict'] );
		$this->assertSame( 'gregius_data_typesafe_api_error', $verdict['reason'] );
	}

	public function test_invalid_configuration_fails_open() {
		$provider  = $this->make_provider(
			array(
				'type' => 'noul',
				'noul' => 0.8,
			)
		);
		$evaluator = $this->make_evaluator(
			$provider,
			array(
				'primitive'   => 'choice',
				'criteria'    => array(),
				'sufficiency' => array( 'option' => 'x' ),
			)
		);

		$verdict = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'error', $verdict['verdict'] );
		$this->assertSame( 'invalid_choice_criteria', $verdict['reason'] );
	}

	private function create_evaluation_prompt( $primitive, $criteria, $sufficiency ) {
		$post_id = wp_insert_post(
			array(
				'post_type'    => Gregius_Data_Prompt::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => 'Evaluation prompt',
				'post_content' => 'Grade the retrieved context.',
			)
		);

		wp_set_object_terms( $post_id, array( 'evaluation' ), Gregius_Data_Prompt::TAXONOMY );
		update_post_meta( $post_id, '_gregius_prompt_status', 'published' );
		update_post_meta( $post_id, '_gregius_prompt_evaluation_primitive', $primitive );
		update_post_meta( $post_id, '_gregius_prompt_evaluation_criteria', wp_json_encode( $criteria ) );
		update_post_meta( $post_id, '_gregius_prompt_evaluation_sufficiency', wp_json_encode( $sufficiency ) );

		return $post_id;
	}

	private function resolve_to_evaluator( $post_id, $provider ) {
		$resolver   = new Gregius_Data_Prompt_Resolver();
		$resolution = $resolver->resolve_prompt( $post_id, 'evaluation' );

		$this->assertNotInstanceOf( WP_Error::class, $resolution );

		return $this->make_evaluator(
			$provider,
			array(
				'instructions' => $resolution['content'],
				'primitive'    => $resolution['evaluation']['primitive'],
				'criteria'     => $resolution['evaluation']['criteria'],
				'sufficiency'  => $resolution['evaluation']['sufficiency'],
			)
		);
	}

	public function test_choice_primitive_end_to_end() {
		$post_id = $this->create_evaluation_prompt(
			'choice',
			array(
				'satisfied' => 'Fully answers.',
				'partial'   => 'Partially answers.',
				'missing'   => 'Does not answer.',
			),
			array( 'option' => 'satisfied' )
		);

		$provider = $this->make_provider(
			array(
				'type'          => 'choice',
				'choice'        => 'satisfied',
				'confidence'    => 0.9,
				'probabilities' => array(
					'satisfied' => 0.9,
					'partial'   => 0.07,
					'missing'   => 0.03,
				),
			)
		);

		$evaluator = $this->resolve_to_evaluator( $post_id, $provider );
		$verdict   = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'correct', $verdict['verdict'] );
		$this->assertSame( 0.9, $verdict['score'] );
		$this->assertSame( 'choice', $provider->last_questions['sufficient']['type'] );
	}

	public function test_score_primitive_end_to_end() {
		$post_id = $this->create_evaluation_prompt(
			'score',
			array( 'poor', 'fair', 'good', 'excellent' ),
			array( 'level' => 2 )
		);

		$provider = $this->make_provider(
			array(
				'type'       => 'score',
				'score'      => 2.4,
				'confidence' => 0.85,
			)
		);

		$evaluator = $this->resolve_to_evaluator( $post_id, $provider );
		$verdict   = $this->run_sufficiency( $evaluator );

		$this->assertSame( 'correct', $verdict['verdict'] );
		$this->assertSame( 2.4, $verdict['score'] );
		$this->assertSame(
			array( 'poor', 'fair', 'good', 'excellent' ),
			$provider->last_questions['sufficient']['criteria']
		);
	}

	public function test_error_verdict_breaks_retrieval_loop_and_answers() {
		$provider           = new Gregius_Data_Test_Evaluator_Provider();
		$provider->wp_error = new WP_Error( 'gregius_data_typesafe_api_error', 'boom' );

		$service                 = new Gregius_Data_Test_Loop_RAG_Service();
		$service->fake_evaluator = $this->make_evaluator( $provider );
		$service->fake_context   = array(
			'chunks'          => array( array( 'content' => 'Relevant context chunk.' ) ),
			'post_candidates' => array( array( 'post_id' => 1 ) ),
		);

		$reflection = new ReflectionMethod( Gregius_Data_RAG_Service::class, 'retrieve_single_path_with_evaluation' );
		$reflection->setAccessible( true );

		$result = $reflection->invoke(
			$service,
			'test query',
			'test query',
			array(),
			array( 'agentic_model' => '' ),
			null
		);

		// The error verdict must break the loop (no reformulation) and still
		// return a usable context — never blocking the answer.
		$this->assertTrue( $result['evaluation']['enabled'] );
		$this->assertSame( 'error', $result['evaluation']['final_verdict'] );
		$this->assertSame( 0, $result['evaluation']['reformulations'] );
		$this->assertArrayHasKey( 'chunks', $result );
	}
}

/**
 * Test subclass that stubs the two retrieval-loop dependencies (now protected)
 * so the loop break on an error verdict can be exercised in isolation.
 */
class Gregius_Data_Test_Loop_RAG_Service extends Gregius_Data_RAG_Service {
	public $fake_evaluator;

	public $fake_context;

	public function __construct() {
		parent::__construct( 'default', 'hashingtf-murmur3-1024' );
	}

	protected function resolve_evaluator( $options ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $options mirrors the parent signature.
		return $this->fake_evaluator;
	}

	protected function retrieve_single_path_context( $query, $search_query, $tool_selection, $options, $progress_callback ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Stub returns a fixed context.
		return $this->fake_context;
	}
}
