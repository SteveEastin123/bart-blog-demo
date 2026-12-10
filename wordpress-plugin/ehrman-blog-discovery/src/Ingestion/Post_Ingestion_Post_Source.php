<?php
/**
 * Saved WordPress post input and ingestion-source comparison.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shares trusted post input and change detection across ingestion interfaces. */
final class Post_Ingestion_Post_Source {
	/**
	 * Resolves a linked published post without treating imported source IDs as local IDs.
	 *
	 * @param array<string,mixed> $draft Stored ingestion record.
	 * @return WP_Post|\WP_Error|null Published post, error, or null for an external record.
	 */
	public static function published_post( array $draft ) {
		$id = Database::integer( $draft['wordpress_post_id'] ?? null );
		if ( $id < 1 ) {
			return null;
		}
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'ehrman_ingestion_unpublished', __( 'Publish the post before creating or approving search metadata.', 'ehrman-blog-discovery' ) );
		}
		return $post;
	}

	/**
	 * Builds trusted ingestion input from the saved WordPress post.
	 *
	 * @param WP_Post $post Published post.
	 * @return array<string,mixed> Ingestion input.
	 */
	public static function input( WP_Post $post ): array {
		$text       = self::article_text( $post->post_content );
		$transcript = Post_Metadata_Text::transcript( $post->ID );
		if ( Post_Metadata_Text::has_text( $transcript ) ) {
			$text = Post_Metadata_Text::has_text( $text ) ? $text . "\n\nTranscript:\n" . $transcript : $transcript;
		}
		$author = get_the_author_meta( 'display_name', (int) $post->post_author );
		$date   = get_post_time( 'Y-m-d', false, $post, false );
		return array(
			'source_wp_id' => $post->ID,
			'title'        => get_the_title( $post ),
			'url'          => get_permalink( $post ),
			'author'       => $author,
			'date'         => $date,
			'post_text'    => $text,
		);
	}

	/**
	 * Extracts only written article text, excluding players, scripts and shortcodes.
	 *
	 * @param string $content Saved or submitted article markup.
	 */
	public static function article_text( string $content ): string {
		$rendered = do_blocks( $content );
		// Access wrappers must not discard the protected article during administrator analysis.
		$access_tags = array( 'mepr-show', 'mepr_show', 'mepr-hide', 'mepr_hide', 'mepr-active', 'mepr_active', 'standardcta' );
		for ( $depth = 0; $depth < 10; ++$depth ) {
			$unwrapped = preg_replace_callback( '/' . get_shortcode_regex( $access_tags ) . '/s', static fn( array $expression ): string => 'standardcta' === $expression[2] ? '' : $expression[5], $rendered );
			if ( ! is_string( $unwrapped ) || $unwrapped === $rendered ) {
				break;
			}
			$rendered = $unwrapped;
		}
		$rendered = strip_shortcodes( $rendered );
		$rendered = preg_replace( '/<(?:br\s*\/?|\/(?:p|div|li|h[1-6]|blockquote))>/i', "\n", $rendered );
		$text     = wp_strip_all_tags( is_string( $rendered ) ? $rendered : $content );
		$charset  = get_bloginfo( 'charset' );
		$charset  = '' !== $charset ? $charset : 'UTF-8';
		$text     = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, $charset );
		$text     = preg_replace( "/[ \t]+\n|\n[ \t]+/", "\n", $text );
		$text     = preg_replace( "/\n{3,}/", "\n\n", is_string( $text ) ? $text : '' );
		return trim( is_string( $text ) ? $text : '' );
	}

	/**
	 * Returns whether the current saved post matches the draft's analyzed source.
	 *
	 * @param WP_Post             $post  Current WordPress post.
	 * @param array<string,mixed> $draft Ingestion draft.
	 */
	private static function source_matches_draft( WP_Post $post, array $draft ): bool {
		// Compare the same canonical input that was persisted when analysis was queued.
		$current = ( new Post_Ingestion_Validator() )->validate_submission( self::input( $post ) );
		if ( is_wp_error( $current ) ) {
			return false;
		}
		return Database::integer( $draft['source_wp_id'] ?? null ) === $post->ID
			&& hash_equals( Database::text( $draft['title'] ?? null ), $current['title'] )
			&& hash_equals( Database::text( $draft['url'] ?? null ), $current['url'] )
			&& hash_equals( Database::text( $draft['author'] ?? null ), $current['author'] )
			&& substr( Database::text( $draft['published_at'] ?? null ), 0, 10 ) === substr( $current['published_at'], 0, 10 )
			&& hash_equals( Database::text( $draft['post_text'] ?? null ), $current['post_text'] );
	}

	/**
	 * Returns whether a saved WordPress post differs from its pending analysis source.
	 *
	 * @param WP_Post             $post  Current WordPress post.
	 * @param array<string,mixed> $draft Ingestion draft.
	 */
	public static function source_changed( WP_Post $post, array $draft ): bool {
		return ! self::source_matches_draft( $post, $draft );
	}
}
