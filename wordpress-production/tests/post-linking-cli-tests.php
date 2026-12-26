<?php
/** Exercise the real WP-CLI reporting paths before the isolated import tests. */

use EhrmanBlogDiscovery\Database;
use EhrmanBlogDiscovery\Post_Linker;

if (!defined('WP_CLI') || !WP_CLI || getenv('EHRMAN_INSTALLATION_TEST') !== '1'
    || wp_get_environment_type() !== 'local' || get_option('blogname') !== 'Ehrman installation verification'
    || array_sum(Database::counts()) !== 0 || !WP_HTTP_BLOCK_EXTERNAL || !DISABLE_WP_CRON) {
    throw new RuntimeException('Linking CLI tests require an empty, isolated installation-test site.');
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$run = static function (string $flags = '', int $expected = 0) use ($check): string {
    $result = WP_CLI::runcommand("ehrman-discovery link-posts --source-site=https://example.test $flags", [
        'return' => 'all', 'exit_error' => false, 'launch' => true,
    ]);
    $check($result->return_code === $expected, "Unexpected link-posts exit code: {$result->stderr}");
    return $result->stdout . $result->stderr;
};
$fingerprint = static function (string $output) use ($check): string {
    $check(1 === preg_match('/Preview fingerprint: ([a-f0-9]{64})/', $output, $matches), 'Missing preview fingerprint.');
    return $matches[1];
};
$wpdb = Database::client();
$tables = Database::tables();
$ids = [];
$mode = get_option('ehrman_ingestion_default_mode', false);
try {
    $check(str_contains($run(), 'No imported posts found'), 'An empty index looked ready to link.');
    update_option('ehrman_ingestion_default_mode', 'manual');
    foreach (['Ready fixture', 'Mismatch fixture'] as $title) {
        $id = wp_insert_post(['post_title' => $title, 'post_type' => 'post', 'post_status' => 'publish'], true);
        $check(is_int($id) && $id > 0, 'Could not create the native fixture.');
        $ids[] = $id;
        $url = 'https://example.test' . substr(get_permalink($id), strlen(untrailingslashit(home_url())));
        $check(false !== $wpdb->insert($tables['external_posts'], [
            'source_wp_id' => $id, 'title' => $title, 'url' => $url, 'url_hash' => hash('sha256', $url, true),
            'author' => 'Test', 'date_text' => 'January 1, 2026', 'published_at' => '2026-01-01 00:00:00',
            'description' => 'Linking test.', 'search_summary' => 'Checks the CLI report.',
        ]), 'Could not create the imported fixture.');
    }
    wp_update_post(['ID' => $ids[1], 'post_title' => 'Different title']);
    $mixed = $run();
    $check(str_contains($mixed, 'Mismatch fixture') && str_contains($mixed, 'Article titles do not match.')
        && !str_contains($mixed, 'Ready fixture') && str_contains($mixed, 'Unresolved: 1')
        && str_contains($mixed, 'Warning:') && !str_contains($mixed, 'Success:'), 'Incorrect unresolved preview.');
    $full = $run('--show-all');
    $check(str_contains($full, 'Ready fixture') && str_contains($full, 'Mismatch fixture')
        && $fingerprint($full) === $fingerprint($mixed), 'Full preview changed the plan or omitted rows.');
    $json = json_decode($run('--format=json'), true, 512, JSON_THROW_ON_ERROR);
    $check(count($json['rows']) === 2 && !$json['applied'] && $json['ready'] === 1
        && $json['unresolved'] === 1 && $json['fingerprint'] === $fingerprint($mixed), 'JSON must retain the complete plan.');
    try {
        (new Post_Linker())->apply('https://example.test', $fingerprint($mixed), 2);
        throw new RuntimeException('A verified package accepted partial links.');
    } catch (RuntimeException $error) {
        $check(str_contains($error->getMessage(), 'No links were applied'), 'Wrong rejection: ' . $error->getMessage());
    }
    $check((int) $wpdb->get_var("SELECT COUNT(*) FROM {$tables['external_posts']} WHERE wordpress_post_id IS NOT NULL") === 0,
        'A failed full-package check wrote partial links.');

    wp_update_post(['ID' => $ids[1], 'post_title' => 'Mismatch fixture']);
    $rejected = $run('--apply --expect=' . $fingerprint($mixed), 1);
    $check(str_contains($rejected, 'changed since preview'), 'A stale fingerprint was accepted.');
    $preview = $run();
    $check(str_contains($preview, 'Total imported posts: 2') && str_contains($preview, 'Verified matches: 2')
        && !str_contains($preview, 'fixture') && str_contains($preview, 'Success:'), 'Clean preview was not concise.');
    $applied = $run('--apply --expect=' . $fingerprint($preview));
    $check(str_contains($applied, 'Newly linked: 2') && str_contains($applied, 'Already linked: 0')
        && !str_contains($applied, 'fixture') && !str_contains($applied, 'Preview fingerprint:'), 'Incorrect apply summary.');
    $verified = $run();
    $check(str_contains($verified, 'Verified matches: 0') && str_contains($verified, 'Already linked: 2')
        && str_contains($verified, 'Unresolved: 0') && str_contains($verified, 'No action needed.')
        && !str_contains($verified, 'fixture'), 'Verification did not confirm completion.');
    echo "Linking CLI: empty, unresolved, full table, JSON, stale fingerprint, clean preview, apply and verification: OK\n";
} finally {
    foreach ($ids as $id) {
        wp_delete_post($id, true);
        $wpdb->delete($tables['ingestion_drafts'], ['wordpress_post_id' => $id]);
        $wpdb->delete($tables['external_posts'], ['source_wp_id' => $id]);
    }
    false === $mode ? delete_option('ehrman_ingestion_default_mode') : update_option('ehrman_ingestion_default_mode', $mode);
}
$check(array_sum(Database::counts()) === 0, 'CLI fixture data was not cleaned up.');
