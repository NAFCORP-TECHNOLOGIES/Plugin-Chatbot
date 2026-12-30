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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT channel, conversation_id, error, created_at FROM %i WHERE status = 'failed' AND channel IN ($placeholders) ORDER BY id DESC LIMIT 5", array_merge( array( nafcorp_table( 'channel_out' ) ), $channels ) ), ARRAY_A );
    }
}

if ( ! function_exists( 'nafcorp_channel_out_cleanup' ) ) {
    /**
     * Remove rows older than 7 days (500 at a time).
     */
    function nafcorp_channel_out_cleanup() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ($placeholders)", array_merge( array( nafcorp_table( 'channel_out' ) ), $ids ) ) );
    }
);

/* ------------------------------------------------------------------ chat app leads */

if ( ! function_exists( 'nafcorp_channel_contact_from_text' ) ) {
    /**
     * An email and/or phone number written in a chat message (as in the app).
     *
     * @param string $text Message.
     * @return array{email: string, phone: string}
     */
    function nafcorp_channel_contact_from_text( $text ) {
        $text  = substr( (string) $text, 0, 4000 );
        $email = '';
        $phone = '';
        if ( preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,24}/i', $text, $m ) && is_email( $m[0] ) ) {
            $email = substr( strtolower( sanitize_email( $m[0] ) ), 0, 180 );
        }
        if ( preg_match( '/(?:^|[^\w+])((?:\+|0)\d[\d\s().\-]{6,20}\d)(?!\w)/', $text, $m ) ) {
            $digits = preg_replace( '/\D/', '', $m[1] );
            if ( strlen( $digits ) >= 9 && strlen( $digits ) <= 15 ) {
                $phone = substr( trim( preg_replace( '/\s+/', ' ', $m[1] ) ), 0, 40 );
            }
        }
        return array( 'email' => $email, 'phone' => $phone );
    }
}

if ( ! function_exists( 'nafcorp_channel_lead_save' ) ) {
    /**
     * Save (or fill in) the lead of a WhatsApp, Messenger or Instagram chat:
     * one lead per conversation, empty fields filled in later and never
     * overwritten. Needs an email or a phone number. Returns the lead id.
     *
     * @param string $channel         whatsapp | messenger | instagram.
     * @param int    $conversation_id Conversation.
     * @param string $name            Name.
     * @param string $email           Email.
     * @param string $phone           Phone.
     * @return int
     */
    function nafcorp_channel_lead_save( $channel, $conversation_id, $name, $email, $phone ) {
        global $wpdb;
        $channel         = sanitize_key( (string) $channel );
        $conversation_id = (int) $conversation_id;
        $name            = substr( sanitize_text_field( (string) $name ), 0, 191 );
        $email           = sanitize_email( (string) $email );
        $email           = is_email( $email ) ? substr( strtolower( $email ), 0, 191 ) : '';
        $phone           = substr( sanitize_text_field( (string) $phone ), 0, 40 );
        if ( ! isset( nafcorp_meta_channels()[ $channel ] ) || $conversation_id <= 0 || ( '' === $email && '' === $phone ) ) {
            return 0;
        }
        if ( ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) || ! nafcorp_saving_conversations() ) {
            return 0;
        }
        $leads = nafcorp_table( 'leads' );
        $now   = nafcorp_now();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, email, phone FROM %i WHERE conversation_id = %d LIMIT 1', $leads, $conversation_id ), ARRAY_A );

        if ( $lead ) {
            $fill = array();
            foreach ( array( 'name' => $name, 'email' => $email, 'phone' => $phone ) as $key => $value ) {
                if ( '' === trim( (string) $lead[ $key ] ) && '' !== $value ) {
                    $fill[ $key ] = $value;
                }
            }
            if ( ! $fill ) {
                return (int) $lead['id'];
            }
            $fill['updated_at'] = $now;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( $leads, $fill, array( 'id' => (int) $lead['id'] ) );
            $lead_id = (int) $lead['id'];
            $merged  = array_merge( $lead, $fill );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE id = %d AND qualification = %s', $leads, nafcorp_lead_auto_status( $merged ), $lead_id, '' ) );
            $new = false;
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
            $wpdb->insert(
                $leads,
                array(
                    'conversation_id' => $conversation_id,
                    'name'            => $name,
                    'email'           => $email,
                    'phone'           => $phone,
                    'source_url'      => '',
                    'source'          => $channel,
                    'capture_method'  => 'chat',
                    'status'          => nafcorp_lead_auto_status( array( 'name' => $name, 'email' => $email, 'phone' => $phone ) ),
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ),
                array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            $lead_id = (int) $wpdb->insert_id;
            if ( $lead_id <= 0 ) {
                return 0;
            }
            nafcorp_stat_bump( 'lead' );
            $new = true;
        }

        // Put the details on the conversation, without overwriting.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET lead_id = %d,
                    visitor_name = IF(visitor_name = '', %s, visitor_name),
                    visitor_email = IF(visitor_email = '', %s, visitor_email),
                    visitor_phone = IF(visitor_phone = '', %s, visitor_phone)
                 WHERE id = %d",
                nafcorp_table( 'conversations' ),
                $lead_id,
                $name,
                $email,
                $phone,
                $conversation_id
            )
        );
        if ( function_exists( 'nafcorp_update_lead_score' ) ) {
            nafcorp_update_lead_score( $lead_id ); // Also tells HubSpot.
        }
        if ( $new ) {
            /** This action is documented in includes/data.php */
            do_action( 'nafcorp_lead_created', $lead_id );
        }
        return $lead_id;
    }
}

if ( ! function_exists( 'nafcorp_channel_lead_from_message' ) ) {
    /**
     * After a chat app message: every WhatsApp chat is a lead (WhatsApp gives
     * the name and phone); a Messenger or Instagram chat becomes one when
     * the customer writes an email or phone number.
     *
     * @param string $channel Channel.
     * @param string $contact Customer id on the channel (the phone on WhatsApp).
     * @param string $name    Profile name, if the channel gives one.
     * @param string $text    Message.
     * @return int Lead id or 0.
     */
    function nafcorp_channel_lead_from_message( $channel, $contact, $name, $text ) {
        $conversation_id = nafcorp_current_conversation_id( false );
        if ( $conversation_id <= 0 ) {
            return 0;
        }
        $found = nafcorp_channel_contact_from_text( $text );
        $phone = $found['phone'];
        if ( 'whatsapp' === $channel ) {
            $digits = preg_replace( '/\D/', '', (string) $contact );
            $phone  = '' !== $digits ? '+' . $digits : $phone;
        }
        return nafcorp_channel_lead_save( $channel, $conversation_id, $name, $found['email'], $phone );
    }
}

if ( ! function_exists( 'nafcorp_lead_source_now' ) ) {
    /**
     * The lead source for a lead saved now: the chat app, or 'website'.
     */
    function nafcorp_lead_source_now() {
        $channel = function_exists( 'nafcorp_current_channel' ) ? nafcorp_current_channel() : '';
        return isset( nafcorp_meta_channels()[ $channel ] ) ? $channel : 'website';
    }
}
