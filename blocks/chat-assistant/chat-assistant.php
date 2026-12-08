<?php
/**
 * Chat Assistant Block Registration
 *
 * Registers the Chat Assistant block (assistant-ui chat shell) and handles
 * asset loading. Re-implements the rag-assistant block's bootstrap with the
 * `chat-assistant` convention — rag-assistant is frozen and only read as a
 * reference pattern, never imported or modified.
 *
 * @package gregius-data
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the Chat Assistant block using metadata from block.json.
 *
 * @see https://developer.wordpress.org/reference/functions/register_block_type/
 */
function gregius_data_chat_assistant_block_init() {
	register_block_type( __DIR__ . '/build' );
}
add_action( 'init', 'gregius_data_chat_assistant_block_init' );

/**
 * Sets translations for the Chat Assistant block.
 */
function gregius_data_chat_assistant_block_set_translations() {
	wp_set_script_translations(
		'gregius-data-chat-assistant-editor-script',
		'gregius-data',
		plugin_dir_path( __FILE__ ) . 'languages'
	);
}
add_action( 'init', 'gregius_data_chat_assistant_block_set_translations' );

/**
 * Enqueue SSE configuration for the Chat Assistant frontend.
 *
 * Provides the AJAX URL and nonce for SSE streaming requests under a DISTINCT
 * global (`gregiusDataChatAssistantSSE`), so the SSE path works on pages that
 * contain only this block (or both blocks). The nonce action string
 * `gregius_data_rag_stream` is frozen and shared with rag-assistant.
 */
function gregius_data_chat_assistant_enqueue_sse_config() {
	// Only enqueue on frontend when the block is present.
	if ( is_admin() ) {
		return;
	}

	// Check if any Chat Assistant blocks are in the content.
	global $post;
	if ( ! $post || ! has_block( 'gregius-data/chat-assistant', $post ) ) {
		return;
	}

	// Get the view script handle from block.json metadata.
	$script_handle = 'gregius-data-chat-assistant-view-script';

	// Localize SSE config for the frontend script.
	wp_localize_script(
		$script_handle,
		'gregiusDataChatAssistantSSE',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'gregius_data_rag_stream' ),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'gregius_data_chat_assistant_enqueue_sse_config' );

// Translations are automatically loaded by WordPress.org for plugins since WP 4.6.
