<?php
/**
 * Streaming answers: the widget shows the answer while the AI writes it.
 *
 * The AI service sends the answer in small pieces (server-sent events).
 * Each piece is passed on to the visitor's browser straight away. When the
 * answer is complete, the normal reply pipeline runs (fallback, guardrail,
 * suggestions, voice, history) and the browser gets the same final data as
 * a normal reply, which replaces the streamed text.
 *
 * If the host buffers output, the visitor simply gets everything at the
 * end. If the browser can't read a stream, it asks without streaming.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_stream_wanted' ) ) {
    /**
     * Whether this chat request should stream its answer.
     *
     * Only OpenAI streams here. Strict mode with a knowledge base does not
     * stream, because an answer without a source is replaced afterwards.
     *
     * @param array  $settings      Live settings.
     * @param string $provider      openai or xai.
     * @param bool   $has_knowledge Knowledge base connected.
     * @return bool
     */
    function nafcorp_stream_wanted( $settings, $provider, $has_knowledge ) {
        if ( empty( $_POST['stream'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the chat handler.
            return false;
        }
        if ( ! nafcorp_setting( $settings, 'streaming' ) || 'openai' !== $provider ) {
            return false;
        }
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return false;
        }
        if ( $has_knowledge && 'strict' === nafcorp_setting( $settings, 'answer_mode' ) ) {
            return false;
        }
        if ( ini_get( 'zlib.output_compression' ) && 'off' !== strtolower( (string) ini_get( 'zlib.output_compression' ) ) ) {
            return false;
        }
        return (bool) apply_filters( 'nafcorp_stream_answers', true, $settings );
    }
}

if ( ! function_exists( 'nafcorp_sse_feed' ) ) {
    /**
     * Read server-sent events from the AI service.
     *
     * @param array    $state    Parser state (buf, final, error). Changed in place.
     * @param string   $chunk    New bytes.
     * @param callable $on_delta Called with each new piece of answer text.
     */
    function nafcorp_sse_feed( array &$state, $chunk, $on_delta ) {
        $state += array( 'buf' => '', 'final' => null, 'error' => null, 'events' => 0 );
        $state['buf'] .= str_replace( "\r\n", "\n", (string) $chunk );

        while ( false !== ( $end = strpos( $state['buf'], "\n\n" ) ) ) {
            $block        = substr( $state['buf'], 0, $end );
            $state['buf'] = (string) substr( $state['buf'], $end + 2 );

            $data = '';
            foreach ( explode( "\n", $block ) as $line ) {
                if ( 0 === strpos( $line, 'data:' ) ) {
                    $data .= ltrim( substr( $line, 5 ) );
                }
            }
            if ( '' === $data || '[DONE]' === $data ) {
                continue;
            }
            $event = json_decode( $data, true );
            if ( ! is_array( $event ) ) {
                continue;
            }
            $state['events']++;
            $type = (string) ( $event['type'] ?? '' );

            if ( 'response.output_text.delta' === $type && isset( $event['delta'] ) && is_string( $event['delta'] ) ) {
                call_user_func( $on_delta, $event['delta'] );
            } elseif ( ( 'response.completed' === $type || 'response.incomplete' === $type ) && isset( $event['response'] ) && is_array( $event['response'] ) ) {
                $state['final'] = $event['response'];
            } elseif ( 'response.failed' === $type ) {
                $err            = $event['response']['error'] ?? array();
                $state['error'] = is_array( $err ) && ! empty( $err['message'] ) ? (string) $err['message'] : __( 'The AI service could not finish the answer.', 'plug-chatbot' );
            } elseif ( 'error' === $type ) {
                $state['error'] = ! empty( $event['message'] ) ? (string) $event['message'] : ( ! empty( $event['error']['message'] ) ? (string) $event['error']['message'] : __( 'The AI service could not finish the answer.', 'plug-chatbot' ) );
            }
        }
    }
}

if ( ! function_exists( 'nafcorp_ai_responses_stream' ) ) {
    /**
     * Ask the AI service for a streamed answer.
     *
     * Returns a response array like wp_remote_post(), whose body is the
     * finished answer as plain JSON, so the caller handles it as usual.
     *
     * @param string   $provider openai or xai.
     * @param array    $payload  Request payload.
     * @param string   $api_key  API key.
     * @param callable $on_delta Called with each new piece of answer text.
     * @return array|WP_Error
     */
    function nafcorp_ai_responses_stream( $provider, array $payload, $api_key, $on_delta ) {
        $payload['stream'] = true;
        $state             = array( 'buf' => '', 'final' => null, 'error' => null, 'events' => 0 );
        $raw               = '';
        $hooked            = false;

        // Read the answer piece by piece as cURL receives it.
        $hook = function ( $handle ) use ( &$state, &$raw, &$hooked, $on_delta ) {
            if ( ! function_exists( 'curl_setopt' ) ) {
                return;
            }
            $hooked = true;
            curl_setopt( // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- streaming needs the cURL write callback.
                $handle,
                CURLOPT_WRITEFUNCTION,
                function ( $ch, $chunk ) use ( &$state, &$raw, $on_delta ) {
                    $code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- inside the core http_api_curl hook, to stream the answer while it is written.
                    if ( $code >= 200 && $code < 300 ) {
                        nafcorp_sse_feed( $state, $chunk, $on_delta );
                    } elseif ( strlen( $raw ) < 65536 ) {
                        $raw .= $chunk;
                    }
                    return strlen( $chunk );
                }
            );
        };

        add_action( 'http_api_curl', $hook, 99 );
        $response = nafcorp_ai_responses_request( $provider, $payload, $api_key );
        remove_action( 'http_api_curl', $hook, 99 );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( ! $hooked ) {
            // Another HTTP transport: the whole stream arrives at the end.
            $raw = (string) wp_remote_retrieve_body( $response );
            if ( $code >= 200 && $code < 300 ) {
                nafcorp_sse_feed( $state, $raw . "\n\n", $on_delta );
            }
        } elseif ( $code >= 200 && $code < 300 && '' !== $state['buf'] ) {
            nafcorp_sse_feed( $state, "\n\n", $on_delta );
        }

        if ( $code >= 200 && $code < 300 ) {
            if ( is_array( $state['final'] ) ) {
                $body = wp_json_encode( $state['final'] );
            } else {
                $code = 502;
                $body = wp_json_encode( array( 'error' => array( 'message' => $state['error'] ? $state['error'] : __( 'The AI service stopped before the answer was finished.', 'plug-chatbot' ) ) ) );
            }
        } else {
            $body = $raw;
        }

        return array(
            'headers'  => array(),
            'body'     => (string) $body,
            'response' => array( 'code' => $code, 'message' => '' ),
            'cookies'  => array(),
            'filename' => null,
        );
    }
}

if ( ! function_exists( 'nafcorp_stream_visible_text' ) ) {
    /**
     * The part of a half-written answer that is safe to show: no source
     * markers, and nothing from the suggested-questions line onwards.
     *
     * @param string $text Answer so far.
     * @return string
     */
    function nafcorp_stream_visible_text( $text ) {
        $text = (string) $text;
        $cut  = strpos( $text, '>>' );
        if ( false !== $cut ) {
            $text = substr( $text, 0, $cut );
        } elseif ( '>' === substr( $text, -1 ) ) {
            $text = substr( $text, 0, -1 );
        }
        $text = preg_replace( '/【[^】]*】/u', '', $text );
        $open = strpos( $text, '【' );
        if ( false !== $open ) {
            $text = substr( $text, 0, $open );
        }
        $text = preg_replace( '/  +/', ' ', $text );
        return ltrim( (string) $text );
    }
}

if ( ! class_exists( 'Nafcorp_Stream_Relay' ) ) {
    /**
     * Passes answer pieces on to the browser as server-sent events.
     */
    class Nafcorp_Stream_Relay {
        /** @var bool Headers sent and output started. */
        private $started = false;
        /** @var string Answer text received so far. */
        private $text = '';
        /** @var string Text already sent to the browser. */
        private $sent = '';
        /** @var bool Stop showing text (guardrail). */
        private $held = false;
        /** @var bool Check the output guardrail. */
        private $guard;

        /**
         * @param bool $guard Check the output guardrail while streaming.
         */
        public function __construct( $guard ) {
            $this->guard = (bool) $guard;
        }

        /** @return bool */
        public function started() {
            return $this->started;
        }

        /**
         * A new piece of answer text.
         *
         * @param string $delta Text.
         */
        public function delta( $delta ) {
            $this->text .= (string) $delta;
            if ( $this->held ) {
                return;
            }
            if ( $this->guard && function_exists( 'nafcorp_output_guardrail' ) ) {
                $check = nafcorp_output_guardrail( $this->text );
                if ( empty( $check['allowed'] ) ) {
                    $this->held = true;
                    if ( '' !== $this->sent ) {
                        $this->sent = '';
                        $this->send( 'reset', array() );
                    }
                    return;
                }
            }
            $visible = nafcorp_stream_visible_text( $this->text );
            if ( strlen( $visible ) <= strlen( $this->sent ) || 0 !== strpos( $visible, $this->sent ) ) {
                return;
            }
            $piece      = substr( $visible, strlen( $this->sent ) );
            $this->sent = $visible;
            $this->send( 'delta', array( 't' => $piece ) );
        }

        /**
         * A new try starts: clear what the browser shows.
         */
        public function reset() {
            $this->text = '';
            $this->held = false;
            if ( '' !== $this->sent ) {
                $this->sent = '';
                $this->send( 'reset', array() );
            }
        }

        /**
         * Send the final reply and end the request.
         *
         * @param array $data Same data as a normal reply.
         */
        public function done( array $data ) {
            $this->send( 'done', array( 'success' => true, 'data' => $data ) );
            exit;
        }

        /**
         * Write one event.
         *
         * @param string $event Event name.
         * @param array  $data  Data.
         */
        private function send( $event, array $data ) {
            if ( ! $this->started ) {
                $this->start();
            }
            echo 'event: ' . esc_attr( $event ) . "\n" . 'data: ' . wp_json_encode( $data ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for the widget, which shows it as text.
            if ( ob_get_level() > 0 ) {
                $status = ob_get_status();
                // Only flush a buffer that allows it (no notice otherwise).
                if ( ! empty( $status['flags'] ) && ( (int) $status['flags'] & PHP_OUTPUT_HANDLER_FLUSHABLE ) ) {
                    ob_flush();
                }
            }
            flush();
        }

        /**
         * Start the event stream.
         */
        private function start() {
            $this->started = true;
            ignore_user_abort( true );
            if ( ! headers_sent() ) {
                status_header( 200 );
                header( 'Content-Type: text/event-stream; charset=utf-8' );
                header( 'Cache-Control: no-cache, no-store, no-transform' );
                header( 'X-Accel-Buffering: no' );
            }
            // Close the output buffers that allow it, so each event goes out at once.
            while ( ob_get_level() > 0 ) {
                $status = ob_get_status();
                if ( empty( $status['flags'] ) || ! ( (int) $status['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
                    break;
                }
                ob_end_flush();
            }
            // Some servers wait for a little data before sending anything.
            echo ':' . str_repeat( ' ', 1024 ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- padding for the event stream, no data.
        }
    }
}
