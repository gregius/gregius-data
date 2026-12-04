<?php
/**
 * Public evaluator entry point.
 *
 * @package    Gregius_Data
 * @since      1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run a batched evaluation against a state/evidence string.
 *
 * Public extension point: a dependent invokes this entry point with N typed
 * questions and receives per-item primitive results without owning the TypeSafe
 * client. The default producer resolves the evaluator model/provider/api-key,
 * calls the provider's `evaluate()` with retry-once (passing the caller's
 * question map through verbatim), and returns `{answers, model, usage}`. It
 * fails open — returning a `WP_Error` — rather than throwing.
 *
 * Emits the `gregius_data_evaluator_result` filter over the result; a
 * dependent returning a non-null value short-circuits the default producer.
 *
 * @since 1.2.0
 * @param string $state     The evidence string to evaluate.
 * @param array  $questions Map of question-id => {type, instructions, criteria}.
 * @param array  $options   Options: `evaluator_model` id (required) and an
 *                          optional `api_key` override (precedence: caller
 *                          `api_key` > model-config key > provider self-resolve).
 * @return array|WP_Error {
 *     @type array  $answers Map of question-id => per-item primitive answer.
 *     @type string $model   Resolved model that answered.
 *     @type array  $usage   Token usage from the evaluation.
 * }
 */
function gregius_data_evaluate_batch( string $state, array $questions, array $options ): array|WP_Error {
	/**
	 * Filter the result of a batched evaluation before the default producer runs.
	 *
	 * Return a non-null value to override the evaluation entirely (the default
	 * producer short-circuits and returns your value verbatim). Return `null`
	 * (the seed) to let gregius-data resolve the evaluator and compute the
	 * default result.
	 *
	 * @since 1.2.0
	 * @param mixed  $result    Result seed (`null` = run the default producer).
	 * @param string $state     The evidence string being evaluated.
	 * @param array  $questions Map of question-id => typed question object.
	 * @param array  $options   Evaluation options (evaluator_model, api_key).
	 * @return mixed A result array|WP_Error, or `null` to defer to the producer.
	 */
	$result = apply_filters( 'gregius_data_evaluator_result', null, $state, $questions, $options );

	if ( null !== $result ) {
		return $result;
	}

	$evaluator = Gregius_Data_Evaluator::resolve( $options );
	if ( null === $evaluator ) {
		return new WP_Error(
			'gregius_data_evaluator_not_resolvable',
			__( 'No evaluator model is configured or resolvable for this batch evaluation.', 'gregius-data' )
		);
	}

	// Per-call API key override: the caller's explicit key outranks the key
	// resolved from the model config (which self::resolve() already applied).
	if ( isset( $options['api_key'] ) && '' !== (string) $options['api_key'] ) {
		$evaluator['api_key'] = (string) $options['api_key'];
	}

	$result = Gregius_Data_Evaluator::evaluate_with_retry(
		$evaluator,
		$state,
		$questions,
		Gregius_Data_Evaluator::GENERIC_CONNECTION_NAME
	);

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	// Fail open on a malformed payload (missing/invalid `answers`) rather than throw.
	if ( ! is_array( $result ) || ! isset( $result['answers'] ) || ! is_array( $result['answers'] ) ) {
		return new WP_Error(
			'gregius_data_evaluator_invalid_response',
			__( 'Evaluator returned an invalid response: missing answers payload.', 'gregius-data' )
		);
	}

	return $result;
}
