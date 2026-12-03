---
name: gregius-data-constitution
type: knowledge
description: "gregius-data constitution — ownership, boundaries, conventions, build/test, and anti-patterns. The guardrail for AI agents and developers."
tags: [constitution, ownership, boundaries, gregius-data]
---

# Gregius Data

## Project overview

Gregius Data is an open-source orchestration layer for AI workflows in WordPress.
It connects WordPress content with PostgreSQL-backed retrieval and AI provider
workflows using familiar WordPress patterns — WordPress remains the source of
truth, PostgreSQL runs alongside as a secondary execution layer for retrieval and
vector operations. It is a foundation for any WordPress developer to build
AI-powered features: RAG workflow, provider architecture, selective sync,
interactions and logs, orchestration controls, and a REST API / WP-CLI / hooks
integration surface.

## Ownership & boundaries

### What gregius-data owns
- Shared platform services: the RAG workflow (retrieval, governance, answer
  generation, source attribution), provider architecture (database backends and AI
  providers behind stable contracts), selective sync, interactions and logs,
  orchestration controls, and the integration surface (REST API, WP-CLI, hooks).
- The public contract surface — every `gregius_data_*` filter/action. These are
  STABLE APIs; the canonical catalog is `docs/hooks/developer-documentation.md`.

### What gregius-data depends on
- External services only: PostgreSQL (retrieval + vector execution), configured AI
  providers, and the TypeSafe/JEV evaluator. It does not depend on any other
  plugin — it is a standalone foundation.

### Who depends on gregius-data
- Any third-party consumer — integrate through public hooks and stable contracts,
  **never** by reaching into internal classes.

## Decision tree (use before implementing)

1. **Shared-platform concern or consumer-domain?** Platform → implement in
   `gregius-data`. Consumer-domain behavior → belongs in the consuming plugin or
   integration.
2. **Existing contract cover it?** Yes → extend through it; do not duplicate. No →
   define the smallest compatible contract, document it, then implement.
3. **New hook needed?** Only when the behavior cannot be expressed safely with the
   existing filters/actions. Every new public hook is documented in
   `docs/hooks/developer-documentation.md`.

## Conventions

- **Hooks first.** Prefer extending behavior through hooks/filters before introducing
  new storage or service classes.
- **Backward compatibility.** Additive over breaking, always — for public payloads,
  response shapes, and hook signatures.
- **Multisite.** Support single-site and multisite. Derive table names with
  `$wpdb->prefix`; never hardcode `wp_`.
- **Logging.** `Gregius_Data_Logger` is the single pipeline — no parallel logging
  stacks; telemetry is non-blocking.
- **Documentation.** Every new public service ships a `developer-documentation.md` in
  its `docs/` subdirectory on day one.
- **Public docs.** Do not commit public-facing `.md`/`.html` output; generation lives
  in `.github/prompts/`.

## Build & test

```bash
vendor/bin/phpunit    # unit + integration (no database required)
./bin/test --wp       # WP integration (needs a reachable MySQL)
vendor/bin/phpcs      # lint
```

## Definition of done

- Ownership boundary respected — platform stays in `gregius-data`, consumer logic in the consumer.
- No public contract broken without an explicit versioning decision.
- Every new public hook/interface documented before merge.
- Docs updated where behavior changed.

## Anti-patterns (do not)

- Absorb consumer-domain feature logic into `gregius-data`.
- Expose unstable or internal classes as public contracts.
- Add parallel logging stacks alongside `Gregius_Data_Logger`.
- Break public hook signatures, API payloads, or schema contracts when an additive change would do.
- Add undocumented public hooks or filters.
