<?php
/**
 * Public-preview choices on the publisher form.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preview controls, saved errors and the independent MemberPress warning.
 *
 * @var array{choice:array{words:int,paragraph:bool},managed:bool,legacy:bool,error:string,availability:string} $ehrman_blog_discovery_context
 */
$choice        = $ehrman_blog_discovery_context['choice'];
$managed       = $ehrman_blog_discovery_context['managed'];
$legacy        = $ehrman_blog_discovery_context['legacy'];
$preview_error = $ehrman_blog_discovery_context['error'];
$availability  = $ehrman_blog_discovery_context['availability'];

?>
<div id="ehrman-post-public-preview">
	<fieldset class="ehrman-publisher-preview" <?php disabled( $legacy ); ?>>
		<legend><?php esc_html_e( 'Public Preview Cutoff', 'ehrman-blog-discovery' ); ?></legend>
		<p><?php esc_html_e( 'Choose how much everyone can read, then click Insert Cutoff to make the rest members-only.', 'ehrman-blog-discovery' ); ?></p>
		<div class="ehrman-preview-options">
			<label for="ehrman-preview-words"><?php esc_html_e( 'Words visible to everyone', 'ehrman-blog-discovery' ); ?></label>
			<input id="ehrman-preview-words" name="ehrman_preview_words" type="number" min="1" max="5000" step="1" value="<?php echo esc_attr( (string) $choice['words'] ); ?>">
			<label><input type="checkbox" name="ehrman_preview_paragraph" value="1" <?php checked( $choice['paragraph'] ); ?>> <?php esc_html_e( 'Finish the paragraph', 'ehrman-blog-discovery' ); ?></label>
		</div>
		<div class="ehrman-preview-actions">
			<button type="submit" class="button" name="ehrman_preview_action" value="insert" <?php echo $managed ? 'hidden' : ''; ?>><?php esc_html_e( 'Insert Cutoff', 'ehrman-blog-discovery' ); ?></button>
			<button type="submit" class="button" name="ehrman_preview_action" value="update" <?php echo $managed ? '' : 'hidden'; ?>><?php esc_html_e( 'Update Cutoff', 'ehrman-blog-discovery' ); ?></button>
			<button type="submit" class="button" name="ehrman_preview_action" value="remove" formnovalidate <?php echo $managed ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove Cutoff', 'ehrman-blog-discovery' ); ?></button>
		</div>
	</fieldset>
	<p data-preview-legacy <?php echo $legacy ? '' : 'hidden'; ?>><?php esc_html_e( 'Existing access codes are preserved. Review them manually before using preview placement.', 'ehrman-blog-discovery' ); ?></p>
	<p data-preview-status role="status" aria-live="polite" hidden></p>
	<noscript><p><?php esc_html_e( 'Preview-code buttons also save the post when JavaScript is unavailable.', 'ehrman-blog-discovery' ); ?></p></noscript>
	<?php if ( $preview_error ) : ?>
		<div class="notice notice-error inline" role="alert" data-preview-saved-error><p><?php echo esc_html( $preview_error ); ?></p></div>
	<?php endif; ?>
	<div class="notice notice-warning inline" role="alert" data-preview-availability <?php echo $managed && $availability ? '' : 'hidden'; ?>><p><?php echo esc_html( $availability ); ?></p></div>
</div>
