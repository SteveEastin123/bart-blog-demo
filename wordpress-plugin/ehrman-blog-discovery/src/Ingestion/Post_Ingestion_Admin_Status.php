<?php
/**
 * Persistent WordPress administration visibility for post ingestion.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keeps unapproved search metadata visible to the publishers who can review it. */
final class Post_Ingestion_Admin_Status {
	private const COLUMN = 'ehrman_search_metadata';

	/**
	 * Cached number of proposals awaiting review.
	 *
	 * @var array<int,int> Counts keyed by current user.
	 */
	private static array $review_counts = array();

	/**
	 * Cached ingestion records for the posts on the current list screen.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static ?array $records = null;

	/** Registers administration notices and post-list status hooks. */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render_review_notice' ) );
		add_filter( 'manage_post_posts_columns', array( self::class, 'add_post_column' ) );
		add_action( 'manage_post_posts_custom_column', array( self::class, 'render_post_column' ), 10, 2 );
	}

	/**
	 * Adds the pending-review count to the Post Metadata submenu label.
	 *
	 * @param string $label Base menu label.
	 */
	public static function menu_title( string $label ): string {
		$count = self::review_count();
		if ( $count < 1 ) {
			return $label;
		}
		return sprintf(
			'%1$s <span class="awaiting-mod count-%2$d"><span class="pending-count">%3$s</span></span>',
			esc_html( $label ),
			$count,
			esc_html( number_format_i18n( $count ) )
		);
	}

	/** Shows a persistent notice while proposals require review or approval. */
	public static function render_review_notice(): void {
		if ( ! current_user_can( Post_Ingestion_Access::CAPABILITY ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( null !== $screen && Admin_Menu::is_screen( Admin_Menu::METADATA, $screen->id ) ) {
			return;
		}
		$count = self::review_count();
		if ( $count < 1 ) {
			return;
		}
		$message = sprintf(
			/* translators: %s: number of posts awaiting review. */
			_n( '%s post is awaiting search-metadata review or approval.', '%s posts are awaiting search-metadata review or approval.', $count, 'ehrman-blog-discovery' ),
			number_format_i18n( $count )
		);
		?>
		<div class="notice notice-warning">
			<p><strong><?php echo esc_html( $message ); ?></strong> <a href="<?php echo esc_url( Post_Ingestion_Page::page_url() ); ?>"><?php echo esc_html__( 'Review pending posts', 'ehrman-blog-discovery' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Adds Post Metadata before the publication-date column.
	 *
	 * @param array<string,string> $columns Existing post-list columns.
	 * @return array<string,string> Updated columns.
	 */
	public static function add_post_column( array $columns ): array {
		if ( ! current_user_can( Post_Ingestion_Access::CAPABILITY ) ) {
			return $columns;
		}
		$updated = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key ) {
				$updated[ self::COLUMN ] = __( 'Post Metadata', 'ehrman-blog-discovery' );
			}
			$updated[ $key ] = $label;
		}
		if ( ! isset( $updated[ self::COLUMN ] ) ) {
			$updated[ self::COLUMN ] = __( 'Post Metadata', 'ehrman-blog-discovery' );
		}
		return $updated;
	}

	/**
	 * Renders one post's ingestion status and review link.
	 *
	 * @param string $column  Current column key.
	 * @param int    $post_id WordPress post identifier.
	 */
	public static function render_post_column( string $column, int $post_id ): void {
		if ( self::COLUMN !== $column || ! Post_Ingestion_Access::can_manage( $post_id ) ) {
			return;
		}
		$records = self::records_for_current_list( $post_id );
		$record  = $records[ $post_id ] ?? null;
		if ( ! is_array( $record ) ) {
			$post = get_post( $post_id );
			if ( $post instanceof WP_Post && Post_Metadata_Text::needs_text( $post ) && ! ( new Post_Ingestion_Worklist() )->is_indexed( $post_id ) ) {
				printf( '<a href="%s">%s</a>', esc_url( get_edit_post_link( $post_id, 'raw' ) ?? '' ), esc_html__( 'Needs text', 'ehrman-blog-discovery' ) );
				return;
			}
			echo esc_html__( 'Not generated', 'ehrman-blog-discovery' );
			return;
		}

		$label = self::status_label( $post_id, $record );
		printf(
			'<a href="%1$s"><strong>%2$s</strong></a>',
			esc_url( Post_Ingestion_Page::page_url( Database::integer( $record['id'] ?? null ) ) ),
			esc_html( $label )
		);
	}

	/** Returns the cached number of proposals awaiting review. */
	private static function review_count(): int {
		if ( ! current_user_can( Post_Ingestion_Access::CAPABILITY ) ) {
			return 0;
		}
		$user_id = get_current_user_id();

		return self::$review_counts[ $user_id ] ??= ( new Post_Ingestion_Service() )->review_count();
	}

	/**
	 * Loads ingestion records for all posts on the current list screen at once.
	 *
	 * @param int $post_id Current WordPress post identifier.
	 * @return array<int,array<string,mixed>> Records keyed by WordPress post ID.
	 */
	private static function records_for_current_list( int $post_id ): array {
		if ( null !== self::$records ) {
			return self::$records;
		}
		$post_ids = array( $post_id );
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			foreach ( $wp_query->posts as $post ) {
				if ( $post instanceof WP_Post ) {
					$post_ids[] = $post->ID;
				}
			}
		}
		self::$records = ( new Post_Ingestion_Service() )->latest_for_posts( array_values( array_unique( $post_ids ) ) );
		return self::$records;
	}

	/**
	 * Returns the publisher-facing workflow label for one ingestion record.
	 *
	 * @param int                 $post_id WordPress post identifier.
	 * @param array<string,mixed> $record  Ingestion record.
	 */
	private static function status_label( int $post_id, array $record ): string {
		if ( Post_Ingestion_Automation::active( $record ) ) {
			return Post_Ingestion_Automation::stalled( $record ) ? __( 'Needs attention', 'ehrman-blog-discovery' ) : __( 'Generating', 'ehrman-blog-discovery' );
		}
		$status = sanitize_key( Database::text( $record['status'] ?? null ) );
		$post   = get_post( $post_id );
		if ( 'approved' !== $status && $post instanceof WP_Post && Post_Ingestion_Post_Source::source_changed( $post, $record ) ) {
			return __( 'Needs reanalysis', 'ehrman-blog-discovery' );
		}
		if ( 'approved' === $status ) {
			return in_array( $record['embedding_status'] ?? '', array( 'complete', 'not_applicable' ), true )
				? __( 'Complete', 'ehrman-blog-discovery' )
				: __( 'Needs attention', 'ehrman-blog-discovery' );
		}
		return match ( $status ) {
			'queued', 'analyzing' => __( 'Generating', 'ehrman-blog-discovery' ),
			'ready', 'held'       => __( 'Needs approval', 'ehrman-blog-discovery' ),
			'error'               => __( 'Needs attention', 'ehrman-blog-discovery' ),
			default               => __( 'Not generated', 'ehrman-blog-discovery' ),
		};
	}
}
