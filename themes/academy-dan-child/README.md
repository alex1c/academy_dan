# Academy Dan child theme

Parent: **Kadence** (install via WP-CLI baseline; do not modify parent files).

## Purpose

- Safe place for CSS/overrides and future branding tweaks.
- Keeps schedule/business logic out of the theme layer.

## Rules

1. Never edit `wp-content/themes/kadence/` upstream files.
2. Do not commit official academy logos/emblems until approved.
3. Do not scrape or vendor photos from https://spbmta.com/ into Git.
4. Prefer Customizer / Site Identity / Kadence global styles for colours and logo.

## Activation (after Kadence is installed)

```bash
# From project root, with Compose stack running:
./scripts/wp.sh theme install kadence --activate   # if not already
# Copy or bind-mount this directory into the WP themes folder, then:
./scripts/wp.sh theme activate academy-dan-child
```

Phase 1.0 ships the scaffold in Git under `themes/academy-dan-child/`. Copying into the live volume is a Phase 1.2+ ops step (or a documented bind mount later).
