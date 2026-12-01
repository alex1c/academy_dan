#!/usr/bin/env python3
"""Extract a previously validated WordPress files.tar.gz with data filter only."""
from __future__ import annotations

import os
import sys
import tarfile


def fail(msg: str) -> None:
    print(f"TAR-EXTRACT FAIL: {msg}", file=sys.stderr)
    sys.exit(1)


def main() -> None:
    if len(sys.argv) != 3:
        fail("usage: extract_tar.py <files.tar.gz> <dest_dir>")
    src, dest = sys.argv[1], sys.argv[2]
    os.makedirs(dest, exist_ok=True)
    try:
        with tarfile.open(src, mode="r:gz") as tf:
            # Python 3.12+ data filter blocks links/absolute paths.
            if hasattr(tarfile, "data_filter"):
                tf.extractall(path=dest, filter="data")
            else:
                for m in tf.getmembers():
                    if m.issym() or m.islnk() or m.isfifo() or m.isblk() or m.ischr():
                        fail(f"refusing special entry during extract: {m.name}")
                    name = m.name[2:] if m.name.startswith("./") else m.name
                    if name.startswith("/") or ".." in name.split("/"):
                        fail(f"refusing unsafe path during extract: {m.name}")
                    tf.extract(m, path=dest)
    except Exception as exc:  # noqa: BLE001
        fail(str(exc))
    print("TAR-EXTRACT OK", flush=True)


if __name__ == "__main__":
    main()
