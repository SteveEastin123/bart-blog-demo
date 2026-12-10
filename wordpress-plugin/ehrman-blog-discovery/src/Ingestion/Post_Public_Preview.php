<?php
/**
 * Per-post public-preview choices on the native publisher form.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;
use WP_Error;

/** Writes content shortcodes; MemberPress alone enforces membership access. */
final class Post_Public_Preview {

	public const META       = '_ehrman_public_preview';
	public const ERROR_META = '_ehrman_public_preview_error';
	/**
	 * Validated choices for the current native save.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static array $pending = array();

	/** Registers only form-specific save handling, never imports or background publication. */
	public static function register(): void {
		Post_Public_Preview_Settings::register();
		add_action( 'edit_form_after_editor', array( self::class, 'field' ), 8 );
		add_filter( 'wp_insert_post_data', array( self::class, 'prepare' ), 90, 2 );
		add_action( 'wp_after_insert_post', array( self::class, 'saved' ), 6, 2 );
	}

	/** Returns the configured partial rule, not a membership ID. */
	public static function rule(): int {
		return max( 0, Database::integer( apply_filters( 'ehrman_discovery_public_preview_rule_id', 674 ) ) );
	}

	/**
	 * Refuses protected publication when the site's access integration is unavailable.
	 *
	 * @param int|null $rule_id Existing wrapper rule, or the configured default.
	 * @return true|WP_Error
	 */
	public static function available( ?int $rule_id = null ) {
		$rule = get_post( $rule_id ?? self::rule() );
		if ( ! shortcode_exists( 'mepr-show' ) || ! shortcode_exists( 'standardcta' ) || ! $rule instanceof WP_Post || 'memberpressrule' !== $rule->post_type || 'publish' !== $rule->post_status ) {
			return new WP_Error( 'preview_unavailable', __( 'MemberPress preview protection is not configured on this site. The post can be saved as a draft, but not published with a protected preview.', 'ehrman-blog-discovery' ) );
		}
		return true;
	}

	/**
	 * Reads a frozen post choice. Existing posts without a choice remain unchanged.
	 *
	 * @param WP_Post $post Native post.
	 * @return array{mode:string,words:int,paragraph:bool}
	 */
	public static function choice( WP_Post $post ): array {
		$saved = get_post_meta( $post->ID, self::META, true );
		if ( is_array( $saved ) && isset( $saved['mode'] ) && in_array( $saved['mode'], array( 'inherit', 'custom', 'public' ), true ) ) {
			return array_merge( Post_Public_Preview_Settings::sanitize( $saved ), array( 'mode' => $saved['mode'] ) );
		}
		return array_merge( Post_Public_Preview_Settings::defaults(), array( 'mode' => 'auto-draft' === $post->post_status || Post_Public_Preview_Content::managed( $post->post_content ) ? 'inherit' : 'public' ) );
	}

	/**
	 * Freezes defaults when the new form is first opened, including before autosave.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function initialize( WP_Post $post ): void {
		if ( 'auto-draft' === $post->post_status && ! metadata_exists( 'post', $post->ID, self::META ) ) {
			update_post_meta( $post->ID, self::META, self::choice( $post ) );
		}
	}

	/**
	 * Shows resolved defaults, a custom override and an explicit unprotected choice.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function field( WP_Post $post ): void {
		if ( ! Post_Publisher::uses_form( $post ) ) {
			return;
		}
		$choice       = self::choice( $post );
		$defaults     = 'inherit' === $choice['mode'] ? $choice : Post_Public_Preview_Settings::defaults();
		$availability = self::available( Post_Public_Preview_Content::rule_id( $post->post_content ) );
		$html         = Template::render(
			'admin/post-public-preview.php',
			array(
				'choice'       => $choice,
				'defaults'     => $defaults,
				'managed'      => Post_Public_Preview_Content::managed( $post->post_content ),
				'legacy'       => Post_Public_Preview_Content::has_access( $post->post_content ) && ! Post_Public_Preview_Content::managed( $post->post_content ),
				'error'        => Database::text( get_post_meta( $post->ID, self::ERROR_META, true ) ),
				'availability' => is_wp_error( $availability ) ? $availability->get_error_message() : '',
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template escapes labels and stored values.
		echo $html;
	}

	/**
	 * Prepares content before native storage, revisions and automatic metadata jobs.
	 *
	 * @param array<string,mixed> $data Slashed native post data.
	 * @param array<string,mixed> $postarr Native post arguments.
	 * @return array<string,mixed>
	 */
	public static function prepare( array $data, array $postarr ): array {
		$id    = Database::integer( $postarr['ID'] ?? 0 );
		$post  = get_post( $id );
		$nonce = isset( $_POST['ehrman_publisher_nonce'] ) && is_string( $_POST['ehrman_publisher_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ehrman_publisher_nonce'] ) ) : '';
		if ( ! $post instanceof WP_Post || ! Post_Publisher::uses_form( $post ) || 'post' !== ( $data['post_type'] ?? '' )
			|| ! wp_verify_nonce( $nonce, 'ehrman-publisher-' . $id ) || wp_is_post_autosave( $id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return $data;
		}
		$mode = isset( $_POST['ehrman_preview_mode'] ) && is_string( $_POST['ehrman_preview_mode'] ) ? sanitize_key( wp_unslash( $_POST['ehrman_preview_mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'inherit', 'custom', 'public' ), true ) ) {
			return $data;
		}
		$old            = self::choice( $post );
		$choice         = 'inherit' === $old['mode'] ? $old : Post_Public_Preview_Settings::defaults();
		$choice['mode'] = $mode;
		$error          = null;
		if ( 'custom' === $mode ) {
			$words = isset( $_POST['ehrman_preview_words'] ) && is_scalar( $_POST['ehrman_preview_words'] ) ? filter_var( wp_unslash( (string) $_POST['ehrman_preview_words'] ), FILTER_VALIDATE_INT ) : false;
			if ( false === $words || $words < 1 || $words > 5000 ) {
				$error = new WP_Error( 'preview_words', __( 'Enter a public-preview word count between 1 and 5,000.', 'ehrman-blog-discovery' ) );
			} else {
				$choice['words']     = $words;
				$choice['paragraph'] = isset( $_POST['ehrman_preview_paragraph'] ) && '1' === $_POST['ehrman_preview_paragraph'];
			}
		}
		$content = wp_unslash( Database::text( $data['post_content'] ?? '' ) );
		$managed = Post_Public_Preview_Content::managed( $content );
		$reapply = isset( $_POST['save'] ) && 'ehrman-preview' === $_POST['save'];
		$result  = $content;
		if ( ! $error && Post_Public_Preview_Content::has_access( $content ) && ! $managed ) {
			// Never adopt or remove another editor's manually supplied access rules.
			return $data;
		}
		if ( ! $error && 'public' === $mode && $managed ) {
			$result = Post_Public_Preview_Content::unwrap( $content );
		} elseif ( ! $error && 'public' !== $mode && '' !== trim( $content ) ) {
			if ( $managed && ! $reapply && $choice === $old ) {
				$unwrapped = Post_Public_Preview_Content::unwrap( $content );
				$result    = is_wp_error( $unwrapped ) ? $unwrapped : $content;
			} else {
				$result = Post_Public_Preview_Content::apply( $content, $choice['words'], $choice['paragraph'], self::rule() );
			}
		}
		if ( is_wp_error( $result ) ) {
			$error = $result;
		}
		if ( ! $error && 'public' !== $mode && in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
			$ready = self::available( is_string( $result ) ? Post_Public_Preview_Content::rule_id( $result ) : null );
			if ( is_wp_error( $ready ) ) {
				$error = $ready;
			} elseif ( ! is_string( $result ) || ! Post_Public_Preview_Content::managed( $result ) ) {
				$error = new WP_Error( 'preview_empty', __( 'Add article text before publishing with a protected preview.', 'ehrman-blog-discovery' ) );
			}
		}
		if ( $error && 'publish' === $post->post_status ) {
			wp_die(
				esc_html( $error->get_error_message() ),
				esc_html__( 'Public Preview', 'ehrman-blog-discovery' ),
				array(
					'back_link' => true,
					'response'  => 400,
				)
			);
		}
		if ( $error && in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
			$data['post_status'] = 'draft';
		}
		if ( ! is_wp_error( $result ) ) {
			$data['post_content'] = wp_slash( $result );
		}
		self::$pending[ $id ] = array(
			'choice' => $error && 'preview_words' === $error->get_error_code() ? $old : $choice,
			'error'  => $error ? $error->get_error_message() : '',
		);
		return $data;
	}

	/**
	 * Persists only validated choices after WordPress has stored the prepared content.
	 *
	 * @param int     $id Saved post ID.
	 * @param WP_Post $post Saved native post.
	 */
	public static function saved( int $id, WP_Post $post ): void {
		if ( 'post' !== $post->post_type || ! isset( self::$pending[ $id ] ) ) {
			return;
		}
		$pending = self::$pending[ $id ];
		unset( self::$pending[ $id ] );
		update_post_meta( $id, self::META, $pending['choice'] );
		if ( $pending['error'] ) {
			update_post_meta( $id, self::ERROR_META, $pending['error'] );
		} else {
			delete_post_meta( $id, self::ERROR_META );
		}
	}
}
