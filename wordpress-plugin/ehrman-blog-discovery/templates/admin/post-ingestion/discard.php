<?php
/**
 * Post ingestion discard display.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view         = $ehrman_blog_discovery_context;
$confirmation = ! empty( $view['is_revision'] )
	? __( 'Cancel these changes and keep the approved metadata?', 'ehrman-blog-discovery' )
	: __( 'Discard this metadata draft? The WordPress post will not change.', 'ehrman-blog-discovery' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm('<?php echo esc_js( $confirmation ); ?>');">
	<input type="hidden" name="action" value="ehrman_ingestion_discard">
	<input type="hidden" name="draft_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>">
	<input type="hidden" name="revision" value="<?php echo esc_attr( $view['revision'] ); ?>">
	<?php wp_nonce_field( 'ehrman_ingestion_discard' ); ?>
	<button class="button button-link-delete" type="submit"><?php echo ! empty( $view['is_revision'] ) ? esc_html__( 'Cancel Changes', 'ehrman-blog-discovery' ) : esc_html__( 'Discard draft', 'ehrman-blog-discovery' ); ?></button>
</form>
