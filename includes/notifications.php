<?php
/**
 * Team notifications: emails when a lead is captured, a visitor asks for a
 * person, a chat is assigned to you or a chat is rated Bad, and a weekly
 * summary. Each one is switched on in Email & logs (all off by default).
 * Also the count of waiting chats for the Conversations menu and page.
 *
 * Emails go out with wp_mail() from this site. Nothing is sent to another
 * service.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_notify_kinds' ) ) {
    /**
     * Key => [ title, help ].
     *
     * @return array
     */
    function nafcorp_notify_kinds() {
        return array(
            'lead'     => array( __( 'A new lead is captured', 'plug-chatbot' ), __( 'Name, email, phone and a link to the chat.', 'plug-chatbot' ) ),
            'person'   => array( __( 'A visitor asks to talk to a person', 'plug-chatbot' ), __( 'Sent right away so someone can answer while the visitor is still there.', 'plug-chatbot' ) ),
            'assigned' => array( __( 'A chat is assigned to you', 'plug-chatbot' ), __( 'Goes only to the team member the chat is assigned to, not when you assign it to yourself.', 'plug-chatbot' ) ),
            'bad'      => array( __( 'A chat is rated Bad', 'plug-chatbot' ), __( 'With the reason the visitor picked, so you can follow up.', 'plug-chatbot' ) ),
            'weekly'   => array( __( 'Weekly summary', 'plug-chatbot' ), __( 'Every Monday morning: chats, leads, tickets, appointments and ratings of the last 7 days, compared with the week before.', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_notify_settings' ) ) {
    /**
     * Which notifications are on.
     *
     * @return array<string, bool>
     */
    function nafcorp_notify_settings() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $raw      = is_array( $settings ) && isset( $settings['notify'] ) && is_array( $settings['notify'] ) ? $settings['notify'] : array();
        $out      = array();
        foreach ( array_keys( nafcorp_notify_kinds() ) as $key ) {
            $out[ $key ] = ! empty( $raw[ $key ] );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_notify_on' ) ) {
    /**
     * Whether a notification is on. Never in the Playground.
     *
     * @param string $kind Key.
     * @return bool
     */
    function nafcorp_notify_on( $kind ) {
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return false;
        }
        $on = nafcorp_notify_settings();
        return ! empty( $on[ $kind ] );
    }
}

if ( ! function_exists( 'nafcorp_notify_team_emails' ) ) {
    /**
     * Team email addresses from Email & logs, or the site admin.
     *
     * @return string[]
     */
    function nafcorp_notify_team_emails() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $raw      = is_array( $settings ) ? ( $settings['admin_emails'] ?? array() ) : array();
        if ( is_string( $raw ) ) {
            $raw = preg_split( '/[\r\n,;]+/', $raw );
        }
        $list = array_values( array_filter( array_map( 'sanitize_email', array_map( 'trim', (array) $raw ) ), 'is_email' ) );
        if ( ! $list ) {
            $list = array( sanitize_email( (string) get_option( 'admin_email' ) ) );
        }
        $list = (array) apply_filters( 'nafcorp_notify_team_emails', $list );
        return array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_email', $list ), 'is_email' ) ) ), 0, 10 );
    }
}

if ( ! function_exists( 'nafcorp_notify_send' ) ) {
    /**
     * Send one notification: at most one of each kind per chat an hour, and
     * 200 a day for the site.
     *
     * @param string          $kind    Key.
     * @param int             $item    Conversation or lead id (0 = none).
     * @param string|string[] $to      Address(es).
     * @param string          $subject Subject.
     * @param string[]        $lines   Body lines.
     * @return bool
     */
    function nafcorp_notify_send( $kind, $item, $to, $subject, $lines ) {
        if ( ! $to ) {
            return false;
        }
        $once = 'nafcorp_ntf_' . md5( $kind . '|' . (int) $item . '|' . implode( ',', (array) $to ) );
        if ( $item > 0 && get_transient( $once ) ) {
            return false;
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'notify|site', 200 ) ), DAY_IN_SECONDS ) ) {
            return false;
        }
        if ( $item > 0 ) {
            set_transient( $once, 1, HOUR_IN_SECONDS );
        }
        $lines[] = '';
        $lines[] = __( 'You get this email because it is switched on in Plug ChatBot, Email & logs, Email Copies.', 'plug-chatbot' );
        $headers = array( 'Auto-Submitted: auto-generated' );
        return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
    }
}

if ( ! function_exists( 'nafcorp_notify_chat_url' ) ) {
    function nafcorp_notify_chat_url( $conversation_id ) {
        return admin_url( 'admin.php?page=nafcorp-ai-intake-conversations&conversation=' . (int) $conversation_id );
    }
}

if ( ! function_exists( 'nafcorp_notify_bot' ) ) {
    /**
     * "(Chatbot name)" for subjects.
     */
    function nafcorp_notify_bot() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $bot      = trim( sanitize_text_field( (string) ( $settings['bot_name'] ?? '' ) ) );
        return '' !== $bot ? $bot : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
    }
}

if ( ! function_exists( 'nafcorp_notify_visitor_lines' ) ) {
    /**
     * Name, email, phone and page of a conversation.
     *
     * @param array $c Conversation row.
     * @return string[]
     */
    function nafcorp_notify_visitor_lines( $c ) {
        $lines = array();
        if ( '' !== (string) ( $c['visitor_name'] ?? '' ) ) {
            /* translators: %s: visitor name. */
            $lines[] = sprintf( __( 'Name: %s', 'plug-chatbot' ), $c['visitor_name'] );
        }
        if ( '' !== (string) ( $c['visitor_email'] ?? '' ) ) {
            /* translators: %s: email address. */
            $lines[] = sprintf( __( 'Email: %s', 'plug-chatbot' ), $c['visitor_email'] );
        }
        if ( '' !== (string) ( $c['visitor_phone'] ?? '' ) ) {
            /* translators: %s: phone number. */
            $lines[] = sprintf( __( 'Phone: %s', 'plug-chatbot' ), $c['visitor_phone'] );
        }
        if ( 'website' !== (string) ( $c['channel'] ?? 'website' ) && function_exists( 'nafcorp_inbox_channels' ) ) {
            $channels = nafcorp_inbox_channels();
            /* translators: %s: channel, like WhatsApp. */
            $lines[] = sprintf( __( 'Channel: %s', 'plug-chatbot' ), $channels[ $c['channel'] ] ?? $c['channel'] );
        } elseif ( '' !== (string) ( $c['source_url'] ?? '' ) ) {
            /* translators: %s: page address. */
            $lines[] = sprintf( __( 'Page: %s', 'plug-chatbot' ), $c['source_url'] );
        }
        if ( '' !== trim( (string) ( $c['last_message'] ?? '' ) ) ) {
            /* translators: %s: last message in the chat. */
            $lines[] = sprintf( __( 'Last message: %s', 'plug-chatbot' ), nafcorp_cut( (string) $c['last_message'], 300 ) );
        }
        return $lines;
    }
}

/* ------------------------------------------------------------------ events */

if ( ! function_exists( 'nafcorp_notify_lead' ) ) {
    /**
     * A new lead from the chat.
     *
     * @param int $lead_id Lead.
     */
    function nafcorp_notify_lead( $lead_id ) {
        global $wpdb;
        if ( ! nafcorp_notify_on( 'lead' ) ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT id, conversation_id, name, email, phone, source_url FROM %i WHERE id = %d', nafcorp_table( 'leads' ), (int) $lead_id ), ARRAY_A );
        if ( ! $lead ) {
            return;
        }
        $who   = '' !== (string) $lead['name'] ? (string) $lead['name'] : ( '' !== (string) $lead['email'] ? (string) $lead['email'] : (string) $lead['phone'] );
        $lines = array(
            /* translators: %s: chatbot name. */
            sprintf( __( 'Your chatbot %s captured a new lead.', 'plug-chatbot' ), nafcorp_notify_bot() ),
            '',
        );
        if ( '' !== (string) $lead['name'] ) {
            /* translators: %s: name. */
            $lines[] = sprintf( __( 'Name: %s', 'plug-chatbot' ), $lead['name'] );
        }
        if ( '' !== (string) $lead['email'] ) {
            /* translators: %s: email address. */
            $lines[] = sprintf( __( 'Email: %s', 'plug-chatbot' ), $lead['email'] );
        }
        if ( '' !== (string) $lead['phone'] ) {
            /* translators: %s: phone number. */
            $lines[] = sprintf( __( 'Phone: %s', 'plug-chatbot' ), $lead['phone'] );
        }
        if ( '' !== (string) $lead['source_url'] ) {
            /* translators: %s: page address. */
            $lines[] = sprintf( __( 'Page: %s', 'plug-chatbot' ), $lead['source_url'] );
        }
        $lines[] = '';
        /* translators: %s: link. */
        $lines[] = sprintf( __( 'Open the lead: %s', 'plug-chatbot' ), admin_url( 'admin.php?page=nafcorp-ai-intake-leads&lead=' . (int) $lead['id'] ) );
        if ( (int) $lead['conversation_id'] > 0 ) {
            /* translators: %s: link. */
            $lines[] = sprintf( __( 'Open the chat: %s', 'plug-chatbot' ), nafcorp_notify_chat_url( (int) $lead['conversation_id'] ) );
        }
        /* translators: %s: lead name or email. */
        nafcorp_notify_send( 'lead', (int) $lead['id'], nafcorp_notify_team_emails(), sprintf( __( 'New lead: %s', 'plug-chatbot' ), $who ), $lines );
    }
}
add_action( 'nafcorp_lead_created', 'nafcorp_notify_lead' );

if ( ! function_exists( 'nafcorp_notify_person' ) ) {
    /**
     * A visitor asked for a person.
     *
     * @param int $conversation_id Conversation.
     */
    function nafcorp_notify_person( $conversation_id ) {
        if ( ! nafcorp_notify_on( 'person' ) || ! function_exists( 'nafcorp_inbox_get' ) ) {
            return;
        }
        $c = nafcorp_inbox_get( (int) $conversation_id );
        if ( ! $c ) {
            return;
        }
        $lines   = array( __( 'A visitor asked to talk to a person and is waiting for a reply.', 'plug-chatbot' ), '' );
        $lines   = array_merge( $lines, nafcorp_notify_visitor_lines( $c ) );
        $lines[] = '';
        /* translators: %s: link. */
        $lines[] = sprintf( __( 'Answer now: %s', 'plug-chatbot' ), nafcorp_notify_chat_url( (int) $c['id'] ) );
        $who     = function_exists( 'nafcorp_inbox_who' ) ? nafcorp_inbox_who( $c ) : __( 'A visitor', 'plug-chatbot' );
        /* translators: 1: visitor name, 2: chatbot name. */
        nafcorp_notify_send( 'person', (int) $c['id'], nafcorp_notify_team_emails(), sprintf( __( '%1$s wants to talk to a person (%2$s)', 'plug-chatbot' ), $who, nafcorp_notify_bot() ), $lines );
    }
}
add_action( 'nafcorp_person_requested', 'nafcorp_notify_person' );

if ( ! function_exists( 'nafcorp_notify_assigned' ) ) {
    /**
     * A chat was assigned to a team member by someone else.
     *
     * @param int $conversation_id Conversation.
     * @param int $user_id         New assignee.
     */
    function nafcorp_notify_assigned( $conversation_id, $user_id ) {
        $user_id = (int) $user_id;
        if ( $user_id <= 0 || get_current_user_id() === $user_id || ! nafcorp_notify_on( 'assigned' ) || ! function_exists( 'nafcorp_inbox_get' ) ) {
            return;
        }
        $user = get_userdata( $user_id );
        $c    = nafcorp_inbox_get( (int) $conversation_id );
        if ( ! $user || ! $c || ! is_email( $user->user_email ) ) {
            return;
        }
        $by      = wp_get_current_user();
        $lines   = array(
            $by && $by->exists()
                /* translators: %s: team member name. */
                ? sprintf( __( '%s assigned a chat to you.', 'plug-chatbot' ), $by->display_name )
                : __( 'A chat was assigned to you.', 'plug-chatbot' ),
            '',
        );
        $lines   = array_merge( $lines, nafcorp_notify_visitor_lines( $c ) );
        $lines[] = '';
        /* translators: %s: link. */
        $lines[] = sprintf( __( 'Open the chat: %s', 'plug-chatbot' ), nafcorp_notify_chat_url( (int) $c['id'] ) );
        $who     = function_exists( 'nafcorp_inbox_who' ) ? nafcorp_inbox_who( $c ) : __( 'A visitor', 'plug-chatbot' );
        /* translators: %s: visitor name. */
        nafcorp_notify_send( 'assigned', (int) $c['id'], $user->user_email, sprintf( __( 'Chat assigned to you: %s', 'plug-chatbot' ), $who ), $lines );
    }
}
add_action( 'nafcorp_conversation_assigned', 'nafcorp_notify_assigned', 10, 2 );

if ( ! function_exists( 'nafcorp_notify_bad' ) ) {
    /**
     * A chat was rated Bad.
     *
     * @param int    $conversation_id Conversation.
     * @param string $reason          Reason key or ''.
     */
    function nafcorp_notify_bad( $conversation_id, $reason = '' ) {
        if ( ! nafcorp_notify_on( 'bad' ) || ! function_exists( 'nafcorp_inbox_get' ) ) {
            return;
        }
        $c = nafcorp_inbox_get( (int) $conversation_id );
        if ( ! $c ) {
            return;
        }
        $lines = array( __( 'A visitor rated their chat Bad.', 'plug-chatbot' ), '' );
        if ( '' !== (string) $reason ) {
            $reasons = function_exists( 'nafcorp_csat_reasons' ) ? (array) nafcorp_csat_reasons() : array();
            /* translators: %s: reason the visitor picked. */
            $lines[] = sprintf( __( 'Reason: %s', 'plug-chatbot' ), $reasons[ $reason ] ?? $reason );
        }
        if ( '' !== trim( (string) ( $c['rating_comment'] ?? '' ) ) ) {
            /* translators: %s: visitor comment. */
            $lines[] = sprintf( __( 'Comment: %s', 'plug-chatbot' ), nafcorp_cut( (string) $c['rating_comment'], 500 ) );
        }
        $lines   = array_merge( $lines, nafcorp_notify_visitor_lines( $c ) );
        $lines[] = '';
        /* translators: %s: link. */
        $lines[] = sprintf( __( 'Read the chat: %s', 'plug-chatbot' ), nafcorp_notify_chat_url( (int) $c['id'] ) );
        $who     = function_exists( 'nafcorp_inbox_who' ) ? nafcorp_inbox_who( $c ) : __( 'A visitor', 'plug-chatbot' );
        /* translators: %s: visitor name. */
        nafcorp_notify_send( 'bad', (int) $c['id'], nafcorp_notify_team_emails(), sprintf( __( 'Chat rated Bad: %s', 'plug-chatbot' ), $who ), $lines );
    }
}
add_action( 'nafcorp_csat_bad', 'nafcorp_notify_bad', 10, 2 );

/* ------------------------------------------------------------------ weekly */

if ( ! function_exists( 'nafcorp_notify_week_numbers' ) ) {
    /**
     * Counts for one 7-day window.
     *
     * @param int $from Unix start.
     * @param int $to   Unix end.
     * @return array<string, int>
     */
    function nafcorp_notify_week_numbers( $from, $to ) {
        global $wpdb;
        $a    = gmdate( 'Y-m-d H:i:s', (int) $from );
        $b    = gmdate( 'Y-m-d H:i:s', (int) $to );
        $conv = nafcorp_table( 'conversations' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- once a week, indexed ranges.
        $out = array(
            'chats'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s', $conv, $a, $b ) ),
            'leads'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s', nafcorp_table( 'leads' ), $a, $b ) ),
            'handoff' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE handoff_at >= %s AND handoff_at < %s', $conv, $a, $b ) ),
            'good'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE rating = %s AND rated_at >= %s AND rated_at < %s', $conv, 'good', $a, $b ) ),
            'okay'    => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE rating = %s AND rated_at >= %s AND rated_at < %s', $conv, 'okay', $a, $b ) ),
            'bad'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE rating = %s AND rated_at >= %s AND rated_at < %s', $conv, 'bad', $a, $b ) ),
            'appts'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s', nafcorp_table( 'appointments' ), $a, $b ) ),
        );
        $out['tickets'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE handoff_reason IN (%s, %s) AND handoff_at >= %s AND handoff_at < %s', $conv, 'offline_message', 'call_request', $a, $b ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_notify_change' ) ) {
    /**
     * "12 (up 3 from last week)".
     */
    function nafcorp_notify_change( $now, $before ) {
        $now    = (int) $now;
        $before = (int) $before;
        if ( $now === $before ) {
            /* translators: %s: number. */
            return sprintf( __( '%s (same as last week)', 'plug-chatbot' ), number_format_i18n( $now ) );
        }
        return $now > $before
            /* translators: 1: number, 2: difference. */
            ? sprintf( __( '%1$s (up %2$s from last week)', 'plug-chatbot' ), number_format_i18n( $now ), number_format_i18n( $now - $before ) )
            /* translators: 1: number, 2: difference. */
            : sprintf( __( '%1$s (down %2$s from last week)', 'plug-chatbot' ), number_format_i18n( $now ), number_format_i18n( $before - $now ) );
    }
}

if ( ! function_exists( 'nafcorp_notify_weekly' ) ) {
    /**
     * Monday summary of the last 7 days.
     *
     * @param int|null $now Unix (tests).
     * @return bool Sent.
     */
    function nafcorp_notify_weekly( $now = null ) {
        if ( ! nafcorp_notify_on( 'weekly' ) ) {
            return false;
        }
        $now  = null === $now ? time() : (int) $now;
        $week = nafcorp_notify_week_numbers( $now - WEEK_IN_SECONDS, $now );
        $last = nafcorp_notify_week_numbers( $now - 2 * WEEK_IN_SECONDS, $now - WEEK_IN_SECONDS );
        $from = wp_date( (string) get_option( 'date_format', 'j M Y' ), $now - WEEK_IN_SECONDS );
        $to   = wp_date( (string) get_option( 'date_format', 'j M Y' ), $now - DAY_IN_SECONDS );

        $rated = $week['good'] + $week['okay'] + $week['bad'];
        $lines = array(
            /* translators: 1: chatbot name, 2: first day, 3: last day. */
            sprintf( __( 'Here is how %1$s did from %2$s to %3$s.', 'plug-chatbot' ), nafcorp_notify_bot(), $from, $to ),
            '',
            /* translators: %s: number with change. */
            sprintf( __( 'Conversations: %s', 'plug-chatbot' ), nafcorp_notify_change( $week['chats'], $last['chats'] ) ),
            /* translators: %s: number with change. */
            sprintf( __( 'New leads: %s', 'plug-chatbot' ), nafcorp_notify_change( $week['leads'], $last['leads'] ) ),
            /* translators: %s: number with change. */
            sprintf( __( 'Chats passed to your team: %s', 'plug-chatbot' ), nafcorp_notify_change( $week['handoff'], $last['handoff'] ) ),
            /* translators: %s: number with change. */
            sprintf( __( 'Tickets: %s', 'plug-chatbot' ), nafcorp_notify_change( $week['tickets'], $last['tickets'] ) ),
            /* translators: %s: number with change. */
            sprintf( __( 'Appointments booked: %s', 'plug-chatbot' ), nafcorp_notify_change( $week['appts'], $last['appts'] ) ),
            $rated > 0
                /* translators: 1: good, 2: okay, 3: bad. */
                ? sprintf( __( 'Ratings: %1$s Good, %2$s Okay, %3$s Bad', 'plug-chatbot' ), number_format_i18n( $week['good'] ), number_format_i18n( $week['okay'] ), number_format_i18n( $week['bad'] ) )
                : __( 'Ratings: none this week', 'plug-chatbot' ),
            '',
            /* translators: %s: link. */
            sprintf( __( 'See more in Analytics: %s', 'plug-chatbot' ), admin_url( 'admin.php?page=nafcorp-ai-intake-analytics' ) ),
        );
        /* translators: %s: chatbot name. */
        return nafcorp_notify_send( 'weekly', 0, nafcorp_notify_team_emails(), sprintf( __( 'Your weekly chatbot summary (%s)', 'plug-chatbot' ), nafcorp_notify_bot() ), $lines );
    }
}
add_action( 'nafcorp_notify_weekly', 'nafcorp_notify_weekly', 10, 0 );

if ( ! function_exists( 'nafcorp_notify_next_monday' ) ) {
    /**
     * Next Monday 08:00 in the site's time zone, as unix.
     */
    function nafcorp_notify_next_monday() {
        $date = new DateTimeImmutable( 'now', wp_timezone() );
        $next = $date->modify( 'monday this week 08:00' );
        if ( $next <= $date ) {
            $next = $next->modify( '+1 week' );
        }
        return $next->getTimestamp();
    }
}

if ( ! function_exists( 'nafcorp_notify_schedule' ) ) {
    /**
     * Keep the weekly event only while the summary is on.
     */
    function nafcorp_notify_schedule() {
        $on   = nafcorp_notify_on( 'weekly' );
        $next = wp_next_scheduled( 'nafcorp_notify_weekly' );
        if ( $on && ! $next ) {
            wp_schedule_event( nafcorp_notify_next_monday(), 'weekly', 'nafcorp_notify_weekly' );
        } elseif ( ! $on && $next ) {
            wp_unschedule_hook( 'nafcorp_notify_weekly' );
        }
    }
}
add_action( 'admin_init', 'nafcorp_notify_schedule' );

/* ------------------------------------------------------------------ waiting chats */

if ( ! function_exists( 'nafcorp_inbox_waiting_count' ) ) {
    /**
     * Open chats waiting for the team (the Waiting view), up to 100.
     *
     * @return int
     */
    function nafcorp_inbox_waiting_count() {
        global $wpdb;
        $cached = wp_cache_get( 'nafcorp_inbox_waiting', 'nafcorp' );
        if ( false !== $cached ) {
            return (int) $cached;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM (SELECT id FROM %i WHERE waiting_since IS NOT NULL AND status = %s LIMIT 100) t', nafcorp_table( 'conversations' ), 'open' ) );
        wp_cache_set( 'nafcorp_inbox_waiting', $count, 'nafcorp', 30 );
        return $count;
    }
}

if ( ! function_exists( 'nafcorp_inbox_waiting_latest' ) ) {
    /**
     * The chat that started waiting most recently, for browser alerts.
     *
     * @return array{id:int, since:string, who:string}|null
     */
    function nafcorp_inbox_waiting_latest() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, waiting_since, visitor_name, visitor_email, visitor_phone, channel FROM %i WHERE waiting_since IS NOT NULL AND status = %s ORDER BY waiting_since DESC LIMIT 1', nafcorp_table( 'conversations' ), 'open' ), ARRAY_A );
        if ( ! $row ) {
            return null;
        }
        return array(
            'id'    => (int) $row['id'],
            'since' => (string) $row['waiting_since'],
            'who'   => function_exists( 'nafcorp_inbox_who' ) ? nafcorp_inbox_who( $row ) : __( 'A visitor', 'plug-chatbot' ),
        );
    }
}
