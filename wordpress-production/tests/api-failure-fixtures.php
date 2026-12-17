<?php
/** Synthetic WordPress HTTP failures shared by publishing and reader searches. */

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

$rejection = static function ( int $status, string $code ): array {
	return array(
		'response' => array( 'code' => $status ),
		'headers'  => array( 'retry-after' => '1' ),
		'body'     => wp_json_encode( array( 'error' => array(
			'code' => $code, 'type' => $code, 'message' => 'private-test-detail: ' . $code,
		) ) ),
	);
};
return array(
	'invalid key'  => $rejection( 401, 'invalid_api_key' ),
	'no credit'    => $rejection( 429, 'insufficient_quota' ),
	'rate limit'   => $rejection( 429, 'rate_limit_exceeded' ),
	'interruption' => new WP_Error( 'http_request_failed', 'private-test-detail: connection lost after send' ),
);
