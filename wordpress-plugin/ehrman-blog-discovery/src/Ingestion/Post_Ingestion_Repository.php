<?php
/**
 * Post-ingestion persistence.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores ingestion drafts and workflow state, and exposes approved vocabulary.
 *
 * @phpstan-type ValidatedPost array{source_wp_id:int,title:string,url:string,author:string,date_text:string,published_at:string,post_text:string}
 * @phpstan-type TopicRecord array{id:int,name:string,description:string,aliases:list<string>}
 * @phpstan-type KeywordRecord array{id:int,label:string,normalized:string,count:int}
 * @phpstan-type Vocabulary array{topics:list<TopicRecord>,keywords:list<KeywordRecord>}
 * @phpstan-type TopicRationale array{topic:string,rationale:string}
 * @phpstan-type Proposal array{description:string,searchSummary:string,topics:list<string>,topicRationales:list<TopicRationale>,secondaryKeywords:list<string>,newSecondaryKeywords:list<string>,status:string,reviewNotes:list<string>}
 * @phpstan-type AnalysisMetrics array{response_id:string,input_tokens:int,cached_input_tokens:int,output_tokens:int,reasoning_tokens:int,estimated_cost_usd:float}
 */
final class Post_Ingestion_Repository {
	/**
	 * Approved topic and keyword vocabulary reader.
	 *
	 * @var Post_Ingestion_Vocabulary_Reader
	 */
	private Post_Ingestion_Vocabulary_Reader $vocabulary_reader;

	/**
	 * Creates the ingestion repository.
	 *
	 * @param Post_Ingestion_Vocabulary_Reader|null $vocabulary_reader Optional vocabulary reader.
	 */
	public function __construct( ?Post_Ingestion_Vocabulary_Reader $vocabulary_reader = null ) {
		$this->vocabulary_reader = $vocabulary_reader ?? new Post_Ingestion_Vocabulary_Reader();
	}

	/**
	 * Creates a queued draft and returns its identifier.
	 *
	 * @param array<string,mixed> $post          Validated post.
	 * @param string              $taxonomy_hash Taxonomy fingerprint.
	 * @param int                 $user_id       Administrator user identifier.
	 * @param int                 $wordpress_post_id Trusted local editor post ID; zero for external submissions.
	 * @param bool                $automatic Whether this is a first-publication automatic job.
	 * @return int|WP_Error Draft identifier or storage error.
	 * @phpstan-param ValidatedPost $post
	 */
	public function create_draft( array $post, string $taxonomy_hash, int $user_id, int $wordpress_post_id = 0, bool $automatic = false ) {
		$now      = current_time( 'mysql', true );
		$wpdb     = Database::client();
		$inserted = $wpdb->insert(
			Database::tables()['ingestion_drafts'],
			array(
				'status'            => 'queued',
				'automatic_status'  => $automatic ? 'queued' : '',
				'source_wp_id'      => $post['source_wp_id'],
				'wordpress_post_id' => $wordpress_post_id > 0 ? $wordpress_post_id : null,
				'title'             => $post['title'],
				'url'               => $post['url'],
				'url_hash'          => hash( 'sha256', $post['url'], true ),
				'author'            => $post['author'],
				'date_text'         => $post['date_text'],
				'published_at'      => $post['published_at'],
				'post_text'         => $post['post_text'],
				'model'             => Post_Ingestion_Settings::model_id(),
				'prompt_version'    => Post_Ingestion_Settings::prompt_version(),
				'taxonomy_version'  => $taxonomy_hash,
				'created_by'        => max( 0, $user_id ),
				'created_at'        => $now,
				'updated_at'        => $now,
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		return false === $inserted
			? new WP_Error( 'ehrman_ingestion_storage_error', __( 'The ingestion draft could not be stored.', 'ehrman-blog-discovery' ) )
			: (int) $wpdb->insert_id;
	}

	/**
	 * Serializes native draft creation across manual and automatic submissions.
	 *
	 * @param array<string,mixed> $post Validated source.
	 * @param string              $hash Vocabulary fingerprint.
	 * @param int                 $user_id Authorizing publisher.
	 * @param int                 $post_id Native WordPress post.
	 * @param bool                $automatic Whether to queue automatic approval.
	 * @return int|WP_Error Created draft or a duplicate/storage error.
	 * @phpstan-param ValidatedPost $post
	 */
	public function create_for_post( array $post, string $hash, int $user_id, int $post_id, bool $automatic = false ): int|WP_Error {
		$wpdb = Database::client();
		$lock = 'ehrman-ingestion-' . md5( Database::text( $wpdb->get_var( 'SELECT DATABASE()' ) ) . $wpdb->prefix . ':' . $post_id );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			return new WP_Error( 'ehrman_ingestion_analysis_active', __( 'Metadata creation is already starting. Reload its status.', 'ehrman-blog-discovery' ) );
		}
		try {
			$duplicate = $this->duplicate_message( $post['source_wp_id'], $post['url'] );
			$pending   = $this->pending_duplicate_message( $post['source_wp_id'], $post['url'] );
			if ( '' !== $duplicate || '' !== $pending || null !== $this->latest_for_source_wp_id( $post['source_wp_id'] ) ) {
				return new WP_Error( 'ehrman_ingestion_duplicate', __( 'This post already has metadata or an ingestion record. Open Post Metadata to review it.', 'ehrman-blog-discovery' ) );
			}
			return $this->create_draft( $post, $hash, $user_id, $post_id, $automatic );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Atomically claims one queued draft for background analysis.
	 *
	 * @param int $draft_id Draft identifier.
	 */
	public function claim_analysis( int $draft_id ): int {
		$wpdb  = Database::client();
		$table = Database::tables()['ingestion_drafts'];
		$sql   = $wpdb->prepare(
			'UPDATE %i SET status=%s,error_message=NULL,analysis_attempt=analysis_attempt+1,usage_run_id=%s,analysis_started_at=%s,updated_at=%s WHERE id=%d AND status=%s',
			$table,
			'analyzing',
			wp_generate_uuid4(),
			current_time( 'mysql', true ),
			current_time( 'mysql', true ),
			$draft_id,
			'queued'
		);
		if ( ! is_string( $sql ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier is internal.
		if ( 1 !== $wpdb->query( $sql ) ) {
			return 0;
		}
		$draft = $this->draft( $draft_id );
		return null === $draft ? 0 : Database::integer( $draft['analysis_attempt'] ?? null );
	}

	/**
	 * Resets a pending draft for a fresh background analysis attempt.
	 *
	 * @param int    $draft_id     Draft identifier.
	 * @param string $taxonomy_hash Current taxonomy fingerprint.
	 */
	public function queue_analysis( int $draft_id, string $taxonomy_hash ): bool {
		$wpdb  = Database::client();
		$table = Database::tables()['ingestion_drafts'];
		$sql   = $wpdb->prepare(
			"UPDATE %i SET status=%s,automatic_status='',proposal_json=NULL,model=%s,prompt_version=%s,taxonomy_version=%s,response_id=%s,input_tokens=0,cached_input_tokens=0,output_tokens=0,reasoning_tokens=0,estimated_cost_usd=0,error_message=NULL,analysis_started_at=NULL,updated_at=%s WHERE id=%d AND status<>%s",
			$table,
			'queued',
			Post_Ingestion_Settings::model_id(),
			Post_Ingestion_Settings::prompt_version(),
			$taxonomy_hash,
			'',
			current_time( 'mysql', true ),
			$draft_id,
			'approved'
		);
		if ( ! is_string( $sql ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier is internal.
		return 1 === $wpdb->query( $sql );
	}

	/**
	 * Records an analysis failure without discarding the retained source text.
	 *
	 * @param int      $draft_id Draft identifier.
	 * @param string   $message  User-visible error message.
	 * @param int|null $attempt Claimed analysis attempt, when fencing a worker result.
	 */
	public function mark_analysis_error( int $draft_id, string $message, ?int $attempt = null ): bool {
		$where         = array( 'id' => $draft_id );
		$where_formats = array( '%d' );
		if ( null !== $attempt ) {
			$where['analysis_attempt'] = $attempt;
			$where['status']           = 'analyzing';
			$where_formats             = array( '%d', '%d', '%s' );
		}
		$updated = Database::client()->update(
			Database::tables()['ingestion_drafts'],
			array(
				'status'        => 'error',
				'error_message' => $message,
				'updated_at'    => current_time( 'mysql', true ),
			),
			$where,
			array( '%s', '%s', '%s' ),
			$where_formats
		);
		return null === $attempt ? false !== $updated : 1 === $updated;
	}

	/**
	 * Stores validated analysis output and usage metrics.
	 *
	 * @param int                 $draft_id      Draft identifier.
	 * @param array<string,mixed> $proposal      Validated proposal.
	 * @param array<string,mixed> $metrics       API usage metrics.
	 * @param string|null         $taxonomy_hash Refreshed taxonomy fingerprint for reanalysis.
	 * @param int|null            $attempt       Claimed analysis attempt, when fencing a worker result.
	 * @phpstan-param Proposal $proposal
	 * @phpstan-param AnalysisMetrics $metrics
	 */
	public function store_analysis( int $draft_id, array $proposal, array $metrics, ?string $taxonomy_hash = null, ?int $attempt = null ): bool {
		$proposal_json = wp_json_encode( $proposal );
		$data          = array(
			'status'              => $proposal['status'],
			'proposal_json'       => is_string( $proposal_json ) ? $proposal_json : '',
			'response_id'         => $metrics['response_id'],
			'input_tokens'        => $metrics['input_tokens'],
			'cached_input_tokens' => $metrics['cached_input_tokens'],
			'output_tokens'       => $metrics['output_tokens'],
			'reasoning_tokens'    => $metrics['reasoning_tokens'],
			'estimated_cost_usd'  => number_format( $metrics['estimated_cost_usd'], 8, '.', '' ),
			'error_message'       => null,
			'updated_at'          => current_time( 'mysql', true ),
		);
		$formats       = array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' );
		if ( null !== $taxonomy_hash ) {
			$data    = array_merge(
				array(
					'status'           => $proposal['status'],
					'proposal_json'    => is_string( $proposal_json ) ? $proposal_json : '',
					'model'            => Post_Ingestion_Settings::model_id(),
					'prompt_version'   => Post_Ingestion_Settings::prompt_version(),
					'taxonomy_version' => $taxonomy_hash,
				),
				array_slice( $data, 2 )
			);
			$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s' );
		}
		$where         = array( 'id' => $draft_id );
		$where_formats = array( '%d' );
		if ( null !== $attempt ) {
			$where['analysis_attempt'] = $attempt;
			$where['status']           = 'analyzing';
			$where_formats             = array( '%d', '%d', '%s' );
		}
		$updated = Database::client()->update(
			Database::tables()['ingestion_drafts'],
			$data,
			$where,
			$formats,
			$where_formats
		);
		return null === $attempt ? false !== $updated : 1 === $updated;
	}

	/**
	 * Stores publisher revisions to a pending proposal.
	 *
	 * @param array<string,mixed> $draft Expected pending record.
	 * @param string              $proposal_json Encoded proposal.
	 * @param string              $status       Validated workflow status.
	 */
	public function store_proposal( array $draft, string $proposal_json, string $status ): bool {
		$updated = Database::client()->update(
			Database::tables()['ingestion_drafts'],
			array(
				'status'           => $status,
				'automatic_status' => '',
				'proposal_json'    => $proposal_json,
				'updated_at'       => current_time( 'mysql', true ),
			),
			array(
				'id'               => Database::integer( $draft['id'] ?? null ),
				'status'           => Database::text( $draft['status'] ?? null ),
				'proposal_json'    => Database::text( $draft['proposal_json'] ?? null ),
				'analysis_attempt' => Database::integer( $draft['analysis_attempt'] ?? null ),
				'updated_at'       => Database::text( $draft['updated_at'] ?? null ),
			),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
		$current = $this->draft( Database::integer( $draft['id'] ?? null ) );
		return 1 === $updated || ( 0 === $updated && null !== $current
			&& $status === $current['status'] && $proposal_json === $current['proposal_json']
			&& hash_equals( Post_Ingestion_Review_Workflow::revision( $draft ), Post_Ingestion_Review_Workflow::revision( $current ) ) );
	}

	/**
	 * Refreshes a pending draft from the current saved WordPress post.
	 *
	 * @param array<string,mixed> $draft Expected pending record.
	 * @param array<string,mixed> $post     Validated current post values.
	 * @phpstan-param ValidatedPost $post
	 */
	public function update_pending_source( array $draft, array $post ): bool {
		$updated = Database::client()->update(
			Database::tables()['ingestion_drafts'],
			array(
				'title'        => $post['title'],
				'url'          => $post['url'],
				'url_hash'     => hash( 'sha256', $post['url'], true ),
				'author'       => $post['author'],
				'date_text'    => $post['date_text'],
				'published_at' => $post['published_at'],
				'post_text'    => $post['post_text'],
				'updated_at'   => current_time( 'mysql', true ),
			),
			array(
				'id'     => Database::integer( $draft['id'] ?? null ),
				'status' => Database::text( $draft['status'] ?? null ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);
		$current = $this->draft( Database::integer( $draft['id'] ?? null ) );
		return false !== $updated && null !== $current && $current['status'] === $draft['status'];
	}

	/**
	 * Deletes only the pending version checked by the workflow.
	 *
	 * @param array<string,mixed> $draft Expected pending record.
	 */
	public function delete_draft( array $draft ): bool {
		$wpdb = Database::client();
		// Match revision() fields atomically; binary comparison also detects case-only edits.
		$sql = $wpdb->prepare(
			"DELETE FROM %i WHERE id=%d AND status NOT IN (%s,%s)
			AND BINARY status=BINARY %s AND BINARY COALESCE(proposal_json,'')=BINARY %s
			AND BINARY COALESCE(taxonomy_version,'')=BINARY %s AND analysis_attempt=%d AND updated_at=%s",
			Database::tables()['ingestion_drafts'],
			Database::integer( $draft['id'] ?? null ),
			'approved',
			'analyzing',
			Database::text( $draft['status'] ?? null ),
			Database::text( $draft['proposal_json'] ?? null ),
			Database::text( $draft['taxonomy_version'] ?? null ),
			Database::integer( $draft['analysis_attempt'] ?? null ),
			Database::text( $draft['updated_at'] ?? null )
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above with the expected revision fields.
		return is_string( $sql ) && 1 === $wpdb->query( $sql );
	}

	/**
	 * Returns one ingestion draft.
	 *
	 * @param int $draft_id Draft identifier.
	 * @return array<string,mixed>|null Draft record.
	 */
	public function draft( int $draft_id ): ?array {
		$wpdb  = Database::client();
		$table = Database::tables()['ingestion_drafts'];
		$sql   = $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $table, $draft_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier is internal.
		return Database::associative_row( $wpdb->get_row( $sql, ARRAY_A ) );
	}

	/**
	 * Returns the most recent ingestion record for a WordPress post.
	 *
	 * @param int $source_wp_id Source WordPress post identifier.
	 * @return array<string,mixed>|null Draft or approval record.
	 */
	public function latest_for_source_wp_id( int $source_wp_id ): ?array {
		$wpdb  = Database::client();
		$table = Database::tables()['ingestion_drafts'];
		$sql   = $wpdb->prepare(
			'SELECT * FROM %i WHERE source_wp_id=%d ORDER BY id DESC LIMIT 1',
			$table,
			$source_wp_id
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier is internal.
		return Database::associative_row( $wpdb->get_row( $sql, ARRAY_A ) );
	}

	/**
	 * Returns the most recent ingestion record for each supplied WordPress post.
	 *
	 * @param array<int> $source_wp_ids Source WordPress post identifiers.
	 * @return array<int,array<string,mixed>> Records keyed by WordPress post ID.
	 * @phpstan-param list<int> $source_wp_ids
	 */
	public function latest_for_source_wp_ids( array $source_wp_ids ): array {
		$source_wp_ids = array_values( array_unique( array_filter( array_map( 'absint', $source_wp_ids ) ) ) );
		if ( empty( $source_wp_ids ) ) {
			return array();
		}

		$wpdb         = Database::client();
		$table        = Database::tables()['ingestion_drafts'];
		$placeholders = implode( ',', array_fill( 0, count( $source_wp_ids ), '%d' ) );
		$sql          = $wpdb->prepare(
			"SELECT * FROM %i WHERE source_wp_id IN ({$placeholders}) ORDER BY id DESC",
			array_merge( array( $table ), $source_wp_ids )
		);
		if ( ! is_string( $sql ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier and post IDs are trusted arguments.
		$rows   = Database::associative_rows( $wpdb->get_results( $sql, ARRAY_A ) );
		$latest = array();
		foreach ( $rows as $row ) {
			$source_wp_id = Database::integer( $row['source_wp_id'] ?? null );
			if ( $source_wp_id > 0 && ! isset( $latest[ $source_wp_id ] ) ) {
				$latest[ $source_wp_id ] = $row;
			}
		}
		return $latest;
	}

	/** Counts only proposals in the current publisher's worklist. */
	public function review_count(): int {
		$wpdb  = Database::client();
		$table = Database::tables()['ingestion_drafts'];
		$sql   = $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN (%s,%s) AND automatic_status NOT IN ('queued','running')", $table, 'ready', 'held' );
		if ( ! is_string( $sql ) ) {
			return 0;
		}
		$sql .= ' AND ' . Post_Ingestion_Access::record_scope_sql();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query and publisher scope are prepared above.
		return Database::integer( $wpdb->get_var( $sql ) );
	}

	/**
	 * Returns recent pending and approved ingestion records.
	 *
	 * @return list<array<string,mixed>> Draft records.
	 */
	public function drafts(): array {
		$table = Database::tables()['ingestion_drafts'];
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table identifier is internal and no values are interpolated.
		return Database::associative_rows( Database::client()->get_results( "SELECT * FROM {$table} ORDER BY updated_at DESC,id DESC LIMIT 100", ARRAY_A ) );
	}

	/**
	 * Returns approved vocabulary for review controls.
	 *
	 * @phpstan-return Vocabulary
	 */
	public function vocabulary(): array {
		return $this->vocabulary_reader->vocabulary();
	}

	/**
	 * Returns a stable hash of an approved vocabulary snapshot.
	 *
	 * @param array<string,mixed> $taxonomy Approved vocabulary.
	 * @phpstan-param Vocabulary $taxonomy
	 */
	public function vocabulary_hash( array $taxonomy ): string {
		return $this->vocabulary_reader->vocabulary_hash( $taxonomy );
	}

	/**
	 * Checks current definitions, with exact-snapshot compatibility for older drafts.
	 *
	 * @param string              $hash     Stored vocabulary fingerprint.
	 * @param array<string,mixed> $taxonomy Current approved vocabulary.
	 * @phpstan-param Vocabulary $taxonomy
	 */
	public function vocabulary_matches( string $hash, array $taxonomy ): bool {
		return $this->vocabulary_reader->vocabulary_matches( $hash, $taxonomy );
	}

	/**
	 * Returns a duplicate error message, or an empty string.
	 *
	 * @param int    $source_wp_id Source WordPress post identifier.
	 * @param string $url          Canonical post URL.
	 */
	public function duplicate_message( int $source_wp_id, string $url ): string {
		$wpdb  = Database::client();
		$table = Database::tables()['external_posts'];
		$sql   = $wpdb->prepare(
			'SELECT source_wp_id,url FROM %i WHERE source_wp_id=%d OR url_hash=%s LIMIT 1',
			$table,
			$source_wp_id,
			hash( 'sha256', $url, true )
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier is internal.
		$row = Database::associative_row( $wpdb->get_row( $sql, ARRAY_A ) );
		if ( null === $row ) {
			return '';
		}
		return Database::integer( $row['source_wp_id'] ?? null ) === $source_wp_id
			? __( 'A post with this WordPress ID already exists in the live index.', 'ehrman-blog-discovery' )
			: __( 'A post with this URL already exists in the live index.', 'ehrman-blog-discovery' );
	}

	/**
	 * Returns a duplicate-pending-workflow message, or an empty string.
	 *
	 * @param int    $source_wp_id Source WordPress post identifier.
	 * @param string $url          Canonical post URL.
	 */
	public function pending_duplicate_message( int $source_wp_id, string $url ): string {
		$wpdb  = Database::client();
		$table = Database::tables()['ingestion_drafts'];
		$sql   = $wpdb->prepare(
			'SELECT source_wp_id,url FROM %i WHERE status<>%s AND (source_wp_id=%d OR url_hash=%s) LIMIT 1',
			$table,
			'approved',
			$source_wp_id,
			hash( 'sha256', $url, true )
		);
		if ( ! is_string( $sql ) ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above; table identifier is internal.
		$row = Database::associative_row( $wpdb->get_row( $sql, ARRAY_A ) );
		if ( null === $row ) {
			return '';
		}
		return Database::integer( $row['source_wp_id'] ?? null ) === $source_wp_id
			? __( 'An ingestion workflow already exists for this WordPress post.', 'ehrman-blog-discovery' )
			: __( 'An ingestion workflow already exists for this post URL.', 'ehrman-blog-discovery' );
	}

	/**
	 * Records an embedding failure or missing-key state.
	 *
	 * @param int    $draft_id Draft identifier.
	 * @param string $message  User-visible error message.
	 * @param string $model    Embedding model, when an API request was attempted.
	 */
	public function mark_embedding_pending( int $draft_id, string $message, string $model = '' ): void {
		$data    = array(
			'embedding_status' => 'pending',
			'embedding_error'  => $message,
			'updated_at'       => current_time( 'mysql', true ),
		);
		$formats = array( '%s', '%s', '%s' );
		if ( '' !== $model ) {
			$data    = array(
				'embedding_status' => 'pending',
				'embedding_model'  => $model,
				'embedding_error'  => $message,
				'updated_at'       => current_time( 'mysql', true ),
			);
			$formats = array( '%s', '%s', '%s', '%s' );
		}
		Database::client()->update(
			Database::tables()['ingestion_drafts'],
			$data,
			array( 'id' => $draft_id ),
			$formats,
			array( '%d' )
		);
	}

	/**
	 * Records a successfully generated post embedding.
	 *
	 * @param int                 $draft_id Draft identifier.
	 * @param array<string,mixed> $metrics  Embedding API metrics.
	 */
	public function mark_embedding_complete( int $draft_id, array $metrics ): void {
		Database::client()->update(
			Database::tables()['ingestion_drafts'],
			array(
				'embedding_status'             => 'complete',
				'embedding_model'              => Database::text( $metrics['model'] ?? Embedding_Service::model_id() ),
				'embedding_response_id'        => Database::text( $metrics['response_id'] ?? null ),
				'embedding_input_tokens'       => Database::integer( $metrics['input_tokens'] ?? null ),
				'embedding_estimated_cost_usd' => number_format( (float) Database::text( $metrics['estimated_cost_usd'] ?? 0 ), 8, '.', '' ),
				'embedding_error'              => null,
				'updated_at'                   => current_time( 'mysql', true ),
			),
			array( 'id' => $draft_id ),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);
	}
}
