<?php
/**
 * Focused regression checks for production WordPress plugin workflows.
 *
 * Run through WP-CLI after the authoritative import is complete.
 *
 * @package EhrmanBlogDiscovery
 */

use EhrmanBlogDiscovery\AI_Analytics_Report;
use EhrmanBlogDiscovery\AI_Analytics_Page;
use EhrmanBlogDiscovery\AI_Analytics_Request;
use EhrmanBlogDiscovery\AI_Candidate_Reviewer;
use EhrmanBlogDiscovery\AI_Settings;
use EhrmanBlogDiscovery\AI_Usage;
use EhrmanBlogDiscovery\Database;
use EhrmanBlogDiscovery\Embedding_Index_Transfer;
use EhrmanBlogDiscovery\Embedding_Service;
use EhrmanBlogDiscovery\Page_Controller;
use EhrmanBlogDiscovery\Plugin;
use EhrmanBlogDiscovery\Post_Ingestion_REST_Controller;
use EhrmanBlogDiscovery\Post_Ingestion_Queue;
use EhrmanBlogDiscovery\Post_Ingestion_Repository;
use EhrmanBlogDiscovery\Post_Ingestion_Service;
use EhrmanBlogDiscovery\Post_Ingestion_Validator;
use EhrmanBlogDiscovery\Post_Ingestion_Vocabulary_Reader;
use EhrmanBlogDiscovery\Search_Service;
use EhrmanBlogDiscovery\Semantic_Ask_AI_REST_Controller;
use EhrmanBlogDiscovery\Semantic_Index_Service;
use EhrmanBlogDiscovery\Semantic_Search_Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$assert = static function ( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};

$assert_same = static function ( $expected, $actual, string $message ) use ( $assert ): void {
	$assert( $expected === $actual, $message . ' Expected ' . var_export( $expected, true ) . ', found ' . var_export( $actual, true ) . '.' );
};

$wpdb   = Database::client();
$tables = Database::tables();

/* Validation and persistence share stable source names, slugs and UTC publication dates. */
$assert_same( '', EhrmanBlogDiscovery\Import_Values::clean( array() ), 'Non-scalar import values must not become text.' );
$assert_same( 'Paul & Luke', EhrmanBlogDiscovery\Import_Values::clean( ' Paul & Luke ' ), 'Import trimming changed.' );
$assert_same( 'paul and luke', EhrmanBlogDiscovery\Import_Values::normalize( ' Paul & Luke! ' ), 'Import name normalization changed.' );
$assert_same( 'paul-and-luke', EhrmanBlogDiscovery\Import_Values::slugify( 'Paul & Luke!' ), 'Import slug changed.' );
$assert_same( 'item', EhrmanBlogDiscovery\Import_Values::slugify( '!!!' ), 'Empty import slug fallback changed.' );
$assert_same( null, EhrmanBlogDiscovery\Import_Values::parse_date( '2026-02-29' ), 'Invalid source date accepted.' );
$assert_same( array( 'display' => 'February 29, 2024', 'published' => '2024-02-29 00:00:00' ), EhrmanBlogDiscovery\Import_Values::parse_date( '2024-02-29T12:00:00Z' ), 'UTC import date changed.' );

/* Retiring the browser importer must retain read-only status and CLI installation. */
$assert_same( false, has_action( 'admin_post_ehrman_discovery_import' ), 'The retired browser import action is registered.' );
$assert_same( false, has_action( 'admin_post_nopriv_ehrman_discovery_import' ), 'The retired import action is available anonymously.' );
$assert_same( false, method_exists( Plugin::class, 'handle_admin_import' ), 'The retired browser import handler remains callable.' );
foreach ( array( 'install_data', 'import', 'status' ) as $command ) {
	$assert( method_exists( EhrmanBlogDiscovery\Cli_Command::class, $command ), 'CLI command was removed: ' . $command );
}
$status_user = get_current_user_id();
$status_source = getenv( 'EHRMAN_DISCOVERY_POST_SOURCE' );
$render_admin_status = static function ( string $method = 'render_admin_page' ): string {
	ob_start();
	try {
		Plugin::instance()->$method();
		return (string) ob_get_contents();
	} finally {
		ob_end_clean();
	}
};
try {
	wp_set_current_user( 0 );
	$assert_same( '', $render_admin_status(), 'Anonymous visitors can render the administration status page.' );
	$assert_same( '', $render_admin_status( 'render_information_page' ), 'Anonymous visitors can render system information.' );
	$status_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$assert( ! empty( $status_admins ), 'An administrator is required for the status-page tests.' );
	wp_set_current_user( (int) $status_admins[0] );
	foreach ( array( 'json', 'mysql' ) as $source ) {
		putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=' . $source );
		$html = $render_admin_status();
		$assert( ! str_contains( $html, 'ehrman_discovery_import' ) && ! str_contains( $html, 'Authoritative JSON' ), 'Browser import controls remain in ' . $source . ' mode.' );
		$assert( str_contains( $html, 'ehrman_ingestion_default_mode' ) && str_contains( $html, 'data-ebd-publishing-settings' ), 'Publishing mode settings are missing.' );
		$assert_same( 2, substr_count( $html, 'type="radio" name="ehrman_ingestion_default_mode"' ), 'Publishing settings must offer two radio buttons.' );
		$assert_same( 2, substr_count( $html, 'type="radio" name="ehrman_organization_deletion"' ), 'Deletion settings must offer separate Disabled/Enabled radios.' );
		$assert( ! str_contains( $html, '<select' ) && ! str_contains( $html, 'Save publishing settings' ), 'The retired publishing dropdown or save button remains.' );
		$assert( ! str_contains( $html, '<form' ) && ! str_contains( $html, 'Save deletion setting' ), 'Settings must autosave without a separate form or save button.' );
		$assert_same( 4, substr_count( $html, 'class="ehrman-admin-setting"' ), 'Settings must use the same section layout.' );
		foreach ( EhrmanBlogDiscovery\Post_Publisher_Panel_Settings::OPTIONS as $option ) {
			$assert_same( 2, substr_count( $html, 'type="radio" name="' . $option . '"' ), 'Each editor panel must offer two independent choices.' );
		}
		$assert( str_contains( $html, 'data-ebd-preview-settings' ) && str_contains( $html, 'Finish the paragraph' ), 'Public preview defaults are missing.' );
		$assert( ! str_contains( $html, 'Database connection' ), 'Settings still contains system information.' );
		$assert( ! str_contains( $html, 'page=ehrman-ai-analytics' ) && ! str_contains( $html, 'AI analytics' ), 'Status page still duplicates the dedicated analytics page.' );
		$assert( false !== has_action( 'admin_menu', array( EhrmanBlogDiscovery\Admin_Menu::class, 'add_pages' ) ), 'Blog Search menu registration is missing.' );
		$assert( str_contains( $html, '<h1>Settings</h1>' ), 'The settings heading is missing.' );
		$info = $render_admin_status( 'render_information_page' );
		foreach ( array( 'Plugin version', 'Schema version', 'Database connection', 'Import state', 'Imported posts', 'Topics', 'Secondary keywords' ) as $label ) {
			$assert( str_contains( $info, $label ), 'Information page lost ' . $label );
		}
		$assert( str_contains( $info, number_format_i18n( Database::counts()['external_posts'] ) ), 'Information page lost the current post count.' );
		$assert( ! str_contains( $info, 'type="radio"' ) && ! str_contains( $info, '<form' ), 'Information page is not read-only.' );
		$assert( str_contains( $info, '<h1>Guide &amp; System Info</h1>' ), 'The guide and system information heading is missing.' );
		$assert( strpos( $info, 'Ehrman Search Publisher Guide' ) < strpos( $info, 'System Information' ), 'Documentation must precede system information.' );
		foreach ( array( 'html', 'pdf' ) as $extension ) {
			$guide = 'docs/Ehrman-Search-Publisher-Guide.' . $extension;
			$assert( is_readable( EHRMAN_DISCOVERY_PLUGIN_DIR . $guide ), 'The plugin is missing its bundled ' . $extension . ' guide.' );
			$assert( str_contains( $info, esc_url( EHRMAN_DISCOVERY_PLUGIN_URL . $guide ) ), 'Guide link does not use the installed plugin URL.' );
		}
		$assert( str_contains( $info, 'download="Ehrman-Search-Publisher-Guide.pdf"' ), 'The PDF download attribute is missing.' );
	}
} finally {
	wp_set_current_user( $status_user );
	putenv( false === $status_source ? 'EHRMAN_DISCOVERY_POST_SOURCE' : 'EHRMAN_DISCOVERY_POST_SOURCE=' . $status_source );
}
echo "Discovery status and publishing preferences: browser import retired, CLI retained: OK\n";

require __DIR__ . '/post-ingestion-publishing-tests.php';
require __DIR__ . '/post-publisher-tests.php';
require __DIR__ . '/post-proofreading-tests.php';
require __DIR__ . '/post-publisher-audience-tests.php';
require __DIR__ . '/post-public-preview-tests.php';
require __DIR__ . '/post-video-tests.php';
require __DIR__ . '/post-metadata-text-tests.php';
require __DIR__ . '/ask-ai-naming-tests.php';
require __DIR__ . '/api-settings-tests.php';
require __DIR__ . '/semantic-ranking-tests.php';
require __DIR__ . '/search-suggestion-count-tests.php';
require __DIR__ . '/post-ingestion-vocabulary-tests.php';
require __DIR__ . '/topic-organization-tests.php';
require __DIR__ . '/subject-area-organization-tests.php';
require __DIR__ . '/category-organization-tests.php';
require __DIR__ . '/organization-description-tests.php';
require __DIR__ . '/organization-export-tests.php';
require __DIR__ . '/organization-deletion-tests.php';

/* Keep retired AI routes unavailable while preserving the semantic endpoint. */
$rest_routes = rest_get_server()->get_routes();
$callbacks   = array();
foreach ( array( '/ehrman-discovery/v1/semantic-search' ) as $route ) {
	$handlers = $rest_routes[ $route ] ?? array();
	foreach ( $handlers as $handler ) {
		if ( is_array( $handler['callback'] ?? null ) && is_object( $handler['callback'][0] ?? null ) ) {
			$callbacks[ $route ] = $handler['callback'][0];
			break;
		}
	}
}
foreach ( array( '/ehrman-discovery/v1/interpret', '/ehrman-discovery/v1/refine' ) as $route ) {
	$assert( ! isset( $rest_routes[ $route ] ), 'A retired Ask AI 1 route is still registered.' );
	$retired_response = rest_do_request( new WP_REST_Request( 'POST', $route ) );
	$assert_same( 404, $retired_response->get_status(), 'A retired Ask AI route did not return 404.' );
}
$assert( ( $callbacks['/ehrman-discovery/v1/semantic-search'] ?? null ) instanceof Semantic_Ask_AI_REST_Controller, 'The semantic-search route is not owned by the semantic Ask AI controller.' );

/* Old embedded shortcode content must use the surviving search, not a dead form. */
$taxonomy_ask_ai_markup = do_shortcode( '[ehrman_ask_question]' );
$semantic_ask_ai_markup = do_shortcode( '[ehrman_ask_ai_2]' );
$ask_ai_markup = do_shortcode( '[ehrman_ask_ai]' );
$assert( str_contains( $ask_ai_markup, 'data-ebd-semantic-form' ), 'The canonical Ask AI shortcode did not render its form.' );
$assert( str_contains( $ask_ai_markup, 'ebd-view-ask-ai"' ), 'The canonical Ask AI page identifier changed.' );
$assert( str_contains( $taxonomy_ask_ai_markup, 'data-ebd-semantic-form' ), 'The legacy Ask AI shortcode did not render Ask AI.' );
$assert( ! str_contains( $taxonomy_ask_ai_markup, 'data-ebd-question-interpret' ), 'The retired interpretation form is still rendered.' );
$assert( str_contains( $semantic_ask_ai_markup, 'data-ebd-semantic-form' ), 'The semantic Ask AI shortcode lost its question form.' );
$assert( str_contains( $semantic_ask_ai_markup, 'data-ebd-semantic-submit' ), 'The semantic Ask AI shortcode lost its submit control.' );

/* Check the installed pages independently of their menu placement or parent. */
$search_page_urls = array();
foreach ( array( 'ask_ai', 'keyword_search', 'browse_topics' ) as $page_key ) {
	$managed_id = (int) get_option( 'ehrman_discovery_page_' . $page_key, 0 );
	$assert( $managed_id > 0 && 'page' === get_post_type( $managed_id ) && 'publish' === get_post_status( $managed_id ), "Missing published search page: $page_key." );
	$permalink = get_permalink( $managed_id );
	$assert( is_string( $permalink ) && '' !== $permalink, "Missing permalink for $page_key." );
	$assert_same( $managed_id, url_to_postid( $permalink ), "The URL for $page_key does not resolve to its page. Check for conflicting WordPress routes." );
	$search_page_urls[ $page_key ] = $permalink;
}
$assert_same( 3, count( array_unique( $search_page_urls ) ), 'Search pages must have distinct permalinks.' );

/* Redirects retain the question but discard old request IDs, terms and targets. */
$original_get = $_GET;
$original_uri = $_SERVER['REQUEST_URI'] ?? null;
try {
	// The controller captures the query at construction. Use a fresh instance per request.
	$ask_url = $search_page_urls['ask_ai'];
	$_GET = array( 'ebd_question' => 'mustard seed', 'ebd_ai_request' => 'old-id', 'redirect_to' => 'https://example.invalid/', 'ebd_keyword' => array( 'Paul' ) );
	foreach ( array( 'ask-a-question', 'ask-ai-1', 'ask-ai-2', 'ask-ai-3' ) as $slug ) {
		$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/' . $slug . '/' ), PHP_URL_PATH );
		$assert_same( add_query_arg( 'ebd_question', 'mustard%20seed', $ask_url ), ( new Page_Controller() )->retired_ask_ai_target(), 'Retired URL did not redirect safely.' );
	}
	foreach ( $search_page_urls as $url ) {
		$_SERVER['REQUEST_URI'] = wp_parse_url( $url, PHP_URL_PATH );
		$controller = new Page_Controller();
		$assert_same( '', $controller->retired_ask_ai_target(), 'A current search page would redirect to Ask AI.' );
		$assert_same( '', $controller->retired_browse_target(), 'A current search page would redirect to Browse Topics.' );
	}
	$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/ask-ai-2/' ), PHP_URL_PATH );
	$_GET                  = array( 'ebd_question' => 'mustard & faith? #meaning' );
	$assert_same( add_query_arg( 'ebd_question', 'mustard%20%26%20faith%3F%20%23meaning', $ask_url ), ( new Page_Controller() )->retired_ask_ai_target(), 'Question punctuation was not URL-encoded.' );
	$_GET                  = array( 'ebd_question' => array( 'invalid' ) );
	$assert_same( $ask_url, ( new Page_Controller() )->retired_ask_ai_target(), 'Malformed question was preserved in a redirect.' );
	$_GET = array( 'ebd_category' => 'historical-jesus', 'redirect_to' => 'https://example.invalid/' );
	foreach ( array( 'browse-topics-1', 'browse-topics-2' ) as $slug ) {
		$_SERVER['REQUEST_URI'] = wp_parse_url( home_url( '/' . $slug . '/' ), PHP_URL_PATH );
		$assert_same( add_query_arg( 'ebd_category', 'historical-jesus', $search_page_urls['browse_topics'] ), ( new Page_Controller() )->retired_browse_target(), 'Retired browse URL did not preserve the category safely.' );
	}
} finally {
	$_GET = $original_get;
	if ( null === $original_uri ) {
		unset( $_SERVER['REQUEST_URI'] );
	} else {
		$_SERVER['REQUEST_URI'] = $original_uri;
	}
}

/* Verify analytics hooks and administrator filters retain their public contract. */
$assert( false !== has_action( 'admin_post_ehrman_ai_analytics_csv', array( AI_Analytics_Page::class, 'export_csv' ) ), 'The analytics CSV hook is not owned by the analytics page coordinator.' );
$assert( false !== has_action( 'admin_post_ehrman_ai_analytics_reset', array( AI_Analytics_Page::class, 'reset_test_analytics' ) ), 'The analytics reset hook is not owned by the analytics page coordinator.' );
$original_get = $_GET;
try {
	$_GET = array(
		'view'         => 'ask-ai-2',
		'feedback'     => 'invalid',
		'date_from'    => 'invalid',
		'date_to'      => '2026-09-18',
		'search'       => '<b>Paul</b>',
		'zero_results' => '1',
	);
	$analytics_filters = ( new AI_Analytics_Request() )->filters();
	$assert( ! isset( $analytics_filters['view'], $analytics_filters['interface'] ), 'Retired analytics selectors were retained.' );
	$assert( ! array_key_exists( 'feedback', $analytics_filters ), 'The retired analytics feedback filter was retained.' );
	$assert_same( '', $analytics_filters['date_from'], 'An invalid analytics start date was retained.' );
	$assert_same( '2026-09-18', $analytics_filters['date_to'], 'A valid analytics end date was discarded.' );
	$assert( ! array_key_exists( 'search', $analytics_filters ), 'The retired analytics text filter was retained.' );
	$assert_same( '1', $analytics_filters['zero_results'], 'The analytics zero-results filter was discarded.' );
} finally {
	$_GET = $original_get;
}

/* Keep the selected Ask AI pipeline free of the retired metadata-vector experiment. */
$assert( ! isset( $tables['post_metadata_embeddings'] ), 'The retired metadata-vector table returned to the active schema.' );
$assert_same( 'hybrid-1', Semantic_Search_Service::pipeline_version(), 'The selected semantic pipeline version changed.' );

/* Verify complete, missing, stale, and orphaned semantic-vector coverage. */
$semantic = new Semantic_Index_Service();
$baseline = $semantic->status();
$assert_same( 'hybrid', $baseline['strategy'], 'The selected semantic retrieval method changed.' );
$assert( ! isset( $baseline['metadata'] ), 'Retired metadata-vector status returned to the active runtime.' );
$max_id   = (int) $wpdb->get_var( "SELECT COALESCE(MAX(source_wp_id),0) FROM {$tables['external_posts']}" );
$wp_id    = max( 900000000, $max_id + 1000000 );
$title    = 'Semantic coverage regression fixture';
$summary  = 'Explains how semantic coverage distinguishes current, missing, stale, and obsolete title-and-summary vectors.';
$url      = 'https://example.test/ehrman-semantic-coverage-' . $wp_id . '/';

if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
	throw new RuntimeException( 'Could not start the semantic coverage test transaction.' );
}

try {
	$inserted = $wpdb->insert(
		$tables['external_posts'],
		array(
			'source_wp_id'   => $wp_id,
			'title'          => $title,
			'url'            => $url,
			'url_hash'       => hash( 'sha256', $url, true ),
			'author'         => 'Regression Test',
			'date_text'      => 'January 1, 2026',
			'published_at'   => '2026-01-01 12:00:00',
			'description'    => 'Exercises semantic index coverage without changing authoritative discovery data.',
			'search_summary' => $summary,
		)
	);
	$assert( false !== $inserted, 'Could not insert the semantic coverage fixture post.' );

	$missing = $semantic->status();
	$assert_same( $baseline['eligible'] + 1, $missing['eligible'], 'Missing-vector eligibility was counted incorrectly.' );
	$assert_same( $baseline['current'], $missing['current'], 'A post without a vector was counted as current.' );
	$assert_same( $baseline['missing'] + 1, $missing['missing'], 'A missing vector was not reported.' );
	$assert_same( false, $missing['ready'], 'An index with a missing vector was reported as ready.' );

	$dimensions   = Embedding_Service::dimensions();
	$content_text = 'Title: ' . $title . "\nSummary: " . $summary;
	$inserted     = $wpdb->insert(
		$tables['post_embeddings'],
		array(
			'source_wp_id'   => $wp_id,
			'content_hash'   => hash( 'sha256', $content_text ),
			'model'          => Embedding_Service::model_id(),
			'dimensions'     => $dimensions,
			'embedding'      => str_repeat( pack( 'g', 0.0 ), $dimensions ),
			'embedding_norm' => 1,
			'updated_at'     => current_time( 'mysql', true ),
		)
	);
	$assert( false !== $inserted, 'Could not insert the current semantic vector fixture.' );

	$current = $semantic->status();
	$assert_same( $baseline['current'] + 1, $current['current'], 'A valid vector was not counted as current.' );
	$assert_same( $baseline['missing'], $current['missing'], 'The valid vector remained marked missing.' );
	$assert_same( $baseline['stale'], $current['stale'], 'The valid vector was marked stale.' );
	$assert_same( $baseline['ready'], $current['ready'], 'Adding a current vector changed readiness unexpectedly.' );

	$wpdb->update(
		$tables['post_embeddings'],
		array( 'content_hash' => str_repeat( '0', 64 ) ),
		array( 'source_wp_id' => $wp_id )
	);
	$stale = $semantic->status();
	$assert_same( $baseline['current'], $stale['current'], 'A stale vector was counted as current.' );
	$assert_same( $baseline['stale'] + 1, $stale['stale'], 'A stale vector was not reported.' );
	$assert_same( false, $stale['ready'], 'An index with a stale vector was reported as ready.' );

	$wpdb->delete( $tables['external_posts'], array( 'source_wp_id' => $wp_id ) );
	$obsolete = $semantic->status();
	$assert_same( $baseline['eligible'], $obsolete['eligible'], 'Deleting the fixture post did not restore eligibility.' );
	$assert_same( $baseline['obsolete'] + 1, $obsolete['obsolete'], 'An orphaned vector was not reported as obsolete.' );
	$assert_same( $baseline['ready'], $obsolete['ready'], 'An obsolete vector incorrectly affected readiness.' );
} finally {
	$wpdb->query( 'ROLLBACK' );
}

$restored = $semantic->status();
foreach ( array( 'eligible', 'indexed', 'stored', 'current', 'missing', 'stale', 'obsolete', 'ready' ) as $field ) {
	$assert_same( $baseline[ $field ], $restored[ $field ], "Semantic coverage rollback did not restore {$field}." );
}

/* Verify portable vector export, restoration, and repeat-import idempotence. */
$assert( $restored['ready'], 'The portable-vector regression requires a complete semantic index.' );
$transfer             = new Embedding_Index_Transfer();
$package_file         = get_temp_dir() . 'ehrman-post-embeddings-regression-' . wp_generate_uuid4() . '.jsonl.gz';
$invalid_package_file = get_temp_dir() . 'ehrman-post-embeddings-invalid-' . wp_generate_uuid4() . '.jsonl.gz';
$fixture              = Database::associative_row(
	$wpdb->get_row( "SELECT * FROM {$tables['post_embeddings']} ORDER BY source_wp_id LIMIT 1", ARRAY_A )
);
$assert( null !== $fixture, 'The portable-vector regression could not select a vector fixture.' );

try {
	$exported = $transfer->export( $package_file );
	$assert_same( $restored['eligible'], $exported['count'], 'The vector export did not include every eligible post.' );
	$assert( $exported['bytes'] > 0 && is_file( $package_file ), 'The vector export did not create a nonempty package.' );

	$fixture_wp_id = Database::integer( $fixture['source_wp_id'] ?? null );
	$deleted       = $wpdb->delete( $tables['post_embeddings'], array( 'source_wp_id' => $fixture_wp_id ), array( '%d' ) );
	$assert_same( 1, $deleted, 'The vector fixture could not be removed before import.' );

	$imported = $transfer->import( $package_file );
	$assert_same( $restored['eligible'], $imported['records'], 'The vector importer validated an unexpected record count.' );
	$assert_same( 1, $imported['imported'], 'The vector importer did not restore the missing fixture.' );
	$assert_same( $restored['eligible'] - 1, $imported['skipped'], 'The vector importer did not skip unchanged records.' );
	$assert_same( 0, $imported['missing'], 'The complete vector package reported missing records.' );
	$assert_same( 0, $imported['rejected'], 'The valid vector package reported rejected records.' );

	$repeat = $transfer->import( $package_file );
	$assert_same( 0, $repeat['imported'], 'Repeat vector import was not idempotent.' );
	$assert_same( $restored['eligible'], $repeat['skipped'], 'Repeat vector import did not skip every unchanged record.' );

	$round_trip = $semantic->status();
	foreach ( array( 'eligible', 'indexed', 'stored', 'current', 'missing', 'stale', 'obsolete', 'ready' ) as $field ) {
		$assert_same( $restored[ $field ], $round_trip[ $field ], "Vector round trip changed semantic status field {$field}." );
	}

	$invalid_handle = gzopen( $invalid_package_file, 'wb9' );
	$assert( false !== $invalid_handle, 'The invalid vector-package fixture could not be opened.' );
	$invalid_header = wp_json_encode(
		array(
			'format'       => 'ehrman-post-embeddings',
			'version'      => 1,
			'contentBasis' => 'title-summary-v1',
			'model'        => Embedding_Service::model_id(),
			'dimensions'   => Embedding_Service::dimensions() + 1,
			'count'        => 1,
			'createdAt'    => gmdate( 'c' ),
		)
	);
	$assert( is_string( $invalid_header ) && false !== gzwrite( $invalid_handle, $invalid_header . "\n" ), 'The invalid vector-package fixture could not be written.' );
	gzclose( $invalid_handle );
	$rejected = false;
	try {
		$transfer->import( $invalid_package_file );
	} catch ( RuntimeException $error ) {
		$rejected = str_contains( $error->getMessage(), 'dimensions' );
	}
	$assert( $rejected, 'An incompatible vector package was not rejected.' );
	$after_rejection = $semantic->status();
	foreach ( array( 'eligible', 'indexed', 'stored', 'current', 'missing', 'stale', 'obsolete', 'ready' ) as $field ) {
		$assert_same( $restored[ $field ], $after_rejection[ $field ], "Rejected package changed semantic status field {$field}." );
	}
} finally {
	if ( null !== $fixture ) {
		$wpdb->replace(
			$tables['post_embeddings'],
			array(
				'source_wp_id'   => Database::integer( $fixture['source_wp_id'] ?? null ),
				'content_hash'   => Database::text( $fixture['content_hash'] ?? null ),
				'model'          => Database::text( $fixture['model'] ?? null ),
				'dimensions'     => Database::integer( $fixture['dimensions'] ?? null ),
				'embedding'      => Database::text( $fixture['embedding'] ?? null ),
				'embedding_norm' => Database::text( $fixture['embedding_norm'] ?? null ),
				'updated_at'     => Database::text( $fixture['updated_at'] ?? null ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}
	if ( is_file( $package_file ) ) {
		unlink( $package_file );
	}
	if ( is_file( $invalid_package_file ) ) {
		unlink( $invalid_package_file );
	}
}

/* Verify vocabulary reads and approval with a pending vector when the API key is absent. */
$review_user = get_current_user_id();
wp_set_current_user( (int) $status_admins[0] );
$original_source   = getenv( 'EHRMAN_DISCOVERY_POST_SOURCE' );
$original_key      = getenv( 'OPENAI_API_KEY' );
$ingestion         = new Post_Ingestion_Service();
$ingestion_store   = new Post_Ingestion_Repository();
$review_count      = $ingestion->review_count();
$taxonomy          = $ingestion->vocabulary();
$vocabulary_reader = new Post_Ingestion_Vocabulary_Reader();
$assert_same( $taxonomy, $vocabulary_reader->vocabulary(), 'The repository vocabulary differs from the dedicated reader.' );
$assert_same( $ingestion_store->vocabulary_hash( $taxonomy ), $vocabulary_reader->vocabulary_hash( $taxonomy ), 'The repository changed the vocabulary hash.' );
$assert_same( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['topics']}" ), count( $taxonomy['topics'] ), 'The vocabulary reader omitted topics.' );
$assert_same( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['keywords']}" ), count( $taxonomy['keywords'] ), 'The vocabulary reader omitted keywords.' );
$topic             = null;
foreach ( $taxonomy['topics'] as $candidate ) {
	if ( 'Ignore' !== $candidate['name'] ) {
		$topic = $candidate;
		break;
	}
}
$assert( is_array( $topic ), 'The ingestion regression test requires at least one non-Ignore topic.' );

$ingestion_wp_id = $wp_id + 1;
$ingestion_url   = 'https://example.test/ehrman-ingestion-' . $ingestion_wp_id . '/';
$proposal        = array(
	'description'          => 'Explains how a representative post exercises approval while preserving its assigned topic, summary, description, and searchable metadata for readers.',
	'searchSummary'        => 'Explains how this representative post exercises the administrator approval workflow and its database updates. Describes the selected topic, searchable summary, and associated records created during approval. Confirms that a missing ingestion API key leaves vector generation pending without undoing the approved post.',
	'topics'               => array( $topic['name'] ),
	'topicRationales'      => array(),
	'secondaryKeywords'    => array(),
	'newSecondaryKeywords' => array(),
	'status'               => 'ready',
	'reviewNotes'          => array(),
);
$validator       = new Post_Ingestion_Validator();
$valid_proposal  = $proposal;
$valid_proposal['topics'] = array( strtolower( $topic['name'] ) );
$valid_proposal['topicRationales'] = array(
	array(
		'topic'     => strtolower( $topic['name'] ),
		'rationale' => 'This is the central subject of the post.',
	),
);
$valid_proposal['reviewNotes'] = array( '  Reviewed by editor  ', 'Reviewed by editor' );
$checked_proposal = $validator->validate_proposal( $valid_proposal, $taxonomy, false, true );
$assert( ! is_wp_error( $checked_proposal ), is_wp_error( $checked_proposal ) ? $checked_proposal->get_error_message() : 'A valid proposal was rejected.' );
$assert_same( array( $topic['name'] ), $checked_proposal['topics'], 'The proposal validator did not canonicalize its topic.' );
$assert_same( $topic['name'], $checked_proposal['topicRationales'][0]['topic'], 'The proposal validator did not canonicalize its topic rationale.' );
$assert_same( 1, count( array_intersect( $checked_proposal['reviewNotes'], array( 'Reviewed by editor' ) ) ), 'The proposal validator did not deduplicate review notes.' );

$opening_verbs = EhrmanBlogDiscovery\Post_Ingestion_Proposal_Validator::house_style_opening_verbs();
$assert( count( $opening_verbs ) > 0, 'The shared opening-verb list is empty.' );
foreach ( $opening_verbs as $verb ) {
	$style_proposal = $valid_proposal;
	$style_proposal['description'] = ucfirst( $verb ) . ' how a representative post exercises approval while preserving its assigned topic, summary, description, and searchable metadata for readers.';
	$style_proposal['searchSummary'] = ucfirst( $verb ) . ' how this representative post exercises the administrator approval workflow and its database updates. Describes the selected topic and associated records. Confirms that approval precedes vector generation.';
	$checked_style = $validator->validate_proposal( $style_proposal, $taxonomy, false, true );
	$assert( ! is_wp_error( $checked_style ), 'The generation prompt recommends an opening verb rejected by validation: ' . $verb );
}

$held_proposal = $proposal;
$held_proposal['topics'] = array();
$held_proposal['status'] = 'held';
$held_proposal['reviewNotes'] = array( 'No existing topic fits.' );
$checked_held = $validator->validate_proposal( $held_proposal, $taxonomy, true );
$assert( ! is_wp_error( $checked_held ), is_wp_error( $checked_held ) ? $checked_held->get_error_message() : 'A documented held proposal was rejected.' );
$assert_same( 'held', $checked_held['status'], 'The held proposal lost its status.' );
$rejected_held = $validator->validate_proposal( $held_proposal, $taxonomy, false );
$assert( is_wp_error( $rejected_held ) && str_contains( $rejected_held->get_error_message(), 'cannot be approved' ), 'A held proposal was accepted for approval.' );
$held_proposal['reviewNotes'] = array();
$missing_note = $validator->validate_proposal( $held_proposal, $taxonomy, true );
$assert( is_wp_error( $missing_note ) && str_contains( $missing_note->get_error_message(), 'requires a review note' ), 'A held proposal without a review note was accepted.' );

$invalid_proposal = $proposal;
$invalid_proposal['description'] = 'Ehrman discusses this post.';
$invalid_proposal['searchSummary'] = 'Does this summary begin as a question?';
$invalid_proposal['topics'] = array( 'Not an existing topic' );
$rejected_proposal = $validator->validate_proposal( $invalid_proposal, $taxonomy, false );
$assert( is_wp_error( $rejected_proposal ), 'An invalid proposal was accepted.' );
$assert_same( 'ehrman_ingestion_invalid_proposal', $rejected_proposal->get_error_code(), 'The invalid proposal returned the wrong error code.' );
$assert( str_contains( $rejected_proposal->get_error_message(), 'Unknown topic' ), 'The unknown topic was not reported.' );
$assert( str_contains( $rejected_proposal->get_error_message(), 'Summary must open with a declarative statement, not a question.' ), 'The question-opening Summary error was not reported with the current field label.' );
$assert( ! str_contains( $rejected_proposal->get_error_message(), 'Search summary' ), 'Validation still uses the retired Search summary label.' );

foreach ( array( '' => 'Summary is required.', str_repeat( 'x', 1201 ) => 'Summary must not exceed 1,200 characters.', 'Ehrman discusses this post.' => 'Summary must begin with an approved active, present-tense verb.' ) as $summary_value => $summary_message ) {
	$summary_proposal = $valid_proposal;
	$summary_proposal['searchSummary'] = $summary_value;
	$summary_error = $validator->validate_proposal( $summary_proposal, $taxonomy, false );
	$assert( is_wp_error( $summary_error ) && str_contains( $summary_error->get_error_message(), $summary_message ), 'Summary validation no longer matches its field label or validation rule.' );
}

$form_proposal = $validator->proposal_from_input(
	array(
		'topics'             => array( $topic['name'] ),
		'secondary_keywords' => "First keyword\n\nSecond keyword",
		'review_notes'       => "First note\nSecond note",
	)
);
$assert_same( array( 'First keyword', 'Second keyword' ), $form_proposal['secondaryKeywords'], 'Proposal form keywords were not split into lines.' );
$assert_same( array( 'First note', 'Second note' ), $form_proposal['reviewNotes'], 'Proposal form notes were not split into lines.' );
$assert_same( array( 'status' => 'held' ), $validator->decode_proposal( '{"status":"held"}' ), 'Stored proposals were not decoded.' );
$assert_same( array(), $validator->decode_proposal( 'invalid-json' ), 'Malformed stored proposal JSON was not rejected.' );
$taxonomy_json    = wp_json_encode( $taxonomy );
$draft_id         = 0;
$worker_draft_id  = 0;
$approved_post_id = 0;
$assert( is_string( $taxonomy_json ), 'The ingestion regression taxonomy fixture could not be encoded.' );

try {
	putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=mysql' );
	putenv( 'OPENAI_API_KEY=' );
	$worker_draft = $ingestion_store->create_draft(
		array(
			'source_wp_id' => $ingestion_wp_id + 1000000,
			'title'        => 'Background analysis regression fixture',
			'url'          => 'https://example.test/ehrman-worker-' . $ingestion_wp_id . '/',
			'author'       => 'Regression Test',
			'date_text'    => 'January 2, 2026',
			'published_at' => '2026-01-02 12:00:00',
			'post_text'    => 'Temporary text for testing background analysis without an API key.',
		),
		$ingestion_store->vocabulary_hash( $taxonomy ),
		0
	);
	$assert( ! is_wp_error( $worker_draft ), is_wp_error( $worker_draft ) ? $worker_draft->get_error_message() : 'Could not create the background analysis fixture.' );
	$worker_draft_id = (int) $worker_draft;
	$worker_result = $ingestion->process_queued( $worker_draft_id );
	$assert( is_wp_error( $worker_result ), 'Background analysis unexpectedly continued without an ingestion API key.' );
	$assert_same( 'ehrman_ingestion_not_configured', $worker_result->get_error_code(), 'The background worker returned the wrong configuration error.' );
	$worker_state = $ingestion_store->draft( $worker_draft_id );
	$assert( is_array( $worker_state ), 'The background worker draft was not retained.' );
	$assert_same( 'error', $worker_state['status'], 'The background worker did not record the analysis error.' );
	$assert_same( 1, (int) $worker_state['analysis_attempt'], 'The background worker did not record its claimed attempt.' );
	$assert_same( null, $ingestion->process_queued( $worker_draft_id ), 'The background worker claimed the same draft twice.' );
	$created = $ingestion_store->create_draft(
		array(
			'source_wp_id' => $ingestion_wp_id,
			'title'        => 'Ingestion approval regression fixture',
			'url'          => $ingestion_url,
			'author'       => 'Regression Test',
			'date_text'    => 'January 2, 2026',
			'published_at' => '2026-01-02 12:00:00',
			'post_text'    => 'Temporary post text retained only until approval.',
		),
		hash( 'sha256', is_string( $taxonomy_json ) ? $taxonomy_json : '' ),
		0
	);
	$assert( ! is_wp_error( $created ), is_wp_error( $created ) ? $created->get_error_message() : 'Could not create the ingestion approval fixture.' );
	$draft_id = (int) $created;
	$ingestion_store->store_analysis(
		$draft_id,
		$proposal,
		array(
			'response_id'         => 'regression-analysis',
			'input_tokens'        => 10,
			'cached_input_tokens' => 0,
			'output_tokens'       => 10,
			'reasoning_tokens'    => 0,
			'estimated_cost_usd'  => 0.0,
		)
	);
	$assert_same( $review_count + 1, $ingestion->review_count(), 'A ready proposal was not counted as awaiting review.' );
	$latest_records = $ingestion->latest_for_posts( array( $ingestion_wp_id ) );
	$assert_same( $draft_id, (int) ( $latest_records[ $ingestion_wp_id ]['id'] ?? 0 ), 'The batch post-status lookup did not return the current ingestion record.' );

	putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=json' );
	$json_approval = $ingestion->approve( $draft_id, false );
	$assert( is_wp_error( $json_approval ), 'Approval modified the index while JSON was authoritative.' );
	$assert_same( 'ehrman_ingestion_json_authoritative', $json_approval->get_error_code(), 'JSON-authoritative approval returned the wrong error.' );
	$assert_same( 'Metadata approval is disabled in this environment. Contact an administrator to enable it.', $json_approval->get_error_message(), 'Approval errors expose internal data-source terminology.' );
	putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=mysql' );

	$held_revision = $ingestion->save_proposal(
		$draft_id,
		array(
			'description'    => $proposal['description'],
			'search_summary' => $proposal['searchSummary'],
			'status'         => 'held',
			'review_notes'   => 'No existing topic fits this post.',
		)
	);
	$assert( ! is_wp_error( $held_revision ), is_wp_error( $held_revision ) ? $held_revision->get_error_message() : 'A held proposal could not be saved.' );
	$assert_same( 'held', $held_revision['status'], 'The review workflow did not retain the held status.' );
	$held_approval = $ingestion->approve( $draft_id, false );
	$assert( is_wp_error( $held_approval ), 'A held proposal was approved.' );
	$assert_same( 'ehrman_ingestion_invalid_proposal', $held_approval->get_error_code(), 'Held-proposal approval returned the wrong error.' );

	$keyword_revision = $ingestion->save_proposal(
		$draft_id,
		array(
			'description'            => $proposal['description'],
			'search_summary'         => $proposal['searchSummary'],
			'topics'                 => $proposal['topics'],
			'new_secondary_keywords' => 'Regression Keyword ' . $ingestion_wp_id,
			'status'                 => 'ready',
			'review_notes'           => 'New keyword requires editorial approval.',
		)
	);
	$assert( ! is_wp_error( $keyword_revision ), is_wp_error( $keyword_revision ) ? $keyword_revision->get_error_message() : 'A proposed new keyword could not be saved.' );
	$new_keyword_approval = $ingestion->approve( $draft_id, false );
	$assert( is_wp_error( $new_keyword_approval ), 'A new keyword was approved without explicit consent.' );
	$assert_same( 'ehrman_ingestion_new_keywords', $new_keyword_approval->get_error_code(), 'New-keyword approval returned the wrong error.' );

	$ready_revision = $ingestion->save_proposal(
		$draft_id,
		array(
			'description'    => $proposal['description'],
			'search_summary' => $proposal['searchSummary'],
			'topics'         => $proposal['topics'],
			'status'         => 'ready',
		)
	);
	$assert( ! is_wp_error( $ready_revision ), is_wp_error( $ready_revision ) ? $ready_revision->get_error_message() : 'The ready proposal could not be restored.' );
	$assert_same( 'ready', $ready_revision['status'], 'The restored proposal was not ready.' );
	$wpdb->update( $tables['ingestion_drafts'], array( 'taxonomy_version' => str_repeat( '0', 64 ) ), array( 'id' => $draft_id ) );
	$changed_taxonomy_approval = $ingestion->approve( $draft_id, false );
	$assert( is_wp_error( $changed_taxonomy_approval ), 'Approval ignored a changed vocabulary hash.' );
	$assert_same( 'ehrman_ingestion_taxonomy_changed', $changed_taxonomy_approval->get_error_code(), 'Changed-vocabulary approval returned the wrong error.' );
	$assert( str_contains( $changed_taxonomy_approval->get_error_message(), 'Use Regenerate Metadata before approval.' ), 'Changed-vocabulary guidance does not name the current action.' );
	$wpdb->update( $tables['ingestion_drafts'], array( 'taxonomy_version' => $ingestion_store->vocabulary_hash( $taxonomy ) ), array( 'id' => $draft_id ) );
	$assert_same( $review_count + 1, $ingestion->review_count(), 'Review and approval guardrails changed the pending-review count.' );

	$approved = $ingestion->approve( $draft_id, false );
	$assert( ! is_wp_error( $approved ), is_wp_error( $approved ) ? $approved->get_error_message() : 'Ingestion approval failed.' );
	$assert_same( 'approved', $approved['status'], 'The ingestion draft was not marked approved.' );
	$assert_same( 'pending', $approved['embedding_status'], 'A missing ingestion API key did not leave the vector pending.' );
	$assert( str_contains( $approved['embedding_error'], 'API key' ), 'The pending vector did not retain a useful configuration error.' );
	$approved_post_id = (int) $approved['approved_post_id'];
	$assert( $approved_post_id > 0, 'The approved post identifier was not retained.' );
	$assert_same( 1, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['post_topics']} WHERE post_id=%d", $approved_post_id ) ), 'The approved topic relationship was not created.' );
	$assert_same( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['post_embeddings']} WHERE source_wp_id=%d", $ingestion_wp_id ) ), 'A vector row was created without an API key.' );
	$assert_same( $review_count, $ingestion->review_count(), 'An approved proposal remained in the awaiting-review count.' );

	/* Sharing credentials must not put ingestion-vector costs in reader analytics. */
	$reader_usage_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['ai_usage']} WHERE purpose NOT IN ('metadata_generation','post_embedding')" );
	$embedding_calls = 0;
	$mock_embedding = static function ( $preempt, $args, $url ) use ( &$embedding_calls, $assert_same ) {
		++$embedding_calls;
		$assert_same( 'https://api.openai.com/v1/embeddings', $url, 'Ingestion retry called an unexpected endpoint.' );
		$assert_same( 'Bearer shared-ingestion-regression-key', $args['headers']['Authorization'], 'Ingestion embedding did not use the shared key.' );
		return array(
			'response' => array( 'code' => 200 ),
			'body' => wp_json_encode( array(
				'model' => Embedding_Service::model_id(),
				'data' => array( array( 'index' => 0, 'embedding' => array_fill( 0, Embedding_Service::dimensions(), 0.1 ) ) ),
				'usage' => array( 'prompt_tokens' => 50, 'total_tokens' => 50 ),
			) ),
		);
	};
	putenv( 'OPENAI_API_KEY=shared-ingestion-regression-key' );
	add_filter( 'pre_http_request', $mock_embedding, 10, 3 );
	try {
		$assert_same( 'shared-ingestion-regression-key', AI_Settings::api_key(), 'Search did not share the ingestion key.' );
		$retry = $ingestion->retry_embedding( $draft_id );
		$assert( ! is_wp_error( $retry ), 'The mocked ingestion-vector retry failed.' );
		$assert_same( 'complete', $retry['embedding_status'], 'The ingestion vector was not completed.' );
		$assert_same( 50, (int) $retry['embedding_input_tokens'], 'Ingestion did not retain vector usage.' );
		$assert( (float) $retry['embedding_estimated_cost_usd'] > 0, 'Ingestion did not retain vector cost.' );
		$assert_same( 1, $embedding_calls, 'The ingestion retry did not make exactly one mocked call.' );
		$assert_same( $reader_usage_before, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['ai_usage']} WHERE purpose NOT IN ('metadata_generation','post_embedding')" ), 'Ingestion vector usage leaked into reader analytics.' );
	} finally {
		remove_filter( 'pre_http_request', $mock_embedding, 10 );
	}
} finally {
	if ( $approved_post_id > 0 ) {
		$wpdb->delete( $tables['post_search_terms'], array( 'post_id' => $approved_post_id ) );
		$wpdb->delete( $tables['post_keywords'], array( 'post_id' => $approved_post_id ) );
		$wpdb->delete( $tables['post_topics'], array( 'post_id' => $approved_post_id ) );
	}
	$wpdb->delete( $tables['post_embeddings'], array( 'source_wp_id' => $ingestion_wp_id ) );
	$wpdb->delete( $tables['external_posts'], array( 'source_wp_id' => $ingestion_wp_id ) );
	$wpdb->delete( $tables['ai_usage'], array( 'post_id' => $ingestion_wp_id ) );
	if ( $draft_id > 0 ) {
		$wpdb->delete( $tables['ingestion_drafts'], array( 'id' => $draft_id ) );
	}
	if ( $worker_draft_id > 0 ) {
		$wpdb->delete( $tables['ingestion_drafts'], array( 'id' => $worker_draft_id ) );
	}
	false === $original_source ? putenv( 'EHRMAN_DISCOVERY_POST_SOURCE' ) : putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=' . $original_source );
	false === $original_key ? putenv( 'OPENAI_API_KEY' ) : putenv( 'OPENAI_API_KEY=' . $original_key );
}

wp_set_current_user( $review_user );
/* Verify the post-editor bridge is permission-protected and exposes safe workflow state. */
$editor_user_id  = 0;
$editor_post_id  = 0;
$editor_draft_id = 0;
$previous_user   = get_current_user_id();
$editor_key      = getenv( 'OPENAI_API_KEY' );
try {
	$created_user = wp_insert_user(
		array(
			'user_login' => 'ehrman_ingestion_editor_' . strtolower( wp_generate_password( 8, false, false ) ),
			'user_pass'  => wp_generate_password( 24, true, true ),
			'user_email' => 'ingestion-editor-' . wp_generate_uuid4() . '@example.test',
			'role'       => 'administrator',
		)
	);
	$assert( ! is_wp_error( $created_user ), is_wp_error( $created_user ) ? $created_user->get_error_message() : 'Could not create the ingestion editor user.' );
	$editor_user_id = is_wp_error( $created_user ) ? 0 : (int) $created_user;
	wp_set_current_user( $editor_user_id );
	$created_post = wp_insert_post(
		array(
			'post_title'   => 'Editor ingestion regression fixture',
			'meta_input'   => array( '_ehrman_metadata_mode' => 'manual' ),
			'post_content' => "<!-- wp:paragraph -->\r\n<p>Explains how the saved WordPress post supplies complete text to the protected search-metadata workflow.\r\nKeeps Windows line endings from the editor.</p>\r\n<!-- /wp:paragraph -->",
			'post_status'  => 'publish',
			'post_type'    => 'post',
			'post_author'  => (int) $editor_user_id,
		),
		true
	);
	$assert( ! is_wp_error( $created_post ), is_wp_error( $created_post ) ? $created_post->get_error_message() : 'Could not create the ingestion editor post.' );
	$editor_post_id = is_wp_error( $created_post ) ? 0 : (int) $created_post;
	require __DIR__ . '/post-ingestion-editor-tests.php';

	$editor_request = new WP_REST_Request( 'GET' );
	$editor_request->set_param( 'post_id', (int) $editor_post_id );
	$assert_same( true, Post_Ingestion_REST_Controller::permission( $editor_request ), 'An administrator could not access the post ingestion editor endpoint.' );

	// Exercise manual generation, approval, revisions and vector retry as the post's Author.
	( new WP_User( $editor_user_id ) )->set_role( 'author' );
	wp_set_current_user( 0 ); wp_set_current_user( $editor_user_id );
	$assert_same( true, Post_Ingestion_REST_Controller::permission( $editor_request ), 'Author cannot access their own post.' );

	putenv( 'OPENAI_API_KEY=' );
	$unconfigured = Post_Ingestion_REST_Controller::analyze( $editor_request );
	$assert( is_wp_error( $unconfigured ), 'Editor analysis unexpectedly called the API without an ingestion key.' );
	$assert_same( 'ehrman_ingestion_not_configured', $unconfigured->get_error_code(), 'The editor did not build valid ingestion input from the saved post.' );

	putenv( 'OPENAI_API_KEY=regression-placeholder-key' );
	$editor_taxonomy      = $ingestion_store->vocabulary();
	$editor_taxonomy_json = wp_json_encode( $editor_taxonomy );
	$assert( is_string( $editor_taxonomy_json ), 'The editor-ingestion taxonomy fixture could not be encoded.' );
	$generation_calls = 0;
	$generation_fail = true;
	$generated_proposal = $proposal;
	$generated_proposal['topicRationales'] = array( array( 'topic' => $proposal['topics'][0], 'rationale' => 'This subject is central throughout the complete post.' ) );
	$mock_generation = static function ( $preempt, $args, $url ) use ( &$generation_calls, &$generation_fail, $generated_proposal, $opening_verbs, $assert, $assert_same ) {
		++$generation_calls;
		$assert_same( 'https://api.openai.com/v1/responses', $url, 'Generation unexpectedly requested a vector before approval.' );
		$sent = json_decode( $args['body'], true );
		$assert( str_contains( $sent['instructions'], 'The first word of both description and searchSummary must be one of these exact approved verbs' ), 'The prompt omits the required opening-word rule.' );
		$assert( str_contains( $sent['instructions'], implode( ', ', $opening_verbs ) ), 'The prompt and validator do not share the same allowed opening verbs.' );
		$assert( str_starts_with( $sent['prompt_cache_key'], 'ehrman-ingestion-v' . EhrmanBlogDiscovery\Post_Ingestion_Settings::prompt_version() . '-' ), 'The request does not use the configured prompt version.' );
		if ( $generation_fail ) return new WP_Error( 'test_timeout', 'Simulated request timeout.' );
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array(
			'id' => 'foreground-regression', 'status' => 'completed', 'output_text' => wp_json_encode( $generated_proposal ),
			'usage' => array( 'input_tokens' => 10, 'output_tokens' => 10 ),
		) ) );
	};
	add_filter( 'pre_http_request', $mock_generation, 10, 3 );
	try {
		$failed = Post_Ingestion_REST_Controller::analyze( $editor_request );
		$assert( is_wp_error( $failed ), 'A failed foreground request appeared successful.' );
		$assert_same( 'ehrman_ingestion_unavailable', $failed->get_error_code(), 'Timeout response changed.' );
		$failed_draft = $ingestion->latest_for_post( $editor_post_id );
		$editor_draft_id = (int) $failed_draft['id'];
		$assert_same( 'error', $failed_draft['status'], 'Timeout did not leave a retryable record.' );
		$generation_fail = false;
		$completed = Post_Ingestion_REST_Controller::reanalyze( $editor_request );
		$assert( $completed instanceof WP_REST_Response, is_wp_error( $completed ) ? $completed->get_error_message() : 'Generation failed.' );
		$assert_same( 200, $completed->get_status(), 'Generation returned before completion.' );
		$assert_same( 'ready', $completed->get_data()['draft']['status'], 'Finished metadata was not returned for approval.' );
		$pending = json_decode( $ingestion_store->draft( $editor_draft_id )['proposal_json'], true );
		$assert_same( Post_Ingestion_Vocabulary_Reader::selection_versions( $generated_proposal, $editor_taxonomy ), $pending['_termVersions'] ?? null, 'Analysis did not preserve the selected definitions.' );
		$assert( ! isset( $completed->get_data()['draft']['_termVersions'] ), 'Internal term versions leaked into the editor response.' );
		$assert_same( false, $completed->get_data()['draft']['analysisActive'], 'Finished metadata still appears active.' );
		$assert_same( 'not_requested', $completed->get_data()['draft']['embeddingStatus'], 'Vector ran before approval.' );
		$assert_same( 2, $generation_calls, 'Unexpected generation requests.' );
		$assert_same( false, wp_next_scheduled( 'ehrman_ingestion_process_draft', array( $editor_draft_id ) ), 'Foreground generation scheduled background work.' );
	} finally {
		remove_filter( 'pre_http_request', $mock_generation, 10 );
	}
	// Preserve coverage of legacy leases and stale-worker fencing.
	$wpdb->update( $tables['ingestion_drafts'], array( 'status' => 'queued', 'analysis_attempt' => 0 ), array( 'id' => $editor_draft_id ) );
	$recovered_response = Post_Ingestion_REST_Controller::status( $editor_request );
	$assert( $recovered_response instanceof WP_REST_Response, 'The status endpoint did not return a response.' );
	$assert_same( false, wp_next_scheduled( 'ehrman_ingestion_process_draft', array( $editor_draft_id ) ), 'Reading status scheduled background work.' );
	$assert_same( 'no-store', $recovered_response->get_headers()['Cache-Control'] ?? '', 'The editor workflow response may be cached.' );
	$duplicate_pending = $ingestion->analyze(
		array(
			'source_wp_id' => (int) $editor_post_id,
			'title'        => 'Editor ingestion regression fixture',
			'url'          => (string) get_permalink( (int) $editor_post_id ),
			'author'       => 'Regression Test',
			'date'         => '2026-09-17',
			'post_text'    => 'A second ingestion submission for the same saved WordPress post must not create another background AI request.',
		),
		(int) $editor_user_id
	);
	$assert( is_wp_error( $duplicate_pending ), 'A duplicate pending workflow was accepted for the same WordPress post.' );
	$assert_same( 'ehrman_ingestion_duplicate', $duplicate_pending->get_error_code(), 'The duplicate pending workflow returned the wrong error.' );
	Post_Ingestion_Queue::cancel( $editor_draft_id );

	$first_attempt = $ingestion_store->claim_analysis( $editor_draft_id );
	$assert_same( 1, $first_attempt, 'The first background worker could not claim the queued ingestion draft.' );
	$assert_same( 0, $ingestion_store->claim_analysis( $editor_draft_id ), 'A second background worker claimed the same analysis attempt.' );
	$active_draft = $ingestion_store->draft( $editor_draft_id );
	$assert( is_array( $active_draft ), 'The active ingestion draft could not be reloaded.' );
	$assert_same( false, Post_Ingestion_Service::analysis_is_stale( $active_draft ), 'A newly claimed analysis was marked stale.' );
	$wpdb->update(
		$tables['ingestion_drafts'],
		array( 'analysis_started_at' => gmdate( 'Y-m-d H:i:s', time() - ( 11 * MINUTE_IN_SECONDS ) ) ),
		array( 'id' => $editor_draft_id ),
		array( '%s' ),
		array( '%d' )
	);
	$stalled_draft = $ingestion_store->draft( $editor_draft_id );
	$assert( is_array( $stalled_draft ), 'The stalled ingestion draft could not be reloaded.' );
	$assert_same( true, Post_Ingestion_Service::analysis_is_stale( $stalled_draft ), 'An analysis beyond the recovery threshold was not marked stale.' );
	$assert(
		$ingestion_store->queue_analysis( $editor_draft_id, hash( 'sha256', is_string( $editor_taxonomy_json ) ? $editor_taxonomy_json : '' ) ),
		'The stalled ingestion draft could not be queued for a fresh attempt.'
	);
	$second_attempt = $ingestion_store->claim_analysis( $editor_draft_id );
	$assert_same( 2, $second_attempt, 'The retried worker did not receive a new analysis attempt number.' );
	$metrics = array(
		'response_id'         => 'editor-regression-analysis',
		'input_tokens'        => 10,
		'cached_input_tokens' => 0,
		'output_tokens'       => 10,
		'reasoning_tokens'    => 0,
		'estimated_cost_usd'  => 0.0,
	);
	$assert_same(
		false,
		$ingestion_store->store_analysis( $editor_draft_id, $proposal, $metrics, null, $first_attempt ),
		'A stale worker overwrote the newer analysis attempt.'
	);
	$assert_same(
		true,
		$ingestion_store->store_analysis( $editor_draft_id, $proposal, $metrics, null, $second_attempt ),
		'The current analysis attempt could not store its result.'
	);
	/* Confirm legacy callers can still store validated analysis without a worker lease. */
	$ingestion_store->store_analysis(
		$editor_draft_id,
		$proposal,
		$metrics
	);
	$editor_response = Post_Ingestion_REST_Controller::status( $editor_request );
	$assert( $editor_response instanceof WP_REST_Response, 'The editor status endpoint did not return a REST response.' );
	$editor_data = $editor_response->get_data();
	$assert( is_array( $editor_data ) && is_array( $editor_data['draft'] ?? null ), 'The editor status response omitted the ingestion draft.' );
	$assert_same( $editor_draft_id, (int) $editor_data['draft']['id'], 'The editor status response selected the wrong ingestion draft.' );
	$assert_same( 'ready', $editor_data['draft']['status'], 'The editor status response changed the proposal state.' );
	$assert( ! array_key_exists( 'post_text', $editor_data['draft'] ), 'The editor status response exposed retained full post text.' );
	$original_content = (string) get_post_field( 'post_content', $editor_post_id );
	$updated_post     = wp_update_post(
		array(
			'ID'           => $editor_post_id,
			'post_content' => $original_content . '<!-- wp:paragraph --><p>This saved change must require a fresh search-metadata review.</p><!-- /wp:paragraph -->',
		),
		true
	);
	$assert( ! is_wp_error( $updated_post ), is_wp_error( $updated_post ) ? $updated_post->get_error_message() : 'Could not update the ingestion editor fixture.' );
	$changed_response = Post_Ingestion_REST_Controller::status( $editor_request );
	$changed_data     = $changed_response instanceof WP_REST_Response ? $changed_response->get_data() : array();
	$assert_same( true, is_array( $changed_data ) ? ( $changed_data['sourceChanged'] ?? false ) : false, 'A saved post-content change did not require reanalysis.' );
	$changed_approval = rest_get_server()->dispatch( new WP_REST_Request( 'POST', '/ehrman-discovery/v1/ingestion/post/' . $editor_post_id . '/approve' ) );
	$assert_same( 409, $changed_approval->get_status(), 'Changed post content was not blocked before approval.' );
	$assert_same( 'ehrman_ingestion_source_changed', $changed_approval->get_data()['code'], 'Changed-source approval error changed.' );
	$assert( str_contains( $changed_approval->get_data()['message'], 'Use Regenerate Metadata before approval.' ), 'Changed-source guidance does not name the current action.' );
	wp_update_post( array( 'ID' => $editor_post_id, 'post_content' => $original_content ) );
	require __DIR__ . '/post-ingestion-editor-review-tests.php';

	wp_set_current_user( 0 );
	$denied = Post_Ingestion_REST_Controller::permission( $editor_request );
	$assert( is_wp_error( $denied ) && 'ehrman_ingestion_forbidden' === $denied->get_error_code(), 'The editor endpoint allowed an unauthenticated request.' );
} finally {
	wp_set_current_user( $previous_user );
	if ( $editor_draft_id > 0 ) {
		$wpdb->delete( $tables['ingestion_drafts'], array( 'id' => $editor_draft_id ) );
	}
	if ( $editor_post_id > 0 ) {
		$wpdb->delete( $tables['ai_usage'], array( 'post_id' => $editor_post_id ) );
		wp_delete_post( $editor_post_id, true );
	}
	if ( $editor_user_id > 0 ) {
		wp_delete_user( $editor_user_id );
	}
	false === $editor_key ? putenv( 'OPENAI_API_KEY' ) : putenv( 'OPENAI_API_KEY=' . $editor_key );
}

/* Verify direct candidate review retains the original cache key and result contract. */
$review_question   = 'Which candidate best addresses the question?';
$review_model      = 'review-test-model';
$review_request_id = '00000000-0000-4000-8000-000000000042';
$review_posts      = array(
	array(
		'id'             => 'review-post-1',
		'title'          => 'First Candidate',
		'search_summary' => 'Directly addresses the test question.',
	),
	array(
		'id'             => 'review-post-2',
		'title'          => 'Second Candidate',
		'search_summary' => '',
		'description'    => 'Provides useful related context.',
	),
);
$review_candidates = array(
	array(
		'id'      => 'review-post-1',
		'title'   => 'First Candidate',
		'summary' => 'Directly addresses the test question.',
	),
	array(
		'id'      => 'review-post-2',
		'title'   => 'Second Candidate',
		'summary' => 'Provides useful related context.',
	),
);
$review_cache_key = EhrmanBlogDiscovery\AI_Search_Cache::review_key( $review_question, (string) wp_json_encode( $review_candidates ), $review_model );
set_transient(
	$review_cache_key,
	array(
		'post_ids'   => array( 'review-post-1', 'review-post-2' ),
		'post_tiers' => array(
			'review-post-1' => 'direct',
			'review-post-2' => 'related',
			'unknown-post'  => 'background',
		),
	),
	MINUTE_IN_SECONDS
);
try {
	$reviewer    = new AI_Candidate_Reviewer( 'test-api-key', $review_model );
	$review      = $reviewer->review( $review_question, $review_posts, $review_request_id );
	$assert( ! is_wp_error( $review ), is_wp_error( $review ) ? $review->get_error_message() : 'Candidate review returned an unexpected error.' );
	$assert_same( array( 'review-post-1', 'review-post-2' ), $review['post_ids'], 'Candidate review changed cached post ordering.' );
	$assert_same( array( 'review-post-1' => 'direct', 'review-post-2' => 'related' ), $review['post_tiers'], 'Candidate review changed cached relevance tiers.' );
	$assert_same( 2, $review['candidate_count'], 'Candidate review returned the wrong candidate count.' );
	$assert_same( true, $review['cache_hit'], 'Candidate review did not report its WordPress cache hit.' );
} finally {
	delete_transient( $review_cache_key );
	$wpdb->delete( $tables['ai_usage'], array( 'request_id' => $review_request_id ) );
}

/* Verify total and average analytics costs include initial and refinement calls. */
$analytics = ( new AI_Analytics_Report() )->summary(
	array(
		array(
			'request_id'         => 'request-1',
			'estimated_cost_usd' => '0.10',
			'cache_hit'          => 0,
			'input_tokens'       => 100,
			'output_tokens'      => 20,
			'total_tokens'       => 120,
			'result_recorded'    => 1,
			'result_count'       => 10,
		),
		array(
			'request_id'         => 'request-2',
			'estimated_cost_usd' => '0.00',
			'cache_hit'          => 1,
			'input_tokens'       => 0,
			'output_tokens'      => 0,
			'total_tokens'       => 0,
			'result_recorded'    => 1,
			'result_count'       => 5,
		),
	),
	array(
		array(
			'request_id'         => 'request-1',
			'estimated_cost_usd' => '0.20',
			'cache_hit'          => 0,
			'input_tokens'       => 200,
			'output_tokens'      => 40,
			'total_tokens'       => 240,
		),
	)
);

$assert( abs( $analytics['initial_cost'] - 0.10 ) < 0.000001, 'Initial analytics cost was calculated incorrectly.' );
$assert( abs( $analytics['refinement_cost'] - 0.20 ) < 0.000001, 'Refinement analytics cost was calculated incorrectly.' );
$assert( abs( $analytics['total_cost'] - 0.30 ) < 0.000001, 'Total analytics cost did not include both calls.' );
$assert( abs( $analytics['average_question'] - 0.15 ) < 0.000001, 'Average question cost was calculated incorrectly.' );
$assert_same( 2, $analytics['uncached_stages'], 'Cached events were counted as uncached stages.' );
$assert_same( 1, $analytics['cache_hits'], 'Analytics cache hits were counted incorrectly.' );
$assert_same( 360, $analytics['total_tokens'], 'Analytics tokens were totaled incorrectly.' );

require __DIR__ . '/ask-ai-cleanup-tests.php';
// Keep history and reset tests independent of existing site data and retired text filters.
$analytics_tables = array();
try {
	foreach ( array( 'ai_requests', 'ai_refinements', 'ai_usage', 'ingestion_drafts' ) as $name ) {
		$table = $tables[ $name ];
		$schema = $wpdb->get_row( "SHOW CREATE TABLE $table", ARRAY_N );
		$assert( is_array( $schema ), "Missing test schema: $name." );
		$assert( false !== $wpdb->query( str_replace( 'CREATE TABLE', 'CREATE TEMPORARY TABLE', $schema[1] ) ), "Failed to isolate $name." );
		$analytics_tables[] = $table;
	}
	require __DIR__ . '/analytics-dashboard-tests.php';
	require __DIR__ . '/metadata-cost-tests.php';
} finally {
	foreach ( $analytics_tables as $table ) {
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS $table" );
	}
}
require __DIR__ . '/post-ingestion-page-tests.php';
require __DIR__ . '/post-ingestion-worklist-tests.php';
require __DIR__ . '/post-ingestion-lifecycle-tests.php';
require __DIR__ . '/post-ingestion-automation-tests.php';
require __DIR__ . '/search-page-tests.php';
require __DIR__ . '/browse-retirement-tests.php';
require __DIR__ . '/post-linking-tests.php';

echo "Plugin regression checks: OK\n";
