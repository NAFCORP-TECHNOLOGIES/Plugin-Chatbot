<?php
/**
 * Widget "Your chats": the visitor's past chats on this website.
 *
 * The list lives in the visitor's own browser (localStorage): each chat is
 * kept as its id and a signed token. The server stores only each chat's
 * visitor-side Trash state; its business conversation record is unchanged.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'NAFCORP_CHAT_LIST_MAX', 20 );
define( 'NAFCORP_CHAT_LIST_TRASH_DAYS', 30 );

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

if ( ! function_exists( 'nafcorp_chat_list_cutoff' ) ) {
    function nafcorp_chat_list_cutoff() {
        return gmdate( 'Y-m-d H:i:s', time() - NAFCORP_CHAT_LIST_TRASH_DAYS * DAY_IN_SECONDS );
    }
}

if ( ! function_exists( 'nafcorp_chat_list_state' ) ) {
    /**
     * Visitor-side state for one signed chat reference.
     *
     * @param int $conversation_id Conversation.
     * @return array|null|WP_Error
     */
    function nafcorp_chat_list_state( $conversation_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $state = $wpdb->get_row( $wpdb->prepare( 'SELECT trashed_at, permanently_deleted_at FROM %i WHERE conversation_id = %d', nafcorp_table( 'visitor_chat_states' ), absint( $conversation_id ) ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'chat_state_read_failed', __( 'Your chat list could not be loaded. Please try again.', 'plug-chatbot' ) );
        }
        return $state ? $state : null;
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

if ( ! function_exists( 'nafcorp_chat_list_known_ids' ) ) {
    /**
     * Existing browser references that may still appear in the widget.
     *
     * @param int[] $ids Conversation ids.
     * @return int[]|WP_Error
     */
    function nafcorp_chat_list_known_ids( array $ids ) {
        global $wpdb;
        $ids = array_slice( array_filter( array_map( 'absint', $ids ) ), 0, NAFCORP_CHAT_LIST_MAX );
        if ( ! $ids ) {
            return array();
        }
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
        $known = $wpdb->get_col( $wpdb->prepare(
            "SELECT c.id FROM %i c LEFT JOIN %i s ON s.conversation_id = c.id WHERE c.channel = %s AND c.id IN ( {$placeholders} ) AND s.permanently_deleted_at IS NULL AND (s.trashed_at IS NULL OR s.trashed_at >= %s)",
            array_merge( array( nafcorp_table( 'conversations' ), nafcorp_table( 'visitor_chat_states' ), 'website' ), $ids, array( nafcorp_chat_list_cutoff() ) )
        ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        if ( $wpdb->last_error ) {
            return new WP_Error( 'chat_state_read_failed', __( 'Your chat list could not be loaded. Please try again.', 'plug-chatbot' ) );
        }
        return array_map( 'intval', (array) $known );
    }
}

if ( ! function_exists( 'nafcorp_chat_list_rows' ) ) {
    /**
     * The visitor's active chats or recoverable trash.
     *
     * @param int[] $ids Conversation ids.
     * @param string $view active | trash.
     * @return array<int, array{id: int, title: string, at: string, open: bool}>
     */
    function nafcorp_chat_list_rows( array $ids, $view = 'active' ) {
        global $wpdb;
        $ids = array_slice( array_filter( array_map( 'absint', $ids ) ), 0, NAFCORP_CHAT_LIST_MAX );
        if ( ! $ids ) {
            return array();
        }
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
        if ( 'trash' === $view ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT c.id, c.first_question, c.status, c.last_message_at, s.trashed_at FROM %i c INNER JOIN %i s ON s.conversation_id = c.id WHERE c.channel = %s AND c.id IN ( {$placeholders} ) AND s.trashed_at >= %s AND s.permanently_deleted_at IS NULL ORDER BY s.trashed_at DESC, c.id DESC LIMIT 20",
                array_merge( array( nafcorp_table( 'conversations' ), nafcorp_table( 'visitor_chat_states' ), 'website' ), $ids, array( nafcorp_chat_list_cutoff() ) )
            ), ARRAY_A );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        } else {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT c.id, c.first_question, c.status, c.last_message_at FROM %i c LEFT JOIN %i s ON s.conversation_id = c.id WHERE c.channel = %s AND c.id IN ( {$placeholders} ) AND s.permanently_deleted_at IS NULL AND s.trashed_at IS NULL ORDER BY c.last_message_at DESC LIMIT 20",
                array_merge( array( nafcorp_table( 'conversations' ), nafcorp_table( 'visitor_chat_states' ), 'website' ), $ids )
            ), ARRAY_A );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        }
        if ( $wpdb->last_error ) {
            return new WP_Error( 'chat_list_read_failed', __( 'Your chat list could not be loaded. Please try again.', 'plug-chatbot' ) );
        }
        $out  = array();
        foreach ( (array) $rows as $row ) {
            $title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $row['first_question'] ) ) );
            $date  = 'trash' === $view ? (string) $row['trashed_at'] : (string) $row['last_message_at'];
            $out[] = array(
                'id'    => (int) $row['id'],
                'title' => '' !== $title ? nafcorp_cut( $title, 60 ) : __( 'New chat', 'plug-chatbot' ),
                'at'    => mysql2date( get_option( 'date_format' ), get_date_from_gmt( $date ) ),
                'open'  => 'open' === $row['status'],
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_chat_list_change_state' ) ) {
    /**
     * Trash, restore, or permanently hide a signed visitor chat reference.
     *
     * @param int    $conversation_id Conversation.
     * @param string $action          trash | restore | delete.
     * @return bool|WP_Error
     */
    function nafcorp_chat_list_change_state( $conversation_id, $action ) {
        global $wpdb;
        $conversation_id = absint( $conversation_id );
        $table           = nafcorp_table( 'visitor_chat_states' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $conversation    = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d AND channel = %s', nafcorp_table( 'conversations' ), $conversation_id, 'website' ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'chat_state_read_failed', __( 'This chat could not be updated. Please try again.', 'plug-chatbot' ) );
        }
        if ( ! $conversation ) {
            return false;
        }

        $state = nafcorp_chat_list_state( $conversation_id );
        if ( is_wp_error( $state ) ) {
            return $state;
        }
        $now    = current_time( 'mysql', true );
        $cutoff = nafcorp_chat_list_cutoff();

        if ( 'trash' === $action ) {
            if ( $state && ( ! empty( $state['permanently_deleted_at'] ) || ( ! empty( $state['trashed_at'] ) && $state['trashed_at'] < $cutoff ) ) ) {
                return false;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $memory_deleted = $wpdb->delete( nafcorp_table( 'conversation_memories' ), array( 'conversation_id' => $conversation_id ), array( '%d' ) );
            if ( false === $memory_deleted ) {
                return new WP_Error( 'chat_memory_delete_failed', __( 'The chat could not be moved to Trash because its saved chat memory could not be cleared. Please try again.', 'plug-chatbot' ) );
            }
        }

        if ( 'trash' === $action ) {
            if ( $state ) {
                if ( ! empty( $state['permanently_deleted_at'] ) ) {
                    return false;
                }
                if ( ! empty( $state['trashed_at'] ) ) {
                    if ( $state['trashed_at'] < $cutoff ) {
                        return false;
                    }
                    $changed = 1;
                } else {
                    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                    $changed = $wpdb->update(
                        $table,
                        array( 'trashed_at' => $now ),
                        array( 'conversation_id' => $conversation_id ),
                        array( '%s' ),
                        array( '%d' )
                    );
                    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                }
            } else {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
                $changed = $wpdb->insert(
                    $table,
                    array( 'conversation_id' => $conversation_id, 'trashed_at' => $now ),
                    array( '%d', '%s' )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
            }
        } elseif ( 'restore' === $action ) {
            if ( ! $state || empty( $state['trashed_at'] ) || $state['trashed_at'] < $cutoff || ! empty( $state['permanently_deleted_at'] ) ) {
                return false;
            }
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $changed = $wpdb->update(
                $table,
                array( 'trashed_at' => null ),
                array( 'conversation_id' => $conversation_id ),
                array( '%s' ),
                array( '%d' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        } elseif ( 'delete' === $action ) {
            if ( ! $state || empty( $state['trashed_at'] ) || $state['trashed_at'] < $cutoff || ! empty( $state['permanently_deleted_at'] ) ) {
                return false;
            }
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $changed = $wpdb->update(
                $table,
                array( 'permanently_deleted_at' => $now ),
                array( 'conversation_id' => $conversation_id ),
                array( '%s' ),
                array( '%d' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        } else {
            return false;
        }

        if ( false === $changed ) {
            return new WP_Error( 'chat_state_write_failed', __( 'This chat could not be updated. Please try again.', 'plug-chatbot' ) );
        }
        return 1 === $changed || 1 === $wpdb->rows_affected;
    }
}

if ( ! function_exists( 'nafcorp_chat_list_open' ) ) {
    /**
     * Continue a past chat: it becomes this browser's current chat, the
     * chatbot starts a fresh thread with its recent messages, and a closed
     * chat opens again.
     *
     * @param int $conversation_id Conversation (token already checked).
     * @return array{messages: array, lastId: int, ref: array|null}|null|WP_Error
     */
    function nafcorp_chat_list_open( $conversation_id ) {
        global $wpdb;
        $conversation_id = absint( $conversation_id );
        $state           = nafcorp_chat_list_state( $conversation_id );
        if ( is_wp_error( $state ) ) {
            return $state;
        }
        if ( $state && ( ! empty( $state['trashed_at'] ) || ! empty( $state['permanently_deleted_at'] ) ) ) {
            return null;
        }
        $table           = nafcorp_table( 'conversations' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM %i WHERE id = %d AND channel = %s', $table, $conversation_id, 'website' ), ARRAY_A );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'chat_open_read_failed', __( 'This chat could not be opened. Please try again.', 'plug-chatbot' ) );
        }
        if ( ! $conversation ) {
            return null;
        }
        if ( 'open' !== $conversation['status'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( $table, array( 'status' => 'open', 'closed_at' => null ), array( 'id' => $conversation_id ), array( '%s', '%s' ), array( '%d' ) );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, user_id, body FROM %i WHERE conversation_id = %d AND sender IN (%s, %s, %s) AND flag <> %s ORDER BY id DESC LIMIT 100', nafcorp_table( 'messages' ), $conversation_id, 'visitor', 'ai', 'agent', 'team_only' ), ARRAY_A ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'chat_open_read_failed', __( 'This chat could not be opened. Please try again.', 'plug-chatbot' ) );
        }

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
     * Widget: list, open, trash, restore, or permanently hide.
     */
    function nafcorp_chat_list_ajax() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );

        if ( ! nafcorp_chat_list_enabled() ) {
            wp_send_json_error( array( 'error' => __( 'This is not available.', 'plug-chatbot' ) ), 403 );
            return;
        }
        $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'list';
        $limits = array( 'list' => 30, 'open' => 10, 'trash' => 10, 'restore' => 10, 'delete' => 10 );
        if ( ! isset( $limits[ $op ] ) ) {
            wp_send_json_error( array( 'error' => __( 'This action is not available.', 'plug-chatbot' ) ), 400 );
            return;
        }
        if ( ! nafcorp_rate_limit_check( 'chat_list_' . $op, $limits[ $op ], 60 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ), 429 );
            return;
        }

        if ( in_array( $op, array( 'open', 'trash', 'restore', 'delete' ), true ) ) {
            $id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
            $token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
            if ( ! nafcorp_chat_ref_ok( $id, $token ) ) {
                wp_send_json_error( array( 'error' => __( 'This chat is no longer available.', 'plug-chatbot' ) ), 404 );
                return;
            }
            if ( 'open' === $op ) {
                $chat = nafcorp_chat_list_open( $id );
                if ( is_wp_error( $chat ) ) {
                    wp_send_json_error( array( 'error' => $chat->get_error_message() ), 500 );
                    return;
                }
                if ( ! $chat ) {
                    wp_send_json_error( array( 'error' => __( 'This chat is no longer available.', 'plug-chatbot' ) ), 404 );
                    return;
                }
                wp_send_json_success( $chat );
                return;
            }
            $changed = nafcorp_chat_list_change_state( $id, $op );
            if ( is_wp_error( $changed ) ) {
                wp_send_json_error( array( 'error' => $changed->get_error_message() ), 500 );
                return;
            }
            if ( ! $changed ) {
                wp_send_json_error( array( 'error' => __( 'This chat can no longer be changed.', 'plug-chatbot' ) ), 404 );
                return;
            }
            wp_send_json_success( array( 'id' => $id ) );
            return;
        }

        $raw = isset( $_POST['refs'] ) ? sanitize_text_field( wp_unslash( $_POST['refs'] ) ) : '';
        $view = isset( $_POST['view'] ) && 'trash' === sanitize_key( wp_unslash( $_POST['view'] ) ) ? 'trash' : 'active';
        $ids = nafcorp_chat_list_refs( $raw );
        $chats = nafcorp_chat_list_rows( $ids, $view );
        $known = nafcorp_chat_list_known_ids( $ids );
        if ( is_wp_error( $chats ) || is_wp_error( $known ) ) {
            $error = is_wp_error( $chats ) ? $chats : $known;
            wp_send_json_error( array( 'error' => $error->get_error_message() ), 500 );
            return;
        }
        $current_id    = absint( nafcorp_current_conversation_id( false ) );
        $current_state = $current_id ? nafcorp_chat_list_state( $current_id ) : null;
        if ( is_wp_error( $current_state ) ) {
            wp_send_json_error( array( 'error' => $current_state->get_error_message() ), 500 );
            return;
        }
        $current_ref = $current_state && ( ! empty( $current_state['trashed_at'] ) || ! empty( $current_state['permanently_deleted_at'] ) )
            ? null
            : nafcorp_chat_ref( $current_id );
        wp_send_json_success(
            array(
                'chats'   => $chats,
                'known'   => $known,
                'current' => $current_ref,
            )
        );
    }
}
add_action( 'wp_ajax_nafcorp_chat_list', 'nafcorp_chat_list_ajax' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_list', 'nafcorp_chat_list_ajax' );

if ( ! function_exists( 'nafcorp_chat_list_purge_states' ) ) {
    /**
     * Remove visitor-state tombstones after their business conversation is gone.
     */
    function nafcorp_chat_list_purge_states() {
        global $wpdb;
        $cutoff = nafcorp_chat_list_cutoff();
        for ( $i = 0; $i < 20; $i++ ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes expired state for conversations no longer in the plugin's conversation table.
            $deleted = $wpdb->query( $wpdb->prepare(
                'DELETE FROM %i WHERE conversation_id NOT IN ( SELECT id FROM %i ) AND ( ( trashed_at IS NOT NULL AND trashed_at < %s ) OR ( permanently_deleted_at IS NOT NULL AND permanently_deleted_at < %s ) ) LIMIT 200',
                nafcorp_table( 'visitor_chat_states' ),
                nafcorp_table( 'conversations' ),
                $cutoff,
                $cutoff
            ) );
            if ( false === $deleted ) {
                if ( defined( 'NAFCORP_DEBUG' ) && NAFCORP_DEBUG ) {
                    nafcorp_debug_log( 'Plug ChatBot could not purge expired visitor chat states.' );
                }
                return;
            }
            if ( $deleted < 200 ) {
                break;
            }
        }
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_chat_list_purge_states', 32 );
