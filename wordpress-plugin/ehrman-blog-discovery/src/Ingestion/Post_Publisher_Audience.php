<?php
/**
 * Native WordPress membership tags for the publisher form.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;

/** Assigns tags only; the site's membership plugin remains responsible for access. */
final class Post_Publisher_Audience {

	private const TAGS = array(
		'gold'     => 'Gold',
		'platinum' => 'Platinum',
	);

	/**
	 * Reads existing WordPress tags rather than storing a second audience preference.
	 *
	 * @param int $post_id Native post ID.
	 */
	public static function selection( int $post_id ): string {
		foreach ( array( 'platinum', 'gold' ) as $value ) {
			if ( has_term( self::TAGS[ $value ], 'post_tag', $post_id ) ) {
				return $value;
			}
		}
		return 'all';
	}

	/**
	 * Shows the audience above the publish action, outside the metadata controls.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function field( WP_Post $post ): void {
		$taxonomy = get_taxonomy( 'post_tag' );
		if ( ! Post_Publisher::uses_form( $post ) || ! $taxonomy || ! is_string( $taxonomy->cap->assign_terms ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted template escapes the selected value and labels.
		echo Template::render( 'admin/post-publisher-audience.php', array( 'audience' => self::selection( $post->ID ) ) );
	}

	/**
	 * Called after the publisher verifies its form nonce, permissions and autosave guard.
	 *
	 * @param WP_Post $post Saved native post.
	 */
	public static function save( WP_Post $post ): void {
		$taxonomy = get_taxonomy( 'post_tag' );
		if ( ! Post_Publisher::uses_form( $post ) || ! $taxonomy || ! is_string( $taxonomy->cap->assign_terms ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Post_Publisher::save_preferences verifies the form nonce before calling.
		$value = isset( $_POST['ehrman_audience'] ) && is_string( $_POST['ehrman_audience'] ) ? sanitize_key( wp_unslash( $_POST['ehrman_audience'] ) ) : '';
		if ( ! in_array( $value, array( 'all', 'gold', 'platinum' ), true ) || self::selection( $post->ID ) === $value ) {
			// An unchanged form must also preserve older posts that already carry both tags.
			return;
		}
		if ( 'all' !== $value ) {
			$result = wp_add_object_terms( $post->ID, self::TAGS[ $value ], 'post_tag' );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html__( 'The post was saved, but its audience tag could not be added. Reopen the post and check its audience before continuing.', 'ehrman-blog-discovery' ) );
			}
		}
		// Add the selected tag first; never remove existing protection if adding it failed.
		$remove = array_values( array_diff_key( self::TAGS, array( $value => true ) ) );
		$result = wp_remove_object_terms( $post->ID, $remove, 'post_tag' );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html__( 'The post was saved, but its previous audience tag could not be removed. Reopen the post and check its audience before continuing.', 'ehrman-blog-discovery' ) );
		}
	}
}
