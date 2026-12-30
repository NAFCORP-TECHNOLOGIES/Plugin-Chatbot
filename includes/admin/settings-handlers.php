<?php
/**
 * Admin pages, settings save and knowledge upload handlers.
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


    // ----------------------------------------------------------
    // Admin menu hooks
    // ----------------------------------------------------------

    add_action( 'admin_enqueue_scripts', 'nafcorp_free_admin_enqueue_assets' );
    add_action( 'admin_post_nafcorp_save_settings', 'nafcorp_handle_admin_settings_save' );

    // KB AJAX hooks
    add_action( 'wp_ajax_nafcorp_kb_list_files',            'nafcorp_kb_list_files' );
    add_action( 'wp_ajax_nafcorp_kb_upload_file',           'nafcorp_kb_upload_file' );
    add_action( 'wp_ajax_nafcorp_kb_delete_file',           'nafcorp_kb_delete_file' );
    add_action( 'wp_ajax_nafcorp_kb_attach_file',           'nafcorp_kb_attach_file' );
    add_action( 'wp_ajax_nafcorp_kb_detach_file',           'nafcorp_kb_detach_file' );
    add_action( 'wp_ajax_nafcorp_kb_list_vector_stores',    'nafcorp_kb_list_vector_stores' );
    add_action( 'wp_ajax_nafcorp_kb_select_vector_store',   'nafcorp_kb_select_vector_store' );
    add_action( 'wp_ajax_nafcorp_kb_save_tool_toggles',     'nafcorp_kb_save_tool_toggles' );

    // Chat session AJAX hooks
    add_action( 'wp_ajax_nafcorp_ai_reset_chat',          'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nopriv_nafcorp_ai_reset_chat',   'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nafcorp_ai_end_chat',            'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nopriv_nafcorp_ai_end_chat',     'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nafcorp_end_chat',               'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nopriv_nafcorp_end_chat',        'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nafcorp_chat_reset',             'nafcorp_ai_reset_chat' );
    add_action( 'wp_ajax_nopriv_nafcorp_chat_reset',      'nafcorp_ai_reset_chat' );

    // Export AJAX hooks
    add_action( 'wp_ajax_nafcorp_ai_export_chat',         'nafcorp_ai_export_chat' );
    add_action( 'wp_ajax_nopriv_nafcorp_ai_export_chat',  'nafcorp_ai_export_chat' );

    // ----------------------------------------------------------
    // Free-only function definitions
    // ----------------------------------------------------------

    /**
     * Save Plug ChatBot admin settings in a capability-protected admin-post request.
     */
    function nafcorp_handle_admin_settings_save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to update these settings.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }

        check_admin_referer( 'nafcorp_save_settings', 'nafcorp_settings_nonce' );

        $context_raw = isset( $_POST['settings_context'] ) ? sanitize_key( wp_unslash( $_POST['settings_context'] ) ) : 'settings';
        $context     = in_array( $context_raw, array( 'settings', 'chatlogs' ), true ) ? $context_raw : 'settings';
        $settings    = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings    = is_array( $settings ) ? $settings : array();

        $post_text = static function ( $key, $default = '' ) {
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- check_admin_referer() ran above.
            return isset( $_POST[ $key ] )
                ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) )
                : $default;
            // phpcs:enable WordPress.Security.NonceVerification.Missing
        };

        if ( 'chatlogs' === $context ) {
            $subtab_raw = isset( $_POST['chatlogs_tab'] ) ? sanitize_key( wp_unslash( $_POST['chatlogs_tab'] ) ) : 'logs';
            $subtab     = in_array( $subtab_raw, array( 'logs', 'email' ), true ) ? $subtab_raw : 'logs';

            // Each tab only saves its own fields, so saving one tab never
            // clears the other (before, saving emails turned logging off).
            if ( 'logs' === $subtab ) {
                $settings['enable_wp_chat_history'] = isset( $_POST['enable_wp_chat_history'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enable_wp_chat_history'] ) );

                $retention_raw = $post_text( 'chat_log_retention_days', '180' );
                $settings['chat_log_retention_days'] = ctype_digit( $retention_raw ) ? min( 3650, absint( $retention_raw ) ) : 180;

                update_option( 'nafcorp_ai_intake_settings', $settings );
            }
        }

        if ( 'chatlogs' === $context && 'email' === $subtab ) {
            $emails_raw = isset( $_POST['admin_emails'] ) ? sanitize_textarea_field( wp_unslash( $_POST['admin_emails'] ) ) : '';
            $emails_raw = str_replace( array( ';', "\r", "\n" ), ',', $emails_raw );
            $emails     = array_filter( array_map( 'trim', explode( ',', $emails_raw ) ) );
            $emails     = array_values(
                array_unique(
                    array_filter(
                        array_map( 'sanitize_email', $emails ),
                        static function ( $email ) {
                            return '' !== $email && is_email( $email );
                        }
                    )
                )
            );
            $settings['admin_emails'] = $emails;

            // Team notifications: only known keys are kept.
            $notify_raw = isset( $_POST['notify'] ) && is_array( $_POST['notify'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['notify'] ) ) : array();
            $notify     = array();
            foreach ( array_keys( nafcorp_notify_kinds() ) as $notify_key ) {
                $notify[ $notify_key ] = in_array( $notify_key, $notify_raw, true );
            }
            $settings['notify'] = $notify;
            update_option( 'nafcorp_ai_intake_settings', $settings );
            nafcorp_notify_schedule();
        }

        if ( 'chatlogs' === $context ) {
            $redirect   = add_query_arg(
                array(
                    'page'          => 'nafcorp-ai-intake-chatlogs',
                    'chatlogs_tab'  => $subtab,
                    'nafcorp_notice'=> 'saved',
                ),
                admin_url( 'admin.php' )
            );

            wp_safe_redirect( $redirect );
            exit;
        }

        $provider_raw = $post_text( 'ai_provider', 'openai' );
        $provider     = in_array( $provider_raw, array( 'openai', 'xai' ), true ) ? $provider_raw : 'openai';
        $settings['ai_provider'] = $provider;

        nafcorp_save_api_keys_from_post();

        $openai_model = strtolower( $post_text( 'openai_model', '' ) );
        $xai_model    = strtolower( $post_text( 'xai_model', '' ) );
        $settings['openai_model'] = nafcorp_is_responses_chat_model( $openai_model ) ? $openai_model : '';
        $settings['xai_model']    = nafcorp_is_xai_chat_model( $xai_model ) ? $xai_model : '';
        $settings['model']        = $settings['openai_model'];

        $temperature_raw = $post_text( 'temperature', '0.7' );
        $temperature     = is_numeric( $temperature_raw ) ? (float) $temperature_raw : 0.7;
        $settings['temperature'] = max( 0, min( 1, $temperature ) );

        $max_tokens_raw = $post_text( 'nafcorp_ai_intake_max_tokens', '512' );
        $max_tokens     = ctype_digit( $max_tokens_raw ) ? absint( $max_tokens_raw ) : 512;
        $settings['max_tokens'] = max( 64, min( 4096, $max_tokens ) );

        $rate_raw = $post_text( 'rate_limit_per_minute', '20' );
        $rate     = ctype_digit( $rate_raw ) ? absint( $rate_raw ) : 20;
        $settings['rate_limit_per_minute'] = max( 0, min( 60, $rate ) );

        $site_rate_raw = $post_text( 'site_rate_limit_per_minute', '60' );
        $settings['site_rate_limit_per_minute'] = ctype_digit( $site_rate_raw ) ? min( 1000, absint( $site_rate_raw ) ) : 60;

        $daily_cap_raw = $post_text( 'daily_message_cap', '1000' );
        $settings['daily_message_cap'] = ctype_digit( $daily_cap_raw ) ? min( 100000, absint( $daily_cap_raw ) ) : 1000;

        $position_raw = $post_text( 'position', 'right' );
        $settings['position'] = nafcorp_sanitize_allowed_key( $position_raw, array( 'right', 'left', 'top_right', 'top_left' ), 'right' );

        $capture_mode_raw = $post_text( 'visitor_capture_mode', 'chat' );
        $settings['visitor_capture_mode'] = nafcorp_sanitize_allowed_key( $capture_mode_raw, array( 'chat', 'form' ), 'chat' );

        $voice_raw = $post_text( 'nafcorp_ai_intake_voice', 'alloy' );
        $settings['voice'] = nafcorp_sanitize_allowed_key( $voice_raw, nafcorp_get_allowed_tts_voices(), 'alloy' );

        $primary_color = isset( $_POST['primary_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['primary_color'] ) ) : '';
        $settings['primary_color'] = $primary_color ? $primary_color : '#1DFF85';

        $settings['bot_name'] = substr( $post_text( 'bot_name', 'AI Assistant' ), 0, 80 );
        $settings['opening_message'] = isset( $_POST['opening_message'] ) ? nafcorp_cut( sanitize_textarea_field( wp_unslash( $_POST['opening_message'] ) ), 700 ) : ''; // Same limit as AI Builder.
        $settings['system_prompt'] = isset( $_POST['system_prompt'] ) ? substr( sanitize_textarea_field( wp_unslash( $_POST['system_prompt'] ) ), 0, 8000 ) : '';
        $settings['guardrail_prompt'] = isset( $_POST['guardrail_prompt'] ) ? substr( sanitize_textarea_field( wp_unslash( $_POST['guardrail_prompt'] ) ), 0, 5000 ) : '';
        $settings['visitor_capture_prompt'] = isset( $_POST['visitor_capture_prompt'] ) ? substr( sanitize_textarea_field( wp_unslash( $_POST['visitor_capture_prompt'] ) ), 0, 500 ) : '';

        $settings['enable_guardrails']       = isset( $_POST['enable_guardrails'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enable_guardrails'] ) );
        $settings['enable_moderation']       = isset( $_POST['enable_moderation'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enable_moderation'] ) );
        $settings['visitor_capture_enabled'] = isset( $_POST['visitor_capture_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['visitor_capture_enabled'] ) );
        $settings['enable_tts']              = isset( $_POST['nafcorp_ai_intake_enable_tts'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['nafcorp_ai_intake_enable_tts'] ) );

        $starters_raw = isset( $_POST['conversation_starters'] ) ? sanitize_textarea_field( wp_unslash( $_POST['conversation_starters'] ) ) : '';
        $starters     = preg_split( '/\r\n|\r|\n/', $starters_raw );
        $starters     = array_slice(
            array_values(
                array_filter(
                    array_map(
                        static function ( $starter ) {
                            return substr( sanitize_text_field( trim( (string) $starter ) ), 0, 160 );
                        },
                        (array) $starters
                    )
                )
            ),
            0,
            12
        );
        $settings['starters'] = $starters;

        $last_tab_raw = $post_text( 'nafcorp_last_tab', 'general' );
        $last_tab     = nafcorp_sanitize_allowed_key( $last_tab_raw, array( 'general', 'persona', 'interface' ), 'general' );
        $settings['last_tab'] = $last_tab;

        // Saves to the template being edited, or to the live chatbot.
        $template_id = function_exists( 'nafcorp_template_store_settings' ) ? nafcorp_template_store_settings( $settings ) : '';
        if ( ! function_exists( 'nafcorp_template_store_settings' ) ) {
            update_option( 'nafcorp_ai_intake_settings', $settings );
        }

        $redirect = add_query_arg(
            array_filter(
                array(
                    'page'             => 'nafcorp-ai-intake-settings',
                    'nafcorp_tab'      => $last_tab,
                    'nafcorp_notice'   => 'saved',
                    'nafcorp_template' => $template_id,
                )
            ),
            admin_url( 'admin.php' )
        );
        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Admin enqueue: assets for the existing settings screens.
     */
    function nafcorp_free_admin_enqueue_assets() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // The AI Builder (nafcorp-ai-intake-settings) has its own assets.
        $allowed_pages = [
            'nafcorp-ai-intake-chatlogs',
            'nafcorp-ai-intake-knowledge',
            'nafcorp-ai-intake-email',
        ];

        $page_raw = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $page     = in_array( $page_raw, $allowed_pages, true ) ? $page_raw : '';


        if ( ! in_array( $page, $allowed_pages, true ) ) {
            return;
        }

        wp_enqueue_style(
            'nafcorp-admin-settings',
            plugin_dir_url( NAFCORP_CHATBOT_FILE ) . 'assets/css/admin-settings.css',
            [],
            NAFCORP_AI_INTAKE_VERSION
        );

        wp_enqueue_script(
            'nafcorp-admin-settings',
            plugin_dir_url( NAFCORP_CHATBOT_FILE ) . 'assets/js/admin-settings.js',
            [ 'jquery' ],
            NAFCORP_AI_INTAKE_VERSION,
            true
        );

        $settings     = get_option( 'nafcorp_ai_intake_settings', [] );
        $allowed_tabs = array( 'general', 'persona', 'interface', 'knowledge', 'email', 'chatlogs' );
        $forced_tab   = nafcorp_sanitize_allowed_key( $settings['last_tab'] ?? 'general', $allowed_tabs, 'general' );

        $get_raw_tab = isset( $_GET['nafcorp_tab'] ) ? sanitize_key( wp_unslash( $_GET['nafcorp_tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        if ( '' !== $get_raw_tab && in_array( $get_raw_tab, $allowed_tabs, true ) ) {
            $forced_tab = $get_raw_tab;
        }

        switch ( $page ) {
            case 'nafcorp-ai-intake-chatlogs':
                $forced_tab = 'chatlogs';
                break;
            case 'nafcorp-ai-intake-knowledge':
                $forced_tab = 'knowledge';
                break;
            case 'nafcorp-ai-intake-email':
                $forced_tab = 'email';
                break;
            case 'nafcorp-ai-intake-settings':
                if ( empty( $forced_tab ) ) {
                    $forced_tab = 'general';
                }
                break;
            default:
                if ( empty( $forced_tab ) ) {
                    $forced_tab = 'general';
                }
                break;
        }

        wp_localize_script( 'nafcorp-admin-settings', 'nafcorpAdminPage', array(
            'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
            'currentPage'          => $page,
            'forcedTab'            => $forced_tab,
            'kbNonce'              => wp_create_nonce( 'nafcorp_kb_nonce' ),
            'selectedProvider'     => nafcorp_get_ai_provider( $settings ),
            'activeProvider'       => nafcorp_get_active_ai_provider( $settings ),
            'hasXaiManagementKey'  => '' !== nafcorp_get_xai_management_api_key_plain(),
            'isSettingsPage'       => ( 'nafcorp-ai-intake-settings' === $page ),
            'strings'              => nafcorp_admin_settings_strings(),
            'providerTools'        => array(
                'openai' => array(
                    'fileSearch'     => nafcorp_get_provider_tool_setting( 'openai', 'file_search', $settings ),
                    'codeInterpreter'=> nafcorp_get_provider_tool_setting( 'openai', 'code_interpreter', $settings ),
                ),
                'xai' => array(
                    'fileSearch'     => nafcorp_get_provider_tool_setting( 'xai', 'file_search', $settings ),
                    'codeInterpreter'=> nafcorp_get_provider_tool_setting( 'xai', 'code_interpreter', $settings ),
                ),
            ),
        ) );

        $inline_css = '';

        if ( ! empty( $page ) && $page !== 'nafcorp-ai-intake-settings' ) {
            $inline_css .= '.nafcorp-settings-wrap .nav-tab-wrapper{display:none !important;}';
            $inline_css .= '.nafcorp-tab-container .nafcorp-tab-content{display:none !important;}';
            $inline_css .= '.nafcorp-tab-container #tab-' . sanitize_html_class( $forced_tab ) . '{display:block !important;}';
        } else {
            $inline_css .= '#nav-knowledge, #nav-email, #nav-chatlogs{display:none !important;}';
        }

        if ( $inline_css !== '' ) {
            wp_add_inline_style( 'nafcorp-admin-settings', $inline_css );
        }
    }

    // ----------------------------------------------------------
    // Admin page renderers
    // ----------------------------------------------------------

    if ( ! function_exists( 'nafcorp_ai_intake_chatlogs_page' ) ) {
        function nafcorp_ai_intake_chatlogs_page() {
            require_once plugin_dir_path( NAFCORP_CHATBOT_FILE ) . 'includes/admin/settings-page.php';

            if ( function_exists( 'nafcorp_ai_render_settings_page' ) ) {
                nafcorp_ai_render_settings_page( 'chatlogs' );
            }
        }
    }

    if ( ! function_exists( 'nafcorp_ai_intake_knowledge_page' ) ) {
        function nafcorp_ai_intake_knowledge_page() {
            require_once plugin_dir_path( NAFCORP_CHATBOT_FILE ) . 'includes/admin/settings-page.php';

            if ( function_exists( 'nafcorp_ai_render_settings_page' ) ) {
                nafcorp_ai_render_settings_page( 'knowledge' );
            }
        }
    }


    // ----------------------------------------------------------
    // Chat session management
    // ----------------------------------------------------------

    function nafcorp_ai_reset_chat() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );

        if ( ! nafcorp_rate_limit_check( 'reset_chat', 3, 300 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many reset requests. Please try again later.', 'plug-chatbot' ) ), 429 );
            return;
        }

        // "Reset" only clears the chat. Transcripts are emailed on "End chat" only.
        $action      = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        $is_end_chat = in_array( $action, array( 'nafcorp_ai_end_chat', 'nafcorp_end_chat' ), true );

        $history       = nafcorp_get_session_chat_history();
        $mail_failures = array();
        $settings      = get_option( 'nafcorp_ai_intake_settings', array() );

        // The saved chat also has the team's replies, which the session
        // history never gets. Fall back to the history when chats aren't saved.
        $saved = nafcorp_transcript_saved_messages();
        if ( ! empty( $saved ) ) {
            $history = $saved;
        }

        // A transcript needs at least one visitor message.
        $has_visitor_message = false;
        foreach ( $history as $history_msg ) {
            if ( 'user' === ( $history_msg['role'] ?? '' ) ) {
                $has_visitor_message = true;
                break;
            }
        }

        if ( $has_visitor_message ) {
            $lines = array();
            $names = nafcorp_transcript_names( $settings );

            foreach ( $history as $msg ) {
                $role    = isset( $msg['role'] ) ? sanitize_key( (string) $msg['role'] ) : '';
                $role    = '' !== $role ? ( '' !== (string) ( $msg['name'] ?? '' ) ? (string) $msg['name'] : ( $names[ $role ] ?? $names['team'] ) ) : '';
                $content = isset( $msg['content'] ) ? wp_strip_all_tags( (string) $msg['content'] ) : '';

                if ( $role !== '' && $content !== '' ) {
                    $lines[] = sprintf(
                        '<p><strong>%s:</strong> %s</p>',
                        esc_html( $role ),
                        nl2br( esc_html( $content ) )
                    );
                }
            }

            $full_chat = implode( '', $lines );
            $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
            /* translators: %s: site name. */
            $subject   = sprintf( __( 'Chat transcript from %s', 'plug-chatbot' ), $site_name );
            $headers   = array( 'Content-Type: text/html; charset=UTF-8', 'Auto-Submitted: auto-generated' );
            $body      = '<h3>' . esc_html__( 'Full conversation log', 'plug-chatbot' ) . '</h3>' . $full_chat;

            $admin_emails_raw = $settings['admin_emails'] ?? array();

            if ( is_string( $admin_emails_raw ) ) {
                $admin_emails_raw = preg_split( '/[\r\n,]+/', $admin_emails_raw );
            }

            $admin_emails = array();

            if ( is_array( $admin_emails_raw ) ) {
                $admin_emails = array_values(
                    array_filter(
                        array_map( 'sanitize_email', array_map( 'trim', $admin_emails_raw ) ),
                        'is_email'
                    )
                );
            }

            $recipients = array();

            if ( $is_end_chat ) {
                $recipients = $admin_emails;

                // The visitor copy goes to the email the visitor gave in the
                // capture step. If there is none, the address typed in the End
                // chat box is used, but strictly limited (per IP and per site)
                // so the site can't be used to send email to strangers.
                $profile       = nafcorp_get_visitor_profile();
                $visitor_email = sanitize_email( $profile['email'] ?? '' );

                if ( '' === $visitor_email && isset( $_POST['visitor_email'] ) ) {
                    $typed_email = sanitize_email( wp_unslash( $_POST['visitor_email'] ) );

                    if ( '' !== $typed_email && is_email( $typed_email ) ) {
                        $daily_copies = max( 0, (int) apply_filters( 'nafcorp_visitor_transcript_daily_cap', 50 ) );
                        $copy_allowed = nafcorp_rate_counters_allow(
                            array(
                                array( 'visitor_copy|ip|' . nafcorp_get_rate_limit_ip(), 3 ),
                                array( 'visitor_copy|site', $daily_copies ),
                            ),
                            DAY_IN_SECONDS
                        );

                        if ( $copy_allowed ) {
                            $visitor_email = $typed_email;
                        } else {
                            nafcorp_security_log( 'visitor_transcript_cap_reached', array() );
                        }
                    }
                }

                if ( '' !== $visitor_email && is_email( $visitor_email ) ) {
                    $recipients[] = $visitor_email;
                }

                $recipients = array_values(
                    array_filter(
                        array_unique( $recipients ),
                        'is_email'
                    )
                );
            }

            foreach ( $recipients as $recipient_email ) {
                if ( ! wp_mail( $recipient_email, $subject, $body, $headers ) ) {
                    $mail_failures[] = $recipient_email;
                }
            }

            if ( ! empty( $settings['enable_wp_chat_history'] ) ) {
                global $wpdb;

                $table = $wpdb->prefix . 'nafcorp_chat_logs';

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
                    $remote_ip = nafcorp_get_valid_remote_ip();

                    $wpdb->insert(
                        $table,
                        array(
                            'created_at'    => current_time( 'mysql' ),
                            'user_id'       => get_current_user_id(),
                            'visitor_email' => sanitize_email( nafcorp_get_visitor_profile()['email'] ?? '' ),
                            'transcript'    => wp_json_encode( $history ),
                            'ip_address'    => $remote_ip,
                        ),
                        array( '%s', '%d', '%s', '%s', '%s' )
                    );
                }
            }
        }

        // Ask for a rating after a real chat ended by the visitor (worked
        // out before the state is cleared, so it is in their language).
        $ended_conversation = nafcorp_current_conversation_id( false );
        $rate               = ( $is_end_chat && $ended_conversation > 0 && function_exists( 'nafcorp_csat_offer' ) ) ? nafcorp_csat_offer( $ended_conversation, 'end', $settings ) : null;
        nafcorp_close_current_conversation();
        nafcorp_clear_state();

        // The same opening line as when the chat first opens (line breaks kept).
        $opening = nafcorp_widget_opening_message( $settings );

        if ( ! empty( $mail_failures ) ) {
            wp_send_json_success(
                array(
                    'message'       => __( 'Chat finalized, but some transcript emails could not be sent.', 'plug-chatbot' ),
                    // Count only: never send the admin addresses to the visitor.
                    'mail_failures' => count( $mail_failures ),
                    'reset'         => true,
                    'opening'       => $opening,
                    'rate'          => $rate,
                )
            );
            return;
        }

        wp_send_json_success(
            array(
                'message' => __( 'Chat finalized successfully.', 'plug-chatbot' ),
                'reset'   => true,
                'opening' => $opening,
                'rate'    => $rate,
            )
        );
    }

    function nafcorp_ai_export_chat() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );

        if ( ! nafcorp_rate_limit_check( 'export_chat', 5, 300 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many export requests. Please try again later.', 'plug-chatbot' ) ), 429 );
            return;
        }

        $history = nafcorp_get_session_chat_history();
        $saved   = nafcorp_transcript_saved_messages();
        if ( ! empty( $saved ) ) {
            $history = $saved;
        }

        wp_send_json_success(
            array(
                'timestamp'    => current_time( 'mysql' ),
                'conversation' => $history,
            )
        );
    }

    // ----------------------------------------------------------
    // Knowledge Base AJAX handlers
    // ----------------------------------------------------------

    function nafcorp_kb_get_request_provider() {
        $provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : 'openai'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller runs check_ajax_referer() first.
        return in_array( $provider, array( 'openai', 'xai' ), true ) ? $provider : 'openai';
    }

    function nafcorp_kb_remote_request( $url, $api_key, $method = 'GET', $body = null, $extra_headers = array() ) {
        $method = strtoupper( sanitize_key( (string) $method ) );

        if ( ! in_array( $method, array( 'GET', 'POST', 'DELETE' ), true ) ) {
            return new WP_Error( 'nafcorp_invalid_method', __( 'Unsupported request method.', 'plug-chatbot' ) );
        }

        $url_parts     = wp_parse_url( (string) $url );
        $allowed_hosts = array( 'api.openai.com', 'api.x.ai', 'management-api.x.ai' );
        $scheme        = isset( $url_parts['scheme'] ) ? strtolower( (string) $url_parts['scheme'] ) : '';
        $host          = isset( $url_parts['host'] ) ? strtolower( (string) $url_parts['host'] ) : '';

        if ( 'https' !== $scheme || ! in_array( $host, $allowed_hosts, true ) ) {
            return new WP_Error( 'nafcorp_invalid_remote_url', __( 'Unsupported remote API URL.', 'plug-chatbot' ) );
        }

        $api_key = nafcorp_sanitize_api_key( $api_key );
        if ( '' === $api_key ) {
            return new WP_Error( 'nafcorp_missing_api_key', __( 'API key is not configured.', 'plug-chatbot' ) );
        }

        $headers = array_merge(
            array( 'Authorization' => 'Bearer ' . $api_key ),
            is_array( $extra_headers ) ? $extra_headers : array()
        );

        $args = array(
            'headers'            => $headers,
            'method'             => $method,
            'timeout'            => 60,
            'redirection'        => 3,
            'httpversion'        => '1.1',
            'sslverify'          => true,
            'blocking'           => true,
            'reject_unsafe_urls' => true,
        );

        if ( null !== $body ) {
            $is_json_body = is_array( $body ) || is_object( $body );
            $args['body'] = $is_json_body ? wp_json_encode( $body ) : $body;

            if ( $is_json_body && ! isset( $args['headers']['Content-Type'] ) ) {
                $args['headers']['Content-Type'] = 'application/json';
            }
        }

        return wp_remote_request( $url, $args );
    }

    function nafcorp_kb_response_data( $response ) {
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = (string) wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );
        $data = is_array( $data ) ? $data : array();

        if ( $code < 200 || $code >= 300 ) {
            $message = nafcorp_get_openai_error_message( $data, $body );
            return new WP_Error(
                'nafcorp_remote_api_error',
                '' !== $message ? $message : 'The remote API returned an error.',
                array( 'status' => $code )
            );
        }

        return array(
            'code' => $code,
            'body' => $body,
            'data' => $data,
        );
    }

    /**
     * Make a new, empty Grok collection with the site's own management key.
     *
     * @return string Id, or '' on failure.
     */
    function nafcorp_kb_new_xai_collection() {
        $management_key = nafcorp_get_xai_management_api_key_plain();
        if ( '' === $management_key ) {
            return '';
        }

        $response = nafcorp_kb_remote_request(
            'https://management-api.x.ai/v1/collections',
            $management_key,
            'POST',
            array( 'collection_name' => 'Chatbot Knowledge Base' )
        );
        $result = nafcorp_kb_response_data( $response );

        if ( is_wp_error( $result ) ) {
            return '';
        }

        return nafcorp_validate_remote_resource_id(
            (string) ( $result['data']['collection_id'] ?? '' )
        );
    }

    function nafcorp_kb_get_xai_collection_id( $create_if_missing = false ) {
        $settings      = get_option( 'nafcorp_ai_intake_settings', array() );
        $collection_id = isset( $settings['xai_collection_id'] )
            ? nafcorp_validate_remote_resource_id( (string) $settings['xai_collection_id'] )
            : '';

        if ( '' !== $collection_id || ! $create_if_missing ) {
            return $collection_id;
        }

        $collection_id = nafcorp_kb_new_xai_collection();
        if ( '' === $collection_id ) {
            return '';
        }

        $settings['xai_collection_id']      = $collection_id;
        $settings['xai_enable_file_search'] = true;
        update_option( 'nafcorp_ai_intake_settings', $settings );

        return $collection_id;
    }

    function nafcorp_kb_get_uploaded_file_data() {
        if ( empty( $_FILES['knowledge_file'] ) || ! is_array( $_FILES['knowledge_file'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- The caller ran check_ajax_referer(); the upload is validated field by field below.
            return new WP_Error( 'nafcorp_no_upload', __( 'No file uploaded.', 'plug-chatbot' ) );
        }

        $uploaded_file = $_FILES['knowledge_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- The caller ran check_ajax_referer(); the upload is validated field by field below.
        $upload_error  = isset( $uploaded_file['error'] ) && is_numeric( $uploaded_file['error'] )
            ? (int) $uploaded_file['error']
            : UPLOAD_ERR_NO_FILE;
        $original_name = isset( $uploaded_file['name'] ) && is_string( $uploaded_file['name'] )
            ? sanitize_file_name( $uploaded_file['name'] )
            : '';
        $tmp_name      = isset( $uploaded_file['tmp_name'] ) && is_string( $uploaded_file['tmp_name'] )
            ? $uploaded_file['tmp_name']
            : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The server path must remain unchanged for is_uploaded_file().
        $size          = isset( $uploaded_file['size'] ) && is_numeric( $uploaded_file['size'] )
            ? absint( $uploaded_file['size'] )
            : 0;

        if ( UPLOAD_ERR_OK !== $upload_error ) {
            $messages = array(
                UPLOAD_ERR_INI_SIZE   => 'The file exceeds the server upload limit.',
                UPLOAD_ERR_FORM_SIZE  => 'The file exceeds the form upload limit.',
                UPLOAD_ERR_PARTIAL    => 'The file was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'The server temporary folder is missing.',
                UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
                UPLOAD_ERR_EXTENSION  => 'A server extension stopped the upload.',
            );

            return new WP_Error(
                'nafcorp_upload_error',
                isset( $messages[ $upload_error ] ) ? $messages[ $upload_error ] : 'Upload failed before processing.'
            );
        }

        if ( '' === $original_name || '' === $tmp_name ) {
            return new WP_Error( 'nafcorp_missing_temp_file', __( 'Temporary upload file not found.', 'plug-chatbot' ) );
        }

        if ( ! is_uploaded_file( $tmp_name ) ) {
            return new WP_Error( 'nafcorp_invalid_upload', __( 'Invalid uploaded file.', 'plug-chatbot' ) );
        }

        if ( ! is_file( $tmp_name ) || ! is_readable( $tmp_name ) ) {
            return new WP_Error( 'nafcorp_unreadable_upload', __( 'The uploaded file is not readable.', 'plug-chatbot' ) );
        }

        $allowed_mimes = array(
            'pdf'  => 'application/pdf',
            'txt'  => 'text/plain',
            'md'   => 'text/markdown',
            'json' => 'application/json',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        );
        $check = wp_check_filetype_and_ext( $tmp_name, $original_name, $allowed_mimes );
        $ext   = isset( $check['ext'] ) ? strtolower( (string) $check['ext'] ) : '';

        if ( '' === $ext || ! isset( $allowed_mimes[ $ext ] ) ) {
            return new WP_Error( 'nafcorp_unsupported_upload', __( 'Unsupported file type.', 'plug-chatbot' ) );
        }

        if ( $size <= 0 ) {
            return new WP_Error( 'nafcorp_empty_upload', __( 'Uploaded file is empty.', 'plug-chatbot' ) );
        }

        if ( $size > 10 * MB_IN_BYTES ) {
            return new WP_Error( 'nafcorp_upload_too_large', __( 'File is too large. Maximum allowed size is 10 MB.', 'plug-chatbot' ) );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the checked upload (is_uploaded_file, type and size) to send it to the AI service; it is never saved.
        $content = file_get_contents( $tmp_name );
        if ( false === $content || '' === $content ) {
            return new WP_Error( 'nafcorp_upload_read_failed', __( 'Failed to read uploaded file.', 'plug-chatbot' ) );
        }

        return array(
            'name'    => str_replace( array( '"', "\r", "\n" ), '', $original_name ),
            'size'    => $size,
            'mime'    => $allowed_mimes[ $ext ],
            'content' => $content,
        );
    }

    function nafcorp_kb_build_multipart_payload( array $file_data ) {
        $boundary = '----NafcorpBoundary' . wp_generate_password( 16, false, false );
        $payload  = '--' . $boundary . "\r\n";
        $payload .= "Content-Disposition: form-data; name=\"purpose\"\r\n\r\nassistants\r\n";
        $payload .= '--' . $boundary . "\r\n";
        $payload .= 'Content-Disposition: form-data; name="file"; filename="' . $file_data['name'] . '"' . "\r\n";
        $payload .= 'Content-Type: ' . $file_data['mime'] . "\r\n\r\n";
        $payload .= $file_data['content'] . "\r\n";
        $payload .= '--' . $boundary . "--\r\n";

        return array(
            'boundary' => $boundary,
            'payload'  => $payload,
        );
    }

    function nafcorp_kb_list_vector_stores() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider = nafcorp_kb_get_request_provider();
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $stores   = array();

        if ( 'xai' === $provider ) {
            $management_key = nafcorp_get_xai_management_api_key_plain();
            if ( '' === $management_key ) {
                wp_send_json_error( array( 'error' => __( 'Add the xAI Management API Key in Plug ChatBot → Settings before managing business files.', 'plug-chatbot' ) ) );
                return;
            }

            $pagination_token = '';
            $page_count       = 0;

            do {
                $url = 'https://management-api.x.ai/v1/collections?limit=100';
                if ( '' !== $pagination_token ) {
                    $url .= '&pagination_token=' . rawurlencode( $pagination_token );
                }

                $result = nafcorp_kb_response_data(
                    nafcorp_kb_remote_request( $url, $management_key, 'GET' )
                );

                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Grok Collections error: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                    return;
                }

                $collections = isset( $result['data']['collections'] ) && is_array( $result['data']['collections'] )
                    ? $result['data']['collections']
                    : array();

                foreach ( $collections as $collection ) {
                    if ( ! is_array( $collection ) ) {
                        continue;
                    }

                    $collection_id = nafcorp_validate_remote_resource_id( (string) ( $collection['collection_id'] ?? '' ) );
                    if ( '' === $collection_id ) {
                        continue;
                    }

                    $stores[] = array(
                        'id'         => $collection_id,
                        'name'       => sanitize_text_field( (string) ( $collection['collection_name'] ?? '' ) ),
                        'file_count' => absint( $collection['documents_count'] ?? 0 ),
                        'status'     => 'ready',
                        'created_at' => sanitize_text_field( (string) ( $collection['created_at'] ?? '' ) ),
                    );
                }

                $pagination_token = isset( $result['data']['pagination_token'] )
                    ? sanitize_text_field( (string) $result['data']['pagination_token'] )
                    : '';
                $page_count++;
            } while ( '' !== $pagination_token && $page_count < 20 );

            $selected_id = nafcorp_get_provider_knowledge_id( 'xai', $settings );
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();
            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your OpenAI API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            $url        = 'https://api.openai.com/v1/vector_stores?limit=100&order=desc';
            $page_count = 0;

            while ( '' !== $url && $page_count < 20 ) {
                $result = nafcorp_kb_response_data( nafcorp_kb_openai_get( $url, $api_key, true ) );
                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'OpenAI business file area error: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                    return;
                }

                $items = isset( $result['data']['data'] ) && is_array( $result['data']['data'] )
                    ? $result['data']['data']
                    : array();

                foreach ( $items as $store ) {
                    if ( ! is_array( $store ) ) {
                        continue;
                    }

                    $store_id = nafcorp_validate_remote_resource_id( (string) ( $store['id'] ?? '' ) );
                    if ( '' === $store_id ) {
                        continue;
                    }

                    $stores[] = array(
                        'id'         => $store_id,
                        'name'       => sanitize_text_field( (string) ( $store['name'] ?? '' ) ),
                        'file_count' => isset( $store['file_counts']['total'] )
                            ? absint( $store['file_counts']['total'] )
                            : absint( $store['file_counts']['completed'] ?? 0 ),
                        'status'     => sanitize_key( (string) ( $store['status'] ?? '' ) ),
                        'created_at' => absint( $store['created_at'] ?? 0 ),
                    );
                }

                $last_id = nafcorp_validate_remote_resource_id( (string) ( $result['data']['last_id'] ?? '' ) );
                $url     = ! empty( $result['data']['has_more'] ) && '' !== $last_id
                    ? 'https://api.openai.com/v1/vector_stores?limit=100&order=desc&after=' . rawurlencode( $last_id )
                    : '';
                $page_count++;
            }

            $selected_id = nafcorp_get_provider_knowledge_id( 'openai', $settings );
        }

        wp_send_json_success(
            array(
                'provider'      => $provider,
                'stores'        => $stores,
                'selected_id'   => $selected_id,
                'file_search'   => nafcorp_get_provider_tool_setting( $provider, 'file_search', $settings ),
                'code_interpreter' => nafcorp_get_provider_tool_setting( $provider, 'code_interpreter', $settings ),
            )
        );
    }

    function nafcorp_kb_select_vector_store() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider        = nafcorp_kb_get_request_provider();
        $action_type_raw = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : '';
        $resource_raw    = isset( $_POST['vs_id'] ) ? sanitize_text_field( wp_unslash( $_POST['vs_id'] ) ) : '';

        if ( '' === $action_type_raw && '' !== $resource_raw ) {
            $action_type_raw = 'select_existing';
        }

        if ( ! in_array( $action_type_raw, array( 'create_new', 'select_existing' ), true ) ) {
            wp_send_json_error( array( 'error' => __( 'Invalid action type.', 'plug-chatbot' ) ) );
            return;
        }

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );

        if ( 'xai' === $provider ) {
            $management_key = nafcorp_get_xai_management_api_key_plain();
            if ( '' === $management_key ) {
                wp_send_json_error( array( 'error' => __( 'Add the xAI Management API Key in Plug ChatBot → Settings before managing business files.', 'plug-chatbot' ) ) );
                return;
            }

            if ( 'create_new' === $action_type_raw ) {
                $name = isset( $_POST['vs_name'] ) ? sanitize_text_field( wp_unslash( $_POST['vs_name'] ) ) : 'Chatbot Knowledge Base';
                $name = trim( $name );
                $name = '' !== $name ? $name : 'Chatbot Knowledge Base';
                $name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 );

                $result = nafcorp_kb_response_data(
                    nafcorp_kb_remote_request(
                        'https://management-api.x.ai/v1/collections',
                        $management_key,
                        'POST',
                        array( 'collection_name' => $name )
                    )
                );

                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not create Grok Collection: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                    return;
                }

                $resource_id = nafcorp_validate_remote_resource_id( (string) ( $result['data']['collection_id'] ?? '' ) );
                if ( '' === $resource_id ) {
                    wp_send_json_error( array( 'error' => __( 'Grok did not return a valid business file area.', 'plug-chatbot' ) ) );
                    return;
                }

                $resource_name = sanitize_text_field( (string) ( $result['data']['collection_name'] ?? $name ) );
            } else {
                $resource_id = nafcorp_validate_remote_resource_id( $resource_raw );
                if ( '' === $resource_id ) {
                    wp_send_json_error( array( 'error' => __( 'The selected Grok business file area could not be verified.', 'plug-chatbot' ) ) );
                    return;
                }

                $result = nafcorp_kb_response_data(
                    nafcorp_kb_remote_request(
                        'https://management-api.x.ai/v1/collections/' . rawurlencode( $resource_id ),
                        $management_key,
                        'GET'
                    )
                );

                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not select Grok Collection: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                    return;
                }

                $verified_id = nafcorp_validate_remote_resource_id( (string) ( $result['data']['collection_id'] ?? '' ) );
                if ( $verified_id !== $resource_id ) {
                    wp_send_json_error( array( 'error' => __( 'Grok returned an unexpected business file area.', 'plug-chatbot' ) ) );
                    return;
                }

                $resource_name = sanitize_text_field( (string) ( $result['data']['collection_name'] ?? '' ) );
            }

            $settings['xai_collection_id']      = $resource_id;
            $settings['xai_enable_file_search'] = true;
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();
            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your OpenAI API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            if ( 'create_new' === $action_type_raw ) {
                $name = isset( $_POST['vs_name'] ) ? sanitize_text_field( wp_unslash( $_POST['vs_name'] ) ) : 'Chatbot Knowledge Base';
                $name = trim( $name );
                $name = '' !== $name ? $name : 'Chatbot Knowledge Base';
                $name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 );

                $result = nafcorp_kb_response_data(
                    nafcorp_kb_remote_request(
                        'https://api.openai.com/v1/vector_stores',
                        $api_key,
                        'POST',
                        array( 'name' => $name ),
                        array( 'OpenAI-Beta' => 'assistants=v2' )
                    )
                );

                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not prepare the OpenAI business file area: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                    return;
                }

                $resource_id = nafcorp_validate_remote_resource_id( (string) ( $result['data']['id'] ?? '' ) );
                if ( '' === $resource_id ) {
                    wp_send_json_error( array( 'error' => __( 'OpenAI did not return a valid business file area.', 'plug-chatbot' ) ) );
                    return;
                }

                $resource_name = sanitize_text_field( (string) ( $result['data']['name'] ?? $name ) );
            } else {
                $resource_id = nafcorp_validate_remote_resource_id( $resource_raw );
                if ( '' === $resource_id ) {
                    wp_send_json_error( array( 'error' => __( 'The selected OpenAI business file area could not be verified.', 'plug-chatbot' ) ) );
                    return;
                }

                $result = nafcorp_kb_response_data(
                    nafcorp_kb_openai_get(
                        'https://api.openai.com/v1/vector_stores/' . rawurlencode( $resource_id ),
                        $api_key,
                        true
                    )
                );

                if ( is_wp_error( $result ) ) {
                    wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not open the OpenAI business file area: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                    return;
                }

                $verified_id = nafcorp_validate_remote_resource_id( (string) ( $result['data']['id'] ?? '' ) );
                if ( $verified_id !== $resource_id ) {
                    wp_send_json_error( array( 'error' => __( 'OpenAI returned an unexpected business file area.', 'plug-chatbot' ) ) );
                    return;
                }

                $resource_name = sanitize_text_field( (string) ( $result['data']['name'] ?? '' ) );
            }

            $settings['openai_vector_store_id']      = $resource_id;
            $settings['openai_enable_file_search']   = true;
            $settings['enable_file_search']          = true;
        }

        update_option( 'nafcorp_ai_intake_settings', $settings );

        wp_send_json_success(
            array(
                'provider' => $provider,
                'vs_id'    => $resource_id,
                'vs_name'  => $resource_name,
            )
        );
    }

    function nafcorp_kb_list_files() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider     = nafcorp_kb_get_request_provider();
        $show_all_raw = isset( $_POST['show_all'] ) ? sanitize_text_field( wp_unslash( $_POST['show_all'] ) ) : '0';
        $show_all     = '1' === $show_all_raw;
        $settings     = get_option( 'nafcorp_ai_intake_settings', array() );
        $knowledge_id = nafcorp_get_provider_knowledge_id( $provider, $settings );
        $out          = array();
        $in_knowledge = array();

        if ( ! $show_all && '' === $knowledge_id ) {
            wp_send_json_success(
                array(
                    'provider'       => $provider,
                    'files'          => array(),
                    'knowledge_id'   => '',
                    'show_all'       => false,
                    'has_processing' => false,
                )
            );
            return;
        }

        if ( 'xai' === $provider ) {
            $api_key        = nafcorp_get_xai_api_key_plain();
            $management_key = nafcorp_get_xai_management_api_key_plain();

            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your Grok API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            if ( '' === $management_key ) {
                wp_send_json_error( array( 'error' => __( 'Add the xAI Management API Key in Plug ChatBot → Settings before managing business files.', 'plug-chatbot' ) ) );
                return;
            }

            $documents = array();
            if ( '' !== $knowledge_id ) {
                $pagination_token = '';
                $page_count       = 0;

                do {
                    $url = 'https://management-api.x.ai/v1/collections/' . rawurlencode( $knowledge_id ) . '/documents?limit=100';
                    if ( '' !== $pagination_token ) {
                        $url .= '&pagination_token=' . rawurlencode( $pagination_token );
                    }

                    $result = nafcorp_kb_response_data( nafcorp_kb_remote_request( $url, $management_key, 'GET' ) );
                    if ( is_wp_error( $result ) ) {
                        wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not load the Grok business files: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                        return;
                    }

                    $page_documents = isset( $result['data']['documents'] ) && is_array( $result['data']['documents'] )
                        ? $result['data']['documents']
                        : array();
                    $documents      = array_merge( $documents, $page_documents );
                    $pagination_token = isset( $result['data']['pagination_token'] )
                        ? sanitize_text_field( (string) $result['data']['pagination_token'] )
                        : '';
                    $page_count++;
                } while ( '' !== $pagination_token && $page_count < 20 );
            }

            foreach ( $documents as $document ) {
                $metadata = isset( $document['file_metadata'] ) && is_array( $document['file_metadata'] )
                    ? $document['file_metadata']
                    : array();
                $file_id  = nafcorp_validate_remote_resource_id( (string) ( $metadata['file_id'] ?? '' ) );

                if ( '' === $file_id ) {
                    continue;
                }

                $raw_status = strtoupper( sanitize_text_field( (string) ( $document['status'] ?? '' ) ) );
                $status     = false !== strpos( $raw_status, 'FAILED' )
                    ? 'failed'
                    : ( false !== strpos( $raw_status, 'PROCESSED' ) ? 'completed' : 'in_progress' );
                $in_knowledge[ $file_id ] = $status;

                if ( ! $show_all ) {
                    $bytes = absint( $metadata['size_bytes'] ?? 0 );
                    $out[] = array(
                        'file_id'     => $file_id,
                        'file_name'   => sanitize_text_field( (string) ( $metadata['name'] ?? $file_id ) ),
                        'upload_date' => sanitize_text_field( (string) ( $metadata['created_at'] ?? '' ) ),
                        'purpose'     => '',
                        'size'        => $bytes,
                        'size_str'    => size_format( $bytes, 1 ),
                        'status'      => $status,
                        'in_vs'       => true,
                        'vs_status'   => $status,
                    );
                }
            }

            if ( $show_all ) {
                $pagination_token = '';
                $page_count       = 0;

                do {
                    $url = 'https://api.x.ai/v1/files?limit=100&order=desc&sort_by=created_at';
                    if ( '' !== $pagination_token ) {
                        $url .= '&pagination_token=' . rawurlencode( $pagination_token );
                    }

                    $result = nafcorp_kb_response_data( nafcorp_kb_remote_request( $url, $api_key, 'GET' ) );
                    if ( is_wp_error( $result ) ) {
                        wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not load Grok files: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                        return;
                    }

                    if ( isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ) {
                        $files = $result['data']['data'];
                    } elseif ( isset( $result['data']['files'] ) && is_array( $result['data']['files'] ) ) {
                        $files = $result['data']['files'];
                    } else {
                        $files = array();
                    }

                    foreach ( $files as $file ) {
                        if ( ! is_array( $file ) ) {
                            continue;
                        }

                        $file_id = nafcorp_validate_remote_resource_id( (string) ( $file['id'] ?? '' ) );
                        if ( '' === $file_id ) {
                            continue;
                        }

                        $bytes = absint( $file['bytes'] ?? 0 );
                        $out[] = array(
                            'file_id'     => $file_id,
                            'file_name'   => sanitize_text_field( (string) ( $file['filename'] ?? $file_id ) ),
                            'upload_date' => absint( $file['created_at'] ?? 0 ),
                            'purpose'     => sanitize_key( (string) ( $file['purpose'] ?? '' ) ),
                            'size'        => $bytes,
                            'size_str'    => size_format( $bytes, 1 ),
                            'status'      => sanitize_key( (string) ( $file['status'] ?? '' ) ),
                            'in_vs'       => isset( $in_knowledge[ $file_id ] ),
                            'vs_status'   => isset( $in_knowledge[ $file_id ] ) ? $in_knowledge[ $file_id ] : '',
                        );
                    }

                    $pagination_token = isset( $result['data']['pagination_token'] )
                        ? sanitize_text_field( (string) $result['data']['pagination_token'] )
                        : ( isset( $result['data']['next_page_token'] ) ? sanitize_text_field( (string) $result['data']['next_page_token'] ) : '' );
                    $page_count++;
                } while ( count( $files ) >= 100 && '' !== $pagination_token && $page_count < 20 );
            }
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();
            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your OpenAI API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            if ( '' !== $knowledge_id ) {
                $url        = 'https://api.openai.com/v1/vector_stores/' . rawurlencode( $knowledge_id ) . '/files?limit=100';
                $page_count = 0;

                while ( '' !== $url && $page_count < 20 ) {
                    $result = nafcorp_kb_response_data( nafcorp_kb_openai_get( $url, $api_key, true ) );
                    if ( is_wp_error( $result ) ) {
                        wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not load the OpenAI business files: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                        return;
                    }

                    $files = isset( $result['data']['data'] ) && is_array( $result['data']['data'] )
                        ? $result['data']['data']
                        : array();

                    foreach ( $files as $file ) {
                        $file_id = nafcorp_validate_remote_resource_id( (string) ( $file['file_id'] ?? ( $file['id'] ?? '' ) ) );
                        if ( '' !== $file_id ) {
                            $in_knowledge[ $file_id ] = sanitize_key( (string) ( $file['status'] ?? 'completed' ) );
                        }
                    }

                    $last_id = nafcorp_validate_remote_resource_id( (string) ( $result['data']['last_id'] ?? '' ) );
                    $url     = ! empty( $result['data']['has_more'] ) && '' !== $last_id
                        ? 'https://api.openai.com/v1/vector_stores/' . rawurlencode( $knowledge_id ) . '/files?limit=100&after=' . rawurlencode( $last_id )
                        : '';
                    $page_count++;
                }
            }

            $files = array();
            if ( $show_all ) {
                $url        = 'https://api.openai.com/v1/files?limit=100&order=desc';
                $page_count = 0;

                while ( '' !== $url && $page_count < 20 ) {
                    $result = nafcorp_kb_response_data( nafcorp_kb_openai_get( $url, $api_key, false ) );
                    if ( is_wp_error( $result ) ) {
                        wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not load OpenAI files: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
                        return;
                    }

                    $page_files = isset( $result['data']['data'] ) && is_array( $result['data']['data'] )
                        ? $result['data']['data']
                        : array();
                    $files      = array_merge( $files, $page_files );
                    $last_id    = nafcorp_validate_remote_resource_id( (string) ( $result['data']['last_id'] ?? '' ) );
                    $url        = ! empty( $result['data']['has_more'] ) && '' !== $last_id
                        ? 'https://api.openai.com/v1/files?limit=100&order=desc&after=' . rawurlencode( $last_id )
                        : '';
                    $page_count++;
                }
            } else {
                foreach ( array_keys( $in_knowledge ) as $file_id ) {
                    $result = nafcorp_kb_response_data(
                        nafcorp_kb_openai_get( 'https://api.openai.com/v1/files/' . rawurlencode( $file_id ), $api_key, false )
                    );
                    if ( ! is_wp_error( $result ) && ! empty( $result['data']['id'] ) ) {
                        $files[] = $result['data'];
                    }
                }
            }

            foreach ( $files as $file ) {
                if ( ! is_array( $file ) ) {
                    continue;
                }

                $file_id = nafcorp_validate_remote_resource_id( (string) ( $file['id'] ?? '' ) );
                if ( '' === $file_id ) {
                    continue;
                }

                $bytes = absint( $file['bytes'] ?? 0 );
                $out[] = array(
                    'file_id'     => $file_id,
                    'file_name'   => sanitize_text_field( (string) ( $file['filename'] ?? $file_id ) ),
                    'upload_date' => absint( $file['created_at'] ?? 0 ),
                    'purpose'     => sanitize_key( (string) ( $file['purpose'] ?? '' ) ),
                    'size'        => $bytes,
                    'size_str'    => size_format( $bytes, 1 ),
                    'status'      => sanitize_key( (string) ( $file['status'] ?? '' ) ),
                    'in_vs'       => isset( $in_knowledge[ $file_id ] ),
                    'vs_status'   => isset( $in_knowledge[ $file_id ] ) ? $in_knowledge[ $file_id ] : '',
                );
            }
        }

        usort(
            $out,
            static function ( $left, $right ) {
                if ( $left['in_vs'] !== $right['in_vs'] ) {
                    return $right['in_vs'] ? 1 : -1;
                }

                $left_time  = is_numeric( $left['upload_date'] ) ? (int) $left['upload_date'] : strtotime( (string) $left['upload_date'] );
                $right_time = is_numeric( $right['upload_date'] ) ? (int) $right['upload_date'] : strtotime( (string) $right['upload_date'] );
                return $right_time <=> $left_time;
            }
        );

        $has_processing = false;
        foreach ( $out as $file ) {
            if ( 'in_progress' === $file['vs_status'] ) {
                $has_processing = true;
                break;
            }
        }

        wp_send_json_success(
            array(
                'provider'       => $provider,
                'files'          => $out,
                'knowledge_id'   => $knowledge_id,
                'show_all'       => $show_all,
                'has_processing' => $has_processing,
            )
        );
    }

    function nafcorp_kb_upload_file() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider  = nafcorp_kb_get_request_provider();
        $file_data = nafcorp_kb_get_uploaded_file_data();
        if ( is_wp_error( $file_data ) ) {
            wp_send_json_error( array( 'error' => sanitize_text_field( $file_data->get_error_message() ) ) );
            return;
        }

        $uploaded = nafcorp_kb_upload_data( $provider, $file_data );
        if ( is_wp_error( $uploaded ) ) {
            wp_send_json_error( array( 'error' => sanitize_text_field( $uploaded->get_error_message() ) ) );
            return;
        }

        wp_send_json_success( $uploaded );
    }

    /**
     * Upload file data to the provider and add it to the knowledge library.
     *
     * @param string $provider  openai | xai.
     * @param array  $file_data name, size, mime, content.
     * @return array|WP_Error provider, file_id, file_name, upload_date.
     */
    /**
     * Upload text as a file and add it to a library.
     *
     * @param string $provider  openai | xai.
     * @param array  $file_data File data.
     * @param string $library   Library to add it to ('' = the live chatbot's).
     */
    function nafcorp_kb_upload_data( $provider, array $file_data, $library = '' ) {
        $library = nafcorp_validate_remote_resource_id( (string) $library );
        $multipart = nafcorp_kb_build_multipart_payload( $file_data );

        if ( 'xai' === $provider ) {
            $api_key        = nafcorp_get_xai_api_key_plain();
            $management_key = nafcorp_get_xai_management_api_key_plain();

            if ( '' === $api_key ) {
                return new WP_Error( 'nafcorp_kb_upload', __( 'Connect your Grok API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) );
            }

            if ( '' === $management_key ) {
                return new WP_Error( 'nafcorp_kb_upload', __( 'Add the xAI Management API Key in Plug ChatBot → Settings before uploading business files.', 'plug-chatbot' ) );
            }

            $collection_id = '' !== $library ? $library : nafcorp_kb_get_xai_collection_id( true );
            if ( '' === $collection_id ) {
                return new WP_Error( 'nafcorp_kb_upload', __( 'Could not prepare storage for Grok business files.', 'plug-chatbot' ) );
            }

            $upload_response = nafcorp_kb_remote_request(
                'https://api.x.ai/v1/files',
                $api_key,
                'POST',
                $multipart['payload'],
                array( 'Content-Type' => 'multipart/form-data; boundary=' . $multipart['boundary'] )
            );
            $upload_result = nafcorp_kb_response_data( $upload_response );

            if ( is_wp_error( $upload_result ) ) {
                return new WP_Error( 'nafcorp_kb_upload', sprintf( /* translators: %s: error message from the AI service. */ __( 'Grok upload error: %s', 'plug-chatbot' ), sanitize_text_field( $upload_result->get_error_message() ) ) );
            }

            $file_id = nafcorp_validate_remote_resource_id( (string) ( $upload_result['data']['id'] ?? '' ) );
            if ( '' === $file_id ) {
                return new WP_Error( 'nafcorp_kb_upload', 'xAI did not return a valid file ID.' );
            }

            $attach_result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request(
                    'https://management-api.x.ai/v1/collections/' . rawurlencode( $collection_id ) . '/documents/' . rawurlencode( $file_id ),
                    $management_key,
                    'POST'
                )
            );

            if ( is_wp_error( $attach_result ) ) {
                nafcorp_kb_remote_request( 'https://api.x.ai/v1/files/' . rawurlencode( $file_id ), $api_key, 'DELETE' );
                return new WP_Error( 'nafcorp_kb_upload', sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not prepare the file for Grok customer answers: %s', 'plug-chatbot' ), sanitize_text_field( $attach_result->get_error_message() ) ) );
            }

            $file_name   = sanitize_text_field( (string) ( $upload_result['data']['filename'] ?? $file_data['name'] ) );
            $created_at  = absint( $upload_result['data']['created_at'] ?? 0 );
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();

            if ( '' === $api_key ) {
                return new WP_Error( 'nafcorp_kb_upload', __( 'Connect your OpenAI API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) );
            }

            $store_id = '' !== $library ? $library : nafcorp_kb_get_vector_store_id( $api_key );
            if ( '' === $store_id ) {
                return new WP_Error( 'nafcorp_kb_upload', __( 'Could not prepare storage for OpenAI business files.', 'plug-chatbot' ) );
            }

            $upload_result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request(
                    'https://api.openai.com/v1/files',
                    $api_key,
                    'POST',
                    $multipart['payload'],
                    array( 'Content-Type' => 'multipart/form-data; boundary=' . $multipart['boundary'] )
                )
            );

            if ( is_wp_error( $upload_result ) ) {
                return new WP_Error( 'nafcorp_kb_upload', sprintf( /* translators: %s: error message from the AI service. */ __( 'OpenAI upload error: %s', 'plug-chatbot' ), sanitize_text_field( $upload_result->get_error_message() ) ) );
            }

            $file_id = nafcorp_validate_remote_resource_id( (string) ( $upload_result['data']['id'] ?? '' ) );
            if ( '' === $file_id ) {
                return new WP_Error( 'nafcorp_kb_upload', __( 'OpenAI did not return a valid file ID.', 'plug-chatbot' ) );
            }

            $attach_result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request(
                    'https://api.openai.com/v1/vector_stores/' . rawurlencode( $store_id ) . '/files',
                    $api_key,
                    'POST',
                    array( 'file_id' => $file_id ),
                    array( 'OpenAI-Beta' => 'assistants=v2' )
                )
            );

            if ( is_wp_error( $attach_result ) ) {
                nafcorp_kb_openai_delete( 'https://api.openai.com/v1/files/' . rawurlencode( $file_id ), $api_key, false );
                return new WP_Error( 'nafcorp_kb_upload', sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not prepare the file for OpenAI customer answers: %s', 'plug-chatbot' ), sanitize_text_field( $attach_result->get_error_message() ) ) );
            }

            $file_name  = sanitize_text_field( (string) ( $upload_result['data']['filename'] ?? $file_data['name'] ) );
            $created_at = absint( $upload_result['data']['created_at'] ?? 0 );
        }

        return array(
            'provider'    => $provider,
            'file_id'     => $file_id,
            'file_name'   => $file_name,
            'upload_date' => $created_at,
        );
    }

    function nafcorp_kb_attach_file() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider    = nafcorp_kb_get_request_provider();
        $file_id_raw = isset( $_POST['file_id'] ) ? sanitize_text_field( wp_unslash( $_POST['file_id'] ) ) : '';
        $file_id     = nafcorp_validate_remote_resource_id( $file_id_raw );

        if ( '' === $file_id ) {
            wp_send_json_error( array( 'error' => __( 'Missing or invalid file ID.', 'plug-chatbot' ) ) );
            return;
        }

        if ( 'xai' === $provider ) {
            $management_key = nafcorp_get_xai_management_api_key_plain();

            if ( '' === $management_key ) {
                wp_send_json_error( array( 'error' => __( 'Add the xAI Management API Key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            $knowledge_id = nafcorp_kb_get_xai_collection_id( true );
            if ( '' === $knowledge_id ) {
                wp_send_json_error( array( 'error' => __( 'Could not prepare storage for Grok business files.', 'plug-chatbot' ) ) );
                return;
            }

            $result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request(
                    'https://management-api.x.ai/v1/collections/' . rawurlencode( $knowledge_id ) . '/documents/' . rawurlencode( $file_id ),
                    $management_key,
                    'POST'
                )
            );
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();

            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your OpenAI API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            $knowledge_id = nafcorp_kb_get_vector_store_id( $api_key );
            if ( '' === $knowledge_id ) {
                wp_send_json_error( array( 'error' => __( 'Could not prepare storage for OpenAI business files.', 'plug-chatbot' ) ) );
                return;
            }

            $result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request(
                    'https://api.openai.com/v1/vector_stores/' . rawurlencode( $knowledge_id ) . '/files',
                    $api_key,
                    'POST',
                    array( 'file_id' => $file_id ),
                    array( 'OpenAI-Beta' => 'assistants=v2' )
                )
            );
        }

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not use the file in customer answers: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
            return;
        }

        wp_send_json_success( array( 'provider' => $provider, 'file_id' => $file_id, 'knowledge_id' => $knowledge_id ) );
    }

    function nafcorp_kb_detach_file() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider    = nafcorp_kb_get_request_provider();
        $file_id_raw = isset( $_POST['file_id'] ) ? sanitize_text_field( wp_unslash( $_POST['file_id'] ) ) : '';
        $file_id     = nafcorp_validate_remote_resource_id( $file_id_raw );
        $settings    = get_option( 'nafcorp_ai_intake_settings', array() );
        $knowledge_id = nafcorp_get_provider_knowledge_id( $provider, $settings );

        if ( '' === $file_id || '' === $knowledge_id ) {
            wp_send_json_error( array( 'error' => __( 'The selected file or its business knowledge storage is unavailable.', 'plug-chatbot' ) ) );
            return;
        }

        if ( 'xai' === $provider ) {
            $management_key = nafcorp_get_xai_management_api_key_plain();
            if ( '' === $management_key ) {
                wp_send_json_error( array( 'error' => __( 'Add the xAI Management API Key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            $result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request(
                    'https://management-api.x.ai/v1/collections/' . rawurlencode( $knowledge_id ) . '/documents/' . rawurlencode( $file_id ),
                    $management_key,
                    'DELETE'
                )
            );
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();
            $result  = nafcorp_kb_response_data(
                nafcorp_kb_openai_delete(
                    'https://api.openai.com/v1/vector_stores/' . rawurlencode( $knowledge_id ) . '/files/' . rawurlencode( $file_id ),
                    $api_key,
                    true
                )
            );
        }

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not stop using the file in customer answers: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
            return;
        }

        wp_send_json_success( array( 'message' => __( 'The file will no longer be used in customer answers.', 'plug-chatbot' ) ) );
    }

    function nafcorp_kb_save_tool_toggles() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider = nafcorp_kb_get_request_provider();
        $file_search_raw = isset( $_POST['enable_file_search'] ) ? sanitize_text_field( wp_unslash( $_POST['enable_file_search'] ) ) : '0';
        $code_interpreter_raw = isset( $_POST['enable_code_interpreter'] ) ? sanitize_text_field( wp_unslash( $_POST['enable_code_interpreter'] ) ) : '0';
        $file_search = '1' === $file_search_raw;
        $code_interpreter = '1' === $code_interpreter_raw;
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );

        $settings[ $provider . '_enable_file_search' ]      = $file_search;
        $settings[ $provider . '_enable_code_interpreter' ] = $code_interpreter;

        if ( 'openai' === $provider ) {
            $settings['enable_file_search']      = $file_search;
            $settings['enable_code_interpreter'] = $code_interpreter;
        }

        update_option( 'nafcorp_ai_intake_settings', $settings );

        wp_send_json_success(
            array(
                'provider'                => $provider,
                'enable_file_search'      => $file_search,
                'enable_code_interpreter' => $code_interpreter,
            )
        );
    }

    function nafcorp_kb_delete_file() {
        nafcorp_kb_require_cap();
        check_ajax_referer( 'nafcorp_kb_nonce', 'nonce' );

        $provider    = nafcorp_kb_get_request_provider();
        $file_id_raw = isset( $_POST['file_id'] ) ? sanitize_text_field( wp_unslash( $_POST['file_id'] ) ) : '';
        $file_id     = nafcorp_validate_remote_resource_id( $file_id_raw );
        $settings    = get_option( 'nafcorp_ai_intake_settings', array() );
        $knowledge_id = nafcorp_get_provider_knowledge_id( $provider, $settings );

        if ( '' === $file_id ) {
            wp_send_json_error( array( 'error' => __( 'Missing or invalid file ID.', 'plug-chatbot' ) ) );
            return;
        }

        if ( 'xai' === $provider ) {
            $api_key        = nafcorp_get_xai_api_key_plain();
            $management_key = nafcorp_get_xai_management_api_key_plain();

            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your Grok API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            if ( '' !== $knowledge_id && '' !== $management_key ) {
                nafcorp_kb_remote_request(
                    'https://management-api.x.ai/v1/collections/' . rawurlencode( $knowledge_id ) . '/documents/' . rawurlencode( $file_id ),
                    $management_key,
                    'DELETE'
                );
            }

            $result = nafcorp_kb_response_data(
                nafcorp_kb_remote_request( 'https://api.x.ai/v1/files/' . rawurlencode( $file_id ), $api_key, 'DELETE' )
            );
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();
            if ( '' === $api_key ) {
                wp_send_json_error( array( 'error' => __( 'Connect your OpenAI API key in Plug ChatBot → Settings first.', 'plug-chatbot' ) ) );
                return;
            }

            if ( '' !== $knowledge_id ) {
                nafcorp_kb_openai_delete(
                    'https://api.openai.com/v1/vector_stores/' . rawurlencode( $knowledge_id ) . '/files/' . rawurlencode( $file_id ),
                    $api_key,
                    true
                );
            }

            $result = nafcorp_kb_response_data(
                nafcorp_kb_openai_delete( 'https://api.openai.com/v1/files/' . rawurlencode( $file_id ), $api_key, false )
            );
        }

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => sprintf( /* translators: %s: error message from the AI service. */ __( 'Could not delete the file: %s', 'plug-chatbot' ), sanitize_text_field( $result->get_error_message() ) ) ) );
            return;
        }

        wp_send_json_success( array( 'message' => __( 'Deleted', 'plug-chatbot' ) ) );
    }



if ( ! function_exists( 'nafcorp_admin_settings_strings' ) ) {
    /**
     * Texts for assets/js/admin-settings.js (knowledge files and preview), translated here.
     *
     * @return array<string, string>
     */
    function nafcorp_admin_settings_strings() {
        return array(
            'ajax_missing'      => __( 'This page could not reach the server. Please reload the page.', 'plug-chatbot' ),
            'bad_response'      => __( 'The server returned an unexpected response.', 'plug-chatbot' ),
            'request_failed'    => __( 'The request could not be completed.', 'plug-chatbot' ),
            'online_voice'      => __( 'Online · AI-generated voice', 'plug-chatbot' ),
            'online'            => __( 'Online', 'plug-chatbot' ),
            'assistant'         => __( 'AI Assistant', 'plug-chatbot' ),
            'opening'           => __( 'Hello! How can I help you today?', 'plug-chatbot' ),
            'loading_files'     => __( 'Loading your business files…', 'plug-chatbot' ),
            'ready'             => __( 'Ready for answers', 'plug-chatbot' ),
            'attention'         => __( 'Needs attention', 'plug-chatbot' ),
            'preparing'         => __( 'Preparing', 'plug-chatbot' ),
            'unused'            => __( 'Not used in answers', 'plug-chatbot' ),
            'attaching'         => __( 'Adding the file to customer answers…', 'plug-chatbot' ),
            'detaching'         => __( 'Removing the file from customer answers…', 'plug-chatbot' ),
            'deleting'          => __( 'Deleting the file…', 'plug-chatbot' ),
            'updating'          => __( 'Updating the file…', 'plug-chatbot' ),
            'deleted'           => __( 'The file was deleted.', 'plug-chatbot' ),
            'updated'           => __( 'The file setting was updated.', 'plug-chatbot' ),
            'business_file'     => __( 'Business file', 'plug-chatbot' ),
            'none_account'      => __( 'No files were found in this account', 'plug-chatbot' ),
            'none_yet'          => __( 'No business files are connected yet', 'plug-chatbot' ),
            'none_account_help' => __( 'Upload a file here or check that the selected provider key has access to the expected account.', 'plug-chatbot' ),
            'none_yet_help'     => __( 'Upload a current service guide, FAQ, policy, price list, or support document to get started.', 'plug-chatbot' ),
            'stop_using'        => __( 'Stop using', 'plug-chatbot' ),
            'use_for_answers'   => __( 'Use for answers', 'plug-chatbot' ),
            'delete'            => __( 'Delete', 'plug-chatbot' ),
            'delete_confirm'    => __( 'Delete this file from the connected AI account? This cannot be undone.', 'plug-chatbot' ),
            'load_failed'       => __( 'Business files could not be loaded', 'plug-chatbot' ),
            'bad_type'          => __( 'Please choose a PDF, TXT, DOC, DOCX, MD, or JSON file.', 'plug-chatbot' ),
            'too_big'           => __( 'The selected file is larger than 10 MB.', 'plug-chatbot' ),
            'choose_file'       => __( 'Choose a file before uploading.', 'plug-chatbot' ),
            'uploading'         => __( 'Uploading…', 'plug-chatbot' ),
            'uploading_status'  => __( 'Uploading and preparing the file for customer answers…', 'plug-chatbot' ),
            'upload_button'     => __( 'Upload business file', 'plug-chatbot' ),
            'uploaded'          => __( 'The file was uploaded. It may take a short time before it is ready for answers.', 'plug-chatbot' ),
            'writing'           => __( 'Writing…', 'plug-chatbot' ),
            'writing_status'    => __( 'Your AI service is writing the page from your notes…', 'plug-chatbot' ),
            'draft_ready'       => __( 'Draft ready. Check it, change anything that is wrong, then click Add to knowledge.', 'plug-chatbot' ),
            'adding_page'       => __( 'Adding the page to your knowledge…', 'plug-chatbot' ),
            'page_added'        => __( 'The page was added. It may take a short time before it is ready for answers.', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_transcript_saved_messages' ) ) {
    /**
     * The saved messages of this browser's current chat (visitor, chatbot
     * and team replies), oldest first, as role/content pairs.
     *
     * @return array
     */
    function nafcorp_transcript_saved_messages() {
        if ( ! function_exists( 'nafcorp_state_get' ) || ! function_exists( 'nafcorp_table' ) ) {
            return array();
        }
        $id = (int) nafcorp_state_get( 'nafcorp_conversation_id', 0 );
        if ( $id <= 0 ) {
            return array();
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT sender, user_id, body FROM %i WHERE conversation_id = %d AND sender IN ('visitor','ai','agent') ORDER BY id ASC LIMIT 500", nafcorp_table( 'messages' ), $id ), ARRAY_A );
        $roles = array( 'visitor' => 'user', 'ai' => 'assistant', 'agent' => 'agent' );
        $out   = array();
        foreach ( $rows as $row ) {
            $msg = array(
                'role'    => $roles[ $row['sender'] ],
                'content' => (string) $row['body'],
            );
            if ( 'agent' === $row['sender'] && function_exists( 'nafcorp_inbox_agent_name' ) ) {
                $msg['name'] = (string) nafcorp_inbox_agent_name( (int) $row['user_id'] );
            }
            $out[] = $msg;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_transcript_names' ) ) {
    /**
     * The names shown in a chat transcript email: the visitor's name (or
     * "Visitor"), the chatbot's name and "Team" for team replies.
     *
     * @param array $settings Chatbot settings.
     * @return array<string, string> role => name.
     */
    function nafcorp_transcript_names( $settings ) {
        $bot     = trim( (string) ( is_array( $settings ) ? ( $settings['bot_name'] ?? '' ) : '' ) );
        $visitor = '';
        if ( function_exists( 'nafcorp_current_conversation_id' ) && function_exists( 'nafcorp_table' ) ) {
            $id = (int) nafcorp_current_conversation_id( false );
            if ( $id > 0 ) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $visitor = trim( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT visitor_name FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), $id ) ) );
            }
        }
        return array(
            'user'      => '' !== $visitor ? $visitor : __( 'Visitor', 'plug-chatbot' ),
            'assistant' => '' !== $bot ? $bot : __( 'Chatbot', 'plug-chatbot' ),
            'team'      => __( 'Team', 'plug-chatbot' ),
        );
    }
}
