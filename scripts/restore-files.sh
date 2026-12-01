#!/usr/bin/env bash
# Files are restored only as part of a verified set (P2-01: no unsafe bypass).
# Usage: ACADEMY_CONFIRM=YES ./scripts/restore-files.sh --set /path/to/sets/<set_id>
set -euo pipefail
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
echo "NOTE: files-only restore is disabled; use paired set restore." >&2
exec "${SCRIPT_DIR}/restore-consistent.sh" "$@"
