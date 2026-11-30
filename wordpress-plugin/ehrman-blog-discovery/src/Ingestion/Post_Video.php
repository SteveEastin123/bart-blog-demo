<?php
/**
 * Validated hosted-video embeds for the native publisher.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

/** Stores a shortcode in post content; never downloads media or transcripts. */
final class Post_Video {

	/** Registers rendering and authenticated, local-only preview validation. */
	public static function register(): void {
		add_shortcode( 'ehrman_video', array( self::class, 'render' ) );
		add_action( 'wp_ajax_ehrman_post_video', array( self::class, 'preview' ) );
	}

	/**
	 * Normalizes a supported URL or the src of one pasted iframe.
	 *
	 * @param string $input Publisher input.
	 * @return string|\WP_Error
	 */
	public static function source( string $input ) {
		$invalid = new \WP_Error( 'ehrman_video_invalid', __( 'Enter a supported YouTube, Vimeo, or Cloudflare Stream video link or embed code.', 'ehrman-blog-discovery' ) );
		if ( strlen( $input ) > 8192 ) {
			return $invalid;
		}
		$input = trim( $input );
		if ( str_contains( $input, '<' ) ) {
			$tags = new \WP_HTML_Tag_Processor( $input );
			if ( ! $tags->next_tag( array( 'tag_name' => 'IFRAME' ) ) ) {
				return $invalid;
			}
			$src = $tags->get_attribute( 'src' );
			if ( ! is_string( $src ) ) {
				return $invalid;
			}
			while ( $tags->next_tag() ) {
				if ( 'IFRAME' === $tags->get_tag() ) {
					return $invalid;
				}
			}
			$input = $src;
		}
		$url = wp_parse_url( html_entity_decode( $input, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( ! is_array( $url ) || 'https' !== ( $url['scheme'] ?? '' ) || isset( $url['user'] ) || isset( $url['pass'] ) || isset( $url['port'] ) ) {
			return $invalid;
		}
		$host  = strtolower( $url['host'] ?? '' );
		$path  = $url['path'] ?? '';
		$query = array();
		parse_str( $url['query'] ?? '', $query );
		$base    = '';
		$allowed = array();
		if ( in_array( $host, array( 'youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com' ), true ) ) {
			$id = '';
			if ( 'youtu.be' === $host ) {
				$id = ltrim( $path, '/' );
			} elseif ( '/watch' === $path && is_string( $query['v'] ?? null ) ) {
				$id = $query['v'];
			} elseif ( preg_match( '~^/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})/?$~', $path, $match ) ) {
				$id = $match[1];
			}
			if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
				$base = 'https://www.youtube-nocookie.com/embed/' . $id;
				if ( ! isset( $query['start'] ) && is_string( $query['t'] ?? null ) && preg_match( '/^(?:(\d+)h)?(?:(\d+)m)?(\d+)s?$/', $query['t'], $time ) ) {
					$query['start'] = (string) ( (int) $time[1] * 3600 + (int) $time[2] * 60 + (int) $time[3] );
				}
				$allowed = array( 'start', 'end', 'rel', 'controls', 'loop', 'mute', 'cc_load_policy', 'cc_lang_pref', 'hl', 'playsinline' );
			}
		} elseif ( in_array( $host, array( 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com' ), true ) && preg_match( '~^/(?:video/)?([0-9]+)(?:/([a-fA-F0-9]+))?/?$~', $path, $match ) ) {
			$base = 'https://player.vimeo.com/video/' . $match[1];
			if ( isset( $match[2] ) ) {
				$query['h'] = $match[2];
			}
			$allowed = array( 'h', 'start', 'loop', 'muted', 'title', 'byline', 'portrait', 'color', 'dnt', 'badge', 'autopause', 'player_id', 'app_id', 'quality', 'texttrack', 'controls', 'playsinline' );
		} elseif ( in_array( $host, array( 'videodelivery.net', 'iframe.videodelivery.net' ), true ) || preg_match( '/^customer-[a-z0-9-]+\.cloudflarestream\.com$/', $host ) ) {
			if ( preg_match( '~^/([a-f0-9]{32}|[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)(?:/iframe)?/?$~', $path, $match ) ) {
				$base = 'https://' . ( 'videodelivery.net' === $host ? 'iframe.videodelivery.net' : $host ) . '/' . $match[1];
				if ( str_ends_with( $host, '.cloudflarestream.com' ) ) {
					$base .= '/iframe';
				}
				$allowed = array( 'startTime', 'loop', 'muted', 'controls', 'preload', 'primaryColor', 'letterboxColor', 'defaultTextTrack' );
			}
		}
		if ( '' === $base ) {
			return $invalid;
		}
		$params = array();
		foreach ( $allowed as $name ) {
			if ( isset( $query[ $name ] ) && is_string( $query[ $name ] ) && preg_match( '/^[A-Za-z0-9_.:#-]{1,128}$/', $query[ $name ] ) ) {
				$params[ $name ] = $query[ $name ];
			}
		}
		// Never start playback merely by opening an editor or article.
		$params['autoplay'] = str_contains( $base, 'videodelivery.net/' ) || str_contains( $base, '.cloudflarestream.com/' ) ? 'false' : '0';
		$result             = $base . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		if ( isset( $url['fragment'] ) && preg_match( '/^t=[0-9hms.]+$/', $url['fragment'] ) ) {
			$result .= '#' . $url['fragment'];
		}
		return $result;
	}

	/**
	 * Renders only the validated player inside the normal post-content pipeline.
	 *
	 * @param array<int|string,mixed>|string $attributes Shortcode attributes.
	 */
	public static function render( $attributes ): string {
		$src = is_array( $attributes ) && is_string( $attributes['src'] ?? null ) ? self::source( $attributes['src'] ) : '';
		if ( is_wp_error( $src ) || '' === $src ) {
			return '';
		}
		return '<div class="ehrman-post-video" style="width:100%;aspect-ratio:16/9;margin:1em 0;">'
			. '<iframe src="' . esc_url( $src ) . '" title="' . esc_attr__( 'Video player', 'ehrman-blog-discovery' ) . '" loading="lazy" style="display:block;width:100%;height:100%;border:0;" allow="fullscreen; picture-in-picture; encrypted-media" allowfullscreen></iframe></div>';
	}

	/** Validates an editor preview without making outbound requests. */
	public static function preview(): void {
		check_ajax_referer( 'ehrman-post-video' );
		$id   = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$post = get_post( $id );
		// Autosave can turn a new auto-draft into a draft before its first explicit save.
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || has_blocks( $post->post_content )
			|| ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot add a video to this post.', 'ehrman-blog-discovery' ) ), 403 );
		}
		// Preserve input until the structured parser extracts and validates the URL.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed against an explicit provider/URL allowlist below; never output directly.
		$input = isset( $_POST['video'] ) && is_string( $_POST['video'] ) ? wp_unslash( $_POST['video'] ) : '';
		$src   = self::source( $input );
		if ( is_wp_error( $src ) ) {
			wp_send_json_error( array( 'message' => $src->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'src'  => $src,
				'html' => self::render( array( 'src' => $src ) ),
			)
		);
	}
}
