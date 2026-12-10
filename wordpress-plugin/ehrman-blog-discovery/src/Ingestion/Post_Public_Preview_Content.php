<?php
/**
 * Formatting-aware public-preview boundaries and owned shortcode wrappers.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOM API property names.

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use WP_Error;

/** Uses the DOM to split text without cutting HTML tags or shortcode attributes. */
final class Post_Public_Preview_Content {

	public const START = '<!-- ehrman-public-preview -->';
	public const END   = '<!-- /ehrman-public-preview -->';

	/**
	 * Identifies existing access markup even when MemberPress is not installed.
	 *
	 * @param string $content Article markup.
	 */
	public static function has_access( string $content ): bool {
		return 1 === preg_match( '/\[\/?(?:mepr[-_](?:show|hide|active)|standardcta)\b/i', $content );
	}

	/**
	 * Detects a preview created by this feature, not manually supplied protection.
	 *
	 * @param string $content Article markup.
	 */
	public static function managed( string $content ): bool {
		return str_contains( $content, self::START ) || str_contains( $content, self::END );
	}

	/**
	 * Reads the rule from an owned wrapper, preserving it across default-rule changes.
	 *
	 * @param string $content Article markup.
	 */
	public static function rule_id( string $content ): ?int {
		return self::managed( $content ) && 1 === preg_match( '/\[mepr-show rules="(\d+)"\]/', $content, $matches ) ? (int) $matches[1] : null;
	}

	/**
	 * Removes only an intact wrapper owned by this feature; ambiguous markup is untouched.
	 *
	 * @param string $content Article markup.
	 * @return string|WP_Error
	 */
	public static function unwrap( string $content ) {
		$pattern = '~' . preg_quote( self::START, '~' ) . '\s*(?:<p>\s*)?\[standardcta\](?:\s|</?p>)*\[mepr-show rules="\d+"\](.*?)\[/mepr-show\](?:\s|</?p>)*' . preg_quote( self::END, '~' ) . '~s';
		if ( 1 !== substr_count( $content, self::START ) || 1 !== substr_count( $content, self::END ) || 1 !== preg_match( $pattern, $content, $matches ) ) {
			return new WP_Error( 'preview_wrapper', __( 'The existing preview codes have changed. Review them before changing the cutoff.', 'ehrman-blog-discovery' ) );
		}
		$plain = str_replace( $matches[0], $matches[1], $content );
		if ( self::has_access( $plain ) ) {
			return new WP_Error( 'preview_nested', __( 'Additional access codes were found. They must be reviewed manually.', 'ehrman-blog-discovery' ) );
		}
		return $plain;
	}

	/**
	 * Builds an approximate paragraph preview or an exact word-count preview.
	 *
	 * @param string $content Article markup.
	 * @param int    $words Target visible words.
	 * @param bool   $paragraph Finish the containing paragraph.
	 * @param int    $rule MemberPress partial rule ID.
	 * @return string|WP_Error
	 */
	public static function apply( string $content, int $words, bool $paragraph, int $rule ) {
		if ( self::managed( $content ) ) {
			$content = self::unwrap( $content );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
		}
		if ( self::has_access( $content ) || has_blocks( $content ) || $words < 1 || $words > 5000 || $rule < 1 ) {
			return new WP_Error( 'preview_existing', __( 'Existing access codes or block content must be reviewed manually before applying a preview.', 'ehrman-blog-discovery' ) );
		}
		if ( ! class_exists( DOMDocument::class ) ) {
			return new WP_Error( 'preview_dom', __( 'Public previews require the PHP DOM extension.', 'ehrman-blog-discovery' ) );
		}
		// Mask complete shortcode expressions before HTML parsing; never execute them.
		preg_match_all( '/\[([a-zA-Z][a-zA-Z0-9_-]*)\b/', $content, $names );
		$shortcodes = array();
		if ( $names[1] ) {
			$content = preg_replace_callback(
				'/' . get_shortcode_regex( array_unique( $names[1] ) ) . '/s',
				static function ( array $expression ) use ( &$shortcodes ): string {
					$key                = '<!-- ehrman-preview-token-' . count( $shortcodes ) . ' -->';
					$shortcodes[ $key ] = $expression[0];
					return $key;
				},
				$content
			);
		}
		$doc      = new DOMDocument( '1.0', 'UTF-8' );
		$previous = libxml_use_internal_errors( true );
		try {
			$loaded       = $doc->loadHTML( '<?xml encoding="UTF-8"><html><body><div id="ehrman-preview-root">' . wpautop( (string) $content ) . '</div></body></html>', LIBXML_NONET );
			$parse_errors = array_filter( libxml_get_errors(), static fn( \LibXMLError $error ): bool => $error->level >= LIBXML_ERR_ERROR && 801 !== $error->code );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
		$root = $doc->getElementById( 'ehrman-preview-root' );
		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $loaded || ! $root instanceof DOMElement || ! $body || 1 !== $body->childNodes->length || $parse_errors ) {
			return new WP_Error( 'preview_html', __( 'The article formatting could not be read safely.', 'ehrman-blog-discovery' ) );
		}
		$text  = '';
		$spans = array();
		self::collect( $root, $text, $spans );
		preg_match_all( "/[\p{L}\p{N}]+(?:['\x{2019}\-][\p{L}\p{N}]+)*/u", $text, $matches, PREG_OFFSET_CAPTURE );
		if ( count( $matches[0] ) < $words ) {
			return new WP_Error( 'preview_short', __( 'There is not enough article text for this preview. Choose a smaller word count, move media after the introduction, or select Full article public.', 'ehrman-blog-discovery' ) );
		}
		$word   = $matches[0][ $words - 1 ];
		$end    = $word[1] + strlen( $word[0] );
		$target = null;
		$offset = 0;
		foreach ( $spans as $span ) {
			if ( $span[1] < $end && $span[1] + strlen( $span[0]->data ) >= $end ) {
				$target = $span[0];
				$offset = $end - $span[1];
				break;
			}
		}
		if ( ! $target instanceof DOMText ) {
			return new WP_Error( 'preview_boundary', __( 'A safe preview boundary could not be found.', 'ehrman-blog-discovery' ) );
		}
		if ( $paragraph ) {
			$parent = $target->parentNode;
			while ( $parent && $parent !== $root ) {
				if ( in_array( strtolower( $parent->nodeName ), array( 'p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
					$target = $parent;
					break;
				}
				$parent = $parent->parentNode;
			}
		}
		$passed = false;
		try {
			$parts = self::split( $doc, $root, $target, $offset, $passed );
		} catch ( \RuntimeException $error ) {
			return new WP_Error( 'preview_clone', __( 'The article formatting could not be split safely.', 'ehrman-blog-discovery' ) );
		}
		$left  = self::inner_html( $doc, $parts[0] );
		$right = self::inner_html( $doc, $parts[1] );
		if ( '' === trim( wp_strip_all_tags( $right ) ) && ! str_contains( $right, 'ehrman-preview-token-' ) && ! preg_match( '/<(?:img|iframe|video|audio)\b/i', $right ) ) {
			return new WP_Error( 'preview_empty', __( 'Finishing this paragraph would reveal the entire article. Reduce the word count or turn off Finish the paragraph.', 'ehrman-blog-discovery' ) );
		}
		if ( self::contains_media( $parts[0] ) ) {
			return new WP_Error( 'preview_media', __( 'Media or a shortcode appears before the requested cutoff. Move it after the preview or choose a smaller word count.', 'ehrman-blog-discovery' ) );
		}
		return strtr( $left . "\n\n" . self::START . "\n[standardcta]\n[mepr-show rules=\"" . $rule . "\"]\n" . $right . "\n[/mepr-show]\n" . self::END, $shortcodes );
	}

	/**
	 * Joins inline text without inventing word breaks at bold/link boundaries.
	 *
	 * @param DOMNode                   $node Current node.
	 * @param string                    $text Accumulated text.
	 * @param array<array{DOMText,int}> $spans Original text locations.
	 */
	private static function collect( DOMNode $node, string &$text, array &$spans ): void {
		if ( $node instanceof DOMText ) {
			$spans[] = array( $node, strlen( $text ) );
			$text   .= $node->data;
			return;
		}
		if ( in_array( strtolower( $node->nodeName ), array( 'iframe', 'video', 'audio', 'script', 'style', 'object', 'embed', 'table' ), true ) ) {
			return;
		}
		$block = in_array( strtolower( $node->nodeName ), array( 'p', 'div', 'br', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote' ), true );
		if ( $block ) {
			$text .= "\n";
		}
		foreach ( $node->childNodes as $child ) {
			self::collect( $child, $text, $spans );
		}
		if ( $block ) {
			$text .= "\n";
		}
	}

	/**
	 * Detects atomic content that must not be split or accidentally exposed.
	 *
	 * @param DOMNode|null $node Parsed fragment node.
	 */
	private static function contains_media( ?DOMNode $node ): bool {
		if ( null === $node ) {
			return false;
		}
		if ( XML_COMMENT_NODE === $node->nodeType && str_contains( (string) $node->nodeValue, 'ehrman-preview-token-' ) ) {
			return true;
		}
		if ( in_array( strtolower( $node->nodeName ), array( 'img', 'iframe', 'video', 'audio', 'script', 'style', 'object', 'embed', 'table' ), true ) ) {
			return true;
		}
		foreach ( $node->childNodes as $child ) {
			if ( self::contains_media( $child ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Splits nested inline formatting by cloning ancestors on either side of a text boundary.
	 *
	 * @param DOMDocument $doc Fragment owner.
	 * @param DOMNode     $node Current node.
	 * @param DOMNode     $target Last visible paragraph or word's text node.
	 * @param int         $offset Byte offset within a text node.
	 * @param bool        $passed Whether the boundary has been visited.
	 * @return array{?DOMNode,?DOMNode}
	 */
	private static function split( DOMDocument $doc, DOMNode $node, DOMNode $target, int $offset, bool &$passed ): array {
		if ( $passed ) {
			return array( null, self::copy_node( $node, true ) );
		}
		if ( $node === $target ) {
			$passed = true;
			return $node instanceof DOMText
				? array( $doc->createTextNode( substr( $node->data, 0, $offset ) ), $doc->createTextNode( substr( $node->data, $offset ) ) )
				: array( self::copy_node( $node, true ), null );
		}
		if ( ! $node->hasChildNodes() ) {
			return array( self::copy_node( $node, true ), null );
		}
		$left  = self::copy_node( $node, false );
		$right = self::copy_node( $node, false );
		foreach ( iterator_to_array( $node->childNodes ) as $child ) {
			$parts = self::split( $doc, $child, $target, $offset, $passed );
			if ( $parts[0] ) {
				$left->appendChild( $parts[0] );
			}
			if ( $parts[1] ) {
				$right->appendChild( $parts[1] );
			}
		}
		return array( $left->hasChildNodes() ? $left : null, $right->hasChildNodes() ? $right : null );
	}

	/**
	 * Copies DOM nodes while refusing unsupported node types.
	 *
	 * @param DOMNode $node Original node.
	 * @param bool    $deep Include children.
	 * @throws \RuntimeException When the DOM cannot clone the node.
	 */
	private static function copy_node( DOMNode $node, bool $deep ): DOMNode {
		$copy = $node->cloneNode( $deep );
		if ( ! $copy instanceof DOMNode ) {
			throw new \RuntimeException( 'Unsupported preview node.' );
		}
		return $copy;
	}

	/**
	 * Serializes the children of a split fragment without its temporary container.
	 *
	 * @param DOMDocument  $doc Fragment owner.
	 * @param DOMNode|null $node Fragment root.
	 */
	private static function inner_html( DOMDocument $doc, ?DOMNode $node ): string {
		$html = '';
		if ( $node ) {
			foreach ( $node->childNodes as $child ) {
				$html .= $doc->saveHTML( $child );
			}
		}
		return $html;
	}
}
