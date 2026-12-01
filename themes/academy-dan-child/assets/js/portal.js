/**
 * Minimal portal interactions: mobile nav + schedule demo controls.
 * No framework; progressive enhancement only.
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

	function initMobileNav() {
		var toggle = document.querySelector('[data-ad-nav-toggle]')
		var panel = document.querySelector('[data-ad-mobile-nav]')
		if (!toggle || !panel) {
			return
		}

		toggle.addEventListener('click', function () {
			var open = panel.classList.toggle('is-open')
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false')
		})
	}

	function initScheduleDemo() {
		var root = document.querySelector('[data-ad-schedule]')
		if (!root) {
			return
		}

		var tabs = root.querySelectorAll('[data-ad-schedule-tab]')
		var modeLabel = root.querySelector('[data-ad-schedule-mode]')
		var select = root.querySelector('[data-ad-entity-select]')
		var weekLabel = root.querySelector('[data-ad-week-label]')
		var weekOffset = 0

		function setMode(mode) {
			tabs.forEach(function (tab) {
				var selected = tab.getAttribute('data-ad-schedule-tab') === mode
				tab.setAttribute('aria-selected', selected ? 'true' : 'false')
			})
			if (modeLabel) {
				modeLabel.textContent = mode
			}
			if (select) {
				select.setAttribute('data-mode', mode)
			}
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				setMode(tab.getAttribute('data-ad-schedule-tab'))
			})
		})

		root.querySelectorAll('[data-ad-week]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var action = btn.getAttribute('data-ad-week')
				if (action === 'prev') {
					weekOffset -= 1
				} else if (action === 'next') {
					weekOffset += 1
				} else {
					weekOffset = 0
				}
				if (weekLabel) {
					if (weekOffset === 0) {
						weekLabel.textContent = 'Текущая неделя (демо)'
					} else if (weekOffset > 0) {
						weekLabel.textContent = 'Через ' + weekOffset + ' нед. (демо)'
					} else {
						weekLabel.textContent = Math.abs(weekOffset) + ' нед. назад (демо)'
					}
				}
			})
		})
	}

	ready(function () {
		initMobileNav()
		initScheduleDemo()
	})
})()
