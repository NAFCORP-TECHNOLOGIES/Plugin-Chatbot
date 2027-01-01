<?php
/**
 * Ratings outside the website chat:
 * - WhatsApp, Messenger and Instagram: after the team closes the chat, the
 *   customer gets "Reply 1, 2 or 3". Their next message, when it is 1, 2 or 3
 *   (or Bad / Okay / Good), is saved as the rating instead of going to the AI.
 * - Ticket reply emails: links to a small page on this site where the visitor
 *   picks Bad, Okay or Good. Opening the link saves nothing; the button does,
 *   so email link scanners cannot rate a chat.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ channels */

if ( ! function_exists( 'nafcorp_csat_wait_key' ) ) {
    /**
     * Transient name: this customer was asked to rate a chat.
     */
    function nafcorp_csat_wait_key( $channel, $contact ) {
        return 'nafcorp_csat_wait_' . md5( (string) $channel . '|' . (string) $contact );
    }
}

if ( ! function_exists( 'nafcorp_csat_parse_reply' ) ) {
    /**
     * A rating typed as a reply: 1 / 2 / 3, or the word Bad / Okay / Good.
     *
     * @param string $text Message.
     * @return string bad | okay | good, or '' when it is not a rating.
     */
    function nafcorp_csat_parse_reply( $text ) {
        $text = strtolower( trim( wp_strip_all_tags( (string) $text ) ) );
        $text = trim( $text, " \t\n\r\0\x0B.!)" );
        $map  = array(
            '1'    => 'bad',
            '2'    => 'okay',
            '3'    => 'good',
            'bad'  => 'bad',
            'okay' => 'okay',
            'ok'   => 'okay',
            'good' => 'good',
        );
        foreach ( nafcorp_csat_score_labels() as $key => $label ) {
            $map[ function_exists( 'mb_strtolower' ) ? mb_strtolower( $label ) : strtolower( $label ) ] = $key;
        }
        return $map[ $text ] ?? '';
    }
}

if ( ! function_exists( 'nafcorp_csat_ask_on_channel' ) ) {
    /**
     * When the team closes a WhatsApp, Messenger or Instagram chat, ask the
     * customer to rate it (once, when turned on).
     *
     * @param int $conversation_id Conversation.
     */
    function nafcorp_csat_ask_on_channel( $conversation_id ) {
        if ( ! function_exists( 'nafcorp_meta_channels' ) ) {
            return;
        }
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ! nafcorp_csat_asked_on( $settings, 'channels' ) ) {
            return;
        }
        $row     = function_exists( 'nafcorp_inbox_get' ) ? nafcorp_inbox_get( $conversation_id ) : null;
        $channel = $row ? (string) $row['channel'] : '';
        if ( function_exists( 'nafcorp_whatsapp_is_continuation' ) && nafcorp_whatsapp_is_continuation( $row ) ) {
            $channel = 'whatsapp';
        }
        if ( ! $row || ! isset( nafcorp_meta_channels()[ $channel ] ) || '' === (string) $row['channel_contact'] ) {
            return;
        }
        if ( '' !== (string) $row['rating'] || (int) $row['visitor_message_count'] < NAFCORP_CSAT_MIN_MESSAGES || ! nafcorp_meta_connected( $channel ) ) {
            return;
        }
        $text = nafcorp_csat_question( $settings ) . "\n" . __( 'Reply 1 for Bad, 2 for Okay or 3 for Good.', 'plug-chatbot' );
        $sent = nafcorp_meta_send( $channel, (string) $row['channel_contact'], $text, (int) $row['id'] );
        if ( is_wp_error( $sent ) ) {
            /* translators: 1: WhatsApp, Messenger or Instagram, 2: reason. */
            nafcorp_inbox_add_message( (int) $row['id'], 'system', sprintf( __( 'The rating question was not delivered on %1$s. %2$s', 'plug-chatbot' ), nafcorp_channel_label( $channel ), $sent->get_error_message() ), 0, 'team_only' );
            return;
        }
        set_transient( nafcorp_csat_wait_key( $channel, (string) $row['channel_contact'] ), (int) $row['id'], DAY_IN_SECONDS );
        nafcorp_inbox_add_message( (int) $row['id'], 'system', __( 'The customer was asked to rate this chat.', 'plug-chatbot' ), 0, 'team_only' );
    }
}
add_action( 'nafcorp_conversation_closed', 'nafcorp_csat_ask_on_channel', 20 );

if ( ! function_exists( 'nafcorp_csat_channel_reply' ) ) {
    /**
     * Save a channel message as the rating when the customer was just asked.
     * Any other message ends the wait and is answered as usual.
     *
     * @param string $channel whatsapp | messenger | instagram.
     * @param string $contact Customer.
     * @param string $text    Their message.
     * @return bool True when the message was the rating (do not answer it).
     */
    function nafcorp_csat_channel_reply( $channel, $contact, $text ) {
        $key  = nafcorp_csat_wait_key( $channel, $contact );
        $conv = (int) get_transient( $key );
        if ( $conv <= 0 ) {
            return false;
        }
        delete_transient( $key );
        $score = nafcorp_csat_parse_reply( $text );
        if ( '' === $score ) {
            return false;
        }
        $saved = nafcorp_csat_save( $conv, $score );
        if ( is_wp_error( $saved ) ) {
            return false;
        }
        nafcorp_meta_send( $channel, $contact, __( 'Thank you for your rating!', 'plug-chatbot' ), $conv );
        return true;
    }
}

/* ------------------------------------------------------------------ ticket emails */

if ( ! function_exists( 'nafcorp_csat_email_url' ) ) {
    /**
     * The link in a ticket email for one score.
     */
    function nafcorp_csat_email_url( $conversation_id, $score ) {
        return add_query_arg(
            array(
                'action' => 'nafcorp_rate',
                'c'      => absint( $conversation_id ),
                's'      => sanitize_key( $score ),
                't'      => nafcorp_csat_token( $conversation_id ),
            ),
            admin_url( 'admin-post.php' )
        );
    }
}

if ( ! function_exists( 'nafcorp_csat_email_lines' ) ) {
    /**
     * Lines for a ticket reply email, or [] when not asked there or already
     * rated.
     *
     * @param array $conversation Conversation row.
     * @return string[]
     */
    function nafcorp_csat_email_lines( $conversation ) {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ! is_array( $conversation ) || '' !== (string) ( $conversation['rating'] ?? '' ) || ! nafcorp_csat_asked_on( $settings, 'email' ) ) {
            return array();
        }
        $lines = array( '', nafcorp_csat_question( $settings ) );
        foreach ( nafcorp_csat_score_labels() as $key => $label ) {
            $lines[] = $label . ': ' . nafcorp_csat_email_url( (int) $conversation['id'], $key );
        }
        return $lines;
    }
}

if ( ! function_exists( 'nafcorp_csat_email_page' ) ) {
    /**
     * The rating page opened from a ticket email. GET shows the choice; the
     * POST button saves it.
     */
    function nafcorp_csat_email_page() {
        // phpcs:disable WordPress.Security.NonceVerification -- the HMAC token in the link is the proof; the POST also checks a nonce below.
        $conv  = isset( $_REQUEST['c'] ) ? absint( $_REQUEST['c'] ) : 0;
        $score = isset( $_REQUEST['s'] ) ? sanitize_key( wp_unslash( $_REQUEST['s'] ) ) : '';
        $token = isset( $_REQUEST['t'] ) ? sanitize_key( wp_unslash( $_REQUEST['t'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification
        $title  = __( 'Rate your chat', 'plug-chatbot' );
        $labels = nafcorp_csat_score_labels();

        if ( $conv <= 0 || ! hash_equals( nafcorp_csat_token( $conv ), $token ) || ! nafcorp_inbox_get( $conv ) ) {
            wp_die( esc_html__( 'This rating link is not valid.', 'plug-chatbot' ), esc_html( $title ), array( 'response' => 404 ) );
        }

        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
            check_admin_referer( 'nafcorp_rate_' . $conv );
            if ( ! isset( $labels[ $score ] ) ) {
                wp_die( esc_html__( 'Please choose Bad, Okay or Good.', 'plug-chatbot' ), esc_html( $title ), array( 'response' => 400, 'back_link' => true ) );
            }
            if ( ! nafcorp_rate_counters_allow( array( array( 'csat_mail|' . $conv, 10 ) ), DAY_IN_SECONDS ) ) {
                wp_die( esc_html__( 'Too many tries. Please try again tomorrow.', 'plug-chatbot' ), esc_html( $title ), array( 'response' => 429 ) );
            }
            $saved = nafcorp_csat_save( $conv, $score );
            if ( is_wp_error( $saved ) ) {
                wp_die( esc_html( $saved->get_error_message() ), esc_html( $title ), array( 'response' => 400 ) );
            }
            $html  = '<h1>' . esc_html__( 'Thank you!', 'plug-chatbot' ) . '</h1>';
            /* translators: %s: Bad, Okay or Good. */
            $html .= '<p>' . esc_html( sprintf( __( 'Your rating (%s) was saved.', 'plug-chatbot' ), $labels[ $score ] ) ) . '</p>';
            $html .= '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the website', 'plug-chatbot' ) . '</a></p>';
            wp_die( wp_kses_post( $html ), esc_html( $title ), array( 'response' => 200 ) );
        }

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $html     = '<h1>' . esc_html( nafcorp_csat_question( $settings ) ) . '</h1>';
        $html    .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        $html    .= '<input type="hidden" name="action" value="nafcorp_rate">';
        $html    .= '<input type="hidden" name="c" value="' . esc_attr( (string) $conv ) . '">';
        $html    .= '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">';
        $html    .= wp_nonce_field( 'nafcorp_rate_' . $conv, '_wpnonce', false, false );
        $html    .= '<p>' . esc_html__( 'Tap one to send your rating.', 'plug-chatbot' ) . '</p><p>';
        $base     = 'display:inline-block;height:auto;min-height:0;margin:0 8px 8px 0;padding:10px 22px;font-size:15px;line-height:1.4;border-radius:8px;border:1px solid #c3c4c7;cursor:pointer;';
        foreach ( $labels as $key => $label ) {
            $look  = $key === $score ? 'background:#2271b1;border-color:#2271b1;color:#fff;' : 'background:#fff;color:#1d2327;';
            $html .= '<button type="submit" name="s" value="' . esc_attr( $key ) . '" style="' . esc_attr( $base . $look ) . '">' . esc_html( $label ) . '</button>';
        }
        $html .= '</p></form>';
        $allowed = array_merge(
            wp_kses_allowed_html( 'post' ),
            array(
                'form'   => array( 'method' => true, 'action' => true ),
                'input'  => array( 'type' => true, 'name' => true, 'value' => true, 'id' => true ),
                'button' => array( 'type' => true, 'name' => true, 'value' => true, 'class' => true, 'style' => true ),
            )
        );
        wp_die( wp_kses( $html, $allowed ), esc_html( $title ), array( 'response' => 200 ) );
    }
}
add_action( 'admin_post_nopriv_nafcorp_rate', 'nafcorp_csat_email_page' );
add_action( 'admin_post_nafcorp_rate', 'nafcorp_csat_email_page' );
