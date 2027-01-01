<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

function __( $text, $domain = '' ) {
    return $text;
}

function nafcorp_table( $name ) {
    return 'wp_nafcorp_' . $name;
}

class AnalyticsNewVisitorsTestDb {
    public $last_query = '';
    public $aggregate_query = '';

    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        return preg_replace_callback(
            '/%[idsf]/',
            function ( $match ) use ( &$args ) {
                $value = array_shift( $args );
                if ( '%i' === $match[0] ) {
                    return '`' . str_replace( '`', '', (string) $value ) . '`';
                }
                if ( '%d' === $match[0] ) {
                    return (string) (int) $value;
                }
                return "'" . addslashes( (string) $value ) . "'";
            },
            $query
        );
    }

    public function get_row( $query, $format = null ) {
        $this->last_query = $query;
        if ( false !== strpos( $query, 'AS chats' ) ) {
            $this->aggregate_query = $query;
            return array(
                'chats'        => 3,
                'visitors'     => 2,
                'new_visitors' => 1,
                'asked'        => 0,
                'resolved'     => 0,
                'with_lead'    => 0,
            );
        }
        return array( 'replied' => 0, 'seconds' => null, 'awaiting' => 0 );
    }

    public function get_var( $query ) {
        $this->last_query = $query;
        return 0;
    }

    public function get_results( $query, $format = null ) {
        $this->last_query = $query;
        return array();
    }
}

function expect_new_visitors( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$wpdb = new AnalyticsNewVisitorsTestDb();
require dirname( __DIR__ ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'analytics.php';

$totals = nafcorp_an_totals( '2026-12-01 00:00:00', '2026-12-02 00:00:00' );
expect_new_visitors( 1 === $totals['new_visitors'], 'new visitor total is exposed from the aggregate query' );
expect_new_visitors(
    false !== strpos( $wpdb->aggregate_query, 'COUNT(DISTINCT CASE WHEN c.is_returning = 0 AND c.visitor_key <> ' ),
    'new visitors count distinct, non-empty visitor keys marked as first-time'
);

expect_new_visitors( in_array( 'new_visitors', nafcorp_an_drill_kinds(), true ), 'new visitors has a supported drill-down kind' );
nafcorp_an_drill(
    array( 'start' => '2026-12-01 00:00:00', 'end' => '2026-12-02 00:00:00' ),
    '@whatsapp',
    'new_visitors'
);
expect_new_visitors(
    false !== strpos( $wpdb->last_query, "c.is_returning = 0 AND c.visitor_key <> ''" ),
    'new visitor drill-down excludes returning and unidentified conversations'
);
expect_new_visitors( false !== strpos( $wpdb->last_query, "c.channel = 'whatsapp'" ), 'new visitor drill-down respects the selected channel filter' );

echo "Analytics new visitor checks passed.\n";
