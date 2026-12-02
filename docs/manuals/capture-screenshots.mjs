/**
 * Capture real portal screenshots for Phase 2.1 manuals.
 * Read-only against the owner draft week — no schedule mutations.
 * Login uses the local demo dispatcher account only.
 */
import { chromium } from 'playwright'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import fs from 'node:fs'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const OUT = path.join(__dirname, 'images')
const BASE = process.env.ADS_PORTAL_URL || 'http://localhost:3030'
const USER = process.env.ADS_DEMO_USER || 'dispatcher_demo'
// Never commit a real password default — require ADS_DEMO_PASS from the environment.
const PASS = process.env.ADS_DEMO_PASS || ''

fs.mkdirSync(OUT, { recursive: true })

if (!PASS) {
	console.error('Set ADS_DEMO_PASS (and optionally ADS_DEMO_USER / ADS_PORTAL_URL) before capturing admin screenshots.')
	process.exit(1)
}

/** Draw numbered callouts on the page before screenshot. */
async function annotate(page, items) {
	await page.evaluate((marks) => {
		document.querySelectorAll('[data-ads-manual-mark]').forEach((el) => el.remove())
		const style = document.createElement('style')
		style.setAttribute('data-ads-manual-mark', '1')
		style.textContent = `
			.ads-manual-badge {
				position: absolute; z-index: 99999;
				width: 28px; height: 28px; border-radius: 50%;
				background: #102C49; color: #fff; font: 700 14px/28px system-ui,sans-serif;
				text-align: center; box-shadow: 0 0 0 3px #fff, 0 2px 8px rgba(0,0,0,.35);
				pointer-events: none;
			}
			.ads-manual-frame {
				position: absolute; z-index: 99998; pointer-events: none;
				border: 3px solid #C5A367; border-radius: 8px;
				box-shadow: 0 0 0 2px rgba(255,255,255,.9);
			}
		`
		document.head.appendChild(style)
		for (const m of marks) {
			const el = document.querySelector(m.sel)
			if (!el) continue
			const r = el.getBoundingClientRect()
			if (r.width < 2 || r.height < 2) continue
			if (m.frame) {
				const frame = document.createElement('div')
				frame.className = 'ads-manual-frame'
				frame.setAttribute('data-ads-manual-mark', '1')
				frame.style.left = `${window.scrollX + r.left - 6}px`
				frame.style.top = `${window.scrollY + r.top - 6}px`
				frame.style.width = `${r.width + 12}px`
				frame.style.height = `${r.height + 12}px`
				document.body.appendChild(frame)
			}
			if (m.n) {
				const badge = document.createElement('div')
				badge.className = 'ads-manual-badge'
				badge.setAttribute('data-ads-manual-mark', '1')
				badge.textContent = String(m.n)
				const ox = m.ox ?? -10
				const oy = m.oy ?? -10
				badge.style.left = `${window.scrollX + r.left + ox}px`
				badge.style.top = `${window.scrollY + r.top + oy}px`
				document.body.appendChild(badge)
			}
		}
	}, items)
}

async function shot(page, name) {
	const file = path.join(OUT, name)
	await page.screenshot({ path: file, fullPage: false })
	console.log('wrote', name)
}

async function main() {
	const browser = await chromium.launch({ headless: true })
	const desktop = await browser.newContext({
		viewport: { width: 1440, height: 900 },
		locale: 'ru-RU',
	})
	const mobile = await browser.newContext({
		viewport: { width: 390, height: 844 },
		isMobile: true,
		hasTouch: true,
		locale: 'ru-RU',
	})

	const d = await desktop.newPage()
	const m = await mobile.newPage()

	// --- Public desktop ---
	await d.goto(`${BASE}/`, { waitUntil: 'networkidle' })
	await d.waitForTimeout(1000)
	await annotate(d, [
		{ sel: '[data-ad-home-today], .ad-home-today, .ads-home-today', n: 1, frame: true },
		{ sel: 'a[href*="raspisanie"]', n: 2 },
	])
	await shot(d, '01-home-desktop.png')

	await d.goto(`${BASE}/raspisanie/`, { waitUntil: 'networkidle' })
	await d.waitForTimeout(1500)
	await annotate(d, [
		{ sel: '[data-ad-schedule-tab="groups"]', n: 1, frame: true },
		{ sel: '[data-ad-schedule-tab="teachers"]', n: 2 },
		{ sel: '[data-ad-schedule-tab="rooms"]', n: 3 },
		{ sel: '[data-ad-week-range], .ad-week-nav, [data-ad-week]', n: 4, frame: true },
	])
	await shot(d, '02-schedule-groups.png')

	const select = d.locator('[data-ad-entity-select]')
	if (await select.count()) {
		const options = await select.locator('option').all()
		if (options.length > 1) {
			const val = await options[1].getAttribute('value')
			if (val) await select.selectOption(val)
		}
		await d.waitForTimeout(500)
		await annotate(d, [
			{ sel: '[data-ad-desktop-schedule], [data-ad-mobile-schedule]', n: 1, frame: true },
		])
		await shot(d, '03-schedule-group-selected.png')
	}

	const teacherTab = d.locator('[data-ad-schedule-tab="teachers"]')
	if (await teacherTab.count()) {
		await teacherTab.click()
		await d.waitForTimeout(600)
		await shot(d, '04-schedule-teacher.png')
	}

	const roomTab = d.locator('[data-ad-schedule-tab="rooms"]')
	if (await roomTab.count()) {
		await roomTab.click()
		await d.waitForTimeout(600)
		await shot(d, '05-schedule-room.png')
	}

	await d.goto(`${BASE}/zameny/`, { waitUntil: 'networkidle' })
	await d.waitForTimeout(1000)
	await annotate(d, [
		{ sel: 'main, #ad-main, .ad-page', n: 1, frame: true },
	])
	await shot(d, '06-replacements-public.png')

	await d.goto(`${BASE}/pomoshch/`, { waitUntil: 'networkidle' })
	await d.waitForTimeout(800)
	await shot(d, '07-help-page.png')

	// --- Public mobile ---
	await m.goto(`${BASE}/`, { waitUntil: 'networkidle' })
	await m.waitForTimeout(1000)
	await shot(m, '08-home-mobile.png')
	await m.goto(`${BASE}/raspisanie/`, { waitUntil: 'networkidle' })
	await m.waitForTimeout(1200)
	await shot(m, '09-schedule-mobile.png')

	// --- Admin login (password masked on screenshot) ---
	await d.goto(`${BASE}/wp-login.php`, { waitUntil: 'networkidle' })
	await d.fill('#user_login', USER)
	await d.fill('#user_pass', 'placeholder-hidden')
	await d.evaluate(() => {
		const p = document.querySelector('#user_pass')
		if (p) {
			p.setAttribute('type', 'password')
			p.value = '••••••••••••'
		}
	})
	await annotate(d, [
		{ sel: '#user_login', n: 1, frame: true },
		{ sel: '#user_pass', n: 2, frame: true },
		{ sel: '#wp-submit', n: 3 },
	])
	await shot(d, '10-login.png')

	await d.fill('#user_pass', PASS)
	await d.click('#wp-submit')
	await d.waitForLoadState('networkidle')
	await d.waitForTimeout(1000)

	await d.goto(`${BASE}/wp-admin/admin.php?page=ads-schedule`, { waitUntil: 'networkidle' })
	await d.waitForTimeout(1800)
	await annotate(d, [
		{ sel: '#adminmenu', n: 1, frame: true },
		{ sel: '#ads-app, .ads-wrap', n: 2, frame: true },
	])
	await shot(d, '11-admin-editor.png')

	const menuPages = [
		['ads-teachers', '12-directories.png'],
		['ads-periods', '13-periods.png'],
		['ads-calendar', '14-calendar.png'],
		['ads-availability', '15-availability.png'],
		['ads-replacements', '16-replacements-desk.png'],
		['ads-history', '17-history.png'],
		['ads-help', '18-instructions.png'],
	]
	for (const [page, file] of menuPages) {
		await d.goto(`${BASE}/wp-admin/admin.php?page=${page}`, { waitUntil: 'networkidle' })
		await d.waitForTimeout(1200)
		await shot(d, file)
	}

	await browser.close()
	console.log('Done. Images in', OUT)
}

main().catch((err) => {
	console.error(err)
	process.exit(1)
})
