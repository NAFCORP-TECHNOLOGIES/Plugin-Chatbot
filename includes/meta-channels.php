<?php
/**
 * WhatsApp, Messenger and Instagram: the chatbot answers messages sent to
 * the business on these apps, and the team can reply from Conversations.
 *
 * The business uses its own Meta app and pastes its own keys. Nothing goes
 * through PluginChatBot: Meta sends each message to this site's webhook
 * (/wp-json/plug-chatbot/v1/meta), and this site replies through
 * graph.facebook.com directly.
 *
 * Messages are saved first and answered right after (in the background), so
 * Meta gets its "200 OK" at once and never sends the same message twice.
 * The reply uses the same chat code as the website widget: the same AI
 * Builder settings, knowledge, guardrails and limits.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_META_GRAPH' ) ) {
    define( 'NAFCORP_META_GRAPH', 'https://graph.facebook.com/v27.0' );
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_meta_channels' ) ) {
    /**
     * Channel key => label.
     *
     * @return array<string, string>
     */
    function nafcorp_meta_channels() {
        return array(
            'whatsapp'  => __( 'WhatsApp', 'plug-chatbot' ),
            'messenger' => __( 'Messenger', 'plug-chatbot' ),
            'instagram' => __( 'Instagram', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_channel_label' ) ) {
    /**
     * A conversation's channel, for people.
     *
     * @param string $channel website | whatsapp | messenger | instagram.
     * @return string
     */
    function nafcorp_channel_label( $channel ) {
        $all = nafcorp_meta_channels();
        return $all[ (string) $channel ] ?? __( 'Website', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_continue_links' ) ) {
    /**
     * "Continue on WhatsApp / Messenger / Instagram" links for the widget:
     * only channels the business ticked in the AI Builder and connected on
     * the Integrations page.
     *
     * @param array $settings Chatbot settings.
     * @return array<int, array{channel: string, label: string, url: string}>
     */
    function nafcorp_continue_links( $settings ) {
        $chosen = array_intersect( array_keys( nafcorp_meta_channels() ), (array) nafcorp_setting( $settings, 'continue_channels' ) );
        if ( ! $chosen ) {
            return array();
        }
        $meta  = nafcorp_meta_settings();
        $links = array();
        foreach ( $chosen as $channel ) {
            if ( ! nafcorp_meta_connected( $channel ) ) {
                continue;
            }
            $url = '';
            if ( 'whatsapp' === $channel ) {
                $digits = preg_replace( '/\D/', '', (string) $meta['wa']['number'] );
                if ( strlen( $digits ) >= 6 && strlen( $digits ) <= 20 ) {
                    $url = 'https://wa.me/' . $digits . '?text=' . rawurlencode( __( 'Hi! I was chatting on your website.', 'plug-chatbot' ) );
                }
            } elseif ( 'messenger' === $channel ) {
                $page = preg_replace( '/\D/', '', (string) $meta['fb']['page_id'] );
                $url  = '' !== $page ? 'https://m.me/' . $page : '';
            } else {
                $name = (string) $meta['fb']['ig_name'];
                $url  = preg_match( '/^[A-Za-z0-9._]{1,30}$/', $name ) ? 'https://ig.me/m/' . $name : '';
            }
            if ( '' !== $url ) {
                $links[] = array(
                    'channel' => $channel,
                    /* translators: %s: WhatsApp, Messenger or Instagram. */
                    'label'   => sprintf( __( 'Continue on %s', 'plug-chatbot' ), nafcorp_channel_label( $channel ) ),
                    'url'     => $url,
                );
            }
        }
        return $links;
    }
}

if ( ! function_exists( 'nafcorp_meta_settings' ) ) {
    /**
     * Saved settings with defaults. Keys and secrets stay encrypted here.
     *
     * @return array{verify_token: string, wa: array, fb: array}
     */
    function nafcorp_meta_settings() {
        $saved = get_option( 'nafcorp_meta', array() );
        $saved = is_array( $saved ) ? $saved : array();
        return array(
            'verify_token' => (string) ( $saved['verify_token'] ?? '' ),
            'wa'           => array_merge(
                array(
                    'phone_id'     => '',
                    'waba_id'      => '',
                    'token'        => '',
                    'secret'       => '',
                    'number'       => '',
                    'name'         => '',
                    'connected_at' => '',
                    'ai'           => true,
                    'problem'      => '',
                    'last_in'      => '',
                ),
                isset( $saved['wa'] ) && is_array( $saved['wa'] ) ? $saved['wa'] : array()
            ),
            'fb'           => array_merge(
                array(
                    'page_id'      => '',
                    'page_name'    => '',
                    'token'        => '',
                    'secret'       => '',
                    'ig_id'        => '',
                    'ig_name'      => '',
                    'instagram'    => true,
                    'connected_at' => '',
                    'ai'           => true,
                    'problem'      => '',
                    'last_in'      => '',
                ),
                isset( $saved['fb'] ) && is_array( $saved['fb'] ) ? $saved['fb'] : array()
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_meta_save' ) ) {
    /**
     * Change one part of the settings.
     *
     * @param string $part    wa | fb | verify_token.
     * @param mixed  $changes Keys to change (or the new value for verify_token).
     */
    function nafcorp_meta_save( $part, $changes ) {
        $all = nafcorp_meta_settings();
        if ( 'verify_token' === $part ) {
            $all['verify_token'] = (string) $changes;
        } elseif ( isset( $all[ $part ] ) ) {
            $all[ $part ] = array_merge( $all[ $part ], (array) $changes );
        }
        update_option( 'nafcorp_meta', $all, false );
    }
}

if ( ! function_exists( 'nafcorp_meta_verify_token' ) ) {
    /**
     * The verify token the business pastes in Meta (made once).
     *
     * @return string
     */
    function nafcorp_meta_verify_token() {
        $token = nafcorp_meta_settings()['verify_token'];
        if ( '' === $token ) {
            $token = 'pcb_' . wp_generate_password( 28, false, false );
            nafcorp_meta_save( 'verify_token', $token );
        }
        return $token;
    }
}

if ( ! function_exists( 'nafcorp_meta_webhook_url' ) ) {
    function nafcorp_meta_webhook_url() {
        return rest_url( 'plug-chatbot/v1/meta' );
    }
}

if ( ! function_exists( 'nafcorp_meta_part' ) ) {
    /**
     * The settings part a channel uses.
     *
     * @param string $channel whatsapp | messenger | instagram.
     * @return string wa | fb
     */
    function nafcorp_meta_part( $channel ) {
        return 'whatsapp' === $channel ? 'wa' : 'fb';
    }
}

if ( ! function_exists( 'nafcorp_meta_token' ) ) {
    /**
     * Decrypted access token for a channel, or ''.
     *
     * @param string $channel whatsapp | messenger | instagram.
     * @return string
     */
    function nafcorp_meta_token( $channel ) {
        $part = nafcorp_meta_settings()[ nafcorp_meta_part( $channel ) ];
        return '' !== $part['token'] ? (string) nafcorp_decrypt_key( $part['token'] ) : '';
    }
}

if ( ! function_exists( 'nafcorp_meta_connected' ) ) {
    /**
     * Whether a channel is set up (Instagram needs a linked account and its
     * switch on).
     *
     * @param string $channel whatsapp | messenger | instagram.
     * @return bool
     */
    function nafcorp_meta_connected( $channel ) {
        $settings = nafcorp_meta_settings();
        if ( 'whatsapp' === $channel ) {
            return '' !== $settings['wa']['token'] && '' !== $settings['wa']['phone_id'];
        }
        if ( '' === $settings['fb']['token'] || '' === $settings['fb']['page_id'] ) {
            return false;
        }
        return 'instagram' === $channel ? ( '' !== $settings['fb']['ig_id'] && ! empty( $settings['fb']['instagram'] ) ) : true;
    }
}

/* ------------------------------------------------------------------ requests */

if ( ! function_exists( 'nafcorp_meta_request' ) ) {
    /**
     * One Graph API call.
     *
     * @param string     $method GET | POST | DELETE.
     * @param string     $path   Path after the version, starting with /.
     * @param array|null $body   JSON body.
     * @param string     $token  Access token.
     * @return array{code: int, body: array}|WP_Error
     */
    function nafcorp_meta_request( $method, $path, $body, $token ) {
        if ( '' === (string) $token ) {
            return new WP_Error( 'nafcorp_meta_no_key', __( 'This channel is not connected.', 'plug-chatbot' ) );
        }
        $args = array(
            'method'  => $method,
            'timeout' => 15,
            'headers' => array(
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ),
        );
        if ( null !== $body ) {
            $args['body'] = wp_json_encode( $body );
        }
        $response = wp_remote_request( NAFCORP_META_GRAPH . $path, $args );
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

if ( ! function_exists( 'nafcorp_meta_error_code' ) ) {
    /**
     * Meta's error code from a failed call (190 = bad token), or 0.
     *
     * @param array|WP_Error $res Result of nafcorp_meta_request().
     * @return int
     */
    function nafcorp_meta_error_code( $res ) {
        return is_array( $res ) ? (int) ( $res['body']['error']['code'] ?? 0 ) : 0;
    }
}

if ( ! function_exists( 'nafcorp_meta_error_text' ) ) {
    /**
     * A short error for the business, from a failed call.
     *
     * @param array|WP_Error $res Result of nafcorp_meta_request().
     * @return string
     */
    function nafcorp_meta_error_text( $res ) {
        if ( is_wp_error( $res ) ) {
            return nafcorp_truncate_text( __( 'Could not reach Meta: ', 'plug-chatbot' ) . $res->get_error_message(), 180 );
        }
        $error = isset( $res['body']['error'] ) && is_array( $res['body']['error'] ) ? $res['body']['error'] : array();
        $code  = (int) ( $error['code'] ?? 0 );
        $sub   = (int) ( $error['error_subcode'] ?? 0 );
        if ( 131047 === $code || ( 10 === $code && 2018278 === $sub ) || 2534022 === $sub ) {
            return __( 'More than 24 hours passed since the customer\'s last message, so Meta does not allow a normal reply. You can reply again after they send you a new message.', 'plug-chatbot' );
        }
        if ( 190 === $code ) {
            return __( 'Meta did not accept the access token. It was deleted, changed or expired.', 'plug-chatbot' );
        }
        if ( 551 === $code || 2018108 === $sub ) {
            return __( 'This person cannot get messages from you right now.', 'plug-chatbot' );
        }
        $message = sanitize_text_field( (string) ( $error['message'] ?? '' ) );
        /* translators: 1: HTTP status code, 2: message from Meta. */
        return nafcorp_truncate_text( sprintf( __( 'Meta answered %1$d. %2$s', 'plug-chatbot' ), (int) $res['code'], $message ), 180 );
    }
}

if ( ! function_exists( 'nafcorp_meta_ok' ) ) {
    function nafcorp_meta_ok( $res ) {
        return is_array( $res ) && $res['code'] >= 200 && $res['code'] < 300;
    }
}

/* ------------------------------------------------------------------ connect */

if ( ! function_exists( 'nafcorp_meta_clean_secret' ) ) {
    /**
     * Keys and secrets are letters and digits (some with _ - . | :).
     *
     * @param string $value As typed.
     * @return string
     */
    function nafcorp_meta_clean_secret( $value ) {
        $value = trim( preg_replace( '/\s+/', '', (string) $value ) );
        return strlen( $value ) <= 1000 && preg_match( '/^[A-Za-z0-9_\-\.\|:]*$/', $value ) ? $value : '';
    }
}

if ( ! function_exists( 'nafcorp_meta_keep_or_new' ) ) {
    /**
     * A new value encrypted, or the saved one when the field was left empty.
     *
     * @return string|WP_Error Encrypted value.
     */
    function nafcorp_meta_keep_or_new( $typed, $saved ) {
        if ( '' === $typed ) {
            return (string) $saved;
        }
        $encrypted = nafcorp_encrypt_key( $typed );
        return '' !== $encrypted ? $encrypted : new WP_Error( 'encrypt', __( 'The key could not be saved safely on this server (OpenSSL is missing).', 'plug-chatbot' ) );
    }
}

if ( ! function_exists( 'nafcorp_meta_connect_whatsapp' ) ) {
    /**
     * Check and save the WhatsApp details. An empty token or secret keeps the
     * saved one (for "Change details").
     *
     * @param array $in phone_id, waba_id, token, secret.
     * @return true|WP_Error
     */
    function nafcorp_meta_connect_whatsapp( array $in ) {
        $was      = nafcorp_meta_settings()['wa'];
        $phone_id = preg_replace( '/\D/', '', (string) ( $in['phone_id'] ?? '' ) );
        $waba_id  = preg_replace( '/\D/', '', (string) ( $in['waba_id'] ?? '' ) );
        $token    = nafcorp_meta_clean_secret( $in['token'] ?? '' );
        $secret   = nafcorp_meta_clean_secret( $in['secret'] ?? '' );
        $token    = '' !== $token ? $token : ( '' !== $was['token'] ? (string) nafcorp_decrypt_key( $was['token'] ) : '' );

        if ( '' === $phone_id || '' === $waba_id || '' === $token || ( '' === $secret && '' === $was['secret'] ) ) {
            return new WP_Error( 'empty', __( 'Fill in all four fields.', 'plug-chatbot' ) );
        }

        $check = nafcorp_meta_request( 'GET', '/' . $phone_id . '?fields=display_phone_number,verified_name', null, $token );
        if ( is_wp_error( $check ) ) {
            return new WP_Error( 'network', nafcorp_meta_error_text( $check ) );
        }
        if ( 190 === nafcorp_meta_error_code( $check ) || 401 === $check['code'] ) {
            return new WP_Error( 'token', __( 'Meta did not accept this access token. Copy it again and paste the whole token.', 'plug-chatbot' ) );
        }
        if ( ! nafcorp_meta_ok( $check ) || empty( $check['body']['display_phone_number'] ) ) {
            return new WP_Error( 'phone', __( 'Meta did not find this phone number ID for this token. Check the Phone number ID on the WhatsApp API Setup page.', 'plug-chatbot' ) );
        }

        // Send this number's messages to the app (and so to this site).
        $sub = nafcorp_meta_request( 'POST', '/' . $waba_id . '/subscribed_apps', null, $token );
        if ( ! nafcorp_meta_ok( $sub ) ) {
            return new WP_Error( 'waba', __( 'Meta did not let this token connect the WhatsApp Business Account. Check the account ID, and give the token the whatsapp_business_management permission.', 'plug-chatbot' ) );
        }

        $enc_token  = nafcorp_meta_keep_or_new( $token, $was['token'] );
        $enc_secret = nafcorp_meta_keep_or_new( $secret, $was['secret'] );
        if ( is_wp_error( $enc_token ) || is_wp_error( $enc_secret ) ) {
            return is_wp_error( $enc_token ) ? $enc_token : $enc_secret;
        }

        nafcorp_meta_save(
            'wa',
            array(
                'phone_id'     => $phone_id,
                'waba_id'      => $waba_id,
                'token'        => $enc_token,
                'secret'       => $enc_secret,
                'number'       => sanitize_text_field( (string) $check['body']['display_phone_number'] ),
                'name'         => sanitize_text_field( (string) ( $check['body']['verified_name'] ?? '' ) ),
                'connected_at' => $was['phone_id'] === $phone_id && '' !== $was['connected_at'] ? $was['connected_at'] : nafcorp_now(),
                'problem'      => '',
            )
        );
        nafcorp_meta_verify_token();
        return true;
    }
}

if ( ! function_exists( 'nafcorp_meta_connect_messenger' ) ) {
    /**
     * Check and save the Facebook Page details (Messenger, and Instagram
     * through the Page). An empty token or secret keeps the saved one.
     *
     * @param array $in token, secret.
     * @return true|WP_Error
     */
    function nafcorp_meta_connect_messenger( array $in ) {
        $was    = nafcorp_meta_settings()['fb'];
        $token  = nafcorp_meta_clean_secret( $in['token'] ?? '' );
        $secret = nafcorp_meta_clean_secret( $in['secret'] ?? '' );
        $token  = '' !== $token ? $token : ( '' !== $was['token'] ? (string) nafcorp_decrypt_key( $was['token'] ) : '' );

        if ( '' === $token || ( '' === $secret && '' === $was['secret'] ) ) {
            return new WP_Error( 'empty', __( 'Paste the Page access token and the App secret.', 'plug-chatbot' ) );
        }

        // A Page token answers /me with the Page (Pages have a category).
        $me = nafcorp_meta_request( 'GET', '/me?fields=id,name,category', null, $token );
        if ( is_wp_error( $me ) ) {
            return new WP_Error( 'network', nafcorp_meta_error_text( $me ) );
        }
        if ( 190 === nafcorp_meta_error_code( $me ) || 401 === $me['code'] ) {
            return new WP_Error( 'token', __( 'Meta did not accept this access token. Copy it again and paste the whole token.', 'plug-chatbot' ) );
        }
        $page_id = preg_replace( '/\D/', '', (string) ( $me['body']['id'] ?? '' ) );
        if ( ! nafcorp_meta_ok( $me ) || '' === $page_id || empty( $me['body']['category'] ) ) {
            return new WP_Error( 'page', __( 'This is not a Page access token. In Meta, make the token for your Facebook Page (not for your own profile).', 'plug-chatbot' ) );
        }

        // Send the Page's messages to the app (and so to this site).
        $sub = nafcorp_meta_request( 'POST', '/' . $page_id . '/subscribed_apps', array( 'subscribed_fields' => array( 'messages', 'messaging_postbacks' ) ), $token );
        if ( ! nafcorp_meta_ok( $sub ) ) {
            return new WP_Error( 'subscribe', __( 'Meta did not let this token turn on messages for the Page. Give it the pages_messaging and pages_manage_metadata permissions.', 'plug-chatbot' ) );
        }

        // The Instagram professional account linked to the Page, if any.
        $ig_id   = '';
        $ig_name = '';
        $ig      = nafcorp_meta_request( 'GET', '/' . $page_id . '?fields=instagram_business_account{id,username}', null, $token );
        if ( nafcorp_meta_ok( $ig ) && ! empty( $ig['body']['instagram_business_account']['id'] ) ) {
            $ig_id   = preg_replace( '/\D/', '', (string) $ig['body']['instagram_business_account']['id'] );
            $ig_name = sanitize_text_field( (string) ( $ig['body']['instagram_business_account']['username'] ?? '' ) );
        }

        $enc_token  = nafcorp_meta_keep_or_new( $token, $was['token'] );
        $enc_secret = nafcorp_meta_keep_or_new( $secret, $was['secret'] );
        if ( is_wp_error( $enc_token ) || is_wp_error( $enc_secret ) ) {
            return is_wp_error( $enc_token ) ? $enc_token : $enc_secret;
        }

        nafcorp_meta_save(
            'fb',
            array(
                'page_id'      => $page_id,
                'page_name'    => sanitize_text_field( (string) ( $me['body']['name'] ?? '' ) ),
                'token'        => $enc_token,
                'secret'       => $enc_secret,
                'ig_id'        => $ig_id,
                'ig_name'      => $ig_name,
                'connected_at' => $was['page_id'] === $page_id && '' !== $was['connected_at'] ? $was['connected_at'] : nafcorp_now(),
                'problem'      => '',
            )
        );
        nafcorp_meta_verify_token();
        return true;
    }
}

if ( ! function_exists( 'nafcorp_meta_disconnect' ) ) {
    /**
     * Delete a channel's keys. Its conversations stay.
     *
     * @param string $part wa | fb.
     */
    function nafcorp_meta_disconnect( $part ) {
        $all = get_option( 'nafcorp_meta', array() );
        $all = is_array( $all ) ? $all : array();
        unset( $all[ $part ] );
        update_option( 'nafcorp_meta', $all, false );
    }
}

/* ------------------------------------------------------------------ webhook */

add_action(
    'rest_api_init',
    static function () {
        register_rest_route(
            'plug-chatbot/v1',
            '/meta',
            array(
                array(
                    'methods'             => 'GET',
                    'callback'            => 'nafcorp_meta_webhook_verify',
                    // Public: Meta calls it. The verify token is checked inside.
                    'permission_callback' => '__return_true',
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => 'nafcorp_meta_webhook_receive',
                    // Public: Meta calls it. Every request must carry Meta's
                    // signature made with the business's App secret.
                    'permission_callback' => '__return_true',
                ),
            )
        );
        register_rest_route(
            'plug-chatbot/v1',
            '/meta/run',
            array(
                'methods'             => 'POST',
                'callback'            => 'nafcorp_meta_run_request',
                // Only this site calls it, with a key made from its own salts.
                'permission_callback' => static function ( $request ) {
                    return hash_equals( nafcorp_meta_run_key(), (string) $request->get_param( 'key' ) );
                },
            )
        );
    }
);

if ( ! function_exists( 'nafcorp_meta_webhook_verify' ) ) {
    /**
     * Meta checks the webhook once when it is added: echo its challenge if
     * the verify token matches.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    function nafcorp_meta_webhook_verify( $request ) {
        $mode      = sanitize_key( (string) $request->get_param( 'hub_mode' ) );
        $token     = sanitize_text_field( (string) $request->get_param( 'hub_verify_token' ) );
        $challenge = sanitize_text_field( (string) $request->get_param( 'hub_challenge' ) );
        $saved     = nafcorp_meta_settings()['verify_token'];

        if ( 'subscribe' !== $mode || '' === $saved || ! hash_equals( $saved, $token ) || ! preg_match( '/^[A-Za-z0-9_\-]{1,200}$/', $challenge ) ) {
            return new WP_REST_Response( array( 'error' => 'forbidden' ), 403 );
        }
        $response = new WP_REST_Response( $challenge, 200 );
        $response->header( 'Content-Type', 'text/plain; charset=utf-8' );
        $response->header( 'X-Nafcorp-Raw', '1' );
        return $response;
    }
}

add_filter(
    'rest_pre_serve_request',
    static function ( $served, $result ) {
        // Meta wants the challenge as plain text, not as a JSON string.
        if ( $served || ! ( $result instanceof WP_REST_Response ) ) {
            return $served;
        }
        $headers = $result->get_headers();
        if ( empty( $headers['X-Nafcorp-Raw'] ) || ! is_string( $result->get_data() ) ) {
            return $served;
        }
        echo esc_html( $result->get_data() );
        return true;
    },
    10,
    2
);

if ( ! function_exists( 'nafcorp_meta_signature_ok' ) ) {
    /**
     * Whether the request was signed by Meta with one of the saved App secrets.
     *
     * @param string $raw    Request body as sent.
     * @param string $header X-Hub-Signature-256 header.
     * @return bool
     */
    function nafcorp_meta_signature_ok( $raw, $header ) {
        $header = trim( (string) $header );
        if ( 0 !== strpos( $header, 'sha256=' ) ) {
            return false;
        }
        $settings = nafcorp_meta_settings();
        foreach ( array( 'wa', 'fb' ) as $part ) {
            if ( '' === $settings[ $part ]['secret'] ) {
                continue;
            }
            $secret = (string) nafcorp_decrypt_key( $settings[ $part ]['secret'] );
            if ( '' !== $secret && hash_equals( 'sha256=' . hash_hmac( 'sha256', (string) $raw, $secret ), $header ) ) {
                return true;
            }
        }
        return false;
    }
}

if ( ! function_exists( 'nafcorp_meta_parse' ) ) {
    /**
     * The customer messages in one webhook call, for the connected channels.
     * Echoes of the business's own replies, read receipts and delivery
     * updates are skipped. At most 50.
     *
     * @param array $data Decoded body.
     * @return array<int, array{channel: string, contact: string, name: string, body: string, kind: string, external_id: string}>
     */
    function nafcorp_meta_parse( $data ) {
        $out      = array();
        $settings = nafcorp_meta_settings();
        $object   = (string) ( $data['object'] ?? '' );
        $entries  = isset( $data['entry'] ) && is_array( $data['entry'] ) ? array_slice( $data['entry'], 0, 50 ) : array();

        $add = static function ( $channel, $contact, $name, $body, $kind, $external_id ) use ( &$out ) {
            $contact     = preg_replace( '/[^0-9A-Za-z_\-]/', '', (string) $contact );
            $external_id = substr( preg_replace( '/[^0-9A-Za-z_\-\.=:+\/]/', '', (string) $external_id ), 0, 191 );
            if ( '' === $contact || '' === $external_id || count( $out ) >= 50 ) {
                return;
            }
            $out[] = array(
                'channel'     => $channel,
                'contact'     => substr( $contact, 0, 64 ),
                'name'        => nafcorp_truncate_text( sanitize_text_field( (string) $name ), 191 ),
                'body'        => nafcorp_truncate_text( sanitize_textarea_field( (string) $body ), 5000 ),
                'kind'        => $kind,
                'external_id' => $external_id,
            );
        };

        if ( 'whatsapp_business_account' === $object && nafcorp_meta_connected( 'whatsapp' ) ) {
            foreach ( $entries as $entry ) {
                foreach ( (array) ( $entry['changes'] ?? array() ) as $change ) {
                    $value = is_array( $change ) && 'messages' === ( $change['field'] ?? '' ) && isset( $change['value'] ) && is_array( $change['value'] ) ? $change['value'] : array();
                    if ( (string) ( $value['metadata']['phone_number_id'] ?? '' ) !== $settings['wa']['phone_id'] ) {
                        continue;
                    }
                    $names = array();
                    foreach ( (array) ( $value['contacts'] ?? array() ) as $contact ) {
                        if ( is_array( $contact ) && isset( $contact['wa_id'] ) ) {
                            $names[ (string) $contact['wa_id'] ] = (string) ( $contact['profile']['name'] ?? '' );
                        }
                    }
                    foreach ( (array) ( $value['messages'] ?? array() ) as $message ) {
                        if ( ! is_array( $message ) ) {
                            continue;
                        }
                        $type = (string) ( $message['type'] ?? '' );
                        $text = '';
                        if ( 'text' === $type ) {
                            $text = (string) ( $message['text']['body'] ?? '' );
                        } elseif ( 'button' === $type ) {
                            $text = (string) ( $message['button']['text'] ?? '' );
                        } elseif ( 'interactive' === $type ) {
                            $text = (string) ( $message['interactive']['button_reply']['title'] ?? ( $message['interactive']['list_reply']['title'] ?? '' ) );
                        }
                        $from = (string) ( $message['from'] ?? '' );
                        $add( 'whatsapp', $from, $names[ $from ] ?? '', $text, '' !== trim( $text ) ? 'text' : 'other', (string) ( $message['id'] ?? '' ) );
                    }
                }
            }
        }

        if ( in_array( $object, array( 'page', 'instagram' ), true ) ) {
            $channel = 'page' === $object ? 'messenger' : 'instagram';
            $own_id  = 'page' === $object ? $settings['fb']['page_id'] : $settings['fb']['ig_id'];
            if ( ! nafcorp_meta_connected( $channel ) ) {
                return $out;
            }
            foreach ( $entries as $entry ) {
                foreach ( (array) ( $entry['messaging'] ?? array() ) as $event ) {
                    if ( ! is_array( $event ) || (string) ( $event['recipient']['id'] ?? '' ) !== $own_id ) {
                        continue;
                    }
                    $sender = (string) ( $event['sender']['id'] ?? '' );
                    if ( isset( $event['message'] ) && is_array( $event['message'] ) ) {
                        $message = $event['message'];
                        if ( ! empty( $message['is_echo'] ) || ! empty( $message['is_deleted'] ) ) {
                            continue;
                        }
                        $text = (string) ( $message['text'] ?? '' );
                        $add( $channel, $sender, '', $text, '' !== trim( $text ) ? 'text' : 'other', (string) ( $message['mid'] ?? '' ) );
                    } elseif ( isset( $event['postback'] ) && is_array( $event['postback'] ) ) {
                        $text = (string) ( $event['postback']['title'] ?? '' );
                        $mid  = (string) ( $event['postback']['mid'] ?? ( 'pb' . $sender . (string) ( $event['timestamp'] ?? '' ) ) );
                        $add( $channel, $sender, '', $text, '' !== trim( $text ) ? 'text' : 'other', $mid );
                    }
                }
            }
        }

        return $out;
    }
}

if ( ! function_exists( 'nafcorp_meta_webhook_receive' ) ) {
    /**
     * Meta sends a message: check the signature, save it, answer 200 at once
     * and reply right after.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    function nafcorp_meta_webhook_receive( $request ) {
        global $wpdb;
        $raw = (string) $request->get_body();
        if ( strlen( $raw ) > 1048576 ) {
            return new WP_REST_Response( array( 'error' => 'too_large' ), 413 );
        }
        if ( ! nafcorp_meta_signature_ok( $raw, (string) $request->get_header( 'x_hub_signature_256' ) ) ) {
            return new WP_REST_Response( array( 'error' => 'bad_signature' ), 403 );
        }
        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) ) {
            return new WP_REST_Response( array( 'ok' => true ), 200 );
        }

        if ( function_exists( 'nafcorp_channel_out_statuses' ) ) {
            nafcorp_channel_out_statuses( $data );
        }

        $now   = nafcorp_now();
        $added = 0;
        $seen  = array();
        foreach ( nafcorp_meta_parse( $data ) as $item ) {
            // The unique key (channel, external_id) drops a message Meta sends twice.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $added += (int) $wpdb->query(
                $wpdb->prepare(
                    'INSERT IGNORE INTO %i (channel, contact, name, body, kind, external_id, status, created_at) VALUES (%s, %s, %s, %s, %s, %s, %s, %s)',
                    nafcorp_table( 'channel_queue' ),
                    $item['channel'],
                    $item['contact'],
                    $item['name'],
                    $item['body'],
                    $item['kind'],
                    $item['external_id'],
                    'queued',
                    $now
                )
            );
            $seen[ nafcorp_meta_part( $item['channel'] ) ] = true;
        }
        foreach ( array_keys( $seen ) as $part ) {
            nafcorp_meta_save( $part, array( 'last_in' => $now ) );
        }

        if ( $added > 0 ) {
            // WP-Cron is the back-up if the quick start below does not run.
            nafcorp_meta_schedule( 30 );
            // Reply after Meta has its answer: on the same request when the
            // server allows it, else in a background request to this site.
            if ( function_exists( 'fastcgi_finish_request' ) ) {
                add_action( 'shutdown', 'nafcorp_meta_run_after_response', 1 );
            } else {
                nafcorp_meta_kick();
            }
        }
        return new WP_REST_Response( array( 'ok' => true ), 200 );
    }
}

if ( ! function_exists( 'nafcorp_meta_run_key' ) ) {
    /**
     * Key for the site's own "answer now" request.
     *
     * @return string
     */
    function nafcorp_meta_run_key() {
        return wp_hash( 'nafcorp_meta_run' );
    }
}

if ( ! function_exists( 'nafcorp_meta_kick' ) ) {
    /**
     * Start answering in a background request to this site (does not wait).
     */
    function nafcorp_meta_kick() {
        wp_remote_post(
            rest_url( 'plug-chatbot/v1/meta/run' ),
            array(
                'timeout'   => 0.01,
                'blocking'  => false,
                'body'      => array( 'key' => nafcorp_meta_run_key() ),
                'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter, used the same way by spawn_cron().
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_meta_run_request' ) ) {
    function nafcorp_meta_run_request() {
        ignore_user_abort( true );
        nafcorp_meta_run();
        return new WP_REST_Response( array( 'ok' => true ), 200 );
    }
}

if ( ! function_exists( 'nafcorp_meta_run_after_response' ) ) {
    function nafcorp_meta_run_after_response() {
        fastcgi_finish_request();
        nafcorp_meta_run();
    }
}

/* ------------------------------------------------------------------ queue */

if ( ! function_exists( 'nafcorp_meta_schedule' ) ) {
    function nafcorp_meta_schedule( $delay = 5 ) {
        if ( ! wp_next_scheduled( 'nafcorp_meta_process' ) ) {
            wp_schedule_single_event( time() + max( 0, (int) $delay ), 'nafcorp_meta_process' );
        }
    }
}
add_action( 'nafcorp_meta_process', 'nafcorp_meta_run' );

if ( ! function_exists( 'nafcorp_meta_run' ) ) {
    /**
     * Answer waiting messages, oldest first, up to 10 per run (40 seconds at
     * most). Finished rows keep only their ID for 7 days (to drop repeats).
     */
    function nafcorp_meta_run() {
        global $wpdb;
        if ( get_transient( 'nafcorp_meta_running' ) ) {
            return;
        }
        set_transient( 'nafcorp_meta_running', 1, 2 * MINUTE_IN_SECONDS );
        $table   = nafcorp_table( 'channel_queue' );
        $started = microtime( true );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id ASC LIMIT 10', $table, 'queued' ), ARRAY_A );
        while ( $rows ) {
            $row = array_shift( $rows );
            if ( microtime( true ) - $started > 40 ) {
                break;
            }
            // Count the try before answering, so a message whose answer never
            // finishes (time-out, crash) is not picked again for ever.
            $tries = (int) $row['attempts'] + 1;
            if ( $tries > 3 ) {
                $error = __( 'Stopped after 3 tries: the answer did not finish.', 'plug-chatbot' );
            } else {
                $wpdb->update( $table, array( 'attempts' => $tries ), array( 'id' => (int) $row['id'] ), array( '%d' ), array( '%d' ) );
                $error = nafcorp_meta_handle( $row );
            }
            $wpdb->update(
                $table,
                array(
                    'status'   => '' === $error ? 'done' : 'failed',
                    'error'    => nafcorp_truncate_text( $error, 191 ),
                    'body'     => '',
                    'attempts' => min( 3, $tries ),
                    'done_at'  => nafcorp_now(),
                ),
                array( 'id' => (int) $row['id'] ),
                array( '%s', '%s', '%s', '%d', '%s' ),
                array( '%d' )
            );
            // Messages that came in while answering are answered in this run too.
            if ( ! $rows ) {
                $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id ASC LIMIT 10', $table, 'queued' ), ARRAY_A );
            }
        }

        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 500', $table, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
        $more = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s LIMIT 1', $table, 'queued' ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        delete_transient( 'nafcorp_meta_running' );
        if ( $more > 0 ) {
            nafcorp_meta_schedule( 2 );
            nafcorp_meta_kick();
        }
    }
}

if ( ! function_exists( 'nafcorp_meta_counts' ) ) {
    /**
     * Messages in the last 7 days for a settings part.
     *
     * @param string $part wa | fb.
     * @return array{done: int, queued: int, failed: int}
     */
    function nafcorp_meta_counts( $part ) {
        global $wpdb;
        $channels     = 'wa' === $part ? array( 'whatsapp' ) : array( 'messenger', 'instagram' );
        $placeholders = implode( ',', array_fill( 0, count( $channels ), '%s' ) );
        $out          = array( 'done' => 0, 'queued' => 0, 'failed' => 0 );
        // Bounded: the table keeps 7 days at most.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM %i WHERE channel IN ($placeholders) GROUP BY status", array_merge( array( nafcorp_table( 'channel_queue' ) ), $channels ) ), ARRAY_A );
        foreach ( $rows as $row ) {
            if ( isset( $out[ $row['status'] ] ) ) {
                $out[ $row['status'] ] = (int) $row['n'];
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_meta_recent_errors' ) ) {
    /**
     * The newest failed messages (max 5) for a settings part.
     *
     * @param string $part wa | fb.
     * @return array[]
     */
    function nafcorp_meta_recent_errors( $part ) {
        global $wpdb;
        $channels     = 'wa' === $part ? array( 'whatsapp' ) : array( 'messenger', 'instagram' );
        $placeholders = implode( ',', array_fill( 0, count( $channels ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT channel, error, created_at FROM %i WHERE status = 'failed' AND channel IN ($placeholders) ORDER BY id DESC LIMIT 5", array_merge( array( nafcorp_table( 'channel_queue' ) ), $channels ) ), ARRAY_A );
    }
}

/* ------------------------------------------------------------------ answering */

if ( ! function_exists( 'nafcorp_channel_begin' ) ) {
    /**
     * Treat the next chat calls as this customer's chat: their own chat
     * state, conversation and rate limit, on this channel.
     *
     * @param string $channel whatsapp | messenger | instagram.
     * @param string $contact Phone number (WhatsApp) or Meta's ID for them.
     * @param string $name    Name Meta gives, if any.
     * @param int    $conversation_id Existing website conversation, for a handoff.
     * @return array{cookie: mixed, conversation: mixed} Request state to restore.
     */
    function nafcorp_channel_begin( $channel, $contact, $name = '', $conversation_id = 0 ) {
        $before              = nafcorp_state_hold( 'override' );
        $before_conversation = nafcorp_state_hold( 'conversation' );
        nafcorp_state_hold( 'override', md5( 'nafcorp_ch|' . $channel . '|' . $contact ) );
        nafcorp_state_hold( 'conversation', absint( $conversation_id ) );
        nafcorp_current_channel( $channel, $contact );

        // WhatsApp gives the phone number and profile name: put them on the chat.
        $profile = nafcorp_get_session_visitor_profile();
        $phone   = 'whatsapp' === $channel ? '+' . $contact : $profile['phone'];
        $name    = '' !== $profile['name'] ? $profile['name'] : (string) $name;
        if ( $name !== $profile['name'] || $phone !== $profile['phone'] ) {
            nafcorp_set_session_visitor_profile( array( 'name' => $name, 'email' => $profile['email'], 'phone' => $phone ) );
        }
        return array(
            'cookie'       => $before,
            'conversation' => $before_conversation,
        );
    }
}

if ( ! function_exists( 'nafcorp_channel_end' ) ) {
    function nafcorp_channel_end( $saved ) {
        nafcorp_state_hold( 'override', $saved['cookie'] );
        nafcorp_state_hold( 'conversation', $saved['conversation'] );
        nafcorp_current_channel( '', '' );
    }
}

if ( ! function_exists( 'nafcorp_channel_settings_filter' ) ) {
    /**
     * Live settings for a channel chat: no sign-up form, no voice, no
     * streaming, and no booking (the booking cards need the website).
     *
     * @param mixed $settings Live settings.
     * @return mixed
     */
    function nafcorp_channel_settings_filter( $settings ) {
        if ( ! is_array( $settings ) ) {
            return $settings;
        }
        $settings['visitor_capture_enabled'] = 0;
        $settings['enable_tts']              = 0;
        $settings['streaming']               = 0;
        $settings['store_orders']            = 0;
        if ( isset( $settings['appointments'] ) && is_array( $settings['appointments'] ) ) {
            $settings['appointments']['enabled'] = false;
        }
        return $settings;
    }
}

if ( ! function_exists( 'nafcorp_channel_ask_ai' ) ) {
    /**
     * Run the website chat code for one message and return its JSON answer.
     * Call between nafcorp_channel_begin() and nafcorp_channel_end().
     *
     * @param string $text Customer's message.
     * @return array Decoded answer ('success', 'data'), empty on failure.
     */
    function nafcorp_channel_ask_ai( $text ) {
        // The webhook was checked (X-Hub-Signature-256), so the message goes
        // straight to the chat code: no browser request, nonce or $_POST.
        add_filter( 'option_nafcorp_ai_intake_settings', 'nafcorp_channel_settings_filter', 999 );
        nafcorp_chat_capture( true );

        $answer = array();
        $level  = ob_get_level();
        ob_start();
        try {
            nafcorp_chat_answer_message( sanitize_text_field( (string) $text ) );
        } catch ( Nafcorp_Chat_Answer $done ) {
            // Same shape as the website's JSON answer.
            $answer = json_decode( (string) wp_json_encode( $done->answer ), true );
        } catch ( Throwable $e ) {
            nafcorp_debug_log( 'Channel reply failed: ' . $e->getMessage() );
        }
        // Nothing is printed for a channel: drop any stray output.
        while ( ob_get_level() > $level ) {
            ob_end_clean();
        }

        nafcorp_chat_capture( false );
        remove_filter( 'option_nafcorp_ai_intake_settings', 'nafcorp_channel_settings_filter', 999 );

        return is_array( $answer ) ? $answer : array();
    }
}

if ( ! function_exists( 'nafcorp_channel_reply_text' ) ) {
    /**
     * The text to send for a chat answer: the reply, then any products as
     * lines (the apps cannot show the website's product cards).
     *
     * @param array $data Answer data.
     * @return string
     */
    function nafcorp_channel_reply_text( $data ) {
        $text  = trim( (string) ( $data['reply'] ?? '' ) );
        $lines = array();
        foreach ( array_slice( (array) ( $data['products'] ?? array() ), 0, 5 ) as $product ) {
            if ( ! is_array( $product ) || empty( $product['title'] ) ) {
                continue;
            }
            $price   = isset( $product['price'] ) && function_exists( 'nafcorp_store_money' ) ? ' - ' . nafcorp_store_money( (int) $product['price'], (string) ( $product['currency'] ?? '' ) ) : '';
            $lines[] = '• ' . $product['title'] . $price . ( ! empty( $product['url'] ) ? "\n" . $product['url'] : '' );
        }
        if ( $lines ) {
            $text .= ( '' !== $text ? "\n\n" : '' ) . implode( "\n\n", $lines );
        }
        return $text;
    }
}

if ( ! function_exists( 'nafcorp_meta_handle' ) ) {
    /**
     * Answer one saved message.
     *
     * @param array $row Queue row.
     * @return string '' when done, else the error.
     */
    function nafcorp_meta_handle( $row ) {
        $channel = (string) $row['channel'];
        if ( ! nafcorp_meta_connected( $channel ) ) {
            return __( 'The channel was disconnected.', 'plug-chatbot' );
        }
        $settings = nafcorp_meta_settings()[ nafcorp_meta_part( $channel ) ];
        $text     = trim( (string) $row['body'] );
        $continuation_id = 0;
        if ( 'whatsapp' === $channel && function_exists( 'nafcorp_whatsapp_handoff_token' ) ) {
            $token = nafcorp_whatsapp_handoff_token( $text );
            if ( '' !== $token ) {
                $continuation_id = nafcorp_whatsapp_handoff_consume( $token, (string) $row['external_id'] );
                if ( is_wp_error( $continuation_id ) ) {
                    return $continuation_id->get_error_message();
                }
                $text = nafcorp_whatsapp_handoff_strip_token( $text );
                if ( $continuation_id ) {
                    $attached = nafcorp_whatsapp_handoff_attach( $continuation_id, (string) $row['contact'] );
                    if ( is_wp_error( $attached ) ) {
                        return $attached->get_error_message();
                    }
                    if ( ! $attached ) {
                        return __( 'The WhatsApp message could not be linked to the website conversation.', 'plug-chatbot' );
                    }
                }
            }
            if ( ! $continuation_id ) {
                $continuation_id = nafcorp_whatsapp_continuation_for_contact( (string) $row['contact'] );
                if ( is_wp_error( $continuation_id ) ) {
                    return $continuation_id->get_error_message();
                }
            }
        }
        $saved = nafcorp_channel_begin( $channel, (string) $row['contact'], (string) $row['name'], $continuation_id );
        if ( $continuation_id ) {
            $settings['ai'] = false;
        }
        $error    = '';

        try {
            $team = function_exists( 'nafcorp_inbox_team_has_chat' ) ? nafcorp_inbox_team_has_chat() : 0;

            if ( 'other' !== $row['kind'] && $team <= 0 && function_exists( 'nafcorp_csat_channel_reply' ) && nafcorp_csat_channel_reply( $channel, (string) $row['contact'], $text ) ) {
                // The customer answered the rating question.
                return '';
            }

            if ( 'other' === $row['kind'] ) {
                // Photos, voice notes, stickers, files: saved as a line; the
                // AI reads text only.
                nafcorp_chat_history_add( 'user', __( '(sent a photo, file or voice message)', 'plug-chatbot' ) );
                if ( $team > 0 ) {
                    nafcorp_inbox_visitor_waiting( $team );
                } elseif ( ! empty( $settings['ai'] ) ) {
                    $reply = __( 'Sorry, I can only read text messages. Please type your question.', 'plug-chatbot' );
                    nafcorp_chat_history_add( 'assistant', $reply );
                    $sent = nafcorp_meta_send( $channel, (string) $row['contact'], $reply );
                    $error = is_wp_error( $sent ) ? $sent->get_error_message() : '';
                }
            } elseif ( empty( $settings['ai'] ) ) {
                // AI answers are off for this channel: the team replies.
                nafcorp_chat_history_add( 'user', $text );
                $conversation = nafcorp_current_conversation_id( false );
                if ( $conversation > 0 ) {
                    nafcorp_inbox_visitor_waiting( $conversation );
                }
            } else {
                $answer = nafcorp_channel_ask_ai( $text );
                $data   = isset( $answer['data'] ) && is_array( $answer['data'] ) ? $answer['data'] : array();
                if ( ! empty( $answer['success'] ) ) {
                    $reply = nafcorp_channel_reply_text( $data );
                    if ( '' !== $reply ) {
                        $sent  = nafcorp_meta_send( $channel, (string) $row['contact'], $reply );
                        $error = is_wp_error( $sent ) ? $sent->get_error_message() : '';
                    }
                } else {
                    // Busy or limits reached: tell the customer, so they are
                    // not left waiting.
                    $busy  = ! empty( $data['error'] ) ? sanitize_text_field( (string) $data['error'] ) : __( 'Sorry, something went wrong. Please try again in a little while.', 'plug-chatbot' );
                    $sent  = nafcorp_meta_send( $channel, (string) $row['contact'], $busy );
                    $error = __( 'The AI could not answer: ', 'plug-chatbot' ) . $busy;
                    unset( $sent );
                }
            }

            if ( '' !== $error ) {
                $conversation = nafcorp_current_conversation_id( false );
                if ( $conversation > 0 && function_exists( 'nafcorp_inbox_add_message' ) ) {
                    /* translators: 1: WhatsApp, Messenger or Instagram, 2: reason. */
                    nafcorp_inbox_add_message( $conversation, 'system', sprintf( __( 'The reply was not delivered on %1$s. %2$s', 'plug-chatbot' ), nafcorp_channel_label( $channel ), $error ) );
                }
            }
            // The chat is a lead once there is a phone or email (WhatsApp: always).
            if ( function_exists( 'nafcorp_channel_lead_from_message' ) ) {
                nafcorp_channel_lead_from_message( $channel, (string) $row['contact'], (string) $row['name'], 'other' === $row['kind'] ? '' : $text );
            }
        } finally {
            nafcorp_channel_end( $saved );
        }
        return $error;
    }
}

if ( ! function_exists( 'nafcorp_meta_split' ) ) {
    /**
     * Split a long reply for the app's limit (WhatsApp 4,096, Messenger and
     * Instagram 1,000 characters), at most 4 parts. When the text is longer
     * than that, the last part ends with "…" and $cut_off is set to true.
     *
     * @param string    $text    Reply.
     * @param int       $max     Characters per part.
     * @param bool|null $cut_off Set to true when the end was dropped.
     * @return string[]
     */
    function nafcorp_meta_split( $text, $max, &$cut_off = null ) {
        $cut_off = false;
        $parts = array();
        $text  = trim( (string) $text );
        while ( '' !== $text && count( $parts ) < 4 ) {
            if ( nafcorp_message_length( $text ) <= $max ) {
                $parts[] = $text;
                $text    = '';
                break;
            }
            $piece = nafcorp_truncate_text( $text, $max );
            $cut   = max( (int) strrpos( $piece, "\n" ), (int) strrpos( $piece, '. ' ) );
            if ( $cut > strlen( $piece ) / 2 ) {
                $piece = substr( $piece, 0, $cut + 1 );
            }
            $parts[] = trim( $piece );
            $text    = trim( substr( $text, strlen( $piece ) ) );
        }
        if ( '' !== $text && $parts ) {
            // Show the customer that the reply goes on, instead of a silent cut.
            $cut_off = true;
            $last    = count( $parts ) - 1;
            $parts[ $last ] = rtrim( nafcorp_truncate_text( $parts[ $last ], $max - 1 ) ) . '…';
        }
        return $parts;
    }
}

if ( ! function_exists( 'nafcorp_meta_send' ) ) {
    /**
     * Send a text to a customer on WhatsApp, Messenger or Instagram.
     *
     * @param string $channel whatsapp | messenger | instagram.
     * @param string $contact Customer.
     * @param string $text    Message.
     * @param int    $conversation_id Conversation, 0 = the chat being answered.
     * @return true|WP_Error
     */
    function nafcorp_meta_send( $channel, $contact, $text, $conversation_id = 0 ) {
        $settings = nafcorp_meta_settings();
        if ( $conversation_id <= 0 && function_exists( 'nafcorp_current_conversation_id' ) && '' !== nafcorp_current_channel() ) {
            $conversation_id = nafcorp_current_conversation_id( false );
        }
        $token    = nafcorp_meta_token( $channel );
        $max      = 'whatsapp' === $channel ? 4096 : 1000;
        $cut_off  = false;
        $parts    = nafcorp_meta_split( wp_strip_all_tags( (string) $text ), $max, $cut_off );
        foreach ( $parts as $part ) {
            if ( 'whatsapp' === $channel ) {
                $res = nafcorp_meta_request(
                    'POST',
                    '/' . $settings['wa']['phone_id'] . '/messages',
                    array(
                        'messaging_product' => 'whatsapp',
                        'recipient_type'    => 'individual',
                        'to'                => (string) $contact,
                        'type'              => 'text',
                        'text'              => array(
                            'preview_url' => true,
                            'body'        => $part,
                        ),
                    ),
                    $token
                );
            } else {
                $res = nafcorp_meta_request(
                    'POST',
                    '/' . $settings['fb']['page_id'] . '/messages',
                    array(
                        'recipient'      => array( 'id' => (string) $contact ),
                        'messaging_type' => 'RESPONSE',
                        'message'        => array( 'text' => $part ),
                    ),
                    $token
                );
            }
            if ( ! nafcorp_meta_ok( $res ) ) {
                if ( 190 === nafcorp_meta_error_code( $res ) ) {
                    nafcorp_meta_save( nafcorp_meta_part( $channel ), array( 'problem' => 'token' ) );
                }
                $error = nafcorp_meta_error_text( $res );
                if ( function_exists( 'nafcorp_channel_out_record' ) ) {
                    nafcorp_channel_out_record( $channel, $contact, $conversation_id, '', $error );
                }
                return new WP_Error( 'nafcorp_meta_send', $error );
            }
            if ( function_exists( 'nafcorp_channel_out_record' ) ) {
                $body = $res['body'];
                $id   = 'whatsapp' === $channel ? (string) ( $body['messages'][0]['id'] ?? '' ) : (string) ( $body['message_id'] ?? '' );
                nafcorp_channel_out_record( $channel, $contact, $conversation_id, $id );
            }
        }
        if ( $cut_off && $conversation_id > 0 && function_exists( 'nafcorp_inbox_add_note' ) ) {
            nafcorp_inbox_add_note(
                $conversation_id,
                0,
                sprintf(
                    /* translators: %s: WhatsApp, Messenger or Instagram. */
                    __( 'This reply was too long for %s, so the end was cut off. The customer saw "…". Send the rest yourself if it matters.', 'plug-chatbot' ),
                    nafcorp_channel_label( $channel )
                )
            );
        }
        return true;
    }
}

/* ------------------------------------------------------------------ team replies */

add_action(
    'nafcorp_inbox_agent_replied',
    static function ( $conversation_id, $message_id, $body ) {
        $conversation = nafcorp_inbox_get( $conversation_id );
        $channel      = $conversation ? (string) $conversation['channel'] : '';
        if ( function_exists( 'nafcorp_whatsapp_is_continuation' ) && nafcorp_whatsapp_is_continuation( $conversation ) ) {
            $channel = 'whatsapp';
        }
        if ( ! isset( nafcorp_meta_channels()[ $channel ] ) || '' === (string) $conversation['channel_contact'] ) {
            return;
        }
        if ( ! nafcorp_meta_connected( $channel ) ) {
            /* translators: %s: WhatsApp, Messenger or Instagram. */
            nafcorp_inbox_add_message( $conversation_id, 'system', sprintf( __( 'Not delivered: %s is no longer connected.', 'plug-chatbot' ), nafcorp_channel_label( $channel ) ) );
            return;
        }
        $sent = nafcorp_meta_send( $channel, (string) $conversation['channel_contact'], (string) $body, (int) $conversation_id );
        if ( is_wp_error( $sent ) ) {
            /* translators: 1: WhatsApp, Messenger or Instagram, 2: reason. */
            nafcorp_inbox_add_message( $conversation_id, 'system', sprintf( __( 'The reply was not delivered on %1$s. %2$s', 'plug-chatbot' ), nafcorp_channel_label( $channel ), $sent->get_error_message() ) );
        }
        unset( $message_id );
    },
    10,
    3
);
