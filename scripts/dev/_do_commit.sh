#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
chmod +x scripts/*.sh scripts/lib/*.sh tests/e2e/*.sh tests/regression/*.sh tests/apache/*.sh 2>/dev/null || true
git update-index --chmod=+x tests/regression/test-p1-115.sh 2>/dev/null || true
printf '%s\n' 'Fix Phase 1.1.5 P1 restore recovery, wp.sh locking, and E2E env isolation.

Add --continue-recovery for failed imports, lock all public WP-CLI calls without exec bypass, keep disposable tests on ACADEMY_ENV_FILE only, and tighten failure-injection/dotenv checks.' > .git/COMMIT_MSG_115.txt
git add -A
# Ensure new script is executable in index after add
git update-index --chmod=+x tests/regression/test-p1-115.sh
git commit --trailer "Co-authored-by: Cursor <cursoragent@cursor.com>" -F .git/COMMIT_MSG_115.txt
rm -f .git/COMMIT_MSG_115.txt "$0"
git log -1 --format='%H%n%s'
git status --short
git rev-parse HEAD