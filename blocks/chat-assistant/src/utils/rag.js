/**
 * RAG transport + assistant-ui ChatModelAdapter.
 *
 * Re-implements rag-assistant's SSE/REST transport as an assistant-ui
 * `ChatModelAdapter` (copy-and-freeze: rag-assistant is only a reference
 * pattern, never imported). `run()` is an async generator that streams the
 * existing SSE admin-ajax `gregius_data_rag_stream` into CUMULATIVE
 * `ChatModelRunResult` yields, falling back to REST `/gregius-data/v1/rag/chat`
 * with the existing `gregius_data_log_streaming_failure` telemetry.
 *
 * @package gregius-data
 */

import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { stripInvisibleUnicode } from './markdown';
import { resolveCitationSources } from './citations';

// Distinct SSE config global (rag-assistant uses `gregiusDataRagSSE`).
const SSE_GLOBAL = 'gregiusDataChatAssistantSSE';

/**
 * Error carrying a message to surface to the user (no automatic retry).
 */
export class RagError extends Error {
	constructor( message ) {
		super( message );
		this.name = 'RagError';
	}
}

/**
 * Read the localized SSE config global, if present.
 *
 * @return {Object|null} `{ajaxUrl, nonce}` or null when not localized.
 */
export function getSseConfig() {
	if ( typeof window === 'undefined' ) {
		return null;
	}
	const cfg = window[ SSE_GLOBAL ];
	return cfg && cfg.ajaxUrl && cfg.nonce ? cfg : null;
}

/**
 * Extract the concatenated text of a thread message.
 *
 * @param {Object} message assistant-ui ThreadMessage.
 * @return {string} Message text.
 */
function messageText( message ) {
	if ( ! message || ! Array.isArray( message.content ) ) {
		return '';
	}
	return message.content
		.filter(
			( part ) => part && part.type === 'text' && typeof part.text === 'string'
		)
		.map( ( part ) => part.text )
		.join( '\n' );
}

/**
 * Split the thread into the current query (last user message) and prior turns.
 *
 * Matches rag-assistant: `query` is the current user input; `messages` carries
 * only PRIOR turns (the backend documents `messages` as "previous conversation
 * messages for context", and `generate_answer()` re-derives history from
 * `conversation_id` when present).
 *
 * @param {Array} messages assistant-ui thread messages (includes the current user message).
 * @return {{query: string, history: Array}} Current query + prior `{role,content}` turns.
 */
export function splitThreadMessages( messages ) {
	const list = Array.isArray( messages ) ? messages : [];
	const userIndices = [];
	list.forEach( ( message, index ) => {
		if ( message && message.role === 'user' ) {
			userIndices.push( index );
		}
	} );

	const lastUserIndex = userIndices.length
		? userIndices[ userIndices.length - 1 ]
		: -1;
	const query = lastUserIndex >= 0 ? messageText( list[ lastUserIndex ] ) : '';
	const history = list
		.slice( 0, lastUserIndex )
		.filter( ( message ) => message && ( message.role === 'user' || message.role === 'assistant' ) )
		.map( ( message ) => ( {
			role: message.role,
			content: messageText( message ),
		} ) );

	return { query, history };
}

/**
 * Normalize a RAG result into `{answer, sources, metadata}` across the REST
 * result, legacy and outcome shapes.
 *
 * @param {Object} result Raw RAG result.
 * @return {Object} Normalized `{answer, sources, metadata}`.
 */
export function normalizeRagResult( result ) {
	if ( ! result || typeof result !== 'object' ) {
		return { answer: '', sources: [], metadata: {} };
	}

	const legacy =
		result.legacy && typeof result.legacy === 'object' ? result.legacy : {};

	const normalizedMetadata =
		result.metadata && typeof result.metadata === 'object'
			? { ...result.metadata }
			: legacy.metadata && typeof legacy.metadata === 'object'
			? { ...legacy.metadata }
			: {};

	if (
		! normalizedMetadata.reasoning_content &&
		typeof result.diagnostics?.reasoning_content === 'string'
	) {
		normalizedMetadata.reasoning_content =
			result.diagnostics.reasoning_content;
	}

	const normalizedReferences = Array.isArray( result.references )
		? result.references
				.filter( ( reference ) => reference && reference.url )
				.map( ( reference ) => ( {
					title: reference.title || '',
					url: reference.url,
				} ) )
		: [];

	const answer =
		typeof result.answer === 'string'
			? result.answer
			: typeof result.outcome?.answer === 'string'
			? result.outcome.answer
			: typeof legacy.answer === 'string'
			? legacy.answer
			: typeof legacy.response === 'string'
			? legacy.response
			: '';

	const sources = Array.isArray( result.sources )
		? result.sources
		: Array.isArray( result.outcome?.sources )
		? result.outcome.sources
		: Array.isArray( legacy.sources )
		? legacy.sources
		: normalizedReferences;

	return {
		...result,
		answer,
		sources,
		metadata: normalizedMetadata,
	};
}

/**
 * Build the backend request field set (shared by SSE and REST).
 *
 * @param {Object} config         Block configuration.
 * @param {string} query          Current user query.
 * @param {Array}  history        Prior conversation turns.
 * @param {string} conversationId Session-scoped conversation id.
 * @return {Object} Request fields.
 */
function buildRagFields( config, query, history, conversationId ) {
	const guest = config.guestAccess || {};
	return {
		query,
		connection_name: config.connectionId,
		embedding_model_key: config.embeddingModelKey,
		llm_model_id: config.llmModelId,
		agentic_model: config.agenticModelId || '',
		rerank_model_id: config.rerankModelId || '',
		evaluator_model: config.evaluatorModelId || '',
		prompt_id: parseInt( config.promptId, 10 ) || 0,
		security_prompt_id: parseInt( config.securityPromptId, 10 ) || 0,
		evaluation_prompt_id: parseInt( config.evaluationPromptId, 10 ) || 0,
		messages: history,
		conversation_id: conversationId,
		guest_access_nonce: guest.nonce || '',
		guest_access_block_id: guest.blockId || '',
		guest_access_post_id: String( guest.postId || 0 ),
	};
}

/**
 * Build the admin-ajax FormData for the SSE stream request.
 *
 * @param {Object} sseConfig `{ajaxUrl, nonce}`.
 * @param {Object} fields    Request fields.
 * @return {FormData} Form data.
 */
function buildFormData( sseConfig, fields ) {
	const formData = new FormData();
	formData.append( 'action', 'gregius_data_rag_stream' );
	formData.append( 'nonce', sseConfig.nonce );
	formData.append( 'query', fields.query );
	formData.append( 'connection_name', fields.connection_name );
	formData.append( 'embedding_model_key', fields.embedding_model_key );
	formData.append( 'llm_model_id', fields.llm_model_id );
	formData.append( 'agentic_model', fields.agentic_model );
	formData.append( 'rerank_model_id', fields.rerank_model_id );
	formData.append( 'evaluator_model', fields.evaluator_model );
	formData.append( 'prompt_id', String( fields.prompt_id ) );
	formData.append( 'security_prompt_id', String( fields.security_prompt_id ) );
	formData.append(
		'evaluation_prompt_id',
		String( fields.evaluation_prompt_id )
	);
	formData.append( 'messages', JSON.stringify( fields.messages ) );
	formData.append( 'conversation_id', fields.conversation_id );
	formData.append( 'guest_access_nonce', fields.guest_access_nonce );
	formData.append( 'guest_access_block_id', fields.guest_access_block_id );
	formData.append( 'guest_access_post_id', fields.guest_access_post_id );
	return formData;
}

/**
 * Log a streaming failure via the existing telemetry action (fire-and-forget).
 *
 * @param {string} errorType      Error type (network, timeout, http_error, ...).
 * @param {number} elapsedMs      Time elapsed before failure.
 * @param {Object} config         Block configuration.
 * @param {string} partialContent Content received before failure.
 */
function logStreamingFailure( errorType, elapsedMs, config, partialContent ) {
	const sseConfig = getSseConfig();
	if ( ! sseConfig || ! sseConfig.ajaxUrl ) {
		return;
	}

	const formData = new FormData();
	formData.append( 'action', 'gregius_data_log_streaming_failure' );
	formData.append( 'nonce', sseConfig.nonce );
	formData.append( 'error_type', errorType );
	formData.append( 'elapsed_ms', String( elapsedMs ) );
	formData.append(
		'partial_content_length',
		String( ( partialContent || '' ).length )
	);
	formData.append( 'model_id', config.llmModelId || '' );
	formData.append( 'connection_id', config.connectionId || '' );

	fetch( sseConfig.ajaxUrl, {
		method: 'POST',
		body: formData,
		credentials: 'same-origin',
	} ).catch( () => {
		// Silently ignore logging failures.
	} );
}

/**
 * Build a cumulative streaming yield from accumulated text/reasoning.
 *
 * Only adds a part once it has content (an empty trailing part is destructive).
 *
 * @param {string} streamedText     Accumulated answer text.
 * @param {string} streamedReasoning Accumulated reasoning text.
 * @return {Object} ChatModelRunResult.
 */
function buildStreamingYield( streamedText, streamedReasoning ) {
	const content = [];
	const reasoning = stripInvisibleUnicode( streamedReasoning );
	const text = stripInvisibleUnicode( streamedText );

	if ( reasoning ) {
		content.push( { type: 'reasoning', text: reasoning } );
	}
	if ( text ) {
		content.push( { type: 'text', text } );
	}

	return { content };
}

/**
 * Finalize a normalized result into a ChatModelRunResult.
 *
 * The final answer is `result.answer` (REPLACING the accumulated streamed
 * text, never appending to it). Final reasoning is
 * `metadata.reasoning_content` else accumulated streamed reasoning. The raw
 * answer (still carrying inline `[Source N]` markers) is stored as the text
 * part — marker→link conversion happens at RENDER time (see
 * `utils/markdown.js`) so the references list can honor the only-cited rule.
 *
 * @param {Object} normalized        Normalized RAG result.
 * @param {string} streamedText      Accumulated answer text.
 * @param {string} streamedReasoning Accumulated reasoning text.
 * @param {string} thinking          Thinking content.
 * @yield {Object} ChatModelRunResult.
 */
function* finalizeResult(
	normalized,
	streamedText,
	streamedReasoning,
	thinking
) {
	const answer = stripInvisibleUnicode( normalized.answer || streamedText || '' );
	const reasoning = stripInvisibleUnicode(
		( normalized.metadata && normalized.metadata.reasoning_content ) ||
			streamedReasoning ||
			thinking ||
			''
	);
	const citationSources = resolveCitationSources(
		normalized.metadata,
		normalized.sources
	);

	const content = [];
	if ( reasoning ) {
		content.push( { type: 'reasoning', text: reasoning } );
	}
	if ( answer ) {
		content.push( { type: 'text', text: answer } );
	}

	yield {
		content,
		metadata: {
			custom: {
				citation_sources: citationSources,
				sources: normalized.sources || [],
				reasoning_content: reasoning,
			},
		},
	};
}

/**
 * Stream a request over SSE, translating events into cumulative yields, with
 * telemetry + REST fallback on a fetch-level failure before any data.
 *
 * @param {Object} args Arguments.
 * @yield {Object} ChatModelRunResult.
 */
async function* runSse( {
	config,
	query,
	history,
	conversationId,
	abortSignal,
	sseDisabled,
} ) {
	const sseConfig = getSseConfig();
	if ( ! sseConfig ) {
		yield* runRest( { config, query, history, conversationId, abortSignal } );
		return;
	}

	const fields = buildRagFields( config, query, history, conversationId );
	const formData = buildFormData( sseConfig, fields );
	const startTime = Date.now();

	if ( config.onProgress ) {
		config.onProgress( 'analyzing', null );
	}

	let streamedText = '';
	let streamedReasoning = '';
	let thinking = '';
	let receivedAny = false;
	let receivedContent = '';

	try {
		const response = await fetch( sseConfig.ajaxUrl, {
			method: 'POST',
			body: formData,
			credentials: 'same-origin',
			signal: abortSignal,
		} );

		if ( ! response.ok ) {
			throw new Error( `HTTP error! status: ${ response.status }` );
		}

		const reader = response.body.getReader();
		const decoder = new TextDecoder();
		let buffer = '';

		while ( true ) {
			const { done, value } = await reader.read();
			if ( done ) {
				break;
			}

			buffer += decoder.decode( value, { stream: true } );
			const lines = buffer.split( '\n' );
			buffer = lines.pop() || '';

			for ( const line of lines ) {
				if ( ! line.startsWith( 'data: ' ) ) {
					continue;
				}

				let data;
				try {
					data = JSON.parse( line.slice( 6 ) );
				} catch ( error ) {
					continue; // Ignore incomplete data.
				}

				receivedAny = true;

				switch ( data.type ) {
					case 'progress':
						if ( config.onProgress ) {
							config.onProgress( data.stage, data.data );
						}
						break;

					case 'token':
						streamedText += data.content || '';
						receivedContent += data.content || '';
						yield buildStreamingYield(
							streamedText,
							streamedReasoning
						);
						break;

					case 'reasoning_token':
						streamedReasoning += data.content || '';
						yield buildStreamingYield(
							streamedText,
							streamedReasoning
						);
						break;

					case 'thinking':
						thinking = data.content || '';
						break;

					case 'complete': {
						const normalized = normalizeRagResult( data.result );
						yield* finalizeResult(
							normalized,
							streamedText,
							streamedReasoning,
							thinking
						);
						return;
					}

					case 'error':
						throw new RagError(
							data.message ||
								__( 'Streaming failed.', 'gregius-data' )
						);
				}
			}
		}

		// Stream ended without a `complete` event.
		throw new RagError(
			__( 'Streaming ended without a result.', 'gregius-data' )
		);
	} catch ( error ) {
		if ( error && error.name === 'AbortError' ) {
			return; // User cancelled the request.
		}

		if ( error instanceof RagError ) {
			throw error; // Server error — surfaced directly, no retry.
		}

		// Fetch-level failure.
		if ( ! receivedAny ) {
			// No partial data: log, disable SSE for the session, fall back.
			const elapsedMs = Date.now() - startTime;
			let errorType = 'unknown';
			if ( error && error.name === 'TypeError' && error.message.includes( 'network' ) ) {
				errorType = 'network';
			} else if ( error && error.message.includes( 'timeout' ) ) {
				errorType = 'timeout';
			} else if ( error && error.message.includes( 'HTTP error' ) ) {
				errorType = 'http_error';
			} else {
				errorType = 'connection_blocked';
			}

			logStreamingFailure( errorType, elapsedMs, config, receivedContent );
			sseDisabled.value = true;
			yield* runRest( { config, query, history, conversationId, abortSignal } );
			return;
		}

		// Partial data received: surface the real error, no retry.
		throw error;
	}
}

/**
 * Send a request over REST and yield the complete result.
 *
 * @param {Object} args Arguments.
 * @yield {Object} ChatModelRunResult.
 */
async function* runRest( { config, query, history, conversationId, abortSignal } ) {
	if ( config.onProgress ) {
		config.onProgress( 'generating', null );
	}

	const fields = buildRagFields( config, query, history, conversationId );

	let response;
	try {
		response = await apiFetch( {
			path: '/gregius-data/v1/rag/chat',
			method: 'POST',
			signal: abortSignal,
			data: fields,
		} );
	} catch ( error ) {
		if ( error && error.name === 'AbortError' ) {
			return;
		}
		throw new RagError(
			( error && error.message ) ||
				__(
					'Failed to generate answer. Please check your settings.',
					'gregius-data'
				)
		);
	}

	// The API returns `{success:false, reason, error}` on a rejected connection.
	if ( response && response.success === false ) {
		throw new RagError(
			response.error ||
				response.message ||
				__(
					'Failed to generate answer. Please check your settings.',
					'gregius-data'
				)
		);
	}

	const result = response && response.data ? response.data : response;
	yield* finalizeResult( normalizeRagResult( result ), '', '', '' );
}

/**
 * Create the assistant-ui ChatModelAdapter for the block.
 *
 * @param {Object} config Block configuration.
 * @param {string} config.connectionId          Connection name.
 * @param {string} config.embeddingModelKey      Embedding model key.
 * @param {string} config.llmModelId             Answer model id.
 * @param {string} config.agenticModelId         Agentic model id.
 * @param {string} config.rerankModelId          Rerank model id.
 * @param {string} config.evaluatorModelId       Evaluator model id.
 * @param {number} config.promptId               System prompt id.
 * @param {number} config.securityPromptId       Security prompt id.
 * @param {number} config.evaluationPromptId     Evaluation prompt id.
 * @param {boolean} config.enableStreaming       Whether to stream via SSE.
 * @param {Object} config.guestAccess            `{nonce, blockId, postId}`.
 * @param {Function} config.onProgress           Progress callback `(stage, data)`.
 * @return {Object} ChatModelAdapter.
 */
export function createRagAdapter( config ) {
	const conversationId =
		typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
			? crypto.randomUUID()
			: `conversation-${ Date.now() }`;

	// Session-scoped SSE disabled flag for auto-fallback on failure.
	const sseDisabled = { value: false };

	return {
		async *run( { messages, abortSignal } ) {
			const { query, history } = splitThreadMessages( messages );

			if ( ! query ) {
				return;
			}

			const canStream =
				config.enableStreaming !== false &&
				! sseDisabled.value &&
				!! getSseConfig();

			if ( canStream ) {
				yield* runSse( {
					config,
					query,
					history,
					conversationId,
					abortSignal,
					sseDisabled,
				} );
			} else {
				yield* runRest( { config, query, history, conversationId, abortSignal } );
			}
		},
	};
}
