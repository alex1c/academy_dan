/**
 * Phase 1.6.2 visual checks: schedule freshness + mobile home refinements.
 */
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const root = path.resolve(__dirname, '../..')
const outDir = path.join(root, 'docs/evidence/phase-1-6-2')
fs.mkdirSync(outDir, { recursive: true })
const base = process.env.ACADEMY_VISUAL_BASE || 'http://localhost:3030'
const report = { base, checks: [], screenshots: [] }

const browser = await chromium.launch({ headless: true })
const page = await browser.newPage()

function shot(name) {
	return page.screenshot({ path: path.join(outDir, name), fullPage: false }).then(() => {
		report.screenshots.push(name)
		console.log('shot', name)
	})
}

// Desktop schedule must be the interactive 1.6.1+ shell.
await page.setViewportSize({ width: 1366, height: 768 })
await page.goto(base + '/raspisanie/', { waitUntil: 'networkidle' })
const schedule = await page.evaluate(() => {
	const html = document.documentElement.innerHTML
	const cols = [...document.querySelectorAll('.ad-week-table thead th')].slice(1)
	const widths = cols.map((th) => Math.round(th.getBoundingClientRect().width))
	return {
		hasData: !!document.getElementById('ad-schedule-data'),
		hasToday: !!document.querySelector('[data-ad-week="current"]'),
		hasPhase2: /Phase\s*2/i.test(html),
		dayCount: cols.length,
		equalCols: new Set(widths).size === 1,
		range: document.querySelector('[data-ad-week-range]')?.textContent || '',
		label: document.querySelector('[data-ad-entity-label]')?.textContent || '',
	}
})
report.checks.push({ schedule })
if (!schedule.hasData || !schedule.hasToday || schedule.hasPhase2 || schedule.dayCount !== 6 || !schedule.equalCols) {
	throw new Error('Desktop schedule not on updated shell: ' + JSON.stringify(schedule))
}
if (!/30\.11\.2026/.test(schedule.range) || schedule.label !== 'Учебная группа') {
	throw new Error('Unexpected schedule chrome: ' + JSON.stringify(schedule))
}
await shot('schedule-desktop-1366.png')

// Mobile home refinements.
await page.setViewportSize({ width: 390, height: 844 })
await page.goto(base + '/', { waitUntil: 'networkidle' })
const home = await page.evaluate(() => {
	const mark = document.querySelector('.ad-hero__mark')
	const markDisplay = mark ? getComputedStyle(mark).display : 'missing'
	const short = document.querySelector('.ad-brand__title--short')
	const full = document.querySelector('.ad-brand__title--full')
	return {
		markDisplay,
		shortText: short?.textContent?.trim() || '',
		shortVisible: short ? getComputedStyle(short).display !== 'none' : false,
		fullVisible: full ? getComputedStyle(full).display !== 'none' : false,
		finderLabel: document.querySelector('[data-ad-entity-label]')?.textContent || '',
	}
})
report.checks.push({ home })
if (home.markDisplay !== 'none') {
	throw new Error('Hero mark should be hidden on mobile')
}
if (!home.shortVisible || home.fullVisible || home.shortText !== 'СПб МТА') {
	throw new Error('Mobile brand title incorrect: ' + JSON.stringify(home))
}
if (home.finderLabel !== 'Учебная группа') {
	throw new Error('Finder label incorrect: ' + home.finderLabel)
}
await page.click('[data-ad-finder-tab="teachers"]')
await page.waitForTimeout(100)
const teacherLabel = await page.locator('[data-ad-entity-label]').innerText()
if (teacherLabel.trim() !== 'Преподаватель') {
	throw new Error('Teacher label missing: ' + teacherLabel)
}
await shot('home-mobile-390.png')

await page.setViewportSize({ width: 1366, height: 768 })
await page.goto(base + '/', { waitUntil: 'networkidle' })
await shot('home-desktop-1366.png')

await browser.close()
fs.writeFileSync(path.join(outDir, 'visual-report.json'), JSON.stringify(report, null, 2))
console.log('VISUAL-1.6.2 PASS')
