<?php
/**
 * Canonical values for discovery data imports.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use DateTimeImmutable;
use DateTimeZone;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Validation must compare the same dates and normalized names that the writer stores. */
final class Import_Values {
	/**
	 * Clean a source value.
	 *
	 * @param mixed $value Value to clean.
	 */
	public static function clean( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Normalize a source value for comparison.
	 *
	 * @param mixed $value Value to normalize.
	 */
	public static function normalize( $value ): string {
		$text = strtolower( str_replace( '&', ' and ', self::clean( $value ) ) );
		$text = trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', $text ) );
		return (string) preg_replace( '/\s+/', ' ', $text );
	}

	/**
	 * Convert a name to a source-data slug.
	 *
	 * @param string $name Name to slugify.
	 */
	public static function slugify( string $name ): string {
		$normalized = self::normalize( $name );
		return '' === $normalized ? 'item' : str_replace( ' ', '-', $normalized );
	}

	/**
	 * Parse a source date.
	 *
	 * @param string $text Source date text.
	 * @return array{display:string,published:string}|null Parsed date, or null.
	 */
	public static function parse_date( string $text ): ?array {
		try {
			$date = new DateTimeImmutable( $text, new DateTimeZone( 'UTC' ) );
		} catch ( \Exception $error ) {
			return null;
		}
		$issues = DateTimeImmutable::getLastErrors();
		if ( is_array( $issues ) && ( $issues['warning_count'] > 0 || $issues['error_count'] > 0 ) ) {
			return null;
		}
		return array(
			'display'   => str_contains( $text, 'T' ) ? $date->format( 'F j, Y' ) : $text,
			'published' => $date->format( 'Y-m-d' ) . ' 00:00:00',
		);
	}
}
