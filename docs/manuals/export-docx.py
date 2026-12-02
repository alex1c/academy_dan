#!/usr/bin/env python3
"""Build DOCX manuals from Markdown sources (Cyrillic-safe)."""

from __future__ import annotations

import re
import sys
from pathlib import Path

try:
	from docx import Document
	from docx.enum.text import WD_ALIGN_PARAGRAPH
	from docx.shared import Cm, Pt, RGBColor
except ImportError:
	print("python-docx not installed; skip DOCX", file=sys.stderr)
	sys.exit(2)

ROOT = Path(__file__).resolve().parent
OUT = ROOT / "export"
IMG = ROOT / "images"
FILES = [
	"USER_GUIDE_RU.md",
	"DISPATCHER_GUIDE_RU.md",
	"ADMIN_GUIDE_RU.md",
	"QUICK_START_RU.md",
]


def add_runs(paragraph, text: str) -> None:
	parts = re.split(r"(\*\*[^*]+\*\*|`[^`]+`)", text)
	for part in parts:
		if not part:
			continue
		if part.startswith("**") and part.endswith("**"):
			run = paragraph.add_run(part[2:-2])
			run.bold = True
		elif part.startswith("`") and part.endswith("`"):
			run = paragraph.add_run(part[1:-1])
			run.font.name = "Consolas"
		else:
			paragraph.add_run(part)


def convert(md_path: Path, docx_path: Path) -> None:
	doc = Document()
	section = doc.sections[0]
	section.top_margin = Cm(1.8)
	section.bottom_margin = Cm(1.8)
	section.left_margin = Cm(1.6)
	section.right_margin = Cm(1.6)

	style = doc.styles["Normal"]
	style.font.name = "Calibri"
	style.font.size = Pt(11)

	lines = md_path.read_text(encoding="utf-8").splitlines()
	i = 0
	while i < len(lines):
		line = lines[i]
		if not line.strip():
			i += 1
			continue
		if line.startswith("# "):
			p = doc.add_heading(line[2:].strip(), level=0)
			for run in p.runs:
				run.font.color.rgb = RGBColor(0x10, 0x2C, 0x49)
		elif line.startswith("## "):
			p = doc.add_heading(line[3:].strip(), level=1)
			for run in p.runs:
				run.font.color.rgb = RGBColor(0x10, 0x2C, 0x49)
		elif line.startswith("### "):
			p = doc.add_heading(line[4:].strip(), level=2)
			for run in p.runs:
				run.font.color.rgb = RGBColor(0x24, 0x56, 0x81)
		elif line.startswith("!["):
			m = re.match(r"!\[([^\]]*)\]\(([^)]+)\)", line)
			if m:
				alt, src = m.group(1), m.group(2)
				img = ROOT / src if not src.startswith("http") else None
				if img and img.exists():
					doc.add_picture(str(img), width=Cm(15.5))
					cap = doc.add_paragraph(alt)
					cap.alignment = WD_ALIGN_PARAGRAPH.CENTER
					cap.runs[0].font.size = Pt(9)
					cap.runs[0].font.color.rgb = RGBColor(0x3D, 0x4F, 0x63)
				else:
					doc.add_paragraph(f"[изображение: {src}]")
		elif line.strip() == "---":
			doc.add_paragraph("—" * 20)
		elif line.startswith("|") and "|" in line[1:]:
			rows = []
			while i < len(lines) and lines[i].startswith("|"):
				row = lines[i]
				if re.match(r"^\|?\s*:?-+:?\s*\|", row):
					i += 1
					continue
				cells = [c.strip() for c in row.strip().strip("|").split("|")]
				rows.append(cells)
				i += 1
			if rows:
				cols = max(len(r) for r in rows)
				table = doc.add_table(rows=len(rows), cols=cols)
				table.style = "Table Grid"
				for r_idx, row in enumerate(rows):
					for c_idx in range(cols):
						cell = table.cell(r_idx, c_idx)
						cell.text = row[c_idx] if c_idx < len(row) else ""
			continue
		elif re.match(r"^[-*]\s+", line):
			p = doc.add_paragraph(style="List Bullet")
			add_runs(p, re.sub(r"^[-*]\s+", "", line))
		elif re.match(r"^\d+\.\s+", line):
			p = doc.add_paragraph(style="List Number")
			add_runs(p, re.sub(r"^\d+\.\s+", "", line))
		else:
			p = doc.add_paragraph()
			add_runs(p, line)
		i += 1

	doc.add_paragraph("Academy Dan · Phase 2.1")
	docx_path.parent.mkdir(parents=True, exist_ok=True)
	doc.save(docx_path)
	print(f"docx {docx_path}")


def main() -> int:
	OUT.mkdir(parents=True, exist_ok=True)
	for name in FILES:
		convert(ROOT / name, OUT / (Path(name).stem + ".docx"))
	return 0


if __name__ == "__main__":
	raise SystemExit(main())
