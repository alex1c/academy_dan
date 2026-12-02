/**
 * Phase 2.4 — rename public ad-/ads- DOM prefixes to academy-
 * to avoid EasyList / Adblock Plus false positives.
 */
import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..')

const FILES = [
	'themes/academy-dan-child/assets/css/design-tokens.css',
	'themes/academy-dan-child/assets/css/components.css',
	'themes/academy-dan-child/assets/css/layout.css',
	'themes/academy-dan-child/assets/css/schedule-demo.css',
	'themes/academy-dan-child/assets/js/portal.js',
	'themes/academy-dan-child/header-portal.php',
	'themes/academy-dan-child/footer-portal.php',
	'themes/academy-dan-child/front-page.php',
	'themes/academy-dan-child/page.php',
	'themes/academy-dan-child/single.php',
	'themes/academy-dan-child/index.php',
	'themes/academy-dan-child/404.php',
	'themes/academy-dan-child/page-templates/portal-content.php',
	'themes/academy-dan-child/page-templates/schedule-demo.php',
	'themes/academy-dan-child/template-parts/home-hero.php',
	'themes/academy-dan-child/template-parts/home-quick-access.php',
	'themes/academy-dan-child/template-parts/home-replacements.php',
	'themes/academy-dan-child/template-parts/home-news.php',
	'themes/academy-dan-child/template-parts/schedule-demo.php',
	'themes/academy-dan-child/functions.php',
	'plugins/academy-dan-schedule/templates/public-schedule.php',
	'plugins/academy-dan-schedule/includes/class-ads-public.php',
	'plugins/academy-dan-schedule/assets/js/public-schedule.js',
	'plugins/academy-dan-schedule/assets/css/public.css',
	'plugins/academy-dan-schedule/bin/public-ui-regression.mjs',
	'plugins/academy-dan-schedule/bin/phase-2-3-repro.mjs',
]

function transform(src) {
	let out = src
	// Longest / specific first
	out = out.replace(/data-ads-ssr/g, 'data-academy-ssr')
	out = out.replace(/data-ads-bound/g, 'data-academy-bound')
	out = out.replace(/data-ad-/g, 'data-academy-')
	out = out.replace(/ad-schedule-data/g, 'academy-schedule-data')
	out = out.replace(/--ad-/g, '--academy-')
	out = out.replace(/#ad-/g, '#academy-')
	out = out.replace(/\.ad-/g, '.academy-')
	// class="…ad-…" / class='…ad-…' — rewrite tokens starting with ad-
	out = out.replace(/class=(["'])([^"']*)\1/g, (all, q, classes) => {
		const next = classes.replace(/(^|[\s])ad-/g, '$1academy-')
		return 'class=' + q + next + q
	})
	// id / aria-controls / href="#…"
	out = out.replace(/\bid=(["'])ad-/g, 'id=$1academy-')
	out = out.replace(/\baria-controls=(["'])ad-/g, 'aria-controls=$1academy-')
	out = out.replace(/\bhref=(["'])#ad-/g, 'href=$1#academy-')
	// Quoted class / selector fragments in JS/PHP strings
	out = out.replace(/(['"`])ad-/g, '$1academy-')
	return out
}

let changed = 0
for (const rel of FILES) {
	const abs = path.join(ROOT, rel)
	if (!fs.existsSync(abs)) {
		console.warn('SKIP missing', rel)
		continue
	}
	const before = fs.readFileSync(abs, 'utf8')
	const after = transform(before)
	if (after !== before) {
		fs.writeFileSync(abs, after)
		changed += 1
		console.log('OK', rel)
	} else {
		console.log('--', rel)
	}
}
console.log('files_changed=' + changed)
