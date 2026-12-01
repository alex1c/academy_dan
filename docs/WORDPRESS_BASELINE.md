# WordPress baseline (Phase 1.1.1)

Reproducible install via WP-CLI. Free wordpress.org packages only. Versions are **pinned** in `config/wordpress/baseline/manifest.env`.

## Compatibility matrix (verified 2026-12-01)

Stack: WordPress `7.1.5` + PHP `8.3` (`wordpress:7.1.5-php8.3-apache`).

| Package | Slug | Pinned version | Available on wordpress.org? | Notes |
|---------|------|----------------|------------------------------|-------|
| Kadence (free theme) | `kadence` | **1.6.0.1** | Yes | Parent theme — never edit upstream files |
| Academy Dan Child | `academy-dan-child` | 0.1.0 (repo) | N/A (in-repo) | `Template: kadence` |
| UpdraftPlus (free) | `updraftplus` | **1.26.16** | Yes | Convenience only; host backups authoritative |
| Wordfence Security (free) | `wordfence` | **9.1.1** | Yes | 2FA/WAF **configured** by operator, not auto-enforced |
| User Role Editor (free) | `user-role-editor` | **4.68** | Yes | Requires PHP ≥ 8.2 |
| Simple History (free) | `simple-history` | **5.37.1** | Yes (zip HEAD 200) | Audit log |

Integrity: install with `wp theme/plugin install --version=… --force`. Confirm with `./scripts/wp-baseline-verify.sh` (compares `wp … get --field=version`). Optional zip checksums can be recorded on the server after download; mirrors may vary.

## Control plane distinction

| State | Meaning |
|-------|---------|
| **Installed** | Package present at pinned version |
| **Configured** | Operator completed Wordfence 2FA/WAF / Updraft remote UI |
| **Enforced** | Apache access gate, noindex/mu-plugin, mandatory `pre-upgrade-backup.sh` before updates |

## Deferred (do not install)

WP Mail SMTP, WP Super Cache, Yoast, Elementor, Ulcine Timetable / schedule plugins, paid Pro extensions.

## WP-CLI image pin

`wordpress:cli-2.12.0-php8.3` (Compose profile `cli`).

## Install order

1. Start Compose; wait healthy.
2. `./scripts/wp-core-install.sh` (password via prompt or `WP_ADMIN_PASSWORD_FILE`).
3. `./scripts/wp-baseline-install.sh` (pins + child theme sync).
4. `./scripts/wp-baseline-verify.sh`.
5. Configure Wordfence 2FA.
6. `./scripts/backup-run.sh full` before further changes.
7. Updates: always `./scripts/pre-upgrade-backup.sh` first.

## Roles

| Role | Purpose |
|------|---------|
| Administrator | Full technical control |
| `dispatcher` (Диспетчер) | Content; **no** install/update/manage_options |
| Editor | Optional |
