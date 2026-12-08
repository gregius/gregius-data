/**
 * Markdown rendering for the Chat Assistant block.
 *
 * Renders assistant text through `@assistant-ui/react-markdown`
 * (react-markdown) with GFM tables (`remark-gfm`) and XSS sanitization
 * (`rehype-sanitize`, which intercepts at the rehype/HAST stage before React
 * elements are created). Invisible-Unicode smuggling characters are stripped
 * before parsing. Inline `[Source N]` citation markers are converted to
 * `[N](url)` links here, at render time.
 *
 * @package gregius-data
 */

import {
	createContext,
	useContext,
	useMemo,
} from '@wordpress/element';
import { MarkdownTextPrimitive } from '@assistant-ui/react-markdown';
import remarkGfm from 'remark-gfm';
import rehypeSanitize, { defaultSchema } from 'rehype-sanitize';

/**
 * Carries the per-message citation source list down to `MarkdownText` so the
 * `Text` component passed to `MessagePrimitive.Parts` can stay a stable
 * module-level reference. An inline `Text: () => <MarkdownText sources={…} />`
 * closure changes identity every render, which makes `MessagePrimitive.Parts`
 * remount the markdown subtree on every streamed token and resets
 * `MarkdownTextPrimitive`'s typewriter back to empty (the collapse-to-0
 * streaming oscillation).
 */
const MarkdownSourcesContext = createContext( [] );

/**
 * Provider for the current assistant message's citation source list.
 *
 * @param {Object} props Component props.
 * @param {Array}  props.sources Marker-aligned citation source list.
 * @param {*}      props.children Children.
 * @return {JSX.Element} Context provider element.
 */
export function MarkdownSourcesProvider( { sources, children } ) {
	return (
		<MarkdownSourcesContext.Provider value={ sources }>
			{ children }
		</MarkdownSourcesContext.Provider>
	);
}

/**
 * Strip invisible Unicode characters used for instruction / data smuggling.
 *
 * Mirrors the server-side `Gregius_Data_Sanitizer::strip_invisible_unicode()`:
 * unconditionally removes the tag block, bidi embeddings/overrides, word
 * joiner, BOM and supplementary variation selectors, then removes suspicious
 * runs of variation selectors (2+) and zero-width joiners (4+) while
 * preserving normal emoji and RTL shaping.
 *
 * @param {string} text Text to strip.
 * @return {string} Text without invisible smuggling characters.
 */
export function stripInvisibleUnicode( text ) {
	if ( typeof text !== 'string' ) {
		return text;
	}

	return text
		.replace(
			// eslint-disable-next-line no-misleading-character-class
			/[\u{E0000}-\u{E007F}\u{202A}-\u{202E}\u{2060}\u{FEFF}\u{E0100}-\u{E01EF}]/gu,
			''
		)
		.replace( /[\u{FE00}-\u{FE0F}]{2,}/gu, '' )
		.replace( /[\u{200B}-\u{200D}]{4,}/gu, '' );
}

/**
 * Convert inline `[Source N]` markers into markdown links `[N](url)` using the
 * marker-aligned citation source list. A marker with no matching source is
 * removed.
 *
 * @param {string} markdown Answer markdown text.
 * @param {Array}  sources  Marker-aligned citation source list.
 * @return {string} Markdown with citation markers resolved to links.
 */
export function convertCitationMarkers( markdown, sources ) {
	if ( typeof markdown !== 'string' || ! Array.isArray( sources ) ) {
		return markdown;
	}

	return markdown.replace( /\[Source\s+(\d+)\]/gi, ( match, indexText ) => {
		const sourceIndex = Number.parseInt( indexText, 10 ) - 1;
		const source = sources[ sourceIndex ];

		if ( ! source || ! source.url ) {
			return '';
		}

		return `[${ sourceIndex + 1 }](${ source.url })`;
	} );
}

/**
 * Markdown element overrides: open external links in a new tab with the safe
 * rel attributes. `rehype-sanitize` has already stripped unsafe attributes by
 * the time this renderer runs, so adding `target`/`rel` here is safe.
 */
const markdownComponents = {
	a( { node, ...props } ) {
		return <a { ...props } target="_blank" rel="noopener noreferrer" />;
	},
};

/**
 * The markdown text part renderer. Intended to be used as the `Text` component
 * of `MessagePrimitive.Parts` (a stable module-level reference — it must not
 * be re-created per render).
 *
 * Converts inline `[Source N]` markers to `[N](url)` links at RENDER time via
 * `preprocess` (the raw answer text keeps its markers so the references list
 * can honor the only-cited rule), then sanitizes the rendered output.
 *
 * Reads the citation source list from `MarkdownSourcesProvider`.
 *
 * @return {JSX.Element} MarkdownTextPrimitive element.
 */
export function MarkdownText() {
	const sources = useContext( MarkdownSourcesContext );
	const preprocess = useMemo(
		() => ( text ) => convertCitationMarkers( text, sources ),
		[ sources ]
	);

	return (
		<MarkdownTextPrimitive
			remarkPlugins={ [ remarkGfm ] }
			rehypePlugins={ [ [ rehypeSanitize, defaultSchema ] ] }
			components={ markdownComponents }
			preprocess={ preprocess }
			className="gdca-markdown"
		/>
	);
}
