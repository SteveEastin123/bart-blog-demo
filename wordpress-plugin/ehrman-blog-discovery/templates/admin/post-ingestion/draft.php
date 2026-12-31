<?php
/**
 * Post ingestion draft display.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view          = $ehrman_blog_discovery_context;
$retry_context = $view['regenerate'];
if ( $view['analysis_active'] ) {
	$retry_context['label'] = __( 'Retry analysis', 'ehrman-blog-discovery' );
}
?>
<p><a href="<?php echo esc_url( $view['history_url'] ); ?>">&larr; <?php echo esc_html__( 'Post Metadata', 'ehrman-blog-discovery' ); ?></a></p>
<h2><?php echo esc_html( $view['title'] ); ?></h2>
<?php if ( '' !== $view['latest_url'] ) : ?>
	<p><strong><?php echo $view['in_use'] ? esc_html__( 'Approved version in use', 'ehrman-blog-discovery' ) : esc_html__( 'Previous version', 'ehrman-blog-discovery' ); ?></strong>
		&middot; <a href="<?php echo esc_url( $view['latest_url'] ); ?>"><?php echo esc_html__( 'View latest metadata record', 'ehrman-blog-discovery' ); ?></a></p>
<?php elseif ( $view['is_revision'] && 'approved' !== $view['status'] ) : ?>
	<p><?php echo esc_html__( 'Approved metadata remains active until you approve these changes.', 'ehrman-blog-discovery' ); ?></p>
<?php endif; ?>
<?php if ( '' !== $view['versions_url'] || '' !== $view['parent_url'] ) : ?>
	<p>
		<?php if ( '' !== $view['versions_url'] ) : ?>
			<a href="<?php echo esc_url( $view['versions_url'] ); ?>"><?php echo esc_html__( 'Version history', 'ehrman-blog-discovery' ); ?></a>
		<?php endif; ?>
		<?php if ( '' !== $view['parent_url'] ) : ?>
			<a class="ehrman-ingestion__versions" href="<?php echo esc_url( $view['parent_url'] ); ?>"><?php echo esc_html__( 'View previous approved version', 'ehrman-blog-discovery' ); ?></a>
		<?php endif; ?>
	</p>
<?php endif; ?>
<table class="widefat striped ehrman-ingestion__meta">
	<tbody>
		<tr><th><?php echo esc_html__( 'Status', 'ehrman-blog-discovery' ); ?></th><td><span class="ehrman-ingestion__status"><?php echo esc_html( $view['status_label'] ); ?></span></td></tr>
		<tr><th><?php echo esc_html__( 'Publication', 'ehrman-blog-discovery' ); ?></th><td><?php echo esc_html( $view['date'] ); ?> &middot; <?php echo esc_html( $view['author'] ); ?></td></tr>
		<tr><th><?php echo esc_html__( 'WordPress ID', 'ehrman-blog-discovery' ); ?></th><td><?php echo esc_html( $view['wp_id'] ); ?></td></tr>
		<tr><th><?php echo esc_html__( 'URL', 'ehrman-blog-discovery' ); ?></th><td><a href="<?php echo esc_url( $view['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $view['url'] ); ?></a></td></tr>
		<tr><th><?php echo esc_html__( 'Analysis', 'ehrman-blog-discovery' ); ?></th><td><?php echo esc_html( $view['model'] ); ?> &middot; <?php echo esc_html( $view['usage'] ); ?></td></tr>
		<?php
		if ( 'approved' === $view['status'] ) :
			?>
			<tr><th><?php echo esc_html__( 'Approval', 'ehrman-blog-discovery' ); ?></th><td><?php echo 'imported' === $view['approval_mode'] ? esc_html__( 'Imported metadata; no new approval', 'ehrman-blog-discovery' ) : ( 'automatic' === $view['approval_mode'] ? esc_html__( 'Automatic', 'ehrman-blog-discovery' ) : esc_html__( 'Manual', 'ehrman-blog-discovery' ) ); ?></td></tr>
			<tr><th><?php echo esc_html__( 'Semantic vector', 'ehrman-blog-discovery' ); ?></th><td><?php echo esc_html( ucfirst( str_replace( '_', ' ', $view['embedding_status'] ) ) ); ?>
			<?php
			if ( '' !== $view['embedding_error'] ) :
				?>
			: <?php echo esc_html( $view['embedding_error'] ); ?><?php endif; ?></td></tr><?php endif; ?>
	</tbody>
</table>
<?php if ( '' !== $view['error'] ) : ?>
<div class="notice notice-error inline"><p><?php echo esc_html( $view['error'] ); ?></p></div>
<?php endif; ?>
<?php if ( '' !== $view['latest_url'] ) : ?>
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Read-only version; the template escapes its fields.
	echo Template::render( 'admin/post-ingestion/approved.php', $view['approved'] + array( 'historical_proposal' => 'approved' !== $view['status'] ) );
	?>
	<?php return; ?>
<?php endif; ?>
<?php if ( $view['analysis_active'] && ! ( $view['analysis_stale'] && 'approved' === $view['status'] ) ) : ?>
	<?php if ( $view['analysis_stale'] || ( ! $view['automatic'] && 'queued' === $view['status'] ) ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html__( 'Metadata generation appears to have stopped. Start a fresh attempt below.', 'ehrman-blog-discovery' ); ?></p></div>
		<div class="ehrman-ingestion__actions">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The trusted partial escapes its display values.
			echo Template::render( 'admin/post-ingestion/reanalyze.php', $retry_context );
			?>
		</div>
	<?php else : ?>
		<div class="notice notice-info inline"><p><?php echo esc_html__( 'Metadata generation has not finished. Refresh its status before starting another attempt.', 'ehrman-blog-discovery' ); ?></p></div>
		<p><a class="button" href="<?php echo esc_url( $view['refresh_url'] ); ?>"><?php echo esc_html__( 'Refresh status', 'ehrman-blog-discovery' ); ?></a></p>
	<?php endif; ?>
	<?php return; ?>
<?php endif; ?>
<?php if ( 'approved' === $view['status'] ) : ?>
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The trusted partial escapes its display values.
	echo Template::render( 'admin/post-ingestion/approved.php', $view['approved'] );
	?>
	<?php if ( $view['can_revise'] ) : ?>
		<div class="ehrman-ingestion__actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ehrman_ingestion_edit_metadata">
				<input type="hidden" name="draft_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>">
				<input type="hidden" name="revision" value="<?php echo esc_attr( $retry_context['revision'] ); ?>">
				<?php wp_nonce_field( 'ehrman_ingestion_edit_metadata' ); ?>
				<button class="button" type="submit"><?php echo esc_html__( 'Edit Metadata', 'ehrman-blog-discovery' ); ?></button>
			</form>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The partial escapes its values.
			echo Template::render( 'admin/post-ingestion/reanalyze.php', $retry_context );
			?>
		</div>
	<?php endif; ?>
	<?php if ( '' === $view['latest_url'] && 'pending' === $view['embedding_status'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ehrman_ingestion_retry_embedding"><input type="hidden" name="draft_id" value="<?php echo esc_attr( (string) $view['id'] ); ?>">
			<?php wp_nonce_field( 'ehrman_ingestion_retry_embedding' ); ?>
			<?php submit_button( __( 'Retry semantic vector', 'ehrman-blog-discovery' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>
	<?php return; ?>
<?php endif; ?>
<?php if ( 'ready' === $view['status'] ) : ?>
	<div class="notice notice-warning inline"><p><strong><?php echo esc_html__( 'Post metadata is ready for review.', 'ehrman-blog-discovery' ); ?></strong> <?php echo $view['is_revision'] ? esc_html__( 'Review and approve the changes to update search.', 'ehrman-blog-discovery' ) : esc_html__( 'Review and approve the results before this post can appear in search.', 'ehrman-blog-discovery' ); ?></p></div>
<?php elseif ( 'held' === $view['status'] ) : ?>
	<div class="notice notice-warning inline"><p><strong><?php echo esc_html__( 'Metadata cannot be approved yet.', 'ehrman-blog-discovery' ); ?></strong> <?php echo esc_html__( 'Check the warnings below and regenerate metadata after correcting the post or vocabulary.', 'ehrman-blog-discovery' ); ?></p></div>
<?php endif; ?>

<?php if ( null === $view['review'] ) : ?>
	<div class="ehrman-ingestion__actions">
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The trusted partial escapes its display values.
		echo Template::render( 'admin/post-ingestion/reanalyze.php', $retry_context );
		?>
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The trusted partial escapes its display values.
		echo Template::render( 'admin/post-ingestion/discard.php', $view );
		?>
	</div>
	<?php return; ?>
<?php endif; ?>
<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The trusted partial escapes its display values.
	echo Template::render( 'admin/post-ingestion/review.php', $view['review'] );
?>
