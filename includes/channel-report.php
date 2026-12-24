<?php
/**
 * Channel reporting: the replies sent on WhatsApp, Messenger and Instagram,
 * what Meta says happened to them (delivered, read, not delivered), and the
 * channel list the reports use. Rows are kept for 7 days.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_report_channels' ) ) {
    /**
     * Every channel a chat can come from.
     *
     * @return array<string, string> key => label.
     */
    function nafcorp_report_channels() {
        $channels = array( 'website' => __( 'Website', 'plug-chatbot' ) );
        if ( function_exists( 'nafcorp_meta_channels' ) ) {
            $channels += nafcorp_meta_channels();
        }
        return $channels;
    }
}

if ( ! function_exists( 'nafcorp_report_channel_from' ) ) {
    /**
     * A channel key from a request value, or '' for all channels.
     *
     * @param mixed $value Already unslashed value.
     * @return string
     */
    function nafcorp_report_channel_from( $value ) {
        $value = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
        return isset( nafcorp_report_channels()[ $value ] ) ? $value : '';
    }
}

if ( ! function_exists( 'nafcorp_channel_out_contact_key' ) ) {
    /**
     * The customer, as a short hash (the phone number or Meta ID is not kept).
     *
     * @param string $contact Phone number or Meta ID.
     * @return string
     */
    function nafcorp_channel_out_contact_key( $contact ) {
        $contact = (string) $contact;
        return '' === $contact ? '' : substr( hash_hmac( 'sha256', $contact, wp_salt( 'auth' ) ), 0, 32 );
    }
}

if ( ! function_exists( 'nafcorp_channel_out_record' ) ) {
    /**
     * Save one reply sent to a customer.
     *
     * @param string $channel         whatsapp | messenger | instagram.
     * @param string $contact         Customer.
     * @param int    $conversation_id Conversation, 0 if not known.
     * @param string $external_id     Meta's ID for the message ('' when it failed).
     * @param string $error           Why it was not sent, '' when it was.
     * @return void
     */
    function nafcorp_channel_out_record( $channel, $contact, $conversation_id, $external_id, $error = '' ) {
        global $wpdb;
        if ( ! function_exists( 'nafcorp_meta_channels' ) || ! isset( nafcorp_meta_channels()[ $channel ] ) || ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) ) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            nafcorp_table( 'channel_out' ),
            array(
                'channel'         => $channel,
                'contact_key'     => nafcorp_channel_out_contact_key( $contact ),
                'conversation_id' => absint( $conversation_id ),
                'external_id'     => substr( preg_replace( '/[^0-9A-Za-z_\-\.=:+\/]/', '', (string) $external_id ), 0, 191 ),
                'status'          => '' === (string) $error ? 'sent' : 'failed',
                'error'           => nafcorp_truncate_text( sanitize_text_field( (string) $error ), 191 ),
                'created_at'      => nafcorp_now(),
            ),
            array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
        );
    }
}

if ( ! function_exists( 'nafcorp_channel_out_from_status' ) ) {
    /**
     * The statuses a reply can move on from to $status. Read is the last
     * step; a reply already read is not marked as failed.
     *
     * @param string $status delivered | read | failed.
     * @return string[]
     */
    function nafcorp_channel_out_from_status( $status ) {
        $map = array(
            'delivered' => array( 'sent' ),
            'read'      => array( 'sent', 'delivered' ),
            'failed'    => array( 'sent', 'delivered' ),
        );
        return $map[ $status ] ?? array();
    }
}

if ( ! function_exists( 'nafcorp_channel_out_update' ) ) {
    /**
     * Meta says what happened to a reply.
     *
     * @param string $channel     Channel.
     * @param string $external_id Meta's ID for the message.
     * @param string $status      delivered | read | failed.
     * @param string $error       Reason when it failed.
     * @return int Rows changed.
     */
    function nafcorp_channel_out_update( $channel, $external_id, $status, $error = '' ) {
        global $wpdb;
        $from        = nafcorp_channel_out_from_status( $status );
        $external_id = substr( preg_replace( '/[^0-9A-Za-z_\-\.=:+\/]/', '', (string) $external_id ), 0, 191 );
        if ( ! $from || '' === $external_id ) {
            return 0;
        }
        // At most two statuses to move on from; the second repeats the first when there is one.
        $from = array_pad( $from, 2, $from[0] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, error = %s, updated_at = %s WHERE channel = %s AND external_id = %s AND status IN (%s, %s) LIMIT 5', nafcorp_table( 'channel_out' ), $status, nafcorp_truncate_text( sanitize_text_field( (string) $error ), 191 ), nafcorp_now(), $channel, $external_id, $from[0], $from[1] ) );
    }
}

if ( ! function_exists( 'nafcorp_channel_out_read_until' ) ) {
    /**
     * Messenger says the customer read everything sent before a time.
     *
     * @param string $channel   messenger | instagram.
     * @param string $contact   Customer.
     * @param int    $watermark Milliseconds since 1970.
     * @return int Rows changed.
     */
    function nafcorp_channel_out_read_until( $channel, $contact, $watermark ) {
        global $wpdb;
        $key   = nafcorp_channel_out_contact_key( $contact );
        $until = (int) floor( (int) $watermark / 1000 );
        if ( '' === $key || $until <= 0 ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_at = %s WHERE contact_key = %s AND channel = %s AND status IN (%s, %s) AND created_at <= %s LIMIT 100', nafcorp_table( 'channel_out' ), 'read', nafcorp_now(), $key, $channel, 'sent', 'delivered', gmdate( 'Y-m-d H:i:s', $until + 5 ) ) );
    }
}

if ( ! function_exists( 'nafcorp_channel_out_statuses' ) ) {
    /**
     * Delivery and read updates in one webhook call (at most 100).
     *
     * @param array $data Decoded webhook body (signature already checked).
     * @return int Rows changed.
     */
    function nafcorp_channel_out_statuses( $data ) {
        if ( ! function_exists( 'nafcorp_meta_settings' ) ) {
            return 0;
        }
        $settings = nafcorp_meta_settings();
        $object   = (string) ( $data['object'] ?? '' );
        $entries  = isset( $data['entry'] ) && is_array( $data['entry'] ) ? array_slice( $data['entry'], 0, 50 ) : array();
        $changed  = 0;
        $done     = 0;

        if ( 'whatsapp_business_account' === $object && nafcorp_meta_connected( 'whatsapp' ) ) {
            foreach ( $entries as $entry ) {
                foreach ( (array) ( $entry['changes'] ?? array() ) as $change ) {
                    $value = is_array( $change ) && 'messages' === ( $change['field'] ?? '' ) && isset( $change['value'] ) && is_array( $change['value'] ) ? $change['value'] : array();
                    if ( (string) ( $value['metadata']['phone_number_id'] ?? '' ) !== $settings['wa']['phone_id'] ) {
                        continue;
                    }
                    foreach ( (array) ( $value['statuses'] ?? array() ) as $status ) {
                        if ( ! is_array( $status ) || ++$done > 100 ) {
                            break 3;
                        }
                        $name  = (string) ( $status['status'] ?? '' );
                        $error = '';
                        if ( 'failed' === $name ) {
                            $first = isset( $status['errors'][0] ) && is_array( $status['errors'][0] ) ? $status['errors'][0] : array();
                            $error = (string) ( $first['error_data']['details'] ?? ( $first['message'] ?? ( $first['title'] ?? '' ) ) );
                            if ( 131047 === (int) ( $first['code'] ?? 0 ) ) {
                                $error = __( 'More than 24 hours passed since the customer\'s last message.', 'plug-chatbot' );
                            }
                        }
                        $changed += nafcorp_channel_out_update( 'whatsapp', (string) ( $status['id'] ?? '' ), $name, $error );
                    }
                }
            }
        }

        if ( in_array( $object, array( 'page', 'instagram' ), true ) ) {
            $channel = 'page' === $object ? 'messenger' : 'instagram';
            $own_id  = 'page' === $object ? $settings['fb']['page_id'] : $settings['fb']['ig_id'];
            if ( ! nafcorp_meta_connected( $channel ) ) {
                return $changed;
            }
            foreach ( $entries as $entry ) {
                foreach ( (array) ( $entry['messaging'] ?? array() ) as $event ) {
                    if ( ! is_array( $event ) || (string) ( $event['recipient']['id'] ?? '' ) !== $own_id ) {
                        continue;
                    }
                    if ( ++$done > 100 ) {
                        break 2;
                    }
                    $sender = (string) ( $event['sender']['id'] ?? '' );
                    if ( isset( $event['delivery'] ) && is_array( $event['delivery'] ) ) {
                        foreach ( array_slice( (array) ( $event['delivery']['mids'] ?? array() ), 0, 20 ) as $mid ) {
                            $changed += nafcorp_channel_out_update( $channel, (string) $mid, 'delivered' );
                        }
                    }
                    if ( isset( $event['read'] ) && is_array( $event['read'] ) ) {
                        if ( isset( $event['read']['mid'] ) ) {
                            $changed += nafcorp_channel_out_update( $channel, (string) $event['read']['mid'], 'read' );
                        } elseif ( isset( $event['read']['watermark'] ) ) {
                            $changed += nafcorp_channel_out_read_until( $channel, $sender, (int) $event['read']['watermark'] );
                        }
                    }
                }
            }
        }
        return $changed;
    }
}

if ( ! function_exists( 'nafcorp_channel_health' ) ) {
    /**
     * Messages in and out per channel in the last 7 days: received, replies
     * sent, delivered (read included), read and not delivered.
     *
     * @return array<string, array{in: int, out: int, delivered: int, read: int, failed: int, waiting: int}>
     */
    function nafcorp_channel_health() {
        global $wpdb;
        $out   = array();
        $since = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
        foreach ( array_keys( function_exists( 'nafcorp_meta_channels' ) ? nafcorp_meta_channels() : array() ) as $channel ) {
            $out[ $channel ] = array( 'in' => 0, 'out' => 0, 'delivered' => 0, 'read' => 0, 'failed' => 0, 'waiting' => 0 );
        }
        if ( ! $out ) {
            return $out;
        }
        // Both tables keep 7 days at most.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $in = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT channel, COUNT(*) AS n, SUM(status = %s) AS waiting FROM %i WHERE created_at >= %s GROUP BY channel', 'queued', nafcorp_table( 'channel_queue' ), $since ), ARRAY_A );
        $os = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT channel, status, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY channel, status', nafcorp_table( 'channel_out' ), $since ), ARRAY_A );
        // phpcs:enable
        foreach ( $in as $row ) {
            if ( isset( $out[ $row['channel'] ] ) ) {
                $out[ $row['channel'] ]['in']      = (int) $row['n'];
                $out[ $row['channel'] ]['waiting'] = (int) $row['waiting'];
            }
        }
        foreach ( $os as $row ) {
            if ( ! isset( $out[ $row['channel'] ] ) ) {
                continue;
            }
            $n                            = (int) $row['n'];
            $out[ $row['channel'] ]['out'] += $n;
            if ( 'delivered' === $row['status'] || 'read' === $row['status'] ) {
                $out[ $row['channel'] ]['delivered'] += $n;
            }
            if ( 'read' === $row['status'] ) {
                $out[ $row['channel'] ]['read'] += $n;
            }
            if ( 'failed' === $row['status'] ) {
                $out[ $row['channel'] ]['failed'] += $n;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_channel_out_recent_failed' ) ) {
    /**
     * The newest replies that were not delivered (max 5) on some channels.
     *
     * @param string[] $channels Channel keys.
     * @return array[]
     */
    function nafcorp_channel_out_recent_failed( $channels ) {
        global $wpdb;
        $channels = array_values( array_intersect( (array) $channels, array_keys( nafcorp_report_channels() ) ) );
        if ( ! $channels ) {
            return array();
        }
        $placeholders = implode( ',', array_fill( 0, count( $channels ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT channel, conversation_id, error, created_at FROM %i WHERE status = 'failed' AND channel IN ($placeholders) ORDER BY id DESC LIMIT 5", array_merge( array( nafcorp_table( 'channel_out' ) ), $channels ) ), ARRAY_A );
    }
}

if ( ! function_exists( 'nafcorp_channel_out_cleanup' ) ) {
    /**
     * Remove rows older than 7 days (500 at a time).
     */
    function nafcorp_channel_out_cleanup() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 500', nafcorp_table( 'channel_out' ), gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
    }
}
add_action( 'nafcorp_meta_process', 'nafcorp_channel_out_cleanup', 20 );
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_channel_out_cleanup', 30 );

add_action(
    'nafcorp_conversations_deleted',
    static function ( $ids ) {
        global $wpdb;
        $ids = array_slice( array_filter( array_map( 'absint', (array) $ids ) ), 0, 500 );
        if ( ! $ids ) {
            return;
        }
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ($placeholders)", array_merge( array( nafcorp_table( 'channel_out' ) ), $ids ) ) );
    }
);
