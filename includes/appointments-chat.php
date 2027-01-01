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

if ( ! function_exists( 'nafcorp_appt_remember_verified_email' ) ) {
    /**
     * Remember email proof only for the conversation where the code was checked.
     *
     * @param string $email Verified email.
     */
    function nafcorp_appt_remember_verified_email( $email ) {
        $email           = strtolower( sanitize_email( (string) $email ) );
        $conversation_id = function_exists( 'nafcorp_current_conversation_id' ) ? (int) nafcorp_current_conversation_id( false ) : 0;
        if ( ! is_email( $email ) || $conversation_id <= 0 ) {
            return;
        }
        nafcorp_state_set(
            'nafcorp_appt_booking_proof',
            array(
                'email'           => $email,
                'conversation_id' => $conversation_id,
                'expires'         => time() + DAY_IN_SECONDS,
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_booking_email_verified' ) ) {
    /**
     * Whether this email was verified in the current conversation.
     *
     * @param string $email Email to check.
     * @return bool
     */
    function nafcorp_appt_booking_email_verified( $email ) {
        $proof           = nafcorp_state_get( 'nafcorp_appt_booking_proof', array() );
        $conversation_id = function_exists( 'nafcorp_current_conversation_id' ) ? (int) nafcorp_current_conversation_id( false ) : 0;
        return is_array( $proof )
            && $conversation_id > 0
            && $conversation_id === (int) ( $proof['conversation_id'] ?? 0 )
            && (int) ( $proof['expires'] ?? 0 ) >= time()
            && 0 === strcasecmp( (string) ( $proof['email'] ?? '' ), (string) $email );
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
                'staff'     => $card['staff'],
                'status'    => $card['label'],
            );
        }
        return array( 'cards' => $cards, 'ai' => $ai );
    }
}

if ( ! function_exists( 'nafcorp_appt_code_key' ) ) {
    function nafcorp_appt_code_key( $purpose = '' ) {
        return 'nafcorp_apptcode_' . md5( nafcorp_get_client_state_id() ) . ( 'booking' === $purpose ? '_booking' : '' );
    }
}

if ( ! function_exists( 'nafcorp_appt_code_hash' ) ) {
    function nafcorp_appt_code_hash( $code, $email, $purpose = '', $token = '' ) {
        $context = 'appt|' . strtolower( (string) $email ) . '|' . (string) $code;
        if ( 'booking' === $purpose ) {
            $context = 'appt|booking|' . strtolower( (string) $email ) . '|' . (string) $token . '|' . (string) $code;
        }
        return hash_hmac( 'sha256', $context, wp_salt( 'nonce' ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_code_send_allowed' ) ) {
    function nafcorp_appt_code_send_allowed() {
        return nafcorp_rate_counters_allow(
            array(
                array( 'apptcode|s|' . nafcorp_get_client_state_id(), 3 ),
                array( 'apptcode|ip|' . nafcorp_get_rate_limit_ip(), 5 ),
            ),
            HOUR_IN_SECONDS
        );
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
        if ( ! nafcorp_appt_code_send_allowed() ) {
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

if ( ! function_exists( 'nafcorp_appt_send_booking_code' ) ) {
    /**
     * Email a one-time code for a pending visitor booking.
     *
     * @param array $pending Pending appointment card.
     * @return array|WP_Error
     */
    function nafcorp_appt_send_booking_code( $pending ) {
        $data  = is_array( $pending['data'] ?? null ) ? $pending['data'] : array();
        $email = strtolower( sanitize_email( (string) ( $data['email'] ?? '' ) ) );
        $token = (string) ( $pending['token'] ?? '' );
        if ( ! is_email( $email ) || '' === $token ) {
            return new WP_Error( 'email', __( 'Enter a valid email address before booking.', 'plug-chatbot' ) );
        }
        if ( ! nafcorp_appt_code_send_allowed() ) {
            return new WP_Error( 'rate_limit', __( 'Too many code requests. Please try again later.', 'plug-chatbot' ) );
        }

        $code      = (string) wp_rand( 100000, 999999 );
        $key       = nafcorp_appt_code_key( 'booking' );
        $challenge = array(
            'email'   => $email,
            'token'   => $token,
            'hash'    => nafcorp_appt_code_hash( $code, $email, 'booking', $token ),
            'tries'   => 0,
            'expires' => time() + NAFCORP_APPT_CONFIRM_TTL,
        );
        if ( ! set_transient( $key, $challenge, NAFCORP_APPT_CONFIRM_TTL ) ) {
            $stored = get_transient( $key );
            if ( ! is_array( $stored ) || empty( $stored['hash'] ) || ! hash_equals( $challenge['hash'], (string) $stored['hash'] ) ) {
                return new WP_Error( 'verification_unavailable', __( 'The verification code could not be prepared. Please try again.', 'plug-chatbot' ) );
            }
        }

        $site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: %s: site name. */
        $subject = sprintf( __( 'Confirm your appointment for %s', 'plug-chatbot' ), $site );
        $body    = sprintf(
            /* translators: 1: the 6-digit code, 2: minutes. */
            __( "Your appointment verification code is: %1\$s\n\nEnter it in the chat to finish booking. It works for %2\$d minutes.\n\nIf you did not request it, you can ignore this email.", 'plug-chatbot' ),
            $code,
            (int) ( NAFCORP_APPT_CONFIRM_TTL / MINUTE_IN_SECONDS )
        );
        if ( ! wp_mail( $email, $subject, $body ) ) {
            delete_transient( $key );
            return new WP_Error( 'email_send', __( 'The verification email could not be sent. Please try again.', 'plug-chatbot' ) );
        }

        return array(
            'message'   => __( 'We sent a 6-digit verification code to the email you entered. Enter it below to finish booking.', 'plug-chatbot' ),
            'appt_code' => array(
                'ask'     => true,
                'purpose' => 'booking',
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_check_code' ) ) {
    /**
     * Check a code for the visitor's appointments or a pending booking.
     *
     * @param string $code    Typed code.
     * @param string $purpose history | booking.
     * @return array|WP_Error Booking token or message + appointment list.
     */
    function nafcorp_appt_check_code( $code, $purpose = '' ) {
        $purpose = 'booking' === $purpose ? 'booking' : '';
        $key     = nafcorp_appt_code_key( $purpose );
        $pending = get_transient( $key );
        if ( ! is_array( $pending ) || empty( $pending['hash'] ) ) {
            return new WP_Error( 'expired', __( 'This code has run out or was not sent. Ask again in the chat for a new one.', 'plug-chatbot' ) );
        }
        if ( 'booking' === $purpose ) {
            $booking = nafcorp_state_get( 'nafcorp_appt_pending', array() );
            $data    = is_array( $booking ) && is_array( $booking['data'] ?? null ) ? $booking['data'] : array();
            if ( ! is_array( $booking ) || empty( $pending['token'] ) || empty( $pending['email'] ) || (int) ( $pending['expires'] ?? 0 ) < time() || 'book' !== ( $booking['kind'] ?? '' ) || empty( $booking['token'] ) || ! hash_equals( (string) $pending['token'], (string) $booking['token'] ) || (int) ( $booking['at'] ?? 0 ) + NAFCORP_APPT_CONFIRM_TTL < time() || 0 !== strcasecmp( (string) $pending['email'], (string) ( $data['email'] ?? '' ) ) ) {
                delete_transient( $key );
                return new WP_Error( 'expired', __( 'This booking card has expired. Please start the booking again.', 'plug-chatbot' ) );
            }
        }
        $code = preg_replace( '/\D/', '', (string) $code );
        $expected_hash = 'booking' === $purpose
            ? nafcorp_appt_code_hash( $code, (string) $pending['email'], 'booking', (string) $pending['token'] )
            : nafcorp_appt_code_hash( $code, (string) $pending['email'] );
        if ( 6 !== strlen( $code ) || ! hash_equals( (string) $pending['hash'], $expected_hash ) ) {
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
        if ( 'booking' === $purpose ) {
            nafcorp_state_set(
                'nafcorp_appt_booking_code_ok',
                array(
                    'email'   => (string) $pending['email'],
                    'token'   => (string) $pending['token'],
                    'expires' => time() + NAFCORP_APPT_CONFIRM_TTL,
                )
            );
            nafcorp_appt_remember_verified_email( (string) $pending['email'] );
            return array( 'booking_token' => (string) $pending['token'] );
        }
        nafcorp_appt_remember_verified_email( (string) $pending['email'] );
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
        $code    = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        $purpose = isset( $_POST['purpose'] ) && 'booking' === sanitize_key( wp_unslash( $_POST['purpose'] ) ) ? 'booking' : '';
        $result  = nafcorp_appt_check_code( $code, $purpose );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        if ( 'booking' === $purpose ) {
            if ( empty( $result['booking_token'] ) ) {
                wp_send_json_error( array( 'error' => __( 'The booking could not be verified. Please start again.', 'plug-chatbot' ), 'code' => 'expired' ), 400 );
            }
            $booking = nafcorp_appt_confirm( (string) $result['booking_token'] );
            if ( is_wp_error( $booking ) ) {
                wp_send_json_error( array( 'error' => $booking->get_error_message(), 'code' => $booking->get_error_code(), 'terminal' => true ), 409 );
            }
            wp_send_json_success( $booking );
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
     * The free time and staff member the visitor tapped in the chat, or 0.
     *
     * @return int
     */
    function nafcorp_appt_pick_from_request() {
        $pick = isset( $_POST['appt_pick'] ) ? sanitize_text_field( wp_unslash( $_POST['appt_pick'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the chat handler.
        if ( isset( $_POST['appt_pick'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the chat handler.
            nafcorp_state_set( 'nafcorp_appt_selected_staff', '' );
        }
        $parts = explode( '|', $pick, 2 );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:00Z$/', $parts[0] ) ) {
            return 0;
        }
        $ts = strtotime( substr( $parts[0], 0, 10 ) . ' ' . substr( $parts[0], 11, 8 ) . ' UTC' );
        if ( ! $ts || $ts <= time() ) {
            return 0;
        }
        $ctx = nafcorp_appt_chat_context();
        $a   = $ctx['a'];
        if ( $a['staff'] ) {
            $staff_id = sanitize_key( (string) ( $parts[1] ?? '' ) );
            $person   = nafcorp_appt_staff_by_id( $a, $staff_id );
            $service  = (string) nafcorp_state_get( 'nafcorp_appt_last_service', '' );
            if ( ! $person || empty( $person['active'] ) || ! nafcorp_appt_slot_free( $a, (string) $ctx['template'], (int) $ts, nafcorp_appt_duration( $a, $service ), array( 'staff' => $staff_id ) ) ) {
                return 0;
            }
            nafcorp_state_set( 'nafcorp_appt_selected_staff', $staff_id );
        }
        return (int) $ts;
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
        if ( nafcorp_appt_active_staff( $a ) ) {
            $names   = wp_list_pluck( nafcorp_appt_active_staff( $a ), 'name' );
            $lines[] = '- Active staff: ' . implode( ', ', $names ) . '. The visitor chooses a staff member and then a time from the booking buttons. Only book or reschedule with the staff member attached to the visitor\'s tapped time; never choose a different person yourself.';
        }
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
            $person = nafcorp_appt_staff_by_id( $a, (string) nafcorp_state_get( 'nafcorp_appt_selected_staff', '' ) );
            $lines[] = '- The visitor just tapped the free time ' . nafcorp_appt_when_label( $pick, $a ) . ( $person ? ' with ' . $person['name'] : '' ) . ' (date ' . wp_date( 'Y-m-d', $pick, $tz ) . ', time ' . wp_date( 'H:i', $pick, $tz ) . ')' . ( '' !== $last ? ' for ' . $last : '' ) . '. Use exactly this date and time' . ( $person ? ' and staff member' : '' ) . '.';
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
            'staff'   => (string) ( $row['staff_name'] ?? '' ),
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
            $selected_staff_id = sanitize_key( (string) nafcorp_state_get( 'nafcorp_appt_selected_staff', '' ) );
            $selected_staff    = nafcorp_appt_staff_by_id( $a, $selected_staff_id );
            if ( ! $selected_staff || empty( $selected_staff['active'] ) ) {
                $selected_staff_id = '';
                $selected_staff    = null;
            }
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
                    'staff'    => $selected_staff_id,
                    'per_day'  => max( 12, count( nafcorp_appt_active_staff( $a ) ) ),
                )
            );
            $staff_options = array();
            foreach ( nafcorp_appt_active_staff( $a ) as $person ) {
                $staff_options[] = array(
                    'id'   => $person['id'],
                    'name' => $person['name'],
                );
            }
            $extras['appt_slots'] = array(
                'service'        => $service,
                'zone'           => $zone,
                'staff'          => $staff_options,
                'selected_staff' => $selected_staff_id,
                'days'           => array_map(
                    static function ( $day ) {
                        return array(
                            'date'  => $day['date'],
                            'label' => $day['label'],
                            'times' => array_map(
                                static function ( $t ) {
                                    return array(
                                        'start' => $t['start'],
                                        'label' => $t['label'],
                                        'staff' => $t['staff'],
                                    );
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
                $times = array();
                foreach ( $day['times'] as $time ) {
                    $names = array();
                    foreach ( $time['staff'] as $staff_id ) {
                        $person = nafcorp_appt_staff_by_id( $a, $staff_id );
                        if ( $person ) {
                            $names[] = $person['name'];
                        }
                    }
                    $times[] = $time['time'] . ( $names ? ' (' . implode( ', ', $names ) . ')' : '' );
                }
                $for_ai[] = array(
                    'date'  => $day['date'],
                    'day'   => $day['label'],
                    'times' => $times,
                );
            }
            return array(
                'time_zone'        => $a['timezone'],
                'service'          => $service,
                'duration_minutes' => $minutes,
                'days'             => $for_ai,
                'booking_needs'    => $a['ask_phone'] ? 'name, email and phone' : 'name and email',
                'staff_available'  => wp_list_pluck( $staff_options, 'name' ),
                'note'             => $staff_options ? 'The visitor must choose a staff member, then tap one of that person\'s free-time buttons. Do not list times; point them to the buttons.' : 'The times are shown as buttons. Do not list them; ask the visitor to tap one.',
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
            $staff_id   = '';
            $staff_name = '';
            if ( $a['staff'] ) {
                $staff_id = sanitize_key( (string) nafcorp_state_get( 'nafcorp_appt_selected_staff', '' ) );
                $person   = nafcorp_appt_staff_by_id( $a, $staff_id );
                if ( ! $person || empty( $person['active'] ) ) {
                    return array( 'error' => 'Ask the visitor to choose a staff member and tap one of the available time buttons before booking.' );
                }
                $staff_name = $person['name'];
            }
            $minutes = nafcorp_appt_duration( $a, $service );
            if ( ! $start || ! nafcorp_appt_slot_free( $a, (string) $ctx['template'], $start, $minutes, array( 'staff' => $staff_id ) ) ) {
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
                    'staff_id'   => $staff_id,
                    'staff_name' => $staff_name,
                ),
                __( 'Book this appointment?', 'plug-chatbot' ),
                array(
                    array( __( 'When', 'plug-chatbot' ), nafcorp_appt_when_label( $start, $a ) . ' (' . $zone . ')' ),
                    array( __( 'Service', 'plug-chatbot' ), $service ),
                    array( __( 'Staff member', 'plug-chatbot' ), $staff_name ),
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
            $staff_id   = sanitize_key( (string) nafcorp_state_get( 'nafcorp_appt_selected_staff', '' ) );
            $staff_id   = '' !== $staff_id ? $staff_id : (string) $row['staff_id'];
            $person     = nafcorp_appt_staff_by_id( $a, $staff_id );
            $staff_name = $person ? $person['name'] : (string) $row['staff_name'];
            if ( $a['staff'] && '' === $staff_id ) {
                return array( 'error' => 'Ask the visitor to choose a staff member and tap one of the available time buttons before rescheduling.' );
            }
            if ( $a['staff'] && ( ! $person || empty( $person['active'] ) ) ) {
                return array( 'error' => 'That staff member is no longer available. Ask the visitor to choose an active staff member and tap a free time.' );
            }
            if ( ! $start || ! nafcorp_appt_slot_free( $a, (string) $ctx['template'], $start, (int) $row['minutes'], array( 'exclude' => (int) $row['id'], 'staff' => $a['staff'] ? $staff_id : '' ) ) ) {
                return array( 'error' => 'That time is not free. Call check_appointment_times and let the visitor pick another time.' );
            }
            $extras['appt_confirm'] = nafcorp_appt_propose(
                $ctx,
                'move',
                array(
                    'id'         => (int) $row['id'],
                    'start'      => $start,
                    'staff_id'   => $staff_id,
                    'staff_name' => $staff_name,
                ),
                __( 'Move this appointment?', 'plug-chatbot' ),
                array(
                    array( __( 'From', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ) ),
                    array( __( 'To', 'plug-chatbot' ), nafcorp_appt_when_label( $start, $a ) . ' (' . $zone . ')' ),
                    array( __( 'Service', 'plug-chatbot' ), (string) $row['service'] ),
                    array( __( 'Staff member', 'plug-chatbot' ), $staff_name ),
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
     * @param string $op    confirm | dismiss | resend.
     * @return array|WP_Error message + appointment card.
     */
    function nafcorp_appt_confirm( $token, $op = 'confirm' ) {
        $pending = nafcorp_state_get( 'nafcorp_appt_pending', array() );
        if ( ! is_array( $pending ) || empty( $pending['token'] ) || ! hash_equals( (string) $pending['token'], (string) $token ) ) {
            return new WP_Error( 'expired', __( 'This card is no longer valid. Please ask again in the chat.', 'plug-chatbot' ) );
        }
        $log_kind = array(
            'book'   => 'book',
            'cancel' => 'cancel',
            'move'   => 'reschedule',
        )[ (string) ( $pending['kind'] ?? '' ) ] ?? 'book';

        if ( 'resend' === $op ) {
            if ( 'book' !== ( $pending['kind'] ?? '' ) || ! empty( $pending['test'] ) ) {
                return new WP_Error( 'invalid', __( 'A booking verification code cannot be resent for this card.', 'plug-chatbot' ) );
            }
            if ( time() - (int) ( $pending['at'] ?? 0 ) > NAFCORP_APPT_CONFIRM_TTL ) {
                nafcorp_state_set( 'nafcorp_appt_pending', array() );
                nafcorp_state_set( 'nafcorp_appt_booking_code_ok', array() );
                delete_transient( nafcorp_appt_code_key( 'booking' ) );
                return new WP_Error( 'expired', __( 'This card has expired. Please start the booking again.', 'plug-chatbot' ) );
            }
            return nafcorp_appt_send_booking_code( $pending );
        }

        if ( 'confirm' !== $op ) {
            nafcorp_state_set( 'nafcorp_appt_pending', array() );
            nafcorp_state_set( 'nafcorp_appt_booking_code_ok', array() );
            if ( 'book' === ( $pending['kind'] ?? '' ) ) {
                delete_transient( nafcorp_appt_code_key( 'booking' ) );
            }
            if ( function_exists( 'nafcorp_action_log_add' ) && empty( $pending['test'] ) ) {
                nafcorp_action_log_add( $log_kind, 'cancelled' );
            }
            return array(
                'message'     => __( 'OK, nothing was changed.', 'plug-chatbot' ),
                'appointment' => null,
            );
        }
        if ( ! empty( $pending['test'] ) ) {
            nafcorp_state_set( 'nafcorp_appt_pending', array() );
            nafcorp_state_set( 'nafcorp_appt_booking_code_ok', array() );
            return new WP_Error( 'test', __( 'Test chat: nothing is booked.', 'plug-chatbot' ) );
        }
        if ( time() - (int) ( $pending['at'] ?? 0 ) > NAFCORP_APPT_CONFIRM_TTL ) {
            nafcorp_state_set( 'nafcorp_appt_pending', array() );
            nafcorp_state_set( 'nafcorp_appt_booking_code_ok', array() );
            delete_transient( nafcorp_appt_code_key( 'booking' ) );
            return new WP_Error( 'expired', __( 'This card has expired. Please ask again in the chat.', 'plug-chatbot' ) );
        }

        $template = (string) $pending['template'];
        $a        = nafcorp_appt_settings( $template );
        $data     = (array) $pending['data'];

        if ( 'book' === $pending['kind'] ) {
            $email       = strtolower( sanitize_email( (string) ( $data['email'] ?? '' ) ) );
            $code_proof  = nafcorp_state_get( 'nafcorp_appt_booking_code_ok', array() );
            $verified    = is_array( $code_proof )
                && 0 === strcasecmp( (string) ( $code_proof['email'] ?? '' ), $email )
                && hash_equals( (string) $pending['token'], (string) ( $code_proof['token'] ?? '' ) )
                && (int) ( $code_proof['expires'] ?? 0 ) >= time();
            $verified    = $verified || nafcorp_appt_booking_email_verified( $email );
            if ( is_email( $email ) && ! $verified ) {
                $sent = nafcorp_appt_send_booking_code( $pending );
                if ( is_wp_error( $sent ) ) {
                    return $sent;
                }
                $sent['appointment'] = null;
                return $sent;
            }
        }

        nafcorp_state_set( 'nafcorp_appt_pending', array() ); // One use only.
        nafcorp_state_set( 'nafcorp_appt_booking_code_ok', array() );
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
                    'staff_id'        => (string) ( $data['staff_id'] ?? '' ),
                )
            );
            if ( is_wp_error( $id ) ) {
                return $id;
            }
            nafcorp_appt_remember_browser();
            nafcorp_state_set( 'nafcorp_appt_selected_staff', '' );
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
                $done = nafcorp_appt_move(
                    (int) $row['id'],
                    (int) ( $data['start'] ?? 0 ),
                    'visitor',
                    array( 'staff_id' => (string) ( $data['staff_id'] ?? $row['staff_id'] ) )
                );
                if ( ! is_wp_error( $done ) ) {
                    nafcorp_state_set( 'nafcorp_appt_selected_staff', '' );
                }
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
     * Widget: the visitor confirmed, dismissed or requested another code.
     */
    function nafcorp_appt_ajax_confirm() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_counters_allow( array( array( 'appt_confirm|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $asked = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
        $op    = in_array( $asked, array( 'dismiss', 'resend' ), true ) ? $asked : 'confirm';
        $result = nafcorp_appt_confirm( $token, $op );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_appt_confirm', 'nafcorp_appt_ajax_confirm' );
add_action( 'wp_ajax_nopriv_nafcorp_appt_confirm', 'nafcorp_appt_ajax_confirm' );
