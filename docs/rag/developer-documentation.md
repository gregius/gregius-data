# RAG Developer Documentation

Standard: ISO/IEC/IEEE 26514:2022

## 1. Purpose and Audience

This document explains how to use, extend, and troubleshoot the RAG subsystem in Gregius Data.

It is written for two audiences:
- Core contributors maintaining RAG internals
- Third-party developers integrating or extending the RAG subsystem

This document complements:
- Requirements: [srs.md](srs.md)
- Architecture: [architecture.md](architecture.md)
- Prompt subsystem (canonical prompt contracts): [../prompt/developer-documentation.md](../prompt/developer-documentation.md)

## 2. Scope

Covered:
- Primary RAG entry points
- REST endpoints and request contracts
- RAG-specific extension hooks and custom tool integration
- Access-control customization
- Practical examples and troubleshooting

Not covered:
- End-user chat UX documentation
- Provider subsystem internals beyond their use by RAG

## 3. Quick Start

### 3.1 Generate an Answer in PHP

Use the RAG service directly when you are inside plugin code and already know the connection and model IDs. This path implements the main subsystem flow described in the SRS. [SRS: RAG-FR-01, RAG-FR-05, RAG-FR-14, RAG-FR-17]

```php
$rag = new Gregius_Data_RAG_Service( 'default', 'hashingtf-murmur3-1024' );

$result = $rag->generate_answer(
	'How do I install WordPress?',
	'gpt-4o-mini',
	array(
		'num_chunks'      => 5,
		'temperature'     => 0.7,
		'agentic_model'   => '',
		'rerank_model_id' => '',
		'messages'        => array(),
	)
);

if ( is_wp_error( $result ) ) {
	// Handle retrieval or generation failure.
} else {
	$answer  = $result['answer'] ?? '';
	$sources = $result['sources'] ?? array();
	$meta    = $result['metadata'] ?? array();
}
```

### 3.2 Call the REST Chat Endpoint

Use the REST endpoint when the caller is outside PHP plugin internals, such as a decoupled frontend or integration service. [SRS: RAG-FR-18, RAG-DR-01, RAG-DR-03]

```bash
curl -X POST https://example.com/wp-json/gregius-data/v1/rag/chat \
	-H 'Content-Type: application/json' \
	-d '{
	  "query": "How do I install WordPress?",
	  "connection_name": "default",
	  "embedding_model_key": "hashingtf-murmur3-1024",
	  "llm_model_id": "gpt-4o-mini",
	  "messages": []
	}'
```

### 3.3 Tighten Endpoint Access

RAG access is configurable and defaults to logged-in in current security hooks with fail-closed permission evaluation. Use access-level filters for stricter or intentionally broader deployment policy. [SRS: RAG-OR-01, RAG-OR-02, RAG-QR-08]

```php
add_filter( 'gregius_data_rag_access_level', function() {
	return Gregius_Data_RAG_Security_Hooks::ACCESS_CAPABILITY;
} );

add_filter( 'gregius_data_rag_required_capability', function() {
	return 'edit_posts';
} );
```

### 3.4 Deterministic Tool Overrides with Manifest

Use `forced_tool` plus `manifest` when a caller needs deterministic tool execution without relying on agentic tool selection.

Canonical contract reference:
- [RAG Manifest Contract](manifest-contract.md)

```php
$rag = new Gregius_Data_RAG_Service( 'default', 'hashingtf-murmur3-1024' );

$result = $rag->generate_answer(
	'What does this page say about eligibility?',
	'gpt-4o-mini',
	array(
		'conversation_id' => '2f4e0f0c-0d52-4886-a919-4d7774f5ecb0',
		'forced_tool'     => 'search_entity_content',
		'source'          => array(
			'type'    => 'frontend',
			'post_id' => 377,
		),
		'manifest'        => array(
			'manifest_version' => '1.0.0',
			'entity'           => array(
				'id'   => 377,
				'type' => 'page',
			),
		),
	)
);
```

## 4. Core Entry Points

### 4.1 `Gregius_Data_RAG_Service`

Source: [includes/rag/class-gregius-data-rag-service.php](../../includes/rag/class-gregius-data-rag-service.php)

Public constructor:
- `new Gregius_Data_RAG_Service( $connection_name, $embedding_model_key )`

Public methods:
- `retrieve_chunks( $query, $options = array() )`
- `generate_answer( $query, $llm_model_id, $options = array() )`
- `stream_llm( $prompt, $llm_model_id, $system_prompt, $progress_callback = null, $options = array() )`
- `append_manifest_metadata( $result, $options )`
- `get_available_tools()`
- `get_entity_content_full( $entity_id )`
- `generate_suggestions( $content, $title, $query, $llm_model_id, $post_id = 0, $exclude_questions = array() )`

Behavior notes:
- `retrieve_chunks()` resolves backend-specific retrieval and falls back when needed.
- `generate_answer()` orchestrates tool routing, retrieval, governance, and answer generation.
- `stream_llm()`, `append_manifest_metadata()`, and `get_available_tools()` form the stable v1 extension contract for custom tool handlers.
- `get_entity_content_full()` returns the uncapped current-entity content used by the `search_entity_content` tool.
- `generate_suggestions()` produces follow-up questions for the current document.
- Retrieval and generation methods (`retrieve_chunks()`, `generate_answer()`, `stream_llm()`, `get_entity_content_full()`, `generate_suggestions()`) depend on configured connection and model registry data. `append_manifest_metadata()` (pure array/hash manipulation) and `get_available_tools()` (static registry passed through the `gregius_data_rag_tools` filter) do not.

Conversation memory buffer:
- When `generate_answer()` receives a `conversation_id`, it populates `$options['messages']` from the server transcript (`Gregius_Data_Interaction::get_conversation_transcript`) via `build_conversation_buffer()`, so routing and the answer share one authoritative history.
- The buffer is a contiguous suffix starting at the consumer-confirmed `fold_index` (`gregius_data_rag_conversation_fold_index` filter; default `0`). The summary covers `turns[0..fold_index)`, the buffer `turns[fold_index..]` — XOR by construction.
- Token budget (`gregius_data_rag_conversation_token_budget`, default `2000`): when exceeded, `gregius_data_rag_memory_fold` fires to request summary advancement instead of dropping unsummarized turns.
- With no `conversation_id`, client-supplied `messages` are used as-is (stateless callers: abilities, CLI, MCP).

Use this class when you need plugin-internal access to the full RAG pipeline without going through REST. [SRS: RAG-FR-05 to RAG-FR-17]

### 4.2 Coverage Gate

Source: [includes/rag/class-gregius-data-coverage-gate.php](../../includes/rag/class-gregius-data-coverage-gate.php)

Public API:
- `new Gregius_Data_Coverage_Gate( $relevance_threshold = 0.0 )`
- `evaluate( $chunks, $intent, $slots )`

`evaluate()` maps each required slot to qualifying evidence chunks and returns a decision payload:
`{ intent, required_slots, slot_entities, covered_slots, uncovered_slots, chunks_per_slot, primary_chunks_per_slot, decision, evidence_count, threshold_used, fallback_used }`, where `decision` is `full`, `partial`, or `abstain`. `$intent` is `compare` or `single`; `$slots` is a slot-name → entity-string map.

Purpose:
- Evaluate evidence coverage for supported intents.
- Return `full`, `partial`, or `abstain` decisions before final synthesis.

This class is an internal governance component rather than the primary integration surface, but its decision model is important when debugging partial or abstain outcomes. [SRS: RAG-FR-15, RAG-FR-16, RAG-QR-02]

### 4.3 Tool Handlers

Source: [includes/rag/class-gregius-data-rag-service.php](../../includes/rag/class-gregius-data-rag-service.php)

`generate_answer()` dispatches to a tool handler based on tool selection or deterministic rules. The base tools are `search_content`, `compare_content`, `summarize_conversation`, `respond_directly`, and `clarify_previous`; `search_entity_content` is registered separately by `Gregius_Data_Entity_Content_Tool` via the `gregius_data_rag_tools` filter.

**`synthesize_search_content()`** (tool `search_content`)
- Return contract: `{ answer, sources, chunks, metadata }`
- Standard single-entity retrieval and answer generation.
- `chunks` contains the final selected chunk set used for context assembly.

**`handle_compare_content()`** (tool `compare_content`)
- Return contract: `{ answer, sources, chunks, metadata }`
- Per-entity retrieval with merge/dedup/rerank, coverage gate evaluation, and comparison synthesis.
- `chunks` is populated in all three return paths:
  - **Abstain** (no coverage): uses `$all_chunks` — the full merged candidate set.
  - **LLM failure fallback**: uses `$synthesis_chunks` — the balanced synthesis chunk set.
  - **Success**: uses `$synthesis_chunks` — the balanced synthesis chunk set.
- The `chunks` key feeds `format_json_output()` (via the `Gregius_Data_Format_Json_Output` trait), which extracts `retrieved_contexts` for evaluation dataset capture. Without it, `compare_content` tool results would record empty retrieved contexts.

**`handle_summarize_conversation()`** (tool `summarize_conversation`), **`handle_respond_directly()`** (tool `respond_directly`), and **`handle_clarify_previous()`** (tool `clarify_previous`) handle conversation summary, direct (no-search) responses, and clarification of the prior answer respectively.

[SRS: RAG-FR-05 to RAG-FR-17]

### 4.4 Evaluator Model + Corrective Loop

Source: [includes/rag/class-gregius-data-rag-service.php](../../includes/rag/class-gregius-data-rag-service.php)

An optional **evaluator model** (TypeSafe Jev, model type `evaluator`) grades whether the retrieved context is sufficient, and drives a bounded corrective step. Configure it per block via `evaluatorModelId` + `evaluationPromptId` (or per request via `evaluator_model` + `evaluation_prompt_id`).

Behavior:

- **Observe-only evaluator.** Jev answers a single typed question ("does the context sufficiently answer the query?"). The evaluation prompt selects the primitive — `Noul` (probability thresholded by `gregius_data_rag_evaluator_threshold`, default `0.5`), `Choice` (a designated sufficient option), or `Score` (a designated sufficient level) — and the evaluator maps the answer into `correct | insufficient`. The verdict is recorded in `metadata.retrieval.evaluation` (`final_verdict`, `score`, `reformulations`, `passes`) but **never gates generation** — the general-model evaluator is intentionally telemetry, not a quality gate.
- **Model-selected corrective step.** When retrieval returns no chunks, or the evaluator grades `insufficient`, the agentic model chooses between `rewrite_query` (search again with new keywords + a reason) and `respond_directly` (stop and finalize), via a narrow tool surface. Rewrites are bounded by `gregius_data_rag_evaluator_max_reformulations` (default `1`).
- **Grounded negation terminal.** When no answer is found, the terminal response states honestly what was (and was not) found — it never invents, never asks a follow-up question. Under-specified queries still clarify at the initial routing gate (`is_under_specified_query` → `respond_directly`).
- **Fails open.** Evaluator timeout/rate-limit/malformed response never blocks the answer.

Relevant filters: `gregius_data_rag_evaluator_threshold` (float, default 0.5), `gregius_data_rag_evaluator_max_reformulations` (int, default 1), `gregius_data_rag_evaluator_retry_attempts` (int, default 1).

The evaluator model resolution and retry-once loop are shared with the
connection-free engine `Gregius_Data_Evaluator`
([../../includes/ai/class-gregius-data-evaluator.php](../../includes/ai/class-gregius-data-evaluator.php)),
which also backs the public `gregius_data_evaluate_batch()` entry point (see
[docs/rag-evaluation](../rag-evaluation/developer-documentation.md)).

**Disambiguation:**

- **Runtime evaluator model** (site owner, block selector, fires automatically on the single search path) is distinct from the **`gregius-data evaluation` CLI** (developer QA / ragas artifact generation — see `docs/rag-evaluation`).
- **Rerank** (a ranking model scoring candidate relevance) is distinct from the **evaluator** (a go/no-go sufficiency judgment). Both are optional and independent.

### 4.5 Citation Resolver

Source: [includes/rag/class-gregius-data-citation-resolver.php](../../includes/rag/class-gregius-data-citation-resolver.php)

Public API:
- `Gregius_Data_Citation_Resolver::resolve_references( $content, $citation_sources = array(), $sources = array() )` (static)

Builds an ordered server-side reference list from `[Source N]` markers in the answer content, mirroring the frontend citation logic so references stay portable across consumers. Prefers the ordered `citation_sources` array and falls back to `sources`; returns `{ citationIndex, title, url }` entries.

### 4.6 Entity Content Tool

Source: [includes/rag/class-gregius-data-entity-content-tool.php](../../includes/rag/class-gregius-data-entity-content-tool.php)

Registers the `search_entity_content` tool (single-document, grounded retrieval for the current entity).

Public API:
- `Gregius_Data_Entity_Content_Tool::init()`
- `register_tools( $tools )`
- `handle_search_entity_content( $result, $tool_name, $tool_context )`

`init()` wires the tool definition (`gregius_data_rag_tools`) and its handler (`gregius_data_rag_tool_search_entity_content`). Constant `MAX_CONTENT_CHARS = 24000` caps the document content sent to the answer model.

### 4.7 Entity Grounding

Source: [includes/rag/class-gregius-data-entity-grounding.php](../../includes/rag/class-gregius-data-entity-grounding.php)

Grounds tool routing in the current entity (the post/page the RAG block is rendered on).

Public API:
- `new Gregius_Data_Entity_Grounding()`
- `capture_entity( $query, $options, $user_id )`
- `inject_routing_grounding( $system_prompt )`

The constructor registers `capture_entity()` on `gregius_data_rag_request` (priority 10) and `inject_routing_grounding()` on `gregius_data_rag_tool_selection_system_prompt` (priority 20). It injects a "currently viewing" descriptor that instructs the router to use `search_entity_content` only for questions about the current document.

### 4.8 Manifest Validator

Source: [includes/rag/class-gregius-data-manifest-validator.php](../../includes/rag/class-gregius-data-manifest-validator.php)

Canonical validator for the RAG request manifest contract.

Public API (all static):
- `Gregius_Data_Manifest_Validator::normalize( $raw )`
- `Gregius_Data_Manifest_Validator::is_supported_version( $version )`
- `Gregius_Data_Manifest_Validator::empty_manifest()`

Constants: `SCHEMA_VERSION = '1.0.0'`, `MIN_VERSION = '1.0.0'`.

`normalize()` returns a fully-normalized manifest array with safe defaults for `manifest_version`, `state`, `entity`, and `search_capabilities`; it never throws. See [manifest-contract.md](manifest-contract.md).

## 5. REST API Entry Points

Inactive connections (since 1.2.2):
- `POST /rag/chat` and `POST /rag/action` guard for an inactive connection before
  opening one and return the canonical graceful response — HTTP `200`
  `{ "success": false, "reason": "inactive", "error": "Connection is inactive" }` —
  instead of a server error. See
  [../schema/developer-documentation.md §3.3](../schema/developer-documentation.md#33-connection-and-settings-services).
- The SSE stream (admin-ajax action `gregius_data_rag_stream`) also fails closed on
  an inactive connection (since 2.0.0), symmetric with the REST guard: it emits an
  SSE `error` event (`{"type":"error","message":"Connection is inactive"}`) instead
  of streaming an answer.

### 5.1 `POST /wp-json/gregius-data/v1/rag/chat`

Source: [includes/api/class-gregius-data-rest-rag-controller.php](../../includes/api/class-gregius-data-rest-rag-controller.php)

Required request fields:
- `query`
- `connection_name`
- `embedding_model_key`
- `llm_model_id`

Optional request fields:
- `num_chunks`
- `post_types`
- `temperature`
- `agentic_model`
- `rerank_model_id`
- `evaluator_model`
- `conversation_id`
- `prompt_id`
- `security_prompt_id`
- `evaluation_prompt_id`
- `source_turn_index`
- `messages`
- `source`
- `metadata_filter`
- `metadata_manifest`
- `manifest`
- `forced_tool`

Key behavior:
- Missing required fields return a structured `WP_Error` response.
- `post_types` are only passed through when explicitly present in the JSON body.
- `messages` are sanitized to allow only supported roles and sanitized content.
- `metadata_filter` and `metadata_manifest` are accepted as structured arrays and normalized to array defaults when absent or invalid.
- `manifest` is accepted as a structured payload and normalized by the canonical validator before tool handlers consume it.
- `forced_tool` executes deterministically when it matches a registered tool (`gregius_data_rag_tools`; for example `search_content`, `compare_content`, `search_entity_content`); unsupported values fall back to standard routing.
- Retrieval providers must preserve empty metadata filter object semantics (`{}`) at SQL transport boundaries for JSONB containment parity.
- Fixed-window route throttling is applied before generation and returns HTTP 429 (`gregius_data_rate_limited`) when exceeded.
- Successful responses return `success: true` and a `data` payload.

Implements the main external contract for RAG chat. [SRS: RAG-FR-01 to RAG-FR-04, RAG-FR-18, RAG-DR-01 to RAG-DR-11]

### 5.2 `POST /wp-json/gregius-data/v1/rag/action`

Purpose:
- Execute a user-triggerable RAG tool directly without requiring LLM tool selection.

Required request fields:
- `action`
- `connection_name`
- `llm_model_id`

Optional request fields:
- `embedding_model_key`
- `params`
- `conversation_id`
- `messages`
- `manifest`

Key behavior:
- Uses the same tool-definition registry as agentic routing.
- Rejects unknown actions.
- Rejects tools that are not explicitly marked with `user_action` metadata.
- Invokes the matching dynamic handler filter `gregius_data_rag_tool_{action}`.
- Fixed-window route throttling is applied before action execution and returns HTTP 429 (`gregius_data_rate_limited`) when exceeded.

Use this endpoint for direct user-triggered workflows such as custom action buttons in a chat UI. [SRS: RAG-FR-19, RAG-FR-21, RAG-DR-09, RAG-DR-10]

### 5.3 `GET /wp-json/gregius-data/v1/rag/actions`

Purpose:
- Discover tools that are safe and intended for direct user triggering.

Required query field:
- `connection_name`

Response behavior:
- Returns only tools that include `user_action` metadata.
- Includes action name, description, label, icon, and parameter schema.

Use this endpoint to drive client-side menus or action buttons without hardcoding available actions. [SRS: RAG-FR-20, RAG-DR-09]

## 5.4 Journey Continuity Endpoints (`POST /wp-json/gregius-data/v1/rag/journey/...`)

Source: [includes/api/class-gregius-data-rest-rag-journey-controller.php](../../includes/api/class-gregius-data-rest-rag-journey-controller.php)

**Purpose:**
Guest users without WordPress accounts can resume a conversation across page loads or block instances. The journey controller hydrates conversation history from canonical interaction storage and supports a one-time continuation token so a decoupled frontend can hand a conversation to a new page or view. All three routes are `POST`.

**Guest Session Ownership:**
- Guests are identified by a hashed session credential (`Gregius_Data_Interaction::get_guest_session_hash()`) derived from WordPress authentication salts and stored in a cookie.
- Journey reads (`consume`, `history`) validate that the caller may read the interaction: an administrator always may; a logged-in user must be the interaction author; a guest must match the stored `_gregius_interaction_guest_session_hash` via constant-time `hash_equals`.
- First-claim binding: legacy guest interactions without a stored hash are claimed by the first guest to read them (the stored hash is set to the caller's hash on first read).

### 5.4.1 `POST /wp-json/gregius-data/v1/rag/journey/issue`

**Purpose:**
Issue a one-time continuation token for a conversation.

**Required request field:**
- `conversation_id` (string): Conversation UUID.

**Request behavior:**
- Validates `conversation_id` and resolves its hydration payload (which also enforces read permission for the caller).
- Stores a transient token bound to `{ conversation_id, user_id, guest_session, created_at }` with a fixed TTL.

**Response:**
```json
{ "success": true, "data": { "token": "uuid" } }
```

**Errors:**
- Invalid/unknown conversation id (`WP_Error`).

**Implements:** [SRS: RAG-FR-30, RAG-OR-09]

### 5.4.2 `POST /wp-json/gregius-data/v1/rag/journey/consume`

**Purpose:**
Redeem a one-time continuation token and return the conversation hydration payload.

**Required request field:**
- `token` (string): One-time continuation token from `issue`.

**Request behavior:**
- Validates the token (must exist and not be consumed), then deletes it (single use).
- For a user-bound token the current user must match; for a guest-bound token the current guest session hash must match (`hash_equals`).

**Response:** `{ "success": true, "data": <hydration payload> }` (shape in 5.4.4).

**Errors:**
- `gregius_data_rag_journey_token_invalid` (404): token missing or already consumed.
- `gregius_data_rag_journey_user_mismatch` (403): user-bound token used by a different user.
- `gregius_data_rag_journey_guest_session_mismatch` (403): guest-bound token used by a different session.

**Implements:** [SRS: RAG-FR-31, RAG-DR-14, RAG-OR-09]

### 5.4.3 `POST /wp-json/gregius-data/v1/rag/journey/history`

**Purpose:**
Return the conversation hydration payload directly by conversation id (no token required).

**Required request field:**
- `conversation_id` (string): Conversation UUID.

**Request behavior:**
- Resolves the canonical RAG interaction for the conversation and enforces read permission (`can_read_interaction_post`), including guest first-claim binding.

**Response:** `{ "success": true, "data": <hydration payload> }` (shape in 5.4.4).

**Errors:**
- `gregius_data_rag_journey_not_found` (404): conversation not found.
- `rest_forbidden` (401/403): caller cannot read the interaction.

**Implements:** [SRS: RAG-FR-32, RAG-DR-14, RAG-OR-09]

### 5.4.4 Hydration payload

`consume` and `history` return the same hydration shape (`issue` returns a token instead):

```json
{
  "success": true,
  "data": {
    "conversation_id": "uuid",
    "interaction_id": 1234,
    "messages": [
      { "role": "user", "content": "...", "timestamp": "..." },
      { "role": "assistant", "content": "...", "sources": [], "references": [], "metadata": {}, "thinking": "", "timestamp": "..." }
    ]
  }
}
```

The payload is reconstructed from the stored interaction turns (`_gregius_interaction_data.turns`), with `Gregius_Data_Citation_Resolver` rebuilding assistant `references`.

## 6. Extension Points

### 6.1 Request Lifecycle Hooks

Verified hooks:
- `gregius_data_rag_request`
- `gregius_data_rag_complete`
- `gregius_data_rag_error`

Use these to observe request start, success, and failure paths for analytics or logging.

### 6.2 Retrieval and Response Hooks

Verified hooks and filters:
- `gregius_data_rag_search_query`
- `gregius_data_rag_chunks`
- `gregius_data_rag_context`
- `gregius_data_rag_sources`
- `gregius_data_rag_response`

These are the main extension points for query rewriting, evidence shaping, prompt context customization, source filtering, and final response mutation. [SRS: RAG-FR-21]

Example: override the search query before retrieval.

```php
add_filter( 'gregius_data_rag_search_query', function( $search_query, $query, $options ) {
	if ( false !== stripos( $query, 'wp cli' ) ) {
		return 'WP-CLI command line';
	}

	return $search_query;
}, 10, 3 );
```

### 6.3 Governance and Policy Hooks

Verified hooks and filters:
- `gregius_data_rag_threshold_profile`
- `gregius_data_rag_policy_query_class`
- `gregius_data_rag_policy_retrieval_mode`
- `gregius_data_rag_retrieval_policy`
- `gregius_data_rag_rerank_policy`
- `gregius_data_rag_abstain_message`
- `gregius_data_rag_governance_decision`

These control or observe retrieval-mode resolution, acceptance thresholds, rerank policy, abstain messaging, and final governance outcomes. [SRS: RAG-FR-14, RAG-FR-15, RAG-FR-16, RAG-QR-04, RAG-QR-05]

Example: force conceptual queries to semantic mode.

```php
add_filter( 'gregius_data_rag_policy_retrieval_mode', function( $mode, $connection_name, $intent, $options, $query, $query_class ) {
	if ( 'conceptual' === $query_class ) {
		return 'semantic';
	}

	return $mode;
}, 10, 6 );
```

### 6.4 Tool Registration and Custom Action Hooks

Verified hooks and filters:
- `gregius_data_rag_tools`
- `gregius_data_rag_tool_{tool_name}`
- `gregius_data_rag_tool_executed`

Use these when you need to add a new tool that can be selected by the agentic model or triggered directly by users.

Example: register a user-triggerable custom tool and its handler.

```php
add_filter( 'gregius_data_rag_tools', function( $tools ) {
	$tools['summarize_source'] = array(
		'name'        => 'summarize_source',
		'description' => 'Summarize a specific source post.',
		'parameters'  => array(
			'type'       => 'object',
			'properties' => array(
				'post_id' => array(
					'type'        => 'integer',
					'description' => 'Post ID to summarize.',
				),
			),
			'required'   => array( 'post_id' ),
		),
		'user_action' => array(
			'label' => 'Summarize Source',
			'icon'  => 'dashicons-media-text',
		),
	);

	return $tools;
} );

add_filter( 'gregius_data_rag_tool_summarize_source', function( $result, $tool_name, $tool_context ) {
	$post_id = absint( $tool_context['tool_selection']['post_id'] ?? 0 );
	$post    = $post_id ? get_post( $post_id ) : null;

	if ( ! $post ) {
		return new WP_Error( 'gregius_data_missing_post', 'Post not found.' );
	}

	return array(
		'answer'  => wp_trim_words( wp_strip_all_tags( $post->post_content ), 40 ),
		'sources' => array(
			array(
				'post_id' => $post->ID,
				'title'   => get_the_title( $post ),
				'url'     => get_permalink( $post ),
			),
		),
		'metadata' => array(
			'tool'    => $tool_name,
			'trigger' => $tool_context['trigger'] ?? 'unknown',
		),
	);
}, 10, 3 );
```

### 6.5 Access-Control Hooks

Verified hooks and filters:
- `gregius_data_rag_endpoint_permission`
- `gregius_data_rag_access_level`
- `gregius_data_rag_required_capability`

Use `gregius_data_rag_endpoint_permission` for request-aware allow or deny logic, and use the other two filters to customize the default security policy. Signatures and tiers are in the canonical hook catalog (docs/hooks/developer-documentation.md). [SRS: RAG-OR-01, RAG-OR-02, RAG-QR-08]

### 6.6 Route Throttling Hooks

Verified filters:
- `gregius_data_rag_rate_limit_anonymous`
- `gregius_data_rag_rate_limit_authenticated`
- `gregius_data_rag_rate_limit_window_seconds`

Use these filters to tune fixed-window limits used by `POST /rag/chat` and `POST /rag/action`.

Verified action:
- `gregius_data_rag_rate_limit_decision`

Fires after every rate-limit evaluation — for both allowed and blocked requests. Observational only; must not mutate enforcement decisions.

Parameters (in order): `$is_blocked (bool)`, `$scope (string)`, `$endpoint (string)`, `$limit (int)`, `$window (int)`, `$current_count (int)`, `$retry_after (int)`, `$user_id (int)`.

Use this action to implement custom telemetry, alerting, or audit logging without modifying the enforcement path. See also [hooks/developer-documentation.md](../hooks/developer-documentation.md) for the full hook reference.

## 7. Troubleshooting

### 7.1 `gregius_data_missing_query` or other missing parameter errors

Cause:
- A required REST field was omitted.

Check:
- `query`
- `connection_name`
- `embedding_model_key`
- `llm_model_id`

### 7.2 `gregius_data_action_not_allowed`

Cause:
- The requested action exists but does not include `user_action` metadata.

Fix:
- Add the `user_action` configuration when registering the tool.

### 7.3 `gregius_data_action_no_handler`

Cause:
- A user-triggerable tool was registered, but no `gregius_data_rag_tool_{tool_name}` handler returned a result.

Fix:
- Register a matching filter that returns either a result array or `WP_Error`.

### 7.4 Unexpected abstain responses

Common causes:
- No accepted evidence remained after acceptance filtering.
- Retrieval mode selection is too strict for the query class.
- Optional rerank behavior reduced candidates below the accepted threshold.

Check:
- `metadata.retrieval`
- `metadata.policy`
- Any custom governance filters altering thresholds or modes

### 7.5 Unexpected public endpoint exposure in production

Cause:
- The `gregius_data_rag_access_level` filter was changed to `public`.

Fix:
- Confirm and enforce `logged_in` or capability-gated access through the `gregius_data_rag_access_level` filter.

### 7.6 `gregius_data_rate_limited` (HTTP 429)

Cause:
- Route-scoped fixed-window limit exceeded for anonymous or authenticated scope.

Fix:
- Respect `retry_after` before retrying.
- Tune limits through `gregius_data_rag_rate_limit_anonymous`, `gregius_data_rag_rate_limit_authenticated`, and `gregius_data_rag_rate_limit_window_seconds` where needed.

### 7.7 Metadata-Scoped Retrieval Returns Unexpected Zero Results

Cause:
- Empty metadata filter was serialized as a JSON array (`[]`) instead of JSON object (`{}`) before SQL containment evaluation.

Fix:
- Confirm request payload shape for `metadata_filter` is object-compatible.
- Confirm provider transport keeps empty-filter object semantics for JSONB containment bypass.
- Confirm response metadata and interaction payload include `search.metadata_filter` for diagnostics.

### 7.8 `gregius_data_rag_journey_guest_session_mismatch` or ownership errors on journey endpoints

Cause:
- The guest caller's current session hash does not match the stored ownership hash for the interaction, or the interaction belongs to another user.

Investigation:
- Verify the guest is using the same browser/tab as the original request.
- Check that session cookies are preserved across requests (the browser should not clear them mid-session).
- Inspect browser developer tools for the guest session-hash cookie.

Fix:
- For a fresh start, call `POST /rag/journey/issue` to obtain a continuation token bound to the current session.
- For returning visitors, ensure the same session hash is present when calling `/consume` or `/history`.
- If the session was cleared, the guest cannot recover the prior conversation (ownership is session-bound by design).

**First-Claim Binding:** A legacy guest interaction without a stored hash is claimed by the first guest to read it (via `consume` or `history`); subsequent reads require session-hash validation.

### 7.9 Journey permission denials

Cause:
- Journey endpoints are fail-closed: a request is denied unless the `gregius_data_rag_endpoint_permission` filter explicitly allows it, or (for `consume`/`history`) the caller is authorized for the interaction.

Check:
- Verify the `gregius_data_rag_endpoint_permission` filter for journey endpoints; journey surfaces default to fail-closed (deny unless explicitly allowed).
- For `consume`/`history`, confirm the caller is the interaction author or a matching guest session.

Fix:
- Adjust the access policy if guest journey access should be permitted in your deployment; otherwise surface clear user messaging.

## 8. RAG Assistant Block (`gregius-data/rag-assistant`)

Source: [`blocks/rag-assistant/`](../../blocks/rag-assistant/)

The RAG Assistant is the foundation Gutenberg block that exposes the RAG endpoint directly as a chat UI. It is the base block; the premium `gregius-intelligence/rag-intelligence` block extends this pattern with NBA, journey continuity, and tool routing.

### 8.1 Block Attributes

| Attribute | Type | Default | Description |
|---|---|---|---|
| `blockId` | string | `""` | Unique block instance ID, set from `clientId` on mount |
| `connectionId` | string | `""` | PostgreSQL connection name |
| `embeddingModelKey` | string | `"hashingtf-murmur3-1024"` | Embedding model key for retrieval |
| `llmModelId` | string | `""` | LLM model ID for answer generation |
| `agenticModelId` | string | `""` | Agentic model ID for query routing and tool selection (optional) |
| `rerankModelId` | string | `""` | Rerank model ID (optional) |
| `evaluatorModelId` | string | `""` | Evaluator model ID for retrieval-sufficiency grading (optional) |
| `promptId` | number | `0` | System prompt post ID (0 = active/default) |
| `securityPromptId` | number | `0` | Security prompt post ID (0 = active/default) |
| `evaluationPromptId` | number | `0` | Evaluation prompt post ID (0 = active/default) |
| `placeholder` | string | `"Ask a question..."` | Input placeholder text |
| `enableStreaming` | boolean | `true` | Stream responses via SSE |
| `requireLogin` | boolean | `true` | Gate block render to logged-in users only |

### 8.2 `requireLogin` — Block-Level Access Control

`render.php` resolves the site-wide access level via the `gregius_data_rag_access_level` filter, computes `$guest_allowed`, and renders a login link (with a redirect back to the current page) only when the visitor is not logged in and not a permitted guest:

```php
$access_level = (string) apply_filters( 'gregius_data_rag_access_level', 'logged_in' );
$guest_allowed = ( 'capability' !== $access_level )
	&& ( 'public' === $access_level || ! $require_login );

if ( ! is_user_logged_in() && ! $guest_allowed ) {
    $login_url = wp_login_url( get_permalink() );
    echo '<div class="gregius-rag-login-required">...<a href="...">Sign in</a>...</div>';
    return;
}
```

**Important:** Render behavior also honors the effective API access policy. A block rendered with `requireLogin=false` grants guests access (a guest-access nonce is issued at render) unless the site-wide RAG access level is `capability` — the hard ceiling for guests.

Access level is resolved through the `gregius_data_rag_access_level` filter with a fail-closed `logged_in` default (`Gregius_Data_RAG_Security_Hooks::get_access_level()`). Render logic applies the same filter, so block and API stay aligned without hardcoding a site ID or options table.

- `requireLogin=true` + any non-public API access level → guest sign-in prompt at render time ✅
- `requireLogin=false` + API default `ACCESS_LOGGED_IN` → block renders for guests; the issued guest-access nonce admits the request ✅
- `requireLogin=false` + API set to `public` (via `gregius_data_rag_access_level` filter) → fully public block and API ✅
- `requireLogin=false` + API set to `capability` → guest sign-in prompt at render time (`capability` is the only hard ceiling for guests)

To make a block public end-to-end, both the block attribute and the API access level must be aligned:

```php
// Make API public for a public-facing block:
add_filter( 'gregius_data_rag_access_level', fn() => 'public' );
```

**Invalidation:** Changing `requireLogin` in the block editor takes effect immediately on the next page render. No cache flush required.

### 8.3 Build

The block uses `@wordpress/scripts`. Run from the block root:

```bash
cd blocks/rag-assistant
npm run build
```

`build/render.php` is **not** auto-generated — it must be kept in sync with `src/render.php` manually after render logic changes.

---

## 9. Traceability Summary

- Core service usage implements [SRS: RAG-FR-05 to RAG-FR-17]
- REST chat endpoint implements [SRS: RAG-FR-01 to RAG-FR-04, RAG-FR-18, RAG-DR-01 to RAG-DR-11]
- Metadata-bearing request and response contracts implement [SRS: RAG-FR-23, RAG-DR-12]
- Custom tool registration and action execution implement [SRS: RAG-FR-19 to RAG-FR-21, RAG-DR-09, RAG-DR-10]
- Access-control customization implements [SRS: RAG-OR-01, RAG-OR-02, RAG-QR-08]

## 9. Maintenance Notes

When updating the RAG subsystem, recheck these files first:
- [includes/rag/class-gregius-data-rag-service.php](../../includes/rag/class-gregius-data-rag-service.php)
- [includes/api/class-gregius-data-rest-rag-controller.php](../../includes/api/class-gregius-data-rest-rag-controller.php)
- [includes/rag/class-gregius-data-coverage-gate.php](../../includes/rag/class-gregius-data-coverage-gate.php)
- [includes/hooks/class-gregius-data-rag-security-hooks.php](../../includes/hooks/class-gregius-data-rag-security-hooks.php)
- [docs/rag/srs.md](srs.md)
- [docs/rag/architecture.md](architecture.md)