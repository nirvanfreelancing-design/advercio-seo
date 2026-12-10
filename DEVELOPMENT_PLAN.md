# Development Plan

Status key: ✅ done · 🟡 partial · ⬜ not started

| Phase | Scope | Status |
|---|---|---|
| 1 Foundation | Bootstrap, modules, admin menu, permissions, settings, DB, logging, GitHub, CI | ✅ |
| 2 Core SEO | Metadata, canonical, robots, Open Graph, sitemaps, schema, breadcrumbs | ✅ |
| 3 Content optimization | Rule-based analysis, headline/metadata/keyword checks, missing-metadata lists | ✅ analysis, lists and bulk editor |
| 4 Newsroom SEO | NewsArticle, News sitemap, checklist, freshness, author/publisher | 🟡 done except author profile schema fields (sameAs/jobTitle UI) |
| 5 SEO intelligence | Keyword map + cannibalisation ✅; search intent, topic clusters, entity extraction, AI provider architecture, licensed keyword data ⬜ | 🟡 |
| 6 Search performance | Site Kit integration ✅ (replaces bring-your-own OAuth), CSV import ✅, performance dashboard ✅, editor panel ✅, GA4 ✅; direct Advercio OAuth module kept, disabled (verification against a real Site Kit install pending) | ✅ |
| 7 Technical monitoring | 404 log ✅, redirects ✅, indexability audit ✅, URL inspector ✅, outgoing broken-link scanner ✅, availability monitor (robots.txt, sitemaps, important URLs) ✅, duplicate descriptions and canonical checks ✅, issue resolution history ✅ | ✅ |
| 8 Growth platform | Internal linking, planner, image SEO (alt report ✅), video SEO/sitemap, automation center (jobs ✅) | 🟡 |
| 9 Migration & integrations | Yoast/Rank Math migration with preview/backup/rollback ✅ (plus WP-CLI); Advercio integrations, third-party compatibility testing ⬜ | 🟡 |
| 10 Hardening | MySQL/MariaDB matrix ✅, multisite check ✅, translation template ✅, docs ✅, packaging ✅; external security review, performance profiling on a large site, accessibility audit ⬜ | 🟡 |

Phases 3, 4, 7 and 8 were started early where the work reused Phase 1–2 components cheaply (the analyzer, auditor and admin screens). The remaining items stay in their original phases.

## Next tasks (in order)

1. Phase 6: verify the Site Kit integration on a real site with Site Kit connected to Search Console and GA4 (admin and shared view-only user), and import real Search Console / GA4 CSV exports.
2. Phase 5: AI provider interface (`Ai\Provider`) with consent gate and usage limits. Every suggestion is labelled and requires approval.
3. Phase 8: internal-link index from the new `links` table (incoming/outgoing counts, orphan pages) and related-article suggestions with manual approval.
4. Phase 9/10: test the migration against real Yoast SEO and Rank Math installs (not only seeded meta), and test popular themes.
