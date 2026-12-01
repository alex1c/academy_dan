# Baseline package integrity notes

Pinned versions (see `manifest.env`) were confirmed downloadable from wordpress.org on **2026-12-01**:

| Artifact | Version | Evidence |
|----------|---------|----------|
| Kadence theme | 1.6.0.1 | wordpress.org/themes/kadence current |
| UpdraftPlus | 1.26.16 | wordpress.org/plugins/updraftplus current |
| Wordfence | 9.1.1 | wordpress.org/plugins/wordfence current |
| User Role Editor | 4.68 | wordpress.org/plugins/user-role-editor current |
| Simple History | 5.37.1 | `GET …/simple-history.5.37.1.zip` → HTTP 200 |

Record SHA-256 of downloaded zips on the **server** at install time (mirrors may differ):

```bash
wp theme install kadence --version=1.6.0.1 --force
wp plugin install updraftplus --version=1.26.16 --force
# … then:
wp theme get kadence --field=version
wp plugin get updraftplus --field=version
./scripts/wp-baseline-verify.sh
```

Do not commit third-party zip blobs into this public repository.
