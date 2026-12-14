<?php
/** Private transcripts, publication guards and recovery; synthetic posts, no paid requests. */

use EhrmanBlogDiscovery\Post_Metadata_Text as Metadata_Text;
use EhrmanBlogDiscovery\Post_Ingestion_Post_Source as Metadata_Source;
use EhrmanBlogDiscovery\Post_Ingestion_Publishing_Settings as Metadata_Mode;

( static function () use ( $assert, $assert_same ): void {
	$old_user = get_current_user_id(); $old_post = $_POST; $old_get = $_GET;
	$old_key = getenv( 'OPENAI_API_KEY' ); $old_source = getenv( 'EHRMAN_DISCOVERY_POST_SOURCE' );
	$ids = array(); $calls = 0;
	$http = static function () use ( &$calls ) { ++$calls; return new WP_Error( 'unexpected_http', 'No requests expected.' ); };
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$service = new EhrmanBlogDiscovery\Post_Ingestion_Service();
	$video = '[ehrman_video src="https://www.youtube-nocookie.com/embed/ScMzIvxBSi4?autoplay=0"]';
	$create = static function () use ( &$ids, $video ): int {
		$_POST = array();
		$id = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'post_author' => get_current_user_id(), 'post_title' => 'Private transcript fixture', 'post_content' => $video ) );
		$ids[] = $id; return $id;
	};
	$submit = static function ( int $id, string $mode, string $text = '' ): void {
		$_POST = wp_slash( array( 'ehrman_publisher_nonce' => wp_create_nonce( 'ehrman-publisher-' . $id ), 'ehrman_metadata_mode' => $mode, 'ehrman_transcript' => $text ) );
	};
	add_filter( 'pre_http_request', $http, 999 );
	try {
		wp_set_current_user( (int) $admins[0] ); putenv( 'OPENAI_API_KEY=metadata-text-fixture' ); putenv( 'EHRMAN_DISCOVERY_POST_SOURCE=mysql' );
		foreach ( array( '', " \n\xc2\xa0", '...', '123', 'https://youtu.be/ScMzIvxBSi4', 'www.vimeo.com/123' ) as $empty ) {
			$assert( ! Metadata_Text::has_text( $empty ), 'Non-text source accepted.' );
		}
		$assert( Metadata_Text::has_text( 'Discusses the parable in its historical setting.' ), 'Written source rejected.' );
		$id = $create(); $submit( $id, 'automatic' );
		ob_start(); Metadata_Text::field( get_post( $id ) ); $transcript_html = ob_get_clean();
		$assert( str_contains( $transcript_html, '<details' ) && ! preg_match( '/<details[^>]*\bopen\b/', $transcript_html ), 'New transcript is not collapsed.' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$assert_same( 'draft', get_post_status( $id ), 'Automatic video-only post was published.' );
		ob_start(); Metadata_Text::field( get_post( $id ) ); $transcript_html = ob_get_clean();
		$assert( (bool) preg_match( '/<details[^>]*\bopen\b/', $transcript_html ), 'Needs-text transcript must open on return to the editor.' );
		$assert_same( 'automatic', Metadata_Mode::mode( $id ), 'Guard silently selected Manual.' );
		$assert_same( null, $service->latest_for_post( $id ), 'Blocked publication queued metadata.' );
		$assert_same( '', get_post_meta( $id, EhrmanBlogDiscovery\Post_Ingestion_Automation::PUBLISHED_META, true ), 'Blocked publication consumed first-publication marker.' );
		$assert( str_contains( Metadata_Text::redirect( admin_url( 'post.php' ) ), 'ehrman_needs_text=1' ), 'Server guard omitted warning.' );
		$submit( $id, 'invalid' ); wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$assert_same( 'draft', get_post_status( $id ), 'Invalid mode bypassed the saved Automatic choice.' );
		$submit( $id, 'automatic' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'future', 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) );
		$assert_same( 'draft', get_post_status( $id ), 'Automatic video-only post was scheduled.' );
		$submit( $id, 'manual' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish', 'post_date' => current_time( 'mysql' ), 'post_date_gmt' => current_time( 'mysql', true ) ) );
		$assert_same( 'publish', get_post_status( $id ), 'Explicit Manual did not allow video-only publishing.' );
		$assert_same( null, $service->latest_for_post( $id ), 'Manual video-only publication queued metadata.' );
		$assert( ! ( new EhrmanBlogDiscovery\Post_Ingestion_Worklist() )->is_indexed( $id ), 'Video-only post entered discovery search.' );
		$list = ( new EhrmanBlogDiscovery\Post_Ingestion_Worklist() )->page( array( 'status' => 'needs_text', 'search' => 'Private transcript fixture' ) );
		$assert_same( 1, $list['total'], 'Needs text worklist filter missed the published video.' );
		$request = new WP_REST_Request( 'POST', '/ehrman-discovery/v1/ingestion/post/' . $id . '/analyze' );
		$response = rest_get_server()->dispatch( $request );
		$assert( $response->get_status() >= 400, 'Manual generation accepted a video without text.' );
		$assert_same( 0, $calls, 'Missing source text made a paid request.' );
		$text = "Discusses Paul's interpretation of the parable.\nA private transcript with a \\ literal slash.";
		$submit( $id, 'manual', $text ); wp_update_post( array( 'ID' => $id ) );
		$assert_same( $text, Metadata_Text::transcript( $id ), 'Transcript punctuation or line breaks changed.' );
		$assert_same( $video, get_post( $id )->post_content, 'Transcript was added to the public article.' );
		$assert_same( $text, Metadata_Source::input( get_post( $id ) )['post_text'], 'Metadata did not use the transcript.' );
		$assert( ! Metadata_Text::needs_text( get_post( $id ) ), 'Transcript did not resolve Needs text.' );
		$list = ( new EhrmanBlogDiscovery\Post_Ingestion_Worklist() )->page( array( 'status' => 'needs_text', 'search' => 'Private transcript fixture' ) );
		$assert_same( 0, $list['total'], 'Resolved post remained in Needs text filter.' );
		$validated = ( new EhrmanBlogDiscovery\Post_Ingestion_Validator() )->validate_submission( Metadata_Source::input( get_post( $id ) ) );
		$assert( ! is_wp_error( $validated ), 'Transcript source failed metadata validation.' );
		$assert( ! Metadata_Source::source_changed( get_post( $id ), $validated ), 'Unchanged transcript looked stale.' );
		$submit( $id, 'manual', $text . ' Changed.' ); wp_update_post( array( 'ID' => $id ) );
		$assert( Metadata_Source::source_changed( get_post( $id ), $validated ), 'Changed transcript could approve stale metadata.' );
		$_POST = array( 'ehrman_publisher_nonce' => 'invalid', 'ehrman_transcript' => 'Unauthorized replacement' );
		wp_update_post( array( 'ID' => $id ) );
		$assert_same( $text . ' Changed.', Metadata_Text::transcript( $id ), 'Invalid nonce changed transcript.' );
		$revision_id = 0;
		foreach ( wp_get_post_revisions( $id ) as $revision ) {
			if ( $text === Metadata_Text::transcript( $revision->ID ) ) { $revision_id = $revision->ID; break; }
		}
		$assert( $revision_id > 0, 'Native revisions did not retain the private transcript.' );
		$_POST = array(); wp_restore_post_revision( $revision_id );
		$assert_same( $text, Metadata_Text::transcript( $id ), 'Native revision did not restore the transcript.' );
		$assert_same( '', get_post_meta( $id, Metadata_Text::NEEDS_TEXT_META, true ), 'Revision restoration left the Needs text marker stale.' );
		$registered = get_registered_meta_keys( 'post', 'post' );
		$assert_same( false, $registered[Metadata_Text::TRANSCRIPT_META]['show_in_rest'], 'Private transcript exposed in REST.' );
		wp_set_current_user( 0 );
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id ) );
		$assert( ! str_contains( wp_json_encode( $response->get_data() ), 'private transcript' ), 'Anonymous post response leaked transcript.' );
		wp_set_current_user( (int) $admins[0] );
		$id = $create(); $submit( $id, 'automatic', $text );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$assert_same( 'publish', get_post_status( $id ), 'Transcript prevented Automatic publication.' );
		$draft = $service->latest_for_post( $id );
		$assert_same( 'queued', $draft['status'] ?? '', 'Transcript-only video did not queue metadata.' );
		$assert_same( $text, $draft['post_text'], 'Automation queued before the transcript was saved.' );
		$assert_same( 0, $calls, 'Publication made a synchronous AI request.' );
		$submit( $id, 'automatic', $text . ' New source.' ); wp_update_post( array( 'ID' => $id ) );
		EhrmanBlogDiscovery\Post_Ingestion_Queue::process( (int) $draft['id'] );
		$assert_same( 0, $calls, 'Changed transcript was sent to AI from an obsolete snapshot.' );
		// Exercise both complete workflows using local responses, never paid API grading.
		remove_filter( 'pre_http_request', $http, 999 );
		$topic = array_values( array_filter( $service->vocabulary()['topics'], static fn( $row ) => 'Ignore' !== $row['name'] ) )[0]['name'];
		$proposal = array(
			'description' => 'Explains how the recorded discussion interprets the parable and connects its historical setting with later readings of the passage.',
			'searchSummary' => 'Explains how a recorded discussion examines the parable in its historical setting. Describes the interpretation of the passage and its relationship to later readings. Uses the supplied transcript as the source for identifying the discussion and its main subject, rather than inferring the contents from the video link.',
			'topics' => array( $topic ), 'topicRationales' => array( array( 'topic' => $topic, 'rationale' => 'The transcript develops this central subject throughout its discussion.' ) ),
			'secondaryKeywords' => array(), 'newSecondaryKeywords' => array(), 'status' => 'ready', 'reviewNotes' => array(),
		);
		$http = static function ( $pre, $args, $url ) use ( &$calls, $assert, $proposal, $text ) {
			++$calls;
			if ( str_ends_with( $url, '/embeddings' ) ) {
				return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'model' => EhrmanBlogDiscovery\Embedding_Service::model_id(), 'data' => array( array( 'index' => 0, 'embedding' => array_fill( 0, EhrmanBlogDiscovery\Embedding_Service::dimensions(), 0.1 ) ) ), 'usage' => array( 'prompt_tokens' => 40, 'total_tokens' => 40 ) ) ) );
			}
			$assert( str_ends_with( $url, '/responses' ), 'Unexpected transcript workflow request.' );
			$body = json_decode( $args['body'], true );
			$assert( str_contains( $body['input'], $text ), 'AI request omitted the saved transcript.' );
			return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( array( 'id' => 'transcript-fixture', 'status' => 'completed', 'output_text' => wp_json_encode( $proposal ), 'usage' => array( 'input_tokens' => 50, 'output_tokens' => 80 ) ) ) );
		};
		add_filter( 'pre_http_request', $http, 999, 3 );
		foreach ( array( 'manual', 'automatic' ) as $mode ) {
			$id = $create(); $submit( $id, $mode, $text ); wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			if ( 'manual' === $mode ) {
				$draft = $service->analyze( Metadata_Source::input( get_post( $id ) ), get_current_user_id(), $id );
				$assert( ! is_wp_error( $draft ), 'Transcript analysis failed.' );
				$assert_same( 'ready', $draft['status'], 'Manual transcript skipped review.' );
				$assert_same( 'not_requested', $draft['embedding_status'], 'Manual transcript generated vector before approval.' );
				$approved = $service->approve( (int) $draft['id'], true );
				$assert( ! is_wp_error( $approved ), 'Manual transcript approval failed.' );
			} else {
				$draft = $service->latest_for_post( $id ); EhrmanBlogDiscovery\Post_Ingestion_Queue::process( (int) $draft['id'] );
			}
			$done = $service->latest_for_post( $id );
			$assert_same( 'approved', $done['status'], 'Transcript metadata did not approve.' );
			$assert_same( 'complete', $done['embedding_status'], 'Transcript vector did not complete.' );
			$assert_same( $mode, $done['approval_mode'], 'Transcript approval mode changed.' );
		}
		$assert_same( 4, $calls, 'Transcript workflows made duplicate or missing requests.' );
	} finally {
		$_POST = array(); wp_set_current_user( (int) $admins[0] );
		foreach ( $ids as $id ) {
			wp_clear_scheduled_hook( 'publish_future_post', array( $id ) ); wp_delete_post( $id, true );
			EhrmanBlogDiscovery\Database::client()->delete( EhrmanBlogDiscovery\Database::tables()['ai_usage'], array( 'post_id' => $id ) );
		}
		// Clear the per-request redirect marker after exercising the no-JavaScript path.
		$property = new ReflectionProperty( Metadata_Text::class, 'publication_blocked' ); $property->setValue( null, false );
		EhrmanBlogDiscovery\Post_Publication_Confirmation::publication_redirect( '', $id );
		remove_filter( 'pre_http_request', $http, 999 );
		$_POST = $old_post; $_GET = $old_get; wp_set_current_user( $old_user );
		putenv( false === $old_key ? 'OPENAI_API_KEY' : 'OPENAI_API_KEY=' . $old_key );
		putenv( false === $old_source ? 'EHRMAN_DISCOVERY_POST_SOURCE' : 'EHRMAN_DISCOVERY_POST_SOURCE=' . $old_source );
	}
} )();
echo "Private transcript, Manual/Automatic publishing, source guards, worklist and privacy: OK\n";
