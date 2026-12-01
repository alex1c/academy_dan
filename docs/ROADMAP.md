# Roadmap

## Phase 1.0 — Infrastructure Foundation (current)

- Docker Compose WordPress + MariaDB with pins, healthchecks, limits, volumes.
- WP-CLI baseline (Kadence, UpdraftPlus, Wordfence, User Role Editor, Simple History).
- Independent backup/DR pipeline + systemd timers + isolated restore drill.
- Rollback playbooks with confirmation gates.
- Russian operator guides; security/admin model (roles, 2FA, audit log).
- **No remote deployment** in this phase.
- Exit criterion: independent Codex audit → then controlled server deploy in 1.1.

## Phase 1.1 — Controlled server deployment

- Place project under `/opt/academy_dan`.
- Create `.env` with unique secrets on the server only.
- Start Compose stack; configure Apache vhost; issue Let’s Encrypt cert on this host.
- Restrict unfinished portal; verify HTTP→HTTPS; verify cert renew dry-run.
- Enable systemd backup timers; first off-repo backup to `/var/backups/academy_dan`.
- Optional offsite sync configuration (credentials only on server).

## Phase 1.2 — WordPress hardening & baseline activation

- Complete WP install via WP-CLI/browser (admin password at install time).
- Run `wp-baseline-install.sh` / `wp-baseline-verify.sh`.
- Enable Wordfence 2FA; confirm Simple History; confirm dispatcher role.
- Russian language pack; Europe/Moscow; noindex on staging.

## Phase 1.3 — Deferred WordPress tooling (optional)

- WP Mail SMTP, WP Super Cache, Yoast SEO — evaluate and install only if needed.

## Phase 2.0 — Schedule domain (later)

- Dedicated Ulcine (or alternative) test phase before production use.
- Model rooms (~70), teachers (~50), groups (~27), one building.
- Public read / authenticated edit for dispatchers.
- Configurable academic calendar (5-day Sep/May, 6-day other academic months; summer TBD) with holidays, vacations, practice, day transfers — see `docs/PROJECT_REQUIREMENTS.md`.
- Discipline ↔ allowed/preferred rooms, plus general-purpose rooms; enforce on copy and conflict checks.
- **Mandatory:** change history, undo of individual operations, restore of a week version.
- Still pending academy confirmation: periods count, bell times, auto-scheduling, teacher availability.

## Phase 3.0 — Productization

- Generalize for other colleges/technical schools.
- Multi-tenant or multi-campus considerations.
- Automated restore drills on a cadence; backup monitoring alerts.

## Explicit non-goals until decided

- Group merge / subgroup split features for the initial academy.
- Buying licenses or modifying third-party timetable plugin code without a dedicated phase.
- Elementor / unnecessary page builders.
