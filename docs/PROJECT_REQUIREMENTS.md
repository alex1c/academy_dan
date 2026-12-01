# Project requirements — Academy Dan

## Product context

Portal for class schedules at the Maritime Technical Academy named after Admiral D. N. Senyavin (*Морская техническая академия имени адмирала Д. Н. Сенявина*).

Long-term goal: a reusable schedule system for colleges and technical schools.

## Scale (initial academy)

| Entity | Approximate count |
|--------|-------------------|
| Classrooms | ~70 |
| Teachers | ~50 |
| Study groups | ~27 |
| Buildings | 1 |

## Functional expectations (overall product)

- Operational weekly schedule.
- Schedule changes typically 2–3 days per week.
- Public read access without registration.
- Editing by authorized staff only.
- No merging of groups and no subgroup splits in the initial academy model.
- News and announcements via WordPress.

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

## Open questions (not yet confirmed)

Do **not** invent defaults in code until the academy confirms:

- Number of periods (пар) per day.
- Exact bell / lesson time grid.
- Whether automatic timetable generation is required.
- Teacher availability constraints (unavailable slots, part-time limits, etc.).
- Exact summer-month working-day pattern and academic-year boundaries.

## Administration expectations

- Portal may be operated by a **non-expert** user.
- Separate **administrator** and **dispatcher** powers (least privilege).
- Two-factor authentication for privileged accounts.
- Action audit journal (who changed what).
- Russian quick-start / admin / recovery guides for non-technical staff.
- Future schedule module **must** support change history, undo of individual operations, and restore of a week version.

## Phase 1.0 scope

In scope:

- Reproducible WordPress + MariaDB Docker Compose environment.
- WP-CLI baseline: Kadence (free), UpdraftPlus, Wordfence, User Role Editor, Simple History.
- Independent server backup pipeline (4h DB / daily files / weekly full / pre-upgrade) with systemd timers, rotation, integrity, locks, offsite hooks.
- Rollback procedures (Git, images, consistent pair, failed WP/plugin update) with confirmation gates.
- Security baseline, Apache/HTTPS templates, Russian operator docs.
- Documentation of schedule-domain requirements (calendar, rooms) **without** implementing business logic.
- Local validation and isolated restore drill (no production deploy).

Out of scope:

- Schedule business logic, conflict engines, calendar UI, and Ulcine (separate later phase).
- WP Mail SMTP, WP Super Cache, Yoast SEO (later phases).
- Paid extensions / Elementor / unnecessary plugins.
- Remote deployment, DNS changes, Certbot execution on the server.
- Creating admin accounts with preset passwords in Git.
- Changing other projects on the shared host.

## Non-functional constraints

- Shared server (~3.8 GiB RAM); container RAM budget about 1 GiB total (+ short-lived WP-CLI).
- WordPress published only on `127.0.0.1:3030`.
- MariaDB not published on the host.
- Backups in `/var/backups/academy_dan/` only; not web-accessible; no secrets in public Git.
- System Apache2 reverse proxy + Let’s Encrypt already used by other sites; do not alter their configs.
