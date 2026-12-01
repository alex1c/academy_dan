# Roadmap

## Phase 1.0 — Infrastructure Foundation

- Docker Compose WordPress + MariaDB; WP-CLI baseline; DR/rollback; RU ops docs.
- Documented branding/design system and **MVP vs deferred** product decision.
- Codex audit at `93e91f0` → **REJECT** (P1/P2/P3 findings).

## Phase 1.1.1 — Corrective implementation

- Safe dotenv loader; Git `100755` scripts; strict backup verify; quiesced paired sets.
- Exact set restore; isolated drills; Apache protect-before-proxy + ACME webroot.
- Atomic publish/retention; flock fix; offsite fail-closed; credential hygiene; pinned baseline + child theme; resource caps; rollback/docs/regression.
- Second Codex audit at `1c331dd` → **REJECT** (runtime gaps).

## Phase 1.1.3 — Runtime-first corrective

- SIGPIPE-safe SQL verify; dispatcher `--clone=editor`; stylesheet slug checks; Linux uid-33 credential volume; Apache ACME vs installer auth.
- Python `tarfile` archive validate/extract; strict manifest schema; Compose project ownership; shared ops lock; restore health gates; env `$` rejection.
- Mandatory disposable seeded E2E (`tests/e2e/run-disposable-e2e.sh`) + Stage D failure injection.

## Phase 1.1.5 — Targeted final corrections

- Restore `--continue-recovery` after failed import; public `wp.sh` always ops-locked; disposable E2E never touches primary `.env`.
- Small P2/P3: dotenv reject list, offsite D6, failure log rc, mkdir lock EXIT cleanup.
- Codex at `e8fd2dd` → **APPROVE WITH CONDITIONS** (all remaining P1 CLOSED). See `docs/PHASE_1_1_ACCEPTANCE.md`.

## Phase 1.2.1 — GitHub publication

- Record Phase 1.1 acceptance + non-blocking P2 debt; push accepted `main` to GitHub.
- Exit: remote `main` matches accepted tree → **READY FOR SERVER DEPLOYMENT**.

## Phase 1.5 — Controlled server deployment (owner, 2026-12-01)

- Timeweb host: Compose, Apache, Certbot, Basic Auth, systemd backups, UpdraftPlus, Wordfence Learning Mode.
- Owner evidence + isolated restore PASS — see `docs/PHASE_1_5_ACCEPTANCE.md`.
- Repo closeout: drill volume cleanup fix, Apache templates = ACME/redirect on `:80` + gated proxy on `:443`.
- **Status:** COMPLETE FOR DEVELOPMENT / PRODUCTION CONDITIONS REMAIN (offsite, 2FA, SMTP, IP behind proxy, post–Learning Mode WAF, etc.).

## Phase 1.6 — Portal design shell

- Design system + `academy-dan-child` visual layer; home, news, announcements, contacts, schedule **demo UI** only.
- No schedule engine / permanent schedule DB schema.
- Kadence Free + Gutenberg; no Elementor / paid Pro.

## Phase 1.6.1 — Portal visual refinement

- Hero contrast fix, finder UI, equal schedule columns, 5/6-day fixtures with correct dates, mobile day switcher.
- Public copy cleaned of technical roadmap wording; Hello world sample removed by seed.

## Phase 1.6.2 — Final visual fixes

- Mobile hero compaction, short header title, contextual finder labels.
- Confirmed live `/raspisanie/` serves the interactive demo (not the pre-1.6.1 static shell).

### Deferred UX (do not implement yet)

- Remember last selected group / teacher / room / schedule view for returning visitors (local preference or account setting).

## Phase 1 closeout

- `feature/phase-1-6-portal-design` merged to `main` and pushed; see `docs/PHASE_1_CLOSEOUT.md`.
- Status: COMPLETE FOR DEVELOPMENT; production gates remain.

## Phase 2 — Schedule engine (architecture)

- Branch `feature/schedule-engine`; decision doc `docs/SCHEDULE_ARCHITECTURE.md`.
- Custom plugin `academy-dan-schedule` (ready-made plugins rejected for MVP fit).
- Implementation starts only after Codex architecture review.

## Phase 1.3 — Deferred WordPress tooling (optional)

- WP Mail SMTP, WP Super Cache, Yoast SEO — only if needed.

## Phase 1.4 — Branding pack (after academy approval)

- Approved logo/palette/contacts; child-theme polish; remove demo disclaimer when authorized.

## Phase 2.0 — Plugin evaluation & schedule MVP foundation

- Assess Ulcine / alternatives against the **MVP checklist** in `docs/PROJECT_REQUIREMENTS.md`.
- Gap analysis: what MVP items a plugin covers vs what must be custom.
- Domain model for buildings, calendar, periods/bells, odd/even weeks, rooms, groups, teachers.
- Organization feature flags; single-building simplified UI.
- Public read / dispatcher edit; conflict checks; history + restore (non-optional).
- Do **not** start deferred features here.

## Phase 2.1 — Schedule MVP completion

Deliver remaining MVP capabilities as needed after 2.0:

- Preferred/allowed rooms; free-room search; absences/practice periods.
- Copy day/week; Excel import/export; schedule archive.
- Teacher availability; room types/optional capacity; optional group headcount.
- Configurable organization branding wired to real settings.

## Phase 2.x / 3.x — Deferred product features (on confirmed need)

- Subgroups; joint classes; multiple teachers per lesson.
- Automatic timetable generation.
- Teaching-load accounting; curriculum fulfillment control.
- External integrations; Telegram/push; mobile apps.
- Keep seams thin — extend without rewriting the MVP core.

## Phase 3.0 — Product replication

- Repeatable “copy stack + configure org + import calendar” for other colleges.
- Prefer one deployment per institution (not SaaS multi-tenancy).
- Backup monitoring / restore drills on a cadence.

## Explicit non-goals until decided

- Implementing schedule MVP during Phase 1.0.
- Editing upstream Kadence; binding domain logic to a theme.
- SaaS multi-tenancy / microservices for their own sake.
- Shipping deferred features “because we might need them.”
- Mass-copying official-site media; presenting demo as the official academy site.
- Premature complex abstractions beyond clear MVP entities and org settings.
