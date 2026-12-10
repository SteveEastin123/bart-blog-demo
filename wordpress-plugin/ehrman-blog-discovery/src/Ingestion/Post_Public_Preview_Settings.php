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
