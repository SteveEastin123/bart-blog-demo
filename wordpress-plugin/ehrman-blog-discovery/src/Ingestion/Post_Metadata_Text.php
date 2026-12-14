<?php
/**
 * Private transcript input and publication readiness for metadata generation.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;

/** Keeps transcripts out of public content and prevents empty automatic requests. */
final class Post_Metadata_Text {

	public const TRANSCRIPT_META = '_ehrman_metadata_transcript';
	public const NEEDS_TEXT_META = '_ehrman_metadata_needs_text';

	/**
	 * Records a rejected native publication for the current request only.
	 *
	 * @var bool
	 */
	private static bool $publication_blocked = false;

	/** Registers private storage, the native form and bounded worklist readiness. */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		// Keep the transcript beside the article, ahead of the public preview cutoff.
		add_action( 'edit_form_after_editor', array( self::class, 'field' ), 4 );
		add_filter( 'wp_insert_post_data', array( self::class, 'guard_publication' ), 99, 2 );
		add_filter( 'redirect_post_location', array( self::class, 'redirect' ), 20 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'wp_after_insert_post', array( self::class, 'refresh_status' ), 10, 2 );
		add_action( 'wp_restore_post_revision', array( self::class, 'restored_revision' ) );
	}

	/** Protects transcript text from public REST responses and enables native revisions. */
	public static function register_meta(): void {
		register_post_meta(
			'post',
			self::TRANSCRIPT_META,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => false,
				'revisions_enabled' => true,
				'sanitize_callback' => 'sanitize_textarea_field',
				'auth_callback'     => static fn( $allowed, $key, $id ): bool => current_user_can( 'manage_options' ) && current_user_can( 'edit_post', Database::integer( $id ) ),
			)
		);
	}

	/**
	 * Returns saved private text, never fetching captions or recordings.
	 *
	 * @param int $post_id Native post ID.
	 */
	public static function transcript( int $post_id ): string {
		return Database::text( get_post_meta( $post_id, self::TRANSCRIPT_META, true ) );
	}

	/**
	 * Rejects blank, punctuation-only and URL-only input without imposing a new word minimum.
	 *
	 * @param string $text Plain article or transcript text.
	 */
	public static function has_text( string $text ): bool {
		$text = preg_replace( '~(?:https?://|www\.)\S+~iu', '', $text );
		return is_string( $text ) && 1 === preg_match( '/\p{L}/u', $text );
	}

	/**
	 * Checks the combined saved source, including a private transcript.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function needs_text( WP_Post $post ): bool {
		return ! self::has_text( Database::text( Post_Ingestion_Post_Source::input( $post )['post_text'] ) );
	}

	/**
	 * Shows a private, optional transcript below the article editor.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function field( WP_Post $post ): void {
		if ( Post_Publisher::uses_form( $post ) ) {
			$transcript = self::transcript( $post->ID );
			$html       = Template::render(
				'admin/post-transcript.php',
				array(
					'transcript' => $transcript,
					'open'       => '' !== trim( $transcript ) || Post_Publisher_Panel_Settings::expanded( Post_Publisher_Panel_Settings::TRANSCRIPT )
						|| ( 'auto-draft' !== $post->post_status && (bool) get_post_meta( $post->ID, self::NEEDS_TEXT_META, true ) ),
				)
			);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted template escapes the saved transcript.
			echo $html;
		}
	}

	/**
	 * Called only after the publisher verifies its form nonce and editing permissions.
	 *
	 * @param int $post_id Native post ID.
	 */
	public static function save( int $post_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Post_Publisher::save_preferences verifies the nonce before calling.
		if ( isset( $_POST['ehrman_transcript'] ) && is_string( $_POST['ehrman_transcript'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the caller.
			update_post_meta( $post_id, self::TRANSCRIPT_META, wp_slash( sanitize_textarea_field( wp_unslash( $_POST['ehrman_transcript'] ) ) ) );
		}
	}

	/**
	 * Keeps an automatic first publication/scheduling attempt as a saved draft without text.
	 * Does not intercept imports, existing published posts or other editorial integrations.
	 *
	 * @param array<string,mixed> $data Slashed post data.
	 * @param array<string,mixed> $postarr Original post data.
	 * @return array<string,mixed>
	 */
	public static function guard_publication( array $data, array $postarr ): array {
		$id    = Database::integer( $postarr['ID'] ?? null );
		$post  = get_post( $id );
		$nonce = isset( $_POST['ehrman_publisher_nonce'] ) && is_string( $_POST['ehrman_publisher_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ehrman_publisher_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ehrman-publisher-' . $id ) || ! $post instanceof WP_Post || ! Post_Publisher::uses_form( $post )
			|| Post_Publisher::mode_locked( $post ) || ! in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		$mode = isset( $_POST['ehrman_metadata_mode'] ) && is_string( $_POST['ehrman_metadata_mode'] ) ? sanitize_key( wp_unslash( $_POST['ehrman_metadata_mode'] ) ) : Post_Ingestion_Publishing_Settings::mode( $id );
		if ( ! in_array( $mode, array( 'manual', 'automatic' ), true ) ) {
			$mode = Post_Ingestion_Publishing_Settings::mode( $id );
		}
		if ( 'automatic' !== $mode ) {
			return $data;
		}
		$transcript = isset( $_POST['ehrman_transcript'] ) && is_string( $_POST['ehrman_transcript'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ehrman_transcript'] ) ) : self::transcript( $id );
		$text       = Post_Ingestion_Post_Source::article_text( wp_unslash( Database::text( $data['post_content'] ?? null ) ) );
		if ( ! self::has_text( $text ) && ! self::has_text( $transcript ) ) {
			$data['post_status']       = 'draft';
			self::$publication_blocked = true;
		}
		return $data;
	}

	/**
	 * Adds a non-sensitive publication warning to the native redirect.
	 *
	 * @param string $location Native edit URL.
	 */
	public static function redirect( string $location ): string {
		return self::$publication_blocked ? add_query_arg( 'ehrman_needs_text', '1', remove_query_arg( 'message', $location ) ) : $location;
	}

	/** Shows the fallback when JavaScript is unavailable or the server rejected publication. */
	public static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only warning with no submitted values rendered.
		if ( isset( $_GET['ehrman_needs_text'] ) && current_user_can( 'manage_options' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Post saved as a draft, not published. Automatic metadata requires article text or a transcript. Add text or choose Manual before publishing.', 'ehrman-blog-discovery' ) . '</p></div>';
		}
	}

	/**
	 * Stores a lightweight marker so worklist filters never scan full article/transcript bodies.
	 *
	 * @param int     $id Native post ID.
	 * @param WP_Post $post Saved post after the publisher has saved its transcript.
	 */
	public static function refresh_status( int $id, WP_Post $post ): void {
		if ( 'post' !== $post->post_type || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) {
			return;
		}
		if ( self::needs_text( $post ) ) {
			update_post_meta( $id, self::NEEDS_TEXT_META, '1' );
		} else {
			delete_post_meta( $id, self::NEEDS_TEXT_META );
		}
	}

	/**
	 * Revision restoration restores private metadata after the normal post save hooks.
	 *
	 * @param int $id Native post ID.
	 */
	public static function restored_revision( int $id ): void {
		$post = get_post( $id );
		if ( $post instanceof WP_Post ) {
			self::refresh_status( $id, $post );
		}
	}
}
