<?php
/** Exercise page access against the populated, isolated analytics fixtures. */

use EhrmanBlogDiscovery\Admin_Menu;
use EhrmanBlogDiscovery\AI_Analytics_Page;
use EhrmanBlogDiscovery\Organization_Export_Page;
use EhrmanBlogDiscovery\Plugin;
use EhrmanBlogDiscovery\Topic_Organization_Page;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

( static function () use ( $assert, $assert_same, $marker ): void {
	$original_user = get_current_user_id();
	$get = $_GET;
	$server = $_SERVER;
	$user_id = wp_insert_user( array(
		'user_login' => 'ehrman_access_' . wp_generate_uuid4(),
		'user_pass'  => wp_generate_password( 32 ),
		'role'       => 'subscriber',
	) );
	$assert( ! is_wp_error( $user_id ), 'Could not create a temporary account for permission tests.' );
	$render = static function ( callable $callback, string $tab = '' ): string {
		$_GET = array( 'tab' => $tab );
		ob_start();
		try {
			$callback();
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
	};
	$die = static fn() => static function ( $message, $title, $args ) {
		throw new RuntimeException( (string) $message, (int) ( $args['response'] ?? 0 ) );
	};
	add_filter( 'wp_die_handler', $die );
	try {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		foreach ( array( 'subscriber', 'contributor', 'author', 'editor' ) as $role ) {
			wp_set_current_user( 0 );
			( new WP_User( $user_id ) )->set_role( $role );
			wp_set_current_user( $user_id );
			$editor = 'editor' === $role;
			$publisher = $editor || 'author' === $role;
			$assert_same( $publisher, current_user_can( Admin_Menu::view_capability( Admin_Menu::METADATA ) ), "$role: wrong metadata menu access." );
			$info = $render( array( Plugin::instance(), 'render_information_page' ) );
			$assert( $publisher ? str_contains( $info, 'System Information' ) : '' === $info, "$role: wrong guide access." );
			$assert_same( '', $render( array( Plugin::instance(), 'render_admin_page' ) ), "$role: settings exposed." );
			foreach ( array( 'subject-areas', 'categories', 'topics' ) as $tab ) {
				$html = $render( array( Topic_Organization_Page::class, 'render' ), $tab );
				$assert( $editor ? str_contains( $html, 'data-ebd-topic-directory' ) : '' === $html, "$role: wrong directory access for $tab." );
				$assert( ! str_contains( $html, 'action=new' ), "$role: topic creation exposed." );
				$assert_same( $editor, str_contains( $html, 'tab=export' ), "$role: wrong Export tab access." );
			}
			$_GET = array( 'tab' => 'export' );
			Topic_Organization_Page::save();
			$html = $render( array( Topic_Organization_Page::class, 'render' ), 'export' );
			$assert( $editor ? str_contains( $html, 'Download PDF' ) && str_contains( $html, 'Download CSV' ) : '' === $html, "$role: wrong structure download controls." );
			// GET must fail for everyone, but only authorized users reach the POST requirement.
			$status = 0;
			try {
				Organization_Export_Page::download();
			} catch ( RuntimeException $error ) {
				$status = $error->getCode();
			}
			$assert_same( $editor ? 405 : 403, $status, "$role: wrong structure download access." );
			foreach ( array( 'overview' => 'Combined AI Costs', 'ask-ai' => $marker . ' paid', 'post-metadata' => 'Generation runs' ) as $tab => $expected ) {
				$html = $render( array( AI_Analytics_Page::class, 'render' ), $tab );
				$assert( $editor ? str_contains( $html, $expected ) : '' === $html, "$role: wrong report access for $tab." );
				$assert( ! str_contains( $html, 'ehrman_ai_analytics_csv' ) && ! str_contains( $html, 'ehrman_ai_analytics_reset' ), "$role: export or reset exposed." );
			}
		}
		// The Editor can open these pages but cannot invoke their privileged actions directly.
		$assert( current_user_can( 'edit_others_posts' ), 'Expected an Editor for direct request tests.' );
		$_GET = array( 'tab' => 'topics', 'action' => 'new' );
		$blocked = false;
		try {
			Topic_Organization_Page::save();
		} catch ( RuntimeException $error ) {
			$blocked = 403 === $error->getCode();
		}
		$assert( $blocked, 'The load hook did not reject an Editor opening the new topic form.' );
		$_GET = array( 'tab' => 'topics' );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		foreach ( array(
			array( Topic_Organization_Page::class, 'save' ),
			array( AI_Analytics_Page::class, 'export_csv' ),
			array( AI_Analytics_Page::class, 'reset_test_analytics' ),
		) as $action ) {
			$status = 0;
			try {
				$action();
			} catch ( RuntimeException $error ) {
				$status = $error->getCode();
			}
			$assert_same( 403, $status, 'Editor was not refused: ' . $action[1] );
		}
	} finally {
		remove_filter( 'wp_die_handler', $die );
		$_GET = $get;
		$_SERVER = $server;
		wp_set_current_user( $original_user );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user_id );
	}
	echo "Blog Search access: publishing roles, Editor reports and topic exports, protected actions: OK\n";
} )();
