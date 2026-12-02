/**
 * Reproduce Phase 2.2 public UI bugs on https://node.forest-music.ru
 */
import { createRequire } from 'node:module'
const require = createRequire('d:/petProject/academy_dan/docs/manuals/package.json')
const { chromium } = require('playwright')
import fs from 'node:fs'
import path from 'node:path'

const BASE = process.env.ADS_PUBLIC_URL || 'https://node.forest-music.ru'
const OUT = path.resolve('d:/petProject/academy_dan/docs/evidence/phase-2-2')
fs.mkdirSync(OUT, { recursive: true })

function dump(label, obj) {
	const p = path.join(OUT, label + '.json')
	fs.writeFileSync(p, JSON.stringify(obj, null, 2))
	console.log('wrote', p)
}

async function inspectDom(page) {
	return page.evaluate(() => {
		const pick = (sel) => {
			const el = document.querySelector(sel)
			if (!el) return null
			const cs = getComputedStyle(el)
			const r = el.getBoundingClientRect()
			return {
				sel,
				tag: el.tagName,
				className: String(el.className).slice(0, 120),
				display: cs.display,
				visibility: cs.visibility,
				opacity: cs.opacity,
				height: cs.height,
				maxHeight: cs.maxHeight,
				overflow: cs.overflow,
				overflowY: cs.overflowY,
				transform: cs.transform,
				position: cs.position,
				rect: { w: r.width, h: r.height, top: r.top },
				childCount: el.children.length,
				textLen: (el.innerText || '').length,
				textHead: (el.innerText || '').slice(0, 160),
			}
		}
		const main = document.querySelector('#ad-main, main, .ad-page, #inner-wrap, .site-content, #content')
		return {
			title: document.title,
			bound: document.querySelector('[data-ad-schedule]')?.getAttribute('data-ads-bound') || null,
			bodyClass: document.body.className,
			mains: [
				'#ad-main',
				'main',
				'.ad-page',
				'.ad-shell',
				'[data-ad-schedule]',
				'[data-ad-mobile-schedule]',
				'[data-ad-desktop-schedule]',
				'[data-ad-today-schedule]',
				'#inner-wrap',
				'#wrapper',
				'.site-container',
				'.content-area',
				'#content',
				'.entry-content',
				'header',
				'footer',
			].map(pick),
			scheduleHtmlLen: document.querySelector('[data-ad-schedule]')?.innerHTML.length || 0,
			dayTabs: document.querySelectorAll('[data-ad-day-index]').length,
			scripts: [...document.scripts]
				.map((s) => s.src)
				.filter((s) => /portal|schedule|kadence|jquery|ads/i.test(s)),
			errors: window.__adsReproErrors || [],
		}
	})
}

async function shotAt(page, name) {
	const file = path.join(OUT, name)
	await page.screenshot({ path: file, fullPage: true })
	console.log('shot', name)
}

async function runViewport(label, viewport, isMobile) {
	const browser = await chromium.launch({ headless: true })
	const ctx = await browser.newContext({
		viewport,
		isMobile: !!isMobile,
		hasTouch: !!isMobile,
		locale: 'ru-RU',
		userAgent: isMobile
			? 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36'
			: undefined,
	})
	const page = await ctx.newPage()
	const logs = []
	await page.addInitScript(() => {
		window.__adsReproErrors = []
		window.addEventListener('error', (e) => {
			window.__adsReproErrors.push({ type: 'error', msg: String(e.message || e.error) })
		})
		window.addEventListener('unhandledrejection', (e) => {
			window.__adsReproErrors.push({ type: 'rejection', msg: String(e.reason) })
		})
	})
	page.on('console', (m) => logs.push({ t: 'console', type: m.type(), text: m.text() }))
	page.on('pageerror', (e) => logs.push({ t: 'pageerror', text: e.message }))
	page.on('response', async (r) => {
		const u = r.url()
		if (/academy-dan|portal\.js|public-schedule|schedule-demo|wp-json/i.test(u)) {
			logs.push({ t: 'resp', status: r.status(), url: u })
		}
	})

	const url = `${BASE}/raspisanie/`
	await page.goto(url, { waitUntil: 'commit', timeout: 60000 })

	const timeline = []
	const marks = [500, 1000, 3000, 5000, 10000]
	const t0 = Date.now()
	for (const ms of marks) {
		const wait = ms - (Date.now() - t0)
		if (wait > 0) await page.waitForTimeout(wait)
		const snap = await inspectDom(page)
		timeline.push({ ms, snap })
		await shotAt(page, `${label}-raspisanie-${ms}ms.png`)
	}

	// Day tab clicks (mobile content area)
	const dayCount = await page.locator('[data-ad-day-index]').count()
	const dayResults = []
	if (dayCount > 0 && isMobile) {
		for (let i = 0; i < Math.min(dayCount, 6); i++) {
			const before = await page.locator('[data-ad-mobile-schedule]').innerText().catch(() => '')
			await page.locator('[data-ad-day-index]').nth(i).click({ force: true })
			await page.waitForTimeout(250)
			const after = await page.locator('[data-ad-mobile-schedule]').innerText().catch(() => '')
			const selected = await page.locator('[data-ad-day-index]').nth(i).getAttribute('aria-selected')
			dayResults.push({
				i,
				selected,
				beforeHead: before.slice(0, 100),
				afterHead: after.slice(0, 100),
				changed: before !== after,
			})
		}
		await shotAt(page, `${label}-raspisanie-after-day-clicks.png`)
	} else if (dayCount > 0) {
		dayResults.push({ note: 'desktop: day tabs present in DOM but hidden via .ad-mobile-only' })
	}

	// Home page quick check
	await page.goto(`${BASE}/`, { waitUntil: 'domcontentloaded', timeout: 60000 })
	await page.waitForTimeout(1000)
	await shotAt(page, `${label}-home-1s.png`)
	await page.waitForTimeout(4000)
	await shotAt(page, `${label}-home-5s.png`)
	const home = await inspectDom(page)

	dump(`${label}-report`, { url: BASE, viewport, isMobile, timeline, dayCount, dayResults, home, logs })
	await browser.close()
}

await runViewport('chrome-desktop-1366', { width: 1366, height: 768 }, false)
await runViewport('chrome-mobile-390', { width: 390, height: 844 }, true)
console.log('done')
