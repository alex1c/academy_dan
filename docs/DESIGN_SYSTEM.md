# Design system & branding — Academy Dan

Phase **1.6 / 1.6.1** ships a working portal visual shell in `themes/academy-dan-child/`. Official emblems are still **not** bundled until the academy approves use.

## Official reference (read-only)

Primary public source: [https://spbmta.com/](https://spbmta.com/)

| Item | Value observed on official site (2026-12-01) |
|------|-----------------------------------------------|
| Short name | СПб МТА / СПБМТА |
| Full name | Морская техническая академия имени адмирала Д. Н. Сенявина |
| Phone (reception) | +7 (812) 620-87-08 |
| Fax (listed) | +7 (812) 750-29-83 |
| E-mail | info.spbmta@obr.gov.spb.ru |
| VK | [vk.com/spb_mta](https://vk.com/spb_mta) |
| Official site | https://spbmta.com/ |

Do **not** mass-copy photos, texts, or brand assets from the official site into this repository.

## Product visual concept

**Modern educational operations portal with maritime identity** — not a generic WordPress blog theme and not a full marketing clone of the official site.

Priorities: students/teachers, schedule access, strong mobile layout, simple admin editing, calm academic tone.

## Separation of concerns

| Layer | Responsibility |
|-------|----------------|
| Platform / Compose / backups | Infra — unchanged by branding |
| Schedule / domain logic | Future Phase 2 plugin/module — **not** in the child theme |
| Visual theme | `academy-dan-child` + Kadence parent (unmodified) |
| Org branding | WP Site Identity, menus, `academy_dan_branding()` filter / defaults |

No SaaS multi-tenancy. One installation ≈ one institution.

## Approved working palette (Phase 1.6)

| Token | Value | Role |
|-------|-------|------|
| `--ad-navy` | `#102C49` | Header, headings, primary surfaces |
| `--ad-marine` | `#245681` | Links, secondary actions |
| `--ad-gold` | `#C5A367` | Sparse accents / primary CTA (check contrast on navy) |
| `--ad-light` | `#F1F5F9` | Page background |
| `--ad-white` | `#FFFFFF` | Cards / panels |
| `--ad-text` | `#142433` | Body text (~16px) |
| `--ad-text-muted` | `#3D4F63` | Secondary text (13–14px), AA on light) |
| `--ad-content` | `78.75rem` (~1260px) | Main column max width |

Semantic status colours, spacing scale, focus rings, and breakpoints live in `themes/academy-dan-child/assets/css/design-tokens.css`.

Gold is for accents / primary CTAs — not large body text on light backgrounds. Hero titles on navy must be **white** (override Kadence heading colour inheritance).

## Typography

Local OFL fonts (no required CDN):

- **UI / body:** Manrope (Cyrillic + Latin woff2 in theme), body ~16px
- **Display / titles:** Literata (Cyrillic + Latin woff2 in theme)

`prefers-reduced-motion` disables non-essential motion.

## Schedule demo fixtures

`inc/demo-schedule.php` holds configurable demo weeks (5-day and 6-day examples with correct calendar weekdays). Academy month rules are **not** hard-coded as a domain engine — only fixtures for UI review. Stress-test long strings live behind `?ad_stress=1`, not in the default public UI.

## Components covered

Buttons, chips, alerts, quick-access links, news items, breadcrumbs, form controls, focus states, empty/loading patterns, schedule demo toolbar/day cards/week table, header/footer, 404.

## Configurable branding (no PHP required for routine ops)

| Setting | Where |
|---------|--------|
| Site title / tagline | Settings → General |
| Logo | Customizer → Site Identity (else temporary SVG mark) |
| Primary / footer menus | Appearance → Menus (`academy_primary`, `academy_footer`) |
| Contacts on Contacts page | Edit page in Gutenberg |
| Official site URL / defaults | `academy_dan_branding()` in child theme (devs) or future settings filter |

## Staging / demo disclosure

Until branding is approved:

- Footer shows a demo notice.
- Schedule UI is labelled **демо** and uses fictional data.
- Temporary maritime SVG mark only — not an official coat of arms.

## Accessibility & performance targets

- Semantic landmarks, single H1 per view, visible `:focus-visible`
- WCAG 2.2 AA as target for text contrast on navy/light surfaces
- Server-rendered templates; minimal JS (`portal.js`)
- Keep Basic Auth + `blog_public=0` / noindex in demo mode

## Implementation map

```
themes/academy-dan-child/
  assets/css/     tokens, components, layout, schedule-demo
  assets/js/      portal.js (nav + demo week controls)
  assets/fonts/   Manrope + Literata subsets
  assets/img/     mark.svg (temporary)
  template-parts/ home + schedule demo
  page-templates/ schedule-demo, portal-content
  front-page.php, header-portal.php, footer-portal.php, 404.php
```

Seed local/demo pages: `scripts/wp-portal-seed.sh`.
