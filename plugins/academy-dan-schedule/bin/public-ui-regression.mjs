/**
 * Phase 2.2 regression: schedule must remain visible; mobile day tabs must
 * change the visible day panel (data-ad-day-panel + heading).
 *
 * Usage:
 *   node plugins/academy-dan-schedule/bin/public-ui-regression.mjs
 *   ADS_PUBLIC_URL=http://localhost:3030 node ...
 */
import { createRequire } from 'node:module'
const require = createRequire('d:/petProject/academy_dan/docs/manuals/package.json')
const { chromium } = require('playwright')

const BASE = process.env.ADS_PUBLIC_URL || 'http://localhost:3030'

function assert(cond, msg) {
	if (!cond) {
		throw new Error('ASSERT FAIL: ' + msg)
	}
	console.log('OK:', msg)
}

async function run() {
	const browser = await chromium.launch({ headless: true })

	// Desktop stability: content present at 1s and still at 10s.
	{
		const page = await browser.newPage({ viewport: { width: 1366, height: 768 } })
		await page.goto(BASE + '/raspisanie/', { waitUntil: 'domcontentloaded', timeout: 60000 })
		await page.waitForTimeout(1000)
		const at1 = await page.locator('[data-ad-desktop-schedule]').innerText()
		assert(!/Загрузка/.test(at1), 'desktop not stuck on loading at 1s')
		assert(at1.length > 40, 'desktop has schedule text at 1s')
		await page.waitForTimeout(9000)
		const at10 = await page.locator('[data-ad-desktop-schedule]').innerText()
		assert(at10.length > 40, 'desktop still has schedule text at 10s')
		assert(!/Загрузка/.test(at10), 'desktop not loading at 10s')
		const main = await page.locator('#ad-main').evaluate((el) => {
			const cs = getComputedStyle(el)
			return { display: cs.display, visibility: cs.visibility, h: el.getBoundingClientRect().height }
		})
		assert(main.display !== 'none' && main.visibility !== 'hidden' && main.h > 100, 'main still visible at 10s')
		await page.close()
	}

	// Mobile day switching for several viewports.
	for (const width of [360, 390, 412]) {
		const page = await browser.newPage({
			viewport: { width, height: 844 },
			isMobile: true,
			hasTouch: true,
			userAgent:
				'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
		})
		await page.goto(BASE + '/raspisanie/', { waitUntil: 'networkidle', timeout: 60000 })
		await page.waitForSelector('[data-ad-day-index]', { timeout: 15000 })
		const count = await page.locator('[data-ad-day-index]').count()
		assert(count >= 5, 'mobile day tabs present @' + width)

		const panels = []
		for (let i = 0; i < Math.min(count, 6); i++) {
			await page.locator('[data-ad-day-index]').nth(i).click()
			await page.waitForTimeout(150)
			const panel = await page.locator('[data-ad-day-panel]').getAttribute('data-ad-day-panel')
			const selected = await page.locator('[data-ad-day-index]').nth(i).getAttribute('aria-selected')
			const heading = await page.locator('.ad-day-heading').innerText()
			panels.push({ i, panel, selected, heading })
			assert(selected === 'true', 'day ' + i + ' selected @' + width)
			assert(String(panel) === String(i), 'day panel attribute follows click @' + width + ' day ' + i)
			assert(heading.trim().length > 0, 'visible day heading @' + width + ' day ' + i)
		}
		const uniqueHeadings = new Set(panels.map((p) => p.heading))
		assert(uniqueHeadings.size >= 2, 'day headings differ across days @' + width)
		await page.close()
	}

	await browser.close()
	console.log('PUBLIC_UI_REGRESSION_PASS')
}

run().catch((e) => {
	console.error(e)
	process.exit(1)
})
