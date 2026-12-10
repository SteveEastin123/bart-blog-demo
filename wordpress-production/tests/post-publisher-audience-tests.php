<?php
/** Native audience tags: authenticated form saves only, no membership/access implementation. */

use EhrmanBlogDiscovery\Post_Publisher as Audience_Publisher;
use EhrmanBlogDiscovery\Post_Publisher_Audience as Audience;

( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_request = $_POST;
	$ids = array(); $created_terms = array(); $editor = 0;
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$create = static function ( array $fields = array() ) use ( &$ids ): int {
		$_POST = array();
		$id = wp_insert_post( array_merge( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Audience regression', 'post_content' => '<p>Article text.</p>' ), $fields ), true );
		if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
		$ids[] = $id; update_post_meta( $id, Audience_Publisher::FORM_META, '1' ); return $id;
	};
	$tags = static function ( int $id ): array { $names = wp_get_post_terms( $id, 'post_tag', array( 'fields' => 'names' ) ); sort( $names ); return $names; };
	$save = static function ( int $id, $value, ?string $nonce = null ): void {
		$_POST = array( 'ehrman_publisher_nonce' => $nonce ?? wp_create_nonce( 'ehrman-publisher-' . $id ) );
		if ( null !== $value ) $_POST['ehrman_audience'] = $value;
		$post = get_post( $id ); Audience_Publisher::save_preferences( $id, $post, true, $post );
	};
	try {
		wp_set_current_user( (int) $admins[0] );
		$unrelated = 'Audience unrelated ' . wp_generate_uuid4();
		foreach ( array( 'Gold', 'Platinum', $unrelated ) as $name ) {
			if ( ! term_exists( $name, 'post_tag' ) ) {
				$term = wp_insert_term( $name, 'post_tag' );
				$assert( ! is_wp_error( $term ), 'Could not create audience fixture tag.' );
				$created_terms[] = $term['term_id'];
			}
		}
		$id = $create(); $other = $create();
		wp_set_post_terms( $id, array( $unrelated ), 'post_tag' );
		wp_set_post_terms( $other, array( 'Gold', $unrelated ), 'post_tag' );
		$other_tags = $tags( $other );
		$assert_same( 'all', Audience::selection( $id ), 'New post must default to All Users.' );
		ob_start(); Audience::field( get_post( $id ) ); $html = ob_get_clean();
		$assert_same( 3, substr_count( $html, 'type="radio"' ), 'Audience must have three radios.' );
		$assert( (bool) preg_match( '/value="all"\s+checked/', $html ), 'All Users is not checked.' );
		$save( $id, 'gold' );
		$assert_same( array( $unrelated, 'Gold' ), $tags( $id ), 'Gold selection lost unrelated tags.' );
		$assert_same( 'gold', Audience::selection( $id ), 'Existing Gold tag was not reflected.' );
		$save( $id, 'platinum' );
		$assert_same( array( $unrelated, 'Platinum' ), $tags( $id ), 'Switching membership did not replace only Gold.' );
		$save( $id, 'all' );
		$assert_same( array( $unrelated ), $tags( $id ), 'All Users did not remove only membership tags.' );
		foreach ( array( null, '', 'administrator', array( 'gold' ) ) as $invalid ) {
			$save( $id, $invalid ); $assert_same( array( $unrelated ), $tags( $id ), 'Missing/invalid audience changed tags.' );
		}
		foreach ( array( '', 'invalid', wp_create_nonce( 'ehrman-publisher-' . $other ) ) as $nonce ) {
			$save( $id, 'gold', $nonce ); $assert_same( array( $unrelated ), $tags( $id ), 'Invalid/cross-post nonce changed audience.' );
		}
		wp_add_object_terms( $id, array( 'Gold', 'Platinum' ), 'post_tag' );
		$both = $tags( $id );
		$assert_same( 'platinum', Audience::selection( $id ), 'Dual-tag posts must show the highest level.' );
		$save( $id, 'platinum' ); $assert_same( $both, $tags( $id ), 'Unchanged form silently removed an existing membership tag.' );
		$save( $id, 'gold' ); $assert_same( array( $unrelated, 'Gold' ), $tags( $id ), 'Explicitly changing a dual-tag post failed.' );
		update_post_meta( $id, EhrmanBlogDiscovery\Post_Ingestion_Automation::PUBLISHED_META, '1' );
		$save( $id, 'platinum' ); $assert_same( 'platinum', Audience::selection( $id ), 'Published metadata mode incorrectly locked audience edits.' );
		$block = $create( array( 'post_content' => '<!-- wp:paragraph --><p>Block.</p><!-- /wp:paragraph -->' ) );
		$page_id = $create( array( 'post_type' => 'page' ) );
		foreach ( array( $block, $page_id ) as $outside ) {
			$save( $outside, 'gold' ); $assert_same( array(), $tags( $outside ), 'Audience changed outside the publisher form.' );
		}
		$revision = _wp_put_post_revision( get_post( $id ), true );
		$save( $revision, 'gold' ); $assert_same( array(), $tags( $revision ), 'Autosave revision gained membership tags.' );
		$editor = wp_insert_user( array( 'user_login' => 'audience-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
		wp_set_current_user( $editor ); $save( $id, 'all' ); $assert_same( 'platinum', Audience::selection( $id ), 'Non-administrator bypassed publisher permissions.' );
		wp_set_current_user( 0 ); $save( $id, 'all' ); $assert_same( 'platinum', Audience::selection( $id ), 'Anonymous caller changed audience.' );
		$assert_same( $other_tags, $tags( $other ), 'Changing one audience affected another post.' );
		$assert( term_exists( 'Gold', 'post_tag' ) && term_exists( 'Platinum', 'post_tag' ), 'Membership terms were deleted globally.' );
	} finally {
		$_POST = array(); wp_set_current_user( (int) $admins[0] );
		foreach ( $ids as $id ) wp_delete_post( $id, true );
		foreach ( $created_terms as $term_id ) wp_delete_term( $term_id, 'post_tag' );
		if ( $editor ) wp_delete_user( $editor );
		wp_set_current_user( $old_user ); $_POST = $old_request;
	}
	echo "Publisher audience: native tags, default, switching, existing/other tags, nonce, permissions, scope and autosaves: OK\n";
} )();
