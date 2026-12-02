<?php
/**
 * Portal footer chrome.
 *
 * @package AcademyDanChild
 */

if (!defined('ABSPATH')) {
	exit;
}

$brand = academy_dan_branding();
$footer_class = 'academy-site-footer';
if (!is_front_page()) {
	$footer_class .= ' is-compact';
}
?>
<footer class="<?php echo esc_attr($footer_class); ?>" role="contentinfo">
	<div class="academy-shell academy-footer-grid">
		<div>
			<h2><?php echo esc_html($brand['org_short']); ?></h2>
			<p><?php echo esc_html($brand['portal_name']); ?></p>
			<p>
				<a href="<?php echo esc_url($brand['official_url']); ?>" rel="noopener noreferrer">
					<?php esc_html_e('Официальный сайт академии', 'academy-dan-child'); ?>
				</a>
			</p>
		</div>
		<div>
			<h2><?php esc_html_e('Контакты', 'academy-dan-child'); ?></h2>
			<ul>
				<li><?php echo esc_html($brand['phone']); ?></li>
				<li>
					<a href="<?php echo esc_url('mailto:' . $brand['email']); ?>">
						<?php echo esc_html($brand['email']); ?>
					</a>
				</li>
			</ul>
		</div>
		<div>
			<h2><?php esc_html_e('Разделы', 'academy-dan-child'); ?></h2>
			<?php
			wp_nav_menu(
				array(
					'theme_location' => 'academy_footer',
					'container' => false,
					'fallback_cb' => 'academy_dan_fallback_primary_menu',
					'depth' => 1,
				)
			);
			?>
		</div>
	</div>
	<div class="academy-shell academy-footer-note">
		<?php echo esc_html($brand['demo_notice']); ?>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
