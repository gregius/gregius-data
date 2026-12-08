/**
 * Chat Assistant — assistant-ui thread shell.
 *
 * Composes the assistant-ui unstyled primitives (ThreadPrimitive,
 * ComposerPrimitive, MessagePrimitive) into the WP-token-styled chat surface,
 * with reasoning display, citations, progress surfacing, and stop/new-
 * conversation controls. Styled entirely via `style.scss` and
 * `--wp--preset--*` tokens — no Tailwind, no bespoke rag-assistant UI.
 *
 * @package gregius-data
 */

import { __ } from '@wordpress/i18n';
import {
	ComposerPrimitive,
	MessagePrimitive,
	ThreadPrimitive,
} from '@assistant-ui/react';
import { MarkdownText } from './utils/markdown';
import { getReferenceEntries, resolveCitationSources } from './utils/citations';
import { getProgressLabel } from './utils/progress';

/**
 * Collapsible "Reasoning" display for a reasoning part.
 *
 * @param {Object} props Component props (ReasoningMessagePartProps).
 * @return {JSX.Element} Reasoning element.
 */
function ReasoningDisplay( { text } ) {
	return (
		<details className="gdca-reasoning">
			<summary>{ __( 'Reasoning', 'gregius-data' ) }</summary>
			<div className="gdca-reasoning__content">{ text }</div>
		</details>
	);
}

/**
 * References list below an assistant message.
 *
 * @param {Object} props Component props.
 * @param {Object} props.message Assistant message.
 * @return {JSX.Element|null} References list or null.
 */
function CitationsList( { message } ) {
	const entries = getReferenceEntries( message );
	if ( entries.length === 0 ) {
		return null;
	}

	return (
		<div className="gdca-citations">
			<div className="gdca-citations__title">
				{ __( 'References:', 'gregius-data' ) }
			</div>
			<ul>
				{ entries.map( ( reference ) => (
					<li key={ reference.citationIndex }>
						<a
							href={ reference.url }
							target="_blank"
							rel="noopener noreferrer"
						>
							[{ reference.citationIndex }] { reference.title }
						</a>
					</li>
				) ) }
			</ul>
		</div>
	);
}

/**
 * A user message.
 *
 * @param {Object} props Component props.
 * @param {Object} props.message User message.
 * @return {JSX.Element} User message element.
 */
function UserMessage( { message } ) {
	const text = ( message.content || [] )
		.filter( ( part ) => part && part.type === 'text' )
		.map( ( part ) => part.text )
		.join( '\n' );

	return (
		<div className="gdca-message gdca-message--user">
			<div className="gdca-message__content">{ text }</div>
		</div>
	);
}

/**
 * An assistant message: markdown text, reasoning, citations, and errors.
 *
 * @param {Object} props Component props.
 * @param {Object} props.message Assistant message.
 * @return {JSX.Element} Assistant message element.
 */
function AssistantMessage( { message } ) {
	const custom = ( message.metadata && message.metadata.custom ) || {};
	const sources = resolveCitationSources( custom, custom.sources );
	const isError =
		message.status &&
		message.status.type === 'incomplete' &&
		message.status.reason === 'error';
	const errorMessage =
		isError && message.status.error
			? message.status.error.message || null
			: null;

	return (
		<div className="gdca-message gdca-message--assistant">
			<div className="gdca-message__content">
				<MessagePrimitive.Parts
					components={ {
						Text: () => <MarkdownText sources={ sources } />,
						Reasoning: ReasoningDisplay,
					} }
				/>

				{ isError && (
					<div className="gdca-error" role="alert">
						<strong>{ __( 'Error', 'gregius-data' ) }</strong>
						<p>
							{ errorMessage ||
								__(
									'Failed to generate answer. Please check your settings.',
									'gregius-data'
								) }
						</p>
					</div>
				) }

				<CitationsList message={ message } />
			</div>
		</div>
	);
}

/**
 * In-flight progress indicator.
 *
 * @param {Object} props Component props.
 * @param {string} props.stage Current progress stage key.
 * @param {*}      props.data  Stage payload.
 * @return {JSX.Element|null} Progress element or null.
 */
function ProgressIndicator( { stage, data } ) {
	if ( ! stage ) {
		return null;
	}

	return (
		<div className="gdca-progress" role="status">
			<span className="gdca-progress__label">
				{ getProgressLabel( stage, data ) }
			</span>
		</div>
	);
}

/**
 * The chat thread shell, driven by the provided runtime.
 *
 * @param {Object} props Component props.
 * @param {string} props.placeholder  Composer placeholder text.
 * @param {boolean} props.isRunning   Whether a run is in flight.
 * @param {string} props.progressStage Current progress stage key.
 * @param {*}      props.progressData Stage payload.
 * @param {Function} props.onNewConversation New-conversation handler.
 * @param {Function} props.onStop Stop-generation handler.
 * @return {JSX.Element} Thread element.
 */
export default function ThreadShell( {
	placeholder,
	isRunning,
	progressStage,
	progressData,
	onNewConversation,
	onStop,
} ) {
	return (
		<ThreadPrimitive.Root className="gdca-thread">
			<ThreadPrimitive.Viewport className="gdca-thread__viewport">
				<ThreadPrimitive.Messages>
					{ ( { message } ) =>
						message.role === 'user' ? (
							<UserMessage message={ message } />
						) : (
							<AssistantMessage message={ message } />
						)
					}
				</ThreadPrimitive.Messages>

				{ isRunning ? (
					<ProgressIndicator stage={ progressStage } data={ progressData } />
				) : null }

				<ThreadPrimitive.ScrollToBottom />
			</ThreadPrimitive.Viewport>

			<ComposerPrimitive.Root className="gdca-composer">
				<ComposerPrimitive.Input
					placeholder={ placeholder }
					className="gdca-composer__input"
				/>
				<div className="gdca-composer__actions">
					<button
						type="button"
						className="gdca-composer__new"
						onClick={ onNewConversation }
					>
						{ __( 'New conversation', 'gregius-data' ) }
					</button>
					{ isRunning ? (
						<button
							type="button"
							className="gdca-composer__send gdca-composer__send--stop"
							onClick={ onStop }
						>
							{ __( 'Stop', 'gregius-data' ) }
						</button>
					) : (
						<ComposerPrimitive.Send className="gdca-composer__send">
							{ __( 'Send', 'gregius-data' ) }
						</ComposerPrimitive.Send>
					) }
				</div>
			</ComposerPrimitive.Root>
		</ThreadPrimitive.Root>
	);
}
