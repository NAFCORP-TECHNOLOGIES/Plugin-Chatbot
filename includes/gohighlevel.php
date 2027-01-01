<?php
/**
 * GoHighLevel: send leads to the business's own GoHighLevel sub-account as
 * contacts, with the chat as a note, and notes for appointments and tickets.
 *
 * The business pastes a Private Integration token and its Location ID.
 * Nothing goes through PluginChatBot: this site talks to
 * services.leadconnectorhq.com directly, in the background (WP-Cron),
 * 10 leads at a time, so the chat never waits.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_GHL_API' ) ) {
    define( 'NAFCORP_GHL_API', 'https://services.leadconnectorhq.com' );
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_ghl_settings' ) ) {
    /**
     * Saved settings with defaults. The token stays encrypted here.
     *
     * @return array
     */
    function nafcorp_ghl_settings() {
        $saved = get_option( 'nafcorp_ghl', array() );
        return array_merge(
            array(
                'token'          => '',
                'location_id'    => '',
                'location_name'  => '',
                'connected_at'   => '',
                'sync_leads'     => true,
                'notes'          => true,
                'activity_notes' => true,
                'problem'        => '',
                'note_problem'   => '',
                'last_run'       => '',
            ),
            is_array( $saved ) ? $saved : array()
        );
    }
}

if ( ! function_exists( 'nafcorp_ghl_save_settings' ) ) {
    /**
     * @param array $changes Keys to change.
     */
    function nafcorp_ghl_save_settings( array $changes ) {
        update_option( 'nafcorp_ghl', array_merge( nafcorp_ghl_settings(), $changes ), false );
    }
}

if ( ! function_exists( 'nafcorp_ghl_token' ) ) {
    /**
     * The token, decrypted, or ''.
     *
     * @return string
     */
    function nafcorp_ghl_token() {
        $settings = nafcorp_ghl_settings();
        return '' !== $settings['token'] ? nafcorp_decrypt_key( $settings['token'] ) : '';
    }
}

if ( ! function_exists( 'nafcorp_ghl_connected' ) ) {
    function nafcorp_ghl_connected() {
        return '' !== nafcorp_ghl_token() && '' !== nafcorp_ghl_settings()['location_id'];
    }
}

/* ------------------------------------------------------------------ requests */

if ( ! function_exists( 'nafcorp_ghl_request' ) ) {
    /**
     * One GoHighLevel API call.
     *
     * @param string     $method GET | POST | PUT.
     * @param string     $path   Path after the host, starting with /.
     * @param array|null $body   JSON body.
     * @param string     $token  Token, or '' for the saved one.
     * @return array{code: int, body: array}|WP_Error
     */
    function nafcorp_ghl_request( $method, $path, $body = null, $token = '' ) {
        $token = '' !== $token ? $token : nafcorp_ghl_token();
        if ( '' === $token ) {
            return new WP_Error( 'nafcorp_ghl_no_key', __( 'GoHighLevel is not connected.', 'plug-chatbot' ) );
        }
        $args = array(
            'method'  => $method,
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Version'       => '2021-07-28',
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ),
        );
        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }
        $response = wp_remote_request( NAFCORP_GHL_API . $path, $args );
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

if ( ! function_exists( 'nafcorp_ghl_error_text' ) ) {
    /**
     * A short error for the business, from a failed call.
     *
     * @param array|WP_Error $res Result of nafcorp_ghl_request().
     * @return string
     */
    function nafcorp_ghl_error_text( $res ) {
        if ( is_wp_error( $res ) ) {
            return nafcorp_truncate_text( __( 'Could not reach GoHighLevel: ', 'plug-chatbot' ) . $res->get_error_message(), 180 );
        }
        $message = $res['body']['message'] ?? '';
        if ( is_array( $message ) ) {
            $message = implode( ' ', array_map( 'strval', $message ) );
        }
        $message = sanitize_text_field( (string) $message );
        /* translators: %d: HTTP status code. */
        $prefix = sprintf( __( 'GoHighLevel said no (%d).', 'plug-chatbot' ), (int) $res['code'] );
        return nafcorp_truncate_text( '' !== $message ? $prefix . ' ' . $message : $prefix, 180 );
    }
}

if ( ! function_exists( 'nafcorp_ghl_check' ) ) {
    /**
     * Check a token and Location ID with GoHighLevel.
     *
     * @param string $token       Token.
     * @param string $location_id Location ID.
     * @return string|WP_Error Location name ('' when GoHighLevel does not say).
     */
    function nafcorp_ghl_check( $token, $location_id ) {
        $res = nafcorp_ghl_request( 'GET', '/contacts/?locationId=' . rawurlencode( $location_id ) . '&limit=1', null, $token );
        if ( is_wp_error( $res ) ) {
            return new WP_Error( 'network', nafcorp_ghl_error_text( $res ) );
        }
        if ( 401 === $res['code'] ) {
            return new WP_Error( 'token', __( 'GoHighLevel did not accept this token. Copy it again and paste the whole token.', 'plug-chatbot' ) );
        }
        if ( 403 === $res['code'] ) {
            return new WP_Error( 'scope', __( 'This token cannot use contacts in this location. Check the Location ID, and give the token the contacts.readonly and contacts.write scopes.', 'plug-chatbot' ) );
        }
        if ( $res['code'] < 200 || $res['code'] >= 300 ) {
            return new WP_Error( 'other', nafcorp_ghl_error_text( $res ) );
        }
        $name = '';
        $loc  = nafcorp_ghl_request( 'GET', '/locations/' . rawurlencode( $location_id ), null, $token );
        if ( ! is_wp_error( $loc ) && 200 === $loc['code'] ) {
            $name = nafcorp_cut( sanitize_text_field( (string) ( $loc['body']['location']['name'] ?? '' ) ), 100 );
        }
        return $name;
    }
}

if ( ! function_exists( 'nafcorp_ghl_connect' ) ) {
    /**
     * Check and save a token and Location ID.
     *
     * @param string $token       Token as typed.
     * @param string $location_id Location ID as typed.
     * @return true|WP_Error
     */
    function nafcorp_ghl_connect( $token, $location_id ) {
        $token       = trim( preg_replace( '/\s+/', '', (string) $token ) );
        $location_id = trim( (string) $location_id );
        if ( '' === $token || strlen( $token ) > 500 ) {
            return new WP_Error( 'empty', __( 'Paste your GoHighLevel token.', 'plug-chatbot' ) );
        }
        if ( ! preg_match( '/^[A-Za-z0-9_-]{6,64}$/', $location_id ) ) {
            return new WP_Error( 'location', __( 'Paste the Location ID from Settings, then Business Profile in GoHighLevel.', 'plug-chatbot' ) );
        }
        $name = nafcorp_ghl_check( $token, $location_id );
        if ( is_wp_error( $name ) ) {
            return $name;
        }
        $encrypted = nafcorp_encrypt_key( $token );
        if ( '' === $encrypted ) {
            return new WP_Error( 'encrypt', __( 'The token could not be saved safely on this server (OpenSSL is missing).', 'plug-chatbot' ) );
        }
        $was = nafcorp_ghl_settings();
        nafcorp_ghl_save_settings(
            array(
                'token'         => $encrypted,
                'location_id'   => $location_id,
                'location_name' => $name,
                'connected_at'  => '' !== $was['connected_at'] && $was['location_id'] === $location_id ? $was['connected_at'] : nafcorp_now(),
                'problem'       => '',
            )
        );
        // A different location: the saved contact and note IDs belong to the
        // old one, so every lead is sent fresh.
        if ( $was['location_id'] !== $location_id && '' !== $was['connected_at'] ) {
            nafcorp_ghl_forget_all();
        }
        nafcorp_ghl_schedule( 5 );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_ghl_disconnect' ) ) {
    function nafcorp_ghl_disconnect() {
        nafcorp_ghl_save_settings(
            array(
                'token'         => '',
                'location_id'   => '',
                'location_name' => '',
                'connected_at'  => '',
                'problem'       => '',
                'note_problem'  => '',
            )
        );
        nafcorp_ghl_forget_all();
        wp_unschedule_hook( 'nafcorp_ghl_sync' );
        wp_unschedule_hook( 'nafcorp_ghl_note_send' );
    }
}

/* ------------------------------------------------------------------ queue */

if ( ! function_exists( 'nafcorp_ghl_schedule' ) ) {
    /**
     * Run the sender in $delay seconds, unless a run is already planned.
     */
    function nafcorp_ghl_schedule( $delay = 60 ) {
        if ( ! wp_next_scheduled( 'nafcorp_ghl_sync' ) ) {
            wp_schedule_single_event( time() + max( 1, (int) $delay ), 'nafcorp_ghl_sync' );
        }
    }
}

if ( ! function_exists( 'nafcorp_ghl_queue' ) ) {
    /**
     * Mark a lead to be sent, a minute after its last change.
     *
     * @param int $lead_id Lead ID.
     */
    function nafcorp_ghl_queue( $lead_id ) {
        global $wpdb;
        $lead_id = absint( $lead_id );
        if ( $lead_id <= 0 || ! nafcorp_ghl_connected() || ! nafcorp_ghl_settings()['sync_leads'] ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO %i (lead_id, status, attempts, error, next_at) VALUES (%d, %s, 0, %s, %s)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), attempts = 0, error = VALUES(error), next_at = VALUES(next_at)',
                nafcorp_table( 'ghl_sync' ),
                $lead_id,
                'queued',
                '',
                gmdate( 'Y-m-d H:i:s', time() + MINUTE_IN_SECONDS )
            )
        );
        nafcorp_ghl_schedule( MINUTE_IN_SECONDS + 10 );
    }
}
add_action( 'nafcorp_lead_changed', 'nafcorp_ghl_queue' );

add_action(
    'nafcorp_conversation_closed',
    static function ( $conversation_id ) {
        global $wpdb;
        if ( ! nafcorp_ghl_connected() ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT lead_id FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), absint( $conversation_id ) ) );
        if ( $lead_id > 0 ) {
            nafcorp_ghl_queue( $lead_id );
        }
    }
);

if ( ! function_exists( 'nafcorp_ghl_queue_all' ) ) {
    /**
     * Send the newest 1,000 leads.
     *
     * @return int Leads waiting.
     */
    function nafcorp_ghl_queue_all() {
        global $wpdb;
        if ( ! nafcorp_ghl_connected() ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO %i (lead_id, status, attempts, error, next_at)
                 SELECT id, %s, 0, %s, %s FROM %i ORDER BY id DESC LIMIT 1000
                 ON DUPLICATE KEY UPDATE status = VALUES(status), attempts = 0, error = VALUES(error), next_at = VALUES(next_at)',
                nafcorp_table( 'ghl_sync' ),
                'queued',
                '',
                nafcorp_now(),
                nafcorp_table( 'leads' )
            )
        );
        nafcorp_ghl_schedule( 5 );
        return nafcorp_ghl_counts()['queued'];
    }
}

if ( ! function_exists( 'nafcorp_ghl_retry_failed' ) ) {
    function nafcorp_ghl_retry_failed() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, attempts = 0, error = %s, next_at = %s WHERE status = %s', nafcorp_table( 'ghl_sync' ), 'queued', '', nafcorp_now(), 'failed' ) );
        nafcorp_ghl_schedule( 5 );
    }
}

if ( ! function_exists( 'nafcorp_ghl_forget_all' ) ) {
    function nafcorp_ghl_forget_all() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', nafcorp_table( 'ghl_sync' ) ) );
    }
}

if ( ! function_exists( 'nafcorp_ghl_forget_leads' ) ) {
    /**
     * Leads were deleted: drop their sync records.
     *
     * @param int[] $lead_ids Lead IDs.
     */
    function nafcorp_ghl_forget_leads( $lead_ids ) {
        global $wpdb;
        $lead_ids = array_values( array_filter( array_map( 'absint', (array) $lead_ids ) ) );
        if ( ! $lead_ids ) {
            return;
        }
        $placeholders = implode( ',', array_fill( 0, count( $lead_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE lead_id IN ($placeholders)", array_merge( array( nafcorp_table( 'ghl_sync' ) ), $lead_ids ) ) );
    }
}
add_action( 'nafcorp_leads_deleted', 'nafcorp_ghl_forget_leads' );

if ( ! function_exists( 'nafcorp_ghl_privacy_data' ) ) {
    /**
     * Personal data export: when the lead was sent to GoHighLevel.
     *
     * @param array $data Export fields.
     * @param array $lead Lead row.
     * @return array
     */
    function nafcorp_ghl_privacy_data( $data, $lead ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT status, synced_at FROM %i WHERE lead_id = %d', nafcorp_table( 'ghl_sync' ), (int) $lead['id'] ), ARRAY_A );
        if ( $row && 'synced' === $row['status'] && ! empty( $row['synced_at'] ) ) {
            $data[] = array(
                'name'  => __( 'Sent to GoHighLevel', 'plug-chatbot' ),
                'value' => $row['synced_at'] . ' UTC',
            );
        }
        return $data;
    }
}
add_filter( 'nafcorp_privacy_lead_data', 'nafcorp_ghl_privacy_data', 10, 2 );

if ( ! function_exists( 'nafcorp_ghl_counts' ) ) {
    /**
     * @return array{synced: int, queued: int, failed: int}
     */
    function nafcorp_ghl_counts() {
        global $wpdb;
        $out = array(
            'synced' => 0,
            'queued' => 0,
            'failed' => 0,
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', nafcorp_table( 'ghl_sync' ) ), ARRAY_A );
        foreach ( (array) $rows as $row ) {
            if ( isset( $out[ $row['status'] ] ) ) {
                $out[ $row['status'] ] = (int) $row['n'];
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_ghl_lead_state' ) ) {
    /**
     * One lead's GoHighLevel state as small markup, '' when not connected.
     *
     * @param int $lead_id Lead ID.
     * @return string
     */
    function nafcorp_ghl_lead_state( $lead_id ) {
        global $wpdb;
        if ( ! nafcorp_ghl_connected() ) {
            return '';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT status, error FROM %i WHERE lead_id = %d', nafcorp_table( 'ghl_sync' ), (int) $lead_id ), ARRAY_A );
        if ( ! $row ) {
            return '<span class="nafcorp-ld-muted">' . esc_html__( 'Not sent', 'plug-chatbot' ) . '</span>';
        }
        if ( 'failed' === $row['status'] ) {
            return '<span class="nafcorp-ui-pill is-bad" title="' . esc_attr( (string) $row['error'] ) . '">' . esc_html__( 'Failed', 'plug-chatbot' ) . '</span>';
        }
        if ( 'queued' === $row['status'] ) {
            return '<span class="nafcorp-ui-pill is-free">' . esc_html__( 'Sending soon', 'plug-chatbot' ) . '</span>';
        }
        return '<span class="nafcorp-ui-pill is-good">' . esc_html__( 'In GoHighLevel', 'plug-chatbot' ) . '</span>';
    }
}

/* ------------------------------------------------------------------ sending */

if ( ! function_exists( 'nafcorp_ghl_contact_body' ) ) {
    /**
     * Contact fields from a lead. Empty values are left out.
     *
     * @param array $lead Lead row (name, email, phone, country, city).
     * @return array
     */
    function nafcorp_ghl_contact_body( $lead ) {
        $parts = preg_split( '/\s+/', trim( (string) ( $lead['name'] ?? '' ) ), 2 );
        $body  = array_filter(
            array(
                'firstName' => (string) ( $parts[0] ?? '' ),
                'lastName'  => (string) ( $parts[1] ?? '' ),
                'email'     => (string) ( $lead['email'] ?? '' ),
                'phone'     => (string) ( $lead['phone'] ?? '' ),
                'country'   => function_exists( 'nafcorp_country_clean' ) ? nafcorp_country_clean( (string) ( $lead['country'] ?? '' ) ) : '',
                'city'      => (string) ( $lead['city'] ?? '' ),
            ),
            'strlen'
        );
        if ( empty( $body['email'] ) && empty( $body['phone'] ) ) {
            return array();
        }
        $body['locationId'] = nafcorp_ghl_settings()['location_id'];
        $body['source']     = 'Plug ChatBot';
        return $body;
    }
}

if ( ! function_exists( 'nafcorp_ghl_upsert_contact' ) ) {
    /**
     * Update the contact with this email or phone, or create it.
     *
     * @param array $lead Lead row.
     * @return string|array|WP_Error Contact ID, or the failed call.
     */
    function nafcorp_ghl_upsert_contact( $lead ) {
        $body = nafcorp_ghl_contact_body( $lead );
        if ( ! $body ) {
            return new WP_Error( 'empty', __( 'This lead has no email or phone to send.', 'plug-chatbot' ) );
        }
        $res = nafcorp_ghl_request( 'POST', '/contacts/upsert', $body );
        if ( ! is_wp_error( $res ) && in_array( $res['code'], array( 200, 201 ), true ) && ! empty( $res['body']['contact']['id'] ) ) {
            return (string) $res['body']['contact']['id'];
        }
        return $res;
    }
}

if ( ! function_exists( 'nafcorp_ghl_save_note' ) ) {
    /**
     * Add a note to the contact, or update the one added before.
     *
     * @param string $contact_id Contact ID.
     * @param string $note_id    Note ID, or ''.
     * @param string $text       Plain text.
     * @return string|array|WP_Error Note ID, or the failed call.
     */
    function nafcorp_ghl_save_note( $contact_id, $note_id, $text ) {
        $path = '/contacts/' . rawurlencode( $contact_id ) . '/notes';
        $text = nafcorp_truncate_text( (string) $text, 10000 );
        if ( '' !== $note_id ) {
            $res = nafcorp_ghl_request( 'PUT', $path . '/' . rawurlencode( $note_id ), array( 'body' => $text ) );
            if ( ! is_wp_error( $res ) && 200 === $res['code'] ) {
                return $note_id;
            }
            if ( is_wp_error( $res ) || ( 404 !== $res['code'] && 400 !== $res['code'] ) ) {
                return $res;
            }
        }
        $res = nafcorp_ghl_request( 'POST', $path, array( 'body' => $text ) );
        if ( ! is_wp_error( $res ) && in_array( $res['code'], array( 200, 201 ), true ) && ! empty( $res['body']['note']['id'] ) ) {
            return (string) $res['body']['note']['id'];
        }
        return $res;
    }
}

if ( ! function_exists( 'nafcorp_ghl_plain' ) ) {
    /**
     * HTML note (as made for HubSpot) as plain text lines.
     *
     * @param string $html HTML.
     * @return string
     */
    function nafcorp_ghl_plain( $html ) {
        $text = preg_replace( '#<br\s*/?>|</p>#i', "\n", (string) $html );
        $text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
        return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
    }
}

if ( ! function_exists( 'nafcorp_ghl_send_lead' ) ) {
    /**
     * Send one queued lead.
     *
     * @param array $row Sync row.
     * @return string ok | failed | stop | slow
     */
    function nafcorp_ghl_send_lead( $row ) {
        global $wpdb;
        $table   = nafcorp_table( 'ghl_sync' );
        $lead_id = (int) $row['lead_id'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'leads' ), $lead_id ), ARRAY_A );
        if ( ! $lead ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->delete( $table, array( 'lead_id' => $lead_id ), array( '%d' ) );
            return 'ok';
        }
        if ( ! nafcorp_ghl_contact_body( $lead ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->update( $table, array( 'status' => 'failed', 'error' => __( 'This lead has no email or phone to send.', 'plug-chatbot' ) ), array( 'lead_id' => $lead_id ), array( '%s', '%s' ), array( '%d' ) );
            return 'failed';
        }

        $contact = nafcorp_ghl_upsert_contact( $lead );
        if ( ! is_string( $contact ) ) {
            return nafcorp_ghl_failed( $row, $contact );
        }

        $note_id = (string) $row['note_id'];
        if ( nafcorp_ghl_settings()['notes'] && (int) $lead['conversation_id'] > 0 && function_exists( 'nafcorp_hubspot_note_body' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, source_url, created_at, ai_summary FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), (int) $lead['conversation_id'] ), ARRAY_A );
            if ( $conversation ) {
                $note = nafcorp_ghl_save_note( $contact, $note_id, nafcorp_ghl_plain( nafcorp_hubspot_note_body( $lead, $conversation, (string) $conversation['ai_summary'] ) ) );
                if ( ! is_string( $note ) ) {
                    return nafcorp_ghl_failed( $row, $note );
                }
                $note_id = $note;
            }
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
        $wpdb->update(
            $table,
            array(
                'status'     => 'synced',
                'contact_id' => $contact,
                'note_id'    => $note_id,
                'attempts'   => 0,
                'error'      => '',
                'synced_at'  => nafcorp_now(),
            ),
            array( 'lead_id' => $lead_id ),
            array( '%s', '%s', '%s', '%d', '%s', '%s' ),
            array( '%d' )
        );
        return 'ok';
    }
}

if ( ! function_exists( 'nafcorp_ghl_failed' ) ) {
    /**
     * Record a failed send: a token problem pauses everything, a limit
     * waits, a network or server error tries again (5 times), anything else
     * stops for this lead.
     *
     * @param array          $row Sync row.
     * @param array|WP_Error $res Failed call.
     * @return string failed | stop | slow
     */
    function nafcorp_ghl_failed( $row, $res ) {
        global $wpdb;
        $table = nafcorp_table( 'ghl_sync' );
        $code  = is_wp_error( $res ) ? 0 : (int) $res['code'];
        $where = array( 'lead_id' => (int) $row['lead_id'] );

        if ( 401 === $code || 403 === $code ) {
            nafcorp_ghl_save_settings( array( 'problem' => 401 === $code ? 'key' : 'scope' ) );
            return 'stop';
        }
        if ( 429 === $code ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
            $wpdb->update( $table, array( 'next_at' => gmdate( 'Y-m-d H:i:s', time() + 2 * MINUTE_IN_SECONDS ) ), $where, array( '%s' ), array( '%d' ) );
            return 'slow';
        }
        $attempts = (int) $row['attempts'] + 1;
        $error    = is_wp_error( $res ) && 'empty' === $res->get_error_code() ? $res->get_error_message() : nafcorp_ghl_error_text( $res );
        $retry    = ( 0 === $code && ! ( is_wp_error( $res ) && 'empty' === $res->get_error_code() ) ) || $code >= 500;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own sync table.
        $wpdb->update(
            $table,
            $retry && $attempts < 5
                ? array( 'attempts' => $attempts, 'error' => $error, 'next_at' => gmdate( 'Y-m-d H:i:s', time() + $attempts * 5 * MINUTE_IN_SECONDS ) )
                : array( 'status' => 'failed', 'attempts' => $attempts, 'error' => $error ),
            $where,
            $retry && $attempts < 5 ? array( '%d', '%s', '%s' ) : array( '%s', '%d', '%s' ),
            array( '%d' )
        );
        return 'failed';
    }
}

if ( ! function_exists( 'nafcorp_ghl_run' ) ) {
    /**
     * Send up to 10 waiting leads. Runs from WP-Cron.
     *
     * @return int Leads handled.
     */
    function nafcorp_ghl_run() {
        global $wpdb;
        if ( ! nafcorp_ghl_connected() || '' !== nafcorp_ghl_settings()['problem'] || get_transient( 'nafcorp_ghl_running' ) ) {
            return 0;
        }
        set_transient( 'nafcorp_ghl_running', 1, 5 * MINUTE_IN_SECONDS );

        $table = nafcorp_table( 'ghl_sync' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND next_at <= %s ORDER BY next_at ASC LIMIT 10', $table, 'queued', nafcorp_now() ), ARRAY_A );
        $done  = 0;
        $pause = 0;
        foreach ( (array) $rows as $row ) {
            $result = nafcorp_ghl_send_lead( $row );
            ++$done;
            if ( 'stop' === $result ) {
                break;
            }
            if ( 'slow' === $result ) {
                $pause = 2 * MINUTE_IN_SECONDS;
                break;
            }
        }
        nafcorp_ghl_save_settings( array( 'last_run' => nafcorp_now() ) );
        delete_transient( 'nafcorp_ghl_running' );

        if ( '' === nafcorp_ghl_settings()['problem'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $next = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT next_at FROM %i WHERE status = %s ORDER BY next_at ASC LIMIT 1', $table, 'queued' ) );
            if ( '' !== $next ) {
                nafcorp_ghl_schedule( max( 30, $pause, strtotime( $next . ' UTC' ) - time() ) );
            }
        }
        return $done;
    }
}
add_action( 'nafcorp_ghl_sync', 'nafcorp_ghl_run' );

/* ------------------------------------------------------------------ appointment and ticket notes */

if ( ! function_exists( 'nafcorp_ghl_note_queue' ) ) {
    /**
     * Send a note for an appointment or ticket soon.
     *
     * @param string $type  appointment | ticket.
     * @param int    $id    ID.
     * @param string $event What happened.
     * @return bool Queued.
     */
    function nafcorp_ghl_note_queue( $type, $id, $event ) {
        if ( ! nafcorp_ghl_connected() || ! nafcorp_ghl_settings()['activity_notes'] || (int) $id <= 0 ) {
            return false;
        }
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return false;
        }
        return false !== wp_schedule_single_event( time() + 30, 'nafcorp_ghl_note_send', array( (string) $type, (int) $id, sanitize_key( $event ), time(), 0 ) );
    }
}

add_action(
    'nafcorp_appointment_created',
    static function ( $id ) {
        nafcorp_ghl_note_queue( 'appointment', $id, 'booked' );
    }
);
add_action(
    'nafcorp_appointment_moved',
    static function ( $id ) {
        nafcorp_ghl_note_queue( 'appointment', $id, 'moved' );
    }
);
add_action(
    'nafcorp_appointment_status',
    static function ( $id, $action ) {
        nafcorp_ghl_note_queue( 'appointment', $id, (string) $action );
    },
    10,
    2
);
add_action(
    'nafcorp_ticket_created',
    static function ( $id ) {
        nafcorp_ghl_note_queue( 'ticket', $id, 'created' );
    }
);

if ( ! function_exists( 'nafcorp_ghl_note_send' ) ) {
    /**
     * Send one appointment or ticket note (WP-Cron), tried once more 10
     * minutes later when GoHighLevel is busy.
     *
     * @param string $type    appointment | ticket.
     * @param int    $id      ID.
     * @param string $event   Event.
     * @param int    $queued  When it was queued.
     * @param int    $attempt 0 or 1.
     * @return string sent | skipped | failed | retry
     */
    function nafcorp_ghl_note_send( $type, $id, $event, $queued = 0, $attempt = 0 ) {
        if ( ! nafcorp_ghl_connected() || ! nafcorp_ghl_settings()['activity_notes'] || ! function_exists( 'nafcorp_hubspot_note_data' ) ) {
            return 'skipped';
        }
        $data = nafcorp_hubspot_note_data( (string) $type, (int) $id, (string) $event );
        if ( ! $data ) {
            return 'skipped';
        }
        $contact = nafcorp_ghl_upsert_contact( $data['lead'] );
        $res     = is_string( $contact ) ? nafcorp_ghl_save_note( $contact, '', nafcorp_ghl_plain( $data['body'] ) ) : $contact;
        if ( is_string( $res ) ) {
            nafcorp_ghl_save_settings( array( 'note_problem' => '' ) );
            return 'sent';
        }
        $code = is_array( $res ) ? (int) $res['code'] : 0;
        if ( 0 === (int) $attempt && ( 0 === $code || 429 === $code || $code >= 500 ) ) {
            wp_schedule_single_event( time() + 600, 'nafcorp_ghl_note_send', array( (string) $type, (int) $id, (string) $event, (int) $queued, 1 ) );
            return 'retry';
        }
        nafcorp_ghl_save_settings( array( 'note_problem' => nafcorp_ghl_error_text( $res ) ) );
        return 'failed';
    }
}
add_action( 'nafcorp_ghl_note_send', 'nafcorp_ghl_note_send', 10, 5 );
