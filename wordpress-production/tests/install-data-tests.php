<?php
/** Destructive fixture tests: ONLY an empty, disposable installation-test site. */

use EhrmanBlogDiscovery\Data_Installer;
use EhrmanBlogDiscovery\Browse_Upgrade;
use EhrmanBlogDiscovery\Database;
use EhrmanBlogDiscovery\Embedding_Service;
use EhrmanBlogDiscovery\Importer;
use EhrmanBlogDiscovery\Installation_Verifier;
use EhrmanBlogDiscovery\Semantic_Index_Service;

if (!defined('WP_CLI') || !WP_CLI || getenv('EHRMAN_INSTALLATION_TEST') !== '1'
    || !in_array(wp_get_environment_type(), ['local', 'staging', 'development'], true)
    || get_option('blogname') !== 'Ehrman installation verification'
    || array_sum(Database::counts()) !== 0) {
    throw new RuntimeException('Installation tests require an empty disposable site, the verification title and EHRMAN_INSTALLATION_TEST=1.');
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$wpdb = Database::client();
$tables = Database::tables();
$package = sys_get_temp_dir() . '/ehrman-install-fixtures-' . wp_generate_uuid4();
$directory = $package . '/ehrman-data';
mkdir($directory, 0700, true);
$manifest = ['plugin' => EHRMAN_DISCOVERY_VERSION, 'posts' => 3, 'vectors' => 1];
$release = static function (array $override = []) use ($package, $manifest): void {
    file_put_contents($package . '/release.json', json_encode(array_replace($manifest, $override), JSON_THROW_ON_ERROR));
};
$topic = ['name' => 'Test Topic', 'description' => 'A topic.', 'categories' => ['Test Category'], 'aliases' => []];
$post = ['wpId' => '900001', 'title' => 'Installation fixture', 'url' => 'https://example.test/installation-fixture/',
    'author' => 'Fixture Author', 'dateText' => 'October 1, 2026', 'description' => 'Explains fixture installation.',
    'searchSummary' => 'Explains deterministic installation and database rollback.', 'topics' => ['Test Topic'], 'secondaryKeywords' => ['Testing']];
$ignore = array_replace($post, ['wpId' => '900002', 'title' => 'Announcement', 'url' => 'https://example.test/announcement/', 'topics' => ['Ignore']]);
$no_summary = array_replace($post, ['wpId' => '900003', 'title' => 'Legacy unsummarized post', 'url' => 'https://example.test/unsummarized/']);
unset($no_summary['searchSummary']);
$documents = [
    'ehrman_post_search_index.json' => [$post, $ignore, $no_summary],
    'ehrman_post_topics.json' => ['topics' => [$topic, ['name' => 'Ignore', 'description' => 'Informational.', 'categories' => [], 'aliases' => [], 'displayInBrowser' => false]]],
    'ehrman_post_categories.json' => ['categories' => [['name' => 'Test Category', 'description' => 'A category.', 'topicOrder' => ['Test Topic']]]],
    'ehrman_post_subject_areas.json' => ['subjectAreas' => [['name' => 'Test Area One', 'description' => 'An area.', 'categories' => ['Test Category']]]],
];
$write_documents = static function (array $docs) use ($directory): void {
    foreach ($docs as $name => $data) { file_put_contents($directory . '/' . $name, json_encode($data, JSON_THROW_ON_ERROR)); }
};
$write_documents($documents);
$dimensions = Embedding_Service::dimensions();
$header = ['format' => 'ehrman-post-embeddings', 'version' => 1, 'contentBasis' => 'title-summary-v1',
    'model' => Embedding_Service::model_id(), 'dimensions' => $dimensions, 'count' => 1, 'createdAt' => gmdate('c')];
$record = ['type' => 'embedding', 'sourceWpId' => 900001,
    'contentHash' => Semantic_Index_Service::content_hash(['title' => $post['title'], 'search_summary' => $post['searchSummary']]),
    'model' => $header['model'], 'dimensions' => $dimensions,
    'embedding' => base64_encode(pack('g*', 1.0, ...array_fill(0, $dimensions - 1, 0.0))),
    'embeddingNorm' => 1.0, 'updatedAt' => '2026-10-01 00:00:00'];
$write_vectors = static function (array $lines) use ($directory): void {
    $handle = gzopen($directory . '/ehrman_post_embeddings.jsonl.gz', 'wb');
    foreach ($lines as $line) { gzwrite($handle, json_encode($line, JSON_THROW_ON_ERROR) . "\n"); }
    gzclose($handle);
};
$write_vectors([$header, $record]);
$snapshot = static function () use ($wpdb, $tables): string {
    $all = [];
    foreach ($tables as $name => $table) {
        if (!Database::table_exists($table)) { $all[$name] = null; continue; }
        $rows = $wpdb->get_results("SELECT * FROM {$table}", ARRAY_A);
        $encoded = array_map('serialize', $rows);
        sort($encoded);
        $all[$name] = $encoded;
    }
    $all['options'] = $wpdb->get_results("SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name IN ('ehrman_discovery_install_receipt','ehrman_discovery_import_checksum','ehrman_discovery_import_version','ehrman_discovery_import_status','ehrman_discovery_last_import_summary') ORDER BY option_name", ARRAY_A);
    return hash('sha256', serialize($all));
};
$expect_failure = static function (callable $work, string $message) use ($check, $snapshot): void {
    $before = $snapshot();
    try { $work(); } catch (Throwable $error) {
        $check(str_contains($error->getMessage(), $message), 'Unexpected error: ' . $error->getMessage());
        $check($snapshot() === $before, 'Failure changed data or installation bookkeeping: ' . $message);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
};
$calls = 0;
$block_http = static function () use (&$calls) { ++$calls; throw new RuntimeException('Installation must not make API calls.'); };
add_filter('pre_http_request', $block_http);
$saved_source = getenv('EHRMAN_DISCOVERY_POST_SOURCE');
putenv('EHRMAN_DISCOVERY_POST_SOURCE');
$installer = new Data_Installer();
try {
    $check(EhrmanBlogDiscovery\Post_Ingestion_Settings::database_is_authoritative(), 'A new installation must enable approval by default.');
    $info = EhrmanBlogDiscovery\Template::render('admin/plugin-information.php', ['status' => ['import_state' => 'not_imported']]);
    $check(str_contains($info, '>Not imported<'), 'The initial import state must use a readable label.');
    // Remove only the empty fixture site's plugin tables to verify schema creation by the command service.
    foreach ($tables as $table) { $wpdb->query("DROP TABLE {$table}"); }
    $empty = $snapshot();
    $validation = $installer->install($directory, false, true);
    $check(count($validation['info']) === 1 && str_contains($validation['info'][0], 'Ignore'), 'Hidden Ignore was not informational.');
    $check(count($validation['warnings']) === 1 && str_contains($validation['warnings'][0], '900003'), 'Unexpected missing summary lost its warning.');
    $notice_docs = $documents;
    $notice_docs['ehrman_post_search_index.json'][2] = array_replace($no_summary, [
        'wpId' => '3242', 'url' => 'https://ehrmanblog.org/forgery-and-counterforgery/', 'title' => 'Forgery and Counterforgery',
    ]);
    $write_documents($notice_docs);
    $known = $installer->install($directory, false, true);
    $check($known['warnings'] === [] && count($known['info']) === 2 && str_contains($known['info'][1], '3242'),
        'Expected archive exceptions should both be informational.');
    $notice_docs['ehrman_post_search_index.json'][2]['url'] = 'https://example.test/different-post/';
    $notice_docs['ehrman_post_topics.json']['topics'][] = array_replace($topic, ['name' => 'Unassigned', 'categories' => []]);
    $write_documents($notice_docs);
    $unexpected = $installer->install($directory, false, true);
    $check(count($unexpected['warnings']) === 2 && str_contains($unexpected['warnings'][0], 'Unassigned')
        && str_contains($unexpected['warnings'][1], '3242'), 'An unrelated post or topic was incorrectly treated as expected.');
    $write_documents($documents);
    $check($snapshot() === $empty, 'Validate-only created tables or changed options.');
    file_put_contents($directory . '/ehrman_post_search_index.json', '{invalid');
    $expect_failure(fn() => $installer->install($directory), 'Invalid JSON');
    $write_documents($documents);
    $bad_docs = $documents;
    $bad_docs['ehrman_post_search_index.json'][0]['topics'] = ['Missing Topic'];
    $write_documents($bad_docs);
    $expect_failure(fn() => $installer->install($directory), 'unknown topic');
    $write_documents($documents);
    foreach ([[$header, $record, $record], [$header], [$header, array_replace($record, ['contentHash' => str_repeat('0', 64)])],
        [array_replace($header, ['dimensions' => $dimensions + 1]), $record]] as $index => $lines) {
        $write_vectors($lines);
        $messages = ['Duplicate sourceWpId', 'header declares', 'stale content hash', 'dimensions do not match'];
        $expect_failure(fn() => $installer->install($directory), $messages[$index]);
    }
    $write_vectors([$header, $record]);
    $result = $installer->install($directory);
    $check(!$result['skipped'] && $result['posts'] === 3 && $result['vectors'] === 1, 'Fresh install counts incorrect.');
    $check($validation['info'] === $result['info'] && $validation['warnings'] === $result['warnings'],
        'Validation and installation classified messages differently.');
    $legacy_feedback = $wpdb->prefix . 'ehrman_ai_feedback';
    $check(!Database::table_exists($legacy_feedback), 'Fresh install created a retired feedback table.');
    $request_columns = $wpdb->get_col("SHOW COLUMNS FROM {$tables['ai_requests']}");
    $check(!in_array('feedback', $request_columns, true) && !in_array('feedback_at', $request_columns, true), 'Fresh install created retired feedback columns.');
    $check((bool) array_filter($result['warnings'], fn($warning) => str_contains($warning, '900003')), 'Missing-summary exclusion was not reported.');
    $check((new Semantic_Index_Service())->status()['ready'], 'Fresh index is not ready.');
    $baseline = $snapshot();
    $verifier = new Installation_Verifier();
    $expect_failure(fn() => $verifier->check($package), 'Cannot read release.json');
    $release(['posts' => '3']);
    $expect_failure(fn() => $verifier->check($directory), '--verify-package points to the package root, not ehrman-data');
    $expect_failure(fn() => $verifier->check($package), 'Invalid release.json');
    foreach (['posts', 'vectors'] as $field) {
        $release([$field => 4]);
        $expect_failure(fn() => $verifier->check($package), 'Package mismatch');
    }
    $release(['plugin' => 'wrong-version']);
    $check(in_array('Plugin version', $verifier->check($package)['failures'], true), 'Version mismatch passed verification.');
    $release();
    $check($verifier->check($package)['failures'] === ['Validation warnings'], 'Unexpected warnings must block sign-off.');
    $check($verifier->check($package, true)['failures'] === ['Validation warnings', 'Linked posts'], 'Unlinked posts passed the final check.');
    $check($snapshot() === $baseline, 'Verification changed imported data or bookkeeping.');
    $check($installer->install($directory)['skipped'], 'Identical rerun was not skipped.');
    $check($snapshot() === $baseline, 'Rerun changed IDs, data or bookkeeping.');
    $expect_failure(fn() => $installer->install($directory, true), 'Package import is disabled');
    $changed_docs = $documents;
    $changed_docs['ehrman_post_search_index.json'][0]['description'] = 'A different package must not replace a database-managed index.';
    $write_documents($changed_docs);
    $installer->install($directory, false, true);
    $check(in_array('Installation receipt', $verifier->check($package)['failures'], true), 'Different files with identical counts passed verification.');
    $check($snapshot() === $baseline, 'Read-only validation changed a database-managed index.');
    $expect_failure(fn() => $installer->install($directory), 'Package import is disabled');
    $write_documents($documents);
    $wpdb->query("UPDATE {$tables['external_posts']} SET description='Editorial change' WHERE source_wp_id=900001");
    $check(in_array('Installation receipt', $verifier->check($package)['failures'], true), 'Database edit with unchanged counts passed verification.');
    $expect_failure(fn() => $installer->install($directory), 'changed after installation');
    $wpdb->update($tables['external_posts'], ['description' => $post['description']], ['source_wp_id' => 900001]);
    $check($snapshot() === $baseline, 'Default-mode fixture restoration failed.');
    putenv('EHRMAN_DISCOVERY_POST_SOURCE=mysql');
    $check($installer->install($directory)['skipped'], 'Explicit database mode did not allow a verified no-op rerun.');
    $expect_failure(fn() => $installer->install($directory, true), 'Package import is disabled');
    $expect_failure(fn() => (new Importer($directory))->import(true), 'Package import is disabled');
    putenv('EHRMAN_DISCOVERY_POST_SOURCE=json');
    $wpdb->query("UPDATE {$tables['external_posts']} SET description='Editorial change' WHERE source_wp_id=900001");
    $expect_failure(fn() => $installer->install($directory, true), 'changed after installation');
    $wpdb->update($tables['external_posts'], ['description' => $post['description']], ['source_wp_id' => 900001]);
    $check($snapshot() === $baseline, 'Fixture restoration failed.');
    // A second connection holds the install lock, without touching any rows.
    $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    $lock = 'ehrman-install-' . hash('sha1', DB_NAME . ':' . $wpdb->prefix);
    $check((string) $other->get_var($other->prepare('SELECT GET_LOCK(%s,0)', $lock)) === '1', 'Test could not acquire lock.');
    try { $expect_failure(fn() => $installer->install($directory), 'Another installation'); }
    finally { $other->get_var($other->prepare('SELECT RELEASE_LOCK(%s)', $lock)); $other->close(); }
    // New valid metadata keeps the same vector hash; a late receipt write failure must roll back both.
    $new_docs = $documents;
    $new_docs['ehrman_post_search_index.json'][0]['description'] = 'Explains a changed description.';
    $write_documents($new_docs);
    $write_vectors([$header, array_replace($record, ['embedding' => base64_encode(pack('g*', 0.0, 1.0, ...array_fill(0, $dimensions - 2, 0.0)))])]);
    $expect_failure(fn() => $installer->install($directory), 'already exists');
    $fail_receipt = static function (string $sql): string {
        return str_starts_with($sql, 'INSERT INTO') && str_contains($sql, "'ehrman_discovery_install_receipt'")
            ? 'INSERT INTO deliberately_missing_installation_test_table VALUES (1)' : $sql;
    };
    $saved_errors = $wpdb->suppress_errors(true);
    add_filter('query', $fail_receipt);
    try { $expect_failure(fn() => $installer->install($directory, true), 'Could not store installation bookkeeping'); }
    finally { remove_filter('query', $fail_receipt); $wpdb->suppress_errors($saved_errors); }
    $check($snapshot() === $baseline, 'Late failure did not roll back all metadata and vectors.');
    $result = $installer->install($directory, true);
    $check(!$result['skipped'], 'Explicit JSON replacement did not run.');
    $check($installer->install($directory)['skipped'], 'Replacement was not repeatable.');
    $wpdb->query("ALTER TABLE {$tables['post_embeddings']} ENGINE=MyISAM");
    $expect_failure(fn() => $installer->install($directory), 'use InnoDB');
    $wpdb->query("ALTER TABLE {$tables['post_embeddings']} ENGINE=InnoDB");
    // Simulate a pre-retirement schema only in this disposable database.
    $check(false !== $wpdb->query("CREATE TABLE {$legacy_feedback} (
        id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, created_at datetime NOT NULL,
        question text NOT NULL, selected_terms text NOT NULL, helpful tinyint unsigned NOT NULL,
        model varchar(100) NOT NULL, prompt_version varchar(32) NOT NULL
    ) ENGINE=InnoDB"), 'Could not create legacy feedback fixture.');
    $check(false !== $wpdb->insert($legacy_feedback, ['created_at' => '2026-11-11 00:00:00', 'question' => 'Legacy fixture',
        'selected_terms' => '[]', 'helpful' => 1, 'model' => 'fixture', 'prompt_version' => 'fixture']), 'Could not seed legacy feedback.');
    $check(false !== $wpdb->query("ALTER TABLE {$tables['ai_requests']} ADD feedback tinyint unsigned DEFAULT NULL,
        ADD feedback_at datetime DEFAULT NULL, ADD KEY idx_ai_requests_feedback (feedback,created_at)"), 'Could not create legacy request columns.');
    $legacy_id = wp_generate_uuid4();
    $check(false !== $wpdb->insert($tables['ai_requests'], ['request_id' => $legacy_id, 'created_at' => '2026-11-11 00:00:00',
        'question' => 'Legacy fixture', 'selected_terms' => '[]', 'model' => 'fixture', 'prompt_version' => 'fixture',
        'feedback' => 1, 'feedback_at' => '2026-11-11 00:01:00']), 'Could not seed legacy request feedback.');
    $legacy_snapshot = $wpdb->get_results("SELECT * FROM {$legacy_feedback}", ARRAY_A);
    $request_snapshot = $wpdb->get_results("SELECT * FROM {$tables['ai_requests']}", ARRAY_A);
    Database::install();
    Database::install();
    $check($wpdb->get_results("SELECT * FROM {$legacy_feedback}", ARRAY_A) === $legacy_snapshot, 'Schema upgrade changed historical feedback.');
    $check($wpdb->get_results("SELECT * FROM {$tables['ai_requests']}", ARRAY_A) === $request_snapshot, 'Schema upgrade changed request history.');
    $wpdb->delete($tables['ai_requests'], ['request_id' => $legacy_id]);
    // Upgrade a previously installed two-structure package, including its saved receipt.
    $database_hash = new ReflectionMethod(Data_Installer::class, 'database_hash');
    $database_hash->setAccessible(true);
    $seed_legacy_browse = static function () use ($wpdb, $tables, $database_hash, $installer, $check): array {
        $check(false !== $wpdb->query("UPDATE {$tables['browse_paths']} SET name='Browse Topics 1',slug='browse-topics-1',description='Original hierarchy.' WHERE slug='browse-topics'"), 'Could not restore legacy path.');
        $check(false !== $wpdb->insert($tables['browse_paths'], ['name' => 'Browse Topics 2', 'slug' => 'browse-topics-2', 'description' => 'Alternate hierarchy.']), 'Could not seed second path.');
        $path_id = (int) $wpdb->insert_id;
        $check(false !== $wpdb->insert($tables['subject_areas'], ['browse_path_id' => $path_id, 'name' => 'Alternate Area', 'slug' => 'alternate-area', 'description' => 'Fixture.']), 'Could not seed alternate area.');
        $check(false !== $wpdb->insert($tables['subject_area_categories'], ['subject_area_id' => (int) $wpdb->insert_id, 'category_id' => (int) $wpdb->get_var("SELECT id FROM {$tables['categories']} LIMIT 1")]), 'Could not seed alternate relationship.');
        $receipt = get_option('ehrman_discovery_install_receipt');
        $receipt['database_hash'] = $database_hash->invoke($installer);
        $receipt['source_checksum'] = hash('sha256', 'Legacy five-file package');
        $receipt['plugin_version'] = '0.10.14';
        update_option('ehrman_discovery_install_receipt', $receipt, false);
        return $receipt;
    };
    $shared_hash = static function () use ($wpdb, $tables): string {
        $rows = [];
        foreach (array_diff_key($tables, array_flip(['browse_paths', 'subject_areas', 'subject_area_categories'])) as $key => $table) {
            $rows[$key] = array_map('serialize', $wpdb->get_results("SELECT * FROM {$table}", ARRAY_A));
            sort($rows[$key]);
        }
        return hash('sha256', serialize($rows));
    };
    $old_receipt = $seed_legacy_browse();
    $shared_before = $shared_hash();
    Database::install();
    $migrated_receipt = get_option('ehrman_discovery_install_receipt');
    $check($migrated_receipt['database_hash'] === $database_hash->invoke($installer), 'Browse upgrade left a stale installation receipt.');
    $check($migrated_receipt['source_checksum'] === $old_receipt['source_checksum'] && $migrated_receipt['vector_checksum'] === $old_receipt['vector_checksum'], 'Migration incorrectly approved a different source package.');
    $check($shared_before === $shared_hash(), 'Receipt migration changed shared metadata, vectors or history.');
    $after_upgrade = $snapshot();
    Database::install();
    $check($snapshot() === $after_upgrade, 'Repeated upgrade changed data or bookkeeping.');
    putenv('EHRMAN_DISCOVERY_POST_SOURCE=mysql');
    $expect_failure(fn() => $installer->install($directory), 'Package import is disabled');
    putenv('EHRMAN_DISCOVERY_POST_SOURCE=json');
    $expect_failure(fn() => $installer->install($directory), 'already exists');
    $check(!$installer->install($directory, true)['skipped'], 'Explicit package replacement after upgrade failed.');
    $check($installer->install($directory)['skipped'], 'Upgraded installation could not be repeated.');
    $current_receipt = get_option('ehrman_discovery_install_receipt');

    $old_receipt = $seed_legacy_browse();
    $description = $wpdb->get_var("SELECT description FROM {$tables['external_posts']} WHERE source_wp_id=900001");
    $wpdb->update($tables['external_posts'], ['description' => 'Editorial change before upgrade'], ['source_wp_id' => 900001]);
    Browse_Upgrade::migrate_data();
    $check(get_option('ehrman_discovery_install_receipt') === $old_receipt, 'Migration blessed pre-existing editorial changes.');
    $expect_failure(fn() => $installer->install($directory, true), 'changed after installation');
    $wpdb->update($tables['external_posts'], ['description' => $description], ['source_wp_id' => 900001]);
    Browse_Upgrade::migrate_data();
    $check(get_option('ehrman_discovery_install_receipt') === $old_receipt, 'No-op migration repaired an unverified receipt.');
    $expect_failure(fn() => $installer->install($directory, true), 'changed after installation');
    update_option('ehrman_discovery_install_receipt', $current_receipt, false);
    $check($installer->install($directory)['skipped'], 'Could not restore editorial-change fixture.');

    $seed_legacy_browse();
    $saved_errors = $wpdb->suppress_errors(true);
    add_filter('query', $fail_receipt);
    try { $expect_failure(fn() => Browse_Upgrade::migrate_data(), 'Could not store installation bookkeeping'); }
    finally { remove_filter('query', $fail_receipt); $wpdb->suppress_errors($saved_errors); }
    Browse_Upgrade::migrate_data();
    $check(get_option('ehrman_discovery_install_receipt')['database_hash'] === $database_hash->invoke($installer), 'Receipt migration could not recover after rollback.');
    $installer->install($directory, true);
    $current_receipt = get_option('ehrman_discovery_install_receipt');
    $seed_legacy_browse();
    delete_option('ehrman_discovery_install_receipt');
    Browse_Upgrade::migrate_data();
    $check(get_option('ehrman_discovery_install_receipt', null) === null, 'Migration invented an installation receipt.');
    update_option('ehrman_discovery_install_receipt', $current_receipt, false);
    $check($installer->install($directory)['skipped'], 'Could not restore no-receipt fixture.');
    // A different release has two posts, a shared keyword and only one eligible vector.
    $clean = $documents;
    array_pop($clean['ehrman_post_search_index.json']);
    $write_documents($clean);
    $release(['posts' => 2]);
    $installer->install($directory, true);
    $report = $verifier->check($package);
    $check($report['posts'] === 2 && !$report['failures'], 'Clean package failed: ' . implode(', ', $report['failures']));
    $status = WP_CLI::runcommand('ehrman-discovery status --verify-package=' . escapeshellarg($package), [
        'return' => 'all', 'exit_error' => false, 'launch' => true,
    ]);
    $check($status->return_code === 0, 'Package status command failed: ' . $status->stderr);
    $check(str_contains($status->stdout, 'Production or full sandbox: section 4.4.')
        && str_contains($status->stdout, 'Sandbox missing posts: section 5.'), 'Verification must distinguish the two installation paths.');
    $wpdb->query("START TRANSACTION");
    try {
        $wpdb->query("DELETE FROM {$tables['post_embeddings']}");
        $failed = $verifier->check($package)['failures'];
        $check(!array_diff(['Missing vectors', 'Current vectors', 'Vectors', 'Installation receipt'], $failed), 'Missing vectors were not detected.');
    } finally {
        $wpdb->query("ROLLBACK");
    }
    $check(!$verifier->check($package)['failures'], 'Restored package failed verification.');
    echo "Package verification: manifest, counts, warnings, vectors, receipt, link requirement and read-only checks: OK\n";
    $check($calls === 0, 'Installation made an external call.');
    echo "Installation fixture tests: fresh schema, feedback retirement/upgrade, browse receipt migration/rollback/drift protection, validation, no-op rerun, source protection, drift, lock, rollback and storage-engine guards: OK\n";
} finally {
    remove_filter('pre_http_request', $block_http);
    putenv($saved_source === false ? 'EHRMAN_DISCOVERY_POST_SOURCE' : 'EHRMAN_DISCOVERY_POST_SOURCE=' . $saved_source);
}
