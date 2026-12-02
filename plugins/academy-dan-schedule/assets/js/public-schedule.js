/**
 * Public schedule renderer for academy-dan-schedule plugin.
 * Filters by stable group_id / teacher_id / room_id for the active view.
 *
 * Phase 2.2 hardening:
 * - Re-entrancy guard around render() (Chrome can fire select "change" while
 *   options are rebuilt, which previously could wipe or thrash the grid).
 * - Event delegation for mobile day tabs (survives innerHTML redraws; better
 *   with touch scrolling containers).
 * - Visible day heading so day switches are obvious even when lessons match.
 * - Preserve weekday index when flipping weeks (do not force "today").
 * - Persist view/entity/day in localStorage for reload continuity.
 */
(function () {
	'use strict'

	var STORAGE_KEY = 'academy_dan_schedule_finder'

	function ready(fn) {
		if (document.readyState !== 'loading') {
			fn()
		} else {
			document.addEventListener('DOMContentLoaded', fn)
		}
	}

	function formatRuDate(iso) {
		var parts = String(iso || '').split('-')
		if (parts.length < 3) {
			return iso || ''
		}
		return parts[2] + '.' + parts[1]
	}

	function periodMap(periods) {
		var map = {}
		;(periods || []).forEach(function (p) {
			map[String(p.pair)] = p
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

	function readStored() {
		try {
			return JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null')
		} catch (e) {
			return null
		}
	}

	function writeStored(mode, entity, dayIndex) {
		try {
			localStorage.setItem(
				STORAGE_KEY,
				JSON.stringify({
					mode: mode,
					entity: String(entity),
					dayIndex: typeof dayIndex === 'number' ? dayIndex : 0,
				})
			)
		} catch (e) {
			/* private mode / quota */
		}
	}

	/**
	 * Keep only lessons belonging to the selected entity in the active view.
	 * Must use stable ids — never a mixed entities[] bag.
	 */
	function filterLessons(lessons, view, entityId) {
		var id = String(entityId || '')
		return (lessons || []).filter(function (lesson) {
			if (view === 'teachers') {
				return String(lesson.teacher_id) === id
			}
			if (view === 'rooms') {
				return String(lesson.room_id) === id
			}
			return String(lesson.group_id) === id
		})
	}

	function lessonLines(lesson, view) {
		if (view === 'teachers') {
			return {
				line1: lesson.group || '—',
				line2: 'каб. ' + (lesson.room || '—'),
			}
		}
		if (view === 'rooms') {
			return {
				line1: lesson.group || '—',
				line2: lesson.teacher || '—',
			}
		}
		return {
			line1: lesson.teacher || '—',
			line2: 'каб. ' + (lesson.room || '—'),
		}
	}

	function lessonHtml(lesson, view, periods) {
		var p = periods[String(lesson.pair)] || { start: '—', end: '—' }
		var lines = lessonLines(lesson, view)
		var cls = 'ad-lesson-card'
		if (lesson.status === 'replace_teacher' || lesson.status === 'replace_room') {
			cls += ' is-replace'
		} else if (lesson.status === 'cancel') {
			cls += ' is-cancel'
		} else if (lesson.status === 'practice') {
			cls += ' is-practice'
		}
		return (
			'<article class="' +
			cls +
			'">' +
			'<div class="ad-lesson-card__head">' +
			'<span class="ad-lesson-card__pair">' +
			escapeHtml(String(lesson.pair)) +
			' пара</span>' +
			'<span class="ad-lesson-card__time">' +
			escapeHtml(p.start + '–' + p.end) +
			'</span>' +
			'</div>' +
			'<div class="ad-status-line">' +
			statusChip(lesson) +
			'</div>' +
			'<h3 class="ad-lesson-card__title">' +
			escapeHtml(lesson.title) +
			'</h3>' +
			'<p class="ad-lesson-card__teacher">' +
			escapeHtml(lines.line1) +
			'</p>' +
			'<span class="ad-lesson-card__room">' +
			escapeHtml(lines.line2) +
			'</span>' +
			'</article>'
		)
	}

	function cellHtml(lesson, view) {
		if (!lesson) {
			return '<span class="ad-cell-empty"></span>'
		}
		var lines = lessonLines(lesson, view)
		return (
			'<div class="ad-cell-lesson">' +
			'<div class="ad-cell-lesson__title">' +
			escapeHtml(lesson.title) +
			'</div>' +
			'<div class="ad-cell-lesson__teacher">' +
			escapeHtml(lines.line1) +
			'</div>' +
			'<span class="ad-cell-lesson__room">' +
			escapeHtml(lines.line2) +
			'</span>' +
			statusChip(lesson) +
			'</div>'
		)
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

		// Theme portal.js also ships a schedule renderer for demo fallback.
		// Mark bound early so the theme path never double-binds handlers.
		root.setAttribute('data-ads-bound', '1')

		var stored = readStored()
		var urlParams = new URLSearchParams(window.location.search || '')
		var urlView = urlParams.get('view')
		var urlEntity = urlParams.get('entity')

		var state = {
			view: urlView || data.view || (stored && stored.mode) || 'groups',
			entity: urlEntity || data.entity || (stored && stored.entity) || '',
			weekIndex: 0,
			dayIndex: stored && typeof stored.dayIndex === 'number' ? stored.dayIndex : 0,
		}

		if (['groups', 'teachers', 'rooms'].indexOf(state.view) === -1) {
			state.view = 'groups'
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
		var rendering = false
		var suppressChange = false
		var dayDelegated = false

		function currentWeek() {
			return data.weeks[state.weekIndex] || data.weeks[0]
		}

		function fillSelect() {
			if (!select) {
				return
			}
			var list = (data.entities && data.entities[state.view]) || []
			var exists = false
			var html = ''
			list.forEach(function (item) {
				var id = String(item.id)
				var selected = id === String(state.entity)
				if (selected) {
					exists = true
				}
				html +=
					'<option value="' +
					escapeHtml(id) +
					'"' +
					(selected ? ' selected' : '') +
					'>' +
					escapeHtml(item.label) +
					'</option>'
			})
			suppressChange = true
			select.innerHTML = html
			if (!exists && list[0]) {
				state.entity = String(list[0].id)
			}
			select.value = String(state.entity)
			// Release on next tick so Chrome's synthetic change (if any) is ignored.
			setTimeout(function () {
				suppressChange = false
			}, 0)
		}

		function filteredForDay(day) {
			return filterLessons(day ? day.lessons : [], state.view, state.entity)
		}

		function lessonForPair(day, pair) {
			var want = String(pair)
			var found = null
			filteredForDay(day).forEach(function (item) {
				if (String(item.pair) === want) {
					found = item
				}
			})
			return found
		}

		function renderMobile(week) {
			if (!mobileMount) {
				return
			}
			if (!week || !week.published) {
				mobileMount.innerHTML =
					'<div class="ad-unpublished" role="status">' +
					'<h2>Расписание не опубликовано</h2>' +
					'<p>На выбранную неделю расписание ещё не опубликовано.</p>' +
					'</div>'
				return
			}

			var days = week.days || []
			if (!days.length) {
				mobileMount.innerHTML = '<div class="ad-alert ad-alert--empty">Нет учебных дней</div>'
				return
			}
			if (state.dayIndex < 0 || state.dayIndex >= days.length) {
				state.dayIndex = 0
			}

			var tabsHtml = '<div class="ad-day-tabs" role="tablist" aria-label="Учебные дни">'
			days.forEach(function (day, idx) {
				var selected = idx === state.dayIndex
				var todayCls = day.date === week.today ? ' is-today' : ''
				tabsHtml +=
					'<button type="button" role="tab" class="' +
					todayCls.trim() +
					'" data-ad-day-index="' +
					idx +
					'" aria-selected="' +
					(selected ? 'true' : 'false') +
					'">' +
					escapeHtml(day.weekday) +
					'<small>' +
					escapeHtml(formatRuDate(day.date)) +
					'</small>' +
					'</button>'
			})
			tabsHtml += '</div>'

			var day = days[state.dayIndex] || days[0]
			var lessons = filteredForDay(day)
			var body = ''
			if (!day) {
				body = '<div class="ad-alert ad-alert--empty">Нет данных</div>'
			} else if (!lessons.length) {
				body = '<div class="ad-alert ad-alert--empty">Нет занятий</div>'
			} else {
				body = lessons
					.map(function (lesson) {
						return lessonHtml(lesson, state.view, periods)
					})
					.join('')
			}

			// Visible day heading (not screen-reader-only) so day switches are obvious
			// even when lesson titles happen to match across days.
			mobileMount.innerHTML =
				tabsHtml +
				'<div class="ad-schedule-panel" role="tabpanel" data-ad-day-panel="' +
				state.dayIndex +
				'">' +
				'<h2 class="ad-day-heading">' +
				escapeHtml((day && day.weekday_full) || '') +
				' <span class="ad-day-heading__date">' +
				escapeHtml(day ? formatRuDate(day.date) : '') +
				'</span></h2>' +
				body +
				'</div>'
		}

		function renderDesktop(week) {
			if (!desktopMount) {
				return
			}
			if (!week || !week.published) {
				desktopMount.innerHTML =
					'<div class="ad-unpublished" role="status">' +
					'<h2>Расписание не опубликовано</h2>' +
					'<p>На выбранную неделю расписание ещё не опубликовано.</p>' +
					'</div>'
				return
			}

			var days = week.days || []
			var pairs = (data.periods || []).map(function (p) {
				return p.pair
			})

			var html = '<div class="ad-week-table-wrap" tabindex="0"><table class="ad-week-table"><colgroup>'
			html += '<col class="ad-time-col" style="width:5.75rem">'
			days.forEach(function () {
				html += '<col class="ad-day-col">'
			})
			html += '</colgroup><thead><tr><th scope="col">Пара</th>'
			days.forEach(function (day) {
				var todayCls = day.date === week.today ? ' is-today' : ''
				html +=
					'<th scope="col" class="' +
					todayCls.trim() +
					'">' +
					escapeHtml(day.weekday_full) +
					'<br><span>' +
					escapeHtml(formatRuDate(day.date) + '.' + String(day.date).slice(0, 4)) +
					'</span>' +
					'</th>'
			})
			html += '</tr></thead><tbody>'

			pairs.forEach(function (pair) {
				var p = periods[String(pair)] || { start: '—', end: '—' }
				html +=
					'<tr><th scope="row" class="ad-time-col">' +
					escapeHtml(String(pair)) +
					'<br>' +
					escapeHtml(p.start + '–' + p.end) +
					'</th>'
				days.forEach(function (day) {
					var lesson = lessonForPair(day, pair)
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
					html += cellHtml(lesson, state.view)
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

		function persist() {
			writeStored(state.view, state.entity, state.dayIndex)
		}

		function render() {
			if (rendering) {
				return
			}
			rendering = true
			try {
				var week = currentWeek()
				if (rangeEl) {
					rangeEl.textContent = (week && week.range_label) || ''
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
				persist()
			} finally {
				rendering = false
			}
		}

		// Delegate day-tab clicks once on the mobile mount (survives redraws).
		if (mobileMount && !dayDelegated) {
			dayDelegated = true
			mobileMount.addEventListener('click', function (ev) {
				var btn = ev.target && ev.target.closest ? ev.target.closest('[data-ad-day-index]') : null
				if (!btn || !mobileMount.contains(btn)) {
					return
				}
				ev.preventDefault()
				var idx = parseInt(btn.getAttribute('data-ad-day-index'), 10)
				if (isNaN(idx)) {
					return
				}
				if (idx === state.dayIndex) {
					return
				}
				state.dayIndex = idx
				render()
			})
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				state.view = tab.getAttribute('data-ad-schedule-tab')
				setEntityLabel(root, state.view)
				fillSelect()
				state.entity = select ? select.value : state.entity
				render()
			})
		})

		if (select) {
			select.addEventListener('change', function () {
				if (suppressChange || rendering) {
					return
				}
				state.entity = select.value
				render()
			})
		}

		root.querySelectorAll('[data-ad-week]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var action = btn.getAttribute('data-ad-week')
				var prevDay = state.dayIndex
				if (action === 'prev') {
					state.weekIndex = Math.max(0, state.weekIndex - 1)
					// Keep the same weekday column when flipping weeks.
					state.dayIndex = prevDay
				} else if (action === 'next') {
					state.weekIndex = Math.min(data.weeks.length - 1, state.weekIndex + 1)
					state.dayIndex = prevDay
				} else {
					// «Сегодня» — jump to published week containing today when possible.
					state.weekIndex = 0
					data.weeks.forEach(function (week, idx) {
						if (week.id === data.week) {
							state.weekIndex = idx
						}
					})
					syncTodayDay(currentWeek())
				}
				var week = currentWeek()
				if (week && week.days && state.dayIndex >= week.days.length) {
					state.dayIndex = Math.max(0, week.days.length - 1)
				}
				render()
			})
		})

		setEntityLabel(root, state.view)
		// Only snap to "today" on first paint when no stored/explicit day.
		if (!(stored && typeof stored.dayIndex === 'number') && !urlEntity) {
			syncTodayDay(currentWeek())
		}
		render()
	}

	ready(function () {
		initScheduleDemo()
	})
})()
