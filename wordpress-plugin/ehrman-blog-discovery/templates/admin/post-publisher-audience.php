<?php
/**
 * Native post audience selection.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view    = $ehrman_blog_discovery_context;
$choices = array(
	'all'      => __( 'All Users', 'ehrman-blog-discovery' ),
	'gold'     => __( 'Gold', 'ehrman-blog-discovery' ),
	'platinum' => __( 'Platinum', 'ehrman-blog-discovery' ),
);
?>
<div id="ehrman-post-audience">
	<fieldset class="ehrman-publisher-audience">
		<legend><?php esc_html_e( 'Audience', 'ehrman-blog-discovery' ); ?></legend>
		<?php foreach ( $choices as $value => $label ) : ?>
			<label><input type="radio" name="ehrman_audience" value="<?php echo esc_attr( $value ); ?>" <?php checked( $view['audience'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
		<?php endforeach; ?>
	</fieldset>
</div>
