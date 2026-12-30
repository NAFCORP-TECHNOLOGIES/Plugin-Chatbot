<?php
/**
 * API keys, AI providers (OpenAI / xAI), models and requests.
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================
// SHARED HELPERS  (always loaded — used by both free & pro)
// Every function is wrapped in function_exists() so pro can
// override any individual helper simply by defining it first.
// ============================================================


if ( ! function_exists( 'nafcorp_get_key_encryption_secret' ) ) {
    /**
     * Build a stable binary encryption key from WordPress salts.
     *
     * @return string
     */
    function nafcorp_get_key_encryption_secret() {
        return hash( 'sha256', wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ), true );
    }
}

if ( ! function_exists( 'nafcorp_encrypt_key' ) ) {
    /**
     * Encrypt a provider API key before it is stored in WordPress.
     *
     * AES-GCM is preferred. An authenticated AES-CBC format is used only
     * when GCM is unavailable. Existing legacy values remain readable.
     *
     * @param string $key Plain API key.
     * @return string Encrypted value, or an empty string on failure.
     */
    function nafcorp_encrypt_key( $key ) {
        $key = trim( (string) $key );

        if ( '' === $key || ! function_exists( 'openssl_encrypt' ) ) {
            return '';
        }

        $secret = nafcorp_get_key_encryption_secret();

        try {
            if ( in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
                $iv         = random_bytes( 12 );
                $tag        = '';
                $ciphertext = openssl_encrypt(
                    $key,
                    'aes-256-gcm',
                    $secret,
                    OPENSSL_RAW_DATA,
                    $iv,
                    $tag,
                    'plug-chatbot-api-key-v2',
                    16
                );

                if ( false !== $ciphertext && 16 === strlen( $tag ) ) {
                    return 'v2:' . base64_encode( $iv . $tag . $ciphertext );
                }
            }

            $iv         = random_bytes( 16 );
            $ciphertext = openssl_encrypt( $key, 'aes-256-cbc', $secret, OPENSSL_RAW_DATA, $iv );

            if ( false === $ciphertext ) {
                return '';
            }

            $mac = hash_hmac( 'sha256', $iv . $ciphertext, $secret, true );
            return 'v1:' . base64_encode( $iv . $mac . $ciphertext );
        } catch ( Exception $exception ) {
            nafcorp_debug_log( 'API key encryption failed.' );
            return '';
        }
    }
}

if ( ! function_exists( 'nafcorp_decrypt_key' ) ) {
    /**
     * Decrypt a stored provider API key.
     *
     * @param string $encrypted Stored encrypted or legacy plaintext value.
     * @return string
     */
    function nafcorp_decrypt_key( $encrypted ) {
        $encrypted = (string) $encrypted;

        if ( '' === $encrypted ) {
            return '';
        }

        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }

        $secret = nafcorp_get_key_encryption_secret();

        if ( 0 === strpos( $encrypted, 'v2:' ) ) {
            $data = base64_decode( substr( $encrypted, 3 ), true );
            if ( false === $data || strlen( $data ) < 29 ) {
                return '';
            }

            $iv         = substr( $data, 0, 12 );
            $tag        = substr( $data, 12, 16 );
            $ciphertext = substr( $data, 28 );
            $plain      = openssl_decrypt(
                $ciphertext,
                'aes-256-gcm',
                $secret,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                'plug-chatbot-api-key-v2'
            );

            return is_string( $plain ) ? $plain : '';
        }

        if ( 0 === strpos( $encrypted, 'v1:' ) ) {
            $data = base64_decode( substr( $encrypted, 3 ), true );
            if ( false === $data || strlen( $data ) < 49 ) {
                return '';
            }

            $iv         = substr( $data, 0, 16 );
            $stored_mac = substr( $data, 16, 32 );
            $ciphertext = substr( $data, 48 );
            $actual_mac = hash_hmac( 'sha256', $iv . $ciphertext, $secret, true );

            if ( ! hash_equals( $stored_mac, $actual_mac ) ) {
                return '';
            }

            $plain = openssl_decrypt( $ciphertext, 'aes-256-cbc', $secret, OPENSSL_RAW_DATA, $iv );
            return is_string( $plain ) ? $plain : '';
        }

        // Backward compatibility with Plug ChatBot 2.0.x values.
        $legacy_data = base64_decode( $encrypted, true );
        if ( false !== $legacy_data && strlen( $legacy_data ) >= 17 ) {
            $legacy_iv         = substr( $legacy_data, 0, 16 );
            $legacy_ciphertext = substr( $legacy_data, 16 );
            $legacy_plain      = openssl_decrypt(
                $legacy_ciphertext,
                'AES-256-CBC',
                wp_salt( 'auth' ),
                0,
                $legacy_iv
            );

            if ( is_string( $legacy_plain ) && '' !== $legacy_plain ) {
                return $legacy_plain;
            }
        }

        // Very old releases could store a plaintext key. Preserve that one-time
        // compatibility path so the key can be re-saved in the new format.
        return nafcorp_sanitize_api_key( $encrypted );
    }
}

/*
|--------------------------------------------------------------------------
| OpenAI API Key Getter
|--------------------------------------------------------------------------
*/
if ( ! function_exists( 'nafcorp_get_openai_api_key_plain' ) ) {
    /**
     * The OpenAI key for requests: the owner's own key, or the PluginChatBot
     * AI stand-in when the site uses that instead (includes/platform.php).
     *
     * @return string
     */
    function nafcorp_get_openai_api_key_plain() {
        $own = nafcorp_get_own_openai_api_key();
        if ( '' !== $own ) {
            return $own;
        }
        return function_exists( 'nafcorp_platform_connected' ) && nafcorp_platform_connected() ? NAFCORP_PLATFORM_KEY : '';
    }
}

if ( ! function_exists( 'nafcorp_get_own_openai_api_key' ) ) {
    /**
     * The OpenAI key the owner saved, or ''.
     *
     * @return string
     */
    function nafcorp_get_own_openai_api_key() {
        // 1) New dedicated option
        $enc = get_option( 'nafcorp_openai_api_key', '' );
        if ( ! empty( $enc ) ) return nafcorp_decrypt_key( $enc );

        // 2) Legacy fallback inside settings array
        $settings = get_option( 'nafcorp_ai_intake_settings', [] );
        $old_enc  = $settings['openai_api_key'] ?? ( $settings['api_key'] ?? '' );
        if ( ! empty( $old_enc ) ) {
            update_option( 'nafcorp_openai_api_key', $old_enc, false ); // one-time migration
            return nafcorp_decrypt_key( $old_enc );
        }
        return '';
    }
}

/*
|--------------------------------------------------------------------------
| OpenAI Models (cached)
|--------------------------------------------------------------------------
*/
if ( ! function_exists( 'nafcorp_is_responses_chat_model' ) ) {
    function nafcorp_is_responses_chat_model( $model ) {
        $model = strtolower( trim( sanitize_text_field( (string) $model ) ) );

        if ( '' === $model || strlen( $model ) > 191 ) {
            return false;
        }

        if ( ! preg_match( '/^[a-z0-9][a-z0-9._:-]*$/', $model ) ) {
            return false;
        }

        $blocked_fragments = array(
            'audio',
            'realtime',
            'transcribe',
            'tts',
            'whisper',
            'embedding',
            'moderation',
            'image',
            'dall-e',
            'sora',
            'search-preview',
            'search-api',
            'computer-use',
            'deep-research',
            'codex',
            'chat-latest',
            'chatgpt-',
            'babbage',
            'davinci',
        );

        foreach ( $blocked_fragments as $fragment ) {
            if ( false !== strpos( $model, $fragment ) ) {
                return false;
            }
        }

        if ( 0 === strpos( $model, 'ft:' ) ) {
            return true;
        }

        return 0 === strpos( $model, 'gpt-' )
            || (bool) preg_match( '/^o[1-9](?:[.-]|$)/', $model );
    }
}

if ( ! function_exists( 'nafcorp_model_supports_temperature' ) ) {
    function nafcorp_model_supports_temperature( $model ) {
        $model = strtolower( trim( sanitize_text_field( (string) $model ) ) );

        if ( preg_match( '/^(gpt-5|o1|o3|o4-mini)(?:[.-]|$)/', $model ) ) {
            return false;
        }

        return true;
    }
}


if ( ! function_exists( 'nafcorp_validate_remote_resource_id' ) ) {
    function nafcorp_validate_remote_resource_id( $value ) {
        $value = trim( sanitize_text_field( (string) $value ) );

        if ( '' === $value || strlen( $value ) > 191 ) {
            return '';
        }

        if ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $value ) ) {
            return '';
        }

        return $value;
    }
}

if ( ! function_exists( 'nafcorp_get_openai_models_cache_keys' ) ) {
    function nafcorp_get_openai_models_cache_keys( $api_key_plain ) {
        $blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
        $suffix  = $blog_id . '_' . md5( (string) $api_key_plain );

        return array(
            'models' => 'nafcorp_openai_chat_models_v3_' . $suffix,
            'error'  => 'nafcorp_openai_chat_models_error_v3_' . $suffix,
        );
    }
}

if ( ! function_exists( 'nafcorp_get_openai_models_last_error' ) ) {
    function nafcorp_get_openai_models_last_error( $api_key_plain ) {
        if ( empty( $api_key_plain ) ) {
            return '';
        }

        $keys  = nafcorp_get_openai_models_cache_keys( $api_key_plain );
        $error = get_transient( $keys['error'] );

        return is_string( $error ) ? sanitize_text_field( $error ) : '';
    }
}

if ( ! function_exists( 'nafcorp_get_openai_models_cached' ) ) {
    function nafcorp_get_openai_models_cached( $api_key_plain ) {
        $api_key_plain = nafcorp_sanitize_api_key( $api_key_plain );
        if ( '' === $api_key_plain ) {
            return array();
        }

        $keys   = nafcorp_get_openai_models_cache_keys( $api_key_plain );
        $cached = get_transient( $keys['models'] );

        if ( is_array( $cached ) && ! empty( $cached ) ) {
            return $cached;
        }

        $response = wp_remote_get(
            'https://api.openai.com/v1/models',
            array(
                'headers'            => array(
                    'Authorization' => 'Bearer ' . $api_key_plain,
                ),
                'timeout'            => 30,
                'redirection'        => 3,
                'httpversion'        => '1.1',
                'sslverify'          => true,
                'blocking'           => true,
                'reject_unsafe_urls' => true,
            )
        );

        if ( is_wp_error( $response ) ) {
            set_transient(
                $keys['error'],
                sanitize_text_field( $response->get_error_message() ),
                10 * MINUTE_IN_SECONDS
            );
            return array();
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = (string) wp_remote_retrieve_body( $response );
        $json = json_decode( $body, true );
        $json = is_array( $json ) ? $json : array();

        if ( 200 !== $code || empty( $json['data'] ) || ! is_array( $json['data'] ) ) {
            $message = nafcorp_get_openai_error_message( $json, $body );
            if ( '' === $message ) {
                $message = sprintf( 'OpenAI model request failed with HTTP %d.', $code );
            }

            set_transient(
                $keys['error'],
                sanitize_text_field( $message ),
                10 * MINUTE_IN_SECONDS
            );
            return array();
        }

        $ids = array();
        foreach ( $json['data'] as $model_data ) {
            $model_id = isset( $model_data['id'] ) && is_string( $model_data['id'] )
                ? strtolower( sanitize_text_field( $model_data['id'] ) )
                : '';

            if ( nafcorp_is_responses_chat_model( $model_id ) ) {
                $ids[] = $model_id;
            }
        }

        $ids = array_values( array_unique( $ids ) );
        natcasesort( $ids );
        $ids = array_values( $ids );

        if ( empty( $ids ) ) {
            set_transient(
                $keys['error'],
                'OpenAI returned models, but no text or reasoning models matched the chatbot filter.',
                10 * MINUTE_IN_SECONDS
            );
            return array();
        }

        delete_transient( $keys['error'] );
        set_transient( $keys['models'], $ids, HOUR_IN_SECONDS );

        return $ids;
    }
}


/*
|--------------------------------------------------------------------------
| AI Provider Helpers
|--------------------------------------------------------------------------
*/
if ( ! function_exists( 'nafcorp_sanitize_api_key' ) ) {
    function nafcorp_sanitize_api_key( $value ) {
        $value = sanitize_text_field( (string) $value );
        $value = preg_replace( '/\s+/', '', $value );
        $value = is_string( $value ) ? $value : '';

        if ( strlen( $value ) > 512 ) {
            $value = substr( $value, 0, 512 );
        }

        return $value;
    }
}

if ( ! function_exists( 'nafcorp_get_xai_api_key_plain' ) ) {
    function nafcorp_get_xai_api_key_plain() {
        $encrypted = get_option( 'nafcorp_xai_api_key', '' );
        return '' !== $encrypted ? nafcorp_decrypt_key( $encrypted ) : '';
    }
}

if ( ! function_exists( 'nafcorp_get_xai_management_api_key_plain' ) ) {
    function nafcorp_get_xai_management_api_key_plain() {
        $encrypted = get_option( 'nafcorp_xai_management_api_key', '' );
        return '' !== $encrypted ? nafcorp_decrypt_key( $encrypted ) : '';
    }
}

if ( ! function_exists( 'nafcorp_get_xai_allowed_models' ) ) {
    /**
     * Return a safe fallback list of current Grok text model aliases.
     *
     * The live model list is loaded from the connected xAI account whenever
     * possible, so a plugin update is not required for every model release.
     *
     * @return array
     */
    function nafcorp_get_xai_allowed_models() {
        return array(
            'grok-4.3',
            'grok-4.3-latest',
            'grok-latest',
            'grok-4.20',
            'grok-4.20-reasoning',
            'grok-4.20-non-reasoning',
            'grok-build-0.1',
        );
    }
}

if ( ! function_exists( 'nafcorp_is_xai_chat_model' ) ) {
    /**
     * Validate a Grok text model identifier without relying on a stale list.
     *
     * @param string $model Model identifier.
     * @return bool
     */
    function nafcorp_is_xai_chat_model( $model ) {
        $model = strtolower( trim( sanitize_text_field( (string) $model ) ) );

        if ( '' === $model || strlen( $model ) > 191 ) {
            return false;
        }

        if ( ! preg_match( '/^grok-[a-z0-9][a-z0-9._-]*$/', $model ) ) {
            return false;
        }

        $blocked_fragments = array( 'imagine', 'image', 'video', 'voice', 'audio', 'embedding' );
        foreach ( $blocked_fragments as $fragment ) {
            if ( false !== strpos( $model, $fragment ) ) {
                return false;
            }
        }

        return true;
    }
}

if ( ! function_exists( 'nafcorp_get_xai_models_cache_keys' ) ) {
    /**
     * Build account-specific transient keys for the Grok model list.
     *
     * @param string $api_key Plain API key.
     * @return array
     */
    function nafcorp_get_xai_models_cache_keys( $api_key ) {
        $blog_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
        $suffix  = $blog_id . '_' . md5( (string) $api_key );

        return array(
            'models' => 'nafcorp_xai_chat_models_v1_' . $suffix,
            'error'  => 'nafcorp_xai_chat_models_error_v1_' . $suffix,
        );
    }
}

if ( ! function_exists( 'nafcorp_get_xai_models_last_error' ) ) {
    /**
     * Return the latest safe Grok model refresh error.
     *
     * @param string $api_key Plain API key.
     * @return string
     */
    function nafcorp_get_xai_models_last_error( $api_key ) {
        $api_key = nafcorp_sanitize_api_key( $api_key );
        if ( '' === $api_key ) {
            return '';
        }

        $keys  = nafcorp_get_xai_models_cache_keys( $api_key );
        $error = get_transient( $keys['error'] );
        return is_string( $error ) ? sanitize_text_field( $error ) : '';
    }
}

if ( ! function_exists( 'nafcorp_get_xai_models_cached' ) ) {
    /**
     * Load the Grok text models available to the connected account.
     *
     * @param string $api_key Plain xAI API key.
     * @return array
     */
    function nafcorp_get_xai_models_cached( $api_key ) {
        $fallback = nafcorp_get_xai_allowed_models();
        $api_key  = nafcorp_sanitize_api_key( $api_key );

        if ( '' === $api_key ) {
            return $fallback;
        }

        $keys   = nafcorp_get_xai_models_cache_keys( $api_key );
        $cached = get_transient( $keys['models'] );
        if ( is_array( $cached ) && ! empty( $cached ) ) {
            return $cached;
        }

        $response = wp_remote_get(
            'https://api.x.ai/v1/language-models',
            array(
                'headers'            => array( 'Authorization' => 'Bearer ' . $api_key ),
                'timeout'            => 30,
                'redirection'        => 3,
                'httpversion'        => '1.1',
                'sslverify'          => true,
                'blocking'           => true,
                'reject_unsafe_urls' => true,
            )
        );

        if ( is_wp_error( $response ) ) {
            set_transient( $keys['error'], sanitize_text_field( $response->get_error_message() ), 10 * MINUTE_IN_SECONDS );
            return $fallback;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = (string) wp_remote_retrieve_body( $response );
        $json = json_decode( $body, true );
        $json = is_array( $json ) ? $json : array();

        if ( 200 !== $code || empty( $json['models'] ) || ! is_array( $json['models'] ) ) {
            $message = nafcorp_get_openai_error_message( $json, $body );
            if ( '' === $message ) {
                $message = sprintf( 'Grok model request failed with HTTP %d.', $code );
            }
            set_transient( $keys['error'], sanitize_text_field( $message ), 10 * MINUTE_IN_SECONDS );
            return $fallback;
        }

        $models = array();
        foreach ( $json['models'] as $model_data ) {
            if ( ! is_array( $model_data ) ) {
                continue;
            }

            $candidates = array();
            if ( isset( $model_data['id'] ) && is_string( $model_data['id'] ) ) {
                $candidates[] = $model_data['id'];
            }
            if ( isset( $model_data['aliases'] ) && is_array( $model_data['aliases'] ) ) {
                $candidates = array_merge( $candidates, $model_data['aliases'] );
            }

            foreach ( $candidates as $candidate ) {
                $candidate = strtolower( sanitize_text_field( (string) $candidate ) );
                if ( nafcorp_is_xai_chat_model( $candidate ) ) {
                    $models[] = $candidate;
                }
            }
        }

        $models = array_values( array_unique( array_merge( $fallback, $models ) ) );
        natcasesort( $models );
        $models = array_values( $models );

        delete_transient( $keys['error'] );
        set_transient( $keys['models'], $models, 6 * HOUR_IN_SECONDS );

        return $models;
    }
}

if ( ! function_exists( 'nafcorp_xai_model_supports_file_search' ) ) {
    function nafcorp_xai_model_supports_file_search( $model ) {
        $model = strtolower( trim( sanitize_text_field( (string) $model ) ) );
        return nafcorp_is_xai_chat_model( $model )
            && false === strpos( $model, 'build' )
            && false === strpos( $model, 'code' );
    }
}

if ( ! function_exists( 'nafcorp_get_ai_provider' ) ) {
    function nafcorp_get_ai_provider( $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }

        $provider = isset( $settings['ai_provider'] ) ? sanitize_key( (string) $settings['ai_provider'] ) : 'openai';
        return in_array( $provider, array( 'openai', 'xai' ), true ) ? $provider : 'openai';
    }
}

if ( ! function_exists( 'nafcorp_get_provider_label' ) ) {
    function nafcorp_get_provider_label( $provider ) {
        return 'xai' === sanitize_key( (string) $provider ) ? 'Grok' : 'OpenAI';
    }
}

if ( ! function_exists( 'nafcorp_get_provider_api_key' ) ) {
    function nafcorp_get_provider_api_key( $provider ) {
        return 'xai' === sanitize_key( (string) $provider )
            ? nafcorp_get_xai_api_key_plain()
            : nafcorp_get_openai_api_key_plain();
    }
}

if ( ! function_exists( 'nafcorp_get_provider_model' ) ) {
    function nafcorp_get_provider_model( $provider, $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }

        if ( 'xai' === sanitize_key( (string) $provider ) ) {
            $model = isset( $settings['xai_model'] ) ? sanitize_text_field( (string) $settings['xai_model'] ) : '';
            return nafcorp_is_xai_chat_model( $model ) ? $model : '';
        }

        if ( function_exists( 'nafcorp_platform_in_use' ) && nafcorp_platform_in_use() ) {
            return nafcorp_platform_model();
        }

        $model = isset( $settings['openai_model'] )
            ? sanitize_text_field( (string) $settings['openai_model'] )
            : sanitize_text_field( (string) ( $settings['model'] ?? '' ) );

        return nafcorp_is_responses_chat_model( $model ) ? strtolower( $model ) : '';
    }
}

if ( ! function_exists( 'nafcorp_is_provider_configured' ) ) {
    function nafcorp_is_provider_configured( $provider, $settings = null ) {
        $provider = 'xai' === sanitize_key( (string) $provider ) ? 'xai' : 'openai';

        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }

        $api_key = nafcorp_get_provider_api_key( $provider );
        $model   = nafcorp_get_provider_model( $provider, $settings );

        return '' !== $api_key
            && '' !== $model
            && nafcorp_is_provider_model_valid( $provider, $model );
    }
}

if ( ! function_exists( 'nafcorp_get_active_ai_provider' ) ) {
    function nafcorp_get_active_ai_provider( $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }

        $provider = nafcorp_get_ai_provider( $settings );
        return nafcorp_is_provider_configured( $provider, $settings ) ? $provider : '';
    }
}

if ( ! function_exists( 'nafcorp_is_provider_model_valid' ) ) {
    function nafcorp_is_provider_model_valid( $provider, $model ) {
        return 'xai' === sanitize_key( (string) $provider )
            ? nafcorp_is_xai_chat_model( $model )
            : nafcorp_is_responses_chat_model( $model );
    }
}

if ( ! function_exists( 'nafcorp_provider_model_supports_temperature' ) ) {
    function nafcorp_provider_model_supports_temperature( $provider, $model ) {
        if ( 'xai' === sanitize_key( (string) $provider ) ) {
            return true;
        }

        return nafcorp_model_supports_temperature( $model );
    }
}

if ( ! function_exists( 'nafcorp_get_provider_response_state_key' ) ) {
    function nafcorp_get_provider_response_state_key( $provider ) {
        return 'xai' === sanitize_key( (string) $provider )
            ? 'nafcorp_last_response_id_xai'
            : 'nafcorp_last_response_id_openai';
    }
}

if ( ! function_exists( 'nafcorp_get_provider_knowledge_id' ) ) {
    function nafcorp_get_provider_knowledge_id( $provider, $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }

        $key = 'xai' === sanitize_key( (string) $provider )
            ? 'xai_collection_id'
            : 'openai_vector_store_id';

        return isset( $settings[ $key ] )
            ? nafcorp_validate_remote_resource_id( (string) $settings[ $key ] )
            : '';
    }
}

if ( ! function_exists( 'nafcorp_get_provider_tool_setting' ) ) {
    function nafcorp_get_provider_tool_setting( $provider, $tool, $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }

        $provider = 'xai' === sanitize_key( (string) $provider ) ? 'xai' : 'openai';
        $tool     = 'code_interpreter' === sanitize_key( (string) $tool ) ? 'code_interpreter' : 'file_search';
        $key      = $provider . '_enable_' . $tool;

        if ( array_key_exists( $key, $settings ) ) {
            return ! empty( $settings[ $key ] );
        }

        if ( 'openai' === $provider ) {
            $legacy_key = 'file_search' === $tool ? 'enable_file_search' : 'enable_code_interpreter';
            return ! empty( $settings[ $legacy_key ] );
        }

        return 'file_search' === $tool;
    }
}

if ( ! function_exists( 'nafcorp_ai_responses_request' ) ) {
    function nafcorp_ai_responses_request( $provider, array $payload, $api_key ) {
        $provider = 'xai' === sanitize_key( (string) $provider ) ? 'xai' : 'openai';
        $endpoint = 'xai' === $provider
            ? 'https://api.x.ai/v1/responses'
            : 'https://api.openai.com/v1/responses';

        return wp_remote_post(
            $endpoint,
            array(
                'headers'            => array(
                    'Authorization' => 'Bearer ' . $api_key,
                    'Content-Type'  => 'application/json',
                ),
                'body'               => wp_json_encode( $payload ),
                // Kept under common PHP time limits (60s); retries stop after 20s.
                'timeout'            => (int) apply_filters( 'nafcorp_ai_request_timeout', 45 ),
                'connect_timeout'    => 10,
                'redirection'        => 3,
                'httpversion'        => '1.1',
                'sslverify'          => true,
                'blocking'           => true,
                'reject_unsafe_urls' => true,
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_send_provider_error' ) ) {
    function nafcorp_send_provider_error( $provider, $http_code, $result, $raw_body = '' ) {
        $provider  = 'xai' === sanitize_key( (string) $provider ) ? 'xai' : 'openai';
        $label     = nafcorp_get_provider_label( $provider );
        $http_code = absint( $http_code );
        $message   = nafcorp_get_openai_error_message( $result, $raw_body );

        nafcorp_debug_log(
            $label . ' Responses API HTTP ' . $http_code . ': ' .
            nafcorp_debug_sanitize( ! empty( $result ) ? $result : $raw_body )
        );

        $display_message = __( 'The AI service could not complete the request. Please try again.', 'plug-chatbot' );

        if ( current_user_can( 'manage_options' ) && '' !== $message ) {
            $display_message = sprintf(
                /* translators: 1: AI provider name, 2: provider API error. */
                __( '%1$s API error: %2$s', 'plug-chatbot' ),
                $label,
                $message
            );
        }

        nafcorp_chat_send( false,
            array(
                'error'     => $display_message,
                'http_code' => $http_code,
            ),
            502
        );
    }
}
