<?php
/**
 * Analytics: the figures behind the Analytics page (same rules as the
 * PluginChatBot app). Every query is limited to a date range on an indexed
 * column and grouped or capped, so it stays cheap on busy sites.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ period */

if ( ! function_exists( 'nafcorp_an_ranges' ) ) {
    function nafcorp_an_ranges() {
        return array(
            'today'     => __( 'Today', 'plug-chatbot' ),
            'yesterday' => __( 'Yesterday', 'plug-chatbot' ),
            '7'         => __( 'Last 7 days', 'plug-chatbot' ),
            '30'        => __( 'Last 30 days', 'plug-chatbot' ),
            '90'        => __( 'Last 90 days', 'plug-chatbot' ),
            '180'       => __( 'Last 180 days', 'plug-chatbot' ),
            '365'       => __( 'Last 365 days', 'plug-chatbot' ),
            'custom'    => __( 'Custom dates', 'plug-chatbot' ),
        );
    }
}

if ( ! defined( 'NAFCORP_AN_MAX_DAYS' ) ) {
    // Longest custom range, in days.
    define( 'NAFCORP_AN_MAX_DAYS', 731 );
}

if ( ! function_exists( 'nafcorp_an_period' ) ) {
    /**
     * The period to show in whole days of the site's time zone, the period
     * before it to compare with, and how the chart groups days.
     *
     * When the period includes today, the previous period is cut to the same
     * elapsed time, so a half-finished day is not compared with a full one.
     *
     * @param string   $range One of nafcorp_an_ranges().
     * @param string   $from  Y-m-d, for custom.
     * @param string   $to    Y-m-d, for custom.
     * @param int|null $now   Unix time, for tests.
     * @return array
     */
    function nafcorp_an_period( $range = '30', $from = '', $to = '', $now = null ) {
        $tz     = wp_timezone();
        $utc    = new DateTimeZone( 'UTC' );
        $now    = null === $now ? time() : (int) $now;
        $today  = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );
        $ranges = nafcorp_an_ranges();
        $range  = isset( $ranges[ $range ] ) ? (string) $range : '30';
        $notes  = array();

        $start = null;
        $last  = $today;
        if ( 'custom' === $range ) {
            $f = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $from, $tz );
            $t = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $to, $tz );
            if ( $f && $t ) {
                if ( $f > $t ) {
                    list( $f, $t ) = array( $t, $f );
                }
                if ( $t > $today ) {
                    $t = $today;
                }
                if ( $f > $t ) {
                    $f = $t;
                }
                $start = $f;
                $last  = $t;
                if ( (int) $start->diff( $last )->days + 1 > NAFCORP_AN_MAX_DAYS ) {
                    $start   = $last->modify( '-' . ( NAFCORP_AN_MAX_DAYS - 1 ) . ' days' );
                    $notes[] = 'range_limited';
                }
            } else {
                $range = '30';
            }
        }
        if ( null === $start ) {
            if ( 'today' === $range ) {
                $start = $today;
            } elseif ( 'yesterday' === $range ) {
                $start = $today->modify( '-1 day' );
                $last  = $start;
            } else {
                $start = $today->modify( '-' . ( (int) $range - 1 ) . ' days' );
            }
        }

        $days  = (int) $start->diff( $last )->days + 1;
        $end   = $last->modify( '+1 day' );
        $prev  = $start->modify( '-' . $days . ' days' );
        $s_ts  = $start->getTimestamp();
        $e_ts  = $end->getTimestamp();
        $p_ts  = $prev->getTimestamp();
        $cut   = $e_ts > $now;
        $pe_ts = $cut ? $p_ts + max( 0, $now - $s_ts ) : $s_ts;

        if ( 'custom' === $range ) {
            /* translators: 1: first day, 2: last day. */
            $label = sprintf( __( '%1$s – %2$s', 'plug-chatbot' ), wp_date( get_option( 'date_format' ), $s_ts ), wp_date( get_option( 'date_format' ), $last->getTimestamp() ) );
        } else {
            $label = $ranges[ $range ];
        }

        $fmt = static function ( $ts ) use ( $utc ) {
            return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
        };

        // Up to 92 days: one point a day; longer: 7-day steps from the first day.
        $step = $days <= 92 ? 1 : 7;

        return array(
            'range'      => $range,
            'label'      => $label,
            'days'       => $days,
            'from'       => $start->format( 'Y-m-d' ),
            'to'         => $last->format( 'Y-m-d' ),
            'start'      => $fmt( $s_ts ),
            'end'        => $fmt( min( $e_ts, max( $now, $s_ts ) ) ),
            'prev_from'  => $prev->format( 'Y-m-d' ),
            'prev_to'    => $start->modify( '-1 day' )->format( 'Y-m-d' ),
            'prev_start' => $fmt( $p_ts ),
            'prev_end'   => $fmt( $pe_ts ),
            'same_time'  => $cut,
            'step'       => $step,
            'buckets'    => (int) ceil( $days / $step ),
            'offset'     => (int) $tz->getOffset( new DateTimeImmutable( '@' . $now ) ),
            'notes'      => $notes,
        );
    }
}

if ( ! function_exists( 'nafcorp_an_period_from_request' ) ) {
    function nafcorp_an_period_from_request( $source ) {
        $range = isset( $source['range'] ) ? sanitize_key( wp_unslash( $source['range'] ) ) : '30';
        $from  = isset( $source['from'] ) ? sanitize_text_field( wp_unslash( $source['from'] ) ) : '';
        $to    = isset( $source['to'] ) ? sanitize_text_field( wp_unslash( $source['to'] ) ) : '';
        return nafcorp_an_period( $range, $from, $to );
    }
}

if ( ! function_exists( 'nafcorp_an_bot_from_request' ) ) {
    /**
     * Chosen chatbot (template id), '' for all, '-' for chats saved before
     * the chatbot was recorded.
     */
    function nafcorp_an_bot_from_request( $source ) {
        $bot = isset( $source['bot'] ) ? sanitize_text_field( wp_unslash( $source['bot'] ) ) : '';
        if ( '-' === $bot ) {
            return '-';
        }
        $bot = preg_replace( '/[^a-z0-9_]/', '', strtolower( $bot ) );
        return substr( (string) $bot, 0, 20 );
    }
}

if ( ! function_exists( 'nafcorp_an_channel_from_request' ) ) {
    /**
     * Chosen channel (website, whatsapp, messenger, instagram), '' for all.
     */
    function nafcorp_an_channel_from_request( $source ) {
        $channel = isset( $source['channel'] ) && is_scalar( $source['channel'] ) ? wp_unslash( $source['channel'] ) : '';
        return function_exists( 'nafcorp_report_channel_from' ) ? nafcorp_report_channel_from( $channel ) : '';
    }
}

if ( ! function_exists( 'nafcorp_an_scope' ) ) {
    /**
     * Chatbot and channel filters in one value for the queries:
     * "bot", "bot@channel" or "@channel". '' = everything.
     *
     * @param string $bot     Template id, '' or '-'.
     * @param string $channel Channel key or ''.
     * @return string
     */
    function nafcorp_an_scope( $bot, $channel = '' ) {
        return '' === (string) $channel ? (string) $bot : (string) $bot . '@' . $channel;
    }
}

if ( ! function_exists( 'nafcorp_an_scope_parts' ) ) {
    /**
     * The chatbot and channel inside a scope.
     *
     * @return array{0: string, 1: string}
     */
    function nafcorp_an_scope_parts( $scope ) {
        $parts = explode( '@', (string) $scope, 2 );
        return array( $parts[0], $parts[1] ?? '' );
    }
}

if ( ! function_exists( 'nafcorp_an_bot_names' ) ) {
    /**
     * Template id => name, for every chatbot (deleted ones included).
     */
    function nafcorp_an_bot_names() {
        $names = array();
        if ( function_exists( 'nafcorp_templates' ) ) {
            foreach ( nafcorp_templates() as $id => $template ) {
                $names[ $id ] = '' !== trim( (string) ( $template['name'] ?? '' ) ) ? (string) $template['name'] : __( 'Chatbot', 'plug-chatbot' );
            }
        }
        return $names;
    }
}

if ( ! function_exists( 'nafcorp_an_bot_name' ) ) {
    function nafcorp_an_bot_name( $id, $names = null ) {
        $names = null === $names ? nafcorp_an_bot_names() : $names;
        if ( '' === (string) $id || '-' === (string) $id ) {
            return __( 'Not recorded (older chats)', 'plug-chatbot' );
        }
        return $names[ $id ] ?? __( 'Removed chatbot', 'plug-chatbot' );
    }
}

/* ------------------------------------------------------------------ query helpers */

if ( ! function_exists( 'nafcorp_an_bot_sql' ) ) {
    /**
     * " AND c.template_id = %s" (and " AND c.channel = %s") with the
     * values, or nothing for all chatbots and channels.
     *
     * @param string $bot Scope from nafcorp_an_scope(), or a template id.
     * @return array{0: string, 1: array}
     */
    function nafcorp_an_bot_sql( $bot, $alias = 'c' ) {
        list( $template, $channel ) = nafcorp_an_scope_parts( $bot );
        $sql                        = '';
        $args                       = array();
        if ( '' !== $template ) {
            $sql   .= " AND {$alias}.template_id = %s";
            $args[] = '-' === $template ? '' : $template;
        }
        if ( '' !== $channel ) {
            $sql   .= " AND {$alias}.channel = %s";
            $args[] = $channel;
        }
        return array( $sql, $args );
    }
}

if ( ! function_exists( 'nafcorp_an_resolved_sql' ) ) {
    /**
     * A chat counts as resolved by the AI when the visitor asked something,
     * the team never joined, and no answer was unanswered or marked not
     * helpful (app rule). Needs the conversations table as "c".
     */
    function nafcorp_an_resolved_sql() {
        global $wpdb;
        return $wpdb->prepare(
            '(c.visitor_message_count > 0 AND c.agent_message_count = 0 AND c.handoff_at IS NULL AND c.handled_by = %s
              AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.conversation_id = c.id AND (r.flag = %s OR r.feedback = %s)))',
            'ai',
            nafcorp_table( 'messages' ),
            'unanswered',
            'down'
        );
    }
}

if ( ! function_exists( 'nafcorp_an_rate' ) ) {
    /**
     * Whole-number percentage, or null when there is nothing to divide by.
     */
    function nafcorp_an_rate( $part, $whole ) {
        return (int) $whole > 0 ? (int) round( (int) $part / (int) $whole * 100 ) : null;
    }
}

if ( ! function_exists( 'nafcorp_an_change' ) ) {
    /**
     * Percent change, or null when there is no earlier figure.
     */
    function nafcorp_an_change( $current, $previous ) {
        if ( null === $current || null === $previous || (float) $previous <= 0 || (float) $current < 0 ) {
            return null;
        }
        return (int) round( ( (float) $current - (float) $previous ) / (float) $previous * 100 );
    }
}

if ( ! function_exists( 'nafcorp_an_page_sql' ) ) {
    /**
     * The chat's page without query string or #part.
     */
    function nafcorp_an_page_sql() {
        return "SUBSTRING_INDEX(SUBSTRING_INDEX(c.source_url, '?', 1), '#', 1)";
    }
}

/* ------------------------------------------------------------------ figures */

if ( ! function_exists( 'nafcorp_an_totals' ) ) {
    /**
     * Headline figures for one window of time.
     *
     * @param string $start UTC datetime, inclusive.
     * @param string $end   UTC datetime, exclusive.
     * @param string $bot   Template id filter.
     * @return array<string,int|null>
     */
    function nafcorp_an_totals( $start, $end, $bot = '' ) {
        global $wpdb;
        $c = nafcorp_table( 'conversations' );
        $m = nafcorp_table( 'messages' );
        $l = nafcorp_table( 'leads' );

        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        $resolved                   = nafcorp_an_resolved_sql();
        $out                        = array();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(*) AS chats, COUNT(DISTINCT c.visitor_key) AS visitors,
                    COUNT(DISTINCT CASE WHEN c.is_returning = 0 AND c.visitor_key <> '' THEN c.visitor_key END) AS new_visitors,
                    SUM(c.visitor_message_count > 0) AS asked,
                    SUM({$resolved}) AS resolved, SUM(c.lead_id > 0) AS with_lead
                 FROM %i c WHERE c.created_at >= %s AND c.created_at < %s{$bot_sql}",
                array_merge( array( $c, $start, $end ), $bot_args )
            ),
            ARRAY_A
        );
        foreach ( array( 'chats', 'visitors', 'new_visitors', 'asked', 'resolved', 'with_lead' ) as $k ) {
            $out[ $k ] = (int) ( $row[ $k ] ?? 0 );
        }

        $join = '' === $bot ? '' : ' JOIN ' . esc_sql( $c ) . ' c ON c.id = m.conversation_id';
        $out['messages'] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i m{$join} WHERE m.created_at >= %s AND m.created_at < %s AND m.sender IN ('visitor', 'ai', 'agent'){$bot_sql}",
                array_merge( array( $m, $start, $end ), $bot_args )
            )
        );

        $ljoin        = '' === $bot ? '' : ' JOIN ' . esc_sql( $c ) . ' c ON c.id = l.conversation_id';
        $out['leads'] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i l{$ljoin} WHERE l.created_at >= %s AND l.created_at < %s{$bot_sql}",
                array_merge( array( $l, $start, $end ), $bot_args )
            )
        );

        $out['handoffs'] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i c WHERE c.handoff_at >= %s AND c.handoff_at < %s{$bot_sql}",
                array_merge( array( $c, $start, $end ), $bot_args )
            )
        );

        $feedback = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT m.feedback, COUNT(*) AS n FROM %i m{$join} WHERE m.feedback IN ('up', 'down') AND m.created_at >= %s AND m.created_at < %s{$bot_sql} GROUP BY m.feedback",
                array_merge( array( $m, $start, $end ), $bot_args )
            ),
            ARRAY_A
        );
        $out['up']   = 0;
        $out['down'] = 0;
        foreach ( (array) $feedback as $f ) {
            $out[ 'up' === $f['feedback'] ? 'up' : 'down' ] = (int) $f['n'];
        }

        // Team reply time: from the hand-off to the team's first reply after it.
        $reply = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT SUM(t.first_reply IS NOT NULL) AS replied, AVG(TIMESTAMPDIFF(SECOND, t.handoff_at, t.first_reply)) AS seconds,
                    SUM(t.first_reply IS NULL AND t.status = 'open') AS awaiting
                 FROM (SELECT c.handoff_at, c.status, (SELECT MIN(x.created_at) FROM %i x WHERE x.conversation_id = c.id AND x.sender = 'agent' AND x.created_at >= c.handoff_at) AS first_reply
                       FROM %i c WHERE c.handoff_at >= %s AND c.handoff_at < %s{$bot_sql}) t",
                array_merge( array( $m, $c, $start, $end ), $bot_args )
            ),
            ARRAY_A
        );
        // phpcs:enable
        $out['reply_chats']   = (int) ( $reply['replied'] ?? 0 );
        $out['reply_seconds'] = $out['reply_chats'] > 0 && null !== ( $reply['seconds'] ?? null ) ? (int) round( (float) $reply['seconds'] ) : null;
        $out['awaiting']      = (int) ( $reply['awaiting'] ?? 0 );

        $out['resolved_rate'] = nafcorp_an_rate( $out['resolved'], $out['asked'] );
        $out['lead_rate']     = nafcorp_an_rate( $out['with_lead'], $out['chats'] );
        $out['helpful_rate']  = nafcorp_an_rate( $out['up'], $out['up'] + $out['down'] );
        $out['handoff_rate']  = nafcorp_an_rate( $out['handoffs'], $out['asked'] );
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_metrics' ) ) {
    /**
     * The headline numbers, in order: key => label, unit, good direction.
     */
    function nafcorp_an_metrics() {
        return array(
            'chats'         => array( __( 'Conversations', 'plug-chatbot' ), 'number', 'up', __( 'Chats that started in this period.', 'plug-chatbot' ) ),
            'visitors'      => array( __( 'Unique visitors', 'plug-chatbot' ), 'number', 'up', __( 'Different browsers that chatted.', 'plug-chatbot' ) ),
            'messages'      => array( __( 'Messages', 'plug-chatbot' ), 'number', 'up', __( 'Messages from visitors, the AI and your team.', 'plug-chatbot' ) ),
            'leads'         => array( __( 'Leads', 'plug-chatbot' ), 'number', 'up', __( 'Contacts saved in this period.', 'plug-chatbot' ) ),
            'lead_rate'     => array( __( 'Lead conversion', 'plug-chatbot' ), 'percent', 'up', __( 'Share of chats that left their contact details.', 'plug-chatbot' ) ),
            'resolved_rate' => array( __( 'Resolved by AI', 'plug-chatbot' ), 'percent', 'up', __( 'Chats with a question that the AI handled alone: no team, no unanswered question, no answer marked not helpful.', 'plug-chatbot' ) ),
            'helpful_rate'  => array( __( 'Helpful replies', 'plug-chatbot' ), 'percent', 'up', __( 'Answers marked helpful, out of all answers visitors marked.', 'plug-chatbot' ) ),
            'handoffs'      => array( __( 'Handoffs', 'plug-chatbot' ), 'number', 'down', __( 'Chats passed to your team in this period.', 'plug-chatbot' ) ),
            'reply_seconds' => array( __( 'Team reply time', 'plug-chatbot' ), 'duration', 'down', __( 'Average time from the handoff to your team’s first reply. Chats still waiting are not included.', 'plug-chatbot' ) ),
            'time_saved'    => array( __( 'Time saved by AI', 'plug-chatbot' ), 'duration', 'up', __( 'Chats resolved by the AI times the minutes one chat takes your team (set on the Dashboard).', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_an_series' ) ) {
    /**
     * Chart points for one window: metric => list of values, one per step.
     *
     * @param string $start   UTC datetime.
     * @param string $end     UTC datetime.
     * @param string $base    First local day of the window (Y-m-d).
     * @param array  $p       Period (step, buckets, offset).
     * @param string $bot     Template id filter.
     * @return array<string,int[]>
     */
    function nafcorp_an_series( $start, $end, $base, $p, $bot = '' ) {
        global $wpdb;
        $c    = nafcorp_table( 'conversations' );
        $m    = nafcorp_table( 'messages' );
        $l    = nafcorp_table( 'leads' );
        $off  = (int) $p['offset'];
        $step = max( 1, (int) $p['step'] );
        $n    = max( 1, (int) $p['buckets'] );

        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );

        $bucket = static function ( $column ) use ( $wpdb, $off, $base, $step ) {
            return $wpdb->prepare( "FLOOR(DATEDIFF(DATE(DATE_ADD({$column}, INTERVAL %d SECOND)), %s) / %d)", $off, $base, $step ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
        };

        $join  = '' === $bot ? '' : ' JOIN ' . esc_sql( $c ) . ' c ON c.id = m.conversation_id';
        $ljoin = '' === $bot ? '' : ' JOIN ' . esc_sql( $c ) . ' c ON c.id = l.conversation_id';

        $queries = array(
            'chats'    => array( 'SELECT ' . $bucket( 'c.created_at' ) . " AS b, COUNT(*) AS v FROM %i c WHERE c.created_at >= %s AND c.created_at < %s{$bot_sql} GROUP BY b", $c ),
            'visitors' => array( 'SELECT ' . $bucket( 'c.created_at' ) . " AS b, COUNT(DISTINCT c.visitor_key) AS v FROM %i c WHERE c.created_at >= %s AND c.created_at < %s{$bot_sql} GROUP BY b", $c ),
            'messages' => array( 'SELECT ' . $bucket( 'm.created_at' ) . " AS b, COUNT(*) AS v FROM %i m{$join} WHERE m.created_at >= %s AND m.created_at < %s AND m.sender IN ('visitor', 'ai', 'agent'){$bot_sql} GROUP BY b", $m ),
            'leads'    => array( 'SELECT ' . $bucket( 'l.created_at' ) . " AS b, COUNT(*) AS v FROM %i l{$ljoin} WHERE l.created_at >= %s AND l.created_at < %s{$bot_sql} GROUP BY b", $l ),
            'handoffs' => array( 'SELECT ' . $bucket( 'c.handoff_at' ) . " AS b, COUNT(*) AS v FROM %i c WHERE c.handoff_at >= %s AND c.handoff_at < %s{$bot_sql} GROUP BY b", $c ),
        );

        $out = array();
        foreach ( $queries as $key => $q ) {
            $values = array_fill( 0, $n, 0 );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $rows = $wpdb->get_results( $wpdb->prepare( $q[0], array_merge( array( $q[1], $start, $end ), $bot_args ) ), ARRAY_A );
            foreach ( (array) $rows as $row ) {
                $i = (int) $row['b'];
                if ( $i >= 0 && $i < $n ) {
                    $values[ $i ] = (int) $row['v'];
                }
            }
            $out[ $key ] = $values;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_series_labels' ) ) {
    /**
     * The first day of each chart step, Y-m-d.
     */
    function nafcorp_an_series_labels( $p ) {
        $labels = array();
        $day    = new DateTimeImmutable( $p['from'] );
        for ( $i = 0; $i < (int) $p['buckets']; $i++ ) {
            $labels[] = $day->modify( '+' . ( $i * (int) $p['step'] ) . ' days' )->format( 'Y-m-d' );
        }
        return $labels;
    }
}

if ( ! function_exists( 'nafcorp_an_by_bot' ) ) {
    /**
     * Chats, leads and AI results per chatbot (top 15).
     *
     * @param array  $p       Period.
     * @param string $channel Channel filter, '' for all.
     */
    function nafcorp_an_by_bot( $p, $channel = '' ) {
        global $wpdb;
        $resolved = nafcorp_an_resolved_sql();
        $channel  = (string) $channel;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.template_id AS bot, COUNT(*) AS chats, SUM(c.lead_id > 0) AS leads, SUM(c.visitor_message_count > 0) AS asked,
                    SUM({$resolved}) AS resolved, SUM(c.handoff_at IS NOT NULL) AS handoffs
                 FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND (%s = '' OR c.channel = %s) GROUP BY c.template_id ORDER BY chats DESC LIMIT 15",
                nafcorp_table( 'conversations' ),
                $p['start'],
                $p['end'],
                $channel,
                $channel
            ),
            ARRAY_A
        );
        $names = nafcorp_an_bot_names();
        $out   = array();
        foreach ( $rows as $row ) {
            $out[] = array(
                'bot'           => '' === (string) $row['bot'] ? '-' : (string) $row['bot'],
                'name'          => nafcorp_an_bot_name( $row['bot'], $names ),
                'chats'         => (int) $row['chats'],
                'leads'         => (int) $row['leads'],
                'handoffs'      => (int) $row['handoffs'],
                'resolved'      => (int) $row['resolved'],
                'resolved_rate' => nafcorp_an_rate( $row['resolved'], $row['asked'] ),
                'lead_rate'     => nafcorp_an_rate( $row['leads'], $row['chats'] ),
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_by_page' ) ) {
    /**
     * Chats and leads per page the chat started on (top 15).
     */
    function nafcorp_an_by_page( $p, $bot = '' ) {
        global $wpdb;
        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        $page                       = nafcorp_an_page_sql();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT {$page} AS page, COUNT(*) AS chats, SUM(c.lead_id > 0) AS leads
                 FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND c.source_url <> ''{$bot_sql} GROUP BY page ORDER BY chats DESC, leads DESC LIMIT 15",
                array_merge( array( nafcorp_table( 'conversations' ), $p['start'], $p['end'] ), $bot_args )
            ),
            ARRAY_A
        );
        $out = array();
        foreach ( $rows as $row ) {
            $out[] = array(
                'page'      => (string) $row['page'],
                'chats'     => (int) $row['chats'],
                'leads'     => (int) $row['leads'],
                'lead_rate' => nafcorp_an_rate( $row['leads'], $row['chats'] ),
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_question_key' ) ) {
    /**
     * Lower case, single spaces, no end punctuation: how questions are grouped.
     */
    function nafcorp_an_question_key( $text ) {
        $text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
        $text = trim( preg_replace( '/\s+/u', ' ', $text ) );
        return rtrim( $text, " ?!.。？！" );
    }
}

if ( ! function_exists( 'nafcorp_an_is_real_question' ) ) {
    /**
     * App rule for "Top questions": leave out contact details, starter
     * buttons, "talk to a person" and short words that are not questions.
     *
     * @param string   $text     The visitor's first message.
     * @param string[] $starters Starter button keys (nafcorp_an_question_key).
     */
    function nafcorp_an_is_real_question( $text, $starters = array() ) {
        $text = trim( (string) $text );
        $len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
        if ( $len < 4 || $len > 160 ) {
            return false;
        }
        if ( preg_match( '/[^\s@]+@[^\s@]+\.[^\s@]+/', $text ) || preg_match( '/\d[\d\s\-]{5,}\d/', $text ) && preg_match_all( '/\d/', $text ) >= 7 ) {
            return false;
        }
        $key = nafcorp_an_question_key( $text );
        if ( in_array( $key, $starters, true ) ) {
            return false;
        }
        if ( preg_match( '/\b(talk|speak|chat)\s+(to|with)\s+(a|an|the|some)?\s*(person|human|agent|someone|team|representative|real person)\b/i', $text ) ) {
            return false;
        }
        $words = preg_split( '/\s+/u', $text );
        if ( false === strpos( $text, '?' ) && false === strpos( $text, '？' ) && count( (array) $words ) < 3 ) {
            return false;
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_an_starter_keys' ) ) {
    function nafcorp_an_starter_keys() {
        $keys = array();
        if ( function_exists( 'nafcorp_templates' ) ) {
            foreach ( nafcorp_templates() as $template ) {
                foreach ( (array) ( $template['settings']['starters'] ?? array() ) as $starter ) {
                    $keys[] = nafcorp_an_question_key( $starter );
                }
            }
        }
        return array_values( array_unique( array_filter( $keys ) ) );
    }
}

if ( ! function_exists( 'nafcorp_an_top_questions' ) ) {
    /**
     * The 15 questions visitors started chats with most often.
     */
    function nafcorp_an_top_questions( $p, $bot = '' ) {
        global $wpdb;
        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        // Group in the database first (bounded), then apply the text rules.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT MIN(c.first_question) AS question, COUNT(*) AS total, MIN(c.created_at) AS first_at FROM %i c
                 WHERE c.created_at >= %s AND c.created_at < %s AND c.first_question <> ''{$bot_sql}
                 GROUP BY LOWER(TRIM(c.first_question)) ORDER BY total DESC, MAX(c.created_at) DESC LIMIT 80",
                array_merge( array( nafcorp_table( 'conversations' ), $p['start'], $p['end'] ), $bot_args )
            ),
            ARRAY_A
        );
        $starters = nafcorp_an_starter_keys();
        $groups   = array();
        foreach ( $rows as $row ) {
            if ( ! nafcorp_an_is_real_question( $row['question'], $starters ) ) {
                continue;
            }
            // Same question in other words is one row, shown as first asked.
            $key = nafcorp_an_question_key( $row['question'] );
            if ( isset( $groups[ $key ] ) ) {
                $groups[ $key ]['total'] += (int) $row['total'];
                if ( (string) $row['first_at'] < $groups[ $key ]['first_at'] ) {
                    $groups[ $key ]['question'] = (string) $row['question'];
                    $groups[ $key ]['first_at'] = (string) $row['first_at'];
                }
            } else {
                $groups[ $key ] = array(
                    'question' => (string) $row['question'],
                    'total'    => (int) $row['total'],
                    'first_at' => (string) $row['first_at'],
                );
            }
        }
        usort(
            $groups,
            static function ( $a, $b ) {
                return $b['total'] <=> $a['total'];
            }
        );
        $groups = array_slice( $groups, 0, 15 );
        foreach ( $groups as $i => $group ) {
            unset( $groups[ $i ]['first_at'] );
        }
        return $groups;
    }
}

if ( ! function_exists( 'nafcorp_an_unanswered' ) ) {
    /**
     * Questions the AI could not answer (top 10).
     */
    function nafcorp_an_unanswered( $p, $bot = '' ) {
        global $wpdb;
        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        $join                       = '' === $bot ? '' : ' JOIN ' . esc_sql( nafcorp_table( 'conversations' ) ) . ' c ON c.id = m.conversation_id';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return array_map(
            static function ( $row ) {
                return array(
                    'question' => (string) $row['question'],
                    'total'    => (int) $row['total'],
                );
            },
            (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT MIN(m.body) AS question, COUNT(*) AS total FROM %i m{$join}
                     WHERE m.flag = 'unanswered' AND m.created_at >= %s AND m.created_at < %s{$bot_sql}
                     GROUP BY LOWER(LEFT(m.body, 191)) ORDER BY total DESC, MAX(m.created_at) DESC LIMIT 10",
                    array_merge( array( nafcorp_table( 'messages' ), $p['start'], $p['end'] ), $bot_args )
                ),
                ARRAY_A
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_an_reason_labels' ) ) {
    function nafcorp_an_reason_labels() {
        return array(
            'asked'              => __( 'Visitor asked for a person', 'plug-chatbot' ),
            'low_confidence'     => __( "The AI couldn't answer", 'plug-chatbot' ),
            'negative_sentiment' => __( 'The visitor was upset', 'plug-chatbot' ),
            'topic'              => __( 'Asked about a chosen topic', 'plug-chatbot' ),
            'offline_message' => __( 'Left a message (team offline)', 'plug-chatbot' ),
            'call_request'    => __( 'Asked for a call', 'plug-chatbot' ),
            'unsure'          => __( 'The AI was not sure', 'plug-chatbot' ),
            'takeover'        => __( 'Team took over', 'plug-chatbot' ),
            ''                => __( 'Team took over', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_an_handoff_reasons' ) ) {
    function nafcorp_an_handoff_reasons( $p, $bot = '' ) {
        global $wpdb;
        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows   = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.handoff_reason AS reason, COUNT(*) AS total FROM %i c WHERE c.handoff_at >= %s AND c.handoff_at < %s{$bot_sql} GROUP BY c.handoff_reason ORDER BY total DESC LIMIT 8",
                array_merge( array( nafcorp_table( 'conversations' ), $p['start'], $p['end'] ), $bot_args )
            ),
            ARRAY_A
        );
        $labels = nafcorp_an_reason_labels();
        $out    = array();
        foreach ( $rows as $row ) {
            $out[] = array(
                'reason' => (string) $row['reason'],
                'label'  => $labels[ (string) $row['reason'] ] ?? ucfirst( str_replace( '_', ' ', (string) $row['reason'] ) ),
                'total'  => (int) $row['total'],
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_agents' ) ) {
    /**
     * Team performance: chats assigned (handed off in the period), average
     * first reply (credited to whoever replied first), replies sent, chats
     * closed and chats open now. Top 25, people with no activity left out.
     */
    function nafcorp_an_agents( $p, $bot = '' ) {
        global $wpdb;
        $c = nafcorp_table( 'conversations' );
        $m = nafcorp_table( 'messages' );

        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        $join                       = '' === $bot ? '' : ' JOIN ' . esc_sql( $c ) . ' c ON c.id = m.conversation_id';
        $agents                     = array();
        $add                        = static function ( $rows, $key ) use ( &$agents ) {
            foreach ( (array) $rows as $row ) {
                $id = (int) $row['id'];
                if ( $id <= 0 ) {
                    continue;
                }
                if ( ! isset( $agents[ $id ] ) ) {
                    $agents[ $id ] = array(
                        'id'            => $id,
                        'assigned'      => 0,
                        'replies'       => 0,
                        'closed'        => 0,
                        'open'          => 0,
                        'reply_seconds' => null,
                        'reply_chats'   => 0,
                    );
                }
                if ( 'first' === $key ) {
                    $agents[ $id ]['reply_seconds'] = (int) round( (float) $row['v'] );
                    $agents[ $id ]['reply_chats']   = (int) $row['n'];
                } else {
                    $agents[ $id ][ $key ] = (int) $row['v'];
                }
            }
        };

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $add(
            $wpdb->get_results( $wpdb->prepare( "SELECT c.assignee_id AS id, COUNT(*) AS v FROM %i c WHERE c.handoff_at >= %s AND c.handoff_at < %s AND c.assignee_id > 0{$bot_sql} GROUP BY c.assignee_id", array_merge( array( $c, $p['start'], $p['end'] ), $bot_args ) ), ARRAY_A ),
            'assigned'
        );
        $add(
            $wpdb->get_results( $wpdb->prepare( "SELECT m.user_id AS id, COUNT(*) AS v FROM %i m{$join} WHERE m.sender = 'agent' AND m.created_at >= %s AND m.created_at < %s{$bot_sql} GROUP BY m.user_id", array_merge( array( $m, $p['start'], $p['end'] ), $bot_args ) ), ARRAY_A ),
            'replies'
        );
        $add(
            $wpdb->get_results( $wpdb->prepare( "SELECT c.assignee_id AS id, COUNT(*) AS v FROM %i c WHERE c.closed_at >= %s AND c.closed_at < %s AND c.assignee_id > 0 AND c.handoff_at IS NOT NULL{$bot_sql} GROUP BY c.assignee_id", array_merge( array( $c, $p['start'], $p['end'] ), $bot_args ) ), ARRAY_A ),
            'closed'
        );
        $add(
            $wpdb->get_results( $wpdb->prepare( "SELECT c.assignee_id AS id, COUNT(*) AS v FROM %i c WHERE c.status = 'open' AND c.handled_by <> 'ai' AND c.assignee_id > 0{$bot_sql} GROUP BY c.assignee_id LIMIT 200", array_merge( array( $c ), $bot_args ) ), ARRAY_A ),
            'open'
        );
        $add(
            $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT f.user_id AS id, AVG(TIMESTAMPDIFF(SECOND, t.handoff_at, f.created_at)) AS v, COUNT(*) AS n
                     FROM (SELECT c.handoff_at, (SELECT MIN(x.id) FROM %i x WHERE x.conversation_id = c.id AND x.sender = 'agent' AND x.created_at >= c.handoff_at) AS first_id
                           FROM %i c WHERE c.handoff_at >= %s AND c.handoff_at < %s{$bot_sql}) t
                     JOIN %i f ON f.id = t.first_id GROUP BY f.user_id",
                    array_merge( array( $m, $c, $p['start'], $p['end'] ), $bot_args, array( $m ) )
                ),
                ARRAY_A
            ),
            'first'
        );
        // phpcs:enable

        foreach ( $agents as $id => $row ) {
            $user                 = get_userdata( $id );
            $agents[ $id ]['name'] = $user ? $user->display_name : __( 'Removed user', 'plug-chatbot' );
        }
        usort(
            $agents,
            static function ( $a, $b ) {
                return array( $b['assigned'], $b['replies'] ) <=> array( $a['assigned'], $a['replies'] );
            }
        );
        return array_slice( array_values( $agents ), 0, 25 );
    }
}

if ( ! function_exists( 'nafcorp_an_csat' ) ) {
    /**
     * Visitor ratings given in a window: score counts, Good share, AI vs
     * team, per team member and the reasons for Bad.
     */
    function nafcorp_an_csat( $start, $end, $bot = '' ) {
        global $wpdb;
        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.rating, c.rating_reason, c.rating_by, c.rating_agent, COUNT(*) AS n FROM %i c
                 WHERE c.rating IN ('bad', 'okay', 'good') AND c.rated_at >= %s AND c.rated_at < %s{$bot_sql}
                 GROUP BY c.rating, c.rating_reason, c.rating_by, c.rating_agent LIMIT 2000",
                array_merge( array( nafcorp_table( 'conversations' ), $start, $end ), $bot_args )
            ),
            ARRAY_A
        );
        $out = array(
            'total'    => 0,
            'scores'   => array( 'good' => 0, 'okay' => 0, 'bad' => 0 ),
            'reasons'  => array(),
            'by'       => array(
                'ai'   => array( 'total' => 0, 'good' => 0 ),
                'team' => array( 'total' => 0, 'good' => 0 ),
            ),
            'by_agent' => array(),
        );
        foreach ( $rows as $r ) {
            $n                             = (int) $r['n'];
            $good                          = 'good' === $r['rating'] ? $n : 0;
            $out['total']                 += $n;
            $out['scores'][ $r['rating'] ] += $n;
            $by                            = 'team' === $r['rating_by'] ? 'team' : 'ai';
            $out['by'][ $by ]['total']    += $n;
            $out['by'][ $by ]['good']     += $good;
            if ( 'team' === $by && (int) $r['rating_agent'] > 0 ) {
                $a = (int) $r['rating_agent'];
                if ( ! isset( $out['by_agent'][ $a ] ) ) {
                    $user                    = get_userdata( $a );
                    $out['by_agent'][ $a ] = array(
                        'name'  => $user ? $user->display_name : __( 'Removed user', 'plug-chatbot' ),
                        'total' => 0,
                        'good'  => 0,
                    );
                }
                $out['by_agent'][ $a ]['total'] += $n;
                $out['by_agent'][ $a ]['good']  += $good;
            }
            if ( 'bad' === $r['rating'] && '' !== $r['rating_reason'] ) {
                $out['reasons'][ $r['rating_reason'] ] = ( $out['reasons'][ $r['rating_reason'] ] ?? 0 ) + $n;
            }
        }
        arsort( $out['reasons'] );
        uasort(
            $out['by_agent'],
            static function ( $a, $b ) {
                return $b['total'] <=> $a['total'];
            }
        );
        $out['by_agent']  = array_slice( $out['by_agent'], 0, 10, true );
        $out['good_rate'] = nafcorp_an_rate( $out['scores']['good'], $out['total'] );
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_by_channel' ) ) {
    /**
     * Chats, leads, team, AI results and ratings per channel in the period.
     * One GROUP BY on the conversations started in the period.
     *
     * @param array  $p   Period.
     * @param string $bot Chatbot filter (template id, '' or '-').
     * @return array<int, array>
     */
    function nafcorp_an_by_channel( $p, $bot = '' ) {
        global $wpdb;
        $bot      = nafcorp_an_scope_parts( $bot )[0];
        $template = '-' === $bot ? '' : $bot;
        // "Resolved" is the same rule as nafcorp_an_resolved_sql().
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.channel, COUNT(*) AS chats, SUM(c.lead_id > 0) AS leads, SUM(c.visitor_message_count > 0) AS asked,
                    SUM(c.visitor_message_count > 0 AND c.agent_message_count = 0 AND c.handoff_at IS NULL AND c.handled_by = %s
                        AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.conversation_id = c.id AND (r.flag = %s OR r.feedback = %s))) AS resolved,
                    SUM(c.handoff_at IS NOT NULL) AS handoffs, SUM(c.rating = %s) AS good, SUM(c.rating = %s) AS okay, SUM(c.rating = %s) AS bad
                 FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND (%s = '' OR c.template_id = %s)
                 GROUP BY c.channel ORDER BY chats DESC LIMIT 10",
                'ai',
                nafcorp_table( 'messages' ),
                'unanswered',
                'down',
                'good',
                'okay',
                'bad',
                nafcorp_table( 'conversations' ),
                $p['start'],
                $p['end'],
                $bot,
                $template
            ),
            ARRAY_A
        );
        $labels = function_exists( 'nafcorp_report_channels' ) ? nafcorp_report_channels() : array( 'website' => __( 'Website', 'plug-chatbot' ) );
        $out    = array();
        foreach ( $rows as $row ) {
            $key   = '' === (string) $row['channel'] ? 'website' : (string) $row['channel'];
            $rated = (int) $row['good'] + (int) $row['okay'] + (int) $row['bad'];
            $out[] = array(
                'channel'       => $key,
                'name'          => $labels[ $key ] ?? ucfirst( $key ),
                'chats'         => (int) $row['chats'],
                'leads'         => (int) $row['leads'],
                'handoffs'      => (int) $row['handoffs'],
                'resolved'      => (int) $row['resolved'],
                'resolved_rate' => nafcorp_an_rate( $row['resolved'], $row['asked'] ),
                'lead_rate'     => nafcorp_an_rate( $row['leads'], $row['chats'] ),
                'good'          => (int) $row['good'],
                'okay'          => (int) $row['okay'],
                'bad'           => (int) $row['bad'],
                'rated'         => $rated,
                'good_rate'     => nafcorp_an_rate( $row['good'], $rated ),
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_tags' ) ) {
    /**
     * Tags on chats that started in the period (top 10).
     */
    function nafcorp_an_tags( $p, $bot = '' ) {
        global $wpdb;
        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT t.name, t.color, COUNT(*) AS total FROM %i ct JOIN %i t ON t.id = ct.tag_id JOIN %i c ON c.id = ct.conversation_id
                 WHERE c.created_at >= %s AND c.created_at < %s{$bot_sql} GROUP BY t.id, t.name, t.color ORDER BY total DESC LIMIT 10",
                array_merge( array( nafcorp_table( 'conversation_tags' ), nafcorp_table( 'tags' ), nafcorp_table( 'conversations' ), $p['start'], $p['end'] ), $bot_args )
            ),
            ARRAY_A
        );
    }
}

if ( ! function_exists( 'nafcorp_an_funnel' ) ) {
    /**
     * Chat button shown -> opened -> started -> lead -> resolved by AI.
     * The first two steps are counted for the whole site, so the funnel
     * is only shown for all chatbots.
     */
    function nafcorp_an_funnel( $p, $totals = array() ) {
        return nafcorp_web_funnel( $p );
    }
}

if ( ! function_exists( 'nafcorp_web_funnel' ) ) {
    /**
     * The website funnel, as in the app: Chat button shown, Chat opened,
     * Conversation started, Lead captured, Resolved by AI. Only website
     * visitors are counted: chats on WhatsApp, Messenger or Instagram and
     * leads the team added by hand are left out. Leads and AI resolutions are
     * shares of conversations ('of'), the other steps of the step before.
     *
     * @param array $p Period: start, end (UTC) and from, to (days).
     * @return array<int, array{key: string, label: string, value: int, of: string}>
     */
    function nafcorp_web_funnel( $p ) {
        global $wpdb;
        $stats = function_exists( 'nafcorp_dash_stat_sums' ) ? nafcorp_dash_stat_sums( $p['from'], $p['to'] ) : array();
        $c     = nafcorp_table( 'conversations' );
        // "Resolved by AI" is the same rule as nafcorp_an_resolved_sql().
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $chats = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT COUNT(*) AS chats,
                    SUM(c.visitor_message_count > 0 AND c.agent_message_count = 0 AND c.handoff_at IS NULL AND c.handled_by = %s
                        AND NOT EXISTS (SELECT 1 FROM %i r WHERE r.conversation_id = c.id AND (r.flag = %s OR r.feedback = %s))) AS by_ai
                 FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND c.channel = %s',
                'ai',
                nafcorp_table( 'messages' ),
                'unanswered',
                'down',
                $c,
                $p['start'],
                $p['end'],
                'website'
            ),
            ARRAY_A
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $leads = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i l WHERE l.created_at >= %s AND l.created_at < %s AND l.source NOT IN (%s, %s, %s, %s) AND (l.conversation_id = 0 OR l.conversation_id IN (SELECT id FROM %i WHERE channel = %s))',
                nafcorp_table( 'leads' ),
                $p['start'],
                $p['end'],
                'manual',
                'whatsapp',
                'messenger',
                'instagram',
                $c,
                'website'
            )
        );
        return array(
            array( 'key' => 'shown', 'label' => __( 'Chat button shown', 'plug-chatbot' ), 'value' => (int) ( $stats['widget_load'] ?? 0 ), 'of' => '' ),
            array( 'key' => 'opened', 'label' => __( 'Chat opened', 'plug-chatbot' ), 'value' => (int) ( $stats['widget_open'] ?? 0 ), 'of' => '' ),
            array( 'key' => 'started', 'label' => __( 'Conversation started', 'plug-chatbot' ), 'value' => (int) ( $chats['chats'] ?? 0 ), 'of' => '' ),
            array( 'key' => 'lead', 'label' => __( 'Lead captured', 'plug-chatbot' ), 'value' => $leads, 'of' => 'started' ),
            array( 'key' => 'resolved', 'label' => __( 'Resolved by AI', 'plug-chatbot' ), 'value' => (int) ( $chats['by_ai'] ?? 0 ), 'of' => 'started' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_web_funnel_note' ) ) {
    /**
     * Shown instead of the funnel when a chat app is picked.
     */
    function nafcorp_web_funnel_note() {
        return __( 'Website only: the funnel follows visitors on your website, from seeing the chatbot to leaving their details.', 'plug-chatbot' );
    }
}

/* ------------------------------------------------------------------ insights */

if ( ! function_exists( 'nafcorp_an_insights' ) ) {
    /**
     * Up to six short findings, worked out by fixed rules (no AI).
     *
     * @return array<int, array{tone: string, title: string, text: string}>
     */
    function nafcorp_an_insights( $d ) {
        $out = array();
        $now = $d['now'];
        $was = $d['prev'];

        foreach ( array( 'chats' => __( 'Conversations', 'plug-chatbot' ), 'leads' => __( 'Leads', 'plug-chatbot' ) ) as $key => $name ) {
            $change = nafcorp_an_change( $now[ $key ], $was[ $key ] );
            if ( null !== $change && $was[ $key ] >= 10 && abs( $change ) >= 15 ) {
                $out[] = array(
                    'tone'  => $change > 0 ? 'good' : 'attention',
                    /* translators: 1: Conversations or Leads, 2: percentage. */
                    'title' => sprintf( $change > 0 ? __( '%1$s are up %2$s%%', 'plug-chatbot' ) : __( '%1$s are down %2$s%%', 'plug-chatbot' ), $name, abs( $change ) ),
                    /* translators: 1: number now, 2: number before. */
                    'text'  => sprintf( __( '%1$s now, against %2$s in the period before.', 'plug-chatbot' ), number_format_i18n( $now[ $key ] ), number_format_i18n( $was[ $key ] ) ),
                );
            }
        }

        if ( null !== $now['handoff_rate'] && $now['asked'] >= 10 && $now['handoff_rate'] >= 40 ) {
            $out[] = array(
                'tone'  => 'attention',
                /* translators: %s: percentage. */
                'title' => sprintf( __( '%s%% of chats were passed to your team', 'plug-chatbot' ), $now['handoff_rate'] ),
                'text'  => __( 'Adding answers for common questions in Improve answers can let the AI handle more on its own.', 'plug-chatbot' ),
            );
        } elseif ( null !== $now['resolved_rate'] && $now['asked'] >= 10 && $now['resolved_rate'] >= 85 ) {
            $out[] = array(
                'tone'  => 'good',
                /* translators: %s: percentage. */
                'title' => sprintf( __( 'The AI resolved %s%% of chats on its own', 'plug-chatbot' ), $now['resolved_rate'] ),
                'text'  => __( 'Only a small share needed a person.', 'plug-chatbot' ),
            );
        }

        if ( count( $d['pages'] ) > 1 ) {
            $best = null;
            foreach ( $d['pages'] as $page ) {
                if ( $page['chats'] >= 10 && $page['leads'] > 0 && ( null === $best || $page['lead_rate'] > $best['lead_rate'] ) ) {
                    $best = $page;
                }
            }
            if ( $best ) {
                $out[] = array(
                    'tone'  => 'good',
                    /* translators: 1: page path, 2: percentage. */
                    'title' => sprintf( __( '%1$s turns %2$s%% of chats into leads', 'plug-chatbot' ), nafcorp_an_short_page( $best['page'] ), $best['lead_rate'] ),
                    'text'  => __( 'Your best page for leads in this period.', 'plug-chatbot' ),
                );
            }
        }

        $handoffs = array_sum( wp_list_pluck( $d['bots'], 'handoffs' ) );
        if ( count( $d['bots'] ) > 1 && $handoffs >= 10 ) {
            foreach ( $d['bots'] as $bot ) {
                if ( $bot['handoffs'] * 2 >= $handoffs ) {
                    $out[] = array(
                        'tone'  => 'attention',
                        /* translators: 1: chatbot name, 2: percentage. */
                        'title' => sprintf( __( '%1$s had %2$s%% of the handoffs', 'plug-chatbot' ), $bot['name'], (int) round( $bot['handoffs'] / $handoffs * 100 ) ),
                        'text'  => __( 'Check its knowledge and instructions in the AI Builder.', 'plug-chatbot' ),
                    );
                    break;
                }
            }
        }

        $reasons = array_sum( wp_list_pluck( $d['reasons'], 'total' ) );
        if ( $reasons >= 10 && $d['reasons'] && $d['reasons'][0]['total'] * 2 >= $reasons ) {
            $out[] = array(
                'tone'  => 'observation',
                /* translators: 1: reason, 2: percentage. */
                'title' => sprintf( __( 'Most handoffs: %1$s (%2$s%%)', 'plug-chatbot' ), $d['reasons'][0]['label'], (int) round( $d['reasons'][0]['total'] / $reasons * 100 ) ),
                'text'  => __( 'The main reason chats reached your team.', 'plug-chatbot' ),
            );
        }

        if ( null !== $now['reply_seconds'] && $now['reply_seconds'] >= 600 ) {
            $out[] = array(
                'tone'  => 'attention',
                'title' => __( 'Visitors waited 10 minutes or more for your team', 'plug-chatbot' ),
                'text'  => __( 'Average time to the first team reply after a handoff.', 'plug-chatbot' ),
            );
        }

        if ( $d['questions'] && $d['questions'][0]['total'] >= 5 ) {
            $out[] = array(
                'tone'  => 'observation',
                /* translators: 1: question, 2: times asked. */
                'title' => sprintf( __( '“%1$s” was asked %2$s times', 'plug-chatbot' ), $d['questions'][0]['question'], number_format_i18n( $d['questions'][0]['total'] ) ),
                'text'  => __( 'The most common first question.', 'plug-chatbot' ),
            );
        }

        return array_slice( $out, 0, 6 );
    }
}

if ( ! function_exists( 'nafcorp_an_short_page' ) ) {
    /**
     * A page address as a short path ("/" for the home page).
     */
    function nafcorp_an_short_page( $url ) {
        $path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
        return '' === $path ? '/' : $path;
    }
}

/* ------------------------------------------------------------------ everything */

if ( ! function_exists( 'nafcorp_an_data' ) ) {
    /**
     * Everything the Analytics page shows.
     *
     * @param array  $p   From nafcorp_an_period().
     * @param string $bot Template id, '' for all, '-' for not recorded.
     */
    function nafcorp_an_data( $p, $bot = '' ) {
        $minutes = function_exists( 'nafcorp_dash_prefs' ) ? (int) nafcorp_dash_prefs()['minutes_saved'] : 5;

        $d         = array( 'bot' => $bot );
        $d['now']  = nafcorp_an_totals( $p['start'], $p['end'], $bot );
        $d['prev'] = nafcorp_an_totals( $p['prev_start'], $p['prev_end'], $bot );
        foreach ( array( 'now', 'prev' ) as $k ) {
            $d[ $k ]['time_saved'] = $d[ $k ]['resolved'] * $minutes * 60;
        }
        $d['minutes']     = $minutes;
        $d['series']      = nafcorp_an_series( $p['start'], $p['end'], $p['from'], $p, $bot );
        $d['series_prev'] = nafcorp_an_series( $p['prev_start'], $p['prev_end'], $p['prev_from'], $p, $bot );
        $d['labels']      = nafcorp_an_series_labels( $p );
        list( $f_bot, $f_channel ) = nafcorp_an_scope_parts( $bot );
        $d['funnel_app']           = '' === $f_bot && '' !== $f_channel && 'website' !== $f_channel;
        $d['funnel']               = '' === $f_bot && ! $d['funnel_app'] ? nafcorp_web_funnel( $p ) : array();
        $d['bots']        = nafcorp_an_by_bot( $p, nafcorp_an_scope_parts( $bot )[1] );
        $d['channels']    = nafcorp_an_by_channel( $p, $bot );
        $d['health']      = function_exists( 'nafcorp_channel_health' ) ? nafcorp_channel_health() : array();
        $d['pages']       = nafcorp_an_by_page( $p, $bot );
        $d['questions']   = nafcorp_an_top_questions( $p, $bot );
        $d['unanswered']  = nafcorp_an_unanswered( $p, $bot );
        $d['reasons']     = nafcorp_an_handoff_reasons( $p, $bot );
        $d['agents']      = nafcorp_an_agents( $p, $bot );
        $d['csat']        = nafcorp_an_csat( $p['start'], $p['end'], $bot );
        $d['csat_prev']   = nafcorp_an_csat( $p['prev_start'], $p['prev_end'], $bot );
        $d['tags']        = nafcorp_an_tags( $p, $bot );
        $d['insights']    = nafcorp_an_insights( $d );
        return $d;
    }
}

/* ------------------------------------------------------------------ drill-down */

if ( ! function_exists( 'nafcorp_an_drill_kinds' ) ) {
    function nafcorp_an_drill_kinds() {
        return array( 'all', 'new_visitors', 'resolved', 'team', 'page', 'question', 'unanswered', 'reason', 'bot', 'channel' );
    }
}

if ( ! function_exists( 'nafcorp_an_drill' ) ) {
    /**
     * The newest 50 chats behind a number or row.
     *
     * @param array  $p     Period.
     * @param string $bot   Chatbot filter.
     * @param string $kind  One of nafcorp_an_drill_kinds().
     * @param string $value Page, question, reason or chatbot id.
     * @return array<int, array>
     */
    function nafcorp_an_drill( $p, $bot, $kind, $value = '' ) {
        global $wpdb;
        $c     = nafcorp_table( 'conversations' );
        $where = array( 'c.created_at >= %s', 'c.created_at < %s' );
        $args  = array( $p['start'], $p['end'] );

        switch ( $kind ) {
            case 'new_visitors':
                $where[] = 'c.is_returning = 0';
                $where[] = "c.visitor_key <> ''";
                break;
            case 'resolved':
                $where[] = nafcorp_an_resolved_sql();
                break;
            case 'team':
                $where = array( 'c.handoff_at >= %s', 'c.handoff_at < %s' );
                break;
            case 'reason':
                $where   = array( 'c.handoff_at >= %s', 'c.handoff_at < %s', 'c.handoff_reason = %s' );
                $args[]  = (string) $value;
                break;
            case 'page':
                $where[] = nafcorp_an_page_sql() . ' = %s';
                $args[]  = (string) $value;
                break;
            case 'question':
                $where[] = 'LOWER(TRIM(c.first_question)) = LOWER(TRIM(%s))';
                $args[]  = (string) $value;
                break;
            case 'unanswered':
                $where[] = 'EXISTS (SELECT 1 FROM %i u WHERE u.conversation_id = c.id AND u.flag = %s AND u.created_at >= %s AND u.created_at < %s AND LOWER(LEFT(u.body, 191)) = LOWER(LEFT(%s, 191)))';
                $args    = array_merge( $args, array( nafcorp_table( 'messages' ), 'unanswered', $p['start'], $p['end'], (string) $value ) );
                break;
            case 'bot':
                $bot = nafcorp_an_scope( '' === (string) $value ? '-' : (string) $value, nafcorp_an_scope_parts( $bot )[1] );
                break;
            case 'channel':
                $bot = nafcorp_an_scope( nafcorp_an_scope_parts( $bot )[0], function_exists( 'nafcorp_report_channel_from' ) ? nafcorp_report_channel_from( $value ) : '' );
                break;
            default:
                $kind = 'all';
        }

        list( $bot_sql, $bot_args ) = nafcorp_an_bot_sql( $bot );
        $sql                        = 'SELECT c.id, c.created_at, c.first_question, c.source_url, c.handled_by, c.handoff_at, c.handoff_reason, c.template_id, c.status, c.agent_message_count
                FROM %i c WHERE ' . implode( ' AND ', $where ) . $bot_sql . ' ORDER BY c.created_at DESC LIMIT 50';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $c ), $args, $bot_args ) ), ARRAY_A );
    }
}
