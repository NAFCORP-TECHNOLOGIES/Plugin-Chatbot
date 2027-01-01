<?php
/**
 * Plug ChatBot Dashboard: everything the chatbot did in a period, read from
 * this site's own tables. Charts are drawn as inline SVG (no chart library,
 * nothing loaded from another site).
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ period */

if ( ! function_exists( 'nafcorp_dash_ranges' ) ) {
    function nafcorp_dash_ranges() {
        return array(
            '7'      => __( 'Last 7 days', 'plug-chatbot' ),
            '30'     => __( 'Last 30 days', 'plug-chatbot' ),
            '90'     => __( 'Last 90 days', 'plug-chatbot' ),
            '180'    => __( 'Last 180 days', 'plug-chatbot' ),
            'custom' => __( 'Custom dates', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_period' ) ) {
    /**
     * The period to show, in whole days of the site's time zone, and the
     * period of the same length just before it.
     *
     * @param string $range 7 | 30 | 90 | 180 | custom.
     * @param string $from  Y-m-d, for custom.
     * @param string $to    Y-m-d, for custom.
     * @return array
     */
    function nafcorp_dash_period( $range = '30', $from = '', $to = '' ) {
        $tz     = wp_timezone();
        $utc    = new DateTimeZone( 'UTC' );
        $today  = new DateTimeImmutable( 'today', $tz );
        $ranges = nafcorp_dash_ranges();
        $range  = isset( $ranges[ $range ] ) ? (string) $range : '30';

        $start = null;
        $last  = $today;
        if ( 'custom' === $range ) {
            $f = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $from, $tz );
            $t = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $to, $tz );
            if ( $f && $t && $f <= $t && $t <= $today ) {
                $start = $f;
                $last  = $t;
                // At most a year at a time.
                if ( (int) $start->diff( $last )->days > 365 ) {
                    $start = $last->modify( '-365 days' );
                }
            } else {
                $range = '30';
            }
        }
        if ( null === $start ) {
            $start = $today->modify( '-' . ( (int) $range - 1 ) . ' days' );
        }

        $days = (int) $start->diff( $last )->days + 1;
        $end  = $last->modify( '+1 day' );
        $prev = $start->modify( '-' . $days . ' days' );

        if ( 'custom' === $range ) {
            /* translators: 1: first day, 2: last day. */
            $label = sprintf( __( '%1$s – %2$s', 'plug-chatbot' ), wp_date( get_option( 'date_format' ), $start->getTimestamp() ), wp_date( get_option( 'date_format' ), $last->getTimestamp() ) );
        } else {
            $label = $ranges[ $range ];
        }

        return array(
            'range'          => $range,
            'label'          => $label,
            'days'           => $days,
            'from'           => $start->format( 'Y-m-d' ),
            'to'             => $last->format( 'Y-m-d' ),
            'start'          => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
            'end'            => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
            'prev_start'     => $prev->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
            'prev_from'      => $prev->format( 'Y-m-d' ),
            'prev_to'        => $start->modify( '-1 day' )->format( 'Y-m-d' ),
            // Seconds to add to a UTC time to get the site's local time.
            'offset'         => (int) $tz->getOffset( new DateTimeImmutable( 'now', $tz ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_period_from_request' ) ) {
    function nafcorp_dash_period_from_request( $source ) {
        $range = isset( $source['range'] ) ? sanitize_key( wp_unslash( $source['range'] ) ) : '30';
        $from  = isset( $source['from'] ) ? sanitize_text_field( wp_unslash( $source['from'] ) ) : '';
        $to    = isset( $source['to'] ) ? sanitize_text_field( wp_unslash( $source['to'] ) ) : '';
        return nafcorp_dash_period( $range, $from, $to );
    }
}

if ( ! function_exists( 'nafcorp_dash_period_args' ) ) {
    /**
     * Query arguments that bring back the same period (and channel).
     */
    function nafcorp_dash_period_args( $period, $channel = '' ) {
        $args = 'custom' === $period['range']
            ? array( 'range' => 'custom', 'from' => $period['from'], 'to' => $period['to'] )
            : array( 'range' => $period['range'] );
        if ( '' !== (string) $channel ) {
            $args['channel'] = (string) $channel;
        }
        return $args;
    }
}

if ( ! function_exists( 'nafcorp_dash_tz_label' ) ) {
    /**
     * The site's time zone name; a plain offset such as +06:00 reads as UTC+6.
     */
    function nafcorp_dash_tz_label() {
        $name = wp_timezone_string();
        if ( preg_match( '/^([+-])(\d{2}):(\d{2})$/', $name, $m ) ) {
            return '+00:00' === $name ? 'UTC' : 'UTC' . $m[1] . (int) $m[2] . ( '00' !== $m[3] ? ':' . $m[3] : '' );
        }
        return $name;
    }
}

if ( ! function_exists( 'nafcorp_dash_language_name' ) ) {
    function nafcorp_dash_language_name( $code ) {
        if ( function_exists( 'locale_get_display_language' ) ) {
            $name = (string) locale_get_display_language( $code, get_user_locale() );
            if ( '' !== $name && strtolower( $name ) !== strtolower( $code ) ) {
                return $name;
            }
        }
        $names = array(
            'en' => __( 'English', 'plug-chatbot' ),
            'bn' => __( 'Bangla', 'plug-chatbot' ),
            'hi' => __( 'Hindi', 'plug-chatbot' ),
            'ur' => __( 'Urdu', 'plug-chatbot' ),
            'ar' => __( 'Arabic', 'plug-chatbot' ),
            'es' => __( 'Spanish', 'plug-chatbot' ),
            'fr' => __( 'French', 'plug-chatbot' ),
            'de' => __( 'German', 'plug-chatbot' ),
            'pt' => __( 'Portuguese', 'plug-chatbot' ),
            'it' => __( 'Italian', 'plug-chatbot' ),
            'nl' => __( 'Dutch', 'plug-chatbot' ),
            'ru' => __( 'Russian', 'plug-chatbot' ),
            'tr' => __( 'Turkish', 'plug-chatbot' ),
            'zh' => __( 'Chinese', 'plug-chatbot' ),
            'ja' => __( 'Japanese', 'plug-chatbot' ),
            'ko' => __( 'Korean', 'plug-chatbot' ),
            'ms' => __( 'Malay', 'plug-chatbot' ),
            'id' => __( 'Indonesian', 'plug-chatbot' ),
        );
        return $names[ $code ] ?? strtoupper( $code );
    }
}

if ( ! function_exists( 'nafcorp_dash_country_name' ) ) {
    function nafcorp_dash_country_name( $code ) {
        if ( function_exists( 'locale_get_display_region' ) ) {
            $name = (string) locale_get_display_region( '-' . $code, get_user_locale() );
            if ( '' !== $name && $name !== $code ) {
                return $name;
            }
        }
        $names = array(
            'BD' => __( 'Bangladesh', 'plug-chatbot' ),
            'IN' => __( 'India', 'plug-chatbot' ),
            'PK' => __( 'Pakistan', 'plug-chatbot' ),
            'AU' => __( 'Australia', 'plug-chatbot' ),
            'NZ' => __( 'New Zealand', 'plug-chatbot' ),
            'US' => __( 'United States', 'plug-chatbot' ),
            'CA' => __( 'Canada', 'plug-chatbot' ),
            'GB' => __( 'United Kingdom', 'plug-chatbot' ),
            'IE' => __( 'Ireland', 'plug-chatbot' ),
            'DE' => __( 'Germany', 'plug-chatbot' ),
            'FR' => __( 'France', 'plug-chatbot' ),
            'AE' => __( 'United Arab Emirates', 'plug-chatbot' ),
            'SA' => __( 'Saudi Arabia', 'plug-chatbot' ),
            'SG' => __( 'Singapore', 'plug-chatbot' ),
            'MY' => __( 'Malaysia', 'plug-chatbot' ),
        );
        return $names[ $code ] ?? $code;
    }
}

/* ------------------------------------------------------------------ settings and rules */

if ( ! function_exists( 'nafcorp_dash_prefs' ) ) {
    function nafcorp_dash_prefs() {
        $prefs = get_option( 'nafcorp_dashboard_prefs', array() );
        $prefs = is_array( $prefs ) ? $prefs : array();
        return array(
            'minutes_saved' => isset( $prefs['minutes_saved'] ) ? max( 1, min( 120, (int) $prefs['minutes_saved'] ) ) : 5,
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_office_hours' ) ) {
    /**
     * Office hours used for "outside office hours". Monday to Friday,
     * 9am to 6pm until live chat hours can be set.
     *
     * @return array{days: int[], open: int, close: int}  Days use 1 = Monday ... 7 = Sunday.
     */
    function nafcorp_dash_office_hours() {
        return (array) apply_filters(
            'nafcorp_office_hours',
            array(
                'days'  => array( 1, 2, 3, 4, 5 ),
                'open'  => 9,
                'close' => 18,
            )
        );
    }
}

// Topics (nafcorp_dash_topics, nafcorp_dash_topic_of) live in includes/chatbot-rules.php.

/* ------------------------------------------------------------------ data */

if ( ! function_exists( 'nafcorp_dash_stat_sums' ) ) {
    /**
     * Daily counters added up for a range of site dates.
     *
     * @return array<string,int>
     */
    function nafcorp_dash_stat_sums( $from, $to ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results(
            $wpdb->prepare( 'SELECT metric, SUM(count) AS total FROM %i WHERE stat_date BETWEEN %s AND %s GROUP BY metric', nafcorp_table( 'daily_stats' ), $from, $to ),
            ARRAY_A
        );

        $sums = array_fill_keys( nafcorp_stat_metrics(), 0 );
        foreach ( (array) $rows as $row ) {
            $sums[ $row['metric'] ] = (int) $row['total'];
        }
        return $sums;
    }
}

if ( ! function_exists( 'nafcorp_dash_rate' ) ) {
    /**
     * Whole-number percentage, or null when there is nothing to divide by.
     */
    function nafcorp_dash_rate( $part, $whole ) {
        return (int) $whole > 0 ? (int) round( (int) $part / (int) $whole * 100 ) : null;
    }
}

if ( ! function_exists( 'nafcorp_dash_data' ) ) {
    /**
     * Everything the Dashboard shows for a period. All queries use the
     * created_at indexes and are limited.
     *
     * @param array $p A period from nafcorp_dash_period().
     * @return array
     */
    function nafcorp_dash_data( $p, $channel = '' ) {
        global $wpdb;

        $c       = nafcorp_table( 'conversations' );
        $l       = nafcorp_table( 'leads' );
        $m       = nafcorp_table( 'messages' );
        $off     = (int) $p['offset'];
        $d       = array( 'channel' => '' );
        $channel = function_exists( 'nafcorp_report_channel_from' ) ? nafcorp_report_channel_from( $channel ) : '';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        // One channel: every query has "(%s = '' OR channel = %s)" with the
        // channel twice, so '' (all channels) matches everything. Messages and
        // leads match through their chat; leads saved without a chat (not
        // added by hand) count as Website.
        $d['channel'] = $channel;

        // Resolved by AI uses the same rule as the Analytics page.
        $resolved_sql = function_exists( 'nafcorp_an_resolved_sql' ) ? nafcorp_an_resolved_sql() : $wpdb->prepare( '(c.visitor_message_count > 0 AND c.agent_message_count = 0 AND c.handled_by = %s)', 'ai' );
        $totals       = static function ( $from, $to ) use ( $wpdb, $c, $resolved_sql, $channel ) {
            return $wpdb->get_row(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared fragment.
                    "SELECT COUNT(*) AS chats,
                        SUM(c.visitor_message_count > 0) AS asked,
                        SUM({$resolved_sql}) AS by_ai,
                        SUM(c.agent_message_count > 0 OR c.handled_by <> %s) AS team,
                        SUM(c.is_returning = 0) AS new_visitors,
                        SUM(c.is_returning = 1) AS returning_visitors,
                        SUM(c.channel = %s) AS ch_whatsapp,
                        SUM(c.channel = %s) AS ch_messenger,
                        SUM(c.channel = %s) AS ch_instagram
                     FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND (%s = '' OR c.channel = %s)",
                    'ai',
                    'whatsapp',
                    'messenger',
                    'instagram',
                    $c,
                    $from,
                    $to,
                    $channel,
                    $channel
                ),
                ARRAY_A
            );
        };

        $now  = array_map( 'intval', (array) $totals( $p['start'], $p['end'] ) );
        $prev = array_map( 'intval', (array) $totals( $p['prev_start'], $p['start'] ) );

        $d['chats']           = $now['chats'];
        $d['chats_prev']      = $prev['chats'];
        $d['asked']           = $now['asked'];
        $d['by_ai']           = $now['by_ai'];
        $d['resolved']        = nafcorp_dash_rate( $now['by_ai'], $now['asked'] );
        $d['resolved_prev']   = nafcorp_dash_rate( $prev['by_ai'], $prev['asked'] );
        $d['team']            = $now['team'];
        $d['visitors_new']    = $now['new_visitors'];
        $d['visitors_return'] = $now['returning_visitors'];
        $d['channels']        = array(
            'whatsapp'  => (int) ( $now['ch_whatsapp'] ?? 0 ),
            'messenger' => (int) ( $now['ch_messenger'] ?? 0 ),
            'instagram' => (int) ( $now['ch_instagram'] ?? 0 ),
        );
        // Helpful replies: answers the visitors marked helpful, out of all marked.
        $feedback             = nafcorp_reply_feedback_summary( $p['start'], $p['end'], $channel );
        $d['helpful']         = nafcorp_dash_rate( $feedback['up'], $feedback['rated'] );
        $d['rated']           = $feedback['rated'];
        $d['csat']            = nafcorp_csat_summary( $p['start'], $p['end'], $channel );

        $d['leads']      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = '' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = 'website' AND conversation_id = 0 AND source <> 'manual'))", $l, $p['start'], $p['end'], $channel, $c, $channel, $channel ) );
        $d['leads_prev'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = '' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = 'website' AND conversation_id = 0 AND source <> 'manual'))", $l, $p['prev_start'], $p['start'], $channel, $c, $channel, $channel ) );

        // Team reply time: from the start of a chat to the team's first reply.
        $reply = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT COUNT(*) AS chats, AVG(TIMESTAMPDIFF(SECOND, c.created_at, (SELECT MIN(x.created_at) FROM %i x WHERE x.conversation_id = c.id AND x.sender = %s))) AS seconds
                 FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND c.agent_message_count > 0 AND (%s = \'\' OR c.channel = %s)',
                $m,
                'agent',
                $c,
                $p['start'],
                $p['end'],
                $channel,
                $channel
            ),
            ARRAY_A
        );
        $d['reply_chats']   = (int) ( $reply['chats'] ?? 0 );
        $d['reply_seconds'] = null !== ( $reply['seconds'] ?? null ) ? (int) $reply['seconds'] : null;
        $d['waiting']       = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND handled_by <> %s AND created_at >= %s AND created_at < %s AND (%s = \'\' OR channel = %s)', $c, 'open', 'ai', $p['start'], $p['end'], $channel, $channel ) );

        // Conversations per day, new and returning visitors (site time).
        $daily = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS day, SUM(is_returning = 0) AS new_v, SUM(is_returning = 1) AS ret_v
                 FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = \'\' OR channel = %s) GROUP BY day ORDER BY day',
                $off,
                $c,
                $p['start'],
                $p['end'],
                $channel,
                $channel
            ),
            ARRAY_A
        );
        $series = array();
        $cursor = new DateTimeImmutable( $p['from'] );
        for ( $i = 0; $i < $p['days']; $i++ ) {
            $series[ $cursor->format( 'Y-m-d' ) ] = array( 0, 0 );
            $cursor = $cursor->modify( '+1 day' );
        }
        foreach ( (array) $daily as $row ) {
            if ( isset( $series[ $row['day'] ] ) ) {
                $series[ $row['day'] ] = array( (int) $row['new_v'], (int) $row['ret_v'] );
            }
        }
        $d['series'] = $series;

        // Leads per day, for the small chart on the Leads card.
        $lead_days = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS day, COUNT(*) AS total
                 FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = \'\' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = \'website\' AND conversation_id = 0 AND source <> \'manual\')) GROUP BY day ORDER BY day',
                $off,
                $l,
                $p['start'],
                $p['end'],
                $channel, $c, $channel, $channel
            ),
            ARRAY_A
        );
        $lead_series = array_fill_keys( array_keys( $series ), 0 );
        foreach ( (array) $lead_days as $row ) {
            if ( isset( $lead_series[ $row['day'] ] ) ) {
                $lead_series[ $row['day'] ] = (int) $row['total'];
            }
        }
        $d['lead_series'] = $lead_series;

        // Funnel.
        $stats       = nafcorp_dash_stat_sums( $p['from'], $p['to'] );
        $d['stats']  = $stats;
        // The funnel follows website visitors only (as in the app).
        $d['funnel_app'] = '' !== $channel && 'website' !== $channel;
        $d['funnel']     = $d['funnel_app'] ? array() : nafcorp_web_funnel( $p );
        $d['shop']       = $d['funnel_app'] ? array() : nafcorp_dash_shop( $stats );
        $d['appts']      = $d['funnel_app'] ? array() : nafcorp_dash_appointments( $p );

        $d['questions'] = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT MIN(first_question) AS question, COUNT(*) AS total FROM %i WHERE created_at >= %s AND created_at < %s AND first_question <> '' AND (%s = '' OR channel = %s) GROUP BY LOWER(TRIM(first_question)) ORDER BY total DESC, MAX(created_at) DESC LIMIT 5",
                $c,
                $p['start'],
                $p['end'],
                $channel,
                $channel
            ),
            ARRAY_A
        );

        // Chats where the AI couldn't answer, and chats where the visitor was upset.
        foreach ( array( 'q_unanswered' => 'unanswered', 'q_upset' => 'upset' ) as $key => $kind ) {
            $d[ $key ] = (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT MIN(c.first_question) AS question, COUNT(*) AS total, MAX(c.id) AS conversation_id FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND c.first_question <> '' AND (%s = '' OR c.channel = %s) AND ((%s = 'upset' AND c.sentiment = %s) OR (%s = 'unanswered' AND EXISTS (SELECT 1 FROM %i m WHERE m.conversation_id = c.id AND m.flag = %s))) GROUP BY LOWER(TRIM(c.first_question)) ORDER BY total DESC, MAX(c.created_at) DESC LIMIT 5",
                    $c,
                    $p['start'],
                    $p['end'],
                    $channel,
                    $channel,
                    $kind,
                    'negative',
                    $kind,
                    $m,
                    'unanswered'
                ),
                ARRAY_A
            );
        }

        // Knowledge the AI used in answers (all channels; not split by channel).
        $d['kb_used'] = '' !== $channel ? array() : (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT item_key, MAX(title) AS title, MAX(url) AS url, MAX(kind) AS kind, SUM(count) AS total FROM %i WHERE stat_date >= %s AND stat_date <= %s GROUP BY item_key ORDER BY total DESC LIMIT 8',
                nafcorp_table( 'knowledge_uses' ),
                $p['from'],
                $p['to']
            ),
            ARRAY_A
        );

        $d['unanswered'] = (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT MIN(body) AS question, COUNT(*) AS total, MAX(conversation_id) AS conversation_id FROM %i WHERE flag = %s AND created_at >= %s AND created_at < %s AND (%s = \'\' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s)) GROUP BY LOWER(LEFT(body, 191)) ORDER BY total DESC, MAX(created_at) DESC LIMIT 5',
                $m,
                'unanswered',
                $p['start'],
                $p['end'],
                $channel, $c, $channel
            ),
            ARRAY_A
        );

        // Chats the team took over, and why.
        $d['handoff_reasons'] = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT IF(handoff_reason = '', %s, handoff_reason) AS reason, COUNT(*) AS total FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = '' OR channel = %s) AND (agent_message_count > 0 OR handled_by <> %s) GROUP BY reason ORDER BY total DESC LIMIT 6",
                'other',
                $c,
                $p['start'],
                $p['end'],
                $channel,
                $channel,
                'ai'
            ),
            ARRAY_A
        );

        // First questions, for topics and starter questions (newest 5,000).
        $firsts = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT first_question, (visitor_message_count > 0 AND agent_message_count = 0 AND handled_by = %s) AS by_ai FROM %i WHERE created_at >= %s AND created_at < %s AND first_question <> '' AND (%s = '' OR channel = %s) ORDER BY created_at DESC LIMIT 5000",
                'ai',
                $c,
                $p['start'],
                $p['end'],
                $channel,
                $channel
            ),
            ARRAY_A
        );

        $topics = array();
        foreach ( nafcorp_dash_topics() as $key => $topic ) {
            $topics[ $key ] = array( 'label' => $topic['label'], 'chats' => 0, 'by_ai' => 0 );
        }
        $topics['other'] = array( 'label' => __( 'Other questions', 'plug-chatbot' ), 'chats' => 0, 'by_ai' => 0 );

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $starters = array();
        foreach ( (array) ( $settings['starters'] ?? array() ) as $starter ) {
            $starter = trim( sanitize_text_field( (string) $starter ) );
            if ( '' !== $starter ) {
                $starters[ strtolower( $starter ) ] = array( 'label' => $starter, 'taps' => 0 );
            }
        }

        foreach ( $firsts as $row ) {
            $key = nafcorp_dash_topic_of( $row['first_question'] );
            $topics[ $key ]['chats']++;
            $topics[ $key ]['by_ai'] += (int) $row['by_ai'];

            $q = strtolower( trim( $row['first_question'] ) );
            if ( isset( $starters[ $q ] ) ) {
                $starters[ $q ]['taps']++;
            }
        }
        $topics = array_filter( $topics, static function ( $t ) { return $t['chats'] > 0; } );
        uasort( $topics, static function ( $a, $b ) { return $b['chats'] <=> $a['chats']; } );
        $d['topics']        = $topics;
        $d['topics_capped'] = count( $firsts ) >= 5000;
        uasort( $starters, static function ( $a, $b ) { return $b['taps'] <=> $a['taps']; } );
        $d['starters']      = $starters;

        // Busiest hours: day of week (1 = Monday) and hour, site time.
        $heat = (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT WEEKDAY(DATE_ADD(created_at, INTERVAL %d SECOND)) + 1 AS dow, HOUR(DATE_ADD(created_at, INTERVAL %d SECOND)) AS hr, COUNT(*) AS total FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = \'\' OR channel = %s) GROUP BY dow, hr',
                $off,
                $off,
                $c,
                $p['start'],
                $p['end'],
                $channel,
                $channel
            ),
            ARRAY_A
        );
        $grid    = array();
        $outside = 0;
        $busiest = array( 'dow' => 0, 'hr' => 0, 'total' => 0 );
        $hours   = nafcorp_dash_office_hours();
        foreach ( $heat as $row ) {
            $dow   = (int) $row['dow'];
            $hr    = (int) $row['hr'];
            $total = (int) $row['total'];
            $grid[ $dow ][ $hr ] = $total;
            if ( $total > $busiest['total'] ) {
                $busiest = array( 'dow' => $dow, 'hr' => $hr, 'total' => $total );
            }
            if ( ! in_array( $dow, (array) $hours['days'], true ) || $hr < (int) $hours['open'] || $hr >= (int) $hours['close'] ) {
                $outside += $total;
            }
        }
        $d['heat']    = $grid;
        $d['busiest'] = $busiest;
        $d['outside'] = $outside;

        // Leads.
        $d['lead_methods'] = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT IF(capture_method = '', %s, capture_method) AS method, COUNT(*) AS total FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = '' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = 'website' AND conversation_id = 0 AND source <> 'manual')) GROUP BY method ORDER BY total DESC", 'chat', $l, $p['start'], $p['end'], $channel, $c, $channel, $channel ),
            ARRAY_A
        );
        // Lead form: shown -> started typing -> sent (form leads). Website only.
        $form_sent = 0;
        foreach ( $d['lead_methods'] as $row ) {
            $form_sent += 'form' === $row['method'] ? (int) $row['total'] : 0;
        }
        $d['form'] = nafcorp_dash_lead_form( $stats, $form_sent, $d['funnel_app'] );
        $d['leads_qualified'] = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = '' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = 'website' AND conversation_id = 0 AND source <> 'manual')) AND (status = %s OR (status <> %s AND name <> '' AND email <> '' AND phone <> ''))", $l, $p['start'], $p['end'], $channel, $c, $channel, $channel, 'qualified', 'not_qualified' )
        );
        $lead_pages = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT source_url FROM %i WHERE created_at >= %s AND created_at < %s AND source_url <> '' AND (%s = '' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = 'website' AND conversation_id = 0 AND source <> 'manual')) ORDER BY created_at DESC LIMIT 2000", $l, $p['start'], $p['end'], $channel, $c, $channel, $channel ),
            ARRAY_A
        );
        $pages = array();
        foreach ( $lead_pages as $row ) {
            $path           = nafcorp_app_path( $row['source_url'] );
            $pages[ $path ] = ( $pages[ $path ] ?? 0 ) + 1;
        }
        arsort( $pages );
        $d['lead_pages'] = array_slice( $pages, 0, 5, true );

        // Campaigns: utm_campaign on the page the chat started from.
        $tagged = (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT source_url, lead_id FROM %i WHERE created_at >= %s AND created_at < %s AND source_url LIKE %s AND (%s = \'\' OR channel = %s) ORDER BY created_at DESC LIMIT 5000',
                $c,
                $p['start'],
                $p['end'],
                '%' . $wpdb->esc_like( 'utm_campaign=' ) . '%',
                $channel,
                $channel
            ),
            ARRAY_A
        );
        $campaigns = array();
        foreach ( $tagged as $row ) {
            $query = (string) wp_parse_url( $row['source_url'], PHP_URL_QUERY );
            parse_str( $query, $args );
            $name = isset( $args['utm_campaign'] ) ? substr( sanitize_text_field( (string) $args['utm_campaign'] ), 0, 80 ) : '';
            if ( '' === $name ) {
                continue;
            }
            if ( ! isset( $campaigns[ $name ] ) ) {
                $campaigns[ $name ] = array( 'chats' => 0, 'leads' => 0 );
            }
            $campaigns[ $name ]['chats']++;
            $campaigns[ $name ]['leads'] += (int) $row['lead_id'] > 0 ? 1 : 0;
        }
        uasort( $campaigns, static function ( $a, $b ) { return $b['chats'] <=> $a['chats']; } );
        $d['campaigns'] = array_slice( $campaigns, 0, 8, true );

        // Countries (when the host sends them) and languages.
        $d['countries'] = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT country, COUNT(*) AS chats, SUM(lead_id > 0) AS leads FROM %i WHERE created_at >= %s AND created_at < %s AND country <> '' AND (%s = '' OR channel = %s) GROUP BY country ORDER BY chats DESC LIMIT 8", $c, $p['start'], $p['end'], $channel, $channel ),
            ARRAY_A
        );
        $d['languages'] = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT language, COUNT(*) AS chats FROM %i WHERE created_at >= %s AND created_at < %s AND language <> '' AND (%s = '' OR channel = %s) GROUP BY language ORDER BY chats DESC LIMIT 6", $c, $p['start'], $p['end'], $channel, $channel ),
            ARRAY_A
        );

        $d['recent_leads'] = (array) $wpdb->get_results(
            $wpdb->prepare( 'SELECT id, conversation_id, name, email, phone, source_url, status, created_at FROM %i WHERE created_at >= %s AND created_at < %s AND (%s = \'\' OR conversation_id IN (SELECT id FROM %i WHERE channel = %s) OR (%s = \'website\' AND conversation_id = 0 AND source <> \'manual\')) ORDER BY created_at DESC LIMIT 5', $l, $p['start'], $p['end'], $channel, $c, $channel, $channel ),
            ARRAY_A
        );

        // When recording of each kind of figure started.
        $d['counted_from'] = array(
            'widget'   => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(stat_date) FROM %i WHERE metric = %s', nafcorp_table( 'daily_stats' ), 'widget_load' ) ),
            'insights' => (string) get_option( 'nafcorp_insights_since', '' ),
        );

        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return $d;
    }
}

/* ------------------------------------------------------------------ small renderers */

if ( ! function_exists( 'nafcorp_dash_duration' ) ) {
    /**
     * "2m", "1h 5m", "45s".
     */
    function nafcorp_dash_duration( $seconds ) {
        $seconds = max( 0, (int) $seconds );
        if ( $seconds < 60 ) {
            /* translators: %d: seconds. */
            return sprintf( __( '%ds', 'plug-chatbot' ), $seconds );
        }
        $minutes = (int) round( $seconds / 60 );
        if ( $minutes < 60 ) {
            /* translators: %d: minutes. */
            return sprintf( __( '%dm', 'plug-chatbot' ), $minutes );
        }
        /* translators: 1: hours, 2: minutes. */
        return sprintf( __( '%1$dh %2$dm', 'plug-chatbot' ), intdiv( $minutes, 60 ), $minutes % 60 );
    }
}

if ( ! function_exists( 'nafcorp_dash_bar' ) ) {
    /**
     * One labelled bar row.
     *
     * @param string $label Text.
     * @param string $value Text shown on the right.
     * @param float  $share 0-100 width.
     * @param string $tone  Bar colour class.
     */
    function nafcorp_dash_bar( $label, $value, $share, $tone = '' ) {
        $share = max( 0, min( 100, (float) $share ) );
        ?>
        <li class="nafcorp-ui-bar <?php echo esc_attr( $tone ); ?>">
            <span class="nafcorp-ui-bar-label"><?php echo esc_html( $label ); ?></span>
            <span class="nafcorp-ui-bar-value"><?php echo esc_html( $value ); ?></span>
            <span class="nafcorp-ui-bar-track" aria-hidden="true"><span style="width: <?php echo esc_attr( round( $share > 0 ? max( 2, $share ) : 0, 1 ) ); ?>%"></span></span>
        </li>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_dash_line_chart' ) ) {
    /**
     * New and returning visitors per day, as an inline SVG area chart.
     *
     * @param array $series day => array( new, returning ).
     * @return string SVG markup built from numbers and escaped labels.
     */
    function nafcorp_dash_line_chart( $series ) {
        $w     = 1000;
        $h     = 260;
        $left  = 36;
        $right = 10;
        $top   = 12;
        $base  = 228;
        $days  = array_keys( $series );
        $count = count( $days );
        $max   = 0;
        foreach ( $series as $v ) {
            $max = max( $max, $v[0], $v[1] );
        }
        $step = max( 1, (int) ceil( $max / 4 ) );
        $max  = $step * 4;

        $x = static function ( $i ) use ( $count, $w, $left, $right ) {
            return $count > 1 ? $left + ( $w - $left - $right ) * $i / ( $count - 1 ) : $left + ( $w - $left - $right ) / 2;
        };
        $y = static function ( $v ) use ( $max, $top, $base ) {
            return $base - ( $base - $top ) * $v / $max;
        };

        $svg  = '<svg class="nafcorp-ui-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr__( 'Conversations per day: new and returning visitors', 'plug-chatbot' ) . '">';
        $svg .= '<defs>'
            . '<linearGradient id="nafcorp-g-new" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2563eb" stop-opacity="0.28"/><stop offset="1" stop-color="#2563eb" stop-opacity="0"/></linearGradient>'
            . '<linearGradient id="nafcorp-g-ret" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ea580c" stop-opacity="0.22"/><stop offset="1" stop-color="#ea580c" stop-opacity="0"/></linearGradient>'
            . '</defs>';

        for ( $g = 0; $g <= 4; $g++ ) {
            $gy   = round( $y( $step * $g ), 1 );
            $svg .= '<line x1="' . $left . '" x2="' . ( $w - $right ) . '" y1="' . $gy . '" y2="' . $gy . '" class="grid"/>';
            $svg .= '<text x="' . ( $left - 8 ) . '" y="' . ( $gy + 4 ) . '" text-anchor="end">' . (int) ( $step * $g ) . '</text>';
        }

        foreach ( array( 1 => 'is-returning', 0 => 'is-new' ) as $k => $class ) {
            $points = array();
            $i      = 0;
            foreach ( $series as $v ) {
                $points[] = array( round( $x( $i ), 1 ), round( $y( $v[ $k ] ), 1 ) );
                $i++;
            }
            if ( $count > 0 ) {
                $line = nafcorp_dash_smooth_path( $points );
                $fill = 'url(#' . ( 0 === $k ? 'nafcorp-g-new' : 'nafcorp-g-ret' ) . ')';
                $svg .= '<path class="area ' . $class . '" fill="' . $fill . '" d="' . $line . ' L' . $points[ $count - 1 ][0] . ',' . $base . ' L' . $points[0][0] . ',' . $base . ' Z"/>';
                $svg .= '<path class="line ' . $class . '" d="' . $line . '"/>';
            }
        }

        // About six date labels along the bottom.
        $every = max( 1, (int) ceil( $count / 6 ) );
        foreach ( $days as $i => $day ) {
            if ( 0 !== $i % $every && $i !== $count - 1 ) {
                continue;
            }
            if ( $i === $count - 1 && 0 !== $i % $every && ( $count - 1 ) % $every < $every / 2 ) {
                continue;
            }
            $label = wp_date( 'M j', strtotime( $day . ' 12:00:00' ) );
            $svg  .= '<text x="' . round( $x( $i ), 1 ) . '" y="' . ( $h - 6 ) . '" text-anchor="middle">' . esc_html( $label ) . '</text>';
        }

        return $svg . '</svg>';
    }
}

if ( ! function_exists( 'nafcorp_dash_smooth_path' ) ) {
    /**
     * A soft curve through the points. Control points sit halfway along x,
     * so the curve never goes above or below its neighbours.
     *
     * @param array $points List of array( x, y ).
     * @return string SVG path data (numbers only).
     */
    function nafcorp_dash_smooth_path( $points ) {
        $d = 'M' . $points[0][0] . ',' . $points[0][1];
        $n = count( $points );
        for ( $i = 1; $i < $n; $i++ ) {
            $mx = round( ( $points[ $i - 1 ][0] + $points[ $i ][0] ) / 2, 1 );
            $d .= ' C' . $mx . ',' . $points[ $i - 1 ][1] . ' ' . $mx . ',' . $points[ $i ][1] . ' ' . $points[ $i ][0] . ',' . $points[ $i ][1];
        }
        return $d;
    }
}

if ( ! function_exists( 'nafcorp_dash_sparkline' ) ) {
    /**
     * A tiny trend line for a stat card.
     *
     * @param int[]  $values Daily numbers.
     * @param string $color  Hex colour.
     * @return string SVG markup (numbers only).
     */
    function nafcorp_dash_sparkline( $values, $color ) {
        $values = array_values( array_map( 'intval', $values ) );
        // Long periods: add days together so the line stays readable.
        $bucket = max( 1, (int) ceil( count( $values ) / 30 ) );
        $values = array_map( 'array_sum', array_chunk( $values, $bucket ) );
        $count  = count( $values );
        if ( $count < 2 || 0 === max( $values ) ) {
            return '';
        }
        $w      = 120;
        $h      = 40;
        $max    = max( $values );
        $points = array();
        foreach ( $values as $i => $v ) {
            $points[] = array( round( $w * $i / ( $count - 1 ), 1 ), round( $h - 3 - ( $h - 6 ) * $v / $max, 1 ) );
        }
        $line  = nafcorp_dash_smooth_path( $points );
        $color = sanitize_hex_color( $color );
        $id    = 'nafcorp-spark-' . substr( md5( $color . implode( ',', $values ) ), 0, 8 );
        return '<svg class="nafcorp-ui-spark" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none">'
            . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $color . '" stop-opacity="0.25"/><stop offset="1" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs>'
            . '<path d="' . $line . ' L' . $w . ',' . $h . ' L0,' . $h . ' Z" fill="url(#' . $id . ')"/>'
            . '<path d="' . $line . '" fill="none" stroke="' . $color . '" stroke-width="2" stroke-linecap="round" vector-effect="non-scaling-stroke"/>'
            . '</svg>';
    }
}

if ( ! function_exists( 'nafcorp_dash_ring' ) ) {
    /**
     * A progress ring.
     *
     * @param int|null $pct   0-100, or null for no data.
     * @param string   $color Hex colour.
     * @param int      $size  Pixels.
     * @return string SVG markup (numbers only).
     */
    function nafcorp_dash_ring( $pct, $color, $size = 56 ) {
        $color = sanitize_hex_color( $color );
        $r     = 15.9155; // Circumference of 100, so the dash equals the percentage.
        $pct   = null === $pct ? 0 : max( 0, min( 100, (int) $pct ) );
        return '<svg class="nafcorp-ui-ring" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 36 36">'
            . '<circle cx="18" cy="18" r="' . $r . '" fill="none" stroke="#f1eeed" stroke-width="3.6"/>'
            . ( $pct > 0 ? '<circle cx="18" cy="18" r="' . $r . '" fill="none" stroke="' . $color . '" stroke-width="3.6" stroke-linecap="round" stroke-dasharray="' . $pct . ' ' . ( 100 - $pct ) . '" transform="rotate(-90 18 18)"/>' : '' )
            . '</svg>';
    }
}

if ( ! function_exists( 'nafcorp_dash_section' ) ) {
    /**
     * A small heading that groups the cards below it.
     */
    function nafcorp_dash_section( $title, $text = '' ) {
        ?>
        <div class="nafcorp-ui-section">
            <h2><?php echo esc_html( $title ); ?></h2>
            <?php if ( $text ) : ?>
                <p><?php echo esc_html( $text ); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_dash_csat_card' ) ) {
    /**
     * "Visitor ratings": how visitors rated their chats in the period.
     *
     * @param array  $csat  From nafcorp_csat_summary().
     * @param string $label Period label.
     */
    function nafcorp_dash_csat_card( $csat, $label ) {
        $labels  = nafcorp_csat_score_labels();
        $reasons = nafcorp_csat_reasons();
        ?>
        <section class="nafcorp-ui-card nafcorp-ui-gap nafcorp-dash-csat">
            <?php nafcorp_app_card_head( 'thumbsUp', __( 'Visitor ratings', 'plug-chatbot' ), $label, $csat['scores']['bad'] > 0 ? nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'view' => 'unhappy' ) ) : '', __( 'See unhappy chats', 'plug-chatbot' ), 'amber' ); ?>
            <?php if ( 0 === $csat['total'] ) : ?>
                <div class="nafcorp-ui-empty">
                    <strong><?php esc_html_e( 'No chats rated in this period', 'plug-chatbot' ); ?></strong>
                    <?php esc_html_e( 'Visitors are asked “How was your chat?” when they end a chat or your team closes it. Turn this on or off in AI Builder, step Look.', 'plug-chatbot' ); ?>
                </div>
            <?php else : ?>
                <div class="nafcorp-ui-columns is-three">
                    <div class="nafcorp-dash-csat-score">
                        <?php echo wp_kses( nafcorp_dash_ring( (int) $csat['good_rate'], '#15803d', 72 ), nafcorp_kses_ui_allowed() ); ?>
                        <span>
                            <strong><?php echo esc_html( (int) $csat['good_rate'] . '%' ); ?></strong>
                            <?php
                            /* translators: %s: number of rated chats. */
                            echo esc_html( sprintf( _n( 'rated Good, from %s chat', 'rated Good, from %s chats', $csat['total'], 'plug-chatbot' ), nafcorp_app_number( $csat['total'] ) ) );
                            ?>
                        </span>
                    </div>
                    <div>
                        <span class="nafcorp-ui-muted"><?php esc_html_e( 'Ratings', 'plug-chatbot' ); ?></span>
                        <ul class="nafcorp-ui-bars">
                            <?php
                            foreach ( array( 'good', 'okay', 'bad' ) as $key ) {
                                $share = (int) round( 100 * $csat['scores'][ $key ] / $csat['total'] );
                                nafcorp_dash_bar( $labels[ $key ], nafcorp_app_number( $csat['scores'][ $key ] ) . ' · ' . $share . '%', $share, 'is-csat-' . $key );
                            }
                            ?>
                        </ul>
                        <p class="nafcorp-ui-muted">
                            <?php
                            $ai_rate   = nafcorp_dash_rate( $csat['by']['ai']['good'], $csat['by']['ai']['total'] );
                            $team_rate = nafcorp_dash_rate( $csat['by']['team']['good'], $csat['by']['team']['total'] );
                            echo esc_html(
                                sprintf(
                                    /* translators: 1: percent Good for AI chats, 2: percent Good for team chats. */
                                    __( 'Good: AI chats %1$s · team chats %2$s', 'plug-chatbot' ),
                                    null === $ai_rate ? '—' : $ai_rate . '%',
                                    null === $team_rate ? '—' : $team_rate . '%'
                                )
                            );
                            ?>
                        </p>
                    </div>
                    <div>
                        <span class="nafcorp-ui-muted"><?php esc_html_e( 'Why chats were rated Bad', 'plug-chatbot' ); ?></span>
                        <?php if ( ! $csat['reasons'] ) : ?>
                            <p class="nafcorp-ui-muted"><?php esc_html_e( 'No reasons given.', 'plug-chatbot' ); ?></p>
                        <?php else : ?>
                            <ul class="nafcorp-ui-bars">
                                <?php
                                $reason_total = array_sum( $csat['reasons'] );
                                foreach ( $csat['reasons'] as $key => $count ) {
                                    $share = (int) round( 100 * $count / $reason_total );
                                    nafcorp_dash_bar( $reasons[ $key ] ?? $key, nafcorp_app_number( $count ) . ' · ' . $share . '%', $share, 'is-csat-bad' );
                                }
                                ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ( count( $csat['by_channel'] ?? array() ) > 1 ) : ?>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Ratings by channel', 'plug-chatbot' ); ?></span>
                    <ul class="nafcorp-dash-ch-ratings">
                        <?php foreach ( $csat['by_channel'] as $key => $row ) : ?>
                            <li>
                                <span class="nafcorp-ch-chip is-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( nafcorp_report_channels()[ $key ] ?? ucfirst( $key ) ); ?></span>
                                <span>
                                    <?php
                                    echo esc_html(
                                        sprintf(
                                            /* translators: 1: percent rated Good, 2: Good count, 3: Okay count, 4: Bad count. */
                                            __( '%1$s Good · %2$s Good, %3$s Okay, %4$s Bad', 'plug-chatbot' ),
                                            (int) round( 100 * $row['good'] / max( 1, $row['total'] ) ) . '%',
                                            nafcorp_app_number( $row['good'] ),
                                            nafcorp_app_number( $row['okay'] ),
                                            nafcorp_app_number( $row['bad'] )
                                        )
                                    );
                                    ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_funnel' ) ) {
    /**
     * Funnel card body for the Dashboard and Analytics, as in the app: the
     * steps in their usual order, each as a share of the step before (or of
     * the step named in 'of'), bars sized against the biggest step.
     *
     * @param array  $steps List of array( key, label, value, of ) in order.
     * @param string $empty Text when every step is 0.
     */
    function nafcorp_app_funnel( $steps, $empty ) {
        $colors = array( '#d92f24', '#f0642f', '#e29a12', '#3b7bea', '#16a34a', '#7c3aed' );
        $steps  = array_values( (array) $steps );
        $values = array();
        foreach ( $steps as $step ) {
            $values[ (string) ( $step['key'] ?? '' ) ] = (int) $step['value'];
        }
        $top = $steps ? max( array_map( 'intval', wp_list_pluck( $steps, 'value' ) ) ) : 0;
        if ( 0 === $top ) {
            echo '<div class="nafcorp-ui-empty">' . esc_html( $empty ) . '</div>';
            return;
        }
        echo '<ol class="nafcorp-ui-funnel">';
        foreach ( $steps as $i => $step ) {
            $value = (int) $step['value'];
            $of    = (string) ( $step['of'] ?? '' );
            $base  = null;
            $title = '';
            if ( $i > 0 ) {
                $base_step = '' !== $of && isset( $values[ $of ] ) ? $steps[ array_search( $of, array_keys( $values ), true ) ] : $steps[ $i - 1 ];
                $base      = (int) $base_step['value'];
                /* translators: 1: percentage, 2: name of the step it is a share of. */
                $title = sprintf( __( '%1$s%% of %2$s', 'plug-chatbot' ), $base > 0 ? (int) round( $value / $base * 100 ) : 0, function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $base_step['label'] ) : strtolower( (string) $base_step['label'] ) );
            }
            $rate  = 0 === $i ? 100 : ( $base > 0 ? (int) round( $value / $base * 100 ) : 0 );
            $width = $value > 0 ? min( 100, max( 3, $value / $top * 100 ) ) : 0;
            echo '<li class="nafcorp-ui-funnel-step" style="--nafcorp-ui-step: ' . esc_attr( $colors[ $i % count( $colors ) ] ) . '">';
            echo '<span class="nafcorp-ui-funnel-label"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '>' . esc_html( (string) $step['label'] ) . '</span>';
            echo '<span class="nafcorp-ui-funnel-value">' . esc_html( nafcorp_app_number( $value ) ) . '<span class="nafcorp-ui-funnel-rate">' . esc_html( $rate . '%' ) . '</span></span>';
            echo '<span class="nafcorp-ui-funnel-bar"><span style="width: ' . esc_attr( round( $width, 1 ) ) . '%"></span></span>';
            echo '</li>';
        }
        echo '</ol>';
    }
}

if ( ! function_exists( 'nafcorp_dash_shop' ) ) {
    /**
     * Shopping in the chat: product cards shown, opened and added to the
     * cart, plus offers and order questions. Empty when there is no store
     * and nothing was counted. Website only.
     *
     * @param array $stats Daily counts summed for the period.
     * @return array
     */
    function nafcorp_dash_shop( $stats ) {
        $n    = static function ( $key ) use ( $stats ) {
            return (int) ( $stats[ $key ] ?? 0 );
        };
        $keys = array( 'products_shown', 'product_cards', 'product_open', 'add_to_cart', 'offer_shown', 'offer_copy', 'order_answered', 'order_tracking', 'stock_request', 'stock_sent' );
        $sum  = 0;
        foreach ( $keys as $key ) {
            $sum += $n( $key );
        }
        $store = function_exists( 'nafcorp_store_settings' ) ? nafcorp_store_settings() : array( 'ready' => false );
        if ( 0 === $sum && empty( $store['ready'] ) ) {
            return array();
        }
        return array(
            'funnel'  => array(
                array( 'key' => 'product_cards', 'label' => __( 'Products shown', 'plug-chatbot' ), 'value' => $n( 'product_cards' ) ),
                array( 'key' => 'product_open', 'label' => __( 'Opened', 'plug-chatbot' ), 'value' => $n( 'product_open' ) ),
                array( 'key' => 'add_to_cart', 'label' => __( 'Add to cart', 'plug-chatbot' ), 'value' => $n( 'add_to_cart' ) ),
            ),
            'figures' => array(
                array( __( 'Answers with products', 'plug-chatbot' ), $n( 'products_shown' ) ),
                array( __( 'Offers shown', 'plug-chatbot' ), $n( 'offer_shown' ) ),
                array( __( 'Offer codes copied', 'plug-chatbot' ), $n( 'offer_copy' ) ),
                array( __( 'Orders looked up', 'plug-chatbot' ), $n( 'order_answered' ) ),
                array( __( 'Track order pressed', 'plug-chatbot' ), $n( 'order_tracking' ) ),
                array( __( 'Notify me requests', 'plug-chatbot' ), $n( 'stock_request' ) ),
                array( __( 'Back-in-stock emails sent', 'plug-chatbot' ), $n( 'stock_sent' ) ),
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_lead_form' ) ) {
    /**
     * Lead form funnel: saw the form, started typing, sent. Website only.
     *
     * @param array $stats    Daily counts summed for the period.
     * @param int   $sent     Leads the form saved in the period.
     * @param bool  $app_only A chat app channel is chosen.
     * @return array Empty when there is nothing to show.
     */
    function nafcorp_dash_lead_form( $stats, $sent, $app_only = false ) {
        if ( $app_only ) {
            return array();
        }
        $shown   = (int) ( $stats['capture_shown'] ?? 0 );
        $started = (int) ( $stats['capture_started'] ?? 0 );
        $sent    = (int) $sent;
        if ( 0 === $shown + $started + $sent ) {
            return array();
        }
        // Visitors who were already known skip the form; never show more sent than shown.
        $shown   = max( $shown, $started, $sent );
        $started = max( $started, $sent );
        return array(
            'steps'     => array(
                array( 'key' => 'shown', 'label' => __( 'Saw the form', 'plug-chatbot' ), 'value' => $shown ),
                array( 'key' => 'started', 'label' => __( 'Started filling it in', 'plug-chatbot' ), 'value' => $started ),
                array( 'key' => 'sent', 'label' => __( 'Sent', 'plug-chatbot' ), 'value' => $sent ),
            ),
            'abandoned' => max( 0, $started - $sent ),
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_appointments' ) ) {
    /**
     * Bookings made in the period, by status, and the show rate
     * (completed out of completed + missed). Empty when appointments are
     * off and nothing was booked.
     *
     * @param array $p Period.
     * @return array
     */
    function nafcorp_dash_appointments( $p ) {
        global $wpdb;
        if ( ! function_exists( 'nafcorp_appt_settings' ) ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i WHERE created_at >= %s AND created_at < %s GROUP BY status LIMIT 20', nafcorp_table( 'appointments' ), $p['start'], $p['end'] ), ARRAY_A );
        $by   = array_fill_keys( array( 'pending', 'confirmed', 'completed', 'cancelled', 'no_show', 'declined' ), 0 );
        foreach ( $rows as $row ) {
            if ( isset( $by[ $row['status'] ] ) ) {
                $by[ $row['status'] ] = (int) $row['total'];
            }
        }
        $total = array_sum( $by );
        $on    = ! empty( nafcorp_appt_settings()['enabled'] );
        if ( 0 === $total && ! $on ) {
            return array();
        }
        $finished = $by['completed'] + $by['no_show'];
        return array(
            'total'     => $total,
            'by'        => $by,
            'show_rate' => $finished > 0 ? (int) round( $by['completed'] / $finished * 100 ) : null,
            // As in the app: 5 or more finished and over 30% missed.
            'many_missed' => $finished >= 5 && $by['no_show'] / $finished > 0.3,
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_weekdays' ) ) {
    function nafcorp_dash_weekdays() {
        global $wp_locale;
        $names = array();
        // 1 = Monday ... 7 = Sunday.
        for ( $i = 1; $i <= 7; $i++ ) {
            $names[ $i ] = $wp_locale ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $i % 7 ) ) : gmdate( 'D', strtotime( 'Sunday +' . $i . ' days' ) );
        }
        return $names;
    }
}

if ( ! function_exists( 'nafcorp_dash_hour_label' ) ) {
    function nafcorp_dash_hour_label( $hour ) {
        return wp_date( 'ga', mktime( (int) $hour, 0, 0, 1, 1, 2026 ), new DateTimeZone( 'UTC' ) );
    }
}

/* ------------------------------------------------------------------ page */

if ( ! function_exists( 'nafcorp_app_render_dashboard' ) ) {
    function nafcorp_app_render_dashboard() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Copy a batch of older saved chats into the new tables, if any are left.
        if ( ! get_option( 'nafcorp_legacy_logs_migrated' ) ) {
            nafcorp_migrate_legacy_chat_logs();
        }

        $req     = nafcorp_get_fields( array( 'range' => 'key', 'from' => 'text', 'to' => 'text', 'channel' => 'key' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filters.
        $p       = nafcorp_dash_period_from_request( $req );
        $channel = nafcorp_report_channel_from( $req['channel'] ?? '' );
        $d       = nafcorp_dash_data( $p, $channel );
        $prefs   = nafcorp_dash_prefs();
        $label   = $p['label'];
        $slug    = NAFCORP_APP_DASHBOARD;
        $args    = nafcorp_dash_period_args( $p, $channel );

        $settings       = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings       = is_array( $settings ) ? $settings : array();
        $provider_ready = function_exists( 'nafcorp_get_active_ai_provider' ) && '' !== nafcorp_get_active_ai_provider( $settings );
        $tz_name        = nafcorp_dash_tz_label();

        nafcorp_app_open_page( $slug, array( 'prefs_saved' => array( 'success', __( 'Saved.', 'plug-chatbot' ) ) ) );
        ?>
        <?php
        $user      = wp_get_current_user();
        $hour_now  = (int) wp_date( 'G' );
        $greeting  = $hour_now < 12 ? __( 'Good morning', 'plug-chatbot' ) : ( $hour_now < 17 ? __( 'Good afternoon', 'plug-chatbot' ) : __( 'Good evening', 'plug-chatbot' ) );
        $lead_rate = nafcorp_dash_rate( $d['leads'], $d['chats'] );
        $saved_min = $d['by_ai'] * $prefs['minutes_saved'];
        ?>
        <section class="nafcorp-ui-hero">
            <div class="nafcorp-ui-hero-main">
                <p class="nafcorp-ui-hero-hello">
                    <?php
                    /* translators: 1: greeting, 2: user's name. */
                    echo esc_html( sprintf( __( '%1$s, %2$s', 'plug-chatbot' ), $greeting, $user->display_name ) );
                    ?>
                </p>
                <h2 class="nafcorp-ui-hero-title">
                    <?php
                    if ( $d['chats'] > 0 ) {
                        echo esc_html(
                            sprintf(
                                /* translators: 1: conversations, 2: leads. */
                                __( 'Your chatbot had %1$s conversations and found %2$s leads.', 'plug-chatbot' ),
                                nafcorp_app_number( $d['chats'] ),
                                nafcorp_app_number( $d['leads'] )
                            )
                        );
                    } else {
                        esc_html_e( 'No chats in this period yet. They will show here as visitors start talking.', 'plug-chatbot' );
                    }
                    ?>
                </h2>
                <p class="nafcorp-ui-subtitle">
                    <?php
                    /* translators: 1: period, 2: channel (Website, WhatsApp or "all channels"), 3: time zone. */
                    echo esc_html( sprintf( __( '%1$s · %2$s · %3$s time', 'plug-chatbot' ), $label, '' !== $channel ? nafcorp_report_channels()[ $channel ] : __( 'all channels', 'plug-chatbot' ), $tz_name ) );
                    ?>
                </p>
                <ul class="nafcorp-ui-hero-chips">
                    <li class="is-green"><strong><?php echo null === $d['resolved'] ? '&mdash;' : esc_html( $d['resolved'] . '%' ); ?></strong> <?php esc_html_e( 'answered by the AI alone', 'plug-chatbot' ); ?></li>
                    <li class="is-blue"><strong><?php echo esc_html( nafcorp_dash_duration( $saved_min * 60 ) ); ?></strong> <?php esc_html_e( 'of your time saved', 'plug-chatbot' ); ?></li>
                    <li class="is-violet"><strong><?php echo null === $lead_rate ? '&mdash;' : esc_html( $lead_rate . '%' ); ?></strong> <?php esc_html_e( 'of chats became leads', 'plug-chatbot' ); ?></li>
                </ul>
            </div>

            <div class="nafcorp-ui-hero-tools">
                <nav class="nafcorp-ui-segment" aria-label="<?php esc_attr_e( 'Period', 'plug-chatbot' ); ?>">
                    <?php
                    $short = array(
                        '7'   => __( '7 days', 'plug-chatbot' ),
                        '30'  => __( '30 days', 'plug-chatbot' ),
                        '90'  => __( '90 days', 'plug-chatbot' ),
                        '180' => __( '180 days', 'plug-chatbot' ),
                    );
                    foreach ( $short as $key => $name ) :
                        $on = (string) $key === (string) $p['range'];
                        ?>
                        <a href="<?php echo esc_url( nafcorp_app_url( $slug, nafcorp_dash_period_args( array( 'range' => $key ), $channel ) ) ); ?>"<?php echo $on ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html( $name ); ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="nafcorp-ui-hero-actions">
                    <form method="get" class="nafcorp-dash-channel" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                        <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                        <?php foreach ( nafcorp_dash_period_args( $p ) as $k => $v ) : ?>
                            <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                        <?php endforeach; ?>
                        <label class="screen-reader-text" for="nafcorp-dash-channel"><?php esc_html_e( 'Channel', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-dash-channel" name="channel" class="nafcorp-ui-btn" data-nafcorp-autosubmit>
                            <option value=""><?php esc_html_e( 'All channels', 'plug-chatbot' ); ?></option>
                            <?php foreach ( nafcorp_report_channels() as $key => $name ) : ?>
                                <option value="<?php echo esc_attr( $key ); ?>"<?php selected( $channel, $key ); ?>><?php echo esc_html( $name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></button></noscript>
                    </form>
                    <details class="nafcorp-ui-custom-range"<?php echo 'custom' === $p['range'] ? ' open' : ''; ?>>
                        <summary class="nafcorp-ui-btn<?php echo 'custom' === $p['range'] ? ' is-on' : ''; ?>"><?php echo wp_kses( nafcorp_app_icon( 'calendar', 15 ), nafcorp_kses_ui_allowed() ); ?><?php esc_html_e( 'Custom dates', 'plug-chatbot' ); ?></summary>
                        <form method="get" class="nafcorp-ui-custom" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                            <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                            <input type="hidden" name="range" value="custom">
                            <?php if ( '' !== $channel ) : ?>
                                <input type="hidden" name="channel" value="<?php echo esc_attr( $channel ); ?>">
                            <?php endif; ?>
                            <label for="nafcorp-dash-from"><?php esc_html_e( 'From', 'plug-chatbot' ); ?></label>
                            <input type="date" id="nafcorp-dash-from" name="from" value="<?php echo esc_attr( $p['from'] ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
                            <label for="nafcorp-dash-to"><?php esc_html_e( 'To', 'plug-chatbot' ); ?></label>
                            <input type="date" id="nafcorp-dash-to" name="to" value="<?php echo esc_attr( $p['to'] ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
                            <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></button>
                        </form>
                    </details>
                    <a class="nafcorp-ui-btn nafcorp-ui-export" href="<?php echo esc_url( wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php?action=nafcorp_app_dashboard_csv' ) ), 'nafcorp_app_dashboard_csv' ) ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'download', 15 ), nafcorp_kses_ui_allowed() ); ?><?php esc_html_e( 'Export CSV', 'plug-chatbot' ); ?></a>
                </div>
            </div>
        </section>

        <?php
        // Figures that only started being recorded inside this period.
        $later = array();
        if ( '' !== $d['counted_from']['widget'] && $d['counted_from']['widget'] > $p['from'] ) {
            /* translators: %s: date. */
            $later[] = sprintf( __( 'chat button views from %s', 'plug-chatbot' ), wp_date( get_option( 'date_format' ), strtotime( $d['counted_from']['widget'] . ' 12:00:00' ) ) );
        }
        if ( '' !== $d['counted_from']['insights'] && $d['counted_from']['insights'] > $p['from'] ) {
            /* translators: %s: date. */
            $later[] = sprintf( __( 'unanswered questions, languages and countries from %s', 'plug-chatbot' ), wp_date( get_option( 'date_format' ), strtotime( $d['counted_from']['insights'] . ' 12:00:00' ) ) );
        }
        ?>
        <?php if ( $later ) : ?>
            <div class="nafcorp-ui-info">
                <?php echo wp_kses( nafcorp_app_icon( 'alertCircle', 15 ), nafcorp_kses_ui_allowed() ); ?>
                <span>
                    <?php
                    /* translators: %s: list of figures and the dates they start. */
                    echo esc_html( sprintf( __( 'Some figures start later than this period: %s. Earlier days show less than really happened.', 'plug-chatbot' ), implode( '; ', $later ) ) );
                    ?>
                </span>
            </div>
        <?php endif; ?>

        <?php if ( ! $provider_ready ) : ?>
            <section class="nafcorp-ui-card nafcorp-ui-setup">
                <?php nafcorp_app_card_head( 'alertCircle', __( 'Finish setting up your chatbot', 'plug-chatbot' ), __( 'Add your OpenAI or xAI key and choose a model so the chatbot can answer visitors.', 'plug-chatbot' ), nafcorp_app_url( 'nafcorp-ai-intake-site-settings' ), __( 'Open Settings', 'plug-chatbot' ) ); ?>
            </section>
        <?php endif; ?>

        <?php nafcorp_dash_section( __( 'At a glance', 'plug-chatbot' ), __( 'Compared with the period before', 'plug-chatbot' ) ); ?>
        <div class="nafcorp-ui-stats is-3">
            <?php
            $lead_share = nafcorp_dash_rate( $d['leads'], $d['chats'] );
            $chat_days = array_map( 'array_sum', $d['series'] );
            nafcorp_app_stat_card( 'messageCircle', 'is-total', __( 'Conversations', 'plug-chatbot' ), esc_html( nafcorp_app_number( $d['chats'] ) ), nafcorp_app_delta( $d['chats'], $d['chats_prev'] ), nafcorp_dash_sparkline( $chat_days, '#d92f24' ) );
            nafcorp_app_stat_card(
                'userPlus',
                'is-qualified',
                __( 'Leads captured', 'plug-chatbot' ),
                esc_html( nafcorp_app_number( $d['leads'] ) ),
                nafcorp_app_delta( $d['leads'], $d['leads_prev'] ) . ( null !== $lead_share ? '<span class="nafcorp-ui-note">' . esc_html(
                    /* translators: 1: percentage, 2: number of chats. */
                    sprintf( __( 'From %1$s%% of %2$s chats', 'plug-chatbot' ), $lead_share, nafcorp_app_number( $d['chats'] ) )
                ) . '</span>' : '' ),
                nafcorp_dash_sparkline( $d['lead_series'], '#7c3aed' )
            );
            nafcorp_app_stat_card(
                'clock',
                'is-new',
                __( 'Team reply time', 'plug-chatbot' ),
                null === $d['reply_seconds'] ? '&mdash;' : esc_html( nafcorp_dash_duration( $d['reply_seconds'] ) ),
                '<span class="nafcorp-ui-note">' . esc_html(
                    null === $d['reply_seconds']
                        ? __( 'No team replies in this period', 'plug-chatbot' )
                        /* translators: 1: number of chats, 2: number waiting. */
                        : sprintf( _n( 'Average of %1$s chat · %2$s waiting', 'Average of %1$s chats · %2$s waiting', $d['reply_chats'], 'plug-chatbot' ), nafcorp_app_number( $d['reply_chats'] ), nafcorp_app_number( $d['waiting'] ) )
                ) . '</span>'
            );
            nafcorp_app_stat_card(
                'checkCircle',
                'is-success',
                __( 'Resolved by AI', 'plug-chatbot' ),
                null === $d['resolved'] ? '&mdash;' : esc_html( $d['resolved'] . '%' ),
                ( null === $d['resolved'] || null === $d['resolved_prev'] ? '' : nafcorp_app_delta( $d['resolved'], $d['resolved_prev'] ) ) . '<span class="nafcorp-ui-note">' . esc_html(
                    /* translators: 1: chats the AI handled alone, 2: chats with a question. */
                    sprintf( __( '%1$s of %2$s chats', 'plug-chatbot' ), nafcorp_app_number( $d['by_ai'] ), nafcorp_app_number( $d['asked'] ) )
                ) . '</span>',
                null === $d['resolved'] ? '' : nafcorp_dash_ring( $d['resolved'], '#15803d' )
            );
            nafcorp_app_stat_card(
                'thumbsUp',
                'is-warning',
                __( 'Helpful replies', 'plug-chatbot' ),
                null === $d['helpful'] ? '&mdash;' : esc_html( $d['helpful'] . '%' ),
                '<span class="nafcorp-ui-note">' . esc_html(
                    0 === $d['rated']
                        ? __( 'No replies rated yet', 'plug-chatbot' )
                        /* translators: %s: number of rated answers. */
                        : sprintf( _n( 'From %s rated answer', 'From %s rated answers', $d['rated'], 'plug-chatbot' ), nafcorp_app_number( $d['rated'] ) )
                ) . '</span>',
                null === $d['helpful'] ? '' : nafcorp_dash_ring( $d['helpful'], '#d97706' )
            );

            $saved_minutes = $d['by_ai'] * $prefs['minutes_saved'];
            ob_start();
            ?>
            <span class="nafcorp-ui-note">
                <?php
                /* translators: 1: chats, 2: minutes per chat. */
                echo esc_html( sprintf( __( '%1$s chats × %2$s min', 'plug-chatbot' ), nafcorp_app_number( $d['by_ai'] ), $prefs['minutes_saved'] ) );
                ?>
                <details class="nafcorp-ui-inline-edit">
                    <summary><?php esc_html_e( 'Change', 'plug-chatbot' ); ?></summary>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="nafcorp_app_dashboard_prefs">
                        <?php foreach ( $args as $k => $v ) : ?>
                            <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                        <?php endforeach; ?>
                        <?php wp_nonce_field( 'nafcorp_app_dashboard_prefs' ); ?>
                        <label for="nafcorp-minutes-saved"><?php esc_html_e( 'Minutes a person would spend on one chat', 'plug-chatbot' ); ?></label>
                        <input type="number" id="nafcorp-minutes-saved" name="minutes_saved" min="1" max="120" value="<?php echo esc_attr( $prefs['minutes_saved'] ); ?>">
                        <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button>
                    </form>
                </details>
            </span>
            <?php
            $saved_note = (string) ob_get_clean();
            nafcorp_app_stat_card( 'zap', 'is-success', __( 'Time saved by AI', 'plug-chatbot' ), esc_html( nafcorp_dash_duration( $saved_minutes * 60 ) ), $saved_note ); // Note markup above is escaped.
            ?>
        </div>

        <div class="nafcorp-ui-row is-even">
            <section class="nafcorp-ui-card nafcorp-ui-insight">
                <span class="nafcorp-ui-insight-icon" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( 'trendingUp', 18 ), nafcorp_kses_ui_allowed() ); ?></span>
                <div>
                    <p class="nafcorp-ui-eyebrow"><?php esc_html_e( 'Trending', 'plug-chatbot' ); ?></p>
                    <?php
                    $chat_change = $d['chats_prev'] > 0 ? (int) round( ( $d['chats'] - $d['chats_prev'] ) / $d['chats_prev'] * 100 ) : null;
                    if ( null !== $d['resolved'] && $d['resolved'] >= 60 && $d['asked'] >= 3 ) {
                        /* translators: %s: percentage. */
                        $insight_title = sprintf( __( 'The AI resolved %s%% of conversations on its own', 'plug-chatbot' ), $d['resolved'] );
                        $insight_copy  = __( 'Only a small share of conversations needed a person.', 'plug-chatbot' );
                    } elseif ( null !== $chat_change && 0 !== $chat_change ) {
                        $insight_title = $chat_change > 0
                            /* translators: %s: percentage. */
                            ? sprintf( __( 'Conversations are up %s%%', 'plug-chatbot' ), $chat_change )
                            /* translators: %s: percentage. */
                            : sprintf( __( 'Conversations are down %s%%', 'plug-chatbot' ), abs( $chat_change ) );
                        $insight_copy = __( 'Compared with the period before.', 'plug-chatbot' );
                    } else {
                        $insight_title = __( 'Not enough chats to spot a trend yet', 'plug-chatbot' );
                        $insight_copy  = __( 'Trends show once visitors have chatted for a while.', 'plug-chatbot' );
                    }
                    ?>
                    <h2><?php echo esc_html( $insight_title ); ?></h2>
                    <p><?php echo esc_html( $insight_copy ); ?></p>
                </div>
            </section>
            <section class="nafcorp-ui-card nafcorp-ui-insight">
                <span class="nafcorp-ui-insight-icon" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 18 ), nafcorp_kses_ui_allowed() ); ?></span>
                <div>
                    <p class="nafcorp-ui-eyebrow"><?php esc_html_e( 'Insight', 'plug-chatbot' ); ?></p>
                    <h2><?php esc_html_e( 'Most asked question this period', 'plug-chatbot' ); ?></h2>
                    <?php if ( $d['questions'] ) : ?>
                        <p>
                            <?php
                            /* translators: 1: question, 2: times asked. */
                            echo esc_html( sprintf( _n( '“%1$s” · asked %2$s time', '“%1$s” · asked %2$s times', (int) $d['questions'][0]['total'], 'plug-chatbot' ), $d['questions'][0]['question'], nafcorp_app_number( $d['questions'][0]['total'] ) ) );
                            ?>
                        </p>
                    <?php else : ?>
                        <p><?php esc_html_e( 'No questions asked in this period.', 'plug-chatbot' ); ?></p>
                    <?php endif; ?>
                </div>
                <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations' ) ); ?>"><?php esc_html_e( 'View chats', 'plug-chatbot' ); ?> &rarr;</a>
            </section>
        </div>

        <?php nafcorp_dash_section( __( 'Conversations', 'plug-chatbot' ), __( 'Who chatted and how far they went', 'plug-chatbot' ) ); ?>
        <div class="nafcorp-ui-row is-wide">
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'messageCircle', __( 'Conversation summary', 'plug-chatbot' ), $label . ' · ' . __( 'new and returning visitors', 'plug-chatbot' ), '', '', 'blue' ); ?>
                <div class="nafcorp-ui-figures">
                    <div><strong><?php echo esc_html( nafcorp_app_number( $d['chats'] ) ); ?></strong><span><?php esc_html_e( 'Total conversations', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( nafcorp_app_number( $d['visitors_new'] ) ); ?></strong><span class="is-new"><?php esc_html_e( 'New visitors', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( nafcorp_app_number( $d['visitors_return'] ) ); ?></strong><span class="is-returning"><?php esc_html_e( 'Returning visitors', 'plug-chatbot' ); ?></span></div>
                </div>
                <?php echo wp_kses( nafcorp_dash_line_chart( $d['series'] ), nafcorp_kses_ui_allowed() ); ?>
            </section>
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'userPlus', __( 'New visitors', 'plug-chatbot' ), __( 'First-time chats', 'plug-chatbot' ) . ' · ' . $label, '', '', 'violet' ); ?>
                <?php $all_visitors = $d['visitors_new'] + $d['visitors_return']; ?>
                <?php if ( $all_visitors > 0 ) : ?>
                    <?php $new_share = (int) round( $d['visitors_new'] / $all_visitors * 100 ); ?>
                    <div class="nafcorp-ui-donut" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: percentage. */ __( '%s%% new visitors', 'plug-chatbot' ), $new_share ) ); ?>">
                        <?php echo wp_kses( nafcorp_dash_ring( $new_share, '#2563eb', 150 ), nafcorp_kses_ui_allowed() ); ?>
                        <div class="nafcorp-ui-donut-label"><strong><?php echo esc_html( nafcorp_app_number( $d['visitors_new'] ) ); ?></strong><span><?php esc_html_e( 'new visitors', 'plug-chatbot' ); ?></span></div>
                    </div>
                    <div class="nafcorp-ui-split-legend">
                        <span class="is-new"><?php echo esc_html( sprintf( /* translators: %s: percentage. */ __( '%s%% new', 'plug-chatbot' ), $new_share ) ); ?></span>
                        <span class="is-returning"><?php echo esc_html( sprintf( /* translators: %s: percentage. */ __( '%s%% returning', 'plug-chatbot' ), 100 - $new_share ) ); ?></span>
                    </div>
                <?php else : ?>
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'No visitors chatted in this period.', 'plug-chatbot' ); ?></div>
                <?php endif; ?>
            </section>
        </div>

        <div class="nafcorp-ui-row is-wide">
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'filter', __( 'Conversion funnel', 'plug-chatbot' ), $label . ' · ' . __( 'website visitors · % of the step before', 'plug-chatbot' ), '', '', 'amber' ); ?>
                <?php nafcorp_app_funnel( $d['funnel'], $d['funnel_app'] ? nafcorp_web_funnel_note() : __( 'Chat button views, opens, chats and leads will show here.', 'plug-chatbot' ) ); ?>
            </section>
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'sparkles', __( 'Top questions', 'plug-chatbot' ), $label, '', '', 'pink' ); ?>
                <?php
                $q_tabs = array(
                    'top'        => array( __( 'Most asked', 'plug-chatbot' ), $d['questions'], __( 'What visitors ask most will show here.', 'plug-chatbot' ) ),
                    'unanswered' => array( __( "Couldn't answer", 'plug-chatbot' ), $d['q_unanswered'], __( "Chats where the AI couldn't answer will show here.", 'plug-chatbot' ) ),
                    'upset'      => array( __( 'Upset visitors', 'plug-chatbot' ), $d['q_upset'], __( 'Chats where the visitor sounded upset will show here.', 'plug-chatbot' ) ),
                );
                ?>
                <div class="nafcorp-an-pills" role="tablist" aria-label="<?php esc_attr_e( 'Top questions', 'plug-chatbot' ); ?>" data-nafcorp-tabs="questions">
                    <?php foreach ( array_keys( $q_tabs ) as $n => $key ) : ?>
                        <button type="button" role="tab" class="nafcorp-ui-pill<?php echo 0 === $n ? ' is-on' : ''; ?>" aria-selected="<?php echo 0 === $n ? 'true' : 'false'; ?>" aria-controls="nafcorp-dash-q-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $q_tabs[ $key ][0] ); ?></button>
                    <?php endforeach; ?>
                </div>
                <?php foreach ( array_keys( $q_tabs ) as $n => $key ) : ?>
                    <?php $tab = $q_tabs[ $key ]; ?>
                    <div class="nafcorp-an-panel" role="tabpanel" id="nafcorp-dash-q-<?php echo esc_attr( $key ); ?>"<?php echo 0 === $n ? '' : ' data-nafcorp-hide'; ?>>
                        <p class="nafcorp-an-panel-title"><?php echo esc_html( $tab[0] ); ?></p>
                        <?php if ( ! $tab[1] ) : ?>
                            <div class="nafcorp-ui-empty"><?php echo esc_html( $tab[2] ); ?></div>
                        <?php else : ?>
                            <ol class="nafcorp-ui-questions is-ranked">
                                <?php foreach ( array_values( $tab[1] ) as $i => $item ) : ?>
                                    <li>
                                        <span class="nafcorp-ui-rank"><?php echo esc_html( number_format_i18n( $i + 1 ) ); ?></span>
                                        <?php if ( 'top' === $key ) : ?>
                                            <span><?php echo esc_html( $item['question'] ); ?></span>
                                        <?php else : ?>
                                            <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $item['conversation_id'] ) ) ); ?>"><?php echo esc_html( nafcorp_truncate_text( $item['question'], 160 ) ); ?></a>
                                        <?php endif; ?>
                                        <span class="nafcorp-ui-count"><?php echo esc_html( nafcorp_app_number( $item['total'] ) ); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                            <?php if ( 'upset' === $key ) : ?>
                                <p class="nafcorp-ui-muted"><?php esc_html_e( 'Found from words like "not happy" or "still waiting" in the visitor\'s messages. Turn on Talk to a person so upset visitors can reach your team.', 'plug-chatbot' ); ?></p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>
        </div>

        <?php if ( $d['shop'] ) : ?>
            <section class="nafcorp-ui-card nafcorp-ui-shop">
                <?php nafcorp_app_card_head( 'cart', __( 'Shopping in the chat', 'plug-chatbot' ), $label . ' · ' . __( '% of the step before', 'plug-chatbot' ), '', '', 'green' ); ?>
                <div class="nafcorp-ui-shop-grid">
                    <div><?php nafcorp_app_funnel( $d['shop']['funnel'], __( 'When the chatbot shows products, how many visitors open them and add them to the cart will show here.', 'plug-chatbot' ) ); ?></div>
                    <div class="nafcorp-in-figures">
                        <?php foreach ( $d['shop']['figures'] as $fig ) : ?>
                            <div><strong><?php echo esc_html( nafcorp_app_number( $fig[1] ) ); ?></strong><span><?php echo esc_html( $fig[0] ); ?></span></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <p class="nafcorp-ui-shop-note"><?php esc_html_e( 'We only see the button press in the chat. The purchase itself happens in your store.', 'plug-chatbot' ); ?></p>
            </section>
        <?php endif; ?>

        <?php nafcorp_dash_section( __( 'What visitors need', 'plug-chatbot' ), __( 'Gaps to fill, and chats that needed your team', 'plug-chatbot' ) ); ?>
        <div class="nafcorp-ui-row is-wide">
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'lightbulb', __( "Questions it couldn't answer", 'plug-chatbot' ), $label . ' · ' . __( 'add the answer to your knowledge once and the chatbot uses it from then on', 'plug-chatbot' ), nafcorp_app_knowledge_url(), __( 'Knowledge', 'plug-chatbot' ), 'amber' ); ?>
                <?php if ( ! $d['unanswered'] ) : ?>
                    <div class="nafcorp-ui-empty"><strong><?php esc_html_e( 'Nothing unanswered', 'plug-chatbot' ); ?></strong><?php esc_html_e( 'Questions the chatbot had no information for will show here.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <ul class="nafcorp-ui-list">
                        <?php foreach ( $d['unanswered'] as $item ) : ?>
                            <li>
                                <div>
                                    <strong><?php echo esc_html( nafcorp_truncate_text( $item['question'], 160 ) ); ?></strong>
                                    <span><?php echo esc_html( sprintf( /* translators: %s: times asked. */ _n( 'Asked %s time', 'Asked %s times', (int) $item['total'], 'plug-chatbot' ), nafcorp_app_number( $item['total'] ) ) ); ?></span>
                                </div>
                                <span class="nafcorp-ui-list-actions">
                                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $item['conversation_id'] ) ) ); ?>"><?php esc_html_e( 'View chat', 'plug-chatbot' ); ?></a>
                                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-improve', array( 'question' => nafcorp_cut( (string) $item['question'], 500 ) ) ) ); ?>">+ <?php esc_html_e( 'Add the answer', 'plug-chatbot' ); ?></a>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'users', __( 'Chats passed to your team', 'plug-chatbot' ), $label . ' · ' . __( 'chats that needed a person', 'plug-chatbot' ), nafcorp_app_url( 'nafcorp-ai-intake-conversations' ), __( 'Conversations', 'plug-chatbot' ), 'teal' ); ?>
                <div class="nafcorp-ui-big">
                    <?php echo esc_html( nafcorp_app_number( $d['team'] ) ); ?>
                    <?php if ( $d['chats'] > 0 ) : ?>
                        <small><?php echo esc_html( sprintf( /* translators: 1: percentage, 2: chats. */ __( '%1$s%% of %2$s chats', 'plug-chatbot' ), nafcorp_dash_rate( $d['team'], $d['chats'] ), nafcorp_app_number( $d['chats'] ) ) ); ?></small>
                    <?php endif; ?>
                </div>
                <?php if ( $d['handoff_reasons'] ) : ?>
                    <?php
                    $reason_names = array(
                        'asked'     => __( 'Visitor asked for a person', 'plug-chatbot' ),
                        'low_confidence'     => __( "The AI couldn't answer", 'plug-chatbot' ),
                        'negative_sentiment' => __( 'The visitor was upset', 'plug-chatbot' ),
                        'topic'              => __( 'Asked about a chosen topic', 'plug-chatbot' ),
                        'offline_message'    => __( 'Left a message (team offline)', 'plug-chatbot' ),
                        'call_request'       => __( 'Asked for a call', 'plug-chatbot' ),
                        'unsure'    => __( 'The AI was not sure', 'plug-chatbot' ),
                        'offline'   => __( 'Offline message', 'plug-chatbot' ),
                        'takeover'  => __( 'Team took over', 'plug-chatbot' ),
                        'other'     => __( 'Other', 'plug-chatbot' ),
                    );
                    ?>
                    <ul class="nafcorp-ui-bars">
                        <?php
                        foreach ( $d['handoff_reasons'] as $row ) {
                            $share = nafcorp_dash_rate( $row['total'], $d['team'] );
                            nafcorp_dash_bar( $reason_names[ $row['reason'] ] ?? $row['reason'], nafcorp_app_number( $row['total'] ) . ' · ' . (int) $share . '%', (int) $share );
                        }
                        ?>
                    </ul>
                <?php else : ?>
                    <p class="nafcorp-ui-muted"><?php esc_html_e( 'The AI handled every chat on its own.', 'plug-chatbot' ); ?></p>
                <?php endif; ?>
            </section>
        </div>

        <section class="nafcorp-ui-card nafcorp-ui-gap">
            <?php nafcorp_app_card_head( 'tag', __( 'Topics visitors ask about', 'plug-chatbot' ), $label . ' · ' . sprintf( /* translators: %s: number of chats. */ _n( '%s chat', '%s chats', $d['chats'], 'plug-chatbot' ), nafcorp_app_number( $d['chats'] ) ), '', '', 'violet' ); ?>
            <?php if ( ! $d['topics'] ) : ?>
                <div class="nafcorp-ui-empty"><?php esc_html_e( 'Topics show once visitors start chatting.', 'plug-chatbot' ); ?></div>
            <?php else : ?>
                <?php $max_topic = max( wp_list_pluck( $d['topics'], 'chats' ) ); ?>
                <div class="nafcorp-ui-table-scroll">
                    <table class="nafcorp-ui-table nafcorp-ui-topics">
                        <thead><tr><th scope="col"><?php esc_html_e( 'Topic', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Chats', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Resolved by AI', 'plug-chatbot' ); ?></th></tr></thead>
                        <tbody>
                            <?php foreach ( $d['topics'] as $topic ) : ?>
                                <?php $rate = nafcorp_dash_rate( $topic['by_ai'], $topic['chats'] ); ?>
                                <tr>
                                    <td>
                                        <?php echo esc_html( $topic['label'] ); ?>
                                        <span class="nafcorp-ui-bar-track" aria-hidden="true"><span style="width: <?php echo esc_attr( round( $topic['chats'] / $max_topic * 100, 1 ) ); ?>%"></span></span>
                                    </td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $topic['chats'] ) ); ?></td>
                                    <td class="num"><span class="<?php echo esc_attr( $rate >= 80 ? 'is-good' : ( $rate < 50 ? 'is-bad' : 'is-mid' ) ); ?>"><?php echo esc_html( $rate . '%' ); ?></span> <?php echo esc_html( sprintf( /* translators: 1: resolved, 2: total. */ __( '%1$s of %2$s', 'plug-chatbot' ), nafcorp_app_number( $topic['by_ai'] ), nafcorp_app_number( $topic['chats'] ) ) ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="nafcorp-ui-muted"><?php esc_html_e( 'Grouped by the words of each chat\'s first message. A low "Resolved by AI" shows a topic to add knowledge for.', 'plug-chatbot' ); ?></p>
            <?php endif; ?>
        </section>

        <?php if ( '' === $channel ) : ?>
            <section class="nafcorp-ui-card nafcorp-ui-gap">
                <?php nafcorp_app_card_head( 'book', __( 'Knowledge used in answers', 'plug-chatbot' ), $label . ' · ' . __( 'files and pages the AI used most', 'plug-chatbot' ), nafcorp_app_knowledge_url(), __( 'Knowledge', 'plug-chatbot' ), 'blue' ); ?>
                <?php if ( ! $d['kb_used'] ) : ?>
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'Answers that use your knowledge will show here.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <ol class="nafcorp-ui-questions is-ranked">
                        <?php foreach ( array_values( $d['kb_used'] ) as $i => $item ) : ?>
                            <li>
                                <span class="nafcorp-ui-rank"><?php echo esc_html( number_format_i18n( $i + 1 ) ); ?></span>
                                <span>
                                    <?php if ( '' !== $item['url'] ) : ?>
                                        <a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $item['title'] ); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html( $item['title'] ); ?>
                                    <?php endif; ?>
                                    <small class="nafcorp-ui-muted"> · <?php echo 'page' === $item['kind'] ? esc_html__( 'Page', 'plug-chatbot' ) : esc_html__( 'File', 'plug-chatbot' ); ?></small>
                                </span>
                                <span class="nafcorp-ui-count"><?php echo esc_html( sprintf( /* translators: %s: answers. */ _n( '%s answer', '%s answers', (int) $item['total'], 'plug-chatbot' ), nafcorp_app_number( $item['total'] ) ) ); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php nafcorp_dash_section( __( 'When they chat', 'plug-chatbot' ), __( 'Busy times, and chats the AI took while you were closed', 'plug-chatbot' ) ); ?>
        <section class="nafcorp-ui-card nafcorp-ui-gap">
            <?php nafcorp_app_card_head( 'clock', __( 'Busiest hours', 'plug-chatbot' ), $label . ' · ' . sprintf( /* translators: %s: time zone. */ __( 'when chats started, %s time', 'plug-chatbot' ), $tz_name ), '', '', 'blue' ); ?>
            <?php
            $weekdays = nafcorp_dash_weekdays();
            $hours    = nafcorp_dash_office_hours();
            $peak     = 0;
            foreach ( $d['heat'] as $row ) {
                $peak = max( $peak, max( $row ) );
            }
            ?>
            <div class="nafcorp-ui-figures is-three">
                <div>
                    <span><?php esc_html_e( 'Busiest time', 'plug-chatbot' ); ?></span>
                    <?php if ( $d['busiest']['total'] > 0 ) : ?>
                        <strong><?php echo esc_html( $weekdays[ $d['busiest']['dow'] ] . ' ' . nafcorp_dash_hour_label( $d['busiest']['hr'] ) . '–' . nafcorp_dash_hour_label( ( $d['busiest']['hr'] + 1 ) % 24 ) ); ?></strong>
                        <small><?php echo esc_html( sprintf( /* translators: %s: chats. */ _n( '%s chat', '%s chats', $d['busiest']['total'], 'plug-chatbot' ), nafcorp_app_number( $d['busiest']['total'] ) ) ); ?></small>
                    <?php else : ?>
                        <strong>&mdash;</strong>
                    <?php endif; ?>
                </div>
                <div>
                    <span><?php esc_html_e( 'Outside office hours', 'plug-chatbot' ); ?></span>
                    <strong><?php echo null === nafcorp_dash_rate( $d['outside'], $d['chats'] ) ? '&mdash;' : esc_html( nafcorp_dash_rate( $d['outside'], $d['chats'] ) . '%' ); ?></strong>
                    <small><?php echo esc_html( sprintf( /* translators: 1: chats outside hours, 2: all chats. */ __( '%1$s of %2$s chats · the AI replied while you were closed', 'plug-chatbot' ), nafcorp_app_number( $d['outside'] ), nafcorp_app_number( $d['chats'] ) ) ); ?></small>
                </div>
                <div>
                    <span><?php esc_html_e( 'Office hours', 'plug-chatbot' ); ?></span>
                    <strong><?php echo esc_html( sprintf( /* translators: 1: first day, 2: last day, 3: opening time, 4: closing time. */ __( '%1$s–%2$s %3$s–%4$s', 'plug-chatbot' ), $weekdays[ min( $hours['days'] ) ], $weekdays[ max( $hours['days'] ) ], nafcorp_dash_hour_label( $hours['open'] ), nafcorp_dash_hour_label( $hours['close'] ) ) ); ?></strong>
                    <small><?php esc_html_e( 'Standard hours until live chat hours are set.', 'plug-chatbot' ); ?></small>
                </div>
            </div>
            <div class="nafcorp-ui-heat-scroll">
                <table class="nafcorp-ui-heat">
                    <caption class="screen-reader-text"><?php esc_html_e( 'Chats started by day and hour', 'plug-chatbot' ); ?></caption>
                    <thead><tr><td></td>
                        <?php for ( $hr = 0; $hr < 24; $hr++ ) : ?>
                            <th scope="col"><?php echo 0 === $hr % 3 ? esc_html( nafcorp_dash_hour_label( $hr ) ) : ''; ?></th>
                        <?php endfor; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ( $weekdays as $dow => $day_name ) : ?>
                            <tr>
                                <th scope="row"><?php echo esc_html( $day_name ); ?></th>
                                <?php for ( $hr = 0; $hr < 24; $hr++ ) : ?>
                                    <?php
                                    $n       = (int) ( $d['heat'][ $dow ][ $hr ] ?? 0 );
                                    $level   = $n > 0 && $peak > 0 ? (int) ceil( $n / $peak * 4 ) : 0;
                                    $in_open = in_array( $dow, (array) $hours['days'], true ) && $hr >= $hours['open'] && $hr < $hours['close'];
                                    ?>
                                    <td class="l<?php echo esc_attr( $level ); ?><?php echo $in_open ? ' is-open' : ''; ?>" title="<?php echo esc_attr( $day_name . ' ' . nafcorp_dash_hour_label( $hr ) . ': ' . $n ); ?>"><span class="screen-reader-text"><?php echo esc_html( $n ); ?></span></td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="nafcorp-ui-heat-legend"><span><?php esc_html_e( 'Fewer', 'plug-chatbot' ); ?></span><i class="l1"></i><i class="l2"></i><i class="l3"></i><i class="l4"></i><span><?php esc_html_e( 'More chats', 'plug-chatbot' ); ?></span><i class="is-open-key"></i><span><?php esc_html_e( 'Office hours', 'plug-chatbot' ); ?></span></p>
        </section>


        <?php nafcorp_dash_section( __( 'Leads and marketing', 'plug-chatbot' ), __( 'Where your leads and visitors come from', 'plug-chatbot' ) ); ?>
        <section class="nafcorp-ui-card nafcorp-ui-gap">
            <?php nafcorp_app_card_head( 'contact', __( 'Where leads came from', 'plug-chatbot' ), $label . ' · ' . sprintf( /* translators: %s: leads. */ _n( '%s lead', '%s leads', $d['leads'], 'plug-chatbot' ), nafcorp_app_number( $d['leads'] ) ), nafcorp_app_url( 'nafcorp-ai-intake-leads' ), __( 'Leads', 'plug-chatbot' ), 'violet' ); ?>
            <div class="nafcorp-ui-columns">
                <div>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Chats that became leads', 'plug-chatbot' ); ?></span>
                    <p class="nafcorp-ui-figure"><strong><?php echo null === $lead_share ? '&mdash;' : esc_html( $lead_share . '%' ); ?></strong> <?php echo esc_html( sprintf( /* translators: 1: leads, 2: chats. */ __( '%1$s of %2$s chats', 'plug-chatbot' ), nafcorp_app_number( $d['leads'] ), nafcorp_app_number( $d['chats'] ) ) ); ?></p>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'How they left their details', 'plug-chatbot' ); ?></span>
                    <ul class="nafcorp-ui-bars">
                        <?php
                        $method_names = array(
                            'chat' => __( 'In the chat', 'plug-chatbot' ),
                            'form' => __( 'With the form', 'plug-chatbot' ),
                        );
                        foreach ( $d['lead_methods'] as $row ) {
                            $share = nafcorp_dash_rate( $row['total'], $d['leads'] );
                            nafcorp_dash_bar( $method_names[ $row['method'] ] ?? $row['method'], nafcorp_app_number( $row['total'] ) . ' · ' . (int) $share . '%', (int) $share );
                        }
                        if ( ! $d['lead_methods'] ) {
                            echo '<li class="nafcorp-ui-muted">' . esc_html__( 'No leads in this period.', 'plug-chatbot' ) . '</li>';
                        }
                        ?>
                    </ul>
                </div>
                <div>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Qualified', 'plug-chatbot' ); ?></span>
                    <?php $qualified_share = nafcorp_dash_rate( $d['leads_qualified'], $d['leads'] ); ?>
                    <p class="nafcorp-ui-figure"><strong><?php echo null === $qualified_share ? '&mdash;' : esc_html( $qualified_share . '%' ); ?></strong> <?php echo esc_html( sprintf( /* translators: 1: qualified, 2: leads. */ __( '%1$s of %2$s leads · marked qualified, or left a name, email and phone', 'plug-chatbot' ), nafcorp_app_number( $d['leads_qualified'] ), nafcorp_app_number( $d['leads'] ) ) ); ?></p>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Pages with the most leads', 'plug-chatbot' ); ?></span>
                    <?php if ( $d['lead_pages'] ) : ?>
                        <ul class="nafcorp-ui-questions">
                            <?php foreach ( $d['lead_pages'] as $path => $total ) : ?>
                                <li><span><?php echo esc_html( $path ); ?></span><span class="nafcorp-ui-count"><?php echo esc_html( nafcorp_app_number( $total ) ); ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <p class="nafcorp-ui-muted"><?php esc_html_e( 'No pages yet.', 'plug-chatbot' ); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="nafcorp-ui-card nafcorp-ui-gap">
            <?php nafcorp_app_card_head( 'messageCircle', __( 'Starter questions and lead form', 'plug-chatbot' ), $label, nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'step' => 'basics' ) ), __( 'Change them', 'plug-chatbot' ), 'amber' ); ?>
            <div class="nafcorp-ui-columns">
                <div>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Starter questions', 'plug-chatbot' ); ?></span>
                    <?php if ( ! $d['starters'] ) : ?>
                        <p class="nafcorp-ui-muted"><?php esc_html_e( 'No starter questions set. Add a few so visitors can start a chat with one tap.', 'plug-chatbot' ); ?></p>
                    <?php else : ?>
                        <?php $taps = array_sum( wp_list_pluck( $d['starters'], 'taps' ) ); ?>
                        <p class="nafcorp-ui-figure"><strong><?php echo esc_html( sprintf( /* translators: %s: taps. */ _n( '%s tap', '%s taps', $taps, 'plug-chatbot' ), nafcorp_app_number( $taps ) ) ); ?></strong> <?php echo null === nafcorp_dash_rate( $taps, $d['chats'] ) ? '' : esc_html( sprintf( /* translators: 1: percentage, 2: chats. */ __( '%1$s%% of %2$s chats began with one', 'plug-chatbot' ), nafcorp_dash_rate( $taps, $d['chats'] ), nafcorp_app_number( $d['chats'] ) ) ); ?></p>
                        <ul class="nafcorp-ui-bars">
                            <?php
                            foreach ( $d['starters'] as $starter ) {
                                $share = $taps > 0 ? (int) round( $starter['taps'] / $taps * 100 ) : 0;
                                nafcorp_dash_bar( $starter['label'], nafcorp_app_number( $starter['taps'] ) . ' · ' . $share . '%', $share );
                            }
                            ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Lead form', 'plug-chatbot' ); ?></span>
                    <?php if ( $d['form'] ) : ?>
                        <?php nafcorp_app_funnel( $d['form']['steps'], '' ); ?>
                        <p class="nafcorp-ui-muted"><?php echo esc_html( sprintf( /* translators: %s: visitors. */ _n( '%s visitor left the form half filled in', '%s visitors left the form half filled in', $d['form']['abandoned'], 'plug-chatbot' ), nafcorp_app_number( $d['form']['abandoned'] ) ) ); ?></p>
                    <?php endif; ?>
                    <p>
                        <?php
                        if ( empty( $settings['visitor_capture_enabled'] ) ) {
                            esc_html_e( 'Visitor details are not requested. Turn on visitor capture to collect leads.', 'plug-chatbot' );
                        } elseif ( 'form' === ( $settings['visitor_capture_mode'] ?? 'chat' ) ) {
                            esc_html_e( 'Your chatbot asks for details with a form before the chat.', 'plug-chatbot' );
                        } else {
                            esc_html_e( 'Your chatbot asks for details in the chat, not with a form.', 'plug-chatbot' );
                        }
                        ?>
                    </p>
                </div>
            </div>
        </section>

        <?php if ( $d['appts'] ) : ?>
            <?php $a = $d['appts']; ?>
            <section class="nafcorp-ui-card nafcorp-ui-gap nafcorp-ui-appts">
                <?php nafcorp_app_card_head( 'calendar', __( 'Appointments', 'plug-chatbot' ), $label . ' · ' . __( 'booked in this period', 'plug-chatbot' ), nafcorp_app_url( 'nafcorp-ai-intake-appointments' ), __( 'Appointments', 'plug-chatbot' ), 'teal' ); ?>
                <div class="nafcorp-in-figures nafcorp-ui-appt-strip">
                    <div><strong><?php echo esc_html( nafcorp_app_number( $a['total'] ) ); ?></strong><span><?php esc_html_e( 'Booked', 'plug-chatbot' ); ?></span></div>
                    <div<?php echo $a['by']['pending'] > 0 ? ' class="is-bad"' : ''; ?>><strong><?php echo esc_html( nafcorp_app_number( $a['by']['pending'] ) ); ?></strong><span><?php esc_html_e( 'Waiting for you', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( nafcorp_app_number( $a['by']['confirmed'] ) ); ?></strong><span><?php esc_html_e( 'Confirmed', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( nafcorp_app_number( $a['by']['completed'] ) ); ?></strong><span><?php esc_html_e( 'Completed', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( nafcorp_app_number( $a['by']['cancelled'] + $a['by']['declined'] ) ); ?></strong><span><?php esc_html_e( 'Cancelled', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( nafcorp_app_number( $a['by']['no_show'] ) ); ?></strong><span><?php esc_html_e( 'Missed', 'plug-chatbot' ); ?></span></div>
                    <div<?php echo $a['many_missed'] ? ' class="is-bad"' : ''; ?>><strong><?php echo null === $a['show_rate'] ? '&mdash;' : esc_html( $a['show_rate'] . '%' ); ?></strong><span><?php esc_html_e( 'Show rate', 'plug-chatbot' ); ?></span></div>
                </div>
                <p class="nafcorp-ui-muted"><?php esc_html_e( 'Show rate: completed out of completed and missed.', 'plug-chatbot' ); ?></p>
                <?php if ( $a['many_missed'] ) : ?>
                    <p class="nafcorp-ui-appt-warn"><?php esc_html_e( 'Many bookings are missed. A reminder email before the time helps.', 'plug-chatbot' ); ?> <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'step' => 'behaviour' ) ) ); ?>"><?php esc_html_e( 'Appointment emails', 'plug-chatbot' ); ?></a></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <div class="nafcorp-ui-row is-even nafcorp-ui-gap">
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'megaphone', __( 'Campaigns', 'plug-chatbot' ), $label, '', '', 'pink' ); ?>
                <?php if ( ! $d['campaigns'] ) : ?>
                    <div class="nafcorp-ui-empty">
                        <strong><?php esc_html_e( 'See which ads bring customers', 'plug-chatbot' ); ?></strong>
                        <?php esc_html_e( 'Add a campaign tag to the links in your ads and emails, like', 'plug-chatbot' ); ?>
                        <code><?php echo esc_html( trailingslashit( home_url() ) . '?utm_campaign=summer-sale' ); ?></code>
                        <?php esc_html_e( 'Chats and leads then show here by campaign.', 'plug-chatbot' ); ?>
                    </div>
                <?php else : ?>
                    <div class="nafcorp-ui-table-scroll">
                        <table class="nafcorp-ui-table">
                            <thead><tr><th scope="col"><?php esc_html_e( 'Campaign', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Chats', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Leads', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $d['campaigns'] as $name => $row ) : ?>
                                    <tr><td><?php echo esc_html( $name ); ?></td><td class="num"><?php echo esc_html( nafcorp_app_number( $row['chats'] ) ); ?></td><td class="num"><?php echo esc_html( nafcorp_app_number( $row['leads'] ) ); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'messageCircle', __( 'Chats by channel', 'plug-chatbot' ), $label, '', '', 'teal' ); ?>
                <ul class="nafcorp-ui-bars">
                    <?php
                    $on_apps = array_sum( $d['channels'] );
                    $website = max( 0, $d['chats'] - $on_apps );
                    nafcorp_dash_bar( __( 'Website', 'plug-chatbot' ), nafcorp_app_number( $website ), $d['chats'] > 0 ? (int) round( 100 * $website / $d['chats'] ) : 0 );
                    foreach ( $d['channels'] as $channel => $count ) {
                        if ( $count > 0 || ( function_exists( 'nafcorp_meta_connected' ) && nafcorp_meta_connected( $channel ) ) ) {
                            nafcorp_dash_bar( nafcorp_channel_label( $channel ), nafcorp_app_number( $count ), $d['chats'] > 0 ? (int) round( 100 * $count / $d['chats'] ) : 0 );
                        }
                    }
                    ?>
                </ul>
                <p class="nafcorp-ui-muted"><?php echo esc_html( sprintf( /* translators: %s: chats. */ __( '%s handled by the AI', 'plug-chatbot' ), nafcorp_app_number( $d['by_ai'] ) ) ); ?></p>
            </section>
        </div>

        <?php nafcorp_dash_csat_card( $d['csat'], $label ); ?>

        <section class="nafcorp-ui-card nafcorp-ui-gap">
            <?php nafcorp_app_card_head( 'globe', __( 'Where visitors are from', 'plug-chatbot' ), $label, '', '', 'blue' ); ?>
            <div class="nafcorp-ui-columns">
                <div>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Countries', 'plug-chatbot' ); ?></span>
                    <?php if ( ! $d['countries'] ) : ?>
                        <p class="nafcorp-ui-muted"><?php esc_html_e( 'Countries show when your host or CDN (for example Cloudflare) tells WordPress the visitor\'s country. No lookup service is used.', 'plug-chatbot' ); ?></p>
                    <?php else : ?>
                        <div class="nafcorp-ui-table-scroll"><table class="nafcorp-ui-table">
                            <thead><tr><th scope="col"><?php esc_html_e( 'Country', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Chats', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Leads', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $d['countries'] as $row ) : ?>
                                    <tr><td><?php echo esc_html( nafcorp_dash_country_name( $row['country'] ) ); ?></td><td class="num"><?php echo esc_html( nafcorp_app_number( $row['chats'] ) ); ?></td><td class="num"><?php echo esc_html( nafcorp_app_number( $row['leads'] ) ); ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Languages', 'plug-chatbot' ); ?></span>
                    <?php if ( ! $d['languages'] ) : ?>
                        <p class="nafcorp-ui-muted"><?php esc_html_e( 'Visitor languages show here once chats come in.', 'plug-chatbot' ); ?></p>
                    <?php else : ?>
                        <?php $lang_total = array_sum( array_map( 'intval', wp_list_pluck( $d['languages'], 'chats' ) ) ); ?>
                        <ul class="nafcorp-ui-bars">
                            <?php
                            foreach ( $d['languages'] as $row ) {
                                $share = (int) round( $row['chats'] / $lang_total * 100 );
                                nafcorp_dash_bar( nafcorp_dash_language_name( $row['language'] ), nafcorp_app_number( $row['chats'] ) . ' · ' . $share . '%', $share );
                            }
                            ?>
                        </ul>
                        <p class="nafcorp-ui-muted"><?php esc_html_e( 'From the visitor\'s browser language.', 'plug-chatbot' ); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="nafcorp-ui-card nafcorp-ui-gap">
            <?php nafcorp_app_card_head( 'contact', __( 'Recent leads', 'plug-chatbot' ), $label, nafcorp_app_url( 'nafcorp-ai-intake-leads' ), __( 'View all', 'plug-chatbot' ), 'green' ); ?>
            <?php if ( ! $d['recent_leads'] ) : ?>
                <div class="nafcorp-ui-empty"><strong><?php esc_html_e( 'No leads captured in this period', 'plug-chatbot' ); ?></strong><?php esc_html_e( 'Visitors who leave their details in the chat will show here.', 'plug-chatbot' ); ?></div>
            <?php else : ?>
                <?php nafcorp_app_leads_table( $d['recent_leads'], false ); ?>
            <?php endif; ?>
        </section>
        <?php
        nafcorp_app_close_page();
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_app_handle_dashboard_prefs' ) ) {
    function nafcorp_app_handle_dashboard_prefs() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_dashboard_prefs' );

        $prefs                  = get_option( 'nafcorp_dashboard_prefs', array() );
        $prefs                  = is_array( $prefs ) ? $prefs : array();
        $prefs['minutes_saved'] = isset( $_POST['minutes_saved'] ) ? max( 1, min( 120, absint( $_POST['minutes_saved'] ) ) ) : 5;
        update_option( 'nafcorp_dashboard_prefs', $prefs, false );

        $period = nafcorp_dash_period_from_request( nafcorp_post_fields( array( 'range' => 'key', 'from' => 'text', 'to' => 'text' ) ) );
        wp_safe_redirect( nafcorp_app_url( NAFCORP_APP_DASHBOARD, array_merge( nafcorp_dash_period_args( $period ), array( 'nafcorp_notice' => 'prefs_saved' ) ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_dashboard_prefs', 'nafcorp_app_handle_dashboard_prefs' );

if ( ! function_exists( 'nafcorp_app_handle_dashboard_csv' ) ) {
    /**
     * Download the Dashboard figures for the chosen period as CSV.
     */
    function nafcorp_app_handle_dashboard_csv() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_dashboard_csv' );

        $req     = nafcorp_get_fields( array( 'range' => 'key', 'from' => 'text', 'to' => 'text', 'channel' => 'key' ) );
        $p       = nafcorp_dash_period_from_request( $req );
        $channel = nafcorp_report_channel_from( $req['channel'] ?? '' );
        $d       = nafcorp_dash_data( $p, $channel );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'plug-chatbot-dashboard-' . $p['from'] . '-to-' . $p['to'] . '.csv' ) . '"' );
        header( 'X-Content-Type-Options: nosniff' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
        $row = static function ( $cells ) use ( $out ) {
            fputcsv( $out, array_map( 'nafcorp_app_csv_cell', $cells ) );
        };

        $row( array( __( 'Plug ChatBot dashboard', 'plug-chatbot' ), $p['from'] . ' – ' . $p['to'], nafcorp_dash_tz_label(), '' !== $channel ? nafcorp_report_channels()[ $channel ] : __( 'All channels', 'plug-chatbot' ) ) );
        $row( array() );
        $row( array( __( 'Figure', 'plug-chatbot' ), __( 'This period', 'plug-chatbot' ), __( 'Previous period', 'plug-chatbot' ) ) );
        $row( array( __( 'Conversations', 'plug-chatbot' ), $d['chats'], $d['chats_prev'] ) );
        $row( array( __( 'Leads captured', 'plug-chatbot' ), $d['leads'], $d['leads_prev'] ) );
        $row( array( __( 'Resolved by AI (%)', 'plug-chatbot' ), null === $d['resolved'] ? '' : $d['resolved'], null === $d['resolved_prev'] ? '' : $d['resolved_prev'] ) );
        $row( array( __( 'Chats passed to the team', 'plug-chatbot' ), $d['team'], '' ) );
        $row( array( __( 'Team reply time (seconds)', 'plug-chatbot' ), null === $d['reply_seconds'] ? '' : $d['reply_seconds'], '' ) );
        $row( array( __( 'New visitors', 'plug-chatbot' ), $d['visitors_new'], '' ) );
        $row( array( __( 'Returning visitors', 'plug-chatbot' ), $d['visitors_return'], '' ) );
        foreach ( $d['funnel'] as $step ) {
            $row( array( $step['label'], $step['value'], '' ) );
        }
        foreach ( array( 'q_unanswered' => __( "Couldn't answer", 'plug-chatbot' ), 'q_upset' => __( 'Upset visitors', 'plug-chatbot' ) ) as $key => $name ) {
            if ( $d[ $key ] ) {
                $row( array() );
                $row( array( $name, __( 'Chats', 'plug-chatbot' ) ) );
                foreach ( $d[ $key ] as $item ) {
                    $row( array( $item['question'], $item['total'] ) );
                }
            }
        }
        if ( $d['kb_used'] ) {
            $row( array() );
            $row( array( __( 'Knowledge used in answers', 'plug-chatbot' ), __( 'Answers', 'plug-chatbot' ), __( 'Link', 'plug-chatbot' ) ) );
            foreach ( $d['kb_used'] as $item ) {
                $row( array( $item['title'], $item['total'], $item['url'] ) );
            }
        }
        if ( $d['form'] ) {
            $row( array() );
            $row( array( __( 'Lead form', 'plug-chatbot' ), __( 'This period', 'plug-chatbot' ) ) );
            foreach ( $d['form']['steps'] as $step ) {
                $row( array( $step['label'], $step['value'] ) );
            }
        }
        if ( $d['appts'] ) {
            $row( array() );
            $row( array( __( 'Appointments', 'plug-chatbot' ), __( 'This period', 'plug-chatbot' ) ) );
            $row( array( __( 'Booked', 'plug-chatbot' ), $d['appts']['total'] ) );
            foreach ( array( 'pending' => __( 'Waiting for you', 'plug-chatbot' ), 'confirmed' => __( 'Confirmed', 'plug-chatbot' ), 'completed' => __( 'Completed', 'plug-chatbot' ), 'cancelled' => __( 'Cancelled', 'plug-chatbot' ), 'no_show' => __( 'Missed', 'plug-chatbot' ) ) as $key => $name ) {
                $row( array( $name, $d['appts']['by'][ $key ] + ( 'cancelled' === $key ? $d['appts']['by']['declined'] : 0 ) ) );
            }
            $row( array( __( 'Show rate (%)', 'plug-chatbot' ), null === $d['appts']['show_rate'] ? '' : $d['appts']['show_rate'] ) );
        }
        if ( $d['shop'] ) {
            $row( array() );
            $row( array( __( 'Shopping in the chat', 'plug-chatbot' ), __( 'This period', 'plug-chatbot' ) ) );
            foreach ( $d['shop']['funnel'] as $step ) {
                $row( array( $step['label'], $step['value'] ) );
            }
            foreach ( $d['shop']['figures'] as $fig ) {
                $row( array( $fig[0], $fig[1] ) );
            }
        }
        $row( array() );
        $row( array( __( 'Day', 'plug-chatbot' ), __( 'New visitors', 'plug-chatbot' ), __( 'Returning visitors', 'plug-chatbot' ) ) );
        foreach ( $d['series'] as $day => $v ) {
            $row( array( $day, $v[0], $v[1] ) );
        }
        $row( array() );
        $row( array( __( 'Top questions', 'plug-chatbot' ), __( 'Times asked', 'plug-chatbot' ) ) );
        foreach ( $d['questions'] as $q ) {
            $row( array( $q['question'], $q['total'] ) );
        }
        $row( array() );
        $row( array( __( 'Topic', 'plug-chatbot' ), __( 'Chats', 'plug-chatbot' ), __( 'Resolved by AI', 'plug-chatbot' ) ) );
        foreach ( $d['topics'] as $t ) {
            $row( array( $t['label'], $t['chats'], $t['by_ai'] ) );
        }
        $row( array() );
        $row( array( __( 'Channel', 'plug-chatbot' ), __( 'Chats', 'plug-chatbot' ), __( 'Rated Good', 'plug-chatbot' ), __( 'Rated Okay', 'plug-chatbot' ), __( 'Rated Bad', 'plug-chatbot' ) ) );
        $website = $d['chats'] - array_sum( $d['channels'] );
        $per     = array_merge( '' === $channel || 'website' === $channel ? array( 'website' => $website ) : array(), $d['channels'] );
        foreach ( $per as $key => $count ) {
            if ( '' !== $channel && $key !== $channel ) {
                continue;
            }
            $r = $d['csat']['by_channel'][ $key ] ?? array( 'good' => 0, 'okay' => 0, 'bad' => 0 );
            $row( array( nafcorp_report_channels()[ $key ] ?? $key, $count, $r['good'], $r['okay'], $r['bad'] ) );
        }

        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream opened above for the download.
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_dashboard_csv', 'nafcorp_app_handle_dashboard_csv' );
