# Developer Documentation: Hooks and Extension Surface Subsystem

Standard: ISO/IEC/IEEE 26514:2022
Component: Hooks and Extension Surface Subsystem
Version: 1.0.0
Date: 2026-04-04
Upstream Architecture: [architecture.md](architecture.md)

---

## 1. Quick Start

Use WordPress-native hook APIs:

```php
add_filter( 'gregius_data_post_sync_batch_size', function( $batch_size, $connection_name ) {
    return 50;
}, 10, 2 );

add_action( 'gregius_interaction_recorded', function( $record_id, $payload ) {
    error_log( 'Interaction recorded: ' . $record_id );
}, 10, 2 );
```

Guidelines:
- Keep callbacks side-effect safe and idempotent where possible.
- Return the expected type from filters.
- Avoid relying on internal hooks unless clearly marked.

---

## 2. Tier 1 Public Hook Catalog

### 2.1 Configuration and Batch Hooks

#### `gregius_data_post_sync_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $connection_name): int`
- Default: `100`
- Emitted in: `includes/batch/class-gregius-data-post-sync.php`
- Use case: tune post sync throughput.

#### `gregius_data_term_sync_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $connection_name): int`
- Default: `500`
- Emitted in: `includes/batch/class-gregius-data-taxonomy-sync.php`
- Use case: tune taxonomy sync batching.

#### `gregius_data_embedding_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $model_key, string $connection_name): int`
- Default: `10`
- Emitted in: `includes/api/class-gregius-data-rest-vector-queue-controller.php`
- Use case: tune embedding generation batch size.

#### `gregius_data_vector_delete_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $model_key, string $connection_name): int`
- Default: `500`
- Emitted in: `includes/api/class-gregius-data-rest-vector-queue-controller.php`
- Use case: tune vector batch deletion throughput and timeout safety by environment.

Example:

```php
add_filter( 'gregius_data_vector_delete_batch_size', function( $batch_size, $model_key, $connection_name ) {
  // Conservative on shared hosting.
  if ( defined( 'GREGIUS_DATA_SHARED_HOSTING' ) && GREGIUS_DATA_SHARED_HOSTING ) {
    return 250;
  }

  // Faster on dedicated infrastructure.
  return 1000;
}, 10, 3 );
```

### 2.2 Sync Hooks

#### `gregius_data_should_sync_post`
- Type: Filter
- Signature: `(bool $should_sync, int $post_id): bool`
- Default: `true`
- Emitted in: `includes/hooks/class-gregius-data-lifecycle-hooks.php`
- Use case: conditional sync inclusion by post state/type/meta.

#### `gregius_data_skip_meta_keys`
- Type: Filter
- Signature: `(array $skip_keys): array`
- Default: WordPress/internal skip list
- Emitted in: `includes/class-gregius-data-sync-metadata-manager.php`, `includes/class-gregius-data.php`
- Use case: customize excluded post meta keys.

#### `gregius_data_metadata_manifest`
- Type: Filter
- Signature: `(array $manifest, int $post_id): array`
- Default: `{ post_id, post_type, taxonomy_manifest }`
- Emitted in: `includes/class-gregius-data-content-cleaner.php`
- Tier: 1 (public, stable)
- Use case: enrich the manifest written to the PostgreSQL sync table. External plugins
  (e.g. gregius-intelligence) use this to add `meta_manifest`, `manifest_hash`,
  `manifest_version`, and `search_capabilities` so the sync table stays in parity with
  the canonical manifest schema. Return an array of the same shape or a superset;
  never return a different type.

#### `gregius_data_sync_post_types_updated`
- Type: Action
- Signature: `(string $connection_name, array $enabled_post_types): void`
- Emitted in: `includes/api/class-gregius-data-rest-sync-controller.php`
- Tier: 1 (public, stable)
- Use case: rebuild downstream corpus-level derived artifacts (e.g. connection-scoped corpus capability manifests in gregius-intelligence) after sync post types configuration is saved for a connection.

### 2.3 Chunking Hooks

#### `gregius_data_chunking_strategies`
- Type: Filter
- Signature: `(array $strategies, string $connection_name): array`
- Emitted in: `includes/class-gregius-data-chunker.php`
- Use case: register custom chunking strategies.

#### `gregius_data_chunking_strategy`
- Type: Filter
- Signature: `(string $strategy, string $connection_name, array $context): string`
- Emitted in: `includes/class-gregius-data-chunker.php`
- Use case: override strategy selection per context.

#### `gregius_data_chunking_strategy_resolved`
- Type: Action
- Signature: `(string $strategy, string $connection_name, array $context): void`
- Emitted in: `includes/class-gregius-data-chunker.php`
- Use case: diagnostics/telemetry after strategy resolution.

#### `gregius_data_embedding_chunks`
- Type: Filter
- Signature: `(array $chunks, string $content, int $target_tokens, string $connection_name, array $context): array`
- Emitted in: `includes/class-gregius-data-chunker.php`
- Use case: post-process chunk payload before persistence/embedding workflows.

### 2.4 Search Hooks

#### `gregius_data_search_title_weight`
- Type: Filter
- Signature: `(string $weight, string $connection_name): string`
- Default: `'A'`
- Emitted in: `includes/class-gregius-data-schema-manager.php`

#### `gregius_data_search_content_weight`
- Type: Filter
- Signature: `(string $weight, string $connection_name): string`
- Default: `'B'`
- Emitted in: `includes/class-gregius-data-schema-manager.php`

#### `gregius_data_search_rate_limit`
- Type: Filter
- Signature: `(array $config): array`
- Default: `array('limit' => 30, 'window' => 60)`
- Emitted in: `includes/search/class-gregius-data-search-integration.php`

### 2.5 Interaction Hooks

#### `gregius_interaction_meta_fields`
- Type: Filter
- Signature: `(array $fields): array`
- Emitted in: `includes/class-gregius-data-interaction.php`

#### `gregius_interaction_log_context`
- Type: Filter
- Signature: `(array $context, int $post_id, string $type): array`
- Emitted in: `includes/class-gregius-data-interaction.php`

#### `gregius_interaction_recorded`
- Type: Action
- Signature: `(int $post_id, string $type, array $args): void`
- Emitted in: `includes/class-gregius-data-interaction.php`

#### `gregius_interaction_feedback_received`
- Type: Action
- Signature: `(int $interaction_id, string $feedback_type, mixed $feedback_value, array $context): void`
- Emitted in: `includes/api/class-gregius-data-rest-interactions-controller.php`
- Use case: collect RLHF signals, trigger analytics/reranking pipelines, send feedback to external evaluation systems.

#### `gregius_interaction_feedback_schema`
- Type: Filter
- Signature: `(array $schema, string $conversation_id, int $turn_index): array`
- Default: `array( 'relevance', 'source', 'user_id', 'suggestion_ids', 'recorded_at' )`
- Emitted in: `includes/class-gregius-data-interaction.php` (`record_turn_feedback`)
- Use case: allow or deny additional keys stored under a turn's `feedback` payload.

#### `gregius_interaction_turn_feedback_recorded`
- Type: Action
- Signature: `(int $post_id, int $turn_index, array $feedback): void`
- Emitted in: `includes/class-gregius-data-interaction.php` (`record_turn_feedback`)
- Use case: observe per-turn feedback persistence (e.g. telemetry, external evaluation) after the interaction record is written.

### 2.6 RAG Tool Hooks

#### `gregius_data_rag_tools`
- Type: Filter
- Signature: `(array $tools): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: register custom RAG tools.

#### `gregius_data_rag_tool_{name}` (dynamic)
- Type: Filter
- Dynamic format: `gregius_data_rag_tool_` + tool slug
- Example: `gregius_data_rag_tool_search_entity_content`
- Signature: `(mixed $result, string $tool_name, array $tool_context): mixed`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php` (`gregius_data_rag_tool_{$tool_name}` and the client-forced `gregius_data_rag_tool_{$forced_tool}`), and `includes/api/class-gregius-data-rest-rag-controller.php` (`gregius_data_rag_tool_{$action_name}`)
- Note: built-in tool slugs are `search_content`, `search_entity_content`, `summarize_conversation`, `clarify_previous`, and `compare_content`.

#### `gregius_data_rag_tool_selection_system_prompt`
- Type: Filter
- Signature: `(string $system_prompt): string`
- Emitted in: `includes/ai/strategies/class-gregius-data-{openai,anthropic,gemini,prompt}-tool-strategy.php`
- Use case: append context to the tool-selection (routing) model's system prompt. Used by `Gregius_Data_Entity_Grounding` to inject the current entity so questions about the current document route to `search_entity_content`. Applied in all four built-in strategies (native + prompt fallback).
- Stability: Tier 1 (public).

#### `gregius_data_rag_tool_executed`
- Type: Action
- Signature: `(string $tool_name, mixed $result, array $tool_context): void`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`, `includes/api/class-gregius-data-rest-rag-controller.php`

#### `gregius_data_rag_complete`
- Type: Action
- Signature: `(array $result, string $query, float $execution_time): void`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: post-RAG integrations such as interaction logging, progressive summarization, analytics, and telemetry. Fired after every complete RAG turn including abstain and blocked results.

**`$result` shape:**

| Key | Type | Description |
|-----|------|-------------|
| `answer` | `string` | Final answer text returned to the user. Empty string on abstain or blocked. |
| `sources` | `array` | Citation sources used in the answer. Each entry has `title`, `url`, and `relevance`. Empty array when no sources were selected. |
| `metadata` | `array` | Execution context. See sub-keys below. |

**`$result['metadata']` sub-keys:**

| Key | Type | Description |
|-----|------|-------------|
| `connection` | `string` | Name of the Gregius Data connection used for this RAG turn. Set by the caller at construction time. |
| `llm_model` | `string` | Configured LLM model identifier (e.g. `gpt-4o-mini`). Stable across provider versioning. |
| `provider` | `string` | LLM provider identifier returned in the API response (e.g. `openai`). |
| `model_used` | `string` | Exact model string returned by the LLM provider (e.g. `gpt-4o-mini-2024-07-18`). May differ from `llm_model`. |
| `conversation_id` | `string\|null` | Conversation identifier passed in the original request options. `null` if not provided. |
| `usage` | `array` | Token usage from the LLM response. Keys: `prompt_tokens` (int), `completion_tokens` (int), `total_tokens` (int). Empty array on abstain. |
| `execution_time` | `int` | Total RAG turn duration in milliseconds. |
| `embedding_model` | `string` | Embedding model key used for vector retrieval. |
| `chunks_used` | `int` | Number of retrieved chunks included in the LLM context. |
| `prompt` | `array` | Resolved prompt metadata: `id` (int), `hash` (string), `source` (always `explicit`), and `prompt_type`. The `version` key was removed in 2.0.0. |

**Note:** `connection` and `llm_model` are the canonical keys downstream consumers (e.g. progressive summarization in gregius-intelligence) must use to resolve the correct connection and model for follow-up LLM calls. Do not rely on `model_used` as a stable model identifier — it reflects provider versioning and may include date suffixes.

### 2.7 RAG Query and Source Quality Hooks

#### `gregius_data_rag_search_query`
- Type: Filter
- Signature: `(string $search_query, string $query, array $options): string`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: rewrite retrieval query before candidate search.

#### `gregius_data_rag_pre_retrieval_filter`
- Type: Filter
- Signature: `(array $filter_criteria, string $query, array $options): array`
- Default: `array()` (empty array; no filtering applied)
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: exclude document types, date ranges, or taxonomy constraints before candidate retrieval begins.

#### `gregius_data_rag_source_min_relevance`
- Type: Filter
- Signature: `(float $threshold, array $chunks): float`
- Default: `0.0`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: adjust minimum relevance needed for source inclusion.

### 2.8 RAG Answer Generation Hooks

#### `gregius_data_rag_system_prompt`
- Type: Filter
- Signature: `(string $system_prompt, array $chunks, string $query, string $current_date, string $current_time): string`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: append or rewrite the answer model's system prompt. Used by the progressive-summary manager to inject rolling summary and NBA context.
- Stability: Tier 1 (public).

#### `gregius_data_rag_llm_response`
- Type: Filter
- Signature: `(string $response_text, array $raw_response, string $model, string $query): string`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: post-process raw LLM response text (rephrasing, safety checks, format transforms, redaction) before citation marker normalization.

#### `gregius_data_rag_conversation_fold_index`
- Type: Filter
- Signature: `(int $fold_index, string $conversation_id, array $turns): int`
- Default: `0`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php` (`build_conversation_buffer`)
- Use case: supply the consumer-confirmed summary head. The answer buffer is the contiguous suffix `turns[fold_index..]`; the summary covers `turns[0..fold_index)`.

#### `gregius_data_rag_conversation_token_budget`
- Type: Filter
- Signature: `(int $budget, string $conversation_id): int`
- Default: `2000`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php` (`build_conversation_buffer`)
- Use case: cap the history buffer size. When exceeded, `gregius_data_rag_memory_fold` fires to request summary advancement (unsummarized turns are not silently dropped).

#### `gregius_data_rag_conversation_messages`
- Type: Filter
- Signature: `(array $messages, array $turns, string $conversation_id, array $options): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php` (`build_conversation_buffer`)
- Use case: transform the normalized `{role, content}` messages before they reach the answer model.

#### `gregius_data_rag_memory_fold`
- Type: Action
- Signature: `(int $fold_index, array $turns, string $conversation_id): void`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php` (`build_conversation_buffer`)
- Use case: observe that the history buffer exceeded the token budget; a summarizer should advance the summary head.

### 2.9 Log Retention Hooks

#### `gregius_data_log_retention_days`
- Type: Filter
- Signature: `(int $days, int $site_id): int`
- Default: `30`
- Emitted in: `includes/class-gregius-data-logger.php`
- Use case: override effective retention period for the current site before purge.

#### `gregius_data_before_purge_logs`
- Type: Action
- Signature: `(int $days, string $threshold, int $site_id): void`
- Emitted in: `includes/class-gregius-data-logger.php`
- Use case: pre-purge notification and site-scoped integrations.

#### `gregius_data_after_purge_logs`
- Type: Action
- Signature: `(int $days, int $deleted, int $site_id): void`
- Emitted in: `includes/class-gregius-data-logger.php`
- Use case: post-purge audit trails and automation.

Guidance:
- Keep listeners multisite-safe and site-context aware.
- Do not perform cross-site write operations from listeners.
- Hook argument order is stable and should not be reordered.

### 2.10 RAG Evaluator Hooks

The public evaluation entry point, plus the filters that tune the observe-only
retrieval-sufficiency evaluator and its corrective rewrite loop.

#### `gregius_data_evaluator_result`
- Type: Filter
- Signature: `(mixed $result, string $state, array $questions, array $options)` (arity 4)
- Default: `null`
- Emitted in: `includes/ai/functions-gregius-data-evaluator.php`
- Use case: run a batched evaluation against a state/evidence string through the public entry point `gregius_data_evaluate_batch( string $state, array $questions, array $options ): array|WP_Error`, and override or post-process the per-item `{answers, model, usage}` result. Return a non-null value to short-circuit the default producer; return `null` (the seed) to defer to it. When no evaluator model is resolvable, or evaluation fails at the batch level, the producer returns a `WP_Error` (fail-open) — never a throw.

#### `gregius_data_rag_evaluator_threshold`
- Type: Filter
- Signature: `(float $threshold, string $connection_name, string $query, array $options): float`
- Default: `0.5`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: tune the Noul probability above which the retrieved context is graded `correct` vs `insufficient` (Noul primitive only; Choice and Score use the evaluation prompt's sufficiency designation).

#### `gregius_data_rag_evaluator_max_reformulations`
- Type: Filter
- Signature: `(int $max, string $connection_name, string $query, array $options): int`
- Default: `1`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: bound how many times the agentic model may rewrite the search query after a failed retrieval.

#### `gregius_data_rag_evaluator_retry_attempts`
- Type: Filter
- Signature: `(int $retries, string $connection_name): int`
- Default: `1`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: retry transient evaluator failures (rate-limit / transport) before failing open.

#### `gregius_data_rag_abstain_message`
- Type: Filter
- Signature: `(string $message, string $query, array $policy, array $retrieval, array $options, string $connection_name): string`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Use case: override the static fallback message used when the grounded-negation terminal has no agentic model.

---

## 3. Tier 2 Semi-Public Hooks (Documented with Caveats)

These hooks are in active code and useful for advanced integrations, but should be treated with tighter compatibility caution than Tier 1.

### 3.1 RAG Core and Governance

#### `gregius_data_rag_chunks`
- Type: Filter
- Signature: `(array $chunks, string $query, array $options): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_response`
- Type: Filter
- Signature: `(array $result, string $query): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`
- Result shape: `{ answer, chunks, sources, metadata }` — `chunks` is the finalized context chunks (an empty array on the abstain path) and `metadata.citation_sources` carries the resolved citations. `isset($result['chunks'])` is now always true on both the success and abstain paths, so key presence is no longer an abstain discriminator; test `empty($result['chunks'])` instead.

#### `gregius_data_rag_sources`
- Type: Filter
- Signature: `(array $sources, array $chunks): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_context`
- Type: Filter
- Signature: `(string $context, array $chunks, string $query): string`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_error`
- Type: Action
- Signature: `(mixed $error, string $query, array $context): void`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_request`
- Type: Action
- Signature: `(string $query, array $options, int $user_id): void`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_endpoint_permission`
- Type: Filter
- Signature: `(bool|WP_Error $allowed, WP_REST_Request|null $request): bool|WP_Error`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`, `includes/api/class-gregius-data-rest-rag-journey-controller.php`, `includes/api/class-gregius-data-sse-handler.php`
- Context parameter: `$request` contains the REST request object or `null` for SSE/non-standard contexts.

**Per-Surface Permission Seed Behavior:**

This filter uses different permission seed defaults depending on which endpoint surface evaluates the request:

| Surface | Endpoint | Seed | Semantics |
|---|---|---|---|
| RAG Chat/Action | `POST /rag/chat`, `POST /rag/action`, `GET /rag/actions` | Fail-Closed (False) | Default deny unless filter explicitly allows |
| RAG Journey | `POST /rag/journey/issue`, `POST /rag/journey/consume`, `GET /rag/journey/history` | Fail-Closed (False) | Default deny unless filter explicitly allows |
| SSE Streaming | `GET /rag/stream` | Fail-Closed (False) | Default deny unless filter explicitly allows |

**Filter Return Values:**
- Return `true` to allow access (overrides seed).
- Return `false` to deny access (overrides seed).
- Return `WP_Error` with explicit `status` code (e.g., `403`, `429`) to signal a specific failure.
- Return the passed `$allowed` value unchanged to defer to the seed behavior.

**Use Cases:**
- Tighten RAG chat/action access to capability-gated only (fail-closed by default).
- Block guest journey access during maintenance (fail-closed by default, so explicit allow required).
- Implement custom rate-limiting or soft-throttling by returning rate-limit `WP_Error`.
- Route-scoped or request-aware permission logic based on `$request` context.

**Example: Block journey access for guests:**
```php
add_filter( 'gregius_data_rag_endpoint_permission', function( $allowed, $request ) {
	if ( ! $request ) {
		// SSE or non-standard context; use seed.
		return $allowed;
	}

	$route = $request->get_route();

	// Block guest journey access by denying non-logged-in users on journey endpoints.
	if ( str_contains( $route, '/rag/journey/' ) && ! is_user_logged_in() ) {
		return false;
	}

	return $allowed;
}, 10, 2 );
```

#### `gregius_data_rag_tool_selection`
- Type: Filter
- Signature: `(array $result, string $query, array $messages): array`
- Emitted in: `includes/ai/strategies/`

#### `gregius_data_rag_retrieval_policy`
- Type: Filter
- Signature: `(array $policy, string $intent, string $query, array $options, string $connection_name): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_rerank_policy`
- Type: Filter
- Signature: `(array $policy, string $intent, string $query, int $candidate_count, array $options, string $connection_name): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_threshold_profile`
- Type: Filter
- Signature: `(array $profile, string $intent, string $query, array $options, string $connection_name): array`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_governance_decision`
- Type: Action
- Signature: `(string $query, array $policy, array $retrieval, array $options, string $connection_name): void`
- Emitted in: `includes/rag/class-gregius-data-rag-service.php`

#### `gregius_data_rag_access_level`
- Type: Filter
- Signature: `(string $access_level): string`
- Default: `'logged_in'` (values: `'logged_in'`, `'capability'`, `'public'`)
- Emitted in: `includes/hooks/class-gregius-data-rag-security-hooks.php`, `blocks/rag-assistant/src/render.php`
- Use case: set the site-wide RAG access policy; the block also reads it at render time.

#### `gregius_data_rag_required_capability`
- Type: Filter
- Signature: `(string $capability): string`
- Default: `'read'`
- Emitted in: `includes/hooks/class-gregius-data-rag-security-hooks.php`
- Use case: set the WordPress capability required when the access level is `'capability'`.

#### `gregius_data_rag_guest_allowed_routes`
- Type: Filter
- Signature: `(string[] $routes): string[]`
- Default: `['gregius-data/v1/rag/chat', 'gregius-data/v1/rag/journey/issue', 'gregius-data/v1/rag/journey/consume', 'gregius-data/v1/rag/journey/history', 'gregius-data/rag/stream']`
- Emitted in: `includes/hooks/class-gregius-data-rag-security-hooks.php`
- Use case: extend the routes a guest may access when a block opts in.

#### `gregius_data_rag_evaluation_framework_adapter`
- Type: Filter
- Signature: `(array $adapter_paths, string $output_dir, string $framework, array $records): array`
- Emitted in: `includes/class-gregius-data-evaluation-service.php`
- Use case: register additional framework adapter output paths for a `wp gregius-data evaluation` run.

#### `gregius_data_rag_precomputed_response`
- Type: Filter
- Signature: `(mixed $response, string $query, string $llm_model_id, array $options, array $context): mixed`
- Default: `null`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`, `includes/api/class-gregius-data-sse-handler.php`
- Use case: short-circuit a RAG turn with a precomputed answer (return `null` to run normally). `$context` carries `transport` (`'rest'`/`'sse'`).

#### `gregius_data_rag_response_generated`
- Type: Action
- Signature: `(array $result, string $query, string $llm_model_id, array $options, array $context): void`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`, `includes/api/class-gregius-data-sse-handler.php`
- Use case: observe every generated RAG response at the REST/SSE surface.

### 3.2 Provider Surface

#### `gregius_data_llm_providers`
- Type: Filter
- Signature: `(array $providers): array`
- Emitted in: `includes/ai/class-gregius-data-llm-registry.php`

#### `gregius_data_openai_request`
- Type: Filter
- Signature: `(array $request_data, string $user_message): array`
- Emitted in: `includes/class-gregius-data-openai-client.php`

#### `gregius_data_openai_call`
- Type: Action
- Signature: `(array $request_data, array $response_data, int $tokens_used): void`
- Emitted in: `includes/class-gregius-data-openai-client.php`

#### `gregius_data_openai_stream_request`
- Type: Filter
- Signature: `(array $request_data, string $prompt): array`
- Emitted in: `includes/ai/providers/class-gregius-data-openai-provider.php`

#### `gregius_data_openai_api_base_url`
- Type: Filter
- Signature: `(string $base_url, string $model): string`
- Emitted in: `includes/ai/providers/class-gregius-data-openai-provider.php`

#### `gregius_data_anthropic_request`
- Type: Filter
- Signature: `(array $request_data, string $prompt, string $model): array`
- Emitted in: `includes/ai/providers/class-gregius-data-anthropic-provider.php`

#### `gregius_data_anthropic_call`
- Type: Action
- Signature: `(array $request_data, array $response_data, int $tokens_used, string $model): void`
- Emitted in: `includes/ai/providers/class-gregius-data-anthropic-provider.php`

#### `gregius_data_gemini_request`
- Type: Filter
- Signature: `(array $request_data, string $prompt, string $model): array`
- Emitted in: `includes/ai/providers/class-gregius-data-gemini-provider.php`

#### `gregius_data_gemini_call`
- Type: Action
- Signature: `(array $request_data, array $response_data, int $tokens_used, string $model): void`
- Emitted in: `includes/ai/providers/class-gregius-data-gemini-provider.php`

#### `gregius_data_deepseek_request`
- Type: Filter
- Signature: `(array $request_data, string $prompt, string $model): array`
- Emitted in: `includes/ai/providers/class-gregius-data-deepseek-provider.php`

#### `gregius_data_deepseek_call`
- Type: Action
- Signature: `(array $request_data, array $response_data, int $tokens_used, string $model): void`
- Emitted in: `includes/ai/providers/class-gregius-data-deepseek-provider.php`

#### `gregius_data_deepseek_stream_request`
- Type: Filter
- Signature: `(array $request_data, string $prompt): array`
- Emitted in: `includes/ai/providers/class-gregius-data-deepseek-provider.php`

### 3.3 Operational Controls

#### `gregius_data_clean_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $post_type, string $connection_name): int`
- Emitted in: `includes/batch/class-gregius-data-clean-batch.php`

#### `gregius_data_orphan_delete_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $type, string $connection_name): int`
- Emitted in: `includes/class-gregius-data-orphan-manager.php`

#### `gregius_data_cli_max_batch_size`
- Type: Filter
- Signature: `(int $max_batch_size): int`
- Emitted in: `includes/cli/class-gregius-data-cli-sync.php`

#### `gregius_data_cli_vectors_max_batch_size`
- Type: Filter
- Signature: `(int $max_batch_size): int`
- Emitted in: `includes/cli/class-gregius-data-cli-vectors.php`

#### `gregius_data_rag_rate_limit`
- Type: Filter
- Signature: `(bool|WP_Error $allowed, int $user_id): bool|WP_Error`
- Emitted in: `includes/api/class-gregius-data-sse-handler.php`

#### `gregius_data_rag_rate_limit_anonymous`
- Type: Filter
- Signature: `(int $limit, WP_REST_Request|null $request, string $endpoint): int`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`, `includes/api/class-gregius-data-sse-handler.php` (SSE passes `null` request + `'stream'` endpoint)

#### `gregius_data_rag_rate_limit_authenticated`
- Type: Filter
- Signature: `(int $limit, WP_REST_Request $request, string $endpoint): int`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`

#### `gregius_data_rag_rate_limit_window_seconds`
- Type: Filter
- Signature: `(int $seconds, WP_REST_Request|null $request, string $endpoint, string $scope): int`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`, `includes/api/class-gregius-data-sse-handler.php` (SSE passes `null` request + `'stream'` endpoint)

#### `gregius_data_rag_rate_limit_decision`
- Type: Action
- Signature: `(bool $is_blocked, string $scope, string $endpoint, int $limit, int $window, int $current_count, int $retry_after, int $user_id): void`
- Emitted in: `includes/api/class-gregius-data-rest-rag-controller.php`
- Parameters:
  - `$is_blocked` (bool): Whether the request is rate-limited (`true` = blocked).
  - `$scope` (string): Rate-limit scope (`'authenticated'` or `'anonymous'`).
  - `$endpoint` (string): Endpoint key being throttled (e.g., `'chat'`, `'action'`).
  - `$limit` (int): Effective request limit for this scope and window.
  - `$window` (int): Effective window duration in seconds.
  - `$current_count` (int): Current request count in the active window.
  - `$retry_after` (int): Seconds until the next window (if blocked).
  - `$user_id` (int): Current user ID (`0` for anonymous).
- Use case: logging, telemetry, debugging rate-limit behavior. This action is observational only and must not mutate enforcement decisions.

#### `gregius_data_sync_delete_batch_size`
- Type: Filter
- Signature: `(int $batch_size, string $connection_name): int`
- Emitted in: `includes/api/class-gregius-data-rest-sync-controller.php`
- Use case: tune the base batch size for sync deletion. Per-table overrides: `gregius_data_sync_delete_batch_size_wp_posts_chunks`, `gregius_data_sync_delete_batch_size_wp_posts_clean`, `gregius_data_sync_delete_batch_size_wp_posts`.

### 3.4 Telemetry and Diagnostics

#### `gregius_data_streaming_failure`
- Type: Action
- Signature: `(string $error_type, int $elapsed_ms, int $partial_content_length, string $model_id, string $connection_id): void`
- Emitted in: `includes/api/class-gregius-data-sse-handler.php`

#### `gregius_data_search_slow_log_ms`
- Type: Filter
- Signature: `(float $threshold_ms, string $search_term, string $connection_name, string $retrieval_mode): float`
- Default: `1000`
- Emitted in: `includes/search/class-gregius-data-search-integration.php`
- Use case: tune the latency threshold above which a search is logged as slow.

Caveat:
- Tier 2 hooks are discoverable and useful, but integration code should be defensive regarding parameter shape evolution.

### 3.5 Document Ingestion Hooks

#### `gregius_data_document_extraction_time_limit`
- Type: Filter
- Signature: `(int $seconds): int`
- Default: `120`
- Emitted in: `includes/ai/class-gregius-data-document-extractor.php`
- Use case: tune the PHP time limit applied during PDF/document extraction.

#### `gregius_data_document_max_pages`
- Type: Filter
- Signature: `(int $max_pages): int`
- Default: `20`
- Emitted in: `includes/ai/class-gregius-data-document-extractor.php`
- Use case: cap the number of pages extracted from a document.

#### `gregius_data_asset_process_post`
- Type: Filter
- Signature: `(bool $eligible, int $post_id): bool`
- Default: `Gregius_Data_Content_Source::is_eligible_attachment( $post_id, $connection_name )`
- Emitted in: `includes/class-gregius-data-content-source.php`
- Use case: gate whether an attachment post is processed as a document asset.

---

## 4. Tier 3 Internal Hooks

Internal hooks are implementation surfaces and are not guaranteed as stable extension contracts. Examples include fine-grained RAG planner/threshold internals and comparison pipeline internals.

Representative internal hooks:
- `gregius_data_rag_policy_lexical_active`
- `gregius_data_rag_policy_retrieval_mode`
- `gregius_data_rag_rerank_min_candidates`
- `gregius_data_rag_rerank_acceptance_threshold`
- `gregius_data_rag_compare_rerank_acceptance_threshold`
- `gregius_data_rag_compare_acceptance_fallback_enabled`
- `gregius_data_rag_compare_acceptance_fallback_top_k`
- `gregius_data_rag_compare_acceptance_soft_floor_threshold`
- `gregius_data_rag_policy_compare_threshold`
- `gregius_data_rag_policy_single_threshold`
- `gregius_data_rag_planner_max_subqueries`
- `gregius_data_rag_planner_final_post_limit`
- `gregius_data_rag_planner_subquery_limit`
- `gregius_data_rag_compare_slot_recovery_max_chunks`
- `gregius_data_rag_single_block_lookup_recovery_max_chunks`
- `gregius_data_rag_compare_synthesis_max_chunks`
- `gregius_data_rag_compare_max_chunks_per_entity`
- `gregius_data_rag_compare_min_chunks_per_covered_entity`
- `gregius_data_rag_compare_max_entities`
- `gregius_data_rag_policy_query_class`
- `gregius_data_rag_include_verbose_diagnostics`

Internal event actions (emitted and consumed by the plugin itself, not for third-party use):
- `gregius_data_search_completed`
- `gregius_data_sync_post_types_changed`

Rule:
- Do not build critical external integrations on Tier 3 hooks unless you accept maintenance coupling.

---

## 5. Deferred / Legacy Notes

The initial monolith carried some hooks as uncertain. This parity pass confirms the major previously uncertain governance hooks are active in code and now categorized in Tier 2 or Tier 3 as appropriate.

Policy:
- Do not treat undocumented hooks as stable contracts.
- Any new hook must be tiered explicitly before it is considered part of the public extension surface.

---

## 6. Implementation Recipes

### 6.1 Adaptive Sync Batching

```php
add_filter( 'gregius_data_post_sync_batch_size', function( $batch_size, $connection_name ) {
    if ( defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE === 'local' ) {
        return 25;
    }
    return $batch_size;
}, 10, 2 );
```

### 6.2 Exclude Internal Posts from Sync

```php
add_filter( 'gregius_data_should_sync_post', function( $should_sync, $post_id ) {
    $post = get_post( $post_id );
    if ( $post && $post->post_type === 'activity_log' ) {
        return false;
    }
    return $should_sync;
}, 10, 2 );
```

### 6.3 Extend RAG Tools

```php
add_filter( 'gregius_data_rag_tools', function( $tools, $context ) {
    $tools['custom_lookup'] = array(
        'description' => 'Custom metadata lookup',
    );
    return $tools;
}, 10, 2 );
```

---

## 7. Troubleshooting

### Hook callback not firing
- Verify hook tier and exact hook name (especially dynamic variants).
- Confirm callback priority and accepted argument count.
- Confirm the target subsystem code path is executed.

### Filter returns ignored
- Ensure callback returns the expected value type and shape.
- Ensure no later callback overrides your returned value.

### Integration breaks after update
- Check whether you depended on Tier 2 or Tier 3 hooks.
- Prefer Tier 1 hooks for long-term compatibility.

---

## 8. Migration Notes from Monolith

- This package supersedes the old monolithic hooks architecture document.
- Critical code-only hooks have been surfaced in Tier 2 rather than omitted.
- Deferred/unknown legacy hook names are explicitly marked to avoid false contract guarantees.

---

## 9. Audit & Verification

### Coverage Summary

| Metric | Count | Notes |
|---|---:|---|
| Emitted hooks discovered in code | 116 | 113 static + 3 dynamic templates, from a multiline-aware scan of `do_action`/`apply_filters` across `includes/`, `blocks/`, and the plugin root |
| Documented hooks in this reference | 116 | All emitted hooks covered across Tier 1/2/3 plus dynamic families |
| Emitted hooks missing from docs | 0 | None |
| Documented hooks with no emission site | 0 | Stale orphan hooks removed (see Last Audit) |

**Parity gate status: PASS** — every emitted hook is documented; Tier 1/2 hooks carry type, signature, default, and emission path (Tier 3 internal hooks are listed by name only), and no documented hook lacks a live emission site.

### Verification Commands

The catalog is derived from a code scan (code is ground truth). Re-run parity with a multiline-aware scan:

```bash
# Extract emitted hooks (static gregius_data_*/gregius_interaction_* first-arg of apply_filters/do_action)
python3 - <<'PY'
import os, re
CALL = re.compile(r"\b(do_action|apply_filters|do_action_ref_array|apply_filters_ref_array)\s*\(\s*([\"'])((?:gregius_data_|gregius_interaction_)[a-zA-Z0-9_]+)\2", re.S)
skip = {'node_modules', 'vendor', 'build', 'tests', '.git'}
names = set()
for root, dirs, files in os.walk('.'):
    dirs[:] = [d for d in dirs if d not in skip]
    for f in files:
        if f.endswith('.php'):
            t = open(os.path.join(root, f), encoding='utf-8', errors='ignore').read()
            names |= set(m.group(3) for m in CALL.finditer(t))
print('\n'.join(sorted(names)))
PY
```

Then confirm each emitted name appears in this reference (and vice-versa). The scan above misses the 3 per-table delete-batch names emitted via `$table_config['hook']` in `includes/api/class-gregius-data-rest-sync-controller.php` (`gregius_data_sync_delete_batch_size_wp_posts_chunks`, `gregius_data_sync_delete_batch_size_wp_posts_clean`, `gregius_data_sync_delete_batch_size_wp_posts`) and the 3 dynamic templates `gregius_data_rag_tool_{$tool_name}` / `{$forced_tool}` / `{$action_name}` (documented as the `gregius_data_rag_tool_{name}` family) — add these to reach the full 113 static + 3 dynamic = 116.

### Last Audit

- **Date**: November 21, 2026
- **Scope**: Code-as-truth reconciliation. Removed the orphan filter gregius_data_rag_entity_summary_meta_key (documented with no emission site in code); aligned the public documentation HTML with the live `gregius_data_` hook namespace; normalized legacy terminology; confirmed every remaining documented hook resolves to a live `do_action`/`apply_filters` emission site.
- **Result**: 113 static + 3 dynamic emitted hooks documented; parity PASS.
