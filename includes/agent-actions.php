<?php
/**
 * Agent actions in the chat (AI Builder > Actions > Agent actions):
 *
 * - Support ticket with Confirm: when a visitor reports a problem, the
 *   chatbot shows the ticket details in a card. The ticket opens on the
 *   Tickets page only after the visitor presses Confirm.
 * - Customer look-up (HubSpot): the visitor gives their email, a 6-digit
 *   code is emailed to it, and after the code is typed into the chat the
 *   visitor sees a short card from their own HubSpot contact. HubSpot is
 *   asked only after the code is right. The code never goes to the AI.
 * - Action history: every action (tickets, look-ups, bookings) is kept for
 *   90 days and shown in Conversations and in the AI Builder.
 *
 * Both actions are off by default and work in the website chat only.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_ACTION_CODE_TTL' ) ) {
    define( 'NAFCORP_ACTION_CODE_TTL', 10 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'NAFCORP_ACTION_CONFIRM_TTL' ) ) {
    define( 'NAFCORP_ACTION_CONFIRM_TTL', 30 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'NAFCORP_ACTION_LOG_DAYS' ) ) {
    define( 'NAFCORP_ACTION_LOG_DAYS', 90 );
}

/* ------------------------------------------------------------------ context + tools */

if ( ! function_exists( 'nafcorp_actions_ctx' ) ) {
    /**
     * Which actions can run in this chat.
     *
     * @param array|null $settings Chatbot settings.
     * @return array{ticket: bool, lookup: bool, ready: bool}
     */
    function nafcorp_actions_ctx( $settings = null ) {
        $settings = is_array( $settings ) ? $settings : get_option( 'nafcorp_ai_intake_settings', array() );
        $channel  = function_exists( 'nafcorp_current_channel' ) ? (string) nafcorp_current_channel() : '';
        $website  = ! ( function_exists( 'nafcorp_meta_channels' ) && isset( nafcorp_meta_channels()[ $channel ] ) );
        $saving   = ! function_exists( 'nafcorp_saving_conversations' ) || nafcorp_saving_conversations();
        $ticket   = $website && $saving && (bool) nafcorp_setting( $settings, 'action_ticket' );
        $lookup   = $website && (bool) nafcorp_setting( $settings, 'action_lookup' ) && function_exists( 'nafcorp_hubspot_connected' ) && nafcorp_hubspot_connected();
        return array(
            'ticket' => $ticket,
            'lookup' => $lookup,
            'ready'  => $ticket || $lookup,
        );
    }
}

if ( ! function_exists( 'nafcorp_actions_tool_limits' ) ) {
    /**
     * Tool => uses per visitor per hour.
     */
    function nafcorp_actions_tool_limits() {
        return array(
            'create_support_ticket' => 10,
            'lookup_customer'       => 10,
        );
    }
}

if ( ! function_exists( 'nafcorp_actions_is_tool' ) ) {
    function nafcorp_actions_is_tool( $name ) {
        return isset( nafcorp_actions_tool_limits()[ (string) $name ] );
    }
}

if ( ! function_exists( 'nafcorp_actions_tools' ) ) {
    /**
     * Function tools for the AI.
     *
     * @param array $ctx From nafcorp_actions_ctx().
     * @return array
     */
    function nafcorp_actions_tools( $ctx ) {
        $str   = array( 'type' => 'string' );
        $tools = array();
        if ( ! empty( $ctx['ticket'] ) ) {
            $tools[] = array(
                'type'        => 'function',
                'name'        => 'create_support_ticket',
                'description' => 'Ask the visitor to confirm a support ticket for a problem you cannot solve in the chat. Shows a card with the details and Confirm / Cancel; the ticket is created only when the visitor presses Confirm. Ask for their name and email first.',
                'strict'      => true,
                'parameters'  => array(
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => array(
                        'subject' => $str + array( 'description' => 'A short title of the problem, up to 80 characters.' ),
                        'details' => $str + array( 'description' => 'What happened, in the visitor\'s words, with order numbers or dates they gave.' ),
                        'name'    => $str,
                        'email'   => $str,
                        'phone'   => array( 'type' => array( 'string', 'null' ) ),
                    ),
                    'required'             => array( 'subject', 'details', 'name', 'email', 'phone' ),
                ),
            );
        }
        if ( ! empty( $ctx['lookup'] ) ) {
            $tools[] = array(
                'type'        => 'function',
                'name'        => 'lookup_customer',
                'description' => 'Show the visitor their own customer record (status with the business). Call it when the visitor asks about their account, enquiry or status with the business and gives their email address. A code is emailed to them first; the record shows only after they type the code into the box in the chat.',
                'strict'      => true,
                'parameters'  => array(
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => array( 'email' => $str ),
                    'required'             => array( 'email' ),
                ),
            );
        }
        return $tools;
    }
}

if ( ! function_exists( 'nafcorp_actions_prompt' ) ) {
    /**
     * Instruction lines for the actions that are on.
     *
     * @param array $ctx From nafcorp_actions_ctx().
     * @return string
     */
    function nafcorp_actions_prompt( $ctx ) {
        $lines = array();
        if ( ! empty( $ctx['ticket'] ) ) {
            $lines[] = 'SUPPORT TICKETS: When the visitor reports a problem you cannot solve (something broken, wrong, missing or a complaint), offer a support ticket. Ask for their name and email if you do not have them, then call create_support_ticket. Nothing is created until the visitor presses Confirm on the card, so never say the ticket is created.';
        }
        if ( ! empty( $ctx['lookup'] ) ) {
            $lines[] = 'CUSTOMER RECORD: When the visitor asks about their account or status with the business, ask for their email and call lookup_customer. Never ask for or repeat the code from the email: the visitor types it into the box in the chat. Never make up account details.';
        }
        return implode( "\n", $lines );
    }
}

if ( ! function_exists( 'nafcorp_actions_run_tool' ) ) {
    /**
     * Run one action tool. Cards for the widget go in $extras.
     *
     * @param string $name   Tool.
     * @param array  $args   Arguments.
     * @param array  $ctx    From nafcorp_actions_ctx().
     * @param array  $extras Reply extras (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_actions_run_tool( $name, $args, $ctx, &$extras ) {
        $limits = nafcorp_actions_tool_limits();
        $args   = is_array( $args ) ? $args : array();
        if ( ! isset( $limits[ $name ] ) ) {
            return array( 'error' => 'Unknown tool.' );
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'action|' . $name . '|' . nafcorp_get_client_state_id(), $limits[ $name ] ) ), HOUR_IN_SECONDS ) ) {
            return array( 'error' => 'Too many requests right now. Ask the visitor to try again later.' );
        }
        if ( 'create_support_ticket' === $name ) {
            return empty( $ctx['ticket'] ) ? array( 'error' => 'Support tickets are not available.' ) : nafcorp_action_ticket_propose( $args, $extras );
        }
        return empty( $ctx['lookup'] ) ? array( 'error' => 'Customer look-up is not available.' ) : nafcorp_action_lookup_start( $args, $extras );
    }
}

/* ------------------------------------------------------------------ support ticket */

if ( ! function_exists( 'nafcorp_action_ticket_input' ) ) {
    /**
     * Ticket fields from the AI's arguments, checked like the widget form.
     *
     * @param array $args Tool arguments.
     * @return array|WP_Error
     */
    function nafcorp_action_ticket_input( $args ) {
        $subject = nafcorp_cut( trim( sanitize_text_field( (string) ( $args['subject'] ?? '' ) ) ), 80 );
        $details = trim( sanitize_textarea_field( (string) ( $args['details'] ?? '' ) ) );
        $message = '' !== $subject ? $subject . ( '' !== $details ? "\n\n" . $details : '' ) : $details;
        $in      = array(
            'kind'    => 'message',
            'name'    => (string) ( $args['name'] ?? '' ),
            'email'   => (string) ( $args['email'] ?? '' ),
            'phone'   => (string) ( $args['phone'] ?? '' ),
            'message' => $message,
            'consent' => '1', // Pressing Confirm on the card is the consent.
        );
        $t = nafcorp_ticket_clean_input( $in );
        if ( is_wp_error( $t ) ) {
            return $t;
        }
        $t['subject'] = $subject;
        $t['details'] = $details;
        return $t;
    }
}

if ( ! function_exists( 'nafcorp_action_ticket_propose' ) ) {
    /**
     * Show the ticket card with Confirm and Cancel.
     *
     * @param array $args   Tool arguments.
     * @param array $extras Reply extras (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_action_ticket_propose( $args, &$extras ) {
        $t = nafcorp_action_ticket_input( $args );
        if ( is_wp_error( $t ) ) {
            return array( 'error' => 'Not ready: ' . $t->get_error_message() . ' Ask the visitor for it, then call create_support_ticket again.' );
        }
        $test  = function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground();
        $token = wp_generate_password( 24, false, false );
        $settings   = get_option( 'nafcorp_ai_intake_settings', array() );
        $destination = nafcorp_sanitize_allowed_key(
            nafcorp_setting( $settings, 'action_ticket_destination' ),
            array( 'builtin', 'hubspot' ),
            'builtin'
        );
        nafcorp_state_set(
            'nafcorp_action_pending',
            array(
                'token' => $token,
                'kind'  => 'ticket',
                'data'  => $t,
                'destination' => $destination,
                'test'  => $test,
                'at'    => time(),
            )
        );
        $rows = array(
            array( __( 'Problem', 'plug-chatbot' ), '' !== $t['subject'] ? $t['subject'] : nafcorp_cut( $t['details'], 80 ) ),
            array( __( 'Details', 'plug-chatbot' ), '' !== $t['subject'] ? nafcorp_cut( $t['details'], 400 ) : '' ),
            array( __( 'Name', 'plug-chatbot' ), $t['name'] ),
            array( __( 'Email', 'plug-chatbot' ), $t['email'] ),
            array( __( 'Phone', 'plug-chatbot' ), $t['phone'] ),
        );
        if ( 'hubspot' === $destination ) {
            $rows[] = array( __( 'Also send to', 'plug-chatbot' ), 'HubSpot' );
        }
        $extras['action_confirm'] = array(
            'token'    => $token,
            'endpoint' => 'nafcorp_action_confirm',
            'title'    => __( 'Create this support ticket?', 'plug-chatbot' ),
            'rows'     => array_values(
                array_filter(
                    $rows,
                    static function ( $row ) {
                        return '' !== (string) $row[1];
                    }
                )
            ),
            'confirm'  => __( 'Create ticket', 'plug-chatbot' ),
            'test'     => $test,
        );
        return array(
            'card_shown' => true,
            'note'       => 'A card with the ticket details and Confirm / Cancel is shown. In one short sentence, ask the visitor to check the details and press Confirm. Do not say the ticket is created.',
        );
    }
}

if ( ! function_exists( 'nafcorp_action_confirm' ) ) {
    /**
     * The visitor pressed Confirm or Cancel on the ticket card.
     *
     * @param string $token From the card.
     * @param string $op    confirm | dismiss.
     * @return array|WP_Error message.
     */
    function nafcorp_action_confirm( $token, $op = 'confirm' ) {
        $pending = nafcorp_state_get( 'nafcorp_action_pending', array() );
        if ( ! is_array( $pending ) || empty( $pending['token'] ) || ! hash_equals( (string) $pending['token'], (string) $token ) ) {
            return new WP_Error( 'expired', __( 'This card is no longer valid. Please ask again in the chat.', 'plug-chatbot' ) );
        }
        nafcorp_state_set( 'nafcorp_action_pending', array() ); // One use only.
        $data = (array) ( $pending['data'] ?? array() );
        if ( 'confirm' !== $op ) {
            nafcorp_action_log_add( 'ticket', 'cancelled', (string) ( $data['subject'] ?? '' ) );
            $message = __( 'OK, no ticket was created.', 'plug-chatbot' );
            nafcorp_chat_history_add( 'assistant', $message );
            return array( 'message' => $message );
        }
        if ( ! empty( $pending['test'] ) ) {
            return new WP_Error( 'test', __( 'Test chat: no ticket is created.', 'plug-chatbot' ) );
        }
        if ( time() - (int) ( $pending['at'] ?? 0 ) > NAFCORP_ACTION_CONFIRM_TTL ) {
            return new WP_Error( 'expired', __( 'This card has expired. Please ask again in the chat.', 'plug-chatbot' ) );
        }
        if ( ! nafcorp_actions_ctx()['ticket'] ) {
            return new WP_Error( 'off', __( 'This is not available right now.', 'plug-chatbot' ) );
        }
        $destination = nafcorp_sanitize_allowed_key( $pending['destination'] ?? 'builtin', array( 'builtin', 'hubspot' ), 'builtin' );
        $result = nafcorp_ticket_create(
            array_merge( $data, array( 'consent' => '1' ) ),
            array(
                'ai'                  => true,
                'send_to_hubspot'     => 'hubspot' === $destination,
            )
        );
        if ( is_wp_error( $result ) ) {
            nafcorp_action_log_add( 'ticket', 'failed', (string) ( $data['subject'] ?? '' ) );
            return $result;
        }
        nafcorp_action_log_add( 'ticket', 'done', (string) ( $data['subject'] ?? '' ), (int) $result['conversation'] );
        if ( 'queued' === ( $result['hubspot_sync'] ?? '' ) ) {
            $message = __( 'Your ticket is saved in WordPress and will also be sent to HubSpot. Our team will reply by email.', 'plug-chatbot' );
        } elseif ( 'failed' === ( $result['hubspot_sync'] ?? '' ) ) {
            $message = __( 'Your ticket is saved in WordPress, but could not be queued for HubSpot. Our team still has the ticket and will reply by email.', 'plug-chatbot' );
        } else {
            $message = __( 'Your ticket is created. Our team will reply by email.', 'plug-chatbot' );
        }
        nafcorp_chat_history_add( 'assistant', $message );
        return array( 'message' => $message );
    }
}

if ( ! function_exists( 'nafcorp_action_ajax_confirm' ) ) {
    function nafcorp_action_ajax_confirm() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_counters_allow( array( array( 'action_confirm|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $token  = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $op     = isset( $_POST['op'] ) && 'dismiss' === sanitize_key( wp_unslash( $_POST['op'] ) ) ? 'dismiss' : 'confirm';
        $result = nafcorp_action_confirm( $token, $op );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_action_confirm', 'nafcorp_action_ajax_confirm' );
add_action( 'wp_ajax_nopriv_nafcorp_action_confirm', 'nafcorp_action_ajax_confirm' );

/* ------------------------------------------------------------------ customer look-up */

if ( ! function_exists( 'nafcorp_lookup_code_key' ) ) {
    function nafcorp_lookup_code_key() {
        return 'nafcorp_lkcode_' . md5( nafcorp_get_client_state_id() );
    }
}

if ( ! function_exists( 'nafcorp_lookup_code_hash' ) ) {
    function nafcorp_lookup_code_hash( $code, $email ) {
        return hash_hmac( 'sha256', strtolower( (string) $email ) . '|' . (string) $code, wp_salt( 'nonce' ) );
    }
}

if ( ! function_exists( 'nafcorp_lookup_verified' ) ) {
    /**
     * The email this chat proved with a code, or ''.
     */
    function nafcorp_lookup_verified() {
        return (string) nafcorp_state_get( 'nafcorp_lookup_ok', '' );
    }
}

if ( ! function_exists( 'nafcorp_action_lookup_start' ) ) {
    /**
     * lookup_customer: email a code (or show the card when this email is
     * already proved in this chat).
     *
     * @param array $args   email.
     * @param array $extras Reply extras (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_action_lookup_start( $args, &$extras ) {
        $email = sanitize_email( (string) ( $args['email'] ?? '' ) );
        if ( ! is_email( $email ) ) {
            return array( 'note' => 'Ask the visitor for the email address they use with the business.' );
        }
        if ( 0 === strcasecmp( nafcorp_lookup_verified(), $email ) ) {
            $found = nafcorp_lookup_show( $email );
            if ( ! empty( $found['customer'] ) ) {
                $extras['customer'] = $found['customer'];
                return array( 'shown' => true, 'note' => 'The visitor\'s record is shown in a card. Say in one short sentence that the details are in the card; do not repeat them.' );
            }
            return array( 'note' => $found['message'] );
        }
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            $extras['lookup_code'] = array( 'test' => true );
            return array( 'note' => 'Test chat: no code email is sent. Tell the visitor a code would be emailed to them.' );
        }
        if ( ! nafcorp_rate_counters_allow(
            array(
                array( 'lkcode|s|' . nafcorp_get_client_state_id(), 3 ),
                array( 'lkcode|ip|' . nafcorp_get_rate_limit_ip(), 5 ),
            ),
            HOUR_IN_SECONDS
        ) ) {
            return array( 'error' => 'Too many code requests. Ask the visitor to try again in an hour.' );
        }
        $code = (string) wp_rand( 100000, 999999 );
        set_transient(
            nafcorp_lookup_code_key(),
            array(
                'email'   => $email,
                'hash'    => nafcorp_lookup_code_hash( $code, $email ),
                'tries'   => 0,
                'expires' => time() + NAFCORP_ACTION_CODE_TTL,
            ),
            NAFCORP_ACTION_CODE_TTL
        );
        $site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: %s: site name. */
        $subject = sprintf( __( 'Your code for %s', 'plug-chatbot' ), $site );
        $body    = sprintf(
            /* translators: 1: the 6-digit code, 2: minutes. */
            __( "Your code is: %1\$s\n\nType it into the chat to see your details. It works for %2\$d minutes.\n\nIf you did not ask for it, you can ignore this email.", 'plug-chatbot' ),
            $code,
            (int) ( NAFCORP_ACTION_CODE_TTL / MINUTE_IN_SECONDS )
        );
        wp_mail( $email, $subject, $body );
        nafcorp_action_log_add( 'lookup', 'code_sent' );
        $extras['lookup_code'] = array( 'ask' => true );
        return array(
            'code_sent' => true,
            'note'      => 'A 6-digit code was emailed to the visitor. Tell them to type it into the box shown in the chat. Do not ask for the code in your message.',
        );
    }
}

if ( ! function_exists( 'nafcorp_lookup_stage_labels' ) ) {
    /**
     * HubSpot lifecycle stages in plain words.
     */
    function nafcorp_lookup_stage_labels() {
        return array(
            'subscriber'             => __( 'Subscriber', 'plug-chatbot' ),
            'lead'                   => __( 'New enquiry', 'plug-chatbot' ),
            'marketingqualifiedlead' => __( 'Enquiry received', 'plug-chatbot' ),
            'salesqualifiedlead'     => __( 'Being followed up', 'plug-chatbot' ),
            'opportunity'            => __( 'Offer in progress', 'plug-chatbot' ),
            'customer'               => __( 'Customer', 'plug-chatbot' ),
            'evangelist'             => __( 'Customer', 'plug-chatbot' ),
            'other'                  => __( 'Contact', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_lookup_hubspot' ) ) {
    /**
     * The visitor's HubSpot contact as a small card (no phone, address or
     * notes), null when there is none.
     *
     * @param string $email Proved email.
     * @return array|null|WP_Error
     */
    function nafcorp_lookup_hubspot( $email ) {
        $props = 'firstname,lastname,lifecyclestage,createdate,notes_last_contacted';
        $res   = nafcorp_hubspot_request( 'GET', '/crm/v3/objects/contacts/' . rawurlencode( $email ) . '?idProperty=email&properties=' . $props );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        if ( 404 === $res['code'] ) {
            return null;
        }
        if ( 200 !== $res['code'] ) {
            return new WP_Error( 'hubspot', 'HubSpot ' . $res['code'] );
        }
        $p      = (array) ( $res['body']['properties'] ?? array() );
        $stages = nafcorp_lookup_stage_labels();
        $stage  = sanitize_key( (string) ( $p['lifecyclestage'] ?? '' ) );
        $date   = static function ( $value ) {
            $ts = '' !== (string) $value ? strtotime( (string) $value ) : false;
            return $ts ? wp_date( get_option( 'date_format', 'j F Y' ), $ts ) : '';
        };
        $rows = array_values(
            array_filter(
                array(
                    array( __( 'Name', 'plug-chatbot' ), trim( sanitize_text_field( (string) ( $p['firstname'] ?? '' ) ) . ' ' . sanitize_text_field( (string) ( $p['lastname'] ?? '' ) ) ) ),
                    array( __( 'Status', 'plug-chatbot' ), $stages[ $stage ] ?? ( '' !== $stage ? __( 'Contact', 'plug-chatbot' ) : '' ) ),
                    array( __( 'With us since', 'plug-chatbot' ), $date( $p['createdate'] ?? '' ) ),
                    array( __( 'Last contact', 'plug-chatbot' ), $date( $p['notes_last_contacted'] ?? '' ) ),
                ),
                static function ( $row ) {
                    return '' !== $row[1];
                }
            )
        );
        return array(
            'title' => __( 'Your details', 'plug-chatbot' ),
            'rows'  => $rows,
        );
    }
}

if ( ! function_exists( 'nafcorp_lookup_show' ) ) {
    /**
     * Look up a proved email and log it.
     *
     * @param string $email Proved email.
     * @return array message + customer card (or null).
     */
    function nafcorp_lookup_show( $email ) {
        $card = nafcorp_lookup_hubspot( $email );
        if ( is_wp_error( $card ) ) {
            nafcorp_action_log_add( 'lookup', 'failed' );
            return array( 'message' => __( 'Your details could not be loaded right now. Please try again later.', 'plug-chatbot' ), 'customer' => null );
        }
        if ( null === $card ) {
            nafcorp_action_log_add( 'lookup', 'not_found' );
            return array( 'message' => __( 'We could not find any details for this email address.', 'plug-chatbot' ), 'customer' => null );
        }
        nafcorp_action_log_add( 'lookup', 'done' );
        return array( 'message' => __( 'Here are your details.', 'plug-chatbot' ), 'customer' => $card );
    }
}

if ( ! function_exists( 'nafcorp_lookup_check_code' ) ) {
    /**
     * Check a code typed in the chat, then look the visitor up.
     *
     * @param string $code Typed code.
     * @return array|WP_Error message + customer card.
     */
    function nafcorp_lookup_check_code( $code ) {
        $key     = nafcorp_lookup_code_key();
        $pending = get_transient( $key );
        if ( ! is_array( $pending ) || empty( $pending['hash'] ) ) {
            return new WP_Error( 'expired', __( 'This code has run out. Ask again in the chat for a new one.', 'plug-chatbot' ) );
        }
        $code = preg_replace( '/\D/', '', (string) $code );
        if ( 6 !== strlen( $code ) || ! hash_equals( (string) $pending['hash'], nafcorp_lookup_code_hash( $code, (string) $pending['email'] ) ) ) {
            $pending['tries'] = (int) $pending['tries'] + 1;
            if ( $pending['tries'] >= 5 ) {
                delete_transient( $key );
                return new WP_Error( 'locked', __( 'Too many wrong codes. Ask again in the chat for a new one.', 'plug-chatbot' ) );
            }
            set_transient( $key, $pending, max( 1, (int) $pending['expires'] - time() ) );
            return new WP_Error( 'wrong', __( 'That code is not right. Please check the email and try again.', 'plug-chatbot' ) );
        }
        delete_transient( $key );
        nafcorp_state_set( 'nafcorp_lookup_ok', (string) $pending['email'] );
        if ( function_exists( 'nafcorp_appt_remember_verified_email' ) ) {
            nafcorp_appt_remember_verified_email( (string) $pending['email'] );
        }
        return nafcorp_lookup_show( (string) $pending['email'] );
    }
}

if ( ! function_exists( 'nafcorp_lookup_ajax_code' ) ) {
    function nafcorp_lookup_ajax_code() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_actions_ctx()['lookup'] ) {
            wp_send_json_error( array( 'error' => __( 'This is not available right now.', 'plug-chatbot' ) ), 400 );
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'lkcheck|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        $result = nafcorp_lookup_check_code( $code );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        nafcorp_chat_history_add( 'assistant', $result['message'] );
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_lookup_code', 'nafcorp_lookup_ajax_code' );
add_action( 'wp_ajax_nopriv_nafcorp_lookup_code', 'nafcorp_lookup_ajax_code' );

/* ------------------------------------------------------------------ action history */

if ( ! function_exists( 'nafcorp_action_log_add' ) ) {
    /**
     * Keep one action in the history (not for the Playground).
     *
     * @param string   $action          ticket | lookup | book | cancel | reschedule.
     * @param string   $status          done | cancelled | failed | code_sent | not_found.
     * @param string   $detail          Short text (ticket title, booking reference).
     * @param int|null $conversation_id Chat (default: this chat).
     */
    function nafcorp_action_log_add( $action, $status, $detail = '', $conversation_id = null ) {
        global $wpdb;
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return;
        }
        if ( null === $conversation_id ) {
            $conversation_id = function_exists( 'nafcorp_current_conversation_id' ) ? nafcorp_current_conversation_id( false ) : 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $wpdb->insert(
            nafcorp_table( 'action_log' ),
            array(
                'conversation_id' => max( 0, (int) $conversation_id ),
                'action'          => substr( sanitize_key( $action ), 0, 20 ),
                'status'          => substr( sanitize_key( $status ), 0, 12 ),
                'detail'          => nafcorp_cut( sanitize_text_field( (string) $detail ), 120 ),
                'created_at'      => nafcorp_now(),
            ),
            array( '%d', '%s', '%s', '%s', '%s' )
        );
    }
}

if ( ! function_exists( 'nafcorp_action_log_labels' ) ) {
    /**
     * @return array{actions: array<string,string>, statuses: array<string,string>}
     */
    function nafcorp_action_log_labels() {
        return array(
            'actions'  => array(
                'ticket'     => __( 'Support ticket', 'plug-chatbot' ),
                'lookup'     => __( 'Customer look-up', 'plug-chatbot' ),
                'book'       => __( 'Booking', 'plug-chatbot' ),
                'cancel'     => __( 'Booking cancelled', 'plug-chatbot' ),
                'reschedule' => __( 'Booking moved', 'plug-chatbot' ),
            ),
            'statuses' => array(
                'done'      => __( 'Done', 'plug-chatbot' ),
                'cancelled' => __( 'Visitor said no', 'plug-chatbot' ),
                'failed'    => __( 'Failed', 'plug-chatbot' ),
                'code_sent' => __( 'Code emailed', 'plug-chatbot' ),
                'not_found' => __( 'Not found', 'plug-chatbot' ),
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_action_log_rows' ) ) {
    /**
     * Newest actions, of one chat or of all chats.
     *
     * @param int $conversation_id Chat, or 0 for all.
     * @param int $limit           1-50.
     * @return array[]
     */
    function nafcorp_action_log_rows( $conversation_id = 0, $limit = 20 ) {
        global $wpdb;
        $limit = max( 1, min( 50, (int) $limit ) );
        $table = nafcorp_table( 'action_log' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $conversation_id > 0
            ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT %d', $table, (int) $conversation_id, $limit ), ARRAY_A )
            : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, $limit ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (array) $rows;
    }
}

if ( ! function_exists( 'nafcorp_action_log_render' ) ) {
    /**
     * A list of actions.
     *
     * @param array[] $rows      From nafcorp_action_log_rows().
     * @param bool    $with_chat Link each row to its chat.
     */
    function nafcorp_action_log_render( $rows, $with_chat = false ) {
        $labels = nafcorp_action_log_labels();
        $class  = array(
            'done'      => 'is-good',
            'failed'    => 'is-bad',
            'cancelled' => '',
            'code_sent' => 'is-wait',
            'not_found' => '',
        );
        ?>
        <ul class="nafcorp-action-log">
            <?php foreach ( $rows as $row ) : ?>
                <li>
                    <div>
                        <b><?php echo esc_html( $labels['actions'][ $row['action'] ] ?? $row['action'] ); ?></b>
                        <?php if ( '' !== (string) $row['detail'] ) : ?>
                            <span><?php echo esc_html( $row['detail'] ); ?></span>
                        <?php endif; ?>
                        <em>
                            <?php echo esc_html( nafcorp_app_when( $row['created_at'] ) ); ?>
                            <?php if ( $with_chat && (int) $row['conversation_id'] > 0 ) : ?>
                                · <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $row['conversation_id'] ) ) ); ?>"><?php esc_html_e( 'Open chat', 'plug-chatbot' ); ?></a>
                            <?php endif; ?>
                        </em>
                    </div>
                    <span class="nafcorp-action-pill <?php echo esc_attr( $class[ $row['status'] ] ?? '' ); ?>"><?php echo esc_html( $labels['statuses'][ $row['status'] ] ?? $row['status'] ); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_action_log_prune' ) ) {
    /**
     * Daily: actions older than 90 days go.
     */
    function nafcorp_action_log_prune() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 5000', nafcorp_table( 'action_log' ), gmdate( 'Y-m-d H:i:s', time() - NAFCORP_ACTION_LOG_DAYS * DAY_IN_SECONDS ) ) );
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_action_log_prune', 32 );

add_action(
    'nafcorp_conversations_deleted',
    static function ( $ids ) {
        global $wpdb;
        foreach ( array_slice( array_map( 'absint', (array) $ids ), 0, 500 ) as $id ) {
            if ( $id > 0 ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $wpdb->delete( nafcorp_table( 'action_log' ), array( 'conversation_id' => $id ), array( '%d' ) );
            }
        }
    }
);
