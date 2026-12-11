# Development Plan

Status key: ✅ done · 🟡 partial · ⬜ not started

| Phase | Scope | Status |
|---|---|---|
| 1 Foundation | Bootstrap, modules, admin menu, permissions, settings, DB, logging, GitHub, CI | ✅ |
| 2 Core SEO | Metadata, canonical, robots, Open Graph, sitemaps, schema, breadcrumbs | ✅ |
| 3 Content optimization | Rule-based analysis, headline/metadata/keyword checks, missing-metadata lists | ✅ analysis, lists and bulk editor |
| 4 Newsroom SEO | NewsArticle, News sitemap, checklist, freshness, author/publisher | ✅ incl. author profile fields (job title, profile links, expertise) in Person schema |
| 5 SEO intelligence | Keyword map + cannibalisation ✅, search intent ✅, topic clusters ✅, entities/key phrases ✅, AI provider architecture with consent and limits ✅ (Anthropic provider); licensed keyword data (volume/difficulty) ⬜ needs a data provider contract | 🟡 all but licensed keyword data |
| 6 Search performance | Site Kit integration ✅ (replaces bring-your-own OAuth), CSV import ✅, performance dashboard ✅, editor panel ✅, GA4 ✅; direct Advercio OAuth module kept, disabled (verification against a real Site Kit install pending) | ✅ |
| 7 Technical monitoring | 404 log ✅, redirects ✅, indexability audit ✅, URL inspector ✅, outgoing broken-link scanner ✅, availability monitor (robots.txt, sitemaps, important URLs) ✅, duplicate descriptions and canonical checks ✅, issue resolution history ✅ | ✅ |
| 8 Growth platform | Internal linking (orphans, most linked, opportunities with approved insertion, related) ✅, planner (tasks, calendar, recommendations, clusters) ✅, image SEO (alt report ✅), video sitemap and VideoObject ✅, automation center (jobs ✅) | ✅ |
| 9 Migration & integrations | Yoast/Rank Math migration with preview/backup/rollback ✅ (plus WP-CLI); real-plugin compatibility suite against Yoast SEO and Rank Math in CI ✅; Advercio integrations ✅ (integration contract: `advercio_seo_output_active()`, `advercio_seo_get_post_seo()`, `post-seo` REST route, `advercio-seo` theme support, `advercio_seo_integrations` registry; testing against the real Advercio products ⬜ needs those products); theme compatibility check and theme matrix in CI (9 themes) ✅ | ✅ code complete |
| 10 Hardening | MySQL/MariaDB matrix ✅, multisite check ✅, translation template ✅, docs ✅, packaging ✅; performance profiling on 20,000 posts ✅, automated accessibility audit (axe-core, WCAG 2 A/AA) ✅; external security review and assistive-technology testing ⬜ (need outside people) | 🟡 |

Phases 3, 4, 7 and 8 were started early where the work reused Phase 1–2 components cheaply (the analyzer, auditor and admin screens). The remaining items stay in their original phases.

## Next tasks (in order)

1. Phase 6: verify the Site Kit integration on a real site with Site Kit connected to Search Console and GA4 (admin and shared view-only user), and import real Search Console / GA4 CSV exports.
2. Phase 5: try the AI Assistant with a real API key (enter it on the AI Assistant screen, record consent, turn it on) and review suggestion quality on Hindi and English posts.
3. Phase 5: licensed keyword data (search volume, difficulty) once a provider and contract are chosen, behind the same consent pattern as AI.
4. Phase 9: check the integration contract against the real Advercio theme, Visual Builder, Story Studio and VSK News Core once they are available, and add product-specific work if they need more.
5. Phase 10: external security review and testing with screen readers.
