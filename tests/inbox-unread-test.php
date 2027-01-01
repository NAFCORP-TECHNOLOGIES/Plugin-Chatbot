<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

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

function nafcorp_table( $name ) {
    return 'wp_nafcorp_' . $name;
}

class InboxUnreadTestDb {
    public $last_error = '';
    public $last_query = '';
    public $fail = false;
    public $rows = array(
        array( 'conversation_id' => 41, 'unread_count' => 3 ),
        array( 'conversation_id' => 43, 'unread_count' => 2 ),
    );

    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        foreach ( $args as $arg ) {
            $replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query       = preg_replace( '/%[idsf]/', $replacement, $query, 1 );
        }
        return $query;
    }

    public function get_results( $query, $format = null ) {
        $this->last_query = $query;
        $this->last_error = $this->fail ? 'Database unavailable.' : '';
        return $this->fail ? array() : $this->rows;
    }
}

function expect_unread( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$wpdb = new InboxUnreadTestDb();
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'inbox.php';

$counts = nafcorp_inbox_unread_counts( array( 41, '41', 42, 43, 'not-an-id' ) );
expect_unread( array( 41 => 3, 42 => 0, 43 => 2 ) === $counts, 'unread counts include zero-count chats and ignore duplicate or invalid IDs' );
expect_unread( false !== strpos( $wpdb->last_query, 'm.id > c.team_seen_id' ), 'only messages newer than the saved seen id are counted' );
expect_unread( false !== strpos( $wpdb->last_query, "m.sender = 'visitor'" ), 'team messages are not counted as unread' );

expect_unread( array() === nafcorp_inbox_unread_counts( array( 0, 'bad' ) ), 'empty ID lists do not query the database' );

$wpdb->fail = true;
expect_unread( is_wp_error( nafcorp_inbox_unread_counts( array( 41 ) ) ), 'database errors are returned explicitly' );

echo "Inbox unread checks passed.\n";
