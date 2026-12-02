/**
 * Academy Dan Schedule — admin UI (Russian).
 * Day matrix editor: rows = groups, columns = periods.
 */
(function () {
	'use strict'

	var cfg = window.ADS_ADMIN || {}
	var state = {
		boot: null,
		weekId: null,
		dayIndex: 0,
		revision: null,
		matrix: null,
		drawer: null,
	}

	function el(tag, attrs, html) {
		var node = document.createElement(tag)
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				if (k === 'className') node.className = attrs[k]
				else if (k === 'dataset') {
					Object.keys(attrs.dataset).forEach(function (d) {
						node.dataset[d] = attrs.dataset[d]
					})
				} else if (k.slice(0, 2) === 'on') {
					node.addEventListener(k.slice(2).toLowerCase(), attrs[k])
				} else {
					node.setAttribute(k, attrs[k])
				}
			})
		}
		if (html != null) node.innerHTML = html
		return node
	}

	function api(path, opts) {
		opts = opts || {}
		return fetch(cfg.root + path, {
			method: opts.method || 'GET',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce,
			},
			credentials: 'same-origin',
			body: opts.body ? JSON.stringify(opts.body) : undefined,
		}).then(function (res) {
			return res.json().then(function (data) {
				if (!res.ok) {
					var err = new Error((data && data.message) || 'Ошибка запроса')
					err.status = res.status
					err.data = data
					throw err
				}
				return data
			})
		})
	}

	function mount() {
		return document.getElementById('ads-app')
	}

	function panel() {
		var wrap = document.querySelector('.ads-wrap')
		return wrap ? wrap.getAttribute('data-ads-panel') : ''
	}

	function statusBox(root, text, kind) {
		var box = root.querySelector('[data-ads-status]')
		if (!box) {
			box = el('div', { className: 'ads-status', 'data-ads-status': '1' })
			root.prepend(box)
		}
		box.className = 'ads-status' + (kind ? ' is-' + kind : '')
		box.textContent = text
	}

	function optionList(items, valueKey, labelKey, selected) {
		return items
			.map(function (item) {
				var v = String(item[valueKey])
				var sel = String(selected) === v ? ' selected' : ''
				return '<option value="' + v + '"' + sel + '>' + escapeHtml(item[labelKey]) + '</option>'
			})
			.join('')
	}

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
	}

	function dayName(i) {
		return ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'][i] || String(i)
	}

	function notify(text, kind) {
		var root = mount()
		if (!root) return
		statusBox(root, text, kind || 'error')
	}

	function busyIds(periodId, field, ignoreLessonId) {
		var busy = {}
		var lessons = (state.matrix && state.matrix.all_lessons) || []
		lessons.forEach(function (lesson) {
			if (Number(lesson.day_index) !== Number(state.dayIndex)) return
			if (Number(lesson.period_id) !== Number(periodId)) return
			if (lesson.status === 'cancelled') return
			if (ignoreLessonId && Number(lesson.id) === Number(ignoreLessonId)) return
			busy[Number(lesson[field])] = true
		})
		return busy
	}

	/* ---------- Directory panels ---------- */
	function renderDirectory(type, title, fields) {
		var root = mount()
		root.innerHTML = ''
		var search = el('input', { type: 'search', placeholder: 'Поиск…' })
		var tableHost = el('div')
		var form = el('div', { className: 'ads-inline-form' })
		fields.forEach(function (f) {
			form.appendChild(
				el('label', null, f.label + '<input name="' + f.name + '" type="text" required="' + (f.required ? 'required' : '') + '">')
			)
		})
		var addBtn = el('button', { className: 'button button-primary', type: 'button' }, 'Добавить')
		form.appendChild(addBtn)
		root.appendChild(el('p', { className: 'ads-muted' }, 'Деактивация скрывает запись из новых назначений, не ломая историю.'))
		root.appendChild(form)
		root.appendChild(el('label', null, 'Поиск ').appendChild(search) || search)
		root.appendChild(search)
		root.appendChild(tableHost)

		function load() {
			api('/admin/directories/' + type + '?search=' + encodeURIComponent(search.value || '')).then(function (rows) {
				var html = '<table class="ads-table"><thead><tr><th>ID</th>'
				fields.forEach(function (f) {
					html += '<th>' + escapeHtml(f.label) + '</th>'
				})
				html += '<th>Активна</th><th></th></tr></thead><tbody>'
				rows.forEach(function (row) {
					html += '<tr><td>' + row.id + '</td>'
					fields.forEach(function (f) {
						html += '<td>' + escapeHtml(row[f.name] || '') + '</td>'
					})
					html += '<td>' + (Number(row.is_active) ? 'да' : 'нет') + '</td>'
					html +=
						'<td><button type="button" class="button" data-deact="' +
						row.id +
						'">Деактивировать</button></td></tr>'
				})
				html += '</tbody></table>'
				tableHost.innerHTML = html
				tableHost.querySelectorAll('[data-deact]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						api('/admin/directories/' + type + '/' + btn.getAttribute('data-deact'), { method: 'DELETE' })
							.then(load)
							.catch(function (e) {
								notify(e.message, 'error')
							})
					})
				})
			})
		}

		addBtn.addEventListener('click', function () {
			var body = {}
			fields.forEach(function (f) {
				var input = form.querySelector('[name="' + f.name + '"]')
				body[f.name] = input ? input.value : ''
			})
			api('/admin/directories/' + type, { method: 'POST', body: body })
				.then(function () {
					fields.forEach(function (f) {
						var input = form.querySelector('[name="' + f.name + '"]')
						if (input) input.value = ''
					})
					load()
				})
				.catch(function (e) {
					notify(e.message, 'error')
				})
		})
		search.addEventListener('input', load)
		load()
	}

	/* ---------- Periods / calendar ---------- */
	function renderPeriods() {
		var root = mount()
		root.innerHTML = '<p class="ads-muted">Одна сетка на неделю. Пары не должны пересекаться.</p><div data-host></div>'
		var host = root.querySelector('[data-host]')
		api('/admin/periods').then(function (data) {
			var rows = data.periods || []
			function paint() {
				var html = '<table class="ads-table"><thead><tr><th>Пара</th><th>Начало</th><th>Конец</th></tr></thead><tbody>'
				rows.forEach(function (r, idx) {
					html +=
						'<tr><td><input data-i="' +
						idx +
						'" data-f="pair_no" value="' +
						r.pair_no +
						'"></td><td><input data-i="' +
						idx +
						'" data-f="start_time" value="' +
						String(r.start_time).slice(0, 5) +
						'"></td><td><input data-i="' +
						idx +
						'" data-f="end_time" value="' +
						String(r.end_time).slice(0, 5) +
						'"></td></tr>'
				})
				html += '</tbody></table>'
				host.innerHTML = html
				host.querySelectorAll('input').forEach(function (input) {
					input.addEventListener('change', function () {
						var i = Number(input.getAttribute('data-i'))
						var f = input.getAttribute('data-f')
						rows[i][f] = f === 'pair_no' ? Number(input.value) : input.value
					})
				})
			}
			paint()
			var actions = el('div', { className: 'ads-inline-form' })
			actions.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					onClick: function () {
						rows.push({ pair_no: rows.length + 1, start_time: '09:00', end_time: '10:30' })
						paint()
					},
				}, 'Добавить пару')
			)
			actions.appendChild(
				el('button', {
					className: 'button button-primary',
					type: 'button',
					onClick: function () {
						api('/admin/periods', {
							method: 'POST',
							body: { period_set_id: data.period_set_id, periods: rows },
						})
							.then(function () {
								notify('Сетка времени сохранена.', 'ok')
							})
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Сохранить')
			)
			root.appendChild(actions)
		})
	}

	function renderCalendar() {
		var root = mount()
		root.innerHTML = ''
		root.appendChild(
			el('button', {
				className: 'button button-primary',
				type: 'button',
				onClick: function () {
					api('/admin/calendar', { method: 'POST', body: { ensure_demo_rules: true } })
						.then(function (data) {
							root.querySelector('[data-rules]').textContent = JSON.stringify(data.rules, null, 2)
							notify('Правила месяцев сохранены: сентябрь и май — 5 дней, остальные — 6.', 'ok')
						})
						.catch(function (e) {
							notify(e.message, 'error')
						})
				},
			}, 'Применить демо-правила академии (5/6 дней)')
		)
		root.appendChild(el('pre', { 'data-rules': '1', className: 'ads-muted' }, 'Загрузка…'))
		api('/admin/calendar').then(function (data) {
			root.querySelector('[data-rules]').textContent = JSON.stringify(data.rules, null, 2)
		})
	}

	/* ---------- Editor ---------- */
	function closeDrawer() {
		var d = document.querySelector('.ads-drawer')
		if (d) d.remove()
		state.drawer = null
	}

	function pickerHtml(field, label, items, selectedId, busy) {
		var options = items
			.map(function (item) {
				var id = Number(item.id)
				var taken = !!busy[id] && id !== Number(selectedId)
				var sel = Number(selectedId) === id ? ' selected' : ''
				var text = item.label + (taken ? ' — занят' : '')
				return (
					'<option value="' +
					id +
					'" data-label="' +
					escapeHtml(item.label).toLowerCase() +
					'" data-busy="' +
					(taken ? '1' : '0') +
					'"' +
					sel +
					'>' +
					escapeHtml(text) +
					'</option>'
				)
			})
			.join('')
		var freeToggle =
			field === 'subject_id'
				? ''
				: '<label class="ads-picker__tools"><input type="checkbox" data-free="' +
					field +
					'"> Только свободные</label>'
		return (
			'<div class="ads-picker" data-picker="' +
			field +
			'"><label>' +
			escapeHtml(label) +
			'<input type="search" data-search="' +
			field +
			'" placeholder="Поиск по названию"></label>' +
			freeToggle +
			'<select data-f="' +
			field +
			'" size="6">' +
			options +
			'</select><p class="ads-occ" data-occ="' +
			field +
			'"></p></div>'
		)
	}

	function bindPicker(drawer, field) {
		var search = drawer.querySelector('[data-search="' + field + '"]')
		var select = drawer.querySelector('[data-f="' + field + '"]')
		var free = drawer.querySelector('[data-free="' + field + '"]')
		var occ = drawer.querySelector('[data-occ="' + field + '"]')
		function apply() {
			var q = (search.value || '').toLowerCase()
			var onlyFree = free && free.checked
			Array.prototype.forEach.call(select.options, function (opt) {
				var match = !q || (opt.getAttribute('data-label') || '').indexOf(q) !== -1
				var hideBusy = onlyFree && opt.getAttribute('data-busy') === '1'
				opt.hidden = !(match && !hideBusy)
			})
			var current = select.selectedOptions[0]
			if (occ) {
				occ.textContent =
					current && current.getAttribute('data-busy') === '1'
						? 'На этой паре уже занято. Текущее занятие само с собой не конфликтует.'
						: ''
			}
		}
		search.addEventListener('input', apply)
		if (free) free.addEventListener('change', apply)
		select.addEventListener('change', function () {
			state.dirty = true
			var root = mount()
			if (root) statusBox(root, 'Есть несохранённые изменения в форме занятия.', 'warn')
			apply()
		})
		apply()
	}

	function openLessonDrawer(group, period, existing) {
		closeDrawer()
		if (!state.matrix || !state.matrix.draft) {
			notify('Сейчас открыт просмотр. Нажмите «Создать черновик», чтобы изменить занятие.', 'warn')
			return
		}
		var boot = state.boot
		var ignoreId = existing && existing.id
		var teacherBusy = busyIds(period.id, 'teacher_id', ignoreId)
		var roomBusy = busyIds(period.id, 'room_id', ignoreId)
		var subjects = (boot.subjects || []).map(function (s) {
			return { id: s.id, label: s.name }
		})
		var teachers = (boot.teachers || []).map(function (t) {
			return { id: t.id, label: t.full_name }
		})
		var rooms = (boot.rooms || []).map(function (r) {
			return { id: r.id, label: r.code + (r.name ? ' — ' + r.name : '') }
		})
		var drawer = el('div', { className: 'ads-drawer' })
		drawer.innerHTML =
			'<h2>' +
			(existing ? 'Изменить занятие' : 'Новое занятие') +
			'</h2>' +
			'<p class="ads-muted">' +
			escapeHtml(group.name) +
			' · пара ' +
			escapeHtml(String(period.pair_no)) +
			' (' +
			escapeHtml(String(period.start_time).slice(0, 5)) +
			'–' +
			escapeHtml(String(period.end_time).slice(0, 5)) +
			')</p>' +
			pickerHtml('subject_id', 'Дисциплина', subjects, existing && existing.subject_id, {}) +
			pickerHtml('teacher_id', 'Преподаватель', teachers, existing && existing.teacher_id, teacherBusy) +
			pickerHtml('room_id', 'Кабинет', rooms, existing && existing.room_id, roomBusy) +
			'<label>Статус<select data-f="status"><option value="planned">Планируется</option><option value="cancelled"' +
			(existing && existing.status === 'cancelled' ? ' selected' : '') +
			'>Отменено</option></select></label>' +
			'<div class="ads-drawer__actions"></div>'
		bindPicker(drawer, 'subject_id')
		bindPicker(drawer, 'teacher_id')
		bindPicker(drawer, 'room_id')
		var actions = drawer.querySelector('.ads-drawer__actions')
		actions.appendChild(
			el('button', {
				className: 'button button-primary',
				type: 'button',
				onClick: function () {
					var body = {
						revision: state.revision,
						day_index: state.dayIndex,
						period_id: Number(period.id),
						group_id: Number(group.id),
						subject_id: Number(drawer.querySelector('[data-f="subject_id"]').value),
						teacher_id: Number(drawer.querySelector('[data-f="teacher_id"]').value),
						room_id: Number(drawer.querySelector('[data-f="room_id"]').value),
						status: drawer.querySelector('[data-f="status"]').value,
					}
					if (existing && existing.id) body.lesson_id = Number(existing.id)
					state.dirty = false
					api('/admin/weeks/' + state.weekId + '/lessons', { method: 'POST', body: body })
						.then(function (res) {
							state.revision = res.revision
							closeDrawer()
							loadMatrix()
							var root = mount()
							if (res.conflicts && res.conflicts.blocking && res.conflicts.blocking.length) {
								statusBox(
									root,
									'Сохранено, но есть конфликты: ' + res.conflicts.blocking[0].message,
									'warn'
								)
							} else {
								statusBox(root, 'Занятие сохранено в черновик.', 'ok')
							}
						})
						.catch(function (e) {
							notify(e.message, 'error')
							if (e.status === 409 && e.data && e.data.data && e.data.data.revision) {
								state.revision = e.data.data.revision
								loadMatrix()
							}
						})
				},
			}, 'Сохранить')
		)
		if (existing && existing.id) {
			actions.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					onClick: function () {
						if (!confirm('Удалить занятие из черновика?')) return
						api('/admin/weeks/' + state.weekId + '/lessons/' + existing.id, {
							method: 'DELETE',
							body: { revision: state.revision },
						})
							.then(function (res) {
								state.revision = res.revision
								closeDrawer()
								loadMatrix()
							})
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Удалить')
			)
		}
		actions.appendChild(
			el('button', {
				className: 'button',
				type: 'button',
				onClick: closeDrawer,
			}, 'Закрыть')
		)
		document.body.appendChild(drawer)
		state.drawer = drawer
	}

	function renderMatrix() {
		var root = mount()
		var m = state.matrix
		if (!m) return
		var periods = m.periods || []
		var groups = m.groups || []
		var byKey = {}
		var published = {}
		;(m.lessons || []).forEach(function (l) {
			byKey[l.group_id + ':' + l.period_id] = l
		})
		;(m.published_lessons || []).forEach(function (l) {
			published[l.group_id + ':' + l.period_id] = l
		})

		var html =
			'<div class="ads-matrix-wrap"><table class="ads-matrix"><thead><tr><th>Группа \\ Пара</th>'
		periods.forEach(function (p) {
			html +=
				'<th>' +
				escapeHtml(String(p.pair_no)) +
				'<br><span>' +
				escapeHtml(String(p.start_time).slice(0, 5) + '–' + String(p.end_time).slice(0, 5)) +
				'</span></th>'
		})
		html += '</tr></thead><tbody>'
		groups.forEach(function (g) {
			html += '<tr><th>' + escapeHtml(g.name) + '</th>'
			periods.forEach(function (p) {
				var key = g.id + ':' + p.id
				var lesson = byKey[key]
				var pub = published[key]
				var cls = 'ads-cell'
				if (!lesson) {
					cls += pub && m.draft ? ' is-empty is-changed' : ' is-empty'
				} else if (lesson.status === 'cancelled') {
					cls += ' is-cancel'
				}
				if (lesson && m.draft) {
					if (!pub) cls += ' is-new'
					else if (
						Number(pub.subject_id) !== Number(lesson.subject_id) ||
						Number(pub.teacher_id) !== Number(lesson.teacher_id) ||
						Number(pub.room_id) !== Number(lesson.room_id) ||
						pub.status !== lesson.status
					) {
						cls += ' is-changed'
					}
				}
				html += '<td class="' + cls + '" data-g="' + g.id + '" data-p="' + p.id + '">'
				if (!lesson) {
					html += '<span class="ads-muted">+</span>'
				} else {
					var subj = (state.boot.subjects || []).find(function (s) {
						return Number(s.id) === Number(lesson.subject_id)
					})
					var teacher = (state.boot.teachers || []).find(function (t) {
						return Number(t.id) === Number(lesson.teacher_id)
					})
					var room = (state.boot.rooms || []).find(function (r) {
						return Number(r.id) === Number(lesson.room_id)
					})
					html +=
						'<div class="ads-cell__title">' +
						escapeHtml((subj && subj.name) || '—') +
						'</div><div class="ads-cell__meta">' +
						escapeHtml((teacher && teacher.full_name) || '') +
						'<br>каб. ' +
						escapeHtml((room && room.code) || '') +
						'</div>'
				}
				html += '</td>'
			})
			html += '</tr>'
		})
		html += '</tbody></table></div>'

		var host = root.querySelector('[data-matrix-host]')
		if (host) host.innerHTML = html
		root.querySelectorAll('.ads-cell').forEach(function (cell) {
			cell.addEventListener('click', function () {
				var gid = Number(cell.getAttribute('data-g'))
				var pid = Number(cell.getAttribute('data-p'))
				var group = groups.find(function (g) {
					return Number(g.id) === gid
				})
				var period = periods.find(function (p) {
					return Number(p.id) === pid
				})
				openLessonDrawer(group, period, byKey[gid + ':' + pid] || null)
			})
		})
	}

	function loadMatrix() {
		if (!state.weekId) return Promise.resolve()
		return api('/admin/weeks/' + state.weekId + '/matrix?day_index=' + state.dayIndex).then(function (m) {
			state.matrix = m
			state.revision = m.revision
			var root = mount()
			var meta = root.querySelector('[data-week-meta]')
			if (meta) {
				var modeTitle = 'Просмотр опубликованного расписания'
				if (m.draft) modeTitle = 'Редактирование черновика'
				else if (!m.published_version_id) modeTitle = 'Неделя ещё не опубликована'
				meta.innerHTML =
					'<strong>' +
					escapeHtml(modeTitle) +
					'</strong> <span>' +
					escapeHtml(m.range_label || m.week.week_start) +
					'</span>'
			}
			var canEdit = !!m.draft && !m.stale_draft
			;['validate', 'publish'].forEach(function (act) {
				var btn = root.querySelector('[data-act="' + act + '"]')
				if (btn) btn.disabled = !m.draft
			})
			var editBtn = root.querySelector('[data-act="draft"]')
			if (editBtn) editBtn.textContent = m.draft ? 'Черновик открыт' : 'Создать черновик'
			if (m.stale_draft) {
				statusBox(
					root,
					'Черновик устарел относительно публикации (возможна замена). Создайте новый черновик из актуальной публикации.',
					'error'
				)
			} else {
				var staleBox = root.querySelector('[data-ads-status]')
				if (staleBox && staleBox.classList.contains('is-error')) {
					staleBox.remove()
				}
			}
			var tabs = root.querySelector('[data-day-tabs]')
			if (tabs) {
				tabs.innerHTML = ''
				for (var i = 0; i < m.days_count; i++) {
					;(function (idx) {
						var btn = el('button', {
							type: 'button',
							className: 'button',
							'aria-selected': idx === state.dayIndex ? 'true' : 'false',
							onClick: function () {
								state.dayIndex = idx
								loadMatrix()
							},
						}, dayName(idx))
						tabs.appendChild(btn)
					})(i)
				}
			}
			renderMatrix()
		})
	}

	function renderEditor() {
		var root = mount()
		root.innerHTML = ''
		api('/admin/bootstrap').then(function (boot) {
			state.boot = boot
			var toolbar = el('div', { className: 'ads-toolbar' })
			var weekSelect = el('select')
			weekSelect.innerHTML =
				'<option value="">— выберите неделю —</option>' +
				(boot.weeks || [])
					.map(function (w) {
						return (
							'<option value="' +
							w.id +
							'">' +
							escapeHtml(w.week_start) +
							(w.published_version_id ? ' (опубл.)' : '') +
							(w.draft_version_id ? ' (черн.)' : '') +
							'</option>'
						)
					})
					.join('')
			toolbar.appendChild(el('label', null, 'Неделя'))
			toolbar.appendChild(weekSelect)

			var dateInput = el('input', { type: 'date' })
			toolbar.appendChild(el('label', null, 'Новая неделя (любой день)'))
			toolbar.appendChild(dateInput)
			toolbar.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					onClick: function () {
						if (!dateInput.value) return notify('Укажите дату новой недели.', 'warn')
						api('/admin/weeks', {
							method: 'POST',
							body: {
								calendar_id: boot.calendar_id,
								week_start: dateInput.value,
								period_set_id: boot.period_set_id,
							},
						})
							.then(function (res) {
								state.weekId = Number(res.week.id)
								return api('/admin/bootstrap').then(function (b2) {
									state.boot = b2
									weekSelect.innerHTML =
										'<option value="">— выберите неделю —</option>' +
										(b2.weeks || [])
											.map(function (w) {
												return (
													'<option value="' +
													w.id +
													'">' +
													escapeHtml(w.week_start) +
													'</option>'
												)
											})
											.join('')
									weekSelect.value = String(state.weekId)
									return loadMatrix()
								})
							})
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Создать неделю')
			)

			toolbar.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					'data-act': 'draft',
					onClick: function () {
						if (!state.weekId) return notify('Сначала выберите неделю.', 'warn')
						api('/admin/weeks/' + state.weekId + '/draft', { method: 'POST', body: {} })
							.then(function () {
								notify('Черновик создан. Можно изменять занятия в матрице.', 'ok')
								return loadMatrix()
							})
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Создать черновик')
			)
			toolbar.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					'data-act': 'validate',
					onClick: function () {
						if (!state.weekId) return
						api('/admin/weeks/' + state.weekId + '/validate', { method: 'POST', body: {} })
							.then(function (report) {
								if (report.blocking && report.blocking.length) {
									statusBox(root, report.blocking[0].message, 'error')
								} else {
									statusBox(root, 'Блокирующих конфликтов нет.', 'ok')
								}
							})
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Проверить конфликты')
			)
			toolbar.appendChild(
				el('button', {
					className: 'button button-primary',
					type: 'button',
					'data-act': 'publish',
					onClick: function () {
						if (!state.weekId) return
						api('/admin/weeks/' + state.weekId + '/publish', {
							method: 'POST',
							body: { revision: state.revision },
						})
							.then(function () {
								statusBox(root, 'Расписание опубликовано.', 'ok')
								loadMatrix()
							})
							.catch(function (e) {
								notify(e.message, 'error')
								if (e.data && e.data.data && e.data.data.stale_draft) {
									if (confirm('Создать новый черновик из актуальной публикации?')) {
										api('/admin/weeks/' + state.weekId + '/reset-draft', { method: 'POST', body: {} }).then(
											loadMatrix
										)
									}
								}
							})
					},
				}, 'Опубликовать')
			)
			toolbar.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					onClick: function () {
						if (!state.weekId) return
						var target = dateInput.value
						if (!target) return notify('Укажите дату целевой недели в поле даты.', 'warn')
						api('/admin/weeks/' + state.weekId + '/copy', {
							method: 'POST',
							body: {
								target_week_start: target,
								calendar_id: boot.calendar_id,
								period_set_id: boot.period_set_id,
								overwrite_draft: false,
							},
						})
							.then(function (res) {
								notify('Неделя скопирована в черновик.', 'ok')
								return api('/admin/bootstrap').then(function (b2) {
									state.boot = b2
									location.reload()
								})
							})
							.catch(function (e) {
								if (e.data && e.data.data && e.data.data.problems) {
									var drop = confirm(
										'Есть занятия вне целевого календаря. ОКС — отменить; OK — отбросить проблемные дни (суббота и т.п.) и копировать остальное.'
									)
									if (!drop) return
									var indexes = {}
									e.data.data.problems.forEach(function (p) {
										indexes[p.day_index] = true
									})
									api('/admin/weeks/' + state.weekId + '/copy', {
										method: 'POST',
										body: {
											target_week_start: target,
											calendar_id: boot.calendar_id,
											period_set_id: boot.period_set_id,
											overwrite_draft: true,
											drop_day_indexes: Object.keys(indexes).map(Number),
										},
									})
										.then(function () {
											notify('Скопировано. Занятия вне учебного календаря отброшены по вашему решению.', 'ok')
											location.reload()
										})
										.catch(function (e2) {
											notify(e2.message, 'error')
										})
								} else if (e.data && e.data.data && e.data.data.needs_confirm) {
									if (confirm('Перезаписать существующий черновик?')) {
										api('/admin/weeks/' + state.weekId + '/copy', {
											method: 'POST',
											body: {
												target_week_start: target,
												calendar_id: boot.calendar_id,
												period_set_id: boot.period_set_id,
												overwrite_draft: true,
											},
										}).then(function () {
											location.reload()
										})
									}
								} else {
									notify(e.message, 'error')
								}
							})
					},
				}, 'Копировать неделю…')
			)
			toolbar.appendChild(
				el('button', {
					className: 'button',
					type: 'button',
					onClick: function () {
						if (!state.weekId) return
						if (!confirm('Сбросить черновик из актуальной публикации?')) return
						api('/admin/weeks/' + state.weekId + '/reset-draft', { method: 'POST', body: {} })
							.then(loadMatrix)
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Новый черновик из публикации')
			)

			root.appendChild(toolbar)
			root.appendChild(el('div', { className: 'ads-mode', 'data-week-meta': '1' }, 'Выберите неделю'))
			root.appendChild(el('div', { className: 'ads-day-tabs', 'data-day-tabs': '1' }))
			root.appendChild(el('div', { 'data-matrix-host': '1' }))

			weekSelect.addEventListener('change', function () {
				state.weekId = Number(weekSelect.value) || null
				state.dayIndex = 0
				if (state.weekId) loadMatrix()
			})
			if (boot.weeks && boot.weeks.length) {
				// Prefer current Monday week when present.
				var today = new Date()
				var day = (today.getDay() + 6) % 7
				var monday = new Date(today)
				monday.setDate(today.getDate() - day)
				var y = monday.getFullYear()
				var m = String(monday.getMonth() + 1).padStart(2, '0')
				var d = String(monday.getDate()).padStart(2, '0')
				var key = y + '-' + m + '-' + d
				var preferred = boot.weeks.find(function (w) {
					return w.week_start === key
				}) || boot.weeks[boot.weeks.length - 1]
				state.weekId = Number(preferred.id)
				weekSelect.value = String(state.weekId)
				loadMatrix()
			}
		})
	}

	function renderReplacements() {
		var root = mount()
		root.innerHTML = '<p class="ads-muted">Выберите опубликованную неделю и занятие.</p>'
		api('/admin/bootstrap').then(function (boot) {
			var weekSelect = el('select')
			weekSelect.innerHTML = (boot.weeks || [])
				.filter(function (w) {
					return w.published_version_id
				})
				.map(function (w) {
					return '<option value="' + w.id + '">' + escapeHtml(w.week_start) + '</option>'
				})
				.join('')
			var lessonSelect = el('select')
			var typeSelect = el('select')
			typeSelect.innerHTML =
				'<option value="teacher">Преподаватель</option><option value="room">Кабинет</option><option value="subject">Дисциплина</option><option value="cancel">Отмена</option>'
			var valueSelect = el('select')
			var reason = el('input', { type: 'text', placeholder: 'Причина (необязательно)' })
			var form = el('div', { className: 'ads-inline-form' })
			form.appendChild(el('label', null, 'Неделя'))
			form.appendChild(weekSelect)
			form.appendChild(el('label', null, 'Занятие'))
			form.appendChild(lessonSelect)
			form.appendChild(el('label', null, 'Тип'))
			form.appendChild(typeSelect)
			form.appendChild(el('label', null, 'Новое значение'))
			form.appendChild(valueSelect)
			form.appendChild(reason)
			form.appendChild(
				el('button', {
					className: 'button button-primary',
					type: 'button',
					onClick: function () {
						var opt = lessonSelect.selectedOptions[0]
						if (!opt) return notify('Нет занятия для замены.', 'warn')
						var body = {
							lesson_id: Number(opt.value),
							day_index: Number(opt.dataset.day),
							period_id: Number(opt.dataset.period),
							group_id: Number(opt.dataset.group),
							change_type: typeSelect.value,
							reason: reason.value,
						}
						if (typeSelect.value === 'teacher') body.teacher_id = Number(valueSelect.value)
						if (typeSelect.value === 'room') body.room_id = Number(valueSelect.value)
						if (typeSelect.value === 'subject') body.subject_id = Number(valueSelect.value)
						if (typeSelect.value === 'cancel') body.cancel = true
						api('/admin/weeks/' + weekSelect.value + '/replace', { method: 'POST', body: body })
							.then(function () {
								notify('Замена опубликована и видна в расписании.', 'ok')
								loadLessons()
							})
							.catch(function (e) {
								notify(e.message, 'error')
							})
					},
				}, 'Применить замену')
			)
			root.appendChild(form)

			function fillValues() {
				if (typeSelect.value === 'teacher') {
					valueSelect.innerHTML = optionList(boot.teachers, 'id', 'full_name')
				} else if (typeSelect.value === 'room') {
					valueSelect.innerHTML = optionList(
						boot.rooms.map(function (r) {
							return { id: r.id, full_name: r.code }
						}),
						'id',
						'full_name'
					)
				} else if (typeSelect.value === 'subject') {
					valueSelect.innerHTML = optionList(boot.subjects, 'id', 'name')
				} else {
					valueSelect.innerHTML = '<option value="">—</option>'
				}
			}
			typeSelect.addEventListener('change', fillValues)
			fillValues()

			function loadLessons() {
				if (!weekSelect.value) return
				api('/admin/weeks/' + weekSelect.value + '/matrix?day_index=0').then(function (m) {
					// Load all days' lessons from all_lessons.
					lessonSelect.innerHTML = (m.all_lessons || [])
						.filter(function (l) {
							return l.status !== 'cancelled'
						})
						.map(function (l) {
							var g = (boot.groups || []).find(function (x) {
								return Number(x.id) === Number(l.group_id)
							})
							var s = (boot.subjects || []).find(function (x) {
								return Number(x.id) === Number(l.subject_id)
							})
							return (
								'<option value="' +
								l.id +
								'" data-day="' +
								l.day_index +
								'" data-period="' +
								l.period_id +
								'" data-group="' +
								l.group_id +
								'">' +
								escapeHtml(dayName(l.day_index) + ' · ' + ((g && g.name) || '') + ' · ' + ((s && s.name) || '')) +
								'</option>'
							)
						})
						.join('')
				})
			}
			weekSelect.addEventListener('change', loadLessons)
			loadLessons()
		})
	}

	function renderHistory() {
		var root = mount()
		root.innerHTML = ''
		api('/admin/bootstrap').then(function (boot) {
			var weekSelect = el('select')
			weekSelect.innerHTML = (boot.weeks || [])
				.map(function (w) {
					return '<option value="' + w.id + '">' + escapeHtml(w.week_start) + '</option>'
				})
				.join('')
			var host = el('div')
			root.appendChild(weekSelect)
			root.appendChild(host)
			function load() {
				api('/admin/weeks/' + weekSelect.value + '/history').then(function (data) {
					var html = '<table class="ads-table"><thead><tr><th>ID</th><th>Статус</th><th>Операция</th><th>Когда</th><th></th></tr></thead><tbody>'
					;(data.versions || []).forEach(function (v) {
						html +=
							'<tr><td>' +
							v.id +
							'</td><td>' +
							escapeHtml(v.status) +
							'</td><td>' +
							escapeHtml(v.operation_type) +
							'</td><td>' +
							escapeHtml(v.published_at || v.created_at) +
							'</td><td>'
						if (v.status === 'published' || v.status === 'archived') {
							html +=
								'<button type="button" class="button" data-view="' +
								v.id +
								'">Просмотр</button> '
							if (boot.caps && boot.caps.restore) {
								html +=
									'<button type="button" class="button" data-restore="' +
									v.id +
									'">В черновик</button>'
							}
						}
						html += '</td></tr>'
					})
					html += '</tbody></table><pre data-snap class="ads-muted"></pre>'
					host.innerHTML = html
					host.querySelectorAll('[data-view]').forEach(function (btn) {
						btn.addEventListener('click', function () {
							api('/admin/weeks/' + weekSelect.value + '/history?version_id=' + btn.getAttribute('data-view')).then(
								function (d) {
									host.querySelector('[data-snap]').textContent = JSON.stringify(d.snapshot, null, 2)
								}
							)
						})
					})
					host.querySelectorAll('[data-restore]').forEach(function (btn) {
						btn.addEventListener('click', function () {
							api('/admin/weeks/' + weekSelect.value + '/restore', {
								method: 'POST',
								body: { version_id: Number(btn.getAttribute('data-restore')), overwrite_draft: true },
							})
								.then(function () {
									notify('Создан новый черновик из выбранной версии. Историческая версия не изменена.', 'ok')
								})
								.catch(function (e) {
									notify(e.message, 'error')
								})
						})
					})
				})
			}
			weekSelect.addEventListener('change', load)
			load()
		})
	}

	function boot() {
		var p = panel()
		if (p === 'editor') renderEditor()
		else if (p === 'dir-groups') renderDirectory('groups', 'Группы', [{ name: 'name', label: 'Название', required: true }])
		else if (p === 'dir-teachers')
			renderDirectory('teachers', 'Преподаватели', [{ name: 'full_name', label: 'ФИО', required: true }])
		else if (p === 'dir-subjects')
			renderDirectory('subjects', 'Дисциплины', [{ name: 'name', label: 'Название', required: true }])
		else if (p === 'dir-rooms')
			renderDirectory('rooms', 'Кабинеты', [{ name: 'code', label: 'Номер / название', required: true }])
		else if (p === 'dir-buildings')
			renderDirectory('buildings', 'Корпуса', [{ name: 'name', label: 'Название', required: true }])
		else if (p === 'periods') renderPeriods()
		else if (p === 'calendar') renderCalendar()
		else if (p === 'replacements') renderReplacements()
		else if (p === 'history') renderHistory()
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot)
	} else {
		boot()
	}
})()
