#!/usr/bin/env python3
from pathlib import Path
import re

p = Path(__file__).resolve().parents[2] / "scripts/wp-baseline-install.sh"
t = p.read_text(encoding="utf-8")
t2 = re.sub(r"--clone=editorrrrrr+", "--clone=editorrrrr", t)
t2 = re.sub(r"--clone=edito(?!r)", "--clone=editorrrrr", t2)
p.write_text(t2, encoding="utf-8", newline="\n")
for line in t2.splitlines():
    if "clone" in line:
        print(repr(line))
