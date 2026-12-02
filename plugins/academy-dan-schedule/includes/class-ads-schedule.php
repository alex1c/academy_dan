<?php
/**
 * Week lock protocol, drafts, publish, replacements, copy, restore, snapshots.
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Core schedule engine.
 */
class ADS_Schedule {
	/**
	 * Structured API/domain error with HTTP status.
	 *
	 * @param string               $message Message.
	 * @param int                  $status HTTP status.
	 * @param array<string,mixed>  $data Extra.
	 * @return WP_Error
	 */
	public static function err($message, $status = 400, $data = array()) {
		return new WP_Error(
			'ads_error',
			$message,
			array_merge(array('status' => $status), $data)
		);
	}

	/**
	 * @param int $week_id Week id.
	 * @return object|null
	 */
	public static function get_week($week_id) {
		global $wpdb;
		$table = ADS_DB::table('weeks');
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $week_id));
		return $row ?: null;
	}

	/**
	 * @param int $version_id Version id.
	 * @return object|null
	 */
	public static function get_version($version_id) {
		global $wpdb;
		$table = ADS_DB::table('schedule_versions');
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $version_id));
		return $row ?: null;
	}

	/**
	 * @param int $version_id Version.
	 * @return array<int,object>
	 */
	public static function get_lessons($version_id) {
		global $wpdb;
		$table = ADS_DB::table('lessons');
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE version_id = %d ORDER BY day_index, period_id, group_id",
				$version_id
			)
		);
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Ensure week row exists for (calendar, monday).
	 *
	 * @param int         $calendar_id Calendar.
	 * @param string      $week_start Any date; normalized to Monday.
	 * @param int|null    $period_set_id Period set.
	 * @return object Week row.
	 */
	public static function ensure_week($calendar_id, $week_start, $period_set_id = null) {
		global $wpdb;
		$monday = ADS_Calendar::monday_of($week_start);
		$table = ADS_DB::table('weeks');
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE calendar_id = %d AND week_start = %s",
				$calendar_id,
				$monday
			)
		);
		if ($row) {
			return $row;
		}
		if (!$period_set_id) {
			$period_set_id = ADS_Calendar::default_period_set_id();
		}
		if (!$period_set_id) {
			throw new RuntimeException('Сначала создайте сетку времени занятий.');
		}
		ADS_Calendar::assert_period_set_valid((int) $period_set_id);
		$now = ADS_DB::now();
		$ok = $wpdb->insert(
			$table,
			array(
				'calendar_id' => $calendar_id,
				'week_start' => $monday,
				'period_set_id' => (int) $period_set_id,
				'published_version_id' => null,
				'draft_version_id' => null,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array('%d', '%s', '%d', '%d', '%d', '%s', '%s')
		);
		if (false === $ok) {
			// Race: another request inserted the unique week.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE calendar_id = %d AND week_start = %s",
					$calendar_id,
					$monday
				)
			);
			if ($row) {
				return $row;
			}
			throw new RuntimeException('Не удалось создать неделю: ' . $wpdb->last_error);
		}
		return self::get_week((int) $wpdb->insert_id);
	}

	/**
	 * Run callback inside transaction with FOR UPDATE locks (sorted week ids).
	 *
	 * @param array<int,int> $week_ids Week ids to lock.
	 * @param callable       $callback function(array $locked_weeks_by_id): mixed
	 * @return mixed|WP_Error
	 */
	public static function with_week_locks(array $week_ids, callable $callback) {
		global $wpdb;

		$ids = array_values(array_unique(array_map('intval', $week_ids)));
		sort($ids, SORT_NUMERIC);
		if (!$ids) {
			return self::err('Не указаны недели для блокировки.');
		}

		$wpdb->query('START TRANSACTION');
		try {
			$locked = array();
			$table = ADS_DB::table('weeks');
			foreach ($ids as $id) {
				$row = $wpdb->get_row(
					$wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $id)
				);
				if (!$row) {
					throw new RuntimeException('Неделя не найдена: ' . $id);
				}
				$locked[$id] = $row;
			}
			$result = $callback($locked);
			if (is_wp_error($result)) {
				$wpdb->query('ROLLBACK');
				return $result;
			}
			$ok = $wpdb->query('COMMIT');
			if (false === $ok) {
				throw new RuntimeException('COMMIT failed: ' . $wpdb->last_error);
			}
			return $result;
		} catch (Throwable $e) {
			$wpdb->query('ROLLBACK');
			return self::err($e->getMessage(), 500);
		}
	}

	/**
	 * Create or return current draft for week. Expects optional revision check when mutating existing.
	 *
	 * @param int         $week_id Week.
	 * @param int|null    $expected_revision Required when draft already exists and client sends revision.
	 * @param string      $operation_type Operation label.
	 * @return object|WP_Error Version row.
	 */
	public static function ensure_draft($week_id, $expected_revision = null, $operation_type = 'create') {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id, $expected_revision, $operation_type) {
				global $wpdb;
				$week = $weeks[$week_id];
				if ($week->draft_version_id) {
					$draft = self::get_version((int) $week->draft_version_id);
					if (!$draft || $draft->status !== 'draft') {
						throw new RuntimeException('Черновик недели повреждён.');
					}
					if ($expected_revision !== null && (int) $draft->revision !== (int) $expected_revision) {
						return self::err(
							'Данные устарели. Обновите страницу и повторите изменение.',
							409,
							array('revision' => (int) $draft->revision)
						);
					}
					return $draft;
				}

				$now = ADS_DB::now();
				$vtable = ADS_DB::table('schedule_versions');
				$ok = $wpdb->insert(
					$vtable,
					array(
						'week_id' => $week_id,
						'status' => 'draft',
						'revision' => 1,
						'based_on_version_id' => $week->published_version_id,
						'source_published_version_id' => $week->published_version_id,
						'operation_type' => $operation_type,
						'created_at' => $now,
						'updated_at' => $now,
						'created_by' => get_current_user_id() ?: null,
					)
				);
				if (false === $ok) {
					throw new RuntimeException('Не удалось создать черновик: ' . $wpdb->last_error);
				}
				$vid = (int) $wpdb->insert_id;

				// Copy lessons from current publication into draft when present.
				if ($week->published_version_id) {
					self::copy_lessons((int) $week->published_version_id, $vid);
				}

				$wtable = ADS_DB::table('weeks');
				$u = $wpdb->update(
					$wtable,
					array(
						'draft_version_id' => $vid,
						'updated_at' => $now,
					),
					array('id' => $week_id)
				);
				if (false === $u) {
					throw new RuntimeException('Не удалось привязать черновик: ' . $wpdb->last_error);
				}
				return self::get_version($vid);
			}
		);
	}

	/**
	 * Copy lesson rows between versions.
	 *
	 * @param int $from_version Source.
	 * @param int $to_version Target.
	 */
	public static function copy_lessons($from_version, $to_version) {
		global $wpdb;
		$lessons = self::get_lessons($from_version);
		$table = ADS_DB::table('lessons');
		foreach ($lessons as $lesson) {
			$ok = $wpdb->insert(
				$table,
				array(
					'version_id' => $to_version,
					'day_index' => (int) $lesson->day_index,
					'period_id' => (int) $lesson->period_id,
					'group_id' => (int) $lesson->group_id,
					'subject_id' => (int) $lesson->subject_id,
					'teacher_id' => (int) $lesson->teacher_id,
					'room_id' => (int) $lesson->room_id,
					'status' => $lesson->status,
					'note' => $lesson->note,
				),
				array('%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s')
			);
			if (false === $ok) {
				throw new RuntimeException('Не удалось скопировать занятие: ' . $wpdb->last_error);
			}
		}
	}

	/**
	 * Upsert a lesson on the week draft.
	 *
	 * @param int                  $week_id Week.
	 * @param int                  $expected_revision Draft revision.
	 * @param array<string,mixed>  $lesson Lesson payload.
	 * @return array|WP_Error
	 */
	public static function upsert_lesson($week_id, $expected_revision, array $lesson) {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id, $expected_revision, $lesson) {
				global $wpdb;
				$week = $weeks[$week_id];
				if (!$week->draft_version_id) {
					return self::err('Сначала создайте черновик недели.', 400);
				}
				$draft = self::get_version((int) $week->draft_version_id);
				if (!$draft || $draft->status !== 'draft') {
					return self::err('Черновик недоступен.', 400);
				}
				if ((int) $draft->revision !== (int) $expected_revision) {
					return self::err(
						'Данные устарели. Обновите страницу и повторите изменение.',
						409,
						array('revision' => (int) $draft->revision)
					);
				}

				$period_id = (int) $lesson['period_id'];
				$periods = ADS_Calendar::periods_for_set((int) $week->period_set_id);
				$ok_period = false;
				foreach ($periods as $p) {
					if ((int) $p->id === $period_id) {
						$ok_period = true;
						break;
					}
				}
				if (!$ok_period) {
					return self::err('Выбранный период не принадлежит сетке этой недели.');
				}

				$data = array(
					'version_id' => (int) $draft->id,
					'day_index' => (int) $lesson['day_index'],
					'period_id' => $period_id,
					'group_id' => (int) $lesson['group_id'],
					'subject_id' => (int) $lesson['subject_id'],
					'teacher_id' => (int) $lesson['teacher_id'],
					'room_id' => (int) $lesson['room_id'],
					'status' => !empty($lesson['status']) ? sanitize_key($lesson['status']) : 'planned',
					'note' => isset($lesson['note']) ? sanitize_text_field($lesson['note']) : '',
				);
				if (!in_array($data['status'], array('planned', 'cancelled'), true)) {
					$data['status'] = 'planned';
				}

				$table = ADS_DB::table('lessons');
				$existing_id = 0;
				if (!empty($lesson['lesson_id'])) {
					$existing_id = (int) $lesson['lesson_id'];
				} elseif (!empty($lesson['id'])) {
					// Legacy body key. Must not be read as the week id.
					$existing_id = (int) $lesson['id'];
				}
				if (!$existing_id) {
					$existing_id = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$table}
							WHERE version_id = %d AND day_index = %d AND period_id = %d AND group_id = %d",
							$data['version_id'],
							$data['day_index'],
							$data['period_id'],
							$data['group_id']
						)
					);
				}

				if ($existing_id) {
					$u = $wpdb->update($table, $data, array('id' => $existing_id));
					if (false === $u) {
						throw new RuntimeException('Не удалось обновить занятие: ' . $wpdb->last_error);
					}
					$lesson_id = $existing_id;
				} else {
					$ins = $wpdb->insert($table, $data);
					if (false === $ins) {
						throw new RuntimeException('Не удалось сохранить занятие: ' . $wpdb->last_error);
					}
					$lesson_id = (int) $wpdb->insert_id;
				}

				// Validate conflicts for the whole draft (blocking returned to client; save still allowed for draft).
				$report = ADS_Conflicts::check_version((int) $draft->id, $week_id);

				$new_rev = (int) $draft->revision + 1;
				$vu = $wpdb->update(
					ADS_DB::table('schedule_versions'),
					array(
						'revision' => $new_rev,
						'updated_at' => ADS_DB::now(),
						'operation_type' => 'edit',
					),
					array('id' => (int) $draft->id)
				);
				if (false === $vu) {
					throw new RuntimeException('Не удалось обновить revision: ' . $wpdb->last_error);
				}
				$wpdb->update(ADS_DB::table('weeks'), array('updated_at' => ADS_DB::now()), array('id' => $week_id));

				return array(
					'lesson_id' => $lesson_id,
					'revision' => $new_rev,
					'conflicts' => $report,
				);
			}
		);
	}

	/**
	 * Delete a lesson from draft.
	 *
	 * @param int $week_id Week.
	 * @param int $expected_revision Revision.
	 * @param int $lesson_id Lesson.
	 * @return array|WP_Error
	 */
	public static function delete_lesson($week_id, $expected_revision, $lesson_id) {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id, $expected_revision, $lesson_id) {
				global $wpdb;
				$week = $weeks[$week_id];
				$draft = $week->draft_version_id ? self::get_version((int) $week->draft_version_id) : null;
				if (!$draft || $draft->status !== 'draft') {
					return self::err('Черновик недоступен.');
				}
				if ((int) $draft->revision !== (int) $expected_revision) {
					return self::err('Данные устарели. Обновите страницу и повторите изменение.', 409, array('revision' => (int) $draft->revision));
				}
				$table = ADS_DB::table('lessons');
				$row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$table} WHERE id = %d AND version_id = %d",
						$lesson_id,
						(int) $draft->id
					)
				);
				if (!$row) {
					return self::err('Занятие не найдено в черновике.', 404);
				}
				$del = $wpdb->delete($table, array('id' => $lesson_id), array('%d'));
				if (false === $del) {
					throw new RuntimeException('Не удалось удалить занятие: ' . $wpdb->last_error);
				}
				$new_rev = (int) $draft->revision + 1;
				$wpdb->update(
					ADS_DB::table('schedule_versions'),
					array('revision' => $new_rev, 'updated_at' => ADS_DB::now(), 'operation_type' => 'edit'),
					array('id' => (int) $draft->id)
				);
				return array(
					'revision' => $new_rev,
					'conflicts' => ADS_Conflicts::check_version((int) $draft->id, $week_id),
				);
			}
		);
	}

	/**
	 * Publish current draft atomically.
	 *
	 * @param int $week_id Week.
	 * @param int $expected_revision Draft revision.
	 * @return array|WP_Error
	 */
	public static function publish($week_id, $expected_revision) {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id, $expected_revision) {
				global $wpdb;
				$week = $weeks[$week_id];
				if (!$week->draft_version_id) {
					return self::err('Нет черновика для публикации.');
				}
				$draft = self::get_version((int) $week->draft_version_id);
				if (!$draft || $draft->status !== 'draft') {
					return self::err('Черновик недоступен.');
				}
				if ((int) $draft->revision !== (int) $expected_revision) {
					return self::err('Данные устарели. Обновите страницу и повторите публикацию.', 409, array('revision' => (int) $draft->revision));
				}

				$current_pub = $week->published_version_id ? (int) $week->published_version_id : null;
				$source = $draft->source_published_version_id !== null ? (int) $draft->source_published_version_id : null;
				if ($source !== $current_pub) {
					return self::err(
						'Черновик устарел: публикация изменилась (например, внесена замена). Создайте новый черновик из актуальной публикации.',
						409,
						array(
							'stale_draft' => true,
							'published_version_id' => $current_pub,
							'source_published_version_id' => $source,
						)
					);
				}

				$report = ADS_Conflicts::check_version((int) $draft->id, $week_id);
				if (!empty($report['blocking'])) {
					return self::err(
						'Публикация запрещена: есть блокирующие конфликты.',
						409,
						array('conflicts' => $report)
					);
				}

				$snapshot = self::build_snapshot($week, (int) $draft->id);
				$now = ADS_DB::now();
				$vtable = ADS_DB::table('schedule_versions');

				if ($current_pub) {
					$arch = $wpdb->update(
						$vtable,
						array('status' => 'archived', 'updated_at' => $now),
						array('id' => $current_pub, 'status' => 'published')
					);
					if (false === $arch) {
						throw new RuntimeException('Не удалось архивировать предыдущую публикацию: ' . $wpdb->last_error);
					}
				}

				$pub = $wpdb->update(
					$vtable,
					array(
						'status' => 'published',
						'snapshot_json' => wp_json_encode($snapshot, JSON_UNESCAPED_UNICODE),
						'published_at' => $now,
						'published_by' => get_current_user_id() ?: null,
						'operation_type' => 'publish',
						'updated_at' => $now,
						'revision' => (int) $draft->revision + 1,
					),
					array('id' => (int) $draft->id)
				);
				if (false === $pub) {
					throw new RuntimeException('Не удалось опубликовать: ' . $wpdb->last_error);
				}

				$wu = $wpdb->update(
					ADS_DB::table('weeks'),
					array(
						'published_version_id' => (int) $draft->id,
						'draft_version_id' => null,
						'updated_at' => $now,
					),
					array('id' => $week_id)
				);
				if (false === $wu) {
					throw new RuntimeException('Не удалось обновить указатель публикации: ' . $wpdb->last_error);
				}

				self::write_change_log(
					(int) $draft->id,
					'publish',
					'',
					null,
					array('lesson_count' => count($snapshot['lessons'])),
					''
				);
				ADS_DB::audit('publish', 'week', $week_id, array('version_id' => (int) $draft->id));

				return array(
					'published_version_id' => (int) $draft->id,
					'warnings' => $report['warnings'],
				);
			}
		);
	}

	/**
	 * Operational replacement → new published version.
	 *
	 * @param int                  $week_id Week.
	 * @param array<string,mixed>  $change Change payload.
	 * @return array|WP_Error
	 */
	public static function apply_replacement($week_id, array $change) {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id, $change) {
				global $wpdb;
				$week = $weeks[$week_id];
				if (!$week->published_version_id) {
					return self::err('Нет опубликованного расписания для замены.');
				}
				$prev = self::get_version((int) $week->published_version_id);
				if (!$prev || $prev->status !== 'published') {
					return self::err('Текущая публикация повреждена.');
				}
				// An open draft becomes stale after a replacement. Require an
				// explicit ack so the dispatcher does not lose unsaved work silently.
				if ($week->draft_version_id && empty($change['ack_stale_draft'])) {
					return self::err(
						'У недели есть открытый черновик. Замена сразу публикуется и сделает черновик устаревшим. Подтвердите, что это приемлемо, или сначала опубликуйте / сбросьте черновик.',
						409,
						array(
							'needs_ack_draft' => true,
							'draft_version_id' => (int) $week->draft_version_id,
						)
					);
				}

				$now = ADS_DB::now();
				$vtable = ADS_DB::table('schedule_versions');
				$ok = $wpdb->insert(
					$vtable,
					array(
						'week_id' => $week_id,
						'status' => 'draft', // temporary until validated
						'revision' => 1,
						'based_on_version_id' => (int) $prev->id,
						'source_published_version_id' => (int) $prev->id,
						'operation_type' => 'replacement',
						'operation_note' => isset($change['reason']) ? sanitize_text_field($change['reason']) : '',
						'created_at' => $now,
						'updated_at' => $now,
						'created_by' => get_current_user_id() ?: null,
					)
				);
				if (false === $ok) {
					throw new RuntimeException('Не удалось создать версию замены: ' . $wpdb->last_error);
				}
				$new_id = (int) $wpdb->insert_id;
				self::copy_lessons((int) $prev->id, $new_id);

				$lesson_id = (int) $change['lesson_id'];
				$ltable = ADS_DB::table('lessons');
				$lesson = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM {$ltable} WHERE id = %d AND version_id = %d",
						$lesson_id,
						$new_id
					)
				);
				// After copy, ids change — locate by slot key from change.
				// day_index 0 is Monday — empty() would skip it.
				if (!$lesson && array_key_exists('day_index', $change) && $change['day_index'] !== '' && $change['day_index'] !== null) {
					$lesson = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT * FROM {$ltable}
							WHERE version_id = %d AND day_index = %d AND period_id = %d AND group_id = %d",
							$new_id,
							(int) $change['day_index'],
							(int) $change['period_id'],
							(int) $change['group_id']
						)
					);
				}
				// Prefer slot from original published lesson id.
				if (!$lesson) {
					$orig = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT * FROM {$ltable} WHERE id = %d AND version_id = %d",
							(int) $change['lesson_id'],
							(int) $prev->id
						)
					);
					if ($orig) {
						$lesson = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT * FROM {$ltable}
								WHERE version_id = %d AND day_index = %d AND period_id = %d AND group_id = %d",
								$new_id,
								(int) $orig->day_index,
								(int) $orig->period_id,
								(int) $orig->group_id
							)
						);
					}
				}
				if (!$lesson) {
					return self::err('Занятие для замены не найдено.', 404);
				}

				$before = (array) $lesson;
				$update = array();
				$type = sanitize_key($change['change_type'] ?? 'other');
				if ($type === 'teacher' && isset($change['teacher_id'])) {
					$update['teacher_id'] = (int) $change['teacher_id'];
				} elseif ($type === 'room' && isset($change['room_id'])) {
					$update['room_id'] = (int) $change['room_id'];
				} elseif ($type === 'subject' && isset($change['subject_id'])) {
					$update['subject_id'] = (int) $change['subject_id'];
				} elseif ($type === 'cancel') {
					$update['status'] = 'cancelled';
				} else {
					if (isset($change['teacher_id'])) {
						$update['teacher_id'] = (int) $change['teacher_id'];
					}
					if (isset($change['room_id'])) {
						$update['room_id'] = (int) $change['room_id'];
					}
					if (isset($change['subject_id'])) {
						$update['subject_id'] = (int) $change['subject_id'];
					}
					if (!empty($change['cancel'])) {
						$update['status'] = 'cancelled';
					}
				}
				if (!$update) {
					return self::err('Не указаны изменения для замены.');
				}
				$note_by_type = array(
					'teacher' => 'replace:teacher',
					'room' => 'replace:room',
					'subject' => 'replace:subject',
					'cancel' => 'replace:cancel',
				);
				$update['note'] = $note_by_type[$type] ?? 'replace:other';
				if (!empty($change['restore_planned'])) {
					$update['status'] = 'planned';
					$update['note'] = '';
				}
				$same = true;
				foreach ($update as $field => $value) {
					$current = $lesson->{$field} ?? null;
					if ((string) $current !== (string) $value) {
						$same = false;
						break;
					}
				}
				if ($same) {
					$wpdb->delete($ltable, array('version_id' => $new_id), array('%d'));
					$wpdb->delete($vtable, array('id' => $new_id), array('%d'));
					return self::err('Замена не меняет занятие.');
				}
				$u = $wpdb->update($ltable, $update, array('id' => (int) $lesson->id));
				if (false === $u) {
					throw new RuntimeException('Не удалось применить замену: ' . $wpdb->last_error);
				}

				$report = ADS_Conflicts::check_version($new_id, $week_id);
				if (!empty($report['blocking'])) {
					// Leave previous publication intact; discard temp version rows.
					$wpdb->delete($ltable, array('version_id' => $new_id), array('%d'));
					$wpdb->delete($vtable, array('id' => $new_id), array('%d'));
					$first = $report['blocking'][0]['message'] ?? 'обнаружен конфликт';
					return self::err(
						sprintf(
							'Замена не опубликована: %d блокирующих конфликтов. %s',
							count($report['blocking']),
							$first
						),
						409,
						array('conflicts' => $report)
					);
				}

				$snapshot = self::build_snapshot($week, $new_id);
				$arch = $wpdb->update(
					$vtable,
					array('status' => 'archived', 'updated_at' => $now),
					array('id' => (int) $prev->id, 'status' => 'published')
				);
				if (false === $arch) {
					throw new RuntimeException('Не удалось архивировать предыдущую публикацию: ' . $wpdb->last_error);
				}
				$pub = $wpdb->update(
					$vtable,
					array(
						'status' => 'published',
						'snapshot_json' => wp_json_encode($snapshot, JSON_UNESCAPED_UNICODE),
						'published_at' => $now,
						'published_by' => get_current_user_id() ?: null,
						'updated_at' => $now,
					),
					array('id' => $new_id)
				);
				if (false === $pub) {
					throw new RuntimeException('Не удалось опубликовать замену: ' . $wpdb->last_error);
				}
				$wu = $wpdb->update(
					ADS_DB::table('weeks'),
					array(
						'published_version_id' => $new_id,
						'updated_at' => $now,
					),
					array('id' => $week_id)
				);
				if (false === $wu) {
					throw new RuntimeException('Не удалось обновить указатель публикации: ' . $wpdb->last_error);
				}

				// Existing draft (if any) becomes stale via source_published mismatch — intentional.
				$after = array_merge($before, $update);
				self::write_change_log(
					$new_id,
					'replacement',
					sprintf('d%d-p%d-g%d', (int) $lesson->day_index, (int) $lesson->period_id, (int) $lesson->group_id),
					$before,
					$after,
					isset($change['reason']) ? sanitize_text_field($change['reason']) : ''
				);
				ADS_DB::audit('replacement', 'week', $week_id, array('version_id' => $new_id, 'type' => $type));

				$public_detail = self::replacement_public_detail($before, array_merge($before, $update), $type);
				return array(
					'published_version_id' => $new_id,
					'warnings' => $report['warnings'],
					'draft_stale' => (bool) $week->draft_version_id,
					'public_summary' => $public_detail,
				);
			}
		);
	}

	/**
	 * Admin history of replacements from change_log + versions (not a second store).
	 *
	 * @param array<string,mixed> $args Filters.
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_replacements(array $args = array()) {
		global $wpdb;
		$clog = ADS_DB::table('change_log');
		$ver = ADS_DB::table('schedule_versions');
		$weeks = ADS_DB::table('weeks');
		$where = array("c.operation_type = 'replacement'");
		$params = array();
		if (!empty($args['week_id'])) {
			$where[] = 'v.week_id = %d';
			$params[] = (int) $args['week_id'];
		}
		$sql = "SELECT c.*, v.week_id, v.status AS version_status, v.published_at, v.published_by, v.operation_note, w.week_start
			FROM {$clog} c
			INNER JOIN {$ver} v ON v.id = c.version_id
			INNER JOIN {$weeks} w ON w.id = v.week_id
			WHERE " . implode(' AND ', $where) . '
			ORDER BY c.created_at DESC, c.id DESC
			LIMIT 200';
		if ($params) {
			$sql = $wpdb->prepare($sql, $params);
		}
		$rows = $wpdb->get_results($sql);
		$out = array();
		$type_filter = sanitize_key($args['change_type'] ?? '');
		$group_filter = !empty($args['group_id']) ? (int) $args['group_id'] : 0;
		foreach ((array) $rows as $row) {
			$before = $row->before_json ? json_decode($row->before_json, true) : array();
			$after = $row->after_json ? json_decode($row->after_json, true) : array();
			$item = self::enrich_replacement_row($row, $before, $after);
			if ($type_filter && $item['change_type'] !== $type_filter) {
				continue;
			}
			if ($group_filter && (int) $item['group_id'] !== $group_filter) {
				continue;
			}
			$out[] = $item;
			if (count($out) >= 100) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Reverse one replacement as a new published version when still safe.
	 *
	 * @param int  $week_id Week.
	 * @param int  $change_log_id change_log id.
	 * @param bool $ack_stale_draft Confirm open draft may go stale.
	 * @return array|WP_Error
	 */
	public static function undo_replacement($week_id, $change_log_id, $ack_stale_draft = false) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT c.*, v.week_id, v.status
				FROM ' . ADS_DB::table('change_log') . ' c
				INNER JOIN ' . ADS_DB::table('schedule_versions') . ' v ON v.id = c.version_id
				WHERE c.id = %d AND c.operation_type = %s',
				$change_log_id,
				'replacement'
			)
		);
		if (!$row || (int) $row->week_id !== (int) $week_id) {
			return self::err('Запись замены не найдена.', 404);
		}
		$before = $row->before_json ? json_decode($row->before_json, true) : null;
		$after = $row->after_json ? json_decode($row->after_json, true) : null;
		if (!is_array($before) || !is_array($after) || !array_key_exists('day_index', $after)) {
			return self::err('Нельзя отменить: в журнале нет достаточных данных о занятии.');
		}
		$week = self::get_week($week_id);
		if (!$week || !$week->published_version_id) {
			return self::err('Нет опубликованного расписания.');
		}
		$current_lessons = self::get_lessons((int) $week->published_version_id);
		$current = null;
		foreach ($current_lessons as $lesson) {
			if ((int) $lesson->day_index === (int) $after['day_index']
				&& (int) $lesson->period_id === (int) $after['period_id']
				&& (int) $lesson->group_id === (int) $after['group_id']
			) {
				$current = $lesson;
				break;
			}
		}
		if (!$current) {
			return self::err('Безопасная отмена невозможна: занятие больше не существует в актуальной публикации.');
		}
		// Safe only when the live lesson still matches the replacement result.
		foreach (array('subject_id', 'teacher_id', 'room_id', 'status') as $field) {
			if ((string) ($current->{$field}) !== (string) ($after[$field] ?? '')) {
				return self::err(
					'Безопасная отмена невозможна: после этой замены занятие уже меняли снова. Отмените более позднюю замену или исправьте занятие вручную.'
				);
			}
		}
		$change = array(
			'lesson_id' => (int) $current->id,
			'day_index' => (int) $after['day_index'],
			'period_id' => (int) $after['period_id'],
			'group_id' => (int) $after['group_id'],
			'reason' => 'Отмена замены #' . (int) $change_log_id,
			'ack_stale_draft' => $ack_stale_draft,
		);
		if (($before['status'] ?? '') === 'cancelled' || ($after['status'] ?? '') === 'cancelled') {
			if (($before['status'] ?? '') !== 'cancelled') {
				$change['change_type'] = 'other';
				$change['teacher_id'] = (int) $before['teacher_id'];
				$change['room_id'] = (int) $before['room_id'];
				$change['subject_id'] = (int) $before['subject_id'];
				// Restore planned by applying non-cancel fields; status must flip back.
			}
		}
		if ((int) ($before['teacher_id'] ?? 0) !== (int) ($after['teacher_id'] ?? 0)) {
			$change['change_type'] = 'teacher';
			$change['teacher_id'] = (int) $before['teacher_id'];
		} elseif ((int) ($before['room_id'] ?? 0) !== (int) ($after['room_id'] ?? 0)) {
			$change['change_type'] = 'room';
			$change['room_id'] = (int) $before['room_id'];
		} elseif ((int) ($before['subject_id'] ?? 0) !== (int) ($after['subject_id'] ?? 0)) {
			$change['change_type'] = 'subject';
			$change['subject_id'] = (int) $before['subject_id'];
		} elseif (($after['status'] ?? '') === 'cancelled' && ($before['status'] ?? '') !== 'cancelled') {
			// Undo cancel: restore previous resources as a multi-field update.
			$change['change_type'] = 'other';
			$change['teacher_id'] = (int) $before['teacher_id'];
			$change['room_id'] = (int) $before['room_id'];
			$change['subject_id'] = (int) $before['subject_id'];
		} else {
			return self::err('Нельзя определить обратное изменение для этой записи.');
		}
		// apply_replacement always sets status from cancel type; for undo of cancel we need planned.
		if (($after['status'] ?? '') === 'cancelled') {
			return self::undo_cancel_replacement($week_id, $current, $before, $change);
		}
		return self::apply_replacement($week_id, $change);
	}

	/**
	 * Restore a cancelled lesson by publishing a new replacement version.
	 *
	 * @param int                 $week_id Week.
	 * @param object              $current Current lesson.
	 * @param array<string,mixed> $before Prior state.
	 * @param array<string,mixed> $change Ack flags / reason.
	 * @return array|WP_Error
	 */
	private static function undo_cancel_replacement($week_id, $current, array $before, array $change) {
		$payload = array(
			'lesson_id' => (int) $current->id,
			'day_index' => (int) $current->day_index,
			'period_id' => (int) $current->period_id,
			'group_id' => (int) $current->group_id,
			'change_type' => 'other',
			'teacher_id' => (int) $before['teacher_id'],
			'room_id' => (int) $before['room_id'],
			'subject_id' => (int) $before['subject_id'],
			'reason' => $change['reason'] ?? '',
			'ack_stale_draft' => !empty($change['ack_stale_draft']),
			'restore_planned' => true,
		);
		return self::apply_replacement($week_id, $payload);
	}

	/**
	 * @param array<string,mixed> $before Before.
	 * @param array<string,mixed> $after After.
	 * @param string              $type Change type.
	 * @return array<string,string>
	 */
	private static function replacement_public_detail(array $before, array $after, $type) {
		$group = ADS_Directories::get('groups', (int) ($after['group_id'] ?? 0));
		$subject = ADS_Directories::get('subjects', (int) ($after['subject_id'] ?? ($before['subject_id'] ?? 0)));
		$teacher = ADS_Directories::get('teachers', (int) ($after['teacher_id'] ?? 0));
		$room = ADS_Directories::get('rooms', (int) ($after['room_id'] ?? 0));
		$change = 'Замена';
		$detail = $subject ? $subject->name : 'Изменение';
		if ($type === 'cancel' || ($after['status'] ?? '') === 'cancelled') {
			$change = 'Отмена занятия';
			$detail = ($subject ? $subject->name : 'Занятие') . ' — отмена занятия';
		} elseif ($type === 'room') {
			$change = 'Замена кабинета';
			$detail = ($subject ? $subject->name : 'Дисциплина') . ' — кабинет: ' . ($room ? $room->code : '—');
		} elseif ($type === 'teacher') {
			$change = 'Замена преподавателя';
			$detail = ($subject ? $subject->name : 'Дисциплина') . ' — преподаватель: ' . ($teacher ? $teacher->full_name : '—');
		} elseif ($type === 'subject') {
			$change = 'Замена дисциплины';
			$detail = 'Дисциплина: ' . ($subject ? $subject->name : '—');
		}
		return array(
			'group' => $group ? $group->name : '—',
			'change' => $change,
			'detail' => $detail,
		);
	}

	/**
	 * @param object              $row Log row.
	 * @param array<string,mixed> $before Before.
	 * @param array<string,mixed> $after After.
	 * @return array<string,mixed>
	 */
	private static function enrich_replacement_row($row, array $before, array $after) {
		$group = ADS_Directories::get('groups', (int) ($after['group_id'] ?? 0));
		$subject = ADS_Directories::get('subjects', (int) ($after['subject_id'] ?? ($before['subject_id'] ?? 0)));
		$period = null;
		if (!empty($after['period_id'])) {
			global $wpdb;
			$period = $wpdb->get_row(
				$wpdb->prepare('SELECT * FROM ' . ADS_DB::table('periods') . ' WHERE id = %d', (int) $after['period_id'])
			);
		}
		$type = 'other';
		$was = '';
		$became = '';
		if (($after['status'] ?? '') === 'cancelled' || ($after['note'] ?? '') === 'replace:cancel') {
			$type = 'cancel';
			$was = 'проводится';
			$became = 'отменено';
		} elseif ((int) ($before['room_id'] ?? 0) !== (int) ($after['room_id'] ?? 0)) {
			$type = 'room';
			$rb = ADS_Directories::get('rooms', (int) ($before['room_id'] ?? 0));
			$ra = ADS_Directories::get('rooms', (int) ($after['room_id'] ?? 0));
			$was = $rb ? $rb->code : '—';
			$became = $ra ? $ra->code : '—';
		} elseif ((int) ($before['teacher_id'] ?? 0) !== (int) ($after['teacher_id'] ?? 0)) {
			$type = 'teacher';
			$tb = ADS_Directories::get('teachers', (int) ($before['teacher_id'] ?? 0));
			$ta = ADS_Directories::get('teachers', (int) ($after['teacher_id'] ?? 0));
			$was = $tb ? $tb->full_name : '—';
			$became = $ta ? $ta->full_name : '—';
		} elseif ((int) ($before['subject_id'] ?? 0) !== (int) ($after['subject_id'] ?? 0)) {
			$type = 'subject';
			$sb = ADS_Directories::get('subjects', (int) ($before['subject_id'] ?? 0));
			$sa = ADS_Directories::get('subjects', (int) ($after['subject_id'] ?? 0));
			$was = $sb ? $sb->name : '—';
			$became = $sa ? $sa->name : '—';
		}
		$actor = '';
		if ($row->actor_id) {
			$user = get_userdata((int) $row->actor_id);
			$actor = $user ? $user->display_name : ('#' . (int) $row->actor_id);
		}
		$date = '';
		if (!empty($row->week_start) && array_key_exists('day_index', $after)) {
			$date = ADS_Calendar::date_for_day_index($row->week_start, (int) $after['day_index']);
		}
		return array(
			'id' => (int) $row->id,
			'version_id' => (int) $row->version_id,
			'week_id' => (int) $row->week_id,
			'week_start' => $row->week_start,
			'version_status' => $row->version_status,
			'lesson_date' => $date,
			'day_index' => (int) ($after['day_index'] ?? -1),
			'group_id' => (int) ($after['group_id'] ?? 0),
			'group_name' => $group ? $group->name : '—',
			'pair_no' => $period ? (int) $period->pair_no : null,
			'period_id' => (int) ($after['period_id'] ?? 0),
			'subject_name' => $subject ? $subject->name : '—',
			'change_type' => $type,
			'was' => $was,
			'became' => $became,
			'reason' => (string) $row->reason,
			'actor' => $actor,
			'created_at' => $row->created_at,
			'can_undo' => $row->version_status === 'published',
		);
	}

	/**
	 * Copy published source week into target week draft.
	 *
	 * @param int   $source_week_id Source.
	 * @param int   $target_week_id Target.
	 * @param bool  $overwrite_draft Confirm overwrite.
	 * @param array $drop_day_indexes Explicit day indexes to drop (e.g. Saturday when going 6→5).
	 * @return array|WP_Error
	 */
	public static function copy_week($source_week_id, $target_week_id, $overwrite_draft = false, $drop_day_indexes = array()) {
		return self::with_week_locks(
			array($source_week_id, $target_week_id),
			function ($weeks) use ($source_week_id, $target_week_id, $overwrite_draft, $drop_day_indexes) {
				global $wpdb;
				$src = $weeks[$source_week_id];
				$dst = $weeks[$target_week_id];
				if (!$src->published_version_id) {
					return self::err('В исходной неделе нет публикации для копирования.');
				}
				if ($dst->draft_version_id && !$overwrite_draft) {
					return self::err(
						'В целевой неделе уже есть черновик. Подтвердите перезапись.',
						409,
						array('needs_confirm' => true)
					);
				}

				$src_lessons = self::get_lessons((int) $src->published_version_id);
				$problems = array();
				$kept = array();
				foreach ($src_lessons as $lesson) {
					$di = (int) $lesson->day_index;
					if (in_array($di, array_map('intval', $drop_day_indexes), true)) {
						continue;
					}
					if (!ADS_Calendar::is_teaching_day_index((int) $dst->calendar_id, $dst->week_start, $di)) {
						$problems[] = array(
							'day_index' => $di,
							'group_id' => (int) $lesson->group_id,
							'period_id' => (int) $lesson->period_id,
							'message' => 'День отсутствует в целевом учебном календаре.',
						);
						continue;
					}
					// Period must exist in target grid (same id or same pair_no).
					$periods = ADS_Calendar::periods_for_set((int) $dst->period_set_id);
					$period_ok = false;
					$mapped_period = (int) $lesson->period_id;
					foreach ($periods as $p) {
						if ((int) $p->id === (int) $lesson->period_id) {
							$period_ok = true;
							break;
						}
					}
					if (!$period_ok) {
						$src_periods = ADS_Calendar::periods_for_set((int) $src->period_set_id);
						$pair = null;
						foreach ($src_periods as $sp) {
							if ((int) $sp->id === (int) $lesson->period_id) {
								$pair = (int) $sp->pair_no;
								break;
							}
						}
						foreach ($periods as $p) {
							if ($pair !== null && (int) $p->pair_no === $pair) {
								$mapped_period = (int) $p->id;
								$period_ok = true;
								break;
							}
						}
					}
					if (!$period_ok) {
						$problems[] = array(
							'day_index' => $di,
							'group_id' => (int) $lesson->group_id,
							'period_id' => (int) $lesson->period_id,
							'message' => 'Период не найден в целевой сетке времени.',
						);
						continue;
					}
					$clone = clone $lesson;
					$clone->period_id = $mapped_period;
					$kept[] = $clone;
				}

				if ($problems && empty($drop_day_indexes)) {
					return self::err(
						'Копирование требует решения по занятиям, не совместимым с целевой неделей.',
						409,
						array('problems' => $problems)
					);
				}

				if ($dst->draft_version_id) {
					$wpdb->delete(ADS_DB::table('lessons'), array('version_id' => (int) $dst->draft_version_id), array('%d'));
					$wpdb->delete(ADS_DB::table('schedule_versions'), array('id' => (int) $dst->draft_version_id), array('%d'));
				}

				$now = ADS_DB::now();
				$ins = $wpdb->insert(
					ADS_DB::table('schedule_versions'),
					array(
						'week_id' => $target_week_id,
						'status' => 'draft',
						'revision' => 1,
						'based_on_version_id' => (int) $src->published_version_id,
						'source_published_version_id' => $dst->published_version_id,
						'operation_type' => 'copy',
						'created_at' => $now,
						'updated_at' => $now,
						'created_by' => get_current_user_id() ?: null,
					)
				);
				if (false === $ins) {
					throw new RuntimeException('Не удалось создать черновик копии: ' . $wpdb->last_error);
				}
				$vid = (int) $wpdb->insert_id;
				$ltable = ADS_DB::table('lessons');
				foreach ($kept as $lesson) {
					$ok = $wpdb->insert(
						$ltable,
						array(
							'version_id' => $vid,
							'day_index' => (int) $lesson->day_index,
							'period_id' => (int) $lesson->period_id,
							'group_id' => (int) $lesson->group_id,
							'subject_id' => (int) $lesson->subject_id,
							'teacher_id' => (int) $lesson->teacher_id,
							'room_id' => (int) $lesson->room_id,
							'status' => $lesson->status,
							'note' => $lesson->note,
						)
					);
					if (false === $ok) {
						throw new RuntimeException('Не удалось скопировать занятие: ' . $wpdb->last_error);
					}
				}

				$wpdb->update(
					ADS_DB::table('weeks'),
					array('draft_version_id' => $vid, 'updated_at' => $now),
					array('id' => $target_week_id)
				);

				$report = ADS_Conflicts::check_version($vid, $target_week_id);
				return array(
					'draft_version_id' => $vid,
					'revision' => 1,
					'conflicts' => $report,
					'skipped_problems' => $problems,
				);
			}
		);
	}

	/**
	 * Create draft from historical published/archived version (restore).
	 *
	 * @param int  $week_id Week.
	 * @param int  $version_id Historical version.
	 * @param bool $overwrite_draft Confirm.
	 * @return array|WP_Error
	 */
	public static function restore_to_draft($week_id, $version_id, $overwrite_draft = false) {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id, $version_id, $overwrite_draft) {
				global $wpdb;
				$week = $weeks[$week_id];
				$hist = self::get_version($version_id);
				if (!$hist || (int) $hist->week_id !== $week_id) {
					return self::err('Историческая версия не найдена.', 404);
				}
				if (!in_array($hist->status, array('published', 'archived'), true)) {
					return self::err('Восстанавливать можно только опубликованные или архивные версии.');
				}
				if ($week->draft_version_id && !$overwrite_draft) {
					return self::err('Уже есть черновик. Подтвердите перезапись.', 409, array('needs_confirm' => true));
				}
				if ($week->draft_version_id) {
					$wpdb->delete(ADS_DB::table('lessons'), array('version_id' => (int) $week->draft_version_id), array('%d'));
					$wpdb->delete(ADS_DB::table('schedule_versions'), array('id' => (int) $week->draft_version_id), array('%d'));
				}
				$now = ADS_DB::now();
				$ins = $wpdb->insert(
					ADS_DB::table('schedule_versions'),
					array(
						'week_id' => $week_id,
						'status' => 'draft',
						'revision' => 1,
						'based_on_version_id' => $version_id,
						'source_published_version_id' => $week->published_version_id,
						'operation_type' => 'restore',
						'created_at' => $now,
						'updated_at' => $now,
						'created_by' => get_current_user_id() ?: null,
					)
				);
				if (false === $ins) {
					throw new RuntimeException('Не удалось создать черновик восстановления: ' . $wpdb->last_error);
				}
				$vid = (int) $wpdb->insert_id;
				self::copy_lessons($version_id, $vid);
				$wpdb->update(
					ADS_DB::table('weeks'),
					array('draft_version_id' => $vid, 'updated_at' => $now),
					array('id' => $week_id)
				);
				// Historical version untouched.
				return array(
					'draft_version_id' => $vid,
					'revision' => 1,
					'conflicts' => ADS_Conflicts::check_version($vid, $week_id),
				);
			}
		);
	}

	/**
	 * Discard draft and create fresh draft from current publication (resolve stale).
	 *
	 * @param int $week_id Week.
	 * @return array|WP_Error
	 */
	public static function reset_draft_from_published($week_id) {
		return self::with_week_locks(
			array($week_id),
			function ($weeks) use ($week_id) {
				global $wpdb;
				$week = $weeks[$week_id];
				if ($week->draft_version_id) {
					$wpdb->delete(ADS_DB::table('lessons'), array('version_id' => (int) $week->draft_version_id), array('%d'));
					$wpdb->delete(ADS_DB::table('schedule_versions'), array('id' => (int) $week->draft_version_id), array('%d'));
				}
				$wpdb->update(
					ADS_DB::table('weeks'),
					array('draft_version_id' => null, 'updated_at' => ADS_DB::now()),
					array('id' => $week_id)
				);
				// Re-read after pointer clear; nested lock not needed — still in same transaction.
				$week = $wpdb->get_row(
					$wpdb->prepare(
						'SELECT * FROM ' . ADS_DB::table('weeks') . ' WHERE id = %d FOR UPDATE',
						$week_id
					)
				);
				$now = ADS_DB::now();
				$ins = $wpdb->insert(
					ADS_DB::table('schedule_versions'),
					array(
						'week_id' => $week_id,
						'status' => 'draft',
						'revision' => 1,
						'based_on_version_id' => $week->published_version_id,
						'source_published_version_id' => $week->published_version_id,
						'operation_type' => 'create',
						'created_at' => $now,
						'updated_at' => $now,
						'created_by' => get_current_user_id() ?: null,
					)
				);
				if (false === $ins) {
					throw new RuntimeException('Не удалось создать черновик: ' . $wpdb->last_error);
				}
				$vid = (int) $wpdb->insert_id;
				if ($week->published_version_id) {
					self::copy_lessons((int) $week->published_version_id, $vid);
				}
				$wpdb->update(
					ADS_DB::table('weeks'),
					array('draft_version_id' => $vid, 'updated_at' => $now),
					array('id' => $week_id)
				);
				return array('draft_version_id' => $vid, 'revision' => 1);
			}
		);
	}

	/**
	 * Build immutable snapshot for publication.
	 *
	 * @param object $week Week row.
	 * @param int    $version_id Version.
	 * @return array<string,mixed>
	 */
	public static function build_snapshot($week, $version_id) {
		$lessons = self::get_lessons($version_id);
		$periods = ADS_Calendar::periods_for_set((int) $week->period_set_id);
		$period_map = array();
		foreach ($periods as $p) {
			$period_map[(int) $p->id] = $p;
		}
		$days_count = ADS_Calendar::days_count_for_week((int) $week->calendar_id, $week->week_start);
		$teaching = ADS_Calendar::teaching_days((int) $week->calendar_id, $week->week_start);

		$out_lessons = array();
		foreach ($lessons as $lesson) {
			$group = ADS_Directories::get('groups', (int) $lesson->group_id);
			$subject = ADS_Directories::get('subjects', (int) $lesson->subject_id);
			$teacher = ADS_Directories::get('teachers', (int) $lesson->teacher_id);
			$room = ADS_Directories::get('rooms', (int) $lesson->room_id);
			$building = $room ? ADS_Directories::get('buildings', (int) $room->building_id) : null;
			$period = $period_map[(int) $lesson->period_id] ?? null;
			$date = ADS_Calendar::date_for_day_index($week->week_start, (int) $lesson->day_index);
			$out_lessons[] = array(
				'lesson_id' => (int) $lesson->id,
				'day_index' => (int) $lesson->day_index,
				'date' => $date,
				'period_id' => (int) $lesson->period_id,
				'pair_no' => $period ? (int) $period->pair_no : null,
				'start_time' => $period ? substr($period->start_time, 0, 5) : null,
				'end_time' => $period ? substr($period->end_time, 0, 5) : null,
				'group_id' => (int) $lesson->group_id,
				'group_name' => $group ? $group->name : '',
				'subject_id' => (int) $lesson->subject_id,
				'subject_name' => $subject ? $subject->name : '',
				'teacher_id' => (int) $lesson->teacher_id,
				'teacher_name' => $teacher ? $teacher->full_name : '',
				'room_id' => (int) $lesson->room_id,
				'room_code' => $room ? $room->code : '',
				'room_name' => $room ? $room->name : '',
				'building_id' => $building ? (int) $building->id : null,
				'building_name' => $building ? $building->name : '',
				'status' => $lesson->status,
				'note' => $lesson->note,
			);
		}

		return array(
			'week_id' => (int) $week->id,
			'calendar_id' => (int) $week->calendar_id,
			'week_start' => $week->week_start,
			'days_count' => $days_count,
			'teaching_days' => $teaching,
			'period_set_id' => (int) $week->period_set_id,
			'periods' => array_map(
				function ($p) {
					return array(
						'id' => (int) $p->id,
						'pair_no' => (int) $p->pair_no,
						'start_time' => substr($p->start_time, 0, 5),
						'end_time' => substr($p->end_time, 0, 5),
					);
				},
				$periods
			),
			'lessons' => $out_lessons,
			'captured_at' => ADS_DB::now(),
		);
	}

	/**
	 * @param int                  $version_id Version.
	 * @param string               $operation_type Type.
	 * @param string               $lesson_key Key.
	 * @param array<string,mixed>|null $before Before.
	 * @param array<string,mixed>|null $after After.
	 * @param string               $reason Reason.
	 */
	public static function write_change_log($version_id, $operation_type, $lesson_key, $before, $after, $reason) {
		global $wpdb;
		$ok = $wpdb->insert(
			ADS_DB::table('change_log'),
			array(
				'version_id' => $version_id,
				'actor_id' => get_current_user_id() ?: null,
				'operation_type' => $operation_type,
				'lesson_key' => $lesson_key,
				'before_json' => $before ? wp_json_encode($before, JSON_UNESCAPED_UNICODE) : null,
				'after_json' => $after ? wp_json_encode($after, JSON_UNESCAPED_UNICODE) : null,
				'reason' => $reason,
				'created_at' => ADS_DB::now(),
			)
		);
		if (false === $ok) {
			throw new RuntimeException('Не удалось записать журнал изменений: ' . $wpdb->last_error);
		}
	}

	/**
	 * List weeks with optional calendar filter.
	 *
	 * @param int|null $calendar_id Calendar.
	 * @return array<int,object>
	 */
	public static function list_weeks($calendar_id = null) {
		global $wpdb;
		$table = ADS_DB::table('weeks');
		if ($calendar_id) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE calendar_id = %d ORDER BY week_start DESC",
					$calendar_id
				)
			);
		} else {
			$rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY week_start DESC");
		}
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Version history for a week.
	 *
	 * @param int $week_id Week.
	 * @return array<int,object>
	 */
	public static function list_versions($week_id) {
		global $wpdb;
		$table = ADS_DB::table('schedule_versions');
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, week_id, status, revision, operation_type, operation_note, published_at, published_by, created_at, created_by, based_on_version_id, source_published_version_id
				FROM {$table} WHERE week_id = %d ORDER BY id DESC",
				$week_id
			)
		);
		return is_array($rows) ? $rows : array();
	}

	/**
	 * Decode snapshot from published/archived version.
	 *
	 * @param int $version_id Version.
	 * @return array<string,mixed>|null
	 */
	public static function get_snapshot($version_id) {
		$ver = self::get_version($version_id);
		if (!$ver || empty($ver->snapshot_json)) {
			return null;
		}
		$data = json_decode($ver->snapshot_json, true);
		return is_array($data) ? $data : null;
	}
}
