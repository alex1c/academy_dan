# Backups directory (local placeholder only)

On servers, store backups under a path such as `/var/backups/academy_dan`, **outside** the git working tree and **outside** the web root.

This `backups/` folder exists so scripts have a documented local fallback; its contents are gitignored. Do not commit dumps or archives.
