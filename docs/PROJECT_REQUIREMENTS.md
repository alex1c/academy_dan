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
- Local validation and isolated restore drill (no production deploy).

Out of scope:

- Schedule business logic and Ulcine (separate test phase).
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
