#!/usr/bin/env bash
# A4 — Linux credential handling on a genuine Linux filesystem (Docker volume).
# Verifies uid 33 can read mode-400 secret; other uids cannot; host wipe occurs.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "${ROOT}"
# shellcheck source=../../scripts/lib/common.sh
source "${ROOT}/scripts/lib/common.sh"

TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"; docker volume rm "${SEC_VOL}" >/dev/null 2>&1 || true' EXIT

SEC_VOL="academy_dan_credtest_$$_${RANDOM}"
HOST_CRED="${TMP}/wp_admin_password"
printf 'CredTestSecret_DoNotLog' > "${HOST_CRED}"
chmod 600 "${HOST_CRED}"

docker volume create "${SEC_VOL}" >/dev/null

# Mirror wp-core-install.sh: copy onto Linux FS, chown 33:33, chmod 400.
MSYS_NO_PATHCONV=1 docker run --rm \
	-v "${SEC_VOL}:/s" \
	-v "$(docker_host_path "${HOST_CRED}"):/src/pass:ro" \
	alpine:3.20 \
	sh -c 'cp /src/pass /s/wp_admin_password && chown 33:33 /s/wp_admin_password && chmod 400 /s/wp_admin_password'

# Host wipe (same pattern as installer).
dd if=/dev/zero of="${HOST_CRED}" bs=1024 count=4 status=none 2>/dev/null || true
rm -f "${HOST_CRED}"
[[ ! -f "${HOST_CRED}" ]] || { echo "FAIL: host credential file still present"; exit 1; }

# uid 33 can read
MSYS_NO_PATHCONV=1 docker run --rm --user 33:33 \
	-v "${SEC_VOL}:/s:ro" \
	alpine:3.20 \
	sh -c 'test "$(cat /s/wp_admin_password)" = "CredTestSecret_DoNotLog"'

# uid 0 can read (root) — expected; non-owner uid 1000 must fail
set +e
MSYS_NO_PATHCONV=1 docker run --rm --user 1000:1000 \
	-v "${SEC_VOL}:/s:ro" \
	alpine:3.20 \
	sh -c 'cat /s/wp_admin_password' >/dev/null 2>&1
rc=$?
set -e
[[ "${rc}" -ne 0 ]] || { echo "FAIL: uid 1000 read mode-400 secret"; exit 1; }

# Ensure installer script does not put password on compose argv pattern
if grep -n -- '--admin_password=' "${ROOT}/scripts/wp-core-install.sh" | grep -v 'PASS\|\$PASS\|admin_password="\$PASS"'; then
	echo "FAIL: possible password literal on argv"
	exit 1
fi
grep -q 'secret volume uid 33' "${ROOT}/scripts/wp-core-install.sh"
grep -q '/run/secrets/wp_admin_password' "${ROOT}/scripts/wp-core-install.sh"

echo "LINUX-CREDENTIAL-TEST PASS"
