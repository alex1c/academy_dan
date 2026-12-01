# Project requirements — Academy Dan

## Product context

Portal for class schedules at the Maritime Technical Academy named after Admiral D. N. Senyavin (*Морская техническая академия имени адмирала Д. Н. Сенявина*).

Official public information source: [https://spbmta.com/](https://spbmta.com/).

**Strategic intent:** a potentially **replicable product** for colleges, technical schools, and training centres — not only a one-off site for a single academy.

### Separation of product vs organization skin

| Layer | Contents |
|-------|----------|
| Universal schedule logic | Calendar, rooms, teachers, groups, conflicts, copy, archive, history — **configurable**, organization-agnostic |
| Organization branding | Name, logo, colours, contacts, social links, thematic imagery — WordPress / Kadence / child theme |
| Initial academy profile | Defaults and content for СПб МТА after branding approval |

Do not hard-wire schedule behaviour to Kadence markup or to one academy’s visual identity.

## Scale (initial academy deployment)

| Entity | Approximate count | Notes |
|--------|-------------------|-------|
| Classrooms | ~70 | Types + optional capacity in MVP |
| Teachers | ~50 | Availability constraints in MVP |
| Study groups | ~27 | Optional headcount in MVP |
| Buildings | 1 initially (UI simplified) | **Multi-building supported in MVP**; single-building orgs get a simplified UI |

## Functional expectations (overall product)

- Operational weekly schedule with frequent small changes (about 2–3 days per week).
- Public read access without registration.
- Editing by authorized staff only.
- News and announcements via WordPress.
- Owner decision (MVP scope): implement **simple universal** features in the first product version; defer **complex** features — see below.

## MVP scope (first product version)

Documented for implementation in **schedule phases after** infrastructure and evaluation of existing plugins. **Not implemented in Phase 1.0.**

Optional organization settings may turn features off. **Disabled features must not clutter the UI.**  
**Security, data integrity, backup/restore, and change-history recovery mechanisms are not optional** and cannot be disabled.

| Area | MVP capability |
|------|----------------|
| Buildings | Multiple buildings; simplified UI when the organization has only one |
| Week length | Configurable academic week duration / working-day pattern |
| Periods & bells | Configurable number of lessons and bell time grid |
| Week parity | Odd / even weeks |
| Calendar | Academic calendar with exceptions (holidays, vacations, transfers, etc.) |
| Rooms | Room types; optional capacity |
| Groups | Optional group size (headcount) |
| Disciplines ↔ rooms | Allowed and preferred rooms |
| Teachers | Availability constraints |
| Absences / practice | Group absence periods and educational practice periods |
| Rooms UX | Search for free rooms |
| Editing aids | Copy day schedule; copy week schedule |
| Integrity | Conflict checks |
| Exchange | Excel import and export |
| Retention | Schedule archive |
| Audit | Change history and restore of previous versions |
| Branding | Configurable organization appearance (see `docs/DESIGN_SYSTEM.md`) |

### Academy calendar defaults (profile data, not hard-coded)

For the Senyavin academy tenant, confirmed patterns (01.12.2026) should be expressible via the MVP calendar settings:

| Period | Pattern | Status |
|--------|---------|--------|
| September | Five-day week | Confirmed |
| May | Five-day week | Confirmed |
| Other academic months | Six-day week | Confirmed |
| Summer | TBD | Needs academy clarification; still configurable |

## Deferred features (later stages)

Do **not** implement in MVP. Leave room for extension **without** premature heavy abstractions or a core rewrite.

- Subgroups.
- Joint classes (several groups in one lesson).
- Multiple teachers on one lesson.
- Automatic timetable generation.
- Teaching-load accounting.
- Curriculum / syllabus fulfillment control.
- Integrations with external systems.
- Telegram and push notifications.
- Mobile applications.
- SaaS multi-tenancy.

### Architecture inflation — explicitly rejected for now

- Microservices split for its own sake.
- Premature complex domain frameworks beyond clear MVP entities and organization feature flags.

## Branding & presentation

- Visual concept: modern, strict educational portal with **maritime** styling.
- Stack: free Kadence + Gutenberg + standard WordPress settings; optional **child theme** (never edit upstream Kadence).
- Official symbols only after academy approval; until then the test site is a **demo**.
- Details: `docs/DESIGN_SYSTEM.md`.

## Open questions (configuration values, not MVP existence)

MVP **includes** the mechanisms; exact academy numbers may still need confirmation:

- Default period count and bell times for СПб МТА.
- Summer-month pattern for the academy profile.
- Approved official logo / colour brand book for production.

Automatic scheduling is **deferred** (not an open MVP question).

## Administration expectations

- Usable by a **non-expert** administrator / dispatcher.
- Administrator vs dispatcher separation; 2FA; action journal.
- Russian operator guides.
- Organization feature toggles hide unused MVP options from the UI.
- Platform security, integrity, and recovery controls remain always on.

## Phase 1.0 scope

In scope: infrastructure, WP baseline, DR/rollback, docs (including this MVP decision), branding readiness placeholders.  
Out of scope: implementing MVP schedule features, Ulcine/plugin integration work, remote deploy, `git push` before audit.

Implementation of the MVP table starts only after Phase 1.x infrastructure completion and assessment of ready-made plugins.

## Non-functional constraints

- Shared server (~3.8 GiB RAM); ~1 GiB steady container budget.
- WordPress on `127.0.0.1:3030` only; MariaDB not published.
- Backups in `/var/backups/academy_dan/`; no secrets or unlicensed media in public Git.
- Do not modify other projects on the shared host.
