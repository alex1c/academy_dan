#!/usr/bin/env python3
from pathlib import Path
import re

p = Path(__file__).resolve().parents[2] / "tests/apache/run-acme-auth-test.sh"
t = p.read_text(encoding="utf-8")
# Fix typo valid-use (not a prefix of valid-user) and accidental valid-userr.
t2 = re.sub(r"Require valid-use(?!r)", "Require valid-user", t)
t2 = t2.replace("Require valid-user", "Require valid-user")
p.write_text(t2, encoding="utf-8", newline="\n")
for line in t2.splitlines():
    if "Require valid" in line:
        print(repr(line))
