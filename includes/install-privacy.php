<?php
/**
 * Activation, database tables, clean-up, deactivation and privacy tools.
 * Moved from plug-chatbot.php (no change in behaviour).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================
// PLUGIN ACTIVATION / DEACTIVATION
// ============================================================

register_activation_hook( NAFCORP_CHATBOT_FILE, 'nafcorp_ai_intake_activate' );

if ( ! function_exists( 'nafcorp_ai_intake_activate' ) ) {
    function nafcorp_ai_intake_activate() {
        $default_settings = array(
            'api_key'                         => '',
            'ai_provider'                     => 'openai',
            'openai_model'                    => '',
            'xai_model'                       => '',
            'voice'                           => 'alloy',
            'system_prompt'                   => 'You are a helpful and professional AI business assistant. Your goal is to assist users efficiently based on the specific business context provided in these settings. Always be polite, concise, and solution-oriented.',
            // Voice replies cost extra per message, so they start off.
            'enable_tts'                      => false,
            'model'                           => '',
            'temperature'                     => 0.7,
            'max_tokens'                      => 500,
            'bot_name'                        => 'AI Assistant',
            'opening_message'                 => 'Hello! How can I help you today?',
            'starters'                       => array(),
            'primary_color'                   => '#1DFF85',
            'position'                        => 'right',
            'enable_file_search'              => true,
            'enable_code_interpreter'         => false,
            'openai_enable_file_search'       => true,
            'openai_enable_code_interpreter'  => false,
            'xai_enable_file_search'          => true,
            'xai_enable_code_interpreter'     => false,
            // New installs save chats in WordPress so the Dashboard,
            // Conversations and Leads pages work. Can be turned off.
            'enable_wp_chat_history'          => true,
        );

        if ( ! get_option( 'nafcorp_ai_intake_settings' ) ) {
            add_option( 'nafcorp_ai_intake_settings', $default_settings );
        }

        if ( null === get_option( 'nafcorp_openai_api_key', null ) ) {
            add_option( 'nafcorp_openai_api_key', '', '', 'no' );
        }

        if ( null === get_option( 'nafcorp_xai_api_key', null ) ) {
            add_option( 'nafcorp_xai_api_key', '', '', 'no' );
        }

        if ( null === get_option( 'nafcorp_xai_management_api_key', null ) ) {
            add_option( 'nafcorp_xai_management_api_key', '', '', 'no' );
        }

        update_option( 'nafcorp_ai_intake_version', NAFCORP_AI_INTAKE_VERSION, false );

        // Voice replies are sent as data in the chat, so no uploads folder is
        // created. Uninstall still removes the folder older versions made.

        // Schedule cleanup for old audio files
        if ( ! wp_next_scheduled( 'nafcorp_cleanup_audio_files' ) ) {
            wp_schedule_event( time(), 'daily', 'nafcorp_cleanup_audio_files' );
        }

        nafcorp_create_tables();
    }
}

if ( ! defined( 'NAFCORP_DB_VERSION' ) ) {
    define( 'NAFCORP_DB_VERSION', 31 );
}

if ( ! function_exists( 'nafcorp_create_tables' ) ) {
    /**
     * Create or update the plugin tables. Safe to run more than once.
     */
    function nafcorp_create_tables() {
        global $wpdb;
        $table_name      = $wpdb->prefix . 'nafcorp_chat_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table_name} (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            user_id mediumint(9) NOT NULL,
            visitor_email varchar(100) DEFAULT '' NOT NULL,
            transcript longtext NOT NULL,
            ip_address varchar(100) DEFAULT '' NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY visitor_email (visitor_email)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        dbDelta( nafcorp_data_schema() );

        // Old saved chats up to this point are copied into the new tables by
        // the daily job; anything newer is already saved there directly.
        if ( false === get_option( 'nafcorp_legacy_logs_max_id', false ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $max_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', $table_name ) );
            update_option( 'nafcorp_legacy_logs_max_id', $max_id, false );
        }

        // Unanswered questions, languages and countries are recorded from now on.
        if ( ! get_option( 'nafcorp_insights_since' ) ) {
            update_option( 'nafcorp_insights_since', wp_date( 'Y-m-d' ), false );
        }

        // v8: leads with a name, email and phone are qualified automatically
        // (app rule), unless the team set a status.
        if ( (int) get_option( 'nafcorp_db_version', 0 ) < 8 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE status = %s AND qualification = %s AND name <> %s AND email <> %s AND phone <> %s', nafcorp_table( 'leads' ), 'qualified', 'new', '', '', '', '' ) );
        }

        // v13: when the team first took over a chat, for Analytics. Older
        // chats use the time the visitor started waiting or the team's first
        // reply.
        if ( (int) get_option( 'nafcorp_db_version', 0 ) < 13 ) {
            $c = nafcorp_table( 'conversations' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i c SET c.handoff_at = COALESCE(c.waiting_since, (SELECT MIN(m.created_at) FROM %i m WHERE m.conversation_id = c.id AND m.sender = %s)) WHERE c.handoff_at IS NULL AND (c.handled_by <> %s OR c.agent_message_count > 0)', $c, nafcorp_table( 'messages' ), 'agent', 'ai' ) );
        }

        // v18: the Chat agent role (team members who answer chats).
        if ( function_exists( 'nafcorp_team_install_role' ) ) {
            nafcorp_team_install_role();
        }

        update_option( 'nafcorp_db_version', NAFCORP_DB_VERSION, false );
    }
}

if ( ! function_exists( 'nafcorp_maybe_upgrade_db' ) ) {
    /**
     * Plugin updates do not run the activation hook, so table changes are
     * applied here when the stored DB version is older.
     */
    function nafcorp_maybe_upgrade_db() {
        if ( (int) get_option( 'nafcorp_db_version', 0 ) < NAFCORP_DB_VERSION ) {
            nafcorp_create_tables();
        }

        if ( ! wp_next_scheduled( 'nafcorp_cleanup_audio_files' ) ) {
            wp_schedule_event( time(), 'daily', 'nafcorp_cleanup_audio_files' );
        }
    }
}
add_action( 'plugins_loaded', 'nafcorp_maybe_upgrade_db' );

if ( ! function_exists( 'nafcorp_cleanup_old_chat_logs' ) ) {
    /**
     * Daily: delete saved chat logs older than the retention setting
     * (chat_log_retention_days, default 180, 0 = keep forever).
     * Deletes in small batches so it never locks the table for long.
     */
    function nafcorp_cleanup_old_chat_logs() {
        global $wpdb;

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $days     = isset( $settings['chat_log_retention_days'] ) ? max( 0, (int) $settings['chat_log_retention_days'] ) : 180;

        if ( $days <= 0 ) {
            return;
        }

        $table  = preg_replace( '/[^A-Za-z0-9_]/', '', $wpdb->prefix . 'nafcorp_chat_logs' );
        // created_at is stored in site time (current_time), so compare in site time.
        $cutoff = wp_date( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

        for ( $batch = 0; $batch < 20; $batch++ ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $deleted = $wpdb->query(
                $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s LIMIT 500', $table, $cutoff )
            );

            if ( ! $deleted || $deleted < 500 ) {
                break;
            }
        }
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_cleanup_old_chat_logs', 20 );

register_deactivation_hook( NAFCORP_CHATBOT_FILE, 'nafcorp_ai_intake_deactivate' );

if ( ! function_exists( 'nafcorp_ai_intake_deactivate' ) ) {
    function nafcorp_ai_intake_deactivate() {
        wp_clear_scheduled_hook( 'nafcorp_cleanup_audio_files' );
        wp_unschedule_hook( 'nafcorp_lead_details' );
        wp_unschedule_hook( 'nafcorp_ticket_auto_summary' );
        wp_unschedule_hook( 'nafcorp_memory_facts' );
        wp_unschedule_hook( 'nafcorp_convmem_summarize' );
        wp_unschedule_hook( 'nafcorp_kb_sync' );
        wp_unschedule_hook( 'nafcorp_kb_refresh' );
        wp_unschedule_hook( 'nafcorp_hubspot_sync' );
        wp_unschedule_hook( 'nafcorp_hubspot_note_send' );
        wp_unschedule_hook( 'nafcorp_hubspot_ticket_send' );
        wp_unschedule_hook( 'nafcorp_ghl_sync' );
        wp_unschedule_hook( 'nafcorp_ghl_note_send' );
        wp_unschedule_hook( 'nafcorp_meta_process' );
        wp_unschedule_hook( 'nafcorp_appt_reminders' );
        wp_unschedule_hook( 'nafcorp_notify_weekly' );
        wp_unschedule_hook( 'nafcorp_routing_sweep' );
        wp_unschedule_hook( 'nafcorp_stock_check' );

        $upload_dir = wp_upload_dir();
        $audio_dir  = $upload_dir['basedir'] . '/nafcorp-ai/';

        if ( is_dir( $audio_dir ) ) {
            $files = glob( $audio_dir . 'audio_*.mp3' );
            if ( $files ) {
                foreach ( $files as $file ) {
                    wp_delete_file( $file );
                }
            }
        }
    }
}

add_action( 'admin_init', 'nafcorp_add_privacy_policy_content' );
add_filter( 'wp_privacy_personal_data_exporters', 'nafcorp_register_privacy_exporters' );
add_filter( 'wp_privacy_personal_data_erasers', 'nafcorp_register_privacy_erasers' );

if ( ! function_exists( 'nafcorp_add_privacy_policy_content' ) ) {
    function nafcorp_add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        $content  = '<p>' . esc_html__( 'Plug ChatBot sends visitor chat messages and configured chatbot instructions to the active AI provider, either OpenAI or xAI. Optional visitor contact details may also be included when visitor capture is enabled.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'Business files are sent only to the AI service selected in Plug ChatBot → AI Builder → Knowledge. Each provider stores and prepares those files inside the connected account. Extra content safety and voice replies are sent to OpenAI only when OpenAI is selected and those features are enabled.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'If local chat logging is enabled, the plugin stores visitor email addresses, chat transcripts, and IP addresses in the WordPress database until removed by an administrator or by a privacy erasure request.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'Visitors can move chats to Trash for up to 30 days or permanently remove them from their widget history. The website stores this visitor-side choice, but it does not delete the business conversation record; that record remains until removed by an administrator or by a privacy erasure request.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'When a visitor chooses Continue on WhatsApp and agrees, Plug ChatBot prepares a short summary and a temporary reference in a WhatsApp message. The visitor must send that message to continue the existing conversation. The reference is stored briefly to handle webhook retries and removed by daily cleanup, generally within 48 hours.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'Conversations, tickets and leads that the site team deletes are kept for 30 days in case they were deleted by mistake, and are then deleted for good automatically.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'The plugin also stores a short-lived browser cookie to maintain chatbot state for logged-out visitors. Responses API requests use provider-side conversation storage when enabled by the API request.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'If the site owner enables the Webflow or Wix embed, the visitor\'s browser stores a signed anonymous session token in local storage so the WordPress-hosted chatbot can maintain chat state without third-party cookies. WordPress uses that token for temporary chat state, stored in transients for up to 24 hours. The visitor\'s page path is also sent to WordPress so page-specific greetings and rules can work.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'Before saving a chat appointment, the visitor must verify control of the email address they entered using a one-time code sent to that address. The code is stored briefly as a hash and discarded after use or when it is no longer valid. An HTTP-only cookie with a random ID is kept for 180 days so visitors can see, change or cancel their booking later in the same browser.', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'If the site owner connects HubSpot, the name, email address and phone number visitors give in the chat, and (if turned on) the chat itself and a short summary of it, are sent to the site owner\'s HubSpot account as a contact and a note. If appointment notes are enabled, those notes include the assigned staff member when one is selected. If AI Builder > Actions is set to send confirmed tickets to HubSpot, ticket details and visitor contact details are also sent after the visitor confirms. HubSpot\'s privacy policy applies: https://legal.hubspot.com/privacy-policy', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'If the site owner connects GoHighLevel, the name, email address, phone number, country and city of a lead, and (if turned on) the chat and appointment or ticket notes, are sent to the site owner\'s GoHighLevel account as a contact and notes. Appointment notes include the assigned staff member when one is selected. GoHighLevel\'s privacy policy applies: https://www.gohighlevel.com/privacy-policy', 'plug-chatbot' ) . '</p>';
        $content .= '<p>' . esc_html__( 'If the site owner connects WhatsApp, Messenger or Instagram, messages people send to the business on those apps are received by this site from Meta, saved as conversations (with the WhatsApp phone number and profile name), answered by the chatbot, and the replies are sent back through Meta. Meta\'s privacy policy applies: https://www.facebook.com/privacy/policy and, for WhatsApp, https://www.whatsapp.com/legal/privacy-policy', 'plug-chatbot' ) . '</p>';

        wp_add_privacy_policy_content(
            esc_html__( 'Plug ChatBot', 'plug-chatbot' ),
            wp_kses_post( $content )
        );
    }
}

if ( ! function_exists( 'nafcorp_register_privacy_exporters' ) ) {
    function nafcorp_register_privacy_exporters( $exporters ) {
        $exporters['plug-chatbot'] = array(
            'exporter_friendly_name' => esc_html__( 'Plug ChatBot chat logs', 'plug-chatbot' ),
            'callback'               => 'nafcorp_privacy_exporter',
        );

        return $exporters;
    }
}

if ( ! function_exists( 'nafcorp_privacy_exporter' ) ) {
    function nafcorp_privacy_exporter( $email_address, $page = 1 ) {
        global $wpdb;

        $email_address      = sanitize_email( (string) $email_address );
        $nafcorp_table_name = $wpdb->prefix . 'nafcorp_chat_logs';
        $nafcorp_table_name = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $nafcorp_table_name );
        $nafcorp_number     = 100;
        $page               = max( 1, (int) $page );
        $nafcorp_offset     = ( $page - 1 ) * $nafcorp_number;
        $nafcorp_items      = array();

        $user    = get_user_by( 'email', $email_address );
        $user_id = $user instanceof WP_User ? (int) $user->ID : 0;

        if ( $user_id > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $nafcorp_rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, created_at, user_id, visitor_email, transcript, ip_address
                     FROM %i
                     WHERE visitor_email = %s OR user_id = %d
                     ORDER BY id ASC
                     LIMIT %d OFFSET %d',
                    $nafcorp_table_name,
                    $email_address,
                    $user_id,
                    $nafcorp_number,
                    $nafcorp_offset
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $nafcorp_rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, created_at, user_id, visitor_email, transcript, ip_address
                     FROM %i
                     WHERE visitor_email = %s
                     ORDER BY id ASC
                     LIMIT %d OFFSET %d',
                    $nafcorp_table_name,
                    $email_address,
                    $nafcorp_number,
                    $nafcorp_offset
                ),
                ARRAY_A
            );
        }

        foreach ( (array) $nafcorp_rows as $nafcorp_row ) {
            $nafcorp_items[] = array(
                'group_id'    => 'plug-chatbot',
                'group_label' => esc_html__( 'Plug ChatBot chat logs', 'plug-chatbot' ),
                'item_id'     => 'plug-chatbot-log-' . absint( $nafcorp_row['id'] ),
                'data'        => array(
                    array(
                        'name'  => esc_html__( 'Created', 'plug-chatbot' ),
                        'value' => sanitize_text_field( (string) $nafcorp_row['created_at'] ),
                    ),
                    array(
                        'name'  => esc_html__( 'User ID', 'plug-chatbot' ),
                        'value' => absint( $nafcorp_row['user_id'] ),
                    ),
                    array(
                        'name'  => esc_html__( 'Visitor Email', 'plug-chatbot' ),
                        'value' => sanitize_email( (string) $nafcorp_row['visitor_email'] ),
                    ),
                    array(
                        'name'  => esc_html__( 'Transcript', 'plug-chatbot' ),
                        'value' => sanitize_textarea_field( (string) $nafcorp_row['transcript'] ),
                    ),
                    array(
                        'name'  => esc_html__( 'IP Address', 'plug-chatbot' ),
                        'value' => sanitize_text_field( (string) $nafcorp_row['ip_address'] ),
                    ),
                ),
            );
        }

        return array(
            'data' => $nafcorp_items,
            'done' => count( $nafcorp_rows ) < $nafcorp_number,
        );
    }
}

if ( ! function_exists( 'nafcorp_register_privacy_erasers' ) ) {
    function nafcorp_register_privacy_erasers( $erasers ) {
        $erasers['plug-chatbot'] = array(
            'eraser_friendly_name' => esc_html__( 'Plug ChatBot chat logs', 'plug-chatbot' ),
            'callback'             => 'nafcorp_privacy_eraser',
        );

        return $erasers;
    }
}

if ( ! function_exists( 'nafcorp_privacy_eraser' ) ) {
    function nafcorp_privacy_eraser( $email_address, $page = 1 ) {
        global $wpdb;

        $email_address       = sanitize_email( (string) $email_address );
        $nafcorp_table_name  = $wpdb->prefix . 'nafcorp_chat_logs';
        $nafcorp_table_name  = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $nafcorp_table_name );
        $nafcorp_number      = 100;
        $page                = max( 1, (int) $page );
        // Rows are deleted as we go, so every page starts from the beginning.
        // (Moving the OFFSET forward would skip rows that are still there.)
        $nafcorp_offset      = 0;
        $nafcorp_items_removed = false;

        $user    = get_user_by( 'email', $email_address );
        $user_id = $user instanceof WP_User ? (int) $user->ID : 0;

        if ( $user_id > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $nafcorp_ids = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT id
                     FROM %i
                     WHERE visitor_email = %s OR user_id = %d
                     ORDER BY id ASC
                     LIMIT %d OFFSET %d',
                    $nafcorp_table_name,
                    $email_address,
                    $user_id,
                    $nafcorp_number,
                    $nafcorp_offset
                )
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $nafcorp_ids = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT id
                     FROM %i
                     WHERE visitor_email = %s
                     ORDER BY id ASC
                     LIMIT %d OFFSET %d',
                    $nafcorp_table_name,
                    $email_address,
                    $nafcorp_number,
                    $nafcorp_offset
                )
            );
        }

        foreach ( (array) $nafcorp_ids as $nafcorp_id ) {
            $nafcorp_deleted = $wpdb->delete(
                $nafcorp_table_name,
                array( 'id' => absint( $nafcorp_id ) ),
                array( '%d' )
            );

            if ( false !== $nafcorp_deleted ) {
                $nafcorp_items_removed = true;
            }
        }

        return array(
            'items_removed'  => $nafcorp_items_removed,
            'items_retained' => false,
            'messages'       => array(),
            // Also stop if nothing could be deleted, so a failing delete
            // can't make WordPress ask for the same rows forever.
            'done'           => count( $nafcorp_ids ) < $nafcorp_number || ! $nafcorp_items_removed,
        );
    }
}
