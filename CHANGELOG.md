# Changelog

All notable changes to Gregius Data will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.1.0] - 2026-12-07

### Added
- New `gregius-data/chat-assistant` block: an assistant-ui chat shell that streams RAG answers from the existing SSE (`gregius_data_rag_stream`) and REST (`/gregius-data/v1/rag/chat`) endpoints through a `useLocalRuntime` + `ChatModelAdapter`. Includes GFM markdown rendering with XSS sanitization and invisible-Unicode stripping, reasoning display, citations (inline `[Source N]` markers + a references list), RAG progress surfacing, conversation continuity, guest-access gating, stop/new-conversation controls, per-message copy/regenerate actions, and a configuration editor with a REST-backed live preview. `rag-assistant` is untouched and remains fully working.

## [2.0.0] - 2026-12-06

### Changed
- Prompts become peers of models: the site-wide "active" prompt gate is removed and prompts are bound per block. The `rag-assistant` block now pre-fills `promptId`/`securityPromptId`/`evaluationPromptId` from the factory prompts, and the block pickers list only published prompts.

### Removed
- The site-wide "active" prompt pointer (`_gregius_prompt_selected`), the dead `_gregius_prompt_version` ordinal, the admin-only `POST /gregius-data/v1/prompts/{id}/activate` route, and the `selected`/`version` REST payload fields.
- The dashboard "Select Prompt" kebab action, the "Activity:" cell, the "Version" badge, and the "Origin: System Default" badge.
- The `resolve_prompt()` selected/factory fallback chain — resolution is now explicit-only. Its returned `metadata.version` key is removed and `metadata.source` is always `explicit`.

### Added
- A single once-guarded, idempotent 2.0.0 migration that deletes the retired prompt meta (preserving `_gregius_prompt_is_factory`) and backfills existing `rag-assistant` blocks' unset prompt slots from the factory prompts.

### Fixed
- The `rag-assistant` block now respects a connection's inactive state on the frontend (SSE) path — previously only the REST endpoints rejected an inactive connection.
- The block editor now surfaces "Connection is inactive" instead of a generic "could not render an answer" error.

## [1.2.2] - 2026-12-04

### Fixed
- Inactive connections now return a canonical graceful response (`200 { success: false, reason: 'inactive', error: 'Connection is inactive' }`) across every connection-using REST endpoint — search schema/language/trigram-status, sync validation, vector queue and generation, sync delete, and RAG — instead of surfacing as an HTTP 500 "server error".
- A single canonical `is_active` interpretation (handling `false`/`0`/`'0'`/`'b:0;'`/`''` as inactive, `true`/`1`/`'1'`/`'b:1;'` as active, and an absent key as active) replaces per-endpoint parsing across the search, sync, and vector controllers.
- Connection health monitoring reports an inactive connection as a known "inactive" state and no longer records it as a failure or fires an alert for it.

## [1.2.1] - 2026-12-04

### Fixed
- Fixed AI-spaced string literals in the dashboard logs store (mangled `/gregius-data/v1/logs` URLs → 404) and un-ignored the logs store source.
- Added the missing `Notice` import in `LogsPage.js` ("Notice is not defined").
- Guarded `get_trigram_status()` on `! is_active` — inactive connections return `200 { reason: 'inactive' }` instead of a 500.

## [1.2.0] - 2026-12-03

### Added
- Public evaluator extension point: `gregius_data_evaluate_batch( string $state, array $questions, array $options )` runs a batched evaluation against a state/evidence string and emits the `gregius_data_evaluator_result` filter (arity 4), so dependent plugins can run batched evaluations without owning the TypeSafe client. Fail-open (returns a `WP_Error`, never throws), retry-once for transient errors, and documented in `docs/hooks/developer-documentation.md`.

### Changed
- The `gregius_data_rag_response` filter result now always carries `chunks` (an empty array on the abstain path) alongside `answer`, `sources`, and `metadata.citation_sources`, so the result shape is consistent across the success and abstain paths.

## [1.1.0] - 2026-12-01

### Added
- Choice and score evaluation primitives for the evaluator prompt: an `evaluation` prompt can now select `noul`, `choice`, or `score`, define that primitive's criteria, and (for `choice`/`score`) a sufficiency designation — wired from the dashboard Prompts page through the REST API and prompt resolver to the retrieval-sufficiency evaluator.

### Removed
- Stale `gg-intelligence/*` guest-route defaults from the `gregius_data_rag_guest_allowed_routes` allowlist (`gg-intelligence/v1/rag/conversations/nba-event`, `gg-intelligence/v1/rag/conversations/nba-lifecycle-event`, `gg-intelligence/v1/rag/conversations/pill-feedback`, `gg-intelligence/v1/rag/conversations/turn-feedback`); gregius-intelligence now registers these under `gregius-intelligence/v1` itself.

## [1.0.4] - 2026-11-22

### Fixed
- Retry queue: a queued `delete_post` retry no longer references an undefined `connection_name` key and now uses the default connection, consistent with the other retry operations.
- Uninstaller: removed a duplicated `gregius_data_` option prefix from the blog and network data cleanup loops.

### Removed
- Orphan `tests/wp-mock-functions.php` test stub (header docblock only, never required).

## [1.0.3] - 2026-11-21

### Changed
- Coding standards compliance (WordPress-Core + WordPress-Extra + PHPCompatibility) across the codebase. No user-facing behavior change.

### Removed
- `Gregius_Data_DB::delete_term_relationships()` — unused internal method with no callers.
- Commented-out provider aliases from `Gregius_Data_Provider_Factory`.

## [1.0.2] - 2026-11-01

### Added
- RAG progress feedback: a "Preparing follow-up questions..." stage when generating follow-up questions, and a "Retrieving relevant content..." stage during passage retrieval.

### Fixed
- Entity-grounded answers on PostgREST (Supabase) connections now apply the same content cleaning (tag and shortcode stripping, whitespace collapse, 10-character minimum, cleaned title) as direct PostgreSQL connections.

## [1.0.1] - 2026-10-26

### Added
- Dedicated schema versioning (`GREGIUS_DATA_SCHEMA_VERSION`) with a Supabase schema-update flow (copy/verify).
- Two Supabase count functions: `gregius_data_count_postmeta` and `gregius_data_count_cleaning_needed`.
- A five-state validation status (`healthy` / `warning` / `critical` / `degraded` / `error`) and a separate health-check email for connection failures.
- Database provider `upsert()` (PostgREST via merge-duplicates, PostgreSQL via `ON CONFLICT`).
- Simultaneous synchronization to every active connection (direct PostgreSQL and Supabase together) for posts, terms, taxonomies, relationships, meta, and attachments.

### Changed
- Lifecycle metadata tracking, row-count validation, and drift alerts for Supabase (PostgREST) connections operate through the provider layer; drift reporting uses provider-based counts.
- The schema update banner compares against a dedicated schema version rather than the plugin version.
- Postmeta drift counts mirror the WordPress-side meta_key filtering on both direct PostgreSQL and Supabase.
- The real-time sync toggle governs post-save sync.
- PDO schema version stamping records the schema version and reads a single source of truth (`gregius_data_schema_meta`).
- Direct PostgreSQL "Update Schema" completes the postmeta migration against the intended table schema.
- Attachments sync their `post_mime_type` and `post_parent` columns on both backends; detached or deleted attachments are removed from every active connection.
- Dashboard validation reads a pre-aggregated read model (recomputed on write) for load-time drift status.
- Real-time sync is enabled by default.

## [1.0.0] - 2026-10-24

### Added
- Initial public release
- Selective WordPress-to-PostgreSQL synchronization for chosen post types
- Vector embeddings: API providers plus a local HashingTF fallback (Murmur3, 1024D)
- Semantic search with fuzzy typo tolerance
- RAG orchestration with source-aware response metadata
- RAG Assistant block with per-role model assignment and streaming answers
- Multi-provider AI support (OpenAI, Anthropic, Google Gemini, DeepSeek, Cohere, TypeSafe)
- PDF attachment extraction via vision-capable models
- Factory prompts (System, Security, Evaluation) seeded on activation
- RAG evaluation via the ragas framework (WP-CLI)
- WordPress Abilities API integration (WP 6.9+)
- Connection health monitoring, retry queue, and schema setup tooling
- Multisite support (per-site settings, cron, and sync defaults)
- React admin dashboard: Models, Connections, Sync, Vectors, Prompts, Search, and Logs
- REST API, WP-CLI commands, and hooks for developer integrations
- Translation-ready (text domain); no bundled translations
