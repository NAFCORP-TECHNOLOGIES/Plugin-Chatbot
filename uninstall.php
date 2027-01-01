<?php
/**
 * Plug ChatBot uninstall: removes every option, table, transient, scheduled
 * event and uploaded file the plugin created. Runs on each site of a
 * multisite network.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_uninstall_site' ) ) {
    function nafcorp_uninstall_site() {
        global $wpdb;

        $options = array(
            'nafcorp_ai_intake_settings',
            'nafcorp_openai_api_key',
            'nafcorp_xai_api_key',
            'nafcorp_xai_management_api_key',
            'nafcorp_ai_intake_version',
            'nafcorp_db_version',
            'nafcorp_legacy_logs_migrated',
            'nafcorp_legacy_logs_last_id',
            'nafcorp_legacy_logs_max_id',
            'nafcorp_insights_since',
            'nafcorp_dashboard_prefs',
            'nafcorp_templates',
            'nafcorp_active_template',
            'nafcorp_test_questions',
            'nafcorp_platform',
            'nafcorp_kb_site',
            'nafcorp_hubspot',
            'nafcorp_ghl',
            'nafcorp_meta',
            'nafcorp_routing',
        );

        foreach ( $options as $option ) {
            delete_option( $option );
        }

        // Plugin tables.
        foreach ( array( 'chat_logs', 'conversations', 'messages', 'leads', 'daily_stats', 'visitor_memory', 'visitor_facts', 'notes', 'tags', 'conversation_tags', 'saved_replies', 'kb_sources', 'kb_items', 'appointments', 'hubspot_sync', 'ghl_sync', 'channel_queue', 'channel_out', 'whatsapp_handoffs', 'visitor_chat_states', 'trash', 'stock_alerts', 'knowledge_uses', 'conversation_memories', 'action_log' ) as $name ) {
            $table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix . 'nafcorp_' . $name );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall drops the plugin's own tables.
            $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
        }

        // Transients: visitor state, rate-limit counters, model caches, notices.
        $like_value   = $wpdb->esc_like( '_transient_nafcorp_' ) . '%';
        $like_timeout = $wpdb->esc_like( '_transient_timeout_nafcorp_' ) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- removes only this plugin's nafcorp_ transients on uninstall.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $like_value,
                $like_timeout
            )
        );

        wp_clear_scheduled_hook( 'nafcorp_cleanup_audio_files' );

        // The Chat agent role and the right it gave administrators. Agents
        // keep their user account with no role; an administrator can give
        // them another one under Users.
        remove_role( 'nafcorp_chat_agent' );
        $admin_role = get_role( 'administrator' );
        if ( $admin_role ) {
            $admin_role->remove_cap( 'nafcorp_answer_chats' );
        }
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
        wp_unschedule_hook( 'nafcorp_stock_check' );
        wp_unschedule_hook( 'nafcorp_routing_sweep' );

        // Ticket routing: out-of-office dates of team members.
        delete_metadata( 'user', 0, 'nafcorp_away_until', '', true );

        // Uploaded audio files and their folder.
        $upload_dir = wp_upload_dir( null, false );
        $audio_dir  = trailingslashit( $upload_dir['basedir'] ) . 'nafcorp-ai/';

        if ( is_dir( $audio_dir ) ) {
            $files = scandir( $audio_dir );

            if ( is_array( $files ) ) {
                foreach ( $files as $file ) {
                    if ( '.' !== $file && '..' !== $file && is_file( $audio_dir . $file ) ) {
                        wp_delete_file( $audio_dir . $file );
                    }
                }
            }

            $left = scandir( $audio_dir );
            if ( is_array( $left ) && 2 === count( $left ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removes the plugin's own empty uploads folder on uninstall.
                rmdir( $audio_dir );
            }
        }
    }
}

if ( is_multisite() ) {
    $nafcorp_site_ids = get_sites(
        array(
            'fields' => 'ids',
            'number' => 0,
        )
    );

    foreach ( $nafcorp_site_ids as $nafcorp_site_id ) {
        switch_to_blog( (int) $nafcorp_site_id );
        nafcorp_uninstall_site();
        restore_current_blog();
    }
} else {
    nafcorp_uninstall_site();
}
