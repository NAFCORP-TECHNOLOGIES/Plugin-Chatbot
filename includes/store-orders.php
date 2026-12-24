<?php
/**
 * Order help in the chat (WooCommerce).
 *
 * The chatbot can show a customer the status of their own order:
 * - A logged-in customer sees their own orders straight away.
 * - Anyone else gives the order number and the email used for the order.
 *   When both match, a 6-digit code is emailed to that address, and the
 *   order card shows after the code is typed into the box in the chat.
 *   The reply is the same whether or not they match.
 *
 * The code goes from the box to this site only, never to the AI. The AI is
 * only told that a code was sent or that the card is shown. The card has
 * the number, date, status, items, total and tracking links; never the
 * address, phone number or payment details.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_ORDER_CODE_TTL' ) ) {
    define( 'NAFCORP_ORDER_CODE_TTL', 10 * MINUTE_IN_SECONDS );
}

if ( ! function_exists( 'nafcorp_orders_ready' ) ) {
    /**
     * Order help is on, WooCommerce is active and this is the website chat.
     *
     * @param array $store nafcorp_store_settings().
     * @return bool
     */
    function nafcorp_orders_ready( $store ) {
        if ( empty( $store['orders'] ) || ! nafcorp_store_active() || ! function_exists( 'wc_get_order' ) ) {
            return false;
        }
        $channel = function_exists( 'nafcorp_current_channel' ) ? (string) nafcorp_current_channel() : '';
        return ! ( function_exists( 'nafcorp_meta_channels' ) && isset( nafcorp_meta_channels()[ $channel ] ) );
    }
}

if ( ! function_exists( 'nafcorp_orders_tool' ) ) {
    /**
     * The order_status function tool.
     *
     * @return array
     */
    function nafcorp_orders_tool() {
        return array(
            'type'        => 'function',
            'name'        => 'order_status',
            'description' => 'Look up the status of one of the visitor\'s orders in this store. Call it when the visitor asks where their order is, about its status, delivery or tracking. Pass the order number and the email address used for the order when the visitor gave them (empty strings when not).',
            'strict'      => true,
            'parameters'  => array(
                'type'                 => 'object',
                'additionalProperties' => false,
                'properties'           => array(
                    'order_number' => array( 'type' => 'string' ),
                    'email'        => array( 'type' => 'string' ),
                ),
                'required'             => array( 'order_number', 'email' ),
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_orders_prompt' ) ) {
    /**
     * Instruction lines when order help is on.
     *
     * @return string
     */
    function nafcorp_orders_prompt() {
        return 'ORDERS: When the visitor asks about their order (status, delivery, tracking), call order_status. A logged-in customer may not need to give anything. Otherwise ask for the order number and the email address used for the order, then call order_status. Never ask for or repeat a code from an email: the visitor types it into the box shown in the chat. Never make up order details.';
    }
}

if ( ! function_exists( 'nafcorp_order_find' ) ) {
    /**
     * An order by the number a customer typed, or null.
     *
     * @param string $number Order number, like "1234" or "#1234".
     * @return WC_Order|null
     */
    function nafcorp_order_find( $number ) {
        $number = trim( str_replace( '#', '', sanitize_text_field( (string) $number ) ) );
        if ( '' === $number ) {
            return null;
        }
        // WooCommerce's own order tracking filter, so custom order number plugins work.
        $id    = absint( apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook, not ours.
        $order = $id > 0 ? wc_get_order( $id ) : false;
        return $order instanceof WC_Order ? $order : null;
    }
}

if ( ! function_exists( 'nafcorp_order_tracking_links' ) ) {
    /**
     * Tracking links of an order: WooCommerce Shipment Tracking, plus the
     * nafcorp_order_tracking filter for other shipping plugins.
     *
     * @param WC_Order $order Order.
     * @return array<int, array{provider: string, number: string, url: string}>
     */
    function nafcorp_order_tracking_links( $order ) {
        $links = array();
        $items = $order->get_meta( '_wc_shipment_tracking_items' );
        foreach ( array_slice( is_array( $items ) ? $items : array(), 0, 3 ) as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $provider = (string) ( ! empty( $item['custom_tracking_provider'] ) ? $item['custom_tracking_provider'] : ( $item['tracking_provider'] ?? '' ) );
            $url      = (string) ( $item['custom_tracking_link'] ?? '' );
            if ( '' === $url && class_exists( 'WC_Shipment_Tracking_Actions' ) && method_exists( 'WC_Shipment_Tracking_Actions', 'get_instance' ) ) {
                $formatted = WC_Shipment_Tracking_Actions::get_instance()->get_formatted_tracking_item( $order->get_id(), $item );
                $url       = (string) ( $formatted['formatted_tracking_link'] ?? '' );
                $provider  = (string) ( ! empty( $formatted['formatted_tracking_provider'] ) ? $formatted['formatted_tracking_provider'] : $provider );
            }
            $links[] = array(
                'provider' => $provider,
                'number'   => (string) ( $item['tracking_number'] ?? '' ),
                'url'      => $url,
            );
        }

        /**
         * Tracking links shown on the order card in the chat.
         *
         * @param array    $links Each: provider, number, url.
         * @param WC_Order $order The order.
         */
        $links = apply_filters( 'nafcorp_order_tracking', $links, $order );

        $clean = array();
        foreach ( array_slice( is_array( $links ) ? $links : array(), 0, 3 ) as $link ) {
            $url = esc_url_raw( (string) ( $link['url'] ?? '' ), array( 'http', 'https' ) );
            if ( '' === $url ) {
                continue;
            }
            $clean[] = array(
                'provider' => sanitize_text_field( (string) ( $link['provider'] ?? '' ) ),
                'number'   => sanitize_text_field( (string) ( $link['number'] ?? '' ) ),
                'url'      => $url,
            );
        }
        return $clean;
    }
}

if ( ! function_exists( 'nafcorp_order_card' ) ) {
    /**
     * What the chat shows for an order. No address, phone or payment.
     *
     * @param WC_Order $order Order.
     * @param bool     $owner The logged-in customer owns it (adds View order).
     * @return array
     */
    function nafcorp_order_card( $order, $owner = false ) {
        $items = array();
        foreach ( array_slice( $order->get_items(), 0, 10 ) as $item ) {
            $items[] = array(
                'name' => wp_strip_all_tags( (string) $item->get_name() ),
                'qty'  => (int) $item->get_quantity(),
            );
        }
        $created = $order->get_date_created();
        $total   = wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) );
        return array(
            'number'   => (string) $order->get_order_number(),
            'date'     => $created ? wc_format_datetime( $created ) : '',
            'status'   => sanitize_key( $order->get_status() ),
            'label'    => wc_get_order_status_name( $order->get_status() ),
            'items'    => $items,
            'more'     => max( 0, count( $order->get_items() ) - 10 ),
            'total'    => html_entity_decode( wp_strip_all_tags( $total ), ENT_QUOTES, 'UTF-8' ),
            'tracking' => nafcorp_order_tracking_links( $order ),
            'viewUrl'  => $owner ? esc_url_raw( $order->get_view_order_url() ) : '',
        );
    }
}

if ( ! function_exists( 'nafcorp_order_code_key' ) ) {
    /**
     * Transient name for this chat's pending code.
     *
     * @return string
     */
    function nafcorp_order_code_key() {
        return 'nafcorp_ordcode_' . md5( nafcorp_get_client_state_id() );
    }
}

if ( ! function_exists( 'nafcorp_order_code_hash' ) ) {
    /**
     * @param string $code   6 digits.
     * @param int    $order  Order ID.
     * @return string
     */
    function nafcorp_order_code_hash( $code, $order ) {
        return hash_hmac( 'sha256', (int) $order . '|' . (string) $code, wp_salt( 'nonce' ) );
    }
}

if ( ! function_exists( 'nafcorp_order_set_pending' ) ) {
    /**
     * Keep a code for this chat for 10 minutes, as a hash only.
     *
     * @param int    $order_id Order ID (0 when nothing matched).
     * @param string $code     6 digits.
     */
    function nafcorp_order_set_pending( $order_id, $code ) {
        set_transient(
            nafcorp_order_code_key(),
            array(
                'order'   => (int) $order_id,
                'hash'    => nafcorp_order_code_hash( $code, $order_id ),
                'tries'   => 0,
                'expires' => time() + NAFCORP_ORDER_CODE_TTL,
            ),
            NAFCORP_ORDER_CODE_TTL
        );
    }
}

if ( ! function_exists( 'nafcorp_order_send_code' ) ) {
    /**
     * Email a 6-digit code to the order's billing email.
     *
     * @param WC_Order $order Order.
     * @return bool Sent.
     */
    function nafcorp_order_send_code( $order ) {
        $code = (string) wp_rand( 100000, 999999 );
        nafcorp_order_set_pending( $order->get_id(), $code );
        $site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: 1: order number, 2: site name. */
        $subject = sprintf( __( 'Your code for order %1$s at %2$s', 'plug-chatbot' ), $order->get_order_number(), $site );
        $body    = sprintf(
            /* translators: 1: the 6-digit code, 2: minutes. */
            __( "Your code is: %1\$s\n\nType it into the chat to see your order. It works for %2\$d minutes.\n\nIf you did not ask for it, you can ignore this email.", 'plug-chatbot' ),
            $code,
            (int) ( NAFCORP_ORDER_CODE_TTL / MINUTE_IN_SECONDS )
        );
        return (bool) wp_mail( $order->get_billing_email(), $subject, $body );
    }
}

if ( ! function_exists( 'nafcorp_orders_verified' ) ) {
    /**
     * Orders this chat already proved with a code.
     *
     * @return int[]
     */
    function nafcorp_orders_verified() {
        return array_map( 'intval', (array) nafcorp_state_get( 'nafcorp_orders_ok', array() ) );
    }
}

if ( ! function_exists( 'nafcorp_orders_run_tool' ) ) {
    /**
     * Run order_status. Cards go in $extras; the AI gets a short note only.
     *
     * @param array $args   order_number, email.
     * @param array $store  nafcorp_store_settings().
     * @param array $extras Reply extras (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_orders_run_tool( $args, $store, &$extras ) {
        if ( ! nafcorp_orders_ready( $store ) ) {
            return array( 'error' => 'Order help is not available here. Ask the visitor to contact the store.' );
        }
        $args   = is_array( $args ) ? $args : array();
        $number = sanitize_text_field( (string) ( $args['order_number'] ?? '' ) );
        $email  = sanitize_email( (string) ( $args['email'] ?? '' ) );
        $user   = get_current_user_id();
        $shown  = array(
            'shown' => true,
            'note'  => 'The order card with its status, items and total is shown to the visitor. Say in one short sentence that the details are in the card; do not repeat them.',
        );

        // A logged-in customer: their own orders, straight away.
        if ( $user > 0 ) {
            $order = '' !== $number ? nafcorp_order_find( $number ) : null;
            if ( '' === $number ) {
                $latest = wc_get_orders( array( 'customer_id' => $user, 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' ) );
                $order  = $latest && $latest[0] instanceof WC_Order ? $latest[0] : null;
                if ( ! $order ) {
                    return array( 'note' => 'This customer has no orders yet.' );
                }
            }
            if ( $order && (int) $order->get_customer_id() === $user ) {
                $extras['order'] = nafcorp_order_card( $order, true );
                nafcorp_stat_bump( 'order_answered' );
                return $shown;
            }
        }

        if ( '' === $number || '' === $email ) {
            return array( 'note' => 'Ask the visitor for the order number and the email address used for the order.' );
        }

        // Already proved in this chat.
        $order = nafcorp_order_find( $number );
        if ( $order && in_array( (int) $order->get_id(), nafcorp_orders_verified(), true ) ) {
            $extras['order'] = nafcorp_order_card( $order, false );
            nafcorp_stat_bump( 'order_answered' );
            return $shown;
        }

        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            $extras['order_code'] = array( 'test' => true );
            return array( 'note' => 'Test chat: no code email is sent. Tell the visitor a code would be emailed if the order number and email match.' );
        }

        if ( ! nafcorp_rate_counters_allow(
            array(
                array( 'ordcode|s|' . nafcorp_get_client_state_id(), 3 ),
                array( 'ordcode|ip|' . nafcorp_get_rate_limit_ip(), 5 ),
            ),
            HOUR_IN_SECONDS
        ) ) {
            return array( 'error' => 'Too many code requests. Ask the visitor to try again in an hour or to contact the store.' );
        }

        if ( $order && '' !== $order->get_billing_email() && 0 === strcasecmp( $order->get_billing_email(), $email ) ) {
            nafcorp_order_send_code( $order );
        } else {
            // A code nobody knows, so typed codes get the same answers as for a real order.
            nafcorp_order_set_pending( 0, wp_generate_password( 32, true, true ) );
        }
        // The same answer either way, so nobody can test order numbers.
        $extras['order_code'] = array( 'ask' => true );
        return array(
            'code_sent' => 'maybe',
            'note'      => 'If that order number and email match an order, a 6-digit code was emailed. Tell the visitor to type it into the box shown in the chat. Do not ask for the code in your message.',
        );
    }
}

if ( ! function_exists( 'nafcorp_order_check_code' ) ) {
    /**
     * Check a code typed in the chat.
     *
     * @param string $code Typed code.
     * @return array|WP_Error Order card on success.
     */
    function nafcorp_order_check_code( $code ) {
        $key     = nafcorp_order_code_key();
        $pending = get_transient( $key );
        if ( ! is_array( $pending ) || empty( $pending['hash'] ) ) {
            return new WP_Error( 'expired', __( 'This code has run out. Ask again in the chat for a new one.', 'plug-chatbot' ) );
        }
        $code = preg_replace( '/\D/', '', (string) $code );
        if ( 6 !== strlen( $code ) || ! hash_equals( (string) $pending['hash'], nafcorp_order_code_hash( $code, (int) $pending['order'] ) ) ) {
            $pending['tries'] = (int) $pending['tries'] + 1;
            if ( $pending['tries'] >= 5 ) {
                delete_transient( $key );
                return new WP_Error( 'locked', __( 'Too many wrong codes. Ask again in the chat for a new one.', 'plug-chatbot' ) );
            }
            set_transient( $key, $pending, max( 1, (int) $pending['expires'] - time() ) );
            return new WP_Error( 'wrong', __( 'That code is not right. Please check the email and try again.', 'plug-chatbot' ) );
        }
        delete_transient( $key );
        $order = wc_get_order( (int) $pending['order'] );
        if ( ! $order instanceof WC_Order ) {
            return new WP_Error( 'gone', __( 'This order could not be found. Please contact the store.', 'plug-chatbot' ) );
        }
        $ok   = nafcorp_orders_verified();
        $ok[] = (int) $order->get_id();
        nafcorp_state_set( 'nafcorp_orders_ok', array_slice( array_values( array_unique( $ok ) ), -5 ) );
        nafcorp_stat_bump( 'order_answered' );
        return array(
            'message' => __( 'Here is your order.', 'plug-chatbot' ),
            'order'   => nafcorp_order_card( $order, (int) $order->get_customer_id() === get_current_user_id() && get_current_user_id() > 0 ),
        );
    }
}

if ( ! function_exists( 'nafcorp_order_ajax_code' ) ) {
    /**
     * Widget: the visitor typed the code from the email.
     */
    function nafcorp_order_ajax_code() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_orders_ready( nafcorp_store_settings() ) ) {
            wp_send_json_error( array( 'error' => __( 'Order help is not available.', 'plug-chatbot' ) ), 400 );
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'ordcheck|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
        $result = nafcorp_order_check_code( $code );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        if ( function_exists( 'nafcorp_chat_history_add' ) ) {
            nafcorp_chat_history_add( 'assistant', $result['message'] );
        }
        wp_send_json_success( $result );
    }
}
add_action( 'wp_ajax_nafcorp_order_code', 'nafcorp_order_ajax_code' );
add_action( 'wp_ajax_nopriv_nafcorp_order_code', 'nafcorp_order_ajax_code' );
