# Design system & branding — Academy Dan

Phase 1.0 documents visual direction and **configurable branding**. No full portal design and no official emblems are shipped in Git until the academy approves use.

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
| MAX | listed on official site (gos channel) |
| Official site | https://spbmta.com/ |
| Campuses (official) | Several площадки (e.g. пр. Народного Ополчения, Дальневосточный пр., Кронштадт) |

Do **not** mass-copy photos, texts, or brand assets from the official site into this repository. Do **not** commit third-party images without proven usage rights.

## Product visual concept

**Modern, strict educational portal with maritime styling.**

- Calm, institutional tone — not playful consumer marketing.
- Maritime cues via colour, typography, and approved imagery — not cartoon nautical clichés.
- Clear hierarchy: organization name first on branded surfaces, then one headline and one short supporting line.
- Prefer native WordPress blocks (Gutenberg) and Kadence Customizer/global styles over page builders.

## Separation of concerns

| Layer | Responsibility |
|-------|----------------|
| Schedule / domain logic | Organization-agnostic; configurable data (calendar, rooms, teachers) |
| Presentation / branding | Per-tenant (organization) WordPress settings + optional child theme |
| Third-party theme (Kadence) | Unmodified upstream; customization via Customizer, global styles, **child theme** only |

Business logic of the timetable **must not** depend on Kadence templates, CSS class names, or theme options.

## Configurable branding fields (future + WP-native)

These must be editable without code changes (Site Identity, Customizer, theme.json / Kadence global palette, options, or a small settings screen later):

| Setting | Purpose |
|---------|---------|
| Organization display name | Header, titles, emails |
| Logo | Header / login branding |
| Favicon / site icon | Browser tab |
| Colour palette | Primary / secondary / accent / neutrals |
| Contact block | Phone, email, addresses |
| Official website URL | Footer / “Официальный сайт” |
| Social links | VK, MAX, others as needed |
| Thematic images | Hero / section media **with rights** |

### Staging / demo disclosure (mandatory until branding approved)

Until the academy explicitly approves use of official symbols and presentation:

- Label the test portal as a **demonstration / test** site.
- Do **not** present it as the official academy resource.
- Prefer a temporary project title (e.g. “Academy Dan — демо”) rather than full official branding.
- Do not upload official coats of arms / logos without written approval.

## Implementation vehicle (Phase 1.0 readiness)

1. Free **Kadence** parent theme (already in WP-CLI baseline) — leave upstream files untouched.
2. Optional **child theme** scaffold under `themes/academy-dan-child/` for safe CSS/overrides later (no official assets in Git yet).
3. WordPress core: Site Title, Tagline, Site Icon, Custom Logo.
4. Kadence: global colours/fonts/header-footer builder — configuration in the running site, not hard-coded in schedule plugins.
5. Gutenberg patterns/templates for news/announcements — later content phase.

## Suggested palette direction (placeholder — not official brand)

Until brand guidelines are approved, use a **working** maritime-education palette in design notes only (apply in Customizer on demo sites as needed):

| Token | Suggested working value | Role |
|-------|-------------------------|------|
| `--brand-navy` | `#0B1F33` | Primary text / header |
| `--brand-sea` | `#1F4E79` | Links / accents |
| `--brand-foam` | `#E8EEF4` | Soft backgrounds |
| `--brand-gold` | `#C2A15A` | Sparse accent (awards/CTA), use sparingly |
| `--brand-ink` | `#14212B` | Body text |

These are **product placeholders**, not a claim of official academy corporate identity.

## Typography direction

- Prefer Kadence / system stack choices that read as serious education (clear sans for UI; optional restrained serif for display **if** approved).
- Avoid default “AI-generic” purple gradients and novelty fonts.
- Russian language must render cleanly (Cyrillic-capable fonts).

## Accessibility

- Honour contrast for body text and controls.
- Keep a path to “версия для слабовидящих” behaviour consistent with institutional expectations (plugin or theme support — evaluate later; not Phase 1.0 scope).
- Prefer semantic headings and keyboard-reachable menus.

## Git / licensing rules for media

- No unlicensed stock or scraped official photos in the public repo.
- Prefer original placeholders, CC0, or academy-provided packs with written permission.
- Large binaries: prefer WP Media Library on the server, not Git history.
