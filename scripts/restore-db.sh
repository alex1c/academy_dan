#!/usr/bin/env bash
# Database restore only via verified backup SET (P2-01: no loose-dump bypass).
# Usage: ACADEMY_CONFIRM=YES ./scripts/restore-db.sh --set /path/to/sets/<set_id>
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec "${SCRIPT_DIR}/restore-consistent.sh" "$@"