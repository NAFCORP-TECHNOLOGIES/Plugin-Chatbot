<?php
/**
 * Conversations inbox: team takeover, replies, assignment, priority,
 * private notes, tags and saved replies. Same rules as the PluginChatBot app.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ limits */

if ( ! defined( 'NAFCORP_INBOX_REPLY_MAX' ) ) {
    define( 'NAFCORP_INBOX_REPLY_MAX', 5000 );
}
if ( ! defined( 'NAFCORP_INBOX_NOTE_MAX' ) ) {
    define( 'NAFCORP_INBOX_NOTE_MAX', 2000 );
}

if ( ! function_exists( 'nafcorp_inbox_priorities' ) ) {
    function nafcorp_inbox_priorities() {
        return array(
            'low'    => __( 'Low', 'plug-chatbot' ),
            'normal' => __( 'Normal', 'plug-chatbot' ),
            'high'   => __( 'High', 'plug-chatbot' ),
            'urgent' => __( 'Urgent', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_tag_colors' ) ) {
    /**
     * The 8 tag colours (same as the app).
     */
    function nafcorp_inbox_tag_colors() {
        return array(
            'red'    => '#dc2626',
            'orange' => '#ea580c',
            'amber'  => '#ca8a04',
            'green'  => '#16a34a',
            'teal'   => '#0d9488',
            'blue'   => '#2563eb',
            'purple' => '#9333ea',
            'gray'   => '#64748b',
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_capability' ) ) {
    /**
     * Who may use the inbox.
     */
    function nafcorp_inbox_capability() {
        return (string) apply_filters( 'nafcorp_inbox_capability', defined( 'NAFCORP_AGENT_CAP' ) ? NAFCORP_AGENT_CAP : 'manage_options' );
    }
}

if ( ! function_exists( 'nafcorp_inbox_team_members' ) ) {
    /**
     * People who can be assigned a conversation (max 100).
     *
     * @return array<int,string> user id => display name.
     */
    function nafcorp_inbox_team_members() {
        $users = get_users(
            array(
                'capability__in' => array_unique( array( nafcorp_inbox_capability(), 'manage_options' ) ),
                'number'         => 100,
                'orderby'        => 'display_name',
                'fields'         => array( 'ID', 'display_name' ),
            )
        );
        $out   = array();
        foreach ( $users as $user ) {
            $out[ (int) $user->ID ] = (string) $user->display_name;
        }
        return $out;
    }
}

/* ------------------------------------------------------------------ conversation */

if ( ! function_exists( 'nafcorp_inbox_get' ) ) {
    function nafcorp_inbox_get( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), absint( $id ) ), ARRAY_A );
        return $row ? $row : null;
    }
}

if ( ! function_exists( 'nafcorp_inbox_update' ) ) {
    /**
     * Update conversation columns. NULL values are written as SQL NULL.
     */
    function nafcorp_inbox_update( $id, $fields ) {
        global $wpdb;
        $sets   = array();
        $values = array();
        foreach ( $fields as $column => $value ) {
            $column = preg_replace( '/[^a-z_]/', '', (string) $column );
            if ( '' === $column ) {
                continue;
            }
            if ( null === $value ) {
                $sets[] = "`{$column}` = NULL";
            } elseif ( is_int( $value ) ) {
                $sets[]   = "`{$column}` = %d";
                $values[] = $value;
            } else {
                $sets[]   = "`{$column}` = %s";
                $values[] = (string) $value;
            }
        }
        if ( ! $sets ) {
            return false;
        }
        $values[] = absint( $id );
        $sql      = 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return false !== $wpdb->query( $wpdb->prepare( $sql, array_merge( array( nafcorp_table( 'conversations' ) ), $values ) ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_add_message' ) ) {
    /**
     * Add a message to a conversation by ID (team replies and system lines).
     *
     * @return int Message ID, 0 on failure.
     */
    function nafcorp_inbox_add_message( $conversation_id, $sender, $body, $user_id = 0, $flag = '' ) {
        global $wpdb;
        $body = trim( (string) $body );
        if ( '' === $body || ! in_array( $sender, array( 'agent', 'system' ), true ) ) {
            return 0;
        }
        $now = nafcorp_now();
        $ok  = $wpdb->insert(
            nafcorp_table( 'messages' ),
            array(
                'conversation_id' => absint( $conversation_id ),
                'sender'          => $sender,
                'user_id'         => absint( $user_id ),
                'body'            => $body,
                'flag'            => sanitize_key( (string) $flag ),
                'created_at'      => $now,
            ),
            array( '%d', '%s', '%d', '%s', '%s', '%s' )
        );
        if ( ! $ok ) {
            return 0;
        }
        $message_id = (int) $wpdb->insert_id;
        $preview    = nafcorp_truncate_text( preg_replace( '/\s+/', ' ', $body ), 250 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET message_count = message_count + 1, agent_message_count = agent_message_count + %d, last_message = %s, last_message_at = %s WHERE id = %d',
                nafcorp_table( 'conversations' ),
                'agent' === $sender ? 1 : 0,
                $preview,
                $now,
                absint( $conversation_id )
            )
        );
        return $message_id;
    }
}

if ( ! function_exists( 'nafcorp_inbox_agent_name' ) ) {
    /**
     * The name a visitor sees for a team member: first name, else display name.
     */
    function nafcorp_inbox_agent_name( $user_id ) {
        $user = get_userdata( absint( $user_id ) );
        if ( ! $user ) {
            return __( 'Team', 'plug-chatbot' );
        }
        $first = trim( (string) $user->first_name );
        return '' !== $first ? $first : (string) $user->display_name;
    }
}

if ( ! function_exists( 'nafcorp_inbox_take_over' ) ) {
    /**
     * A team member takes the chat: the AI stops answering.
     */
    function nafcorp_inbox_take_over( $id, $user_id ) {
        $conversation = nafcorp_inbox_get( $id );
        if ( ! $conversation ) {
            return false;
        }
        $fields = array(
            'handled_by' => 'team',
            'ai_enabled' => 0,
            'status'     => 'open',
            'closed_at'  => null,
        );
        if ( 0 === (int) $conversation['assignee_id'] ) {
            $fields['assignee_id'] = absint( $user_id );
        }
        if ( empty( $conversation['handoff_at'] ) ) {
            $fields['handoff_at'] = nafcorp_now();
        }
        nafcorp_inbox_update( $id, $fields );
        if ( 'team' !== $conversation['handled_by'] ) {
            /* translators: %s: team member's first name. */
            nafcorp_inbox_add_message( $id, 'system', sprintf( __( '%s joined the chat.', 'plug-chatbot' ), nafcorp_inbox_agent_name( $user_id ) ), $user_id );
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_inbox_return_to_ai' ) ) {
    function nafcorp_inbox_return_to_ai( $id ) {
        $conversation = nafcorp_inbox_get( $id );
        if ( ! $conversation ) {
            return false;
        }
        nafcorp_inbox_update(
            $id,
            array(
                'handled_by'    => 'ai',
                'ai_enabled'    => 1,
                'waiting_since' => null,
            )
        );
        if ( 'ai' !== $conversation['handled_by'] ) {
            nafcorp_inbox_save_team_context( $id );
            nafcorp_inbox_add_message( $id, 'system', __( 'The AI assistant is answering again.', 'plug-chatbot' ) );
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_inbox_save_team_context' ) ) {
    /**
     * When the team hands a chat back, keep what was said since the AI last
     * answered (max 12 messages x 500 characters) so the AI's next reply knows
     * it. Used once, kept 2 days.
     */
    function nafcorp_inbox_save_team_context( $id ) {
        global $wpdb;
        $table = nafcorp_table( 'messages' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM %i WHERE conversation_id = %d AND sender = 'ai'", $table, absint( $id ) ) );
        $rows  = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( "SELECT sender, user_id, body FROM %i WHERE conversation_id = %d AND id > %d AND sender IN ('visitor','agent') ORDER BY id DESC LIMIT 12", $table, absint( $id ), $after ), ARRAY_A ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! in_array( 'agent', wp_list_pluck( $rows, 'sender' ), true ) ) {
            delete_transient( 'nafcorp_team_ctx_' . absint( $id ) );
            return '';
        }
        $lines = array();
        foreach ( $rows as $row ) {
            $who     = 'agent' === $row['sender'] ? 'Team (' . nafcorp_inbox_agent_name( (int) $row['user_id'] ) . ')' : 'Visitor';
            $lines[] = $who . ': ' . nafcorp_truncate_text( trim( preg_replace( '/\s+/', ' ', (string) $row['body'] ) ), 500 );
        }
        $text = implode( "\n", $lines );
        set_transient( 'nafcorp_team_ctx_' . absint( $id ), $text, 2 * DAY_IN_SECONDS );
        return $text;
    }
}

if ( ! function_exists( 'nafcorp_inbox_take_team_context' ) ) {
    /**
     * The saved team part of this visitor's chat as an instruction block, once.
     */
    function nafcorp_inbox_take_team_context( $id = 0 ) {
        $id = $id > 0 ? absint( $id ) : ( function_exists( 'nafcorp_current_conversation_id' ) ? (int) nafcorp_current_conversation_id( false ) : 0 );
        if ( $id <= 0 ) {
            return '';
        }
        $text = get_transient( 'nafcorp_team_ctx_' . $id );
        if ( ! is_string( $text ) || '' === $text ) {
            return '';
        }
        delete_transient( 'nafcorp_team_ctx_' . $id );
        return "WHILE A PERSON FROM THE TEAM HANDLED THIS CHAT, these messages were exchanged. The visitor already saw them. Continue from here, keep any promise the team made, and do not repeat them:\n<team_chat>\n"
            . str_ireplace( array( '<team_chat>', '</team_chat>' ), '', $text ) . "\n</team_chat>";
    }
}

if ( ! function_exists( 'nafcorp_inbox_assign' ) ) {
    /**
     * Assign to a team member; 0 = nobody.
     */
    function nafcorp_inbox_assign( $id, $user_id ) {
        $user_id = absint( $user_id );
        if ( $user_id > 0 && ! user_can( $user_id, nafcorp_inbox_capability() ) ) {
            return false;
        }
        $conversation = nafcorp_inbox_get( $id );
        if ( ! $conversation ) {
            return false;
        }
        $done = nafcorp_inbox_update( $id, array( 'assignee_id' => $user_id ) );
        if ( $done && $user_id > 0 && (int) $conversation['assignee_id'] !== $user_id ) {
            /**
             * A chat was assigned to a team member (team notifications).
             *
             * @param int $id      Conversation.
             * @param int $user_id Team member.
             */
            do_action( 'nafcorp_conversation_assigned', (int) $id, $user_id );
        }
        return $done;
    }
}

if ( ! function_exists( 'nafcorp_inbox_set_priority' ) ) {
    function nafcorp_inbox_set_priority( $id, $priority ) {
        $priority = sanitize_key( (string) $priority );
        if ( ! isset( nafcorp_inbox_priorities()[ $priority ] ) || ! nafcorp_inbox_get( $id ) ) {
            return false;
        }
        return nafcorp_inbox_update( $id, array( 'priority' => $priority ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_set_status' ) ) {
    /**
     * Close or reopen. Closing also hands the chat back to the AI, so a new
     * message from the visitor is answered.
     */
    function nafcorp_inbox_set_status( $id, $status ) {
        if ( ! in_array( $status, array( 'open', 'closed' ), true ) || ! nafcorp_inbox_get( $id ) ) {
            return false;
        }
        if ( 'closed' === $status ) {
            $done = nafcorp_inbox_update(
                $id,
                array(
                    'status'        => 'closed',
                    'closed_at'     => nafcorp_now(),
                    'waiting_since' => null,
                    'handled_by'    => 'ai',
                    'ai_enabled'    => 1,
                )
            );
            if ( $done ) {
                do_action( 'nafcorp_conversation_closed', (int) $id );
            }
            return $done;
        }
        return nafcorp_inbox_update( $id, array( 'status' => 'open', 'closed_at' => null ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_fill_placeholders' ) ) {
    /**
     * Placeholders in a reply (saved replies use them), as in the app:
     * {customer_name}, {agent_name} and {business_name}. The older {name},
     * {first_name} and {email} still work in replies saved before.
     *
     * @param string $text         Reply.
     * @param array  $conversation Conversation row.
     * @param int    $user_id      Team member who sends it (0 = current user).
     * @return string
     */
    function nafcorp_inbox_fill_placeholders( $text, $conversation, $user_id = 0 ) {
        $name     = trim( (string) ( $conversation['visitor_name'] ?? '' ) );
        $first    = '' !== $name ? strtok( $name, ' ' ) : '';
        $there    = __( 'there', 'plug-chatbot' );
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $business = trim( sanitize_text_field( (string) nafcorp_setting( is_array( $settings ) ? $settings : array(), 'bot_name' ) ) );
        $business = '' !== $business ? $business : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
        return strtr(
            (string) $text,
            array(
                '{customer_name}' => '' !== $name ? $name : $there,
                '{agent_name}'    => nafcorp_inbox_agent_name( $user_id > 0 ? $user_id : get_current_user_id() ),
                '{business_name}' => $business,
                '{name}'          => '' !== $name ? $name : $there,
                '{first_name}'    => '' !== $first ? $first : $there,
                '{email}'         => (string) ( $conversation['visitor_email'] ?? '' ),
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_agent_reply' ) ) {
    /**
     * A team member replies. Replying takes the chat over from the AI.
     *
     * @return int|WP_Error Message ID.
     */
    function nafcorp_inbox_agent_reply( $id, $user_id, $body ) {
        $conversation = nafcorp_inbox_get( $id );
        if ( ! $conversation ) {
            return new WP_Error( 'not_found', __( 'Conversation not found.', 'plug-chatbot' ) );
        }
        $body = trim( sanitize_textarea_field( (string) $body ) );
        if ( '' === $body ) {
            return new WP_Error( 'empty', __( 'Write a reply first.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $body ) > NAFCORP_INBOX_REPLY_MAX ) {
            return new WP_Error( 'too_long', __( 'The reply is too long.', 'plug-chatbot' ) );
        }
        nafcorp_inbox_take_over( $id, $user_id );
        $message_id = nafcorp_inbox_add_message( $id, 'agent', nafcorp_inbox_fill_placeholders( $body, $conversation, $user_id ), $user_id );
        if ( $message_id <= 0 ) {
            return new WP_Error( 'failed', __( 'The reply could not be saved.', 'plug-chatbot' ) );
        }
        nafcorp_inbox_update( $id, array( 'waiting_since' => null, 'team_seen_id' => $message_id ) );
        // WhatsApp, Messenger and Instagram chats send the reply to the app.
        do_action( 'nafcorp_inbox_agent_replied', (int) $id, $message_id, nafcorp_inbox_fill_placeholders( $body, $conversation, $user_id ) );
        return $message_id;
    }
}

if ( ! function_exists( 'nafcorp_inbox_messages_after' ) ) {
    /**
     * Messages newer than an ID (for live updates). Uses the
     * (conversation_id, id) index; at most 100 rows.
     */
    function nafcorp_inbox_messages_after( $id, $after_id = 0, $limit = 100 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, sender, user_id, body, flag, created_at FROM %i WHERE conversation_id = %d AND id > %d ORDER BY id ASC LIMIT %d',
                nafcorp_table( 'messages' ),
                absint( $id ),
                absint( $after_id ),
                max( 1, min( 500, (int) $limit ) )
            ),
            ARRAY_A
        );
        return (array) $rows;
    }
}

if ( ! function_exists( 'nafcorp_inbox_mark_seen' ) ) {
    function nafcorp_inbox_mark_seen( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE conversation_id = %d', nafcorp_table( 'messages' ), absint( $id ) ) );
        return nafcorp_inbox_update( $id, array( 'team_seen_id' => $max ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_unread_counts' ) ) {
    /**
     * Count visitor messages newer than the team's seen id for a bounded set
     * of conversations.
     *
     * @param int[] $conversation_ids Conversation IDs.
     * @return array<int,int>|WP_Error Conversation ID to unread count.
     */
    function nafcorp_inbox_unread_counts( $conversation_ids ) {
        global $wpdb;

        $ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $conversation_ids ) ) ) ), 0, 25 );
        if ( ! $ids ) {
            return array();
        }

        $counts       = array_fill_keys( $ids, 0 );
        $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.id AS conversation_id, COUNT(m.id) AS unread_count FROM %i c LEFT JOIN %i m ON m.conversation_id = c.id AND m.id > c.team_seen_id AND m.sender = %s WHERE c.id IN ({$placeholders}) GROUP BY c.id",
            array_merge( array( nafcorp_table( 'conversations' ), nafcorp_table( 'messages' ), 'visitor' ), $ids )
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        if ( $wpdb->last_error ) {
            return new WP_Error( 'inbox_unread_read_failed', __( 'Unread conversation counts could not be loaded. Please try again.', 'plug-chatbot' ) );
        }
        foreach ( (array) $rows as $row ) {
            $id = absint( $row['conversation_id'] );
            if ( isset( $counts[ $id ] ) ) {
                $counts[ $id ] = absint( $row['unread_count'] );
            }
        }
        return $counts;
    }
}

/* ------------------------------------------------------------------ notes */

if ( ! function_exists( 'nafcorp_inbox_add_note' ) ) {
    /**
     * Private note: only the team sees it.
     *
     * @return int|WP_Error Note ID.
     */
    function nafcorp_inbox_add_note( $id, $user_id, $body ) {
        global $wpdb;
        $body = trim( sanitize_textarea_field( (string) $body ) );
        if ( '' === $body ) {
            return new WP_Error( 'empty', __( 'Write a note first.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $body ) > NAFCORP_INBOX_NOTE_MAX ) {
            return new WP_Error( 'too_long', __( 'Notes can be up to 2,000 characters.', 'plug-chatbot' ) );
        }
        if ( ! nafcorp_inbox_get( $id ) ) {
            return new WP_Error( 'not_found', __( 'Conversation not found.', 'plug-chatbot' ) );
        }
        $wpdb->insert(
            nafcorp_table( 'notes' ),
            array(
                'conversation_id' => absint( $id ),
                'user_id'         => absint( $user_id ),
                'body'            => $body,
                'created_at'      => nafcorp_now(),
            ),
            array( '%d', '%d', '%s', '%s' )
        );
        return (int) $wpdb->insert_id;
    }
}

if ( ! function_exists( 'nafcorp_inbox_notes' ) ) {
    function nafcorp_inbox_notes( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, body, created_at, updated_at FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT 100', nafcorp_table( 'notes' ), absint( $id ) ), ARRAY_A );
    }
}

if ( ! function_exists( 'nafcorp_inbox_delete_note' ) ) {
    function nafcorp_inbox_delete_note( $note_id ) {
        global $wpdb;
        return (bool) $wpdb->delete( nafcorp_table( 'notes' ), array( 'id' => absint( $note_id ) ), array( '%d' ) );
    }
}

/* ------------------------------------------------------------------ tags */

if ( ! function_exists( 'nafcorp_inbox_tags' ) ) {
    /**
     * All tags, by name (max 50).
     */
    function nafcorp_inbox_tags() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, color FROM %i ORDER BY name ASC LIMIT 50', nafcorp_table( 'tags' ) ), ARRAY_A );
    }
}

if ( ! function_exists( 'nafcorp_inbox_create_tag' ) ) {
    /**
     * @return int|WP_Error Tag ID (the existing one if the name is taken).
     */
    function nafcorp_inbox_create_tag( $name, $color = 'blue' ) {
        global $wpdb;
        $name  = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
        $color = sanitize_key( (string) $color );
        if ( '' === $name ) {
            return new WP_Error( 'empty', __( 'Give the tag a name.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $name ) > 40 ) {
            return new WP_Error( 'too_long', __( 'Tag names can be up to 40 characters.', 'plug-chatbot' ) );
        }
        if ( ! isset( nafcorp_inbox_tag_colors()[ $color ] ) ) {
            $color = 'blue';
        }
        $table = nafcorp_table( 'tags' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE LOWER(name) = LOWER(%s) LIMIT 1', $table, $name ) );
        if ( $existing > 0 ) {
            return $existing;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) >= 50 ) {
            return new WP_Error( 'limit', __( 'You can have up to 50 tags.', 'plug-chatbot' ) );
        }
        $wpdb->insert( $table, array( 'name' => $name, 'color' => $color, 'created_at' => nafcorp_now() ), array( '%s', '%s', '%s' ) );
        return (int) $wpdb->insert_id;
    }
}

if ( ! function_exists( 'nafcorp_inbox_delete_tag' ) ) {
    function nafcorp_inbox_delete_tag( $tag_id ) {
        global $wpdb;
        $wpdb->delete( nafcorp_table( 'conversation_tags' ), array( 'tag_id' => absint( $tag_id ) ), array( '%d' ) );
        return (bool) $wpdb->delete( nafcorp_table( 'tags' ), array( 'id' => absint( $tag_id ) ), array( '%d' ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_conversation_tag_ids' ) ) {
    function nafcorp_inbox_conversation_tag_ids( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT tag_id FROM %i WHERE conversation_id = %d LIMIT 10', nafcorp_table( 'conversation_tags' ), absint( $id ) ) ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_set_conversation_tags' ) ) {
    /**
     * Replace a conversation's tags (max 10; unknown IDs dropped).
     */
    function nafcorp_inbox_set_conversation_tags( $id, $tag_ids ) {
        global $wpdb;
        if ( ! nafcorp_inbox_get( $id ) ) {
            return false;
        }
        $known   = array_map( 'intval', wp_list_pluck( nafcorp_inbox_tags(), 'id' ) );
        $tag_ids = array_slice( array_values( array_intersect( array_unique( array_map( 'absint', (array) $tag_ids ) ), $known ) ), 0, 10 );
        $table   = nafcorp_table( 'conversation_tags' );
        $wpdb->delete( $table, array( 'conversation_id' => absint( $id ) ), array( '%d' ) );
        foreach ( $tag_ids as $tag_id ) {
            $wpdb->insert( $table, array( 'conversation_id' => absint( $id ), 'tag_id' => $tag_id ), array( '%d', '%d' ) );
        }
        return true;
    }
}

/* ------------------------------------------------------------------ saved replies */

if ( ! function_exists( 'nafcorp_inbox_saved_replies' ) ) {
    function nafcorp_inbox_saved_replies() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, body FROM %i ORDER BY title ASC LIMIT 200', nafcorp_table( 'saved_replies' ) ), ARRAY_A );
    }
}

if ( ! function_exists( 'nafcorp_inbox_save_reply' ) ) {
    /**
     * Create (id 0) or update a saved reply.
     *
     * @return int|WP_Error Saved reply ID.
     */
    function nafcorp_inbox_save_reply( $reply_id, $title, $body ) {
        global $wpdb;
        $title = trim( sanitize_text_field( (string) $title ) );
        $body  = trim( sanitize_textarea_field( (string) $body ) );
        if ( '' === $title || '' === $body ) {
            return new WP_Error( 'empty', __( 'Add a title and the reply text.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $title ) > 80 || nafcorp_message_length( $body ) > 2000 ) {
            return new WP_Error( 'too_long', __( 'Titles can be up to 80 characters and replies up to 2,000.', 'plug-chatbot' ) );
        }
        $table = nafcorp_table( 'saved_replies' );
        $now   = nafcorp_now();
        if ( absint( $reply_id ) > 0 ) {
            $done = $wpdb->update( $table, array( 'title' => $title, 'body' => $body, 'updated_at' => $now ), array( 'id' => absint( $reply_id ) ), array( '%s', '%s', '%s' ), array( '%d' ) );
            return false === $done ? new WP_Error( 'failed', __( 'Could not save.', 'plug-chatbot' ) ) : absint( $reply_id );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) >= 200 ) {
            return new WP_Error( 'limit', __( 'You can have up to 200 saved replies.', 'plug-chatbot' ) );
        }
        $wpdb->insert( $table, array( 'title' => $title, 'body' => $body, 'created_at' => $now, 'updated_at' => $now ), array( '%s', '%s', '%s', '%s' ) );
        return (int) $wpdb->insert_id;
    }
}

if ( ! function_exists( 'nafcorp_inbox_delete_reply' ) ) {
    function nafcorp_inbox_delete_reply( $reply_id ) {
        global $wpdb;
        return (bool) $wpdb->delete( nafcorp_table( 'saved_replies' ), array( 'id' => absint( $reply_id ) ), array( '%d' ) );
    }
}

/* ------------------------------------------------------------------ visitor side */

if ( ! function_exists( 'nafcorp_inbox_team_has_chat' ) ) {
    /**
     * Whether the visitor's open conversation is with the team (the AI must
     * not answer).
     *
     * @return int Conversation ID with the team, else 0.
     */
    function nafcorp_inbox_team_has_chat() {
        $id = nafcorp_current_conversation_id( false );
        if ( $id <= 0 ) {
            return 0;
        }
        $conversation = nafcorp_inbox_get( $id );
        return ( $conversation && 0 === (int) $conversation['ai_enabled'] ) ? $id : 0;
    }
}

if ( ! function_exists( 'nafcorp_inbox_visitor_waiting' ) ) {
    /**
     * The visitor wrote while the team has the chat: mark it waiting.
     */
    function nafcorp_inbox_visitor_waiting( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET waiting_since = %s WHERE id = %d AND waiting_since IS NULL', nafcorp_table( 'conversations' ), nafcorp_now(), absint( $id ) ) );
    }
}

/* ------------------------------------------------------------------ clean-up */

add_action(
    'nafcorp_conversations_deleted',
    static function ( $ids ) {
        global $wpdb;
        $ids = array_filter( array_map( 'absint', (array) $ids ) );
        if ( ! $ids ) {
            return;
        }
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        foreach ( array( 'notes', 'conversation_tags' ) as $name ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ($placeholders)", array_merge( array( nafcorp_table( $name ) ), $ids ) ) );
        }
    }
);

/* ------------------------------------------------------------------ widget: live team replies */

if ( ! function_exists( 'nafcorp_person_message_default' ) ) {
    function nafcorp_person_message_default() {
        return __( 'Thanks. Someone from our team will reply here as soon as they can. You can keep this chat open or come back to this page later.', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_inbox_visitor_payload' ) ) {
    /**
     * What the widget needs: team replies and notes newer than $after in the
     * visitor's open conversation.
     *
     * @param int $known_conversation The conversation the widget last saw.
     * @param int $after              Last message ID the widget saw.
     */
    function nafcorp_inbox_visitor_payload( $known_conversation, $after ) {
        $id = nafcorp_current_conversation_id( false );
        if ( $id <= 0 ) {
            // The team closed the chat the widget was showing: say so once,
            // with the rating card when it is turned on.
            $known = absint( $known_conversation );
            if ( $known > 0 && $known === (int) nafcorp_state_get( 'nafcorp_conversation_id', 0 ) ) {
                $closed = nafcorp_inbox_get( $known );
                if ( $closed && 'closed' === $closed['status'] && (int) $closed['agent_message_count'] > 0 ) {
                    return array(
                        'conversation' => 0,
                        'team'         => false,
                        'messages'     => array(),
                        'lastId'       => 0,
                        'closed'       => true,
                        'rate'         => function_exists( 'nafcorp_csat_offer' ) ? nafcorp_csat_offer( $known, 'team_close' ) : null,
                    );
                }
            }
            return array( 'conversation' => 0, 'team' => false, 'messages' => array(), 'lastId' => 0 );
        }
        $conversation = nafcorp_inbox_get( $id );
        if ( ! $conversation ) {
            return array( 'conversation' => 0, 'team' => false, 'messages' => array(), 'lastId' => 0 );
        }
        // A different conversation than the widget knew: everything in it is new.
        $after = ( (int) $known_conversation === $id ) ? absint( $after ) : 0;
        $rows  = nafcorp_inbox_messages_after( $id, $after, 100 );
        $out   = array();
        $last  = $after;
        foreach ( $rows as $row ) {
            $last = max( $last, (int) $row['id'] );
            if ( 'agent' === $row['sender'] ) {
                $out[] = array( 'id' => (int) $row['id'], 'sender' => 'agent', 'who' => nafcorp_inbox_agent_name( (int) $row['user_id'] ), 'body' => (string) $row['body'] );
            } elseif ( 'system' === $row['sender'] && $after > 0 && 'team_only' !== $row['flag'] ) {
                // Lines like "Sam joined the chat." (older ones are not replayed).
                $out[] = array( 'id' => (int) $row['id'], 'sender' => 'system', 'who' => '', 'body' => (string) $row['body'] );
            }
        }
        return array(
            'conversation' => $id,
            'team'         => 0 === (int) $conversation['ai_enabled'],
            'messages'     => $out,
            'lastId'       => $last,
            'typing'       => 0 === (int) $conversation['ai_enabled'] ? (string) nafcorp_inbox_typing( $id, 'agent' ) : '',
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_set_typing' ) ) {
    /**
     * Mark that the agent or the visitor is typing in a conversation.
     * Kept 15 seconds; shown for 6.
     */
    function nafcorp_inbox_set_typing( $id, $who, $name = '' ) {
        $who = 'agent' === $who ? 'agent' : 'visitor';
        set_transient( 'nafcorp_typing_' . $who . '_' . absint( $id ), array( 't' => time(), 'name' => (string) $name ), 15 );
    }
}

if ( ! function_exists( 'nafcorp_inbox_typing' ) ) {
    /**
     * Who is typing right now (the name, or "" for the visitor), or null.
     */
    function nafcorp_inbox_typing( $id, $who ) {
        $who  = 'agent' === $who ? 'agent' : 'visitor';
        $data = get_transient( 'nafcorp_typing_' . $who . '_' . absint( $id ) );
        if ( ! is_array( $data ) || time() - (int) ( $data['t'] ?? 0 ) > 6 ) {
            return null;
        }
        return (string) ( $data['name'] ?? '' );
    }
}

if ( ! function_exists( 'nafcorp_inbox_visitor_poll' ) ) {
    /**
     * Widget poll (every few seconds while the chat is open). One indexed
     * query on the visitor's own conversation; nothing is written.
     */
    function nafcorp_inbox_visitor_poll() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_limit_check( 'chat_poll', 40, 60 ) ) {
            wp_send_json_error( array( 'error' => 'slow_down' ), 429 );
        }
        $conv    = isset( $_POST['conv'] ) ? absint( $_POST['conv'] ) : 0;
        $after   = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
        $payload = nafcorp_inbox_visitor_payload( $conv, $after );
        // The visitor is typing to the team: tell the inbox.
        if ( ! empty( $_POST['typing'] ) && $payload['team'] && $payload['conversation'] > 0 ) {
            nafcorp_inbox_set_typing( $payload['conversation'], 'visitor' );
        }
        wp_send_json_success( $payload );
    }
}
add_action( 'wp_ajax_nafcorp_chat_poll', 'nafcorp_inbox_visitor_poll' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_poll', 'nafcorp_inbox_visitor_poll' );

if ( ! function_exists( 'nafcorp_handoff_reason_for' ) ) {
    /**
     * Why a visitor asked for a person: upset, the AI couldn't answer, or
     * simply asked (as in the PluginChatBot app).
     *
     * @param array $conversation Conversation row.
     */
    function nafcorp_handoff_reason_for( $conversation ) {
        global $wpdb;
        if ( 'negative' === ( $conversation['sentiment'] ?? '' ) ) {
            return 'negative_sentiment';
        }
        // The chatbot offered a person because of a topic the business chose.
        if ( 'topic' === nafcorp_state_get( 'person_offer_reason', '' ) ) {
            return 'topic';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $unanswered = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE conversation_id = %d AND flag = %s LIMIT 1', nafcorp_table( 'messages' ), (int) ( $conversation['id'] ?? 0 ), 'unanswered' ) );
        return $unanswered ? 'low_confidence' : 'asked';
    }
}

if ( ! function_exists( 'nafcorp_inbox_request_person' ) ) {
    /**
     * The visitor asks for a person: the AI stops and the chat waits for the team.
     *
     * @return array|WP_Error
     */
    function nafcorp_inbox_request_person() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ! nafcorp_setting( $settings, 'person_enabled' ) ) {
            return new WP_Error( 'off', __( 'This is not available right now.', 'plug-chatbot' ) );
        }
        if ( ! nafcorp_saving_conversations() ) {
            return new WP_Error( 'off', __( 'This is not available right now.', 'plug-chatbot' ) );
        }
        if ( function_exists( 'nafcorp_within_live_chat_hours' ) && ! nafcorp_within_live_chat_hours( $settings ) ) {
            $text = trim( (string) nafcorp_setting( $settings, 'offline_text' ) );
            return new WP_Error( 'offline', '' !== $text ? $text : nafcorp_vl_text( 'offline_default', nafcorp_offline_text_default() ) );
        }
        $id = nafcorp_current_conversation_id( true );
        if ( $id <= 0 ) {
            return new WP_Error( 'failed', __( 'Please try again.', 'plug-chatbot' ) );
        }
        $conversation = nafcorp_inbox_get( $id );
        $message      = trim( (string) nafcorp_setting( $settings, 'person_message' ) );
        $message      = '' !== $message ? $message : nafcorp_vl_text( 'person_wait', nafcorp_person_message_default() );
        if ( 0 !== (int) $conversation['ai_enabled'] ) {
            nafcorp_inbox_update(
                $id,
                array(
                    'handled_by'     => 'team',
                    'ai_enabled'     => 0,
                    'handoff_reason' => nafcorp_handoff_reason_for( $conversation ),
                    'handoff_at'     => empty( $conversation['handoff_at'] ) ? nafcorp_now() : (string) $conversation['handoff_at'],
                )
            );
            nafcorp_inbox_add_message( $id, 'system', __( 'The visitor asked to talk to a person.', 'plug-chatbot' ), 0, 'team_only' );
            nafcorp_inbox_visitor_waiting( $id );
            /**
             * A visitor asked to talk to a person (team notifications).
             *
             * @param int $id Conversation.
             */
            do_action( 'nafcorp_person_requested', $id );
        }
        nafcorp_inbox_visitor_waiting( $id );
        return array(
            'conversation' => $id,
            'message'      => $message,
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_ajax_request_person' ) ) {
    function nafcorp_inbox_ajax_request_person() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_limit_check( 'chat_person', 5, 60 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ), 429 );
        }
        $result = nafcorp_inbox_request_person();
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'offline' => 'offline' === $result->get_error_code() ), 400 );
        }
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_chat_person', 'nafcorp_inbox_ajax_request_person' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_person', 'nafcorp_inbox_ajax_request_person' );

/* ------------------------------------------------------------------ tag edit + usage */

if ( ! function_exists( 'nafcorp_inbox_update_tag' ) ) {
    /**
     * Rename a tag or change its colour.
     *
     * @return true|WP_Error
     */
    function nafcorp_inbox_update_tag( $tag_id, $name, $color ) {
        global $wpdb;
        $tag_id = absint( $tag_id );
        $name   = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
        $color  = sanitize_key( (string) $color );
        if ( '' === $name ) {
            return new WP_Error( 'empty', __( 'Give the tag a name.', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $name ) > 40 ) {
            return new WP_Error( 'too_long', __( 'Tag names can be up to 40 characters.', 'plug-chatbot' ) );
        }
        if ( ! isset( nafcorp_inbox_tag_colors()[ $color ] ) ) {
            $color = 'blue';
        }
        $table = nafcorp_table( 'tags' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $taken = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE LOWER(name) = LOWER(%s) AND id <> %d LIMIT 1', $table, $name, $tag_id ) );
        if ( $taken > 0 ) {
            return new WP_Error( 'taken', __( 'There is already a tag with that name.', 'plug-chatbot' ) );
        }
        $done = $wpdb->update( $table, array( 'name' => $name, 'color' => $color ), array( 'id' => $tag_id ), array( '%s', '%s' ), array( '%d' ) );
        return false === $done ? new WP_Error( 'failed', __( 'Could not save.', 'plug-chatbot' ) ) : true;
    }
}

if ( ! function_exists( 'nafcorp_inbox_tag_usage' ) ) {
    /**
     * How many conversations use each tag (one grouped query on the index).
     *
     * @return array<int,int>
     */
    function nafcorp_inbox_tag_usage() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT tag_id, COUNT(*) AS n FROM %i GROUP BY tag_id LIMIT 50', nafcorp_table( 'conversation_tags' ) ), ARRAY_A );
        $out  = array();
        foreach ( $rows as $row ) {
            $out[ (int) $row['tag_id'] ] = (int) $row['n'];
        }
        return $out;
    }
}

/* ------------------------------------------------------------------ AI summary */

if ( ! function_exists( 'nafcorp_inbox_summary_allowed' ) ) {
    /**
     * At most 20 AI summaries a day per site.
     */
    function nafcorp_inbox_summary_allowed() {
        return nafcorp_rate_counters_allow( array( array( 'inbox_summary_ai', 20 ) ), DAY_IN_SECONDS );
    }
}

if ( ! function_exists( 'nafcorp_inbox_summary_transcript' ) ) {
    /**
     * The chat as "Visitor: ..." lines (last 80 messages, at most 14,000
     * characters), plus contact details. Same rules as the app.
     */
    function nafcorp_inbox_summary_transcript( $id ) {
        global $wpdb;
        $conversation = nafcorp_inbox_get( $id );
        if ( ! $conversation ) {
            return '';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows   = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( "SELECT sender, body FROM %i WHERE conversation_id = %d AND sender <> 'system' ORDER BY id DESC LIMIT 80", nafcorp_table( 'messages' ), absint( $id ) ), ARRAY_A ) );
        $labels = array(
            'visitor' => 'Visitor',
            'ai'      => 'AI assistant',
            'agent'   => 'Team',
        );
        $lines  = array();
        foreach ( $rows as $row ) {
            $body = trim( preg_replace( '/\s+/', ' ', (string) $row['body'] ) );
            if ( '' !== $body ) {
                $lines[] = ( $labels[ $row['sender'] ] ?? 'Note' ) . ': ' . nafcorp_truncate_text( $body, 1500 );
            }
        }
        if ( ! $lines ) {
            return '';
        }
        $text    = nafcorp_truncate_text( implode( "\n", $lines ), 14000 );
        $contact = array_filter(
            array(
                'Name'  => (string) $conversation['visitor_name'],
                'Email' => (string) $conversation['visitor_email'],
                'Phone' => (string) $conversation['visitor_phone'],
            )
        );
        if ( $contact ) {
            $parts = array();
            foreach ( $contact as $label => $value ) {
                $parts[] = $label . ': ' . nafcorp_truncate_text( $value, 200 );
            }
            $text .= "\n\nContact details given by the visitor: " . implode( ', ', $parts );
        }
        return $text;
    }
}

if ( ! function_exists( 'nafcorp_inbox_clean_summary' ) ) {
    /**
     * Bullets from the AI answer as plain "- " lines (max 20 x 300).
     */
    function nafcorp_inbox_clean_summary( $answer ) {
        $out = array();
        foreach ( (array) ( is_array( $answer ) ? ( $answer['bullets'] ?? array() ) : array() ) as $bullet ) {
            $bullet = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $bullet ) ) );
            $bullet = trim( preg_replace( array( '/\*\*(.+?)\*\*/', '/__(.+?)__/', '/^[-*•#\s]+/' ), array( '$1', '$1', '' ), $bullet ) );
            if ( '' !== $bullet ) {
                $out[] = '- ' . nafcorp_truncate_text( $bullet, 300 );
            }
            if ( count( $out ) >= 20 ) {
                break;
            }
        }
        return nafcorp_truncate_text( implode( "\n", $out ), 1900 );
    }
}

if ( ! function_exists( 'nafcorp_inbox_summarize' ) ) {
    /**
     * Ask the AI for a handoff summary and save it as a private note.
     *
     * @return int|WP_Error Note ID.
     */
    function nafcorp_inbox_summarize( $id, $user_id ) {
        $summary = nafcorp_inbox_summary_text( $id );
        if ( is_wp_error( $summary ) ) {
            return $summary;
        }
        return nafcorp_inbox_add_note( $id, $user_id, __( 'AI summary', 'plug-chatbot' ) . "\n" . $summary );
    }
}

if ( ! function_exists( 'nafcorp_inbox_summary_text' ) ) {
    /**
     * Ask the AI for a handoff summary of a chat. A team click counts toward
     * the 20 a day; an automatic ticket summary has its own 30 a day.
     *
     * @param int  $id   Conversation.
     * @param bool $auto Written automatically for a new ticket.
     * @return string|WP_Error "- " bullet lines.
     */
    function nafcorp_inbox_summary_text( $id, $auto = false ) {
        $transcript = nafcorp_inbox_summary_transcript( $id );
        if ( '' === $transcript ) {
            return new WP_Error( 'empty', __( 'There is nothing to summarize yet.', 'plug-chatbot' ) );
        }
        if ( $auto ? ! nafcorp_rate_counters_allow( array( array( 'ticket_summary_auto', 30 ) ), DAY_IN_SECONDS ) : ! nafcorp_inbox_summary_allowed() ) {
            return new WP_Error( 'limit', __( 'You have made 20 AI summaries today. Try again tomorrow.', 'plug-chatbot' ) );
        }
        $answer = nafcorp_ai_json_call(
            'Create a concise support handoff summary. Include the visitor intent, important facts, contact details (from the chat or the contact details given), sentiment, actions already taken, and the recommended next step. Return short plain-text bullet points, no Markdown. Write in the language of the chat.',
            "<chat>\n" . str_ireplace( array( '<chat>', '</chat>' ), '', $transcript ) . "\n</chat>",
            'handoff_summary',
            array(
                'type'                 => 'object',
                'properties'           => array(
                    'bullets' => array(
                        'type'  => 'array',
                        'items' => array( 'type' => 'string' ),
                    ),
                ),
                'required'             => array( 'bullets' ),
                'additionalProperties' => false,
            ),
            450
        );
        $summary = nafcorp_inbox_clean_summary( $answer );
        if ( '' === $summary ) {
            return new WP_Error( 'failed', __( 'Your AI service could not write the summary. Check the AI on the Settings page, then try again.', 'plug-chatbot' ) );
        }
        return $summary;
    }
}

/* Also used by emails sent from scheduled tasks and webhooks, so they
   live here and not on the Conversations page. */

if ( ! function_exists( 'nafcorp_inbox_channels' ) ) {
    /**
     * Channels a conversation can come from, for the filter.
     *
     * @return array<string,string>
     */
    function nafcorp_inbox_channels() {
        $channels = array( 'website' => __( 'Website', 'plug-chatbot' ) );
        if ( function_exists( 'nafcorp_meta_channels' ) ) {
            $channels += nafcorp_meta_channels();
        }
        return $channels;
    }
}

if ( ! function_exists( 'nafcorp_inbox_who' ) ) {
    function nafcorp_inbox_who( $conversation ) {
        if ( '' !== (string) $conversation['visitor_name'] ) {
            return (string) $conversation['visitor_name'];
        }
        if ( '' !== (string) $conversation['visitor_email'] ) {
            return (string) $conversation['visitor_email'];
        }
        if ( '' !== (string) ( $conversation['visitor_phone'] ?? '' ) ) {
            return (string) $conversation['visitor_phone'];
        }
        if ( function_exists( 'nafcorp_whatsapp_is_continuation' ) && nafcorp_whatsapp_is_continuation( $conversation ) ) {
            return __( 'WhatsApp customer', 'plug-chatbot' );
        }
        $channel = (string) ( $conversation['channel'] ?? 'website' );
        if ( 'website' !== $channel && '' !== $channel && function_exists( 'nafcorp_channel_label' ) ) {
            /* translators: %s: WhatsApp, Messenger or Instagram. */
            return sprintf( __( '%s customer', 'plug-chatbot' ), nafcorp_channel_label( $channel ) );
        }
        return __( 'Website visitor', 'plug-chatbot' );
    }
}
