#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
python3 scripts/dev/lf-normalize.py
python3 scripts/dev/fix-apache-test-typo.py
exec ./tests/apache/run-acme-auth-test.sh
