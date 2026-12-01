# Custom plugins

Phase 1.0 baseline plugins are installed **from wordpress.org via WP-CLI**, not vendored here.

Baseline (free only): `updraftplus`, `wordfence`, `user-role-editor`, `simple-history`.

## academy-dan-schedule

Custom schedule engine (Phase 2+). Local Compose bind-mounts `plugins/academy-dan-schedule` into WordPress.

```bash
./scripts/wp.sh plugin activate academy-dan-schedule
./scripts/wp.sh ads seed-demo
```

Do **not** place Ulcine, Elementor, or paid ZIPs here without a dedicated phase and license decision.