<?php
/** Native publisher preferences, scope and first-publication ordering; no API calls. */

use EhrmanBlogDiscovery\Post_Publisher as Publisher;
use EhrmanBlogDiscovery\Post_Publication_Confirmation as Confirmation;
use EhrmanBlogDiscovery\Post_Ingestion_Publishing_Settings as Publishing;
use EhrmanBlogDiscovery\Post_Ingestion_Automation as Automation;

( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_post = $_POST; $old_get = $_GET;
	$old_source = getenv( 'EHRMAN_DISCOVERY_POST_SOURCE' ); $old_key = getenv( 'OPENAI_API_KEY' );
	$old_screen = $GLOBALS['current_screen'] ?? null;
	$old_global_post = $GLOBALS['post'] ?? null;
	$old_boxes = $GLOBALS['wp_meta_boxes'] ?? array();
	$old_mode = get_option( Publishing::OPTION, false );
	$ids = array(); $users = array();
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$assert( ! empty( $admins ), 'Publisher tests require an administrator.' );
	$observed = array();
	$observe = static function ( $id ) use ( &$observed ): void { $observed[$id] = Publishing::mode( $id ); };
	// Observe the preference at automation's boundary without scheduling paid jobs.
	remove_action( 'wp_after_insert_post', array( Automation::class, 'after_save' ), 20 );
	add_action( 'wp_after_insert_post', $observe, 19 );
	$create = static function ( array $values = array() ) use ( &$ids ): int {
		$id = wp_insert_post( array_merge( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'post_title' => 'Publisher regression', 'post_content' => '<p>Publisher regression content.</p>' ), $values ), true );
		if ( is_wp_error( $id ) ) throw new RuntimeException( $id->get_error_message() );
		$ids[] = $id; return $id;
	};
	$submit = static function ( int $id, string $mode ): void {
		$_POST = array( 'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ), 'ehrman_metadata_mode' => $mode );
	};
	$normal_redirect = admin_url( 'post.php?action=edit' );
	$redirect = static fn( int $id ): string => apply_filters( 'redirect_post_location', $normal_redirect, $id );
	$notice = static function (): string { ob_start(); try { Confirmation::publication_notice(); return (string) ob_get_contents(); } finally { ob_end_clean(); } };
	try {
		$assert_same( 5, has_action( 'wp_after_insert_post', array( Publisher::class, 'save_preferences' ) ), 'Publisher preference ordering changed.' );
		foreach ( array( 'redirect_post_location' => 'publication_redirect', 'admin_notices' => 'publication_notice', 'removable_query_args' => 'notice_query_args' ) as $hook => $callback ) {
			$assert_same( 10, has_filter( $hook, array( Confirmation::class, $callback ) ), 'Confirmation hook is missing or has changed priority: ' . $hook );
			$assert_same( false, has_filter( $hook, array( Publisher::class, $callback ) ), 'Publisher still registers a duplicate confirmation hook.' );
		}
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
		wp_set_current_user( (int) $admins[0] ); update_option( Publishing::OPTION, 'automatic' ); $_POST = array();
		$id = $create();
		$GLOBALS['current_screen'] = WP_Screen::get( 'post' );
		$GLOBALS['post'] = get_post( $id );
		$preserved_boxes = array( 'postimagediv', 'commentstatusdiv', 'commentsdiv', 'postexcerpt', 'trackbacksdiv', 'postcustom', 'slugdiv', 'formatdiv', 'wpseo_meta', 'third-party-options' );
		foreach ( $preserved_boxes as $box_id ) add_meta_box( $box_id, $box_id, static function (): void {}, 'post', 'normal' );
		$before_boxes = $GLOBALS['wp_meta_boxes']['post']['normal']['default'];
		Publisher::boxes( get_post( $id ) );
		foreach ( $preserved_boxes as $box_id ) $assert_same( $before_boxes[$box_id], $GLOBALS['wp_meta_boxes']['post']['normal']['default'][$box_id], 'Publisher removed or replaced an existing panel: ' . $box_id );
		$hidden = array( 'formatdiv', 'postimagediv', 'commentstatusdiv', 'commentsdiv', 'postexcerpt', 'wpseo_meta' );
		$assert_same( array( 'postexcerpt', 'wpseo_meta' ), Publisher::visible_boxes( $hidden, WP_Screen::get( 'post' ) ), 'Image and Discussion controls must remain available without changing other visibility preferences.' );
		$assert_same( $hidden, Publisher::visible_boxes( $hidden, WP_Screen::get( 'page' ) ), 'Other screens lost panel preferences.' );
		$assert_same( 10, has_filter( 'screen_layout_columns', array( Publisher::class, 'layout_columns' ) ), 'Publisher layout hook missing.' );
		$assert_same( 10, has_filter( 'get_user_option_screen_layout_post', array( Publisher::class, 'layout_preference' ) ), 'Publisher saved-layout override missing.' );
		$layouts = array( 'post' => 2, 'page' => 2 );
		$assert_same( array( 'post' => 2, 'page' => 2 ), Publisher::layout_columns( array( 'post' => 1, 'page' => 2 ) ), 'Publisher must use the native sidebar without altering other screen layouts.' );
		foreach ( array( false, '1', 1, 2 ) as $preference ) {
			$assert_same( 2, Publisher::layout_preference( $preference ), 'Publisher did not select the sidebar.' );
		}
		$box_order = array( 'normal' => 'postimagediv,submitdiv,formatdiv,third-party-options', 'side' => 'ehrman-post-metadata,wpseo_meta' );
		$formats = get_theme_support( 'post-formats' );
		try {
			remove_theme_support( 'post-formats' );
			$assert_same( array( 'normal' => 'ehrman-post-metadata,third-party-options', 'side' => 'submitdiv,postimagediv,wpseo_meta' ), Publisher::box_order( $box_order ), 'A theme without formats must not gain a Format panel.' );
			add_theme_support( 'post-formats', array( 'video' ) );
			$assert_same( array( 'normal' => 'ehrman-post-metadata,third-party-options', 'side' => 'submitdiv,formatdiv,postimagediv,wpseo_meta' ), Publisher::box_order( $box_order ), 'Format must move from a saved custom order to between Publish and Featured Image.' );
		} finally {
			remove_theme_support( 'post-formats' );
			if ( is_array( $formats ) ) add_theme_support( 'post-formats', ...$formats );
		}
		$assert_same( array( 'commentstatusdiv' ), Publisher::open_image( array( 'postimagediv', 'commentstatusdiv' ) ), 'Image must open without changing other collapse preferences.' );
		$settings = array( 'media_buttons' => false, 'teeny' => false, 'default_editor' => 'html' );
		$assert_same( array( 'media_buttons' => true, 'teeny' => false, 'default_editor' => 'tinymce' ), Publisher::editor_settings( $settings, 'content' ), 'Publisher did not default to Visual with native media insertion.' );
		$assert_same( $settings, Publisher::editor_settings( $settings, 'another-editor' ), 'Other editors lost their media controls.' );
		$GLOBALS['current_screen'] = WP_Screen::get( 'dashboard' );
		$assert_same( $layouts, Publisher::layout_columns( $layouts ), 'Other screens lost their layout options.' );
		$assert_same( '2', Publisher::layout_preference( '2' ), 'Other screens lost their saved layout preference.' );
		$assert_same( $box_order, Publisher::box_order( $box_order ), 'Other screens lost their panel order.' );
		$assert_same( array( 'postimagediv' ), Publisher::open_image( array( 'postimagediv' ) ), 'Other screens lost their collapsed image preference.' );
		$assert_same( $settings, Publisher::editor_settings( $settings, 'content' ), 'Other screens lost their media controls.' );
		$GLOBALS['current_screen'] = WP_Screen::get( 'post' );
		ob_start(); Publisher::author_field( get_post( $id ) ); $author_html = ob_get_clean();
		$author_tags = new WP_HTML_Tag_Processor( $author_html );
		$assert( $author_tags->next_tag( 'SELECT' ) && 'post_author_override' === $author_tags->get_attribute( 'name' ), 'Publisher did not render the native author selector.' );
		$assert( Publisher::uses_form( get_post( $id ) ), 'Add Post does not use the publisher.' );
		$assert_same( false, Publisher::block_editor( true, get_post( $id ) ), 'New posts still open the block editor.' );
		$assert_same( 'Title', Publisher::title_label( 'Add title', get_post( $id ) ), 'Form title label is not persistent wording.' );
		$assert_same( false, has_action( 'submitpost_box', array( Publisher::class, 'settings_panel' ) ), 'Separate Post Settings panel remains.' );
		$assert_same( false, has_action( 'post_submitbox_minor_actions', array( Publisher::class, 'proofreading_control' ) ), 'Proofreading should not render in the draft actions.' );
		$assert_same( false, has_action( 'submitpost_box', array( Publisher::class, 'mode_controls' ) ), 'Metadata mode is rendered twice in the sidebar.' );
		$assert_same( false, has_action( 'edit_form_after_title', array( EhrmanBlogDiscovery\Post_Publisher_Audience::class, 'field' ) ), 'Audience remains in the main column.' );
		$assert_same( false, has_action( 'edit_form_after_editor', array( EhrmanBlogDiscovery\Post_Proofreading_Status::class, 'publisher_field' ) ), 'Proofreading remains below the editor.' );
		$assert_same( false, has_action( 'edit_form_after_editor', array( Publisher::class, 'mode_controls' ) ), 'Metadata mode is duplicated below the editor.' );
		$assert( has_action( 'post_submitbox_misc_actions', array( EhrmanBlogDiscovery\Post_Publisher_Audience::class, 'field' ) ) > 10, 'Audience must follow the Yoast SEO and readability rows regardless of plugin load order.' );
		ob_start(); do_action( 'post_submitbox_minor_actions', get_post( $id ) ); do_action( 'post_submitbox_misc_actions', get_post( $id ) ); $html = ob_get_clean();
		foreach ( array( 'ehrman-post-audience', 'ehrman-post-proofreading', 'ehrman-post-metadata-mode' ) as $field_id ) {
			$assert_same( 1, substr_count( $html, 'id="' . $field_id . '"' ), 'Publish must render each control once: ' . $field_id );
		}
		$assert( strpos( $html, 'id="ehrman-post-audience"' ) < strpos( $html, 'id="ehrman-post-proofreading"' ) && strpos( $html, 'id="ehrman-post-proofreading"' ) < strpos( $html, 'id="ehrman-post-metadata-mode"' ), 'Publish fields must show Audience, Proofreading Status, then Metadata.' );
		$assert_same( 1, substr_count( $html, 'name="ehrman_proofreading_nonce"' ), 'Proofreading nonce is missing or duplicated.' );
		$assert( str_contains( $html, '(site default)' ) && 1 === preg_match( '/value="automatic"\s+checked/', $html ), 'Automatic site default is not shown and selected.' );
		$assert( str_contains( $html, '<details><summary>' ) && ! str_contains( $html, '<details open' ), 'Prepublication metadata override should be available but collapsed.' );
		ob_start(); Publisher::mode_controls( get_post( $id ) ); $mode_html = ob_get_clean();
		$assert( ! str_contains( $mode_html, '<select' ) && 2 === substr_count( $mode_html, 'type="radio"' ), 'Publisher metadata mode must use radios.' );
		$assert_same( 1, substr_count( $html, 'name="ehrman_publisher_nonce"' ), 'Metadata mode must contain one publisher nonce.' );
		ob_start(); Publisher::metadata_box(); $review_html = ob_get_clean();
		$assert( str_contains( $review_html, 'id="ehrman-post-metadata-root"' ), 'Metadata review mount point was removed.' );
		$assert( ! str_contains( $review_html, 'ehrman_metadata_mode' ) && ! str_contains( $review_html, 'ehrman_publisher_nonce' ), 'Metadata review duplicates publishing controls.' );
		$submit( $id, 'manual' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$assert_same( $normal_redirect, $redirect( $id ), 'Manual publication left the editor.' );
		$assert_same( 'manual', $observed[$id], 'Manual override was not saved before automatic publication handling.' );
		$assert_same( 'automatic', Publishing::default_mode(), 'Per-post override changed the site default.' );
		ob_start(); Publisher::mode_controls( get_post( $id ) ); $html = ob_get_clean();
		$assert( ! str_contains( $html, '<details' ), 'Published metadata mode must not offer Edit.' );
		$assert( 1 === preg_match( '/<fieldset[^>]+disabled/', $html ) && 1 === preg_match( '/value="manual"\s+checked/', $html ), 'Published mode is not displayed as a locked saved choice.' );
		$assert( Publisher::uses_form( get_post( $id ) ), 'Published form post does not retain its editor.' );
		$submit( $id, 'automatic' ); wp_update_post( array( 'ID' => $id, 'post_title' => 'Changed publisher fixture' ) );
		$assert_same( 'manual', Publishing::mode( $id ), 'A published mode was changed by a crafted form submission.' );
		update_post_meta( $id, Automation::PUBLISHED_META, '1' ); wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$assert_same( 'manual', Publishing::mode( $id ), 'Unpublishing unlocked the metadata choice.' );
		$_POST = array(); update_option( Publishing::OPTION, 'manual' );
		$scheduled = $create(); $submit( $scheduled, 'automatic' );
		wp_update_post( array( 'ID' => $scheduled, 'post_status' => 'future', 'edit_date' => true, 'post_date' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		$assert_same( 'future', get_post_status( $scheduled ), 'Scheduled fixture was not scheduled.' );
		$assert_same( 'automatic', $observed[$scheduled], 'Scheduled posts lost their override.' );
		$assert( ! Publisher::mode_locked( get_post( $scheduled ) ), 'Scheduling locked the choice before publication.' );
		$assert_same( $normal_redirect, $redirect( $scheduled ), 'Scheduling redirected before publication.' );

		// A native form publication redirects without running analysis or requiring JavaScript.
		$_POST = array(); $automatic = $create(); $submit( $automatic, 'automatic' );
		wp_update_post( array( 'ID' => $automatic, 'post_status' => 'draft' ) );
		$assert_same( $normal_redirect, $redirect( $automatic ), 'Saving a draft left the editor.' );
		wp_update_post( array( 'ID' => $automatic, 'post_status' => 'publish' ) );
		$assert_same( $normal_redirect, $redirect( 0 ), 'An invalid post consumed the publication redirect.' );
		$assert_same( $normal_redirect, $redirect( $id ), 'A different post consumed the publication redirect.' );
		$destination = $redirect( $automatic );
		$assert_same( wp_parse_url( admin_url( 'edit.php' ), PHP_URL_PATH ), wp_parse_url( $destination, PHP_URL_PATH ), 'Automatic publication did not return to Posts.' );
		parse_str( wp_parse_url( $destination, PHP_URL_QUERY ), $published_query );
		$assert_same( (string) $automatic, $published_query['ehrman_published'], 'Redirect selected the wrong post.' );
		$assert_same( $normal_redirect, $redirect( $automatic ), 'Publication redirect was reused.' );
		wp_update_post( array( 'ID' => $automatic, 'post_title' => 'Updated automatic post' ) );
		$assert_same( $normal_redirect, $redirect( $automatic ), 'Updating an automatic post left the editor.' );
		$assert_same( array( 'message', 'ehrman_published', 'ehrman_publish_nonce' ), Confirmation::notice_query_args( array( 'message' ) ), 'Notice parameters leaked into later navigation.' );
		$_GET = $published_query; $GLOBALS['current_screen'] = WP_Screen::get( 'edit-post' );
		$html = $notice();
		$assert( str_contains( $html, 'Post published, but metadata needs attention.' ) && str_contains( $html, 'View Metadata' ), 'Missing job was falsely reported as running.' );
		$assert( str_contains( $html, esc_url( add_query_arg( 'search', 'Updated automatic post', EhrmanBlogDiscovery\Post_Ingestion_Page::page_url() ) ) ), 'Missing-job link did not select the post in the worklist.' );
		putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=mysql' ); putenv( 'OPENAI_API_KEY=publisher-test-placeholder' );
		$service = new EhrmanBlogDiscovery\Post_Ingestion_Service();
		$draft_id = $service->queue_automatic( get_post( $automatic ), get_current_user_id() );
		$assert( ! is_wp_error( $draft_id ), 'Could not queue automatic notice fixture.' );
		$draft_before_notice = $service->draft( $draft_id );
		$scheduled_before_notice = wp_next_scheduled( 'ehrman_ingestion_process_draft', array( $draft_id ) );
		$html = $notice();
		$assert_same( $draft_before_notice, $service->draft( $draft_id ), 'Viewing the confirmation changed metadata or usage.' );
		$assert_same( $scheduled_before_notice, wp_next_scheduled( 'ehrman_ingestion_process_draft', array( $draft_id ) ), 'Viewing the confirmation rescheduled metadata generation.' );
		$assert( str_contains( $html, 'Post published. Metadata is being generated automatically.' ), 'Queued job confirmation is missing.' );
		$assert( str_contains( $html, esc_url( EhrmanBlogDiscovery\Post_Ingestion_Page::page_url( $draft_id ) ) ), 'View Metadata did not open the specific record.' );
		$table = EhrmanBlogDiscovery\Database::tables()['ingestion_drafts']; $wpdb = EhrmanBlogDiscovery\Database::client();
		foreach ( array( 'complete', 'not_applicable' ) as $vector_status ) {
			$wpdb->update( $table, array( 'status' => 'approved', 'automatic_status' => 'complete', 'embedding_status' => $vector_status ), array( 'id' => $draft_id ) );
			$assert( str_contains( $notice(), 'Post published. Metadata is ready.' ), 'Completed metadata was reported as still running.' );
		}
		foreach ( array( 'error', 'pending' ) as $vector_status ) {
			$wpdb->update( $table, array( 'automatic_status' => 'attention', 'embedding_status' => $vector_status ), array( 'id' => $draft_id ) );
			$assert( str_contains( $notice(), 'Post published, but metadata needs attention.' ), 'Incomplete vector was reported as complete.' );
		}
		$wpdb->update( $table, array( 'status' => 'queued', 'automatic_status' => 'queued', 'updated_at' => gmdate( 'Y-m-d H:i:s', time() - 11 * MINUTE_IN_SECONDS ) ), array( 'id' => $draft_id ) );
		$assert( str_contains( $notice(), 'Post published, but metadata needs attention.' ), 'Stalled generation was reported as healthy.' );
		$_GET['ehrman_publish_nonce'] = 'invalid'; $assert_same( '', $notice(), 'Unsigned publication confirmation was displayed.' );
		foreach ( array( 'ehrman_published', 'ehrman_publish_nonce' ) as $field ) {
			$_GET = $published_query; $_GET[$field] = array( $published_query[$field] );
			$assert_same( '', $notice(), 'Malformed confirmation input was accepted.' );
		}
		$_GET = $published_query; $_GET['ehrman_published'] = $id;
		$assert_same( '', $notice(), 'Publication confirmation allowed a different post.' );
		$_GET = $published_query; $GLOBALS['current_screen'] = WP_Screen::get( 'post' );
		$assert_same( '', $notice(), 'Publication notice appeared outside the Posts list.' );
		$GLOBALS['current_screen'] = null;
		$assert_same( '', $notice(), 'Publication notice appeared without an admin screen.' );
		$GLOBALS['current_screen'] = WP_Screen::get( 'post' );
		putenv( false === $old_source ? 'EHRMAN_DISCOVERY_POST_SOURCE' : 'EHRMAN_DISCOVERY_POST_SOURCE=' . $old_source );
		putenv( false === $old_key ? 'OPENAI_API_KEY' : 'OPENAI_API_KEY=' . $old_key );
		$_POST = array(); $draft = $create( array( 'post_status' => 'draft' ) );
		$assert( ! Publisher::uses_form( get_post( $draft ) ), 'Existing unmarked posts were switched to a different editor.' );
		$assert_same( 'Existing title', Publisher::title_label( 'Existing title', get_post( $draft ) ), 'Existing editor title label was changed.' );
		$GLOBALS['post'] = get_post( $draft );
		$assert_same( $layouts, Publisher::layout_columns( $layouts ), 'Unmarked posts lost their layout options.' );
		$assert_same( false, Publisher::layout_preference( false ), 'Unmarked posts lost their default layout preference.' );
		$assert_same( $settings, Publisher::editor_settings( $settings, 'content' ), 'Existing unmarked posts lost their media controls.' );
		ob_start(); Publisher::author_field( get_post( $draft ) ); $author_html = ob_get_clean();
		$assert_same( '', $author_html, 'Publisher author field appeared outside its scope.' );
		ob_start(); Publisher::mode_controls( get_post( $draft ) ); $html = ob_get_clean();
		$assert_same( '', $html, 'Unmarked posts received publisher mode controls.' );
		$blocks = $create( array( 'post_content' => '<!-- wp:paragraph --><p>Keep blocks.</p><!-- /wp:paragraph -->' ) );
		update_post_meta( $blocks, Publisher::FORM_META, '1' );
		$assert_same( true, Publisher::block_editor( true, get_post( $blocks ) ), 'Block content was sent to the form editor.' );
		$GLOBALS['post'] = get_post( $blocks );
		$assert_same( $layouts, Publisher::layout_columns( $layouts ), 'Block posts lost their layout options.' );
		$assert_same( '2', Publisher::layout_preference( '2' ), 'Block posts lost their saved layout preference.' );
		$assert_same( $settings, Publisher::editor_settings( $settings, 'content' ), 'Block posts lost their media controls.' );
		ob_start(); Publisher::mode_controls( get_post( $blocks ) ); $html = ob_get_clean();
		$assert_same( '', $html, 'Block posts received publisher mode controls.' );
		$page = $create( array( 'post_type' => 'page' ) );
		$assert_same( true, Publisher::block_editor( true, get_post( $page ) ), 'Pages were affected.' );
		$assert_same( 'Page title', Publisher::title_label( 'Page title', get_post( $page ) ), 'Page title label was changed.' );
		$GLOBALS['post'] = get_post( $page );
		$assert_same( $layouts, Publisher::layout_columns( $layouts ), 'Pages lost their layout options.' );
		$assert_same( 2, Publisher::layout_preference( 2 ), 'Pages lost their saved layout preference.' );
		$assert_same( $settings, Publisher::editor_settings( $settings, 'content' ), 'Pages lost their media controls.' );
		ob_start(); Publisher::mode_controls( get_post( $page ) ); $html = ob_get_clean();
		$assert_same( '', $html, 'Pages received publisher mode controls.' );
		$fresh = $create();
		foreach ( array( '', 'invalid', wp_create_nonce( 'ehrman-publisher-' . $id ) ) as $nonce ) {
			$_POST = array( 'ehrman_publisher_nonce' => $nonce, 'ehrman_metadata_mode' => 'automatic' );
			wp_update_post( array( 'ID' => $fresh, 'post_status' => 'draft' ) );
			$assert( ! metadata_exists( 'post', $fresh, Publishing::META ), 'Invalid nonce saved a publishing preference.' );
		}
		$submit( $fresh, 'invalid' ); wp_update_post( array( 'ID' => $fresh, 'post_title' => 'Invalid preference' ) );
		$assert( ! metadata_exists( 'post', $fresh, Publishing::META ), 'Invalid mode was accepted.' );
		$editor = wp_insert_user( array( 'user_login' => 'publisher-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
		$assert( ! is_wp_error( $editor ), 'Cannot create permission fixture.' ); $users[] = $editor;
		update_post_meta( $fresh, Publisher::FORM_META, '1' );
		wp_set_current_user( $editor );
		$assert( Publisher::uses_form( get_post( $fresh ) ), 'An Editor cannot access another publisher draft.' );
		( new WP_User( $editor ) )->set_role( 'author' );
		wp_set_current_user( 0 ); wp_set_current_user( $editor );
		$own = $create();
		$assert( Publisher::uses_form( get_post( $own ) ), 'Author cannot use Add Post.' );
		ob_start(); Publisher::author_field( get_post( $own ) ); $author_field = ob_get_clean();
		$assert_same( '', $author_field, 'Author can reassign a post.' );
		$submit( $own, 'manual' );
		wp_update_post( array( 'ID' => $own, 'post_status' => 'draft', 'post_title' => 'Author draft' ) );
		$assert_same( 'manual', get_post_meta( $own, Publishing::META, true ), 'Author could not choose a metadata mode.' );
		$assert( Publisher::uses_form( get_post( $own ) ), 'Author lost the custom form on save.' );
		$submit( $fresh, 'automatic' );
		$GLOBALS['post'] = get_post( $id );
		$assert_same( $layouts, Publisher::layout_columns( $layouts ), 'Unauthorized user lost layout options.' );
		$assert_same( 2, Publisher::layout_preference( 2 ), 'Unauthorized user lost layout preference.' );
		wp_update_post( array( 'ID' => $fresh, 'post_title' => 'Editor permission fixture' ) );
		$assert( ! metadata_exists( 'post', $fresh, Publishing::META ), 'Author changed another post metadata mode.' );
		$assert( ! Publisher::uses_form( get_post( $fresh ) ), 'Author can use the form on another post.' );
		ob_start(); Publisher::mode_controls( get_post( $id ) ); $html = ob_get_clean();
		$assert_same( '', $html, 'Unauthorized user received publisher mode controls.' );
		$_GET = $published_query; $GLOBALS['current_screen'] = WP_Screen::get( 'edit-post' );
		$assert_same( '', $notice(), 'Unauthorized user received the automatic publication notice.' );
		Confirmation::remember_publication( $automatic );
		$assert_same( $normal_redirect, $redirect( $automatic ), 'Redirect did not recheck publishing permissions.' );
		wp_set_current_user( (int) $admins[0] );
		$assert_same( $normal_redirect, $redirect( $automatic ), 'Rejected confirmation was reused after permissions changed.' );
	} finally {
		$_POST = array(); wp_set_current_user( (int) $admins[0] );
		foreach ( $ids as $id ) { wp_clear_scheduled_hook( 'publish_future_post', array( $id ) ); wp_delete_post( $id, true ); }
		if ( ! function_exists( 'wp_delete_user' ) ) require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $users as $user ) wp_delete_user( $user );
		if ( false === $old_mode ) delete_option( Publishing::OPTION ); else update_option( Publishing::OPTION, $old_mode );
		remove_action( 'wp_after_insert_post', $observe, 19 );
		add_action( 'wp_after_insert_post', array( Automation::class, 'after_save' ), 20, 4 );
		$_POST = $old_post; $_GET = $old_get; wp_set_current_user( $old_user );
		putenv( false === $old_source ? 'EHRMAN_DISCOVERY_POST_SOURCE' : 'EHRMAN_DISCOVERY_POST_SOURCE=' . $old_source );
		putenv( false === $old_key ? 'OPENAI_API_KEY' : 'OPENAI_API_KEY=' . $old_key );
		$GLOBALS['current_screen'] = $old_screen;
		$GLOBALS['post'] = $old_global_post;
		$GLOBALS['wp_meta_boxes'] = $old_boxes;
	}
} )();
echo "Native publisher: author, editor scope, modes, confirmation hooks, one-time redirects, read-only truthful notices, scheduling, updates and permissions: OK\n";
