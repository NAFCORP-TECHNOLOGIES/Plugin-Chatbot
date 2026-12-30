<?php
/**
 * Appointments in the chat: the AI tools, the prompt lines, and the
 * Confirm card. The AI never books by itself: book, cancel and change
 * only happen when the visitor presses Confirm on the card.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_APPT_CONFIRM_TTL' ) ) {
    define( 'NAFCORP_APPT_CONFIRM_TTL', 10 * MINUTE_IN_SECONDS );
}

if ( ! function_exists( 'nafcorp_appt_chat_context' ) ) {
    /**
     * The appointment settings for this chat request. Called once with the
     * chat settings; later calls without arguments return the same context.
     *
     * @param array|null $settings Chat settings.
     * @return array{a: array, template: string, ready: bool}
     */
    function nafcorp_appt_chat_context( $settings = null ) {
        static $ctx = null;
        if ( null !== $settings ) {
            $template = (string) get_option( 'nafcorp_active_template', '' );
            if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() && isset( $_POST['template'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the Playground handler.
                $template = sanitize_key( wp_unslash( $_POST['template'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the Playground nonce above.
            }
            $settings = is_array( $settings ) ? $settings : array();
            $a        = nafcorp_appt_normalize( $settings['appointments'] ?? array(), $settings );
            $ctx      = array(
                'a'        => $a,
                'template' => $template,
                'ready'    => nafcorp_appt_ready( $a ),
            );
        }
        if ( null === $ctx ) {
            $a   = nafcorp_appt_normalize( array() );
            $ctx = array( 'a' => $a, 'template' => '', 'ready' => false );
        }
        return $ctx;
    }
}

if ( ! function_exists( 'nafcorp_appt_cookie_name' ) ) {
    function nafcorp_appt_cookie_name() {
        return 'nafcorp_booking_id';
    }
}

if ( ! function_exists( 'nafcorp_appt_browser_id' ) ) {
    /**
     * The browser ID bookings are kept under. After a first booking it is
     * a 180-day cookie, so "New chat", "End chat" or the next day still
     * find the visitor's bookings. Before that it is the chat state ID.
     *
     * @return string
     */
    function nafcorp_appt_browser_id() {
        $name = nafcorp_appt_cookie_name();
        $id   = isset( $_COOKIE[ $name ] ) ? sanitize_key( wp_unslash( $_COOKIE[ $name ] ) ) : '';
        return preg_match( '/^[a-f0-9]{32}$/', $id ) ? $id : nafcorp_get_client_state_id();
    }
}

if ( ! function_exists( 'nafcorp_appt_remember_browser' ) ) {
    /**
     * Keeps this browser's booking ID for 180 days (after a booking).
     */
    function nafcorp_appt_remember_browser() {
        if ( headers_sent() || ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) ) {
            return;
        }
        $id = nafcorp_appt_browser_id();
        setcookie(
            nafcorp_appt_cookie_name(),
            $id,
            array(
                'expires'  => time() + 180 * DAY_IN_SECONDS,
                'path'     => COOKIEPATH ? COOKIEPATH : '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_visitor_key' ) ) {
    /**
     * This browser's key for its bookings.
     */
    function nafcorp_appt_visitor_key() {
        return md5( nafcorp_appt_browser_id() . wp_salt( 'nonce' ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_verified_email' ) ) {
    /**
     * The email this chat proved with a code (bookings or customer look-up), or ''.
     *
     * @return string
     */
    function nafcorp_appt_verified_email() {
        $email = (string) nafcorp_state_get( 'nafcorp_appt_ok', '' );
        if ( '' === $email && function_exists( 'nafcorp_lookup_verified' ) ) {
            $email = nafcorp_lookup_verified();
        }
        return is_email( $email ) ? $email : '';
    }
}

if ( ! function_exists( 'nafcorp_appt_is_mine' ) ) {
    /**
     * Whether a booking belongs to this visitor: made in this browser, or
     * made with the email they proved with a code in this chat.
     *
     * @param array $row Booking.
     * @return bool
     */
    function nafcorp_appt_is_mine( $row ) {
        if ( ! is_array( $row ) ) {
            return false;
        }
        if ( hash_equals( (string) $row['visitor_key'], nafcorp_appt_visitor_key() ) ) {
            return true;
        }
        $email = nafcorp_appt_verified_email();
        return '' !== $email && '' !== (string) $row['email'] && 0 === strcasecmp( (string) $row['email'], $email );
    }
}

if ( ! function_exists( 'nafcorp_appt_list_mine' ) ) {
    /**
     * Up to 5 upcoming bookings of this visitor (see nafcorp_appt_is_mine()).
     *
     * @param array $ctx Context.
     * @return array{cards: array, ai: array}
     */
    function nafcorp_appt_list_mine( $ctx ) {
        global $wpdb;
        $email = nafcorp_appt_verified_email();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                'SELECT id FROM %i WHERE template_id = %s AND status IN (%s, %s) AND ends_at > %s AND ( visitor_key = %s OR ( email <> %s AND email = %s ) ) ORDER BY starts_at LIMIT 5',
                nafcorp_table( 'appointments' ),
                (string) $ctx['template'],
                'pending',
                'confirmed',
                nafcorp_now(),
                nafcorp_appt_visitor_key(),
                '',
                $email
            )
        );
        $a     = $ctx['a'];
        $zone  = nafcorp_appt_zone_label( $a );
        $cards = array();
        $ai    = array();
        foreach ( $ids as $id ) {
            $row = nafcorp_appt_get( (int) $id );
            if ( ! $row ) {
                continue;
            }
            $card    = nafcorp_appt_card( $row, $a );
            $cards[] = $card;
            $ai[]    = array(
                'reference' => $card['ref'],
                'when'      => $card['when'] . ' (' . $zone . ')',
                'service'   => $card['service'],
                'status'    => $card['label'],
            );
        }
        return array( 'cards' => $cards, 'ai' => $ai );
    }
}

if ( ! function_exists( 'nafcorp_appt_code_key' ) ) {
    function nafcorp_appt_code_key() {
        return 'nafcorp_apptcode_' . md5( nafcorp_get_client_state_id() );
    }
}

if ( ! function_exists( 'nafcorp_appt_code_hash' ) ) {
    function nafcorp_appt_code_hash( $code, $email ) {
        return hash_hmac( 'sha256', 'appt|' . strtolower( (string) $email ) . '|' . (string) $code, wp_salt( 'nonce' ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_send_code' ) ) {
    /**
     * Email a 6-digit code so the visitor can see bookings made with this
     * email in another browser. The code is only sent when the email has an
     * upcoming booking, but the visitor is told the same either way.
     *
     * @param array  $ctx    Context.
     * @param string $email  Email.
     * @param array  $extras Reply extras (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_appt_send_code( $ctx, $email, &$extras ) {
        $told = 'If that email has upcoming appointments, a 6-digit code was emailed to it. Tell the visitor to type the code into the box shown in the chat. Do not ask for the code in your message.';
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            $extras['appt_code'] = array( 'test' => true );
            return array( 'note' => 'Test chat: no code email is sent. Tell the visitor a code would be emailed to them.' );
        }
        if ( ! nafcorp_rate_counters_allow(
            array(
                array( 'apptcode|s|' . nafcorp_get_client_state_id(), 3 ),
                array( 'apptcode|ip|' . nafcorp_get_rate_limit_ip(), 5 ),
            ),
            HOUR_IN_SECONDS
        ) ) {
            return array( 'error' => 'Too many code requests. Ask the visitor to try again in an hour.' );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $has = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE template_id = %s AND email = %s AND status IN (%s, %s) AND ends_at > %s', nafcorp_table( 'appointments' ), (string) $ctx['template'], $email, 'pending', 'confirmed', nafcorp_now() ) );
        $extras['appt_code'] = array( 'ask' => true );
        if ( $has <= 0 ) {
            return array( 'note' => $told );
        }
        $code = (string) wp_rand( 100000, 999999 );
        set_transient(
            nafcorp_appt_code_key(),
            array(
                'email'   => $email,
                'hash'    => nafcorp_appt_code_hash( $code, $email ),
                'tries'   => 0,
                'expires' => time() + NAFCORP_APPT_CONFIRM_TTL,
            ),
            NAFCORP_APPT_CONFIRM_TTL
        );
        $site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: %s: site name. */
        $subject = sprintf( __( 'Your code for %s', 'plug-chatbot' ), $site );
        $body    = sprintf(
            /* translators: 1: the 6-digit code, 2: minutes. */
            __( "Your code is: %1\$s\n\nType it into the chat to see your appointments. It works for %2\$d minutes.\n\nIf you did not ask for it, you can ignore this email.", 'plug-chatbot' ),
            $code,
            (int) ( NAFCORP_APPT_CONFIRM_TTL / MINUTE_IN_SECONDS )
        );
        wp_mail( $email, $subject, $body );
        return array( 'note' => $told );
    }
}

if ( ! function_exists( 'nafcorp_appt_check_code' ) ) {
    /**
     * Check a code typed in the chat and list the bookings of that email.
     *
     * @param string $code Typed code.
     * @return array|WP_Error message + appt_list.
     */
    function nafcorp_appt_check_code( $code ) {
        $key     = nafcorp_appt_code_key();
        $pending = get_transient( $key );
        if ( ! is_array( $pending ) || empty( $pending['hash'] ) ) {
            return new WP_Error( 'expired', __( 'This code has run out or was not sent. Ask again in the chat for a new one.', 'plug-chatbot' ) );
        }
        $code = preg_replace( '/\D/', '', (string) $code );
        if ( 6 !== strlen( $code ) || ! hash_equals( (string) $pending['hash'], nafcorp_appt_code_hash( $code, (string) $pending['email'] ) ) ) {
            $pending['tries'] = (int) $pending['tries'] + 1;
            if ( $pending['tries'] >= 5 ) {
                delete_transient( $key );
                return new WP_Error( 'locked', __( 'Too many wrong codes. Ask again in the chat for a new one.', 'plug-chatbot' ) );
            }
            set_transient( $key, $pending, max( 1, (int) $pending['expires'] - time() ) );
            return new WP_Error( 'wrong', __( 'That code is not right. Please check the email and try again.', 'plug-chatbot' ) );
        }
        delete_transient( $key );
        nafcorp_state_set( 'nafcorp_appt_ok', (string) $pending['email'] );
        $mine    = nafcorp_appt_list_mine( nafcorp_appt_chat_context( get_option( 'nafcorp_ai_intake_settings', array() ) ) );
        $message = $mine['cards']
            ? __( 'Thanks, here are your upcoming appointments. You can ask me to change or cancel one.', 'plug-chatbot' )
            : __( 'Thanks. There are no upcoming appointments for this email.', 'plug-chatbot' );
        return array(
            'message'   => $message,
            'appt_list' => $mine['cards'],
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_ajax_code' ) ) {
    function nafcorp_appt_ajax_code() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_counters_allow( array( array( 'apptcheck|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        $result = nafcorp_appt_check_code( $code );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        nafcorp_chat_history_add( 'assistant', $result['message'] );
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_appt_code', 'nafcorp_appt_ajax_code' );
add_action( 'wp_ajax_nopriv_nafcorp_appt_code', 'nafcorp_appt_ajax_code' );

if ( ! function_exists( 'nafcorp_appt_tool_names' ) ) {
    /**
     * Tool => hourly limit per visitor.
     */
    function nafcorp_appt_tool_names() {
        return array(
            'check_appointment_times'   => 60,
            'book_appointment'          => 20,
            'my_appointments'           => 30,
            'cancel_my_appointment'     => 10,
            'reschedule_my_appointment' => 10,
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_is_tool' ) ) {
    function nafcorp_appt_is_tool( $name ) {
        return isset( nafcorp_appt_tool_names()[ (string) $name ] );
    }
}

if ( ! function_exists( 'nafcorp_appt_tools' ) ) {
    /**
     * Function tools for the AI (none when booking is off).
     *
     * @param array $ctx From nafcorp_appt_chat_context().
     * @return array
     */
    function nafcorp_appt_tools( $ctx ) {
        if ( empty( $ctx['ready'] ) ) {
            return array();
        }
        $str  = array( 'type' => 'string' );
        $nstr = array( 'type' => array( 'string', 'null' ) );
        $obj  = static function ( $props ) {
            return array(
                'type'                 => 'object',
                'additionalProperties' => false,
                'properties'           => $props ? $props : new stdClass(),
                'required'             => array_keys( $props ),
            );
        };
        $tool = static function ( $name, $desc, $props ) use ( $obj ) {
            return array(
                'type'        => 'function',
                'name'        => $name,
                'description' => $desc,
                'strict'      => true,
                'parameters'  => $obj( $props ),
            );
        };

        $tools = array(
            $tool(
                'check_appointment_times',
                'Find free appointment times. Call it when the visitor wants to book, asks when they can come, or names a day. The free times are shown to the visitor as buttons.',
                array(
                    'date'    => $nstr + array( 'description' => 'A day the visitor asked for, YYYY-MM-DD, or null for the next free days.' ),
                    'service' => $nstr + array( 'description' => 'The service, or null.' ),
                )
            ),
            $tool(
                'book_appointment',
                'Ask the visitor to confirm a booking. Shows a card with Confirm and Cancel; nothing is booked until the visitor presses Confirm. Only use a date and time from check_appointment_times.',
                array(
                    'date'    => $str + array( 'description' => 'YYYY-MM-DD' ),
                    'time'    => $str + array( 'description' => 'HH:MM, 24-hour, in the booking time zone' ),
                    'service' => $nstr,
                    'name'    => $str,
                    'email'   => $str,
                    'phone'   => $nstr,
                    'notes'   => $nstr,
                )
            ),
            $tool(
                'my_appointments',
                'List the visitor\'s upcoming appointments (made in this browser, or with an email they proved with a code). Call it before changing or cancelling one. If nothing is found, ask for the email they booked with and call it again with that email: a code is emailed so they can prove it.',
                array(
                    'email' => $nstr + array( 'description' => 'The email the visitor booked with, only when they gave it, else null.' ),
                )
            ),
        );
        if ( ! empty( $ctx['a']['visitor_changes'] ) ) {
            $tools[] = $tool(
                'cancel_my_appointment',
                'Ask the visitor to confirm cancelling one of their appointments (shows a card). Use the reference from my_appointments.',
                array(
                    'reference' => $str + array( 'description' => 'Like A-7KX2M9QD' ),
                    'reason'    => $nstr,
                )
            );
            $tools[] = $tool(
                'reschedule_my_appointment',
                'Ask the visitor to confirm moving one of their appointments to a new free time (shows a card). Check free times first.',
                array(
                    'reference' => $str,
                    'date'      => $str,
                    'time'      => $str,
                )
            );
        }
        return $tools;
    }
}

if ( ! function_exists( 'nafcorp_appt_pick_from_request' ) ) {
    /**
     * The free time the visitor tapped in the chat (ISO UTC), or 0.
     *
     * @return int
     */
    function nafcorp_appt_pick_from_request() {
        $pick = isset( $_POST['appt_pick'] ) ? sanitize_text_field( wp_unslash( $_POST['appt_pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the chat handler.
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:00Z$/', $pick ) ) {
            return 0;
        }
        $ts = strtotime( substr( $pick, 0, 10 ) . ' ' . substr( $pick, 11, 8 ) . ' UTC' );
        return $ts && $ts > time() ? (int) $ts : 0;
    }
}

if ( ! function_exists( 'nafcorp_appt_prompt' ) ) {
    /**
     * Instruction lines for the AI.
     *
     * @param array $ctx  Context.
     * @param int   $pick A tapped free time (unix) or 0.
     * @param int   $now  Unix.
     * @return string
     */
    function nafcorp_appt_prompt( $ctx, $pick = 0, $now = null ) {
        if ( empty( $ctx['ready'] ) ) {
            return '';
        }
        $a     = $ctx['a'];
        $now   = null === $now ? time() : (int) $now;
        $tz    = nafcorp_appt_tz( $a );
        $lines = array( 'APPOINTMENTS: visitors can book an appointment in this chat.' );
        $lines[] = '- Time zone: ' . $a['timezone'] . '. Today is ' . wp_date( 'l Y-m-d, H:i', $now, $tz ) . ' there.';
        if ( $a['services'] ) {
            $list = array();
            foreach ( $a['services'] as $row ) {
                $list[] = $row['name'] . ' (' . $row['minutes'] . ' min)';
            }
            $lines[] = '- Services: ' . implode( ', ', $list ) . '. Ask which one if it is not clear.';
        } else {
            $lines[] = '- Each appointment is ' . (int) $a['default_minutes'] . ' minutes.';
        }
        $lines[] = '- Use check_appointment_times to find free times. The times show as buttons under your reply: point to them in one short sentence and never list or invent times that are not in the result.';
        $lines[] = '- Before book_appointment you need the visitor\'s name and email' . ( $a['ask_phone'] ? ' and phone number' : '' ) . '. Ask for what is missing in one message.';
        $lines[] = '- book_appointment only shows a Confirm card. Never say the appointment is booked: say the visitor should check the details and press Confirm.';
        $lines[] = 'approve' === $a['confirm_mode']
            ? '- After Confirm, the business still has to accept the booking; the visitor gets an email when it does.'
            : '- After Confirm, the appointment is booked straight away.';
        if ( $a['visitor_changes'] ) {
            $lines[] = '- To change or cancel, call my_appointments first, then reschedule_my_appointment or cancel_my_appointment with the reference.';
            $lines[] = '- If my_appointments finds nothing, the visitor may have booked in another browser: ask for the email they booked with and call my_appointments with it. They get a code by email and type it in the box.';
        } else {
            $lines[] = '- Visitors cannot change or cancel bookings in the chat: ask them to contact the business.';
        }
        if ( $pick > 0 ) {
            $last    = function_exists( 'nafcorp_state_get' ) ? (string) nafcorp_state_get( 'nafcorp_appt_last_service', '' ) : '';
            $lines[] = '- The visitor just tapped the free time ' . nafcorp_appt_when_label( $pick, $a ) . ' (date ' . wp_date( 'Y-m-d', $pick, $tz ) . ', time ' . wp_date( 'H:i', $pick, $tz ) . ')' . ( '' !== $last ? ' for ' . $last : '' ) . '. Use exactly this date and time.';
        }
        return implode( "\n", $lines );
    }
}

/* ------------------------------------------------------------------ cards */

if ( ! function_exists( 'nafcorp_appt_card' ) ) {
    /**
     * What the widget shows for one booking.
     *
     * @param array $row Booking (nafcorp_appt_get()).
     * @param array $a   Settings.
     * @return array
     */
    function nafcorp_appt_card( $row, $a ) {
        $labels = array(
            'pending'   => __( 'Waiting for the business to confirm', 'plug-chatbot' ),
            'confirmed' => __( 'Booked', 'plug-chatbot' ),
            'completed' => __( 'Completed', 'plug-chatbot' ),
            'cancelled' => __( 'Cancelled', 'plug-chatbot' ),
            'no_show'   => __( 'Missed', 'plug-chatbot' ),
        );
        return array(
            'ref'     => (string) $row['ref'],
            'when'    => nafcorp_appt_when_label( (int) $row['start_ts'], $a ),
            'service' => (string) $row['service'],
            'zone'    => nafcorp_appt_zone_label( $a ),
            'status'  => (string) $row['status'],
            'label'   => $labels[ $row['status'] ] ?? '',
        );
    }
}

/* ------------------------------------------------------------------ tools */

if ( ! function_exists( 'nafcorp_appt_find_mine' ) ) {
    /**
     * One of this browser's waiting or booked appointments by reference.
     *
     * @param array  $ctx Context.
     * @param string $ref Reference.
     * @return array|WP_Error
     */
    function nafcorp_appt_find_mine( $ctx, $ref ) {
        $ref = strtoupper( trim( (string) $ref ) );
        $row = preg_match( '/^A-[A-Z0-9]{8}$/', $ref ) ? nafcorp_appt_get( $ref ) : null;
        if ( ! $row || ! nafcorp_appt_is_mine( $row ) || (string) $row['template_id'] !== (string) $ctx['template'] ) {
            return new WP_Error( 'missing', 'No appointment with that reference was found for this visitor. Call my_appointments.' );
        }
        if ( ! in_array( $row['status'], array( 'pending', 'confirmed' ), true ) || $row['start_ts'] <= time() ) {
            return new WP_Error( 'status', 'This appointment can no longer be changed.' );
        }
        if ( $row['start_ts'] - time() < (int) $ctx['a']['min_notice_hours'] * HOUR_IN_SECONDS ) {
            return new WP_Error( 'too_close', 'It is too close to the appointment to change it in the chat. Ask the visitor to contact the business.' );
        }
        return $row;
    }
}

if ( ! function_exists( 'nafcorp_appt_propose' ) ) {
    /**
     * Keep a booking, change or cancel waiting for the visitor's Confirm
     * (10 minutes, one at a time) and return the card.
     *
     * @param array  $ctx   Context.
     * @param string $kind  book | move | cancel.
     * @param array  $data  What to do.
     * @param string $title Card title.
     * @param array  $rows  [ label, value ] pairs.
     * @return array Card.
     */
    function nafcorp_appt_propose( $ctx, $kind, $data, $title, $rows ) {
        $token = wp_generate_password( 24, false, false );
        nafcorp_state_set(
            'nafcorp_appt_pending',
            array(
                'token'    => $token,
                'kind'     => $kind,
                'data'     => $data,
                'template' => (string) $ctx['template'],
                'test'     => function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground(),
                'at'       => time(),
            )
        );
        $clean = array();
        foreach ( $rows as $row ) {
            if ( '' !== (string) $row[1] ) {
                $clean[] = array( (string) $row[0], (string) $row[1] );
            }
        }
        return array(
            'token' => $token,
            'kind'  => $kind,
            'title' => $title,
            'rows'  => $clean,
            'test'  => function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground(),
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_run_tool' ) ) {
    /**
     * Run one appointment tool. Cards for the widget go in $extras.
     *
     * @param string $name   Tool.
     * @param array  $args   Arguments.
     * @param array  $ctx    Context.
     * @param array  $extras Reply extras (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_appt_run_tool( $name, $args, $ctx, &$extras ) {
        if ( empty( $ctx['ready'] ) ) {
            return array( 'error' => 'Booking is not available.' );
        }
        $limits = nafcorp_appt_tool_names();
        if ( ! isset( $limits[ $name ] ) ) {
            return array( 'error' => 'Unknown tool.' );
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'appt|' . $name . '|' . nafcorp_get_client_state_id(), $limits[ $name ] ) ), HOUR_IN_SECONDS ) ) {
            return array( 'error' => 'Too many requests right now. Ask the visitor to try again later.' );
        }
        $a    = $ctx['a'];
        $args = is_array( $args ) ? $args : array();
        $zone = nafcorp_appt_zone_label( $a );

        if ( 'check_appointment_times' === $name ) {
            $service = '';
            if ( $a['services'] ) {
                $asked = (string) ( $args['service'] ?? '' );
                if ( '' === trim( $asked ) && 1 === count( $a['services'] ) ) {
                    $service = $a['services'][0]['name'];
                } else {
                    $service = nafcorp_appt_match_service( $a, $asked );
                }
                if ( '' === $service ) {
                    return array(
                        'need_service' => true,
                        'services'     => wp_list_pluck( $a['services'], 'name' ),
                        'note'         => '' === trim( $asked ) ? 'Ask which service the visitor wants.' : 'That is not one of the services. Ask which one they mean.',
                    );
                }
            }
            // Remembered for the booking that follows a tapped time.
            nafcorp_state_set( 'nafcorp_appt_last_service', $service );
            $minutes = nafcorp_appt_duration( $a, $service );
            $days    = nafcorp_appt_find_free(
                $a,
                (string) $ctx['template'],
                array(
                    'date'     => (string) ( $args['date'] ?? '' ),
                    'duration' => $minutes,
                    'service'  => $service,
                )
            );
            $extras['appt_slots'] = array(
                'service' => $service,
                'zone'    => $zone,
                'days'    => array_map(
                    static function ( $day ) {
                        return array(
                            'date'  => $day['date'],
                            'label' => $day['label'],
                            'times' => array_map(
                                static function ( $t ) {
                                    return array( 'start' => $t['start'], 'label' => $t['label'] );
                                },
                                $day['times']
                            ),
                        );
                    },
                    $days
                ),
            );
            if ( ! $days ) {
                unset( $extras['appt_slots'] );
                return array(
                    'days' => array(),
                    /* Plain note for the AI. */
                    'note' => 'There are no free times in the next ' . (int) $a['days_ahead'] . ' days. Say so and offer to help another way.',
                );
            }
            $for_ai = array();
            foreach ( $days as $day ) {
                $for_ai[] = array(
                    'date'  => $day['date'],
                    'day'   => $day['label'],
                    'times' => wp_list_pluck( $day['times'], 'time' ),
                );
            }
            return array(
                'time_zone'        => $a['timezone'],
                'service'          => $service,
                'duration_minutes' => $minutes,
                'days'             => $for_ai,
                'booking_needs'    => $a['ask_phone'] ? 'name, email and phone' : 'name and email',
                'note'             => 'The times are shown as buttons. Do not list them; ask the visitor to tap one.',
            );
        }

        if ( 'book_appointment' === $name ) {
            $start   = nafcorp_appt_parse_start( $a, (string) ( $args['date'] ?? '' ), (string) ( $args['time'] ?? '' ) );
            $service = (string) ( $args['service'] ?? '' );
            if ( '' === trim( $service ) ) {
                $service = (string) nafcorp_state_get( 'nafcorp_appt_last_service', '' );
            }
            if ( $a['services'] ) {
                $service = 1 === count( $a['services'] ) && '' === trim( $service ) ? $a['services'][0]['name'] : nafcorp_appt_match_service( $a, $service );
                if ( '' === $service ) {
                    return array( 'error' => 'Ask which service: ' . implode( ', ', wp_list_pluck( $a['services'], 'name' ) ) . '.' );
                }
            } else {
                $service = '';
            }
            $email = strtolower( sanitize_email( (string) ( $args['email'] ?? '' ) ) );
            $name_ = nafcorp_cut( sanitize_text_field( (string) ( $args['name'] ?? '' ) ), 80 );
            $phone = nafcorp_cut( sanitize_text_field( (string) ( $args['phone'] ?? '' ) ), 30 );
            if ( mb_strlen( $name_ ) < 2 || ! is_email( $email ) ) {
                return array( 'error' => 'Ask for the visitor\'s name and a valid email first.' );
            }
            if ( $a['ask_phone'] && strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
                return array( 'error' => 'Ask for the visitor\'s phone number first.' );
            }
            $minutes = nafcorp_appt_duration( $a, $service );
            if ( ! $start || ! nafcorp_appt_slot_free( $a, (string) $ctx['template'], $start, $minutes ) ) {
                return array( 'error' => 'That time is not free. Call check_appointment_times and let the visitor pick another time.' );
            }
            if ( nafcorp_appt_upcoming_count( (string) $ctx['template'], nafcorp_appt_visitor_key(), $email, time() ) >= NAFCORP_APPT_MAX_UPCOMING ) {
                return array( 'error' => 'The visitor already has 2 upcoming appointments. They must change or cancel one first.' );
            }
            $notes                  = nafcorp_appt_clean_text( (string) ( $args['notes'] ?? '' ), 300 );
            $extras['appt_confirm'] = nafcorp_appt_propose(
                $ctx,
                'book',
                array(
                    'start'   => $start,
                    'service' => $service,
                    'name'    => $name_,
                    'email'   => $email,
                    'phone'   => $phone,
                    'notes'   => $notes,
                ),
                __( 'Book this appointment?', 'plug-chatbot' ),
                array(
                    array( __( 'When', 'plug-chatbot' ), nafcorp_appt_when_label( $start, $a ) . ' (' . $zone . ')' ),
                    array( __( 'Service', 'plug-chatbot' ), $service ),
                    array( __( 'Name', 'plug-chatbot' ), $name_ ),
                    array( __( 'Email', 'plug-chatbot' ), $email ),
                    array( __( 'Phone', 'plug-chatbot' ), $phone ),
                    array( __( 'Notes', 'plug-chatbot' ), $notes ),
                )
            );
            return array(
                'shown' => true,
                'note'  => 'A card with the details and a Confirm button is shown. It is NOT booked yet: ask the visitor to check the details and press Confirm.',
            );
        }

        if ( 'my_appointments' === $name ) {
            // An email the visitor has not proved yet: email them a code.
            $asked = sanitize_email( (string) ( $args['email'] ?? '' ) );
            if ( is_email( $asked ) && 0 !== strcasecmp( $asked, nafcorp_appt_verified_email() ) ) {
                return nafcorp_appt_send_code( $ctx, $asked, $extras );
            }
            $mine = nafcorp_appt_list_mine( $ctx );
            if ( $mine['cards'] ) {
                $extras['appt_list'] = $mine['cards'];
                return array( 'appointments' => $mine['ai'], 'note' => 'The appointments are shown as cards.' );
            }
            return array(
                'appointments' => array(),
                'note'         => 'No upcoming appointments were found in this browser. If they booked in another browser or on another device, ask for the email they booked with and call my_appointments again with it (a code is emailed to prove it).',
            );
        }

        if ( 'cancel_my_appointment' === $name || 'reschedule_my_appointment' === $name ) {
            if ( empty( $a['visitor_changes'] ) ) {
                return array( 'error' => 'Changes are not allowed in the chat. Ask the visitor to contact the business.' );
            }
            $row = nafcorp_appt_find_mine( $ctx, (string) ( $args['reference'] ?? '' ) );
            if ( is_wp_error( $row ) ) {
                return array( 'error' => $row->get_error_message() );
            }
            if ( 'cancel_my_appointment' === $name ) {
                $reason                 = nafcorp_appt_clean_text( (string) ( $args['reason'] ?? '' ), 300 );
                $extras['appt_confirm'] = nafcorp_appt_propose(
                    $ctx,
                    'cancel',
                    array( 'id' => (int) $row['id'], 'reason' => $reason ),
                    __( 'Cancel this appointment?', 'plug-chatbot' ),
                    array(
                        array( __( 'When', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ) . ' (' . $zone . ')' ),
                        array( __( 'Service', 'plug-chatbot' ), (string) $row['service'] ),
                        array( __( 'Reference', 'plug-chatbot' ), (string) $row['ref'] ),
                        array( __( 'Reason', 'plug-chatbot' ), $reason ),
                    )
                );
                return array( 'shown' => true, 'note' => 'A card asks the visitor to confirm the cancellation. It is NOT cancelled until they press Confirm.' );
            }
            $start = nafcorp_appt_parse_start( $a, (string) ( $args['date'] ?? '' ), (string) ( $args['time'] ?? '' ) );
            if ( ! $start || ! nafcorp_appt_slot_free( $a, (string) $ctx['template'], $start, (int) $row['minutes'], array( 'exclude' => (int) $row['id'] ) ) ) {
                return array( 'error' => 'That time is not free. Call check_appointment_times and let the visitor pick another time.' );
            }
            $extras['appt_confirm'] = nafcorp_appt_propose(
                $ctx,
                'move',
                array( 'id' => (int) $row['id'], 'start' => $start ),
                __( 'Move this appointment?', 'plug-chatbot' ),
                array(
                    array( __( 'From', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ) ),
                    array( __( 'To', 'plug-chatbot' ), nafcorp_appt_when_label( $start, $a ) . ' (' . $zone . ')' ),
                    array( __( 'Service', 'plug-chatbot' ), (string) $row['service'] ),
                    array( __( 'Reference', 'plug-chatbot' ), (string) $row['ref'] ),
                )
            );
            return array( 'shown' => true, 'note' => 'A card asks the visitor to confirm the new time. It is NOT moved until they press Confirm.' );
        }

        return array( 'error' => 'Unknown tool.' );
    }
}

/* ------------------------------------------------------------------ Confirm */

if ( ! function_exists( 'nafcorp_appt_confirm' ) ) {
    /**
     * Do what the visitor confirmed on the card.
     *
     * @param string $token From the card.
     * @param string $op    confirm | dismiss.
     * @return array|WP_Error message + appointment card.
     */
    function nafcorp_appt_confirm( $token, $op = 'confirm' ) {
        $pending = nafcorp_state_get( 'nafcorp_appt_pending', array() );
        if ( ! is_array( $pending ) || empty( $pending['token'] ) || ! hash_equals( (string) $pending['token'], (string) $token ) ) {
            return new WP_Error( 'expired', __( 'This card is no longer valid. Please ask again in the chat.', 'plug-chatbot' ) );
        }
        nafcorp_state_set( 'nafcorp_appt_pending', array() ); // One use only.
        $log_kind = array(
            'book'   => 'book',
            'cancel' => 'cancel',
            'move'   => 'reschedule',
        )[ (string) ( $pending['kind'] ?? '' ) ] ?? 'book';
        if ( 'confirm' !== $op ) {
            if ( function_exists( 'nafcorp_action_log_add' ) && empty( $pending['test'] ) ) {
                nafcorp_action_log_add( $log_kind, 'cancelled' );
            }
            return array(
                'message'     => __( 'OK, nothing was changed.', 'plug-chatbot' ),
                'appointment' => null,
            );
        }
        if ( ! empty( $pending['test'] ) ) {
            return new WP_Error( 'test', __( 'Test chat: nothing is booked.', 'plug-chatbot' ) );
        }
        if ( time() - (int) $pending['at'] > NAFCORP_APPT_CONFIRM_TTL ) {
            return new WP_Error( 'expired', __( 'This card has expired. Please ask again in the chat.', 'plug-chatbot' ) );
        }

        $template = (string) $pending['template'];
        $a        = nafcorp_appt_settings( $template );
        $data     = (array) $pending['data'];

        if ( 'book' === $pending['kind'] ) {
            $id = nafcorp_appt_create(
                array(
                    'template_id'     => $template,
                    'settings'        => $a,
                    'conversation_id' => function_exists( 'nafcorp_current_conversation_id' ) ? nafcorp_current_conversation_id( false ) : 0,
                    'visitor_key'     => nafcorp_appt_visitor_key(),
                    'service'         => (string) ( $data['service'] ?? '' ),
                    'start'           => (int) ( $data['start'] ?? 0 ),
                    'name'            => (string) ( $data['name'] ?? '' ),
                    'email'           => (string) ( $data['email'] ?? '' ),
                    'phone'           => (string) ( $data['phone'] ?? '' ),
                    'notes'           => (string) ( $data['notes'] ?? '' ),
                )
            );
            if ( is_wp_error( $id ) ) {
                return $id;
            }
            nafcorp_appt_remember_browser();
            $row     = nafcorp_appt_get( $id );
            $message = 'confirmed' === $row['status']
                /* translators: 1: day and time, 2: reference. */
                ? sprintf( __( 'You are booked for %1$s. Your reference is %2$s.', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ), $row['ref'] )
                : ( ! empty( $a['email_visitor'] )
                    /* translators: 1: day and time, 2: reference. */
                    ? sprintf( __( 'Your request for %1$s is sent. The business will confirm it by email. Your reference is %2$s.', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ), $row['ref'] )
                    /* translators: 1: day and time, 2: reference. */
                    : sprintf( __( 'Your request for %1$s is sent. The business will confirm it. Your reference is %2$s.', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ), $row['ref'] ) );
        } else {
            $row = nafcorp_appt_get( (int) ( $data['id'] ?? 0 ) );
            if ( ! $row || ! nafcorp_appt_is_mine( $row ) ) {
                return new WP_Error( 'missing', __( 'Appointment not found.', 'plug-chatbot' ) );
            }
            if ( ! $a['visitor_changes'] ) {
                return new WP_Error( 'off', __( 'Please contact the business to change this appointment.', 'plug-chatbot' ) );
            }
            if ( ! empty( $row['changed_at'] ) && time() - (int) strtotime( $row['changed_at'] . ' UTC' ) < MINUTE_IN_SECONDS ) {
                return new WP_Error( 'wait', __( 'Please wait a minute before changing it again.', 'plug-chatbot' ) );
            }
            if ( $row['start_ts'] - time() < (int) $a['min_notice_hours'] * HOUR_IN_SECONDS ) {
                return new WP_Error( 'too_close', __( 'It is too close to the appointment to change it online. Please contact the business.', 'plug-chatbot' ) );
            }
            if ( 'cancel' === $pending['kind'] ) {
                $done = nafcorp_appt_set_status( (int) $row['id'], 'cancel', (string) ( $data['reason'] ?? '' ), 'visitor' );
                /* translators: %s: reference. */
                $message = sprintf( __( 'Your appointment %s is cancelled.', 'plug-chatbot' ), $row['ref'] );
            } else {
                $done = nafcorp_appt_move( (int) $row['id'], (int) ( $data['start'] ?? 0 ), 'visitor' );
                /* translators: 1: day and time, 2: reference. */
                $message = sprintf( __( 'Your appointment %2$s is moved to %1$s.', 'plug-chatbot' ), nafcorp_appt_when_label( (int) ( $data['start'] ?? 0 ), $a ), $row['ref'] );
            }
            if ( is_wp_error( $done ) ) {
                return $done;
            }
            $row = nafcorp_appt_get( (int) $row['id'] );
            if ( 'pending' === $row['status'] ) {
                $message .= ' ' . ( ! empty( $a['email_visitor'] ) ? __( 'The business will confirm the new time by email.', 'plug-chatbot' ) : __( 'The business will confirm the new time.', 'plug-chatbot' ) );
            }
        }

        if ( function_exists( 'nafcorp_action_log_add' ) ) {
            nafcorp_action_log_add( $log_kind, 'done', (string) $row['ref'] );
        }

        // The AI and the team see what happened in the chat.
        if ( function_exists( 'nafcorp_chat_history_add' ) ) {
            nafcorp_chat_history_add( 'assistant', $message );
        }
        return array(
            'message'     => $message,
            'appointment' => nafcorp_appt_card( $row, $a ),
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_ajax_confirm' ) ) {
    /**
     * Widget: the visitor pressed Confirm or Cancel on a card.
     */
    function nafcorp_appt_ajax_confirm() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_counters_allow( array( array( 'appt_confirm|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $op     = isset( $_POST['op'] ) && 'dismiss' === sanitize_key( wp_unslash( $_POST['op'] ) ) ? 'dismiss' : 'confirm';
        $result = nafcorp_appt_confirm( $token, $op );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_appt_confirm', 'nafcorp_appt_ajax_confirm' );
add_action( 'wp_ajax_nopriv_nafcorp_appt_confirm', 'nafcorp_appt_ajax_confirm' );
