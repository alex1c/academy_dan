# Academy Dan

WordPress-based portal foundation for the Maritime Technical Academy named after Admiral D. N. Senyavin schedule site.

Phase **1.0** delivers a reproducible Docker Compose environment, security baseline, Apache/HTTPS templates, backup scripts, and documentation. Schedule business logic is intentionally deferred.

Production/test domain (future deploy): [https://node.forest-music.ru](https://node.forest-music.ru)

## Quick start (local, Windows)

Prerequisites: Docker Desktop with Compose v2+.

```powershell
cd D:\petProject\academy_dan
copy .env.example .env
```

Edit `.env`:

- Replace `CHANGE_ME_APP_DB_PASSWORD` and `CHANGE_ME_ROOT_DB_PASSWORD`.
- Set `WP_HOME` and `WP_SITEURL` to `http://localhost:3030`.
- Set `WP_ENVIRONMENT_TYPE=local`.

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
```

Open [http://localhost:3030](http://localhost:3030) and finish the WordPress installer (create your own admin password).

```powershell
docker compose --env-file .env -f compose.yaml -f compose.local.yaml down
```

Do **not** use `down -v` unless you intend to delete WordPress and database volumes.

## Image versions

| Service | Tag |
|---------|-----|
| WordPress | `wordpress:7.1.5-php8.3-apache` |
| MariaDB | `mariadb:12.3.4` |

## Resource limits

Combined container memory limit **896 MiB** (WordPress 512 + MariaDB 384) for a shared ~3.8 GiB server. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Repository layout

```
compose.yaml / compose.local.yaml
.env.example
config/wordpress/     # mu-plugins + PHP ini
deploy/apache/        # vhost templates (not live-applied in Phase 1.0)
scripts/              # backup/restore + checks
docs/                 # requirements, architecture, deploy, security
plugins/ themes/      # placeholders for later phases
tests/                # how to run infrastructure checks
```

WordPress core is **not** vendored in Git; it lives in Docker volume `academy_dan_wp_data`.

## Documentation

| Doc | Contents |
|-----|----------|
| [docs/PROJECT_REQUIREMENTS.md](docs/PROJECT_REQUIREMENTS.md) | Business/context requirements |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Runtime topology |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Phased plan |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Local + planned server steps |
| [docs/SECURITY.md](docs/SECURITY.md) | Security baseline |
| [docs/BACKUP_RESTORE.md](docs/BACKUP_RESTORE.md) | Backup/restore |
| [AGENTS.md](AGENTS.md) | Instructions for AI/automation agents |

## Checks

```bash
./scripts/check-compose.sh
./scripts/check-secrets.sh
./scripts/smoke-test.sh
```

## Status

Phase 1.0 targets **READY FOR CODEX REVIEW** after local validation. Remote deploy and `git push` wait for independent audit.
