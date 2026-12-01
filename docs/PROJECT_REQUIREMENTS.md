# Project requirements — Academy Dan

## Product context

Portal for class schedules at the Maritime Technical Academy named after Admiral D. N. Senyavin (*Морская техническая академия имени адмирала Д. Н. Сенявина*).

Official public information source: [https://spbmta.com/](https://spbmta.com/).

**Strategic intent:** treat the system as a potentially **replicable product** for colleges, technical schools, and training centres — not only a one-off site for a single academy.

### Separation of product vs organization skin

| Layer | Contents |
|-------|----------|
| Universal schedule logic | Calendar rules, rooms, teachers, groups, conflicts, copy/rollback — **configurable**, organization-agnostic |
| Organization branding | Name, logo, colours, contacts, social links, thematic imagery — WordPress / Kadence / child theme |
| Initial academy profile | Defaults and content for СПб МТА after branding approval |

Do not hard-wire schedule behaviour to Kadence markup or to one academy’s visual identity.

## Scale (initial academy deployment)

| Entity | Approximate count | Notes |
|--------|-------------------|-------|
| Classrooms | ~70 | |
| Teachers | ~50 | |
| Study groups | ~27 | |
| Buildings (schedule scope) | 1 initially | Official academy has multiple площадки; product must allow **multiple buildings** later |

## Functional expectations (overall product)

- Operational weekly schedule.
- Schedule changes typically 2–3 days per week.
- Public read access without registration.
- Editing by authorized staff only.
- No merging of groups and no subgroup splits in the **initial** academy model (architecture may allow later expansion).
- News and announcements via WordPress.

## Product extensibility (future architecture)

Configure cheap/simple features. Keep complex features as **architectural hooks** until necessity is confirmed. Unused capabilities must **not** clutter the admin UI (progressive disclosure / feature flags).

### Should be configurable (prefer data/settings)

- Arbitrary number of academic working days per week / period.
- Configurable lesson grid and bell times.
- Optional odd/even week patterns.
- Teacher availability constraints (when confirmed).
- Allowed and preferred classrooms per discipline.
- Multiple buildings / campuses.
- Organization branding fields (see `docs/DESIGN_SYSTEM.md`).

### Architectural placeholders only (do not build until needed)

- Subgroups and joint / combined classes.
- Optional automatic timetable generation module (pluggable).
- Deep multi-campus operational workflows beyond a building dimension.

### Explicitly out of scope for architecture inflation

- SaaS multi-tenancy platforms.
- Microservices split for its own sake.
- Other over-engineering not required for a single-VM WordPress product that can be copied per institution.

## Academic calendar and working days (academy input 01.12.2026)

These rules apply to the **future schedule domain**. They must **not** be hard-coded as fixed weekday lists in application code. Phase 1.0 only documents them.

| Period | Working-day pattern | Status |
|--------|---------------------|--------|
| September | Five-day academic week | Confirmed by academy |
| May | Five-day academic week | Confirmed by academy |
| Other months of the academic period | Six-day academic week | Confirmed by academy |
| Summer months | Pattern TBD | **Requires clarification** from the academy |

### Calendar architecture requirements (future implementation)

- **Configurable academic calendar** — working days are data/configuration, not compile-time or hard-coded constants.
- **Exceptions** must be supported, including at least:
  - public holidays;
  - vacations / каникулы;
  - practical training periods (практика);
  - transferred / substituted academic days (переносы учебных дней).
- Calendar configuration must be editable by authorized staff without code changes.
- When copying a weekly schedule and when validating conflicts, the engine must respect the active calendar (working days + exceptions) for the target dates.

## Disciplines and classrooms (academy input 01.12.2026)

- Some disciplines are **bound to specific classrooms**.
- The data model must allow a discipline to be linked to **one or more** allowed and/or preferred rooms.
- **General-purpose classrooms** must remain available for disciplines without a hard room binding.
- Room constraints must be enforced (or clearly warned) during:
  - schedule conflict checks;
  - copying / rolling a schedule to another week or period.

## Branding & presentation

- Visual concept: modern, strict educational portal with **maritime** styling.
- Stack: free Kadence + Gutenberg + standard WordPress settings; optional **child theme** (never edit upstream Kadence).
- Configurable: organization name, logo, favicon, palette, contacts, official site URL, social links, thematic images.
- Official symbols/logos only after academy approval; until then the test site is a **demo**, not an official resource.
- Do not mass-copy official-site media into the public GitHub repository.
- Details: `docs/DESIGN_SYSTEM.md`.

## Open questions (not yet confirmed)

Do **not** invent defaults in code until the academy confirms:

- Number of periods (пар) per day.
- Exact bell / lesson time grid.
- Whether automatic timetable generation is required.
- Teacher availability constraints (unavailable slots, part-time limits, etc.).
- Exact summer-month working-day pattern and academic-year boundaries.
- Approved official logo / colour brand book for production use.

## Administration expectations

- Portal may be operated by a **non-expert** user.
- Separate **administrator** and **dispatcher** powers (least privilege).
- Two-factor authentication for privileged accounts.
- Action audit journal (who changed what).
- Russian quick-start / admin / recovery guides for non-technical staff.
- Future schedule module **must** support change history, undo of individual operations, and restore of a week version.
- Admin UI must stay simple: hide unused product capabilities until enabled.

## Phase 1.0 scope

In scope:

- Reproducible WordPress + MariaDB Docker Compose environment.
- WP-CLI baseline: Kadence (free), UpdraftPlus, Wordfence, User Role Editor, Simple History.
- Independent server backup / restore / rollback tooling and docs.
- Security baseline, Apache/HTTPS templates, Russian operator docs.
- Documentation of schedule extensibility, branding, and design system **without** implementing schedule logic or a full visual redesign.
- Child-theme / branding readiness placeholders only.
- Local validation and isolated restore drill (no production deploy).

Out of scope:

- Schedule business logic, conflict engines, calendar UI, Ulcine.
- Full branded portal design and official emblem packs.
- SaaS multi-tenancy / microservices.
- Remote deployment and `git push` before audit.

## Non-functional constraints

- Shared server (~3.8 GiB RAM); container RAM budget about 1 GiB total (+ short-lived WP-CLI).
- WordPress published only on `127.0.0.1:3030`.
- MariaDB not published on the host.
- Backups in `/var/backups/academy_dan/` only; not web-accessible; no secrets or unlicensed media in public Git.
- System Apache2 reverse proxy + Let’s Encrypt already used by other sites; do not alter their configs.
