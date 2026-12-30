<?php
/**
 * Widget "Your chats": the visitor's past chats on this website.
 *
 * The list lives in the visitor's own browser (localStorage): each chat is
 * kept as its id and a signed token. No extra cookie and no new data are
 * stored on the server; the server only checks the token before it shows or
 * continues a chat. Renaming and removing a chat change only that list.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'NAFCORP_CHAT_LIST_MAX', 20 );

if ( ! function_exists( 'nafcorp_chat_list_enabled' ) ) {
    /**
     * Whether the widget shows "Your chats".
     *
     * @param array|null $settings Settings (default: live chatbot).
     * @return bool
     */
    function nafcorp_chat_list_enabled( $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }
        return (bool) nafcorp_setting( $settings, 'chat_list_enabled' ) && nafcorp_saving_conversations();
    }
}

if ( ! function_exists( 'nafcorp_chat_ref_token' ) ) {
    /**
     * The token that lets this browser open one of its chats.
     *
     * @param int $conversation_id Conversation.
     * @return string 32 characters.
     */
    function nafcorp_chat_ref_token( $conversation_id ) {
        return substr( hash_hmac( 'sha256', 'nafcorp-chat-list|' . absint( $conversation_id ), wp_salt( 'auth' ) ), 0, 32 );
    }
}

if ( ! function_exists( 'nafcorp_chat_ref' ) ) {
    /**
     * Id and token of a chat for the widget's list, or null.
     *
     * @param int $conversation_id Conversation.
     * @return array{id: int, token: string}|null
     */
    function nafcorp_chat_ref( $conversation_id ) {
        $conversation_id = absint( $conversation_id );
        if ( $conversation_id <= 0 || ! nafcorp_chat_list_enabled() || ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) ) {
            return null;
        }
        return array(
            'id'    => $conversation_id,
            'token' => nafcorp_chat_ref_token( $conversation_id ),
        );
    }
}

if ( ! function_exists( 'nafcorp_chat_ref_ok' ) ) {
    /**
     * @param int    $conversation_id Conversation.
     * @param string $token           Token from the browser.
     * @return bool
     */
    function nafcorp_chat_ref_ok( $conversation_id, $token ) {
        $conversation_id = absint( $conversation_id );
        return $conversation_id > 0 && is_string( $token ) && 32 === strlen( $token ) && hash_equals( nafcorp_chat_ref_token( $conversation_id ), $token );
    }
}

if ( ! function_exists( 'nafcorp_chat_list_refs' ) ) {
    /**
     * Read the list the widget sent (JSON), keeping only good tokens.
     *
     * @param string $raw JSON: [{id, token}, ...].
     * @return int[] Conversation ids, in the order sent.
     */
    function nafcorp_chat_list_refs( $raw ) {
        $items = json_decode( (string) $raw, true );
        $ids   = array();
        foreach ( is_array( $items ) ? array_slice( $items, 0, NAFCORP_CHAT_LIST_MAX ) : array() as $item ) {
            if ( is_array( $item ) && isset( $item['id'], $item['token'] ) && nafcorp_chat_ref_ok( $item['id'], (string) $item['token'] ) ) {
                $ids[] = absint( $item['id'] );
            }
        }
        return array_values( array_unique( $ids ) );
    }
}

if ( ! function_exists( 'nafcorp_chat_list_rows' ) ) {
    /**
     * The chats to show: website chats that still exist (deleted chats drop out).
     *
     * @param int[] $ids Conversation ids.
     * @return array<int, array{id: int, title: string, at: string, open: bool}>
     */
    function nafcorp_chat_list_rows( array $ids ) {
        global $wpdb;
        $ids = array_slice( array_filter( array_map( 'absint', $ids ) ), 0, NAFCORP_CHAT_LIST_MAX );
        if ( ! $ids ) {
            return array();
        }
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only %d markers, one per id.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, first_question, status, last_message_at FROM %i WHERE channel = %s AND id IN ( {$placeholders} ) ORDER BY last_message_at DESC LIMIT 20", array_merge( array( nafcorp_table( 'conversations' ), 'website' ), $ids ) ), ARRAY_A );
        $out  = array();
        foreach ( (array) $rows as $row ) {
            $title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $row['first_question'] ) ) );
            $out[] = array(
                'id'    => (int) $row['id'],
                'title' => '' !== $title ? nafcorp_cut( $title, 60 ) : __( 'New chat', 'plug-chatbot' ),
                'at'    => mysql2date( get_option( 'date_format' ), get_date_from_gmt( (string) $row['last_message_at'] ) ),
                'open'  => 'open' === $row['status'],
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_chat_list_open' ) ) {
    /**
     * Continue a past chat: it becomes this browser's current chat, the
     * chatbot starts a fresh thread with its recent messages, and a closed
     * chat opens again.
     *
     * @param int $conversation_id Conversation (token already checked).
     * @return array{messages: array, lastId: int, ref: array|null}|null
     */
    function nafcorp_chat_list_open( $conversation_id ) {
        global $wpdb;
        $conversation_id = absint( $conversation_id );
        $table           = nafcorp_table( 'conversations' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM %i WHERE id = %d AND channel = %s', $table, $conversation_id, 'website' ), ARRAY_A );
        if ( ! $conversation ) {
            return null;
        }
        if ( 'open' !== $conversation['status'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( $table, array( 'status' => 'open', 'closed_at' => null ), array( 'id' => $conversation_id ), array( '%s', '%s' ), array( '%d' ) );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, user_id, body FROM %i WHERE conversation_id = %d AND sender IN (%s, %s, %s) AND flag <> %s ORDER BY id DESC LIMIT 100', nafcorp_table( 'messages' ), $conversation_id, 'visitor', 'ai', 'agent', 'team_only' ), ARRAY_A ) );

        $messages = array();
        $history  = array();
        $last     = 0;
        foreach ( $rows as $row ) {
            $last = max( $last, (int) $row['id'] );
            $body = (string) $row['body'];
            if ( 'visitor' === $row['sender'] ) {
                $messages[] = array( 'role' => 'user', 'text' => $body );
                $history[]  = array( 'role' => 'user', 'content' => $body );
            } elseif ( 'ai' === $row['sender'] ) {
                $messages[] = array( 'role' => 'bot', 'text' => $body );
                $history[]  = array( 'role' => 'assistant', 'content' => $body );
            } else {
                $who        = function_exists( 'nafcorp_inbox_agent_name' ) ? nafcorp_inbox_agent_name( (int) $row['user_id'] ) : '';
                $messages[] = array( 'role' => 'team', 'text' => $body, 'who' => $who, 'id' => (int) $row['id'] );
                $history[]  = array( 'role' => 'team', 'content' => $body );
            }
        }

        // A new thread for the AI: the old response chain may be gone.
        nafcorp_state_delete_keys(
            array(
                nafcorp_get_provider_response_state_key( 'openai' ),
                nafcorp_get_provider_response_state_key( 'xai' ),
                'convmem',
            )
        );
        nafcorp_state_set( 'nafcorp_conversation_id', $conversation_id );
        nafcorp_set_session_chat_history( $history );

        return array(
            'messages' => $messages,
            'lastId'   => $last,
            'ref'      => nafcorp_chat_ref( $conversation_id ),
        );
    }
}

if ( ! function_exists( 'nafcorp_chat_list_ajax' ) ) {
    /**
     * Widget: list | open.
     */
    function nafcorp_chat_list_ajax() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );

        if ( ! nafcorp_chat_list_enabled() ) {
            wp_send_json_error( array( 'error' => __( 'This is not available.', 'plug-chatbot' ) ), 403 );
            return;
        }
        $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'list';
        if ( ! nafcorp_rate_limit_check( 'chat_list_' . ( 'open' === $op ? 'open' : 'list' ), 'open' === $op ? 10 : 30, 60 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ), 429 );
            return;
        }

        if ( 'open' === $op ) {
            $id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
            $token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
            $chat  = nafcorp_chat_ref_ok( $id, $token ) ? nafcorp_chat_list_open( $id ) : null;
            if ( ! $chat ) {
                wp_send_json_error( array( 'error' => __( 'This chat is no longer available.', 'plug-chatbot' ) ), 404 );
                return;
            }
            wp_send_json_success( $chat );
            return;
        }

        $raw = isset( $_POST['refs'] ) ? sanitize_text_field( wp_unslash( $_POST['refs'] ) ) : '';
        wp_send_json_success(
            array(
                'chats'   => nafcorp_chat_list_rows( nafcorp_chat_list_refs( $raw ) ),
                'current' => nafcorp_chat_ref( nafcorp_current_conversation_id( false ) ),
            )
        );
    }
}
add_action( 'wp_ajax_nafcorp_chat_list', 'nafcorp_chat_list_ajax' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_list', 'nafcorp_chat_list_ajax' );
