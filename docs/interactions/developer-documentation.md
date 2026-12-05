# Interaction Developer Documentation

Standard: ISO/IEC/IEEE 26514:2022

## 1. Purpose and Audience

This document explains how to use and extend the Gregius Data interaction subsystem.

Audience:
- Plugin contributors maintaining interaction capture and REST behavior
- Integrators consuming interaction records through REST
- Developers extending interaction payloads/log context via hooks

Companion documents:
- Requirements: [srs.md](srs.md)
- Architecture: [architecture.md](architecture.md)

## 2. Scope

Covered:
- Interaction post type and REST surface
- Event-driven capture flows from RAG and Search
- Meta and JSON payload contracts
- Extension hooks and integration recipes
- Access-control and troubleshooting guidance

Not covered:
- End-user UI workflows
- Logging subsystem internals

## 3. Quick Start

### 3.1 Record a Search Interaction in PHP

Use this pattern when writing internal plugin flows that need explicit search interaction recording. [SRS: INT-FR-03, INT-FR-04]

```php
$post_id = Gregius_Data_Interaction::record_search(
	array(
		'connection'   => 'default',
		'query'        => 'dementia care',
		'zero_results' => false,
		'source'       => array( 'type' => 'frontend' ),
		'data'         => array(
			'query'  => array( 'original' => 'dementia care' ),
			'search' => array( 'results_count' => 12 ),
		),
	)
);
```

### 3.2 Record or Append a RAG Conversation Turn

`record_rag()` validates the UUID, acquires a short lock, and appends to an existing conversation or creates a new one. [SRS: INT-FR-05, INT-FR-06, INT-OR-02]

```php
$post_id = Gregius_Data_Interaction::record_rag(
	'2f4e0f0c-0d52-4886-a919-4d7774f5ecb0',
	array(
		'connection' => 'default',
		'query'      => 'What is dementia care?',
		'response'   => 'Dementia care includes...',
		'source'     => array( 'type' => 'rest' ),
		'sources'    => array( 101, 204 ),
	)
);
```

## 4. Core Classes

### 4.1 `Gregius_Data_Interaction`

Source: `includes/class-gregius-data-interaction.php`

Responsibilities:
- Register interaction post type and REST-exposed meta fields
- Listen to `gregius_data_rag_complete` and `gregius_data_search_completed`
- Persist interaction records (`record_search`, `record_rag`)
- Append RAG turns to existing conversations
- Emit extensibility hooks and log context
- Exclude interactions from real-time sync decisions

Important methods:
- `init()`
- `register_post_type()`
- `register_meta_fields()`
- `on_rag_complete( $result, $query, $execution_time )`
- `on_search_completed( $results )`
- `record_search( array $args )`
- `record_rag( $conversation_id, array $args )`
- `validate_conversation_id( $conversation_id )`
- `get_conversation_transcript( $conversation_id )`
- `get_conversation_source( $conversation_id )`
- `get_conversation_turns( $conversation_id )`
- `record_turn_feedback( $conversation_id, $turn_index, array $feedback )`
- `get_guest_session_hash( $create = false )`
- `maybe_redirect_interaction_editor_to_correct_blog()`
- `exclude_from_realtime_sync( $should_sync, $post_id )`

### 4.2 `Gregius_Data_REST_Interactions_Controller`

Source: `includes/api/class-gregius-data-rest-interactions-controller.php`

Responsibilities:
- Expose interaction endpoints under `gregius-data/v1/interactions`
- Enforce authentication for all reads/writes
- Scope non-admin users to authored records for read/update/delete
- Restrict non-admin direct creation (interaction creation is chat-lifecycle driven)
- Allow admin full governance, including multisite network governance via explicit site context

Overridden permission checks:
- `get_items_permissions_check( $request )`
- `get_item_permissions_check( $request )`
- `create_item_permissions_check( $request )`
- `update_item_permissions_check( $request )`
- `delete_item_permissions_check( $request )`

CRUD and routing methods:
- `get_items( $request )`
- `get_item( $request )`
- `create_item( $request )`
- `update_item( $request )`
- `delete_item( $request )`
- `register_routes()`
- `submit_feedback( $request )`

## 5. Data Contracts

### 5.1 Post Type Contract

- Post type: `gregius_interaction`
- Public visibility: `false`
- REST exposure: `true`
- REST namespace/base: `gregius-data/v1/interactions`
- Supports: `title`, `editor`, `custom-fields`

### 5.2 Interaction Meta Fields

| Meta Key | Type | Description | REST Exposed |
|---|---|---|---|
| `_gregius_interaction_type` | string | Interaction type (`search` or `rag`) | Yes |
| `_gregius_interaction_source` | string | Source type (`frontend`, `rest`, `wpcli`, `mcp`) | Yes |
| `_gregius_interaction_connection` | string | Connection slug used for request | Yes |
| `_gregius_interaction_conversation_id` | string | RAG conversation UUID | Yes |
| `_gregius_interaction_zero_results` | boolean | Whether a search returned no results | Yes |
| `_gregius_interaction_data` | string | Canonical JSON payload with full interaction details | Yes |
| `_gregius_interaction_feedback` | string (JSON) | Feedback records submitted via the REST feedback endpoint | No |
| `_gregius_interaction_guest_session_hash` | string | HMAC-SHA256 hash of anonymous guest session (RAG continuity) | No |

### 5.3 JSON Payload Patterns

#### Search payload (stored in `_gregius_interaction_data`)

```json
{
  "query": {
    "original": "dementia care"
  },
  "search": {
    "post_types": ["post", "page"],
    "metadata_filter": {},
    "results_count": 12
  }
}
```

#### RAG payload (stored in `_gregius_interaction_data`)

```json
{
  "source": { "type": "frontend" },
  "models": {
    "agentic": "gpt-4o-mini",
    "embedding": "hashingtf-murmur3-1024",
    "rerank": "rerank-v4.0-fast",
    "answer": "deepseek-reasoner"
  },
  "search": {
    "post_types": ["post", "page"],
    "metadata_filter": {}
  },
  "turns": [
    {
      "timestamp": "2026-04-04T12:30:00+00:00",
      "query": {
        "original": "What is dementia care?",
        "rewritten": "dementia care"
      },
      "response": "Dementia care includes...",
      "sources": [101, 204],
      "latency": { "total": 2100 },
      "manifest": {
        "manifest_version": "1.0.0",
        "entity": {
          "id": 377
        }
      },
      "manifest_hash": "7b9e0a3c5d1f8b2e4a6c9d0f2b5e7a1c3d8f0b6e2a9c5d1f7b3e0a6c2d8f4b9e",
      "manifest_size_bytes": 248,
      "manifest_version": "1.0.0"
    }
  ],
  "totals": {
    "turns": 1,
    "latency": 2100,
    "sources_used": [101, 204]
  }
}
```

Manifest metadata notes:
- `manifest` is persisted when request context includes canonical manifest data.
- `manifest_hash`, `manifest_size_bytes`, and `manifest_version` provide lightweight diagnostics for replay and drift detection.
- These manifest fields are stored per-turn in `_gregius_interaction_data`.

## 6. REST API Reference

Base namespace: `gregius-data/v1`

### 6.1 List interactions

- Method: `GET`
- Route: `/interactions`
- Auth: required
- Behavior:
  - Admins: all interactions
  - Non-admin users: current user interactions only

### 6.2 Get interaction by ID

- Method: `GET`
- Route: `/interactions/{id}`
- Auth: required
- Behavior:
  - Admins: any record
  - Non-admin users: owned record only

### 6.3 Create interaction

- Method: `POST`
- Route: `/interactions`
- Auth: required
- Behavior:
  - Admins: allowed
  - Non-admin users: denied (use RAG/SSE chat flow to create interaction records)

### 6.4 Multisite governance context

- Optional request parameter: `site_id`
- Behavior:
  - Single-site: ignored
  - Multisite + super admin: allows explicit governance in target site context when valid
  - Multisite + non-super-admin: denied when `site_id` is provided
- Admin editor requests are site-local by default. Implicit cross-site lookup by numeric post ID is not used.
- Cross-site interaction editor redirects require explicit `site_id` and super-admin authorization.

### 6.5 Update interaction

- Method: `PUT` / `PATCH`
- Route: `/interactions/{id}`
- Auth: required
- Behavior:
  - Admins: any record
  - Non-admin users: owned record only

### 6.6 Delete interaction

- Method: `DELETE`
- Route: `/interactions/{id}`
- Auth: required
- Behavior:
  - Admins: any record
  - Non-admin users: owned record only
  - Default delete semantics are soft-delete unless `force=true` is provided by an authorized caller

### 6.7 Submit feedback for interaction

- Method: `POST`
- Route: `/interactions/{id}/feedback`
- Auth: required
- Body parameters:
  - `feedback_type` (required, string): `helpful`, `unhelpful`, `rating`, or `correction`
  - `feedback_value` (required): boolean, integer, or string depending on type
  - `context` (optional, object): additional feedback context
- Behavior:
  - Admins: any record
  - Non-admin users: owned record only
  - Rating values are clamped to `1`-`5`

## 7. Hooks and Extension Points

### 7.1 `gregius_interaction_meta_fields`

- Type: Filter
- Signature: `(array $meta_fields): array`
- Purpose: Add custom interaction meta fields before `register_post_meta()`

Example:

```php
add_filter( 'gregius_interaction_meta_fields', function( $fields ) {
	$fields['_gregius_interaction_channel'] = array(
		'type'        => 'string',
		'description' => 'Channel label for interaction source grouping',
	);

	return $fields;
} );
```

### 7.2 `gregius_interaction_log_context`

- Type: Filter
- Signature: `(array $log_context, int $post_id, string $type): array`
- Purpose: Shape context written into logs for recorded interactions

### 7.3 `gregius_interaction_recorded`

- Type: Action
- Signature: `(int $post_id, string $type, array $args): void`
- Purpose: React to newly recorded interactions (analytics, notifications, external sync)

### 7.4 `gregius_data_should_sync_post` (integration boundary)

- Type: Filter
- Signature: `(bool $should_sync, int $post_id): bool`
- Interaction behavior: returns `false` for `gregius_interaction` post type

### 7.5 `gregius_interaction_feedback_schema`

- Type: Filter
- Signature: `(array $schema, string $conversation_id, int $turn_index): array`
- Purpose: Allow-list the feedback keys accepted by `record_turn_feedback()`

### 7.6 `gregius_interaction_turn_feedback_recorded`

- Type: Action
- Signature: `(int $post_id, int $turn_index, array $feedback): void`
- Purpose: React after a per-turn feedback payload is persisted

### 7.7 `gregius_interaction_feedback_received`

- Type: Action
- Signature: `(int $interaction_id, string $feedback_type, mixed $feedback_value, array $feedback_context): void`
- Purpose: React when feedback is submitted through the REST feedback endpoint

### 7.8 `gregius_data_rag_include_verbose_diagnostics` (integration boundary)

- Type: Filter
- Signature: `(bool $include, array $result, array $context): bool`
- Purpose: Control whether verbose diagnostics (raw security/LLM responses, full manifest) are included in RAG interaction context payloads
- Emit sites (third argument is path-dependent):
  - `includes/class-gregius-data-interaction.php:355` — `apply_filters( 'gregius_data_rag_include_verbose_diagnostics', $is_debug, $result, $args )`
  - `includes/rag/class-gregius-data-rag-service.php:2849` — `apply_filters( 'gregius_data_rag_include_verbose_diagnostics', $is_debug, $result, $metadata )`

## 8. Integration Recipes

### 8.1 Subscribe to New Interaction Events

```php
add_action( 'gregius_interaction_recorded', function( $post_id, $type, $args ) {
	if ( 'rag' === $type ) {
		error_log( 'New RAG interaction #' . $post_id );
	}
}, 10, 3 );
```

### 8.2 Add Per-Record Context for Logs

```php
add_filter( 'gregius_interaction_log_context', function( $context, $post_id, $type ) {
	$context['integration_tag'] = 'my-plugin';
	$context['post_id']         = $post_id;
	$context['kind']            = $type;
	return $context;
}, 10, 3 );
```

### 8.3 Query Current User Interactions via REST

```bash
curl -X GET https://example.com/wp-json/gregius-data/v1/interactions \
  -H "Authorization: Bearer <token>"
```

### 8.4 Read a Conversation Transcript

```php
$turns = Gregius_Data_Interaction::get_conversation_transcript( $conversation_id );
// array of full turn records (query/response/sources/tool/usage/feedback/...), or [].
```

### 8.5 Read Normalized Chat Messages

```php
$messages = Gregius_Data_Interaction::get_conversation_turns( $conversation_id );
// [ [ 'role' => 'user', 'content' => ... ], [ 'role' => 'assistant', 'content' => ... ], ... ]
```

### 8.6 Record Per-Turn Feedback

```php
$result = Gregius_Data_Interaction::record_turn_feedback(
	$conversation_id,
	0, // 0-indexed turn offset.
	array(
		'relevance'      => 'helpful',
		'source'         => 'turn_tools',
		'user_id'        => get_current_user_id(),
		'suggestion_ids' => array(),
		'recorded_at'    => gmdate( 'c' ),
	)
);
// true|WP_Error. Serialized with turn appends via the conversation lock;
// keys whitelisted via the gregius_interaction_feedback_schema filter.
```

### 8.7 Read Conversation Source

```php
$source = Gregius_Data_Interaction::get_conversation_source( $conversation_id );
// [ 'type' => 'frontend' ], or [] when the conversation/source is absent.
```

## 9. Parity Coverage Snapshot

Coverage verified from code:
- Event ingress hooks documented: 2 (`gregius_data_rag_complete`, `gregius_data_search_completed`)
- Interaction extension hooks documented: 6 (`gregius_interaction_meta_fields`, `gregius_interaction_log_context`, `gregius_interaction_recorded`, `gregius_interaction_feedback_schema`, `gregius_interaction_turn_feedback_recorded`, `gregius_interaction_feedback_received`)
- Integration filters documented: 2 (`gregius_data_should_sync_post`, `gregius_data_rag_include_verbose_diagnostics`)
- Public conversation access methods: 4 (`get_conversation_transcript`, `get_conversation_turns`, `get_conversation_source`, `record_turn_feedback`)
- Public guest session method: 1 (`get_guest_session_hash`)
- Interaction meta fields documented: 8
- REST endpoint family documented: list/get/create/update/delete/feedback (+ governance constraints)

## 10. Troubleshooting

### RAG interactions are not being recorded

Check:
1. `conversation_id` exists in RAG metadata.
2. UUID is valid (`wp_is_uuid()` must pass).
3. No lock timeout occurred during append/create path.
4. `search.metadata_filter` is present in metadata when troubleshooting scoped retrieval behavior.
5. The connection is not inactive — an inactive connection short-circuits the RAG
   chat/action endpoints (HTTP `200` `{ "success": false, "reason": "inactive" }`)
   before an interaction is recorded. See
   [../schema/developer-documentation.md §3.3](../schema/developer-documentation.md#33-connection-and-settings-services).

### Non-admin cannot access interaction record

Expected behavior for non-owned records.
- Admin users (`manage_options`) can access all.
- Non-admin users are author-scoped.

### Logged-in non-admin cannot create interaction directly

Expected behavior.
- Direct `POST /interactions` is restricted to administrators.
- Non-admin interaction creation is handled by chat lifecycle endpoints (`/rag/chat` or SSE flow).

### Multisite site context is denied

Expected behavior when a non-super-admin sends `site_id`.
- Only super admins can use explicit cross-site governance context.
- Verify target site ID is valid in network before retrying as super admin.

### Post editor unexpectedly changes site in multisite

This should not happen under the current contract.
- Editor routing does not perform implicit cross-site ID discovery.
- If cross-site editor routing is needed for an interaction record, include explicit `site_id` and use a super-admin account.

### Search interactions missing

Check:
1. `gregius_data_search_completed` is emitted by search integration.
2. `connection` is present in search results payload.

## 11. Limitations

- Search duplicate normalization is not currently a formalized interaction contract rule.
- This document references logging integration points but does not define logging subsystem internals.
