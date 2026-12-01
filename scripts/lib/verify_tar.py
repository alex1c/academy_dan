#!/usr/bin/env python3
"""Strict WordPress files.tar.gz validator (B1).

Rejects absolute paths, traversal, links, devices, FIFOs, unexpected roots,
duplicates, and directory-only fake trees. Uses Python tarfile (not GNU/BusyBox
normalization). Exit 0 on success; non-zero with message on stderr.
"""
from __future__ import annotations

import sys
import tarfile
from collections import Counter


REQUIRED_FILE_SUFFIXES = (
    "/index.php",
    "/wp-settings.php",
    "/wp-includes/version.php",
    "/wp-admin/index.php",
)


def fail(msg: str) -> None:
    print(f"TAR-VERIFY FAIL: {msg}", file=sys.stderr)
    sys.exit(1)


def main() -> None:
    if len(sys.argv) != 2:
        fail("usage: verify_tar.py <files.tar.gz>")
    path = sys.argv[1]
    try:
        tf = tarfile.open(path, mode="r:gz")
    except Exception as exc:  # noqa: BLE001 — report any corrupt stream
        fail(f"cannot open archive: {exc}")

    names: list[str] = []
    with tf:
        for member in tf.getmembers():
            name = member.name
            if name in ("", ".", "./"):
                continue
            # Normalize for checks without trusting extract behavior.
            norm = name[2:] if name.startswith("./") else name
            if norm.startswith("/") or norm.startswith("\\"):
                fail(f"absolute path: {name}")
            parts = norm.replace("\\", "/").split("/")
            if any(p == ".." for p in parts):
                fail(f"parent traversal: {name}")
            if member.issym() or member.islnk():
                fail(f"link entry forbidden: {name}")
            if member.isfifo() or member.isblk() or member.ischr():
                fail(f"special file forbidden: {name}")
            if member.isdev():
                fail(f"device entry forbidden: {name}")
            # Unexpected absolute-like or drive roots
            if ":" in parts[0] and len(parts[0]) <= 3:
                fail(f"drive/root like entry: {name}")
            names.append(norm.rstrip("/"))

    if not names:
        fail("empty archive")

    counts = Counter(names)
    dupes = [n for n, c in counts.items() if c > 1]
    if dupes:
        fail(f"duplicate entries: {dupes[:5]}")

    # Require a WordPress root (entries at top-level wp-*).
    top = {n.split("/")[0] for n in names}
    if "wp-includes" not in top or "wp-admin" not in top or "wp-content" not in top:
        fail(f"unexpected archive roots (need wp-admin/wp-includes/wp-content); got {sorted(top)[:20]}")

    # Reject directory-only fake trees: require key files as regular files.
    # Re-open to check types for required paths.
    with tarfile.open(path, mode="r:gz") as tf2:
        by_name = {}
        for m in tf2.getmembers():
            n = m.name[2:] if m.name.startswith("./") else m.name
            by_name[n.rstrip("/")] = m
        for suf in REQUIRED_FILE_SUFFIXES:
            key = suf.lstrip("/")
            m = by_name.get(key)
            if m is None:
                fail(f"missing essential file: {key}")
            if not m.isfile():
                fail(f"essential path is not a regular file: {key}")
            if m.size <= 0:
                fail(f"essential file empty: {key}")

    print("TAR-VERIFY OK", flush=True)


if __name__ == "__main__":
    main()
