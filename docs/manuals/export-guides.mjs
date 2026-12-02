/**
 * Build print-friendly HTML + PDF for RU manuals (Playwright print).
 * DOCX is attempted separately via Python when python-docx is available.
 */
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const OUT = path.join(__dirname, 'export')
const IMG = path.join(__dirname, 'images')

const FILES = [
	'USER_GUIDE_RU.md',
	'DISPATCHER_GUIDE_RU.md',
	'ADMIN_GUIDE_RU.md',
	'QUICK_START_RU.md',
]

fs.mkdirSync(OUT, { recursive: true })

function mdToHtml(md, title) {
	let body = md
	body = body.replace(/\r\n/g, '\n')
	body = body.replace(/^!\[([^\]]*)\]\(([^)]+)\)\s*$/gm, (_, alt, src) => {
		const file = src.replace(/^images\//, '')
		const abs = path.join(IMG, file).replace(/\\/g, '/')
		if (!fs.existsSync(path.join(IMG, file))) {
			return `<p><em>[нет скриншота: ${file}]</em></p>`
		}
		return `<figure><img src="file:///${abs}" alt="${alt}" /><figcaption>${alt}</figcaption></figure>`
	})
	body = body.replace(/^### (.*)$/gm, '<h3>$1</h3>')
	body = body.replace(/^## (.*)$/gm, '<h2>$1</h2>')
	body = body.replace(/^# (.*)$/gm, '<h1>$1</h1>')
	body = body.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
	body = body.replace(/`([^`]+)`/g, '<code>$1</code>')
	// Markdown links → HTML (anchors keep readable labels for print TOC).
	body = body.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2">$1</a>')

	body = body.replace(/^\|(.+)\|$/gm, (row) => {
		if (/^\|?\s*:?-+:?\s*\|/.test(row)) return ''
		const cells = row.split('|').slice(1, -1).map((c) => c.trim())
		return '<tr>' + cells.map((c) => `<td>${c}</td>`).join('') + '</tr>'
	})
	body = body.replace(/(<tr>[\s\S]*?<\/tr>\n?)+/g, (m) => `<table>${m}</table>`)
	body = body.replace(/^- (.*)$/gm, '<li>$1</li>')
	body = body.replace(/(<li>[\s\S]*?<\/li>\n?)+/g, (m) => `<ul>${m}</ul>`)
	body = body.replace(/^\d+\. (.*)$/gm, '<li>$1</li>')
	body = body.replace(/^(?!<[hufolt]|<figure|<tr|<li|<p|<table)(.+)$/gm, '<p>$1</p>')
	body = body.replace(/<p><\/p>/g, '')
	body = body.replace(/^---$/gm, '<hr />')

	return `<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8" />
<title>${title}</title>
<style>
  @page { margin: 18mm 16mm; }
  body { font-family: "Segoe UI", "Manrope", Arial, sans-serif; color: #142433; line-height: 1.45; font-size: 11.5pt; }
  h1,h2,h3 { color: #102C49; font-family: Literata, Georgia, serif; page-break-after: avoid; }
  h1 { font-size: 22pt; border-bottom: 3px solid #C5A367; padding-bottom: .2em; }
  h2 { font-size: 15pt; margin-top: 1.4em; }
  h3 { font-size: 12.5pt; }
  a { color: #245681; }
  table { border-collapse: collapse; width: 100%; margin: .8em 0; font-size: 10.5pt; }
  th, td { border: 1px solid #c5d0dc; padding: .35em .5em; vertical-align: top; }
  tr:first-child td { background: #F1F5F9; font-weight: 600; }
  figure { margin: 1em 0; page-break-inside: avoid; }
  img { max-width: 100%; height: auto; border: 1px solid #d5dde6; }
  figcaption { font-size: 9.5pt; color: #3D4F63; margin-top: .35em; }
  code { background: #F1F5F9; padding: 0 .25em; }
  hr { border: 0; border-top: 1px solid #C5A367; margin: 1.5em 0; }
  .footer { margin-top: 2em; font-size: 9pt; color: #3D4F63; }
</style></head><body>
${body}
<p class="footer">Academy Dan · Phase 2.1 · документ для печати</p>
</body></html>`
}

async function main() {
	const browser = await chromium.launch({ headless: true })
	for (const file of FILES) {
		const md = fs.readFileSync(path.join(__dirname, file), 'utf8')
		const title = file.replace(/\.md$/, '')
		const html = mdToHtml(md, title)
		const htmlPath = path.join(OUT, title + '.html')
		fs.writeFileSync(htmlPath, html, 'utf8')
		const page = await browser.newPage()
		await page.goto('file:///' + htmlPath.replace(/\\/g, '/'), { waitUntil: 'load' })
		const pdfPath = path.join(OUT, title + '.pdf')
		await page.pdf({
			path: pdfPath,
			format: 'A4',
			printBackground: true,
			displayHeaderFooter: true,
			headerTemplate: '<div></div>',
			footerTemplate: `
				<div style="font-size:9px;width:100%;text-align:center;color:#3D4F63;font-family:sans-serif;">
					<span class="title"></span> · стр. <span class="pageNumber"></span> / <span class="totalPages"></span>
				</div>`,
			margin: { top: '16mm', bottom: '18mm', left: '14mm', right: '14mm' },
		})
		await page.close()
		console.log('pdf', pdfPath)
	}
	await browser.close()
}

main().catch((e) => {
	console.error(e)
	process.exit(1)
})
