<?php
/**
 * Portal 404.
 *
 * @package AcademyDanChild
 */

get_header('portal');
?>
<main id="ad-main" class="ad-page">
	<div class="ad-shell ad-error-page">
		<p class="ad-chip ad-chip--info">404</p>
		<h1><?php esc_html_e('Страница не найдена', 'academy-dan-child'); ?></h1>
		<p><?php esc_html_e('Проверьте адрес или вернитесь на главную портала.', 'academy-dan-child'); ?></p>
		<p>
			<a class="ad-btn ad-btn--primary" href="<?php echo esc_url(home_url('/')); ?>">
				<?php esc_html_e('На главную', 'academy-dan-child'); ?>
			</a>
			<a class="ad-btn ad-btn--ghost" href="<?php echo esc_url(home_url('/raspisanie/')); ?>">
				<?php esc_html_e('К расписанию', 'academy-dan-child'); ?>
			</a>
		</p>
	</div>
</main>
<?php
get_footer('portal');
