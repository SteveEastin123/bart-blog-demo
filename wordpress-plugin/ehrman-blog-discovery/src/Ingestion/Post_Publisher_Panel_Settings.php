<?php
/**
 * Site-wide initial panel states for the publisher form.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

/** Keeps display preferences separate from post content and publishing mode. */
final class Post_Publisher_Panel_Settings {
	public const ADDITIONAL = 'ehrman_publisher_additional_panel';
	public const TRANSCRIPT = 'ehrman_publisher_transcript_panel';
	public const OPTIONS    = array( self::ADDITIONAL, self::TRANSCRIPT );
	public const STATES     = array( 'collapsed', 'expanded' );

	/** Registers settings for both the admin screen and the native settings endpoint. */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'settings' ) );
		add_action( 'rest_api_init', array( self::class, 'settings' ) );
	}

	/** Each radio group saves independently, with manage_options checked by WordPress. */
	public static function settings(): void {
		foreach ( self::OPTIONS as $option ) {
			register_setting(
				'ehrman_publisher_panels',
				$option,
				array(
					'type'              => 'string',
					'default'           => 'collapsed',
					'sanitize_callback' => static fn( $value ): string => 'expanded' === $value ? 'expanded' : 'collapsed',
					'show_in_rest'      => array(
						'schema' => array(
							'type' => 'string',
							'enum' => self::STATES,
						),
					),
				)
			);
		}
	}

	/**
	 * Missing or invalid preferences retain the original collapsed layout.
	 *
	 * @param string $option Panel option name.
	 */
	public static function expanded( string $option ): bool {
		return 'expanded' === get_option( $option, 'collapsed' );
	}
}
