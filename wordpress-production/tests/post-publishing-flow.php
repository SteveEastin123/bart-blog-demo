<?php
/**
 * Run with PHP only in verify-all's disposable site. A fresh, signed-out
 * wp-cron.php process must publish the scheduled article and run each worker.
 * Only the external AI responses are simulated; no paid requests are allowed.
 */

use EhrmanBlogDiscovery\AI_Candidate_Reviewer;
use EhrmanBlogDiscovery\AI_Search_Cache;
use EhrmanBlogDiscovery\AI_Settings;
use EhrmanBlogDiscovery\Browse_Service;
use EhrmanBlogDiscovery\Database;
use EhrmanBlogDiscovery\Embedding_Service;
use EhrmanBlogDiscovery\Page_Controller;
use EhrmanBlogDiscovery\Post_Ingestion_Service;
use EhrmanBlogDiscovery\Post_Proofreading_Status as Proofreading;
use EhrmanBlogDiscovery\Post_Publisher;
use EhrmanBlogDiscovery\Search_Service;

function check_flow( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
}

check_flow( 'cli' === PHP_SAPI && '1' === getenv( 'EHRMAN_MIGRATION_ISOLATED' )
	&& 'regression-placeholder-not-a-real-api-key' === getenv( 'OPENAI_API_KEY' ), 'Disposable regression site required.' );
putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=mysql' );
$_SERVER['HTTP_HOST']   = parse_url( getenv( 'WORDPRESS_SITE_URL' ), PHP_URL_HOST );
$_SERVER['REQUEST_URI'] = '/';
require '/var/www/html/wp-load.php';
check_flow( DISABLE_WP_CRON && WP_HTTP_BLOCK_EXTERNAL && 'local' === wp_get_environment_type(), 'Site isolation is not active.' );

function mock_publishing_ai( array $fixture, array &$caches ): Closure {
	$mock = static function ( $pre, $args, $url ) use ( $fixture, &$caches ) {
		$body = is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : array();
		if ( 'https://api.openai.com/v1/embeddings' === $url ) {
			// The post and its question get matching vectors, not a canned search result.
			$vector = array_fill( 0, Embedding_Service::dimensions(), 0.0 );
			$vector[ $fixture['axis'] ] = 1.0;
			$result = array(
				'model' => Embedding_Service::model_id(),
				'data'  => array( array( 'index' => 0, 'embedding' => $vector ) ),
				'usage' => array( 'prompt_tokens' => 50, 'total_tokens' => 50 ),
			);
		} elseif ( 'https://api.openai.com/v1/responses' === $url ) {
			if ( 'ehrman_refined_posts' === ( $body['text']['format']['name'] ?? '' ) ) {
				$parts = explode( "\n\nCandidate posts:\n", $body['input'], 2 );
				$posts = json_decode( $parts[1] ?? '[]', true );
				$caches[] = AI_Search_Cache::review_key( $fixture['question'], wp_json_encode( $posts ), AI_Settings::model_id() );
				$matches = array_values( array_filter( $posts, static fn( $post ) => $fixture['title'] === $post['title'] ) );
				check_flow( 1 === count( $matches ), 'Ask AI did not retrieve the new article for review.' );
				$selected = $matches[0]['id'];
				$output = 'ordered' === AI_Candidate_Reviewer::result_grouping()
					? array( 'selected_ids' => array( $selected ) )
					: array( 'selected_posts' => array( array( 'id' => $selected, 'relevance_tier' => 'direct' ) ) );
			} else {
				check_flow( wp_doing_cron() && str_contains( $args['body'], 'proofread ending' ), 'Generation missed the final, protected text or ran during publication.' );
				$output = array(
					'description' => 'Explains how automatic publishing validates the generated metadata and preserves the existing manual review workflow for publishers.',
					'searchSummary' => 'Explains how automatic publishing validates metadata before approving a new post for search. Describes the selected topic and the retained description, summary, keywords, and audit information. Distinguishes metadata generation from vector creation and preserves manual recovery when either operation fails.',
					'topics' => array( $fixture['topic'] ),
					'topicRationales' => array( array( 'topic' => $fixture['topic'], 'rationale' => 'The article discusses this subject throughout the text.' ) ),
					'secondaryKeywords' => array( $fixture['keyword'] ), 'newSecondaryKeywords' => array(),
					'status' => 'ready', 'reviewNotes' => array(),
				);
			}
			$result = array(
				'id' => 'publishing-fixture', 'model' => $body['model'], 'status' => 'completed',
				'output_text' => wp_json_encode( $output ), 'usage' => array( 'input_tokens' => 100, 'output_tokens' => 50, 'total_tokens' => 150 ),
			);
		} else {
			return new WP_Error( 'unexpected_http', 'Unexpected HTTP request in publishing regression.' );
		}
		return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( $result ) );
	};
	add_filter( 'pre_http_request', $mock, PHP_INT_MAX, 3 );
	return $mock;
}

$caches = array();
if ( isset( $argv[1] ) ) {
	$hook = $argv[1];
	$args = array( (int) $argv[2] );
	check_flow( ! is_user_logged_in() && in_array( $hook, array( 'publish_future_post', 'ehrman_ingestion_process_draft' ), true ), 'Expected a signed-out cron request.' );
	mock_publishing_ai( json_decode( $argv[3], true ), $caches );

	// Restrict this cron run to the actual due event. Do not run unrelated site jobs.
	$event = wp_get_scheduled_event( $hook, $args );
	$key   = md5( serialize( $args ) );
	$ready = wp_get_ready_cron_jobs();
	check_flow( $event && isset( $ready[ $event->timestamp ][ $hook ][ $key ] ), 'Expected a due ' . $hook . ' event.' );
	$job = $ready[ $event->timestamp ][ $hook ][ $key ];
	add_action( $hook, static function ( $id ) use ( $args ): void {
		check_flow( wp_doing_cron() && ! is_user_logged_in() && $args[0] === $id, 'Wrong cron context or test record.' );
	}, 1 );
	add_filter( 'pre_get_ready_cron_jobs', static fn() => array( $event->timestamp => array( $hook => array( $key => $job ) ) ) );
	require ABSPATH . 'wp-cron.php';
	exit;
}

function run_publishing_cron( string $hook, int $id, array $fixture ): void {
	$process = proc_open( array( PHP_BINARY, __FILE__, $hook, (string) $id, wp_json_encode( $fixture ) ), array( STDIN, STDOUT, STDERR ), $pipes );
	check_flow( is_resource( $process ) && 0 === proc_close( $process ), 'Cron process failed for ' . $hook );
	wp_cache_flush_runtime();
	check_flow( false === wp_next_scheduled( $hook, array( $id ) ), 'Cron did not consume ' . $hook );
}

function check_public_searches( array $fixture, string $url ): void {
	$_GET = array(
		'ebd_subject'  => $fixture['subject_slug'],
		'ebd_category' => $fixture['category_slug'],
		'ebd_topic'    => $fixture['topic_slug'],
		'ebd_sort'     => 'newest',
	);
	$browse = ( new Page_Controller() )->browse_topics_shortcode( array() );
	check_flow( str_contains( $browse, $fixture['title'] ) && str_contains( $browse, esc_url( $url ) ), 'New article missing from Browse Topics.' );
	$_GET = array( 'ebd_keyword' => array( $fixture['keyword'] ), 'ebd_term_mode' => array( Search_Service::TERM_MODE_KEYWORD ), 'ebd_sort' => 'newest' );
	$keyword = ( new Page_Controller() )->keyword_search_shortcode();
	check_flow( str_contains( $keyword, $fixture['title'] ) && str_contains( $keyword, esc_url( $url ) ), 'New article missing from Keyword Search.' );
	$_GET = array();
	$request = new WP_REST_Request( 'POST', '/ehrman-discovery/v1/semantic-search' );
	$request->set_param( 'question', $fixture['question'] );
	$response = rest_do_request( $request );
	$data = $response->get_data();
	check_flow( 200 === $response->get_status() && ! empty( $data['refined'] ) && 1 === count( $data['posts'] )
		&& $fixture['title'] === $data['posts'][0]['title'] && $url === $data['posts'][0]['url'], 'New article missing from Ask AI.' );
}

function cleanup_search( string $question, array $caches ): void {
	$db = Database::client();
	$tables = Database::tables();
	foreach ( $caches as $key ) {
		delete_transient( $key );
	}
	foreach ( array( 'ai_refinements' => 'refinement_id', 'ai_requests' => 'request_id' ) as $table => $column ) {
		$ids = $db->get_col( $db->prepare( "SELECT $column FROM {$tables[$table]} WHERE question=%s", $question ) );
		foreach ( $ids as $id ) {
			$db->delete( $tables['ai_usage'], array( 'request_id' => $id ) );
		}
		$db->delete( $tables[ $table ], array( 'question' => $question ) );
	}
}

$service  = new Post_Ingestion_Service();
$browse   = new Browse_Service();
$subject  = $browse->subject_areas()[0];
$category = $browse->subject_area_categories( (int) $subject['id'] )[0];
$topic    = $browse->category_topics( (int) $category['id'] )[0];
$keyword  = $service->vocabulary()['keywords'][0]['label'];
$admin    = (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
$tables   = Database::tables();
foreach ( array( 'immediate', 'scheduled' ) as $axis => $mode ) {
	$fixture = array(
		'title' => 'Publishing ' . $mode . ' ' . wp_generate_uuid4(),
		'question' => 'What changed during proofreading ' . wp_generate_uuid4() . '?',
		'subject_slug' => $subject['slug'], 'category_slug' => $category['slug'],
		'topic_slug' => $topic['slug'], 'topic' => $topic['name'], 'keyword' => $keyword, 'axis' => $axis,
	);
	$caches = array();
	$mock = mock_publishing_ai( $fixture, $caches );
	$id = 0;
	$worker = 0;
	$created_tags = array();
	try {
		wp_set_current_user( $admin );
		// The target site has both membership tags, including the one not selected.
		foreach ( array( 'Gold', 'Platinum' ) as $tag ) {
			if ( ! term_exists( $tag, 'post_tag' ) ) {
				$term = wp_insert_term( $tag, 'post_tag' );
				check_flow( ! is_wp_error( $term ), 'Could not prepare membership tags.' );
				$created_tags[] = $term['term_id'];
			}
		}
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'post_title' => $fixture['title'] ) );
		check_flow( $id > 0, 'Could not open a new post.' );
		update_post_meta( $id, Post_Publisher::FORM_META, '1' );
		$_POST = array(
			'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ),
			'ehrman_proofreading_nonce' => wp_create_nonce( 'ehrman-proofreading-' . $id ),
			'ehrman_metadata_mode' => 'automatic', 'ehrman_audience' => 'gold',
			'ehrman_proofreading_status' => 'in_progress',
		);
		$article = '<p>First public paragraph about the publishing process.</p>'
			. str_repeat( '<p>This synthetic article describes publishing, reviewing metadata and recording articles after proofreading.</p>', 10 );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_content' => $article ) );
		check_flow( 'draft' === get_post_status( $id ) && 'in_progress' === Proofreading::status( $id )
			&& has_tag( 'Gold', $id ), 'Draft did not save the initial publisher selections.' );
		$_POST['ehrman_proofreading_status'] = 'complete';
		$_POST['ehrman_preview_words'] = '7';
		$_POST['ehrman_preview_action'] = 'insert';
		wp_update_post( array( 'ID' => $id, 'post_content' => $article . '<p>The proofread ending is ready.</p>' ) );
		unset( $_POST['ehrman_preview_action'] );
		check_flow( 'complete' === Proofreading::status( $id ) && str_contains( get_post( $id )->post_content, '[/mepr-show]' ), 'Final draft lost proofreading or preview codes.' );
		check_flow( null === $service->latest_for_post( $id ), 'Draft unexpectedly started generation.' );

		if ( 'scheduled' === $mode ) {
			// WordPress changes a future date less than a minute away to immediate publication.
			$when = time() + 63;
			$gmt = gmdate( 'Y-m-d H:i:s', $when );
			wp_update_post( array(
				'ID' => $id, 'post_status' => 'future', 'edit_date' => true,
				'post_date_gmt' => $gmt, 'post_date' => get_date_from_gmt( $gmt ),
			) );
			$_POST = array();
			wp_set_current_user( 0 );
			check_flow( 'future' === get_post_status( $id ) && $when === wp_next_scheduled( 'publish_future_post', array( $id ) ), 'WordPress did not schedule the future post.' );
			check_flow( null === $service->latest_for_post( $id ), 'Scheduled post generated metadata early.' );
			echo "Waiting for the scheduled publication time.\n";
			sleep( max( 0, $when - time() + 1 ) );
			run_publishing_cron( 'publish_future_post', $id, $fixture );
		} else {
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			$_POST = array();
			wp_set_current_user( 0 );
		}

		check_flow( 'publish' === get_post_status( $id ) && 'complete' === Proofreading::status( $id )
			&& has_tag( 'Gold', $id ), 'Publication failed or lost publisher selections.' );
		$draft = $service->latest_for_post( $id );
		check_flow( 'queued' === ( $draft['automatic_status'] ?? null ), 'Publication did not queue automatic generation.' );
		$worker = (int) $draft['id'];
		run_publishing_cron( 'ehrman_ingestion_process_draft', $worker, $fixture );
		$done = $service->latest_for_post( $id );
		check_flow( $worker === (int) $done['id'] && 'approved' === $done['status'] && 'automatic' === $done['approval_mode']
			&& 'complete' === $done['automatic_status'] && 'complete' === $done['embedding_status'], 'Automatic approval or vector failed: ' . ( $done['error_message'] ?? '' ) );
		// Deleting the test post changes the cache version, so capture the key now.
		$caches[] = AI_Search_Cache::vector_key( $fixture['question'] );
		check_public_searches( $fixture, get_permalink( $id ) );
		echo "Publishing $mode: draft, proofreading, preview, audience, signed-out worker, approval, vector and three public searches: OK\n";
	} finally {
		$_POST = $_GET = array();
		wp_set_current_user( $admin );
		wp_cache_flush_runtime();
		if ( $worker ) {
			wp_clear_scheduled_hook( 'ehrman_ingestion_process_draft', array( $worker ) );
		}
		if ( $id ) {
			wp_clear_scheduled_hook( 'publish_future_post', array( $id ) );
			wp_delete_post( $id, true );
			Database::client()->delete( $tables['ai_usage'], array( 'post_id' => $id ) );
		}
		foreach ( $created_tags as $term_id ) {
			wp_delete_term( $term_id, 'post_tag' );
		}
		cleanup_search( $fixture['question'], $caches );
		remove_filter( 'pre_http_request', $mock, PHP_INT_MAX );
	}
}
