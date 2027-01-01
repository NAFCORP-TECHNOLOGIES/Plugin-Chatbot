<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
    private $message;

    public function __construct( $code, $message ) {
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

function current_time( $type, $gmt = false ) {
    return gmdate( 'Y-m-d H:i:s' );
}

function nafcorp_meta_settings() {
    return array(
        'wa' => array( 'ai' => true ),
        'fb' => array( 'ai' => true ),
    );
}

function nafcorp_meta_connected( $channel ) {
    return true;
}

function nafcorp_state_hold( $key, $value = null ) {
    static $held = array( 'override' => null, 'conversation' => 0 );
    if ( func_num_args() > 1 ) {
        $held[ $key ] = $value;
    }
    return $held[ $key ] ?? null;
}

function nafcorp_current_channel( $set = null, $contact = null, $get_contact = false ) {
    static $channel = '';
    static $current_contact = '';
    if ( null !== $set ) {
        $channel         = (string) $set;
        $current_contact = (string) $contact;
    }
    return $get_contact ? $current_contact : $channel;
}

function nafcorp_current_conversation_id( $create = true ) {
    return absint( nafcorp_state_hold( 'conversation' ) );
}

function nafcorp_get_session_visitor_profile() {
    return array( 'name' => '', 'email' => '', 'phone' => '' );
}

function nafcorp_set_session_visitor_profile( $profile ) {}

function nafcorp_inbox_team_has_chat() {
    return nafcorp_current_conversation_id( false );
}

function nafcorp_chat_history_add( $role, $text ) {
    global $whatsapp_handoff_messages;
    $whatsapp_handoff_messages[] = array(
        'role'            => $role,
        'text'            => $text,
        'conversation_id' => nafcorp_current_conversation_id( false ),
    );
}

function nafcorp_inbox_visitor_waiting( $conversation_id ) {}

function nafcorp_csat_channel_reply( $channel, $contact, $text ) {
    return false;
}

function nafcorp_channel_lead_from_message( $channel, $contact, $name, $text ) {}

function absint( $value ) {
    return abs( (int) $value );
}

function nafcorp_table( $name ) {
    return 'wp_nafcorp_' . $name;
}

class WhatsappHandoffTestDb {
    public $last_error = '';
    public $rows_affected = 0;
    public $handoffs = array();
    public $conversations = array(
        42 => array(
            'id'             => 42,
            'channel'        => 'website',
            'status'         => 'open',
            'handoff_reason' => '',
            'channel_contact' => '',
        ),
    );

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query       = preg_replace( '/%[idsf]/', $replacement, $query, 1 );
        }
        return $query;
    }

    public function insert( $table, $data, $formats = null ) {
        if ( 'wp_nafcorp_whatsapp_handoffs' !== $table ) {
            return false;
        }
        $this->handoffs[ $data['token_hash'] ] = $data + array(
            'used_at'          => null,
            'used_external_id' => '',
        );
        $this->rows_affected = 1;
        return 1;
    }

    public function get_row( $query, $format = null ) {
        $this->last_error = '';
        if ( preg_match( "/token_hash = '([a-f0-9]{64})'/", $query, $match ) ) {
            return $this->handoffs[ $match[1] ] ?? null;
        }
        if ( false !== strpos( $query, 'wp_nafcorp_conversations' ) && preg_match( '/id = ([0-9]+)/', $query, $match ) ) {
            return $this->conversations[ (int) $match[1] ] ?? null;
        }
        return null;
    }

    public function get_var( $query ) {
        $this->last_error = '';
        if ( preg_match( '/id = ([0-9]+)/', $query, $match ) ) {
            $id   = (int) $match[1];
            $row  = $this->conversations[ $id ] ?? null;
            $valid = $row && 'website' === $row['channel'] && 'open' === $row['status'] && 'whatsapp_continuation' !== $row['handoff_reason'];
            return $valid ? $id : null;
        }
        if ( preg_match( "/channel_contact = '([^']+)'/", $query, $match ) ) {
            foreach ( $this->conversations as $row ) {
                if ( 'website' === $row['channel'] && 'open' === $row['status'] && 'whatsapp_continuation' === $row['handoff_reason'] && $match[1] === $row['channel_contact'] ) {
                    return $row['id'];
                }
            }
        }
        return null;
    }

    public function query( $query ) {
        $this->last_error = '';
        if ( preg_match( "/SET used_at = '([^']+)', used_external_id = '([^']+)' WHERE token_hash = '([a-f0-9]{64})'/", $query, $match ) ) {
            $hash = $match[3];
            if ( ! isset( $this->handoffs[ $hash ] ) || null !== $this->handoffs[ $hash ]['used_at'] ) {
                $this->rows_affected = 0;
                return 0;
            }
            $this->handoffs[ $hash ]['used_at']          = $match[1];
            $this->handoffs[ $hash ]['used_external_id'] = $match[2];
            $this->rows_affected                         = 1;
            return 1;
        }
        return 0;
    }

    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        $id = (int) $where['id'];
        if ( 'wp_nafcorp_conversations' !== $table || ! isset( $this->conversations[ $id ] ) ) {
            return false;
        }
        $this->conversations[ $id ] = array_merge( $this->conversations[ $id ], $data );
        $this->rows_affected        = 1;
        return 1;
    }
}

function expect_handoff( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$wpdb = new WhatsappHandoffTestDb();
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'whatsapp-handoff.php';
expect_handoff( function_exists( 'nafcorp_whatsapp_is_continuation' ), 'continuation helper is available as soon as the module loads' );
expect_handoff( function_exists( 'nafcorp_conversation_channel_label' ), 'conversation channel label helper is available as soon as the module loads' );

$token = nafcorp_whatsapp_handoff_create( 42 );
expect_handoff( is_string( $token ) && 48 === strlen( $token ), 'handoff uses a strong raw reference' );
expect_handoff( isset( $wpdb->handoffs[ hash( 'sha256', $token ) ] ), 'only the reference hash is stored' );
expect_handoff( $token === nafcorp_whatsapp_handoff_token( 'Hi [PC:' . $token . ']' ), 'reference is extracted from the prefilled message' );
expect_handoff( 'Hi there' === nafcorp_whatsapp_handoff_strip_token( 'Hi there [PC:' . $token . ']' ), 'reference is removed before saving the message' );

$conversation_id = nafcorp_whatsapp_handoff_consume( $token, 'wamid.123' );
expect_handoff( 42 === $conversation_id, 'valid reference resolves to the original conversation' );
expect_handoff( true === nafcorp_whatsapp_handoff_attach( $conversation_id, '15551234567' ), 'WhatsApp contact attaches to the website conversation' );
expect_handoff( 42 === (int) $wpdb->conversations[42]['id'], 'conversation id remains unchanged' );
expect_handoff( 'whatsapp_continuation' === $wpdb->conversations[42]['handoff_reason'], 'conversation records the WhatsApp continuation' );
expect_handoff( nafcorp_whatsapp_is_continuation( $wpdb->conversations[42] ), 'conversation is identified as a WhatsApp continuation' );
expect_handoff( 'Website and WhatsApp' === nafcorp_conversation_channel_label( $wpdb->conversations[42] ), 'conversation label includes both channels' );
expect_handoff( 42 === nafcorp_whatsapp_continuation_for_contact( '15551234567' ), 'later WhatsApp messages resolve to the same conversation' );
expect_handoff( 42 === nafcorp_whatsapp_handoff_consume( $token, 'wamid.123' ), 'Meta retry with the same message id is idempotent' );
expect_handoff( 0 === nafcorp_whatsapp_handoff_consume( $token, 'wamid.different' ), 'a used reference cannot attach another message' );

$expired_token = nafcorp_whatsapp_handoff_create( 42 );
$wpdb->conversations[42]['handoff_reason'] = '';
$wpdb->handoffs[ hash( 'sha256', $expired_token ) ]['expires_at'] = gmdate( 'Y-m-d H:i:s', time() - 60 );
expect_handoff( 0 === nafcorp_whatsapp_handoff_consume( $expired_token, 'wamid.expired' ), 'expired reference is rejected' );

require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'meta-channels.php';
$route_token = nafcorp_whatsapp_handoff_create( 42 );
$whatsapp_handoff_messages = array();
$error = nafcorp_meta_handle(
    array(
        'channel'     => 'whatsapp',
        'contact'     => '15551230000',
        'name'        => 'Visitor',
        'body'        => 'I need help with my order [PC:' . $route_token . ']',
        'kind'        => 'text',
        'external_id' => 'wamid.route',
    )
);
expect_handoff( '' === $error, 'inbound WhatsApp handoff message is processed' );
expect_handoff( 42 === $whatsapp_handoff_messages[0]['conversation_id'], 'WhatsApp webhook uses the original conversation id' );
expect_handoff( 'I need help with my order' === $whatsapp_handoff_messages[0]['text'], 'handoff reference is not saved in the transcript' );
expect_handoff( 0 === absint( nafcorp_state_hold( 'conversation' ) ), 'webhook restores request conversation state after processing' );

echo "WhatsApp handoff checks passed.\n";
