<?php
/** Preview placement, native persistence and metadata completeness; no paid API calls. */

use EhrmanBlogDiscovery\Post_Public_Preview as Preview;
use EhrmanBlogDiscovery\Post_Public_Preview_Content as Content;
use EhrmanBlogDiscovery\Post_Public_Preview_Settings as Defaults;
use EhrmanBlogDiscovery\Post_Ingestion_Post_Source as Source;
use EhrmanBlogDiscovery\Post_Ingestion_Automation as Automation;

( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_post = $_POST;
	$old_defaults = get_option( Defaults::OPTION, false );
	$shortcodes = $GLOBALS['shortcode_tags']; $ids = array();
	$rule_filter = null;
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$plain = static fn( string $html ): string => trim( (string) preg_replace( '/\s+/u', ' ', Source::article_text( $html ) ) );
	$apply = static function ( string $html, int $words, bool $paragraph ) use ( $assert ): string {
		$result = Content::apply( $html, $words, $paragraph, 674 );
		$assert( ! is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' );
		return $result;
	};
	$prefix = static fn( string $html ): string => explode( Content::START, $html )[0];
	$source = '<p>One two <strong>three four five</strong> six.</p><p>Seven eight nine ten.</p>';
	remove_action( 'wp_after_insert_post', array( Automation::class, 'after_save' ), 20 );
	try {
		wp_set_current_user( (int) $admins[0] );
		$exact = $apply( $source, 4, false );
		$assert_same( 'One two three four', $plain( $prefix( $exact ) ), 'Exact cutoff included extra words.' );
		$assert_same( $plain( $source ), $plain( $exact ), 'Metadata input lost protected text.' );
		$assert( str_contains( $exact, '<strong>three four</strong>' ) && str_contains( $exact, '<strong> five</strong>' ), 'Inline formatting was cut incorrectly.' );
		$paragraph = $apply( '<div>' . $source . '</div>', 4, true );
		$assert_same( 'One two three four five six.', $plain( $prefix( $paragraph ) ), 'Cutoff did not finish the containing paragraph.' );
		$assert_same( 'hello world', $plain( $prefix( $apply( '<p>he<strong>ll</strong>o world again later.</p>', 2, false ) ) ), 'Inline markup changed the word count.' );
		$assert_same( 'Café & Paul\'s', $plain( $prefix( $apply( '<p>Café &amp; Paul\'s first-century world.</p>', 2, false ) ) ), 'Unicode, entities or apostrophes were counted incorrectly.' );
		$assert_same( 'One two three.', $plain( $prefix( $apply( "One two three.\n\nFour five six.", 2, true ) ) ), 'Plain-text paragraphs were not recognized.' );
		$assert_same( 1, substr_count( $apply( $exact, 3, false ), '[standardcta]' ), 'Reapplying duplicated the protection codes.' );
		$unwrapped = Content::unwrap( $exact );
		$assert( ! is_wp_error( $unwrapped ) && ! Content::has_access( $unwrapped ), 'Owned wrapper removal failed.' );
		$assert_same( $plain( $source ), $plain( $unwrapped ), 'Removing protection lost article text.' );
		foreach ( array( '<p>Only two.</p>', '<p>One two three four five.</p>', '<p><img src="x.jpg">One two three four five.</p>', '[video src="x.mp4"]<p>One two three four five.</p>', '[mepr-show rules="999"]Hidden[/mepr-show]' ) as $invalid ) {
			$assert( is_wp_error( Content::apply( $invalid, 3, true, 674 ) ), 'Unsafe or empty preview was accepted: ' . $invalid );
		}
		$video = $apply( '<p>One two three.</p>[video src="https://example.test/movie.mp4"]', 3, true );
		$assert( str_contains( $video, '[video src="https://example.test/movie.mp4"]' ) && ! str_contains( $prefix( $video ), '[video' ), 'Video was lost or exposed.' );
		$assert( is_wp_error( Content::unwrap( str_replace( '[/mepr-show]', '', $exact ) ) ), 'Broken wrapper was silently removed.' );
		$assert( is_wp_error( Content::apply( '</div><p>One two three four five six.</p>', 3, false, 674 ) ), 'Malformed HTML could lose content outside the parsed fragment.' );
		add_shortcode( 'mepr-show', static fn(): string => '' );
		add_shortcode( 'standardcta', static fn(): string => 'Join now' );
		$assert_same( $plain( $source ), $plain( $exact ), 'Registered access shortcodes caused protected text to disappear from metadata.' );
		$assert_same( 'Public Secret ending', $plain( 'Public [standardcta][mepr-show if="rule: 674"]Secret ending[/mepr-show]' ), 'Legacy access syntax lost protected text.' );
		remove_shortcode( 'mepr-show' ); remove_shortcode( 'standardcta' );

		update_option( Defaults::OPTION, array( 'words' => 4, 'paragraph' => true ) );
		$_POST = array();
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'post_title' => 'Preview regression', 'post_content' => $source ) ); $ids[] = $id;
		update_post_meta( $id, '_ehrman_form_editor', '1' );
		Preview::initialize( get_post( $id ) );
		update_option( Defaults::OPTION, array( 'words' => 8, 'paragraph' => false ) );
		$_POST = array( 'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ), 'ehrman_preview_mode' => 'inherit', 'ehrman_metadata_mode' => 'manual' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_content' => $source ) );
		$saved = get_post( $id )->post_content;
		$assert_same( 4, Preview::choice( get_post( $id ) )['words'], 'New site defaults changed an existing post choice.' );
		$assert_same( 'One two three four five six.', $plain( $prefix( $saved ) ), 'Saved snapshot cutoff changed.' );
		$edited = str_replace( 'One two', 'Extra introduction. One two', $saved );
		wp_update_post( array( 'ID' => $id, 'post_content' => $edited ) );
		$assert_same( $edited, get_post( $id )->post_content, 'Routine editing repositioned an existing cutoff.' );
		$stored_choice = get_post_meta( $id, Preview::META, true );
		delete_post_meta( $id, Preview::META );
		$assert_same( 'inherit', Preview::choice( get_post( $id ) )['mode'], 'Missing settings would silently remove existing protection.' );
		update_post_meta( $id, Preview::META, $stored_choice );
		$_POST['save'] = 'ehrman-preview';
		wp_update_post( array( 'ID' => $id, 'post_content' => $edited ) );
		$assert_same( 1, substr_count( get_post( $id )->post_content, '[standardcta]' ), 'Explicit reapply duplicated wrappers.' );
		unset( $_POST['save'] );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		$assert_same( 'draft', get_post_status( $id ), 'Missing MemberPress allowed a protected scheduled publication.' );
		$assert( str_contains( get_post_meta( $id, Preview::ERROR_META, true ), 'not configured' ), 'Missing integration warning was not recorded.' );
		$_POST['ehrman_preview_mode'] = 'public';
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$assert( ! Content::has_access( get_post( $id )->post_content ), 'Full article mode did not remove owned protection.' );
		$assert_same( '', get_post_meta( $id, Preview::ERROR_META, true ), 'Successful save retained an old error.' );
		$_POST['ehrman_preview_mode'] = 'custom'; $_POST['ehrman_preview_words'] = '2';
		wp_update_post( array( 'ID' => $id, 'post_content' => $source ) );
		$assert_same( 'One two', $plain( $prefix( get_post( $id )->post_content ) ), 'Custom exact cutoff failed.' );
		$_POST['ehrman_publisher_nonce'] = 'invalid';
		wp_update_post( array( 'ID' => $id, 'post_content' => $source ) );
		$assert_same( $source, get_post( $id )->post_content, 'Invalid nonce changed content.' );
		$_POST = array();
		$rule = wp_insert_post( array( 'post_type' => 'memberpressrule', 'post_status' => 'publish', 'post_title' => 'Temporary preview rule' ) ); $ids[] = $rule;
		$rule_filter = static fn(): int => $rule; add_filter( 'ehrman_discovery_public_preview_rule_id', $rule_filter );
		add_shortcode( 'mepr-show', static fn(): string => '' ); add_shortcode( 'standardcta', static fn(): string => '' );
		$assert_same( true, Preview::available(), 'Valid rule and access shortcodes were not accepted.' );
		$_POST = array( 'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ), 'ehrman_preview_mode' => 'custom', 'ehrman_preview_words' => '2', 'ehrman_metadata_mode' => 'manual' );
		wp_update_post( array( 'ID' => $id, 'post_content' => $source, 'post_status' => 'publish' ) );
		$assert_same( 'publish', get_post_status( $id ), 'Configured protected publication failed.' );
		$assert( str_contains( get_post( $id )->post_content, 'rules="' . $rule . '"' ), 'Wrong rule ID was inserted.' );
		$_POST = array();
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_param( Defaults::OPTION, array( 'words' => 0, 'paragraph' => true ) );
		$assert_same( 400, rest_do_request( $request )->get_status(), 'REST accepted a zero-word default.' );
		wp_set_current_user( 0 );
		$request->set_param( Defaults::OPTION, array( 'words' => 100, 'paragraph' => true ) );
		$assert( rest_do_request( $request )->get_status() >= 400, 'Anonymous users can change preview defaults.' );
		echo "Public previews: exact/paragraph boundaries, formatting, media, frozen defaults, overrides, duplicate prevention, access guard and full metadata input: OK\n";
	} finally {
		$_POST = array(); wp_set_current_user( (int) $admins[0] );
		foreach ( $ids as $id ) wp_delete_post( $id, true );
		if ( $rule_filter ) remove_filter( 'ehrman_discovery_public_preview_rule_id', $rule_filter );
		$GLOBALS['shortcode_tags'] = $shortcodes;
		false === $old_defaults ? delete_option( Defaults::OPTION ) : update_option( Defaults::OPTION, $old_defaults );
		add_action( 'wp_after_insert_post', array( Automation::class, 'after_save' ), 20, 4 );
		$_POST = $old_post; wp_set_current_user( $old_user );
	}
} )();
