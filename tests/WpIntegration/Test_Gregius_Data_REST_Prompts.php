<?php

class Test_Gregius_Data_REST_Prompts extends WP_Test_REST_TestCase {

	protected $server;
	protected $admin_id;

	public function set_up() {
		parent::set_up();
		$this->server   = rest_get_server();
		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	public function test_prompt_routes_registered() {
		$routes = $this->server->get_routes( 'gregius-data/v1' );
		$this->assertNotEmpty( $routes );
	}

	public function test_get_prompts_returns_response() {
		$request  = new WP_REST_Request( 'GET', '/gregius-data/v1/prompts' );
		$response = $this->server->dispatch( $request );
		$this->assertContains( $response->get_status(), array( 200, 401, 404 ) );
	}

	public function test_get_single_prompt_as_admin() {
		wp_set_current_user( $this->admin_id );

		$post_id = $this->factory()->post->create(
			array(
				'post_type'   => 'gregius_prompt',
				'post_status' => 'publish',
				'post_title'  => 'Test Prompt',
			)
		);

		$request  = new WP_REST_Request( 'GET', '/gregius-data/v1/prompts/' . $post_id );
		$response = $this->server->dispatch( $request );
		$this->assertContains( $response->get_status(), array( 200, 404 ) );
	}

	public function test_evaluation_meta_keys_are_registered() {
		// The WP test framework unregisters meta after each test; re-register to
		// assert the registration contract (single, REST-exposed, sanitized).
		$prompt = new Gregius_Data_Prompt();
		$prompt->register_meta_fields();

		$keys = get_registered_meta_keys( 'post', Gregius_Data_Prompt::POST_TYPE );

		foreach (
			array(
				'_gregius_prompt_evaluation_primitive',
				'_gregius_prompt_evaluation_criteria',
				'_gregius_prompt_evaluation_sufficiency',
			) as $key
		) {
			$this->assertArrayHasKey( $key, $keys, $key . ' should be registered' );
			$this->assertTrue( $keys[ $key ]['single'], $key . ' should be single' );
			$this->assertTrue( $keys[ $key ]['show_in_rest'], $key . ' should be REST-exposed' );
			$this->assertIsCallable( $keys[ $key ]['sanitize_callback'], $key . ' should have a sanitize callback' );
		}
	}

	public function test_evaluation_meta_sanitize_callbacks() {
		$prompt = new Gregius_Data_Prompt();

		$this->assertSame( 'choice', $prompt->sanitize_evaluation_primitive( 'choice' ) );
		$this->assertSame( 'score', $prompt->sanitize_evaluation_primitive( 'Score' ) );
		$this->assertSame( '', $prompt->sanitize_evaluation_primitive( 'bogus' ) );

		$this->assertSame( '{"a":"b"}', $prompt->sanitize_evaluation_criteria( array( 'a' => 'b' ) ) );
		$this->assertSame( '{"a":"b"}', $prompt->sanitize_evaluation_criteria( '{"a":"b"}' ) );
		$this->assertSame( '', $prompt->sanitize_evaluation_criteria( 'not-json' ) );
		$this->assertSame( '', $prompt->sanitize_evaluation_sufficiency( 'garbage{' ) );
	}

	private function create_prompt_request( $overrides = array() ) {
		$request = new WP_REST_Request( 'POST', '/gregius-data/v1/prompts' );
		$request->set_param( 'title', 'Evaluation prompt' );
		$request->set_param( 'content', 'Grade the retrieved context.' );
		$request->set_param( 'status', 'published' );
		$request->set_param( 'prompt_type', 'evaluation' );

		foreach ( $overrides as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	public function test_valid_choice_config_persists_via_rest() {
		wp_set_current_user( $this->admin_id );

		$request = $this->create_prompt_request(
			array(
				'evaluation_primitive'   => 'choice',
				'evaluation_criteria'    => array(
					'satisfied' => 'Full',
					'partial'   => 'Part',
					'missing'   => 'None',
				),
				'evaluation_sufficiency' => array( 'option' => 'satisfied' ),
			)
		);

		$response = $this->server->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'choice', $data['data']['evaluation_primitive'] );
		$this->assertSame(
			array(
				'satisfied' => 'Full',
				'partial'   => 'Part',
				'missing'   => 'None',
			),
			$data['data']['evaluation_criteria']
		);
		$this->assertSame( array( 'option' => 'satisfied' ), $data['data']['evaluation_sufficiency'] );
	}

	public function test_malformed_choice_config_rejected_server_side() {
		wp_set_current_user( $this->admin_id );

		// Sufficient option not present in the criteria map.
		$request = $this->create_prompt_request(
			array(
				'evaluation_primitive'   => 'choice',
				'evaluation_criteria'    => array( 'satisfied' => 'Full' ),
				'evaluation_sufficiency' => array( 'option' => 'not-a-real-option' ),
			)
		);

		$response = $this->server->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
	}

	public function test_malformed_score_config_rejected_server_side() {
		wp_set_current_user( $this->admin_id );

		// Single level is below the 2-level minimum.
		$request = $this->create_prompt_request(
			array(
				'evaluation_primitive'   => 'score',
				'evaluation_criteria'    => array( 'only-level' ),
				'evaluation_sufficiency' => array( 'level' => 0 ),
			)
		);

		$response = $this->server->dispatch( $request );
		$this->assertSame( 400, $response->get_status() );
	}

	public function test_score_criteria_round_trips_preserving_order() {
		wp_set_current_user( $this->admin_id );

		$levels = array( 'poor', 'fair', 'good', 'excellent' );

		$request = $this->create_prompt_request(
			array(
				'evaluation_primitive'   => 'score',
				'evaluation_criteria'    => $levels,
				'evaluation_sufficiency' => array( 'level' => 2 ),
			)
		);

		$response = $this->server->dispatch( $request );
		$this->assertSame( 201, $response->get_status() );

		$prompt_id = $response->get_data()['data']['id'];

		$get_request  = new WP_REST_Request( 'GET', '/gregius-data/v1/prompts' );
		$get_response = $this->server->dispatch( $get_request );

		$found = null;
		foreach ( $get_response->get_data()['data'] as $prompt ) {
			if ( (int) $prompt['id'] === (int) $prompt_id ) {
				$found = $prompt;
				break;
			}
		}

		$this->assertNotNull( $found );
		$this->assertSame( 'score', $found['evaluation_primitive'] );
		$this->assertSame( $levels, $found['evaluation_criteria'] );
		$this->assertSame( array( 'level' => 2 ), $found['evaluation_sufficiency'] );
	}
}
