#!/usr/bin/env bash
# Roll back a failed WordPress/plugin/theme update from a pre-upgrade backup SET.
# Usage: ACADEMY_CONFIRM=YES ./scripts/rollback-wp-update.sh --set /path/to/sets/<set_id>
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
echo "Rolling back WordPress persistent state from backup set (not a MariaDB image tag switch)."
exec "${SCRIPT_DIR}/restore-consistent.sh" "$@"
