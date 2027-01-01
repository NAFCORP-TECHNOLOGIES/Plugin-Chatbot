<?php
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
    private $message;

    public function __construct( $code, $message = '' ) {
        $this->message = $message;
    }

    public function get_error_message() {
        return $this->message;
    }
}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function __( $text, $domain = '' ) {
    return $text;
}

function add_action() {}
function add_filter() {}

function nafcorp_sanitize_allowed_key( $value, $allowed, $default ) {
    return in_array( $value, $allowed, true ) ? $value : $default;
}

$pending_action = array();
$created_tickets = array();

function nafcorp_state_get( $key, $default = null ) {
    global $pending_action;
    return 'nafcorp_action_pending' === $key ? $pending_action : $default;
}

function nafcorp_state_set( $key, $value ) {
    global $pending_action;
    if ( 'nafcorp_action_pending' === $key ) {
        $pending_action = $value;
    }
}

function nafcorp_actions_ctx() {
    return array( 'ticket' => true );
}

function nafcorp_action_log_add() {}
function nafcorp_chat_history_add() {}

function nafcorp_ticket_create( $data, $options ) {
    global $created_tickets;
    $created_tickets[] = array( 'data' => $data, 'options' => $options );
    return array( 'conversation' => 7, 'hubspot_sync' => ! empty( $options['send_to_hubspot'] ) ? 'queued' : '' );
}

function expect_ticket_confirm( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'agent-actions.php';
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'chatbot-rules.php';

expect_ticket_confirm( 'builtin' === nafcorp_builder_defaults()['action_ticket_destination'], 'the default ticket destination stays in WordPress' );

$pending_action = array(
    'token'       => 'dismiss-token',
    'kind'        => 'ticket',
    'data'        => array( 'subject' => 'Refund delay' ),
    'destination' => 'hubspot',
    'at'          => time(),
);
nafcorp_action_confirm( 'dismiss-token', 'dismiss' );
expect_ticket_confirm( 0 === count( $created_tickets ), 'dismissing the confirmation does not create or send a ticket' );

$pending_action = array(
    'token'       => 'confirm-token',
    'kind'        => 'ticket',
    'data'        => array( 'subject' => 'Refund delay' ),
    'destination' => 'hubspot',
    'at'          => time(),
);
nafcorp_action_confirm( 'confirm-token', 'confirm' );
expect_ticket_confirm( 1 === count( $created_tickets ), 'the ticket is created only after confirmation' );
expect_ticket_confirm( true === $created_tickets[0]['options']['ai'], 'the confirmed ticket is marked as AI-created' );
expect_ticket_confirm( true === $created_tickets[0]['options']['send_to_hubspot'], 'the visitor-confirmed HubSpot destination is passed to ticket creation' );

$pending_action = array(
    'token'       => 'local-token',
    'kind'        => 'ticket',
    'data'        => array( 'subject' => 'Refund delay' ),
    'destination' => 'builtin',
    'at'          => time(),
);
nafcorp_action_confirm( 'local-token', 'confirm' );
expect_ticket_confirm( false === $created_tickets[1]['options']['send_to_hubspot'], 'the default local-only destination does not request HubSpot delivery' );

echo "HubSpot ticket confirmation checks passed.\n";
