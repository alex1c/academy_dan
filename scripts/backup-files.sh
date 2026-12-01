#!/usr/bin/env bash
# Compatibility wrapper — prefer scripts/backup-run.sh files for scheduled runs.
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec "${SCRIPT_DIR}/backup-run.sh" files