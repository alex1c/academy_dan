<?php
/**
 * Portal home — operational info hub (not a copy of the official academy site).
 *
 * @package AcademyDanChild
 */

get_header('portal');
?>
<main id="academy-main">
	<?php get_template_part('template-parts/home', 'hero'); ?>
	<?php get_template_part('template-parts/home', 'quick-access'); ?>
	<?php get_template_part('template-parts/home', 'replacements'); ?>
	<?php get_template_part('template-parts/home', 'news'); ?>
</main>
<?php
get_footer('portal');
