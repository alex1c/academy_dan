# Academy Dan child theme

Parent: **Kadence** (install via WP-CLI baseline; do not modify parent files).

## Phase 1.6 scope

Visual portal shell: design tokens, home, news/announcements layout, contacts, 404, and a **demo-only** schedule interface. No schedule engine and no official emblems.

## Rules

1. Never edit `wp-content/themes/kadence/` upstream files.
2. Do not commit official academy logos/emblems until approved.
3. Do not scrape photos from https://spbmta.com/ into Git.
4. Prefer Customizer / Site Identity / menus for routine branding changes.
5. Keep schedule business logic out of this theme (Phase 2).

## Local activation

```bash
docker compose --env-file .env -f compose.yaml -f compose.local.yaml up -d
./scripts/wp-portal-seed.sh
```

`compose.local.yaml` bind-mounts this directory into the WordPress volume for live CSS/PHP edits.

## Changing branding without code

- Title / tagline: Settings → General
- Logo: Appearance → Customize → Site Identity
- Menus: Appearance → Menus → locations `academy_primary` / `academy_footer`
- Contacts page body: edit «Контакты» in Gutenberg
