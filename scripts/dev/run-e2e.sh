#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
python3 scripts/dev/lf-normalize.py || true
# Do NOT run string "fixers" that can corrupt tokens (valid-user/editor/Counter).
chmod +x scripts/*.sh scripts/lib/*.sh tests/e2e/*.sh tests/apache/*.sh tests/regression/*.sh 2>/dev/null || true
# Guarantee critical tokens before E2E.
python3 - <<'PY'
from pathlib import Path
p = Path("scripts/wp-baseline-install.sh")
t = p.read_text(encoding="utf-8")
while "--clone=editorr" in t:
    t = t.replace("--clone=editorr", "--clone=editor")
if "--clone=editor" not in t:
    raise SystemExit("missing --clone=editor")
p.write_text(t, encoding="utf-8", newline="\n")
p = Path("scripts/lib/verify_tar.py")
t = p.read_text(encoding="utf-8")
t = t.replace("from collections import Counte\n", "from collections import Counter\n")
t = t.replace("Counte(", "Counter(")
p.write_text(t, encoding="utf-8", newline="\n")
print("preflight tokens OK")
PY
exec ./tests/e2e/run-disposable-e2e.sh
