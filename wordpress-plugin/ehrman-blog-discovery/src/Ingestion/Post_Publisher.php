<?php
/**
 * Form-style publishing on the native WordPress Add Post screen.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps native post saving, previews, scheduling, media and revisions intact. */
final class Post_Publisher {
	public const FORM_META = '_ehrman_form_editor';

	/** Registers the form and saves its preference before first-publication automation. */
	public static function register(): void {
		Post_Video::register();
		Post_Metadata_Text::register();
		Post_Publisher_Panel_Settings::register();
		Post_Public_Preview::register();
		Post_Proofreading_Status::register();
		add_filter( 'use_block_editor_for_post', array( self::class, 'block_editor' ), 20, 2 );
		add_filter( 'enter_title_here', array( self::class, 'title_label' ), 10, 2 );
		add_filter( 'mce_css', array( self::class, 'editor_styles' ) );
		add_filter( 'wp_editor_settings', array( self::class, 'editor_settings' ), 10, 2 );
		add_filter( 'screen_layout_columns', array( self::class, 'layout_columns' ) );
		add_filter( 'get_user_option_screen_layout_post', array( self::class, 'layout_preference' ) );
		add_filter( 'get_user_option_meta-box-order_post', array( self::class, 'box_order' ) );
		add_filter( 'get_user_option_closedpostboxes_post', array( self::class, 'open_image' ) );
		add_action( 'add_meta_boxes_post', array( self::class, 'boxes' ) );
		add_filter( 'hidden_meta_boxes', array( self::class, 'visible_boxes' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
		add_action( 'edit_form_after_title', array( self::class, 'author_field' ), 5 );
		add_action( 'edit_form_after_title', array( self::class, 'content_heading' ) );
		// Yoast renders both analysis rows at the default priority (10).
		add_action( 'post_submitbox_misc_actions', array( Post_Publisher_Audience::class, 'field' ), 15 );
		add_action( 'post_submitbox_misc_actions', array( self::class, 'proofreading_control' ), 20 );
		add_action( 'post_submitbox_misc_actions', array( self::class, 'mode_controls' ), 30 );
		add_action( 'wp_after_insert_post', array( self::class, 'save_preferences' ), 5, 4 );
		Post_Publication_Confirmation::register();
	}

	/**
	 * Checks publisher access independently of whether the form has been saved yet.
	 *
	 * @param WP_Post $post Native post.
	 */
	private static function can_edit( WP_Post $post ): bool {
		return 'post' === $post->post_type && Post_Ingestion_Access::can_manage( $post->ID );
	}

	/**
	 * Uses the form for new posts and posts saved through it, never converting block content.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function uses_form( WP_Post $post ): bool {
		return self::can_edit( $post ) && ! has_blocks( $post->post_content )
			&& ( 'auto-draft' === $post->post_status || '1' === get_post_meta( $post->ID, self::FORM_META, true ) );
	}

	/**
	 * Selects WordPress's built-in form editor only within the publisher's scope.
	 *
	 * @param bool    $enabled Existing editor preference.
	 * @param WP_Post $post Native post.
	 */
	public static function block_editor( bool $enabled, WP_Post $post ): bool {
		return self::uses_form( $post ) ? false : $enabled;
	}

	/**
	 * Labels the native title field without changing other post editors.
	 *
	 * @param string  $label Existing title placeholder.
	 * @param WP_Post $post Native post.
	 */
	public static function title_label( string $label, WP_Post $post ): string {
		return self::uses_form( $post ) ? __( 'Title', 'ehrman-blog-discovery' ) : $label;
	}

	/**
	 * Matches the writing area's typography to the publisher, preserving other editor styles.
	 *
	 * @param string $styles Existing comma-delimited TinyMCE stylesheets.
	 */
	public static function editor_styles( string $styles ): string {
		if ( null === self::screen_post() ) {
			return $styles;
		}
		$url = add_query_arg( 'ver', (string) filemtime( EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/css/post-publisher-editor.css' ), EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/css/post-publisher-editor.css' );
		return ( '' === $styles ? '' : $styles . ',' ) . $url;
	}

	/**
	 * Opens this form's main editor in Visual mode with native media insertion.
	 *
	 * @param array<string,mixed> $settings Native editor settings.
	 * @param string              $editor_id Editor identifier.
	 * @return array<string,mixed>
	 */
	public static function editor_settings( array $settings, string $editor_id ): array {
		if ( 'content' === $editor_id && null !== self::screen_post() ) {
			$settings['media_buttons']  = true;
			$settings['default_editor'] = 'tinymce';
		}
		return $settings;
	}

	/**
	 * Uses WordPress's native publishing sidebar, stacked by CSS on smaller screens.
	 *
	 * @param array<string,int> $columns Existing screen layouts.
	 * @return array<string,int>
	 */
	public static function layout_columns( array $columns ): array {
		if ( null !== self::screen_post() ) {
			$columns['post'] = 2;
		}
		return $columns;
	}

	/**
	 * Selects the sidebar only for this form, without changing saved user settings.
	 *
	 * @param mixed $columns Existing user preference.
	 * @return mixed
	 */
	public static function layout_preference( $columns ) {
		return null !== self::screen_post() ? 2 : $columns;
	}

	/**
	 * Keeps Publish, supported post formats, and Featured Image in sidebar order.
	 *
	 * @param mixed $order Saved native box order.
	 * @return mixed
	 */
	public static function box_order( $order ) {
		if ( null === self::screen_post() ) {
			return $order;
		}
		$groups = is_array( $order ) ? $order : array();
		$side   = array( 'submitdiv' );
		if ( current_theme_supports( 'post-formats' ) && post_type_supports( 'post', 'post-formats' ) ) {
			$side[] = 'formatdiv';
		}
		$side[] = 'postimagediv';
		foreach ( $groups as $context => $ids ) {
			$groups[ $context ] = is_string( $ids ) ? implode( ',', array_diff( explode( ',', $ids ), array( 'submitdiv', 'formatdiv', 'postimagediv', 'ehrman-post-metadata' ) ) ) : '';
		}
		$groups['side']   = implode( ',', $side ) . ( empty( $groups['side'] ) ? '' : ',' . $groups['side'] );
		$groups['normal'] = 'ehrman-post-metadata' . ( empty( $groups['normal'] ) ? '' : ',' . $groups['normal'] );
		return $groups;
	}

	/**
	 * Opens the frequently used image panel without changing other saved collapse choices.
	 *
	 * @param mixed $closed Saved closed-panel IDs.
	 * @return mixed
	 */
	public static function open_image( $closed ) {
		return null !== self::screen_post() && is_array( $closed ) ? array_values( array_filter( $closed, static fn( $id ): bool => 'postimagediv' !== $id ) ) : $closed;
	}

	/**
	 * Locks the saved choice after first publication, including later drafts or restores.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function mode_locked( WP_Post $post ): bool {
		return in_array( $post->post_status, array( 'publish', 'private', 'trash' ), true )
			|| (bool) get_post_meta( $post->ID, Post_Ingestion_Automation::PUBLISHED_META, true );
	}

	/**
	 * Simplifies native boxes without deleting their values or third-party integrations.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function boxes( WP_Post $post ): void {
		if ( ! self::uses_form( $post ) ) {
			return;
		}
		foreach ( array( 'categorydiv', 'tagsdiv-post_tag', 'authordiv' ) as $id ) {
			foreach ( array( 'normal', 'side', 'advanced' ) as $context ) {
				remove_meta_box( $id, 'post', $context );
			}
		}
		add_meta_box( 'ehrman-post-metadata', __( 'Post Metadata', 'ehrman-blog-discovery' ), array( self::class, 'metadata_box' ), 'post', 'normal', 'high' );
	}

	/**
	 * Keeps format, featured-image and comment controls available inside the scoped form.
	 *
	 * @param string[]   $hidden Hidden native panels.
	 * @param \WP_Screen $screen Current editor screen.
	 * @return string[]
	 */
	public static function visible_boxes( array $hidden, \WP_Screen $screen ): array {
		if ( 'post' !== $screen->id || null === self::screen_post() ) {
			return $hidden;
		}
		return array_values( array_diff( $hidden, array( 'formatdiv', 'postimagediv', 'commentstatusdiv', 'commentsdiv' ) ) );
	}

	/**
	 * Places WordPress's author selector below Title, retaining its native save handling.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function author_field( WP_Post $post ): void {
		if ( ! self::uses_form( $post ) || ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		echo '<div id="ehrman-post-author">';
		post_author_meta_box( $post );
		echo '</div>';
	}

	/**
	 * Places the staff status in the Publish pane only on this form.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function proofreading_control( WP_Post $post ): void {
		if ( self::uses_form( $post ) ) {
			Post_Proofreading_Status::field( $post );
		}
	}

	/**
	 * Renders the per-post metadata preference inside Publish.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function mode_controls( WP_Post $post ): void {
		if ( ! self::uses_form( $post ) ) {
			return;
		}
		$html = Template::render(
			'admin/post-publisher-mode.php',
			array(
				'post_id' => $post->ID,
				'default' => Post_Ingestion_Publishing_Settings::default_mode(),
				'mode'    => Post_Ingestion_Publishing_Settings::mode( $post->ID ),
				'locked'  => self::mode_locked( $post ),
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted template escapes labels and values.
		echo $html;
	}

	/** Renders the shared metadata component below the editor. */
	public static function metadata_box(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Trusted template escapes labels and values.
		echo Template::render( 'admin/post-publisher.php' );
	}

	/**
	 * Gives the article editor its own visible label.
	 *
	 * @param WP_Post $post Native post.
	 */
	public static function content_heading( WP_Post $post ): void {
		if ( self::uses_form( $post ) ) {
			echo '<h2 class="ehrman-post-heading">' . esc_html__( 'Post', 'ehrman-blog-discovery' ) . '</h2>';
		}
	}

	/**
	 * Adds a narrowly scoped styling hook.
	 *
	 * @param string $classes Existing body classes.
	 */
	public static function body_class( string $classes ): string {
		if ( null === self::screen_post() ) {
			return $classes;
		}
		$classes .= ' ehrman-post-publisher';
		return Post_Publisher_Panel_Settings::expanded( Post_Publisher_Panel_Settings::ADDITIONAL ) ? $classes . ' ehrman-additional-expanded' : $classes;
	}

	/** Enqueues the native-form adapter and the existing metadata controls. */
	public static function assets(): void {
		$post = self::screen_post();
		if ( null === $post ) {
			return;
		}
		// Remember the selected editor before native autosave promotes this auto-draft.
		Post_Public_Preview::initialize( $post );
		if ( 'auto-draft' === $post->post_status && '1' !== get_post_meta( $post->ID, self::FORM_META, true ) ) {
			update_post_meta( $post->ID, self::FORM_META, '1' );
		}
		wp_enqueue_script( 'ehrman-post-publisher', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/js/post-publisher.js', array( 'jquery', 'post', 'shortcode', 'wp-i18n' ), (string) filemtime( EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/js/post-publisher.js' ), true );
		wp_enqueue_script( 'ehrman-public-preview-editor', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/js/post-public-preview-editor.js', array( 'ehrman-post-publisher' ), (string) filemtime( EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/js/post-public-preview-editor.js' ), true );
		wp_enqueue_script( 'ehrman-public-preview-actions', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/js/post-public-preview-actions.js', array( 'ehrman-post-publisher', 'wp-util' ), (string) filemtime( EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/js/post-public-preview-actions.js' ), true );
		wp_enqueue_style( 'ehrman-post-publisher', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/css/post-publisher.css', array(), (string) filemtime( EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/css/post-publisher.css' ) );
		Post_Ingestion_Editor::enqueue_metadata(
			array(
				'postId'     => $post->ID,
				'postStatus' => $post->post_status,
			)
		);
		wp_enqueue_media( array( 'post' => $post->ID ) );
		wp_enqueue_script( 'ehrman-post-video', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/js/post-video.js', array( 'mce-view', 'wp-util', 'wp-i18n', 'ehrman-post-publisher' ), (string) filemtime( EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/js/post-video.js' ), true );
		wp_localize_script(
			'ehrman-post-video',
			'EhrmanPostVideo',
			array(
				'postId' => $post->ID,
				'nonce'  => wp_create_nonce( 'ehrman-post-video' ),
			)
		);
	}

	/** Returns a form post only on native post editing screens. */
	private static function screen_post(): ?WP_Post {
		global $post;
		$screen = get_current_screen();
		return null !== $screen && 'post' === $screen->base && $post instanceof WP_Post && self::uses_form( $post ) ? $post : null;
	}

	/**
	 * Stores the submitted choice before automatic metadata sees the newly published post.
	 *
	 * @param int          $post_id Native post ID.
	 * @param WP_Post      $post Saved post.
	 * @param bool         $update Whether this was an update.
	 * @param WP_Post|null $before Previously saved post.
	 */
	public static function save_preferences( int $post_id, WP_Post $post, bool $update, ?WP_Post $before ): void {
		$request = self::verified_submission( $post_id );
		if ( null === $request || ! self::can_edit( $post ) ) {
			return;
		}
		Post_Metadata_Text::save( $post_id, $request );
		if ( ! has_blocks( $post->post_content ) ) {
			update_post_meta( $post_id, self::FORM_META, '1' );
		}
		Post_Publisher_Audience::save( $post, $request );
		if ( ( null !== $before && self::mode_locked( $before ) ) || get_post_meta( $post_id, Post_Ingestion_Automation::PUBLISHED_META, true ) ) {
			return;
		}
		$mode = self::submitted_mode( $request );
		if ( null !== $mode ) {
			update_post_meta( $post_id, Post_Ingestion_Publishing_Settings::META, $mode );
		}
		if ( 'publish' === $post->post_status && self::uses_form( $post ) && 'automatic' === Post_Ingestion_Publishing_Settings::mode( $post_id ) ) {
			Post_Publication_Confirmation::remember_publication( $post_id );
		}
	}

	/**
	 * Rejects autosaves and requests not submitted from this post's publisher form.
	 * Callers check editing permissions and sanitize the fields they consume.
	 *
	 * @param int $post_id Native post ID.
	 * @return array<string,string>|null Slashed publisher fields, or null for unrelated saves.
	 */
	public static function verified_submission( int $post_id ): ?array {
		$nonce = isset( $_POST['ehrman_publisher_nonce'] ) && is_string( $_POST['ehrman_publisher_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ehrman_publisher_nonce'] ) ) : '';
		if ( $post_id < 1 || '' === $nonce || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! wp_verify_nonce( $nonce, 'ehrman-publisher-' . $post_id ) ) {
			return null;
		}
		$fields = array();
		foreach ( $_POST as $name => $value ) {
			if ( is_string( $name ) && str_starts_with( $name, 'ehrman_' ) && is_string( $value ) ) {
				$fields[ $name ] = $value;
			}
		}
		return $fields;
	}

	/**
	 * Invalid or missing choices leave the existing preference in effect.
	 *
	 * @param array<string,string> $request Verified form fields.
	 */
	public static function submitted_mode( array $request ): ?string {
		$mode = sanitize_key( wp_unslash( $request['ehrman_metadata_mode'] ?? '' ) );
		return in_array( $mode, array( 'manual', 'automatic' ), true ) ? $mode : null;
	}
}
