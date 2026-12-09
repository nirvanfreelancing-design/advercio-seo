# Development Plan

Status key: ✅ done · 🟡 partial · ⬜ not started

| Phase | Scope | Status |
|---|---|---|
| 1 Foundation | Bootstrap, modules, admin menu, permissions, settings, DB, logging, GitHub, CI | ✅ |
| 2 Core SEO | Metadata, canonical, robots, Open Graph, sitemaps, schema, breadcrumbs | ✅ |
| 3 Content optimization | Rule-based analysis, headline/metadata/keyword checks, missing-metadata lists | 🟡 analysis + lists done; bulk editing ⬜ |
| 4 Newsroom SEO | NewsArticle, News sitemap, checklist, freshness, author/publisher | 🟡 done except author profile schema fields (sameAs/jobTitle UI) |
| 5 SEO intelligence | Keyword map + cannibalisation ✅; search intent, topic clusters, entity extraction, AI provider architecture, licensed keyword data ⬜ | 🟡 |
| 6 Search performance | GSC OAuth, performance dashboard, query/page analysis, GA4 | ⬜ |
| 7 Technical monitoring | 404 log ✅, redirects ✅, indexability audit ✅, URL inspector ✅; outgoing broken-link scanner, sitemap availability monitor ⬜ | 🟡 |
| 8 Growth platform | Internal linking, planner, image SEO (alt report ✅), video SEO/sitemap, automation center (jobs ✅) | 🟡 |
| 9 Migration & integrations | Yoast/Rank Math migration with preview/backup/rollback, Advercio integrations, compatibility testing | ⬜ |
| 10 Hardening | Security review, performance profiling, accessibility, MySQL matrix, docs, packaging | ⬜ |

Phases 3, 4, 7 and 8 were started early where the work reused Phase 1–2 components cheaply (the analyzer, auditor and admin screens). The remaining items stay in their original phases.

## Next tasks (in order)

1. Phase 9 migration: read Yoast (`_yoast_wpseo_*`) and Rank Math (`rank_math_*`) meta, preview it, map fields, back up to a JSON export, migrate in batches, verify, and roll back. Do this before Phase 6, because publishers switching plugins need it first.
2. Phase 3: bulk metadata editor (list table with inline edit, capability-checked).
3. Phase 7: outgoing broken-link scanner (cron, batched, `wp_remote_head`, rate-limited, per-host backoff).
4. Phase 6: Search Console OAuth: Google client configuration, token storage, refresh, property selection and quota-aware sync into a `gsc_daily` table.
5. Phase 5: AI provider interface (`Ai\Provider`) with consent gate and usage limits. Every suggestion is labelled and requires approval.
