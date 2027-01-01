<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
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

function absint( $value ) {
    return abs( (int) $value );
}

function current_time( $type, $gmt = false ) {
    return gmdate( 'Y-m-d H:i:s' );
}

function nafcorp_table( $name ) {
    return 'wp_nafcorp_' . $name;
}

class VisitorChatStateTestDb {
    public $last_error = '';
    public $rows_affected = 0;
    public $states = array();
    public $memories = array( 42 => true );
    public $conversations = array( 42 => array( 'id' => 42, 'channel' => 'website' ) );

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query       = preg_replace( '/%[idsf]/', $replacement, $query, 1 );
        }
        return $query;
    }

    public function get_var( $query ) {
        $this->last_error = '';
        return false !== strpos( $query, 'wp_nafcorp_conversations' ) && false !== strpos( $query, '42' ) ? 42 : null;
    }

    public function get_row( $query, $format = null ) {
        $this->last_error = '';
        return false !== strpos( $query, 'wp_nafcorp_visitor_chat_states' ) ? ( $this->states[42] ?? null ) : null;
    }

    public function insert( $table, $data, $formats = null ) {
        if ( 'wp_nafcorp_visitor_chat_states' !== $table || isset( $this->states[ $data['conversation_id'] ] ) ) {
            return false;
        }
        $this->states[ $data['conversation_id'] ] = array(
            'trashed_at'             => $data['trashed_at'],
            'permanently_deleted_at' => null,
        );
        $this->rows_affected = 1;
        return 1;
    }

    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        $id = (int) $where['conversation_id'];
        if ( 'wp_nafcorp_visitor_chat_states' !== $table || ! isset( $this->states[ $id ] ) ) {
            return false;
        }
        foreach ( $data as $key => $value ) {
            $this->states[ $id ][ $key ] = $value;
        }
        $this->rows_affected = 1;
        return 1;
    }

    public function delete( $table, $where, $formats = null ) {
        $this->rows_affected = 0;
        if ( 'wp_nafcorp_conversation_memories' === $table ) {
            unset( $this->memories[ (int) $where['conversation_id'] ] );
            $this->rows_affected = 1;
            return 1;
        }
        return false;
    }
}

function expect_chat_state( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$wpdb = new VisitorChatStateTestDb();
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'chat-list.php';

expect_chat_state( true === nafcorp_chat_list_change_state( 42, 'trash' ), 'active chat moves to Trash' );
expect_chat_state( ! empty( $wpdb->states[42]['trashed_at'] ), 'Trash timestamp is saved' );
expect_chat_state( ! isset( $wpdb->memories[42] ), 'conversation memory is cleared on trash' );
expect_chat_state( isset( $wpdb->conversations[42] ), 'business conversation remains unchanged' );

expect_chat_state( true === nafcorp_chat_list_change_state( 42, 'restore' ), 'chat restores within its recovery window' );
expect_chat_state( null === $wpdb->states[42]['trashed_at'], 'restore clears the Trash timestamp' );
expect_chat_state( true === nafcorp_chat_list_change_state( 42, 'trash' ), 'restored chat can be trashed again' );

$wpdb->states[42]['trashed_at'] = gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS );
expect_chat_state( false === nafcorp_chat_list_change_state( 42, 'restore' ), 'expired chat cannot be restored' );
expect_chat_state( false === nafcorp_chat_list_change_state( 42, 'delete' ), 'expired chat cannot be permanently removed from Trash again' );

$wpdb->states[42]['trashed_at'] = gmdate( 'Y-m-d H:i:s' );
expect_chat_state( true === nafcorp_chat_list_change_state( 42, 'delete' ), 'chat can be permanently hidden from visitor history' );
expect_chat_state( ! empty( $wpdb->states[42]['permanently_deleted_at'] ), 'permanent-hide tombstone is saved' );
expect_chat_state( false === nafcorp_chat_list_change_state( 42, 'restore' ), 'permanently hidden chat cannot be restored' );
expect_chat_state( false === nafcorp_chat_list_change_state( 99, 'trash' ), 'unknown conversation cannot be changed' );

echo "Visitor chat state checks passed.\n";
