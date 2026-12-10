<?php
/**
 * Public-preview choices on the publisher form.
 *
 * @var array{mode:string,words:int,paragraph:bool} $choice
 * @var array{words:int,paragraph:bool} $defaults
 * @var bool $managed
 * @var bool $legacy
 * @var string $preview_error
 * @var string $availability
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$choice        = $ehrman_blog_discovery_context['choice'];
$defaults      = $ehrman_blog_discovery_context['defaults'];
$managed       = $ehrman_blog_discovery_context['managed'];
$legacy        = $ehrman_blog_discovery_context['legacy'];
$preview_error = $ehrman_blog_discovery_context['error'];
$availability  = $ehrman_blog_discovery_context['availability'];

?>
<div id="ehrman-post-public-preview">
	<fieldset class="ehrman-publisher-preview" <?php disabled( $legacy ); ?>>
		<legend><?php esc_html_e( 'Public Preview', 'ehrman-blog-discovery' ); ?></legend>
		<label><input type="radio" name="ehrman_preview_mode" value="inherit" <?php checked( $choice['mode'], 'inherit' ); ?>>
		<?php
		/* translators: 1: word count, 2: paragraph behavior. */
		echo esc_html( sprintf( __( 'Use site defaults (%1$d words; %2$s)', 'ehrman-blog-discovery' ), $defaults['words'], $defaults['paragraph'] ? __( 'finish the paragraph', 'ehrman-blog-discovery' ) : __( 'exact word count', 'ehrman-blog-discovery' ) ) );
		?>
		</label>
		<label><input type="radio" name="ehrman_preview_mode" value="custom" <?php checked( $choice['mode'], 'custom' ); ?>> <?php esc_html_e( 'Customize this post', 'ehrman-blog-discovery' ); ?></label>
		<div data-preview-custom>
			<label for="ehrman-preview-words"><?php esc_html_e( 'Word count', 'ehrman-blog-discovery' ); ?></label>
			<input id="ehrman-preview-words" name="ehrman_preview_words" type="number" min="1" max="5000" step="1" value="<?php echo esc_attr( (string) $choice['words'] ); ?>">
			<label><input type="checkbox" name="ehrman_preview_paragraph" value="1" <?php checked( $choice['paragraph'] ); ?>> <?php esc_html_e( 'Finish the paragraph', 'ehrman-blog-discovery' ); ?></label>
		</div>
		<label><input type="radio" name="ehrman_preview_mode" value="public" <?php checked( $choice['mode'], 'public' ); ?>> <?php esc_html_e( 'Full article public', 'ehrman-blog-discovery' ); ?></label>
		<?php if ( $managed ) : ?>
			<button type="submit" class="button" name="save" value="ehrman-preview" id="ehrman-preview-reapply"><?php esc_html_e( 'Reapply Preview', 'ehrman-blog-discovery' ); ?></button>
		<?php endif; ?>
	</fieldset>
	<?php
	if ( $legacy ) :
		?>
		<p><?php esc_html_e( 'Existing access codes are preserved. Review them manually before using automatic preview placement.', 'ehrman-blog-discovery' ); ?></p><?php endif; ?>
	<?php
	if ( $preview_error ) :
		?>
		<div class="notice notice-error inline" role="alert"><p><?php echo esc_html( $preview_error ); ?></p></div><?php endif; ?>
	<?php
	if ( $availability ) :
		?>
		<p class="description" data-preview-availability><?php echo esc_html( $availability ); ?></p><?php endif; ?>
</div>
