<?php
/**
 * Voice replies (text to speech) and audio file clean-up.
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_get_allowed_tts_voices' ) ) {
    /**
     * Return the OpenAI speech voices supported by the current TTS model.
     *
     * @return array
     */
    function nafcorp_get_allowed_tts_voices() {
        return array(
            'alloy',
            'ash',
            'ballad',
            'coral',
            'echo',
            'fable',
            'nova',
            'onyx',
            'sage',
            'shimmer',
            'verse',
            'marin',
            'cedar',
        );
    }
}

if ( ! function_exists( 'nafcorp_tts_models' ) ) {
    /**
     * OpenAI voice models the business can pick (AI Builder, Voice).
     *
     * @return array Model => short description.
     */
    function nafcorp_tts_models() {
        return array(
            'gpt-4o-mini-tts' => __( 'Natural (recommended, all voices)', 'plug-chatbot' ),
            'tts-1'           => __( 'Fast', 'plug-chatbot' ),
            'tts-1-hd'        => __( 'High quality', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_tts_model_for' ) ) {
    /**
     * The model to use for a voice. tts-1 and tts-1-hd do not have every
     * voice, so those voices always use gpt-4o-mini-tts.
     *
     * @param string $model Saved model.
     * @param string $voice Voice.
     * @return string
     */
    function nafcorp_tts_model_for( $model, $voice ) {
        $model = (string) $model;
        if ( ! isset( nafcorp_tts_models()[ $model ] ) ) {
            return 'gpt-4o-mini-tts';
        }
        $classic = array( 'alloy', 'ash', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer' );
        if ( 'gpt-4o-mini-tts' !== $model && ! in_array( (string) $voice, $classic, true ) ) {
            return 'gpt-4o-mini-tts';
        }
        return $model;
    }
}

/**
 * Visitor capture message parser.
 * Extracts name, email and phone from a single combined message.
 */
if ( ! function_exists( 'nafcorp_parse_visitor_capture_message' ) ) {
    function nafcorp_parse_visitor_capture_message( $raw ) {
        $raw = trim( (string) $raw );

        // Email
        $email = '';
        if ( preg_match( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $raw, $m ) ) {
            $email = sanitize_email( $m[0] );
        }

        // Phone (min 7 digits)
        $phone = '';
        $m2    = [];
        if ( preg_match( '/(\+?\d[\d\s\-\(\)]{6,}\d)/', $raw, $m2 ) ) {
            $candidate = preg_replace( '/[^0-9+]/', '', $m2[1] );
            $digits    = preg_replace( '/\D/', '', $candidate );
            if ( strlen( $digits ) >= 7 ) {
                $phone = $candidate;
            }
        }

        // Name = raw minus email/phone, strip separators
        $name = $raw;
        if ( $email !== '' ) {
            $name = preg_replace( '/' . preg_quote( $email, '/' ) . '/i', ' ', $name );
        }
        if ( $phone !== '' && ! empty( $m2[1] ) ) {
            $name = preg_replace( '/' . preg_quote( $m2[1], '/' ) . '/i', ' ', $name );
        }

        $name = str_replace( [ ',', ';', '|', "\n", "\r", "\t" ], ' ', $name );
        $name = preg_replace( '/\s+/', ' ', $name );
        $name = trim( $name );

        // Fallback: if name empty but email exists, take part before email
        if ( $name === '' && $email !== '' ) {
            $parts = preg_split( '/' . preg_quote( $email, '/' ) . '/i', $raw );
            if ( ! empty( $parts[0] ) ) {
                $name = trim( preg_replace( '/[\s,;|]+/', ' ', $parts[0] ) );
            }
        }

        $name = sanitize_text_field( $name );

        return [
            'name'    => $name,
            'email'   => $email,
            'phone'   => $phone,
            'has_all' => ( $name !== '' && $email !== '' && is_email( $email ) ),
        ];
    }
}

/**
 * Build TTS audio URL consistently.
 */
if ( ! function_exists( 'nafcorp_build_tts_audio_url' ) ) {
    function nafcorp_build_tts_audio_url( $text, $enable_tts, $api_key, $voice ) {
        if ( ! $enable_tts ) {
            return [
                'url'   => '',
                'error' => 'tts_disabled',
            ];
        }

        $text    = trim( (string) $text );
        $api_key = trim( (string) $api_key );
        $voice   = strtolower( trim( (string) $voice ) );

        if ( $text === '' ) {
            return [
                'url'   => '',
                'error' => 'empty_text',
            ];
        }

        if ( $api_key === '' ) {
            return [
                'url'   => '',
                'error' => 'missing_api_key',
            ];
        }

        $allowed = nafcorp_get_allowed_tts_voices();
        if ( ! in_array( $voice, $allowed, true ) ) {
            $voice = 'alloy';
        }

        // Voice replies are paid too: same site-wide cap, counted separately.
        if ( ! nafcorp_site_ai_usage_allow( 'tts' ) ) {
            return [
                'url'   => '',
                'error' => 'busy',
            ];
        }

        $tts_result = nafcorp_generate_tts( $text, $voice, $api_key );

        if ( is_array( $tts_result ) ) {
            $url   = isset( $tts_result['url'] ) ? (string) $tts_result['url'] : '';
            $error = isset( $tts_result['error'] ) ? (string) $tts_result['error'] : '';

            if ( $url !== '' ) {
                if ( strpos( $url, 'data:audio/' ) === 0 ) {
                    return [
                        'url'   => $url,
                        'error' => sanitize_text_field( $error ),
                    ];
                }

                return [
                    'url'   => esc_url_raw( $url ),
                    'error' => sanitize_text_field( $error ),
                ];
            }

            return [
                'url'   => '',
                'error' => sanitize_text_field( $error ),
            ];
        }

        if ( is_string( $tts_result ) && $tts_result !== '' ) {
            if ( strpos( $tts_result, 'data:audio/' ) === 0 ) {
                return [
                    'url'   => $tts_result,
                    'error' => '',
                ];
            }

            return [
                'url'   => esc_url_raw( $tts_result ),
                'error' => '',
            ];
        }

        return [
            'url'   => '',
            'error' => 'unknown_tts_failure',
        ];
    }

    if ( ! function_exists( 'nafcorp_tts_url_only' ) ) {
        function nafcorp_tts_url_only( $text, $enable_tts, $api_key, $voice ) {
            $result = nafcorp_build_tts_audio_url( $text, $enable_tts, $api_key, $voice );
            return is_array( $result ) ? (string) ( $result['url'] ?? '' ) : (string) $result;
        }
    }
}

/**
 * Generate TTS audio via OpenAI and save to uploads.
 */
if ( ! function_exists( 'nafcorp_generate_tts' ) ) {
    function nafcorp_generate_tts( $text, $voice, $api_key ) {
        try {
            $text    = trim( (string) $text );
            $voice   = strtolower( trim( (string) $voice ) );
            $api_key = trim( (string) $api_key );

            if ( $api_key === '' ) {
                return [
                    'url'   => '',
                    'error' => 'missing_api_key',
                ];
            }

            if ( $text === '' ) {
                return [
                    'url'   => '',
                    'error' => 'empty_text',
                ];
            }

            if ( function_exists( 'mb_substr' ) ) {
                $text = mb_substr( $text, 0, 4096 );
            } else {
                $text = substr( $text, 0, 4096 );
            }

            $allowed_voices = nafcorp_get_allowed_tts_voices();
            if ( ! in_array( $voice, $allowed_voices, true ) ) {
                $voice = 'alloy';
            }

            $tts_response = wp_remote_post(
                'https://api.openai.com/v1/audio/speech',
                array(
                    'headers'            => array(
                        'Content-Type'  => 'application/json',
                        'Authorization' => 'Bearer ' . nafcorp_sanitize_api_key( $api_key ),
                    ),
                    'body'               => wp_json_encode(
                        array(
                            'model'           => nafcorp_tts_model_for( (string) nafcorp_setting( get_option( 'nafcorp_ai_intake_settings', array() ), 'tts_model' ), $voice ),
                            'input'           => $text,
                            'voice'           => $voice,
                            'response_format' => 'mp3',
                        )
                    ),
                    'timeout'            => 60,
                    'redirection'        => 3,
                    'httpversion'        => '1.1',
                    'sslverify'          => true,
                    'blocking'           => true,
                    'reject_unsafe_urls' => true,
                )
            );

            if ( is_wp_error( $tts_response ) ) {
                return [
                    'url'   => '',
                    'error' => 'tts_request_error: ' . sanitize_text_field( $tts_response->get_error_message() ),
                ];
            }

            $status_code = (int) wp_remote_retrieve_response_code( $tts_response );
            if ( $status_code !== 200 ) {
                return [
                    'url'   => '',
                    'error' => 'tts_http_' . $status_code,
                ];
            }

            $audio_data = wp_remote_retrieve_body( $tts_response );
            if ( ! is_string( $audio_data ) || $audio_data === '' ) {
                return [
                    'url'   => '',
                    'error' => 'empty_audio_body',
                ];
            }

            $audio_base64 = base64_encode( $audio_data );
            if ( ! is_string( $audio_base64 ) || $audio_base64 === '' ) {
                return [
                    'url'   => '',
                    'error' => 'audio_base64_failed',
                ];
            }

            return [
                'url'   => 'data:audio/mpeg;base64,' . $audio_base64,
                'error' => '',
            ];
        } catch ( Throwable $e ) {
            return [
                'url'   => '',
                'error' => 'tts_throwable: ' . sanitize_text_field( $e->getMessage() ),
            ];
        }
    }
}
/**
 * Cleanup old TTS audio files (runs via WP-Cron).
 */
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_cleanup_audio_files_handler' );

if ( ! function_exists( 'nafcorp_cleanup_audio_files_handler' ) ) {
    function nafcorp_cleanup_audio_files_handler() {
        $upload_dir = wp_upload_dir();
        $audio_dir  = $upload_dir['basedir'] . '/nafcorp-ai/';

        if ( is_dir( $audio_dir ) ) {
            $files = glob( $audio_dir . 'audio_*.mp3' );
            $now   = time();
            if ( $files ) {
                foreach ( $files as $file ) {
                    if ( $now - filemtime( $file ) >= 3600 ) {
                        wp_delete_file( $file );
                    }
                }
            }
        }
    }
}
