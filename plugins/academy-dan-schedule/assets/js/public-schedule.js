/**
 * Public schedule — progressive enhancement only (Phase 2.3).
 *
 * Server already rendered the full schedule HTML. This script must NEVER wipe
 * mobile/desktop mounts with "Загрузка…" or rebuild the whole grid. It only:
 * - toggles pre-rendered day panels (optional, avoids full reload);
 * - submits the entity form on change;
 * - keeps URL in sync via history.replaceState when day tabs are intercepted.
 *
 * Without JavaScript, GET links/forms still work.
 */
(function () {
	'use strict'

	function ready(fn) {
		if (document.readyState !== 'loading') {
			fn()
		} else {
			document.addEventListener('DOMContentLoaded', fn)
		}
	}

	function activateDay(root, dayIndex, href) {
		var idx = String(dayIndex)
		var tabs = root.querySelectorAll('[data-academy-day-index]')
		var panels = root.querySelectorAll('[data-academy-day-panel]')
		if (!panels.length) {
			return false
		}
		tabs.forEach(function (tab) {
			var on = tab.getAttribute('data-academy-day-index') === idx
			tab.setAttribute('aria-selected', on ? 'true' : 'false')
		})
		panels.forEach(function (panel) {
			var on = panel.getAttribute('data-academy-day-panel') === idx
			if (on) {
				panel.removeAttribute('hidden')
			} else {
				panel.setAttribute('hidden', 'hidden')
			}
		})
		root.setAttribute('data-academy-day', idx)
		if (href && window.history && window.history.replaceState) {
			try {
				window.history.replaceState(null, '', href)
			} catch (e) {
				/* ignore quota / security */
			}
		}
		return true
	}

	function initSsrSchedule() {
		var root = document.querySelector('[data-academy-schedule][data-academy-ssr]')
		if (!root) {
			return
		}
		// Theme portal.js skips when data-academy-bound is set (template sets it).
		root.setAttribute('data-academy-bound', '1')

		// Day tabs: prefer in-place panel toggle; fall back to full navigation.
		root.addEventListener('click', function (ev) {
			var tab = ev.target && ev.target.closest ? ev.target.closest('[data-academy-day-index]') : null
			if (!tab || !root.contains(tab)) {
				return
			}
			var idx = parseInt(tab.getAttribute('data-academy-day-index'), 10)
			if (isNaN(idx)) {
				return
			}
			var href = tab.getAttribute('href') || ''
			if (activateDay(root, idx, href)) {
				ev.preventDefault()
			}
		})

		// Entity select: full GET submit (server re-render). No client filter.
		var form = root.querySelector('.academy-schedule-entity-form')
		var select = root.querySelector('[data-academy-entity-select]')
		if (form && select) {
			select.addEventListener('change', function () {
				form.submit()
			})
		}
	}

	ready(initSsrSchedule)
})()
