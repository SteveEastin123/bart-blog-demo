<?php
/** Unified analytics regression tests. All fixture writes and reset checks roll back. */

use EhrmanBlogDiscovery\AI_Analytics_Exporter;
use EhrmanBlogDiscovery\AI_Analytics_Page;
use EhrmanBlogDiscovery\AI_Analytics_Renderer;
use EhrmanBlogDiscovery\AI_Analytics_Report;
use EhrmanBlogDiscovery\AI_Analytics_Request;
use EhrmanBlogDiscovery\AI_Analytics_Reset_Handler;
use EhrmanBlogDiscovery\AI_Cost_Renderer;
use EhrmanBlogDiscovery\AI_Refinements;
use EhrmanBlogDiscovery\AI_Requests;
use EhrmanBlogDiscovery\AI_Usage;
use EhrmanBlogDiscovery\Template;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$marker = 'analytics-regression-' . wp_generate_uuid4();
$filters = array( 'date_from' => '', 'date_to' => '', 'zero_results' => '' );
$legacy_feedback_table = $wpdb->prefix . 'ehrman_ai_feedback';
$has_legacy_feedback = EhrmanBlogDiscovery\Database::table_exists( $legacy_feedback_table );
$builder = new AI_Analytics_Report();
$exporter = new AI_Analytics_Exporter();
$saved_get = $_GET;
$saved_user = get_current_user_id();
$dashboard_dom = static function ( string $markup ): DOMXPath {
	$document = new DOMDocument();
	$previous_errors = libxml_use_internal_errors( true );
	try {
		$document->loadHTML( '<?xml encoding="UTF-8">' . $markup );
	} finally {
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_errors );
	}
	return new DOMXPath( $document );
};
$render_dashboard = static function ( array $values, int $page = 1, bool $was_reset = false ): string {
	ob_start();
	try {
		( new AI_Analytics_Renderer() )->render( $values, $page, $was_reset );
		return (string) ob_get_contents();
	} finally {
		ob_end_clean();
	}
};

// Keep the two counts independent so a row using the other activity's count also fails.
foreach ( array(
	array( 0, 2, '0 questions', '2 generation runs' ),
	array( 1, 0, '1 question', '0 generation runs' ),
	array( 2, 1, '2 questions', '1 generation run' ),
) as [ $questions, $runs, $question_label, $run_label ] ) {
	$overview = $dashboard_dom( Template::render( 'admin/analytics/costs.php', array(
		'tab' => 'overview', 'navigation' => '', 'filters' => $filters, 'periods' => array(),
		'metrics' => array(), 'summary' => array(), 'clear_url' => '',
		'activities' => array( 'ask-ai' => '', 'post-metadata' => '' ),
		'overview' => array(
			'search' => array( 'questions' => $questions, 'total_cost' => 0, 'average_question' => 0, 'unknown' => 0 ),
			'metadata' => array( 'runs' => $runs, 'total' => 0, 'average' => 0, 'unknown' => 0 ),
		),
	) ) );
	$rows = '//table[@data-ebd-cost-overview]/tbody/tr';
	$assert_same( $question_label, $overview->evaluate( "normalize-space({$rows}[td/a='Ask AI']/td[3])" ), 'Incorrect question count in the Overview table.' );
	$assert_same( $run_label, $overview->evaluate( "normalize-space({$rows}[td/a='Post Metadata']/td[3])" ), 'Incorrect generation run count in the Overview table.' );
}

$assert( false !== $wpdb->query( 'START TRANSACTION' ), 'Could not start analytics test transaction.' );
try {
	wp_set_current_user( (int) $status_admins[0] );
	$insert = static function ( $table, $values ) use ( $wpdb, $assert ) {
		$assert( false !== $wpdb->insert( $table, $values ), 'Analytics fixture insertion failed: ' . $wpdb->last_error );
	};
	$requests = array();
	foreach ( array( 'paid', 'cached', 'failed', 'taxonomy', 'experiment' ) as $kind ) {
		$id = wp_generate_uuid4();
		$requests[ $kind ] = $id;
		$insert( $tables['ai_requests'], array(
			'request_id' => $id, 'created_at' => '2026-10-18 04:00:00',
			'request_type' => 'taxonomy' === $kind ? 'taxonomy' : 'semantic',
			'question' => $marker . ' ' . $kind, 'selected_terms' => '[]',
			'model' => 'test-review', 'prompt_version' => 'experiment' === $kind ? 'hybrid-metadata-1' : 'hybrid-1',
			'result_count' => 'paid' === $kind ? 2 : 0, 'result_recorded' => 'failed' === $kind ? 0 : 1,
			'cache_hit' => 'cached' === $kind ? 1 : 0, 'request_succeeded' => 'failed' === $kind ? 0 : 1,
		) );
	}
	$usage = static function ( $id, $cost, $input, $output = 0, $cached = false ) use ( $insert, $tables ) {
		$insert( $tables['ai_usage'], array(
			'created_at' => '2026-10-18 04:00:00', 'request_id' => $id, 'model' => 'test-model',
			'estimated_cost_usd' => $cost, 'input_tokens' => $input, 'output_tokens' => $output,
			'total_tokens' => $input + $output, 'cache_hit' => $cached ? 1 : 0, 'request_succeeded' => 1,
		) );
	};
	$review_ids = array();
	foreach ( array( 'paid', 'cached', 'taxonomy', 'experiment' ) as $kind ) {
		$id = wp_generate_uuid4();
		$review_ids[ $kind ] = $id;
		$insert( $tables['ai_refinements'], array(
			'refinement_id' => $id, 'request_id' => $requests[ $kind ], 'created_at' => '2026-10-18 04:00:01',
			'question' => $marker . ' ' . $kind, 'selected_posts' => '[]', 'model' => 'test-review', 'prompt_version' => 'test',
			'cache_hit' => 'cached' === $kind ? 1 : 0, 'request_succeeded' => 1,
		) );
		$usage( $requests[ $kind ], 'paid' === $kind ? 0.001 : ( 'cached' === $kind ? 0 : 9 ), 'cached' === $kind ? 0 : 100, 0, 'cached' === $kind );
		$usage( $id, 'paid' === $kind ? 0.009 : ( 'cached' === $kind ? 0 : 9 ), 'cached' === $kind ? 0 : 200, 'cached' === $kind ? 0 : 30, 'cached' === $kind );
	}
	// A retry must contribute to the same question's total, not create another question.
	$retry = wp_generate_uuid4();
	$insert( $tables['ai_refinements'], array(
		'refinement_id' => $retry, 'request_id' => $requests['paid'], 'created_at' => '2026-10-18 04:00:02',
		'question' => $marker . ' paid', 'selected_posts' => '[]', 'model' => 'test-review', 'prompt_version' => 'test',
		'request_succeeded' => 0, 'error_code' => 'test-failure',
	) );
	$usage( $retry, 0.002, 40, 10 );
	$usage( '', 20, 1000 ); // Index preparation must never enter question costs or resets.
	$orphan = wp_generate_uuid4();
	$usage( $orphan, 10, 500 );
	if ( $has_legacy_feedback ) {
		$insert( $legacy_feedback_table, array(
			'created_at' => '2026-10-18 04:00:00', 'question' => $marker, 'selected_terms' => '[]',
			'helpful' => 1, 'model' => 'legacy', 'prompt_version' => 'legacy',
		) );
	}

	$report = AI_Requests::analytics( $filters, 1, 0 );
	$ids = array_fill_keys( array_column( $report['rows'], 'request_id' ), true );
	$reviews = $builder->filtered_refinements( AI_Refinements::recent( 0 ), $ids );
	$summary = $builder->summary( $report['rows'], $reviews );
	$assert_same( 3, $report['total'], 'Retired or experimental requests leaked into analytics.' );
	$assert_same( 3, count( $reviews ), 'Retired reviews leaked in or a retry was omitted.' );
	$assert( abs( $summary['total_cost'] - 0.012 ) < 0.0000001, 'Total question cost is incorrect.' );
	$assert( abs( $summary['average_question'] - 0.004 ) < 0.0000001, 'Cached/failed questions were omitted from average cost.' );
	$assert_same( 380, $summary['total_tokens'], 'Question tokens did not include embedding, review and retry.' );
	$assert_same( 2, $summary['cache_hits'], 'Embedding and review cache hits were not retained.' );
	$assert_same( 4, $summary['uncached_stages'], 'Uncached stage totals changed.' );
	foreach ( array( 'average_interpretation', 'average_refinement', 'average_api_call', 'average_calls', 'refinement_rate', 'api_calls' ) as $obsolete_key ) {
		$assert( ! array_key_exists( $obsolete_key, $summary ), 'Unused analytics metric remains: ' . $obsolete_key );
	}
	$assert_same( 1, $summary['zero_results'], 'Failed retrieval was counted as a completed zero-result search.' );
	foreach ( array( 'yes', 'no', 'unanswered', 'response_rate', 'helpful_rate' ) as $obsolete_key ) {
		$assert( ! array_key_exists( $obsolete_key, $report ), 'Feedback metric remains: ' . $obsolete_key );
	}
	foreach ( array( 'yes', 'no', 'unanswered' ) as $old_filter ) {
		$assert_same( 3, AI_Requests::analytics( array_merge( $filters, array( 'feedback' => $old_filter ) ) )['total'], 'Retired feedback filter still hides questions.' );
	}
	$assert_same( 1, AI_Requests::analytics( array_merge( $filters, array( 'zero_results' => '1' ) ) )['total'], 'Zero-result filter includes incomplete searches.' );
	$assert_same( 3, AI_Requests::analytics( array_merge( $filters, array( 'date_from' => '2026-10-18', 'date_to' => '2026-10-18' ) ) )['total'], 'Eastern midnight boundary failed.' );
	$assert_same( 0, AI_Requests::analytics( array_merge( $filters, array( 'date_to' => '2026-10-17' ) ) )['total'], 'Eastern end-of-day boundary failed.' );
	$page_one = AI_Requests::analytics( $filters, 1, 2 );
	$page_two = AI_Requests::analytics( $filters, 2, 2 );
	$assert_same( 3, $page_two['total'], 'Pagination changed the total count.' );
	$assert_same( 1, count( $page_two['rows'] ), 'Pagination returned the wrong row count.' );
	$assert_same( array(), array_intersect( array_column( $page_one['rows'], 'request_id' ), array_column( $page_two['rows'], 'request_id' ) ), 'Question pages overlap.' );
	$periods = $builder->periods( AI_Requests::rows(), AI_Refinements::recent( 0 ) );
	$assert( abs( $periods['All retained']['total_cost'] - 0.012 ) < 0.0000001, 'Period totals include archived or index costs.' );

	$wpdb->query( 'SAVEPOINT analytics_pricing' );
	try {
		$tokens = array( 'input_tokens' => 1000, 'input_tokens_details' => array( 'cached_tokens' => 200 ), 'output_tokens' => 100 );
		foreach ( array( 'gpt-5.4-mini' => 0.001065, 'gpt-5.4-mini-2026-03-17' => 0.001065, 'gpt-6.2-sol' => 0.00262, 'gpt-5.6-sol' => 0.00528 ) as $model => $expected ) {
			$metrics = AI_Usage::response_metrics( array( 'model' => $model, 'usage' => $tokens ) );
			$assert( abs( $metrics['estimated_cost_usd'] - $expected ) < 0.000000001, "Review pricing is wrong for $model." );
		}
		$wpdb->delete( $tables['ai_usage'], array( 'request_id' => $review_ids['paid'] ) );
		AI_Usage::record_response( array( 'model' => 'unpriced-test', 'usage' => $tokens ), true, '', $review_ids['paid'] );
		$unknown = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_id=%s', $tables['ai_usage'], $review_ids['paid'] ), ARRAY_A );
		$assert_same( 0, (int) $unknown['cost_known'], 'An unrecognized review model was priced.' );
		$assert_same( 0.0, (float) $unknown['estimated_cost_usd'], 'Unrecognized model was charged at default rates.' );
		$assert_same( 1000, (int) $unknown['input_tokens'], 'Missing pricing erased usage.' );
		$assert( str_contains( $render_dashboard( $filters ), 'Cost unknown' ), 'Unknown review cost appears free.' );
		$assert_same( 1, ( new EhrmanBlogDiscovery\AI_Cost_Report() )->overview( $filters )['search']['unknown'], 'Overview did not flag unknown pricing.' );
		$out = fopen( 'php://temp', 'w+' );
		$exporter->write_questions( $out, $filters );
		rewind( $out );
		$headings = fgetcsv( $out, null, ',', '"', '' );
		$unknown_row = null;
		while ( false !== ( $values = fgetcsv( $out, null, ',', '"', '' ) ) ) {
			$record = array_combine( $headings, $values );
			if ( $requests['paid'] === $record['Request ID'] ) {
				$unknown_row = $record;
			}
		}
		fclose( $out );
		$assert_same( '', $unknown_row['Total cost USD'] ?? null, 'CSV reported a partial total as a known cost.' );
		$assert_same( '', $unknown_row['AI review cost USD'], 'CSV showed an unpriced review as free.' );
		$assert_same( 0.001, (float) $unknown_row['Embedding cost USD'], 'CSV lost the known embedding cost.' );
	} finally {
		$wpdb->query( 'ROLLBACK TO SAVEPOINT analytics_pricing' );
	}

	foreach ( array( 'ask-ai', 'ask-ai-2', 'combined', 'comparison' ) as $view ) {
		$_GET = array( 'view' => $view, 'interface' => 'taxonomy', 'feedback' => 'no', 'date_from' => '2026-02-30', 'search' => $marker );
		$parsed = ( new AI_Analytics_Request() )->filters();
		$assert( ! isset( $parsed['view'] ) && ! isset( $parsed['interface'] ), 'Legacy URL still selects a method.' );
		$assert( ! isset( $parsed['feedback'] ), 'Legacy URL still selects a feedback filter.' );
		$assert_same( '', $parsed['date_from'], 'Invalid calendar date was accepted.' );
		$assert( ! isset( $parsed['search'] ), 'Retired text filter still restricts bookmarked analytics URLs.' );
		$assert_same( 3, AI_Requests::analytics( $parsed )['total'], 'Legacy analytics URL does not resolve to the unified dashboard.' );
	}
	foreach ( array( 'overview', 'ask-ai', 'post-metadata' ) as $tab ) {
		$_GET = array( 'tab' => $tab );
		$parsed = ( new AI_Analytics_Request() )->filters();
		$assert_same( '', $parsed['date_from'], 'Default From date must include all retained history.' );
		$assert_same( '', $parsed['date_to'], 'Default To date must include all retained history.' );
		$_GET['search'] = $marker;
		$assert( ! isset( ( new AI_Analytics_Request() )->filters()['search'] ), 'Retired text filter remains active on ' . $tab );
		$assert_same( array( 'All retained' ), array_column( array_filter( AI_Cost_Renderer::period_links( $tab, $parsed ), static fn( $period ) => $period['active'] ), 'label' ), 'All retained is not selected by default.' );
	}
	foreach ( array( 'today', 'month', 'all', 'invalid', array( 'today' ) ) as $period ) {
		$_GET = array( 'period' => $period );
		$assert_same( in_array( $period, array( 'today', 'month', 'all' ), true ) ? $period : '', ( new AI_Analytics_Request() )->filters()['period'], 'Preset preference was not validated.' );
	}

	// A saved preset preference cannot override dates, including custom ranges and old bookmarks.
	foreach ( array( '2026-11-18 15:00:00', '2026-12-01 05:00:00', '2026-12-01 04:59:00' ) as $instant ) {
		$clock = new DateTimeImmutable( $instant, new DateTimeZone( 'UTC' ) );
		$eastern = $clock->setTimezone( new DateTimeZone( 'America/New_York' ) );
		$day = $eastern->format( 'Y-m-d' );
		$month = $eastern->format( 'Y-m-01' );
		$cases = array(
			array( array(), 'All retained' ),
			array( array( 'date_from' => $day, 'date_to' => $day, 'period' => 'today' ), 'Today' ),
			array( array( 'date_from' => $month, 'date_to' => $day, 'period' => 'month' ), 'This month' ),
			array( array( 'date_from' => $day, 'date_to' => $day ), 'Today' ),
			array( array( 'date_from' => '', 'date_to' => '', 'period' => 'today' ), 'All retained' ),
			array( array( 'date_from' => '2001-01-01', 'date_to' => '2001-01-02', 'period' => 'month' ), '' ),
			array( array( 'date_from' => $day, 'date_to' => '' ), '' ),
			array( array( 'date_from' => '', 'date_to' => $day ), '' ),
		);
		foreach ( array( 'overview', 'ask-ai', 'post-metadata' ) as $tab ) {
			foreach ( $cases as [ $values, $expected ] ) {
				$links = AI_Cost_Renderer::period_links( $tab, $values, $clock );
				$shortcut_html = EhrmanBlogDiscovery\Template::render( 'admin/analytics/date-shortcuts.php', array( 'links' => $links ) );
				$shortcut_dom = $dashboard_dom( $shortcut_html );
				$selected = '//p[@data-ebd-analytics-date-shortcuts]/a[@aria-current="true"]';
				$assert_same( '' === $expected ? 0 : 1, $shortcut_dom->query( $selected )->length, 'Wrong number of selected date presets.' );
				$assert_same( $expected, trim( $shortcut_dom->evaluate( 'string(' . $selected . ')' ) ), 'Wrong date preset selected for ' . $tab . ' at ' . $instant );
				$assert_same( '' === $expected ? 0 : 1, $shortcut_dom->query( '//a[contains(@class,"button-primary")]' )->length, 'Date preset highlight does not match its accessible state.' );
			}
		}
	}

	$reads = array( 'ai_requests' => 0, 'ai_refinements' => 0 );
	$observe = static function ( $sql ) use ( &$reads, $tables ) {
		foreach ( $reads as $name => $count ) {
			if ( str_contains( str_replace( '`', '', $sql ), "FROM {$tables[$name]} r LEFT JOIN" ) ) {
				++$reads[ $name ];
			}
		}
		return $sql;
	};
	add_filter( 'query', $observe );
	try {
		$html = $render_dashboard( $filters );
	} finally {
		remove_filter( 'query', $observe );
	}
	$assert_same( array( 'ai_requests' => 1, 'ai_refinements' => 1 ), $reads, 'Dashboard loaded a history more than once.' );
	$assert( ! str_contains( $html, 'Reports include the active title-and-summary search only.' ), 'Removed Ask AI explanatory paragraph is still displayed.' );
	$assert( str_contains( $html, 'AI Analytics' ) && str_contains( $html, 'Post Metadata' ) && ! str_contains( $html, 'Ask AI 2' ), 'Dashboard tabs do not separate costs by activity.' );
	$assert( ! str_contains( $html, 'Topics and keywords' ) && ! str_contains( $html, 'Side-by-side' ), 'Comparison content remains.' );
	$assert( ! str_contains( $html, $marker . ' taxonomy' ) && ! str_contains( $html, $marker . ' experiment' ), 'Hidden methods appeared in dashboard details.' );
	$assert( str_contains( $html, '1.200' ) && str_contains( $html, '0.400' ), 'Combined and average costs are missing from dashboard.' );
	$dashboard = $dashboard_dom( $html );
	require __DIR__ . '/blog-search-access-tests.php';
	$assert( ! str_contains( $html, 'Token and cache details' ) && ! str_contains( $html, 'WordPress-cached stages:' ), 'Aggregate token/cache section is still displayed.' );
	$assert_same( 0, $dashboard->query( '//a[contains(.,"Export AI reviews CSV") or contains(@href,"dataset=refinements")]' )->length, 'AI review download is still offered.' );
	$assert_same( 1, $dashboard->query( '//a[normalize-space(.)="Export questions CSV"]' )->length, 'Question export must appear only once.' );
	$assert_same( 1, $dashboard->query( '//h2[normalize-space(.)="Questions"]/following-sibling::p[1]/a[normalize-space(.)="Export questions CSV"]' )->length, 'Question export must remain above the question list.' );
	$today = new DateTimeImmutable( 'now', new DateTimeZone( 'America/New_York' ) );
	foreach ( array( 'overview', 'ask-ai', 'post-metadata' ) as $tab ) {
		if ( 'ask-ai' === $tab ) {
			$tab_html = $html;
		} else {
			ob_start();
			try { ( new AI_Cost_Renderer() )->render( $tab, $filters, 2 ); $tab_html = (string) ob_get_contents(); }
			finally { ob_end_clean(); }
		}
		$shortcuts = $dashboard_dom( $tab_html )->query( '//p[@data-ebd-analytics-date-shortcuts]/a' );
		$assert_same( 3, $shortcuts->length, 'Missing date shortcuts on ' . $tab );
		$expected_dates = array( 'Today' => $today->format( 'Y-m-d' ), 'This month' => $today->format( 'Y-m-01' ), 'All retained' => '' );
		$expected_periods = array( 'Today' => 'today', 'This month' => 'month', 'All retained' => 'all' );
		$assert_same( array_keys( $expected_dates ), array_map( static fn( $link ) => trim( $link->textContent ), iterator_to_array( $shortcuts ) ), 'Date shortcut order differs between tabs.' );
		foreach ( $shortcuts as $link ) {
			parse_str( (string) wp_parse_url( $link->getAttribute( 'href' ), PHP_URL_QUERY ), $query );
			$date = $expected_dates[ trim( $link->textContent ) ];
			$assert_same( array( 'page' => 'ehrman-ai-analytics', 'tab' => $tab, 'date_from' => $date, 'date_to' => '' === $date ? '' : $today->format( 'Y-m-d' ), 'period' => $expected_periods[ trim( $link->textContent ) ] ), $query, 'Date shortcut lost its tab, used the wrong dates, or retained old filters/pagination.' );
			$assert_same( '' === $date ? 'true' : '', $link->getAttribute( 'aria-current' ), 'Only All retained should be selected without dates.' );
		}
	}
	$question_table = '//table[@data-ebd-analytics-questions]';
	$review_table = '//details[summary/strong[text()="AI review details"]]//table';
	$assert_same( 6, $dashboard->query( $question_table . '/thead/tr/th' )->length, 'Question columns changed.' );
	$assert( ! str_contains( strtolower( $html ), 'feedback' ) && ! str_contains( $html, 'Helpful rate' ), 'Feedback controls or reporting remain on the dashboard.' );
	$assert_same( 8, $dashboard->query( $review_table . '/thead/tr/th' )->length, 'Review columns changed.' );
	$assert_same( 3, $dashboard->query( $question_table . '/tbody/tr' )->length, 'Question template dropped rows.' );
	$assert_same( 3, $dashboard->query( $review_table . '/tbody/tr' )->length, 'Review template dropped retries.' );
	$paid_row = $question_table . '/tbody/tr[td[2][contains(., "' . $marker . ' paid")]]';
	$failed_row = $question_table . '/tbody/tr[td[2][contains(., "' . $marker . ' failed")]]';
	$assert_same( 'Oct 18, 2026 12:00 AM EDT', trim( $dashboard->evaluate( 'string(' . $paid_row . '/td[1])' ) ), 'Question timezone display changed.' );
	$assert_same( '1.200¢', trim( $dashboard->evaluate( 'string(' . $paid_row . '/td[3]/strong)' ) ), 'Question total is not displayed first.' );
	$assert_same( 'Embedding: 0.100¢; AI review: 1.100¢', trim( $dashboard->evaluate( 'string(' . $paid_row . '/td[3]/small)' ) ), 'Question cost breakdown changed.' );
	$assert_same( '380', trim( $dashboard->evaluate( 'string(' . $paid_row . '/td[6]/strong)' ) ), 'Question token total changed.' );
	$assert_same( 'Not recorded', trim( $dashboard->evaluate( 'string(' . $failed_row . '/td[4])' ) ), 'Incomplete search result label changed.' );
	foreach ( array( 'WordPress cache', 'Failed; broader results returned.', 'No AI review recorded.' ) as $label ) {
		$assert( str_contains( $html, $label ), 'Dashboard state is missing: ' . $label );
	}
	$assert_same( 0, $dashboard->query( '//div[@class="tablenav"]' )->length, 'Single-page dashboard unexpectedly has pagination.' );
	$reset_form = '//form[input[@name="action" and @value="ehrman_ai_analytics_reset"]]';
	$nonce = $dashboard->evaluate( 'string(' . $reset_form . '/input[@name="_wpnonce"]/@value)' );
	$assert( false !== wp_verify_nonce( $nonce, 'ehrman_ai_analytics_reset' ), 'Reset form nonce is missing or invalid.' );
	$assert( str_contains( $dashboard->evaluate( 'string(' . $reset_form . '/@onsubmit)' ), 'window.confirm(' ), 'Reset confirmation was removed.' );
	$empty_filters = array_merge( $filters, array( 'zero_results' => '1', 'date_from' => '2026-10-01', 'date_to' => '2026-10-17' ) );
	$empty_html = $render_dashboard( $empty_filters, 1, true );
	$empty_dom = $dashboard_dom( $empty_html );
	$assert( str_contains( $empty_html, 'No requests match these filters.' ) && str_contains( $empty_html, 'No AI reviews match these filters.' ), 'Empty template states are missing.' );
	$assert( str_contains( $empty_html, 'notice-success' ), 'Reset success notice was removed.' );
	$assert_same( 0, $empty_dom->query( '//input[@name="search"]' )->length, 'The retired Question filter is still displayed.' );
	$assert_same( '6', $empty_dom->evaluate( 'string(' . $question_table . '/tbody/tr/td/@colspan)' ), 'Empty question table has an incorrect column span.' );
	$assert_same( 1, $empty_dom->query( '//input[@name="zero_results"][@checked]' )->length, 'Zero-results selection changed.' );
	$assert_same( '2026-10-01', $empty_dom->evaluate( 'string(//input[@name="date_from"]/@value)' ), 'From date changed.' );
	$assert_same( '2026-10-17', $empty_dom->evaluate( 'string(//input[@name="date_to"]/@value)' ), 'To date changed.' );

	// Exercise escaping at the real renderer/template boundary without retaining fixture changes.
	$wpdb->query( 'SAVEPOINT analytics_template_escape' );
	try {
		$unsafe_question = $marker . ' <img src=x onerror=alert(1)>';
		$unsafe_source = '<b>source</b>';
		$unsafe_id = 'response-" onmouseover="alert(1)-long-identifier';
		$wpdb->update( $tables['ai_requests'], array( 'question' => $unsafe_question, 'error_code' => '<b>failure</b>' ), array( 'request_id' => $requests['failed'] ) );
		$wpdb->update( $tables['ai_usage'], array( 'model' => $unsafe_source, 'service_tier' => 'priority', 'pricing_version' => '<b>price</b>', 'response_id' => $unsafe_id ), array( 'request_id' => $requests['paid'] ) );
		$wpdb->update( $tables['ai_refinements'], array( 'selected_posts' => wp_json_encode( array( array( 'title' => 'Alpha & Omega' ) ) ) ), array( 'refinement_id' => $review_ids['paid'] ) );
		$escaped_html = $render_dashboard( $filters );
		$escaped_dom = $dashboard_dom( $escaped_html );
		$assert( str_contains( $escaped_html, esc_html( $unsafe_question ) ) && str_contains( $escaped_html, esc_html( '<b>failure</b>' ) ), 'Question or error text was not escaped.' );
		$assert( str_contains( $escaped_html, esc_html( $unsafe_source . ' (priority)' ) ) && str_contains( $escaped_html, esc_html( '<b>price</b>' ) ), 'Model, service tier or pricing display changed.' );
		$assert_same( $unsafe_id, $escaped_dom->evaluate( 'string(' . $paid_row . '/td[5]//code/@title)' ), 'Full response ID was not preserved safely.' );
		$assert_same( substr( $unsafe_id, 0, 14 ) . '…' . substr( $unsafe_id, -7 ), $escaped_dom->evaluate( 'string(' . $paid_row . '/td[5]//code)' ), 'Response ID shortening changed.' );
		$assert( str_contains( $escaped_html, 'Alpha &amp; Omega' ), 'Retained post titles were not escaped.' );
		$assert_same( 0, $escaped_dom->query( '//img|//script|//*[@onmouseover]' )->length, 'Stored analytics text became executable markup.' );
	} finally {
		$wpdb->query( 'ROLLBACK TO SAVEPOINT analytics_template_escape' );
	}

	$stream = fopen( 'php://temp', 'w+' );
	try {
		$exporter->write_questions( $stream, $filters );
		rewind( $stream );
		$headers = fgetcsv( $stream, null, ',', '"', '' );
		$csv = array();
		while ( false !== ( $line = fgetcsv( $stream, null, ',', '"', '' ) ) ) {
			$csv[] = array_combine( $headers, $line );
		}
		$assert_same( 3, count( $csv ), 'Question CSV leaked retired data.' );
		$assert( ! in_array( 'Feedback', $headers, true ), 'Question CSV retains the feedback column.' );
		$assert( ! in_array( 'Method', $headers, true ) && ! in_array( 'Topics and keywords', $headers, true ), 'Question CSV retains comparison columns.' );
		$paid = array_values( array_filter( $csv, static fn( $row ) => $row['Request ID'] === $requests['paid'] ) )[0];
		$assert( abs( (float) $paid['Total cost USD'] - 0.012 ) < 0.0000001, 'CSV total omits a stage or retry.' );
		$assert_same( '380', $paid['Total tokens'], 'CSV token total is incorrect.' );
		$assert_same( '340', $paid['Input tokens'], 'Question CSV lost input tokens.' );
		$assert_same( '40', $paid['Output tokens'], 'Question CSV lost output tokens.' );
		foreach ( array( 'Cached input tokens', 'Cache write tokens', 'Reasoning tokens', 'Embedding WordPress cache hit', 'AI review WordPress cache hits' ) as $column ) {
			$assert( array_key_exists( $column, $paid ), 'Question CSV lost usage details: ' . $column );
		}
		$wpdb->update( $tables['ai_requests'], array( 'question' => '=1+1 ' . $marker ), array( 'request_id' => $requests['paid'] ) );
		ftruncate( $stream, 0 );
		rewind( $stream );
		$exporter->write_questions( $stream, $filters );
		rewind( $stream );
		$assert( str_contains( stream_get_contents( $stream ), "'=1+1 " . $marker ), 'CSV did not neutralize spreadsheet formulas.' );
	} finally {
		fclose( $stream );
	}

	// Scope filtering must happen before any limit, and totals must not silently stop at 5,000.
	for ( $i = 0; $i < 5001; ++$i ) {
		$insert( $tables['ai_requests'], array(
			'request_id' => wp_generate_uuid4(), 'created_at' => '2026-10-18 04:00:00',
			'request_type' => 'semantic', 'question' => $marker . ' volume', 'selected_terms' => '[]',
			'model' => 'test-review', 'prompt_version' => 'hybrid-1', 'cache_hit' => 1,
		) );
		$insert( $tables['ai_refinements'], array(
			'refinement_id' => wp_generate_uuid4(), 'request_id' => $requests['paid'], 'created_at' => '2026-10-18 04:00:01',
			'question' => $marker . ' volume review', 'selected_posts' => '[]', 'model' => 'test-review', 'prompt_version' => 'test',
			'cache_hit' => 1, 'request_succeeded' => 1,
		) );
	}
	$assert_same( 5004, AI_Requests::analytics( $filters, 1, 0 )['total'], 'Active analytics are still capped at 5,000 requests.' );
	$all_reviews = $builder->filtered_refinements( AI_Refinements::recent( 0 ), $ids );
	$assert_same( 5004, count( $all_reviews ), 'Reviews are still capped at 5,000.' );
	$assert( abs( $builder->summary( $report['rows'], $all_reviews )['total_cost'] - 0.012 ) < 0.0000001, 'Older review costs were omitted after more than 5,000 reviews.' );
	$volume_dom = $dashboard_dom( $render_dashboard( $filters, 2 ) );
	$assert_same( 50, $volume_dom->query( $question_table . '/tbody/tr' )->length, 'Dashboard question page size changed.' );
	$assert_same( 100, $volume_dom->query( $review_table . '/tbody/tr' )->length, 'Dashboard review display limit changed.' );
	$assert_same( '2', trim( $volume_dom->evaluate( 'string(//div[@class="tablenav-pages"]//span[@aria-current="page"])' ) ), 'Dashboard pagination current page changed.' );
	foreach ( $volume_dom->query( '//div[@class="tablenav-pages"]//a' ) as $link ) {
		parse_str( (string) wp_parse_url( $link->getAttribute( 'href' ), PHP_URL_QUERY ), $page_query );
		$assert( ! isset( $page_query['search'] ), 'Pagination restored the retired question filter.' );
		$assert_same( 'ehrman-ai-analytics', $page_query['page'] ?? '', 'Pagination changed the administration page.' );
	}

	// Invoke the deletion operation inside this transaction, then roll everything back.
	$metadata_run = wp_generate_uuid4();
	EhrmanBlogDiscovery\AI_Metadata_Usage::record( array( 'model' => 'gpt-5.6-sol', 'estimated_cost_usd' => 0.05 ), array( 'run_id' => $metadata_run, 'post_title' => $marker ), 'metadata_generation', true, '', true );
	$delete = new ReflectionMethod( AI_Analytics_Reset_Handler::class, 'delete_test_analytics' );
	$delete->invoke( new AI_Analytics_Reset_Handler() );
	$assert_same( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE run_id=%s', $tables['ai_usage'], $metadata_run ) ), 'Ask AI reset erased metadata-generation spending.' );
	$assert_same( 0, AI_Requests::analytics( array(), 1, 0 )['total'], 'Reset left active-method questions behind.' );
	foreach ( array( 'taxonomy', 'experiment' ) as $kind ) {
		$assert_same( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['ai_requests']} WHERE request_id=%s", $requests[ $kind ] ) ), 'Reset removed retired-method requests.' );
		$assert_same( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['ai_refinements']} WHERE refinement_id=%s", $review_ids[ $kind ] ) ), 'Reset removed retired-method reviews.' );
		$assert_same( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['ai_usage']} WHERE request_id=%s", $review_ids[ $kind ] ) ), 'Reset removed retired-method usage.' );
	}
	$assert_same( '0', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['ai_usage']} WHERE request_id IN (%s,%s,%s)", $requests['paid'], $review_ids['paid'], $retry ) ), 'Reset left active usage behind.' );
	if ( $has_legacy_feedback ) {
		$assert_same( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$legacy_feedback_table} WHERE question=%s", $marker ) ), 'Reset removed legacy feedback.' );
	}
	$assert( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['ai_usage']} WHERE request_id=''" ) > 0, 'Reset removed index preparation.' );
	$assert_same( '1', (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['ai_usage']} WHERE request_id=%s", $orphan ) ), 'Reset removed unrelated usage.' );
} finally {
	$wpdb->query( 'ROLLBACK' );
	$_GET = $saved_get;
	wp_set_current_user( $saved_user );
}

// A guest cannot render, export or reset analytics. Do not invoke a privileged reset.
$die = static fn() => static function ( $message ) { throw new RuntimeException( (string) $message ); };
add_filter( 'wp_die_handler', $die );
try {
	foreach ( array( 'refinements', 'unsupported' ) as $dataset ) {
		$blocked = false;
		try {
			$exporter->export( array(), $dataset );
		} catch ( RuntimeException $error ) {
			$blocked = str_contains( $error->getMessage(), 'not available' );
		}
		$assert( $blocked, 'Unsupported analytics export was not rejected: ' . $dataset );
	}
	wp_set_current_user( 0 );
	ob_start();
	AI_Analytics_Page::render();
	$assert_same( '', ob_get_clean(), 'Guest could render analytics.' );
	foreach ( array( 'export_csv', 'reset_test_analytics' ) as $action ) {
		$blocked = false;
		try {
			AI_Analytics_Page::$action();
		} catch ( RuntimeException $error ) {
			$blocked = str_contains( $error->getMessage(), 'not allowed' );
		}
		$assert( $blocked, 'Guest could invoke analytics action: ' . $action );
	}
} finally {
	remove_filter( 'wp_die_handler', $die );
	wp_set_current_user( $saved_user );
}
