<?php
/**
 * Recently deleted: conversations, tickets and leads the team deletes are
 * kept here for 30 days, so they can be restored. After 30 days they are
 * removed for good by the daily job.
 *
 * A deleted item is copied whole into one row of the trash table (the
 * conversation with its messages, private notes and tags, or the lead with
 * its HubSpot link) and removed from the normal tables. Nothing else has to
 * know about deleted items, so they never show up in lists, counts or the
 * chat by mistake.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_TRASH_DAYS' ) ) {
    define( 'NAFCORP_TRASH_DAYS', 30 );
}

if ( ! function_exists( 'nafcorp_trash_columns' ) ) {
    /**
     * Column names of a plugin table (once per request), so a restore only
     * writes columns the table still has.
     *
     * @param string $name Table name without prefix.
     * @return string[]
     */
    function nafcorp_trash_columns( $name ) {
        global $wpdb;
        static $cache = array();
        if ( ! isset( $cache[ $name ] ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $cache[ $name ] = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', nafcorp_table( $name ) ) ) );
        }
        return $cache[ $name ];
    }
}

if ( ! function_exists( 'nafcorp_trash_only_columns' ) ) {
    /**
     * Keep only the keys that are columns of the table.
     */
    function nafcorp_trash_only_columns( $name, $row ) {
        return array_intersect_key( (array) $row, array_flip( nafcorp_trash_columns( $name ) ) );
    }
}

if ( ! function_exists( 'nafcorp_trash_id_free' ) ) {
    /**
     * Whether a row ID is not used in a table.
     */
    function nafcorp_trash_id_free( $name, $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return absint( $id ) > 0 && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', nafcorp_table( $name ), absint( $id ) ) );
    }
}

if ( ! function_exists( 'nafcorp_trash_insert' ) ) {
    /**
     * Insert a row, keeping its old ID when it is free.
     *
     * @return int New row ID, or 0.
     */
    function nafcorp_trash_insert( $name, $row ) {
        global $wpdb;
        $row = nafcorp_trash_only_columns( $name, $row );
        if ( isset( $row['id'] ) && ! nafcorp_trash_id_free( $name, $row['id'] ) ) {
            unset( $row['id'] );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        if ( ! $wpdb->insert( nafcorp_table( $name ), $row ) ) {
            return 0;
        }
        return isset( $row['id'] ) ? (int) $row['id'] : (int) $wpdb->insert_id;
    }
}

if ( ! function_exists( 'nafcorp_trash_add' ) ) {
    /**
     * Save one deleted item.
     *
     * @return int Trash row ID, or 0.
     */
    function nafcorp_trash_add( $kind, $item_id, $label, $email, $detail, $payload ) {
        global $wpdb;
        $json = wp_json_encode( $payload );
        if ( ! is_string( $json ) ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $ok = $wpdb->insert(
            nafcorp_table( 'trash' ),
            array(
                'kind'       => $kind,
                'item_id'    => absint( $item_id ),
                'label'      => substr( (string) $label, 0, 191 ),
                'email'      => substr( (string) $email, 0, 191 ),
                'detail'     => substr( (string) $detail, 0, 255 ),
                'deleted_by' => get_current_user_id(),
                'deleted_at' => nafcorp_now(),
                'payload'    => $json,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
        );
        return $ok ? (int) $wpdb->insert_id : 0;
    }
}

if ( ! function_exists( 'nafcorp_trash_conversation' ) ) {
    /**
     * Move a conversation (or ticket) to Recently deleted.
     *
     * @param int    $id   Conversation ID.
     * @param string $kind 'conversation' or 'ticket' (where it was deleted).
     * @return int Trash row ID, or 0 when it was not found or not saved.
     */
    function nafcorp_trash_conversation( $id, $kind = 'conversation' ) {
        global $wpdb;
        $id   = absint( $id );
        $kind = 'ticket' === $kind ? 'ticket' : 'conversation';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), $id ), ARRAY_A );
        if ( ! $row ) {
            return 0;
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $payload = array(
            'conversation' => $row,
            'messages'     => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id ASC', nafcorp_table( 'messages' ), $id ), ARRAY_A ),
            'notes'        => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id ASC', nafcorp_table( 'notes' ), $id ), ARRAY_A ),
            'tags'         => array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT tag_id FROM %i WHERE conversation_id = %d', nafcorp_table( 'conversation_tags' ), $id ) ) ),
        );
        // phpcs:enable

        $name = trim( (string) $row['visitor_name'] );
        if ( '' === $name ) {
            $name = '' !== $row['visitor_email'] ? $row['visitor_email'] : ( '' !== $row['visitor_phone'] ? $row['visitor_phone'] : ( '' !== $row['channel_contact'] ? $row['channel_contact'] : __( 'Visitor', 'plug-chatbot' ) ) );
        }
        $detail = '' !== (string) $row['first_question'] ? (string) $row['first_question'] : (string) $row['last_message'];

        $trash_id = nafcorp_trash_add( $kind, $id, $name, (string) $row['visitor_email'], $detail, $payload );
        if ( ! $trash_id ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
        $wpdb->delete( nafcorp_table( 'messages' ), array( 'conversation_id' => $id ), array( '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
        $wpdb->delete( nafcorp_table( 'conversations' ), array( 'id' => $id ), array( '%d' ) );
        do_action( 'nafcorp_conversations_deleted', array( $id ) );
        return $trash_id;
    }
}

if ( ! function_exists( 'nafcorp_trash_lead' ) ) {
    /**
     * Move a lead to Recently deleted. Its chat stays in Conversations.
     *
     * @return int Trash row ID, or 0.
     */
    function nafcorp_trash_lead( $id ) {
        global $wpdb;
        $id = absint( $id );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'leads' ), $id ), ARRAY_A );
        if ( ! $row ) {
            return 0;
        }
        $payload = array(
            'lead'    => $row,
            'hubspot' => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE lead_id = %d', nafcorp_table( 'hubspot_sync' ), $id ), ARRAY_A ),
        );
        // phpcs:enable

        $name     = '' !== trim( (string) $row['name'] ) ? $row['name'] : ( '' !== $row['email'] ? $row['email'] : $row['phone'] );
        $detail   = trim( implode( ' · ', array_filter( array( (string) $row['email'], (string) $row['phone'] ) ) ) );
        $trash_id = nafcorp_trash_add( 'lead', $id, $name, (string) $row['email'], $detail, $payload );
        if ( ! $trash_id ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
        $wpdb->delete( nafcorp_table( 'leads' ), array( 'id' => $id ), array( '%d' ) );
        do_action( 'nafcorp_leads_deleted', array( $id ) );
        return $trash_id;
    }
}

if ( ! function_exists( 'nafcorp_trash_get' ) ) {
    /**
     * One trash row, or null.
     */
    function nafcorp_trash_get( $trash_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'trash' ), absint( $trash_id ) ), ARRAY_A );
        return $row ? $row : null;
    }
}

if ( ! function_exists( 'nafcorp_trash_restore' ) ) {
    /**
     * Put a deleted item back where it was.
     *
     * @return array|WP_Error array( 'kind' => ..., 'id' => new ID ).
     */
    function nafcorp_trash_restore( $trash_id ) {
        global $wpdb;
        $item = nafcorp_trash_get( $trash_id );
        if ( ! $item ) {
            return new WP_Error( 'missing', __( 'This item is not in Recently deleted any more.', 'plug-chatbot' ) );
        }
        $data = json_decode( (string) $item['payload'], true );
        if ( ! is_array( $data ) ) {
            return new WP_Error( 'broken', __( 'This item could not be read, so it cannot be restored.', 'plug-chatbot' ) );
        }

        if ( 'lead' === $item['kind'] ) {
            $lead   = (array) ( $data['lead'] ?? array() );
            $old_id = (int) ( $lead['id'] ?? 0 );
            $new_id = nafcorp_trash_insert( 'leads', $lead );
            if ( ! $new_id ) {
                return new WP_Error( 'failed', __( 'The lead could not be restored. Try again in a moment.', 'plug-chatbot' ) );
            }
            if ( ! empty( $data['hubspot'] ) && is_array( $data['hubspot'] ) ) {
                $sync            = $data['hubspot'];
                $sync['lead_id'] = $new_id;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
                $wpdb->replace( nafcorp_table( 'hubspot_sync' ), nafcorp_trash_only_columns( 'hubspot_sync', $sync ) );
            }
            if ( $new_id !== $old_id && ! empty( $lead['conversation_id'] ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $wpdb->query( $wpdb->prepare( 'UPDATE %i SET lead_id = %d WHERE id = %d AND lead_id = %d', nafcorp_table( 'conversations' ), $new_id, (int) $lead['conversation_id'], $old_id ) );
            }
            nafcorp_trash_remove( $item['id'] );
            return array( 'kind' => 'lead', 'id' => $new_id );
        }

        $conversation = (array) ( $data['conversation'] ?? array() );
        $old_id       = (int) ( $conversation['id'] ?? 0 );
        $new_id       = nafcorp_trash_insert( 'conversations', $conversation );
        if ( ! $new_id ) {
            return new WP_Error( 'failed', __( 'The conversation could not be restored. Try again in a moment.', 'plug-chatbot' ) );
        }

        // Messages keep their IDs when free; the chat's links to a message
        // (ticket, last seen) follow if an ID had to change.
        $map = array();
        foreach ( (array) ( $data['messages'] ?? array() ) as $message ) {
            $message['conversation_id'] = $new_id;
            $mid                        = nafcorp_trash_insert( 'messages', $message );
            if ( $mid ) {
                $map[ (int) ( $message['id'] ?? 0 ) ] = $mid;
            }
        }
        $fix = array();
        foreach ( array( 'ticket_message_id', 'team_seen_id' ) as $column ) {
            $old = (int) ( $conversation[ $column ] ?? 0 );
            if ( $old > 0 && isset( $map[ $old ] ) && $map[ $old ] !== $old ) {
                $fix[ $column ] = $map[ $old ];
            }
        }
        if ( $fix ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
            $wpdb->update( nafcorp_table( 'conversations' ), $fix, array( 'id' => $new_id ) );
        }

        foreach ( (array) ( $data['notes'] ?? array() ) as $note ) {
            $note['conversation_id'] = $new_id;
            nafcorp_trash_insert( 'notes', $note );
        }

        // Tags that were deleted in the meantime are left off.
        $tag_ids = array_filter( array_map( 'absint', (array) ( $data['tags'] ?? array() ) ) );
        if ( $tag_ids ) {
            $placeholders = implode( ',', array_fill( 0, count( $tag_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $known = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE id IN ($placeholders)", array_merge( array( nafcorp_table( 'tags' ) ), $tag_ids ) ) ) );
            foreach ( $known as $tag_id ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
                $wpdb->insert( nafcorp_table( 'conversation_tags' ), array( 'conversation_id' => $new_id, 'tag_id' => $tag_id ), array( '%d', '%d' ) );
            }
        }

        if ( $new_id !== $old_id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET conversation_id = %d WHERE conversation_id = %d AND id = %d', nafcorp_table( 'leads' ), $new_id, $old_id, (int) ( $conversation['lead_id'] ?? 0 ) ) );
        }

        nafcorp_trash_remove( $item['id'] );
        return array( 'kind' => $item['kind'], 'id' => $new_id );
    }
}

if ( ! function_exists( 'nafcorp_trash_remove' ) ) {
    /**
     * Remove a trash row for good.
     */
    function nafcorp_trash_remove( $trash_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- own plugin table, one row by ID.
        return (bool) $wpdb->delete( nafcorp_table( 'trash' ), array( 'id' => absint( $trash_id ) ), array( '%d' ) );
    }
}

if ( ! function_exists( 'nafcorp_trash_kinds' ) ) {
    /**
     * Item types shown in Recently deleted.
     *
     * @return array
     */
    function nafcorp_trash_kinds() {
        return array(
            'conversation' => __( 'Conversation', 'plug-chatbot' ),
            'ticket'       => __( 'Ticket', 'plug-chatbot' ),
            'lead'         => __( 'Lead', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_trash_list' ) ) {
    /**
     * One page of deleted items, newest first (without the saved copy).
     *
     * @param string $kind     '' for all.
     * @param int    $page     Page number.
     * @param int    $per_page Rows per page.
     * @return array
     */
    function nafcorp_trash_list( $kind = '', $page = 1, $per_page = 25 ) {
        global $wpdb;
        $offset = max( 0, ( absint( $page ) - 1 ) * $per_page );
        $table  = nafcorp_table( 'trash' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( isset( nafcorp_trash_kinds()[ $kind ] ) ) {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, kind, item_id, label, email, detail, deleted_by, deleted_at FROM %i WHERE kind = %s ORDER BY deleted_at DESC, id DESC LIMIT %d OFFSET %d', $table, $kind, $per_page, $offset ), ARRAY_A );
        } else {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, kind, item_id, label, email, detail, deleted_by, deleted_at FROM %i ORDER BY deleted_at DESC, id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
        }
        // phpcs:enable
        return (array) $rows;
    }
}

if ( ! function_exists( 'nafcorp_trash_counts' ) ) {
    /**
     * How many items of each type are in Recently deleted.
     *
     * @return array kind => count, plus 'all'.
     */
    function nafcorp_trash_counts() {
        global $wpdb;
        $counts = array_fill_keys( array_keys( nafcorp_trash_kinds() ), 0 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, COUNT(*) AS n FROM %i GROUP BY kind', nafcorp_table( 'trash' ) ), ARRAY_A ) as $row ) {
            if ( isset( $counts[ $row['kind'] ] ) ) {
                $counts[ $row['kind'] ] = (int) $row['n'];
            }
        }
        $counts['all'] = array_sum( $counts );
        return $counts;
    }
}

if ( ! function_exists( 'nafcorp_trash_purge' ) ) {
    /**
     * Daily: remove items deleted more than 30 days ago.
     */
    function nafcorp_trash_purge() {
        global $wpdb;
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - NAFCORP_TRASH_DAYS * DAY_IN_SECONDS );
        for ( $i = 0; $i < 20; $i++ ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $done = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE deleted_at < %s LIMIT 200', nafcorp_table( 'trash' ), $cutoff ) );
            if ( $done < 200 ) {
                break;
            }
        }
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_trash_purge', 25 );

/* ------------------------------------------------------------------ privacy */

if ( ! function_exists( 'nafcorp_privacy_export_trash' ) ) {
    /**
     * Personal data exporter: deleted items still kept for this email.
     */
    function nafcorp_privacy_export_trash( $email_address, $page = 1 ) {
        global $wpdb;
        $email    = sanitize_email( (string) $email_address );
        $per_page = 20;
        $offset   = max( 0, ( absint( $page ) - 1 ) * $per_page );
        if ( '' === $email ) {
            return array( 'data' => array(), 'done' => true );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d', nafcorp_table( 'trash' ), $email, $per_page, $offset ), ARRAY_A );
        $kinds = nafcorp_trash_kinds();
        $data  = array();
        foreach ( $rows as $row ) {
            $saved = json_decode( (string) $row['payload'], true );
            $text  = array();
            foreach ( (array) ( $saved['messages'] ?? array() ) as $message ) {
                $text[] = ( $message['sender'] ?? '' ) . ': ' . ( $message['body'] ?? '' );
            }
            $fields = array(
                array( 'name' => __( 'Type', 'plug-chatbot' ), 'value' => $kinds[ $row['kind'] ] ?? $row['kind'] ),
                array( 'name' => __( 'Name', 'plug-chatbot' ), 'value' => $row['label'] ),
                array( 'name' => __( 'Deleted', 'plug-chatbot' ), 'value' => $row['deleted_at'] ),
            );
            if ( isset( $saved['lead'] ) ) {
                $fields[] = array( 'name' => __( 'Phone', 'plug-chatbot' ), 'value' => (string) ( $saved['lead']['phone'] ?? '' ) );
            }
            if ( $text ) {
                $fields[] = array( 'name' => __( 'Messages', 'plug-chatbot' ), 'value' => implode( "\n", $text ) );
            }
            $data[] = array(
                'group_id'    => 'plug-chatbot-deleted',
                'group_label' => __( 'Plug ChatBot recently deleted', 'plug-chatbot' ),
                'item_id'     => 'plug-chatbot-deleted-' . (int) $row['id'],
                'data'        => $fields,
            );
        }
        return array( 'data' => $data, 'done' => count( $rows ) < $per_page );
    }
}

if ( ! function_exists( 'nafcorp_privacy_erase_trash' ) ) {
    /**
     * Personal data eraser: remove deleted items kept for this email.
     */
    function nafcorp_privacy_erase_trash( $email_address, $page = 1 ) {
        global $wpdb;
        $email = sanitize_email( (string) $email_address );
        $done  = 0;
        if ( '' !== $email ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes visitor-side state for archived conversations included in this privacy erasure.
            $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT item_id, payload FROM %i WHERE email = %s AND kind IN (%s, %s) LIMIT 500', nafcorp_table( 'trash' ), $email, 'conversation', 'ticket' ), ARRAY_A );
            foreach ( $rows as $row ) {
                $payload = json_decode( (string) $row['payload'], true );
                $conversation_id = absint( $payload['conversation']['id'] ?? $row['item_id'] );
                if ( $conversation_id ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                    $wpdb->delete( nafcorp_table( 'visitor_chat_states' ), array( 'conversation_id' => $conversation_id ), array( '%d' ) );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                    $wpdb->delete( nafcorp_table( 'whatsapp_handoffs' ), array( 'conversation_id' => $conversation_id ), array( '%d' ) );
                }
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $done = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s LIMIT 500', nafcorp_table( 'trash' ), $email ) );
        }
        return array(
            'items_removed'  => $done > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $done < 500,
        );
    }
}

add_filter(
    'wp_privacy_personal_data_exporters',
    static function ( $exporters ) {
        $exporters['plug-chatbot-deleted'] = array(
            'exporter_friendly_name' => __( 'Plug ChatBot recently deleted', 'plug-chatbot' ),
            'callback'               => 'nafcorp_privacy_export_trash',
        );
        return $exporters;
    }
);

add_filter(
    'wp_privacy_personal_data_erasers',
    static function ( $erasers ) {
        $erasers['plug-chatbot-deleted'] = array(
            'eraser_friendly_name' => __( 'Plug ChatBot recently deleted', 'plug-chatbot' ),
            'callback'             => 'nafcorp_privacy_erase_trash',
        );
        return $erasers;
    }
);
