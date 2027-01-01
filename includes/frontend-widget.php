<?php
/**
 * Admin menu hook, chat widget scripts, shortcode and widget markup.
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_widget_opening_message' ) ) {
    /**
     * The chatbot's opening line: the one set in AI Builder (line breaks
     * kept), or a translatable default when it is empty.
     *
     * @param array $settings Chat settings.
     * @return string
     */
    function nafcorp_widget_opening_message( $settings ) {
        $text = trim( sanitize_textarea_field( (string) ( is_array( $settings ) ? ( $settings['opening_message'] ?? '' ) : '' ) ) );
        return '' !== $text ? $text : __( 'How can I help you today?', 'plug-chatbot' );
    }
}


    add_action( 'admin_menu',         'nafcorp_app_register_menu' );
    add_action( 'wp_enqueue_scripts', 'nafcorp_ai_intake_enqueue_scripts' );
    add_shortcode( 'nafcorp_ai_intake', 'nafcorp_ai_intake_shortcode' );

    add_action( 'wp_ajax_nafcorp_chat_message',                  'nafcorp_handle_responses_message' );
    add_action( 'wp_ajax_nopriv_nafcorp_chat_message',           'nafcorp_handle_responses_message' );
    add_action( 'wp_ajax_nafcorp_log_frontend_event',            'nafcorp_log_frontend_event' );
    add_action( 'wp_ajax_nopriv_nafcorp_log_frontend_event',     'nafcorp_log_frontend_event' );
    add_action( 'wp_ajax_nafcorp_visitor_capture_submit',        'nafcorp_visitor_capture_submit' );
    add_action( 'wp_ajax_nopriv_nafcorp_visitor_capture_submit', 'nafcorp_visitor_capture_submit' );
    add_action( 'wp_ajax_nafcorp_get_chat_nonce',               'nafcorp_get_chat_nonce' );
    add_action( 'wp_ajax_nopriv_nafcorp_get_chat_nonce',        'nafcorp_get_chat_nonce' );

    // ----------------------------------------------------------
    // Free-only function definitions
    // ----------------------------------------------------------

    function nafcorp_ai_intake_shortcode() {
        global $nafcorp_shortcode_rendered;
        $nafcorp_shortcode_rendered = true;

        // The shortcode always shows the chat, even on pages the Install
        // step leaves out of the floating chat.
        nafcorp_ai_intake_enqueue_scripts( true );

        return '<div id="nafcorp-ai-intake-wrapper"></div>';
    }

    if ( ! function_exists( 'nafcorp_render_frontend_widget_container' ) ) {
        function nafcorp_render_frontend_widget_container() {
            if ( is_admin() ) {
                return;
            }

            global $nafcorp_shortcode_rendered;

            if ( ! empty( $nafcorp_shortcode_rendered ) || ! wp_script_is( 'nafcorp-ai-intake-chatbot', 'enqueued' ) ) {
                return;
            }

            echo '<div id="nafcorp-ai-intake-wrapper"></div>';
        }
    }
    add_action( 'wp_footer', 'nafcorp_render_frontend_widget_container' );

    /**
     * Build the public configuration used by the native widget or an external embed.
     *
     * @param array  $settings Chat settings.
     * @param bool   $embed    Whether the widget runs on an external origin.
     * @param string $path     External page path, when embedded.
     * @return array
     */
    function nafcorp_widget_public_config( $settings, $embed = false, $path = '' ) {
        list( $widget_width, $widget_height ) = nafcorp_widget_dimensions( $settings );
        $avatar_id  = (int) nafcorp_setting( $settings, 'avatar_id' );
        $avatar_url = $avatar_id > 0 ? (string) wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) : '';

        $starters = isset( $settings['starters'] ) && is_array( $settings['starters'] )
            ? array_slice( array_values( array_filter( array_map( 'sanitize_text_field', $settings['starters'] ) ) ), 0, 4 )
            : array();

        $provider      = nafcorp_get_ai_provider( $settings );
        $settings_data = array(
            'ajax_url'                => $embed ? admin_url( 'admin-ajax.php' ) : admin_url( 'admin-ajax.php', 'relative' ),
            'nonce'                   => wp_create_nonce( 'nafcorp_chat_nonce' ),
            'botName'                 => sanitize_text_field( (string) ( $settings['bot_name'] ?? __( 'AI Assistant', 'plug-chatbot' ) ) ),
            'starters'                => $starters,
            'primaryColor'            => sanitize_hex_color( (string) ( $settings['primary_color'] ?? '#1DFF85' ) ) ?: '#1DFF85',
            'openingMsg'              => nafcorp_widget_opening_message( $settings ),
            'position'                => nafcorp_sanitize_allowed_key( (string) ( $settings['position'] ?? 'right' ), array( 'right', 'left', 'top_right', 'top_left' ), 'right' ),
            'model'                   => sanitize_text_field( (string) ( $settings['model'] ?? '' ) ),
            'temperature'             => isset( $settings['temperature'] ) ? max( 0, min( 2, (float) $settings['temperature'] ) ) : 0.7,
            'enable_tts'              => 'openai' === $provider && ! empty( $settings['enable_tts'] ),
            'visitor_capture_enabled' => ! empty( $settings['visitor_capture_enabled'] ),
            'visitor_capture_mode'    => nafcorp_sanitize_allowed_key( (string) ( $settings['visitor_capture_mode'] ?? 'chat' ), array( 'chat', 'form' ), 'chat' ),
            'visitor_capture_prompt'  => sanitize_textarea_field( (string) ( $settings['visitor_capture_prompt'] ?? __( 'Welcome. To continue, please share your name and email address. Phone number is optional.', 'plug-chatbot' ) ) ),
            'voice'                   => nafcorp_sanitize_allowed_key( (string) ( $settings['voice'] ?? 'alloy' ), nafcorp_get_allowed_tts_voices(), 'alloy' ),
            'is_logged_in'            => ! $embed && is_user_logged_in(),
            'avatarUrl'               => esc_url_raw( $avatar_url ),
            'launcherAvatar'          => (bool) nafcorp_setting( $settings, 'launcher_avatar' ),
            'chatListEnabled'         => function_exists( 'nafcorp_chat_list_enabled' ) && nafcorp_chat_list_enabled( $settings ),
            'continueLinks'           => function_exists( 'nafcorp_continue_links' ) ? nafcorp_continue_links( $settings ) : array(),
            'widgetWidth'             => $widget_width,
            'widgetHeight'            => $widget_height,
            'pageGreeting'            => nafcorp_widget_teaser( $settings, '' !== $path ? $path : nafcorp_current_site_path() ),
            'memoryEnabled'           => nafcorp_memory_settings( $settings )['enabled'],
            'memoryMode'              => nafcorp_memory_settings( $settings )['mode'],
            'personEnabled'           => (bool) nafcorp_setting( $settings, 'person_enabled' ) && nafcorp_saving_conversations() && nafcorp_within_live_chat_hours( $settings ),
            'teamOffline'             => (bool) nafcorp_setting( $settings, 'person_enabled' ) && ! nafcorp_within_live_chat_hours( $settings ),
            'ticketsEnabled'          => nafcorp_tickets_enabled( $settings ),
            'offlineText'             => '' !== trim( (string) nafcorp_setting( $settings, 'offline_text' ) ) ? sanitize_textarea_field( (string) nafcorp_setting( $settings, 'offline_text' ) ) : nafcorp_offline_text_default(),
            'replyFeedback'           => (bool) nafcorp_setting( $settings, 'reply_feedback' ),
            'streaming'               => (bool) nafcorp_setting( $settings, 'streaming' ) && 'openai' === $provider,
            'themeMode'               => nafcorp_sanitize_allowed_key( (string) nafcorp_setting( $settings, 'theme_mode' ), array( 'dark', 'light', 'auto' ), 'dark' ),
            'strings'                 => nafcorp_widget_strings(),
            'personLabel'             => nafcorp_cut( sanitize_text_field( (string) nafcorp_setting( $settings, 'person_label' ) ), 40 ),
            'siteLang'                => strtolower( substr( (string) get_locale(), 0, 2 ) ),
        );
        if ( $embed ) {
            $settings_data['pagePath'] = nafcorp_clean_path( (string) $path );
        }
        return $settings_data;
    }

    function nafcorp_widget_ai_config( $settings, $embed = false ) {
        $provider = nafcorp_get_ai_provider( $settings );
        return array(
            'ajax_url'     => $embed ? admin_url( 'admin-ajax.php' ) : admin_url( 'admin-ajax.php', 'relative' ),
            'nonce'        => wp_create_nonce( 'nafcorp_ai_nonce' ),
            'voice'        => nafcorp_sanitize_allowed_key( (string) ( $settings['voice'] ?? 'alloy' ), nafcorp_get_allowed_tts_voices(), 'alloy' ),
            'enable_tts'   => 'openai' === $provider && ! empty( $settings['enable_tts'] ),
            'is_logged_in' => ! $embed && is_user_logged_in(),
        );
    }

    function nafcorp_ai_intake_enqueue_scripts( $force = false ) {
        static $done = false;

        if ( is_admin() || $done ) {
            return;
        }

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $path     = nafcorp_current_site_path();

        if ( true !== $force && ! nafcorp_install_allows_path( $settings, $path ) ) {
            return;
        }
        $done = true;

        wp_enqueue_style(
            'nafcorp-ai-intake-styles',
            plugin_dir_url( NAFCORP_CHATBOT_FILE ) . 'assets/css/styles.css',
            array(),
            filemtime( plugin_dir_path( NAFCORP_CHATBOT_FILE ) . 'assets/css/styles.css' )
        );

        wp_enqueue_script(
            'nafcorp-ai-intake-chatbot',
            plugin_dir_url( NAFCORP_CHATBOT_FILE ) . 'assets/js/chatbot.js',
            array( 'jquery' ),
            filemtime( plugin_dir_path( NAFCORP_CHATBOT_FILE ) . 'assets/js/chatbot.js' ),
            true
        );

        wp_localize_script(
            'nafcorp-ai-intake-chatbot',
            'nafcorpSettings',
            nafcorp_widget_public_config( $settings )
        );

        wp_localize_script(
            'nafcorp-ai-intake-chatbot',
            'nafcorpAI',
            nafcorp_widget_ai_config( $settings )
        );
    }

    function nafcorp_get_chat_nonce() {
        nocache_headers();

        wp_send_json_success(
            array(
                'nonce' => wp_create_nonce( 'nafcorp_chat_nonce' ),
            )
        );
    }

    function nafcorp_visitor_capture_submit() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );

        if ( ! nafcorp_rate_limit_check( 'visitor_capture_submit', 10, 60 ) ) {
            wp_send_json_error( [ 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ], 429 );
            return;
        }

        $name  = isset( $_POST['name'] )  ? sanitize_text_field( wp_unslash( $_POST['name'] ) )  : '';
        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) )       : '';
        $phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) )  : '';

        if ( $name === '' )                          { wp_send_json_error( [ 'error' => __( 'Name is required.', 'plug-chatbot' ) ] ); return; }
        if ( $email === '' || ! is_email( $email ) ) { wp_send_json_error( [ 'error' => __( 'Please provide a valid email address.', 'plug-chatbot' ) ] ); return; }

        $phone_clean = '';
        if ( '' !== trim( $phone ) ) {
            $phone_clean = nafcorp_normalize_phone_number( $phone );
            if ( '' === $phone_clean ) {
                wp_send_json_error( [ 'error' => __( 'Please enter a valid phone number or leave the field blank.', 'plug-chatbot' ) ] );
                return;
            }
        }

        nafcorp_set_visitor_profile( $name, $email, $phone_clean );
        nafcorp_state_delete_keys( array( 'nafcorp_visitor_capture' ) );

        wp_send_json_success( [
            'ok'      => true,
            'visitor' => [ 'name' => $name, 'email' => $email, 'phone' => $phone_clean ],
        ] );
    }

    function nafcorp_log_frontend_event() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $nonce || ( ! wp_verify_nonce( $nonce, 'nafcorp_chat_nonce' ) && ! wp_verify_nonce( $nonce, 'nafcorp_ai_nonce' ) ) ) {
            wp_send_json_error( [ 'error' => __( 'This page has expired. Please reload it and try again.', 'plug-chatbot' ) ], 403 );
            return;
        }

        $event = isset( $_POST['event_name'] ) ? sanitize_key( wp_unslash( $_POST['event_name'] ) ) : '';
        $map   = [
            'widget_load' => 'widget_load',
            'chat_opened' => 'widget_open',
            'widget_open' => 'widget_open',
            // Shopping presses on the cards in the chat (counts only).
            'product_open'   => 'product_open',
            'add_to_cart'    => 'add_to_cart',
            'offer_copy'     => 'offer_copy',
            'order_tracking' => 'order_tracking',
            // Lead form: shown and started typing (counts only).
            'capture_shown'   => 'capture_shown',
            'capture_started' => 'capture_started',
        ];

        if ( isset( $map[ $event ] ) ) {
            nafcorp_record_widget_event( $map[ $event ] );
        }

        wp_send_json_success( [ 'ok' => true ] );
    }

    if ( ! function_exists( 'nafcorp_sanitize_allowed_key' ) ) {
        function nafcorp_sanitize_allowed_key( $value, array $allowed, $default = '' ) {
            $value = sanitize_key( (string) $value );
            return in_array( $value, $allowed, true ) ? $value : $default;
        }
    }

    if ( ! function_exists( 'nafcorp_normalize_phone_number' ) ) {
        function nafcorp_normalize_phone_number( $phone ) {
            $phone = sanitize_text_field( (string) $phone );
            $phone = preg_replace( '/\s+/', '', $phone );

            if ( ! is_string( $phone ) || '' === $phone ) {
                return '';
            }

            if ( ! preg_match( '/^\+?[0-9\-()]+$/', $phone ) ) {
                return '';
            }

            if ( substr_count( $phone, '+' ) > 1 || ( false !== strpos( $phone, '+' ) && 0 !== strpos( $phone, '+' ) ) ) {
                return '';
            }

            $normalized = preg_replace( '/[^0-9+]/', '', $phone );
            $digits     = preg_replace( '/\D/', '', $normalized );

            if ( strlen( $digits ) < 7 || strlen( $digits ) > 20 ) {
                return '';
            }

            return $normalized;
        }
    }


if ( ! function_exists( 'nafcorp_widget_strings' ) ) {
    /**
     * The widget's own labels, in the site language.
     */
    function nafcorp_widget_strings() {
        return array(
            'rate_bad'              => __( 'Bad', 'plug-chatbot' ),
            'rate_okay'             => __( 'Okay', 'plug-chatbot' ),
            'rate_good'             => __( 'Good', 'plug-chatbot' ),
            'rate_skip'             => __( 'Skip', 'plug-chatbot' ),
            'rate_wrong_title'      => __( 'What went wrong?', 'plug-chatbot' ),
            'rate_better_title'     => __( 'What could be better?', 'plug-chatbot' ),
            'rate_reason_wrong_answer'   => __( 'Wrong answer', 'plug-chatbot' ),
            'rate_reason_too_slow'       => __( 'Too slow', 'plug-chatbot' ),
            'rate_reason_no_person'      => __( 'Couldn’t reach a person', 'plug-chatbot' ),
            'rate_reason_not_understood' => __( 'Didn’t understand me', 'plug-chatbot' ),
            'rate_reason_other'          => __( 'Other', 'plug-chatbot' ),
            'rate_comment'          => __( 'Tell us more (optional)', 'plug-chatbot' ),
            'rate_thanks'           => __( 'Thanks for your feedback!', 'plug-chatbot' ),
            'helpful'               => __( 'Helpful', 'plug-chatbot' ),
            'suggested_questions'   => __( 'Suggested questions', 'plug-chatbot' ),
            'not_helpful'           => __( 'Not helpful', 'plug-chatbot' ),
            'team_closed'           => __( 'The team closed this chat. Write again any time.', 'plug-chatbot' ),
            'chat_assistant'        => __( 'Chat assistant', 'plug-chatbot' ),
            'talk_to_person'        => __( 'Talk to a person', 'plug-chatbot' ),
            'leave_message'         => __( 'Leave a message', 'plug-chatbot' ),
            'request_call'          => __( 'Request a call', 'plug-chatbot' ),
            'form_name'             => __( 'Your name', 'plug-chatbot' ),
            'form_email'            => __( 'Email', 'plug-chatbot' ),
            'form_phone'            => __( 'Phone', 'plug-chatbot' ),
            'form_phone_optional'   => __( 'Phone (optional)', 'plug-chatbot' ),
            'form_email_optional'   => __( 'Email (optional)', 'plug-chatbot' ),
            'form_message'          => __( 'Your message', 'plug-chatbot' ),
            'form_call_about'       => __( 'What is it about?', 'plug-chatbot' ),
            'form_best_time'        => __( 'Best time to call (optional)', 'plug-chatbot' ),
            'form_consent'          => __( 'I agree that this business may contact me about this conversation.', 'plug-chatbot' ),
            'form_send'             => __( 'Send', 'plug-chatbot' ),
            'form_cancel'           => __( 'Cancel', 'plug-chatbot' ),
            'form_sending'          => __( 'Sending…', 'plug-chatbot' ),
            'with_team'             => __( 'You are chatting with our team.', 'plug-chatbot' ),
            'team_member'           => __( 'Team', 'plug-chatbot' ),
            'assistant_typing'      => __( 'Assistant is typing', 'plug-chatbot' ),
            'audio_failed'          => __( 'Audio could not be played.', 'plug-chatbot' ),
            'try_again'             => __( 'Please try again.', 'plug-chatbot' ),
            /* translators: %s: email address. */
            'ending_chat_email'     => __( 'Ending chat and sending the transcript to %s.', 'plug-chatbot' ),
            'ending_chat'           => __( 'Ending chat.', 'plug-chatbot' ),
            'chat_not_ended'        => __( 'Chat could not be ended. Please try again.', 'plug-chatbot' ),
            'chat_reset'            => __( 'New chat started. How can I help you?', 'plug-chatbot' ),
            'chat_not_reset'        => __( 'A new chat could not be started. Please try again.', 'plug-chatbot' ),
            'chat_exported'         => __( 'Chat exported.', 'plug-chatbot' ),
            'details_saved'         => __( 'Thank you! Your details are saved.', 'plug-chatbot' ),
            'opening_default'       => __( 'How can I help you today?', 'plug-chatbot' ),
            'email_invalid'         => __( 'Please enter a valid email address or leave the field blank.', 'plug-chatbot' ),
            'error_generic'         => __( 'An error occurred. Please try again.', 'plug-chatbot' ),
            'error_later'           => __( 'An error occurred. Please try again later.', 'plug-chatbot' ),
            'details_failed'        => __( 'Could not save your details. Please try again.', 'plug-chatbot' ),
            'connection_error'      => __( 'Connection error. Please try again.', 'plug-chatbot' ),
            'play_audio'            => __( 'Play audio', 'plug-chatbot' ),
            'playing'               => __( 'Playing…', 'plug-chatbot' ),
            'visitor_details_form'  => __( 'Visitor details form', 'plug-chatbot' ),
            'too_many'              => __( 'Too many requests. Please wait.', 'plug-chatbot' ),
            'name_required'         => __( 'Please enter your name.', 'plug-chatbot' ),
            'email_required'        => __( 'Please enter a valid email.', 'plug-chatbot' ),
            'phone_invalid'         => __( 'Please enter a valid phone number or leave the field blank.', 'plug-chatbot' ),
            /* translators: %s: team member name. */
            'is_typing'             => __( '%s is typing…', 'plug-chatbot' ),
            'status_online'         => __( 'Online', 'plug-chatbot' ),
            'ai_voice_disclosure'   => __( 'AI-generated voice', 'plug-chatbot' ),
            'fullscreen'            => __( 'Fullscreen', 'plug-chatbot' ),
            'close_chat'            => __( 'Close chat', 'plug-chatbot' ),
            'chat_message_input'    => __( 'Chat message input', 'plug-chatbot' ),
            'type_your_message'     => __( 'Type your message...', 'plug-chatbot' ),
            'send_message'          => __( 'Send message', 'plug-chatbot' ),
            'toggle_theme'          => __( 'Toggle theme', 'plug-chatbot' ),
            'theme'                 => __( 'Theme', 'plug-chatbot' ),
            'reset_conversation'    => __( 'Reset conversation', 'plug-chatbot' ),
            'reset'                 => __( 'Reset', 'plug-chatbot' ),
            'export_conversation'   => __( 'Export conversation', 'plug-chatbot' ),
            'export'                => __( 'Export', 'plug-chatbot' ),
            'end_chat'              => __( 'End Chat', 'plug-chatbot' ),
            'visitor_details'       => __( 'Visitor Details', 'plug-chatbot' ),
            'your_name'             => __( 'Your name', 'plug-chatbot' ),
            'email_address'         => __( 'Email address', 'plug-chatbot' ),
            'phone_number_optional' => __( 'Phone number (optional)', 'plug-chatbot' ),
            'submit'                => __( 'Submit', 'plug-chatbot' ),
            'privacy_notice'        => __( 'We use these details only to identify the conversation and, if enabled by the site owner, to send transcripts or support follow-up.', 'plug-chatbot' ),
            'please_enter_name'     => __( 'Please enter your name.', 'plug-chatbot' ),
            'please_enter_valid_email' => __( 'Please enter a valid email address.', 'plug-chatbot' ),
            'capture_success'       => __( 'Thanks. You can now continue the chat.', 'plug-chatbot' ),
            'chat_transcript'       => __( 'Chat Transcript', 'plug-chatbot' ),
            'transcript_help'       => __( 'Enter your email address if you want a copy of this conversation. A copy may also go to the business.', 'plug-chatbot' ),
            'send_now'              => __( 'Send Now', 'plug-chatbot' ),
            'sources'               => __( 'Sources', 'plug-chatbot' ),
            /* translators: 1: number, 2: page title. */
            'source_n'              => __( 'Source %1$s: %2$s (opens in a new tab)', 'plug-chatbot' ),
            'cancel'                => __( 'Cancel', 'plug-chatbot' ),
            'please_enter_valid_email_or_blank' => __( 'Please enter a valid email address or leave the field blank.', 'plug-chatbot' ),
            'ending_and_sending'    => __( 'Ending chat and sending transcript to ', 'plug-chatbot' ),
            'ending_and_finalizing' => __( 'Ending chat and finalizing transcript.', 'plug-chatbot' ),
            'chat_ended_success'    => __( 'Chat ended successfully.', 'plug-chatbot' ),
            'open_chat'             => __( 'Open chat', 'plug-chatbot' ),
            'dismiss'               => __( 'Dismiss', 'plug-chatbot' ),
            'remember_me'           => __( 'Remember me', 'plug-chatbot' ),
            'no_thanks'             => __( 'No thanks', 'plug-chatbot' ),
            'dont_remember_me'      => __( 'Don’t remember me', 'plug-chatbot' ),
            'forget_me'             => __( 'Forget me', 'plug-chatbot' ),
            'memory_on'             => __( 'This chat remembers you to help next time.', 'plug-chatbot' ),
            'memory_forgotten'      => __( 'Done. This chat will not remember you.', 'plug-chatbot' ),
            'offer_person_hint'     => __( 'Want to talk to a person?', 'plug-chatbot' ),
            'lookup_code_check'     => __( 'Show my details', 'plug-chatbot' ),
            'appt_code_check'       => __( 'Show my appointments', 'plug-chatbot' ),
            'appt_verify_code_check' => __( 'Verify and book', 'plug-chatbot' ),
            'appt_verify_code_resend' => __( 'Resend code', 'plug-chatbot' ),
            'action_test'           => __( 'Test chat: nothing is created.', 'plug-chatbot' ),
            'your_chats'            => __( 'Your chats', 'plug-chatbot' ),
            'new_chat'              => __( 'New chat', 'plug-chatbot' ),
            'whatsapp_title'        => __( 'Continue on WhatsApp', 'plug-chatbot' ),
            'whatsapp_consent_copy' => __( 'A short summary and temporary reference will be added to a WhatsApp message. It is shared only if you send the message.', 'plug-chatbot' ),
            'whatsapp_consent_check' => __( 'I agree to share this chat summary with the business through WhatsApp.', 'plug-chatbot' ),
            'whatsapp_open'         => __( 'Open WhatsApp', 'plug-chatbot' ),
            'whatsapp_cancel'       => __( 'Cancel', 'plug-chatbot' ),
            'whatsapp_preparing'    => __( 'Preparing…', 'plug-chatbot' ),
            'whatsapp_consent_required' => __( 'Please agree before continuing on WhatsApp.', 'plug-chatbot' ),
            'whatsapp_prepare_failed' => __( 'Could not prepare WhatsApp. Please try again.', 'plug-chatbot' ),
            'whatsapp_ready'        => __( 'WhatsApp is ready. Send the prefilled message to continue.', 'plug-chatbot' ),
            'whatsapp_popup_blocked' => __( 'Your browser blocked the new tab. Use the link below to open WhatsApp.', 'plug-chatbot' ),
            'whatsapp_fallback'     => __( 'WhatsApp is ready. Click to open it.', 'plug-chatbot' ),
            'trash_title'           => __( 'Trash', 'plug-chatbot' ),
            'view_chat_trash'       => __( 'View trash', 'plug-chatbot' ),
            'back_to_chats'         => __( 'Back to chats', 'plug-chatbot' ),
            'no_chats'              => __( 'No past chats yet.', 'plug-chatbot' ),
            'trash_empty'           => __( 'Trash is empty.', 'plug-chatbot' ),
            'chats_note'            => __( 'Your chat list is kept in this browser. Trash status is saved on this website.', 'plug-chatbot' ),
            'trash_note'            => __( 'Chats stay in Trash for 30 days. The business keeps its copy.', 'plug-chatbot' ),
            'rename_chat'           => __( 'Rename', 'plug-chatbot' ),
            'remove_chat'           => __( 'Move to trash', 'plug-chatbot' ),
            'remove_chat_confirm'   => __( 'Move this chat to Trash? You can restore it within 30 days. The business keeps its copy.', 'plug-chatbot' ),
            'restore_chat'          => __( 'Restore', 'plug-chatbot' ),
            'delete_chat_permanently' => __( 'Delete for good', 'plug-chatbot' ),
            'delete_chat_permanently_confirm' => __( 'Delete this chat from your chat history for good? The business keeps its copy.', 'plug-chatbot' ),
            'chat_list_action_failed' => __( 'Could not update your chats. Please try again.', 'plug-chatbot' ),
            'chat_unavailable'      => __( 'This chat is no longer available.', 'plug-chatbot' ),
            'current_chat'          => __( 'Current', 'plug-chatbot' ),
            'close_list'            => __( 'Close list', 'plug-chatbot' ),
            'view'                  => __( 'View', 'plug-chatbot' ),
            'add_to_cart'           => __( 'Add to cart', 'plug-chatbot' ),
            'out_of_stock'          => __( 'Out of stock', 'plug-chatbot' ),
            'in_stock'              => __( 'In stock', 'plug-chatbot' ),
            'on_sale'               => __( 'On sale', 'plug-chatbot' ),
            'cheaper'               => __( 'Cheaper', 'plug-chatbot' ),
            'copy_code'             => __( 'Copy code', 'plug-chatbot' ),
            'copied'                => __( 'Copied', 'plug-chatbot' ),
            /* translators: %s: the last day of the offer. */
            'ends_on'               => __( 'Ends %s', 'plug-chatbot' ),
            'products'              => __( 'Products', 'plug-chatbot' ),
            /* translators: %s: order number. */
            'order_n'               => __( 'Order %s', 'plug-chatbot' ),
            /* translators: %s: how many more items. */
            'order_more'            => __( '+ %s more', 'plug-chatbot' ),
            'order_total'           => __( 'Total', 'plug-chatbot' ),
            'notify_me'             => __( 'Notify me', 'plug-chatbot' ),
            'notify_label'          => __( 'Email me when it is back', 'plug-chatbot' ),
            'notify_placeholder'    => __( 'name@example.com', 'plug-chatbot' ),
            'notify_bad_email'      => __( 'Please enter a valid email address.', 'plug-chatbot' ),
            'track_order'           => __( 'Track order', 'plug-chatbot' ),
            'view_order'            => __( 'View order', 'plug-chatbot' ),
            'order_code_label'      => __( 'Enter the 6-digit code from the email', 'plug-chatbot' ),
            'order_code_check'      => __( 'Show my order', 'plug-chatbot' ),
            'order_code_short'      => __( 'The code has 6 digits.', 'plug-chatbot' ),
            'order_code_test'       => __( 'Test chat: no code email is sent.', 'plug-chatbot' ),
            'appt_free_times'       => __( 'Free times', 'plug-chatbot' ),
            'appt_choose_staff'     => __( 'Staff member', 'plug-chatbot' ),
            'appt_select_staff'     => __( 'Select a staff member', 'plug-chatbot' ),
            'appt_select_staff_note' => __( 'Choose a staff member to see their free times.', 'plug-chatbot' ),
            'appt_no_staff_times'   => __( 'No free times for this staff member on this day.', 'plug-chatbot' ),
            /* translators: %s: time zone, like "Dhaka time". */
            'appt_times_in'         => __( 'Times in %s', 'plug-chatbot' ),
            /* translators: %s: day and time the visitor tapped. */
            'appt_pick_text'        => __( 'I would like %s', 'plug-chatbot' ),
            'appt_confirm'          => __( 'Confirm', 'plug-chatbot' ),
            'appt_cancel'           => __( 'Cancel', 'plug-chatbot' ),
            /* translators: %s: booking reference. */
            'appt_reference'        => __( 'Reference %s', 'plug-chatbot' ),
            'appt_failed'           => __( 'Something went wrong. Please try again in the chat.', 'plug-chatbot' ),
            'appt_test'             => __( 'Test chat: nothing is booked.', 'plug-chatbot' ),
        );
    }
}
