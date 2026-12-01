# AGENTS.md — guidance for automated coding agents

## Project

Academy Dan — WordPress foundation for an academy schedule portal. Repository is **public**.

## Hard rules

1. **Do not** SSH to `188.225.26.192` / `node.forest-music.ru` unless the human explicitly opens a deployment phase.
2. **Do not** change DNS, Certbot live state, or other projects on the shared host.
3. **Do not** `git push` until an independent audit accepts Phase 1.0 (or the human overrides).
4. **Do not** commit `.env`, dumps, uploads, private keys, or personal datasets.
5. **Do not** use `docker compose down -v` in documented routine procedures.
6. **Do not** add `privileged: true` or mount `/var/run/docker.sock`.
7. **Do not** publish MariaDB ports on the host.
8. **Do not** implement schedule/timetable business logic or install Ulcine Timetable in Phase 1.x foundation work unless a later phase says so.
9. **Do not** create admin users with preset passwords in Compose/entrypoints.
10. Keep image tags **pinned** (no `:latest`).

## Preferred workflow

- Read `docs/PROJECT_REQUIREMENTS.md`, `docs/ARCHITECTURE.md`, and `docs/ROADMAP.md` before large changes.
- Prefer editing templates/scripts/docs over expanding runtime dependencies.
- After Compose edits, run `scripts/check-compose.sh` and `scripts/check-secrets.sh`.
- Comment non-obvious code in **English**.

## Environment map

| Context | Compose files | URLs |
|---------|---------------|------|
| Local Windows | `compose.yaml` + `compose.local.yaml` | `http://localhost:3030` |
| Server (planned) | `compose.yaml` only | `https://node.forest-music.ru` via Apache → `127.0.0.1:3030` |

## Where things live

- Runtime config extras: `config/wordpress/`
- Apache templates: `deploy/apache/`
- Ops scripts: `scripts/`
- Future plugins/themes: `plugins/`, `themes/` (empty placeholders in Phase 1.0)

## Safety on a shared VM

Prefix resources with `academy_dan_`. Never attach foreign containers to `academy_dan_net` and never reuse another project’s volumes.
