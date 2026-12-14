<?php
/**
 * Per-post metadata mode alongside the native publication settings.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view  = $ehrman_blog_discovery_context;
$modes = array(
	'manual'    => __( 'Manual', 'ehrman-blog-discovery' ),
	'automatic' => __( 'Automatic', 'ehrman-blog-discovery' ),
);
?>
<div id="ehrman-post-metadata-mode" class="misc-pub-section">
	<?php wp_nonce_field( 'ehrman-publisher-' . $view['post_id'], 'ehrman_publisher_nonce' ); ?>
	<?php if ( ! $view['locked'] ) : ?>
		<details><summary>
	<?php endif; ?>
	<span class="ehrman-mode-label"><?php esc_html_e( 'Metadata:', 'ehrman-blog-discovery' ); ?></span>
	<?php foreach ( $modes as $value => $label ) : ?>
		<span class="ehrman-mode-value" data-mode="<?php echo esc_attr( $value ); ?>"><strong><?php echo esc_html( $label ); ?></strong><?php echo $view['default'] === $value ? ' ' . esc_html__( '(site default)', 'ehrman-blog-discovery' ) : ''; ?></span>
	<?php endforeach; ?>
	<?php if ( ! $view['locked'] ) : ?>
		<span class="ehrman-mode-edit"><?php esc_html_e( 'Edit', 'ehrman-blog-discovery' ); ?><span class="screen-reader-text"> <?php esc_html_e( 'metadata generation', 'ehrman-blog-discovery' ); ?></span></span>
		</summary>
	<?php endif; ?>
	<fieldset class="ehrman-publisher-mode" <?php disabled( $view['locked'] ); ?> <?php echo $view['locked'] ? 'hidden' : ''; ?>>
		<legend class="screen-reader-text"><?php esc_html_e( 'Metadata Generation', 'ehrman-blog-discovery' ); ?></legend>
		<?php foreach ( $modes as $value => $label ) : ?>
			<label>
				<input type="radio" name="ehrman_metadata_mode" value="<?php echo esc_attr( $value ); ?>" <?php checked( $view['mode'], $value ); ?>>
				<?php echo esc_html( $label ); ?>
				<?php if ( $view['default'] === $value ) : ?>
					<span class="description"><?php esc_html_e( '(site default)', 'ehrman-blog-discovery' ); ?></span>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
	</fieldset>
	<?php if ( ! $view['locked'] ) : ?>
		</details>
	<?php endif; ?>
</div>
