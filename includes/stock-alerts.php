<?php
/**
 * Back-in-stock requests (WooCommerce).
 *
 * A shopper presses "Notify me" on an out-of-stock product card in the chat
 * and leaves an email address. The request waits until they confirm it with
 * the link in a confirmation email (double opt-in). Once a day, and a few
 * minutes after a product is set back in stock, the plugin checks the
 * products people wait for and sends ONE email per request when the product
 * is back. Every email has a link that stops the request.
 *
 * The browser only sends the product ID; the name and link in the emails come
 * from WooCommerce. Only a hash of each link token is stored.
 *
 * Table nafcorp_stock_alerts. Status: pending (not confirmed yet), waiting
 * (confirmed), sent (email sent), stopped (the shopper pressed stop).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_STOCK_PRODUCTS_PER_RUN' ) ) {
    define( 'NAFCORP_STOCK_PRODUCTS_PER_RUN', 50 );
}
if ( ! defined( 'NAFCORP_STOCK_EMAILS_PER_PRODUCT' ) ) {
    define( 'NAFCORP_STOCK_EMAILS_PER_PRODUCT', 100 );
}
if ( ! defined( 'NAFCORP_STOCK_OPEN_MAX' ) ) {
    define( 'NAFCORP_STOCK_OPEN_MAX', 5000 );
}

if ( ! function_exists( 'nafcorp_stock_ready' ) ) {
    /**
     * Back-in-stock requests are on and WooCommerce is active.
     *
     * @param array|null $store nafcorp_store_settings().
     * @return bool
     */
    function nafcorp_stock_ready( $store = null ) {
        $store = is_array( $store ) ? $store : nafcorp_store_settings();
        return ! empty( $store['stock_alerts'] ) && nafcorp_store_active() && function_exists( 'wc_get_product' );
    }
}

if ( ! function_exists( 'nafcorp_stock_token_hash' ) ) {
    /**
     * @param string $token Link token.
     * @return string
     */
    function nafcorp_stock_token_hash( $token ) {
        return hash_hmac( 'sha256', (string) $token, wp_salt( 'auth' ) );
    }
}

if ( ! function_exists( 'nafcorp_stock_new_token' ) ) {
    /**
     * A new link token for a request; only its hash is kept.
     *
     * @param int $id Request ID.
     * @return string The token, for the email.
     */
    function nafcorp_stock_new_token( $id ) {
        global $wpdb;
        $token = wp_generate_password( 32, false, false );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update( nafcorp_table( 'stock_alerts' ), array( 'token_hash' => nafcorp_stock_token_hash( $token ) ), array( 'id' => (int) $id ) );
        return $token;
    }
}

if ( ! function_exists( 'nafcorp_stock_link' ) ) {
    /**
     * Confirm or stop link.
     *
     * @param int    $id    Request ID.
     * @param string $token Token.
     * @param string $do    confirm | stop.
     * @return string
     */
    function nafcorp_stock_link( $id, $token, $do ) {
        return add_query_arg(
            array(
                'action' => 'nafcorp_stock',
                'a'      => (int) $id,
                't'      => rawurlencode( (string) $token ),
                'do'     => 'stop' === $do ? 'stop' : 'confirm',
            ),
            admin_url( 'admin-post.php' )
        );
    }
}

if ( ! function_exists( 'nafcorp_stock_product' ) ) {
    /**
     * Name and link of a product, from WooCommerce. Null when it is not a
     * product shoppers can see.
     *
     * @param int $product_id Product ID.
     * @return array|null { product: WC_Product, title: string, url: string }
     */
    function nafcorp_stock_product( $product_id ) {
        $product = function_exists( 'wc_get_product' ) ? wc_get_product( (int) $product_id ) : null;
        if ( ! $product || ! $product->is_visible() ) {
            return null;
        }
        $title = nafcorp_cut( wp_strip_all_tags( $product->get_name() ), 120 );
        $url   = esc_url_raw( (string) get_permalink( $product->get_id() ) );
        if ( '' === $title || '' === $url ) {
            return null;
        }
        return array( 'product' => $product, 'title' => $title, 'url' => $url );
    }
}

if ( ! function_exists( 'nafcorp_stock_mail' ) ) {
    /**
     * Send one email from this site.
     *
     * @param string   $to      Address.
     * @param string   $subject Subject.
     * @param string[] $lines   Body lines.
     * @return bool
     */
    function nafcorp_stock_mail( $to, $subject, $lines ) {
        $headers   = function_exists( 'nafcorp_ticket_headers' ) ? nafcorp_ticket_headers() : array();
        $headers[] = 'Auto-Submitted: auto-generated';
        return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
    }
}

if ( ! function_exists( 'nafcorp_stock_send_confirm' ) ) {
    /**
     * The confirmation email (double opt-in).
     *
     * @param int    $id    Request ID.
     * @param string $email Address.
     * @param array  $item  nafcorp_stock_product().
     * @return bool
     */
    function nafcorp_stock_send_confirm( $id, $email, $item ) {
        if ( ! nafcorp_rate_counters_allow( array( array( 'stock_mail|' . strtolower( $email ), 5 ), array( 'stock_mail_site', 300 ) ), DAY_IN_SECONDS ) ) {
            return false;
        }
        $token = nafcorp_stock_new_token( $id );
        $site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: %s: product name. */
        $subject = sprintf( __( 'Please confirm: email me when %s is back', 'plug-chatbot' ), $item['title'] );
        $lines   = array(
            /* translators: 1: site name, 2: product name. */
            sprintf( __( 'You asked %1$s to email you when %2$s is back in stock.', 'plug-chatbot' ), $site, $item['title'] ),
            '',
            __( 'Confirm here:', 'plug-chatbot' ),
            nafcorp_stock_link( $id, $token, 'confirm' ),
            '',
            __( 'If you did not ask for this, you can ignore this email. Nothing more will be sent.', 'plug-chatbot' ),
        );
        $sent = nafcorp_stock_mail( $email, $subject, $lines );
        if ( $sent ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( nafcorp_table( 'stock_alerts' ), array( 'confirm_sent_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $id ) );
        }
        return $sent;
    }
}

if ( ! function_exists( 'nafcorp_stock_request' ) ) {
    /**
     * Save a "Notify me" request and send the confirmation email.
     *
     * A request already confirmed or stopped is left as it is (and the answer
     * is the same, so nobody learns who asked). A sent one asks again.
     *
     * @param int    $product_id Product ID.
     * @param string $email      Address.
     * @return true|WP_Error
     */
    function nafcorp_stock_request( $product_id, $email ) {
        global $wpdb;
        if ( ! nafcorp_stock_ready() ) {
            return new WP_Error( 'off', __( 'This is not available right now.', 'plug-chatbot' ) );
        }
        $email = strtolower( sanitize_email( (string) $email ) );
        if ( '' === $email || ! is_email( $email ) ) {
            return new WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'plug-chatbot' ) );
        }
        $item = nafcorp_stock_product( $product_id );
        if ( ! $item ) {
            return new WP_Error( 'invalid_product', __( 'This product is not available.', 'plug-chatbot' ) );
        }
        if ( $item['product']->is_in_stock() ) {
            return new WP_Error( 'in_stock', __( 'Good news: this product is in stock now.', 'plug-chatbot' ) );
        }
        $table = nafcorp_table( 'stock_alerts' );
        $now   = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, confirm_sent_at FROM %i WHERE product_id = %d AND email = %s LIMIT 1', $table, (int) $item['product']->get_id(), $email ), ARRAY_A );

        if ( ! $row ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $open = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM (SELECT 1 FROM %i WHERE status IN (%s, %s) LIMIT %d) t', $table, 'pending', 'waiting', NAFCORP_STOCK_OPEN_MAX ) );
            if ( $open >= NAFCORP_STOCK_OPEN_MAX ) {
                return new WP_Error( 'limit', __( 'We cannot take more requests right now. Please check back later.', 'plug-chatbot' ) );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
            $wpdb->insert(
                $table,
                array(
                    'product_id' => (int) $item['product']->get_id(),
                    'email'      => $email,
                    'status'     => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                )
            );
            $id = (int) $wpdb->insert_id;
            if ( $id <= 0 ) {
                return new WP_Error( 'failed', __( 'Something went wrong. Please try again.', 'plug-chatbot' ) );
            }
            nafcorp_stat_bump( 'stock_request' );
            nafcorp_stock_send_confirm( $id, $email, $item );
            return true;
        }

        $id = (int) $row['id'];
        if ( 'sent' === $row['status'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( $table, array( 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now, 'notified_at' => null, 'confirmed_at' => null ), array( 'id' => $id ) );
            nafcorp_stat_bump( 'stock_request' );
            nafcorp_stock_send_confirm( $id, $email, $item );
        } elseif ( 'pending' === $row['status'] && ( empty( $row['confirm_sent_at'] ) || strtotime( $row['confirm_sent_at'] . ' UTC' ) <= time() - HOUR_IN_SECONDS ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( $table, array( 'created_at' => $now, 'updated_at' => $now ), array( 'id' => $id ) );
            nafcorp_stock_send_confirm( $id, $email, $item );
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_stock_ajax_request' ) ) {
    /**
     * Widget: "Notify me" with an email address.
     */
    function nafcorp_stock_ajax_request() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_counters_allow( array( array( 'stock_req|' . nafcorp_get_rate_limit_ip(), 5 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }
        $product = isset( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;
        $email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $result  = nafcorp_stock_request( $product, $email );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message(), 'code' => $result->get_error_code() ), 400 );
        }
        wp_send_json_success( array( 'message' => __( 'Check your email and press the link to confirm. We will email you once when it is back.', 'plug-chatbot' ) ) );
    }
}
add_action( 'wp_ajax_nafcorp_stock_alert', 'nafcorp_stock_ajax_request' );
add_action( 'wp_ajax_nopriv_nafcorp_stock_alert', 'nafcorp_stock_ajax_request' );

/* ------------------------------------------------------------------ confirm and stop links */

if ( ! function_exists( 'nafcorp_stock_link_row' ) ) {
    /**
     * The request of a link, or null.
     *
     * @return array|null
     */
    function nafcorp_stock_link_row() {
        global $wpdb;
        // phpcs:disable WordPress.Security.NonceVerification -- the token in the link is the proof; the POST also checks a nonce.
        $id    = isset( $_REQUEST['a'] ) ? absint( $_REQUEST['a'] ) : 0;
        $token = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification
        if ( $id <= 0 || '' === $token ) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'stock_alerts' ), $id ), ARRAY_A );
        if ( ! $row || '' === (string) $row['token_hash'] || ! hash_equals( (string) $row['token_hash'], nafcorp_stock_token_hash( $token ) ) ) {
            return null;
        }
        $row['token'] = $token;
        return $row;
    }
}

if ( ! function_exists( 'nafcorp_stock_confirm' ) ) {
    /**
     * Confirm a pending request (within 3 days of asking).
     *
     * @param array $row Request.
     * @return bool
     */
    function nafcorp_stock_confirm( $row ) {
        global $wpdb;
        if ( 'pending' !== $row['status'] || strtotime( $row['created_at'] . ' UTC' ) < time() - 3 * DAY_IN_SECONDS ) {
            return false;
        }
        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (bool) $wpdb->update( nafcorp_table( 'stock_alerts' ), array( 'status' => 'waiting', 'confirmed_at' => $now, 'updated_at' => $now, 'last_checked_at' => null ), array( 'id' => (int) $row['id'], 'status' => 'pending' ) );
    }
}

if ( ! function_exists( 'nafcorp_stock_stop' ) ) {
    /**
     * Stop a request for good (asking again does not turn it back on).
     *
     * @param array $row Request.
     * @return bool
     */
    function nafcorp_stock_stop( $row ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update( nafcorp_table( 'stock_alerts' ), array( 'status' => 'stopped', 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => (int) $row['id'] ) );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_stock_page' ) ) {
    /**
     * The page behind the email links. GET shows a button; the POST acts, so
     * email scanners that open links do not confirm or stop anything.
     */
    function nafcorp_stock_page() {
        $title = __( 'Back in stock email', 'plug-chatbot' );
        $back  = '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the website', 'plug-chatbot' ) . '</a></p>';
        $row   = nafcorp_stock_link_row();
        if ( ! $row ) {
            wp_die( '<p>' . esc_html__( 'This link is not valid.', 'plug-chatbot' ) . '</p>' . wp_kses_post( $back ), esc_html( $title ), array( 'response' => 404 ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is checked above; a POST checks a nonce below.
        $do   = isset( $_REQUEST['do'] ) && 'stop' === sanitize_key( wp_unslash( $_REQUEST['do'] ) ) ? 'stop' : 'confirm';
        $item = nafcorp_stock_product( (int) $row['product_id'] );
        $name = $item ? $item['title'] : __( 'this product', 'plug-chatbot' );

        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
            check_admin_referer( 'nafcorp_stock_' . (int) $row['id'] );
            if ( 'stop' === $do ) {
                nafcorp_stock_stop( $row );
                $msg = __( 'Done. We will not email you about this product.', 'plug-chatbot' );
            } elseif ( 'waiting' === $row['status'] || nafcorp_stock_confirm( $row ) ) {
                /* translators: %s: product name. */
                $msg = sprintf( __( 'Thank you. We will email you once when %s is back in stock.', 'plug-chatbot' ), $name );
            } else {
                $msg = __( 'This request has run out. Please ask again in the chat.', 'plug-chatbot' );
            }
            wp_die( '<p>' . esc_html( $msg ) . '</p>' . wp_kses_post( $back ), esc_html( $title ), array( 'response' => 200 ) );
        }

        if ( 'stop' === $do ) {
            /* translators: %s: product name. */
            $text   = sprintf( __( 'Stop emails about %s?', 'plug-chatbot' ), $name );
            $button = __( 'Yes, stop', 'plug-chatbot' );
        } else {
            /* translators: %s: product name. */
            $text   = sprintf( __( 'Press the button and we will email you once when %s is back in stock.', 'plug-chatbot' ), $name );
            $button = __( 'Yes, email me', 'plug-chatbot' );
        }
        $form  = '<p>' . esc_html( $text ) . '</p>';
        $form .= '<form method="post" action="' . esc_url( nafcorp_stock_link( (int) $row['id'], $row['token'], $do ) ) . '">';
        $form .= wp_nonce_field( 'nafcorp_stock_' . (int) $row['id'], '_wpnonce', true, false );
        $form .= '<button type="submit" class="button button-primary">' . esc_html( $button ) . '</button></form>';
        $allowed = array_merge(
            wp_kses_allowed_html( 'post' ),
            array(
                'form'   => array( 'method' => true, 'action' => true ),
                'input'  => array( 'type' => true, 'name' => true, 'value' => true, 'id' => true ),
                'button' => array( 'type' => true, 'class' => true ),
            )
        );
        wp_die( wp_kses( $form . $back, $allowed ), esc_html( $title ), array( 'response' => 200 ) );
    }
}
add_action( 'admin_post_nopriv_nafcorp_stock', 'nafcorp_stock_page' );
add_action( 'admin_post_nafcorp_stock', 'nafcorp_stock_page' );

/* ------------------------------------------------------------------ stock check */

if ( ! function_exists( 'nafcorp_stock_check' ) ) {
    /**
     * Check the products people wait for, oldest check first, and email
     * everyone waiting for a product that is back. Also clears old requests.
     *
     * @return int Emails sent.
     */
    function nafcorp_stock_check() {
        global $wpdb;
        $table = nafcorp_table( 'stock_alerts' );
        $now   = current_time( 'mysql', true );
        $sent  = 0;

        if ( nafcorp_stock_ready() ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $products = $wpdb->get_col( $wpdb->prepare( 'SELECT product_id FROM %i WHERE status = %s GROUP BY product_id ORDER BY MIN(COALESCE(last_checked_at, %s)) ASC LIMIT %d', $table, 'waiting', '1970-01-01 00:00:00', NAFCORP_STOCK_PRODUCTS_PER_RUN ) );
            foreach ( (array) $products as $product_id ) {
                $item = nafcorp_stock_product( (int) $product_id );
                if ( ! $item || ! $item['product']->is_in_stock() ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                    $wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_checked_at = %s WHERE product_id = %d AND status = %s', $table, $now, (int) $product_id, 'waiting' ) );
                    continue;
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email FROM %i WHERE product_id = %d AND status = %s ORDER BY id ASC LIMIT %d', $table, (int) $product_id, 'waiting', NAFCORP_STOCK_EMAILS_PER_PRODUCT ), ARRAY_A );
                foreach ( (array) $rows as $row ) {
                    if ( nafcorp_stock_send_back( $row, $item ) ) {
                        $sent++;
                    }
                }
            }
        }

        // Clean up: sent and stopped after 90 days, waiting after 180 days,
        // unconfirmed after 3 days.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status IN (%s, %s) AND updated_at < %s LIMIT 500', $table, 'sent', 'stopped', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status = %s AND created_at < %s LIMIT 500', $table, 'waiting', gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS ) ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status = %s AND created_at < %s LIMIT 500', $table, 'pending', gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) ) );

        return $sent;
    }
}
add_action( 'nafcorp_stock_check', 'nafcorp_stock_check' );

if ( ! function_exists( 'nafcorp_stock_send_back' ) ) {
    /**
     * The one "back in stock" email of a request. Marks it sent.
     *
     * @param array $row  id, email.
     * @param array $item nafcorp_stock_product().
     * @return bool
     */
    function nafcorp_stock_send_back( $row, $item ) {
        global $wpdb;
        $table = nafcorp_table( 'stock_alerts' );
        $now   = current_time( 'mysql', true );
        // Mark first, so a second run at the same time cannot send it twice.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $claimed = $wpdb->update( $table, array( 'status' => 'sent', 'notified_at' => $now, 'updated_at' => $now ), array( 'id' => (int) $row['id'], 'status' => 'waiting' ) );
        if ( ! $claimed ) {
            return false;
        }
        $token = nafcorp_stock_new_token( (int) $row['id'] );
        $site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        /* translators: %s: product name. */
        $subject = sprintf( __( '%s is back in stock', 'plug-chatbot' ), $item['title'] );
        $lines   = array(
            /* translators: 1: product name, 2: site name. */
            sprintf( __( 'Good news: %1$s is back in stock at %2$s.', 'plug-chatbot' ), $item['title'], $site ),
            '',
            $item['url'],
            '',
            __( 'We send this email once.', 'plug-chatbot' ),
            __( 'Stop emails about this product:', 'plug-chatbot' ),
            nafcorp_stock_link( (int) $row['id'], $token, 'stop' ),
        );
        $ok = nafcorp_stock_mail( (string) $row['email'], $subject, $lines );
        if ( $ok ) {
            nafcorp_stat_bump( 'stock_sent' );
        }
        return $ok;
    }
}

if ( ! function_exists( 'nafcorp_stock_schedule' ) ) {
    function nafcorp_stock_schedule() {
        if ( ! wp_next_scheduled( 'nafcorp_stock_check' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nafcorp_stock_check' );
        }
    }
}
add_action( 'admin_init', 'nafcorp_stock_schedule' );

if ( ! function_exists( 'nafcorp_stock_back_soon' ) ) {
    /**
     * A product was set back in stock: check in 5 minutes, not tomorrow.
     *
     * @param int    $product_id Product ID.
     * @param string $status     instock | outofstock | onbackorder.
     */
    function nafcorp_stock_back_soon( $product_id, $status ) {
        if ( 'instock' !== $status || ! nafcorp_stock_ready() || wp_next_scheduled( 'nafcorp_stock_check', array( 'soon' ) ) ) {
            return;
        }
        wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'nafcorp_stock_check', array( 'soon' ) );
    }
}
add_action( 'woocommerce_product_set_stock_status', 'nafcorp_stock_back_soon', 10, 2 );
add_action( 'woocommerce_variation_set_stock_status', 'nafcorp_stock_back_soon', 10, 2 );

/* ------------------------------------------------------------------ for the business */

if ( ! function_exists( 'nafcorp_stock_mask_email' ) ) {
    /**
     * j***@gmail.com
     *
     * @param string $email Address.
     * @return string
     */
    function nafcorp_stock_mask_email( $email ) {
        $parts = explode( '@', (string) $email, 2 );
        if ( 2 !== count( $parts ) || '' === $parts[0] ) {
            return '';
        }
        return mb_substr( $parts[0], 0, 1 ) . '***@' . $parts[1];
    }
}

if ( ! function_exists( 'nafcorp_stock_list' ) ) {
    /**
     * Newest requests for the AI Builder Store step.
     *
     * @param int $limit Rows.
     * @return array
     */
    function nafcorp_stock_list( $limit = 50 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, product_id, email, status, created_at FROM %i ORDER BY id DESC LIMIT %d', nafcorp_table( 'stock_alerts' ), max( 1, min( 200, (int) $limit ) ) ), ARRAY_A );
    }
}

if ( ! function_exists( 'nafcorp_stock_status_label' ) ) {
    function nafcorp_stock_status_label( $status ) {
        $labels = array(
            'pending' => __( 'Not confirmed yet', 'plug-chatbot' ),
            'waiting' => __( 'Waiting', 'plug-chatbot' ),
            'sent'    => __( 'Email sent', 'plug-chatbot' ),
            'stopped' => __( 'Stopped', 'plug-chatbot' ),
        );
        return $labels[ (string) $status ] ?? (string) $status;
    }
}

if ( ! function_exists( 'nafcorp_stock_admin_card' ) ) {
    /**
     * AI Builder Store step: the switch and the list of requests.
     *
     * @param array $store nafcorp_store_settings().
     */
    function nafcorp_stock_admin_card( $store ) {
        nafcorp_builder_card_open( 'bell', __( 'Back in stock alerts', 'plug-chatbot' ), __( 'Shoppers press "Notify me" on a product that is out of stock and get one email when it is back.', 'plug-chatbot' ), 'amber' );
        nafcorp_builder_switch( 'store_stock_alerts', ! empty( $store['stock_alerts'] ), __( 'Notify me button on out-of-stock products', 'plug-chatbot' ), __( 'Shown when "Show products that are out of stock" is on. The shopper confirms with a link in an email first. Every email has a link to stop it.', 'plug-chatbot' ) );
        $rows = nafcorp_stock_list( 50 );
        if ( ! $rows ) {
            echo '<p class="nafcorp-ui-help">' . esc_html__( 'No requests yet.', 'plug-chatbot' ) . '</p>';
            nafcorp_builder_card_close();
            return;
        }
        ?>
        <table class="nafcorp-ui-table nafcorp-ui-stock-table">
            <thead><tr>
                <th scope="col"><?php esc_html_e( 'Product', 'plug-chatbot' ); ?></th>
                <th scope="col"><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></th>
                <th scope="col"><?php esc_html_e( 'Status', 'plug-chatbot' ); ?></th>
                <th scope="col"><?php esc_html_e( 'Asked', 'plug-chatbot' ); ?></th>
                <th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'plug-chatbot' ); ?></span></th>
            </tr></thead>
            <tbody>
            <?php foreach ( $rows as $row ) : ?>
                <?php
                $item   = nafcorp_stock_product( (int) $row['product_id'] );
                $remove = wp_nonce_url( add_query_arg( array( 'action' => 'nafcorp_stock_remove', 'id' => (int) $row['id'] ), admin_url( 'admin-post.php' ) ), 'nafcorp_stock_remove_' . (int) $row['id'] );
                ?>
                <tr>
                    <td><?php echo esc_html( $item ? $item['title'] : __( 'Product no longer available', 'plug-chatbot' ) ); ?></td>
                    <td><?php echo esc_html( nafcorp_stock_mask_email( $row['email'] ) ); ?></td>
                    <td><?php echo esc_html( nafcorp_stock_status_label( $row['status'] ) ); ?></td>
                    <td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $row['created_at'] . ' UTC' ) ) ); ?></td>
                    <td><a class="nafcorp-ui-link-danger" href="<?php echo esc_url( $remove ); ?>"><?php esc_html_e( 'Remove', 'plug-chatbot' ); ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        nafcorp_builder_card_close();
    }
}

if ( ! function_exists( 'nafcorp_stock_handle_remove' ) ) {
    /**
     * Remove one request (AI Builder Store step).
     */
    function nafcorp_stock_handle_remove() {
        $id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
        check_admin_referer( 'nafcorp_stock_remove_' . $id );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Not allowed.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->delete( nafcorp_table( 'stock_alerts' ), array( 'id' => $id ), array( '%d' ) );
        wp_safe_redirect( add_query_arg( array( 'page' => 'nafcorp-ai-intake-settings', 'step' => 'store', 'nafcorp_notice' => 'stock_removed' ), admin_url( 'admin.php' ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_stock_remove', 'nafcorp_stock_handle_remove' );

/* ------------------------------------------------------------------ privacy */

if ( ! function_exists( 'nafcorp_privacy_export_stock' ) ) {
    /**
     * Personal data exporter: back-in-stock requests of an email address.
     *
     * @param string $email_address Email.
     * @param int    $page          Page, from 1.
     * @return array
     */
    function nafcorp_privacy_export_stock( $email_address, $page = 1 ) {
        global $wpdb;
        $email = strtolower( sanitize_email( (string) $email_address ) );
        if ( '' === $email ) {
            return array( 'data' => array(), 'done' => true );
        }
        $page = max( 1, (int) $page );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT 100 OFFSET %d', nafcorp_table( 'stock_alerts' ), $email, ( $page - 1 ) * 100 ), ARRAY_A );
        $items = array();
        foreach ( $rows as $row ) {
            $item    = nafcorp_stock_product( (int) $row['product_id'] );
            $items[] = array(
                'group_id'    => 'plug-chatbot-stock-alerts',
                'group_label' => __( 'Plug ChatBot back in stock requests', 'plug-chatbot' ),
                'item_id'     => 'plug-chatbot-stock-' . (int) $row['id'],
                'data'        => array(
                    array( 'name' => __( 'Product', 'plug-chatbot' ), 'value' => $item ? $item['title'] : '#' . (int) $row['product_id'] ),
                    array( 'name' => __( 'Email', 'plug-chatbot' ), 'value' => $row['email'] ),
                    array( 'name' => __( 'Status', 'plug-chatbot' ), 'value' => nafcorp_stock_status_label( $row['status'] ) ),
                    array( 'name' => __( 'Asked', 'plug-chatbot' ), 'value' => $row['created_at'] . ' UTC' ),
                ),
            );
        }
        return array( 'data' => $items, 'done' => count( $rows ) < 100 );
    }
}

if ( ! function_exists( 'nafcorp_privacy_erase_stock' ) ) {
    /**
     * Personal data eraser: deletes back-in-stock requests of an email address.
     *
     * @param string $email_address Email.
     * @param int    $page          Page (unused).
     * @return array
     */
    function nafcorp_privacy_erase_stock( $email_address, $page = 1 ) {
        global $wpdb;
        unset( $page );
        $email   = strtolower( sanitize_email( (string) $email_address ) );
        $removed = 0;
        if ( '' !== $email ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $removed = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s LIMIT 500', nafcorp_table( 'stock_alerts' ), $email ) );
        }
        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => $removed < 500,
        );
    }
}

add_filter(
    'wp_privacy_personal_data_exporters',
    static function ( $exporters ) {
        $exporters['plug-chatbot-stock-alerts'] = array(
            'exporter_friendly_name' => __( 'Plug ChatBot back in stock requests', 'plug-chatbot' ),
            'callback'               => 'nafcorp_privacy_export_stock',
        );
        return $exporters;
    }
);

add_filter(
    'wp_privacy_personal_data_erasers',
    static function ( $erasers ) {
        $erasers['plug-chatbot-stock-alerts'] = array(
            'eraser_friendly_name' => __( 'Plug ChatBot back in stock requests', 'plug-chatbot' ),
            'callback'             => 'nafcorp_privacy_erase_stock',
        );
        return $erasers;
    }
);
