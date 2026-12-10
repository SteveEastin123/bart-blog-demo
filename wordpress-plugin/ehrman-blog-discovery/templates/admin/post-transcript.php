<?php
/**
 * Private metadata source, separate from the public article.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="ehrman-post-transcript">
	<label for="ehrman-transcript"><?php echo esc_html__( 'Audio/Video Transcript (optional)', 'ehrman-blog-discovery' ); ?></label>
	<textarea id="ehrman-transcript" name="ehrman_transcript" rows="6" aria-describedby="ehrman-transcript-privacy"><?php echo esc_textarea( $ehrman_blog_discovery_context['transcript'] ); ?></textarea>
	<p id="ehrman-transcript-privacy"><?php echo esc_html__( 'Used for metadata generation; not displayed in the published article.', 'ehrman-blog-discovery' ); ?></p>
</div>
