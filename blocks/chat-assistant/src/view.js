/**
 * Chat Assistant Block - Frontend View
 *
 * Handles React hydration of the assistant-ui thread on the frontend.
 * Note: Using regular script build instead of ES module due to WordPress
 * dependency limitations.
 *
 * @package gregius-data
 */

import { render } from '@wordpress/element';
import ChatAssistant from './chat-assistant';

/**
 * Initialize Chat Assistant blocks on the frontend.
 */
window.addEventListener( 'DOMContentLoaded', () => {
	const containers = document.querySelectorAll(
		'.wp-block-gregius-data-chat-assistant'
	);

	if ( containers.length === 0 ) {
		return;
	}

	containers.forEach( ( container ) => {
		const connectionId = container.getAttribute( 'data-connection-id' );
		const embeddingModelKey = container.getAttribute(
			'data-embedding-model-key'
		);
		const llmModelId = container.getAttribute( 'data-llm-model-id' );
		const agenticModelId =
			container.getAttribute( 'data-agentic-model-id' ) || '';
		const rerankModelId =
			container.getAttribute( 'data-rerank-model-id' ) || '';
		const evaluatorModelId =
			container.getAttribute( 'data-evaluator-model-id' ) || '';
		const promptId =
			parseInt( container.getAttribute( 'data-prompt-id' ), 10 ) || 0;
		const securityPromptId =
			parseInt( container.getAttribute( 'data-security-prompt-id' ), 10 ) ||
			0;
		const evaluationPromptId =
			parseInt(
				container.getAttribute( 'data-evaluation-prompt-id' ),
				10
			) || 0;
		const placeholder = container.getAttribute( 'data-placeholder' );
		const enableStreaming =
			container.getAttribute( 'data-enable-streaming' ) !== 'false';
		const guestAccessNonce =
			container.getAttribute( 'data-gg-guest-access-nonce' ) || '';
		const guestAccessBlockId =
			container.getAttribute( 'data-gg-block-id' ) || '';
		const guestAccessPostId =
			parseInt( container.getAttribute( 'data-current-post-id' ), 10 ) ||
			0;

		// Render the assistant-ui thread into the container.
		render(
			<ChatAssistant
				connectionId={ connectionId }
				embeddingModelKey={ embeddingModelKey }
				llmModelId={ llmModelId }
				agenticModelId={ agenticModelId }
				rerankModelId={ rerankModelId }
				evaluatorModelId={ evaluatorModelId }
				promptId={ promptId }
				securityPromptId={ securityPromptId }
				evaluationPromptId={ evaluationPromptId }
				placeholder={ placeholder }
				enableStreaming={ enableStreaming }
				guestAccessNonce={ guestAccessNonce }
				guestAccessBlockId={ guestAccessBlockId }
				guestAccessPostId={ guestAccessPostId }
			/>,
			container
		);
	} );
} );
