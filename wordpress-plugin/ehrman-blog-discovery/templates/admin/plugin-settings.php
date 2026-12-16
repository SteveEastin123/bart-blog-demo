<?php
/**
 * Publishing and organization settings.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Settings', 'ehrman-blog-discovery' ); ?></h1>
	<section class="ehrman-admin-setting" data-ebd-publishing-settings>
		<h2 id="ehrman-metadata-mode-label"><?php esc_html_e( 'Metadata Generation', 'ehrman-blog-discovery' ); ?></h2>
		<fieldset aria-labelledby="ehrman-metadata-mode-label" data-ebd-setting-options data-ebd-publishing-modes disabled>
			<p><label><input type="radio" name="<?php echo esc_attr( Post_Ingestion_Publishing_Settings::OPTION ); ?>" value="manual" aria-describedby="ehrman-metadata-manual-description" <?php checked( Post_Ingestion_Publishing_Settings::default_mode(), 'manual' ); ?>> <strong><?php esc_html_e( 'Manual', 'ehrman-blog-discovery' ); ?></strong></label><span aria-hidden="true">: </span><span class="description" id="ehrman-metadata-manual-description"><?php esc_html_e( 'Create and review metadata, then approve it. The vector is generated after approval.', 'ehrman-blog-discovery' ); ?></span></p>
			<p><label><input type="radio" name="<?php echo esc_attr( Post_Ingestion_Publishing_Settings::OPTION ); ?>" value="automatic" aria-describedby="ehrman-metadata-automatic-description" <?php checked( Post_Ingestion_Publishing_Settings::default_mode(), 'automatic' ); ?>> <strong><?php esc_html_e( 'Automatic', 'ehrman-blog-discovery' ); ?></strong></label><span aria-hidden="true">: </span><span class="description" id="ehrman-metadata-automatic-description"><?php esc_html_e( 'Generate and approve metadata and create its vector after a new post is first published.', 'ehrman-blog-discovery' ); ?></span></p>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Sets default behavior for new posts. Each post can override this choice before publication.', 'ehrman-blog-discovery' ); ?></p>
		<p role="status" aria-live="polite" data-ebd-setting-status></p>
		<div class="notice notice-error inline" role="alert" data-ebd-setting-error hidden><p></p></div>
		<noscript><p><?php esc_html_e( 'Publishing settings require JavaScript.', 'ehrman-blog-discovery' ); ?></p></noscript>
	</section>
	<section class="ehrman-admin-setting" data-ebd-preview-settings>
		<h2 id="ehrman-preview-label"><?php esc_html_e( 'Public Preview Cutoff', 'ehrman-blog-discovery' ); ?></h2>
		<?php
		$preview_defaults = Post_Public_Preview_Settings::defaults();
		$shortcodes       = Post_Public_Preview_Settings::shortcodes();
		$preview_rule     = Post_Public_Preview::rule();
		$rule_overridden  = $preview_rule !== $shortcodes['rule'];
		?>
		<fieldset aria-labelledby="ehrman-preview-label" data-ebd-setting-options disabled>
			<p><label for="ehrman-default-preview-words"><?php esc_html_e( 'Word count', 'ehrman-blog-discovery' ); ?></label> <input id="ehrman-default-preview-words" type="number" min="1" max="5000" step="1" required value="<?php echo esc_attr( (string) $preview_defaults['words'] ); ?>"></p>
			<p><label><input id="ehrman-default-preview-paragraph" type="checkbox" <?php checked( $preview_defaults['paragraph'] ); ?>> <?php esc_html_e( 'Finish the paragraph', 'ehrman-blog-discovery' ); ?></label></p>
			<fieldset data-ebd-shortcodes>
				<legend><strong><?php esc_html_e( 'Shortcode format', 'ehrman-blog-discovery' ); ?></strong></legend>
				<p>
					<?php foreach ( Post_Public_Preview_Content::OPENINGS as $format => $opening ) : ?>
						<label>
							<input type="radio" name="ehrman-preview-format" value="<?php echo esc_attr( $format ); ?>" data-opening="<?php echo esc_attr( $opening ); ?>" <?php checked( $shortcodes['format'], $format ); ?>>
							<?php echo 'current' === $format ? esc_html__( 'Current', 'ehrman-blog-discovery' ) : esc_html__( 'Legacy', 'ehrman-blog-discovery' ); ?>
						</label>
					<?php endforeach; ?>
				</p>
				<p>
					<label for="ehrman-preview-rule"><?php esc_html_e( 'MemberPress Rule ID', 'ehrman-blog-discovery' ); ?></label>
					<input id="ehrman-preview-rule" type="number" min="1" max="<?php echo esc_attr( (string) Post_Public_Preview_Settings::MAX_RULE ); ?>" step="1" required value="<?php echo esc_attr( (string) $preview_rule ); ?>" data-saved-rule="<?php echo esc_attr( (string) $shortcodes['rule'] ); ?>" <?php wp_readonly( $rule_overridden ); ?>>
				</p>
				<?php if ( $rule_overridden ) : ?>
					<p class="description"><?php esc_html_e( 'The site configuration overrides the saved rule ID.', 'ehrman-blog-discovery' ); ?></p>
				<?php endif; ?>
				<div class="ehrman-shortcode-preview" aria-live="polite">
					<p><?php esc_html_e( 'Opening', 'ehrman-blog-discovery' ); ?> <code data-ebd-opening><?php echo esc_html( sprintf( Post_Public_Preview_Content::OPENINGS[ $shortcodes['format'] ], $preview_rule ) ); ?></code></p>
					<p><?php esc_html_e( 'Closing', 'ehrman-blog-discovery' ); ?> <code><?php echo esc_html( Post_Public_Preview_Content::CLOSING ); ?></code></p>
				</div>
			</fieldset>
		</fieldset>
		<p class="description"><?php esc_html_e( 'The format and rule apply to newly inserted cutoffs. Moving an existing cutoff keeps its original codes.', 'ehrman-blog-discovery' ); ?></p>
		<p role="status" aria-live="polite" data-ebd-setting-status></p>
		<div class="notice notice-error inline" role="alert" data-ebd-setting-error hidden><p></p></div>
		<noscript><p><?php esc_html_e( 'Preview settings require JavaScript.', 'ehrman-blog-discovery' ); ?></p></noscript>
	</section>
	<section class="ehrman-admin-setting">
		<h2><?php esc_html_e( 'Post Editor Panels', 'ehrman-blog-discovery' ); ?></h2>
		<?php
		$panel_labels = array(
			Post_Publisher_Panel_Settings::ADDITIONAL => __( 'Additional Settings', 'ehrman-blog-discovery' ),
			Post_Publisher_Panel_Settings::TRANSCRIPT => __( 'Audio/Video Transcript', 'ehrman-blog-discovery' ),
		);
		foreach ( $panel_labels as $option => $label ) :
			$expanded = Post_Publisher_Panel_Settings::expanded( $option );
			?>
			<div data-ebd-panel="<?php echo esc_attr( $option ); ?>">
				<fieldset data-ebd-setting-options disabled>
					<legend><strong><?php echo esc_html( $label ); ?></strong></legend>
					<p>
						<label><input type="radio" name="<?php echo esc_attr( $option ); ?>" value="collapsed" <?php checked( ! $expanded ); ?>> <?php esc_html_e( 'Collapsed', 'ehrman-blog-discovery' ); ?></label>
						<label><input type="radio" name="<?php echo esc_attr( $option ); ?>" value="expanded" <?php checked( $expanded ); ?>> <?php esc_html_e( 'Expanded', 'ehrman-blog-discovery' ); ?></label>
					</p>
				</fieldset>
				<p role="status" aria-live="polite" data-ebd-setting-status></p>
				<div class="notice notice-error inline" role="alert" data-ebd-setting-error hidden><p></p></div>
			</div>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'The transcript opens when it contains text or the post needs text for metadata.', 'ehrman-blog-discovery' ); ?></p>
		<noscript><p><?php esc_html_e( 'Panel settings require JavaScript.', 'ehrman-blog-discovery' ); ?></p></noscript>
	</section>
	<section class="ehrman-admin-setting" data-ebd-deletion-settings>
		<h2 id="ehrman-deletion-label"><?php esc_html_e( 'Allow Deletion', 'ehrman-blog-discovery' ); ?></h2>
		<fieldset aria-labelledby="ehrman-deletion-label" data-ebd-setting-options disabled>
			<p><label><input type="radio" name="<?php echo esc_attr( Organization_Deletion_Settings::OPTION ); ?>" value="disabled" aria-describedby="ehrman-deletion-disabled-description" <?php checked( ! Organization_Deletion_Settings::enabled() ); ?>> <strong><?php esc_html_e( 'Disabled', 'ehrman-blog-discovery' ); ?></strong></label><span aria-hidden="true">: </span><span class="description" id="ehrman-deletion-disabled-description"><?php esc_html_e( 'Prevent deletion of Subject Areas, Categories, and Topics.', 'ehrman-blog-discovery' ); ?></span></p>
			<p><label><input type="radio" name="<?php echo esc_attr( Organization_Deletion_Settings::OPTION ); ?>" value="enabled" aria-describedby="ehrman-deletion-enabled-description" <?php checked( Organization_Deletion_Settings::enabled() ); ?>> <strong><?php esc_html_e( 'Enabled', 'ehrman-blog-discovery' ); ?></strong></label><span aria-hidden="true">: </span><span class="description" id="ehrman-deletion-enabled-description"><?php esc_html_e( 'Allow administrators to delete Subject Areas, Categories, and unused Topics after confirmation.', 'ehrman-blog-discovery' ); ?></span></p>
		</fieldset>
		<p role="status" aria-live="polite" data-ebd-setting-status></p>
		<div class="notice notice-error inline" role="alert" data-ebd-setting-error hidden><p></p></div>
		<noscript><p><?php esc_html_e( 'Deletion settings require JavaScript.', 'ehrman-blog-discovery' ); ?></p></noscript>
	</section>
</div>
