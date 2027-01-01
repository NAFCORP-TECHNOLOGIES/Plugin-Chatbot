<?php
/**
 * Tickets: "Leave a message" when the team is offline and "Request a call".
 * A ticket is a conversation whose handoff reason is offline_message or
 * call_request (same as the PluginChatBot app). Team replies are emailed to
 * the visitor with wp_mail, with Sent / Failed status and resend.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_TICKET_MESSAGE_MAX' ) ) {
    define( 'NAFCORP_TICKET_MESSAGE_MAX', 2000 );
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_offline_text_default' ) ) {
    function nafcorp_offline_text_default() {
        return __( 'Our team is offline right now. Leave your message and we will reply by email.', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_live_chat_days' ) ) {
    /**
     * @return array<string, string>
     */
    function nafcorp_live_chat_days() {
        return array(
            'mon' => __( 'Mon', 'plug-chatbot' ),
            'tue' => __( 'Tue', 'plug-chatbot' ),
            'wed' => __( 'Wed', 'plug-chatbot' ),
            'thu' => __( 'Thu', 'plug-chatbot' ),
            'fri' => __( 'Fri', 'plug-chatbot' ),
            'sat' => __( 'Sat', 'plug-chatbot' ),
            'sun' => __( 'Sun', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_live_chat_hours_clean' ) ) {
    /**
     * Clean the live chat hours settings (app rules: end after start).
     *
     * @return array{mode: string, days: string[], start: string, end: string}
     */
    function nafcorp_live_chat_hours_clean( $mode, $days, $start, $end ) {
        $time  = static function ( $v, $fallback ) {
            return preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', (string) $v ) ? (string) $v : $fallback;
        };
        $start = $time( $start, '09:00' );
        $end   = $time( $end, '18:00' );
        if ( $end <= $start ) {
            $start = '09:00';
            $end   = '18:00';
        }
        $days = array_values( array_intersect( array_keys( nafcorp_live_chat_days() ), array_map( 'sanitize_key', (array) $days ) ) );
        return array(
            'mode'  => 'hours' === $mode ? 'hours' : 'always',
            'days'  => $days ? $days : array( 'mon', 'tue', 'wed', 'thu', 'fri' ),
            'start' => $start,
            'end'   => $end,
        );
    }
}

if ( ! function_exists( 'nafcorp_team_online' ) ) {
    /**
     * Whether live chat is open: "Talk to a person" is on and, with set
     * hours, today is a working day and start <= now < end (site time zone).
     *
     * @param array|null $settings Chatbot settings.
     * @param int|null   $time     Unix time.
     */
    function nafcorp_team_online( $settings = null, $time = null ) {
        $settings = is_array( $settings ) ? $settings : get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ! nafcorp_setting( $settings, 'person_enabled' ) ) {
            return false;
        }
        return nafcorp_within_live_chat_hours( $settings, $time );
    }
}

if ( ! function_exists( 'nafcorp_within_live_chat_hours' ) ) {
    function nafcorp_within_live_chat_hours( $settings, $time = null ) {
        $hours = nafcorp_live_chat_hours_clean( nafcorp_setting( $settings, 'live_chat_mode' ), nafcorp_setting( $settings, 'live_chat_days' ), nafcorp_setting( $settings, 'live_chat_start' ), nafcorp_setting( $settings, 'live_chat_end' ) );
        if ( 'always' === $hours['mode'] ) {
            return true;
        }
        $local = new DateTime( '@' . (int) ( null === $time ? time() : $time ) );
        $local->setTimezone( wp_timezone() );
        $day = strtolower( $local->format( 'D' ) );
        $now = $local->format( 'H:i' );
        return in_array( $day, $hours['days'], true ) && $now >= $hours['start'] && $now < $hours['end'];
    }
}

if ( ! function_exists( 'nafcorp_tickets_enabled' ) ) {
    /**
     * Leave a message / Request a call is on and conversations are saved.
     */
    function nafcorp_tickets_enabled( $settings = null ) {
        $settings = is_array( $settings ) ? $settings : get_option( 'nafcorp_ai_intake_settings', array() );
        return (bool) nafcorp_setting( $settings, 'offline_messages_enabled' ) && ( ! function_exists( 'nafcorp_saving_conversations' ) || nafcorp_saving_conversations() );
    }
}

/* ------------------------------------------------------------------ chat intents */

if ( ! function_exists( 'nafcorp_wants_call' ) ) {
    /**
     * The visitor asks for a phone call.
     */
    function nafcorp_wants_call( $message ) {
        $m = strtolower( (string) $message );
        return (bool) preg_match( '/\b(call me|call me back|give me a call|call back|callback|ring me|phone call|request a call|can (you|someone|somebody) call|speak (to|with) (someone|somebody) on the phone|talk on the phone)\b/u', $m );
    }
}

if ( ! function_exists( 'nafcorp_wants_person' ) ) {
    function nafcorp_wants_person( $message ) {
        return 'person' === nafcorp_dash_topic_of( $message );
    }
}

if ( ! function_exists( 'nafcorp_ticket_offers' ) ) {
    /**
     * What the widget should offer under this reply.
     *
     * @return array{ticket: bool, call: bool, urgent: bool}
     */
    function nafcorp_ticket_offers( $message, $settings ) {
        $out = array( 'ticket' => false, 'call' => false, 'urgent' => false );
        if ( ! nafcorp_tickets_enabled( $settings ) ) {
            return $out;
        }
        $rule          = nafcorp_match_skill( $message, nafcorp_setting( $settings, 'skills' ) );
        $out['urgent'] = is_array( $rule ) && 'priority_ticket' === ( $rule['action'] ?? '' );
        $out['call']   = nafcorp_wants_call( $message );
        $out['ticket'] = $out['urgent'] || ( ! $out['call'] && nafcorp_wants_person( $message ) && ! nafcorp_team_online( $settings ) );
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_ticket_prompt_line' ) ) {
    /**
     * One instruction for this message when the widget will show a ticket
     * button (urgent skill lines come from the skill itself).
     */
    function nafcorp_ticket_prompt_line( $message, $settings ) {
        $offers = nafcorp_ticket_offers( $message, $settings );
        if ( $offers['call'] ) {
            return 'The visitor wants a phone call. Tell them they can tap "Request a call" under the chat and leave their number and the best time; the team will call them. Keep it short. Do not promise an exact time.';
        }
        if ( $offers['ticket'] && ! $offers['urgent'] ) {
            return 'The visitor wants a person, but the team is offline now. Say so kindly and tell them they can tap "Leave a message" under the chat; the team will reply by email. Keep it short.';
        }
        return '';
    }
}

/* ------------------------------------------------------------------ create a ticket */

if ( ! function_exists( 'nafcorp_ticket_clean_input' ) ) {
    /**
     * Check the form (app limits).
     *
     * @param array $in kind, name, email, phone, message, best_time, consent.
     * @return array|WP_Error
     */
    function nafcorp_ticket_clean_input( $in ) {
        $kind    = 'call' === ( $in['kind'] ?? '' ) ? 'call' : 'message';
        $name    = trim( sanitize_text_field( (string) ( $in['name'] ?? '' ) ) );
        $email   = trim( sanitize_email( (string) ( $in['email'] ?? '' ) ) );
        $raw     = trim( (string) ( $in['email'] ?? '' ) );
        $phone   = trim( sanitize_text_field( (string) ( $in['phone'] ?? '' ) ) );
        $message = trim( sanitize_textarea_field( (string) ( $in['message'] ?? '' ) ) );
        $best    = trim( sanitize_text_field( (string) ( $in['best_time'] ?? '' ) ) );
        $digits  = strlen( preg_replace( '/\D/', '', $phone ) );

        if ( nafcorp_message_length( $name ) < 2 ) {
            return new WP_Error( 'name', __( 'Please enter your name.', 'plug-chatbot' ) );
        }
        if ( ( '' !== $raw || 'message' === $kind ) && ! is_email( $email ) ) {
            return new WP_Error( 'email', __( 'Please enter a valid email address.', 'plug-chatbot' ) );
        }
        if ( ( '' !== $phone || 'call' === $kind ) && ( $digits < 7 || $digits > 20 ) ) {
            return new WP_Error( 'phone', __( 'Please enter a valid phone number.', 'plug-chatbot' ) );
        }
        if ( '' === $message ) {
            return new WP_Error( 'message', __( 'Please write your message.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $message ) > NAFCORP_TICKET_MESSAGE_MAX ) {
            return new WP_Error( 'message', __( 'Your message is too long.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $best ) > 120 ) {
            return new WP_Error( 'best_time', __( 'Please keep the best time short.', 'plug-chatbot' ) );
        }
        if ( empty( $in['consent'] ) || in_array( (string) $in['consent'], array( '0', 'false' ), true ) ) {
            return new WP_Error( 'consent', __( 'Please tick the box so we can contact you.', 'plug-chatbot' ) );
        }
        return array(
            'kind'      => $kind,
            'name'      => substr( $name, 0, 191 ),
            'email'     => substr( $email, 0, 191 ),
            'phone'     => substr( $phone, 0, 40 ),
            'message'   => $message,
            'best_time' => 'call' === $kind ? $best : '',
        );
    }
}

if ( ! function_exists( 'nafcorp_ticket_priority' ) ) {
    /**
     * Starting priority (app rule): urgent from the skill, low outside live
     * chat hours, high for orders and payments or refunds, otherwise normal.
     */
    function nafcorp_ticket_priority( $message, $settings, $urgent = false, $time = null ) {
        if ( $urgent ) {
            return 'urgent';
        }
        if ( in_array( nafcorp_dash_topic_of( $message ), array( 'orders', 'refunds' ), true ) ) {
            return 'high';
        }
        if ( 'hours' === nafcorp_setting( $settings, 'live_chat_mode' ) && ! nafcorp_within_live_chat_hours( $settings, $time ) ) {
            return 'low';
        }
        return 'normal';
    }
}

if ( ! function_exists( 'nafcorp_ticket_create' ) ) {
    /**
     * Save a ticket from the widget form, or one the visitor confirmed on
     * the chatbot's ticket card (opts ai = true).
     *
     * @param array $in   Form fields.
     * @param array $opts ai: suggested by the chatbot (works when the team is online too).
     * @return array|WP_Error conversation, message, duplicate.
     */
    function nafcorp_ticket_create( $in, $opts = array() ) {
        global $wpdb;
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $ai       = ! empty( $opts['ai'] );
        if ( ! $ai && ! nafcorp_tickets_enabled( $settings ) ) {
            return new WP_Error( 'off', __( 'This is not available right now.', 'plug-chatbot' ) );
        }
        $t = nafcorp_ticket_clean_input( $in );
        if ( is_wp_error( $t ) ) {
            return $t;
        }
        if ( ! $ai && 'message' === $t['kind'] && nafcorp_team_online( $settings ) ) {
            return new WP_Error( 'online', __( 'Our team is online now. Tap “Talk to a person” to chat with them.', 'plug-chatbot' ) );
        }

        $id = nafcorp_current_conversation_id( true );
        if ( $id <= 0 ) {
            return new WP_Error( 'failed', __( 'Please try again.', 'plug-chatbot' ) );
        }
        $messages = nafcorp_table( 'messages' );
        $now      = nafcorp_now();

        // The same message again within 10 minutes is not a new ticket.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $dupe = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE conversation_id = %d AND sender = %s AND body = %s AND created_at >= %s LIMIT 1', $messages, $id, 'visitor', $t['message'], gmdate( 'Y-m-d H:i:s', time() - 600 ) ) );
        if ( $dupe ) {
            return array( 'conversation' => $id, 'message' => nafcorp_ticket_thanks( $t ), 'duplicate' => true );
        }

        $urgent = (bool) get_transient( 'nafcorp_urgent_' . $id );
        $meta   = array(
            'offlineMessage' => true,
            'callRequest'    => 'call' === $t['kind'],
            'bestTime'       => $t['best_time'],
            'consentAt'      => $now,
            'sourceUrl'      => nafcorp_current_source_url(),
        );
        if ( $ai ) {
            $meta['aiSuggested'] = true;
            if ( ! empty( $opts['send_to_hubspot'] ) ) {
                $meta['hubspotTicket'] = array(
                    'provider' => 'hubspot',
                    'status'   => 'pending',
                    'error'    => '',
                    'attempts' => 0,
                );
            }
        }
        $wpdb->insert(
            $messages,
            array(
                'conversation_id' => $id,
                'sender'          => 'visitor',
                'user_id'         => 0,
                'body'            => $t['message'],
                'meta'            => wp_json_encode( $meta ),
                'created_at'      => $now,
            ),
            array( '%d', '%s', '%d', '%s', '%s', '%s' )
        );
        $message_id = (int) $wpdb->insert_id;
        if ( $message_id <= 0 ) {
            return new WP_Error( 'failed', __( 'Please try again.', 'plug-chatbot' ) );
        }
        $preview = nafcorp_truncate_text( preg_replace( '/\s+/', ' ', $t['message'] ), 250 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET message_count = message_count + 1, visitor_message_count = visitor_message_count + 1, first_question = IF(first_question = %s, %s, first_question), last_message = %s, last_message_at = %s,
                    handoff_reason = %s, status = %s, closed_at = NULL, waiting_since = %s, handoff_at = COALESCE(handoff_at, %s), priority = %s, ticket_message_id = %d,
                    visitor_name = %s, visitor_email = IF(%s = %s, visitor_email, %s), visitor_phone = IF(%s = %s, visitor_phone, %s)
                 WHERE id = %d',
                nafcorp_table( 'conversations' ),
                '',
                $preview,
                $preview,
                $now,
                'call' === $t['kind'] ? 'call_request' : 'offline_message',
                'open',
                $now,
                $now,
                nafcorp_ticket_priority( $t['message'], $settings, $urgent ),
                $message_id,
                $t['name'],
                $t['email'],
                '',
                $t['email'],
                $t['phone'],
                '',
                $t['phone'],
                $id
            )
        );
        delete_transient( 'nafcorp_urgent_' . $id );
        nafcorp_stat_bump( 'ticket' );

        if ( '' !== $t['email'] ) {
            nafcorp_record_lead( $t['name'], $t['email'], $t['phone'] );
        }
        nafcorp_ticket_send_received_email( $t );
        nafcorp_ticket_notify_team( $id, $t );
        /**
         * A visitor left a ticket (ticket routing).
         *
         * @param int $id Conversation.
         */
        do_action( 'nafcorp_ticket_created', $id );

        $hubspot_sync = '';
        if ( $ai && ! empty( $opts['send_to_hubspot'] ) ) {
            if ( function_exists( 'nafcorp_hubspot_ticket_queue' ) ) {
                $queued       = nafcorp_hubspot_ticket_queue( $id, $message_id );
                $hubspot_sync = is_wp_error( $queued ) ? 'failed' : 'queued';
            } else {
                $hubspot_sync = 'failed';
            }
        }

        return array(
            'conversation' => $id,
            'message'      => nafcorp_ticket_thanks( $t ),
            'duplicate'    => false,
            'hubspot_sync' => $hubspot_sync,
        );
    }
}

if ( ! function_exists( 'nafcorp_ticket_thanks' ) ) {
    function nafcorp_ticket_thanks( $t ) {
        $first = strtok( (string) $t['name'], ' ' );
        $lang  = function_exists( 'nafcorp_chat_language' ) ? nafcorp_chat_language() : '';
        if ( 'call' === $t['kind'] ) {
            if ( '' !== $lang && 'en' !== $lang ) {
                return nafcorp_vl_text( 'ticket_done_call', '', $lang, array( 'name' => $first, 'phone' => $t['phone'] ) );
            }
            /* translators: 1: visitor first name, 2: phone number. */
            return sprintf( __( 'Thanks, %1$s. We got your request and will call you at %2$s.', 'plug-chatbot' ), $first, $t['phone'] );
        }
        if ( '' !== $lang && 'en' !== $lang ) {
            return nafcorp_vl_text( 'ticket_done_message', '', $lang, array( 'name' => $first, 'email' => $t['email'] ) );
        }
        /* translators: 1: visitor first name, 2: email address. */
        return sprintf( __( 'Thanks, %1$s. We got your message and will reply to %2$s.', 'plug-chatbot' ), $first, $t['email'] );
    }
}

/* ------------------------------------------------------------------ emails */

if ( ! function_exists( 'nafcorp_ticket_business_name' ) ) {
    function nafcorp_ticket_business_name() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $name     = trim( sanitize_text_field( (string) ( $settings['bot_name'] ?? '' ) ) );
        $site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        return '' !== $site ? $site : ( '' !== $name ? $name : __( 'Our team', 'plug-chatbot' ) );
    }
}

if ( ! function_exists( 'nafcorp_ticket_headers' ) ) {
    function nafcorp_ticket_headers() {
        $reply = sanitize_email( (string) get_option( 'admin_email' ) );
        return $reply ? array( 'Reply-To: ' . $reply ) : array();
    }
}

if ( ! function_exists( 'nafcorp_ticket_send_received_email' ) ) {
    /**
     * "We got your message" to the visitor.
     */
    function nafcorp_ticket_send_received_email( $t ) {
        if ( '' === (string) $t['email'] ) {
            return false;
        }
        $business = nafcorp_ticket_business_name();
        /* translators: %s: business name. */
        $subject = sprintf( __( 'We got your message (%s)', 'plug-chatbot' ), $business );
        $lines   = array(
            /* translators: %s: visitor first name. */
            sprintf( __( 'Hi %s,', 'plug-chatbot' ), strtok( (string) $t['name'], ' ' ) ),
            '',
            'call' === $t['kind'] ? __( 'Thanks for asking us to call you. Someone from our team will call you soon.', 'plug-chatbot' ) : __( 'Thanks for your message. Someone from our team will reply to this email address soon.', 'plug-chatbot' ),
            '',
            __( 'Your message:', 'plug-chatbot' ),
            $t['message'],
            '',
            $business,
            home_url( '/' ),
        );
        return wp_mail( $t['email'], $subject, implode( "\n", $lines ), nafcorp_ticket_headers() );
    }
}

if ( ! function_exists( 'nafcorp_ticket_notify_team' ) ) {
    /**
     * Tell the team about a new ticket: the "Team email addresses" list
     * (the site email when the list is empty), plus the filter's addresses.
     */
    function nafcorp_ticket_notify_team( $id, $t ) {
        $team = function_exists( 'nafcorp_notify_team_emails' ) ? nafcorp_notify_team_emails() : array( get_option( 'admin_email' ) );
        $to   = array_values( array_filter( array_unique( array_map( 'sanitize_email', (array) apply_filters( 'nafcorp_ticket_notify_emails', $team, $id ) ) ), 'is_email' ) );
        if ( ! $to ) {
            return false;
        }
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $bot      = trim( (string) ( $settings['bot_name'] ?? '' ) );
        $bot      = '' !== $bot ? $bot : __( 'Chatbot', 'plug-chatbot' );
        $subject  = 'call' === $t['kind']
            /* translators: %s: chatbot name. */
            ? sprintf( __( 'A visitor asked for a phone call (%s)', 'plug-chatbot' ), $bot )
            /* translators: %s: chatbot name. */
            : sprintf( __( 'Message left while chat was closed (%s)', 'plug-chatbot' ), $bot );
        $lines = array(
            /* translators: %s: visitor name. */
            sprintf( __( 'Name: %s', 'plug-chatbot' ), $t['name'] ),
            /* translators: %s: email address. */
            '' !== $t['email'] ? sprintf( __( 'Email: %s', 'plug-chatbot' ), $t['email'] ) : null,
            /* translators: %s: phone number. */
            '' !== $t['phone'] ? sprintf( __( 'Phone: %s', 'plug-chatbot' ), $t['phone'] ) : null,
            /* translators: %s: best time to call. */
            '' !== $t['best_time'] ? sprintf( __( 'Best time: %s', 'plug-chatbot' ), $t['best_time'] ) : null,
            /* translators: %s: page address. */
            sprintf( __( 'Page: %s', 'plug-chatbot' ), nafcorp_current_source_url() ),
            '',
            nafcorp_truncate_text( $t['message'], 1000 ),
            '',
            /* translators: %s: link to the ticket. */
            sprintf( __( 'Reply in Tickets: %s', 'plug-chatbot' ), admin_url( 'admin.php?page=nafcorp-ai-intake-tickets&ticket=' . (int) $id ) ),
        );
        return wp_mail( $to, $subject, implode( "\n", array_filter( $lines, 'is_string' ) ), array() );
    }
}

if ( ! function_exists( 'nafcorp_ticket_message_meta' ) ) {
    function nafcorp_ticket_message_meta( $message_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $raw  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT meta FROM %i WHERE id = %d', nafcorp_table( 'messages' ), absint( $message_id ) ) );
        $meta = json_decode( $raw, true );
        return is_array( $meta ) ? $meta : array();
    }
}

if ( ! function_exists( 'nafcorp_ticket_set_meta' ) ) {
    function nafcorp_ticket_set_meta( $message_id, $changes ) {
        global $wpdb;
        $meta = array_merge( nafcorp_ticket_message_meta( $message_id ), (array) $changes );
        return false !== $wpdb->update( nafcorp_table( 'messages' ), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => absint( $message_id ) ), array( '%s' ), array( '%d' ) );
    }
}

if ( ! function_exists( 'nafcorp_ticket_email_reply' ) ) {
    /**
     * Email a team reply to the visitor and record how it went:
     * emailed | email_failed | email_limit | no_email.
     * Limits (app): 20 reply emails per address and 300 per site a day.
     *
     * @return string Delivery status.
     */
    function nafcorp_ticket_email_reply( $conversation_id, $message_id ) {
        global $wpdb;
        $c = nafcorp_inbox_get( $conversation_id );
        if ( ! $c ) {
            return 'email_failed';
        }
        $to = sanitize_email( (string) $c['visitor_email'] );
        if ( ! is_email( $to ) ) {
            nafcorp_ticket_set_meta( $message_id, array( 'delivery' => 'no_email' ) );
            return 'no_email';
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'ticket_mail|' . strtolower( $to ), 20 ), array( 'ticket_mail_site', 300 ) ), DAY_IN_SECONDS ) ) {
            nafcorp_ticket_set_meta( $message_id, array( 'delivery' => 'email_limit' ) );
            return 'email_limit';
        }
        $messages = nafcorp_table( 'messages' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $reply    = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE id = %d AND conversation_id = %d', $messages, absint( $message_id ), absint( $conversation_id ) ) );
        $original = (int) $c['ticket_message_id'] > 0 ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE id = %d', $messages, (int) $c['ticket_message_id'] ) ) : '';
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( '' === $reply ) {
            return 'email_failed';
        }
        $business = nafcorp_ticket_business_name();
        $name     = trim( (string) $c['visitor_name'] );
        $lines    = array(
            /* translators: %s: visitor first name. */
            sprintf( __( 'Hi %s,', 'plug-chatbot' ), '' !== $name ? strtok( $name, ' ' ) : __( 'there', 'plug-chatbot' ) ),
            '',
            $reply,
            '',
            $business,
        );
        if ( '' !== $original ) {
            $lines[] = '';
            $lines[] = __( 'Your message:', 'plug-chatbot' );
            foreach ( explode( "\n", $original ) as $line ) {
                $lines[] = '> ' . $line;
            }
        }
        $lines[] = '';
        /* translators: %s: website address. */
        $lines[] = sprintf( __( 'Back to the website: %s', 'plug-chatbot' ), home_url( '/' ) );
        if ( function_exists( 'nafcorp_csat_email_lines' ) ) {
            $lines = array_merge( $lines, nafcorp_csat_email_lines( $c ) );
        }
        /* translators: %s: business name. */
        $ok     = wp_mail( $to, sprintf( __( 'Reply from %s', 'plug-chatbot' ), $business ), implode( "\n", $lines ), nafcorp_ticket_headers() );
        $status = $ok ? 'emailed' : 'email_failed';
        nafcorp_ticket_set_meta( $message_id, array( 'delivery' => $status, 'emailedAt' => nafcorp_now() ) );
        return $status;
    }
}

if ( ! function_exists( 'nafcorp_ticket_reply' ) ) {
    /**
     * A team reply from the Tickets page: saved in the chat and emailed.
     *
     * @return array|WP_Error message_id, delivery.
     */
    function nafcorp_ticket_reply( $conversation_id, $user_id, $body ) {
        $message_id = nafcorp_inbox_agent_reply( $conversation_id, $user_id, $body );
        if ( is_wp_error( $message_id ) ) {
            return $message_id;
        }
        return array(
            'message_id' => $message_id,
            'delivery'   => nafcorp_ticket_email_reply( $conversation_id, $message_id ),
        );
    }
}

/* ------------------------------------------------------------------ widget ajax */

if ( ! function_exists( 'nafcorp_ticket_ajax_create' ) ) {
    function nafcorp_ticket_ajax_create() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        $ip = nafcorp_get_rate_limit_ip();
        // App limits: 5 per IP an hour, 3 per email and 100 per site a day.
        if ( ! nafcorp_rate_counters_allow( array( array( 'ticket_ip|' . $ip, 5 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $in = array_merge(
            array( 'kind' => 'message' ),
            nafcorp_post_fields(
                array(
                    'kind'      => 'key',
                    'name'      => 'text',
                    'email'     => 'text',
                    'phone'     => 'text',
                    'message'   => 'textarea',
                    'best_time' => 'text',
                    'consent'   => 'key',
                )
            )
        );
        $clean = nafcorp_ticket_clean_input( $in );
        if ( is_wp_error( $clean ) ) {
            wp_send_json_error( array( 'error' => $clean->get_error_message(), 'field' => $clean->get_error_code() ), 400 );
        }
        $daily = array( array( 'ticket_site', 100 ) );
        if ( '' !== $clean['email'] ) {
            $daily[] = array( 'ticket_email|' . strtolower( $clean['email'] ), 3 );
        }
        if ( ! nafcorp_rate_counters_allow( $daily, DAY_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'We already got your messages today. Our team will reply soon.', 'plug-chatbot' ) ), 429 );
        }
        $result = nafcorp_ticket_create( $in );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'field' => $result->get_error_code() ), 'online' === $result->get_error_code() ? 409 : 400 );
        }
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_chat_ticket', 'nafcorp_ticket_ajax_create' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_ticket', 'nafcorp_ticket_ajax_create' );

/* ------------------------------------------------------------------ admin counts */

if ( ! function_exists( 'nafcorp_tickets_waiting_count' ) ) {
    /**
     * Open tickets not answered yet (menu badge). Capped at 100.
     */
    function nafcorp_tickets_waiting_count() {
        global $wpdb;
        $cached = wp_cache_get( 'nafcorp_tickets_waiting', 'nafcorp' );
        if ( false !== $cached ) {
            return (int) $cached;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM (SELECT id FROM %i WHERE handoff_reason IN (%s, %s) AND status = %s AND waiting_since IS NOT NULL LIMIT 100) t', nafcorp_table( 'conversations' ), 'offline_message', 'call_request', 'open' ) );
        wp_cache_set( 'nafcorp_tickets_waiting', $count, 'nafcorp', 60 );
        return $count;
    }
}
