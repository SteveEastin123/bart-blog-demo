<?php
/**
 * WordPress post-editor assets for search metadata ingestion.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Adds the protected Post Metadata panel to the post editor. */
final class Post_Ingestion_Editor {
	/** Registers publisher editor assets. */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_assets' ) );
	}

	/** Enqueues the Gutenberg document panel for publishers editing posts. */
	public static function enqueue_assets(): void {
		$screen = get_current_screen();
		if ( null === $screen || 'post' !== $screen->post_type || ! Post_Ingestion_Access::can_manage( (int) get_the_ID() ) ) {
			return;
		}
		self::enqueue_metadata();
	}

	/**
	 * Loads the same metadata workflow for block and native form editors.
	 *
	 * @param array<string,mixed> $form Optional native form identity.
	 */
	public static function enqueue_metadata( array $form = array() ): void {
		$script_path = EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/js/post-ingestion-editor.js';
		$style_path  = EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/css/post-ingestion-editor.css';
		self::enqueue_term_picker();
		wp_enqueue_script(
			'ehrman-post-ingestion-editor',
			EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/js/post-ingestion-editor.js',
			array_merge( array( 'wp-api-fetch', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n', 'wp-dom-ready', 'ehrman-metadata-term-picker' ), empty( $form ) ? array( 'wp-editor', 'wp-plugins' ) : array( 'ehrman-post-publisher' ) ),
			is_file( $script_path ) ? (string) filemtime( $script_path ) : EHRMAN_DISCOVERY_VERSION,
			true
		);
		wp_enqueue_style(
			'ehrman-post-ingestion-editor',
			EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/css/post-ingestion-editor.css',
			array( 'wp-components' ),
			is_file( $style_path ) ? (string) filemtime( $style_path ) : EHRMAN_DISCOVERY_VERSION
		);
		self::enqueue_selection_styles();
		wp_localize_script(
			'ehrman-post-ingestion-editor',
			'EhrmanPostIngestion',
			array(
				'restBase'    => '/ehrman-discovery/v1/ingestion/post/',
				'modeMeta'    => Post_Ingestion_Publishing_Settings::META,
				'defaultMode' => Post_Ingestion_Publishing_Settings::default_mode(),
				'form'        => $form,
			)
		);
	}

	/** Loads the shared picker and current labels only on authorized review screens. */
	public static function enqueue_term_picker(): void {
		$path       = EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/js/post-ingestion-term-picker.js';
		$vocabulary = ( new Post_Ingestion_Vocabulary_Reader() )->vocabulary();
		wp_enqueue_script( 'ehrman-metadata-term-picker', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/js/post-ingestion-term-picker.js', array( 'wp-i18n' ), is_file( $path ) ? (string) filemtime( $path ) : EHRMAN_DISCOVERY_VERSION, true );
		wp_localize_script(
			'ehrman-metadata-term-picker',
			'EhrmanMetadataVocabulary',
			array(
				'topic'   => array_map(
					static fn( array $topic ): array => array(
						'label'   => $topic['name'],
						'aliases' => $topic['aliases'],
					),
					$vocabulary['topics']
				),
				'keyword' => array_map(
					static fn( array $keyword ): array => array(
						'label'   => $keyword['label'],
						'aliases' => array(),
					),
					$vocabulary['keywords']
				),
			)
		);
	}

	/** Shares selection styling between the editor panel and metadata review page. */
	public static function enqueue_selection_styles(): void {
		$path = EHRMAN_DISCOVERY_PLUGIN_DIR . 'assets/css/post-ingestion-selections.css';
		wp_enqueue_style( 'ehrman-post-ingestion-selections', EHRMAN_DISCOVERY_PLUGIN_URL . 'assets/css/post-ingestion-selections.css', array( 'dashicons' ), is_file( $path ) ? (string) filemtime( $path ) : EHRMAN_DISCOVERY_VERSION );
	}
}
