<?php
/** Installed temporarily by post-media-ui.cjs on its isolated test site only. */
if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ) {
	return;
}
add_filter( 'pre_oembed_result', static function ( $result, $url ) {
	$players = array(
		'https://www.youtube.com/watch?v=ScMzIvxBSi4' => 'https://www.youtube.com/embed/ScMzIvxBSi4',
		'https://vimeo.com/123456789' => 'https://player.vimeo.com/video/123456789',
	);
	return isset( $players[$url] ) ? '<iframe width="640" height="360" src="' . esc_url( $players[$url] ) . '" title="Fixture video player" allowfullscreen></iframe>' : $result;
}, 10, 2 );
