<?php
/**
 * HubSpot: send leads to the business's own HubSpot account as contacts,
 * with the chat as a note (and an optional AI summary).
 *
 * The business pastes its own HubSpot key (a service key or a private app
 * token). Nothing goes through PluginChatBot: this site talks to
 * api.hubapi.com directly. Leads are queued and sent in the background
 * (WP-Cron), 10 at a time, so the chat never waits for HubSpot.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_HUBSPOT_API' ) ) {
    define( 'NAFCORP_HUBSPOT_API', 'https://api.hubapi.com' );
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_hubspot_settings' ) ) {
    /**
     * Saved HubSpot settings with defaults. The key stays encrypted here.
     *
     * @return array
     */
    function nafcorp_hubspot_settings() {
        $saved = get_option( 'nafcorp_hubspot', array() );
        return array_merge(
            array(
                'token'        => '',
                'portal_id'    => 0,
                'connected_at' => '',
                'sync_leads'   => true,
                'notes'        => true,
                'summaries'    => false,
                'activity_notes' => true,
                'note_problem' => '',
                'problem'      => '',
                'last_run'     => '',
            ),
            is_array( $saved ) ? $saved : array()
        );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_save_settings' ) ) {
    /**
     * @param array $changes Keys to change.
     */
    function nafcorp_hubspot_save_settings( array $changes ) {
        update_option( 'nafcorp_hubspot', array_merge( nafcorp_hubspot_settings(), $changes ), false );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_token' ) ) {
    /**
     * The HubSpot key, decrypted, or ''.
     *
     * @return string
     */
    function nafcorp_hubspot_token() {
        $settings = nafcorp_hubspot_settings();
        return '' !== $settings['token'] ? nafcorp_decrypt_key( $settings['token'] ) : '';
    }
}

if ( ! function_exists( 'nafcorp_hubspot_connected' ) ) {
    function nafcorp_hubspot_connected() {
        return '' !== nafcorp_hubspot_token();
    }
}

/* ------------------------------------------------------------------ requests */

if ( ! function_exists( 'nafcorp_hubspot_request' ) ) {
    /**
     * One HubSpot API call.
     *
     * @param string     $method GET | POST | PATCH.
     * @param string     $path   Path after the host, starting with /.
     * @param array|null $body   JSON body.
     * @param string     $token  Key to use (default: the saved one).
     * @return array{code: int, body: array}|WP_Error
     */
    function nafcorp_hubspot_request( $method, $path, $body = null, $token = '' ) {
        $token = '' !== $token ? $token : nafcorp_hubspot_token();
        if ( '' === $token ) {
            return new WP_Error( 'nafcorp_hubspot_no_key', __( 'HubSpot is not connected.', 'plug-chatbot' ) );
        }
        $args = array(
            'method'  => $method,
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ),
        );
        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }
        $response = wp_remote_request( NAFCORP_HUBSPOT_API . $path, $args );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        return array(
            'code' => (int) wp_remote_retrieve_response_code( $response ),
            'body' => is_array( $data ) ? $data : array(),
        );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_error_text' ) ) {
    /**
     * A short error for the business, from a failed call.
     *
     * @param array|WP_Error $res Result of nafcorp_hubspot_request().
     * @return string
     */
    function nafcorp_hubspot_error_text( $res ) {
        if ( is_wp_error( $res ) ) {
            return nafcorp_truncate_text( __( 'Could not reach HubSpot: ', 'plug-chatbot' ) . $res->get_error_message(), 180 );
        }
        $message = isset( $res['body']['message'] ) ? sanitize_text_field( (string) $res['body']['message'] ) : '';
        /* translators: 1: HTTP status code, 2: message from HubSpot. */
        return nafcorp_truncate_text( sprintf( __( 'HubSpot answered %1$d. %2$s', 'plug-chatbot' ), (int) $res['code'], $message ), 180 );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_check_key' ) ) {
    /**
     * Check a key before it is saved: it must read and write contacts.
     *
     * @param string $token Key.
     * @return int|WP_Error HubSpot account ID (0 when HubSpot does not say).
     */
    function nafcorp_hubspot_check_key( $token ) {
        $contacts = nafcorp_hubspot_request( 'GET', '/crm/v3/objects/contacts?limit=1', null, $token );
        if ( is_wp_error( $contacts ) ) {
            return new WP_Error( 'network', nafcorp_hubspot_error_text( $contacts ) );
        }
        if ( 401 === $contacts['code'] ) {
            return new WP_Error( 'token', __( 'HubSpot did not accept this key. Copy it again from HubSpot and paste the whole key.', 'plug-chatbot' ) );
        }
        if ( 403 === $contacts['code'] ) {
            return new WP_Error( 'scope', __( 'This key cannot read contacts. In HubSpot, give it the crm.objects.contacts.read and crm.objects.contacts.write scopes.', 'plug-chatbot' ) );
        }
        if ( $contacts['code'] < 200 || $contacts['code'] >= 300 ) {
            return new WP_Error( 'other', nafcorp_hubspot_error_text( $contacts ) );
        }

        $portal  = 0;
        $account = nafcorp_hubspot_request( 'GET', '/account-info/v3/details', null, $token );
        if ( ! is_wp_error( $account ) && 200 === $account['code'] ) {
            $portal = absint( $account['body']['portalId'] ?? 0 );
        }
        return $portal;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_connect' ) ) {
    /**
     * Check and save a key.
     *
     * @param string $token Key as typed.
     * @return true|WP_Error
     */
    function nafcorp_hubspot_connect( $token ) {
        $token = trim( preg_replace( '/\s+/', '', (string) $token ) );
        if ( '' === $token || strlen( $token ) > 500 ) {
            return new WP_Error( 'empty', __( 'Paste your HubSpot key.', 'plug-chatbot' ) );
        }
        $portal = nafcorp_hubspot_check_key( $token );
        if ( is_wp_error( $portal ) ) {
            return $portal;
        }
        $encrypted = nafcorp_encrypt_key( $token );
        if ( '' === $encrypted ) {
            return new WP_Error( 'encrypt', __( 'The key could not be saved safely on this server (OpenSSL is missing).', 'plug-chatbot' ) );
        }
        $was = nafcorp_hubspot_settings();
        nafcorp_hubspot_save_settings(
            array(
                'token'        => $encrypted,
                'portal_id'    => $portal,
                'connected_at' => '' !== $was['connected_at'] && (int) $was['portal_id'] === $portal ? $was['connected_at'] : nafcorp_now(),
                'problem'      => '',
            )
        );
        // A different HubSpot account: the saved contact and note IDs belong
        // to the old one, so every lead is sent fresh.
        if ( (int) $was['portal_id'] !== $portal && '' !== $was['connected_at'] ) {
            nafcorp_hubspot_forget_all();
        }
        nafcorp_hubspot_schedule( 5 );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_disconnect' ) ) {
    function nafcorp_hubspot_disconnect() {
        nafcorp_hubspot_save_settings(
            array(
                'token'        => '',
                'portal_id'    => 0,
                'connected_at' => '',
                'problem'      => '',
                'note_problem' => '',
            )
        );
        nafcorp_hubspot_forget_all();
        wp_unschedule_hook( 'nafcorp_hubspot_sync' );
        wp_unschedule_hook( 'nafcorp_hubspot_note_send' );
    }
}

/* ------------------------------------------------------------------ queue */

if ( ! function_exists( 'nafcorp_hubspot_schedule' ) ) {
    /**
     * Run the sender in $delay seconds, unless a run is already planned.
     */
    function nafcorp_hubspot_schedule( $delay = 60 ) {
        if ( ! wp_next_scheduled( 'nafcorp_hubspot_sync' ) ) {
            wp_schedule_single_event( time() + max( 1, (int) $delay ), 'nafcorp_hubspot_sync' );
        }
    }
}

if ( ! function_exists( 'nafcorp_hubspot_queue' ) ) {
    /**
     * Mark a lead to be sent. It waits a minute after its last change, so a
     * visitor still typing their details is sent once, complete.
     *
     * @param int $lead_id Lead ID.
     */
    function nafcorp_hubspot_queue( $lead_id ) {
        global $wpdb;
        $lead_id = absint( $lead_id );
        if ( $lead_id <= 0 || ! nafcorp_hubspot_connected() || ! nafcorp_hubspot_settings()['sync_leads'] ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO %i (lead_id, status, attempts, error, summary, next_at) VALUES (%d, %s, 0, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), attempts = 0, error = VALUES(error), next_at = VALUES(next_at)',
                nafcorp_table( 'hubspot_sync' ),
                $lead_id,
                'queued',
                '',
                '',
                gmdate( 'Y-m-d H:i:s', time() + MINUTE_IN_SECONDS )
            )
        );
        nafcorp_hubspot_schedule( MINUTE_IN_SECONDS + 10 );
    }
}
add_action( 'nafcorp_lead_changed', 'nafcorp_hubspot_queue' );

if ( ! function_exists( 'nafcorp_hubspot_on_chat_closed' ) ) {
    /**
     * When a chat ends, its lead is sent again so the note has the whole chat
     * (and the AI summary, when that is on).
     *
     * @param int $conversation_id Conversation ID.
     */
    function nafcorp_hubspot_on_chat_closed( $conversation_id ) {
        global $wpdb;
        if ( ! nafcorp_hubspot_connected() ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT lead_id FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), absint( $conversation_id ) ) );
        if ( $lead_id > 0 ) {
            nafcorp_hubspot_queue( $lead_id );
        }
    }
}
add_action( 'nafcorp_conversation_closed', 'nafcorp_hubspot_on_chat_closed' );

if ( ! function_exists( 'nafcorp_hubspot_queue_all' ) ) {
    /**
     * Send the newest 1,000 leads (for leads saved before HubSpot was
     * connected).
     *
     * @return int Leads queued.
     */
    function nafcorp_hubspot_queue_all() {
        global $wpdb;
        if ( ! nafcorp_hubspot_connected() ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO %i (lead_id, status, attempts, error, summary, next_at)
                 SELECT id, %s, 0, %s, %s, %s FROM %i ORDER BY id DESC LIMIT 1000
                 ON DUPLICATE KEY UPDATE status = VALUES(status), attempts = 0, error = VALUES(error), next_at = VALUES(next_at)',
                nafcorp_table( 'hubspot_sync' ),
                'queued',
                '',
                '',
                nafcorp_now(),
                nafcorp_table( 'leads' )
            )
        );
        nafcorp_hubspot_schedule( 5 );
        return nafcorp_hubspot_counts()['queued'];
    }
}

if ( ! function_exists( 'nafcorp_hubspot_retry_failed' ) ) {
    function nafcorp_hubspot_retry_failed() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, attempts = 0, error = %s, next_at = %s WHERE status = %s', nafcorp_table( 'hubspot_sync' ), 'queued', '', nafcorp_now(), 'failed' ) );
        nafcorp_hubspot_schedule( 5 );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_forget_all' ) ) {
    /**
     * Remove every sync record (disconnect, or a different HubSpot account).
     */
    function nafcorp_hubspot_forget_all() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', nafcorp_table( 'hubspot_sync' ) ) );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_forget_leads' ) ) {
    /**
     * Leads were deleted (privacy eraser): drop their sync records, which may
     * hold an AI summary of the chat.
     *
     * @param int[] $lead_ids Lead IDs.
     */
    function nafcorp_hubspot_forget_leads( $lead_ids ) {
        global $wpdb;
        $lead_ids = array_values( array_filter( array_map( 'absint', (array) $lead_ids ) ) );
        if ( ! $lead_ids ) {
            return;
        }
        $placeholders = implode( ',', array_fill( 0, count( $lead_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE lead_id IN ($placeholders)", array_merge( array( nafcorp_table( 'hubspot_sync' ) ), $lead_ids ) ) );
    }
}
add_action( 'nafcorp_leads_deleted', 'nafcorp_hubspot_forget_leads' );

if ( ! function_exists( 'nafcorp_hubspot_privacy_data' ) ) {
    /**
     * Personal data export: when the lead was sent to HubSpot, and the AI
     * summary kept for its note.
     *
     * @param array $data Export fields.
     * @param array $lead Lead row.
     * @return array
     */
    function nafcorp_hubspot_privacy_data( $data, $lead ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT status, summary, synced_at FROM %i WHERE lead_id = %d', nafcorp_table( 'hubspot_sync' ), (int) $lead['id'] ), ARRAY_A );
        if ( $row && ! empty( $row['synced_at'] ) ) {
            $data[] = array( 'name' => __( 'Sent to HubSpot', 'plug-chatbot' ), 'value' => $row['synced_at'] . ' UTC' );
        }
        if ( $row && '' !== (string) $row['summary'] ) {
            $data[] = array( 'name' => __( 'Chat summary sent to HubSpot', 'plug-chatbot' ), 'value' => (string) $row['summary'] );
        }
        return $data;
    }
}
add_filter( 'nafcorp_privacy_lead_data', 'nafcorp_hubspot_privacy_data', 10, 2 );

if ( ! function_exists( 'nafcorp_hubspot_counts' ) ) {
    /**
     * @return array{synced: int, queued: int, failed: int}
     */
    function nafcorp_hubspot_counts() {
        global $wpdb;
        $out = array(
            'synced' => 0,
            'queued' => 0,
            'failed' => 0,
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', nafcorp_table( 'hubspot_sync' ) ), ARRAY_A );
        foreach ( (array) $rows as $row ) {
            if ( isset( $out[ $row['status'] ] ) ) {
                $out[ $row['status'] ] = (int) $row['n'];
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_recent' ) ) {
    /**
     * The newest leads in the sync list, with their names.
     *
     * @param int $limit Rows.
     * @return array[]
     */
    function nafcorp_hubspot_recent( $limit = 10 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT s.lead_id, s.contact_id, s.status, s.error, s.synced_at, s.next_at, l.name, l.email
                 FROM %i s INNER JOIN %i l ON l.id = s.lead_id
                 ORDER BY s.lead_id DESC LIMIT %d',
                nafcorp_table( 'hubspot_sync' ),
                nafcorp_table( 'leads' ),
                max( 1, min( 50, (int) $limit ) )
            ),
            ARRAY_A
        );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_contact_url' ) ) {
    /**
     * The contact's page in HubSpot, or ''.
     */
    function nafcorp_hubspot_contact_url( $contact_id ) {
        $portal = (int) nafcorp_hubspot_settings()['portal_id'];
        $contact_id = preg_replace( '/[^0-9]/', '', (string) $contact_id );
        return $portal > 0 && '' !== $contact_id ? 'https://app.hubspot.com/contacts/' . $portal . '/record/0-1/' . $contact_id : '';
    }
}

/* ------------------------------------------------------------------ sending */

if ( ! function_exists( 'nafcorp_hubspot_run' ) ) {
    /**
     * Send up to 10 waiting leads. Runs from WP-Cron.
     *
     * @return int Leads handled.
     */
    function nafcorp_hubspot_run() {
        global $wpdb;
        // A key HubSpot stopped accepting waits until a new key is pasted.
        if ( ! nafcorp_hubspot_connected() || '' !== nafcorp_hubspot_settings()['problem'] || get_transient( 'nafcorp_hubspot_running' ) ) {
            return 0;
        }
        set_transient( 'nafcorp_hubspot_running', 1, 5 * MINUTE_IN_SECONDS );

        $table = nafcorp_table( 'hubspot_sync' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND next_at <= %s ORDER BY next_at ASC LIMIT 10', $table, 'queued', nafcorp_now() ), ARRAY_A );

        $done  = 0;
        $pause = 0;
        foreach ( (array) $rows as $row ) {
            $result = nafcorp_hubspot_send_lead( $row );
            $done++;
            if ( 'stop' === $result ) {
                break;
            }
            if ( 'slow' === $result ) {
                $pause = 2 * MINUTE_IN_SECONDS;
                break;
            }
        }

        nafcorp_hubspot_save_settings( array( 'last_run' => nafcorp_now() ) );
        delete_transient( 'nafcorp_hubspot_running' );

        // More waiting: plan the next run.
        if ( '' === nafcorp_hubspot_settings()['problem'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $next = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT next_at FROM %i WHERE status = %s ORDER BY next_at ASC LIMIT 1', $table, 'queued' ) );
            if ( '' !== $next ) {
                $wait = max( $pause, strtotime( $next . ' UTC' ) - time(), 0 );
                nafcorp_hubspot_schedule( max( 30, $wait ) );
            }
        }
        return $done;
    }
}
add_action( 'nafcorp_hubspot_sync', 'nafcorp_hubspot_run' );

if ( ! function_exists( 'nafcorp_hubspot_split_name' ) ) {
    /**
     * "Sadia Rahman" -> [Sadia, Rahman].
     *
     * @return string[]
     */
    function nafcorp_hubspot_split_name( $name ) {
        $parts = preg_split( '/\s+/', trim( (string) $name ), 2 );
        return array( (string) ( $parts[0] ?? '' ), (string) ( $parts[1] ?? '' ) );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_contact_properties' ) ) {
    /**
     * Contact fields from a lead. Empty values are left out, so nothing
     * already in HubSpot is wiped.
     *
     * @param array $lead Lead row.
     * @return array
     */
    function nafcorp_hubspot_contact_properties( $lead ) {
        list( $first, $last ) = nafcorp_hubspot_split_name( $lead['name'] ?? '' );
        return array_filter(
            array(
                'email'     => (string) ( $lead['email'] ?? '' ),
                'firstname' => $first,
                'lastname'  => $last,
                'phone'     => (string) ( $lead['phone'] ?? '' ),
                'country'   => function_exists( 'nafcorp_country_name' ) ? nafcorp_country_name( (string) ( $lead['country'] ?? '' ) ) : '',
                'city'      => (string) ( $lead['city'] ?? '' ),
            ),
            'strlen'
        );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_upsert_contact' ) ) {
    /**
     * Update the lead's contact, or create it.
     *
     * @param array  $lead       Lead row.
     * @param string $contact_id Known contact ID, or ''.
     * @return string|array Contact ID, or the failed call.
     */
    function nafcorp_hubspot_upsert_contact( $lead, $contact_id ) {
        $props = nafcorp_hubspot_contact_properties( $lead );

        if ( '' !== $contact_id ) {
            $res = nafcorp_hubspot_request( 'PATCH', '/crm/v3/objects/contacts/' . rawurlencode( $contact_id ), array( 'properties' => $props ) );
            if ( ! is_wp_error( $res ) && 200 === $res['code'] ) {
                return $contact_id;
            }
            if ( is_wp_error( $res ) || 404 !== $res['code'] ) {
                return $res;
            }
            // Deleted in HubSpot: find or create it again below.
        }

        if ( ! empty( $props['email'] ) ) {
            $res = nafcorp_hubspot_request( 'PATCH', '/crm/v3/objects/contacts/' . rawurlencode( $props['email'] ) . '?idProperty=email', array( 'properties' => $props ) );
            if ( ! is_wp_error( $res ) && 200 === $res['code'] && ! empty( $res['body']['id'] ) ) {
                return (string) $res['body']['id'];
            }
            if ( is_wp_error( $res ) || 404 !== $res['code'] ) {
                return $res;
            }
        }

        $res = nafcorp_hubspot_request( 'POST', '/crm/v3/objects/contacts', array( 'properties' => array_merge( $props, array( 'lifecyclestage' => 'lead' ) ) ) );
        if ( ! is_wp_error( $res ) && 201 === $res['code'] && ! empty( $res['body']['id'] ) ) {
            return (string) $res['body']['id'];
        }
        // Created at the same moment by another request: use that contact.
        if ( ! is_wp_error( $res ) && 409 === $res['code'] && preg_match( '/Existing ID:\s*(\d+)/', (string) ( $res['body']['message'] ?? '' ), $m ) ) {
            return nafcorp_hubspot_upsert_contact( $lead, $m[1] );
        }
        return $res;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_summary' ) ) {
    /**
     * A short AI summary of an ended chat, made with the business's own AI
     * service (up to 50 a day). '' when it cannot be made.
     *
     * @param int $conversation_id Conversation ID.
     * @return string
     */
    function nafcorp_hubspot_summary( $conversation_id ) {
        $transcript = nafcorp_inbox_summary_transcript( $conversation_id );
        if ( '' === $transcript || ! nafcorp_rate_counters_allow( array( array( 'hubspot_summary_ai', 50 ) ), DAY_IN_SECONDS ) ) {
            return '';
        }
        $answer = nafcorp_ai_json_call(
            'Summarize this website chat for a CRM note. Include what the visitor wants, important facts (budget, timeline, products or services), anything already promised or done, and the recommended next step for the sales or support team. Return short plain-text bullet points, no Markdown. Write in the language of the chat.',
            "<chat>\n" . str_ireplace( array( '<chat>', '</chat>' ), '', $transcript ) . "\n</chat>",
            'crm_summary',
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
            500
        );
        return null === $answer ? '' : nafcorp_inbox_clean_summary( $answer );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_note_body' ) ) {
    /**
     * The note: where the chat came from, the lead details, the summary and
     * the chat itself. HTML, as HubSpot shows notes.
     *
     * @param array  $lead         Lead row.
     * @param array  $conversation Conversation row.
     * @param string $summary      "- " lines, or ''.
     * @return string
     */
    function nafcorp_hubspot_note_body( $lead, $conversation, $summary ) {
        $lines = array();
        if ( '' !== (string) $conversation['source_url'] ) {
            $lines[] = esc_html__( 'Page:', 'plug-chatbot' ) . ' ' . esc_html( (string) $conversation['source_url'] );
        }
        $lines[] = esc_html__( 'Started:', 'plug-chatbot' ) . ' ' . esc_html( gmdate( 'Y-m-d H:i', strtotime( $conversation['created_at'] . ' UTC' ) ) . ' UTC' );

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        if ( nafcorp_setting( $settings, 'lead_score_enabled' ) ) {
            $bands   = array(
                'hot'  => __( 'Hot', 'plug-chatbot' ),
                'warm' => __( 'Warm', 'plug-chatbot' ),
                'cold' => __( 'Cold', 'plug-chatbot' ),
            );
            $band    = nafcorp_lead_band( (int) $lead['score'], (string) $lead['qualification'] );
            $lines[] = esc_html__( 'Lead score:', 'plug-chatbot' ) . ' ' . esc_html( (int) $lead['score'] . ' (' . $bands[ $band ] . ')' );
        }
        $topics = array();
        $known  = nafcorp_dash_topics();
        foreach ( array_filter( explode( ',', (string) $lead['topics'] ) ) as $topic ) {
            $topics[] = $known[ $topic ]['label'] ?? $topic;
        }
        if ( $topics ) {
            $lines[] = esc_html__( 'Asked about:', 'plug-chatbot' ) . ' ' . esc_html( implode( ', ', $topics ) );
        }
        foreach (
            array(
                'budget'   => __( 'Budget:', 'plug-chatbot' ),
                'timeline' => __( 'Timeline:', 'plug-chatbot' ),
                'need'     => __( 'Need:', 'plug-chatbot' ),
            ) as $field => $label
        ) {
            if ( '' !== (string) ( $lead[ $field ] ?? '' ) ) {
                $lines[] = esc_html( $label ) . ' ' . esc_html( (string) $lead[ $field ] );
            }
        }

        /* translators: %s: site name. */
        $html = '<p><strong>' . esc_html( sprintf( __( 'Website chat on %s (Plug ChatBot)', 'plug-chatbot' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . '</strong><br>' . implode( '<br>', $lines ) . '</p>';

        if ( '' !== $summary ) {
            $html .= '<p><strong>' . esc_html__( 'Summary', 'plug-chatbot' ) . '</strong><br>' . nl2br( esc_html( $summary ), false ) . '</p>';
        }

        $transcript = nafcorp_inbox_summary_transcript( (int) $conversation['id'] );
        if ( '' !== $transcript ) {
            $html .= '<p><strong>' . esc_html__( 'Chat', 'plug-chatbot' ) . '</strong><br>' . nl2br( esc_html( $transcript ), false ) . '</p>';
        }
        // HubSpot notes hold up to 65,536 characters.
        return nafcorp_truncate_text( $html, 60000 );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_save_note' ) ) {
    /**
     * Add the chat note to the contact, or update the one added before.
     *
     * @return string|array Note ID, or the failed call.
     */
    function nafcorp_hubspot_save_note( $contact_id, $note_id, $body, $created_at ) {
        if ( '' !== $note_id ) {
            $res = nafcorp_hubspot_request( 'PATCH', '/crm/v3/objects/notes/' . rawurlencode( $note_id ), array( 'properties' => array( 'hs_note_body' => $body ) ) );
            if ( ! is_wp_error( $res ) && 200 === $res['code'] ) {
                return $note_id;
            }
            if ( is_wp_error( $res ) || 404 !== $res['code'] ) {
                return $res;
            }
        }
        $res = nafcorp_hubspot_request(
            'POST',
            '/crm/v3/objects/notes',
            array(
                'properties'   => array(
                    'hs_timestamp' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $created_at . ' UTC' ) ),
                    'hs_note_body' => $body,
                ),
                'associations' => array(
                    array(
                        'to'    => array( 'id' => (string) $contact_id ),
                        'types' => array(
                            array(
                                'associationCategory' => 'HUBSPOT_DEFINED',
                                'associationTypeId'   => 202, // Note to contact.
                            ),
                        ),
                    ),
                ),
            )
        );
        if ( ! is_wp_error( $res ) && 201 === $res['code'] && ! empty( $res['body']['id'] ) ) {
            return (string) $res['body']['id'];
        }
        return $res;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_send_lead' ) ) {
    /**
     * Send one queued lead.
     *
     * @param array $row Sync row.
     * @return string ok | failed | stop (key problem) | slow (HubSpot limit).
     */
    function nafcorp_hubspot_send_lead( $row ) {
        global $wpdb;
        $table   = nafcorp_table( 'hubspot_sync' );
        $lead_id = (int) $row['lead_id'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'leads' ), $lead_id ), ARRAY_A );
        if ( ! $lead ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->delete( $table, array( 'lead_id' => $lead_id ), array( '%d' ) );
            return 'ok';
        }
        if ( ! nafcorp_hubspot_contact_properties( $lead ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->update( $table, array( 'status' => 'failed', 'error' => __( 'This lead has no name, email or phone to send.', 'plug-chatbot' ) ), array( 'lead_id' => $lead_id ), array( '%s', '%s' ), array( '%d' ) );
            return 'failed';
        }

        $contact = nafcorp_hubspot_upsert_contact( $lead, (string) $row['contact_id'] );
        if ( ! is_string( $contact ) ) {
            return nafcorp_hubspot_failed( $row, $contact );
        }
        if ( $contact !== (string) $row['contact_id'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->update( $table, array( 'contact_id' => $contact ), array( 'lead_id' => $lead_id ), array( '%s' ), array( '%d' ) );
        }

        $settings = nafcorp_hubspot_settings();
        $note_id  = (string) $row['note_id'];
        $summary  = (string) $row['summary'];
        if ( $settings['notes'] && (int) $lead['conversation_id'] > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, source_url, created_at FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), (int) $lead['conversation_id'] ), ARRAY_A );
            if ( $conversation ) {
                if ( $settings['summaries'] && '' === $summary && 'closed' === $conversation['status'] ) {
                    $summary = nafcorp_hubspot_summary( (int) $conversation['id'] );
                }
                $note = nafcorp_hubspot_save_note( $contact, $note_id, nafcorp_hubspot_note_body( $lead, $conversation, $summary ), $conversation['created_at'] );
                if ( ! is_string( $note ) ) {
                    if ( '' !== $summary ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
                        $wpdb->update( $table, array( 'summary' => $summary ), array( 'lead_id' => $lead_id ), array( '%s' ), array( '%d' ) );
                    }
                    return nafcorp_hubspot_failed( $row, $note );
                }
                $note_id = $note;
            }
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
        $wpdb->update(
            $table,
            array(
                'status'    => 'synced',
                'contact_id' => $contact,
                'note_id'   => $note_id,
                'summary'   => $summary,
                'attempts'  => 0,
                'error'     => '',
                'synced_at' => nafcorp_now(),
            ),
            array( 'lead_id' => $lead_id ),
            array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' ),
            array( '%d' )
        );
        return 'ok';
    }
}

if ( ! function_exists( 'nafcorp_hubspot_failed' ) ) {
    /**
     * Record a failed send: a key problem pauses everything, a HubSpot limit
     * waits, a network or server error tries again later (5 times), and a
     * rejected contact (bad email and so on) stops for this lead.
     *
     * @param array          $row Sync row.
     * @param array|WP_Error $res Failed call.
     * @return string failed | stop | slow
     */
    function nafcorp_hubspot_failed( $row, $res ) {
        global $wpdb;
        $table = nafcorp_table( 'hubspot_sync' );
        $code  = is_wp_error( $res ) ? 0 : (int) $res['code'];
        $where = array( 'lead_id' => (int) $row['lead_id'] );

        if ( 401 === $code || 403 === $code ) {
            nafcorp_hubspot_save_settings( array( 'problem' => 401 === $code ? 'key' : 'scope' ) );
            return 'stop';
        }
        if ( 429 === $code ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->update( $table, array( 'next_at' => gmdate( 'Y-m-d H:i:s', time() + 2 * MINUTE_IN_SECONDS ) ), $where, array( '%s' ), array( '%d' ) );
            return 'slow';
        }

        $attempts = (int) $row['attempts'] + 1;
        $retry    = 0 === $code || $code >= 500;
        if ( $retry && $attempts < 5 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->update(
                $table,
                array(
                    'attempts' => $attempts,
                    'error'    => nafcorp_hubspot_error_text( $res ),
                    'next_at'  => gmdate( 'Y-m-d H:i:s', time() + $attempts * 5 * MINUTE_IN_SECONDS ),
                ),
                $where,
                array( '%d', '%s', '%s' ),
                array( '%d' )
            );
            return 'failed';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
        $wpdb->update(
            $table,
            array(
                'status'   => 'failed',
                'attempts' => $attempts,
                'error'    => nafcorp_hubspot_error_text( $res ),
            ),
            $where,
            array( '%s', '%d', '%s' ),
            array( '%d' )
        );
        return 'failed';
    }
}

/* ------------------------------------------------------------------ for the Leads page */

if ( ! function_exists( 'nafcorp_hubspot_states' ) ) {
    /**
     * HubSpot state for a page of leads, in one query.
     *
     * @param int[] $lead_ids Lead IDs on the page (at most 100 are read).
     * @return array<int,array{contact_id:string,status:string,error:string,synced_at:?string}>
     */
    function nafcorp_hubspot_states( $lead_ids ) {
        global $wpdb;
        $ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', (array) $lead_ids ) ) ) ), 0, 100 );
        if ( ! $ids || ! nafcorp_hubspot_connected() ) {
            return array();
        }
        $marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $marks is only %d placeholders.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT lead_id, contact_id, status, error, synced_at FROM %i WHERE lead_id IN ({$marks})", array_merge( array( nafcorp_table( 'hubspot_sync' ) ), $ids ) ), ARRAY_A );
        $out  = array();
        foreach ( $rows as $row ) {
            $out[ (int) $row['lead_id'] ] = $row;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_state_pill' ) ) {
    /**
     * A small pill for one lead's HubSpot state, for the leads list.
     *
     * @param array|null $row Row from nafcorp_hubspot_states(), or null.
     * @return string
     */
    function nafcorp_hubspot_state_pill( $row ) {
        if ( ! $row ) {
            return '<span class="nafcorp-ld-muted">' . esc_html__( 'Not sent', 'plug-chatbot' ) . '</span>';
        }
        if ( 'failed' === $row['status'] ) {
            return '<span class="nafcorp-ui-pill is-bad" title="' . esc_attr( (string) $row['error'] ) . '">' . esc_html__( 'Failed', 'plug-chatbot' ) . '</span>';
        }
        if ( 'queued' === $row['status'] ) {
            return '<span class="nafcorp-ui-pill is-free">' . esc_html__( 'Sending soon', 'plug-chatbot' ) . '</span>';
        }
        $title = ! empty( $row['synced_at'] ) && function_exists( 'nafcorp_app_when' ) ? nafcorp_app_when( $row['synced_at'] ) : '';
        return '<span class="nafcorp-ui-pill is-good" title="' . esc_attr( $title ) . '">' . esc_html__( 'In HubSpot', 'plug-chatbot' ) . '</span>';
    }
}

if ( ! function_exists( 'nafcorp_hubspot_lead_fact' ) ) {
    /**
     * The lead's HubSpot state as small markup, or '' when HubSpot is not
     * connected.
     *
     * @param int $lead_id Lead ID.
     * @return string
     */
    function nafcorp_hubspot_lead_fact( $lead_id ) {
        global $wpdb;
        if ( ! nafcorp_hubspot_connected() ) {
            return '';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT contact_id, status, error, synced_at FROM %i WHERE lead_id = %d', nafcorp_table( 'hubspot_sync' ), absint( $lead_id ) ), ARRAY_A );
        if ( ! $row ) {
            return esc_html__( 'Not sent', 'plug-chatbot' );
        }
        if ( 'failed' === $row['status'] ) {
            return '<span class="nafcorp-ui-pill is-bad">' . esc_html__( 'Failed', 'plug-chatbot' ) . '</span> ' . esc_html( (string) $row['error'] );
        }
        if ( 'queued' === $row['status'] ) {
            return '<span class="nafcorp-ui-pill is-free">' . esc_html__( 'Sending soon', 'plug-chatbot' ) . '</span>';
        }
        $url  = nafcorp_hubspot_contact_url( $row['contact_id'] );
        $html = '<span class="nafcorp-ui-pill is-good">' . esc_html__( 'Sent', 'plug-chatbot' ) . '</span>';
        if ( ! empty( $row['synced_at'] ) && function_exists( 'nafcorp_app_when' ) ) {
            $html .= ' <span class="nafcorp-ld-muted">' . esc_html( nafcorp_app_when( $row['synced_at'] ) ) . '</span>';
        }
        if ( '' !== $url ) {
            $html .= ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open in HubSpot', 'plug-chatbot' ) . '</a>';
        }
        return $html;
    }
}
