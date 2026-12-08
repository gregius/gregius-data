/**
 * Chat Assistant Block - Frontend Component
 *
 * Owns the assistant-ui LocalRuntime + ChatModelAdapter (SSE streaming with
 * REST fallback) and renders the thread shell. Hydrated by `view.js` from the
 * block's `data-*` attributes.
 *
 * @package gregius-data
 */

import { useCallback, useEffect, useMemo, useState, useSyncExternalStore } from '@wordpress/element';
import { AssistantRuntimeProvider, useLocalRuntime } from '@assistant-ui/react';
import ThreadShell from './thread';
import { createRagAdapter } from './utils/rag';

/**
 * The chat assistant component.
 *
 * @param {Object} props Component properties.
 * @param {string} props.connectionId PostgreSQL connection name.
 * @param {string} props.embeddingModelKey Embedding model key.
 * @param {string} props.llmModelId Answer model id.
 * @param {string} props.agenticModelId Agentic model id.
 * @param {string} props.rerankModelId Rerank model id.
 * @param {string} props.evaluatorModelId Evaluator model id.
 * @param {number} props.promptId System prompt id.
 * @param {number} props.securityPromptId Security prompt id.
 * @param {number} props.evaluationPromptId Evaluation prompt id.
 * @param {string} props.placeholder Composer placeholder.
 * @param {boolean} props.enableStreaming Whether to stream via SSE.
 * @param {string} props.guestAccessNonce Guest-access nonce.
 * @param {string} props.guestAccessBlockId Guest-access block id.
 * @param {number} props.guestAccessPostId Guest-access post id.
 * @return {JSX.Element} Chat assistant element.
 */
export default function ChatAssistant( {
	connectionId,
	embeddingModelKey,
	llmModelId,
	agenticModelId,
	rerankModelId,
	evaluatorModelId,
	promptId = 0,
	securityPromptId = 0,
	evaluationPromptId = 0,
	placeholder,
	enableStreaming = true,
	guestAccessNonce = '',
	guestAccessBlockId = '',
	guestAccessPostId = 0,
} ) {
	const [ progressStage, setProgressStage ] = useState( null );
	const [ progressData, setProgressData ] = useState( null );

	// Build the adapter once per configuration. The progress callback closes
	// over the stable state setters, so it is safe to capture here.
	const adapter = useMemo(
		() =>
			createRagAdapter( {
				connectionId,
				embeddingModelKey,
				llmModelId,
				agenticModelId,
				rerankModelId,
				evaluatorModelId,
				promptId,
				securityPromptId,
				evaluationPromptId,
				enableStreaming,
				guestAccess: {
					nonce: guestAccessNonce,
					blockId: guestAccessBlockId,
					postId: guestAccessPostId,
				},
				onProgress: ( stage, data ) => {
					setProgressStage( stage );
					setProgressData( data );
				},
			} ),
		[
			connectionId,
			embeddingModelKey,
			llmModelId,
			agenticModelId,
			rerankModelId,
			evaluatorModelId,
			promptId,
			securityPromptId,
			evaluationPromptId,
			enableStreaming,
			guestAccessNonce,
			guestAccessBlockId,
			guestAccessPostId,
		]
	);

	const runtime = useLocalRuntime( adapter );

	const isRunning = useSyncExternalStore(
		( callback ) => runtime.thread.subscribe( callback ),
		() => runtime.thread.getState().isRunning
	);

	// Clear transient progress state when the run settles.
	useEffect( () => {
		if ( ! isRunning ) {
			setProgressStage( null );
			setProgressData( null );
		}
	}, [ isRunning ] );

	const handleNewConversation = useCallback( () => {
		if ( runtime.thread.getState().isRunning ) {
			runtime.thread.cancelRun();
		}
		runtime.thread.reset();
		setProgressStage( null );
		setProgressData( null );
	}, [ runtime ] );

	const handleStop = useCallback( () => {
		runtime.thread.cancelRun();
	}, [ runtime ] );

	return (
		<AssistantRuntimeProvider runtime={ runtime }>
			<ThreadShell
				placeholder={ placeholder }
				isRunning={ isRunning }
				progressStage={ progressStage }
				progressData={ progressData }
				onNewConversation={ handleNewConversation }
				onStop={ handleStop }
			/>
		</AssistantRuntimeProvider>
	);
}
