#!/usr/bin/env bash
# Convenience wrapper: take a pre-upgrade backup before WP/theme/plugin/DB changes.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
exec "${SCRIPT_DIR}/backup-run.sh" pre-upgrade
