<?php
/**
 * Private proofreading choice, saved with the native post form.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view = $ehrman_blog_discovery_context;
?>
<div id="ehrman-post-proofreading">
	<?php wp_nonce_field( 'ehrman-proofreading-' . $view['post_id'], 'ehrman_proofreading_nonce', false ); ?>
	<label for="ehrman-proofreading-status"><?php esc_html_e( 'Proofreading Status', 'ehrman-blog-discovery' ); ?></label>
	<select id="ehrman-proofreading-status" name="ehrman_proofreading_status">
		<option value="in_progress" <?php selected( $view['status'], 'in_progress' ); ?>><?php esc_html_e( 'In Progress', 'ehrman-blog-discovery' ); ?></option>
		<option value="complete" <?php selected( $view['status'], 'complete' ); ?>><?php esc_html_e( 'Complete', 'ehrman-blog-discovery' ); ?></option>
	</select>
</div>
