<?php
/**
 * WP-CLI commands for plugin administration.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Exposes import and status operations through WP-CLI. */
final class Cli_Command {
	/**
	 * Preview or explicitly apply native WordPress links for imported metadata.
	 *
	 * ## OPTIONS
	 *
	 * --source-site=<url>
	 * : Original article site's home URL. The target is this WordPress site's home URL.
	 *
	 * [--verify-package=<directory>]
	 * : Check the extracted package against this installation and require a complete match.
	 *
	 * [--apply]
	 * : Apply only verified matches from a reviewed preview. Default: read-only preview.
	 *
	 * [--expect=<fingerprint>]
	 * : Required with --apply; fingerprint printed by the preview on this site.
	 *
	 * [--show-all]
	 * : Show every row in the reviewed plan, not just unresolved posts.
	 *
	 * [--format=<format>]
	 * : Output table (summary and unresolved posts by default) or json (always the full plan).
	 *
	 * ## EXAMPLES
	 *
	 *     wp ehrman-discovery link-posts --source-site=https://ehrmanblog.org
	 *     wp ehrman-discovery link-posts --source-site=https://ehrmanblog.org --show-all
	 *     wp ehrman-discovery link-posts --source-site=https://ehrmanblog.org --format=json
	 *     wp ehrman-discovery link-posts --source-site=https://ehrmanblog.org --apply --expect=<fingerprint>
	 *
	 * @param array<int,string>   $args Positional arguments.
	 * @param array<string,mixed> $assoc_args Command options.
	 * @subcommand link-posts
	 */
	public function link_posts( array $args, array $assoc_args ): void {
		unset( $args );
		$source = Database::text( $assoc_args['source-site'] ?? null );
		$format = Database::text( $assoc_args['format'] ?? 'table' );
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			\WP_CLI::error( 'Use --format=table or --format=json.' );
			return;
		}
		try {
			$expected = isset( $assoc_args['verify-package'] )
				? $this->verify_package( Database::text( $assoc_args['verify-package'] ), false, false )
				: null;
			$apply    = isset( $assoc_args['apply'] );
			$plan     = $apply
				? ( new Post_Linker() )->apply( $source, Database::text( $assoc_args['expect'] ?? null ), $expected )
				: ( new Post_Link_Plan() )->build( $source );
		} catch ( \Throwable $error ) {
			\WP_CLI::error( sanitize_text_field( $error->getMessage() ) );
			return;
		}
		if ( null !== $expected && count( $plan['rows'] ) !== $expected ) {
			\WP_CLI::error( 'The post count changed during verification. Repeat the package check.' );
			return;
		}
		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( array_merge( $plan, array( 'applied' => $apply ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
		} else {
			$this->print_link_report( $plan, $apply, ! empty( $assoc_args['show-all'] ), null !== $expected );
		}
		if ( null !== $expected && $plan['unresolved'] > 0 ) {
			\WP_CLI::error( 'Not all imported posts matched. Resolve the listed issues and preview again.' );
		}
	}

	/**
	 * Keep the totals and preview code visible at the end, even after a long report.
	 *
	 * @param array{fingerprint:string,rows:list<array<string,int|string>>,ready:int,unresolved:int,linked:int} $plan Reviewed plan, before any writes.
	 * @param bool                                                                                              $apply Whether the plan was applied.
	 * @param bool                                                                                              $show_all Include matched and previously linked rows.
	 * @param bool                                                                                              $verified Whether the package was checked.
	 */
	private function print_link_report( array $plan, bool $apply, bool $show_all, bool $verified ): void {
		if ( $show_all && $plan['rows'] ) {
			\WP_CLI::line( $apply ? 'Reviewed plan before linking:' : 'All posts:' );
			\WP_CLI\Utils\format_items( 'table', $plan['rows'], array( 'index_id', 'source_id', 'title', 'status', 'reason' ) );
		} elseif ( $plan['unresolved'] > 0 ) {
			$unresolved = array_filter( $plan['rows'], static fn( $row ) => 'unresolved' === $row['status'] );
			\WP_CLI::line( 'Unresolved posts:' );
			\WP_CLI\Utils\format_items( 'table', array_values( $unresolved ), array( 'source_id', 'title', 'reason' ) );
		}

		\WP_CLI::line( $apply ? 'Linking results' : 'Linking preview' );
		\WP_CLI::line( 'Total imported posts: ' . number_format( count( $plan['rows'] ) ) );
		\WP_CLI::line( ( $apply ? 'Newly linked: ' : 'Verified matches: ' ) . number_format( $plan['ready'] ) );
		\WP_CLI::line( 'Already linked: ' . number_format( $plan['linked'] ) );
		\WP_CLI::line( 'Unresolved: ' . number_format( $plan['unresolved'] ) );
		if ( ! $apply ) {
			\WP_CLI::line( 'Preview fingerprint: ' . $plan['fingerprint'] );
		}

		if ( ! $plan['rows'] ) {
			\WP_CLI::warning( 'No imported posts found. Check the site and data import.' );
		} elseif ( $plan['unresolved'] > 0 ) {
			if ( ! $verified ) {
				\WP_CLI::warning( $apply ? 'Unresolved posts were left unchanged. Investigate and preview again.' : 'Resolve the listed issues before applying links.' );
			}
		} elseif ( 0 === $plan['ready'] ) {
			\WP_CLI::success( 'All imported posts are already linked. No action needed.' );
		} elseif ( $apply ) {
			\WP_CLI::success( 'All imported posts are linked. ' . ( $verified ? 'Verify the links in step 4.4.3.' : 'Run the preview again to verify.' ) );
		} else {
			\WP_CLI::success( 'All imported posts matched. ' . ( $verified ? 'Ready to apply links.' : 'Check the total before applying links.' ) );
		}
	}

	/**
	 * Install validated discovery JSON and supplied vectors together, without API calls.
	 *
	 * ## OPTIONS
	 *
	 * --data-dir=<directory>
	 * : Private directory containing the four JSON files and ehrman_post_embeddings.jsonl.gz.
	 *
	 * [--validate-only]
	 * : Validate the package without installing schema or data.
	 *
	 * [--replace-existing]
	 * : Intentionally replace a JSON-managed index after backing it up. Later edits remain protected.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ehrman-discovery install-data --data-dir=/secure/ehrman-data --validate-only
	 *     wp ehrman-discovery install-data --data-dir=/secure/ehrman-data
	 *
	 * @param array<int,string>   $args Positional arguments.
	 * @param array<string,mixed> $assoc_args Command options.
	 * @subcommand install-data
	 */
	public function install_data( array $args, array $assoc_args ): void {
		unset( $args );
		$directory = Database::text( $assoc_args['data-dir'] ?? null );
		if ( '' === trim( $directory ) ) {
			\WP_CLI::error( 'The --data-dir option is required.' );
			return;
		}
		try {
			$result = ( new Data_Installer() )->install( $directory, isset( $assoc_args['replace-existing'] ), isset( $assoc_args['validate-only'] ) );
		} catch ( \Throwable $error ) {
			\WP_CLI::error( sanitize_text_field( $error->getMessage() ) );
			return;
		}
		foreach ( $result['info'] as $message ) {
			\WP_CLI::line( 'Info: ' . $message );
		}
		foreach ( $result['warnings'] as $warning ) {
			\WP_CLI::warning( $warning );
		}
		$action = $result['validated_only'] ? 'Validated (no writes)' : ( $result['skipped'] ? 'Already installed; data unchanged' : 'Installed' );
		\WP_CLI::success( sprintf( '%s: %d posts and %d title/summary vectors. No AI calls.', $action, $result['posts'], $result['vectors'] ) );
	}

	/**
	 * Import the authoritative Ehrman Blog discovery JSON files.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Import even when the source checksum has not changed.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ehrman-discovery import
	 *     wp ehrman-discovery import --force
	 *
	 * @param array<int,string>   $args       Positional command arguments.
	 * @param array<string,mixed> $assoc_args Named command arguments.
	 */
	public function import( array $args, array $assoc_args ): void {
		unset( $args );

		$importer = new Importer();
		try {
			$summary = $importer->import( isset( $assoc_args['force'] ) );
		} catch ( \Throwable $error ) {
			\WP_CLI::error( sanitize_text_field( $error->getMessage() ) );
			return;
		}

		if ( ! empty( $summary['skipped'] ) ) {
			\WP_CLI::success( 'The authoritative JSON checksum is unchanged; no import was needed.' );
			return;
		}

		\WP_CLI::success(
			sprintf(
				'Imported %d posts, %d topics, %d categories, and %d keywords in %d ms.',
				(int) $summary['counts']['external_posts'],
				(int) $summary['counts']['topics'],
				(int) $summary['counts']['categories'],
				(int) $summary['counts']['keywords'],
				(int) $summary['duration_ms']
			)
		);

		foreach ( $summary['warnings'] as $warning ) {
			\WP_CLI::warning( $warning );
		}
	}

	/**
	 * Display plugin schema, import status, and record counts.
	 *
	 * ## OPTIONS
	 *
	 * [--verify-package=<directory>]
	 * : Verify the installed data against release.json and ehrman-data in the supplied directory.
	 *
	 * [--require-linked]
	 * : Also require every imported post to be linked. Requires --verify-package.
	 *
	 * @param array<int,string>   $args Positional arguments.
	 * @param array<string,mixed> $assoc_args Command options.
	 */
	public function status( array $args = array(), array $assoc_args = array() ): void {
		unset( $args );
		if ( isset( $assoc_args['verify-package'] ) ) {
			$linked = ! empty( $assoc_args['require-linked'] );
			try {
				$this->verify_package( Database::text( $assoc_args['verify-package'] ), $linked, true );
				\WP_CLI::success(
					$linked
						? 'All imported posts are linked to their published WordPress articles.'
						: 'Installation verified. Production or full sandbox: section 4.4. Sandbox missing posts: section 5.'
				);
			} catch ( \Throwable $error ) {
				\WP_CLI::error( sanitize_text_field( $error->getMessage() ) );
			}
			return;
		}
		if ( ! empty( $assoc_args['require-linked'] ) ) {
			\WP_CLI::error( 'Use --require-linked with --verify-package.' );
			return;
		}
		$status = Plugin::status_data();
		\WP_CLI::line( 'Plugin version: ' . $status['plugin_version'] );
		\WP_CLI::line( 'Schema version: ' . $status['schema_version'] );
		\WP_CLI::line( 'Import state: ' . $status['import_state'] );
		\WP_CLI::line( 'Database connected: ' . ( $status['database_connected'] ? 'yes' : 'no' ) );
		foreach ( $status['counts'] as $name => $count ) {
			\WP_CLI::line( "{$name}: {$count}" );
		}
		$semantic = ( new Semantic_Index_Service() )->status();
		\WP_CLI::line( 'Semantic retrieval pipeline: ' . Semantic_Search_Service::pipeline_version() );
		\WP_CLI::line(
			sprintf(
				'Content embeddings: %d current of %d eligible (%d missing, %d stale, %d obsolete).',
				$semantic['current'],
				$semantic['eligible'],
				$semantic['missing'],
				$semantic['stale'],
				$semantic['obsolete']
			)
		);
	}

	/**
	 * Print the checks for status; keep successful link reports (including JSON) concise.
	 *
	 * @param string $directory Extracted package directory.
	 * @param bool   $linked    Require verified native links.
	 * @param bool   $display   Print the comparison table.
	 * @return int Verified package post count.
	 * @throws \RuntimeException When any check fails.
	 */
	private function verify_package( string $directory, bool $linked, bool $display ): int {
		$report = ( new Installation_Verifier() )->check( $directory, $linked );
		if ( $display ) {
			\WP_CLI\Utils\format_items( 'table', $report['rows'], array( 'Check', 'Expected', 'Actual', 'Result' ) );
		}
		if ( $report['failures'] ) {
			throw new \RuntimeException( 'Installation verification failed: ' . implode( ', ', $report['failures'] ) . '. Stop and investigate before proceeding.' );
		}
		return $report['posts'];
	}

	/**
	 * Build or refresh the embeddings required by the active Ask AI strategy.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : Optional action: build, export, or import. Omit to build the index.
	 *
	 * [--file=<path>]
	 * : Compressed .jsonl.gz package path required by export and import.
	 *
	 * [--force]
	 * : Regenerate embeddings even when the post content is unchanged.
	 *
	 * [--batch-size=<number>]
	 * : Number of posts sent in each embeddings request. Default: 50.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ehrman-discovery embeddings
	 *     wp ehrman-discovery embeddings --force --batch-size=50
	 *     wp ehrman-discovery embeddings export --file=/secure/ehrman-post-embeddings.jsonl.gz
	 *     wp ehrman-discovery embeddings import --file=/secure/ehrman-post-embeddings.jsonl.gz
	 *
	 * @param array<int,string>   $args       Positional command arguments.
	 * @param array<string,mixed> $assoc_args Named command arguments.
	 */
	public function embeddings( array $args, array $assoc_args ): void {
		$action = strtolower( trim( $args[0] ?? '' ) );
		if ( in_array( $action, array( 'export', 'import' ), true ) ) {
			$file = is_scalar( $assoc_args['file'] ?? null ) ? (string) $assoc_args['file'] : '';
			if ( '' === trim( $file ) ) {
				\WP_CLI::error( 'The --file option is required for vector export and import.' );
				return;
			}
			$transfer = new Embedding_Index_Transfer();
			try {
				if ( 'export' === $action ) {
					$result = $transfer->export( $file );
					\WP_CLI::success(
						sprintf(
							'Exported %d vectors (%s, %d dimensions) to %s (%s).',
							$result['count'],
							$result['model'],
							$result['dimensions'],
							$result['file'],
							size_format( $result['bytes'] )
						)
					);
					return;
				}

				$result = $transfer->import( $file );
				\WP_CLI::success(
					sprintf(
						'Validated %d vectors: %d imported, %d unchanged, %d obsolete removed, %d missing, and %d rejected.',
						$result['records'],
						$result['imported'],
						$result['skipped'],
						$result['removed'],
						$result['missing'],
						$result['rejected']
					)
				);
				return;
			} catch ( \Throwable $error ) {
				\WP_CLI::error( sanitize_text_field( $error->getMessage() ) );
				return;
			}
		}
		if ( '' !== $action && 'build' !== $action ) {
			\WP_CLI::error( 'Unknown embeddings action. Use build, export, or import.' );
			return;
		}
		$batch_size = is_numeric( $assoc_args['batch-size'] ?? null ) ? (int) $assoc_args['batch-size'] : 50;
		$progress   = null;
		$bar        = null;
		$last       = 0;
		$service    = new Semantic_Index_Service();
		$status     = $service->status();
		if ( $status['eligible'] > 0 ) {
			$bar      = \WP_CLI\Utils\make_progress_bar( 'Building semantic post embeddings', $status['eligible'] );
			$progress = static function ( int $processed, int $total ) use ( $bar, &$last ): void {
				unset( $total );
				$bar->tick( max( 0, $processed - $last ) );
				$last = $processed;
			};
		}
		$result = $service->build_index( isset( $assoc_args['force'] ), $batch_size, $progress );
		if ( null !== $bar ) {
			$bar->finish();
		}
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}
		\WP_CLI::line(
			sprintf(
				'Content index: %d eligible posts, %d generated, %d unchanged, and %d obsolete embeddings removed.',
				$result['eligible'],
				$result['generated'],
				$result['unchanged'],
				$result['removed']
			)
		);
		$content_status = $service->status();
		if ( $content_status['eligible'] < 1 || $content_status['current'] !== $content_status['eligible'] ) {
			\WP_CLI::error(
				sprintf(
					'Content index is incomplete: %d current of %d eligible (%d missing and %d stale).',
					$content_status['current'],
					$content_status['eligible'],
					$content_status['missing'],
					$content_status['stale']
				)
			);
		}

		\WP_CLI::success( 'Content index ready.' );
	}
}
