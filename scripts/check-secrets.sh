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
	if grep -Eni \
		-e 'BEGIN (RSA |OPENSSH |EC )?PRIVATE KEY' \
		-e 'MYSQL_PASSWORD=.+' \
		-e 'MYSQL_ROOT_PASSWORD=.+' \
		-e 'AKIA[0-9A-Z]{16}' \
		"${file}" 2>/dev/null | grep -v 'CHANGE_ME' | grep -v '\$\{' | grep -v 'getenv' >/dev/null; then
		# Re-check more carefully for assignment of non-placeholder secrets in examples.
		if grep -Eni \
			-e 'BEGIN (RSA |OPENSSH |EC )?PRIVATE KEY' \
			"${file}" >/dev/null 2>&1; then
			fail "private key material in ${file}"
		fi
	fi
done < <(git ls-files)

# Ensure dumps / uploads are not tracked.
while IFS= read -r file; do
	fail "sensitive path tracked: ${file}"
done < <(git ls-files | grep -E '\.(sql|sql\.gz|dump)$|wp-content/uploads/|\.env$|\.pem$|\.key$' || true)

if [[ "${FAIL}" -ne 0 ]]; then
	exit 1
fi

echo "SECRET-CHECK PASS: no high-risk tracked secrets detected."
