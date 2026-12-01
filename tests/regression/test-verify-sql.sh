#!/usr/bin/env bash
# A1 regression: SQL gzip verification under pipefail (small/large/corrupt).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SCRIPT_DIR="${ROOT}/scripts"
source "${SCRIPT_DIR}/lib/common.sh"
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

mk_sql() {
	local out="$1" size_hint="$2"
	{
		echo "-- MariaDB dump 12.3.4"
		echo "-- Dump completed placeholder header"
		echo "CREATE TABLE wp_posts (ID bigint);"
		echo "INSERT INTO wp_posts VALUES (1);"
		if [[ "${size_hint}" == "large" ]]; then
			# ~2MB of comments to force multi-buffer stream
			i=0
			while [[ $i -lt 40000 ]]; do
				echo "-- padding line ${i} xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
				i=$((i + 1))
			done
		fi
		echo "-- Dump completed on 2026-12-01"
	} > "${TMP}/plain.sql"
	gzip -c "${TMP}/plain.sql" > "${out}"
	sha256_sidecar "${out}"
}

echo "==> small valid"
mk_sql "${TMP}/small.sql.gz" small
"${SCRIPT_DIR}/verify-backup.sh" "${TMP}/small.sql.gz"

echo "==> large valid"
mk_sql "${TMP}/large.sql.gz" large
"${SCRIPT_DIR}/verify-backup.sh" "${TMP}/large.sql.gz"

echo "==> corrupt gzip with valid-looking sidecar (should FAIL)"
printf 'not-gzip' > "${TMP}/bad.sql.gz"
# Write a sha of the corrupt file so checksum passes but gunzip fails
sha256_sidecar "${TMP}/bad.sql.gz"
if "${SCRIPT_DIR}/verify-backup.sh" "${TMP}/bad.sql.gz" >/dev/null 2>&1; then
	echo "FAIL: corrupt gzip accepted"; exit 1
fi

echo "==> truncated sql gzip (checksum of truncated stream) should FAIL content checks or gunzip"
{
	echo "-- MariaDB dump"
	echo "CREATE TABLE t (id int);"
} > "${TMP}/trunc.sql"
gzip -c "${TMP}/trunc.sql" > "${TMP}/trunc.sql.gz"
# Truncate the gzip file itself
dd if="${TMP}/trunc.sql.gz" of="${TMP}/trunc2.sql.gz" bs=32 count=1 status=none 2>/dev/null || \
	head -c 32 "${TMP}/trunc.sql.gz" > "${TMP}/trunc2.sql.gz"
sha256_sidecar "${TMP}/trunc2.sql.gz"
if "${SCRIPT_DIR}/verify-backup.sh" "${TMP}/trunc2.sql.gz" >/dev/null 2>&1; then
	echo "FAIL: truncated gzip accepted"; exit 1
fi

echo "VERIFY-SQL-REGRESSION PASS"
