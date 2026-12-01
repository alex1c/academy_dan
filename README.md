# Academy Dan

WordPress-based portal foundation for the Maritime Technical Academy named after Admiral D. N. Senyavin schedule site.

Phase **1.5** server deployment is accepted for further development (`docs/PHASE_1_5_ACCEPTANCE.md`). Phase **1.6** adds the Kadence child-theme visual shell and demo schedule UI (no schedule engine yet).

Production/test domain: [https://node.forest-music.ru](https://node.forest-music.ru) (Basic Auth + noindex while in demo mode).

## Quick start (local, Windows)

Prerequisites: Docker Desktop with Compose v2+.

```powershell
cd D:\petProject\academy_dan
copy .env.example .env
```

Edit `.env`: replace `CHANGE_ME_*`, set `WP_HOME`/`WP_SITEURL` to `http://localhost:3030`, `WP_ENVIRONMENT_TYPE=local`.

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
```

Open [http://localhost:3030](http://localhost:3030), finish installer (own admin password), then (Git Bash/WSL):

```bash
./scripts/wp-baseline-install.sh
./scripts/wp-baseline-verify.sh
./scripts/wp-portal-seed.sh
```

Open the home page and `/raspisanie/` to review the Phase 1.6 shell. Do **not** use `docker compose down -v` unless you intend to delete volumes.

## Image versions

| Service | Tag |
|---------|-----|
| WordPress | `wordpress:7.1.5-php8.3-apache` |
| MariaDB | `mariadb:12.3.4` |
| WP-CLI | `wordpress:cli-2.12.0-php8.3` |

## Documentation

| Doc | Contents |
|-----|----------|
| [docs/QUICK_START_RU.md](docs/QUICK_START_RU.md) | Быстрый старт для сотрудников |
| [docs/ADMIN_GUIDE_RU.md](docs/ADMIN_GUIDE_RU.md) | Администрирование (роли, 2FA, обновления) |
| [docs/RECOVERY_GUIDE_RU.md](docs/RECOVERY_GUIDE_RU.md) | Восстановление простым языком |
| [docs/WORDPRESS_BASELINE.md](docs/WORDPRESS_BASELINE.md) | Theme/plugin matrix + WP-CLI |
| [docs/DESIGN_SYSTEM.md](docs/DESIGN_SYSTEM.md) | Branding & maritime design direction |
| [docs/BACKUP_RESTORE.md](docs/BACKUP_RESTORE.md) | Backup/DR pipeline |
| [docs/ROLLBACK.md](docs/ROLLBACK.md) | Rollback procedures |
| [docs/PROJECT_REQUIREMENTS.md](docs/PROJECT_REQUIREMENTS.md) | Requirements |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Architecture |
| [docs/SECURITY.md](docs/SECURITY.md) | Security |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Roadmap |
| [AGENTS.md](AGENTS.md) | Agent rules |

## Checks

```bash
./scripts/check-compose.sh
./scripts/check-secrets.sh
./scripts/smoke-test.sh
./tests/regression/run-phase-1.1.1.sh
# Isolated drill requires a verified set:
# ./scripts/test-restore-isolated.sh --set /path/to/sets/<set_id>
```

## Status

**Phase 1.5 — COMPLETE FOR DEVELOPMENT / PRODUCTION CONDITIONS REMAIN.**  
**Phase 1.6 — portal design shell on branch `feature/phase-1-6-portal-design`.**  
Do not merge/push/deploy without an explicit owner decision. Schedule engine = Phase 2.