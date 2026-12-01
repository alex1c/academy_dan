/**
 * Phase 1.6.1 visual acceptance screenshots + basic interaction checks.
 */
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const root = path.resolve(__dirname, '../..')
const outDir = path.join(root, 'docs/evidence/phase-1-6-1')
fs.mkdirSync(outDir, { recursive: true })

const base = process.env.ACADEMY_VISUAL_BASE || 'http://localhost:3030'
const report = { base, consoleErrors: [], overflows: [], checks: [], screenshots: [] }

function rel(file) {
	return path.join(outDir, file)
}

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

page.on('console', (msg) => {
	if (msg.type() === 'error') {
		report.consoleErrors.push({ text: msg.text(), url: page.url() })
	}
})
page.on('pageerror', (err) => {
	report.consoleErrors.push({ text: String(err), url: page.url() })
})

async function overflowOk(label) {
	const overflow = await page.evaluate(() => {
		const doc = document.documentElement
		return {
			scrollWidth: doc.scrollWidth,
			clientWidth: doc.clientWidth,
			overflowX: doc.scrollWidth > doc.clientWidth + 1,
		}
	})
	report.overflows.push({ label, ...overflow })
	if (overflow.overflowX) {
		throw new Error('horizontal overflow: ' + label)
	}
}

async function shot(name) {
	await page.screenshot({ path: rel(name), fullPage: false })
	report.screenshots.push(name)
	console.log('shot', name)
}

// Home desktop
await page.setViewportSize({ width: 1366, height: 768 })
await page.goto(base + '/', { waitUntil: 'networkidle' })
const heroColor = await page.evaluate(() => {
	const h1 = document.querySelector('#ad-hero-title')
	if (!h1) return null
	const cs = getComputedStyle(h1)
	return { color: cs.color, fill: cs.webkitTextFillColor || '' }
})
report.checks.push({ heroColor })
if (!heroColor || !/rgba?\(\s*255\s*,\s*255\s*,\s*255(?:\s*,\s*1)?\s*\)/.test(heroColor.color)) {
	throw new Error('Hero H1 is not white: ' + JSON.stringify(heroColor))
}
await overflowOk('home-desktop')
await shot('home-desktop-1366.png')

// Home mobile
await page.setViewportSize({ width: 390, height: 844 })
await page.goto(base + '/', { waitUntil: 'networkidle' })
await overflowOk('home-mobile')
await shot('home-mobile-390.png')

// Schedule desktop 6-day
await page.setViewportSize({ width: 1366, height: 768 })
await page.goto(base + '/raspisanie/?view=groups&entity=demo-101', { waitUntil: 'networkidle' })
await page.waitForSelector('.ad-week-table')
const colCheck = await page.evaluate(() => {
	const cols = [...document.querySelectorAll('.ad-week-table thead th')].slice(1)
	const widths = cols.map((th) => Math.round(th.getBoundingClientRect().width))
	const unique = [...new Set(widths)]
	return { widths, equal: unique.length === 1, dayCount: cols.length }
})
report.checks.push({ colCheck })
if (!colCheck.equal || colCheck.dayCount !== 6) {
	throw new Error('Expected 6 equal day columns: ' + JSON.stringify(colCheck))
}
const tue = await page.locator('.ad-week-table thead th', { hasText: 'Вторник' }).first().innerText()
if (!/01\.12\.2026/.test(tue)) {
	throw new Error('Tuesday date mismatch: ' + tue)
}
await overflowOk('schedule-6day')
await shot('schedule-desktop-6day.png')

// Switch to 5-day week (next)
await page.click('[data-ad-week="next"]')
await page.waitForTimeout(200)
const five = await page.evaluate(() => {
	const cols = [...document.querySelectorAll('.ad-week-table thead th')].slice(1)
	const widths = cols.map((th) => Math.round(th.getBoundingClientRect().width))
	return { dayCount: cols.length, equal: new Set(widths).size === 1, range: document.querySelector('[data-ad-week-range]')?.textContent }
})
report.checks.push({ five })
if (five.dayCount !== 5 || !five.equal) {
	throw new Error('Expected 5 equal day columns: ' + JSON.stringify(five))
}
await shot('schedule-desktop-5day.png')

// Unpublished (desktop mount is the visible one at this viewport)
await page.click('[data-ad-week="next"]')
await page.locator('.ad-desktop-only .ad-unpublished').waitFor({ state: 'visible' })
await shot('schedule-unpublished.png')

// Mobile schedule + replacement chip
await page.setViewportSize({ width: 390, height: 844 })
await page.goto(base + '/raspisanie/?view=groups&entity=demo-101', { waitUntil: 'networkidle' })
await page.waitForSelector('[data-ad-day-index]')
await overflowOk('schedule-mobile')
await shot('schedule-mobile-390.png')
// Tuesday has replacement (index 1)
await page.click('[data-ad-day-index="1"]')
await page.waitForSelector('.ad-chip--replace')
await shot('schedule-mobile-replace.png')

// Empty replacements state
await page.setViewportSize({ width: 1366, height: 768 })
await page.goto(base + '/?ad_empty_replacements=1', { waitUntil: 'networkidle' })
const emptyText = await page.locator('.ad-alert--empty').first().innerText()
report.checks.push({ emptyText })
if (!/опубликованных замен нет/i.test(emptyText)) {
	throw new Error('Empty replacements state missing')
}

await browser.close()

const portalErrors = report.consoleErrors.filter(
	(e) => !/favicon|Failed to load resource|CORS policy|net::ERR_FAILED/i.test(e.text)
)
fs.writeFileSync(path.join(outDir, 'visual-report.json'), JSON.stringify(report, null, 2))
if (portalErrors.length) {
	console.error(portalErrors)
	process.exit(1)
}
console.log('VISUAL-1.6.1 PASS')
