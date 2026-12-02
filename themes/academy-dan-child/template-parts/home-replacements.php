<?php
/**
 * Replacements teaser with structured demo rows and empty state.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$items = class_exists('ADS_Public')
	? ADS_Public::replacements_payload(array('limit' => 5))
	: array_slice(academy_dan_demo_replacements(), 0, 5);
$from_plugin = class_exists('ADS_Public');
?>
<section class="ad-section ad-section--muted" aria-labelledby="ad-repl-title">
	<div class="ad-shell">
		<div class="ad-section__head">
			<div>
				<h2 id="ad-repl-title"><?php esc_html_e('Актуальные замены', 'academy-dan-child'); ?></h2>
				<p><?php esc_html_e('Только действующие изменения по опубликованному расписанию.', 'academy-dan-child'); ?></p>
			</div>
			<a class="ad-btn ad-btn--ghost" href="<?php echo esc_url(home_url('/zameny/')); ?>">
				<?php esc_html_e('Все замены', 'academy-dan-child'); ?>
			</a>
		</div>

		<?php if (empty($items)) : ?>
			<div class="ad-alert ad-alert--empty" role="status">
				<?php esc_html_e('На данный момент опубликованных замен нет', 'academy-dan-child'); ?>
			</div>
		<?php else : ?>
			<div class="ad-repl-list">
				<?php foreach ($items as $item) : ?>
					<article class="ad-repl-item">
						<div>
							<div class="ad-repl-item__top">
								<p class="ad-meta">
									<time><?php echo esc_html($item['date']); ?></time>
									<span><?php echo esc_html($item['group']); ?></span>
									<span><?php echo esc_html($item['pair']); ?> <?php esc_html_e('пара', 'academy-dan-child'); ?></span>
								</p>
								<span class="ad-chip ad-chip--replace"><?php echo esc_html($item['change']); ?></span>
							</div>
							<h3 class="ad-repl-item__title"><?php echo esc_html($item['detail']); ?></h3>
						</div>
						<a href="<?php echo esc_url($item['url']); ?>">
							<?php esc_html_e('Подробнее', 'academy-dan-child'); ?>
						</a>
					</article>
				<?php endforeach; ?>
			</div>
			<?php if (!$from_plugin) : ?>
				<p class="ad-finder__hint" style="margin-top:1rem;">
					<?php esc_html_e('Примеры демонстрационные и не относятся к официальному расписанию.', 'academy-dan-child'); ?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</section>
