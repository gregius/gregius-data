<?php
/**
 * Connection-free evaluator engine.
 *
 * Owns the generic subset of the evaluator pipeline — model/provider/api-key
 * resolution and the retry-once provider call — shared by the internal
 * retrieval-sufficiency path (Gregius_Data_RAG_Service) and the public entry
 * point (gregius_data_evaluate_batch()). The opinionated consumer layer
 * (question building, answer interpretation, verdict mapping) remains in the
 * RAG service and is deliberately NOT part of this surface.
 *
 * @package    Gregius_Data
 * @since      1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connection-free evaluator engine.
 *
 * @since 1.2.0
 */
class Gregius_Data_Evaluator {

	/**
	 * Fixed connection context the connection-free entry point passes to the
	 * connection-scoped `gregius_data_rag_evaluator_retry_attempts` filter.
	 *
	 * The generic surface has no connection; the value mirrors the plugin's
	 * global model scope string ('gregius-data') so connection-aware tuning
	 * filters observe a stable, documented context.
	 *
	 * @var string
	 */
	const GENERIC_CONNECTION_NAME = 'gregius-data';

	/**
	 * Resolve the evaluator model/provider/api-key contract from options.
	 *
	 * Mirrors Gregius_Data_RAG_Service::resolve_evaluator()'s generic subset:
	 * the evaluator model id is read from `$options['evaluator_model']` and
	 * resolved through the model registry; the provider must advertise the
	 * `evaluator` capability and expose an `evaluate()` method. No evaluation
	 * prompt resolution is performed here — that is the RAG consumer's concern.
	 *
	 * @since 1.2.0
	 * @param array $options Evaluation options (`evaluator_model` id).
	 * @return array|null {
	 *     @type object $provider Evaluator provider instance.
	 *     @type string $model    Provider model id (e.g. jev-latest).
	 *     @type string $api_key  Resolved API key (may be empty; provider self-resolves).
	 * } Null when no evaluator model is configured or resolvable.
	 */
	public static function resolve( array $options ) {
		$evaluator_model_id = isset( $options['evaluator_model'] ) ? trim( (string) $options['evaluator_model'] ) : '';
		if ( '' === $evaluator_model_id ) {
			return null;
		}

		$model_registry = new Gregius_Data_Model_Registry();
		$model_data     = $model_registry->get_model( 'gregius-data', $evaluator_model_id );
		if ( ! $model_data || is_wp_error( $model_data ) || empty( $model_data['provider'] ) ) {
			return null;
		}

		$provider_id = $model_data['provider'];
		$provider    = Gregius_Data_LLM_Registry::get_provider( $provider_id );
		if ( is_wp_error( $provider ) || ! in_array( 'evaluator', $provider->get_capabilities(), true ) || ! method_exists( $provider, 'evaluate' ) ) {
			return null;
		}

		$model_config      = is_array( $model_data['config'] ) ? $model_data['config'] : array();
		$provider_model_id = $model_config['provider_model_id'] ?? $model_data['provider_model_id'] ?? 'jev-latest';
		$api_key           = $model_config['api_key'] ?? $model_data['api_key'] ?? '';

		return array(
			'provider' => $provider,
			'model'    => $provider_model_id,
			'api_key'  => $api_key,
		);
	}

	/**
	 * Call the evaluator provider, retrying transient failures once.
	 *
	 * This is the single retry classification shared by the internal
	 * retrieval-sufficiency path and the public entry point, so the two cannot
	 * drift. Only transient errors (`gregius_data_typesafe_rate_limited` or
	 * `http_*`) are retried; the retry count is governed by
	 * `gregius_data_rag_evaluator_retry_attempts` (default 1).
	 *
	 * @since 1.2.0
	 * @param array  $evaluator       Evaluator contract from self::resolve().
	 * @param string $state           State/evidence string to evaluate.
	 * @param array  $questions       Typed question map (passed through verbatim).
	 * @param string $connection_name Connection context for the retry filter.
	 * @return array|WP_Error Evaluator result ({answers, model, usage}) or WP_Error.
	 */
	public static function evaluate_with_retry( array $evaluator, string $state, array $questions, string $connection_name = '' ) {
		$retries = (int) apply_filters( 'gregius_data_rag_evaluator_retry_attempts', 1, $connection_name );
		$retries = max( 0, $retries );

		$provider_options = array(
			'model'   => $evaluator['model'],
			'api_key' => $evaluator['api_key'],
		);

		$result   = $evaluator['provider']->evaluate( $state, $questions, $provider_options );
		$attempts = 0;

		while ( $attempts < $retries && is_wp_error( $result ) && self::is_transient_error( $result ) ) {
			usleep( 300000 ); // 300ms backoff.
			$result = $evaluator['provider']->evaluate( $state, $questions, $provider_options );
			++$attempts;
		}

		return $result;
	}

	/**
	 * Determine whether an evaluator error is transient and worth retrying.
	 *
	 * @since 1.2.0
	 * @param WP_Error $error Evaluator error.
	 * @return bool True when the error is likely transient.
	 */
	public static function is_transient_error( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return false;
		}

		if ( 'gregius_data_typesafe_rate_limited' === $error->get_error_code() ) {
			return true;
		}

		// Transport errors from wp_safe_remote_post (timeouts, network) are transient.
		return 0 === strpos( $error->get_error_code(), 'http_' );
	}
}
