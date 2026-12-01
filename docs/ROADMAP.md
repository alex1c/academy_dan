# Roadmap

## Phase 1.0 — Infrastructure Foundation (current)

- Docker Compose WordPress + MariaDB with pins, healthchecks, limits, volumes.
- WP-CLI baseline (Kadence, UpdraftPlus, Wordfence, User Role Editor, Simple History).
- Independent backup/DR pipeline + systemd timers + isolated restore drill.
- Rollback playbooks with confirmation gates.
- Russian operator guides; security/admin model (roles, 2FA, audit log).
- Documented product extensibility (configurable calendar/rooms/buildings; optional modules).
- Documented branding / design system; child-theme readiness **without** official assets in Git.
- **No** schedule business logic, full visual redesign, remote deploy, or `git push` in this phase.
- Exit criterion: independent Codex audit → then controlled server deploy in 1.1.

## Phase 1.1 — Controlled server deployment

- Place project under `/opt/academy_dan`.
- Create `.env` with unique secrets on the server only.
- Start Compose stack; configure Apache vhost; issue Let’s Encrypt cert on this host.
- Restrict unfinished portal; verify HTTP→HTTPS; verify cert renew dry-run.
- Enable systemd backup timers; first off-repo backup to `/var/backups/academy_dan`.
- Mark site clearly as **demo/test** until branding approval.

## Phase 1.2 — WordPress hardening & baseline activation

- Complete WP install via WP-CLI/browser (admin password at install time).
- Run `wp-baseline-install.sh` / `wp-baseline-verify.sh`.
- Enable Wordfence 2FA; confirm Simple History; confirm dispatcher role.
- Russian language pack; Europe/Moscow; noindex on staging.
- Apply provisional Customizer palette / site title for demo (no official emblem without approval).

## Phase 1.3 — Deferred WordPress tooling (optional)

- WP Mail SMTP, WP Super Cache, Yoast SEO — evaluate and install only if needed.

## Phase 1.4 — Branding pack (after academy approval)

- Receive approved logo/favicon/palette/contacts.
- Activate child-theme polish if needed; keep Kadence parent unmodified.
- Replace demo disclaimer with production identity only when authorized.

## Phase 2.0 — Schedule domain (later)

- Dedicated Ulcine (or alternative) test phase before production use.
- Model rooms (~70), teachers (~50), groups (~27); start with one building, schema ready for many.
- Public read / authenticated edit for dispatchers.
- Configurable academic calendar (5-day Sep/May, 6-day other academic months; summer TBD) + exceptions.
- Configurable period/bell grid; optional odd/even weeks when required.
- Discipline ↔ allowed/preferred rooms; general-purpose rooms; enforce on copy and conflicts.
- Teacher availability constraints when confirmed.
- **Mandatory:** change history, undo of individual operations, restore of a week version.
- Keep admin UI simple: enable advanced options only when used.
- Still pending: periods count, bell times, auto-scheduling necessity.

## Phase 2.x — Optional schedule extensions (on demand)

- Subgroups / joint classes (architectural hooks first).
- Pluggable automatic timetable generation module.
- Multi-building operational workflows.

## Phase 3.0 — Product replication

- Package “copy the stack + configure branding + import calendar” for other colleges/technical schools.
- Prefer **one WordPress deployment per institution** over a SaaS multi-tenant control plane.
- Automated restore drills; backup monitoring alerts.

## Explicit non-goals until decided

- Editing upstream Kadence (use a child theme).
- Binding schedule logic to a theme.
- SaaS multi-tenancy / microservices for their own sake.
- Mass-copying official-site media into public Git.
- Presenting the test portal as the official academy website before approval.
- Buying licenses or modifying third-party timetable plugin code without a dedicated phase.
- Elementor / unnecessary page builders.
