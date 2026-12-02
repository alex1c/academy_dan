<?php
/**
 * Built-in help: public shortcode + staff instruction screens.
 *
 * Public help never includes server, backup, or security internals.
 * Dispatcher guide: ads_view_schedule_admin.
 * Admin guide: manage_options (portal administrators only).
 *
 * @package AcademyDanSchedule
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Help pages and shortcode.
 */
class ADS_Help {
	/**
	 * Hook registration.
	 */
	public static function init() {
		add_shortcode('academy_dan_help', array(__CLASS__, 'shortcode_user_help'));
		add_action('admin_menu', array(__CLASS__, 'menu'), 20);
	}

	/**
	 * Staff documentation submenu under «Расписание».
	 */
	public static function menu() {
		add_submenu_page(
			'ads-schedule',
			'Инструкция диспетчера',
			'Инструкция',
			'ads_view_schedule_admin',
			'ads-help',
			array(__CLASS__, 'render_dispatcher_guide')
		);
		add_submenu_page(
			'ads-schedule',
			'Инструкция администратора',
			'Инструкция админа',
			'manage_options',
			'ads-help-admin',
			array(__CLASS__, 'render_admin_guide')
		);
	}

	/**
	 * Public shortcode: concise user help (no ops/security details).
	 *
	 * @return string
	 */
	public static function shortcode_user_help() {
		$path = ADS_PLUGIN_DIR . 'docs/USER_HELP_SHORT_RU.html';
		if (!is_readable($path)) {
			return '<p>Справка временно недоступна. Откройте страницу «Расписание» и выберите группу, преподавателя или кабинет.</p>';
		}
		$html = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ($html === false) {
			return '';
		}
		// Allow a tight HTML subset already authored in-repo.
		$allowed = array(
			'h2' => array(),
			'h3' => array(),
			'p' => array(),
			'ul' => array(),
			'ol' => array(),
			'li' => array(),
			'strong' => array(),
			'em' => array(),
			'a' => array('href' => true),
			'table' => array(),
			'thead' => array(),
			'tbody' => array(),
			'tr' => array(),
			'th' => array(),
			'td' => array(),
			'code' => array(),
			'hr' => array(),
		);
		return '<div class="ads-public-help">' . wp_kses($html, $allowed) . '</div>';
	}

	/**
	 * Dispatcher manual (staff).
	 */
	public static function render_dispatcher_guide() {
		if (!ADS_Caps::can('ads_view_schedule_admin')) {
			wp_die('Недостаточно прав.');
		}
		self::render_markdown_screen(
			'Инструкция диспетчера',
			self::resolve_doc(array('DISPATCHER_GUIDE_RU.md'))
		);
	}

	/**
	 * Administrator manual — not exposed to dispatcher role.
	 */
	public static function render_admin_guide() {
		if (!current_user_can('manage_options')) {
			wp_die('Недостаточно прав.');
		}
		self::render_markdown_screen(
			'Инструкция администратора',
			self::resolve_doc(array('ADMIN_GUIDE_RU.md'))
		);
	}

	/**
	 * Prefer plugin-bundled copy; fall back to repo manuals on local bind-mount.
	 *
	 * @param array $names File basenames.
	 * @return string Absolute path or empty.
	 */
	private static function resolve_doc(array $names) {
		$candidates = array();
		foreach ($names as $name) {
			// Runtime reads the copy bundled under the plugin (keep in sync with docs/manuals/).
			$candidates[] = ADS_PLUGIN_DIR . 'docs/' . $name;
		}
		foreach ($candidates as $path) {
			if (is_readable($path)) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * @param string $title Screen title.
	 * @param string $path Markdown path.
	 */
	private static function render_markdown_screen($title, $path) {
		echo '<div class="wrap ads-help-wrap">';
		echo '<h1>' . esc_html($title) . '</h1>';
		if ($path === '') {
			echo '<p>Файл руководства не найден. Обратитесь к техническому специалисту.</p></div>';
			return;
		}
		$raw = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ($raw === false) {
			echo '<p>Не удалось прочитать руководство.</p></div>';
			return;
		}
		// Strip image markdown that points at repo-relative paths (optional offline view).
		$html = self::markdown_basic($raw);
		echo '<div class="ads-help-body" style="max-width:52rem;line-height:1.55">';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside markdown_basic
		echo '</div></div>';
	}

	/**
	 * Minimal Markdown → HTML for staff guides (headings, lists, tables, links, code).
	 * Not a full CommonMark parser — enough for our authored RU manuals.
	 *
	 * @param string $md Markdown.
	 * @return string Safe HTML.
	 */
	public static function markdown_basic($md) {
		$md = str_replace(array("\r\n", "\r"), "\n", $md);
		// Drop image lines — screenshots live in docs/manuals/images for PDF/print.
		$md = preg_replace('/^!\[.*$/m', '', $md);
		$lines = explode("\n", $md);
		$html = array();
		$in_ul = false;
		$in_ol = false;
		$in_table = false;
		$in_code = false;
		$code_buf = array();

		$close_lists = function () use (&$html, &$in_ul, &$in_ol) {
			if ($in_ul) {
				$html[] = '</ul>';
				$in_ul = false;
			}
			if ($in_ol) {
				$html[] = '</ol>';
				$in_ol = false;
			}
		};
		$close_table = function () use (&$html, &$in_table) {
			if ($in_table) {
				$html[] = '</tbody></table>';
				$in_table = false;
			}
		};

		foreach ($lines as $line) {
			// Fence open/close for fenced code blocks in staff manuals.
			if (preg_match('/^```/', $line) && !$in_code) {
				$close_lists();
				$close_table();
				$in_code = true;
				$code_buf = array();
				continue;
			}
			if ($in_code) {
				if (preg_match('/^```/', $line)) {
					$html[] = '<pre><code>' . esc_html(implode("\n", $code_buf)) . '</code></pre>';
					$in_code = false;
					continue;
				}
				$code_buf[] = $line;
				continue;
			}

			if (trim($line) === '') {
				$close_lists();
				$close_table();
				continue;
			}

			if (preg_match('/^\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)+\|?\s*$/', $line)) {
				// Table separator — skip.
				continue;
			}

			if (strpos($line, '|') !== false && preg_match('/\|/', $line)) {
				$cells = array_map('trim', explode('|', trim($line, " \t|")));
				if (!$in_table) {
					$close_lists();
					$html[] = '<table class="widefat striped" style="margin:1rem 0"><thead><tr>';
					foreach ($cells as $c) {
						$html[] = '<th>' . self::inline($c) . '</th>';
					}
					$html[] = '</tr></thead><tbody>';
					$in_table = true;
					// First row treated as header already consumed.
					continue;
				}
				$html[] = '<tr>';
				foreach ($cells as $c) {
					$html[] = '<td>' . self::inline($c) . '</td>';
				}
				$html[] = '</tr>';
				continue;
			} else {
				$close_table();
			}

			if (preg_match('/^(#{1,3})\s+(.*)$/', $line, $m)) {
				$close_lists();
				$level = strlen($m[1]) + 1; // h2–h4 under screen h1
				if ($level > 4) {
					$level = 4;
				}
				$html[] = '<h' . $level . '>' . self::inline($m[2]) . '</h' . $level . '>';
				continue;
			}

			if (preg_match('/^---+$/', $line)) {
				$close_lists();
				$html[] = '<hr />';
				continue;
			}

			if (preg_match('/^\d+\.\s+(.*)$/', $line, $m)) {
				if ($in_ul) {
					$html[] = '</ul>';
					$in_ul = false;
				}
				if (!$in_ol) {
					$html[] = '<ol>';
					$in_ol = true;
				}
				$html[] = '<li>' . self::inline($m[1]) . '</li>';
				continue;
			}

			if (preg_match('/^[-*]\s+(.*)$/', $line, $m)) {
				if ($in_ol) {
					$html[] = '</ol>';
					$in_ol = false;
				}
				if (!$in_ul) {
					$html[] = '<ul>';
					$in_ul = true;
				}
				$html[] = '<li>' . self::inline($m[1]) . '</li>';
				continue;
			}

			$close_lists();
			$html[] = '<p>' . self::inline($line) . '</p>';
		}

		$close_lists();
		$close_table();
		if ($in_code) {
			$html[] = '<pre><code>' . esc_html(implode("\n", $code_buf)) . '</code></pre>';
		}

		return implode("\n", $html);
	}

	/**
	 * Inline emphasis and links.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function inline($text) {
		$text = esc_html($text);
		$text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
		$text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
		$text = preg_replace(
			'/\[([^\]]+)\]\((https?:[^)\s]+)\)/',
			'<a href="$2" rel="noopener noreferrer">$1</a>',
			$text
		);
		return $text;
	}
}
