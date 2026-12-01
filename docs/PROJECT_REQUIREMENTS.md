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

## Phase 1.0 scope

In scope:

- Reproducible WordPress + MariaDB Docker Compose environment.
- Security baseline, documentation, Apache/HTTPS templates, backup/restore scripts.
- Local validation only (no remote server deployment in this phase).

Out of scope:

- Schedule business logic and timetable plugins.
- Remote deployment, DNS changes, Certbot execution on the server.
- Creating admin accounts with preset passwords.
- Modifying Ulcine Timetable or purchasing licenses.
- Changing other projects on the shared host.

## Non-functional constraints

- Shared server (~3.8 GiB RAM); container RAM budget about 1 GiB total.
- WordPress published only on `127.0.0.1:3030`.
- MariaDB not published on the host.
- Public GitHub repository — no secrets, dumps, uploads, or personal data in Git.
- System Apache2 reverse proxy + Let’s Encrypt already used by other sites; do not alter their configs.
