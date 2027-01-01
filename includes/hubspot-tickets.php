<?php
/**
 * Confirmed AI support tickets sent to HubSpot.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_read' ) ) {
    /**
     * Load a ticket message and its conversation.
     *
     * @param int $conversation_id Conversation ID.
     * @param int $message_id      Ticket message ID.
     * @return array|WP_Error
     */
    function nafcorp_hubspot_ticket_read( $conversation_id, $message_id ) {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $message = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, conversation_id, body, meta FROM %i WHERE id = %d AND conversation_id = %d',
                nafcorp_table( 'messages' ),
                $message_id,
                $conversation_id
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! $message ) {
            return new WP_Error( 'ticket_missing', __( 'The WordPress ticket could not be found.', 'plug-chatbot' ) );
        }
        $meta = json_decode( (string) $message['meta'], true );
        if ( ! is_array( $meta ) || empty( $meta['aiSuggested'] ) || 'hubspot' !== ( $meta['hubspotTicket']['provider'] ?? '' ) ) {
            return new WP_Error( 'ticket_invalid', __( 'Only confirmed chatbot tickets configured for HubSpot can be sent.', 'plug-chatbot' ) );
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $conversation = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT id, visitor_name, visitor_email, visitor_phone, priority FROM %i WHERE id = %d',
                nafcorp_table( 'conversations' ),
                $conversation_id
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! $conversation ) {
            return new WP_Error( 'conversation_missing', __( 'The WordPress ticket could not be found.', 'plug-chatbot' ) );
        }
        return array(
            'message'      => $message,
            'meta'         => $meta,
            'conversation' => $conversation,
        );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_update_state' ) ) {
    /**
     * Save the sync state alongside the ticket message without replacing other metadata.
     *
     * @param int   $message_id Ticket message ID.
     * @param array $state      Fields to merge into the HubSpot ticket state.
     * @return array|WP_Error
     */
    function nafcorp_hubspot_ticket_update_state( $message_id, $state ) {
        global $wpdb;
        $table = nafcorp_table( 'messages' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row   = $wpdb->get_row(
            $wpdb->prepare( 'SELECT meta FROM %i WHERE id = %d', $table, $message_id ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! $row ) {
            return new WP_Error( 'ticket_missing', __( 'The WordPress ticket could not be found.', 'plug-chatbot' ) );
        }
        $meta = json_decode( (string) $row['meta'], true );
        if ( ! is_array( $meta ) ) {
            if ( '' !== (string) $row['meta'] ) {
                return new WP_Error( 'ticket_meta', __( 'The WordPress ticket details could not be updated.', 'plug-chatbot' ) );
            }
            $meta = array();
        }
        $current               = isset( $meta['hubspotTicket'] ) && is_array( $meta['hubspotTicket'] ) ? $meta['hubspotTicket'] : array();
        $meta['hubspotTicket'] = array_merge( $current, $state, array( 'updated_at' => current_time( 'mysql', true ) ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $updated               = $wpdb->update(
            $table,
            array( 'meta' => wp_json_encode( $meta ) ),
            array( 'id' => $message_id ),
            array( '%s' ),
            array( '%d' )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( false === $updated ) {
            return new WP_Error( 'ticket_meta', __( 'The WordPress ticket details could not be updated.', 'plug-chatbot' ) );
        }
        return $meta['hubspotTicket'];
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_state' ) ) {
    /**
     * Get the HubSpot sync state from ticket metadata.
     *
     * @param array $meta Message metadata.
     * @return array
     */
    function nafcorp_hubspot_ticket_state( $meta ) {
        return isset( $meta['hubspotTicket'] ) && is_array( $meta['hubspotTicket'] ) ? $meta['hubspotTicket'] : array();
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_retryable' ) ) {
    /**
     * Whether an administrator may safely queue another send attempt.
     *
     * @param array $state Ticket sync state.
     * @return bool
     */
    function nafcorp_hubspot_ticket_retryable( $state ) {
        $status = (string) ( $state['status'] ?? '' );
        if ( in_array( $status, array( 'failed', 'pending' ), true ) ) {
            return true;
        }
        if ( 'sending' !== $status ) {
            return false;
        }
        $updated = strtotime( (string) ( $state['updated_at'] ?? '' ) );
        return false === $updated || time() - $updated >= 5 * MINUTE_IN_SECONDS;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_error_label' ) ) {
    /**
     * Convert sync error codes to an actionable admin message.
     *
     * @param string $code Error code.
     * @return string
     */
    function nafcorp_hubspot_ticket_error_label( $code ) {
        $labels = array(
            'not_connected' => __( 'Connect HubSpot on the Integrations page, then retry.', 'plug-chatbot' ),
            'auth'          => __( 'Reconnect HubSpot, then retry this ticket.', 'plug-chatbot' ),
            'permission'    => __( 'HubSpot needs ticket read and write permissions. Update the connection, then retry.', 'plug-chatbot' ),
            'network'       => __( 'Could not reach HubSpot. The plugin will retry automatically when possible.', 'plug-chatbot' ),
            'rejected'      => __( 'HubSpot rejected this ticket. Check the ticket settings and retry.', 'plug-chatbot' ),
            'schedule'      => __( 'WordPress could not queue the HubSpot send. Try again.', 'plug-chatbot' ),
            'database'      => __( 'The sync status could not be saved in WordPress.', 'plug-chatbot' ),
        );
        return $labels[ (string) $code ] ?? __( 'HubSpot could not create this ticket. Check the connection and retry.', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_url' ) ) {
    /**
     * Build the HubSpot ticket record URL, or return an empty string.
     *
     * @param string $ticket_id HubSpot ticket ID.
     * @return string
     */
    function nafcorp_hubspot_ticket_url( $ticket_id ) {
        $portal    = (int) nafcorp_hubspot_settings()['portal_id'];
        $ticket_id = preg_replace( '/[^0-9]/', '', (string) $ticket_id );
        return $portal > 0 && '' !== $ticket_id ? 'https://app.hubspot.com/contacts/' . $portal . '/record/0-5/' . $ticket_id : '';
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_queue' ) ) {
    /**
     * Queue a confirmed AI ticket for background delivery.
     *
     * @param int $conversation_id Conversation ID.
     * @param int $message_id      Ticket message ID.
     * @return true|WP_Error
     */
    function nafcorp_hubspot_ticket_queue( $conversation_id, $message_id ) {
        $ticket = nafcorp_hubspot_ticket_read( absint( $conversation_id ), absint( $message_id ) );
        if ( is_wp_error( $ticket ) ) {
            return $ticket;
        }
        $current = nafcorp_hubspot_ticket_state( $ticket['meta'] );
        if ( ! empty( $current['id'] ) ) {
            return true;
        }
        $attempt = isset( $current['attempts'] ) ? min( 4, max( 0, (int) $current['attempts'] ) ) : 0;
        $state   = nafcorp_hubspot_ticket_update_state(
            $message_id,
            array(
                'provider' => 'hubspot',
                'status'   => 'pending',
                'error'    => '',
                'attempts' => $attempt,
            )
        );
        if ( is_wp_error( $state ) ) {
            return $state;
        }
        $args = array( absint( $conversation_id ), absint( $message_id ), $attempt );
        if ( ! wp_next_scheduled( 'nafcorp_hubspot_ticket_send', $args ) && ! wp_schedule_single_event( time() + 10, 'nafcorp_hubspot_ticket_send', $args ) ) {
            nafcorp_hubspot_ticket_update_state( $message_id, array( 'status' => 'failed', 'error' => 'schedule' ) );
            return new WP_Error( 'ticket_queue', __( 'The HubSpot ticket could not be queued.', 'plug-chatbot' ) );
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_request_error' ) ) {
    /**
     * Classify an API response.
     *
     * @param array|WP_Error $response HubSpot response.
     * @return array{code: string, retry: bool}
     */
    function nafcorp_hubspot_ticket_request_error( $response ) {
        if ( is_wp_error( $response ) ) {
            return array( 'code' => 'network', 'retry' => true );
        }
        $http_code = (int) ( $response['code'] ?? 0 );
        if ( 401 === $http_code ) {
            return array( 'code' => 'auth', 'retry' => false );
        }
        if ( 403 === $http_code ) {
            return array( 'code' => 'permission', 'retry' => false );
        }
        if ( 429 === $http_code || $http_code >= 500 ) {
            return array( 'code' => 'network', 'retry' => true );
        }
        return array( 'code' => 'rejected', 'retry' => false );
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_finish_failure' ) ) {
    /**
     * Save a failure and schedule bounded retries for transient errors.
     *
     * @param int    $conversation_id Conversation ID.
     * @param int    $message_id      Ticket message ID.
     * @param int    $attempt         Attempt number just completed.
     * @param string $error           Safe error code.
     * @param bool   $retry           Whether the error is transient.
     * @return void
     */
    function nafcorp_hubspot_ticket_finish_failure( $conversation_id, $message_id, $attempt, $error, $retry ) {
        $next_attempt = $attempt + 1;
        $can_retry    = $retry && $next_attempt < 5;
        $state        = nafcorp_hubspot_ticket_update_state(
            $message_id,
            array(
                'status'   => $can_retry ? 'pending' : 'failed',
                'error'    => $error,
                'attempts' => $next_attempt,
            )
        );
        if ( is_wp_error( $state ) || ! $can_retry ) {
            return;
        }
        $delays = array( 10 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS, DAY_IN_SECONDS );
        $args   = array( absint( $conversation_id ), absint( $message_id ), $next_attempt );
        if ( ! wp_next_scheduled( 'nafcorp_hubspot_ticket_send', $args ) && ! wp_schedule_single_event( time() + $delays[ $attempt ], 'nafcorp_hubspot_ticket_send', $args ) ) {
            nafcorp_hubspot_ticket_update_state( $message_id, array( 'status' => 'failed', 'error' => 'schedule' ) );
        }
    }
}

if ( ! function_exists( 'nafcorp_hubspot_ticket_send' ) ) {
    /**
     * Create a HubSpot ticket, searching by the local reference before retries.
     *
     * @param int $conversation_id Conversation ID.
     * @param int $message_id      Ticket message ID.
     * @param int $attempt         Retry attempt, starting at zero.
     * @return void
     */
    function nafcorp_hubspot_ticket_send( $conversation_id, $message_id, $attempt = 0 ) {
        $conversation_id = absint( $conversation_id );
        $message_id      = absint( $message_id );
        $attempt          = min( 4, max( 0, (int) $attempt ) );
        $ticket           = nafcorp_hubspot_ticket_read( $conversation_id, $message_id );
        if ( is_wp_error( $ticket ) ) {
            return;
        }
        $state = nafcorp_hubspot_ticket_state( $ticket['meta'] );
        if ( ! empty( $state['id'] ) || 'hubspot' !== ( $state['provider'] ?? '' ) || $attempt < (int) ( $state['attempts'] ?? 0 ) ) {
            return;
        }
        if ( 'sending' === ( $state['status'] ?? '' ) && time() - strtotime( (string) ( $state['updated_at'] ?? 'now' ) ) < 5 * MINUTE_IN_SECONDS ) {
            return;
        }
        if ( '' === nafcorp_hubspot_token() ) {
            nafcorp_hubspot_ticket_update_state( $message_id, array( 'status' => 'failed', 'error' => 'not_connected' ) );
            return;
        }
        $state = nafcorp_hubspot_ticket_update_state(
            $message_id,
            array(
                'status'   => 'sending',
                'error'    => '',
                'attempts' => $attempt + 1,
            )
        );
        if ( is_wp_error( $state ) ) {
            return;
        }

        $body_parts = preg_split( '/\r?\n\s*\r?\n/', trim( (string) $ticket['message']['body'] ), 2 );
        $title      = sanitize_text_field( (string) ( $body_parts[0] ?? '' ) );
        $details    = sanitize_textarea_field( (string) ( $body_parts[1] ?? '' ) );
        $reference  = 'PCB' . $conversation_id . 'M' . $message_id;
        $subject    = substr( '' !== $title ? $title : __( 'Support ticket', 'plug-chatbot' ), 0, 200 ) . ' [' . $reference . ']';
        $contact    = $ticket['conversation'];
        $content    = $details;
        /* translators: %s: ticket reference, such as PCB12M34. */
        $content   .= "\n\n" . sprintf( __( 'WordPress ticket reference: %s', 'plug-chatbot' ), $reference );
        if ( '' !== (string) $contact['visitor_name'] ) {
            /* translators: %s: visitor name. */
            $content .= "\n" . sprintf( __( 'Name: %s', 'plug-chatbot' ), sanitize_text_field( (string) $contact['visitor_name'] ) );
        }
        if ( '' !== (string) $contact['visitor_email'] ) {
            /* translators: %s: visitor email address. */
            $content .= "\n" . sprintf( __( 'Email: %s', 'plug-chatbot' ), sanitize_email( (string) $contact['visitor_email'] ) );
        }
        if ( '' !== (string) $contact['visitor_phone'] ) {
            /* translators: %s: visitor phone number. */
            $content .= "\n" . sprintf( __( 'Phone: %s', 'plug-chatbot' ), sanitize_text_field( (string) $contact['visitor_phone'] ) );
        }

        if ( $attempt > 0 ) {
            $search = nafcorp_hubspot_request(
                'POST',
                '/crm/v3/objects/tickets/search',
                array(
                    'filterGroups' => array(
                        array(
                            'filters' => array(
                                array(
                                    'propertyName' => 'subject',
                                    'operator'     => 'CONTAINS_TOKEN',
                                    'value'        => $reference,
                                ),
                            ),
                        ),
                    ),
                    'properties'   => array( 'subject' ),
                    'limit'        => 1,
                )
            );
            if ( is_wp_error( $search ) || (int) ( $search['code'] ?? 0 ) < 200 || (int) ( $search['code'] ?? 0 ) >= 300 ) {
                $failure = nafcorp_hubspot_ticket_request_error( $search );
                nafcorp_hubspot_ticket_finish_failure( $conversation_id, $message_id, $attempt, $failure['code'], $failure['retry'] );
                return;
            }
            $existing = $search['body']['results'][0] ?? array();
            if ( ! empty( $existing['id'] ) && false !== strpos( (string) ( $existing['properties']['subject'] ?? '' ), $reference ) ) {
                nafcorp_hubspot_ticket_update_state(
                    $message_id,
                    array(
                        'status'   => 'sent',
                        'id'       => preg_replace( '/[^0-9]/', '', (string) $existing['id'] ),
                        'error'    => '',
                        'attempts' => $attempt,
                    )
                );
                return;
            }
        }

        $priority = 'normal' === $contact['priority'] ? 'MEDIUM' : ( 'low' === $contact['priority'] ? 'LOW' : 'HIGH' );
        $response = nafcorp_hubspot_request(
            'POST',
            '/crm/v3/objects/tickets',
            array(
                'properties' => array(
                    'subject'             => $subject,
                    'content'             => trim( $content ),
                    'hs_pipeline'         => '0',
                    'hs_pipeline_stage'   => '1',
                    'hs_ticket_priority'  => $priority,
                ),
            )
        );
        if ( is_wp_error( $response ) || (int) ( $response['code'] ?? 0 ) < 200 || (int) ( $response['code'] ?? 0 ) >= 300 ) {
            $failure = nafcorp_hubspot_ticket_request_error( $response );
            nafcorp_hubspot_ticket_finish_failure( $conversation_id, $message_id, $attempt, $failure['code'], $failure['retry'] );
            return;
        }
        $external_id = preg_replace( '/[^0-9]/', '', (string) ( $response['body']['id'] ?? '' ) );
        if ( '' === $external_id ) {
            nafcorp_hubspot_ticket_finish_failure( $conversation_id, $message_id, $attempt, 'rejected', false );
            return;
        }
        nafcorp_hubspot_ticket_update_state(
            $message_id,
            array(
                'status'   => 'sent',
                'id'       => $external_id,
                'error'    => '',
                'attempts' => $attempt + 1,
            )
        );
    }
}
add_action( 'nafcorp_hubspot_ticket_send', 'nafcorp_hubspot_ticket_send', 10, 3 );

if ( ! function_exists( 'nafcorp_hubspot_ticket_retry_handler' ) ) {
    /**
     * Queue an administrator-requested retry.
     *
     * @return void
     */
    function nafcorp_hubspot_ticket_retry_handler() {
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_die( esc_html__( 'You are not allowed to retry HubSpot tickets.', 'plug-chatbot' ) );
        }
        $conversation_id = isset( $_POST['conversation_id'] ) ? absint( wp_unslash( $_POST['conversation_id'] ) ) : 0;
        $message_id      = isset( $_POST['message_id'] ) ? absint( wp_unslash( $_POST['message_id'] ) ) : 0;
        check_admin_referer( 'nafcorp_hubspot_ticket_retry_' . $message_id );
        $result = nafcorp_hubspot_ticket_queue( $conversation_id, $message_id );
        $url    = wp_get_referer();
        if ( ! $url ) {
            $url = admin_url( 'admin.php?page=nafcorp-ai-intake-tickets' );
        }
        $url = add_query_arg( 'ticket_sync', is_wp_error( $result ) ? 'failed' : 'queued', $url );
        wp_safe_redirect( $url );
        exit;
    }
}
add_action( 'admin_post_nafcorp_hubspot_ticket_retry', 'nafcorp_hubspot_ticket_retry_handler' );
