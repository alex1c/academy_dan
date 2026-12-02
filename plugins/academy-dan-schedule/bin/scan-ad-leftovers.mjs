import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..')

function walk(dir, out = []) {
	for (const name of fs.readdirSync(dir)) {
		const p = path.join(dir, name)
		const st = fs.statSync(p)
		if (st.isDirectory()) walk(p, out)
		else if (/\.(php|css|js)$/.test(name)) out.push(p)
	}
	return out
}

const files = [
	...walk(path.join(ROOT, 'themes/academy-dan-child')),
	...walk(path.join(ROOT, 'plugins/academy-dan-schedule/templates')),
	path.join(ROOT, 'plugins/academy-dan-schedule/assets/js/public-schedule.js'),
	path.join(ROOT, 'plugins/academy-dan-schedule/assets/css/public.css'),
	path.join(ROOT, 'plugins/academy-dan-schedule/includes/class-ads-public.php'),
	path.join(ROOT, 'plugins/academy-dan-schedule/bin/public-ui-regression.mjs'),
]

const hits = []
for (const f of files) {
	if (!fs.existsSync(f)) continue
	const lines = fs.readFileSync(f, 'utf8').split(/\n/)
	lines.forEach((line, i) => {
		// Match token ad- that is not already academy-
		if (/(^|[^a-zA-Z0-9_-])ad-/.test(line) && !/academy-ad-/.test(line)) {
			hits.push(path.relative(ROOT, f) + ':' + (i + 1) + ':' + line.trim().slice(0, 140))
		}
	})
}
console.log(hits.length ? hits.join('\n') : 'NO_LEFTOVER_ad-')
console.log('count=' + hits.length)
