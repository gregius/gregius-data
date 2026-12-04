<?php
/**
 * Tier 3 Full WP — Public evaluator entry point (GD-7).
 *
 * Exercises gregius_data_evaluate_batch(): the default producer wiring
 * (AC1/AC4), the per-item result shape (AC2), fail-open (AC3), and the shared
 * retry-once classification (AC5).
 */

/**
 * Stub evaluator provider: records calls and returns a canned result.
 */
class Gregius_Data_Test_Batch_Provider {

	public $result = array();

	public $wp_error = null;

	public $call_count = 0;

	public $last_state = '';

	public $last_questions = array();

	public $last_options = array();

	public function get_capabilities() {
		return array( 'evaluator' );
	}

	public function evaluate( $state, $questions, $options = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $options mirrors the provider evaluate() signature.
		++$this->call_count;
		$this->last_state     = $state;
		$this->last_questions = $questions;
		$this->last_options   = $options;

		if ( null !== $this->wp_error ) {
			return $this->wp_error;
		}

		return $this->result;
	}
}

class Test_Gregius_Data_Evaluator_Batch_Wp extends WP_UnitTestCase {

	const MODEL_KEY = 'test-evaluator-model';

	/**
	 * Stub provider registered as `test-evaluator`.
	 *
	 * @var Gregius_Data_Test_Batch_Provider
	 */
	private $provider;

	public function set_up() {
		parent::set_up();

		$this->provider = new Gregius_Data_Test_Batch_Provider();
		$provider       = $this->provider;

		add_filter(
			'gregius_data_llm_providers',
			function ( $providers ) use ( $provider ) {
				$providers['test-evaluator'] = $provider;

				return $providers;
			}
		);

		$this->reset_llm_provider_cache();
		$this->seed_evaluator_model();
	}

	/**
	 * Reset the lazy provider cache so the filter above re-runs on next access.
	 */
	private function reset_llm_provider_cache() {
		$ref = new ReflectionProperty( Gregius_Data_LLM_Registry::class, 'providers' );
		$ref->setAccessible( true );
		$ref->setValue( null, array() );
	}

	private function seed_evaluator_model() {
		$settings = new Gregius_Data_Settings_Manager();
		$settings->set_with_category(
			'evaluator_model',
			Gregius_Data_Model_Registry::MODEL_SCOPE_GLOBAL,
			self::MODEL_KEY,
			array(
				'provider' => 'test-evaluator',
				'config'   => array(
					'provider_model_id' => 'jev-latest',
					'api_key'           => 'test-key',
				),
			),
			'json'
		);
	}

	private function sample_questions() {
		return array(
			'q1' => array(
				'type'         => 'noul',
				'instructions' => 'Is the claim supported?',
				'criteria'     => array(
					'true'  => 'supported',
					'false' => 'not supported',
				),
			),
		);
	}

	// AC1 / AC4 — default producer returns a populated result with no dependent filter.
	public function test_default_producer_returns_populated_result() {
		$this->provider->result = array(
			'answers' => array(
				'q1' => array(
					'type' => 'noul',
					'noul' => 0.8,
				),
			),
			'model'   => 'jev-latest',
			'usage'   => array(
				'input_tokens'  => 5,
				'output_tokens' => 1,
			),
		);

		$result = gregius_data_evaluate_batch( 'state', $this->sample_questions(), array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'jev-latest', $result['model'] );
		$this->assertSame(
			array(
				'input_tokens'  => 5,
				'output_tokens' => 1,
			),
			$result['usage']
		);
		$this->assertSame( 0.8, $result['answers']['q1']['noul'] );
		$this->assertSame( 1, $this->provider->call_count );
	}

	// AC4 — a dependent only invokes the entry point (no TypeSafe construction, no registry call).
	public function test_dependent_runs_batch_without_typesafe_client_construction() {
		$this->provider->result = array(
			'answers' => array(
				'q1' => array(
					'type' => 'noul',
					'noul' => 0.7,
				),
			),
			'model'   => 'jev-latest',
			'usage'   => array(),
		);

		// The "dependent" code is this single call — no Gregius_Data_Typesafe_Provider
		// construction and no Gregius_Data_LLM_Registry / model-registry call.
		$result = gregius_data_evaluate_batch( 'state', $this->sample_questions(), array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertIsArray( $result );
		$this->assertSame( 0.7, $result['answers']['q1']['noul'] );
	}

	// AC2 — result shape keyed by question id; all three primitives asserted via a stub.
	public function test_result_shape_keyed_by_question_id_for_all_primitives() {
		$questions = array(
			'noul'   => array(
				'type'         => 'noul',
				'instructions' => 'Is it supported?',
			),
			'choice' => array(
				'type'         => 'choice',
				'instructions' => 'Pick the label.',
				'criteria'     => array( 'a' => 'A' ),
			),
			'score'  => array(
				'type'         => 'score',
				'instructions' => 'Score it.',
				'criteria'     => array( 'low', 'high' ),
			),
		);

		$this->provider->result = array(
			'answers' => array(
				'noul'   => array(
					'type' => 'noul',
					'noul' => 0.8,
				),
				'choice' => array(
					'type'          => 'choice',
					'choice'        => 'a',
					'probabilities' => array( 'a' => 0.9 ),
				),
				'score'  => array(
					'type'  => 'score',
					'score' => 2.4,
				),
			),
			'model'   => 'jev-latest',
			'usage'   => array(),
		);

		$result = gregius_data_evaluate_batch( 'state', $questions, array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertSame( 0.8, $result['answers']['noul']['noul'] );
		$this->assertSame( 'a', $result['answers']['choice']['choice'] );
		$this->assertSame( 2.4, $result['answers']['score']['score'] );

		// The caller's question map is passed through verbatim.
		$this->assertSame( $questions, $this->provider->last_questions );
		$this->assertSame( 'state', $this->provider->last_state );
	}

	// AC2 — the caller's api_key override is forwarded to the provider.
	public function test_caller_api_key_override_forwarded_to_provider() {
		$this->provider->result = array(
			'answers' => array(
				'q1' => array(
					'type' => 'noul',
					'noul' => 0.5,
				),
			),
			'model'   => 'jev-latest',
			'usage'   => array(),
		);

		gregius_data_evaluate_batch(
			'state',
			$this->sample_questions(),
			array(
				'evaluator_model' => self::MODEL_KEY,
				'api_key'         => 'caller-key',
			)
		);

		$this->assertSame( 'caller-key', $this->provider->last_options['api_key'] );
		$this->assertSame( 'jev-latest', $this->provider->last_options['model'] );
	}

	// AC3 — no evaluator model configured → WP_Error (never throws).
	public function test_no_evaluator_model_returns_wp_error() {
		$result = gregius_data_evaluate_batch( 'state', $this->sample_questions(), array() );

		$this->assertWPError( $result );
		$this->assertSame( 0, $this->provider->call_count );
	}

	// AC3 — a provider response missing `answers` → WP_Error (never throws).
	public function test_missing_answers_payload_returns_wp_error() {
		$this->provider->result = array(
			'model' => 'jev-latest',
			'usage' => array(),
		);

		$result = gregius_data_evaluate_batch( 'state', $this->sample_questions(), array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertWPError( $result );
	}

	// AC3 / AC5 — an exhausted transient retry → WP_Error after one retry.
	public function test_exhausted_retry_returns_wp_error() {
		$this->provider->wp_error = new WP_Error( 'gregius_data_typesafe_rate_limited', 'slow down' );

		$result = gregius_data_evaluate_batch( 'state', $this->sample_questions(), array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertWPError( $result );
		$this->assertSame( 2, $this->provider->call_count );
	}

	// AC5 — a transient rate-limit error calls the provider exactly 2× (one retry).
	public function test_rate_limited_retries_once() {
		$this->provider->wp_error = new WP_Error( 'gregius_data_typesafe_rate_limited', 'slow down' );

		gregius_data_evaluate_batch( 'state', $this->sample_questions(), array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertSame( 2, $this->provider->call_count );
	}

	// AC5 — a non-transient 401 error calls the provider exactly 1× (zero retries).
	public function test_unauthorized_does_not_retry() {
		$this->provider->wp_error = new WP_Error( 'gregius_data_typesafe_unauthorized', 'bad key' );

		gregius_data_evaluate_batch( 'state', $this->sample_questions(), array( 'evaluator_model' => self::MODEL_KEY ) );

		$this->assertSame( 1, $this->provider->call_count );
	}
}
