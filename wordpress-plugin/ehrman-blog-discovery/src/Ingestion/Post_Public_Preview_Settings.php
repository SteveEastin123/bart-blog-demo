<?php
/**
 * Defaults for new article previews, independent of audience tags.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

/** Stores one validated option through the native WordPress settings API. */
final class Post_Public_Preview_Settings {

	public const OPTION   = 'ehrman_public_preview';
	public const DEFAULTS = array(
		'words'     => 100,
		'paragraph' => true,
	);

	// Keep site-wide access settings separate from each post's word/paragraph preferences.
	public const SHORTCODES         = 'ehrman_public_preview_shortcodes';
	public const SHORTCODE_DEFAULTS = array(
		'format' => 'current',
		'rule'   => 674,
	);
	public const MAX_RULE           = 9007199254740991; // Largest exact integer in the browser.

	/** Registers the option on both settings and REST requests. */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'setting' ) );
		add_action( 'rest_api_init', array( self::class, 'setting' ) );
	}

	/** WordPress checks manage_options and the settings REST nonce. */
	public static function setting(): void {
		register_setting(
			'ehrman_public_preview',
			self::OPTION,
			array(
				'type'              => 'object',
				'default'           => self::DEFAULTS,
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'words', 'paragraph' ),
						'properties'           => array(
							'words'     => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => 5000,
							),
							'paragraph' => array( 'type' => 'boolean' ),
						),
					),
				),
			)
		);
		register_setting(
			'ehrman_public_preview',
			self::SHORTCODES,
			array(
				'type'              => 'object',
				'default'           => self::SHORTCODE_DEFAULTS,
				'sanitize_callback' => array( self::class, 'sanitize_shortcodes' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						// The settings endpoint drops a top-level required list when building its arguments.
						'properties'           => array(
							'format' => array(
								'type'     => 'string',
								'required' => true,
								'enum'     => array_keys( Post_Public_Preview_Content::OPENINGS ),
							),
							'rule'   => array(
								'type'     => 'integer',
								'required' => true,
								'minimum'  => 1,
								'maximum'  => self::MAX_RULE,
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Accepts only the two known formats and a positive, exactly representable rule ID.
	 *
	 * @param mixed $value Submitted shortcode settings.
	 * @return array{format:string,rule:int}
	 */
	public static function sanitize_shortcodes( $value ): array {
		if ( ! is_array( $value ) || ! is_string( $value['format'] ?? null ) || ! isset( Post_Public_Preview_Content::OPENINGS[ $value['format'] ] )
			|| ! is_int( $value['rule'] ?? null ) || $value['rule'] < 1 || $value['rule'] > self::MAX_RULE ) {
			return self::SHORTCODE_DEFAULTS;
		}
		return array(
			'format' => $value['format'],
			'rule'   => $value['rule'],
		);
	}

	/**
	 * Shortcodes for newly inserted cutoffs, before any site integration override.
	 *
	 * @return array{format:string,rule:int}
	 */
	public static function shortcodes(): array {
		return self::sanitize_shortcodes( get_option( self::SHORTCODES, self::SHORTCODE_DEFAULTS ) );
	}

	/**
	 * Normalizes stored values; the REST schema rejects invalid submitted settings.
	 *
	 * @param mixed $value Submitted defaults.
	 * @return array{words:int,paragraph:bool}
	 */
	public static function sanitize( $value ): array {
		if ( is_array( $value ) && isset( $value['words'], $value['paragraph'] ) && is_int( $value['words'] )
			&& $value['words'] >= 1 && $value['words'] <= 5000 && is_bool( $value['paragraph'] ) ) {
			return array(
				'words'     => $value['words'],
				'paragraph' => $value['paragraph'],
			);
		}
		return self::DEFAULTS;
	}

	/**
	 * Returns defaults used only when starting or explicitly changing a preview.
	 *
	 * @return array{words:int,paragraph:bool}
	 */
	public static function defaults(): array {
		return self::sanitize( get_option( self::OPTION, self::DEFAULTS ) );
	}
}
