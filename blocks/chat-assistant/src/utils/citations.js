/**
 * Citation and source resolution.
 *
 * Re-implements the rag-assistant citation contract without importing any
 * rag-assistant code (copy-and-freeze): resolve `metadata.citation_sources`
 * (marker-aligned, `[Source N]`) first and fall back to the flat top-level
 * `sources` chunk list, de-duplicate by URL, and — when inline `[Source N]`
 * markers are present — list only the cited sources.
 *
 * @package gregius-data
 */

import { __ } from '@wordpress/i18n';

/**
 * Decode HTML entities from a string using the browser's built-in parser.
 *
 * @param {string} text Text potentially containing HTML entities.
 * @return {string} Decoded text.
 */
export function decodeTitle( text ) {
	if ( ! text || typeof text !== 'string' ) {
		return text;
	}
	const textarea = document.createElement( 'textarea' );
	textarea.innerHTML = text;
	return textarea.value;
}

/**
 * Resolve the citation source list for an answer.
 *
 * Prefers `metadata.citation_sources` (aligned to `[Source N]` context labels)
 * and falls back to the flat top-level `sources` chunk list.
 *
 * @param {Object} metadata Answer metadata (may carry `citation_sources`).
 * @param {Array}  sources  Flat chunk list of `{url, title}` objects.
 * @return {Array} Citation source list.
 */
export function resolveCitationSources( metadata, sources ) {
	const mapped = metadata && metadata.citation_sources;
	if ( Array.isArray( mapped ) && mapped.length > 0 ) {
		return mapped;
	}
	return Array.isArray( sources ) ? sources : [];
}

/**
 * Extract cited source indices (1-based) from message content.
 *
 * @param {string} content Answer markdown content.
 * @return {Set<number>} 1-based cited indices.
 */
export function getCitedSourceIndices( content ) {
	const cited = new Set();

	if ( typeof content !== 'string' || ! content ) {
		return cited;
	}

	const regex = /\[Source\s+(\d+)\]/gi;
	let match;

	while ( ( match = regex.exec( content ) ) !== null ) {
		const index = Number.parseInt( match[ 1 ], 10 );
		if ( Number.isInteger( index ) && index > 0 ) {
			cited.add( index );
		}
	}

	return cited;
}

/**
 * Build a references list aligned with citation marker numbering.
 *
 * Applies the dedup-by-URL and only-cited-when-markers-present rules.
 *
 * @param {Object} message Assistant message (assistant-ui MessageState).
 * @return {Array} Reference entries `{citationIndex, title, url}`.
 */
export function getReferenceEntries( message ) {
	const custom = ( message && message.metadata && message.metadata.custom ) || {};
	const content =
		message && Array.isArray( message.content )
			? message.content
					.filter( ( part ) => part && part.type === 'text' )
					.map( ( part ) => part.text )
					.join( '\n' )
			: '';

	const citationSources = resolveCitationSources( custom, custom.sources );
	const citedIndices = getCitedSourceIndices( content );
	const hasInlineCitations = citedIndices.size > 0;

	if ( citationSources.length === 0 ) {
		return [];
	}

	const entries = [];
	const seenUrls = new Set();

	citationSources.forEach( ( source, idx ) => {
		const citationIndex = idx + 1;

		if ( hasInlineCitations && ! citedIndices.has( citationIndex ) ) {
			return;
		}

		const url = source && source.url ? source.url : '';
		if ( ! url || seenUrls.has( url ) ) {
			return;
		}

		seenUrls.add( url );
		entries.push( {
			citationIndex,
			title: decodeTitle(
				( source && source.title ) ||
					__( 'Untitled source', 'gregius-data' )
			),
			url,
		} );
	} );

	return entries;
}
