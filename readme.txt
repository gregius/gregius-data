=== Gregius Data ===
Contributors: hectorjarquin, gregiusteam
Tags: ai, rag, semantic search, postgresql, embeddings
Requires at least: 6.9
Tested up to: 7.1
Stable tag: 2.1.0
Requires PHP: 8.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Give WordPress developers a foundation to build AI-powered features.

== Description ==

Gregius Data is an open-source orchestration layer for AI workflows in WordPress.

It connects WordPress content with PostgreSQL-backed retrieval and AI provider workflows using familiar WordPress patterns.

WordPress remains the source of truth. PostgreSQL runs alongside as a secondary execution layer for retrieval and vector operations.

**Key Features:**

* **RAG Workflow** - Retrieval, governance, answer generation, and source attribution
* **Provider Architecture** - Database backends and AI providers behind stable contracts
* **Selective Sync** - Choose which post types are synchronized to PostgreSQL
* **Interaction and Logs** - Operational visibility for request flows and outcomes
* **Orchestration Controls** - Retrieval, model selection, and policy controls in one workflow
* **Integration Surface** - REST API, WP-CLI, and hooks for extension and automation
* **RAG Assistant Block** - Drop a retrieval-augmented chat assistant into any page with its own model and prompt controls

= How It Works =

1. Syncs your WordPress content to PostgreSQL (you choose what syncs)
2. Runs retrieval operations from PostgreSQL-backed data
3. Executes RAG generation with your configured AI provider (optional)
4. Returns answer data with source metadata and governance context
5. Captures interaction/log details for monitoring and review

**Your WordPress stays on MySQL.** PostgreSQL runs alongside as a secondary execution layer.

= Use Cases =

* **Grounded site assistants** based on your published WordPress content
* **RAG-driven Q&A experiences** where source attribution is required
* **Recommendation engines** that suggest relevant content using semantic similarity
* **Developer-oriented AI integrations** using REST API, hooks, and WP-CLI

== Installation ==

= Requirements =

* WordPress 6.9 or higher (required for the Abilities API)
* PHP 8.2 or higher
* Connection mode (choose one): Supabase (managed, recommended) or Direct PostgreSQL 12+ with pgvector (self-hosted/direct path; requires PDO + pdo_pgsql)
* Optional AI provider credentials for generation workflows

= Database Setup =

**Managed (Recommended):**
* [Supabase](https://supabase.com)

**Direct PostgreSQL (Alternative):**
* Install PostgreSQL 12+ with the pgvector extension
* Run: `CREATE EXTENSION IF NOT EXISTS vector;`

= Plugin Installation =

1. Navigate to Plugins
2. Install and activate
3. Navigate to Data

= WP-CLI Commands =

Core command examples:

* `wp gregius-data list-connections`
* `wp gregius-data answer "What is dementia care?" --format=json`
* `wp gregius-data evaluation validate-config`
* `wp gregius-data evaluation run --framework=ragas`

Evaluation config templates are shipped inside the plugin under:

* `wp-content/plugins/gregius-data/includes/cli/resources/evaluation/`

Recommended writable local config location:

* `wp-content/uploads/gregius-data/config/`

Evaluation artifacts are written outside the plugin directory by default so they are not lost on plugin updates:

* `wp-content/uploads/gregius-data/artifacts/`

== Frequently Asked Questions ==

= Does this replace my MySQL database? =

No. WordPress stays on MySQL. PostgreSQL runs alongside as a secondary layer for retrieval operations. Your primary WordPress database is not replaced.

= What happens if PostgreSQL is unavailable? =

The WordPress site itself remains available, but retrieval operations that depend on PostgreSQL are affected until the connection is restored.

= Do I need to know SQL? =

No. The dashboard handles everything through a visual interface. You only need basic connection details (host, database name, credentials).

= What data is synced to PostgreSQL? =

Only content from the post types you choose for synchronization.

= Which AI providers are supported? =

Supported providers include OpenAI, Anthropic, Google Gemini, DeepSeek, Cohere, and TypeSafe (evaluation) when configured.

= Do I need AI API keys to use the plugin? =

No. PostgreSQL synchronization and retrieval infrastructure can be configured without AI API keys. API keys are only required when generation workflows are enabled.

= Does this work with page builders? =

Yes. The plugin syncs final post content regardless of how it's created (Gutenberg, Classic Editor, Page Builders, etc.).

= How much does managed PostgreSQL hosting cost? =

Supabase provides a free tier for evaluation. Paid costs depend on your usage and provider plan.

= Can I sync PDF attachments for retrieval? =

Yes. Enable the "attachment" post type in the Sync tab. A vision-capable model must be active first (the dashboard will guide you). Text is extracted from each eligible PDF and flows through the same search and vector pipeline as regular posts.

= Which models can extract text from documents? =

Google Gemini (native PDF input — recommended), OpenAI GPT-4o / GPT-4o-mini, and Anthropic Claude models. DeepSeek does not support document or vision input.

= Does document extraction cost money? =

Yes. Each eligible PDF is sent to your configured vision model once; unchanged files are not re-extracted. Cost depends on the model and file size — Gemini's native PDF text extraction is typically the most cost-effective.

== Contributors & Developers ==

Gregius Data is open source software. The following people have contributed to this plugin.

* **Hector Jarquin** — Lead developer and maintainer
* **Gregius** — Product owner and sponsor

Visit the contributor profiles on WordPress.org:
* https://profiles.wordpress.org/hectorjarquin/
* https://profiles.wordpress.org/gregiusteam/

== Screenshots ==

1. One registry for every supported AI model — LLM, embeddings, rerank and evaluator.
2. Register any supported model by type and provider, with its own key and limits.
3. Monitor each connection: uptime, health checks and database extension status.
4. Connect with PDO, or use Supabase over REST where no PHP extensions are available.
5. Control the sync lifecycle: retry queue, real-time updates and post statuses.
6. Choose which post types sync, and see drift measured per type as content changes.
7. Point attachments at a vision-capable model to extract text from PDFs before sync.
8. See coverage and drift for every embedding model attached to a connection.
9. Attach any registered embedding model to the selected connection in one step.
10. Generate vectors in batches for pending content, with live progress and a stop control.
11. Every install ships with factory prompts — system, security and evaluation.
12. The Evaluation prompt scores whether retrieved context actually answers the query.
13. Enable enhanced search, tune dual retrieval and monitor health from one screen.
14. Choose the connection and the embedding model that power semantic search.
15. Filter logs by level, component, connection and date to trace any pipeline.
16. Drop the RAG Assistant block into any page and point it at a PostgreSQL connection.
17. Assign a model to each role — embedding, agentic, rerank, evaluator, answer.
18. Set the placeholder, stream answers to the page and restrict it to logged-in users.

== Changelog ==

= 2.1.0 =
* Added the `gregius-data/chat-assistant` block — an assistant-ui chat shell that streams RAG answers from the existing SSE/REST backend, with markdown rendering (GFM tables + sanitization), reasoning display, citations, progress surfacing, conversation continuity, guest gating, per-message copy/regenerate actions, and a config editor with a live preview

= 2.0.0 =
* Removed the site-wide "active" prompt gate — prompts are now bound per block, pre-filled from the factory prompts, and the block pickers list only published prompts
* Removed the `/activate` REST route and the `selected`/`version` fields; `resolve_prompt()` is now explicit-only
* Added a one-time migration to clean up the retired prompt meta and backfill existing blocks' prompt slots
* The RAG assistant now respects a connection's inactive state on the frontend
* The block editor surfaces "Connection is inactive" instead of a generic error

= 1.2.2 =
* Inactive connections now return a graceful "inactive" response instead of a server error across every connection-using REST endpoint
* Connection health monitoring reports inactive connections as a known state instead of a failure

= 1.2.1 =
* Fixed the dashboard logs page (mangled REST URLs and a missing Notice import)
* Guarded the search trigram-status endpoint so inactive connections no longer return a server error

= 1.2.0 =
* Added a public evaluator extension point — gregius_data_evaluate_batch() plus the gregius_data_evaluator_result filter — so dependent plugins can run batched evaluations without owning the TypeSafe client
* The gregius_data_rag_response result now always carries chunks (empty on the abstain path) for a consistent result shape

= 1.1.0 =
* Added choice and score evaluation primitives for the evaluator prompt: an evaluation prompt can now select noul, choice, or score, define its criteria, and (for choice/score) a sufficiency designation, wired from the dashboard Prompts page through the REST API and prompt resolver to the retrieval-sufficiency evaluator
* Removed stale gg-intelligence/* guest-route defaults from the gregius_data_rag_guest_allowed_routes allowlist (gregius-intelligence now registers these under gregius-intelligence/v1 itself)

= 1.0.4 =
* Fixed the retry queue so a failed post deletion retries through the default connection instead of an undefined connection key
* Removed a duplicated option prefix from the uninstaller cleanup
* Removed an unused test stub file

= 1.0.3 =
* Coding standards compliance and internal cleanup — no user-facing behavior change
* Removed an unused internal database method (`Gregius_Data_DB::delete_term_relationships()`) that had no callers
* Removed unused commented-out provider aliases from the provider factory

= 1.0.2 =
* RAG progress feedback: emit a "Preparing follow-up questions..." stage when generating follow-up questions, and a "Retrieving relevant content..." stage during passage retrieval
* Entity-grounded answers on PostgREST connections now use the same cleaned content (shortcodes stripped, 10-character minimum) as direct PostgreSQL connections
* Note: REST (non-streaming) answers still return a single response and therefore do not emit intermediate progress stages

= 1.0.1 =
* Supabase (PostgREST) sync parity: metadata tracking, validation counts, and drift alerts operate through the provider layer
* Simultaneous synchronization to every active connection (direct PostgreSQL and Supabase together)
* Attachments sync their mime type and parent column on both backends; detached or deleted attachments are removed from every active connection
* Postmeta drift counts mirror the WordPress-side meta key filtering on both backends
* Dashboard validation reads a pre-aggregated read model for fast drift status on load
* Real-time sync is enabled by default and governs post-save sync
* Dedicated schema versioning with a Supabase schema-update flow
* Supabase count functions for postmeta and cleaning-needed validation
* The schema update banner compares against a dedicated schema version

= 1.0.0 =
* Initial release
* Selective WordPress to PostgreSQL synchronization for chosen post types
* Retrieval and semantic search workflows over PostgreSQL-backed data
* Vector and embeddings management workflows
* RAG orchestration with source-aware response metadata
* Multi-provider AI support (OpenAI, Anthropic, Google Gemini, DeepSeek, Cohere, TypeSafe)
* Connection health checks and schema setup tooling
* Retry queue for failed synchronization operations
* Admin dashboard modules: Models, Connections, Sync, Vectors, Prompts, Search, and Logs
* REST API, WP-CLI commands, and hooks for developer integrations

== Repository ==

Source code and build instructions:
https://github.com/gregius/gregius-data

This plugin uses composer for PHP dependency management and @wordpress/scripts for asset compilation. Source JavaScript lives in `assets/src/` and compiles to `assets/build/`. All PHP source is human-readable.

== Upgrade Notice ==

= 2.1.0 =
No action required — no schema or database changes.

= 1.2.2 =
No action required — no schema or database changes.

= 1.2.1 =
No action required — no schema or database changes.

= 1.2.0 =
No action required — no schema or database changes.

= 1.1.0 =
No action required — no schema or database changes.

= 1.0.4 =
No action required — no schema or database changes. This is a maintenance release.

= 1.0.3 =
No action required — no schema or database changes. This is a maintenance release.

= 1.0.2 =
No action required — no schema or database changes. This release only adds progress feedback and aligns entity-content cleaning across connection types.

= 1.0.1 =
Supabase connections should re-run the schema SQL (or use the new "Update Schema" button) to install the two count functions and stamp schema version 1.0.1. Real-time sync is now enabled by default.

= 1.0.0 =
Initial public release. After activation, configure your PostgreSQL connection, run schema setup, and choose synchronized post types before enabling retrieval and generation workflows.

== Privacy Policy ==

This plugin syncs publicly visible WordPress content (posts, pages, custom post types you select) to an external PostgreSQL database you control. No user data, passwords, or sensitive information is synced. Connection details are stored using standard WordPress options API.

== External Services ==

This plugin connects to services you configure:

1. PostgreSQL database provider (required):
- You provide and control this database connection (self-hosted or managed provider). When using Supabase, the plugin connects to your project's servers (e.g. `*.supabase.co` for the REST API).

2. AI provider APIs (optional):
- OpenAI, Anthropic, Google Gemini, DeepSeek, Cohere, and TypeSafe are used only if you configure them. An account and API key are required for each provider.
- Servers called: OpenAI (`api.openai.com`), Anthropic (`api.anthropic.com`), Google Gemini (`generativelanguage.googleapis.com`), DeepSeek (`api.deepseek.com`), Cohere (`api.cohere.com`), and TypeSafe (`api.typesafe.ai`).
- Requests to generation/embedding/rerank workflows send request data to the provider you selected. Data is sent only when a workflow runs (a query, sync, embedding, or rerank operation) and only after you have configured that provider.
- OpenAI Terms: https://openai.com/policies/terms-of-use/ | Privacy: https://openai.com/policies/privacy-policy/
- Anthropic Terms: https://www.anthropic.com/legal/consumer-terms | Privacy: https://www.anthropic.com/privacy
- Google Gemini Terms: https://policies.google.com/terms | Privacy: https://policies.google.com/privacy
- DeepSeek Terms: https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html | Privacy: https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html
- Cohere Terms: https://cohere.com/terms-of-use | Privacy: https://cohere.com/privacy
- TypeSafe Terms: https://typesafe.ai/terms | Privacy: https://typesafe.ai/privacy

You are responsible for each configured provider's terms and privacy policy.
