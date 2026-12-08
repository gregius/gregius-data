/**
 * RAG progress-stage display mapping.
 *
 * Maps the backend-emitted progression stage keys to human-readable labels.
 * The `found` stage carries a STRUCTURED object payload (`{count, message}`),
 * never a plain string — every label here is coerced to a string before it is
 * rendered so an object is never passed to React as a child (React error #31).
 *
 * @package gregius-data
 */

import { __ } from '@wordpress/i18n';

/**
 * Progress stage display names.
 */
export const PROGRESS_STAGES = {
	analyzing: { label: __( 'Analyzing your question...', 'gregius-data' ) },
	tool_selected: { label: __( 'Routing request...', 'gregius-data' ) },
	searching: { label: __( 'Searching knowledge base...', 'gregius-data' ) },
	found: { label: __( 'Found sources', 'gregius-data' ) },
	retrieving: {
		label: __( 'Retrieving relevant content...', 'gregius-data' ),
	},
	reformulating: { label: __( 'Refining search...', 'gregius-data' ) },
	reranking: { label: __( 'Reranking results...', 'gregius-data' ) },
	streaming: { label: __( 'Generating answer...', 'gregius-data' ) },
	generating: { label: __( 'Generating answer...', 'gregius-data' ) },
};

/**
 * Resolve a progress stage + payload into a display label string.
 *
 * NEVER returns a non-string: the `found` payload is an object and must be
 * reduced to its `message` field (or the stage label) before rendering.
 *
 * @param {string} stage Stage identifier from a `progress` SSE event.
 * @param {*}      data  Optional payload carried by the stage.
 * @return {string} Human-readable label.
 */
export function getProgressLabel( stage, data ) {
	if ( ! stage ) {
		return __( 'Thinking...', 'gregius-data' );
	}

	const entry = PROGRESS_STAGES[ stage ];
	if ( ! entry ) {
		// Unknown stage: only a string is a valid label (React error #31 guard).
		return typeof data === 'string' && data
			? data
			: __( 'Processing...', 'gregius-data' );
	}

	// `found` carries `{count, message}` — surface the message, never the object.
	if (
		stage === 'found' &&
		data &&
		typeof data === 'object' &&
		typeof data.message === 'string' &&
		data.message
	) {
		return data.message;
	}

	return entry.label;
}
