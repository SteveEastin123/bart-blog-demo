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
		add_action( 'edit_form_after_editor', array( self::class, 'field' ), 5 );
		add_action( 'wp_ajax_ehrman_public_preview', array( self::class, 'editor_action' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'prepare' ), 90, 2 );
		add_action( 'wp_after_insert_post', array( self::class, 'saved' ), 6, 2 );
		add_filter( 'the_content', array( Post_Public_Preview_Content::class, 'rendered_content' ), 12 );
	}

	/** Returns the configured partial rule, not a membership ID. */
	public static function rule(): int {
		$rule = Post_Public_Preview_Settings::shortcodes()['rule'];
		return max( 0, Database::integer( apply_filters( 'ehrman_discovery_public_preview_rule_id', $rule ) ) );
	}

	/**
	 * Checks the site's access integration for an editor warning only.
	 *
	 * @param int|null $rule_id Existing wrapper rule, or the configured default.
	 * @return true|WP_Error
	 */
	public static function available( ?int $rule_id = null ) {
		$rule = get_post( $rule_id ?? self::rule() );
		if ( ! shortcode_exists( 'mepr-show' ) || ! shortcode_exists( 'standardcta' ) || ! $rule instanceof WP_Post || 'memberpressrule' !== $rule->post_type || 'publish' !== $rule->post_status ) {
			return new WP_Error( 'preview_unavailable', __( 'MemberPress protection could not be verified. You can publish or schedule this post, but everyone may be able to read the full article.', 'ehrman-blog-discovery' ) );
		}
		return true;
	}

	/**
	 * Reads saved word/paragraph preferences, accepting earlier radio-mode records.
	 *
	 * @param WP_Post $post Native post.
	 * @return array{words:int,paragraph:bool}
	 */
	public static function choice( WP_Post $post ): array {
		$saved = get_post_meta( $post->ID, self::META, true );
		if ( is_array( $saved ) ) {
			return Post_Public_Preview_Settings::sanitize( $saved );
		}
		return Post_Public_Preview_Settings::defaults();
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
	 * Shows word/paragraph preferences and explicit editor actions.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function field( WP_Post $post ): void {
		if ( ! Post_Publisher::uses_form( $post ) ) {
			return;
		}
		$choice       = self::choice( $post );
		$availability = self::available( Post_Public_Preview_Content::rule_id( $post->post_content ) );
		$saved_error  = Database::text( get_post_meta( $post->ID, self::ERROR_META, true ) );
		// Older drafts stored a publication block. Show only the current availability warning instead.
		if ( __( 'MemberPress preview protection is not configured on this site. The post can be saved as a draft, but not published with a protected preview.', 'ehrman-blog-discovery' ) === $saved_error ) {
			$saved_error = '';
		}
		$html = Template::render(
			'admin/post-public-preview.php',
			array(
				'choice'       => $choice,
				'managed'      => Post_Public_Preview_Content::managed( $post->post_content ),
				'legacy'       => Post_Public_Preview_Content::has_access( $post->post_content ) && ! Post_Public_Preview_Content::managed( $post->post_content ),
				'error'        => $saved_error,
				'availability' => is_wp_error( $availability ) ? $availability->get_error_message() : '',
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Template escapes labels and stored values.
		echo $html;
	}

	/**
	 * Transforms unsaved editor content without writing a post or making external calls.
	 *
	 * @param string $content Current editor content.
	 * @param string $action Explicit button action.
	 * @param int    $words Requested word count.
	 * @param bool   $paragraph Finish the containing paragraph.
	 * @return string|WP_Error
	 */
	public static function transform( string $content, string $action, int $words, bool $paragraph ) {
		$managed = Post_Public_Preview_Content::managed( $content );
		if ( ( 'insert' === $action && ! $managed ) || ( 'update' === $action && $managed ) ) {
			return Post_Public_Preview_Content::apply( $content, $words, $paragraph, self::rule(), Post_Public_Preview_Settings::shortcodes()['format'] );
		}
		if ( 'remove' === $action && $managed ) {
			return Post_Public_Preview_Content::unwrap( $content );
		}
		return new WP_Error( 'preview_action', __( 'The preview codes have changed. Review the article before trying again.', 'ehrman-blog-discovery' ) );
	}

	/** Returns transformed content only to a permitted publisher with a valid post nonce. */
	public static function editor_action(): void {
		$id   = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post = get_post( $id );
		check_ajax_referer( 'ehrman-publisher-' . $id );
		if ( ! $post instanceof WP_Post || ! Post_Publisher::uses_form( $post ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change preview codes for this post.', 'ehrman-blog-discovery' ) ), 403 );
		}
		$action = isset( $_POST['preview_action'] ) && is_string( $_POST['preview_action'] ) ? sanitize_key( wp_unslash( $_POST['preview_action'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed as HTML without executing shortcodes; returned only to the same authorized editor. Native saving applies WordPress content permissions.
		$content = isset( $_POST['content'] ) && is_string( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
		$result  = self::apply_action( $content, $action, self::submitted_choice( $_POST ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		$availability = self::available( Post_Public_Preview_Content::rule_id( $result ) );
		wp_send_json_success(
			array(
				'content'      => $result,
				'availability' => is_wp_error( $availability ) ? $availability->get_error_message() : '',
			)
		);
	}

	/**
	 * Validates the two explicit preview controls.
	 *
	 * @param array<mixed> $request Nonce-verified form data.
	 * @return array{words:int,paragraph:bool}|WP_Error
	 */
	private static function submitted_choice( array $request ) {
		$words = isset( $request['ehrman_preview_words'] ) && is_scalar( $request['ehrman_preview_words'] ) ? filter_var( wp_unslash( (string) $request['ehrman_preview_words'] ), FILTER_VALIDATE_INT ) : false;
		if ( false === $words || $words < 1 || $words > 5000 ) {
			return new WP_Error( 'preview_words', __( 'Enter a public-preview word count between 1 and 5,000.', 'ehrman-blog-discovery' ) );
		}
		return array(
			'words'     => $words,
			'paragraph' => isset( $request['ehrman_preview_paragraph'] ) && '1' === $request['ehrman_preview_paragraph'],
		);
	}

	/**
	 * Both editor and form actions allow removing a cutoff regardless of the word count.
	 *
	 * @param string                                   $content Article markup.
	 * @param string                                   $action Requested cutoff action.
	 * @param array{words:int,paragraph:bool}|WP_Error $choice Validated controls or input error.
	 * @return string|WP_Error
	 */
	private static function apply_action( string $content, string $action, $choice ) {
		if ( 'remove' === $action ) {
			return self::transform( $content, 'remove', 0, false );
		}
		if ( is_wp_error( $choice ) ) {
			return $choice;
		}
		return self::transform( $content, $action, $choice['words'], $choice['paragraph'] );
	}

	/**
	 * Prepares content before native storage, revisions and automatic metadata jobs.
	 *
	 * @param array<string,mixed> $data Slashed native post data.
	 * @param array<string,mixed> $postarr Native post arguments.
	 * @return array<string,mixed>
	 */
	public static function prepare( array $data, array $postarr ): array {
		$id      = Database::integer( $postarr['ID'] ?? 0 );
		$request = Post_Publisher::verified_submission( $id );
		$post    = get_post( $id );
		if ( null === $request || ! $post instanceof WP_Post || ! Post_Publisher::uses_form( $post ) || 'post' !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}
		$choice  = self::submitted_choice( $request );
		$content = wp_unslash( Database::text( $data['post_content'] ?? '' ) );
		$managed = Post_Public_Preview_Content::managed( $content );
		$action  = sanitize_key( wp_unslash( $request['ehrman_preview_action'] ?? '' ) );
		$result  = $content;
		if ( '' !== $action ) {
			// No-JavaScript fallback: only a named action button may change the content.
			$result = self::apply_action( $content, $action, $choice );
		} elseif ( $managed ) {
			$unwrapped = Post_Public_Preview_Content::unwrap( $content );
			$result    = is_wp_error( $unwrapped ) ? $unwrapped : $content;
		}
		$error = '';
		if ( is_wp_error( $result ) ) {
			$error = $result->get_error_message();
			if ( 'publish' === $post->post_status ) {
				wp_die(
					esc_html( $error ),
					esc_html__( 'Public Preview', 'ehrman-blog-discovery' ),
					array(
						'back_link' => true,
						'response'  => 400,
					)
				);
			}
			if ( in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
				$data['post_status'] = 'draft';
			}
		} else {
			$data['post_content'] = wp_slash( $result );
		}
		self::$pending[ $id ] = array(
			'choice' => is_wp_error( $choice ) ? self::choice( $post ) : $choice,
			'error'  => $error,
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
