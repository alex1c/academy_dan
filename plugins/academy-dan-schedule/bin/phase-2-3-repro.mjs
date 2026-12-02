/**
 * Phase 2.3 — reproduce BUG-01 / BUG-02 against public HTTPS with system Chrome.
 * Run: node bin/phase-2-3-repro.mjs [baseUrl]
 */
import { createRequire } from 'module'
import fs from 'fs'
import path from 'path'
import { fileURLToPath } from 'url'

const require = createRequire(
	path.join(
		path.dirname(fileURLToPath(import.meta.url)),
		'../../../docs/manuals/package.json'
	)
)
const { chromium } = require('playwright')

const BASE = process.argv[2] || 'https://node.forest-music.ru'
const OUT = path.resolve(
	path.dirname(fileURLToPath(import.meta.url)),
	'../../../docs/evidence/phase-2-3'
)
fs.mkdirSync(OUT, { recursive: true })

const PAGES = ['/', '/raspisanie/', '/zameny/', '/novosti/', '/obyavleniya/', '/kontakty/']

function mainSelector() {
	return (
		document.querySelector('main') ||
		document.querySelector('.academy-shell__main') ||
		document.querySelector('.entry-content') ||
		document.querySelector('.academy-page') ||
		document.body
	)
}

async function captureMain(page) {
	return page.evaluate(() => {
		const main =
			document.querySelector('main') ||
			document.querySelector('.academy-shell__main') ||
			document.querySelector('.entry-content') ||
			document.querySelector('.academy-page') ||
			document.body
		const cs = getComputedStyle(main)
		const rect = main.getBoundingClientRect()
		return {
			tag: main.tagName + '.' + String(main.className || '').slice(0, 100),
			display: cs.display,
			visibility: cs.visibility,
			opacity: cs.opacity,
			height: rect.height,
			width: rect.width,
			childText: (main.innerText || '').trim().slice(0, 160),
			htmlLen: main.innerHTML.length,
			bodyClass: document.body.className,
			hasSchedule: !!document.querySelector('[data-academy-schedule]'),
			loadingLeft: !!document.querySelector('.academy-loading'),
		}
	})
}

async function run() {
	const browser = await chromium.launch({ channel: 'chrome', headless: true })
	const context = await browser.newContext({
		viewport: { width: 1366, height: 768 },
		locale: 'ru-RU',
	})
	const page = await context.newPage()
	const errors = []
	page.on('pageerror', (e) => errors.push(String(e)))
	page.on('console', (m) => {
		if (m.type() === 'error') errors.push('console:' + m.text())
	})

	const visits = []
	let collapse = null
	for (let i = 0; i < 36; i++) {
		const url = BASE + PAGES[i % PAGES.length]
		await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 })
		await page.waitForTimeout(450)
		const state = await captureMain(page)
		visits.push({ i, url, state, errorCount: errors.length })
		const collapsed =
			state.height < 80 ||
			state.display === 'none' ||
			state.visibility === 'hidden' ||
			!state.childText ||
			(state.loadingLeft && state.hasSchedule && state.htmlLen < 800)
		if (collapsed) {
			collapse = { i, url, state, errors: errors.slice() }
			await page.screenshot({
				path: path.join(OUT, 'bug01-collapse-' + i + '.png'),
				fullPage: true,
			})
			fs.writeFileSync(
				path.join(OUT, 'bug01-collapse-' + i + '.json'),
				JSON.stringify(collapse, null, 2)
			)
			console.log('COLLAPSE', i, url, JSON.stringify(state))
			break
		}
		if (i % 6 === 5) {
			await page.goBack().catch(() => {})
			await page.waitForTimeout(250)
			await page.goForward().catch(() => {})
			await page.setViewportSize({
				width: i % 12 === 5 ? 1920 : 1366,
				height: 768,
			})
		}
	}

	fs.writeFileSync(
		path.join(OUT, 'bug01-nav-log.json'),
		JSON.stringify({ visits, errors, collapse }, null, 2)
	)
	console.log(
		'BUG-01',
		collapse ? 'REPRODUCED' : 'NOT REPRODUCED',
		'navs=' + visits.length,
		'errors=' + errors.length
	)

	// BUG-02: mobile day lesson fingerprints (must change by day).
	await page.setViewportSize({ width: 390, height: 844 })
	await page.goto(BASE + '/raspisanie/', { waitUntil: 'networkidle', timeout: 60000 })
	await page.waitForTimeout(600)
	await page.screenshot({
		path: path.join(OUT, 'bug02-before.png'),
		fullPage: true,
	})

	const tabCount = await page.locator('[data-academy-day-index]').count()
	const fingerprints = []
	for (let d = 0; d < tabCount; d++) {
		const tab = page.locator('[data-academy-day-index="' + d + '"]')
		await tab.click({ force: true })
		await page.waitForTimeout(350)
		const fp = await page.evaluate(() => {
			const titles = [
				...document.querySelectorAll(
					'[data-academy-mobile-schedule] .academy-lesson-card__title'
				),
			].map((n) => n.textContent.trim())
			const times = [
				...document.querySelectorAll(
					'[data-academy-mobile-schedule] .academy-lesson-card__time'
				),
			].map((n) => n.textContent.trim())
			const heading = document
				.querySelector('.academy-day-heading')
				?.textContent?.trim()
			const selected = document
				.querySelector('[data-academy-day-index][aria-selected="true"]')
				?.getAttribute('data-academy-day-index')
			const panel = document.querySelector('[data-academy-day-panel]')
			return {
				selected,
				heading,
				titles,
				times,
				panelAttr: panel && panel.getAttribute('data-academy-day-panel'),
				signature: titles.join('|') + '::' + times.join('|'),
			}
		})
		fingerprints.push(fp)
		await page.screenshot({
			path: path.join(OUT, 'bug02-day-' + d + '.png'),
			fullPage: true,
		})
	}

	const unique = new Set(fingerprints.map((f) => f.signature)).size
	fs.writeFileSync(
		path.join(OUT, 'bug02-day-fingerprints.json'),
		JSON.stringify({ tabCount, uniqueSignatures: unique, fingerprints }, null, 2)
	)
	console.log(
		'BUG-02 fingerprints unique=' + unique + '/' + fingerprints.length,
		unique <= 1 && fingerprints.length > 1
			? 'LIKELY_IDENTICAL_LESSONS_OR_SWITCH_FAIL'
			: 'DAYS_DIFFER'
	)

	await browser.close()
}

run().catch((e) => {
	console.error(e)
	process.exit(1)
})
