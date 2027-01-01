<?php
define( 'ABSPATH', __DIR__ );

$webflow_test_settings = array(
    'webflow_embed_enabled' => true,
    'webflow_embed_origins' => array( 'https://shop.example.com', 'https://preview.example.com:8443' ),
);

function add_action() {}

function get_option( $name, $default = false ) {
    global $webflow_test_settings;
    return 'nafcorp_ai_intake_settings' === $name ? $webflow_test_settings : $default;
}

function wp_parse_url( $url, $component = -1 ) {
    return parse_url( $url, $component );
}

function sanitize_text_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}

function sanitize_key( $value ) {
    return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function wp_unslash( $value ) {
    return $value;
}

function site_url( $path = '/' ) {
    return 'https://wordpress.example.com' . $path;
}

function wp_salt( $scheme = 'auth' ) {
    return 'test-secret-' . $scheme;
}

function wp_doing_ajax() {
    return true;
}

function nafcorp_clean_path( $path ) {
    $path = strtolower( trim( (string) $path ) );
    return '' === $path ? '/' : '/' . trim( $path, '/' );
}

function nafcorp_state_hold( $key, $value = null ) {
    static $held = array();
    if ( func_num_args() > 1 ) {
        $held[ $key ] = $value;
    }
    return $held[ $key ] ?? null;
}

function expect_webflow_test( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require dirname( __DIR__ ) . '/includes/webflow-embed.php';

expect_webflow_test(
    'https://example.com' === nafcorp_webflow_normalize_origin( ' HTTPS://Example.COM:443/ ' ),
    'Origins are normalized to a lowercase HTTPS origin without the default port.'
);
expect_webflow_test(
    'https://example.com:8443' === nafcorp_webflow_normalize_origin( 'https://example.com:8443' ),
    'Non-default HTTPS ports remain part of the origin.'
);
expect_webflow_test(
    '' === nafcorp_webflow_normalize_origin( 'http://example.com' )
        && '' === nafcorp_webflow_normalize_origin( 'https://example.com/path' )
        && '' === nafcorp_webflow_normalize_origin( 'https://user@example.com' )
        && '' === nafcorp_webflow_normalize_origin( 'https://example.com?next=1' ),
    'Insecure or non-origin URLs are rejected.'
);

$many_origins = array();
for ( $index = 1; $index <= 11; $index++ ) {
    $many_origins[] = 'https://site' . $index . '.example.com';
}
$normalized = nafcorp_webflow_normalize_origins( implode( "\n", array_merge( $many_origins, array( 'https://site1.example.com' ) ) ) );
expect_webflow_test( 10 === count( $normalized ), 'At most 10 unique origins are accepted.' );
expect_webflow_test(
    in_array( 'https://shop.example.com', nafcorp_webflow_allowed_origins(), true ),
    'An enabled embed accepts a configured origin.'
);

$token = nafcorp_webflow_issue_session_token( 'https://shop.example.com' );
expect_webflow_test(
    preg_match( '/^[a-f0-9]{32}\.[a-f0-9]{64}$/', $token )
        && is_string( nafcorp_webflow_session_id( $token, 'https://shop.example.com' ) ),
    'A signed session token validates for its configured origin.'
);
expect_webflow_test(
    false === nafcorp_webflow_session_id( $token, 'https://preview.example.com:8443' ),
    'A session token cannot be reused on another configured origin.'
);

$_SERVER['HTTP_ORIGIN'] = 'https://shop.example.com';
$_REQUEST['action'] = 'nafcorp_chat_message';
$_POST['visitor_token'] = $token;
$_POST['page_path'] = '/Pricing?campaign=test';
nafcorp_webflow_apply_request_context();
expect_webflow_test(
    nafcorp_webflow_session_id( $token, 'https://shop.example.com' ) === nafcorp_state_hold( 'override' )
        && '/pricing' === nafcorp_state_hold( 'webflow_page_path' ),
    'Allowed widget requests bind the verified visitor state and cleaned page path.'
);

$parts = explode( '.', $token );
$parts[1] = substr( $parts[1], 0, -1 ) . ( '0' === substr( $parts[1], -1 ) ? '1' : '0' );
expect_webflow_test(
    false === nafcorp_webflow_session_id( implode( '.', $parts ), 'https://shop.example.com' ),
    'Tampered session signatures are rejected.'
);

$webflow_test_settings['webflow_embed_enabled'] = false;
expect_webflow_test(
    array() === nafcorp_webflow_allowed_origins()
        && false === nafcorp_webflow_session_id( $token, 'https://shop.example.com' ),
    'Disabling the embed revokes origin and token validation.'
);

fwrite( STDOUT, "Webflow embed tests passed.\n" );
