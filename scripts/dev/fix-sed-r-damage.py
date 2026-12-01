#!/usr/bin/env python3
"""Repair trailing-r damage from mistaken Git Bash sed s/\\r$// (treats \\r as letter r)."""
from __future__ import annotations

from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FIXES = {
    "--clone=editorrrrr": "--clone=editorrrrrr",
    "Require valid-use\n": "Require valid-user\n",
    "Require valid-user": "Require valid-user",
    "docker_di\n": "docker_dir\n",  # if damaged local var lines
}


def main() -> None:
    for p in ROOT.rglob("*"):
        if not p.is_file() or ".git" in p.parts:
            continue
        if p.suffix.lower() not in {".sh", ".py", ".md", ".example", ".conf", ".inc"}:
            continue
        text = p.read_text(encoding="utf-8")
        orig = text
        for a, b in FIXES.items():
            text = text.replace(a, b)
        if text != orig:
            p.write_text(text, encoding="utf-8", newline="\n")
            print(f"fixed {p.relative_to(ROOT)}")


if __name__ == "__main__":
    main()
