<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
    private $code;

    public function __construct( $code, $message = '' ) {
        $this->code = $code;
    }

    public function get_error_code() {
        return $this->code;
    }
}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function __( $text, $domain = '' ) {
    return $text;
}

function add_action() {}

function absint( $value ) {
    return abs( (int) $value );
}

function current_time( $type, $gmt = false ) {
    return gmdate( 'Y-m-d H:i:s' );
}

function wp_json_encode( $value ) {
    return json_encode( $value );
}

function sanitize_text_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}

function sanitize_textarea_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}

function sanitize_email( $value ) {
    return filter_var( (string) $value, FILTER_SANITIZE_EMAIL );
}

function nafcorp_table( $name ) {
    return 'wp_nafcorp_' . $name;
}

function nafcorp_hubspot_token() {
    return 'test-token';
}

function nafcorp_hubspot_settings() {
    return array( 'portal_id' => 12345 );
}

$hubspot_ticket_responses = array();
$hubspot_ticket_calls     = array();
$hubspot_ticket_events    = array();

function nafcorp_hubspot_request( $method, $path, $body = null, $token = '' ) {
    global $hubspot_ticket_responses, $hubspot_ticket_calls;
    $hubspot_ticket_calls[] = array( 'method' => $method, 'path' => $path, 'body' => $body );
    return array_shift( $hubspot_ticket_responses );
}

function wp_next_scheduled( $hook, $args = array() ) {
    global $hubspot_ticket_events;
    foreach ( $hubspot_ticket_events as $event ) {
        if ( $hook === $event['hook'] && $args === $event['args'] ) {
            return $event['time'];
        }
    }
    return false;
}

function wp_schedule_single_event( $time, $hook, $args = array() ) {
    global $hubspot_ticket_events;
    $hubspot_ticket_events[] = array( 'time' => $time, 'hook' => $hook, 'args' => $args );
    return true;
}

function expect_hubspot_ticket( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

class HubspotTicketTestDb {
    public $last_error = '';
    public $messages   = array();
    public $conversations = array();

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query       = preg_replace( '/%[idsf]/', $replacement, $query, 1 );
        }
        return $query;
    }

    public function get_row( $query, $format = null ) {
        if ( false !== strpos( $query, 'wp_nafcorp_messages' ) && preg_match( '/id = ([0-9]+)/', $query, $match ) ) {
            return $this->messages[ (int) $match[1] ] ?? null;
        }
        if ( false !== strpos( $query, 'wp_nafcorp_conversations' ) && preg_match( '/id = ([0-9]+)/', $query, $match ) ) {
            return $this->conversations[ (int) $match[1] ] ?? null;
        }
        return null;
    }

    public function update( $table, $data, $where, $data_formats = null, $where_formats = null ) {
        if ( 'wp_nafcorp_messages' !== $table || ! isset( $this->messages[ $where['id'] ] ) ) {
            return false;
        }
        $this->messages[ $where['id'] ]['meta'] = $data['meta'];
        return 1;
    }
}

$wpdb = new HubspotTicketTestDb();
$wpdb->messages[21] = array(
    'id'              => 21,
    'conversation_id' => 7,
    'body'            => "Refund delay\n\nThe refund has not arrived.",
    'meta'            => wp_json_encode( array( 'aiSuggested' => true, 'hubspotTicket' => array( 'provider' => 'hubspot', 'status' => 'pending', 'attempts' => 0 ), 'consentAt' => '2026-12-30 10:00:00' ) ),
);
$wpdb->messages[22] = array(
    'id'              => 22,
    'conversation_id' => 7,
    'body'            => 'A visitor message',
    'meta'            => wp_json_encode( array( 'offlineMessage' => true ) ),
);
$wpdb->messages[23] = array(
    'id'              => 23,
    'conversation_id' => 7,
    'body'            => 'A local-only AI ticket',
    'meta'            => wp_json_encode( array( 'aiSuggested' => true ) ),
);
$wpdb->messages[24] = array(
    'id'              => 24,
    'conversation_id' => 7,
    'body'            => 'A ticket after automatic retries',
    'meta'            => wp_json_encode(
        array(
            'aiSuggested'   => true,
            'hubspotTicket' => array( 'provider' => 'hubspot', 'status' => 'failed', 'attempts' => 5, 'error' => 'network' ),
        )
    ),
);
$wpdb->conversations[7] = array(
    'id'            => 7,
    'visitor_name'  => 'Ada Visitor',
    'visitor_email' => 'ada@example.test',
    'visitor_phone' => '+12025550123',
    'priority'      => 'urgent',
);

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'hubspot-tickets.php';

expect_hubspot_ticket( is_wp_error( nafcorp_hubspot_ticket_queue( 7, 22 ) ), 'ordinary offline messages cannot be queued as AI tickets' );
expect_hubspot_ticket( is_wp_error( nafcorp_hubspot_ticket_queue( 7, 23 ) ), 'local-only AI tickets cannot be sent to HubSpot by a retry request' );
expect_hubspot_ticket( true === nafcorp_hubspot_ticket_queue( 7, 21 ), 'confirmed AI tickets are queued' );
expect_hubspot_ticket( 1 === count( $hubspot_ticket_events ), 'the initial send is scheduled' );

$hubspot_ticket_responses[] = array( 'code' => 201, 'body' => array( 'id' => '9001' ) );
nafcorp_hubspot_ticket_send( 7, 21, 0 );
$message_meta = json_decode( $wpdb->messages[21]['meta'], true );
$state        = nafcorp_hubspot_ticket_state( $message_meta );
expect_hubspot_ticket( 'sent' === $state['status'] && '9001' === $state['id'], 'the external ID and sent state are saved' );
expect_hubspot_ticket( false !== strpos( $hubspot_ticket_calls[0]['body']['properties']['subject'], 'PCB7M21' ), 'the HubSpot subject contains an idempotency reference' );
expect_hubspot_ticket( 'HIGH' === $hubspot_ticket_calls[0]['body']['properties']['hs_ticket_priority'], 'urgent WordPress tickets map to high HubSpot priority' );
expect_hubspot_ticket( 'https://app.hubspot.com/contacts/12345/record/0-5/9001' === nafcorp_hubspot_ticket_url( '9001' ), 'the HubSpot ticket link uses the saved portal and record ID' );

$wpdb->messages[21]['meta'] = wp_json_encode( array( 'aiSuggested' => true, 'hubspotTicket' => array( 'provider' => 'hubspot', 'status' => 'pending', 'attempts' => 0 ) ) );
$hubspot_ticket_events      = array();
$hubspot_ticket_calls       = array();
$hubspot_ticket_responses  = array( new WP_Error( 'timeout', 'Request timed out.' ) );
nafcorp_hubspot_ticket_queue( 7, 21 );
nafcorp_hubspot_ticket_send( 7, 21, 0 );
$message_meta = json_decode( $wpdb->messages[21]['meta'], true );
expect_hubspot_ticket( 'pending' === nafcorp_hubspot_ticket_state( $message_meta )['status'], 'transient failures remain pending for retry' );
expect_hubspot_ticket( 2 === count( $hubspot_ticket_events ), 'a transient failure schedules a retry' );
$hubspot_ticket_responses[] = array(
    'code' => 200,
    'body' => array(
        'results' => array(
            array(
                'id'         => '9002',
                'properties' => array( 'subject' => 'Refund delay [PCB7M21]' ),
            ),
        ),
    ),
);
nafcorp_hubspot_ticket_send( 7, 21, 1 );
$message_meta = json_decode( $wpdb->messages[21]['meta'], true );
expect_hubspot_ticket( 'sent' === nafcorp_hubspot_ticket_state( $message_meta )['status'], 'a retry finds an already-created ticket by its stable reference' );
expect_hubspot_ticket( 2 === count( $hubspot_ticket_calls ), 'the retry searches instead of creating a duplicate ticket' );

$wpdb->messages[21]['meta'] = wp_json_encode( array( 'aiSuggested' => true, 'hubspotTicket' => array( 'provider' => 'hubspot', 'status' => 'pending', 'attempts' => 0 ) ) );
$hubspot_ticket_events      = array();
$hubspot_ticket_calls       = array();
$hubspot_ticket_responses  = array( array( 'code' => 403, 'body' => array() ) );
nafcorp_hubspot_ticket_queue( 7, 21 );
nafcorp_hubspot_ticket_send( 7, 21, 0 );
$message_meta = json_decode( $wpdb->messages[21]['meta'], true );
$state        = nafcorp_hubspot_ticket_state( $message_meta );
expect_hubspot_ticket( 'failed' === $state['status'] && 'permission' === $state['error'], 'missing HubSpot ticket permissions are surfaced as a final failure' );
expect_hubspot_ticket( 1 === count( $hubspot_ticket_events ), 'permission failures do not retry automatically' );

$hubspot_ticket_events = array();
expect_hubspot_ticket( true === nafcorp_hubspot_ticket_queue( 7, 24 ), 'an exhausted automatic retry can be manually retried' );
$last_event = end( $hubspot_ticket_events );
expect_hubspot_ticket( 4 === $last_event['args'][2], 'manual retries stay within the bounded attempt range and still search first' );

echo "HubSpot ticket sync checks passed.\n";
