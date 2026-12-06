# Prompt Subsystem Developer Documentation

Standard: ISO/IEC/IEEE 26514:2022

## 1. Overview

This guide documents developer-facing behavior of the Prompt subsystem used by Gregius Data answer-generation flows.

Primary references:
- SRS: [SRS reference](srs.md)
- Architecture: [Architecture reference](architecture.md)

Scope:
1. Prompt data model (post type, metadata, taxonomy)
2. Prompt type taxonomy and type-scoped resolution
3. Type-scoped prompt resolver contract
4. Prompt REST management contract with type support
5. Security gatekeeper LLM-based query classification
6. Lifecycle seed/migration behavior
7. Integration with RAG, CLI, and Abilities
8. Extension and troubleshooting guidance

## 2. Prompt Data Model

### 2.1 Prompt post type

Prompt records are stored as WordPress posts of type `gregius_prompt`.

Registration: `Gregius_Data_Prompt::init()` hooks `register_post_type()` onto the WordPress `init` action.

Source:
- `includes/class-gregius-data-prompt.php`

[SRS: PROMPT-FR-01, PROMPT-DR-01]

### 2.2 Prompt metadata keys

Prompt metadata is namespaced under `_gregius_prompt_*` keys.

Core keys used by subsystem behavior:
- `_gregius_prompt_status`
- `_gregius_prompt_hash`
- `_gregius_prompt_notes`
- `_gregius_prompt_is_factory`

These keys are registered by `Gregius_Data_Prompt::register_meta_fields()` (hooked onto the `init` action). The activator also writes an auxiliary key `_gregius_prompt_factory_type` (a factory-type hint written at seed time and read by `resolve_factory_prompt_type()`); it is not part of the registered meta schema.

Source:
- `includes/class-gregius-data-prompt.php`
- `includes/class-gregius-data-prompt-resolver.php`
- `includes/api/class-gregius-data-rest-prompts-controller.php`

[SRS: PROMPT-FR-02, PROMPT-DR-02]

### 2.3 Prompt type taxonomy

Prompt types are classified using the `gregius_prompt_type` non-hierarchical taxonomy.

Terms (fixed):
- `system` — Prompts used for answer generation in RAG pipeline
- `security` — Prompts used for pre-retrieval security gatekeeper classification
- `evaluation` — Prompts used for retrieval-sufficiency evaluation (evaluator)

Every prompt post MUST be assigned exactly one type term via `wp_set_object_terms()`.

Usage:
```php
// Get current prompt type
$terms = wp_get_object_terms( $prompt_id, 'gregius_prompt_type', array( 'fields' => 'slugs' ) );

// Assign prompt type
wp_set_object_terms( $prompt_id, array( 'system' ), 'gregius_prompt_type', false );
```

Source:
- `includes/class-gregius-data-prompt.php` (registration via `register_prompt_type_taxonomy()`)
- `includes/class-gregius-data-activator.php` (seeding via `ensure_prompt_type_terms()`)

[SRS: PROMPT-FR-03, PROMPT-DR-03]

## 3. Type-Scoped Resolver Contract

Source:
- `includes/class-gregius-data-prompt-resolver.php`

Primary API:
- `resolve_prompt( $prompt_id, $prompt_type = 'system' )`

Parameters:
- `$prompt_id` (int, required): Explicit prompt post ID. Resolution is explicit-only — there is no site-wide selected or factory fallback. A missing (`0`) or invalid id returns `WP_Error`.
- `$prompt_type` (string): 'system', 'security', or 'evaluation'. The prompt's type term must match.

Return contract:
- success: array with
  - `content` (effective prompt text)
  - `metadata.id`
  - `metadata.hash`
  - `metadata.source` (always `explicit`)
  - `metadata.prompt_type` ('system', 'security', or 'evaluation')
- failure: `WP_Error( 'gregius_prompt_not_found', ... )`

There is no `metadata.version` key (removed in 2.0.0).

[SRS: PROMPT-FR-04, PROMPT-FR-05, PROMPT-DR-04, PROMPT-DR-07, PROMPT-OR-02]

### 3.1 Resolution (explicit-only)

The resolver resolves only the explicit prompt post, validating each candidate:
- post type is `gregius_prompt`
- prompt-type term matches the requested type
- non-empty (trimmed) post content
- not-draft `_gregius_prompt_status`

Any failed validation returns `WP_Error` (code `gregius_prompt_not_found`). There is no fallback to a site-wide selected or factory prompt.

A prompt with no type term is treated as `system` type: it resolves for a `system` request, but does not match a `security` or `evaluation` request.

[SRS: PROMPT-FR-04, PROMPT-FR-05, PROMPT-QR-01]

### 3.2 Token expansion

Resolver expands tokens in returned content:
- `{{date}}`
- `{{time}}`
- `{{datetime}}`

Expansion uses WordPress runtime date functions.

[SRS: PROMPT-FR-05, PROMPT-QR-04]

### 3.3 Hashing behavior

Prompt hash is deterministic SHA256 over normalized content:
- CRLF normalized to LF
- trimmed before hashing

If hash metadata is missing, resolver computes and persists it.

[SRS: PROMPT-DR-04, PROMPT-QR-02]

## 4. REST Management Contract

Source:
- `includes/api/class-gregius-data-rest-prompts-controller.php`

Routes are registered under `/wp-json/gregius-data/v1/prompts` with support for list/create/update/delete.

| Route | Methods | Controller callback |
|---|---|---|
| `/prompts` | GET, POST | `get_items()`, `create_item()` |
| `/prompts/{id}` | PUT/PATCH/POST, DELETE | `update_item()`, `delete_item()` |

Permission model:
- Administrative capability checks are required for prompt management operations (`admin_permissions_check()` requires the `manage_options` capability).

### 4.1 Type-aware parameters and operations

Create/Update endpoints (`POST /prompts`, `PUT /prompts/<id>`):
- Accept `prompt_type` parameter ('system', 'security', or 'evaluation')
- Declares `prompt_type` with an `enum` ('system', 'security', 'evaluation'); WordPress rejects out-of-enum values with `400` (`rest_not_in_enum`) before the callback. The internal `normalize_prompt_type()` fallback (invalid → 'system') only applies on non-REST/internal paths.
- Store type via `wp_set_object_terms()` under `gregius_prompt_type` taxonomy
- Return `prompt_type` in response payload

The `POST /prompts/<id>/activate` route and its `activate_item()`/`deselect_other_prompts()` logic were removed in 2.0.0 (no site-wide "active" pointer).

Payload example:
```json
{
  "title": "My Custom System Prompt",
  "prompt_type": "system",
  "status": "published",
  "content": "You are a helpful assistant...",
  "notes": "Internal notes"
}
```

Response example:
```json
{
  "id": 123,
  "title": "My Custom System Prompt",
  "prompt_type": "system",
  "status": "published",
  "is_factory": false,
  "hash": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
  "modified": "2026-04-19T12:34:56Z",
  "content": "You are a helpful assistant...",
  "notes": "Internal notes"
}
```

Operational notes:
- Prompt resource responses include prompt metadata fields used by admin UI and integration code paths.
- The `version` and `selected` response fields were removed in 2.0.0.

[SRS: PROMPT-FR-07, PROMPT-FR-16, PROMPT-FR-06, PROMPT-OR-01, PROMPT-OR-07, PROMPT-DR-07]

## 5. Security Gatekeeper Contract

Source:
- `includes/rag/class-gregius-data-rag-service.php`

The security gatekeeper is an optional pre-retrieval LLM-based query classifier that prevents unsafe/policy-violating queries from reaching the RAG retrieval and generation phases.

### 5.1 API

Internal method (private, invoked from `generate_answer()`):
- `run_security_gatekeeper_check( $query, $llm_model_id, $options )`

Parameters:
- `$query` (string): User query to classify
- `$llm_model_id` (string): Model to use for classification
- `$options` (array): Optional overrides (e.g., `['prompt_type' => 'security']`)

Return:
- success: array with
  - `status` ('safe' or 'unsafe')
  - `reason` (string: explanation)
  - `prompt` (resolved security prompt metadata)
  - `provider` (provider identifier)
  - `model_used` (model identifier used)
  - `usage` (LLM token usage data)
  - `raw_response` (raw provider response)
- failure: `WP_Error` on resolution or LLM failure; returned to the caller and the request halts (no retrieval or generation)

### 5.2 Security check behavior

Gatekeeper workflow:
1. Resolves the explicit security prompt via `resolve_prompt( security_prompt_id, 'security' )` (fail-closed — a missing security prompt returns `WP_Error` and rejects the request)
2. Invokes LLM with:
   - System message: resolved security prompt content
   - User message: user query
3. Parses LLM response as JSON: `{"status":"safe|unsafe","reason":"..."}`
4. On JSON parse failure, defaults to 'safe' (fail-open); classifies as 'unsafe' only if the response contains a literal 'unsafe' substring
5. Returns normalized result with status, reason, prompt metadata, and usage info

### 5.3 RAG integration

RAG service invokes gatekeeper pre-retrieval in `generate_answer()` flow:
1. Before tool selection
2. Before any tool execution or document retrieval

If check returns unsafe status:
- Build short-circuit response: 'I can\'t help with that request.'
- Include full security_check metadata in interaction log
- Fire `gregius_data_rag_complete` and `gregius_data_rag_tool_executed` actions
- Return early without executing retrieval or generation

If check returns a `WP_Error` (resolution or LLM failure):
- Fire `gregius_data_rag_error` action
- Return the error; retrieval and generation do not run

If check returns safe status:
- Proceed to normal retrieval and generation
- Still log security_check metadata for audit

[SRS: PROMPT-FR-13, PROMPT-FR-14, PROMPT-FR-15, PROMPT-OR-05, PROMPT-OR-06]

## 6. Evaluation Contract

Source:
- `includes/rag/class-gregius-data-rag-service.php`
- `includes/ai/providers/class-gregius-data-typesafe-provider.php`

The evaluation prompt instructs the optional **evaluator model** (TypeSafe Jev, model type `evaluator`) to judge whether the retrieved context sufficiently answers a query. The RAG service resolves it with `resolve_prompt( evaluation_prompt_id, 'evaluation' )` (fail-open — the default instruction when no explicit evaluation prompt is set) and runs the retrieval-sufficiency evaluation. An `evaluation` prompt may carry an evaluation primitive (`noul` | `choice` | `score`), that primitive's criteria, and (for `choice`/`score`) a sufficiency designation, stored as prompt postmeta (`_gregius_prompt_evaluation_primitive`, `_gregius_prompt_evaluation_criteria`, `_gregius_prompt_evaluation_sufficiency`) and surfaced by the prompt resolver alongside `content`.

Behavior:
- The evaluator issues the configured primitive's typed question — the prompt content as `instructions`, the configured `criteria` forwarded verbatim — and maps the answer into `correct | insufficient | error`.
- `noul`: `correct` when the returned probability is `>= gregius_data_rag_evaluator_threshold` (default `0.5`).
- `choice`: `correct` when the selected option equals the designated sufficient option.
- `score`: `correct` when the returned score is `>=` the designated sufficient level index.
- A prompt with no primitive configured behaves as before (default `noul`, `0.5` threshold); invalid/incomplete configuration fails open (`error`) and never blocks the answer.
- The verdict is recorded in `metadata.retrieval.evaluation` (`final_verdict`, `score`, `reformulations`, `passes`) but is **observe-only** — it never gates answer generation.
- On `insufficient` (or empty retrieval), the agentic model selects a corrective step (`rewrite_query` or `respond_directly`), bounded by `gregius_data_rag_evaluator_max_reformulations` (default `1`).
- The evaluator fails open: timeout, rate-limit, or malformed responses never block the answer.

The runtime evaluator decision model is detailed in `docs/rag/developer-documentation.md` §4.4 and is distinct from the offline `wp gregius-data evaluation` runner (see `docs/rag-evaluation/`).

[SRS: PROMPT-FR-03, PROMPT-FR-04, PROMPT-OR-07]

## 7. Lifecycle Seed and Migration

Source:
- `includes/class-gregius-data-activator.php`

### 7.1 Prompt type term seeding

Activation creates taxonomy terms via `ensure_prompt_type_terms()`:
- Creates 'system' term if not present
- Creates 'security' term if not present
- Creates 'evaluation' term if not present
- Idempotent via `gregius_prompt_type_terms_seeded` option guard

[SRS: PROMPT-FR-03]

### 7.2 Factory prompt seeding

Activation seeds THREE factory prompts via `seed_default_prompts()`:

**System Default** (system type):
- Title: 'System Default'
- Type: 'system'
- Status: 'published'
- Content: Standard helpful assistant prompt with date/time placeholders
- Guard option: `gregius_data_default_prompt_seeded`

**Security Default** (security type):
- Title: 'Security Default'
- Type: 'security'
- Status: 'published'
- Content: Prompt to classify queries as safe/unsafe
- Guard option: `gregius_data_security_prompt_seeded`

**Evaluation Default** (evaluation type):
- Title: 'Evaluation Default'
- Type: 'evaluation'
- Status: 'published'
- Content: Prompt judging whether the retrieved context is sufficient for the query
- Guard option: `gregius_data_evaluation_prompt_seeded`

All are marked as factory prompts (`_gregius_prompt_is_factory=1`) for identification.

### 7.3 Legacy migration

`migrate_prompt_types()` assigns 'system' type to any prompt without type:
- Guards with `gregius_prompt_type_migrated` option
- Preserves backward compatibility

### 7.4 Placeholder migration

Lifecycle migration rewrites legacy baked date/time text in factory prompt content into:
- `Current date: {{date}}.`
- `Current time: {{time}}.`

Both routines are idempotent through option guards.

### 7.5 Factory prompt type backfill

`maybe_backfill_prompt_types()` (hooked on `init` at priority 11) repairs existing installs where factory prompts were seeded before the `gregius_prompt_type` taxonomy was registered, leaving them without a type term:
- Guarded by the `gregius_prompt_type_backfill` option (one-time).
- For each prompt with no type term, resolves its type via `_gregius_prompt_factory_type` (the factory-type hint), falling back to title/content inference in `resolve_factory_prompt_type()`.
- Assigns the resolved type term via `wp_set_object_terms()`.

## 8. Integration with RAG, CLI, and Abilities

### 8.1 RAG service integration

Source:
- `includes/rag/class-gregius-data-rag-service.php`

System prompt resolution:
- Resolves system prompt via `Gregius_Data_Prompt_Resolver::resolve_prompt( prompt_id, 'system' )` before invoking answer model
- Exposed to filter `gregius_data_rag_system_prompt`

Security gatekeeper check:
- Invokes `run_security_gatekeeper_check()` before tool selection and retrieval
- Classifies query as safe/unsafe
- Blocks unsafe queries with policy response
- Logs security check results in interaction metadata

[SRS: PROMPT-FR-12, PROMPT-FR-13, PROMPT-FR-14, PROMPT-FR-15]

### 8.2 WP-CLI answer integration

Source:
- `includes/cli/class-gregius-data-cli-answer.php`

CLI supports prompt overrides:
- `--prompt-id=<id>`
- `--prompt=<identifier>`

Validation behavior:
- rejects conflicting override arguments
- validates numeric IDs and identifier resolution
- respects type-scoped resolution for explicit prompts

[SRS: PROMPT-FR-17, PROMPT-OR-03]

### 8.3 Abilities integration

Source:
- `includes/class-gregius-data-abilities-manager.php`

Abilities answer path supports:
- `prompt_id`
- `prompt`

Validation behavior:
- rejects invalid combinations
- resolves prompt identifiers through manager helper methods
- respects type-scoped resolution for explicit prompts

[SRS: PROMPT-FR-17, PROMPT-OR-03]

## 9. Extension Points

Prompt subsystem behavior can be influenced by integration-facing hooks and filters in consuming subsystems, especially RAG service layers.

Primary integration hooks:
- `gregius_data_rag_system_prompt` — Filter system prompt before model invocation
- `gregius_data_rag_error` — Action fired when the security gatekeeper or another RAG step returns a `WP_Error`

Guidance:
- Prefer prompt-content mutation through the documented filter in consumer context.
- Avoid direct mutation of resolver internals unless changing subsystem contract intentionally.
- For security gatekeeper customization, select a published 'security' type prompt in the block editor.

## 10. Troubleshooting

### Prompt not resolving

Check:
1. Prompt exists and is `gregius_prompt` post type.
2. Prompt has non-empty content.
3. `_gregius_prompt_status` is not `draft`.
4. An explicit prompt id is supplied and resolves to a published, non-draft prompt.

### Ambiguous or invalid prompt override

Check:
1. Do not provide both prompt override inputs together.
2. Prefer ID-based override for deterministic resolution.
3. Validate target prompt post exists and is valid.

### Date/time values appear static

Check:
1. Prompt content still contains placeholder tokens, not baked timestamps.
2. Placeholder migration has executed for legacy factory prompt content.

### Hash missing or inconsistent

Check:
1. Resolver path has run at least once to backfill missing hash.
2. Content normalization assumptions match subsystem hash contract.

## 11. Parity Coverage Snapshot

Documented and code-backed:
- Prompt CPT + metadata contract
- Explicit-only prompt resolver behavior
- Runtime token expansion and deterministic hashing
- REST prompt management with admin permission boundaries
- Activation seed and placeholder migration idempotency
- RAG, CLI, and Abilities integration contracts
