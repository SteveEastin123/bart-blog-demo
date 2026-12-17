<?php
/** Runs as an isolated HTTP stub for Apache, and as the timing client under WP-CLI. */

use EhrmanBlogDiscovery\AI_Candidate_Reviewer;
use EhrmanBlogDiscovery\Embedding_Service;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL
    || ! DISABLE_WP_CRON || '1' !== getenv( 'EHRMAN_MIGRATION_ISOLATED' )
    || 'isolated-performance-placeholder' !== getenv( 'OPENAI_API_KEY' ) || 'http://127.0.0.1' !== home_url() ) {
    throw new RuntimeException( 'Benchmarks require the temporary upgrade environment.' );
}
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    // Keep the real REST controller, database ranking, cache and reporting path.
    // Never send a request off the disposable site.
    add_filter( 'pre_http_request', static function ( $pre, $params, $url ) {
        if ( 'https://api.openai.com/v1/embeddings' === $url ) {
            $vector = array_fill( 0, Embedding_Service::dimensions(), 0.0 );
            $vector[0] = 1.0;
            $data = array(
                'model' => Embedding_Service::model_id(),
                'data' => array( array( 'index' => 0, 'embedding' => $vector ) ),
                'usage' => array( 'prompt_tokens' => 12, 'total_tokens' => 12 ),
            );
        } elseif ( 'https://api.openai.com/v1/responses' === $url ) {
            $input = json_decode( $params['body'], true, 512, JSON_THROW_ON_ERROR );
            $parts = explode( "\n\nCandidate posts:\n", $input['input'], 2 );
            $posts = json_decode( $parts[1], true, 512, JSON_THROW_ON_ERROR );
            $ids = array_column( array_slice( $posts, 0, 5 ), 'id' );
            $result = 'ordered' === AI_Candidate_Reviewer::result_grouping()
                ? array( 'selected_ids' => $ids )
                : array( 'selected_posts' => array_map( static fn( $id ) => array( 'id' => $id, 'relevance_tier' => 'direct' ), $ids ) );
            $data = array(
                'model' => $input['model'], 'output_text' => wp_json_encode( $result ),
                'usage' => array( 'input_tokens' => 100, 'output_tokens' => 10, 'total_tokens' => 110 ),
            );
        } else {
            // WordPress also checks for updates with non-JSON form data. The isolated
            // site's WP_HTTP_BLOCK_EXTERNAL setting handles those requests.
            return $pre;
        }
        return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => wp_json_encode( $data ) );
    }, PHP_INT_MAX, 3 );
    return;
}
// WP-CLI first loads the test as a must-use plugin; only its explicit eval-file runs the client.
if ( str_contains( __FILE__, '/mu-plugins/' ) ) {
    return;
}
$samples = (int) $args[0];
$user = get_user_by( 'login', 'upgrade-check' );
if ( ! $user || ! user_can( $user, 'manage_options' ) || $samples < 4 ) {
    throw new RuntimeException( 'Expected the isolated test administrator and a valid sample size.' );
}
$expiry = time() + 1800;
$token = WP_Session_Tokens::get_instance( $user->ID )->create( $expiry );
$cookie = AUTH_COOKIE . '=' . wp_generate_auth_cookie( $user->ID, $expiry, 'auth', $token )
    . '; ' . LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( $user->ID, $expiry, 'logged_in', $token );
$api = '/wp-json/ehrman-discovery/v1/';
$admin = '/wp-admin/admin.php?page=ehrman-';
$cases = array(
    'Autocomplete' => array( $api . 'suggestions?q=', 'suggest', array( 'lu', 'jes', 'pau', 'mar', 'tex' ) ),
    'Keyword' => array( $api . 'search?sort=ranked&term%5B%5D=', 'search', array( 'Luke', 'Paul', 'Jesus' ) ),
    'Browse subjects' => array( '/browse-topics/', 'ebd_subject=' ),
    'Browse category' => array( '/browse-topics/?ebd_subject=jesus-the-gospels-and-acts&ebd_category=historical-jesus', 'ebd_topic=' ),
    'Ask AI (local)' => array( $api . 'semantic-search', 'ask' ),
    'Manage topics' => array( $admin . 'search-organization&tab=topics&view=all', 'ehrman-organization__topics' ),
    'Post metadata' => array( $admin . 'post-ingestion', 'Post Metadata' ),
    'AI analytics' => array( $admin . 'ai-analytics&tab=overview', 'AI Analytics' ),
);
$failures = array();
echo "Local HTTP timings (ms), excluding browser rendering and external AI time.\n";
// Keep PHP startup separate from the first measured autocomplete series.
$cold = curl_init( home_url( $api . 'suggestions?q=lu' ) );
curl_setopt_array( $cold, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_PROXY => '' ) );
for ( $i = 0; $i < 6; ++$i ) {
    if ( ! curl_exec( $cold ) || 200 !== curl_getinfo( $cold, CURLINFO_RESPONSE_CODE ) ) {
        throw new RuntimeException( 'Startup request failed.' );
    }
    if ( 0 === $i ) {
        printf( "First autocomplete request: %.1f ms\n", curl_getinfo( $cold, CURLINFO_TOTAL_TIME_T ) / 1000 );
    }
}
foreach ( $cases as $name => $case ) {
    [ $path, $kind ] = $case;
    $choices = $case[2] ?? array( '' );
    foreach ( array( 1, 2 ) as $concurrency ) {
        $times = array();
        $pool = curl_multi_init();
        // Discard one warm-up batch; vary inputs and use a fresh Ask AI question per request.
        for ( $offset = -$concurrency; $offset < $samples; $offset += $concurrency ) {
            $batch = array();
            for ( $i = $offset; $i < min( $offset + $concurrency, $samples ); ++$i ) {
                $url = home_url( $path . $choices[abs( $i ) % count( $choices )] );
                $http = curl_init( $url );
                curl_setopt_array( $http, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_PROXY => '' ) );
                if ( str_starts_with( $path, '/wp-admin/' ) ) {
                    curl_setopt( $http, CURLOPT_COOKIE, $cookie );
                }
                if ( 'ask' === $kind ) {
                    curl_setopt( $http, CURLOPT_HTTPHEADER, array( 'Content-Type: application/json' ) );
                    curl_setopt( $http, CURLOPT_POSTFIELDS, wp_json_encode( array( 'question' => 'What does Luke say about Jesus? Test ' . wp_generate_uuid4() ) ) );
                }
                curl_multi_add_handle( $pool, $http );
                $batch[] = $http;
            }
            do {
                $status = curl_multi_exec( $pool, $running );
                if ( $running ) {
                    curl_multi_select( $pool, 1 );
                }
            } while ( $running && CURLM_OK === $status );
            foreach ( $batch as $http ) {
                $body = (string) curl_multi_getcontent( $http );
                $code = curl_getinfo( $http, CURLINFO_RESPONSE_CODE );
                $data = json_decode( $body, true );
                $valid = match ( $kind ) {
                    'suggest' => is_array( $data ) && ! empty( $data[0] ),
                    'search' => ! empty( $data['posts'] ),
                    'ask' => ! empty( $data['posts'] ) && ! empty( $data['refined'] ),
                    default => str_contains( $body, $kind ) && ! str_contains( $body, 'id="loginform"' ),
                };
                if ( 200 !== $code || ! $valid || curl_errno( $http ) || CURLM_OK !== $status ) {
                    $failures[$name] = 'HTTP ' . $code . ' ' . curl_error( $http ) . ' ' . ( $data['code'] ?? 'unexpected content' );
                } elseif ( $offset >= 0 ) {
                    $times[] = curl_getinfo( $http, CURLINFO_TOTAL_TIME_T ) / 1000;
                }
                curl_multi_remove_handle( $pool, $http );
            }
            if ( isset( $failures[$name] ) ) {
                break;
            }
        }
        curl_multi_close( $pool );
        if ( isset( $failures[$name] ) ) {
            echo $name . ': ' . $failures[$name] . "\n";
            break;
        }
        sort( $times );
        printf( "%-18s users=%d n=%d median=%.1f p95=%.1f max=%.1f\n", $name, $concurrency, count( $times ),
            $times[(int) ceil( $samples / 2 ) - 1], $times[(int) ceil( $samples * 0.95 ) - 1], max( $times ) );
    }
}
if ( $failures ) {
    throw new RuntimeException( 'Invalid performance responses: ' . implode( ', ', array_keys( $failures ) ) );
}
