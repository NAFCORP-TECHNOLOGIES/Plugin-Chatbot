<?php
/**
 * Conversations panel extras:
 *
 * - Fix the customer's email and phone from the chat panel (the chat's lead
 *   follows, and HubSpot gets the change when it is connected).
 * - Edit a private note (the writer or a chat manager); edited notes show
 *   "(edited)".
 * - WhatsApp: after 24 hours without a customer message Meta only accepts
 *   approved templates, so the team can pick one, fill its {{1}} {{2}}
 *   values and send it.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_WA_WINDOW' ) ) {
    define( 'NAFCORP_WA_WINDOW', DAY_IN_SECONDS );
}
if ( ! defined( 'NAFCORP_WA_TEMPLATE_VARS' ) ) {
    define( 'NAFCORP_WA_TEMPLATE_VARS', 10 );
}

/* ------------------------------------------------------------------ team-only lines */

if ( ! function_exists( 'nafcorp_conv_team_line' ) ) {
    /**
     * A line in the chat only the team sees. The list preview is not changed.
     *
     * @param int    $conversation_id Chat.
     * @param string $text            Line.
     * @param int    $user_id         Team member.
     */
    function nafcorp_conv_team_line( $conversation_id, $text, $user_id = 0 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $wpdb->insert(
            nafcorp_table( 'messages' ),
            array(
                'conversation_id' => absint( $conversation_id ),
                'sender'          => 'system',
                'user_id'         => absint( $user_id ),
                'body'            => sanitize_text_field( (string) $text ),
                'flag'            => 'team_only',
                'created_at'      => nafcorp_now(),
            ),
            array( '%d', '%s', '%d', '%s', '%s', '%s' )
        );
    }
}

/* ------------------------------------------------------------------ contact */

if ( ! function_exists( 'nafcorp_conv_contact_update' ) ) {
    /**
     * Change the customer's email and phone on a chat (and its lead).
     *
     * @param int    $conversation_id Chat.
     * @param string $email           New email ('' clears it).
     * @param string $phone           New phone ('' clears it).
     * @param int    $user_id         Who changed it.
     * @return true|WP_Error
     */
    function nafcorp_conv_contact_update( $conversation_id, $email, $phone, $user_id ) {
        global $wpdb;
        $conv = nafcorp_inbox_get( $conversation_id );
        if ( ! $conv ) {
            return new WP_Error( 'not_found', __( 'Conversation not found.', 'plug-chatbot' ) );
        }
        $raw    = trim( (string) $email );
        $email  = trim( sanitize_email( $raw ) );
        $phone  = trim( sanitize_text_field( (string) $phone ) );
        $digits = strlen( preg_replace( '/\D/', '', $phone ) );
        if ( '' !== $raw && ! is_email( $email ) ) {
            return new WP_Error( 'email', __( 'Please enter a valid email address.', 'plug-chatbot' ) );
        }
        if ( '' !== $phone && ( $digits < 7 || $digits > 20 ) ) {
            return new WP_Error( 'phone', __( 'Please enter a valid phone number.', 'plug-chatbot' ) );
        }
        $email = substr( $email, 0, 191 );
        $phone = substr( $phone, 0, 40 );
        if ( (string) $conv['visitor_email'] === $email && (string) $conv['visitor_phone'] === $phone ) {
            return true;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update( nafcorp_table( 'conversations' ), array( 'visitor_email' => $email, 'visitor_phone' => $phone ), array( 'id' => absint( $conversation_id ) ), array( '%s', '%s' ), array( '%d' ) );
        $lead_id = (int) ( $conv['lead_id'] ?? 0 );
        if ( $lead_id > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $changed = $wpdb->update( nafcorp_table( 'leads' ), array( 'email' => $email, 'phone' => $phone ), array( 'id' => $lead_id ), array( '%s', '%s' ), array( '%d' ) );
            if ( $changed ) {
                do_action( 'nafcorp_lead_changed', $lead_id );
            }
        }
        /* translators: %s: team member name. */
        nafcorp_conv_team_line( $conversation_id, sprintf( __( 'Contact details changed by %s.', 'plug-chatbot' ), nafcorp_inbox_agent_name( (int) $user_id ) ), $user_id );
        return true;
    }
}

/* ------------------------------------------------------------------ notes */

if ( ! function_exists( 'nafcorp_inbox_edit_note' ) ) {
    /**
     * Change a private note. Only its writer or a chat manager can.
     *
     * @param int    $conversation_id Chat the note belongs to.
     * @param int    $note_id         Note.
     * @param int    $user_id         Who edits.
     * @param string $body            New text.
     * @return true|WP_Error
     */
    function nafcorp_inbox_edit_note( $conversation_id, $note_id, $user_id, $body ) {
        global $wpdb;
        $table = nafcorp_table( 'notes' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $note = $wpdb->get_row( $wpdb->prepare( 'SELECT id, user_id, body FROM %i WHERE id = %d AND conversation_id = %d', $table, absint( $note_id ), absint( $conversation_id ) ), ARRAY_A );
        if ( ! $note ) {
            return new WP_Error( 'not_found', __( 'Note not found.', 'plug-chatbot' ) );
        }
        if ( (int) $note['user_id'] !== (int) $user_id && ! nafcorp_is_chat_manager() ) {
            return new WP_Error( 'not_yours', __( 'You can edit only your own notes.', 'plug-chatbot' ) );
        }
        $body = trim( sanitize_textarea_field( (string) $body ) );
        if ( '' === $body ) {
            return new WP_Error( 'empty', __( 'Write a note first.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $body ) > NAFCORP_INBOX_NOTE_MAX ) {
            return new WP_Error( 'too_long', __( 'Notes can be up to 2,000 characters.', 'plug-chatbot' ) );
        }
        if ( $body === (string) $note['body'] ) {
            return true;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update( $table, array( 'body' => $body, 'updated_at' => nafcorp_now() ), array( 'id' => (int) $note['id'] ), array( '%s', '%s' ), array( '%d' ) );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_inbox_can_edit_note' ) ) {
    function nafcorp_inbox_can_edit_note( $note ) {
        return (int) ( $note['user_id'] ?? 0 ) === get_current_user_id() || nafcorp_is_chat_manager();
    }
}

/* ------------------------------------------------------------------ WhatsApp templates */

if ( ! function_exists( 'nafcorp_wa_last_customer_at' ) ) {
    /**
     * When the customer last wrote in this chat (UTC), or ''.
     */
    function nafcorp_wa_last_customer_at( $conversation_id ) {
        global $wpdb;
        $conversation = function_exists( 'nafcorp_inbox_get' ) ? nafcorp_inbox_get( absint( $conversation_id ) ) : null;
        if ( function_exists( 'nafcorp_whatsapp_is_continuation' ) && nafcorp_whatsapp_is_continuation( $conversation ) ) {
            // The website transcript also has visitor messages; use Meta's
            // inbound time so website activity cannot reopen WhatsApp's window.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the latest inbound WhatsApp queue row for this visitor.
            return (string) $wpdb->get_var( $wpdb->prepare(
                'SELECT created_at FROM %i WHERE channel = %s AND contact = %s ORDER BY id DESC LIMIT 1',
                nafcorp_table( 'channel_queue' ),
                'whatsapp',
                (string) $conversation['channel_contact']
            ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (string) $wpdb->get_var( $wpdb->prepare( "SELECT created_at FROM %i WHERE conversation_id = %d AND sender = 'visitor' ORDER BY id DESC LIMIT 1", nafcorp_table( 'messages' ), absint( $conversation_id ) ) );
    }
}

if ( ! function_exists( 'nafcorp_wa_window_closed' ) ) {
    /**
     * A WhatsApp chat where the 24-hour reply window is closed.
     *
     * @param array $conversation Row.
     * @return bool
     */
    function nafcorp_wa_window_closed( $conversation ) {
        $is_continuation = function_exists( 'nafcorp_whatsapp_is_continuation' ) && nafcorp_whatsapp_is_continuation( $conversation );
        if ( ! $is_continuation && ( 'whatsapp' !== (string) ( $conversation['channel'] ?? '' ) || '' === (string) ( $conversation['channel_contact'] ?? '' ) ) ) {
            return false;
        }
        $last = nafcorp_wa_last_customer_at( (int) $conversation['id'] );
        $time = '' !== $last ? strtotime( $last . ' UTC' ) : false;
        return ! $time || time() - $time >= NAFCORP_WA_WINDOW;
    }
}

if ( ! function_exists( 'nafcorp_wa_template_parse' ) ) {
    /**
     * One template from Meta, if this plugin can send it: approved, no
     * header picture or header values, no buttons with values.
     *
     * @param array $row From Meta.
     * @return array|null name, language, body, header, footer, vars.
     */
    function nafcorp_wa_template_parse( $row ) {
        if ( ! is_array( $row ) || 'APPROVED' !== strtoupper( (string) ( $row['status'] ?? '' ) ) ) {
            return null;
        }
        $name = sanitize_key( (string) ( $row['name'] ?? '' ) );
        $lang = preg_replace( '/[^A-Za-z_]/', '', (string) ( $row['language'] ?? '' ) );
        // Meta names are lower case letters, numbers and _ only; skip anything else.
        if ( '' === $name || '' === $lang || (string) ( $row['name'] ?? '' ) !== $name ) {
            return null;
        }
        $out = array(
            'name'     => $name,
            'language' => substr( $lang, 0, 10 ),
            'header'   => '',
            'body'     => '',
            'footer'   => '',
            'vars'     => 0,
        );
        foreach ( (array) ( $row['components'] ?? array() ) as $part ) {
            $type = strtoupper( (string) ( $part['type'] ?? '' ) );
            $text = sanitize_textarea_field( (string) ( $part['text'] ?? '' ) );
            if ( 'HEADER' === $type ) {
                if ( 'TEXT' !== strtoupper( (string) ( $part['format'] ?? 'TEXT' ) ) || preg_match( '/\{\{\s*\d+\s*\}\}/', $text ) ) {
                    return null;
                }
                $out['header'] = $text;
            } elseif ( 'BODY' === $type ) {
                $out['body'] = $text;
                preg_match_all( '/\{\{\s*(\d+)\s*\}\}/', $text, $m );
                $out['vars'] = $m[1] ? max( array_map( 'intval', $m[1] ) ) : 0;
            } elseif ( 'FOOTER' === $type ) {
                $out['footer'] = $text;
            } elseif ( 'BUTTONS' === $type && false !== strpos( wp_json_encode( $part ), '{{' ) ) {
                return null;
            }
        }
        if ( '' === $out['body'] || $out['vars'] > NAFCORP_WA_TEMPLATE_VARS ) {
            return null;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_wa_templates' ) ) {
    /**
     * Approved templates of the connected WhatsApp account (kept 1 hour).
     *
     * @param bool $refresh Ask Meta again.
     * @return array[]|WP_Error
     */
    function nafcorp_wa_templates( $refresh = false ) {
        $key = 'nafcorp_wa_templates';
        if ( ! $refresh ) {
            $cached = get_transient( $key );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }
        if ( ! function_exists( 'nafcorp_meta_connected' ) || ! nafcorp_meta_connected( 'whatsapp' ) ) {
            return new WP_Error( 'off', __( 'WhatsApp is not connected.', 'plug-chatbot' ) );
        }
        $waba = (string) nafcorp_meta_settings()['wa']['waba_id'];
        if ( '' === $waba ) {
            return new WP_Error( 'waba', __( 'Connect WhatsApp again on the Integrations page to load templates.', 'plug-chatbot' ) );
        }
        $res = nafcorp_meta_request( 'GET', '/' . rawurlencode( $waba ) . '/message_templates?status=APPROVED&limit=100&fields=name,language,status,components', null, nafcorp_meta_token( 'whatsapp' ) );
        if ( ! nafcorp_meta_ok( $res ) ) {
            return new WP_Error( 'meta', nafcorp_meta_error_text( $res ) );
        }
        $list = array();
        foreach ( (array) ( $res['body']['data'] ?? array() ) as $row ) {
            $tpl = nafcorp_wa_template_parse( $row );
            if ( $tpl ) {
                $list[ $tpl['name'] . '|' . $tpl['language'] ] = $tpl;
            }
        }
        ksort( $list );
        set_transient( $key, $list, HOUR_IN_SECONDS );
        return $list;
    }
}

if ( ! function_exists( 'nafcorp_wa_template_text' ) ) {
    /**
     * The template's text with the values filled in.
     */
    function nafcorp_wa_template_text( $tpl, $vars ) {
        $body = preg_replace_callback(
            '/\{\{\s*(\d+)\s*\}\}/',
            static function ( $m ) use ( $vars ) {
                return (string) ( $vars[ (int) $m[1] - 1 ] ?? $m[0] );
            },
            (string) $tpl['body']
        );
        return trim( implode( "\n\n", array_filter( array( (string) $tpl['header'], $body, (string) $tpl['footer'] ), 'strlen' ) ) );
    }
}

if ( ! function_exists( 'nafcorp_wa_send_template' ) ) {
    /**
     * Send an approved template in a WhatsApp chat.
     *
     * @param int    $conversation_id Chat.
     * @param int    $user_id         Team member.
     * @param string $key             name|language.
     * @param array  $vars            Values for {{1}}, {{2}}…
     * @return int|WP_Error Message ID.
     */
    function nafcorp_wa_send_template( $conversation_id, $user_id, $key, $vars ) {
        $conv = nafcorp_inbox_get( $conversation_id );
        $is_continuation = function_exists( 'nafcorp_whatsapp_is_continuation' ) && nafcorp_whatsapp_is_continuation( $conv );
        if ( ! $conv || ( ! $is_continuation && 'whatsapp' !== (string) $conv['channel'] ) || '' === (string) $conv['channel_contact'] ) {
            return new WP_Error( 'not_whatsapp', __( 'This is not a WhatsApp chat.', 'plug-chatbot' ) );
        }
        $list = nafcorp_wa_templates();
        if ( is_wp_error( $list ) ) {
            return $list;
        }
        if ( ! isset( $list[ (string) $key ] ) ) {
            return new WP_Error( 'template', __( 'Pick one of the approved templates.', 'plug-chatbot' ) );
        }
        $tpl  = $list[ (string) $key ];
        $vals = array();
        for ( $i = 0; $i < (int) $tpl['vars']; $i++ ) {
            $value = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) ( $vars[ $i ] ?? '' ) ) ) );
            if ( '' === $value ) {
                return new WP_Error( 'vars', __( 'Fill in every value of the template.', 'plug-chatbot' ) );
            }
            $vals[] = nafcorp_cut( $value, 500 );
        }
        $template = array(
            'name'     => $tpl['name'],
            'language' => array( 'code' => $tpl['language'] ),
        );
        if ( $vals ) {
            $template['components'] = array(
                array(
                    'type'       => 'body',
                    'parameters' => array_map(
                        static function ( $v ) {
                            return array( 'type' => 'text', 'text' => $v );
                        },
                        $vals
                    ),
                ),
            );
        }
        $settings = nafcorp_meta_settings();
        $contact  = (string) $conv['channel_contact'];
        $res      = nafcorp_meta_request(
            'POST',
            '/' . $settings['wa']['phone_id'] . '/messages',
            array(
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $contact,
                'type'              => 'template',
                'template'          => $template,
            ),
            nafcorp_meta_token( 'whatsapp' )
        );
        if ( ! nafcorp_meta_ok( $res ) ) {
            $error = nafcorp_meta_error_text( $res );
            if ( function_exists( 'nafcorp_channel_out_record' ) ) {
                nafcorp_channel_out_record( 'whatsapp', $contact, (int) $conversation_id, '', $error );
            }
            /* translators: %s: reason. */
            nafcorp_inbox_add_message( $conversation_id, 'system', sprintf( __( 'The template was not delivered on WhatsApp. %s', 'plug-chatbot' ), $error ), 0, 'team_only' );
            return new WP_Error( 'meta', $error );
        }
        if ( function_exists( 'nafcorp_channel_out_record' ) ) {
            nafcorp_channel_out_record( 'whatsapp', $contact, (int) $conversation_id, (string) ( $res['body']['messages'][0]['id'] ?? '' ) );
        }
        return nafcorp_inbox_add_message( $conversation_id, 'agent', nafcorp_wa_template_text( $tpl, $vals ), $user_id, 'template' );
    }
}

/* ------------------------------------------------------------------ test message */

if ( ! function_exists( 'nafcorp_wa_clean_number' ) ) {
    /**
     * A phone number for WhatsApp: digits with the country code, 8 to 15
     * digits ('' when it is not a number).
     *
     * @param string $number Typed number, for example +880 1700-000000.
     * @return string
     */
    function nafcorp_wa_clean_number( $number ) {
        $digits = preg_replace( '/\D+/', '', (string) $number );
        $digits = 0 === strpos( $digits, '00' ) ? substr( $digits, 2 ) : $digits;
        return strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ? $digits : '';
    }
}

if ( ! function_exists( 'nafcorp_wa_send_test' ) ) {
    /**
     * Send a test message from the connected WhatsApp number (Integrations).
     * An approved template always arrives; a normal text only arrives when
     * the number wrote to you in the last 24 hours (Meta's rule).
     *
     * @param string $number Recipient with the country code.
     * @param string $key    Template name|language, or '' for a normal text.
     * @return true|WP_Error
     */
    function nafcorp_wa_send_test( $number, $key ) {
        $to = nafcorp_wa_clean_number( $number );
        if ( '' === $to ) {
            return new WP_Error( 'number', __( 'Type the number with its country code, for example +44 7700 900123.', 'plug-chatbot' ) );
        }
        $settings = nafcorp_meta_settings();
        if ( '' === (string) $settings['wa']['phone_id'] || '' === nafcorp_meta_token( 'whatsapp' ) ) {
            return new WP_Error( 'off', __( 'Connect WhatsApp first.', 'plug-chatbot' ) );
        }
        if ( '' === (string) $key ) {
            $res = nafcorp_meta_send( 'whatsapp', $to, __( 'Plug ChatBot test message. Your WhatsApp connection works.', 'plug-chatbot' ), 0 );
            return is_wp_error( $res ) ? $res : true;
        }
        $list = nafcorp_wa_templates();
        if ( is_wp_error( $list ) ) {
            return $list;
        }
        if ( ! isset( $list[ (string) $key ] ) ) {
            return new WP_Error( 'template', __( 'Pick one of the approved templates.', 'plug-chatbot' ) );
        }
        $tpl = $list[ (string) $key ];
        if ( (int) $tpl['vars'] > 0 ) {
            return new WP_Error( 'vars', __( 'For a test, pick a template without values to fill in, such as hello_world.', 'plug-chatbot' ) );
        }
        $res = nafcorp_meta_request(
            'POST',
            '/' . $settings['wa']['phone_id'] . '/messages',
            array(
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $to,
                'type'              => 'template',
                'template'          => array(
                    'name'     => $tpl['name'],
                    'language' => array( 'code' => $tpl['language'] ),
                ),
            ),
            nafcorp_meta_token( 'whatsapp' )
        );
        if ( ! nafcorp_meta_ok( $res ) ) {
            return new WP_Error( 'meta', nafcorp_meta_error_text( $res ) );
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_wa_render_test_box' ) ) {
    /**
     * "Send a test message" card on the WhatsApp page.
     */
    function nafcorp_wa_render_test_box() {
        $list = nafcorp_wa_templates();
        $list = is_wp_error( $list ) ? array() : array_filter(
            $list,
            static function ( $tpl ) {
                return 0 === (int) $tpl['vars'];
            }
        );
        $pick = '';
        foreach ( $list as $key => $tpl ) {
            if ( 'hello_world' === $tpl['name'] ) {
                $pick = $key;
                break;
            }
        }
        ?>
        <section class="nafcorp-ui-card nafcorp-in-panel">
            <?php nafcorp_app_card_head( 'send', __( 'Send a test message', 'plug-chatbot' ), __( 'Check that WhatsApp works: send a message from your business number to your own phone.', 'plug-chatbot' ) ); ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-wa-test">
                <?php wp_nonce_field( 'nafcorp_wa_test' ); ?>
                <input type="hidden" name="action" value="nafcorp_wa_test">
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-wa-test-number"><?php esc_html_e( 'Send to', 'plug-chatbot' ); ?></label>
                    <input type="tel" id="nafcorp-wa-test-number" name="number" maxlength="25" required placeholder="+44 7700 900123" autocomplete="off">
                </p>
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-wa-test-template"><?php esc_html_e( 'Message', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-wa-test-template" name="template">
                        <?php foreach ( $list as $key => $tpl ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $pick, $key ); ?>>
                                <?php
                                /* translators: 1: template name, 2: language code. */
                                echo esc_html( sprintf( __( 'Approved template: %1$s (%2$s)', 'plug-chatbot' ), $tpl['name'], $tpl['language'] ) );
                                ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="" <?php selected( '' === $pick && ! $list ); ?>><?php esc_html_e( 'A normal text message', 'plug-chatbot' ); ?></option>
                    </select>
                    <span class="nafcorp-ui-help"><?php esc_html_e( 'An approved template always arrives. A normal text only arrives when this number wrote to your business in the last 24 hours.', 'plug-chatbot' ); ?></span>
                </p>
                <p class="nafcorp-in-save"><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Send test message', 'plug-chatbot' ); ?></button></p>
            </form>
        </section>
        <?php
    }
}

add_action(
    'admin_post_nafcorp_wa_test',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_wa_test' );
        $number = isset( $_POST['number'] ) ? sanitize_text_field( wp_unslash( $_POST['number'] ) ) : '';
        $key    = isset( $_POST['template'] ) ? sanitize_text_field( wp_unslash( $_POST['template'] ) ) : '';
        $res    = nafcorp_wa_send_test( $number, $key );
        if ( is_wp_error( $res ) ) {
            nafcorp_integrations_meta_error( $res->get_error_message() );
            nafcorp_integrations_back( 'wa_test_failed', 'whatsapp' );
        }
        nafcorp_integrations_back( 'wa_test_sent', 'whatsapp' );
    }
);

/* ------------------------------------------------------------------ template box */

if ( ! function_exists( 'nafcorp_wa_render_template_box' ) ) {
    /**
     * The box above the reply field when the WhatsApp 24-hour window is closed.
     *
     * @param array  $conversation Row.
     * @param string $return       Page to come back to.
     */
    function nafcorp_wa_render_template_box( $conversation, $return ) {
        $conv_id   = (int) $conversation['id'];
        $templates = nafcorp_wa_templates();
        ?>
        <div class="nafcorp-ib-wa-box" data-wa-box>
            <p class="nafcorp-ib-wa-note"><?php echo wp_kses( nafcorp_app_icon( 'clock', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'More than 24 hours have passed since the customer\'s last message. WhatsApp only delivers an approved template now. When the customer answers, you can write normally again.', 'plug-chatbot' ); ?></p>
            <?php if ( is_wp_error( $templates ) ) : ?>
                <p class="nafcorp-ib-sub is-error"><?php echo esc_html( $templates->get_error_message() ); ?></p>
            <?php elseif ( ! $templates ) : ?>
                <p class="nafcorp-ib-sub"><?php esc_html_e( 'No approved templates yet. Create one in WhatsApp Manager, wait for approval, then press Refresh.', 'plug-chatbot' ); ?></p>
            <?php else : ?>
                <?php nafcorp_inbox_action_form( 'wa_template', $conv_id, $return, 'nafcorp-ib-wa-form' ); ?>
                    <label for="nafcorp-wa-template"><?php esc_html_e( 'Approved template', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-wa-template" name="template" data-wa-pick>
                        <?php foreach ( $templates as $key => $tpl ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $tpl['name'] . ' (' . $tpl['language'] . ')' ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php $first = true; ?>
                    <?php foreach ( $templates as $key => $tpl ) : ?>
                        <fieldset class="nafcorp-ib-wa-tpl" data-wa-tpl="<?php echo esc_attr( $key ); ?>"<?php echo $first ? '' : ' disabled hidden'; ?>>
                            <legend class="screen-reader-text"><?php echo esc_html( $tpl['name'] ); ?></legend>
                            <?php for ( $i = 1; $i <= (int) $tpl['vars']; $i++ ) : ?>
                                <?php $field = 'nafcorp-wa-' . md5( $key ) . '-' . $i; ?>
                                <label for="<?php echo esc_attr( $field ); ?>">
                                    <?php
                                    /* translators: %d: number of the value in the template, like {{1}}. */
                                    echo esc_html( sprintf( __( 'Value {{%d}}', 'plug-chatbot' ), $i ) );
                                    ?>
                                </label>
                                <input type="text" id="<?php echo esc_attr( $field ); ?>" name="var_<?php echo (int) $i; ?>" maxlength="500" required data-wa-var="<?php echo (int) $i; ?>">
                            <?php endfor; ?>
                            <span class="nafcorp-ib-label"><?php esc_html_e( 'Preview', 'plug-chatbot' ); ?></span>
                            <div class="nafcorp-ib-wa-preview" data-wa-preview data-wa-text="<?php echo esc_attr( nafcorp_wa_template_text( $tpl, array() ) ); ?>"><?php echo nl2br( esc_html( nafcorp_wa_template_text( $tpl, array() ) ) ); ?></div>
                        </fieldset>
                        <?php $first = false; ?>
                    <?php endforeach; ?>
                    <p><button type="submit" class="nafcorp-ib-btn is-primary is-small"><?php echo wp_kses( nafcorp_app_icon( 'send', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Send template', 'plug-chatbot' ); ?></button></p>
                </form>
            <?php endif; ?>
            <?php nafcorp_inbox_action_form( 'wa_refresh', $conv_id, $return, 'nafcorp-ui-inline-form nafcorp-ib-wa-refresh' ); ?>
                <button type="submit" class="nafcorp-ib-link"><?php esc_html_e( 'Refresh templates', 'plug-chatbot' ); ?></button>
            </form>
        </div>
        <?php
    }
}
