<?php
/**
 * PluginChatBot AI: use the chatbot without an OpenAI key.
 *
 * When the site owner clicks "Use PluginChatBot AI" in Plug ChatBot >
 * Settings, the site registers with PluginChatBot and gets a site token
 * (stored encrypted, like an API key). From then on, while no own OpenAI key
 * is saved, every OpenAI request the plugin makes goes to PluginChatBot's
 * server instead, which checks it and sends it to OpenAI with PluginChatBot's
 * key. That key is never in this plugin.
 *
 * Only the requests themselves leave the site (messages, instructions and
 * knowledge files, as with an own key). Chats, leads and settings stay in
 * WordPress. Free use has a daily and monthly message limit; an own OpenAI key
 * always takes over.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Stand-in "key" the plugin uses for OpenAI calls in this mode. Not a secret:
// the request is sent to PluginChatBot with the site token instead.
if ( ! defined( 'NAFCORP_PLATFORM_KEY' ) ) {
    define( 'NAFCORP_PLATFORM_KEY', 'pcb-platform' );
}

if ( ! function_exists( 'nafcorp_platform_url' ) ) {
    /**
     * PluginChatBot's address. A test site can set NAFCORP_PLATFORM_URL in
     * wp-config.php.
     *
     * @return string
     */
    function nafcorp_platform_url() {
        $url = defined( 'NAFCORP_PLATFORM_URL' ) ? (string) NAFCORP_PLATFORM_URL : 'https://app.pluginchatbot.com';
        $url = untrailingslashit( esc_url_raw( (string) apply_filters( 'nafcorp_platform_url', $url ) ) );
        return '' !== $url ? $url : 'https://app.pluginchatbot.com';
    }
}

if ( ! function_exists( 'nafcorp_platform_option' ) ) {
    function nafcorp_platform_option() {
        $option = get_option( 'nafcorp_platform', array() );
        return is_array( $option ) ? $option : array();
    }
}

if ( ! function_exists( 'nafcorp_platform_token' ) ) {
    /**
     * The site token, or ''.
     *
     * @return string
     */
    function nafcorp_platform_token() {
        $option = nafcorp_platform_option();
        if ( empty( $option['token'] ) ) {
            return '';
        }
        $token = (string) nafcorp_decrypt_key( (string) $option['token'] );
        return preg_match( '/^pcbwp_[A-Za-z0-9_-]{20,80}$/', $token ) ? $token : '';
    }
}

if ( ! function_exists( 'nafcorp_platform_connected' ) ) {
    function nafcorp_platform_connected() {
        return '' !== nafcorp_platform_token();
    }
}

if ( ! function_exists( 'nafcorp_platform_in_use' ) ) {
    /**
     * True when OpenAI calls go through PluginChatBot: connected and no own key.
     *
     * @return bool
     */
    function nafcorp_platform_in_use() {
        return nafcorp_platform_connected() && '' === nafcorp_get_own_openai_api_key();
    }
}

if ( ! function_exists( 'nafcorp_platform_model' ) ) {
    function nafcorp_platform_model() {
        return 'gpt-5-nano';
    }
}

/* ------------------------------------------------------------------ routing OpenAI calls */

if ( ! function_exists( 'nafcorp_platform_route_request' ) ) {
    /**
     * Sends an OpenAI request made with the stand-in key to PluginChatBot,
     * with the site token. Other requests are not touched.
     *
     * @param false|array|WP_Error $pre  Earlier short-circuit, if any.
     * @param array                $args Request arguments.
     * @param string               $url  Request URL.
     * @return false|array|WP_Error
     */
    function nafcorp_platform_route_request( $pre, $args, $url ) {
        if ( false !== $pre || 'api.openai.com' !== wp_parse_url( (string) $url, PHP_URL_HOST ) ) {
            return $pre;
        }
        $headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
        $auth    = '';
        foreach ( $headers as $name => $value ) {
            if ( 'authorization' === strtolower( (string) $name ) ) {
                $auth = (string) $value;
                unset( $headers[ $name ] );
            }
        }
        if ( 'Bearer ' . NAFCORP_PLATFORM_KEY !== $auth ) {
            return $pre;
        }
        $token = nafcorp_platform_token();
        if ( '' === $token ) {
            return new WP_Error( 'nafcorp_platform', __( 'Connect PluginChatBot AI again in Plug ChatBot > Settings.', 'plug-chatbot' ) );
        }
        $path  = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
        $query = (string) wp_parse_url( (string) $url, PHP_URL_QUERY );
        if ( 0 !== strpos( $path, '/v1/' ) ) {
            return new WP_Error( 'nafcorp_platform', __( 'This is not available with PluginChatBot AI.', 'plug-chatbot' ) );
        }
        $headers['Authorization']   = 'Bearer ' . $token;
        $headers['X-Plug-ChatBot']  = defined( 'NAFCORP_AI_INTAKE_VERSION' ) ? NAFCORP_AI_INTAKE_VERSION : '';
        $args['headers']            = $headers;
        // A test site that points NAFCORP_PLATFORM_URL at a local copy needs
        // a local address; the real address is always a public https one.
        if ( defined( 'NAFCORP_PLATFORM_URL' ) ) {
            $args['reject_unsafe_urls'] = false;
        }
        $target                     = nafcorp_platform_url() . '/api/wp-platform' . $path . ( '' !== $query ? '?' . $query : '' );
        return wp_remote_request( $target, $args );
    }
}
add_filter( 'pre_http_request', 'nafcorp_platform_route_request', 5, 3 );

/* ------------------------------------------------------------------ connect, status, disconnect */

if ( ! function_exists( 'nafcorp_platform_error_message' ) ) {
    function nafcorp_platform_error_message( $response, $fallback ) {
        if ( is_wp_error( $response ) ) {
            return $fallback;
        }
        $body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $msg  = is_array( $body ) && isset( $body['error']['message'] ) ? (string) $body['error']['message'] : '';
        return '' !== $msg ? sanitize_text_field( $msg ) : $fallback;
    }
}

if ( ! function_exists( 'nafcorp_platform_connect' ) ) {
    /**
     * Registers this site with PluginChatBot. Only on the owner's click.
     *
     * @return true|WP_Error
     */
    function nafcorp_platform_connect() {
        $response = wp_remote_post(
            nafcorp_platform_url() . '/api/wp-platform/register',
            array(
                'timeout' => 15,
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode(
                    array(
                        'site_url'       => home_url( '/' ),
                        'plugin_version' => defined( 'NAFCORP_AI_INTAKE_VERSION' ) ? NAFCORP_AI_INTAKE_VERSION : '',
                    )
                ),
            )
        );
        $body  = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $token = is_array( $body ) && ! empty( $body['ok'] ) ? (string) ( $body['token'] ?? '' ) : '';
        if ( ! preg_match( '/^pcbwp_[A-Za-z0-9_-]{20,80}$/', $token ) ) {
            return new WP_Error( 'nafcorp_platform', nafcorp_platform_error_message( $response, __( 'Could not reach PluginChatBot. Please try again in a minute.', 'plug-chatbot' ) ) );
        }
        update_option(
            'nafcorp_platform',
            array(
                'token'        => nafcorp_encrypt_key( $token ),
                'site_id'      => sanitize_key( (string) ( $body['site_id'] ?? '' ) ),
                'connected_at' => time(),
            ),
            false
        );
        delete_transient( 'nafcorp_platform_status' );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_platform_disconnect' ) ) {
    /**
     * Stops using PluginChatBot AI. PluginChatBot removes this site's
     * knowledge libraries; the token is deleted here either way.
     */
    function nafcorp_platform_disconnect() {
        $token = nafcorp_platform_token();
        if ( '' !== $token ) {
            wp_remote_post(
                nafcorp_platform_url() . '/api/wp-platform/disconnect',
                array(
                    'timeout' => 10,
                    'headers' => array( 'Authorization' => 'Bearer ' . $token ),
                )
            );
        }
        delete_option( 'nafcorp_platform' );
        delete_transient( 'nafcorp_platform_status' );
    }
}

if ( ! function_exists( 'nafcorp_platform_status' ) ) {
    /**
     * Messages used today and this month, kept for 5 minutes.
     *
     * @return array|null { today, dayLimit, month, monthLimit } or null.
     */
    function nafcorp_platform_status() {
        $token = nafcorp_platform_token();
        if ( '' === $token ) {
            return null;
        }
        $cached = get_transient( 'nafcorp_platform_status' );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        $response = wp_remote_get(
            nafcorp_platform_url() . '/api/wp-platform/status',
            array(
                'timeout' => 8,
                'headers' => array( 'Authorization' => 'Bearer ' . $token ),
            )
        );
        $body  = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
        $usage = is_array( $body ) && ! empty( $body['ok'] ) && is_array( $body['usage'] ?? null ) ? $body['usage'] : null;
        if ( null === $usage ) {
            return null;
        }
        $usage = array(
            'today'      => (int) ( $usage['today'] ?? 0 ),
            'dayLimit'   => (int) ( $usage['dayLimit'] ?? 0 ),
            'month'      => (int) ( $usage['month'] ?? 0 ),
            'monthLimit' => (int) ( $usage['monthLimit'] ?? 0 ),
        );
        set_transient( 'nafcorp_platform_status', $usage, 5 * MINUTE_IN_SECONDS );
        return $usage;
    }
}

if ( ! function_exists( 'nafcorp_platform_handle_action' ) ) {
    function nafcorp_platform_handle_action() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nafcorp_platform', 'nafcorp_platform_nonce' );
        $do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $notice = 'platform_off';
        if ( 'connect' === $do ) {
            $result = nafcorp_platform_connect();
            $notice = true === $result ? 'platform_on' : 'platform_error';
            if ( is_wp_error( $result ) ) {
                set_transient( 'nafcorp_platform_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
            }
        } else {
            nafcorp_platform_disconnect();
        }
        wp_safe_redirect( add_query_arg( 'nafcorp_notice', $notice, admin_url( 'admin.php?page=nafcorp-ai-intake-site-settings' ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_platform', 'nafcorp_platform_handle_action' );

if ( ! function_exists( 'nafcorp_platform_meter' ) ) {
    /**
     * One usage bar: "Today 4 of 30".
     */
    function nafcorp_platform_meter( $label, $used, $limit ) {
        $limit = max( 1, (int) $limit );
        $used  = max( 0, (int) $used );
        $pct   = min( 100, (int) round( $used * 100 / $limit ) );
        $tone  = $pct >= 100 ? ' is-full' : ( $pct >= 80 ? ' is-high' : '' );
        ?>
        <div class="nafcorp-ui-meter<?php echo esc_attr( $tone ); ?>">
            <div class="nafcorp-ui-meter-top">
                <span><?php echo esc_html( $label ); ?></span>
                <strong>
                    <?php
                    /* translators: 1: messages used, 2: message limit. */
                    echo esc_html( sprintf( __( '%1$s of %2$s messages', 'plug-chatbot' ), number_format_i18n( $used ), number_format_i18n( $limit ) ) );
                    ?>
                </strong>
            </div>
            <div class="nafcorp-ui-meter-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $limit; ?>" aria-valuenow="<?php echo (int) $used; ?>" aria-label="<?php echo esc_attr( $label ); ?>"><span style="width:<?php echo (int) $pct; ?>%"></span></div>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_platform_render_card' ) ) {
    /**
     * "How your chatbot gets its AI" on the Settings page: PluginChatBot AI
     * (free, no key) or the owner's own key, side by side.
     */
    function nafcorp_platform_render_card() {
        $own       = '' !== nafcorp_get_own_openai_api_key();
        $connected = nafcorp_platform_connected();
        $using     = $own ? 'own' : ( $connected ? 'platform' : '' );
        $error     = get_transient( 'nafcorp_platform_error_' . get_current_user_id() );
        if ( $error ) {
            delete_transient( 'nafcorp_platform_error_' . get_current_user_id() );
        }
        $usage = $connected && ! $own ? nafcorp_platform_status() : null;
        ?>
        <div class="nafcorp-ui-card nafcorp-ui-platform">
            <?php nafcorp_app_card_head( 'sparkles', __( 'How your chatbot gets its AI', 'plug-chatbot' ), __( 'Pick one. You can switch any time.', 'plug-chatbot' ), '', '', 'green' ); ?>
            <?php if ( $error ) : ?>
                <p class="nafcorp-ui-warn"><?php echo esc_html( (string) $error ); ?></p>
            <?php endif; ?>
            <?php if ( '' === $using ) : ?>
                <p class="nafcorp-ui-platform-alert"><?php esc_html_e( 'Your chatbot cannot answer yet. Choose one of the options below.', 'plug-chatbot' ); ?></p>
            <?php endif; ?>

            <div class="nafcorp-ui-platform-options">
                <div class="nafcorp-ui-platform-option<?php echo 'platform' === $using ? ' is-active' : ''; ?>">
                    <div class="nafcorp-ui-platform-option-head">
                        <strong><?php esc_html_e( 'PluginChatBot AI', 'plug-chatbot' ); ?></strong>
                        <?php if ( 'platform' === $using ) : ?>
                            <span class="nafcorp-ui-pill is-good"><?php esc_html_e( 'In use', 'plug-chatbot' ); ?></span>
                        <?php else : ?>
                            <span class="nafcorp-ui-pill is-free"><?php esc_html_e( 'Free', 'plug-chatbot' ); ?></span>
                        <?php endif; ?>
                    </div>
                    <ul class="nafcorp-ui-platform-points">
                        <li><?php esc_html_e( 'No OpenAI account or key needed', 'plug-chatbot' ); ?></li>
                        <li><?php esc_html_e( 'Ready in one click', 'plug-chatbot' ); ?></li>
                        <li><?php esc_html_e( 'A daily and monthly message limit', 'plug-chatbot' ); ?></li>
                    </ul>
                    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                        <input type="hidden" name="action" value="nafcorp_platform">
                        <?php wp_nonce_field( 'nafcorp_platform', 'nafcorp_platform_nonce' ); ?>
                        <?php if ( $connected ) : ?>
                            <input type="hidden" name="do" value="disconnect">
                            <button type="submit" class="nafcorp-ui-btn is-quiet"><?php esc_html_e( 'Turn off', 'plug-chatbot' ); ?></button>
                        <?php else : ?>
                            <input type="hidden" name="do" value="connect">
                            <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Use PluginChatBot AI', 'plug-chatbot' ); ?></button>
                        <?php endif; ?>
                    </form>
                    <?php if ( $connected && $own ) : ?>
                        <p class="nafcorp-ui-help"><?php esc_html_e( 'On, but your own key is used first. Remove your key to use this.', 'plug-chatbot' ); ?></p>
                    <?php endif; ?>
                </div>

                <div class="nafcorp-ui-platform-option<?php echo 'own' === $using ? ' is-active' : ''; ?>">
                    <div class="nafcorp-ui-platform-option-head">
                        <strong><?php esc_html_e( 'Your own OpenAI key', 'plug-chatbot' ); ?></strong>
                        <?php if ( 'own' === $using ) : ?>
                            <span class="nafcorp-ui-pill is-good"><?php esc_html_e( 'In use', 'plug-chatbot' ); ?></span>
                        <?php else : ?>
                            <span class="nafcorp-ui-pill"><?php esc_html_e( 'No limit', 'plug-chatbot' ); ?></span>
                        <?php endif; ?>
                    </div>
                    <ul class="nafcorp-ui-platform-points">
                        <li><?php esc_html_e( 'No message limit', 'plug-chatbot' ); ?></li>
                        <li><?php esc_html_e( 'You pay OpenAI directly', 'plug-chatbot' ); ?></li>
                        <li><?php esc_html_e( 'Always used first when saved', 'plug-chatbot' ); ?></li>
                    </ul>
                    <a class="nafcorp-ui-btn<?php echo 'own' === $using ? ' is-quiet' : ''; ?>" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'keys' ) ) . '#nafcorp-s-openai_api_key' ); ?>"><?php echo 'own' === $using ? esc_html__( 'Change key', 'plug-chatbot' ) : esc_html__( 'Add your key', 'plug-chatbot' ); ?></a>
                </div>
            </div>

            <?php if ( is_array( $usage ) ) : ?>
                <div class="nafcorp-ui-platform-usage">
                    <?php
                    nafcorp_platform_meter( __( 'Today', 'plug-chatbot' ), $usage['today'], $usage['dayLimit'] );
                    nafcorp_platform_meter( __( 'This month', 'plug-chatbot' ), $usage['month'], $usage['monthLimit'] );
                    ?>
                    <p class="nafcorp-ui-help"><?php esc_html_e( 'Updates every few minutes. When the limit is reached, the chatbot stops answering until the next day or month, unless you add your own key.', 'plug-chatbot' ); ?></p>
                </div>
            <?php endif; ?>

            <p class="nafcorp-ui-platform-note">
                <?php esc_html_e( 'With PluginChatBot AI, the messages, instructions and knowledge files your chatbot uses are sent to PluginChatBot and OpenAI to write replies. Chats, leads and settings stay in WordPress.', 'plug-chatbot' ); ?>
                <a href="https://pluginchatbot.com/legal/privacy-policy/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy', 'plug-chatbot' ); ?></a> ·
                <a href="https://pluginchatbot.com/legal/terms-of-service/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'plug-chatbot' ); ?></a>
            </p>
        </div>
        <?php
    }
}
