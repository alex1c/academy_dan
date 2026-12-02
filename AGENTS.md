# AGENTS.md — guidance for automated coding agents

## Project

Academy Dan — WordPress foundation for an academy schedule portal. Repository is **public**.

## Hard rules

1. **Do not** SSH to `188.225.26.192` / `node.forest-music.ru` unless the human explicitly opens a deployment phase.
2. **Do not** change DNS, Certbot live state, or other projects on the shared host.
3. **Do not** `git push` unless the human opens a publication/deploy phase (Phase 1.1 accepted at `e8fd2dd`; see `docs/PHASE_1_1_ACCEPTANCE.md`). Never force-push `main`.
4. **Do not** commit `.env`, dumps, uploads, private keys, rclone configs, or personal datasets.
5. **Do not** use `docker compose down -v` in documented routine procedures (except isolated restore-test cleanup of `academy_dan_restore_test_*`).
6. **Do not** add `privileged: true` or mount `/var/run/docker.sock`.
7. **Do not** publish MariaDB ports on the host.
8. **Do not** install Ulcine, Elementor, paid Pro add-ons, WP Mail SMTP, WP Super Cache, or Yoast in Phase 1.0.
9. **Do not** create admin users with preset passwords in Compose/entrypoints/Git.
10. Keep image tags **pinned** (no `:latest`).
11. Destructive restore/rollback scripts must keep the `ACADEMY_CONFIRM=YES` gate.

## Preferred workflow

- Read `docs/PROJECT_REQUIREMENTS.md`, `docs/ARCHITECTURE.md`, `docs/WORDPRESS_BASELINE.md`, `docs/ROADMAP.md`, and (after 1.5) `docs/PHASE_1_5_ACCEPTANCE.md`. After Phase 2 closeout also `docs/PHASE_2_CLOSEOUT.md`, `docs/DECISION_LOG.md`, and `docs/DEPLOY_PHASE_2.md` (server volume copy — not git-pull-only).
- Portal visuals: `docs/DESIGN_SYSTEM.md` + `themes/academy-dan-child/` (do not put schedule business logic in the theme).
- Prefer scripts/docs/templates over new runtime dependencies.
- After Compose edits, run `scripts/check-compose.sh` and `scripts/check-secrets.sh`.
- Comment non-obvious code in **English**.

## Environment map

| Context | Compose files | URLs |
|---------|---------------|------|
| Local Windows | `compose.yaml` + `compose.local.yaml` | `http://localhost:3030` |
| Restore drill | `+ compose.restore-test.yaml` (`-p academy_dan_restore_test`) | `http://localhost:3031` |
| Server (planned) | `compose.yaml` | `https://node.forest-music.ru` → `127.0.0.1:3030` |

## Where things live

- Runtime config / baseline manifest: `config/wordpress/`
- Apache templates: `deploy/apache/`
- systemd backup timers: `deploy/systemd/`
- Ops scripts: `scripts/`
- Russian operator docs: `docs/*_RU.md`