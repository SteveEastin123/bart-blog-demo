<?php
/**
 * Private editorial readiness for audio narration.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;

/** Keeps proofreading independent of publication and search metadata. */
final class Post_Proofreading_Status {

	public const META   = '_ehrman_proofreading_status';
	public const COLUMN = 'ehrman_proofreading_status';

	/** Registers staff editor controls and a private administration column. */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_action( 'edit_form_after_editor', array( self::class, 'publisher_field' ), 4 );
		add_action( 'add_meta_boxes_post', array( self::class, 'box' ) );
		add_action( 'wp_after_insert_post', array( self::class, 'save' ), 7, 2 );
		add_filter( 'manage_post_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_post_posts_custom_column', array( self::class, 'column' ), 10, 2 );
	}

	/** Excludes the protected value from public REST responses and custom fields. */
	public static function register_meta(): void {
		register_post_meta(
			'post',
			self::META,
			array(
				'type'          => 'string',
				'single'        => true,
				'default'       => 'in_progress',
				'show_in_rest'  => false,
				'auth_callback' => static fn( $allowed, $key, $id ): bool => current_user_can( 'edit_post', Database::integer( $id ) ),
			)
		);
	}

	/**
	 * Missing or unrecognized status never implies proofreading has been completed.
	 *
	 * @param int $post_id Native post ID.
	 */
	public static function status( int $post_id ): string {
		return 'complete' === get_post_meta( $post_id, self::META, true ) ? 'complete' : 'in_progress';
	}

	/**
	 * Places the control immediately after Post on the custom publisher form.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function publisher_field( WP_Post $post ): void {
		if ( Post_Publisher::uses_form( $post ) ) {
			self::field( $post );
		}
	}

	/**
	 * Retains the same control for authorized editors using the native editor.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function box( WP_Post $post ): void {
		if ( ! Post_Publisher::uses_form( $post ) && current_user_can( 'edit_post', $post->ID ) ) {
			add_meta_box( 'ehrman-proofreading', __( 'Proofreading Status', 'ehrman-blog-discovery' ), array( self::class, 'field' ), 'post', 'normal', 'high' );
		}
	}

	/**
	 * Renders only on authorized WordPress post-editing screens.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function field( WP_Post $post ): void {
		if ( ! is_admin() || 'post' !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$html = Template::render(
			'admin/post-proofreading.php',
			array(
				'post_id' => $post->ID,
				'status'  => self::status( $post->ID ),
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted template escapes the saved choice.
		echo $html;
	}

	/**
	 * Saves an explicit selection with the draft; ignores imports, quick edits and autosaves.
	 *
	 * @param int     $post_id Native post ID.
	 * @param WP_Post $post Saved native post.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( 'post' !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id )
			|| wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$nonce = isset( $_POST['ehrman_proofreading_nonce'] ) && is_string( $_POST['ehrman_proofreading_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ehrman_proofreading_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ehrman-proofreading-' . $post_id ) ) {
			return;
		}
		$value = isset( $_POST['ehrman_proofreading_status'] ) && is_string( $_POST['ehrman_proofreading_status'] ) ? sanitize_text_field( wp_unslash( $_POST['ehrman_proofreading_status'] ) ) : '';
		if ( in_array( $value, array( 'in_progress', 'complete' ), true ) ) {
			update_post_meta( $post_id, self::META, $value );
		}
	}

	/**
	 * Adds a status column next to the title for staff with post-editing access.
	 *
	 * @param array<string,string> $columns Native post-list columns.
	 * @return array<string,string>
	 */
	public static function columns( array $columns ): array {
		if ( ! is_admin() || ! current_user_can( 'edit_posts' ) ) {
			return $columns;
		}
		$updated = array();
		foreach ( $columns as $key => $label ) {
			$updated[ $key ] = $label;
			if ( 'title' === $key ) {
				$updated[ self::COLUMN ] = __( 'Proofreading Status', 'ehrman-blog-discovery' );
			}
		}
		if ( ! isset( $updated[ self::COLUMN ] ) ) {
			$updated[ self::COLUMN ] = __( 'Proofreading Status', 'ehrman-blog-discovery' );
		}
		return $updated;
	}

	/**
	 * Displays status only for posts the current staff member may edit.
	 *
	 * @param string $column Column key.
	 * @param int    $post_id Native post ID.
	 */
	public static function column( string $column, int $post_id ): void {
		if ( self::COLUMN === $column && is_admin() && 'post' === get_post_type( $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
			echo esc_html( 'complete' === self::status( $post_id ) ? __( 'Complete', 'ehrman-blog-discovery' ) : __( 'In Progress', 'ehrman-blog-discovery' ) );
		}
	}
}
