<?php
/**
 * Public, domain-restricted embed of the live chatbot on Webflow and Wix sites.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_webflow_normalize_origin' ) ) {
    /**
     * Normalize a secure website origin, or return an empty string.
     *
     * @param string $value Website origin.
     * @return string
     */
    function nafcorp_webflow_normalize_origin( $value ) {
        $value = trim( (string) $value );
        if ( '' === $value || ! function_exists( 'wp_parse_url' ) ) {
            return '';
        }
        $parts = wp_parse_url( $value );
        if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || ( isset( $parts['path'] ) && ! in_array( $parts['path'], array( '', '/' ), true ) ) ) {
            return '';
        }
        $host = strtolower( rtrim( (string) $parts['host'], '.' ) );
        if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host ) ) {
            return '';
        }
        $port = isset( $parts['port'] ) ? (int) $parts['port'] : 443;
        if ( $port < 1 || $port > 65535 ) {
            return '';
        }
        return 'https://' . $host . ( 443 === $port ? '' : ':' . $port );
    }
}

if ( ! function_exists( 'nafcorp_webflow_normalize_origins' ) ) {
    /**
     * Clean a newline-separated list of allowed Webflow site origins.
     *
     * @param string $value Newline-separated origins.
     * @return string[]
     */
    function nafcorp_webflow_normalize_origins( $value ) {
        $origins = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $value ) as $line ) {
            $origin = nafcorp_webflow_normalize_origin( $line );
            if ( '' !== $origin && ! in_array( $origin, $origins, true ) ) {
                $origins[] = $origin;
            }
            if ( count( $origins ) >= 10 ) {
                break;
            }
        }
        return $origins;
    }
}

if ( ! function_exists( 'nafcorp_webflow_site_key' ) ) {
    /**
     * Public identifier for this site's Webflow embed.
     *
     * @return string
     */
    function nafcorp_webflow_site_key() {
        return hash_hmac( 'sha256', 'webflow-embed|' . site_url( '/' ), wp_salt( 'auth' ) );
    }
}

if ( ! function_exists( 'nafcorp_webflow_settings' ) ) {
    /**
     * Live chatbot settings only.
     *
     * @return array
     */
    function nafcorp_webflow_settings() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        return is_array( $settings ) ? $settings : array();
    }
}

if ( ! function_exists( 'nafcorp_webflow_allowed_origins' ) ) {
    /**
     * Origins allowed to load the embed: the Webflow list and the Wix list,
     * each only while its switch is on.
     *
     * @return string[]
     */
    function nafcorp_webflow_allowed_origins() {
        $settings = nafcorp_webflow_settings();
        $origins  = array();
        foreach ( array( 'webflow', 'wix' ) as $platform ) {
            if ( empty( $settings[ $platform . '_embed_enabled' ] ) ) {
                continue;
            }
            $list    = nafcorp_webflow_normalize_origins( implode( "\n", (array) ( $settings[ $platform . '_embed_origins' ] ?? array() ) ) );
            $origins = array_values( array_unique( array_merge( $origins, $list ) ) );
        }
        return $origins;
    }
}

if ( ! function_exists( 'nafcorp_webflow_embed_code' ) ) {
    /**
     * The one-line code a site owner copies into Webflow or Wix.
     *
     * @return string Plain text (escape it where it is printed).
     */
    function nafcorp_webflow_embed_code() {
        $loader_path = plugin_dir_path( NAFCORP_CHATBOT_FILE ) . 'assets/js/webflow-embed.js';
        return sprintf(
            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- text the site owner copies into their Webflow or Wix site; it is shown in a read-only textarea, never printed as a script here.
            '<script src="%1$s" data-endpoint="%2$s" data-key="%3$s" async></script>',
            esc_url( add_query_arg( 'ver', filemtime( $loader_path ), plugin_dir_url( NAFCORP_CHATBOT_FILE ) . 'assets/js/webflow-embed.js' ) ),
            esc_url( admin_url( 'admin-ajax.php' ) ),
            esc_attr( nafcorp_webflow_site_key() )
        );
    }
}

if ( ! function_exists( 'nafcorp_webflow_request_origin' ) ) {
    /**
     * The browser-supplied Origin header, normalized to an HTTPS origin.
     *
     * @return string
     */
    function nafcorp_webflow_request_origin() {
        $origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
        return nafcorp_webflow_normalize_origin( $origin );
    }
}

if ( ! function_exists( 'nafcorp_webflow_origin_is_allowed' ) ) {
    /**
     * Whether an origin exactly matches a configured site.
     *
     * @param string $origin Origin.
     * @return bool
     */
    function nafcorp_webflow_origin_is_allowed( $origin ) {
        $origin = nafcorp_webflow_normalize_origin( $origin );
        return '' !== $origin && in_array( $origin, nafcorp_webflow_allowed_origins(), true );
    }
}

if ( ! function_exists( 'nafcorp_webflow_request_field' ) ) {
    /**
     * Read one text field of a public embed request, sanitized at the read.
     *
     * @param string $key       Field name.
     * @param bool   $post_only Only read the request body.
     * @return string
     */
    function nafcorp_webflow_request_field( $key, $post_only = false ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- public cross-origin request from a Webflow or Wix page, where no WordPress nonce can exist; the exact origin allowlist, the site key and the signed visitor token are checked instead.
        if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
            return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
        }
        if ( ! $post_only && isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) {
            return sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
        return '';
    }
}

if ( ! function_exists( 'nafcorp_webflow_issue_session_token' ) ) {
    /**
     * Make a signed, anonymous visitor state token bound to one allowed origin.
     *
     * @param string $origin Allowed origin.
     * @return string
     */
    function nafcorp_webflow_issue_session_token( $origin ) {
        $session_id = bin2hex( random_bytes( 16 ) );
        $signature = hash_hmac( 'sha256', 'webflow-session|' . nafcorp_webflow_site_key() . '|' . $origin . '|' . $session_id, wp_salt( 'nonce' ) );
        return $session_id . '.' . $signature;
    }
}

if ( ! function_exists( 'nafcorp_webflow_session_id' ) ) {
    /**
     * Verify a visitor state token and return its opaque state key.
     *
     * @param string $token  Signed visitor token.
     * @param string $origin Allowed origin.
     * @return string|false
     */
    function nafcorp_webflow_session_id( $token, $origin ) {
        if ( ! nafcorp_webflow_origin_is_allowed( $origin ) || ! preg_match( '/^([a-f0-9]{32})\.([a-f0-9]{64})$/', (string) $token, $matches ) ) {
            return false;
        }
        $expected = hash_hmac( 'sha256', 'webflow-session|' . nafcorp_webflow_site_key() . '|' . $origin . '|' . $matches[1], wp_salt( 'nonce' ) );
        return hash_equals( $expected, $matches[2] ) ? $matches[1] : false;
    }
}

if ( ! function_exists( 'nafcorp_webflow_page_path' ) ) {
    /**
     * External page path attached to a verified Webflow widget request.
     *
     * @return string
     */
    function nafcorp_webflow_page_path() {
        return (string) nafcorp_state_hold( 'webflow_page_path' );
    }
}

if ( ! function_exists( 'nafcorp_webflow_cors_headers' ) ) {
    /**
     * Allow credential-free AJAX only from the configured HTTPS origins.
     */
    function nafcorp_webflow_cors_headers() {
        if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
            return;
        }
        $origin = nafcorp_webflow_request_origin();
        if ( ! nafcorp_webflow_origin_is_allowed( $origin ) || headers_sent() ) {
            return;
        }
        header( 'Access-Control-Allow-Origin: ' . $origin );
        header( 'Vary: Origin', false );
        header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
        header( 'Access-Control-Max-Age: 600' );
    }
}

if ( ! function_exists( 'nafcorp_webflow_apply_request_context' ) ) {
    /**
     * Bind public widget requests to their signed visitor state before handlers run.
     */
    function nafcorp_webflow_apply_request_context() {
        if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read the same way admin-ajax.php picks the handler; only used to decide whether the embed checks below apply.
        $action = isset( $_REQUEST['action'] ) && is_scalar( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        if ( 0 !== strpos( $action, 'nafcorp_' ) || 'nafcorp_webflow_config' === $action ) {
            return;
        }
        $origin = nafcorp_webflow_request_origin();
        if ( ! nafcorp_webflow_origin_is_allowed( $origin ) ) {
            return;
        }
        $token      = nafcorp_webflow_request_field( 'visitor_token' );
        $session_id = nafcorp_webflow_session_id( $token, $origin );
        if ( false === $session_id ) {
            wp_send_json_error( array( 'error' => __( 'This chat session is not valid. Reload the page and try again.', 'plug-chatbot' ) ), 403 );
        }
        nafcorp_state_hold( 'override', $session_id );
        $page_path = nafcorp_webflow_request_field( 'page_path' );
        nafcorp_state_hold( 'webflow_page_path', nafcorp_clean_path( (string) wp_parse_url( $page_path, PHP_URL_PATH ) ) );
    }
}

if ( ! function_exists( 'nafcorp_webflow_ajax_config' ) ) {
    /**
     * Return public widget settings after checking the configured domain.
     */
    function nafcorp_webflow_ajax_config() {
        nocache_headers();
        $origin = nafcorp_webflow_request_origin();
        $key    = nafcorp_webflow_request_field( 'key', true );
        if ( ! nafcorp_webflow_origin_is_allowed( $origin ) || ! hash_equals( nafcorp_webflow_site_key(), $key ) ) {
            wp_send_json_error( array( 'error' => __( 'This website is not enabled for the chatbot.', 'plug-chatbot' ) ), 403 );
        }
        if ( ! nafcorp_rate_counters_allow( array( array( 'webflow_config|' . nafcorp_get_rate_limit_ip(), 60 ) ), HOUR_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please try again later.', 'plug-chatbot' ) ), 429 );
        }

        $token = nafcorp_webflow_request_field( 'visitor_token', true );
        if ( false === nafcorp_webflow_session_id( $token, $origin ) ) {
            $token = nafcorp_webflow_issue_session_token( $origin );
        }
        $path     = nafcorp_webflow_request_field( 'page_path', true );
        $path     = '' !== $path ? nafcorp_clean_path( $path ) : '/';
        $settings = nafcorp_webflow_settings();
        $config   = nafcorp_widget_public_config( $settings, true, $path );
        $config['visitor_token'] = $token;

        $plugin_url  = plugin_dir_url( NAFCORP_CHATBOT_FILE );
        $plugin_path = plugin_dir_path( NAFCORP_CHATBOT_FILE );
        wp_send_json_success(
            array(
                'settings'   => $config,
                'ai'         => nafcorp_widget_ai_config( $settings, true ),
                'jquery_url' => includes_url( 'js/jquery/jquery.min.js' ),
                'script_url' => add_query_arg( 'ver', filemtime( $plugin_path . 'assets/js/chatbot.js' ), $plugin_url . 'assets/js/chatbot.js' ),
                'style_url'  => add_query_arg( 'ver', filemtime( $plugin_path . 'assets/css/styles.css' ), $plugin_url . 'assets/css/styles.css' ),
            )
        );
    }
}
add_action( 'wp_ajax_nopriv_nafcorp_webflow_config', 'nafcorp_webflow_ajax_config' );
add_action( 'wp_ajax_nafcorp_webflow_config', 'nafcorp_webflow_ajax_config' );
add_action( 'admin_init', 'nafcorp_webflow_cors_headers', 0 );
add_action( 'admin_init', 'nafcorp_webflow_apply_request_context', 1 );
