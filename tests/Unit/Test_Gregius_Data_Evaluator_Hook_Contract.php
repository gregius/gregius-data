<?php
/**
 * Producer-side hook-contract test for gregius_data_evaluator_result (GD-7).
 *
 * Pins the hook's name, direction (filter, not action), and arity (4), and
 * scans the entry point's source for the emission site. Pure static scan — no
 * WordPress environment required.
 */

class Test_Gregius_Data_Evaluator_Hook_Contract extends PHPUnit\Framework\TestCase {

	/**
	 * Path to the entry point source file.
	 *
	 * @return string
	 */
	private function entry_point_file() {
		return dirname( __DIR__, 2 ) . '/includes/ai/functions-gregius-data-evaluator.php';
	}

	/**
	 * Split a comma-separated argument list on top-level commas only.
	 *
	 * @param string $arg_string Raw argument string.
	 * @return array
	 */
	private function split_args( $arg_string ) {
		$args    = array();
		$depth   = 0;
		$current = '';
		$length  = strlen( $arg_string );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $arg_string[ $i ];
			if ( '(' === $char || '[' === $char || '{' === $char ) {
				++$depth;
			} elseif ( ')' === $char || ']' === $char || '}' === $char ) {
				--$depth;
			}

			if ( ',' === $char && 0 === $depth ) {
				$args[]  = trim( $current );
				$current = '';
			} else {
				$current .= $char;
			}
		}

		if ( '' !== trim( $current ) ) {
			$args[] = trim( $current );
		}

		return $args;
	}

	public function test_hook_is_emitted_as_a_filter_named_gregius_data_evaluator_result() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Static source scan of the entry-point file.
		$source = file_get_contents( $this->entry_point_file() );
		$this->assertNotFalse( $source, 'Entry point source file should be readable.' );

		// `apply_filters` (not `do_action`) pins the direction: filter.
		$this->assertMatchesRegularExpression(
			"/apply_filters\(\s*'gregius_data_evaluator_result'/",
			$source,
			'gregius_data_evaluator_result should be emitted via apply_filters.'
		);
	}

	public function test_hook_arity_is_four() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Static source scan of the entry-point file.
		$source = file_get_contents( $this->entry_point_file() );
		$this->assertNotFalse( $source );

		$matched = preg_match(
			"/apply_filters\(\s*'gregius_data_evaluator_result'\s*,\s*(.*?)\)\s*;/s",
			$source,
			$matches
		);
		$this->assertSame( 1, $matched, 'apply_filters emission should be present exactly once.' );

		$args = $this->split_args( $matches[1] );

		// Four callback arguments: the seed, state, questions, and options.
		$this->assertCount( 4, $args, 'The hook should carry four callback arguments.' );
	}

	public function test_entry_point_function_is_declared_in_the_same_file() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Static source scan of the entry-point file.
		$source = file_get_contents( $this->entry_point_file() );
		$this->assertNotFalse( $source );

		$this->assertMatchesRegularExpression(
			'/function gregius_data_evaluate_batch\(\s*string \$state,\s*array \$questions,\s*array \$options\s*\)\s*:\s*array\|WP_Error/',
			$source,
			'The public entry point should be declared with its pinned signature.'
		);
	}
}
