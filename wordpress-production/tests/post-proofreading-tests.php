<?php
/** Private proofreading readiness, native saving and authorization. No paid API calls. */

use EhrmanBlogDiscovery\Post_Proofreading_Status as Proofreading;
use EhrmanBlogDiscovery\Post_Ingestion_Automation as Proofreading_Automation;

( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_request = $_POST;
	$old_screen = $GLOBALS['current_screen'] ?? null;
	$old_global_post = $GLOBALS['post'] ?? null;
	$old_boxes = $GLOBALS['wp_meta_boxes'] ?? array();
	$ids = array(); $users = array();
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$save = static function ( int $id, $value, ?string $nonce = null ): void {
		$_POST = array( 'ehrman_proofreading_nonce' => $nonce ?? wp_create_nonce( 'ehrman-proofreading-' . $id ) );
		if ( null !== $value ) $_POST['ehrman_proofreading_status'] = $value;
		wp_update_post( array( 'ID' => $id ) );
	};
	$render = static function ( int $id ): string {
		ob_start(); Proofreading::field( get_post( $id ) ); return ob_get_clean();
	};
	remove_action( 'wp_after_insert_post', array( Proofreading_Automation::class, 'after_save' ), 20 );
	try {
		wp_set_current_user( (int) $admins[0] ); $_POST = array();
		$GLOBALS['current_screen'] = WP_Screen::get( 'post' );
		foreach ( array( 'post', 'post', 'page' ) as $type ) {
			$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => 'Proofreading regression', 'post_content' => '<p>Article awaiting proofreading.</p>', 'post_author' => (int) $admins[0] ), true );
			$assert( ! is_wp_error( $id ), 'Could not create proofreading fixture.' ); $ids[] = $id;
		}
		[ $id, $other, $page_id ] = $ids;
		$assert_same( 'in_progress', Proofreading::status( $id ), 'New posts must not imply completed proofreading.' );
		$assert( ! metadata_exists( 'post', $id, Proofreading::META ), 'Import unexpectedly wrote proofreading metadata.' );
		$html = $render( $id );
		$assert_same( 2, substr_count( $html, '<option ' ), 'Expected exactly two proofreading choices.' );
		$assert( (bool) preg_match( '/value="in_progress"\s+selected/', $html ), 'In Progress is not selected by default.' );
		$columns = Proofreading::columns( array( 'cb' => 'Checkbox', 'title' => 'Title', 'date' => 'Date' ) );
		$assert_same( array( 'cb', 'title', Proofreading::COLUMN, 'date' ), array_keys( $columns ), 'Proofreading column should follow the title.' );
		$save( $id, 'complete' );
		$assert_same( 'complete', Proofreading::status( $id ), 'Save Draft did not store Complete.' );
		$assert_same( 'draft', get_post_status( $id ), 'Proofreading changed publication status.' );
		$assert_same( '<p>Article awaiting proofreading.</p>', get_post( $id )->post_content, 'Proofreading changed the article.' );
		$assert_same( null, ( new EhrmanBlogDiscovery\Post_Ingestion_Service() )->latest_for_post( $id ), 'Proofreading started metadata generation.' );
		ob_start(); Proofreading::column( Proofreading::COLUMN, $id ); $label = ob_get_clean();
		$assert_same( 'Complete', $label, 'Staff list did not display Complete.' );
		foreach ( array( null, '', 'Complete', 'unknown', array( 'in_progress' ) ) as $invalid ) {
			$save( $id, $invalid ); $assert_same( 'complete', Proofreading::status( $id ), 'Missing or invalid selection changed proofreading.' );
		}
		foreach ( array( '', 'invalid', wp_create_nonce( 'ehrman-proofreading-' . $other ) ) as $nonce ) {
			$save( $id, 'in_progress', $nonce ); $assert_same( 'complete', Proofreading::status( $id ), 'Invalid or cross-post nonce changed proofreading.' );
		}
		$save( $page_id, 'complete' );
		$assert( ! metadata_exists( 'post', $page_id, Proofreading::META ), 'Page gained proofreading status.' );
		$_POST = array(); $revision = _wp_put_post_revision( get_post( $id ), true );
		$_POST = array( 'ehrman_proofreading_nonce' => wp_create_nonce( 'ehrman-proofreading-' . $revision ), 'ehrman_proofreading_status' => 'complete' );
		Proofreading::save( $revision, get_post( $revision ) );
		$assert( ! metadata_exists( 'post', $revision, Proofreading::META ), 'Autosave stored proofreading status.' );
		$_POST = array(); wp_update_post( array( 'ID' => $id, 'post_content' => '<p>Saved edit after proofreading.</p>' ) );
		$assert_same( 'complete', Proofreading::status( $id ), 'Unrelated save silently reset proofreading.' );
		foreach ( array( 'editor', 'author', 'subscriber' ) as $role ) {
			$user = wp_insert_user( array( 'user_login' => 'proofreading-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'role' => $role ) );
			$assert( ! is_wp_error( $user ), 'Could not create proofreading role fixture.' ); $users[] = $user;
			wp_set_current_user( $user );
			if ( 'editor' === $role ) {
				$save( $id, 'in_progress' ); $assert_same( 'in_progress', Proofreading::status( $id ), 'Authorized editor cannot save proofreading.' );
				$save( $id, 'complete' );
				$assert( str_contains( $render( $id ), 'Proofreading Status' ), 'Editor cannot see proofreading control.' );
				Proofreading::box( get_post( $id ) );
				$assert( isset( $GLOBALS['wp_meta_boxes']['post']['normal']['high']['ehrman-proofreading'] ), 'Native editor fallback is missing.' );
			} else {
				$_POST = array( 'ehrman_proofreading_nonce' => wp_create_nonce( 'ehrman-proofreading-' . $id ), 'ehrman_proofreading_status' => 'in_progress' );
				Proofreading::save( $id, get_post( $id ) );
				$assert_same( 'complete', Proofreading::status( $id ), 'User without access to this post changed proofreading.' );
				$assert_same( '', $render( $id ), 'User without edit access saw proofreading control.' );
			}
			if ( 'subscriber' === $role ) $assert_same( array(), Proofreading::columns( array() ), 'Ordinary subscriber can see proofreading column.' );
		}
		wp_set_current_user( (int) $admins[0] ); $_POST = array();
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$assert_same( 'publish', get_post_status( $id ), 'Proofreading interfered with native publication.' );
		$registered = get_registered_meta_keys( 'post', 'post' );
		$assert_same( false, $registered[Proofreading::META]['show_in_rest'], 'Proofreading should not be exposed through REST.' );
		wp_set_current_user( 0 );
		$assert_same( '', $render( $id ), 'Anonymous reader can see proofreading control.' );
		$assert_same( array(), Proofreading::columns( array() ), 'Anonymous reader can see proofreading column.' );
		ob_start(); Proofreading::column( Proofreading::COLUMN, $id ); $assert_same( '', ob_get_clean(), 'Anonymous reader can see proofreading value.' );
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id );
		$response = rest_do_request( $request );
		$assert_same( 200, $response->get_status(), 'Public article fixture was not readable.' );
		$assert( ! str_contains( wp_json_encode( $response->get_data() ), Proofreading::META ), 'Public post API leaked staff proofreading status.' );
		$assert( ! str_contains( apply_filters( 'the_content', get_post( $id )->post_content ), 'Proofreading' ), 'Proofreading leaked into public article markup.' );
	} finally {
		$_POST = array(); wp_set_current_user( (int) $admins[0] );
		foreach ( $ids as $id ) wp_delete_post( $id, true );
		foreach ( $users as $user ) wp_delete_user( $user );
		add_action( 'wp_after_insert_post', array( Proofreading_Automation::class, 'after_save' ), 20, 4 );
		$GLOBALS['current_screen'] = $old_screen; $GLOBALS['wp_meta_boxes'] = $old_boxes;
		$GLOBALS['post'] = $old_global_post;
		wp_set_current_user( $old_user ); $_POST = $old_request;
	}
	echo "Proofreading: defaults, draft saves, independent publication/metadata, staff permissions, nonces, autosaves and public privacy: OK\n";
} )();
