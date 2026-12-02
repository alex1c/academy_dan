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
		var cls = 'academy-chip academy-chip--replace'
		if (lesson.status === 'cancel') {
			cls = 'academy-chip academy-chip--cancel'
		} else if (lesson.status === 'practice') {
			cls = 'academy-chip academy-chip--practice'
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
		var toggle = document.querySelector('[data-academy-nav-toggle]')
		var panel = document.querySelector('[data-academy-mobile-nav]')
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
		var label = root.querySelector('[data-academy-entity-label]')
		if (label) {
			label.textContent = entityLabelFor(mode)
		}
	}

	var STORAGE_KEY = 'academy_dan_schedule_finder'

	function readStoredFinder() {
		try {
			return JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null')
		} catch (e) {
			return null
		}
	}

	function writeStoredFinder(mode, entity) {
		try {
			localStorage.setItem(
				STORAGE_KEY,
				JSON.stringify({ mode: mode, entity: String(entity) })
			)
		} catch (e) {
			/* ignore quota / private mode */
		}
	}

	function filterLessonsByView(lessons, view, entityId) {
		var id = String(entityId || '')
		return (lessons || []).filter(function (lesson) {
			if (view === 'teachers') {
				return String(lesson.teacher_id || '') === id ||
					(lesson.entities && !lesson.teacher_id && lesson.entities[1] === id)
			}
			if (view === 'rooms') {
				return String(lesson.room_id || '') === id ||
					(lesson.entities && !lesson.room_id && lesson.entities[2] === id)
			}
			return String(lesson.group_id || '') === id ||
				(lesson.entities && !lesson.group_id && lesson.entities[0] === id)
		})
	}

	function lessonLinesForView(lesson, view) {
		if (view === 'teachers') {
			return { line1: lesson.group || '—', line2: 'каб. ' + (lesson.room || '—') }
		}
		if (view === 'rooms') {
			return { line1: lesson.group || '—', line2: lesson.teacher || '—' }
		}
		return { line1: lesson.teacher || '—', line2: 'каб. ' + (lesson.room || '—') }
	}

	function initHomeFinder() {
		var root = document.querySelector('[data-academy-finder]')
		if (!root) {
			return
		}
		var entities = {}
		try {
			entities = JSON.parse(root.getAttribute('data-entities') || '{}')
		} catch (e) {
			entities = {}
		}
		var select = root.querySelector('[data-academy-finder-select]')
		var form = root.querySelector('form')
		var tabs = root.querySelectorAll('[data-academy-finder-tab]')
		var todayHost = root.querySelector('[data-academy-today-schedule]')
		var scheduleUrl = root.getAttribute('data-schedule-api') || ''
		var weekBtn = root.querySelector('[data-academy-week-link]')
		var cachedWeeks = null
		var cachedPeriods = null

		var suppressFinderChange = false

		function fillSelect(mode, preferred) {
			var list = entities[mode] || []
			var html = ''
			list.forEach(function (item) {
				var id = String(item.id)
				var selected = preferred && id === String(preferred)
				html +=
					'<option value="' +
					id.replace(/"/g, '&quot;') +
					'"' +
					(selected ? ' selected' : '') +
					'>' +
					String(item.label) +
					'</option>'
			})
			// Rebuild via html string + suppress change: Chrome may emit "change"
			// when the selected <option> is destroyed mid-update.
			suppressFinderChange = true
			select.innerHTML = html
			if (preferred) {
				select.value = String(preferred)
			}
			setTimeout(function () {
				suppressFinderChange = false
			}, 0)
		}

		function weekLinkHref(mode, entity) {
			var url = (form && form.getAttribute('action')) || '/raspisanie/'
			return url + '?view=' + encodeURIComponent(mode) + '&entity=' + encodeURIComponent(entity)
		}

		function renderToday(mode, entity) {
			if (!todayHost) {
				return
			}
			if (!cachedWeeks || !cachedWeeks.length) {
				// Phase 2.3: never wipe server-rendered «today» when REST fails / is slow.
				if (
					todayHost.getAttribute('data-academy-today-ssr') === '1' &&
					todayHost.innerHTML.trim().length > 0
				) {
					return
				}
				todayHost.innerHTML =
					'<div class="academy-alert academy-alert--empty" role="status">Опубликованное расписание пока отсутствует.</div>'
				return
			}
			var today = cachedWeeks[0].today
			var week = null
			cachedWeeks.forEach(function (w) {
				if (w.start <= today && w.end >= today) {
					week = w
				}
			})
			if (!week) {
				week = cachedWeeks[0]
			}
			var day = null
			;(week.days || []).forEach(function (d) {
				if (d.date === today) {
					day = d
				}
			})
			var periods = {}
			;(cachedPeriods || []).forEach(function (p) {
				periods[p.pair] = p
			})
			if (!day) {
				todayHost.innerHTML =
					'<div class="academy-alert academy-alert--empty" role="status">Сегодня неучебный день или нет опубликованного дня.</div>'
				return
			}
			var lessons = filterLessonsByView(day.lessons, mode, entity).slice().sort(function (a, b) {
				return (a.pair || 0) - (b.pair || 0)
			})
			if (!lessons.length) {
				todayHost.innerHTML =
					'<div class="academy-alert academy-alert--empty" role="status">На сегодня занятий нет.</div>'
				return
			}
			var html = '<ul class="academy-today-list">'
			lessons.forEach(function (lesson) {
				var p = periods[lesson.pair] || { start: '—', end: '—' }
				var lines = lessonLinesForView(lesson, mode)
				html +=
					'<li class="academy-today-item">' +
					'<div class="academy-today-item__time">' +
					escapeHtml(String(lesson.pair)) +
					' пара · ' +
					escapeHtml(p.start + '–' + p.end) +
					'</div>' +
					'<div class="academy-today-item__title">' +
					escapeHtml(lesson.title || '—') +
					'</div>' +
					'<div class="academy-today-item__meta">' +
					escapeHtml(lines.line1) +
					' · ' +
					escapeHtml(lines.line2) +
					'</div>' +
					'</li>'
			})
			html += '</ul>'
			todayHost.innerHTML = html
		}

		function refreshToday() {
			var mode = root.getAttribute('data-mode') || 'groups'
			var entity = select.value
			writeStoredFinder(mode, entity)
			if (weekBtn) {
				weekBtn.setAttribute('href', weekLinkHref(mode, entity))
			}
			renderToday(mode, entity)
		}

		function setMode(mode, preferredEntity) {
			tabs.forEach(function (tab) {
				var on = tab.getAttribute('data-academy-finder-tab') === mode
				tab.setAttribute('aria-selected', on ? 'true' : 'false')
				tab.classList.toggle('is-active', on)
			})
			root.setAttribute('data-mode', mode)
			var viewInput = root.querySelector('[data-academy-finder-view]')
			if (viewInput) {
				viewInput.value = mode
			}
			setEntityLabel(root, mode)
			fillSelect(mode, preferredEntity)
			refreshToday()
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				setMode(tab.getAttribute('data-academy-finder-tab'))
			})
		})
		select.addEventListener('change', function () {
			if (suppressFinderChange) {
				return
			}
			refreshToday()
		})

		if (form) {
			form.addEventListener('submit', function (ev) {
				ev.preventDefault()
				var mode = root.getAttribute('data-mode') || 'groups'
				var entity = select.value
				writeStoredFinder(mode, entity)
				window.location.href = weekLinkHref(mode, entity)
			})
		}

		var stored = readStoredFinder()
		var initialMode = (stored && stored.mode) || root.getAttribute('data-mode') || 'groups'
		var initialEntity = stored && stored.entity ? stored.entity : ''

		function boot() {
			setMode(initialMode, initialEntity)
		}

		if (scheduleUrl) {
			fetch(scheduleUrl, { credentials: 'same-origin' })
				.then(function (res) {
					return res.json()
				})
				.then(function (payload) {
					cachedWeeks = payload.weeks || []
					cachedPeriods = payload.periods || []
					boot()
				})
				.catch(function () {
					boot()
				})
		} else {
			boot()
		}
	}

	function initScheduleDemo() {
		var root = document.querySelector('[data-academy-schedule]')
		var dataNode = document.getElementById('academy-schedule-data')
		if (!root || !dataNode) {
			return
		}
		// Plugin SSR / already-bound schedule: never rebuild mounts (BUG-01 hardening).
		if (
			root.getAttribute('data-academy-bound') === '1' ||
			root.getAttribute('data-academy-ssr') === '1'
		) {
			return
		}

		var data
		try {
			data = JSON.parse(dataNode.textContent)
		} catch (e) {
			return
		}
		// Plugin shortcode owns live published data.
		if (data.source === 'academy-dan-schedule') {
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
		var tabs = root.querySelectorAll('[data-academy-schedule-tab]')
		var select = root.querySelector('[data-academy-entity-select]')
		var rangeEl = root.querySelector('[data-academy-week-range]')
		var mobileMount = root.querySelector('[data-academy-mobile-schedule]')
		var desktopMount = root.querySelector('[data-academy-desktop-schedule]')
		var noticeEl = root.querySelector('[data-academy-schedule-notice]')

		function currentWeek() {
			return data.weeks[state.weekIndex] || data.weeks[0]
		}

		var suppressScheduleChange = false
		function fillSelect() {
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
					id.replace(/"/g, '&quot;') +
					'"' +
					(selected ? ' selected' : '') +
					'>' +
					String(item.label) +
					'</option>'
			})
			suppressScheduleChange = true
			select.innerHTML = html
			if (!exists && list[0]) {
				state.entity = String(list[0].id)
			}
			select.value = String(state.entity)
			setTimeout(function () {
				suppressScheduleChange = false
			}, 0)
		}

		function filterLessons(lessons) {
			if (state.entity === 'demo-empty') {
				return []
			}
			return filterLessonsByView(lessons, state.view, state.entity)
		}

		function lessonHtml(lesson) {
			var p = periods[lesson.pair] || { start: '—', end: '—' }
			var lines = lessonLinesForView(lesson, state.view)
			var cls = 'academy-lesson-card'
			if (lesson.status === 'replace_teacher' || lesson.status === 'replace_room') {
				cls += ' is-replace'
			} else if (lesson.status === 'cancel') {
				cls += ' is-cancel'
			} else if (lesson.status === 'practice') {
				cls += ' is-practice'
			}
			return (
				'<article class="' + cls + '">' +
					'<div class="academy-lesson-card__head">' +
						'<span class="academy-lesson-card__pair">' + escapeHtml(String(lesson.pair)) + ' пара</span>' +
						'<span class="academy-lesson-card__time">' + escapeHtml(p.start + '–' + p.end) + '</span>' +
					'</div>' +
					'<div class="academy-status-line">' + statusChip(lesson) + '</div>' +
					'<h3 class="academy-lesson-card__title">' + escapeHtml(lesson.title) + '</h3>' +
					'<p class="academy-lesson-card__teacher">' + escapeHtml(lines.line1) + '</p>' +
					'<span class="academy-lesson-card__room">' + escapeHtml(lines.line2) + '</span>' +
				'</article>'
			)
		}

		function renderMobile(week) {
			if (!week.published) {
				mobileMount.innerHTML =
					'<div class="academy-unpublished" role="status">' +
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

			var tabsHtml = '<div class="academy-day-tabs" role="tablist" aria-label="Учебные дни">'
			days.forEach(function (day, idx) {
				var selected = idx === state.dayIndex
				var todayCls = day.date === week.today ? ' is-today' : ''
				tabsHtml +=
					'<button type="button" role="tab" class="' + todayCls.trim() + '" data-academy-day-index="' + idx + '" aria-selected="' + (selected ? 'true' : 'false') + '">' +
						escapeHtml(day.weekday) +
						'<small>' + escapeHtml(formatRuDate(day.date)) + '</small>' +
					'</button>'
			})
			tabsHtml += '</div>'

			var day = days[state.dayIndex] || days[0]
			var lessons = filterLessons(day ? day.lessons : [])
			var body = ''
			if (!day) {
				body = '<div class="academy-alert academy-alert--empty">Нет данных</div>'
			} else if (!lessons.length) {
				body = '<div class="academy-alert academy-alert--empty">Нет занятий</div>'
			} else {
				body = lessons.map(lessonHtml).join('')
			}

			mobileMount.innerHTML =
				tabsHtml +
				'<div class="academy-schedule-panel" role="tabpanel" data-academy-day-panel="' +
				state.dayIndex +
				'">' +
					'<h2 class="academy-day-heading">' +
					escapeHtml((day && day.weekday_full) || '') +
					' <span class="academy-day-heading__date">' +
					escapeHtml(day ? formatRuDate(day.date) : '') +
					'</span></h2>' +
					body +
				'</div>'
		}

		// Delegate once — survives innerHTML redraws (mobile day tabs).
		if (!mobileMount.getAttribute('data-academy-day-delegated')) {
			mobileMount.setAttribute('data-academy-day-delegated', '1')
			mobileMount.addEventListener('click', function (ev) {
				var btn = ev.target && ev.target.closest ? ev.target.closest('[data-academy-day-index]') : null
				if (!btn || !mobileMount.contains(btn)) {
					return
				}
				ev.preventDefault()
				var idx = parseInt(btn.getAttribute('data-academy-day-index'), 10)
				if (isNaN(idx) || idx === state.dayIndex) {
					return
				}
				state.dayIndex = idx
				render()
			})
		}

		function renderDesktop(week) {
			if (!week.published) {
				desktopMount.innerHTML =
					'<div class="academy-unpublished" role="status">' +
						'<h2>Расписание не опубликовано</h2>' +
						'<p>На выбранную неделю расписание ещё не опубликовано.</p>' +
					'</div>'
				return
			}

			var days = week.days || []
			var pairs = (data.periods || []).map(function (p) { return p.pair })

			/* table-layout:fixed + single timed column width → day columns share remainder equally */
			var html = '<div class="academy-week-table-wrap" tabindex="0"><table class="academy-week-table"><colgroup>'
			html += '<col class="academy-time-col" style="width:5.75rem">'
			days.forEach(function () {
				html += '<col class="academy-day-col">'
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
					'<tr><th scope="row" class="academy-time-col">' +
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
						html += '<span class="academy-cell-empty"></span>'
					} else {
						html +=
							'<div class="academy-cell-lesson">' +
								'<div class="academy-cell-lesson__title">' + escapeHtml(lesson.title) + '</div>' +
								'<div class="academy-cell-lesson__teacher">' + escapeHtml(lessonLinesForView(lesson, state.view).line1) + '</div>' +
								'<span class="academy-cell-lesson__room">' + escapeHtml(lessonLinesForView(lesson, state.view).line2) + '</span>' +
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
				var on = tab.getAttribute('data-academy-schedule-tab') === state.view
				tab.setAttribute('aria-selected', on ? 'true' : 'false')
			})
			fillSelect()
			renderMobile(week)
			renderDesktop(week)
		}

		tabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				state.view = tab.getAttribute('data-academy-schedule-tab')
				setEntityLabel(root, state.view)
				fillSelect()
				state.entity = select.value
				render()
			})
		})

		select.addEventListener('change', function () {
			if (suppressScheduleChange) {
				return
			}
			state.entity = select.value
			render()
		})

		root.querySelectorAll('[data-academy-week]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var action = btn.getAttribute('data-academy-week')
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
