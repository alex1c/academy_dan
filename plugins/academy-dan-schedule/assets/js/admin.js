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
		report: null,
		focus: null,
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

	function noteFor(kind, id) {
		var list = (state.boot && state.boot[kind]) || []
		var row = list.find(function (item) {
			return Number(item.id) === Number(id)
		})
		return row && row.internal_note ? String(row.internal_note) : ''
	}

	function notesHtml(parts) {
		var lines = parts.filter(function (p) {
			return p.text
		})
		if (!lines.length) return ''
		return (
			'<div class="ads-notes__box"><strong>Служебные комментарии</strong><ul>' +
			lines
				.map(function (p) {
					return '<li><em>' + escapeHtml(p.label) + ':</em> ' + escapeHtml(p.text) + '</li>'
				})
				.join('') +
			'</ul></div>'
		)
	}

	function weekLabel(w) {
		return (w.range_label || w.week_start) + (w.published_version_id ? ' · опубл.' : '') + (w.draft_version_id ? ' · черн.' : '')
	}

	function preferWeekId(weeks, currentMonday) {
		var preferred = weeks.find(function (w) {
			return w.week_start === currentMonday
		})
		if (preferred) return Number(preferred.id)
		var past = weeks
			.filter(function (w) {
				return w.week_start <= currentMonday
			})
			.sort(function (a, b) {
				return a.week_start < b.week_start ? 1 : -1
			})
		if (past.length) return Number(past[0].id)
		var future = weeks
			.slice()
			.sort(function (a, b) {
				return a.week_start > b.week_start ? 1 : -1
			})
		return future.length ? Number(future[0].id) : null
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
	/**
	 * Full directory screen: create, search, edit, deactivate, reactivate,
	 * and hard-delete only when the server reports the row is unused.
	 */
	function renderDirectory(type, fields) {
		var root = mount()
		root.innerHTML = ''
		var search = el('input', { type: 'search', placeholder: 'Поиск по названию, коду или служебному комментарию' })
		var tableHost = el('div')
		var editHost = el('div')
		var form = el('div', { className: 'ads-inline-form' })
		var buildings = []
		fields.forEach(function (f) {
			if (f.kind === 'building') {
				form.appendChild(el('label', null, f.label + '<select name="' + f.name + '"></select>'))
			} else if (f.kind === 'note') {
				form.appendChild(el('label', null, f.label + '<textarea name="' + f.name + '" rows="2" placeholder="Необязательно, только для сотрудников"></textarea>'))
			} else {
				form.appendChild(el('label', null, f.label + '<input name="' + f.name + '" type="text">'))
			}
		})
		var addBtn = el('button', { className: 'button button-primary', type: 'button' }, 'Добавить')
		form.appendChild(addBtn)
		root.appendChild(el('p', { className: 'ads-muted' }, 'Деактивация скрывает запись из новых назначений и сохраняет опубликованную историю. Удалить можно только запись, которая нигде не используется.'))
		root.appendChild(form)
		root.appendChild(search)
		root.appendChild(editHost)
		root.appendChild(tableHost)

		function fillBuildings() {
			var select = form.querySelector('[name="building_id"]')
			if (!select) return
			select.innerHTML = buildings
				.map(function (b) {
					return '<option value="' + b.id + '">' + escapeHtml(b.name) + '</option>'
				})
				.join('')
		}

		function roomChecks(name, selected, disabledIds) {
			var html = '<div class="ads-check-grid" data-checks="' + name + '">'
			;(state.rooms || []).forEach(function (room) {
				if (!Number(room.is_active) && selected.indexOf(Number(room.id)) === -1) return
				var checked = selected.indexOf(Number(room.id)) !== -1 ? ' checked' : ''
				var disabled = disabledIds && disabledIds.indexOf(Number(room.id)) !== -1 ? ' disabled' : ''
				html +=
					'<label><input type="checkbox" value="' +
					room.id +
					'"' +
					checked +
					disabled +
					'> ' +
					escapeHtml(room.code) +
					'</label>'
			})
			html += '</div>'
			return html
		}

		function openEdit(row) {
			var html = '<div class="ads-conflicts"><h2>Редактирование</h2>'
			fields.forEach(function (f) {
				if (f.kind === 'building') {
					html += '<label>' + escapeHtml(f.label) + '<select data-edit="' + f.name + '">'
					buildings.forEach(function (b) {
						html +=
							'<option value="' +
							b.id +
							'"' +
							(Number(row.building_id) === Number(b.id) ? ' selected' : '') +
							'>' +
							escapeHtml(b.name) +
							'</option>'
					})
					html += '</select></label>'
				} else if (f.kind === 'note') {
					html +=
						'<label>' +
						escapeHtml(f.label) +
						'<textarea data-edit="' +
						f.name +
						'" rows="3">' +
						escapeHtml(row[f.name] || '') +
						'</textarea></label>'
				} else {
					html +=
						'<label>' +
						escapeHtml(f.label) +
						'<input data-edit="' +
						f.name +
						'" value="' +
						escapeHtml(row[f.name] || '') +
						'"></label>'
				}
			})
			if (type === 'subjects') {
				var required = []
				var preferred = []
				;(row.room_constraints || []).forEach(function (c) {
					if (c.constraint_type === 'required') required.push(Number(c.room_id))
					else preferred.push(Number(c.room_id))
				})
				var mode = required.length ? 'required' : 'any'
				html +=
					'<fieldset class="ads-room-mode"><legend>Кабинеты</legend>' +
					'<label><input type="radio" name="ads-room-mode" value="any"' +
					(mode === 'any' ? ' checked' : '') +
					'> Любой кабинет</label>' +
					'<label><input type="radio" name="ads-room-mode" value="required"' +
					(mode === 'required' ? ' checked' : '') +
					'> Только указанные кабинеты — публикация в другой кабинет будет запрещена</label>' +
					'<p class="ads-muted">Обязательные кабинеты</p>' +
					roomChecks('required', required) +
					'<p class="ads-muted">Предпочтительные кабинеты не блокируют публикацию. Диспетчер увидит их в редакторе как подсказку.</p>' +
					roomChecks('preferred', preferred, required) +
					'</fieldset>'
			}
			html += '<p><button type="button" class="button button-primary" data-save-edit>Сохранить</button> <button type="button" class="button" data-cancel-edit>Закрыть</button></p></div>'
			editHost.innerHTML = html
			editHost.querySelector('[data-cancel-edit]').addEventListener('click', function () {
				editHost.innerHTML = ''
			})
			if (type === 'subjects') {
				editHost.querySelector('[data-checks="required"]').addEventListener('change', function () {
					var taken = []
					editHost.querySelectorAll('[data-checks="required"] input:checked').forEach(function (input) {
						taken.push(Number(input.value))
					})
					editHost.querySelectorAll('[data-checks="preferred"] input').forEach(function (input) {
						var blocked = taken.indexOf(Number(input.value)) !== -1
						input.disabled = blocked
						if (blocked) input.checked = false
					})
				})
			}
			editHost.querySelector('[data-save-edit]').addEventListener('click', function () {
				var body = {}
				fields.forEach(function (f) {
					var input = editHost.querySelector('[data-edit="' + f.name + '"]')
					body[f.name] = input ? input.value : ''
				})
				if (type === 'subjects') {
					var modeInput = editHost.querySelector('input[name="ads-room-mode"]:checked')
					var constraints = []
					if (modeInput && modeInput.value === 'required') {
						editHost.querySelectorAll('[data-checks="required"] input:checked').forEach(function (input) {
							constraints.push({ room_id: Number(input.value), constraint_type: 'required' })
						})
						if (!constraints.length) {
							notify('Для режима «Только указанные кабинеты» выберите хотя бы один кабинет.', 'warn')
							return
						}
					}
					editHost.querySelectorAll('[data-checks="preferred"] input:checked').forEach(function (input) {
						constraints.push({ room_id: Number(input.value), constraint_type: 'preferred' })
					})
					body.room_constraints = constraints
				}
				api('/admin/directories/' + type + '/' + row.id, { method: 'PUT', body: body })
					.then(function () {
						notify('Запись сохранена.', 'ok')
						editHost.innerHTML = ''
						load()
					})
					.catch(function (e) {
						notify(e.message, 'error')
					})
			})
		}

		function load() {
			api('/admin/directories/' + type + '?search=' + encodeURIComponent(search.value || '')).then(function (rows) {
				var html = '<table class="ads-table"><thead><tr>'
				fields.forEach(function (f) {
					html += '<th>' + escapeHtml(f.label) + '</th>'
				})
				html += '<th>Активна</th><th></th></tr></thead><tbody>'
				rows.forEach(function (row) {
					html += '<tr>'
					fields.forEach(function (f) {
						var text = row[f.name] || ''
						if (f.kind === 'building') {
							var building = buildings.find(function (b) {
								return Number(b.id) === Number(row.building_id)
							})
							text = building ? building.name : row.building_id
						}
						if (f.kind === 'note' && text.length > 80) text = text.slice(0, 80) + '…'
						html += '<td>' + escapeHtml(text) + '</td>'
					})
					html += '<td>' + (Number(row.is_active) ? 'да' : 'нет') + '</td><td>'
					html += '<button type="button" class="button" data-edit="' + row.id + '">Изменить</button> '
					if (Number(row.is_active)) {
						html += '<button type="button" class="button" data-deact="' + row.id + '">Деактивировать</button> '
					} else {
						html += '<button type="button" class="button" data-act="' + row.id + '">Активировать</button> '
					}
					if (!row.referenced) {
						html += '<button type="button" class="button" data-del="' + row.id + '">Удалить</button>'
					}
					html += '</td></tr>'
				})
				html += '</tbody></table>'
				tableHost.innerHTML = html
				tableHost.querySelectorAll('[data-edit]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						var row = rows.find(function (item) {
							return String(item.id) === btn.getAttribute('data-edit')
						})
						openEdit(row)
					})
				})
				tableHost.querySelectorAll('[data-deact]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						api('/admin/directories/' + type + '/' + btn.getAttribute('data-deact'), { method: 'DELETE' })
							.then(load)
							.catch(function (e) {
								notify(e.message, 'error')
							})
					})
				})
				tableHost.querySelectorAll('[data-act]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						api('/admin/directories/' + type + '/' + btn.getAttribute('data-act'), {
							method: 'PUT',
							body: { is_active: 1 },
						})
							.then(load)
							.catch(function (e) {
								notify(e.message, 'error')
							})
					})
				})
				tableHost.querySelectorAll('[data-del]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						if (!confirm('Удалить неиспользуемую запись? Опубликованные версии это не изменит.')) return
						api('/admin/directories/' + type + '/' + btn.getAttribute('data-del') + '?hard=1', { method: 'DELETE' })
							.then(function () {
								notify('Запись удалена.', 'ok')
								load()
							})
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
						if (input && (input.tagName === 'INPUT' || input.tagName === 'TEXTAREA')) input.value = ''
					})
					notify('Запись добавлена. Чтобы задать кабинеты дисциплины, нажмите «Изменить».', 'ok')
					load()
				})
				.catch(function (e) {
					notify(e.message, 'error')
				})
		})
		search.addEventListener('input', load)
		api('/admin/directories/buildings').then(function (rows) {
			buildings = rows
			state.rooms = state.rooms || []
			return api('/admin/directories/rooms')
		}).then(function (rooms) {
			state.rooms = rooms
			fillBuildings()
			load()
		})
	}

	/* ---------- Periods / calendar ---------- */
	function renderPeriods() {
		var root = mount()
		root.innerHTML =
			'<p class="ads-muted">Пары одной сетки не должны пересекаться. Пара, которая уже стоит в расписании, не удаляется: опубликованные версии хранят её номер. Служебный комментарий виден только сотрудникам.</p><div data-host></div>'
		var host = root.querySelector('[data-host]')
		api('/admin/periods').then(function (data) {
			var setNote = data.period_set_note || ''
			var rows = (data.periods || []).map(function (r) {
				return {
					id: r.id,
					pair_no: r.pair_no,
					start_time: String(r.start_time).slice(0, 5),
					end_time: String(r.end_time).slice(0, 5),
					internal_note: r.internal_note || '',
				}
			})
			function paint() {
				var html =
					'<label>Служебный комментарий сетки<textarea data-set-note rows="2" placeholder="Необязательно">' +
					escapeHtml(setNote) +
					'</textarea></label>'
				html +=
					'<table class="ads-table"><thead><tr><th>Пара</th><th>Начало</th><th>Конец</th><th>Служебный комментарий</th><th></th></tr></thead><tbody>'
				rows.forEach(function (r, idx) {
					html +=
						'<tr><td><input data-i="' +
						idx +
						'" data-f="pair_no" value="' +
						r.pair_no +
						'"></td><td><input data-i="' +
						idx +
						'" data-f="start_time" value="' +
						r.start_time +
						'"></td><td><input data-i="' +
						idx +
						'" data-f="end_time" value="' +
						r.end_time +
						'"></td><td><textarea data-i="' +
						idx +
						'" data-f="internal_note" rows="2">' +
						escapeHtml(r.internal_note || '') +
						'</textarea></td><td><button type="button" class="button" data-remove="' +
						idx +
						'">Убрать</button></td></tr>'
				})
				html += '</tbody></table>'
				host.innerHTML = html
				var setNoteEl = host.querySelector('[data-set-note]')
				if (setNoteEl) {
					setNoteEl.addEventListener('change', function () {
						setNote = setNoteEl.value
					})
				}
				host.querySelectorAll('input, textarea').forEach(function (input) {
					if (!input.getAttribute('data-i')) return
					input.addEventListener('change', function () {
						var i = Number(input.getAttribute('data-i'))
						var f = input.getAttribute('data-f')
						rows[i][f] = f === 'pair_no' ? Number(input.value) : input.value
					})
				})
				host.querySelectorAll('[data-remove]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						rows.splice(Number(btn.getAttribute('data-remove')), 1)
						paint()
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
						rows.push({ pair_no: rows.length + 1, start_time: '18:15', end_time: '19:45', internal_note: '' })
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
							body: {
								period_set_id: data.period_set_id,
								period_set_note: setNote,
								periods: rows,
							},
						})
							.then(function (saved) {
								setNote = saved.period_set_note || ''
								rows = (saved.periods || []).map(function (r) {
									return {
										id: r.id,
										pair_no: r.pair_no,
										start_time: String(r.start_time).slice(0, 5),
										end_time: String(r.end_time).slice(0, 5),
										internal_note: r.internal_note || '',
									}
								})
								paint()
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

	var monthNames = ['', 'Январь', 'Февраль', 'Март', 'Апрель', 'Май', 'Июнь', 'Июль', 'Август', 'Сентябрь', 'Октябрь', 'Ноябрь', 'Декабрь']

	function renderCalendar() {
		var root = mount()
		root.innerHTML = '<p class="ads-muted">Число учебных дней задаётся по месяцам. Исключение «выходной» или «без занятий» делает конкретный день неучебным. Опубликованные снимки расписания при этом не переписываются.</p><div data-host>Загрузка…</div>'
		var host = root.querySelector('[data-host]')
		function paint(data) {
			var cal = data.calendar || {}
			var rules = {}
			;(data.rules || []).forEach(function (rule) {
				rules[Number(rule.month)] = Number(rule.days_count)
			})
			var html = '<div class="ads-inline-form"><label>Календарь<select data-cal>'
			;(data.calendars || []).forEach(function (item) {
				html +=
					'<option value="' +
					item.id +
					'"' +
					(Number(item.id) === Number(data.calendar_id) ? ' selected' : '') +
					'>' +
					escapeHtml(item.name) +
					(Number(item.is_default) ? ' (основной)' : '') +
					'</option>'
			})
			html += '</select></label></div>'
			html +=
				'<div class="ads-inline-form"><label>Название<input data-name value="' +
				escapeHtml(cal.name || '') +
				'"></label><label>Часовой пояс<input data-tz value="' +
				escapeHtml(cal.timezone || '') +
				'"></label><label>Служебный комментарий<textarea data-note rows="2" placeholder="Необязательно, только для сотрудников">' +
				escapeHtml(cal.internal_note || '') +
				'</textarea></label><button type="button" class="button button-primary" data-save-cal>Сохранить календарь</button></div>'
			html += '<h2>Учебные дни по месяцам</h2><table class="ads-table"><thead><tr><th>Месяц</th><th>Дней в неделе</th></tr></thead><tbody>'
			for (var m = 1; m <= 12; m++) {
				html +=
					'<tr><td>' +
					monthNames[m] +
					'</td><td><input data-month="' +
					m +
					'" type="number" min="1" max="7" value="' +
					(rules[m] || (m === 5 || m === 9 ? 5 : 6)) +
					'"></td></tr>'
			}
			html += '</tbody></table><p><button type="button" class="button button-primary" data-save-rules>Сохранить правила</button> <button type="button" class="button" data-demo>Подставить демо-правила (май и сентябрь — 5, остальные — 6)</button></p>'
			html += '<h2>Исключения</h2><div class="ads-inline-form"><input type="date" data-ex-day><select data-ex-kind><option value="holiday">Выходной</option><option value="no_lessons">Без занятий</option><option value="transfer">Перенос</option></select><input data-ex-note placeholder="Пояснение"><button type="button" class="button" data-add-ex>Добавить</button></div>'
			html += '<table class="ads-table"><thead><tr><th>Дата</th><th>Тип</th><th>Пояснение</th><th></th></tr></thead><tbody>'
			;(data.exceptions || []).forEach(function (ex) {
				html +=
					'<tr><td>' +
					escapeHtml(ex.day) +
					'</td><td>' +
					escapeHtml(ex.kind) +
					'</td><td>' +
					escapeHtml(ex.note || '') +
					'</td><td><button type="button" class="button" data-del-ex="' +
					ex.id +
					'">Удалить</button></td></tr>'
			})
			html += '</tbody></table>'
			html += '<h2>Новый календарь</h2><div class="ads-inline-form"><input data-new-cal placeholder="Название"><button type="button" class="button" data-create-cal>Создать</button></div>'
			host.innerHTML = html
			host.querySelector('[data-cal]').addEventListener('change', function (ev) {
				api('/admin/calendar?calendar_id=' + ev.target.value).then(paint)
			})
			host.querySelector('[data-save-cal]').addEventListener('click', function () {
				api('/admin/calendar', {
					method: 'POST',
					body: {
						calendar_id: data.calendar_id,
						name: host.querySelector('[data-name]').value,
						timezone: host.querySelector('[data-tz]').value,
						internal_note: host.querySelector('[data-note]').value,
					},
				})
					.then(function (next) {
						notify('Календарь сохранён.', 'ok')
						paint(next)
					})
					.catch(function (e) {
						notify(e.message, 'error')
					})
			})
			host.querySelector('[data-save-rules]').addEventListener('click', function () {
				var rulesBody = []
				host.querySelectorAll('[data-month]').forEach(function (input) {
					rulesBody.push({ month: Number(input.getAttribute('data-month')), days_count: Number(input.value) })
				})
				api('/admin/calendar', { method: 'POST', body: { calendar_id: data.calendar_id, rules: rulesBody } })
					.then(function (next) {
						notify('Правила месяцев сохранены.', 'ok')
						paint(next)
					})
					.catch(function (e) {
						notify(e.message, 'error')
					})
			})
			host.querySelector('[data-demo]').addEventListener('click', function () {
				api('/admin/calendar', { method: 'POST', body: { calendar_id: data.calendar_id, ensure_demo_rules: true } })
					.then(function (next) {
						notify('Демо-правила подставлены.', 'ok')
						paint(next)
					})
					.catch(function (e) {
						notify(e.message, 'error')
					})
			})
			host.querySelector('[data-add-ex]').addEventListener('click', function () {
				api('/admin/calendar', {
					method: 'POST',
					body: {
						calendar_id: data.calendar_id,
						exceptions: [
							{
								day: host.querySelector('[data-ex-day]').value,
								kind: host.querySelector('[data-ex-kind]').value,
								note: host.querySelector('[data-ex-note]').value,
							},
						],
					},
				})
					.then(paint)
					.catch(function (e) {
						notify(e.message, 'error')
					})
			})
			host.querySelectorAll('[data-del-ex]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					api('/admin/calendar', {
						method: 'POST',
						body: { calendar_id: data.calendar_id, delete_exception_id: Number(btn.getAttribute('data-del-ex')) },
					})
						.then(paint)
						.catch(function (e) {
							notify(e.message, 'error')
						})
				})
			})
			host.querySelector('[data-create-cal]').addEventListener('click', function () {
				api('/admin/calendar', { method: 'POST', body: { create: true, name: host.querySelector('[data-new-cal]').value } })
					.then(function (next) {
						notify('Календарь создан.', 'ok')
						paint(next)
					})
					.catch(function (e) {
						notify(e.message, 'error')
					})
			})
		}
		api('/admin/calendar')
			.then(function (data) {
				try {
					paint(data)
				} catch (err) {
					host.textContent = err.message
				}
			})
			.catch(function (err) {
				host.textContent = err.message
			})
	}

	function renderAvailability() {
		var root = mount()
		root.innerHTML = '<p class="ads-muted">Недоступность запрещает назначить преподавателя или кабинет на пересекающийся интервал. Публикация такого занятия блокируется, а в списке конфликтов будет указана эта причина.</p><div data-host>Загрузка…</div>'
		var host = root.querySelector('[data-host]')
		api('/admin/bootstrap').then(function (boot) {
			state.boot = boot
			function paint(rows) {
				var html =
					'<div class="ads-inline-form"><select data-type><option value="teacher">Преподаватель</option><option value="room">Кабинет</option></select><select data-entity></select><input type="date" data-day><input data-start placeholder="09:00"><input data-end placeholder="10:30"><input data-note placeholder="Причина"><button type="button" class="button button-primary" data-save>Сохранить</button></div>'
				html += '<table class="ads-table"><thead><tr><th>Ресурс</th><th>Дата</th><th>С</th><th>До</th><th>Причина</th><th></th></tr></thead><tbody>'
				rows.forEach(function (row) {
					var name = row.entity_type === 'teacher'
						? ((boot.teachers || []).find(function (t) { return Number(t.id) === Number(row.entity_id) }) || {}).full_name
						: ((boot.rooms || []).find(function (r) { return Number(r.id) === Number(row.entity_id) }) || {}).code
					html +=
						'<tr><td>' +
						escapeHtml((row.entity_type === 'teacher' ? 'Преподаватель: ' : 'Кабинет: ') + (name || row.entity_id)) +
						'</td><td>' +
						escapeHtml(row.day) +
						'</td><td>' +
						escapeHtml(String(row.start_time).slice(0, 5)) +
						'</td><td>' +
						escapeHtml(String(row.end_time).slice(0, 5)) +
						'</td><td>' +
						escapeHtml(row.note || '') +
						'</td><td><button type="button" class="button" data-edit="' +
						row.id +
						'">Изменить</button> <button type="button" class="button" data-del="' +
						row.id +
						'">Удалить</button></td></tr>'
				})
				html += '</tbody></table>'
				host.innerHTML = html
				var typeSelect = host.querySelector('[data-type]')
				var entitySelect = host.querySelector('[data-entity]')
				function fillEntities() {
					var items = typeSelect.value === 'teacher' ? boot.teachers : boot.rooms
					entitySelect.innerHTML = (items || [])
						.filter(function (item) { return Number(item.is_active) })
						.map(function (item) {
							var label = item.full_name || item.code
							return '<option value="' + item.id + '">' + escapeHtml(label) + '</option>'
						})
						.join('')
				}
				typeSelect.addEventListener('change', fillEntities)
				fillEntities()
				function reload() {
					api('/admin/availability').then(paint)
				}
				host.querySelector('[data-save]').addEventListener('click', function () {
					api('/admin/availability', {
						method: 'POST',
						body: {
							id: host.querySelector('[data-save]').getAttribute('data-id') || undefined,
							entity_type: typeSelect.value,
							entity_id: Number(entitySelect.value),
							day: host.querySelector('[data-day]').value,
							start_time: host.querySelector('[data-start]').value,
							end_time: host.querySelector('[data-end]').value,
							note: host.querySelector('[data-note]').value,
						},
					})
						.then(function () {
							notify('Недоступность сохранена.', 'ok')
							reload()
						})
						.catch(function (e) {
							notify(e.message, 'error')
						})
				})
				host.querySelectorAll('[data-edit]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						var row = rows.find(function (item) { return String(item.id) === btn.getAttribute('data-edit') })
						typeSelect.value = row.entity_type
						fillEntities()
						entitySelect.value = String(row.entity_id)
						host.querySelector('[data-day]').value = row.day
						host.querySelector('[data-start]').value = String(row.start_time).slice(0, 5)
						host.querySelector('[data-end]').value = String(row.end_time).slice(0, 5)
						host.querySelector('[data-note]').value = row.note || ''
						host.querySelector('[data-save]').setAttribute('data-id', row.id)
					})
				})
				host.querySelectorAll('[data-del]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						api('/admin/availability/' + btn.getAttribute('data-del'), { method: 'DELETE' })
							.then(reload)
							.catch(function (e) {
								notify(e.message, 'error')
							})
					})
				})
			}
			api('/admin/availability').then(paint)
		})
	}

	/* ---------- Editor ---------- */
	function closeDrawer() {
		var d = document.querySelector('.ads-drawer')
		if (d) d.remove()
		state.drawer = null
	}

	function hm(value) {
		return String(value || '').slice(0, 5)
	}

	function addDays(ymd, days) {
		var parts = String(ymd).split('-').map(Number)
		var dt = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2] + days))
		var month = String(dt.getUTCMonth() + 1).padStart(2, '0')
		var day = String(dt.getUTCDate()).padStart(2, '0')
		return dt.getUTCFullYear() + '-' + month + '-' + day
	}

	function timesOverlap(a0, a1, b0, b1) {
		return hm(a0) < hm(b1) && hm(b0) < hm(a1)
	}

	/**
	 * Same required/preferred split the server uses when it blocks publish.
	 */
	function subjectRoomSets(subjectId) {
		var required = []
		var preferred = []
		;((state.boot && state.boot.subject_rooms) || []).forEach(function (row) {
			if (Number(row.subject_id) !== Number(subjectId)) return
			if (row.constraint_type === 'required') required.push(Number(row.room_id))
			else preferred.push(Number(row.room_id))
		})
		return { required: required, preferred: preferred }
	}

	function availabilityHit(type, id, date, start, end) {
		var hit = null
		;((state.boot && state.boot.availability) || []).forEach(function (row) {
			if (row.entity_type !== type || Number(row.entity_id) !== Number(id) || row.day !== date) return
			if (timesOverlap(start, end, row.start_time, row.end_time)) hit = row
		})
		return hit
	}

	function resourceNote(field, id, period, ignoreLessonId, subjectId) {
		var reasons = []
		var suitable = true
		var preferred = false
		if (field === 'room_id' || field === 'teacher_id') {
			var busy = busyIds(period.id, field, ignoreLessonId)
			if (busy[Number(id)]) {
				suitable = false
				reasons.push('занят на этой паре')
			}
			var date = addDays(state.matrix.week.week_start, state.dayIndex)
			var block = availabilityHit(field === 'teacher_id' ? 'teacher' : 'room', id, date, period.start_time, period.end_time)
			if (block) {
				suitable = false
				reasons.push('недоступен' + (block.note ? ': ' + block.note : ''))
			}
		}
		if (field === 'room_id') {
			var sets = subjectRoomSets(subjectId)
			if (sets.required.length && sets.required.indexOf(Number(id)) === -1) {
				suitable = false
				reasons.push('не входит в обязательные кабинеты дисциплины')
			}
			if (sets.preferred.indexOf(Number(id)) !== -1) preferred = true
		}
		return { suitable: suitable, preferred: preferred, reasons: reasons }
	}

	function pickerHtml(field, label, items, selectedId) {
		var fit =
			field === 'subject_id'
				? ''
				: '<label class="ads-picker__tools"><input type="checkbox" data-fit="' +
					field +
					'" checked> Только доступные и подходящие</label>'
		return (
			'<div class="ads-picker" data-picker="' +
			field +
			'"><label>' +
			escapeHtml(label) +
			'<input type="search" data-search="' +
			field +
			'" placeholder="Поиск по названию"></label>' +
			fit +
			'<select data-f="' +
			field +
			'" size="6"></select><p class="ads-occ" data-occ="' +
			field +
			'"></p></div>'
		)
	}

	/**
	 * Rebuild one select from the current draft, subject constraints and availability.
	 * The lesson being edited is not treated as busy with itself.
	 */
	function fillPicker(drawer, field, items, selectedId, period, ignoreLessonId, subjectId) {
		var select = drawer.querySelector('[data-f="' + field + '"]')
		var sets = subjectRoomSets(subjectId)
		select.innerHTML = items
			.map(function (item) {
				if (!Number(item.is_active) && Number(item.id) !== Number(selectedId)) return ''
				var note = resourceNote(field, item.id, period, ignoreLessonId, subjectId)
				var tags = note.reasons.slice()
				if (note.preferred) tags.unshift('предпочтительный')
				var text = item.label + (tags.length ? ' — ' + tags.join(', ') : '')
				var sel = Number(selectedId) === Number(item.id) ? ' selected' : ''
				return (
					'<option value="' +
					item.id +
					'" data-label="' +
					escapeHtml(item.label).toLowerCase() +
					'" data-suitable="' +
					(note.suitable ? '1' : '0') +
					'"' +
					sel +
					'>' +
					escapeHtml(text) +
					'</option>'
				)
			})
			.join('')
		var fit = drawer.querySelector('[data-fit="' + field + '"]')
		var search = drawer.querySelector('[data-search="' + field + '"]')
		var occ = drawer.querySelector('[data-occ="' + field + '"]')
		var q = (search.value || '').toLowerCase()
		var onlyFit = !fit || fit.checked
		var visibleSuitable = 0
		Array.prototype.forEach.call(select.options, function (opt) {
			var match = !q || (opt.getAttribute('data-label') || '').indexOf(q) !== -1
			var suitable = opt.getAttribute('data-suitable') === '1'
			var keep = match && (!onlyFit || suitable || opt.selected)
			opt.hidden = !keep
			if (keep && suitable) visibleSuitable++
		})
		if (occ) {
			var current = select.selectedOptions[0]
			if (field === 'room_id' && sets.required.length && visibleSuitable === 0) {
				var names = sets.required
					.map(function (id) {
						var room = items.find(function (item) { return Number(item.id) === id })
						return room ? room.label : String(id)
					})
					.join(', ')
				occ.textContent = 'Нет подходящих кабинетов. Для дисциплины обязательны: ' + names + '. Они заняты, недоступны или отключены.'
			} else if (field !== 'subject_id' && visibleSuitable === 0) {
				occ.textContent = 'Нет доступных вариантов на этой паре: все подходящие записи заняты или недоступны.'
			} else if (current && current.getAttribute('data-suitable') !== '1') {
				occ.textContent = 'Текущий выбор не проходит проверку. ' + current.textContent
			} else if (field === 'room_id' && sets.required.length) {
				occ.textContent = 'Показаны кабинеты, разрешённые для выбранной дисциплины.'
			} else {
				occ.textContent = ''
			}
		}
	}

	function bindPicker(drawer, field, items, period, ignoreLessonId, subjectControl, initialId) {
		var search = drawer.querySelector('[data-search="' + field + '"]')
		var select = drawer.querySelector('[data-f="' + field + '"]')
		var fit = drawer.querySelector('[data-fit="' + field + '"]')
		function subjectId() {
			return subjectControl ? Number(subjectControl.value) : 0
		}
		function apply() {
			fillPicker(drawer, field, items, select.value || initialId, period, ignoreLessonId, subjectId())
		}
		search.addEventListener('input', apply)
		if (fit) fit.addEventListener('change', apply)
		select.addEventListener('change', function () {
			if (panel() === 'editor') {
				state.dirty = true
				var root = mount()
				if (root) statusBox(root, 'Есть несохранённые изменения в форме занятия.', 'warn')
			}
			apply()
			if (field === 'subject_id') {
				var roomSelect = drawer.querySelector('[data-f="room_id"]')
				if (roomSelect && drawer._rooms) {
					fillPicker(drawer, 'room_id', drawer._rooms, roomSelect.value, period, ignoreLessonId, Number(select.value))
				}
			}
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
		var subjects = (boot.subjects || []).map(function (s) {
			return { id: s.id, label: s.name, is_active: s.is_active }
		})
		var teachers = (boot.teachers || []).map(function (t) {
			return { id: t.id, label: t.full_name, is_active: t.is_active }
		})
		var rooms = (boot.rooms || []).map(function (r) {
			return { id: r.id, label: r.code + (r.name ? ' — ' + r.name : ''), is_active: r.is_active }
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
			pickerHtml('subject_id', 'Дисциплина') +
			pickerHtml('teacher_id', 'Преподаватель') +
			pickerHtml('room_id', 'Кабинет') +
			'<label>Статус<select data-f="status"><option value="planned">Планируется</option><option value="cancelled"' +
			(existing && existing.status === 'cancelled' ? ' selected' : '') +
			'>Отменено</option></select></label>' +
			'<div class="ads-notes" data-notes></div>' +
			'<div class="ads-drawer__actions"></div>'
		drawer._rooms = rooms
		var subjectControl = drawer.querySelector('[data-f="subject_id"]')
		bindPicker(drawer, 'subject_id', subjects, period, ignoreId, null, existing && existing.subject_id)
		bindPicker(drawer, 'teacher_id', teachers, period, ignoreId, null, existing && existing.teacher_id)
		bindPicker(drawer, 'room_id', rooms, period, ignoreId, subjectControl, existing && existing.room_id)
		function refreshNotes() {
			var host = drawer.querySelector('[data-notes]')
			if (!host) return
			var gid = Number(group.id)
			var sid = Number(drawer.querySelector('[data-f="subject_id"]').value)
			var tid = Number(drawer.querySelector('[data-f="teacher_id"]').value)
			var rid = Number(drawer.querySelector('[data-f="room_id"]').value)
			host.innerHTML = notesHtml([
				{ label: 'Группа', text: noteFor('groups', gid) },
				{ label: 'Дисциплина', text: noteFor('subjects', sid) },
				{ label: 'Преподаватель', text: noteFor('teachers', tid) },
				{ label: 'Кабинет', text: noteFor('rooms', rid) },
			])
		}
		;['subject_id', 'teacher_id', 'room_id'].forEach(function (field) {
			drawer.querySelector('[data-f="' + field + '"]').addEventListener('change', refreshNotes)
		})
		refreshNotes()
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
								showReport(root, res.conflicts)
								statusBox(root, 'Занятие сохранено в черновик. Блокирующих конфликтов: ' + res.conflicts.blocking.length + '.', 'warn')
							} else {
								if (res.conflicts) showReport(root, res.conflicts)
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
				var conflicted = false
				;((state.report && state.report.blocking) || []).forEach(function (entry) {
					;[entry.lesson, entry.other].forEach(function (ref) {
						if (!ref) return
						if (Number(ref.day_index) !== Number(state.dayIndex)) return
						if (Number(ref.group_id) === Number(g.id) && Number(ref.period_id) === Number(p.id)) conflicted = true
					})
				})
				if (conflicted) cls += ' is-conflict'
				else if (lesson && m.draft) {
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
			if (state.focus) {
				var cell = root.querySelector(
					'.ads-cell[data-g="' + state.focus.g + '"][data-p="' + state.focus.p + '"]'
				)
				if (cell) cell.scrollIntoView({ block: 'center', inline: 'center' })
				state.focus = null
			}
		})
	}

	function showReport(root, report) {
		state.report = report || { blocking: [], warnings: [] }
		var host = root.querySelector('[data-conflict-host]')
		if (!host) return
		var blocking = state.report.blocking || []
		var warnings = state.report.warnings || []
		var isEditor = panel() === 'editor'
		if (!blocking.length && !warnings.length) {
			host.innerHTML = ''
			if (isEditor) renderMatrix()
			return
		}
		var html =
			'<div class="ads-conflicts"><strong>Блокирующих конфликтов: ' +
			blocking.length +
			'. Предупреждений: ' +
			warnings.length +
			'.</strong>'
		function detailBlock(entry) {
			var parts = []
			if (entry.lesson) {
				parts.push(
					'Занятие: ' +
						(entry.lesson.weekday || '') +
						' ' +
						(entry.lesson.date ? String(entry.lesson.date).split('-').reverse().join('.') : '') +
						', пара ' +
						(entry.lesson.pair_no || '—') +
						', группа ' +
						(entry.lesson.group_name || '—') +
						', «' +
						(entry.lesson.subject_name || '—') +
						'», ' +
						(entry.lesson.teacher_name || '—') +
						', каб. ' +
						(entry.lesson.room_code || '—')
				)
			}
			if (entry.other) {
				parts.push(
					'Конфликт с: группа ' +
						(entry.other.group_name || '—') +
						', «' +
						(entry.other.subject_name || '—') +
						'», ' +
						(entry.other.teacher_name || '—') +
						', каб. ' +
						(entry.other.room_code || '—')
				)
			}
			if (entry.allowed_rooms && entry.allowed_rooms.length) {
				parts.push('Допустимые кабинеты: ' + entry.allowed_rooms.join(', '))
			}
			return parts.length ? '<div class="ads-conflict-detail">' + escapeHtml(parts.join(' · ')) + '</div>' : ''
		}
		function item(entry, warn) {
			html +=
				'<button type="button" class="button' +
				(warn ? ' is-warn-item' : '') +
				'" data-day="' +
				(entry.lesson && entry.lesson.day_index) +
				'" data-g="' +
				(entry.lesson && entry.lesson.group_id) +
				'" data-p="' +
				(entry.lesson && entry.lesson.period_id) +
				'">' +
				escapeHtml(entry.message) +
				detailBlock(entry) +
				'</button>'
		}
		blocking.forEach(function (entry) {
			item(entry, false)
		})
		warnings.forEach(function (entry) {
			item(entry, true)
		})
		html += '</div>'
		host.innerHTML = html
		if (isEditor) {
			host.querySelectorAll('button').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.dayIndex = Number(btn.getAttribute('data-day'))
					state.focus = { g: btn.getAttribute('data-g'), p: btn.getAttribute('data-p') }
					loadMatrix()
				})
			})
			renderMatrix()
		}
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
						return '<option value="' + w.id + '">' + escapeHtml(weekLabel(w)) + '</option>'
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
									state.report = null
									var conflictHost = root.querySelector('[data-conflict-host]')
									if (conflictHost) conflictHost.innerHTML = ''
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
								showReport(root, report)
								if (report.blocking && report.blocking.length) {
									statusBox(root, 'Блокирующих конфликтов: ' + report.blocking.length + '. Нажмите строку, чтобы открыть занятие.', 'error')
								} else if (report.warnings && report.warnings.length) {
									statusBox(root, 'Блокирующих конфликтов нет. Предупреждений: ' + report.warnings.length + '.', 'warn')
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
								var report = e.data && e.data.data && e.data.data.conflicts
								if (report) {
									showReport(root, report)
									statusBox(
										root,
										'Публикация не выполнена. Черновик сохранён. Блокирующих конфликтов: ' +
											((report.blocking && report.blocking.length) || 0) +
											'.',
										'error'
									)
									return
								}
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
			root.appendChild(el('div', { 'data-conflict-host': '1' }))
			root.appendChild(el('div', { 'data-matrix-host': '1' }))

			weekSelect.addEventListener('change', function () {
				state.weekId = Number(weekSelect.value) || null
				state.dayIndex = 0
				state.report = null
				var conflictHost = root.querySelector('[data-conflict-host]')
				if (conflictHost) conflictHost.innerHTML = ''
				if (state.weekId) loadMatrix()
			})
			if (boot.weeks && boot.weeks.length) {
				state.weekId = preferWeekId(boot.weeks, boot.current_monday || '')
				if (state.weekId) {
					weekSelect.value = String(state.weekId)
					loadMatrix()
				}
			}
		})
	}

	function renderReplacements() {
		var root = mount()
		root.innerHTML = '<p class="ads-muted">Оперативная замена сразу публикует новую версию недели. Внутренняя причина видна только сотрудникам и не попадает на публичные страницы.</p><div data-repl-app>Загрузка…</div>'
		var app = root.querySelector('[data-repl-app]')
		api('/admin/bootstrap').then(function (boot) {
			state.boot = boot
			var weeks = (boot.weeks || []).filter(function (w) {
				return w.published_version_id
			})
			var html =
				'<div class="ads-repl-desk">' +
				'<div class="ads-inline-form">' +
				'<label>Неделя<select data-week>' +
				weeks
					.map(function (w) {
						return '<option value="' + w.id + '">' + escapeHtml(weekLabel(w)) + '</option>'
					})
					.join('') +
				'</select></label>' +
				'<label>Дата<select data-day></select></label>' +
				'<label>Группа<select data-group><option value="">—</option>' +
				(boot.groups || [])
					.filter(function (g) {
						return Number(g.is_active)
					})
					.map(function (g) {
						return '<option value="' + g.id + '">' + escapeHtml(g.name) + '</option>'
					})
					.join('') +
				'</select></label>' +
				'<label>Пара<select data-period></select></label>' +
				'</div>' +
				'<div class="ads-conflicts" data-current>Выберите занятие.</div>' +
				'<div class="ads-inline-form">' +
				'<label>Тип замены<select data-type><option value="teacher">Преподаватель</option><option value="room">Кабинет</option><option value="subject">Дисциплина</option><option value="cancel">Отмена занятия</option></select></label>' +
				'</div>' +
				'<div data-value-host></div>' +
				'<label>Внутренняя причина (не публикуется)<textarea data-reason rows="2" placeholder="Например: болезнь преподавателя. Не показывается на сайте."></textarea></label>' +
				'<div class="ads-conflicts" data-preview></div>' +
				'<div class="ads-notes" data-repl-notes></div>' +
				'<div data-conflict-host></div>' +
				'<p><button type="button" class="button button-primary" data-apply>Применить замену</button></p>' +
				'<h2>История замен</h2>' +
				'<div class="ads-inline-form">' +
				'<label>Фильтр недели<select data-hist-week><option value="">Все недели</option>' +
				weeks
					.map(function (w) {
						return '<option value="' + w.id + '">' + escapeHtml(weekLabel(w)) + '</option>'
					})
					.join('') +
				'</select></label>' +
				'<label>Группа<select data-hist-group><option value="">Все</option>' +
				(boot.groups || [])
					.map(function (g) {
						return '<option value="' + g.id + '">' + escapeHtml(g.name) + '</option>'
					})
					.join('') +
				'</select></label>' +
				'<label>Тип<select data-hist-type><option value="">Все</option><option value="teacher">Преподаватель</option><option value="room">Кабинет</option><option value="subject">Дисциплина</option><option value="cancel">Отмена</option></select></label>' +
				'<button type="button" class="button" data-hist-reload>Обновить</button>' +
				'</div>' +
				'<div data-hist-table></div>' +
				'</div>'
			app.innerHTML = html

			var weekSelect = app.querySelector('[data-week]')
			var daySelect = app.querySelector('[data-day]')
			var groupSelect = app.querySelector('[data-group]')
			var periodSelect = app.querySelector('[data-period]')
			var typeSelect = app.querySelector('[data-type]')
			var valueHost = app.querySelector('[data-value-host]')
			var currentBox = app.querySelector('[data-current]')
			var previewBox = app.querySelector('[data-preview]')
			var notesBox = app.querySelector('[data-repl-notes]')
			var conflictHost = app.querySelector('[data-conflict-host]')
			var matrix = null
			var currentLesson = null

			var preferred = preferWeekId(weeks, boot.current_monday || '')
			if (preferred) weekSelect.value = String(preferred)

			function periods() {
				return (matrix && matrix.periods) || boot.periods || []
			}

			function fillDays() {
				var week = weeks.find(function (w) {
					return String(w.id) === weekSelect.value
				})
				var count = week ? Number(week.days_count || 6) : 6
				var start = week ? week.week_start : ''
				daySelect.innerHTML = ''
				for (var i = 0; i < count; i++) {
					var date = start ? addDays(start, i) : ''
					var label = dayName(i) + (date ? ' · ' + date.split('-').reverse().join('.') : '')
					daySelect.innerHTML += '<option value="' + i + '">' + escapeHtml(label) + '</option>'
				}
			}

			function fillPeriods() {
				periodSelect.innerHTML = periods()
					.map(function (p) {
						return (
							'<option value="' +
							p.id +
							'">' +
							escapeHtml(String(p.pair_no) + ' · ' + String(p.start_time).slice(0, 5) + '–' + String(p.end_time).slice(0, 5)) +
							'</option>'
						)
					})
					.join('')
			}

			function loadMatrix() {
				if (!weekSelect.value) return Promise.resolve()
				return api('/admin/weeks/' + weekSelect.value + '/matrix?day_index=' + daySelect.value + '&source=published').then(
					function (m) {
						matrix = m
						state.matrix = m
						state.dayIndex = Number(daySelect.value)
						fillPeriods()
						refreshCurrent()
						renderValuePicker()
					}
				)
			}

			function refreshCurrent() {
				var lesson = (matrix && matrix.all_lessons ? matrix.all_lessons : []).find(function (l) {
					return (
						Number(l.day_index) === Number(daySelect.value) &&
						Number(l.period_id) === Number(periodSelect.value) &&
						Number(l.group_id) === Number(groupSelect.value)
					)
				})
				currentLesson = lesson || null
				if (!lesson) {
					currentBox.textContent = 'На выбранных дате, группе и паре опубликованного занятия нет.'
					previewBox.textContent = ''
					notesBox.innerHTML = ''
					return
				}
				var subj = (boot.subjects || []).find(function (s) {
					return Number(s.id) === Number(lesson.subject_id)
				})
				var teacher = (boot.teachers || []).find(function (t) {
					return Number(t.id) === Number(lesson.teacher_id)
				})
				var room = (boot.rooms || []).find(function (r) {
					return Number(r.id) === Number(lesson.room_id)
				})
				currentBox.innerHTML =
					'<strong>Текущее занятие</strong><br>' +
					escapeHtml((subj && subj.name) || '—') +
					'<br>Преподаватель: ' +
					escapeHtml((teacher && teacher.full_name) || '—') +
					'<br>Кабинет: ' +
					escapeHtml((room && room.code) || '—') +
					(lesson.status === 'cancelled' ? '<br><em>Уже отменено</em>' : '')
				notesBox.innerHTML = notesHtml([
					{ label: 'Группа', text: noteFor('groups', lesson.group_id) },
					{ label: 'Дисциплина', text: noteFor('subjects', lesson.subject_id) },
					{ label: 'Преподаватель', text: noteFor('teachers', lesson.teacher_id) },
					{ label: 'Кабинет', text: noteFor('rooms', lesson.room_id) },
				])
				updatePreview()
			}

			function renderValuePicker() {
				if (typeSelect.value === 'cancel') {
					valueHost.innerHTML = '<p class="ads-muted">Занятие будет отмечено как отменённое в новой публикации.</p>'
					updatePreview()
					return
				}
				var field = typeSelect.value === 'teacher' ? 'teacher_id' : typeSelect.value === 'room' ? 'room_id' : 'subject_id'
				var label = typeSelect.value === 'teacher' ? 'Новый преподаватель' : typeSelect.value === 'room' ? 'Новый кабинет' : 'Новая дисциплина'
				var items =
					typeSelect.value === 'teacher'
						? (boot.teachers || []).map(function (t) {
								return { id: t.id, label: t.full_name, is_active: t.is_active }
							})
						: typeSelect.value === 'room'
							? (boot.rooms || []).map(function (r) {
									return { id: r.id, label: r.code + (r.name ? ' — ' + r.name : ''), is_active: r.is_active }
								})
							: (boot.subjects || []).map(function (s) {
									return { id: s.id, label: s.name, is_active: s.is_active }
								})
				valueHost.innerHTML = pickerHtml(field, label)
				var period = periods().find(function (p) {
					return Number(p.id) === Number(periodSelect.value)
				}) || { id: 0, start_time: '00:00', end_time: '00:00' }
				var subjectId = currentLesson ? currentLesson.subject_id : 0
				var subjectControl = null
				if (field === 'room_id') {
					// Fake subject control from current lesson.
					subjectControl = { value: subjectId }
				}
				bindPicker(valueHost, field, items, period, currentLesson && currentLesson.id, subjectControl, currentLesson && currentLesson[field])
				valueHost.querySelector('[data-f="' + field + '"]').addEventListener('change', updatePreview)
				updatePreview()
			}

			function updatePreview() {
				if (!currentLesson) {
					previewBox.textContent = ''
					return
				}
				var type = typeSelect.value
				var text = 'Будет опубликовано: '
				if (type === 'cancel') text += 'отмена занятия.'
				else {
					var select = valueHost.querySelector('select')
					var opt = select && select.selectedOptions[0]
					text += (type === 'teacher' ? 'преподаватель → ' : type === 'room' ? 'кабинет → ' : 'дисциплина → ') + ((opt && opt.textContent) || '—')
				}
				var week = weeks.find(function (w) {
					return String(w.id) === weekSelect.value
				})
				if (week && week.draft_version_id) {
					text += ' Внимание: у недели есть открытый черновик — он станет устаревшим.'
				}
				previewBox.textContent = text
			}

			function loadHistory() {
				var q =
					'/admin/replacements?week_id=' +
					encodeURIComponent(app.querySelector('[data-hist-week]').value || '') +
					'&group_id=' +
					encodeURIComponent(app.querySelector('[data-hist-group]').value || '') +
					'&change_type=' +
					encodeURIComponent(app.querySelector('[data-hist-type]').value || '')
				api(q).then(function (data) {
					var rows = data.items || []
					var table =
						'<table class="ads-table"><thead><tr><th>Дата занятия</th><th>Группа</th><th>Пара</th><th>Дисциплина</th><th>Тип</th><th>Было</th><th>Стало</th><th>Причина</th><th>Кто</th><th>Когда</th><th></th></tr></thead><tbody>'
					rows.forEach(function (row) {
						table +=
							'<tr><td>' +
							escapeHtml(row.lesson_date ? row.lesson_date.split('-').reverse().join('.') : '—') +
							'</td><td>' +
							escapeHtml(row.group_name) +
							'</td><td>' +
							escapeHtml(String(row.pair_no || '—')) +
							'</td><td>' +
							escapeHtml(row.subject_name) +
							'</td><td>' +
							escapeHtml(row.change_type) +
							'</td><td>' +
							escapeHtml(row.was) +
							'</td><td>' +
							escapeHtml(row.became) +
							'</td><td>' +
							escapeHtml(row.reason || '') +
							'</td><td>' +
							escapeHtml(row.actor || '') +
							'</td><td>' +
							escapeHtml(row.created_at || '') +
							'</td><td>'
						if (row.can_undo) {
							table += '<button type="button" class="button" data-undo="' + row.id + '" data-week="' + row.week_id + '">Отменить</button>'
						}
						table += '</td></tr>'
					})
					table += '</tbody></table>'
					app.querySelector('[data-hist-table]').innerHTML = table
					app.querySelectorAll('[data-undo]').forEach(function (btn) {
						btn.addEventListener('click', function () {
							var body = { change_log_id: Number(btn.getAttribute('data-undo')) }
							var week = weeks.find(function (w) {
								return String(w.id) === btn.getAttribute('data-week')
							})
							if (week && week.draft_version_id) {
								if (!confirm('У недели есть черновик. Отмена замены опубликует новую версию и сделает черновик устаревшим. Продолжить?')) return
								body.ack_stale_draft = true
							}
							if (!confirm('Отменить замену? Будет создана новая публикация с прежними значениями.')) return
							api('/admin/weeks/' + btn.getAttribute('data-week') + '/undo-replacement', { method: 'POST', body: body })
								.then(function () {
									notify('Отмена замены опубликована.', 'ok')
									return loadMatrix().then(loadHistory)
								})
								.catch(function (e) {
									var report = e.data && e.data.data && e.data.data.conflicts
									if (report) {
										state.report = report
										showReport(root, report)
									}
									notify(e.message, 'error')
								})
						})
					})
				})
			}

			app.querySelector('[data-apply]').addEventListener('click', function () {
				if (!currentLesson) return notify('Выберите существующее занятие.', 'warn')
				var body = {
					lesson_id: Number(currentLesson.id),
					day_index: Number(daySelect.value),
					period_id: Number(periodSelect.value),
					group_id: Number(groupSelect.value),
					change_type: typeSelect.value,
					reason: app.querySelector('[data-reason]').value,
				}
				if (typeSelect.value !== 'cancel') {
					var select = valueHost.querySelector('select')
					if (!select || !select.value) return notify('Выберите новое значение.', 'warn')
					if (typeSelect.value === 'teacher') body.teacher_id = Number(select.value)
					if (typeSelect.value === 'room') body.room_id = Number(select.value)
					if (typeSelect.value === 'subject') body.subject_id = Number(select.value)
				} else {
					body.cancel = true
				}
				var week = weeks.find(function (w) {
					return String(w.id) === weekSelect.value
				})
				function send(ack) {
					if (ack) body.ack_stale_draft = true
					api('/admin/weeks/' + weekSelect.value + '/replace', { method: 'POST', body: body })
						.then(function (res) {
							conflictHost.innerHTML = ''
							var summary = res.public_summary
								? summaryText(res.public_summary)
								: 'Замена опубликована.'
							notify(summary + (res.draft_stale ? ' Черновик недели теперь устарел.' : ''), 'ok')
							return api('/admin/bootstrap').then(function (b2) {
								state.boot = b2
								weeks = (b2.weeks || []).filter(function (w) {
									return w.published_version_id
								})
								return loadMatrix().then(loadHistory)
							})
						})
						.catch(function (e) {
							if (e.data && e.data.data && e.data.data.needs_ack_draft) {
								if (confirm(e.message + '\n\nПодтвердить замену и устаревание черновика?')) send(true)
								return
							}
							var report = e.data && e.data.data && e.data.data.conflicts
							if (report) {
								state.report = report
								showReport(root, report)
							}
							notify(e.message, 'error')
						})
				}
				send(false)
			})

			function summaryText(s) {
				return 'Замена опубликована и видна публично: ' + (s.group || '') + ' · ' + (s.change || '') + ' · ' + (s.detail || '')
			}

			weekSelect.addEventListener('change', function () {
				fillDays()
				loadMatrix().then(loadHistory)
			})
			daySelect.addEventListener('change', loadMatrix)
			groupSelect.addEventListener('change', refreshCurrent)
			periodSelect.addEventListener('change', function () {
				refreshCurrent()
				renderValuePicker()
			})
			typeSelect.addEventListener('change', renderValuePicker)
			app.querySelector('[data-hist-reload]').addEventListener('click', loadHistory)
			;['hist-week', 'hist-group', 'hist-type'].forEach(function (name) {
				app.querySelector('[data-' + name + ']').addEventListener('change', loadHistory)
			})

			fillDays()
			loadMatrix().then(loadHistory)
		})
	}

	function renderHistory() {
		var root = mount()
		root.innerHTML = ''
		api('/admin/bootstrap').then(function (boot) {
			var weekSelect = el('select')
			weekSelect.innerHTML = (boot.weeks || [])
				.map(function (w) {
					return '<option value="' + w.id + '">' + escapeHtml(weekLabel(w)) + '</option>'
				})
				.join('')
			var preferred = preferWeekId(boot.weeks || [], boot.current_monday || '')
			if (preferred) weekSelect.value = String(preferred)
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
							} else {
								html += '<span class="ads-muted">Восстановление доступно администратору</span>'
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
		else if (p === 'dir-groups')
			renderDirectory('groups', [
				{ name: 'name', label: 'Название' },
				{ name: 'code', label: 'Код' },
				{ name: 'internal_note', label: 'Служебный комментарий', kind: 'note' },
			])
		else if (p === 'dir-teachers')
			renderDirectory('teachers', [
				{ name: 'full_name', label: 'ФИО' },
				{ name: 'code', label: 'Код' },
				{ name: 'internal_note', label: 'Служебный комментарий', kind: 'note' },
			])
		else if (p === 'dir-subjects')
			renderDirectory('subjects', [
				{ name: 'name', label: 'Название' },
				{ name: 'code', label: 'Код' },
				{ name: 'internal_note', label: 'Служебный комментарий', kind: 'note' },
			])
		else if (p === 'dir-rooms')
			renderDirectory('rooms', [
				{ name: 'code', label: 'Номер' },
				{ name: 'name', label: 'Название' },
				{ name: 'building_id', label: 'Корпус', kind: 'building' },
				{ name: 'internal_note', label: 'Служебный комментарий', kind: 'note' },
			])
		else if (p === 'dir-buildings')
			renderDirectory('buildings', [
				{ name: 'name', label: 'Название' },
				{ name: 'code', label: 'Код' },
				{ name: 'internal_note', label: 'Служебный комментарий', kind: 'note' },
			])
		else if (p === 'periods') renderPeriods()
		else if (p === 'calendar') renderCalendar()
		else if (p === 'availability') renderAvailability()
		else if (p === 'replacements') renderReplacements()
		else if (p === 'history') renderHistory()
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot)
	} else {
		boot()
	}
})()
