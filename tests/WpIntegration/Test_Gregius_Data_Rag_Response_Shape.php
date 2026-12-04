<?php
/**
 * Tier 3 Full WP — gregius_data_rag_response result shape (GD-7, R8).
 *
 * The RAG response filter result now always carries `answer`, `chunks`,
 * `sources`, and `metadata` (incl. `metadata.citation_sources`) on both the
 * success and abstain paths. Both emission sites route through the single
 * result-shape builder `Gregius_Data_RAG_Service::build_rag_response_result()`,
 * so this test pins that shared shape directly.
 */

class Test_Gregius_Data_Rag_Response_Shape extends WP_UnitTestCase {

	/**
	 * Invoke the private result-shape builder.
	 *
	 * @param string $answer   Answer or abstain message.
	 * @param array  $sources  Source metadata.
	 * @param array  $chunks   Finalized chunks.
	 * @param array  $metadata Response metadata.
	 * @return array
	 */
	private function build_result( $answer, $sources, $chunks, $metadata ) {
		$rag     = new Gregius_Data_RAG_Service( 'default', 'hashingtf-murmur3-1024' );
		$builder = new ReflectionMethod( Gregius_Data_RAG_Service::class, 'build_rag_response_result' );
		$builder->setAccessible( true );

		return $builder->invoke( $rag, $answer, $sources, $chunks, $metadata );
	}

	public function test_success_path_carries_answer_chunks_sources_and_citations() {
		$result = $this->build_result(
			'Answer text.',
			array( array( 'post_id' => 1 ) ),
			array( array( 'content' => 'Relevant context chunk.' ) ),
			array( 'citation_sources' => array( array( 'post_id' => 1 ) ) )
		);

		$this->assertSame( 'Answer text.', $result['answer'] );
		$this->assertNotEmpty( $result['chunks'] );
		$this->assertNotEmpty( $result['sources'] );
		$this->assertArrayHasKey( 'citation_sources', $result['metadata'] );
		$this->assertNotEmpty( $result['metadata']['citation_sources'] );
	}

	public function test_abstain_path_carries_empty_chunks_and_empty_citations() {
		$result = $this->build_result(
			'I could not find relevant information.',
			array(),
			array(),
			array( 'citation_sources' => array() )
		);

		$this->assertSame( 'I could not find relevant information.', $result['answer'] );
		$this->assertSame( array(), $result['chunks'] );
		$this->assertSame( array(), $result['sources'] );
		$this->assertSame( array(), $result['metadata']['citation_sources'] );
	}

	public function test_result_always_contains_the_four_keys() {
		$result = $this->build_result( 'x', array(), array(), array() );

		$this->assertArrayHasKey( 'answer', $result );
		$this->assertArrayHasKey( 'sources', $result );
		$this->assertArrayHasKey( 'chunks', $result );
		$this->assertArrayHasKey( 'metadata', $result );

		// Key presence is no longer an abstain discriminator.
		$this->assertTrue( isset( $result['chunks'] ) );
		$this->assertTrue( empty( $result['chunks'] ) );
	}
}
