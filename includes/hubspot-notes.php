<?php
/**
 * HubSpot notes for appointments and tickets.
 *
 * When a visitor books, moves or cancels an appointment (or the team accepts,
 * declines or marks it), and when a visitor leaves a ticket, a short note is
 * added to the visitor's HubSpot contact. The contact is found by email, or
 * made when it is not in HubSpot yet. Sent a little later by WP-Cron, so the
 * visitor never waits for HubSpot.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_hubspot_notes_on' ) ) {
    /**
     * HubSpot is connected and "Add appointments and tickets as notes" is on.
     *
     * @return bool
     */
    function nafcorp_hubspot_notes_on() {
        if ( ! function_exists( 'nafcorp_hubspot_connected' ) || ! nafcorp_hubspot_connected() ) {
            return false;
        }
        $settings = nafcorp_hubspot_settings();
        return ! empty( $settings['activity_notes'] );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_note_queue' ) ) {
    /**
     * Send a note soon.
     *
     * @param string $type  appointment | ticket.
     * @param int    $id    Appointment or conversation ID.
     * @param string $event What happened.
     * @return bool Queued.
     */
    function nafcorp_hubspot_note_queue( $type, $id, $event ) {
        if ( ! nafcorp_hubspot_notes_on() || ! in_array( $type, array( 'appointment', 'ticket' ), true ) || (int) $id <= 0 ) {
            return false;
        }
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return false;
        }
        $args = array( $type, (int) $id, sanitize_key( $event ), time(), 0 );
        return false !== wp_schedule_single_event( time() + 30, 'nafcorp_hubspot_note_send', $args );
    }
}

add_action(
    'nafcorp_appointment_created',
    static function ( $id ) {
        nafcorp_hubspot_note_queue( 'appointment', $id, 'booked' );
    }
);
add_action(
    'nafcorp_appointment_moved',
    static function ( $id ) {
        nafcorp_hubspot_note_queue( 'appointment', $id, 'moved' );
    }
);
add_action(
    'nafcorp_appointment_status',
    static function ( $id, $action ) {
        nafcorp_hubspot_note_queue( 'appointment', $id, (string) $action );
    },
    10,
    2
);
add_action(
    'nafcorp_ticket_created',
    static function ( $id ) {
        nafcorp_hubspot_note_queue( 'ticket', $id, 'created' );
    }
);

if ( ! function_exists( 'nafcorp_hubspot_note_event_label' ) ) {
    /**
     * Plain words for what happened.
     *
     * @param string $type  appointment | ticket.
     * @param string $event Event.
     * @return string
     */
    function nafcorp_hubspot_note_event_label( $type, $event ) {
        if ( 'ticket' === $type ) {
            return __( 'Left a ticket in the chat', 'plug-chatbot' );
        }
        $labels = array(
            'booked'   => __( 'Booked an appointment', 'plug-chatbot' ),
            'moved'    => __( 'Appointment moved to a new time', 'plug-chatbot' ),
            'accept'   => __( 'Appointment accepted by the team', 'plug-chatbot' ),
            'decline'  => __( 'Appointment declined by the team', 'plug-chatbot' ),
            'cancel'   => __( 'Appointment cancelled', 'plug-chatbot' ),
            'complete' => __( 'Appointment marked done', 'plug-chatbot' ),
            'no_show'  => __( 'Appointment marked missed', 'plug-chatbot' ),
        );
        return $labels[ $event ] ?? __( 'Appointment changed', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_note_data' ) ) {
    /**
     * The contact and note for one event, or null when there is nobody to
     * send it for (no email, or the row is gone).
     *
     * @param string $type  appointment | ticket.
     * @param int    $id    ID.
     * @param string $event Event.
     * @return array{lead: array, body: string}|null
     */
    function nafcorp_hubspot_note_data( $type, $id, $event ) {
        global $wpdb;
        $lines = array( '<p><strong>' . esc_html( nafcorp_hubspot_note_event_label( $type, $event ) ) . '</strong> (' . esc_html__( 'from Plug ChatBot', 'plug-chatbot' ) . ')</p>' );

        if ( 'appointment' === $type ) {
            $row = function_exists( 'nafcorp_appt_get' ) ? nafcorp_appt_get( (int) $id ) : null;
            if ( ! $row || ! is_email( (string) $row['email'] ) ) {
                return null;
            }
            $a        = nafcorp_appt_settings( (string) $row['template_id'] );
            $statuses = nafcorp_appt_statuses();
            $facts    = array(
                __( 'Reference', 'plug-chatbot' ) => (string) $row['ref'],
                __( 'Service', 'plug-chatbot' )   => (string) $row['service'],
                __( 'Staff member', 'plug-chatbot' ) => (string) $row['staff_name'],
                __( 'When', 'plug-chatbot' )      => nafcorp_appt_when_label( $row['start_ts'], $a ) . ' (' . nafcorp_appt_zone_label( $a ) . ')',
                __( 'Status', 'plug-chatbot' )    => $statuses[ $row['status'] ] ?? (string) $row['status'],
                __( 'Visitor notes', 'plug-chatbot' ) => (string) $row['notes'],
                __( 'Reason', 'plug-chatbot' )    => in_array( $event, array( 'cancel', 'decline' ), true ) ? (string) $row['reason'] : '',
            );
            $lead = array( 'name' => (string) $row['name'], 'email' => (string) $row['email'], 'phone' => (string) $row['phone'] );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, visitor_name, visitor_email, visitor_phone, priority, handoff_reason, ticket_message_id FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), (int) $id ), ARRAY_A );
            if ( ! $row || ! is_email( (string) $row['visitor_email'] ) ) {
                return null;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $text  = (int) $row['ticket_message_id'] > 0 ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE id = %d', nafcorp_table( 'messages' ), (int) $row['ticket_message_id'] ) ) : '';
            $facts = array(
                __( 'Ticket', 'plug-chatbot' )   => '#' . (int) $row['id'],
                __( 'Kind', 'plug-chatbot' )     => 'call_request' === $row['handoff_reason'] ? __( 'Call request', 'plug-chatbot' ) : __( 'Message', 'plug-chatbot' ),
                __( 'Priority', 'plug-chatbot' ) => 'urgent' === $row['priority'] ? __( 'Urgent', 'plug-chatbot' ) : ucfirst( (string) $row['priority'] ),
                __( 'Message', 'plug-chatbot' )  => nafcorp_truncate_text( $text, 2000 ),
            );
            $lead  = array( 'name' => (string) $row['visitor_name'], 'email' => (string) $row['visitor_email'], 'phone' => (string) $row['visitor_phone'] );
        }

        foreach ( $facts as $label => $value ) {
            if ( '' !== trim( (string) $value ) ) {
                $lines[] = '<p>' . esc_html( $label ) . ': ' . nl2br( esc_html( (string) $value ) ) . '</p>';
            }
        }
        return array( 'lead' => $lead, 'body' => implode( '', $lines ) );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_note_known_contact' ) ) {
    /**
     * A HubSpot contact already saved for a lead with this email, or ''.
     *
     * @param string $email Email.
     * @return string
     */
    function nafcorp_hubspot_note_known_contact( $email ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (string) $wpdb->get_var( $wpdb->prepare( "SELECT h.contact_id FROM %i l INNER JOIN %i h ON h.lead_id = l.id WHERE l.email = %s AND h.contact_id <> '' ORDER BY l.id DESC LIMIT 1", nafcorp_table( 'leads' ), nafcorp_table( 'hubspot_sync' ), (string) $email ) );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_note_send' ) ) {
    /**
     * Send one note (WP-Cron). A slow or busy HubSpot is tried once more
     * 10 minutes later.
     *
     * @param string $type    appointment | ticket.
     * @param int    $id      ID.
     * @param string $event   Event.
     * @param int    $queued  When it was queued.
     * @param int    $attempt 0 or 1.
     * @return string sent | skipped | failed | retry
     */
    function nafcorp_hubspot_note_send( $type, $id, $event, $queued = 0, $attempt = 0 ) {
        if ( ! nafcorp_hubspot_notes_on() ) {
            return 'skipped';
        }
        $data = nafcorp_hubspot_note_data( (string) $type, (int) $id, (string) $event );
        if ( ! $data ) {
            return 'skipped';
        }
        $contact = nafcorp_hubspot_upsert_contact( $data['lead'], nafcorp_hubspot_note_known_contact( $data['lead']['email'] ) );
        $res     = is_string( $contact ) ? nafcorp_hubspot_save_note( $contact, '', $data['body'], gmdate( 'Y-m-d H:i:s', $queued > 0 ? (int) $queued : time() ) ) : $contact;
        if ( is_string( $res ) ) {
            nafcorp_hubspot_save_settings( array( 'note_problem' => '' ) );
            return 'sent';
        }
        $code = is_array( $res ) ? (int) $res['code'] : 0;
        if ( 0 === (int) $attempt && ( 0 === $code || 429 === $code || $code >= 500 ) ) {
            wp_schedule_single_event( time() + 600, 'nafcorp_hubspot_note_send', array( (string) $type, (int) $id, (string) $event, (int) $queued, 1 ) );
            return 'retry';
        }
        nafcorp_hubspot_save_settings( array( 'note_problem' => nafcorp_hubspot_error_text( $res ) ) );
        return 'failed';
    }
}
add_action( 'nafcorp_hubspot_note_send', 'nafcorp_hubspot_note_send', 10, 5 );
