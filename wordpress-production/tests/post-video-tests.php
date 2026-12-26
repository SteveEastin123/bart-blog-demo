<?php
/** Hosted video validation, safe rendering and text-only ingestion; no network. */

use EhrmanBlogDiscovery\Post_Video as Video;
use EhrmanBlogDiscovery\Post_Ingestion_Post_Source as Source;

( static function () use ( $assert, $assert_same ): void {
	$assert_same( 10, has_action( 'wp_ajax_ehrman_post_video', array( Video::class, 'preview' ) ), 'Video preview handler missing.' );
	$assert_same( false, has_action( 'wp_ajax_nopriv_ehrman_post_video' ), 'Video preview must not allow anonymous callers.' );
	$youtube = 'https://www.youtube-nocookie.com/embed/ScMzIvxBSi4?autoplay=0';
	foreach ( array( 'https://www.youtube.com/watch?v=ScMzIvxBSi4', 'https://youtu.be/ScMzIvxBSi4', 'https://www.youtube.com/shorts/ScMzIvxBSi4', 'https://www.youtube.com/live/ScMzIvxBSi4', $youtube ) as $input ) {
		$assert_same( $youtube, Video::source( $input ), 'YouTube URL did not normalize: ' . $input );
	}
	$assert_same( 'https://www.youtube-nocookie.com/embed/ScMzIvxBSi4?start=83&autoplay=0', Video::source( 'https://youtu.be/ScMzIvxBSi4?t=1m23s' ), 'YouTube timestamp lost.' );
	$vimeo = 'https://player.vimeo.com/video/123456789?h=abc123def4&title=0&autoplay=0#t=30s';
	$assert_same( $vimeo, Video::source( $vimeo ), 'Vimeo privacy hash, parameters or start time lost.' );
	$assert_same( 'https://player.vimeo.com/video/123456789?h=abc123def4&autoplay=0', Video::source( 'https://vimeo.com/123456789/abc123def4' ), 'Vimeo unlisted URL hash lost.' );
	$cloudflare = 'https://customer-example.cloudflarestream.com/0123456789abcdef0123456789abcdef/iframe?controls=true&autoplay=false';
	$assert_same( $cloudflare, Video::source( $cloudflare ), 'Cloudflare customer URL changed.' );
	$assert_same( 'https://iframe.videodelivery.net/0123456789abcdef0123456789abcdef?autoplay=false', Video::source( 'https://videodelivery.net/0123456789abcdef0123456789abcdef' ), 'Cloudflare video ID failed.' );
	$assert_same( 'https://customer-example.cloudflarestream.com/eyJhbGciOiJSUzI1NiJ9.eyJzdWIiOiJpZCJ9.signature/iframe?autoplay=false', Video::source( 'https://customer-example.cloudflarestream.com/eyJhbGciOiJSUzI1NiJ9.eyJzdWIiOiJpZCJ9.signature/iframe' ), 'Signed Cloudflare path was modified.' );
	$embed = '<div><iframe src="' . esc_attr( $vimeo ) . '" onload="alert(1)" srcdoc="evil" width="640"></iframe><script>alert(2)</script></div>';
	$assert_same( $vimeo, Video::source( $embed ), 'Pasted embed did not extract its safe source.' );
	foreach ( array( '', 'javascript:alert(1)', 'http://youtube.com/watch?v=ScMzIvxBSi4', 'https://youtube.com.evil.test/watch?v=ScMzIvxBSi4', 'https://youtube.com@evil.test/watch?v=ScMzIvxBSi4', 'https://user@youtube.com/watch?v=ScMzIvxBSi4', 'https://youtube.com:443/watch?v=ScMzIvxBSi4', 'https://127.0.0.1/video', 'https://vimeo.com/no-id', 'https://youtube.com/watch?v[]=ScMzIvxBSi4', 'https://customer-example.cloudflarestream.com/not-a-video/iframe', '<iframe src="https://example.test/"></iframe>', $embed . $embed, '<script>video()</script>', str_repeat( 'x', 8193 ) ) as $bad ) {
		$assert( is_wp_error( Video::source( $bad ) ), 'Unsafe or malformed video accepted.' );
	}
	foreach ( array( $youtube, $vimeo, $cloudflare ) as $url ) {
		$html = do_shortcode( '[ehrman_video src="' . esc_attr( $url ) . '"]' );
		$tags = new WP_HTML_Tag_Processor( $html );
		$assert( $tags->next_tag( 'IFRAME' ), 'Player missing.' );
		$assert_same( $url, $tags->get_attribute( 'src' ), 'Rendered player source changed.' );
		$assert_same( 'Video player', $tags->get_attribute( 'title' ), 'Accessible title missing.' );
		$assert( ! str_contains( $html, 'srcdoc' ) && ! str_contains( $html, '<script' ), 'Untrusted embed markup rendered.' );
	}
	$assert_same( '', Video::render( array( 'src' => array( 'bad' ) ) ), 'Array shortcode input accepted.' );
	$assert_same( '', do_shortcode( '[ehrman_video src="javascript:alert(1)"]' ), 'Unsafe shortcode URL rendered.' );
	$shortcode = '[ehrman_video src="' . $youtube . '"]';
	$assert_same( $shortcode, wp_kses_post( $shortcode ), 'Native post sanitization removed the video.' );
	$post = new WP_Post( (object) array( 'ID' => 0, 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Video fixture', 'post_content' => '<p>Written introduction.</p>' . $shortcode . '<p>Written conclusion.</p>', 'post_author' => 0, 'post_date' => '2026-01-01 12:00:00', 'post_date_gmt' => '2026-01-01 12:00:00' ) );
	$input = Source::input( $post );
	$assert_same( "Written introduction.\nWritten conclusion.", $input['post_text'], 'Video markup leaked into metadata source or changed prose.' );
	$post->post_content = $shortcode;
	$assert_same( '', Source::input( $post )['post_text'], 'Video-only content was treated as a transcript.' );
	foreach ( array( '[video src="https://example.test/video.mp4"][/video]', '[audio src="https://example.test/audio.mp3"][/audio]', '[playlist ids="123"]', '[gallery ids="123"]', '[embed]https://www.youtube.com/watch?v=ScMzIvxBSi4[/embed]' ) as $media ) {
		$assert_same( '', Source::article_text( $media ), 'Native media shortcode was treated as article text.' );
	}
} )();

// Preview authorization is independent of the form marker that older autosaves lack.
( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_post = $_POST; $old_request = $_REQUEST;
	$ids = array(); $editor_id = 0;
	$die = static fn() => static function (): void { throw new RuntimeException( 'video-preview-response' ); };
	$preview = static function ( int $id ): array {
		$_POST = array( 'post_id' => $id, 'video' => 'https://www.youtube.com/watch?v=EKwtw8yMAG4' );
		$_REQUEST = array( '_ajax_nonce' => wp_create_nonce( 'ehrman-post-video' ) );
		ob_start();
		try { Video::preview(); }
		catch ( RuntimeException $error ) { if ( 'video-preview-response' !== $error->getMessage() ) throw $error; }
		finally { $json = ob_get_clean(); }
		return json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $die );
	try {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( (int) $admins[0] ); $_POST = array();
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'post_title' => 'Video autosave authorization fixture', 'post_author' => get_current_user_id() ) );
		$ids[] = $id;
		$assert_same( true, $preview( $id )['success'], 'New auto-draft preview denied.' );
		$_POST = array();
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_title' => 'Video autosaved fixture' ) );
		$assert_same( '', get_post_meta( $id, '_ehrman_form_editor', true ), 'Fixture must reproduce an older unmarked autosave.' );
		$assert_same( false, EhrmanBlogDiscovery\Post_Publisher::uses_form( get_post( $id ) ), 'Fixture unexpectedly selected the custom form.' );
		$result = $preview( $id );
		$assert_same( true, $result['success'], 'Authorized preview failed after autosave promoted the draft.' );
		$assert_same( 'https://www.youtube-nocookie.com/embed/EKwtw8yMAG4?autoplay=0', $result['data']['src'], 'Preview did not normalize the reported URL.' );
		$assert_same( '', get_post_meta( $id, '_ehrman_form_editor', true ), 'Preview must not change the draft editor preference.' );
		$assert_same( '', get_post( $id )->post_content, 'Preview wrote post content.' );
		$assert_same( false, $preview( 0 )['success'], 'Missing post preview accepted.' );
		$_POST = array();
		$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Video scope fixture' ) ); $ids[] = $page;
		$assert_same( false, $preview( $page )['success'], 'Page preview escaped the post-only scope.' );
		$_POST = array();
		wp_update_post( array( 'ID' => $id, 'post_content' => '<!-- wp:paragraph --><p>Block content.</p><!-- /wp:paragraph -->' ) );
		$assert_same( false, $preview( $id )['success'], 'Block-editor preview escaped the form scope.' );
		$_POST = array(); wp_update_post( array( 'ID' => $id, 'post_content' => '' ) );
		$editor_id = wp_insert_user( array( 'user_login' => 'video-preview-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
		$assert( ! is_wp_error( $editor_id ), 'Could not create authorization fixture.' );
		wp_set_current_user( $editor_id );
		$assert( current_user_can( 'edit_post', $id ), 'Editor fixture should have native editing permission.' );
		$assert_same( true, $preview( $id )['success'], 'Editor could not preview video on an editable draft.' );
		( new WP_User( $editor_id ) )->set_role( 'author' );
		wp_set_current_user( 0 ); wp_set_current_user( $editor_id );
		$assert_same( false, $preview( $id )['success'], 'Author could preview video on an unrelated draft.' );
		wp_set_current_user( 0 );
		$assert_same( false, $preview( $id )['success'], 'Anonymous preview accepted.' );
	} finally {
		remove_filter( 'wp_doing_ajax', '__return_true' ); remove_filter( 'wp_die_ajax_handler', $die );
		$_POST = array(); foreach ( $ids as $id ) wp_delete_post( $id, true );
		if ( is_int( $editor_id ) && $editor_id > 0 ) wp_delete_user( $editor_id );
		$_POST = $old_post; $_REQUEST = $old_request; wp_set_current_user( $old_user );
	}
} )();
