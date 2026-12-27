<?php
/**
 * Read-only checks against the extracted handoff package.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use RuntimeException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Verification is for the installation window, before editorial changes resume. */
final class Installation_Verifier {
	/**
	 * Validate the package independently of the database, then compare both sides.
	 *
	 * @param string $directory     Extracted package containing release.json and ehrman-data.
	 * @param bool   $require_links Require a published native post for every imported ID.
	 * @return array{posts:int,rows:list<array<string,string>>,failures:list<string>}
	 * @throws RuntimeException When the supplied release is missing or inconsistent.
	 */
	public function check( string $directory, bool $require_links = false ): array {
		$root = '' !== trim( $directory ) ? realpath( $directory ) : false;
		if ( false === $root || ! is_dir( $root ) ) {
			throw new RuntimeException( 'Supply the extracted package directory with --verify-package.' );
		}
		$release   = $this->release( $root . '/release.json' );
		$installer = new Data_Installer();
		$package   = $installer->install( $root . '/ehrman-data', false, true );
		foreach ( array( 'posts', 'vectors' ) as $key ) {
			if ( $release[ $key ] !== $package[ $key ] ) {
				throw new RuntimeException( sprintf( 'Package mismatch: release.json declares %d %s but the supplied files contain %d.', $release[ $key ], $key, $package[ $key ] ) );
			}
		}

		$status   = Plugin::status_data();
		$counts   = $status['counts'];
		$semantic = ( new Semantic_Index_Service() )->status();
		$receipt  = $installer->matches_receipt( $package['source_checksum'], $package['vector_checksum'] );
		$checks   = array(
			'Plugin version'       => array( $release['plugin'], $status['plugin_version'] ),
			'Database connected'   => array( 'yes', $status['database_connected'] ? 'yes' : 'no' ),
			'Import state'         => array( 'complete', $status['import_state'] ),
			'Validation warnings'  => array( 0, count( $package['warnings'] ) ),
			'Posts'                => array( $package['posts'], $counts['external_posts'] ),
			'Subject areas'        => array( $package['subject_areas'], $counts['subject_areas'] ),
			'Categories'           => array( $package['categories'], $counts['categories'] ),
			'Topics'               => array( $package['topics'], $counts['topics'] ),
			'Keywords'             => array( $package['keywords'], $counts['keywords'] ),
			'Vectors'              => array( $package['vectors'], $counts['post_embeddings'] ),
			'Eligible posts'       => array( $package['vectors'], $semantic['eligible'] ),
			'Current vectors'      => array( $package['vectors'], $semantic['current'] ),
			'Missing vectors'      => array( 0, $semantic['missing'] ),
			'Stale vectors'        => array( 0, $semantic['stale'] ),
			'Obsolete vectors'     => array( 0, $semantic['obsolete'] ),
			'Installation receipt' => array( 'match', $receipt ? 'match' : 'mismatch' ),
		);
		if ( $require_links ) {
			$checks['Linked posts'] = array( $package['posts'], $this->published_links() );
		}

		$rows     = array();
		$failures = array();
		foreach ( $checks as $label => [ $expected, $actual ] ) {
			$rows[] = array(
				'Check'    => $label,
				'Expected' => is_int( $expected ) ? number_format( $expected ) : $expected,
				'Actual'   => is_int( $actual ) ? number_format( $actual ) : $actual,
				'Result'   => $actual === $expected ? 'PASS' : 'FAIL',
			);
			if ( $actual !== $expected ) {
				$failures[] = $label;
			}
		}
		return array(
			'posts'    => $package['posts'],
			'rows'     => $rows,
			'failures' => $failures,
		);
	}

	/**
	 * Read the declared version and counts; never substitute database totals.
	 *
	 * @param string $path Local release manifest.
	 * @return array{plugin:string,posts:int,vectors:int}
	 * @throws RuntimeException When the manifest is missing or malformed.
	 */
	private function release( string $path ): array {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			throw new RuntimeException( 'Cannot read release.json. Check that --verify-package points to the package root, not ehrman-data, and that release.json is readable.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Private local release manifest.
		$release = json_decode( (string) file_get_contents( $path ), true );
		if ( ! is_array( $release ) || ! is_string( $release['plugin'] ?? null ) || '' === trim( $release['plugin'] )
			|| ! is_int( $release['posts'] ?? null ) || $release['posts'] < 1
			|| ! is_int( $release['vectors'] ?? null ) || $release['vectors'] < 0 ) {
			throw new RuntimeException( 'Invalid release.json. Check the plugin version, post count and vector count.' );
		}
		return array(
			'plugin'  => $release['plugin'],
			'posts'   => $release['posts'],
			'vectors' => $release['vectors'],
		);
	}

	/**
	 * An ID stored in the index alone does not prove the original article exists.
	 *
	 * @throws RuntimeException When the linked posts cannot be read.
	 */
	private function published_links(): int {
		$wpdb  = Database::client();
		$table = Database::tables()['external_posts'];
		$count = $wpdb->get_var(
			"SELECT COUNT(DISTINCT p.ID) FROM {$table} e
			INNER JOIN {$wpdb->posts} p ON p.ID = e.wordpress_post_id AND p.ID = e.source_wp_id
			WHERE p.post_type = 'post' AND p.post_status = 'publish'"
		);
		if ( '' !== $wpdb->last_error || null === $count ) {
			throw new RuntimeException( 'Could not verify links to published WordPress posts.' );
		}
		return Database::integer( $count );
	}
}
