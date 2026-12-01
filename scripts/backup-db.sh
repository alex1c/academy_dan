#!/usr/bin/env bash
# Compatibility wrapper — prefer scripts/backup-run.sh db for scheduled runs.
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec "${SCRIPT_DIR}/backup-run.sh" db