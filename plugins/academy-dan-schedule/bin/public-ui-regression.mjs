/**
 * Phase 2.3 regression — catches BUG-01 / BUG-02 class failures.
 *
 * Requirements (must fail on the original defects):
 * - Main schedule content is SSR (no "Загрузка…" left in mounts).
 * - Chrome channel soak: ≥30 navigations without main content collapse.
 * - Mobile day taps change REAL lesson titles (not only heading/class).
 * - Day switch works without JavaScript (GET ?day=N).
 * - API / JS failure must not blank SSR content.
 *
 * Usage:
 *   node plugins/academy-dan-schedule/bin/public-ui-regression.mjs
 *   ADS_PUBLIC_URL=http://localhost:3030 node ...
 */
import { createRequire } from 'node:module'
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const require = createRequire(
	path.join(
		path.dirname(fileURLToPath(import.meta.url)),
		'../../../docs/manuals/package.json'
	)
)
const { chromium } = require('playwright')

const BASE = process.env.ADS_PUBLIC_URL || 'http://localhost:3030'
const OUT = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	'../../../docs/evidence/phase-2-3'
)
fs.mkdirSync(OUT, { recursive: true })

let passed = 0
function assert(cond, msg) {
	if (!cond) {
		throw new Error('ASSERT FAIL: ' + msg)
	}
	passed += 1
	console.log('OK:', msg)
}

async function lessonSignature(page) {
	return page.evaluate(() => {
		const visible = [
			...document.querySelectorAll(
				'[data-ad-mobile-schedule] .ad-schedule-panel:not([hidden]) .ad-lesson-card__title'
			),
		]
		const titles = visible.map((n) => n.textContent.trim())
		const heading = document
			.querySelector(
				'[data-ad-mobile-schedule] .ad-schedule-panel:not([hidden]) .ad-day-heading'
			)
			?.textContent?.trim()
		const selected = document
			.querySelector('[data-ad-day-index][aria-selected="true"]')
			?.getAttribute('data-ad-day-index')
		return { selected, heading, titles, signature: titles.join('|') }
	})
}

async function run() {
	const useChrome = process.env.ADS_USE_CHROME !== '0'
	let browser
	try {
		browser = await chromium.launch({
			channel: useChrome ? 'chrome' : undefined,
			headless: true,
		})
	} catch (e) {
		console.warn('Chrome channel unavailable, falling back to Chromium:', e.message)
		browser = await chromium.launch({ headless: true })
	}

	// --- SSR presence + no loading placeholders ---
	{
		const page = await browser.newPage({ viewport: { width: 1366, height: 768 } })
		await page.goto(BASE + '/raspisanie/', { waitUntil: 'domcontentloaded', timeout: 60000 })
		await page.waitForTimeout(800)
		const ssr = await page.locator('[data-ad-schedule]').getAttribute('data-ads-ssr')
		assert(ssr === '1', 'schedule root marked data-ads-ssr')
		const mobile = await page.locator('[data-ad-mobile-schedule]').innerText()
		const desktop = await page.locator('[data-ad-desktop-schedule]').innerText()
		assert(!/Загрузка/.test(mobile), 'mobile mount has no loading placeholder')
		assert(!/Загрузка/.test(desktop), 'desktop mount has no loading placeholder')
		assert(desktop.length > 40, 'desktop SSR has schedule text')
		await page.screenshot({
			path: path.join(OUT, 'after-ssr-desktop.png'),
			fullPage: true,
		})
		await page.close()
	}

	// --- BUG-01 soak: Chrome, 36 navigations, content must not collapse ---
	{
		const pages = [
			'/',
			'/raspisanie/',
			'/zameny/',
			'/novosti/',
			'/obyavleniya/',
			'/kontakty/',
		]
		const page = await browser.newPage({ viewport: { width: 1366, height: 768 } })
		const errors = []
		page.on('pageerror', (e) => errors.push(String(e)))
		let collapse = null
		for (let i = 0; i < 36; i++) {
			const url = BASE + pages[i % pages.length]
			await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 })
			await page.waitForTimeout(350)
			const state = await page.evaluate(() => {
				const main =
					document.querySelector('#ad-main') ||
					document.querySelector('main') ||
					document.querySelector('.entry-content') ||
					document.body
				const cs = getComputedStyle(main)
				const rect = main.getBoundingClientRect()
				return {
					display: cs.display,
					visibility: cs.visibility,
					height: rect.height,
					text: (main.innerText || '').trim().slice(0, 80),
					loading: !!document.querySelector(
						'[data-ad-schedule] .ad-loading'
					),
				}
			})
			const bad =
				state.height < 80 ||
				state.display === 'none' ||
				state.visibility === 'hidden' ||
				!state.text ||
				state.loading
			if (bad) {
				collapse = { i, url, state, errors: errors.slice() }
				await page.screenshot({
					path: path.join(OUT, 'bug01-regression-collapse.png'),
					fullPage: true,
				})
				break
			}
			if (i % 6 === 5) {
				await page.goBack().catch(() => {})
				await page.waitForTimeout(200)
				await page.setViewportSize({
					width: i % 12 === 5 ? 1920 : 1366,
					height: 768,
				})
			}
		}
		fs.writeFileSync(
			path.join(OUT, 'bug01-soak.json'),
			JSON.stringify({ collapse, errors }, null, 2)
		)
		if (collapse) {
			assert(false, 'BUG-01 content collapse after nav #' + collapse.i)
		} else {
			assert(true, 'BUG-01 soak 36 navigations without content collapse')
		}
		assert(errors.length === 0, 'no pageerrors during soak (count=' + errors.length + ')')
		await page.close()
	}

	// --- BUG-02: lesson signatures must change across days ---
	for (const width of [360, 390, 412]) {
		const page = await browser.newPage({
			viewport: { width, height: 844 },
			isMobile: true,
			hasTouch: true,
			userAgent:
				'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
		})
		await page.goto(BASE + '/raspisanie/', {
			waitUntil: 'networkidle',
			timeout: 60000,
		})
		await page.waitForSelector('[data-ad-day-index]', { timeout: 15000 })
		const count = await page.locator('[data-ad-day-index]').count()
		assert(count >= 5, 'mobile day tabs present @' + width)

		const fingerprints = []
		for (let i = 0; i < Math.min(count, 6); i++) {
			await page.locator('[data-ad-day-index]').nth(i).click()
			await page.waitForTimeout(200)
			const fp = await lessonSignature(page)
			fingerprints.push(fp)
			assert(fp.selected === String(i), 'day ' + i + ' selected @' + width)
			assert(
				fp.titles.length > 0,
				'day ' + i + ' shows lesson cards @' + width
			)
		}
		const unique = new Set(fingerprints.map((f) => f.signature))
		fs.writeFileSync(
			path.join(OUT, 'bug02-signatures-' + width + '.json'),
			JSON.stringify({ unique: unique.size, fingerprints }, null, 2)
		)
		assert(
			unique.size >= 2,
			'BUG-02 lesson signatures differ across days @' +
				width +
				' (unique=' +
				unique.size +
				')'
		)
		await page.screenshot({
			path: path.join(OUT, 'after-day-switch-' + width + '.png'),
			fullPage: true,
		})
		await page.close()
	}

	// --- No-JS day navigation via ?ads_day= (never WP-reserved ?day=) ---
	{
		const context = await browser.newContext({
			viewport: { width: 390, height: 844 },
			javaScriptEnabled: false,
		})
		const page = await context.newPage()
		await page.goto(BASE + '/raspisanie/?ads_day=0', {
			waitUntil: 'domcontentloaded',
			timeout: 60000,
		})
		const day0 = await page
			.locator(
				'[data-ad-mobile-schedule] .ad-schedule-panel:not([hidden]) .ad-lesson-card__title'
			)
			.allTextContents()
		await page.goto(BASE + '/raspisanie/?ads_day=2', {
			waitUntil: 'domcontentloaded',
			timeout: 60000,
		})
		const day2 = await page
			.locator(
				'[data-ad-mobile-schedule] .ad-schedule-panel:not([hidden]) .ad-lesson-card__title'
			)
			.allTextContents()
		assert(day0.length > 0, 'no-JS ads_day=0 has lessons')
		assert(day2.length > 0, 'no-JS ads_day=2 has lessons')
		assert(
			day0.join('|') !== day2.join('|'),
			'no-JS ?ads_day= changes lesson titles (SSR)'
		)
		await context.close()
	}

	// --- Filters + week nav still present ---
	{
		const page = await browser.newPage({ viewport: { width: 1366, height: 768 } })
		await page.goto(BASE + '/raspisanie/?view=teachers', {
			waitUntil: 'domcontentloaded',
			timeout: 60000,
		})
		const view = await page.locator('[data-ad-schedule]').getAttribute('data-ad-view')
		assert(view === 'teachers', 'view=teachers SSR attribute')
		const selected = await page
			.locator('[data-ad-schedule-tab="teachers"]')
			.getAttribute('aria-selected')
		assert(selected === 'true', 'teachers tab selected')
		await page.goto(BASE + '/raspisanie/?view=rooms', {
			waitUntil: 'domcontentloaded',
			timeout: 60000,
		})
		assert(
			(await page.locator('[data-ad-schedule]').getAttribute('data-ad-view')) ===
				'rooms',
			'view=rooms SSR'
		)
		await page.close()
	}

	// --- Home finder SSR today not empty ---
	{
		const page = await browser.newPage({ viewport: { width: 1366, height: 768 } })
		await page.goto(BASE + '/', { waitUntil: 'domcontentloaded', timeout: 60000 })
		const today = await page.locator('[data-ad-today-schedule]').innerText()
		assert(today.trim().length > 10, 'home today SSR has content')
		assert(
			!/Выберите группу/.test(today) || /пара/.test(today),
			'home today shows lessons or clear empty state'
		)
		await page.close()
	}

	await browser.close()
	console.log('PUBLIC_UI_REGRESSION_PASS checks=' + passed)
}

run().catch((e) => {
	console.error(e)
	process.exit(1)
})
