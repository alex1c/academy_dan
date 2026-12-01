# Roadmap

## Phase 1.0 — Infrastructure Foundation (current)

- Docker Compose WordPress + MariaDB with pins, healthchecks, limits, volumes.
- `.env.example`, `.gitignore`, Apache/HTTPS templates, backup/restore scripts.
- Documentation set and local validation.
- **No remote deployment** in this phase.
- Exit criterion: independent Codex audit → then controlled server deploy in 1.1.

## Phase 1.1 — Controlled server deployment

- Place project under `/opt/academy_dan`.
- Create `.env` with unique secrets on the server only.
- Start Compose stack; configure Apache vhost; issue Let’s Encrypt cert on this host.
- Restrict unfinished portal; verify HTTP→HTTPS; verify cert renew dry-run.
- First off-repo backup to `/var/backups/academy_dan`.

## Phase 1.2 — WordPress hardening & baseline content

- Complete WP install via browser/WP-CLI (admin password chosen at install time).
- Install Russian language pack; confirm Europe/Moscow.
- Confirm `DISALLOW_FILE_EDIT`, noindex on staging, debug off.
- Baseline roles for editors (no schedule plugin yet).

## Phase 2.0 — Schedule domain (later)

- Evaluate/integrate timetable solution (e.g. Ulcine Timetable) under separate decision.
- Model rooms (~70), teachers (~50), groups (~27), one building.
- Public read / authenticated edit.
- Operational weekly schedule + change workflow.

## Phase 3.0 — Productization

- Generalize for other colleges/technical schools.
- Multi-tenant or multi-campus considerations.
- Automated backup scheduling and restore drills.

## Explicit non-goals until decided

- Group merge / subgroup split features for the initial academy.
- Buying licenses or modifying third-party timetable plugin code without a dedicated phase.
