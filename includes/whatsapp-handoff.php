<?php
/**
 * Consent-based handoff from a website chat to the connected WhatsApp number.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'NAFCORP_WHATSAPP_HANDOFF_TTL', 15 * MINUTE_IN_SECONDS );

if ( ! function_exists( 'nafcorp_whatsapp_handoff_create' ) ) {
    /**
     * Create a short-lived, single-use reference for a website conversation.
     *
     * @param int $conversation_id Conversation.
     * @return string|WP_Error Raw reference, returned to the visitor once.
     */
    function nafcorp_whatsapp_handoff_create( $conversation_id ) {
        global $wpdb;

        try {
            $token = bin2hex( random_bytes( 24 ) );
        } catch ( Exception $e ) {
            return new WP_Error( 'whatsapp_reference_failed', __( 'A secure WhatsApp reference could not be created. Please try again.', 'plug-chatbot' ) );
        }

        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- stores a short-lived reference in the plugin's own table.
        $inserted = $wpdb->insert(
            nafcorp_table( 'whatsapp_handoffs' ),
            array(
                'token_hash'      => hash( 'sha256', $token ),
                'conversation_id' => absint( $conversation_id ),
                'expires_at'      => gmdate( 'Y-m-d H:i:s', time() + NAFCORP_WHATSAPP_HANDOFF_TTL ),
                'created_at'      => $now,
            ),
            array( '%s', '%d', '%s', '%s' )
        );
        if ( false === $inserted ) {
            return new WP_Error( 'whatsapp_reference_save_failed', __( 'The WhatsApp reference could not be saved. Please try again.', 'plug-chatbot' ) );
        }
        return $token;
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_is_continuation' ) ) {
    /**
     * Whether a website conversation is also being handled on WhatsApp.
     *
     * @param array|null $conversation Conversation row.
     * @return bool
     */
    function nafcorp_whatsapp_is_continuation( $conversation ) {
        return is_array( $conversation )
            && 'website' === (string) ( $conversation['channel'] ?? '' )
            && 'whatsapp_continuation' === (string) ( $conversation['handoff_reason'] ?? '' )
            && '' !== (string) ( $conversation['channel_contact'] ?? '' );
    }
}

if ( ! function_exists( 'nafcorp_conversation_channel_label' ) ) {
    /**
     * Channel label that preserves the website origin and handoff destination.
     *
     * @param array $conversation Conversation row.
     * @return string
     */
    function nafcorp_conversation_channel_label( $conversation ) {
        if ( nafcorp_whatsapp_is_continuation( $conversation ) ) {
            return __( 'Website and WhatsApp', 'plug-chatbot' );
        }
        return function_exists( 'nafcorp_channel_label' )
            ? nafcorp_channel_label( (string) ( $conversation['channel'] ?? 'website' ) )
            : __( 'Website', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_handoff_token' ) ) {
    /**
     * Extract the private handoff reference from a WhatsApp message.
     *
     * @param string $body Incoming message.
     * @return string
     */
    function nafcorp_whatsapp_handoff_token( $body ) {
        return preg_match( '/\[PC:([a-f0-9]{48})\]/i', (string) $body, $match ) ? strtolower( $match[1] ) : '';
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_handoff_strip_token' ) ) {
    /**
     * Remove a handoff reference before saving or answering a message.
     *
     * @param string $body Incoming message.
     * @return string
     */
    function nafcorp_whatsapp_handoff_strip_token( $body ) {
        return trim( preg_replace( '/\s*\[PC:[a-f0-9]{48}\]\s*/i', ' ', (string) $body ) );
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_handoff_consume' ) ) {
    /**
     * Consume a reference once; permit retries of the same Meta message.
     *
     * @param string $token      Raw reference from the inbound message.
     * @param string $external_id Meta's inbound message id.
     * @return int|WP_Error Conversation ID, 0 if invalid or expired.
     */
    function nafcorp_whatsapp_handoff_consume( $token, $external_id ) {
        global $wpdb;

        $token       = strtolower( (string) $token );
        $external_id = substr( (string) $external_id, 0, 191 );
        if ( ! preg_match( '/^[a-f0-9]{48}$/', $token ) || '' === $external_id ) {
            return 0;
        }

        $table = nafcorp_table( 'whatsapp_handoffs' );
        $hash  = hash( 'sha256', $token );
        $now   = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the plugin's own one-time handoff table.
        $handoff = $wpdb->get_row( $wpdb->prepare( 'SELECT conversation_id, expires_at, used_at, used_external_id FROM %i WHERE token_hash = %s LIMIT 1', $table, $hash ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'whatsapp_reference_read_failed', __( 'The WhatsApp reference could not be checked. Please try again.', 'plug-chatbot' ) );
        }
        if ( ! $handoff ) {
            return 0;
        }

        $conversation_id = absint( $handoff['conversation_id'] );
        if ( ! empty( $handoff['used_at'] ) ) {
            $retry_cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
            return hash_equals( (string) $handoff['used_external_id'], $external_id ) && $handoff['used_at'] >= $retry_cutoff ? $conversation_id : 0;
        }
        if ( $handoff['expires_at'] < $now ) {
            return 0;
        }

        // A reference only opens an active website conversation that has not
        // already been linked to another WhatsApp contact.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- validates the target conversation before accepting the visitor's reference.
        $conversation = $wpdb->get_var( $wpdb->prepare(
            'SELECT id FROM %i WHERE id = %d AND channel = %s AND status = %s AND handoff_reason <> %s',
            nafcorp_table( 'conversations' ),
            $conversation_id,
            'website',
            'open',
            'whatsapp_continuation'
        ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'whatsapp_conversation_read_failed', __( 'The website conversation could not be checked. Please try again.', 'plug-chatbot' ) );
        }
        if ( ! $conversation ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- atomically consumes a single-use reference.
        $updated = $wpdb->query( $wpdb->prepare(
            'UPDATE %i SET used_at = %s, used_external_id = %s WHERE token_hash = %s AND used_at IS NULL AND expires_at >= %s',
            $table,
            $now,
            $external_id,
            $hash,
            $now
        ) );
        if ( false === $updated ) {
            return new WP_Error( 'whatsapp_reference_update_failed', __( 'The WhatsApp reference could not be used. Please try again.', 'plug-chatbot' ) );
        }
        if ( 1 === (int) $updated ) {
            return $conversation_id;
        }

        // Meta can retry the same inbound message after a timeout.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- re-reads the plugin's own handoff table after a concurrent consume.
        $retry = $wpdb->get_row( $wpdb->prepare( 'SELECT conversation_id, used_at, used_external_id FROM %i WHERE token_hash = %s LIMIT 1', $table, $hash ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'whatsapp_reference_read_failed', __( 'The WhatsApp reference could not be checked. Please try again.', 'plug-chatbot' ) );
        }
        $retry_cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
        if ( $retry && ! empty( $retry['used_at'] ) && $retry['used_at'] >= $retry_cutoff && hash_equals( (string) $retry['used_external_id'], $external_id ) ) {
            return absint( $retry['conversation_id'] );
        }
        return 0;
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_handoff_attach' ) ) {
    /**
     * Route a website conversation's future team replies to the WhatsApp contact.
     *
     * @param int    $conversation_id Conversation.
     * @param string $contact         WhatsApp contact id.
     * @return bool|WP_Error
     */
    function nafcorp_whatsapp_handoff_attach( $conversation_id, $contact ) {
        global $wpdb;

        $conversation_id = absint( $conversation_id );
        $contact         = substr( preg_replace( '/[^0-9A-Za-z_\-]/', '', (string) $contact ), 0, 64 );
        if ( ! $conversation_id || '' === $contact ) {
            return false;
        }

        $table = nafcorp_table( 'conversations' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads the conversation to avoid reassigning an existing handoff.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT channel, status, handoff_reason, channel_contact FROM %i WHERE id = %d', $table, $conversation_id ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'whatsapp_conversation_read_failed', __( 'The website conversation could not be updated. Please try again.', 'plug-chatbot' ) );
        }
        if ( ! $row || 'website' !== $row['channel'] || 'open' !== $row['status'] ) {
            return false;
        }
        if ( 'whatsapp_continuation' === $row['handoff_reason'] ) {
            return hash_equals( (string) $row['channel_contact'], $contact );
        }

        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- attaches the incoming WhatsApp contact to the existing conversation.
        $updated = $wpdb->update(
            $table,
            array(
                'channel_contact' => $contact,
                'handoff_reason'  => 'whatsapp_continuation',
                'handled_by'      => 'team',
                'ai_enabled'      => 0,
                'status'          => 'open',
                'closed_at'       => null,
                'handoff_at'      => $now,
                'waiting_since'   => $now,
            ),
            array( 'id' => $conversation_id, 'channel' => 'website', 'status' => 'open' ),
            array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' ),
            array( '%d', '%s', '%s' )
        );
        if ( false === $updated ) {
            return new WP_Error( 'whatsapp_conversation_update_failed', __( 'The WhatsApp handoff could not be completed. Please try again.', 'plug-chatbot' ) );
        }
        return 1 === (int) $updated || 1 === (int) $wpdb->rows_affected;
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_continuation_for_contact' ) ) {
    /**
     * Find the active website conversation already continued on WhatsApp.
     *
     * @param string $contact WhatsApp contact id.
     * @return int|WP_Error
     */
    function nafcorp_whatsapp_continuation_for_contact( $contact ) {
        global $wpdb;

        $contact = substr( preg_replace( '/[^0-9A-Za-z_\-]/', '', (string) $contact ), 0, 64 );
        if ( '' === $contact ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- resolves the active linked conversation for this WhatsApp contact.
        $id = $wpdb->get_var( $wpdb->prepare(
            'SELECT id FROM %i WHERE channel = %s AND channel_contact = %s AND handoff_reason = %s AND status = %s ORDER BY last_message_at DESC LIMIT 1',
            nafcorp_table( 'conversations' ),
            'website',
            $contact,
            'whatsapp_continuation',
            'open'
        ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'whatsapp_conversation_read_failed', __( 'The existing WhatsApp conversation could not be found. Please try again.', 'plug-chatbot' ) );
        }
        return absint( $id );
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_handoff_summary' ) ) {
    /**
     * Make a brief summary from the visitor's most recent saved messages.
     *
     * @param int $conversation_id Conversation.
     * @return string|WP_Error
     */
    function nafcorp_whatsapp_handoff_summary( $conversation_id ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- reads a bounded number of visitor messages for the handoff the visitor just approved.
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT body FROM %i WHERE conversation_id = %d AND sender = %s ORDER BY id DESC LIMIT 6',
            nafcorp_table( 'messages' ),
            absint( $conversation_id ),
            'visitor'
        ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'whatsapp_summary_read_failed', __( 'The chat summary could not be prepared. Please try again.', 'plug-chatbot' ) );
        }

        $messages = array();
        foreach ( array_reverse( (array) $rows ) as $row ) {
            $text = trim( sanitize_text_field( wp_strip_all_tags( (string) $row['body'] ) ) );
            if ( '' !== $text ) {
                $messages[] = nafcorp_truncate_text( $text, 180 );
            }
        }
        $summary = implode( ' / ', array_slice( $messages, -2 ) );
        return '' !== $summary ? nafcorp_truncate_text( $summary, 400 ) : __( 'my website conversation', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_whatsapp_handoff_ajax' ) ) {
    /**
     * Prepare a consented WhatsApp link for the visitor's current chat.
     */
    function nafcorp_whatsapp_handoff_ajax() {
        global $wpdb;
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );

        $consent = isset( $_POST['consent'] ) ? sanitize_text_field( wp_unslash( $_POST['consent'] ) ) : '';
        if ( '1' !== $consent ) {
            wp_send_json_error( array( 'error' => __( 'Please agree before continuing on WhatsApp.', 'plug-chatbot' ) ), 400 );
            return;
        }
        if ( ! nafcorp_saving_conversations() || ! nafcorp_meta_connected( 'whatsapp' ) ) {
            wp_send_json_error( array( 'error' => __( 'WhatsApp continuation is not available right now.', 'plug-chatbot' ) ), 409 );
            return;
        }
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ! in_array( 'whatsapp', (array) nafcorp_setting( $settings, 'continue_channels' ), true ) ) {
            wp_send_json_error( array( 'error' => __( 'WhatsApp continuation is not enabled for this chatbot.', 'plug-chatbot' ) ), 403 );
            return;
        }
        if ( ! nafcorp_rate_limit_check( 'whatsapp_handoff', 5, 60 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please wait and try again.', 'plug-chatbot' ) ), 429 );
            return;
        }

        $conversation_id = absint( nafcorp_current_conversation_id( false ) );
        if ( ! $conversation_id ) {
            wp_send_json_error( array( 'error' => __( 'Start a chat before continuing on WhatsApp.', 'plug-chatbot' ) ), 409 );
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- validates the current visitor conversation before issuing a handoff.
        $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT id, channel, status, handoff_reason FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), $conversation_id ), ARRAY_A );
        if ( $wpdb->last_error ) {
            wp_send_json_error( array( 'error' => __( 'The current conversation could not be checked. Please try again.', 'plug-chatbot' ) ), 500 );
            return;
        }
        if ( ! $conversation || 'website' !== $conversation['channel'] || 'open' !== $conversation['status'] || 'whatsapp_continuation' === $conversation['handoff_reason'] ) {
            wp_send_json_error( array( 'error' => __( 'This conversation cannot be continued on WhatsApp.', 'plug-chatbot' ) ), 409 );
            return;
        }
        if ( function_exists( 'nafcorp_chat_list_state' ) ) {
            $state = nafcorp_chat_list_state( $conversation_id );
            if ( is_wp_error( $state ) ) {
                wp_send_json_error( array( 'error' => $state->get_error_message() ), 500 );
                return;
            }
            if ( $state && ( ! empty( $state['trashed_at'] ) || ! empty( $state['permanently_deleted_at'] ) ) ) {
                wp_send_json_error( array( 'error' => __( 'Restore this chat before continuing on WhatsApp.', 'plug-chatbot' ) ), 409 );
                return;
            }
        }

        $meta    = nafcorp_meta_settings();
        $number  = preg_replace( '/\D/', '', (string) $meta['wa']['number'] );
        $summary = nafcorp_whatsapp_handoff_summary( $conversation_id );
        if ( is_wp_error( $summary ) ) {
            wp_send_json_error( array( 'error' => $summary->get_error_message() ), 500 );
            return;
        }
        if ( ! preg_match( '/^[0-9]{8,15}$/', $number ) ) {
            wp_send_json_error( array( 'error' => __( 'The business WhatsApp number is not configured correctly.', 'plug-chatbot' ) ), 409 );
            return;
        }

        $token = nafcorp_whatsapp_handoff_create( $conversation_id );
        if ( is_wp_error( $token ) ) {
            wp_send_json_error( array( 'error' => $token->get_error_message() ), 500 );
            return;
        }
        $site_name = sanitize_text_field( get_bloginfo( 'name' ) );
        $message   = sprintf(
            /* translators: 1: site name, 2: short chat summary, 3: temporary reference. */
            __( 'Hi, I was chatting on %1$s and need help with: %2$s [PC:%3$s]', 'plug-chatbot' ),
            '' !== $site_name ? $site_name : __( 'the website', 'plug-chatbot' ),
            $summary,
            $token
        );
        $url = 'https://wa.me/' . $number . '?text=' . rawurlencode( nafcorp_truncate_text( $message, 1200 ) );

        nocache_headers();
        wp_send_json_success( array( 'url' => esc_url_raw( $url ), 'expiresInSeconds' => NAFCORP_WHATSAPP_HANDOFF_TTL ) );
    }
}
add_action( 'wp_ajax_nafcorp_whatsapp_handoff', 'nafcorp_whatsapp_handoff_ajax' );
add_action( 'wp_ajax_nopriv_nafcorp_whatsapp_handoff', 'nafcorp_whatsapp_handoff_ajax' );

if ( ! function_exists( 'nafcorp_whatsapp_handoff_cleanup' ) ) {
    /**
     * Remove expired references and used references after the retry window.
     */
    function nafcorp_whatsapp_handoff_cleanup() {
        global $wpdb;
        $now         = current_time( 'mysql', true );
        $retry_cutoff = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded cleanup of the plugin's own temporary token table.
        $deleted = $wpdb->query( $wpdb->prepare(
            'DELETE FROM %i WHERE (used_at IS NULL AND expires_at < %s) OR (used_at IS NOT NULL AND used_at < %s) LIMIT 500',
            nafcorp_table( 'whatsapp_handoffs' ),
            $now,
            $retry_cutoff
        ) );
        if ( false === $deleted && defined( 'NAFCORP_DEBUG' ) && NAFCORP_DEBUG ) {
            nafcorp_debug_log( 'Plug ChatBot could not clean up expired WhatsApp handoffs.' );
        }
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_whatsapp_handoff_cleanup', 33 );

add_action(
    'nafcorp_conversations_deleted',
    static function ( $ids ) {
        global $wpdb;
        $ids = array_slice( array_filter( array_map( 'absint', (array) $ids ) ), 0, 500 );
        if ( ! $ids ) {
            return;
        }
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ({$placeholders})", array_merge( array( nafcorp_table( 'whatsapp_handoffs' ) ), $ids ) ) );
    }
);
