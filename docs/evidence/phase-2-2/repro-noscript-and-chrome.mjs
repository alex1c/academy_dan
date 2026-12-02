import { createRequire } from 'node:module'
const require = createRequire('d:/petProject/academy_dan/docs/manuals/package.json')
const { chromium } = require('playwright')
import fs from 'node:fs'
import path from 'node:path'

const OUT = 'd:/petProject/academy_dan/docs/evidence/phase-2-2'
const BASE = 'https://node.forest-music.ru'

async function main() {
	const browser = await chromium.launch({ headless: true })

	// 1) No JavaScript — should show static shell + JSON payload still in HTML
	const ctxNoJs = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 1366, height: 768 } })
	const p0 = await ctxNoJs.newPage()
	await p0.goto(BASE + '/raspisanie/', { waitUntil: 'load', timeout: 60000 })
	await p0.screenshot({ path: path.join(OUT, 'noscript-raspisanie.png'), fullPage: true })
	const noscript = await p0.evaluate(() => ({
		loading: document.body.innerText.includes('Загрузка'),
		hasJson: !!document.getElementById('ad-schedule-data'),
		mainText: (document.querySelector('#ad-main') || {}).innerText?.slice(0, 200) || '',
	}))
	fs.writeFileSync(path.join(OUT, 'noscript-report.json'), JSON.stringify(noscript, null, 2))
	await ctxNoJs.close()

	// 2) Chrome desktop with poisoned localStorage + slow CPU
	const ctx = await browser.newContext({
		viewport: { width: 1920, height: 1080 },
		locale: 'ru-RU',
		userAgent:
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
	})
	await ctx.addInitScript(() => {
		localStorage.setItem(
			'academy_dan_schedule_finder',
			JSON.stringify({ mode: 'teachers', entity: '999999' })
		)
	})
	const page = await ctx.newPage()
	const errors = []
	page.on('pageerror', (e) => errors.push(e.message))
	await page.goto(BASE + '/raspisanie/', { waitUntil: 'networkidle', timeout: 60000 })
	await page.waitForTimeout(2000)
	await page.screenshot({ path: path.join(OUT, 'chrome-poisoned-storage.png'), fullPage: true })
	const poisoned = await page.evaluate(() => {
		const sel = document.querySelector('[data-ad-entity-select]')
		const desk = document.querySelector('[data-ad-desktop-schedule]')
		return {
			selectValue: sel && sel.value,
			selectText: sel && sel.options[sel.selectedIndex] && sel.options[sel.selectedIndex].text,
			deskText: desk && desk.innerText.slice(0, 200),
			deskEmpty: desk && desk.querySelectorAll('.ad-cell-lesson').length,
		}
	})

	// 3) Home with same storage
	await page.goto(BASE + '/', { waitUntil: 'networkidle', timeout: 60000 })
	await page.waitForTimeout(3000)
	await page.screenshot({ path: path.join(OUT, 'chrome-home-poisoned.png'), fullPage: true })
	const home = await page.evaluate(() => {
		const t = document.querySelector('[data-ad-today-schedule]')
		return { today: t ? t.innerText.slice(0, 240) : null, display: t && getComputedStyle(t).display, height: t && getComputedStyle(t).height }
	})

	// 4) MutationObserver: detect late display/height changes on #ad-main
	await page.goto(BASE + '/raspisanie/', { waitUntil: 'domcontentloaded', timeout: 60000 })
	const mutations = await page.evaluate(async () => {
		const main = document.querySelector('#ad-main')
		const events = []
		const push = (why) => {
			const cs = getComputedStyle(main)
			events.push({
				why,
				t: performance.now(),
				display: cs.display,
				visibility: cs.visibility,
				height: cs.height,
				rectH: main.getBoundingClientRect().height,
				textLen: main.innerText.length,
			})
		}
		push('start')
		const mo = new MutationObserver(() => push('mut'))
		mo.observe(main, { attributes: true, childList: true, subtree: true, attributeFilter: ['style', 'class', 'hidden'] })
		await new Promise((r) => setTimeout(r, 8000))
		mo.disconnect()
		push('end')
		return events.filter((e, i, arr) => i === 0 || i === arr.length - 1 || e.textLen !== arr[i - 1].textLen || e.height !== arr[i - 1].height)
	})

	fs.writeFileSync(
		path.join(OUT, 'chrome-extra-report.json'),
		JSON.stringify({ noscript, poisoned, home, mutations, errors }, null, 2)
	)
	console.log(JSON.stringify({ noscript, poisoned, home, mutationCount: mutations.length, mutations: mutations.slice(0, 15), errors }, null, 2))
	await browser.close()
}

main().catch((e) => {
	console.error(e)
	process.exit(1)
})
