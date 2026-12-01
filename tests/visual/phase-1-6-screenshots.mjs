/**
 * Phase 1.6 visual smoke: capture home + schedule at required viewports,
 * assert no horizontal overflow and collect console errors.
 */
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const root = path.resolve(__dirname, '../..')
const outDir = path.join(root, 'docs/evidence/phase-1-6')
fs.mkdirSync(outDir, { recursive: true })

// Match WP_HOME (usually http://localhost:3030) to avoid font CORS noise.
const base = process.env.ACADEMY_VISUAL_BASE || 'http://localhost:3030'
const viewports = [
	{ name: '360x800', width: 360, height: 800 },
	{ name: '390x844', width: 390, height: 844 },
	{ name: '768x1024', width: 768, height: 1024 },
	{ name: '1366x768', width: 1366, height: 768 },
	{ name: '1920x1080', width: 1920, height: 1080 },
]

const pages = [
	{ name: 'home', path: '/' },
	{ name: 'schedule', path: '/raspisanie/' },
	{ name: '404', path: '/this-page-does-not-exist-academy-dan/' },
]

const report = { base, consoleErrors: [], overflows: [], screenshots: [] }

const browser = await chromium.launch({ headless: true })
const context = await browser.newContext()
const page = await context.newPage()

page.on('console', (msg) => {
	if (msg.type() === 'error') {
		report.consoleErrors.push({ text: msg.text(), url: page.url() })
	}
})
page.on('pageerror', (err) => {
	report.consoleErrors.push({ text: String(err), url: page.url() })
})

for (const vp of viewports) {
	await page.setViewportSize({ width: vp.width, height: vp.height })
	for (const target of pages) {
		const url = base + target.path
		const res = await page.goto(url, { waitUntil: 'networkidle' })
		const status = res ? res.status() : 0
		const overflow = await page.evaluate(() => {
			const doc = document.documentElement
			return {
				scrollWidth: doc.scrollWidth,
				clientWidth: doc.clientWidth,
				overflowX: doc.scrollWidth > doc.clientWidth + 1,
			}
		})
		const file = `${target.name}-${vp.name}.png`
		const filePath = path.join(outDir, file)
		await page.screenshot({ path: filePath, fullPage: false })
		report.screenshots.push({ file, status, viewport: vp.name, overflowX: overflow.overflowX })
		if (overflow.overflowX) {
			report.overflows.push({ file, ...overflow, url })
		}
		console.log(`${file} status=${status} overflowX=${overflow.overflowX}`)
	}
}

await browser.close()

const reportPath = path.join(outDir, 'visual-report.json')
fs.writeFileSync(reportPath, JSON.stringify(report, null, 2))
console.log('Wrote', reportPath)

const portalErrors = report.consoleErrors.filter(
	(e) => !/favicon|Failed to load resource|CORS policy|net::ERR_FAILED/i.test(e.text)
)
if (report.overflows.length) {
	console.error('FAIL: horizontal overflow detected')
	process.exit(1)
}
if (portalErrors.length) {
	console.error('FAIL: console errors', portalErrors)
	process.exit(1)
}
console.log('VISUAL PASS')
