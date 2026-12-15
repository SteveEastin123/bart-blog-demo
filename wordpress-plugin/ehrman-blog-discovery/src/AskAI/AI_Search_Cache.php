<?php
/**
 * Cache identities for both stages of Ask AI.
 *
 * @package EhrmanBlogDiscovery
 */

namespace EhrmanBlogDiscovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Hash the exact provider input: keyword normalization drops Greek words and verse punctuation. */
final class AI_Search_Cache {
	/**
	 * Identifies a question vector independently of the candidate ranking.
	 *
	 * @param string $question Sanitized question sent for embedding.
	 */
	public static function vector_key( string $question ): string {
		return 'ebd_semantic_query_' . hash( 'sha256', 'v2|' . $question . '|' . Embedding_Service::model_id() . '|' . Embedding_Service::dimensions() . '|' . AI_Usage::cache_version() );
	}

	/**
	 * A review also depends on the exact candidate order, model and prompt.
	 *
	 * @param string $question   Sanitized question sent for review.
	 * @param string $candidates Encoded candidate list.
	 * @param string $model      Review model.
	 */
	public static function review_key( string $question, string $candidates, string $model ): string {
		return 'ebd_ai_refine_' . hash( 'sha256', 'v2|' . $question . '|' . $candidates . '|' . $model . '|' . AI_Candidate_Reviewer::prompt_version() . '|' . AI_Usage::cache_version() );
	}
}
