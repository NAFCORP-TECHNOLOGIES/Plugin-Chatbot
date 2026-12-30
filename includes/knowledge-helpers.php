<?php
/**
 * Knowledge base connection notices and OpenAI file helpers.
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_kb_connection_error_notice' ) ) {
    /**
     * Shown on Plug ChatBot admin pages when a visitor's chat hit a
     * knowledge-base connection error. Settings are never changed from the
     * front end, so the admin decides what to do.
     */
    function nafcorp_kb_connection_error_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page and filter values.
        if ( 0 !== strpos( $page, 'nafcorp-ai-intake' ) ) {
            return;
        }

        $error = get_transient( 'nafcorp_kb_connection_error' );
        if ( empty( $error ) || ! is_array( $error ) ) {
            return;
        }

        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
            esc_html(
                sprintf(
                    /* translators: %s: date and time of the error. */
                    __( 'Plug ChatBot could not reach its knowledge on %s. Please check Plug ChatBot → AI Builder → Knowledge and reconnect it if needed. This notice clears when you save settings or change the knowledge.', 'plug-chatbot' ),
                    wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $error['time'] ?? time() ) )
                )
            )
        );
    }
}
add_action( 'admin_notices', 'nafcorp_kb_connection_error_notice' );

if ( ! function_exists( 'nafcorp_clear_kb_connection_error' ) ) {
    function nafcorp_clear_kb_connection_error() {
        delete_transient( 'nafcorp_kb_connection_error' );
    }
}
// Any admin change to the settings (including Knowledge Base changes) clears it.
add_action( 'update_option_nafcorp_ai_intake_settings', 'nafcorp_clear_kb_connection_error' );


// ============================================
// ADMIN MENU & SETTINGS PAGE
// ============================================

/**
 * Shared knowledge helper.
 */
if ( ! function_exists( 'nafcorp_kb_require_admin_and_nonce' ) ) {
    /**
     * Stop the request unless the user may manage Plug ChatBot.
     * Callers check their nonce right after with check_ajax_referer().
     */
    function nafcorp_kb_require_cap() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'error' => __( 'Unauthorized', 'plug-chatbot' ) ), 403 );
        }
    }

    function nafcorp_kb_require_admin_and_nonce() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'error' => __( 'Unauthorized', 'plug-chatbot' ) ), 403 );
        }

        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );
    }
}

if ( ! function_exists( 'nafcorp_kb_new_vector_store' ) ) {
    /**
     * Make a new, empty OpenAI vector store with the site's own key.
     *
     * @param string $api_key OpenAI key.
     * @return string Id, or '' on failure.
     */
    function nafcorp_kb_new_vector_store( $api_key ) {
        $resp = wp_remote_post(
            'https://api.openai.com/v1/vector_stores',
            array(
                'headers'            => array(
                    'Authorization' => 'Bearer ' . nafcorp_sanitize_api_key( $api_key ),
                    'Content-Type'  => 'application/json',
                    'OpenAI-Beta'   => 'assistants=v2',
                ),
                'body'               => wp_json_encode( array( 'name' => 'Chatbot Knowledge Base' ) ),
                'timeout'            => 30,
                'redirection'        => 3,
                'httpversion'        => '1.1',
                'sslverify'          => true,
                'blocking'           => true,
                'reject_unsafe_urls' => true,
            )
        );

        if ( is_wp_error( $resp ) ) {
            return '';
        }

        $code   = (int) wp_remote_retrieve_response_code( $resp );
        $data   = json_decode( wp_remote_retrieve_body( $resp ), true );
        $new_id = nafcorp_validate_remote_resource_id( (string) ( $data['id'] ?? '' ) );

        if ( $code < 200 || $code >= 300 || '' === $new_id ) {
            return '';
        }
        return $new_id;
    }
}

if ( ! function_exists( 'nafcorp_kb_get_vector_store_id' ) ) {
    function nafcorp_kb_get_vector_store_id( $api_key ) {
        $settings = get_option( 'nafcorp_ai_intake_settings', [] );
        $vs_id    = isset( $settings['openai_vector_store_id'] )
            ? nafcorp_validate_remote_resource_id( (string) $settings['openai_vector_store_id'] )
            : '';

        if ( '' !== $vs_id ) {
            return $vs_id;
        }

        $new_id = nafcorp_kb_new_vector_store( $api_key );
        if ( '' === $new_id ) {
            return '';
        }

        $settings['openai_vector_store_id'] = $new_id;
        $settings['enable_file_search']     = true;
        update_option( 'nafcorp_ai_intake_settings', $settings );

        return $new_id;
    }
}

if ( ! function_exists( 'nafcorp_kb_openai_get' ) ) {
    function nafcorp_kb_openai_get( $url, $api_key, $beta = false ) {
        $url_parts = wp_parse_url( (string) $url );
        $scheme    = isset( $url_parts['scheme'] ) ? strtolower( (string) $url_parts['scheme'] ) : '';
        $host      = isset( $url_parts['host'] ) ? strtolower( (string) $url_parts['host'] ) : '';

        if ( 'https' !== $scheme || 'api.openai.com' !== $host ) {
            return new WP_Error( 'nafcorp_invalid_remote_url', __( 'Unsupported OpenAI API URL.', 'plug-chatbot' ) );
        }

        $headers = array( 'Authorization' => 'Bearer ' . nafcorp_sanitize_api_key( $api_key ) );
        if ( $beta ) {
            $headers['OpenAI-Beta'] = 'assistants=v2';
        }

        return wp_remote_get(
            $url,
            array(
                'headers'            => $headers,
                'timeout'            => 30,
                'redirection'        => 3,
                'httpversion'        => '1.1',
                'sslverify'          => true,
                'blocking'           => true,
                'reject_unsafe_urls' => true,
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_kb_openai_delete' ) ) {
    function nafcorp_kb_openai_delete( $url, $api_key, $beta = false ) {
        $url_parts = wp_parse_url( (string) $url );
        $scheme    = isset( $url_parts['scheme'] ) ? strtolower( (string) $url_parts['scheme'] ) : '';
        $host      = isset( $url_parts['host'] ) ? strtolower( (string) $url_parts['host'] ) : '';

        if ( 'https' !== $scheme || 'api.openai.com' !== $host ) {
            return new WP_Error( 'nafcorp_invalid_remote_url', __( 'Unsupported OpenAI API URL.', 'plug-chatbot' ) );
        }

        $headers = array( 'Authorization' => 'Bearer ' . nafcorp_sanitize_api_key( $api_key ) );
        if ( $beta ) {
            $headers['OpenAI-Beta'] = 'assistants=v2';
        }

        return wp_remote_request(
            $url,
            array(
                'headers'            => $headers,
                'method'             => 'DELETE',
                'timeout'            => 30,
                'redirection'        => 3,
                'httpversion'        => '1.1',
                'sslverify'          => true,
                'blocking'           => true,
                'reject_unsafe_urls' => true,
            )
        );
    }
}
