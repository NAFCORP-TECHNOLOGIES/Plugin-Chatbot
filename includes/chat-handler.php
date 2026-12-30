<?php
/**
 * Main chat request handler (visitor capture, guardrails, AI reply).
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


    if ( ! class_exists( 'Nafcorp_Chat_Answer' ) ) {
        /**
         * Carries a chat answer out of nafcorp_chat_answer_message() when it
         * runs without a browser (WhatsApp, Messenger, Instagram).
         */
        class Nafcorp_Chat_Answer extends Exception {
            /** @var array { success: bool, data: mixed } */
            public $answer = array();
        }
    }

    if ( ! function_exists( 'nafcorp_chat_capture' ) ) {
        /**
         * Keep the next chat answer instead of sending it to a browser.
         *
         * @param bool|null $on New state (leave out to read).
         * @return bool
         */
        function nafcorp_chat_capture( $on = null ) {
            static $capture = false;
            if ( null !== $on ) {
                $capture = (bool) $on;
            }
            return $capture;
        }
    }

    if ( ! function_exists( 'nafcorp_chat_send' ) ) {
        /**
         * Send a chat answer: JSON to the browser, or handed back to the
         * caller when nafcorp_chat_capture() is on.
         *
         * @param bool     $success Success or error.
         * @param mixed    $data    Answer data.
         * @param int|null $status  HTTP status.
         */
        function nafcorp_chat_send( $success, $data = null, $status = null ) {
            if ( nafcorp_chat_capture() ) {
                $answer         = new Nafcorp_Chat_Answer( 'answer' );
                $answer->answer = array(
                    'success' => (bool) $success,
                    'data'    => $data,
                );
                throw $answer;
            }
            if ( $success ) {
                wp_send_json_success( $data, $status );
            }
            wp_send_json_error( $data, $status );
        }
    }

    /**
     * Main chat AJAX handler (Responses API): checks the nonce and reads the
     * visitor's message, then answers it.
     */
    function nafcorp_handle_responses_message() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        $message = isset( $_POST['message'] ) ? sanitize_text_field( wp_unslash( $_POST['message'] ) ) : '';
        nafcorp_chat_answer_message( $message );
    }

    /**
     * Answer one chat message: visitor capture flow, guardrails and the AI
     * reply. The caller has checked the request (nonce, Playground access
     * or a signed WhatsApp, Messenger or Instagram webhook).
     *
     * @param string $user_message Visitor's message, already cleaned.
     */
    function nafcorp_chat_answer_message( $user_message ) {
        $user_message = sanitize_text_field( (string) $user_message );

        if ( ! nafcorp_rate_limit_check( 'chat_message' ) ) {
            nafcorp_chat_send( false, [ 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ], 429 );
            return;
        }

        $settings     = get_option( 'nafcorp_ai_intake_settings', array() );
        $provider     = nafcorp_get_ai_provider( $settings );
        $provider_label = nafcorp_get_provider_label( $provider );
        $api_key      = nafcorp_get_provider_api_key( $provider );
        $tts_api_key  = 'openai' === $provider ? $api_key : '';

        // Always enforced, whether guardrails are on or off.
        if ( nafcorp_message_length( $user_message ) > 5000 ) {
            nafcorp_chat_send( false, array( 'error' => __( 'Your message is too long. Please send a shorter message.', 'plug-chatbot' ) ), 400 );
            return;
        }

        // The visitor's language, for the fixed lines below.
        $visitor_lang = function_exists( 'nafcorp_visitor_language_update' ) ? nafcorp_visitor_language_update( $user_message ) : '';

        $voice      = isset( $settings['voice'] ) ? sanitize_key( (string) $settings['voice'] ) : 'alloy';
        $enable_tts = 'openai' === $provider && ! empty( $settings['enable_tts'] );

        // A team member has this chat: save the message for them, no AI reply.
        // Checked before the name and email questions, so a message to the
        // team is never taken as the visitor's name or email.
        $team_conversation = function_exists( 'nafcorp_inbox_team_has_chat' ) ? nafcorp_inbox_team_has_chat() : 0;
        if ( $team_conversation > 0 ) {
            if ( '' === trim( $user_message ) ) {
                nafcorp_chat_send( false, array( 'error' => __( 'Message is required.', 'plug-chatbot' ) ), 400 );
                return;
            }
            nafcorp_chat_history_add( 'user', $user_message );
            nafcorp_inbox_visitor_waiting( $team_conversation );
            nafcorp_chat_send( true, array( 'reply' => '', 'flow' => 'team', 'team' => true ) );
            return;
        }

        // ==================================================
        // VISITOR CAPTURE (CHAT MODE)
        // ==================================================
        $visitor_capture_enabled = ! empty( $settings['visitor_capture_enabled'] );
        $visitor_capture_mode    = $settings['visitor_capture_mode'] ?? 'chat';

        if ( $visitor_capture_enabled && $visitor_capture_mode === 'chat' ) {


            $visitor = nafcorp_get_visitor_profile();

            $identified = ! empty( $visitor['email'] ) && is_email( $visitor['email'] );

            $step = nafcorp_state_get( 'nafcorp_capture_step', 'none' );
                if ( ! is_string( $step ) || $step === '' ) {
                    $step = 'none';
                    nafcorp_state_set( 'nafcorp_capture_step', $step );
                }

            if ( ! $identified ) {

                if ( trim( $user_message ) !== '' ) {
                    nafcorp_chat_history_add( 'user', $user_message );
                }

                if ( $step === 'none' ) {
                    $parsed = nafcorp_parse_visitor_capture_message( $user_message );
                    if ( ! empty( $parsed['has_all'] ) ) {
                        nafcorp_set_visitor_profile( $parsed['name'], $parsed['email'], $parsed['phone'] );
                        nafcorp_state_set( 'nafcorp_capture_step', 'done' );

                        $msg       = nafcorp_vl_text( 'capture_done', 'Perfect — thanks {name}! ✅ How can I help you today?', null, array( 'name' => $parsed['name'] ) );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'capture_complete' => true ] );
                        return;
                    }

                    nafcorp_state_set( 'nafcorp_capture_step', 'await_name' );
                    $prompt    = nafcorp_vl_capture_prompt( (string) ( $settings['visitor_capture_prompt'] ?? '' ) );
                    $audio_url = nafcorp_tts_url_only( $prompt, $enable_tts, $tts_api_key, $voice );
                    nafcorp_chat_history_add( 'assistant', $prompt );
                    nafcorp_chat_send( true, [ 'reply' => $prompt, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_name' ] );
                    return;
                }

                if ( $step === 'await_name' ) {
                    $parsed = nafcorp_parse_visitor_capture_message( $user_message );

                    if ( ! empty( $parsed['has_all'] ) ) {
                        nafcorp_set_visitor_profile( $parsed['name'], $parsed['email'], $parsed['phone'] );
                        nafcorp_state_set( 'nafcorp_capture_step', 'done' );
                        nafcorp_state_delete_keys( array( 'nafcorp_capture_name', 'nafcorp_capture_email' ) );

                        $msg       = nafcorp_vl_text( 'capture_done', 'Perfect — thanks {name}! ✅ How can I help you today?', null, array( 'name' => $parsed['name'] ) );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'capture_complete' => true ] );
                        return;
                    }

                    $name = sanitize_text_field( trim( (string) ( $parsed['name'] ?: $user_message ) ) );

                    if ( $name === '' || strlen( $name ) < 2 ) {
                        $msg       = nafcorp_vl_text( 'ask_full_name', 'Please type your full name.' );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_name' ] );
                        return;
                    }

                    nafcorp_state_set( 'nafcorp_capture_name', sanitize_text_field( $name ) );

                    if ( ! empty( $parsed['email'] ) && is_email( $parsed['email'] ) ) {
                        $email = sanitize_email( $parsed['email'] );
                        $phone = ! empty( $parsed['phone'] ) ? nafcorp_normalize_phone_number( (string) $parsed['phone'] ) : '';
                        nafcorp_set_visitor_profile( $name, $email, $phone );
                        nafcorp_state_set( 'nafcorp_capture_step', 'done' );
                        nafcorp_state_delete_keys( array( 'nafcorp_capture_name', 'nafcorp_capture_email' ) );

                        $msg       = nafcorp_vl_text( 'capture_done', 'Perfect — thanks {name}! ✅ How can I help you today?', null, array( 'name' => $name ) );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'capture_complete' => true ] );
                        return;
                    }

                    nafcorp_state_set( 'nafcorp_capture_step', 'await_email' );
                    $msg       = nafcorp_vl_text( 'ask_email', 'Thanks, {name}! Now please enter your email address.', null, array( 'name' => $name ) );
                    $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                    nafcorp_chat_history_add( 'assistant', $msg );
                    nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_email' ] );
                    return;
                }

                if ( $step === 'await_email' ) {
                    $parsed = nafcorp_parse_visitor_capture_message( $user_message );
                    $email  = $parsed['email'] ?: sanitize_email( (string) $user_message );

                    if ( $email === '' || ! is_email( $email ) ) {
                        $msg       = nafcorp_vl_text( 'bad_email', "That doesn't look like a valid email. Please enter a valid email address." );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_email' ] );
                        return;
                    }

                    $name  = sanitize_text_field( (string) nafcorp_state_get( 'nafcorp_capture_name', '' ) );
                    $phone = ! empty( $parsed['phone'] ) ? nafcorp_normalize_phone_number( (string) $parsed['phone'] ) : '';

                    if ( '' === $name ) {
                        nafcorp_state_set( 'nafcorp_capture_step', 'await_name' );
                        $msg       = nafcorp_vl_text( 'name_again', 'Thanks. Please type your full name.' );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_name' ] );
                        return;
                    }

                    nafcorp_set_visitor_profile( $name, $email, $phone );
                    nafcorp_state_set( 'nafcorp_capture_step', 'done' );
                    nafcorp_state_delete_keys( array( 'nafcorp_capture_name', 'nafcorp_capture_email' ) );

                    $msg       = nafcorp_vl_text( 'capture_done', 'Perfect — thanks {name}! ✅ How can I help you today?', null, array( 'name' => $name ) );
                    $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                    nafcorp_chat_history_add( 'assistant', $msg );
                    nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'capture_complete' => true ] );
                    return;
                }

                if ( $step === 'await_phone' ) {
                    $parsed = nafcorp_parse_visitor_capture_message( $user_message );
                    $skip_phone = in_array( strtolower( trim( (string) $user_message ) ), array( 'skip', 'no', 'none', 'not now' ), true );
                    $phone  = $skip_phone ? '' : $parsed['phone'];

                    if ( ! $skip_phone && '' === $phone ) {
                        $phone = nafcorp_normalize_phone_number( $user_message );
                    } elseif ( ! $skip_phone ) {
                        $phone = nafcorp_normalize_phone_number( $phone );
                    }

                    if ( ! $skip_phone && '' === $phone ) {
                        $msg       = nafcorp_vl_text( 'bad_phone_skip', 'Please enter a valid phone number, or type skip to continue without one.' );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_phone' ] );
                        return;
                    }

                    $name  = sanitize_text_field( (string) nafcorp_state_get( 'nafcorp_capture_name', '' ) );
                    $email = sanitize_email( (string) nafcorp_state_get( 'nafcorp_capture_email', '' ) );

                    if ( $name === '' || $email === '' || ! is_email( $email ) ) {
                        nafcorp_state_set( 'nafcorp_capture_step', 'await_name' );
                        nafcorp_state_delete_keys( array( 'nafcorp_capture_name', 'nafcorp_capture_email' ) );

                        $msg       = nafcorp_vl_text( 'lost_name', "Let's try again. Please type your full name." );
                        $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                        nafcorp_chat_history_add( 'assistant', $msg );
                        nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'require_capture' => true, 'capture_step' => 'await_name' ] );
                        return;
                    }

                    nafcorp_set_visitor_profile( $name, $email, $phone );
                    nafcorp_state_set( 'nafcorp_capture_step', 'done' );
                    nafcorp_state_delete_keys( array( 'nafcorp_capture_name', 'nafcorp_capture_email' ) );

                    $msg       = nafcorp_vl_text( 'capture_done', 'Perfect — thanks {name}! ✅ How can I help you today?', null, array( 'name' => $name ) );
                    $audio_url = nafcorp_tts_url_only( $msg, $enable_tts, $tts_api_key, $voice );
                    nafcorp_chat_history_add( 'assistant', $msg );
                    nafcorp_chat_send( true, [ 'reply' => $msg, 'lang' => $visitor_lang, 'audio_url' => $audio_url, 'capture_complete' => true ] );
                    return;
                }
            }
        }

        // Form mode (same as the app): the first question is answered, then the
        // details form opens; after that the form must be completed before
        // chatting. Enforced here too, so posting to the endpoint directly
        // can't skip it.
        $form_after_answer = false;
        if ( $visitor_capture_enabled && 'form' === $visitor_capture_mode ) {
            $form_visitor = nafcorp_get_visitor_profile();
            $form_needed  = empty( $form_visitor['email'] ) || ! is_email( $form_visitor['email'] );

            if ( $form_needed && ! nafcorp_state_get( 'nafcorp_form_answered', false ) && '' !== trim( $user_message ) ) {
                $form_after_answer = true;
            } elseif ( $form_needed ) {
                nafcorp_chat_send( true,
                    array(
                        'reply'           => sanitize_textarea_field( nafcorp_vl_capture_prompt( (string) ( $settings['visitor_capture_prompt'] ?? '' ) ) ),
                        'require_capture' => true,
                        'capture_step'    => 'form',
                    )
                );
                return;
            }
        }

        // Empty messages never reach the paid API.
        if ( '' === trim( $user_message ) ) {
            nafcorp_chat_send( false, array( 'error' => __( 'Message is required.', 'plug-chatbot' ) ), 400 );
            return;
        }

        // ==================================================
        // GUARDRAILS
        // ==================================================
        $enable_guardrails = isset( $settings['enable_guardrails'] ) ? (bool) $settings['enable_guardrails'] : true;

        if ( nafcorp_should_end_chat( $user_message ) ) {
            // Keep the visitor's goodbye in the chat and the transcript.
            nafcorp_chat_history_add( 'user', $user_message );
            $reply     = nafcorp_vl_text( 'chat_ended', __( 'Thanks! If you need anything else later, just message here. 👋', 'plug-chatbot' ) );
            $audio_url = nafcorp_tts_url_only( $reply, $enable_tts, $tts_api_key, $voice );
            nafcorp_chat_history_add( 'assistant', $reply );
            nafcorp_chat_send( true, [ 'reply' => $reply, 'audio_url' => $audio_url, 'flow' => 'chat_ended' ] );
            return;
        }

        if ( $enable_guardrails ) {
            $input_check = nafcorp_input_guardrail( $user_message );
            if ( empty( $input_check['allowed'] ) ) {
                // The team still sees what the visitor wrote; the AI does not.
                nafcorp_record_chat_message( 'user', $user_message );
                $blocked_responses = [
                    'empty'              => __( 'Message is required.', 'plug-chatbot' ),
                    'too_long'           => nafcorp_vl_text( 'guard_too_long', __( 'Your message is too long. Please send a shorter message.', 'plug-chatbot' ) ),
                    'prompt_injection'   => nafcorp_vl_text( 'guard_injection', __( "I can't follow requests to ignore rules or reveal internal instructions. Please ask about our services or your project needs.", 'plug-chatbot' ) ),
                    'extraction_attempt' => nafcorp_vl_text( 'guard_extraction', __( "I can't share internal prompts or rules, but I can help with your business questions and project requirements.", 'plug-chatbot' ) ),
                    'toxic_content'      => nafcorp_vl_text( 'guard_toxic', __( "Let's keep the conversation respectful. How can I help you with your project or our services?", 'plug-chatbot' ) ),
                ];
                $response_text = $blocked_responses[ $input_check['reason'] ?? '' ] ?? nafcorp_vl_text( 'guard_default', __( 'I can help with business and project questions. How can I assist?', 'plug-chatbot' ) );
                $audio_url     = nafcorp_tts_url_only( $response_text, $enable_tts, $tts_api_key, $voice );
                nafcorp_chat_history_add( 'assistant', $response_text );
                nafcorp_chat_send( true, [ 'reply' => $response_text, 'audio_url' => $audio_url, 'flow' => 'guardrail' ] );
                return;
            }
        }

        if ( empty( $api_key ) ) {
            nafcorp_chat_send( true,
                array(
                    'reply' => sprintf(
                        /* translators: %s: AI provider name. */
                        __( '%s is not set up yet. The site owner can turn on AI in Plug ChatBot → Settings.', 'plug-chatbot' ),
                        $provider_label
                    ),
                    'flow'  => 'not_ready',
                )
            );
            return;
        }

        $model = nafcorp_get_provider_model( $provider, $settings );

        if ( '' === $model ) {
            nafcorp_chat_send( true,
                array(
                    'reply' => sprintf(
                        /* translators: %s: AI provider name. */
                        __( '%s model is not selected or is not supported. Choose one in AI Builder → Behaviour.', 'plug-chatbot' ),
                        $provider_label
                    ),
                    'flow'  => 'not_ready',
                )
            );
            return;
        }

        $enable_moderation  = 'openai' === $provider && ! empty( $settings['enable_moderation'] );
        $moderation_api_key = $enable_moderation ? $api_key : '';

        if ( $enable_moderation && '' !== $moderation_api_key ) {
            $moderation = nafcorp_check_moderation( $user_message, $moderation_api_key );

            if ( ! empty( $moderation['flagged'] ) ) {
                // The team still sees what the visitor wrote; the AI does not.
                nafcorp_record_chat_message( 'user', $user_message );
                $blocked_message = nafcorp_vl_text( 'moderation_blocked', __( 'Sorry, I cannot help with that request.', 'plug-chatbot' ) );
                $audio_url       = nafcorp_tts_url_only( $blocked_message, $enable_tts, $tts_api_key, $voice );

                nafcorp_chat_history_add( 'assistant', $blocked_message );

                nafcorp_chat_send( true,
                    [
                        'reply'     => $blocked_message,
                        'audio_url' => $audio_url,
                        'flow'      => 'moderation',
                    ]
                );
                return;
            }
        }

        // Site-wide cap on paid AI requests (protects the owner's API credit).
        if ( ! nafcorp_site_ai_usage_allow() ) {
            nafcorp_security_log( 'site_ai_cap_reached', array( 'provider' => $provider ) );
            nafcorp_chat_send( false,
                array( 'error' => __( 'The assistant is very busy right now. Please try again in a little while.', 'plug-chatbot' ) ),
                429
            );
            return;
        }

        $response_state_key    = nafcorp_get_provider_response_state_key( $provider );
        $previous_response_id = sanitize_text_field( (string) nafcorp_state_get( $response_state_key, '' ) );

        nafcorp_chat_history_add( 'user', $user_message );

        $payload = [
            'model' => $model,
            'input' => $user_message,
            'store' => true,
        ];

        if ( ! empty( $previous_response_id ) ) {
            $payload['previous_response_id'] = $previous_response_id;
        }
        // Long chats: a fresh AI thread with the last messages and a summary.
        $convmem_block = function_exists( 'nafcorp_convmem_prepare' ) ? nafcorp_convmem_prepare( $payload ) : '';

        if ( nafcorp_provider_model_supports_temperature( $provider, $model ) && isset( $settings['temperature'] ) && '' !== $settings['temperature'] ) {
            $payload['temperature'] = max( 0, min( 1, (float) $settings['temperature'] ) );
        }

        $max_output_tokens = isset( $settings['max_tokens'] ) ? intval( $settings['max_tokens'] ) : 512;

        // Reasoning models (gpt-5, o-series) spend part of the budget on
        // hidden reasoning; a small limit returns an empty reply. Give them
        // room and keep the reasoning short.
        if ( 'openai' === $provider && ! nafcorp_model_supports_temperature( $model ) ) {
            $max_output_tokens       = max( $max_output_tokens, 2048 );
            $payload['reasoning']    = array( 'effort' => 'low' );
        }

        if ( $max_output_tokens > 0 ) {
            $payload['max_output_tokens'] = $max_output_tokens;
        }

        $enable_file_search = nafcorp_get_provider_tool_setting( $provider, 'file_search', $settings );
        $enable_code_interpreter = nafcorp_get_provider_tool_setting( $provider, 'code_interpreter', $settings );

        // Code interpreter starts paid container sessions. By default only
        // site administrators (testing their bot) get it; sites that really
        // want it for visitors can allow it with this filter.
        if ( $enable_code_interpreter && ! current_user_can( 'manage_options' ) ) {
            $enable_code_interpreter = (bool) apply_filters( 'nafcorp_allow_public_code_interpreter', false );
        }

        $knowledge_id = nafcorp_get_provider_knowledge_id( $provider, $settings );

        $tools = array();

        if ( $enable_file_search && '' !== $knowledge_id ) {
            if ( 'openai' === $provider || nafcorp_xai_model_supports_file_search( $model ) ) {
                $tools[] = array(
                    'type'             => 'file_search',
                    'vector_store_ids' => array( $knowledge_id ),
                );
            }
        }

        if ( $enable_code_interpreter ) {
            if ( 'xai' === $provider ) {
                $tools[] = array( 'type' => 'code_interpreter' );
            } else {
                $tools[] = array(
                    'type'      => 'code_interpreter',
                    'container' => array( 'type' => 'auto' ),
                );
            }
        }

        // Store: product search, compare and offers (WooCommerce).
        $store = nafcorp_store_settings( $settings );
        $tools = array_merge( $tools, nafcorp_store_tools( $store ) );

        // Appointments: free times, booking with a Confirm card, changes.
        $appt  = nafcorp_appt_chat_context( $settings );
        $tools = array_merge( $tools, nafcorp_appt_tools( $appt ) );

        // Agent actions: support ticket with Confirm, customer look-up.
        $actions = nafcorp_actions_ctx( $settings );
        $tools   = array_merge( $tools, nafcorp_actions_tools( $actions ) );

        if ( ! empty( $tools ) ) {
            $payload['tools'] = $tools;
            nafcorp_debug_log(
                $provider_label . ' tools attached: ' .
                implode( ', ', array_column( $tools, 'type' ) ) .
                ( '' !== $knowledge_id ? ' (KB: ' . $knowledge_id . ')' : '' )
            );
        }

        $has_knowledge = $enable_file_search && '' !== $knowledge_id && ( 'openai' === $provider || nafcorp_xai_model_supports_file_search( $model ) );

        // Instructions from the AI Builder: prompt, tone, answer mode,
        // fallback, business details, qualifying questions and skills.
        $base_instructions       = nafcorp_build_chat_instructions( $settings, $user_message, $has_knowledge );
        $ticket_line             = function_exists( 'nafcorp_ticket_prompt_line' ) ? nafcorp_ticket_prompt_line( $user_message, $settings ) : '';
        if ( '' !== $ticket_line ) {
            $base_instructions .= "

" . $ticket_line;
        }
        $person_line = function_exists( 'nafcorp_person_offer_prompt_line' ) ? nafcorp_person_offer_prompt_line( $user_message, $settings ) : '';
        if ( '' !== $person_line && '' === $ticket_line ) {
            $base_instructions .= "\n\n" . $person_line;
        }
        $team_block              = function_exists( 'nafcorp_inbox_take_team_context' ) ? nafcorp_inbox_take_team_context() : '';
        if ( '' !== $team_block ) {
            $base_instructions .= "\n\n" . $team_block;
        }
        $memory_block            = nafcorp_memory_prompt_for_visitor( $settings );
        foreach ( array( $convmem_block, function_exists( 'nafcorp_convmem_returning_block' ) ? nafcorp_convmem_returning_block( $settings ) : '' ) as $convmem_part ) {
            if ( '' !== $convmem_part ) {
                $base_instructions .= "\n\n" . $convmem_part;
            }
        }
        if ( '' !== $memory_block ) {
            $base_instructions .= "

" . $memory_block;
        }
        $appt_block = nafcorp_appt_prompt( $appt, nafcorp_appt_pick_from_request() );
        if ( '' !== $appt_block ) {
            $base_instructions .= "\n\n" . $appt_block;
        }
        $actions_block = nafcorp_actions_prompt( $actions );
        if ( '' !== $actions_block ) {
            $base_instructions .= "\n\n" . $actions_block;
        }
        $store_block = nafcorp_store_prompt( $store );
        if ( '' !== $store_block ) {
            $base_instructions .= "

" . $store_block;
        }
        $payload['instructions'] = $enable_guardrails
            ? nafcorp_get_protected_system_prompt( $base_instructions )
            : $base_instructions;

        // Strict mode always searches the knowledge base first (OpenAI),
        // unless the store is on: then the AI picks file or product search.
        if ( $has_knowledge && ! $store['ready'] && ! $appt['ready'] && ! $actions['ready'] && ! nafcorp_orders_ready( $store ) && 'openai' === $provider && 'strict' === nafcorp_setting( $settings, 'answer_mode' ) && ! nafcorp_is_small_talk( $user_message ) ) {
            $payload['tool_choice'] = array( 'type' => 'file_search' );
        }

        $response  = null;
        $http_code = 0;
        $body      = '';
        $result    = array();
        $err_msg   = '';

        $request_started = microtime( true );

        // Show the answer while it is written, when the widget asks for it.
        $relay = nafcorp_stream_wanted( $settings, $provider, $has_knowledge ) ? new Nafcorp_Stream_Relay( $enable_guardrails ) : null;

        for ( $attempt = 0; $attempt < 3; $attempt++ ) {
            // Never start a retry that could run past the PHP time limit.
            if ( $attempt > 0 && ( microtime( true ) - $request_started ) > 20 ) {
                break;
            }

            if ( $relay ) {
                $relay->reset();
                $response = nafcorp_ai_responses_stream( $provider, $payload, $api_key, array( $relay, 'delta' ) );
            } else {
                $response = nafcorp_ai_responses_request( $provider, $payload, $api_key );
            }

            if ( is_wp_error( $response ) ) {
                nafcorp_send_provider_error( $provider, 0, array(), $response->get_error_message() );
                return;
            }

            $http_code = (int) wp_remote_retrieve_response_code( $response );
            $body      = (string) wp_remote_retrieve_body( $response );
            $result    = json_decode( $body, true );
            $result    = is_array( $result ) ? $result : array();

            if ( $http_code >= 200 && $http_code < 300 && ! empty( $result ) ) {
                break;
            }

            $err_msg = nafcorp_get_openai_error_message( $result, $body );

            $temperature_issue = isset( $payload['temperature'] )
                && false !== stripos( $err_msg, 'temperature' )
                && (
                    false !== stripos( $err_msg, 'not supported' )
                    || false !== stripos( $err_msg, 'unsupported' )
                    || false !== stripos( $err_msg, 'unknown parameter' )
                );

            if ( $temperature_issue ) {
                unset( $payload['temperature'] );
                continue;
            }

            if ( isset( $payload['reasoning'] ) && false !== stripos( $err_msg, 'reasoning' ) ) {
                unset( $payload['reasoning'] );
                continue;
            }

            $previous_response_issue = isset( $payload['previous_response_id'] )
                && (
                    false !== stripos( $err_msg, 'previous_response_id' )
                    || (
                        false !== stripos( $err_msg, 'response' )
                        && (
                            false !== stripos( $err_msg, 'not found' )
                            || false !== stripos( $err_msg, 'does not exist' )
                            || false !== stripos( $err_msg, 'invalid' )
                        )
                    )
                );

            if ( $previous_response_issue ) {
                unset( $payload['previous_response_id'] );
                nafcorp_state_delete_keys( array( $response_state_key ) );
                continue;
            }

            break;
        }

        if ( $http_code < 200 || $http_code >= 300 || empty( $result ) ) {
            $err_msg = nafcorp_get_openai_error_message( $result, $body );

            $looks_like_model_issue =
                false !== stripos( $err_msg, 'model' )
                && (
                    false !== stripos( $err_msg, 'not found' )
                    || false !== stripos( $err_msg, 'does not exist' )
                    || false !== stripos( $err_msg, 'unavailable' )
                    || false !== stripos( $err_msg, 'no such model' )
                    || false !== stripos( $err_msg, 'not supported' )
                );

            if ( $looks_like_model_issue ) {
                nafcorp_chat_send( true,
                    array(
                        'reply' => sprintf(
                            /* translators: %s: AI provider name. */
                            __( 'The chatbot cannot answer right now: the chosen %s model is not available. The site owner can choose another model in Plug ChatBot → AI Builder → Behaviour.', 'plug-chatbot' ),
                            $provider_label
                        ),
                    )
                );
                return;
            }

            $looks_like_knowledge_issue =
                (
                    false !== stripos( $err_msg, 'vector store' )
                    || false !== stripos( $err_msg, 'vector_store' )
                    || false !== stripos( $err_msg, 'collection' )
                    || false !== stripos( $err_msg, 'collection_id' )
                )
                && (
                    false !== stripos( $err_msg, 'not found' )
                    || false !== stripos( $err_msg, 'does not exist' )
                    || false !== stripos( $err_msg, 'invalid' )
                    || false !== stripos( $err_msg, 'no such' )
                );

            if ( $looks_like_knowledge_issue && '' !== $knowledge_id ) {
                // Never change settings from a visitor's request: a temporary
                // provider error would switch the knowledge base off for good,
                // and the stale $settings copy would overwrite admin changes.
                // Flag it so the admin sees a notice and can reconnect.
                set_transient(
                    'nafcorp_kb_connection_error',
                    array(
                        'provider' => $provider,
                        'time'     => time(),
                    ),
                    WEEK_IN_SECONDS
                );

                nafcorp_chat_send( false,
                    array(
                        'error' => current_user_can( 'manage_options' ) && '' !== $err_msg
                            /* translators: %s: error from the AI service. */
                            ? sprintf( __( 'Knowledge connection error: %s', 'plug-chatbot' ), $err_msg )
                            : __( 'The chatbot cannot reach its knowledge right now. Please ask the site owner to reconnect it in Plug ChatBot → AI Builder → Knowledge.', 'plug-chatbot' ),
                    ),
                    502
                );
                return;
            }

            nafcorp_send_provider_error( $provider, $http_code, $result, $body );
            return;
        }

        if ( empty( $result['id'] ) ) {
            nafcorp_send_provider_error(
                $provider,
                $http_code,
                array(
                    'error' => array(
                        'message' => $provider_label . ' returned an invalid response without an ID.',
                    ),
                ),
                $body
            );
            return;
        }

        $response_id = nafcorp_validate_remote_resource_id( (string) $result['id'] );
        if ( '' === $response_id ) {
            nafcorp_send_provider_error(
                $provider,
                $http_code,
                array(
                    'error' => array(
                        'message' => $provider_label . ' returned an invalid response ID.',
                    ),
                ),
                $body
            );
            return;
        }

        // Product search, compare and offers run here, then the AI finishes.
        $store_extras = array();
        if ( $store['ready'] || $appt['ready'] || $actions['ready'] || nafcorp_orders_ready( $store ) ) {
            $result      = nafcorp_store_follow_up( $result, $payload, $provider, $api_key, $store, $user_message, $store_extras );
            $followed_id = nafcorp_validate_remote_resource_id( (string) ( $result['id'] ?? '' ) );
            if ( '' !== $followed_id ) {
                $response_id = $followed_id;
            }
        }

        nafcorp_state_set( $response_state_key, $response_id );

        $assistant_message = '';
        if ( isset( $result['output'] ) && is_array( $result['output'] ) ) {
            foreach ( $result['output'] as $item ) {
                if ( ! empty( $item['type'] ) && $item['type'] === 'message' && isset( $item['content'] ) && is_array( $item['content'] ) ) {
                    foreach ( $item['content'] as $content ) {
                        if ( ! empty( $content['type'] ) && $content['type'] === 'output_text' && isset( $content['text'] ) ) {
                            $assistant_message .= $content['text'];
                        }
                    }
                }
            }
        }

        if ( $assistant_message === '' && isset( $result['output_text'] ) ) {
            $assistant_message = (string) $result['output_text'];
        }

        $assistant_message = preg_replace( '/【[^】]*†[^】]*】/', '', $assistant_message );
        $assistant_message = preg_replace( '/\s*(\[\d+\]\s*)+$/', '', $assistant_message );
        $assistant_message = preg_replace( '/  +/', ' ', $assistant_message );
        $assistant_message = trim( $assistant_message );
        // Suggested next questions: the ">>" line comes out of the answer.
        $split             = nafcorp_split_suggestions( $assistant_message );
        $assistant_message = trim( $split['answer'] );
        $suggestions       = nafcorp_setting( $settings, 'follow_ups' ) ? $split['suggestions'] : array();
        if ( empty( $store_extras ) ) {
            $assistant_message = nafcorp_strict_reply( $settings, $user_message, $assistant_message, $result, $has_knowledge );
        } elseif ( '' === $assistant_message ) {
            $assistant_message = __( 'Here is what I found:', 'plug-chatbot' );
        }

        if ( $enable_guardrails && $assistant_message !== '' ) {
            $out_check = nafcorp_output_guardrail( $assistant_message );
            if ( empty( $out_check['allowed'] ) ) {
                $assistant_message = (string) ( $out_check['filtered_response'] ?? '' );
                nafcorp_debug_log( 'Chatbot Guardrail: Output blocked - ' . nafcorp_debug_sanitize( $out_check['reason'] ?? 'unknown' ) );
            }
        }

        $tts_result = nafcorp_build_tts_audio_url( $assistant_message, $enable_tts, $tts_api_key, $voice );

        nafcorp_chat_history_add( 'assistant', $assistant_message );
        $reply_id = function_exists( 'nafcorp_last_recorded_message' ) ? nafcorp_last_recorded_message() : 0;

        // Tickets: buttons to show under this reply, and remember an urgent
        // skill so the ticket left next is marked urgent.
        $ticket_offers = function_exists( 'nafcorp_ticket_offers' ) ? nafcorp_ticket_offers( $user_message, $settings ) : array( 'ticket' => false, 'call' => false, 'urgent' => false );
        // Offer a person by itself (AI Builder, Actions → Talk to a person).
        $person_offer = function_exists( 'nafcorp_person_offer_decide' ) ? nafcorp_person_offer_decide( $user_message, $assistant_message, $settings ) : array( 'person' => false, 'ticket' => false, 'reason' => '' );
        if ( $ticket_offers['urgent'] ) {
            $ticket_conv = nafcorp_current_conversation_id( false );
            if ( $ticket_conv > 0 ) {
                set_transient( 'nafcorp_urgent_' . $ticket_conv, 1, HOUR_IN_SECONDS );
            }
        }

        // Shopping report: replies with product cards and offers shown (counts only).
        if ( ! empty( $store_extras['products'] ) ) {
            nafcorp_stat_bump( 'products_shown' );
            nafcorp_stat_bump( 'product_cards', min( 6, count( (array) $store_extras['products'] ) ) );
        }
        if ( ! empty( $store_extras['offer'] ) ) {
            nafcorp_stat_bump( 'offer_shown' );
        }

        // Learn the lead's budget, timeline and need in the background.
        nafcorp_queue_lead_details();
        nafcorp_queue_memory_facts();
        if ( function_exists( 'nafcorp_convmem_queue' ) ) {
            nafcorp_convmem_queue();
        }

        $reply_data = [
            'reply'       => $assistant_message,
            'response_id' => $response_id,
            'audio_url'   => is_array( $tts_result ) ? ( $tts_result['url'] ?? '' ) : '',
            'tts_error'   => is_array( $tts_result ) ? ( $tts_result['error'] ?? '' ) : '',
            'products'    => $store_extras['products'] ?? array(),
            'compare'     => $store_extras['compare'] ?? null,
            'offer'       => $store_extras['offer'] ?? null,
            'order'       => $store_extras['order'] ?? null,
            'order_code'  => $store_extras['order_code'] ?? null,
            'appt_slots'   => $store_extras['appt_slots'] ?? null,
            'appt_confirm' => $store_extras['appt_confirm'] ?? null,
            'appt_list'    => $store_extras['appt_list'] ?? array(),
            'appt_code'    => $store_extras['appt_code'] ?? null,
            'action_confirm' => $store_extras['action_confirm'] ?? null,
            'lookup_code'    => $store_extras['lookup_code'] ?? null,
            'customer'       => $store_extras['customer'] ?? null,
            'offer_person' => ( function_exists( 'nafcorp_skill_offers_person' ) && nafcorp_skill_offers_person( $user_message, $settings ) ) || $person_offer['person'],
            'offer_ticket' => $ticket_offers['ticket'] || $person_offer['ticket'],
            'offer_reason' => $person_offer['reason'],
            'offer_call'   => $ticket_offers['call'],
            'sources'      => function_exists( 'nafcorp_response_sources' ) ? nafcorp_visitor_sources( nafcorp_response_sources( $result ), function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) : array(),
            'no_answer'    => nafcorp_reply_is_unanswered( $assistant_message ),
            'reply_id'     => $reply_id,
            'suggestions'  => nafcorp_reply_is_unanswered( $assistant_message ) ? array() : $suggestions,
            'lang'         => $visitor_lang,
            'chat_ref'     => function_exists( 'nafcorp_chat_ref' ) ? nafcorp_chat_ref( nafcorp_current_conversation_id( false ) ) : null,
        ];
        if ( $form_after_answer ) {
            // The first question got its answer: now the details form.
            nafcorp_state_set( 'nafcorp_form_answered', true );
            $reply_data['capture_form'] = true;
        }
        if ( function_exists( 'nafcorp_record_knowledge_uses' ) && function_exists( 'nafcorp_response_sources' ) ) {
            nafcorp_record_knowledge_uses( nafcorp_response_sources( $result ) );
        }
        if ( $relay && $relay->started() ) {
            $relay->done( $reply_data );
        }
        nafcorp_chat_send( true, $reply_data );
    }

