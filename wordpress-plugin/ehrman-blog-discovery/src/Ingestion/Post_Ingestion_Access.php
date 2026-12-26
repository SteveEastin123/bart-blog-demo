<?php
/**
 * WordPress publishing permissions for the editor and metadata workflow.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Checks the current post owner and permissions, not the user who generated a draft. */
final class Post_Ingestion_Access {
	public const CAPABILITY = 'publish_posts';

	/**
	 * Scheduled jobs recheck the original publisher instead of the cron user.
	 *
	 * @param int      $post_id Local WordPress post ID.
	 * @param int|null $user_id Publisher ID, or null for the current user.
	 */
	public static function can_manage( int $post_id, ?int $user_id = null ): bool {
		$user_id ??= get_current_user_id();
		return $user_id > 0 && $post_id > 0 && 'post' === get_post_type( $post_id )
			&& user_can( $user_id, self::CAPABILITY ) && user_can( $user_id, 'edit_post', $post_id );
	}

	/**
	 * Unlinked imports have no local owner. Never infer one from a source ID or byline.
	 *
	 * @param array<string,mixed> $record Metadata record.
	 */
	public static function can_access_record( array $record ): bool {
		$id = Database::integer( $record['wordpress_post_id'] ?? null );
		return $id > 0 ? self::can_manage( $id ) : current_user_can( 'manage_options' ) && current_user_can( self::CAPABILITY );
	}

	/** Apply ownership before counting and paginating both history and pending reviews. */
	public static function record_scope_sql(): string {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return '1=0';
		}
		$others = current_user_can( 'edit_others_posts' );
		if ( $others && current_user_can( 'manage_options' ) ) {
			return '1=1';
		}
		$wpdb  = Database::client();
		$posts = $wpdb->prepare( "SELECT ID FROM %i WHERE post_type='post'", $wpdb->posts );
		if ( ! $others ) {
			$posts .= $wpdb->prepare( ' AND post_author=%d', get_current_user_id() );
		}
		return 'wordpress_post_id IN (' . $posts . ')';
	}
}
