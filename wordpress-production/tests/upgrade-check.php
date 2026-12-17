<?php
/** Seed an older, isolated installation once and compare it across code replacements. */

use EhrmanBlogDiscovery\Database;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL
    || ! DISABLE_WP_CRON || '1' !== getenv( 'EHRMAN_MIGRATION_ISOLATED' )
    || 'isolated-performance-placeholder' !== getenv( 'OPENAI_API_KEY' ) || 'http://127.0.0.1' !== home_url() ) {
    throw new RuntimeException( 'Requires the temporary upgrade test environment.' );
}

$stage = $args[0];
$legacy = 'legacy' === $stage;
$wpdb = Database::client();
$tables = Database::tables();
$check = static function ( $ok, string $message ): void {
    if ( ! $ok ) {
        throw new RuntimeException( $message );
    }
};
$versions = array( 'legacy' => '0.10.15', 'previous' => '0.12.0' );
$check( EHRMAN_DISCOVERY_VERSION === ( $versions[$stage] ?? EHRMAN_DISCOVERY_VERSION ), 'Unexpected plugin version.' );
$check( get_option( 'ehrman_discovery_plugin_version' ) === EHRMAN_DISCOVERY_VERSION, 'Plugin version was not recorded.' );
$check( get_option( 'ehrman_discovery_schema_version' ) === ( $legacy ? '1.15.0' : EHRMAN_DISCOVERY_SCHEMA_VERSION ), 'Schema mismatch.' );
$check( 'complete' === get_option( 'ehrman_discovery_import_status' )['state'], 'Import not complete.' );
$settings = array(
    'ehrman_ingestion_default_mode' => 'manual',
    'ehrman_public_preview' => array( 'words' => 137, 'paragraph' => false ),
    'ehrman_public_preview_shortcodes' => array( 'format' => 'legacy', 'rule' => 913 ),
    'ehrman_organization_deletion' => 'enabled',
);
$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['external_posts']}" );
$check( $count >= 4000, 'Expected the full archive, not a sample.' );
if ( $legacy ) {
    foreach ( $settings as $key => $value ) {
        update_option( $key, $value );
    }
    // Populate the WordPress side for realistic list and visibility queries. No publication hooks
    // or ingestion jobs: titles, dates and summaries are sufficient for these read-only workloads.
    $inserted = $wpdb->query(
        "INSERT INTO {$wpdb->posts} (ID,post_author,post_date,post_date_gmt,post_modified,post_modified_gmt,
        post_title,post_content,post_name,post_status,post_type,post_excerpt,to_ping,pinged,post_content_filtered,guid)
        SELECT 1000000+id,1,published_at,published_at,published_at,published_at,title,COALESCE(search_summary,description),
        CONCAT('test-article-',id),'publish','post','','','','',url FROM {$tables['external_posts']}"
    );
    $check( $inserted === $count, 'Could not prepare the WordPress posts.' );
    $check( $count === $wpdb->query( "UPDATE {$tables['external_posts']} SET wordpress_post_id=1000000+id" ), 'Missing test links.' );
    $check( 1 === $wpdb->query( "UPDATE {$tables['topics']} SET description='Local edit for upgrade verification' ORDER BY id LIMIT 1" ), 'Missing taxonomy edit.' );
    $now = current_time( 'mysql', true );
    $check( $wpdb->insert( $tables['ingestion_drafts'], array(
        'source_wp_id' => 9000000, 'title' => 'Pending editorial review', 'author' => 'Editor',
        'url' => 'http://127.0.0.1/pending/', 'url_hash' => hash( 'sha256', 'http://127.0.0.1/pending/', true ),
        'date_text' => $now, 'published_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        'post_text' => 'Existing editorial draft.', 'created_by' => 1,
    ) ), 'Could not create editorial draft.' );
    $request_id = wp_generate_uuid4();
    $check( $wpdb->insert( $tables['ai_requests'], array(
        'request_id' => $request_id, 'created_at' => $now, 'question' => 'Who wrote Luke?',
        'selected_terms' => '[]', 'model' => 'mock', 'prompt_version' => 'test', 'request_succeeded' => 1,
    ) ), 'Could not create analytics request.' );
    $check( $wpdb->insert( $tables['ai_usage'], array(
        'request_id' => $request_id, 'created_at' => $now, 'model' => 'mock', 'input_tokens' => 127,
        'estimated_cost_usd' => '0.00012345', 'request_succeeded' => 1, 'cost_known' => 1,
    ) ), 'Could not create usage record.' );
}
foreach ( $settings as $key => $value ) {
    $check( get_option( $key ) === $value, 'Option changed: ' . $key );
}
$linked = $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['external_posts']} e JOIN {$wpdb->posts} p ON e.wordpress_post_id=p.ID AND p.post_title=e.title WHERE p.post_status='publish'" );
$check( (int) $linked === $count, 'Linked articles changed.' );

// The migration adds exactly two fields to existing drafts. Verify their defaults
// separately, and compare every original field, including binary keys.
$draft = $wpdb->get_row( "SELECT * FROM {$tables['ingestion_drafts']}", ARRAY_A );
if ( ! $legacy ) {
    $check( '' === $draft['automatic_status'] && 'manual' === $draft['approval_mode'], 'Legacy draft gained automatic processing.' );
    unset( $draft['automatic_status'], $draft['approval_mode'] );
}
$hashes = (static function () {
    ob_start();
    require '/tmp/database-fingerprint.php';
    return json_decode( ob_get_clean(), true, 512, JSON_THROW_ON_ERROR )['tables'];
})();
$check( $hashes[$tables['ingestion_drafts']]['rows'] === 1, 'Draft count changed.' );
$check( $hashes[$tables['post_embeddings']]['rows'] > 0, 'No vectors installed.' );
$checksums = array( 'import' => get_option( 'ehrman_discovery_import_status' ) );
foreach ( $tables as $name => $table ) {
    $checksums[$name] = 'ingestion_drafts' === $name ? hash( 'sha256', serialize( $draft ) ) : $hashes[$table]['sha256'];
}
$file = '/tmp/upgrade-baseline.json';
if ( $legacy ) {
    file_put_contents( $file, json_encode( $checksums, JSON_THROW_ON_ERROR ) );
} else {
    $before = json_decode( file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
    foreach ( $before as $name => $value ) {
        $check( $checksums[$name] === $value, 'Changed during upgrade: ' . $name );
    }
}
printf( "%s: plugin %s, schema %s, %d linked posts, %d vectors, %d plugin tables, %d options: OK\n",
    $stage, EHRMAN_DISCOVERY_VERSION, EHRMAN_DISCOVERY_SCHEMA_VERSION, $count,
    $hashes[$tables['post_embeddings']]['rows'], count( $tables ), count( $settings ) );
