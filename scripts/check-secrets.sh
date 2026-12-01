#!/usr/bin/env bash
# Fail if likely secrets or PII slipped into the git index / working tree.
# Usage: ./scripts/check-secrets.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT}"

FAIL=0

fail() {
	echo "SECRET-CHECK FAIL: $*" >&2
	FAIL=1
}

# Tracked .env must never exist (example is allowed).
if git ls-files --error-unmatch .env >/dev/null 2>&1; then
	fail ".env is tracked by git"
fi

# Working tree .env with placeholder-looking real secrets pattern.
if [[ -f .env ]]; then
	if grep -Eq 'CHANGE_ME' .env; then
		echo "NOTE: .env still contains CHANGE_ME placeholders (ok for local template copy)."
	fi
fi

# Scan tracked files for high-risk patterns (exclude .env.example placeholders).
while IFS= read -r file; do
	case "${file}" in
		.env.example|docs/*|README.md|AGENTS.md) continue ;;
	esac
	# BusyBox/GNU-safe patterns only (avoid `\${` which breaks some grep builds).
	if grep -Eni \
		-e 'BEGIN (RSA |OPENSSH |EC )?PRIVATE KEY' \
		-e 'AKIA[0-9A-Z]{16}' \
		"${file}" >/dev/null 2>&1; then
		fail "private key or cloud key material in ${file}"
	fi
done < <(git ls-files)

# Ensure dumps / uploads / real dotenv files are not tracked.
# Match path ".env" exactly — not "*manifest.env" or ".env.example".
while IFS= read -r file; do
	fail "sensitive path tracked: ${file}"
done < <(
	git ls-files | grep -E '\.(sql|sql\.gz|dump)$|wp-content/uploads/|(^|/)\.env$|\.pem$|\.key$' || true
)

if [[ "${FAIL}" -ne 0 ]]; then
	exit 1
fi

echo "SECRET-CHECK PASS: no high-risk tracked secrets detected."
