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
import { useRef, useState } from '@wordpress/element';
import {
	ActionBarPrimitive,
	ComposerPrimitive,
	MessagePrimitive,
	ThreadPrimitive,
} from '@assistant-ui/react';
import { MarkdownText, MarkdownSourcesProvider } from './utils/markdown';
import { getReferenceEntries, resolveCitationSources } from './utils/citations';
import { getProgressLabel } from './utils/progress';

/**
 * Plain-text renderer for user message parts.
 *
 * @param {Object} props Component props (TextMessagePartProps).
 * @param {string} props.text User message text.
 * @return {JSX.Element} User text element.
 */
function UserText( { text } ) {
	return <p>{ text }</p>;
}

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
 * @return {JSX.Element} User message element.
 */
function UserMessage() {
	return (
		<MessagePrimitive.Root className="gdca-message gdca-message--user">
			<div className="gdca-message__content">
				<MessagePrimitive.Parts
					components={ { Text: UserText } }
				/>
			</div>
		</MessagePrimitive.Root>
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

	// Copy success feedback (screen-reader announcement, cleared so a repeat
	// copy re-announces).
	const [ copiedNotice, setCopiedNotice ] = useState( '' );
	const copiedTimerRef = useRef( null );
	const handleCopied = () => {
		setCopiedNotice( __( 'Copied', 'gregius-data' ) );
		if ( copiedTimerRef.current ) {
			clearTimeout( copiedTimerRef.current );
		}
		copiedTimerRef.current = setTimeout( () => {
			setCopiedNotice( '' );
		}, 1600 );
	};

	return (
		<MessagePrimitive.Root className="gdca-message gdca-message--assistant">
			<div className="gdca-message__content">
				<MarkdownSourcesProvider sources={ sources }>
					<MessagePrimitive.Parts
						components={ {
							Text: MarkdownText,
							Reasoning: ReasoningDisplay,
						} }
					/>
				</MarkdownSourcesProvider>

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

				<span
					className="gdca-screen-reader-text"
					role="status"
					aria-live="polite"
				>
					{ copiedNotice }
				</span>

				<ActionBarPrimitive.Root
					className="gdca-actionbar"
					hideWhenRunning
				>
					<ActionBarPrimitive.Copy
						className="gdca-actionbar__btn"
						aria-label={ __( 'Copy', 'gregius-data' ) }
						copiedDuration={ 1500 }
						onClick={ handleCopied }
					>
						<svg
							className="gdca-icon-copy"
							width="20"
							height="20"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							strokeWidth="2"
							strokeLinecap="round"
							strokeLinejoin="round"
							aria-hidden="true"
						>
							<rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
							<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
						</svg>
						<svg
							className="gdca-icon-check"
							width="20"
							height="20"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							strokeWidth="2"
							strokeLinecap="round"
							strokeLinejoin="round"
							aria-hidden="true"
						>
							<polyline points="20 6 9 17 4 12" />
						</svg>
					</ActionBarPrimitive.Copy>
					<ActionBarPrimitive.Reload
						className="gdca-actionbar__btn"
						aria-label={ __( 'Regenerate', 'gregius-data' ) }
					>
						<svg
							width="20"
							height="20"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							strokeWidth="2"
							strokeLinecap="round"
							strokeLinejoin="round"
							aria-hidden="true"
						>
							<polyline points="23 4 23 10 17 10" />
							<path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10" />
						</svg>
					</ActionBarPrimitive.Reload>
				</ActionBarPrimitive.Root>
			</div>
		</MessagePrimitive.Root>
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
							<UserMessage />
						) : (
							<AssistantMessage message={ message } />
						)
					}
				</ThreadPrimitive.Messages>

				{ isRunning ? (
					<ProgressIndicator stage={ progressStage } data={ progressData } />
				) : null }

				<ThreadPrimitive.ScrollToBottom
					className="gdca-scroll-bottom"
					aria-label={ __( 'Scroll to latest', 'gregius-data' ) }
				>
					<svg
						width="20"
						height="20"
						viewBox="0 0 24 24"
						fill="none"
						stroke="currentColor"
						strokeWidth="2"
						strokeLinecap="round"
						strokeLinejoin="round"
						aria-hidden="true"
					>
						<line x1="12" y1="5" x2="12" y2="19" />
						<polyline points="19 12 12 19 5 12" />
					</svg>
				</ThreadPrimitive.ScrollToBottom>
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
						aria-label={ __(
							'Start new conversation',
							'gregius-data'
						) }
					>
						<svg
							width="20"
							height="20"
							fill="currentColor"
							aria-hidden="true"
							viewBox="0 0 16 16"
						>
							<path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4" />
						</svg>
						<span className="gdca-screen-reader-text">
							{ __( 'New', 'gregius-data' ) }
						</span>
					</button>
					{ isRunning ? (
						<button
							type="button"
							className="gdca-composer__send gdca-composer__send--stop"
							onClick={ onStop }
							aria-label={ __(
								'Stop generating answer',
								'gregius-data'
							) }
						>
							<svg
								width="20"
								height="20"
								viewBox="0 0 20 20"
								fill="currentColor"
								aria-hidden="true"
							>
								<rect x="5" y="5" width="10" height="10" rx="1.5" />
							</svg>
							<span className="gdca-screen-reader-text">
								{ __( 'Stop', 'gregius-data' ) }
							</span>
						</button>
					) : (
						<ComposerPrimitive.Send
							className="gdca-composer__send"
							aria-label={ __( 'Send question', 'gregius-data' ) }
						>
							<svg
								width="20"
								height="20"
								viewBox="0 0 20 20"
								fill="currentColor"
								aria-hidden="true"
							>
								<path d="M8.99992 16V6.41407L5.70696 9.70704C5.31643 10.0976 4.68342 10.0976 4.29289 9.70704C3.90237 9.31652 3.90237 8.6835 4.29289 8.29298L9.29289 3.29298L9.36907 3.22462C9.76184 2.90427 10.3408 2.92686 10.707 3.29298L15.707 8.29298L15.7753 8.36915C16.0957 8.76192 16.0731 9.34092 15.707 9.70704C15.3408 10.0732 14.7618 10.0958 14.3691 9.7754L14.2929 9.70704L10.9999 6.41407V16C10.9999 16.5523 10.5522 17 9.99992 17C9.44764 17 8.99992 16.5523 8.99992 16Z" />
							</svg>
							<span className="gdca-screen-reader-text">
								{ __( 'Ask', 'gregius-data' ) }
							</span>
						</ComposerPrimitive.Send>
					) }
				</div>
			</ComposerPrimitive.Root>
		</ThreadPrimitive.Root>
	);
}
