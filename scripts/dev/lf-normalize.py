#!/usr/bin/env python3
"""Normalize text files to LF. Do NOT use sed s/\\r$/ — Git Bash may treat \\r as letter r."""
from __future__ import annotations

from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SUFFIXES = {
    ".sh", ".py", ".md", ".yaml", ".yml", ".conf", ".inc", ".example",
    ".ini", ".css", ".service", ".timer", ".env", ".txt", ".json",
}
NAMES = {".env.example", ".gitattributes", ".gitignore"}


def main() -> None:
    fixed = 0
    for p in ROOT.rglob("*"):
        if not p.is_file():
            continue
        if ".git" in p.parts or ".e2e-artifacts" in p.parts:
            continue
        if p.suffix.lower() not in SUFFIXES and p.name not in NAMES:
            continue
        data = p.read_bytes()
        if b"\r" not in data:
            continue
        text = data.decode("utf-8", errors="replace").replace("\r\n", "\n").replace("\r", "\n")
        p.write_bytes(text.encode("utf-8"))
        print(f"LF {p.relative_to(ROOT)}")
        fixed += 1
    print(f"normalized {fixed} files")


if __name__ == "__main__":
    main()
