/**
 * Portal interactions: mobile nav, home finder, interactive schedule demo.
 * Progressive enhancement only — no schedule backend.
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

	function formatRuDate(iso) {
		var parts = iso.split('-')
		return parts[2] + '.' + parts[1]
	}

	function periodMap(periods) {
		var map = {}
		periods.forEach(function (p) {
			map[p.pair] = p
		})
		return map
	}

	function statusChip(lesson) {
		if (!lesson || !lesson.status || lesson.status === 'normal') {
			return ''
		}
		var label = lesson.status_label || 'Изменение'
		var cls = 'ad-chip ad-chip--replace'
		if (lesson.status === 'cancel') {
			cls = 'ad-chip ad-chip--cancel'
		} else if (lesson.status === 'practice') {
			cls = 'ad-chip ad-chip--practice'
		}
		return '<span class="' + cls + '">' + escapeHtml(label) + '</span>'
	}

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
	}

	function initMobileNav() {
		var toggle = document.querySelector('[data-ad-nav-toggle]')
		var panel = document.querySelector('[data-ad-mobile-nav]')
		if (!toggle || !panel) {
			return
		}
		panel.setAttribute('aria-hidden', 'true')
		toggle.addEventListener('click', function () {
			var open = panel.classList.toggle('is-open')
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false')
			panel.setAttribute('aria-hidden', open ? 'false' : 'true')
		})
	}

	function entityLabelFor(mode) {
		if (mode === 'teachers') {
			return 'Преподаватель'
		}
		if (mode === 'rooms') {
			return 'Кабинет'
		}
		return 'Учебная группа'
	}

	function setEntityLabel(root, mode) {
		var label = root.querySelector('[data-ad-entity-label]')
		if (label) {
			label.textContent = entityLabelFor(mode)
		}
	}

	function initHomeFinder() {
		var root = document.querySelector('[data-ad-finder]')
		if (!root) {
			return
		}
		var entities = {}
		try {
			entities = JSON.parse(root.getAttribute('data-entities') || '{}')
		} catch (e) {
			entities = {}
		}
		var select = root.querySelector('[data-ad-finder-select]')
		var form = root.querySelector('form')
		var tabs = root.querySelectorAll('[data-ad-finder-tab]')

		function fillSelect(mode) {
			var list = entities[mode] || []
			select.innerHTML = ''
			list.forEach(function (item) {
				var opt = document.createElement('option')
				opt.value = item.id
				opt.textContent = item.label
				select.appendChild(opt)
			})
		}

		function setMode(mode) {
			tabs.forEach(function (tab) {
				var on = tab.getAttribute('data-ad-finder-tab') === mode
				tab.setAttribute('aria-selected', on ? 'true' : 'false')
				tab.classList.toggle('is-active', on)
			})
			root.setAttribute('data-mode', mode)
			setEntityLabel(root, mode)
			fillSelect(mode)
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				setMode(tab.getAttribute('data-ad-finder-tab'))
			})
		})

		if (form) {
			form.addEventListener('submit', function (ev) {
				ev.preventDefault()
				var mode = root.getAttribute('data-mode') || 'groups'
				var entity = select.value
				var url = form.getAttribute('action') || '/raspisanie/'
				window.location.href = url + '?view=' + encodeURIComponent(mode) + '&entity=' + encodeURIComponent(entity)
			})
		}

		setMode(root.getAttribute('data-mode') || 'groups')
	}

	function initScheduleDemo() {
		var root = document.querySelector('[data-ad-schedule]')
		var dataNode = document.getElementById('ad-schedule-data')
		if (!root || !dataNode) {
			return
		}

		var data
		try {
			data = JSON.parse(dataNode.textContent)
		} catch (e) {
			return
		}

		var state = {
			view: data.view || 'groups',
			entity: data.entity || 'demo-101',
			weekIndex: 0,
			dayIndex: 0,
		}

		data.weeks.forEach(function (week, idx) {
			if (week.id === data.week) {
				state.weekIndex = idx
			}
		})

		var periods = periodMap(data.periods || [])
		var tabs = root.querySelectorAll('[data-ad-schedule-tab]')
		var select = root.querySelector('[data-ad-entity-select]')
		var rangeEl = root.querySelector('[data-ad-week-range]')
		var mobileMount = root.querySelector('[data-ad-mobile-schedule]')
		var desktopMount = root.querySelector('[data-ad-desktop-schedule]')
		var noticeEl = root.querySelector('[data-ad-schedule-notice]')

		function currentWeek() {
			return data.weeks[state.weekIndex] || data.weeks[0]
		}

		function fillSelect() {
			var list = (data.entities && data.entities[state.view]) || []
			var exists = false
			select.innerHTML = ''
			list.forEach(function (item) {
				var opt = document.createElement('option')
				opt.value = item.id
				opt.textContent = item.label
				if (item.id === state.entity) {
					exists = true
					opt.selected = true
				}
				select.appendChild(opt)
			})
			if (!exists && list[0]) {
				state.entity = list[0].id
				select.value = state.entity
			}
		}

		function filterLessons(lessons) {
			return (lessons || []).filter(function (lesson) {
				if (state.entity === 'demo-empty') {
					return false
				}
				return !lesson.entities || lesson.entities.indexOf(state.entity) !== -1
			})
		}

		function lessonHtml(lesson) {
			var p = periods[lesson.pair] || { start: '—', end: '—' }
			var cls = 'ad-lesson-card'
			if (lesson.status === 'replace_teacher' || lesson.status === 'replace_room') {
				cls += ' is-replace'
			} else if (lesson.status === 'cancel') {
				cls += ' is-cancel'
			} else if (lesson.status === 'practice') {
				cls += ' is-practice'
			}
			return (
				'<article class="' + cls + '">' +
					'<div class="ad-lesson-card__head">' +
						'<span class="ad-lesson-card__pair">' + escapeHtml(String(lesson.pair)) + ' пара</span>' +
						'<span class="ad-lesson-card__time">' + escapeHtml(p.start + '–' + p.end) + '</span>' +
					'</div>' +
					'<div class="ad-status-line">' + statusChip(lesson) + '</div>' +
					'<h3 class="ad-lesson-card__title">' + escapeHtml(lesson.title) + '</h3>' +
					'<p class="ad-lesson-card__teacher">' + escapeHtml(lesson.teacher) + '</p>' +
					'<span class="ad-lesson-card__room">каб. ' + escapeHtml(lesson.room) + '</span>' +
				'</article>'
			)
		}

		function renderMobile(week) {
			if (!week.published) {
				mobileMount.innerHTML =
					'<div class="ad-unpublished" role="status">' +
						'<h2>Расписание не опубликовано</h2>' +
						'<p>На выбранную неделю расписание ещё не опубликовано.</p>' +
					'</div>'
				return
			}

			var days = week.days || []
			if (state.dayIndex >= days.length) {
				state.dayIndex = 0
			}
			if (week.today) {
				days.forEach(function (day, idx) {
					if (day.date === week.today && state.dayIndex === 0) {
						/* keep explicit selection; initial sync handled below */
					}
				})
			}

			var tabsHtml = '<div class="ad-day-tabs" role="tablist" aria-label="Учебные дни">'
			days.forEach(function (day, idx) {
				var selected = idx === state.dayIndex
				var todayCls = day.date === week.today ? ' is-today' : ''
				tabsHtml +=
					'<button type="button" role="tab" class="' + todayCls.trim() + '" data-ad-day-index="' + idx + '" aria-selected="' + (selected ? 'true' : 'false') + '">' +
						escapeHtml(day.weekday) +
						'<small>' + escapeHtml(formatRuDate(day.date)) + '</small>' +
					'</button>'
			})
			tabsHtml += '</div>'

			var day = days[state.dayIndex] || days[0]
			var lessons = filterLessons(day ? day.lessons : [])
			var body = ''
			if (!day) {
				body = '<div class="ad-alert ad-alert--empty">Нет данных</div>'
			} else if (!lessons.length) {
				body = '<div class="ad-alert ad-alert--empty">Нет занятий</div>'
			} else {
				body = lessons.map(lessonHtml).join('')
			}

			mobileMount.innerHTML =
				tabsHtml +
				'<div class="ad-schedule-panel" role="tabpanel">' +
					'<h2 class="screen-reader-text">' + escapeHtml((day && day.weekday_full) || '') + '</h2>' +
					body +
				'</div>'

			mobileMount.querySelectorAll('[data-ad-day-index]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.dayIndex = parseInt(btn.getAttribute('data-ad-day-index'), 10) || 0
					render()
				})
			})
		}

		function renderDesktop(week) {
			if (!week.published) {
				desktopMount.innerHTML =
					'<div class="ad-unpublished" role="status">' +
						'<h2>Расписание не опубликовано</h2>' +
						'<p>На выбранную неделю расписание ещё не опубликовано.</p>' +
					'</div>'
				return
			}

			var days = week.days || []
			var pairs = (data.periods || []).map(function (p) { return p.pair })

			/* table-layout:fixed + single timed column width → day columns share remainder equally */
			var html = '<div class="ad-week-table-wrap" tabindex="0"><table class="ad-week-table"><colgroup>'
			html += '<col class="ad-time-col" style="width:5.75rem">'
			days.forEach(function () {
				html += '<col class="ad-day-col">'
			})
			html += '</colgroup><thead><tr><th scope="col">Пара</th>'
			days.forEach(function (day) {
				var todayCls = day.date === week.today ? ' is-today' : ''
				html +=
					'<th scope="col" class="' + todayCls.trim() + '">' +
						escapeHtml(day.weekday_full) +
						'<br><span>' + escapeHtml(formatRuDate(day.date) + '.' + day.date.slice(0, 4)) + '</span>' +
					'</th>'
			})
			html += '</tr></thead><tbody>'

			pairs.forEach(function (pair) {
				var p = periods[pair]
				html +=
					'<tr><th scope="row" class="ad-time-col">' +
						escapeHtml(String(pair)) + '<br>' + escapeHtml(p.start + '–' + p.end) +
					'</th>'
				days.forEach(function (day) {
					var lesson = null
					filterLessons(day.lessons).forEach(function (item) {
						if (item.pair === pair) {
							lesson = item
						}
					})
					var tdClass = []
					if (day.date === week.today) {
						tdClass.push('is-today')
					}
					if (lesson && (lesson.status === 'replace_teacher' || lesson.status === 'replace_room')) {
						tdClass.push('is-replace')
					}
					if (lesson && lesson.status === 'cancel') {
						tdClass.push('is-cancel')
					}
					html += '<td class="' + tdClass.join(' ') + '">'
					if (!lesson) {
						html += '<span class="ad-cell-empty">—</span>'
					} else {
						html +=
							'<div class="ad-cell-lesson">' +
								'<div class="ad-cell-lesson__title">' + escapeHtml(lesson.title) + '</div>' +
								'<div class="ad-cell-lesson__teacher">' + escapeHtml(lesson.teacher) + '</div>' +
								'<span class="ad-cell-lesson__room">каб. ' + escapeHtml(lesson.room) + '</span>' +
								statusChip(lesson) +
							'</div>'
					}
					html += '</td>'
				})
				html += '</tr>'
			})

			html += '</tbody></table></div>'
			desktopMount.innerHTML = html
		}

		function syncTodayDay(week) {
			if (!week || !week.days) {
				return
			}
			week.days.forEach(function (day, idx) {
				if (day.date === week.today) {
					state.dayIndex = idx
				}
			})
		}

		function render() {
			var week = currentWeek()
			if (rangeEl) {
				rangeEl.textContent = week.range_label || ''
			}
			if (noticeEl && data.notice) {
				noticeEl.textContent = data.notice
			}
			tabs.forEach(function (tab) {
				var on = tab.getAttribute('data-ad-schedule-tab') === state.view
				tab.setAttribute('aria-selected', on ? 'true' : 'false')
			})
			fillSelect()
			renderMobile(week)
			renderDesktop(week)
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				state.view = tab.getAttribute('data-ad-schedule-tab')
				setEntityLabel(root, state.view)
				fillSelect()
				state.entity = select.value
				render()
			})
		})

		select.addEventListener('change', function () {
			state.entity = select.value
			render()
		})

		root.querySelectorAll('[data-ad-week]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var action = btn.getAttribute('data-ad-week')
				if (action === 'prev') {
					state.weekIndex = Math.max(0, state.weekIndex - 1)
				} else if (action === 'next') {
					state.weekIndex = Math.min(data.weeks.length - 1, state.weekIndex + 1)
				} else {
					state.weekIndex = 0
					syncTodayDay(currentWeek())
				}
				if (action !== 'current') {
					syncTodayDay(currentWeek())
				}
				render()
			})
		})

		setEntityLabel(root, state.view)
		syncTodayDay(currentWeek())
		render()
	}

	ready(function () {
		initMobileNav()
		initHomeFinder()
		initScheduleDemo()
	})
})()
