<?php
/**
 * Plug ChatBot data layer: conversations, messages, leads and daily counters
 * stored in the site's own database. Every chat message is saved as it
 * arrives, so the dashboard, inbox and leads pages work without any outside
 * service.
 *
 * Tables (all prefixed with the WordPress table prefix):
 * - nafcorp_conversations  one row per chat
 * - nafcorp_messages       every message in a chat
 * - nafcorp_leads          visitors who left their details
 * - nafcorp_daily_stats  per-day counters (widget loads, opens, ...)
 * - nafcorp_visitor_chat_states  visitor-side chat Trash state
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_table' ) ) {
    /**
     * Full, safe table name.
     *
     * @param string $name conversations | messages | leads | daily_stats | chat_logs.
     * @return string
     */
    function nafcorp_table( $name ) {
        global $wpdb;
        return preg_replace( '/[^A-Za-z0-9_]/', '', $wpdb->prefix . 'nafcorp_' . $name );
    }
}

if ( ! function_exists( 'nafcorp_data_schema' ) ) {
    /**
     * CREATE TABLE statements for dbDelta.
     *
     * @return string[]
     */
    function nafcorp_data_schema() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $conversations = nafcorp_table( 'conversations' );
        $messages      = nafcorp_table( 'messages' );
        $leads         = nafcorp_table( 'leads' );
        $stats         = nafcorp_table( 'daily_stats' );
        $memory        = nafcorp_table( 'visitor_memory' );
        $facts         = nafcorp_table( 'visitor_facts' );
        $notes         = nafcorp_table( 'notes' );
        $tags          = nafcorp_table( 'tags' );
        $conv_tags     = nafcorp_table( 'conversation_tags' );
        $replies       = nafcorp_table( 'saved_replies' );
        $kb_sources    = nafcorp_table( 'kb_sources' );
        $kb_items      = nafcorp_table( 'kb_items' );
        $appointments  = nafcorp_table( 'appointments' );
        $hubspot       = nafcorp_table( 'hubspot_sync' );
        $ghl           = nafcorp_table( 'ghl_sync' );
        $channel_queue = nafcorp_table( 'channel_queue' );
        $channel_out   = nafcorp_table( 'channel_out' );
        $whatsapp_handoffs = nafcorp_table( 'whatsapp_handoffs' );
        $visitor_chat_states = nafcorp_table( 'visitor_chat_states' );
        $trash         = nafcorp_table( 'trash' );
        $stock_alerts  = nafcorp_table( 'stock_alerts' );
        $kb_uses       = nafcorp_table( 'knowledge_uses' );
        $conv_memory   = nafcorp_table( 'conversation_memories' );
        $action_log    = nafcorp_table( 'action_log' );

        return array(
            "CREATE TABLE {$conversations} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                visitor_key char(32) NOT NULL DEFAULT '',
                channel varchar(20) NOT NULL DEFAULT 'website',
                channel_contact varchar(64) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT 'open',
                handled_by varchar(10) NOT NULL DEFAULT 'ai',
                ai_enabled tinyint(1) NOT NULL DEFAULT 1,
                handoff_reason varchar(40) NOT NULL DEFAULT '',
                assignee_id bigint(20) unsigned NOT NULL DEFAULT 0,
                priority varchar(10) NOT NULL DEFAULT 'normal',
                lead_id bigint(20) unsigned NOT NULL DEFAULT 0,
                user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                visitor_name varchar(191) NOT NULL DEFAULT '',
                visitor_email varchar(191) NOT NULL DEFAULT '',
                visitor_phone varchar(40) NOT NULL DEFAULT '',
                source_url varchar(500) NOT NULL DEFAULT '',
                first_question varchar(500) NOT NULL DEFAULT '',
                last_message varchar(255) NOT NULL DEFAULT '',
                message_count int(10) unsigned NOT NULL DEFAULT 0,
                visitor_message_count int(10) unsigned NOT NULL DEFAULT 0,
                agent_message_count int(10) unsigned NOT NULL DEFAULT 0,
                is_returning tinyint(1) NOT NULL DEFAULT 0,
                rating varchar(10) NOT NULL DEFAULT '',
                language varchar(10) NOT NULL DEFAULT '',
                country char(2) NOT NULL DEFAULT '',
                legacy_log_id bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                last_message_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                closed_at datetime DEFAULT NULL,
                waiting_since datetime DEFAULT NULL,
                team_seen_id bigint(20) unsigned NOT NULL DEFAULT 0,
                ticket_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
                rating_reason varchar(20) NOT NULL DEFAULT '',
                rating_comment varchar(500) NOT NULL DEFAULT '',
                rated_at datetime DEFAULT NULL,
                rating_by varchar(10) NOT NULL DEFAULT '',
                rating_agent bigint(20) unsigned NOT NULL DEFAULT 0,
                template_id varchar(20) NOT NULL DEFAULT '',
                handoff_at datetime DEFAULT NULL,
                department varchar(20) NOT NULL DEFAULT '',
                sentiment varchar(10) NOT NULL DEFAULT '',
                ai_summary text NULL,
                ai_summary_at datetime DEFAULT NULL,
                PRIMARY KEY  (id),
                KEY visitor_key (visitor_key),
                KEY handled_status (handled_by, status, last_message_at),
                KEY assignee_status (assignee_id, status, last_message_at),
                KEY waiting_since (waiting_since),
                KEY handoff_status (handoff_reason, status, last_message_at),
                KEY last_message_at (last_message_at),
                KEY created_at (created_at),
                KEY status_last (status, last_message_at),
                KEY visitor_email (visitor_email),
                KEY legacy_log_id (legacy_log_id),
                KEY rating_rated (rating, rated_at),
                KEY template_created (template_id, created_at),
                KEY handoff_at (handoff_at),
                KEY department_status (department, status, last_message_at),
                KEY channel_created (channel, created_at)
            ) {$charset};",
            "CREATE TABLE {$messages} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                conversation_id bigint(20) unsigned NOT NULL,
                sender varchar(10) NOT NULL DEFAULT 'visitor',
                user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                body longtext NOT NULL,
                meta longtext NULL,
                flag varchar(20) NOT NULL DEFAULT '',
                feedback varchar(5) NOT NULL DEFAULT '',
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                KEY conversation_id (conversation_id, id),
                KEY created_at (created_at),
                KEY flag_created (flag, created_at),
                KEY feedback_created (feedback, created_at)
            ) {$charset};",
            "CREATE TABLE {$leads} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
                name varchar(191) NOT NULL DEFAULT '',
                email varchar(191) NOT NULL DEFAULT '',
                phone varchar(40) NOT NULL DEFAULT '',
                source_url varchar(500) NOT NULL DEFAULT '',
                source varchar(30) NOT NULL DEFAULT 'website',
                capture_method varchar(10) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT 'new',
                qualification varchar(20) NOT NULL DEFAULT '',
                score smallint(5) unsigned NOT NULL DEFAULT 0,
                topics varchar(255) NOT NULL DEFAULT '',
                budget varchar(60) NOT NULL DEFAULT '',
                timeline varchar(60) NOT NULL DEFAULT '',
                timeline_bucket varchar(10) NOT NULL DEFAULT '',
                need varchar(120) NOT NULL DEFAULT '',
                country char(2) NOT NULL DEFAULT '',
                city varchar(100) NOT NULL DEFAULT '',
                details_through_id bigint(20) unsigned NOT NULL DEFAULT 0,
                details_runs smallint(5) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                KEY email (email),
                KEY created_at (created_at),
                KEY status_created (status, created_at),
                KEY conversation_id (conversation_id)
            ) {$charset};",
            "CREATE TABLE {$stats} (
                stat_date date NOT NULL,
                metric varchar(40) NOT NULL,
                count int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (stat_date, metric)
            ) {$charset};",
            "CREATE TABLE {$memory} (
                visitor_key char(32) NOT NULL,
                consent varchar(10) NOT NULL DEFAULT '',
                policy varchar(12) NOT NULL DEFAULT '',
                decided_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                through_id bigint(20) unsigned NOT NULL DEFAULT 0,
                conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
                runs smallint(5) unsigned NOT NULL DEFAULT 0,
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (visitor_key),
                KEY updated_at (updated_at)
            ) {$charset};",
            "CREATE TABLE {$facts} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                visitor_key char(32) NOT NULL,
                fact_type varchar(20) NOT NULL,
                value varchar(191) NOT NULL DEFAULT '',
                source varchar(10) NOT NULL DEFAULT 'chat',
                expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                UNIQUE KEY visitor_fact (visitor_key, fact_type),
                KEY expires_at (expires_at)
            ) {$charset};",
            "CREATE TABLE {$notes} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                conversation_id bigint(20) unsigned NOT NULL,
                user_id bigint(20) unsigned NOT NULL DEFAULT 0,
                body text NOT NULL,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime DEFAULT NULL,
                PRIMARY KEY  (id),
                KEY conversation_id (conversation_id, id)
            ) {$charset};",
            "CREATE TABLE {$tags} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(40) NOT NULL DEFAULT '',
                color varchar(10) NOT NULL DEFAULT 'blue',
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                UNIQUE KEY name (name)
            ) {$charset};",
            "CREATE TABLE {$conv_tags} (
                conversation_id bigint(20) unsigned NOT NULL,
                tag_id bigint(20) unsigned NOT NULL,
                PRIMARY KEY  (conversation_id, tag_id),
                KEY tag_id (tag_id, conversation_id)
            ) {$charset};",
            "CREATE TABLE {$replies} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                title varchar(80) NOT NULL DEFAULT '',
                body text NOT NULL,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id)
            ) {$charset};",
            "CREATE TABLE {$kb_sources} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                kind varchar(10) NOT NULL DEFAULT 'site',
                url varchar(500) NOT NULL DEFAULT '',
                title varchar(200) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT 'ready',
                refresh varchar(10) NOT NULL DEFAULT 'off',
                max_pages smallint(5) unsigned NOT NULL DEFAULT 25,
                rules text NULL,
                template_id varchar(20) NOT NULL DEFAULT '',
                error varchar(255) NOT NULL DEFAULT '',
                last_run_at datetime NULL,
                next_run_at datetime NULL,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                KEY kind (kind),
                KEY next_run_at (next_run_at)
            ) {$charset};",
            "CREATE TABLE {$kb_items} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                source_id bigint(20) unsigned NOT NULL DEFAULT 0,
                post_id bigint(20) unsigned NOT NULL DEFAULT 0,
                url varchar(500) NOT NULL DEFAULT '',
                url_key varchar(32) NOT NULL DEFAULT '',
                depth tinyint(3) unsigned NOT NULL DEFAULT 0,
                title varchar(200) NOT NULL DEFAULT '',
                body mediumtext NULL,
                custom_body mediumtext NULL,
                edited_at datetime NULL,
                body_hash varchar(32) NOT NULL DEFAULT '',
                status varchar(20) NOT NULL DEFAULT 'queued',
                excluded tinyint(1) NOT NULL DEFAULT 0,
                content_hash varchar(32) NOT NULL DEFAULT '',
                chars int(10) unsigned NOT NULL DEFAULT 0,
                provider varchar(10) NOT NULL DEFAULT '',
                library varchar(100) NOT NULL DEFAULT '',
                file_id varchar(100) NOT NULL DEFAULT '',
                error varchar(255) NOT NULL DEFAULT '',
                synced_at datetime NULL,
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                KEY source_status (source_id, status),
                KEY source_key (source_id, url_key),
                KEY status (status),
                KEY post_id (post_id),
                KEY file_id (file_id)
            ) {$charset};",
            "CREATE TABLE {$appointments} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                ref varchar(12) NOT NULL DEFAULT '',
                template_id varchar(20) NOT NULL DEFAULT '',
                conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
                visitor_key char(32) NOT NULL DEFAULT '',
                service varchar(60) NOT NULL DEFAULT '',
                staff_id varchar(16) NOT NULL DEFAULT '',
                staff_name varchar(60) NOT NULL DEFAULT '',
                starts_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                ends_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                minutes smallint(5) unsigned NOT NULL DEFAULT 30,
                status varchar(12) NOT NULL DEFAULT 'pending',
                source varchar(10) NOT NULL DEFAULT 'chat',
                name varchar(140) NOT NULL DEFAULT '',
                email varchar(190) NOT NULL DEFAULT '',
                phone varchar(40) NOT NULL DEFAULT '',
                notes text NULL,
                team_note text NULL,
                reason varchar(300) NOT NULL DEFAULT '',
                reminder_sent_at datetime NULL,
                changed_at datetime NULL,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                UNIQUE KEY ref (ref),
                KEY template_start (template_id, starts_at),
                KEY status_start (status, starts_at),
                KEY conversation_id (conversation_id),
                KEY visitor_key (visitor_key),
                KEY email (email),
                KEY created_at (created_at)
            ) {$charset};",
            "CREATE TABLE {$hubspot} (
                lead_id bigint(20) unsigned NOT NULL,
                contact_id varchar(32) NOT NULL DEFAULT '',
                note_id varchar(32) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'queued',
                attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
                error varchar(191) NOT NULL DEFAULT '',
                summary text NULL,
                next_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                synced_at datetime NULL,
                PRIMARY KEY  (lead_id),
                KEY status_next (status, next_at)
            ) {$charset};",
            "CREATE TABLE {$ghl} (
                lead_id bigint(20) unsigned NOT NULL,
                contact_id varchar(64) NOT NULL DEFAULT '',
                note_id varchar(64) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'queued',
                attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
                error varchar(191) NOT NULL DEFAULT '',
                next_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                synced_at datetime NULL,
                PRIMARY KEY  (lead_id),
                KEY status_next (status, next_at)
            ) {$charset};",
            "CREATE TABLE {$channel_queue} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                channel varchar(10) NOT NULL DEFAULT '',
                contact varchar(64) NOT NULL DEFAULT '',
                name varchar(191) NOT NULL DEFAULT '',
                body text NULL,
                kind varchar(10) NOT NULL DEFAULT 'text',
                external_id varchar(191) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'queued',
                attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
                error varchar(191) NOT NULL DEFAULT '',
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                done_at datetime NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY channel_external (channel, external_id),
                KEY status_id (status, id),
                KEY created_at (created_at)
            ) {$charset};",
            "CREATE TABLE {$channel_out} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                channel varchar(10) NOT NULL DEFAULT '',
                conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
                contact_key varchar(32) NOT NULL DEFAULT '',
                external_id varchar(191) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'sent',
                error varchar(191) NOT NULL DEFAULT '',
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NULL,
                PRIMARY KEY  (id),
                KEY channel_external (channel, external_id),
                KEY conversation_created (conversation_id, created_at),
                KEY contact_created (contact_key, created_at),
                KEY channel_created (channel, created_at)
            ) {$charset};",
            "CREATE TABLE {$whatsapp_handoffs} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                token_hash char(64) NOT NULL,
                conversation_id bigint(20) unsigned NOT NULL,
                expires_at datetime NOT NULL,
                used_at datetime DEFAULT NULL,
                used_external_id varchar(191) NOT NULL DEFAULT '',
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY token_hash (token_hash),
                KEY conversation_id (conversation_id),
                KEY expires_at (expires_at)
            ) {$charset};",
            "CREATE TABLE {$visitor_chat_states} (
                conversation_id bigint(20) unsigned NOT NULL,
                trashed_at datetime DEFAULT NULL,
                permanently_deleted_at datetime DEFAULT NULL,
                PRIMARY KEY  (conversation_id),
                KEY trashed_at (trashed_at)
            ) {$charset};",
            "CREATE TABLE {$trash} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                kind varchar(20) NOT NULL DEFAULT '',
                item_id bigint(20) unsigned NOT NULL DEFAULT 0,
                label varchar(191) NOT NULL DEFAULT '',
                email varchar(191) NOT NULL DEFAULT '',
                detail varchar(255) NOT NULL DEFAULT '',
                deleted_by bigint(20) unsigned NOT NULL DEFAULT 0,
                deleted_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                payload longtext NOT NULL,
                PRIMARY KEY  (id),
                KEY kind_deleted (kind, deleted_at),
                KEY deleted_at (deleted_at),
                KEY email (email)
            ) {$charset};",
            "CREATE TABLE {$stock_alerts} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                product_id bigint(20) unsigned NOT NULL DEFAULT 0,
                email varchar(190) NOT NULL DEFAULT '',
                status varchar(10) NOT NULL DEFAULT 'pending',
                token_hash char(64) NOT NULL DEFAULT '',
                confirm_sent_at datetime NULL,
                confirmed_at datetime NULL,
                notified_at datetime NULL,
                last_checked_at datetime NULL,
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                UNIQUE KEY product_email (product_id, email),
                KEY status_product (status, product_id),
                KEY email (email),
                KEY created_at (created_at)
            ) {$charset};",
            "CREATE TABLE {$kb_uses} (
                stat_date date NOT NULL,
                item_key char(32) NOT NULL DEFAULT '',
                title varchar(191) NOT NULL DEFAULT '',
                url varchar(500) NOT NULL DEFAULT '',
                kind varchar(10) NOT NULL DEFAULT 'file',
                count int(10) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY  (stat_date, item_key)
            ) {$charset};",
            "CREATE TABLE {$conv_memory} (
                conversation_id bigint(20) unsigned NOT NULL,
                visitor_key char(32) NOT NULL DEFAULT '',
                summary text NOT NULL,
                through_id bigint(20) unsigned NOT NULL DEFAULT 0,
                expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (conversation_id),
                KEY visitor_updated (visitor_key, updated_at),
                KEY expires_at (expires_at)
            ) {$charset};",
            "CREATE TABLE {$action_log} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
                action varchar(20) NOT NULL DEFAULT '',
                status varchar(12) NOT NULL DEFAULT '',
                detail varchar(255) NOT NULL DEFAULT '',
                created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
                PRIMARY KEY  (id),
                KEY conversation_id (conversation_id, id),
                KEY created_at (created_at)
            ) {$charset};",
        );
    }
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_saving_conversations' ) ) {
    /**
     * Whether chats are saved in WordPress ("Save conversations" setting).
     * New installs save them; sites that turned it off keep it off.
     *
     * @return bool
     */
    function nafcorp_saving_conversations() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        return is_array( $settings ) && ! empty( $settings['enable_wp_chat_history'] );
    }
}

if ( ! function_exists( 'nafcorp_now' ) ) {
    /**
     * Current time in UTC, MySQL format. All new tables store UTC.
     *
     * @return string
     */
    function nafcorp_now() {
        return current_time( 'mysql', true );
    }
}

/* ------------------------------------------------------------------ daily counters */

if ( ! function_exists( 'nafcorp_stat_metrics' ) ) {
    function nafcorp_stat_metrics() {
        return array( 'widget_load', 'widget_open', 'conversation', 'lead', 'message_visitor', 'message_ai', 'returning_visitor', 'new_visitor', 'products_shown', 'product_cards', 'product_open', 'add_to_cart', 'offer_shown', 'offer_copy', 'order_answered', 'order_tracking', 'stock_request', 'stock_sent', 'capture_shown', 'capture_started', 'ticket' );
    }
}

if ( ! function_exists( 'nafcorp_stat_bump' ) ) {
    /**
     * Add to a per-day counter (site time zone). One row per day and metric,
     * so the table stays tiny however busy the site is.
     *
     * @param string $metric One of nafcorp_stat_metrics().
     * @param int    $by     Amount.
     */
    function nafcorp_stat_bump( $metric, $by = 1 ) {
        global $wpdb;

        // Playground tests are not real visitors.
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return;
        }

        $metric = sanitize_key( (string) $metric );
        if ( ! in_array( $metric, nafcorp_stat_metrics(), true ) ) {
            return;
        }

        $table = nafcorp_table( 'daily_stats' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'INSERT INTO %i (stat_date, metric, count) VALUES (%s, %s, %d) ON DUPLICATE KEY UPDATE count = count + VALUES(count)',
                $table,
                wp_date( 'Y-m-d' ),
                $metric,
                max( 1, (int) $by )
            )
        );
    }
}

/* ------------------------------------------------------------------ knowledge used + upset visitors */

if ( ! function_exists( 'nafcorp_record_knowledge_uses' ) ) {
    /**
     * Count the knowledge an AI answer used (its sources), once per answer,
     * per day. Only file or page titles and links are kept, never chat text.
     *
     * @param array $sources Output of nafcorp_response_sources().
     */
    function nafcorp_record_knowledge_uses( $sources ) {
        global $wpdb;
        if ( ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) || ! is_array( $sources ) ) {
            return;
        }
        $seen = array();
        foreach ( array_slice( $sources, 0, 6 ) as $source ) {
            if ( ! is_array( $source ) ) {
                continue;
            }
            $title = substr( sanitize_text_field( (string) ( $source['title'] ?? '' ) ), 0, 191 );
            $url   = substr( esc_url_raw( (string) ( $source['url'] ?? '' ), array( 'http', 'https' ) ), 0, 500 );
            $key   = md5( strtolower( $title . '|' . $url ) );
            if ( '' === $title || isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query(
                $wpdb->prepare(
                    'INSERT INTO %i (stat_date, item_key, title, url, kind, count) VALUES (%s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE count = count + 1',
                    nafcorp_table( 'knowledge_uses' ),
                    wp_date( 'Y-m-d' ),
                    $key,
                    $title,
                    $url,
                    '' !== $url ? 'page' : 'file'
                )
            );
        }
    }
}

if ( ! function_exists( 'nafcorp_text_is_upset' ) ) {
    /**
     * Does a visitor message sound upset? A fixed word list (as in the
     * PluginChatBot app); no AI call.
     */
    function nafcorp_text_is_upset( $text ) {
        $text = ' ' . strtolower( preg_replace( "/[^\p{L}\p{N}' ]+/u", ' ', (string) $text ) ) . ' ';
        $text = preg_replace( '/\s+/', ' ', str_replace( "'", '', $text ) );
        /**
         * Words and phrases that mark a visitor as upset.
         *
         * @param string[] $terms Lower case.
         */
        $terms = (array) apply_filters(
            'nafcorp_upset_terms',
            array( 'angry', 'frustrated', 'frustrating', 'terrible', 'awful', 'useless', 'scam', 'complaint', 'not happy', 'unhappy', 'disappointed', 'cancel immediately', 'unacceptable', 'ridiculous', 'worst', 'rubbish', 'waste of time', 'waste of money', 'not working', 'doesnt work', 'does not work', 'still waiting', 'no one replied', 'nobody replied' )
        );
        foreach ( $terms as $term ) {
            $term = trim( strtolower( (string) $term ) );
            if ( '' !== $term && false !== strpos( $text, ' ' . $term . ' ' ) ) {
                return true;
            }
        }
        return false;
    }
}

/* ------------------------------------------------------------------ visitor details */

if ( ! function_exists( 'nafcorp_visitor_language' ) ) {
    /**
     * The visitor's main browser language, such as "en" or "bn".
     *
     * @return string
     */
    function nafcorp_visitor_language() {
        $header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';
        return preg_match( '/^\s*([a-zA-Z]{2,3})\b/', $header, $m ) ? strtolower( $m[1] ) : '';
    }
}

if ( ! function_exists( 'nafcorp_visitor_country' ) ) {
    /**
     * The visitor's country code, only when the host already provides it
     * (for example Cloudflare's CF-IPCountry header). No lookup service is used.
     *
     * @return string Two-letter code or ''.
     */
    function nafcorp_visitor_country() {
        $code = isset( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_IPCOUNTRY'] ) ) : '';
        $code = strtoupper( (string) apply_filters( 'nafcorp_visitor_country', $code ) );
        return preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ? $code : '';
    }
}

if ( ! function_exists( 'nafcorp_lead_capture_method' ) ) {
    /**
     * How the visitor left their details: in the chat or with the form.
     *
     * @return string chat | form
     */
    function nafcorp_lead_capture_method() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        return is_array( $settings ) && 'form' === ( $settings['visitor_capture_mode'] ?? '' ) ? 'form' : 'chat';
    }
}

if ( ! function_exists( 'nafcorp_reply_is_unanswered' ) ) {
    /**
     * Whether an AI reply says it could not answer the question.
     *
     * @param string $reply Reply text.
     * @return bool
     */
    function nafcorp_reply_is_unanswered( $reply ) {
        // The AI Builder fallback message always means "could not answer".
        if ( function_exists( 'nafcorp_fallback_message' ) ) {
            $fallback = trim( nafcorp_fallback_message( get_option( 'nafcorp_ai_intake_settings', array() ) ) );
            if ( '' !== $fallback && false !== stripos( (string) $reply, $fallback ) ) {
                return true;
            }
        }

        $patterns = apply_filters(
            'nafcorp_unanswered_patterns',
            array(
                "/\bI (?:do not|don't|didn't|did not) (?:have|find|know)\b[^.]{0,60}\b(?:information|details|answer|info)\b/i",
                "/\bI(?:'m| am) (?:not sure|unable to (?:find|answer|help))\b/i",
                "/\bI (?:could not|couldn't|can't|cannot) (?:find|answer|locate)\b/i",
                "/\b(?:no|not enough) information (?:about|on|regarding)\b/i",
                "/\bnot (?:mentioned|covered|included) in (?:the|my) (?:information|documents|knowledge)\b/i",
            )
        );

        // Patterns can come from a filter: a broken one is skipped (preg_match
        // returns false) instead of showing a PHP warning.
        set_error_handler( '__return_true' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- only around preg_match, restored right after.
        $found = false;
        foreach ( (array) $patterns as $pattern ) {
            if ( 1 === preg_match( (string) $pattern, (string) $reply ) ) {
                $found = true;
                break;
            }
        }
        restore_error_handler();

        return $found;
    }
}

/* ------------------------------------------------------------------ conversations */

if ( ! function_exists( 'nafcorp_current_source_url' ) ) {
    /**
     * The page the visitor is chatting from. Chat requests go to admin-ajax,
     * so the page is the referrer. Only same-site URLs are kept.
     *
     * @return string
     */
    function nafcorp_current_source_url() {
        $referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';

        if ( '' === $referer ) {
            return '';
        }

        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $ref_host  = wp_parse_url( $referer, PHP_URL_HOST );

        if ( ! $site_host || strtolower( (string) $ref_host ) !== strtolower( (string) $site_host ) ) {
            return '';
        }

        return substr( $referer, 0, 500 );
    }
}

if ( ! function_exists( 'nafcorp_current_channel' ) ) {
    /**
     * The app the current chat comes from: '' for the website widget, or
     * whatsapp | messenger | instagram while a message from those is answered.
     *
     * @param string|null $set         New channel ('' to clear).
     * @param string|null $contact     The customer on that channel.
     * @param bool        $get_contact Return the contact instead.
     * @return string
     */
    function nafcorp_current_channel( $set = null, $contact = null, $get_contact = false ) {
        static $channel = '';
        static $who     = '';
        if ( null !== $set ) {
            $channel = sanitize_key( (string) $set );
            $who     = substr( preg_replace( '/[^0-9A-Za-z_\-]/', '', (string) $contact ), 0, 64 );
        }
        return $get_contact ? $who : $channel;
    }
}

if ( ! function_exists( 'nafcorp_current_conversation_id' ) ) {
    /**
     * The open conversation for this visitor, or a new one.
     *
     * @param bool $create Create one when there is none.
     * @return int 0 when none.
     */
    function nafcorp_current_conversation_id( $create = true ) {
        global $wpdb;

        $held_conversation_id = function_exists( 'nafcorp_state_hold' ) ? absint( nafcorp_state_hold( 'conversation' ) ) : 0;
        if ( $held_conversation_id > 0 ) {
            return $held_conversation_id;
        }

        $conversation_id = (int) nafcorp_state_get( 'nafcorp_conversation_id', 0 );
        $table           = nafcorp_table( 'conversations' );

        if ( $conversation_id > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $status = $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $table, $conversation_id ) );

            if ( 'open' === $status ) {
                return $conversation_id;
            }
        }

        if ( ! $create ) {
            return 0;
        }

        $visitor_key = md5( nafcorp_get_client_state_id() . wp_salt( 'nonce' ) );
        $profile     = nafcorp_get_visitor_profile();
        $now         = nafcorp_now();
        $channel     = nafcorp_current_channel();
        $on_app      = '' !== $channel;

        // Returning = this browser chatted before.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $returning = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE visitor_key = %s LIMIT 1', $table, $visitor_key ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $wpdb->insert(
            $table,
            array(
                'visitor_key'     => $visitor_key,
                'channel'         => $on_app ? $channel : 'website',
                'channel_contact' => $on_app ? nafcorp_current_channel( null, null, true ) : '',
                'status'          => 'open',
                'handled_by'      => 'ai',
                'user_id'         => get_current_user_id(),
                'visitor_name'    => substr( (string) ( $profile['name'] ?? '' ), 0, 191 ),
                'visitor_email'   => substr( (string) ( $profile['email'] ?? '' ), 0, 191 ),
                'visitor_phone'   => substr( (string) ( $profile['phone'] ?? '' ), 0, 40 ),
                'source_url'      => $on_app ? '' : nafcorp_current_source_url(),
                'is_returning'    => $returning ? 1 : 0,
                'language'        => $on_app ? '' : nafcorp_visitor_language(),
                'country'         => $on_app ? '' : nafcorp_visitor_country(),
                'template_id'     => substr( function_exists( 'nafcorp_template_active_id' ) ? (string) nafcorp_template_active_id() : (string) get_option( 'nafcorp_active_template', '' ), 0, 20 ),
                'created_at'      => $now,
                'last_message_at' => $now,
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

        $conversation_id = (int) $wpdb->insert_id;

        if ( $conversation_id > 0 ) {
            nafcorp_state_set( 'nafcorp_conversation_id', $conversation_id );
            nafcorp_stat_bump( 'conversation' );
            nafcorp_stat_bump( $returning ? 'returning_visitor' : 'new_visitor' );
        }

        return $conversation_id;
    }
}

if ( ! function_exists( 'nafcorp_record_chat_message' ) ) {
    /**
     * Save one chat message as it happens.
     *
     * @param string $role    user | assistant | agent | system.
     * @param string $content Message text.
     */
    function nafcorp_record_chat_message( $role, $content ) {
        global $wpdb;

        $senders = array(
            'user'      => 'visitor',
            'assistant' => 'ai',
            'agent'     => 'agent',
            'system'    => 'system',
        );
        $sender  = $senders[ sanitize_key( (string) $role ) ] ?? '';
        $content = trim( wp_strip_all_tags( (string) $content ) );

        if ( '' === $sender || '' === $content ) {
            return;
        }

        if ( 'visitor' === $sender ) {
            nafcorp_stat_bump( 'message_visitor' );
        } elseif ( 'ai' === $sender ) {
            nafcorp_stat_bump( 'message_ai' );
        }

        if ( ! nafcorp_saving_conversations() ) {
            return;
        }

        // A chat starts with the visitor's first message; the greeting and
        // capture prompts before it are not worth a conversation of their own.
        $conversation_id = nafcorp_current_conversation_id( 'visitor' === $sender );
        if ( $conversation_id <= 0 ) {
            return;
        }

        $now   = nafcorp_now();
        $body  = nafcorp_truncate_text( $content, 20000 );
        $table = nafcorp_table( 'conversations' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
        $wpdb->insert(
            nafcorp_table( 'messages' ),
            array(
                'conversation_id' => $conversation_id,
                'sender'          => $sender,
                'user_id'         => 'agent' === $sender ? get_current_user_id() : 0,
                'body'            => $body,
                'created_at'      => $now,
            ),
            array( '%d', '%s', '%d', '%s', '%s' )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
        if ( function_exists( 'nafcorp_last_recorded_message' ) ) {
            nafcorp_last_recorded_message( (int) $wpdb->insert_id );
        }

        // A reply that says it could not answer marks the visitor's question,
        // so the Dashboard can list questions to add knowledge for.
        if ( 'ai' === $sender && nafcorp_reply_is_unanswered( $body ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $question_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE conversation_id = %d AND sender = %s ORDER BY id DESC LIMIT 1', nafcorp_table( 'messages' ), $conversation_id, 'visitor' ) );
            if ( $question_id > 0 ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $wpdb->update( nafcorp_table( 'messages' ), array( 'flag' => 'unanswered' ), array( 'id' => $question_id ), array( '%s' ), array( '%d' ) );
            }
        }

        // An upset visitor marks the chat (Dashboard "Upset visitors").
        if ( 'visitor' === $sender && nafcorp_text_is_upset( $body ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query( $wpdb->prepare( "UPDATE %i SET sentiment = %s WHERE id = %d AND sentiment = ''", $table, 'negative', $conversation_id ) );
        }

        $preview = nafcorp_truncate_text( preg_replace( '/\s+/', ' ', $body ), 250 );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET
                    message_count = message_count + 1,
                    visitor_message_count = visitor_message_count + %d,
                    agent_message_count = agent_message_count + %d,
                    first_question = IF(first_question = \'\' AND %d = 1, %s, first_question),
                    last_message = %s,
                    last_message_at = %s
                 WHERE id = %d',
                $table,
                'visitor' === $sender ? 1 : 0,
                'agent' === $sender ? 1 : 0,
                'visitor' === $sender ? 1 : 0,
                nafcorp_truncate_text( $preview, 500 ),
                $preview,
                $now,
                $conversation_id
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_close_current_conversation' ) ) {
    /**
     * Close the visitor's conversation (End chat or Reset).
     */
    function nafcorp_close_current_conversation() {
        global $wpdb;

        $conversation_id = nafcorp_current_conversation_id( false );

        if ( $conversation_id > 0 ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update(
                nafcorp_table( 'conversations' ),
                array(
                    'status'    => 'closed',
                    'closed_at' => nafcorp_now(),
                ),
                array( 'id' => $conversation_id ),
                array( '%s', '%s' ),
                array( '%d' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

            // The whole chat is known now, so update its lead's score.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $lead_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT lead_id FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), $conversation_id ) );
            if ( $lead_id > 0 && function_exists( 'nafcorp_update_lead_score' ) ) {
                nafcorp_update_lead_score( $lead_id );
            }
        }

        nafcorp_state_delete_keys( array( 'nafcorp_conversation_id' ) );
    }
}

/* ------------------------------------------------------------------ leads */

if ( ! function_exists( 'nafcorp_lead_auto_status' ) ) {
    /**
     * Automatic status (app rule): a lead with a name, email and phone is
     * qualified, otherwise new. The team can override it.
     *
     * @param array $lead name, email, phone.
     * @return string qualified | new
     */
    function nafcorp_lead_auto_status( $lead ) {
        return ( '' !== trim( (string) ( $lead['name'] ?? '' ) ) && '' !== trim( (string) ( $lead['email'] ?? '' ) ) && '' !== trim( (string) ( $lead['phone'] ?? '' ) ) ) ? 'qualified' : 'new';
    }
}

if ( ! function_exists( 'nafcorp_record_lead' ) ) {
    /**
     * Save the visitor's details as a lead (once per conversation) and put
     * them on the conversation.
     *
     * @param string $name  Name.
     * @param string $email Email.
     * @param string $phone Phone.
     */
    function nafcorp_record_lead( $name, $email, $phone ) {
        global $wpdb;

        // Playground tests are not real visitors.
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return;
        }

        $name  = substr( sanitize_text_field( (string) $name ), 0, 191 );
        $email = substr( sanitize_email( (string) $email ), 0, 191 );
        $phone = substr( sanitize_text_field( (string) $phone ), 0, 40 );

        if ( '' === $email || ! is_email( $email ) ) {
            return;
        }

        // A name the visitor typed is remembered when memory is on.
        if ( function_exists( 'nafcorp_memory_from_form' ) ) {
            nafcorp_memory_from_form( $name, $email, $phone );
        }

        if ( ! nafcorp_saving_conversations() ) {
            nafcorp_stat_bump( 'lead' );
            return;
        }

        $conversation_id = nafcorp_current_conversation_id( true );
        $leads           = nafcorp_table( 'leads' );
        $now             = nafcorp_now();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE conversation_id = %d AND conversation_id > 0 LIMIT 1', $leads, $conversation_id ) );
        $new_lead = false;

        if ( $lead_id > 0 ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update(
                $leads,
                array( 'name' => $name, 'email' => $email, 'phone' => $phone, 'updated_at' => $now ),
                array( 'id' => $lead_id ),
                array( '%s', '%s', '%s', '%s' ),
                array( '%d' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        } else {
            $source_url = '';
            $country    = '';
            if ( $conversation_id > 0 ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $from       = $wpdb->get_row( $wpdb->prepare( 'SELECT source_url, country FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), $conversation_id ), ARRAY_A );
                $source_url = (string) ( $from['source_url'] ?? '' );
                $country    = function_exists( 'nafcorp_country_clean' ) ? nafcorp_country_clean( (string) ( $from['country'] ?? '' ) ) : '';
            }

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
            $wpdb->insert(
                $leads,
                array(
                    'conversation_id' => $conversation_id,
                    'name'            => $name,
                    'email'           => $email,
                    'phone'           => $phone,
                    'source_url'      => '' !== $source_url ? $source_url : nafcorp_current_source_url(),
                    'source'          => function_exists( 'nafcorp_lead_source_now' ) ? nafcorp_lead_source_now() : 'website',
                    'capture_method'  => nafcorp_lead_capture_method(),
                    'status'          => 'new',
                    'country'         => $country,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ),
                array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
            $lead_id = (int) $wpdb->insert_id;
            nafcorp_stat_bump( 'lead' );
            $new_lead = $lead_id > 0;
        }

        if ( $conversation_id > 0 ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update(
                nafcorp_table( 'conversations' ),
                array( 'lead_id' => $lead_id, 'visitor_name' => $name, 'visitor_email' => $email, 'visitor_phone' => $phone ),
                array( 'id' => $conversation_id ),
                array( '%d', '%s', '%s', '%s' ),
                array( '%d' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $lead_id > 0 ) {
            // Automatic status, unless the team set one.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query(
                $wpdb->prepare(
                    'UPDATE %i SET status = %s WHERE id = %d AND qualification = %s',
                    $leads,
                    nafcorp_lead_auto_status( array( 'name' => $name, 'email' => $email, 'phone' => $phone ) ),
                    $lead_id,
                    ''
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        if ( $lead_id > 0 && function_exists( 'nafcorp_update_lead_score' ) ) {
            nafcorp_update_lead_score( $lead_id );
        }
        if ( $new_lead ) {
            /**
             * A new lead was saved from the chat (team notifications).
             *
             * @param int $lead_id Lead.
             */
            do_action( 'nafcorp_lead_created', $lead_id );
        }
    }
}

/* ------------------------------------------------------------------ widget events */

if ( ! function_exists( 'nafcorp_record_widget_event' ) ) {
    /**
     * Count a widget event from the browser (no personal data stored).
     *
     * @param string $event widget_load | widget_open, or a shopping press:
     *                      product_open | add_to_cart | offer_copy | order_tracking.
     * @return bool
     */
    function nafcorp_record_widget_event( $event ) {
        $event = sanitize_key( (string) $event );

        if ( ! in_array( $event, array( 'widget_load', 'widget_open', 'product_open', 'add_to_cart', 'offer_copy', 'order_tracking', 'capture_shown', 'capture_started' ), true ) ) {
            return false;
        }

        // Counted by IP only (never creates a visitor cookie or state).
        if ( ! nafcorp_rate_counters_allow( array( array( 'event|' . $event . '|' . nafcorp_get_rate_limit_ip(), 30 ) ), HOUR_IN_SECONDS ) ) {
            return false;
        }

        nafcorp_stat_bump( $event );
        return true;
    }
}

/* ------------------------------------------------------------------ old chat logs */

if ( ! function_exists( 'nafcorp_migrate_legacy_chat_logs' ) ) {
    /**
     * Copy saved chats from the old nafcorp_chat_logs table into the new
     * tables, 200 at a time, so earlier history shows on the new pages.
     * The old rows are left untouched.
     */
    function nafcorp_migrate_legacy_chat_logs() {
        global $wpdb;

        if ( get_option( 'nafcorp_legacy_logs_migrated' ) ) {
            return;
        }

        $legacy = nafcorp_table( 'chat_logs' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy ) ) !== $legacy ) {
            update_option( 'nafcorp_legacy_logs_migrated', 1, false );
            return;
        }

        $last_id = (int) get_option( 'nafcorp_legacy_logs_last_id', 0 );
        $max_id  = (int) get_option( 'nafcorp_legacy_logs_max_id', 0 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d AND id <= %d ORDER BY id ASC LIMIT 200', $legacy, $last_id, $max_id ), ARRAY_A );

        if ( empty( $rows ) ) {
            update_option( 'nafcorp_legacy_logs_migrated', 1, false );
            return;
        }

        $tz = wp_timezone();

        foreach ( $rows as $row ) {
            $last_id = (int) $row['id'];

            // Old rows were saved in site time; the new tables use UTC.
            try {
                $created = ( new DateTime( (string) $row['created_at'], $tz ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
            } catch ( Exception $e ) {
                $created = nafcorp_now();
            }

            $history = json_decode( (string) $row['transcript'], true );
            $history = is_array( $history ) ? $history : array();
            $email   = sanitize_email( (string) $row['visitor_email'] );

            $visitor_count = 0;
            $first         = '';
            $last          = '';
            foreach ( $history as $msg ) {
                $text = trim( wp_strip_all_tags( (string) ( $msg['content'] ?? '' ) ) );
                if ( 'user' === ( $msg['role'] ?? '' ) && '' !== $text ) {
                    $visitor_count++;
                    if ( '' === $first ) {
                        $first = $text;
                    }
                }
                if ( '' !== $text ) {
                    $last = $text;
                }
            }

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
            $wpdb->insert(
                nafcorp_table( 'conversations' ),
                array(
                    'visitor_key'           => '',
                    'status'                => 'closed',
                    'user_id'               => (int) $row['user_id'],
                    'visitor_email'         => $email,
                    'first_question'        => nafcorp_truncate_text( $first, 500 ),
                    'last_message'          => nafcorp_truncate_text( $last, 250 ),
                    'message_count'         => count( $history ),
                    'visitor_message_count' => $visitor_count,
                    'legacy_log_id'         => (int) $row['id'],
                    'created_at'            => $created,
                    'last_message_at'       => $created,
                    'closed_at'             => $created,
                ),
                array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
            $conversation_id = (int) $wpdb->insert_id;

            if ( $conversation_id <= 0 ) {
                continue;
            }

            foreach ( $history as $msg ) {
                $text   = trim( wp_strip_all_tags( (string) ( $msg['content'] ?? '' ) ) );
                $sender = 'user' === ( $msg['role'] ?? '' ) ? 'visitor' : 'ai';
                if ( '' === $text ) {
                    continue;
                }
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
                $wpdb->insert(
                    nafcorp_table( 'messages' ),
                    array( 'conversation_id' => $conversation_id, 'sender' => $sender, 'body' => $text, 'created_at' => $created ),
                    array( '%d', '%s', '%s', '%s' )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
            }

            if ( '' !== $email && is_email( $email ) ) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
                $wpdb->insert(
                    nafcorp_table( 'leads' ),
                    array( 'conversation_id' => $conversation_id, 'email' => $email, 'source' => 'website', 'status' => 'new', 'created_at' => $created, 'updated_at' => $created ),
                    array( '%d', '%s', '%s', '%s', '%s', '%s' )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $wpdb->update( nafcorp_table( 'conversations' ), array( 'lead_id' => (int) $wpdb->insert_id ), array( 'id' => $conversation_id ), array( '%d' ), array( '%d' ) );
            }
        }

        update_option( 'nafcorp_legacy_logs_last_id', $last_id, false );
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_migrate_legacy_chat_logs', 5 );

/* ------------------------------------------------------------------ retention */

if ( ! function_exists( 'nafcorp_cleanup_old_conversations' ) ) {
    /**
     * Daily: delete conversations (and their messages) older than the
     * retention setting. Leads are kept; they belong to the site owner's
     * contact list and are removed through the privacy eraser.
     */
    function nafcorp_cleanup_old_conversations() {
        global $wpdb;

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $days     = isset( $settings['chat_log_retention_days'] ) ? max( 0, (int) $settings['chat_log_retention_days'] ) : 180;

        if ( $days <= 0 ) {
            return;
        }

        $cutoff        = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
        $conversations = nafcorp_table( 'conversations' );
        $messages      = nafcorp_table( 'messages' );

        for ( $batch = 0; $batch < 20; $batch++ ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE last_message_at < %s ORDER BY last_message_at ASC LIMIT 200', $conversations, $cutoff ) );

            if ( empty( $ids ) ) {
                break;
            }

            $ids          = array_map( 'absint', $ids );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ($placeholders)", array_merge( array( $messages ), $ids ) ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ($placeholders)", array_merge( array( $conversations ), $ids ) ) );
            do_action( 'nafcorp_conversations_deleted', $ids );

            if ( count( $ids ) < 200 ) {
                break;
            }
        }

        // Daily counters hold no personal data; keep two years.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE stat_date < %s', nafcorp_table( 'daily_stats' ), wp_date( 'Y-m-d', time() - 730 * DAY_IN_SECONDS ) ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE stat_date < %s', nafcorp_table( 'knowledge_uses' ), wp_date( 'Y-m-d', time() - 730 * DAY_IN_SECONDS ) ) );
    }
}
add_action( 'nafcorp_cleanup_audio_files', 'nafcorp_cleanup_old_conversations', 20 );

/* ------------------------------------------------------------------ privacy */

if ( ! function_exists( 'nafcorp_privacy_find_conversations' ) ) {
    /**
     * Conversation IDs linked to an email (by lead, by visitor email, or by
     * the WordPress user with that email).
     *
     * @param string $email Email.
     * @param int    $limit Max IDs.
     * @return int[]
     */
    function nafcorp_privacy_find_conversations( $email, $limit = 50 ) {
        global $wpdb;

        $email   = sanitize_email( (string) $email );
        $user    = get_user_by( 'email', $email );
        $user_id = $user instanceof WP_User ? (int) $user->ID : -1;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                'SELECT id FROM %i WHERE visitor_email = %s OR user_id = %d ORDER BY id ASC LIMIT %d',
                nafcorp_table( 'conversations' ),
                $email,
                $user_id,
                (int) $limit
            )
        );

        return array_map( 'absint', (array) $ids );
    }
}

if ( ! function_exists( 'nafcorp_privacy_export_conversations' ) ) {
    /**
     * Personal data exporter for the new tables.
     */
    function nafcorp_privacy_export_conversations( $email_address, $page = 1 ) {
        global $wpdb;

        $per_page = 20;
        $page     = max( 1, (int) $page );
        $email    = sanitize_email( (string) $email_address );
        $user     = get_user_by( 'email', $email );
        $user_id  = $user instanceof WP_User ? (int) $user->ID : -1;
        $items    = array();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $conversations = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE visitor_email = %s OR user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
                nafcorp_table( 'conversations' ),
                $email,
                $user_id,
                $per_page,
                ( $page - 1 ) * $per_page
            ),
            ARRAY_A
        );

        foreach ( (array) $conversations as $conversation ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $messages = $wpdb->get_results(
                $wpdb->prepare( 'SELECT sender, body, meta, created_at FROM %i WHERE conversation_id = %d ORDER BY id ASC LIMIT 1000', nafcorp_table( 'messages' ), (int) $conversation['id'] ),
                ARRAY_A
            );
            $lines              = array();
            $hubspot_ticket_ids = array();
            foreach ( (array) $messages as $message ) {
                $lines[] = $message['created_at'] . ' UTC ' . $message['sender'] . ': ' . $message['body'];
                $meta    = json_decode( (string) ( $message['meta'] ?? '' ), true );
                if ( ! empty( $meta['hubspotTicket']['id'] ) ) {
                    $hubspot_ticket_ids[] = sanitize_text_field( (string) $meta['hubspotTicket']['id'] );
                }
            }
            $conversation_data = array(
                array( 'name' => __( 'Started', 'plug-chatbot' ), 'value' => $conversation['created_at'] . ' UTC' ),
                array( 'name' => __( 'Name', 'plug-chatbot' ), 'value' => $conversation['visitor_name'] ),
                array( 'name' => __( 'Email', 'plug-chatbot' ), 'value' => $conversation['visitor_email'] ),
                array( 'name' => __( 'Phone', 'plug-chatbot' ), 'value' => $conversation['visitor_phone'] ),
                array( 'name' => __( 'Page', 'plug-chatbot' ), 'value' => $conversation['source_url'] ),
                array( 'name' => __( 'Messages', 'plug-chatbot' ), 'value' => implode( "\n", $lines ) ),
                array( 'name' => __( 'Rating', 'plug-chatbot' ), 'value' => trim( (string) ( $conversation['rating'] ?? '' ) . ' ' . (string) ( $conversation['rating_reason'] ?? '' ) ) ),
                array( 'name' => __( 'Rating comment', 'plug-chatbot' ), 'value' => (string) ( $conversation['rating_comment'] ?? '' ) ),
                array( 'name' => __( 'AI summary', 'plug-chatbot' ), 'value' => (string) ( $conversation['ai_summary'] ?? '' ) ),
            );
            if ( $hubspot_ticket_ids ) {
                $conversation_data[] = array( 'name' => __( 'HubSpot ticket IDs', 'plug-chatbot' ), 'value' => implode( ', ', array_unique( $hubspot_ticket_ids ) ) );
            }

            $items[] = array(
                'group_id'    => 'plug-chatbot-conversations',
                'group_label' => __( 'Plug ChatBot conversations', 'plug-chatbot' ),
                'item_id'     => 'plug-chatbot-conversation-' . (int) $conversation['id'],
                'data'        => $conversation_data,
            );
        }

        if ( 1 === $page ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $leads = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT 500', nafcorp_table( 'leads' ), $email ), ARRAY_A );
            foreach ( (array) $leads as $lead ) {
                $items[] = array(
                    'group_id'    => 'plug-chatbot-leads',
                    'group_label' => __( 'Plug ChatBot leads', 'plug-chatbot' ),
                    'item_id'     => 'plug-chatbot-lead-' . (int) $lead['id'],
                    'data'        => array(
                        array( 'name' => __( 'Name', 'plug-chatbot' ), 'value' => $lead['name'] ),
                        array( 'name' => __( 'Email', 'plug-chatbot' ), 'value' => $lead['email'] ),
                        array( 'name' => __( 'Phone', 'plug-chatbot' ), 'value' => $lead['phone'] ),
                        array( 'name' => __( 'Budget', 'plug-chatbot' ), 'value' => $lead['budget'] ?? '' ),
                        array( 'name' => __( 'Timeline', 'plug-chatbot' ), 'value' => $lead['timeline'] ?? '' ),
                        array( 'name' => __( 'Need', 'plug-chatbot' ), 'value' => $lead['need'] ?? '' ),
                        array( 'name' => __( 'Country', 'plug-chatbot' ), 'value' => function_exists( 'nafcorp_country_name' ) ? nafcorp_country_name( (string) ( $lead['country'] ?? '' ) ) : '' ),
                        array( 'name' => __( 'City', 'plug-chatbot' ), 'value' => (string) ( $lead['city'] ?? '' ) ),
                        array( 'name' => __( 'Page', 'plug-chatbot' ), 'value' => $lead['source_url'] ),
                        array( 'name' => __( 'Captured', 'plug-chatbot' ), 'value' => $lead['created_at'] . ' UTC' ),
                    ),
                );
                // Integrations add what they keep about the lead (HubSpot: summary).
                $last                    = count( $items ) - 1;
                $items[ $last ]['data'] = (array) apply_filters( 'nafcorp_privacy_lead_data', $items[ $last ]['data'], $lead );
            }
        }

        return array(
            'data' => $items,
            'done' => count( (array) $conversations ) < $per_page,
        );
    }
}

if ( ! function_exists( 'nafcorp_privacy_erase_conversations' ) ) {
    /**
     * Personal data eraser for the new tables. Deletes as it goes, so each
     * call starts from the beginning.
     */
    function nafcorp_privacy_erase_conversations( $email_address, $page = 1 ) {
        global $wpdb;

        $email   = sanitize_email( (string) $email_address );
        $ids     = nafcorp_privacy_find_conversations( $email, 50 );
        $removed = false;
        $messages = array();
        $hubspot_ticket_sent = false;

        if ( $ids ) {
            $marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; each conversation ID is prepared.
            $message_meta = $wpdb->get_col(
                // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the plugin's own tables; only generated %d markers for a bounded ID list are interpolated and every value is prepared.
                $wpdb->prepare(
                    "SELECT m.meta FROM %i AS m INNER JOIN %i AS c ON c.ticket_message_id = m.id WHERE c.id IN ({$marks})",
                    array_merge( array( nafcorp_table( 'messages' ), nafcorp_table( 'conversations' ) ), array_map( 'absint', $ids ) )
                )
            );
                // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            foreach ( (array) $message_meta as $raw_meta ) {
                $meta = json_decode( (string) $raw_meta, true );
                if ( ! empty( $meta['hubspotTicket']['id'] ) ) {
                    $hubspot_ticket_sent = true;
                    break;
                }
            }
        }

        foreach ( $ids as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->delete( nafcorp_table( 'messages' ), array( 'conversation_id' => $id ), array( '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->delete( nafcorp_table( 'visitor_chat_states' ), array( 'conversation_id' => $id ), array( '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->delete( nafcorp_table( 'whatsapp_handoffs' ), array( 'conversation_id' => $id ), array( '%d' ) );
            if ( $wpdb->delete( nafcorp_table( 'conversations' ), array( 'id' => $id ), array( '%d' ) ) ) {
                $removed = true;
            }
        }
        if ( $ids ) {
            do_action( 'nafcorp_conversations_deleted', $ids );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead_ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s LIMIT 500', nafcorp_table( 'leads' ), $email ) ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $leads_deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email = %s', nafcorp_table( 'leads' ), $email ) );
        if ( $hubspot_ticket_sent ) {
            $messages[] = __( 'A confirmed support ticket was sent to HubSpot. Delete that ticket in HubSpot too.', 'plug-chatbot' );
        }
        if ( $leads_deleted ) {
            $removed = true;
            do_action( 'nafcorp_leads_deleted', $lead_ids );
            if ( function_exists( 'nafcorp_hubspot_connected' ) && nafcorp_hubspot_connected() ) {
                $messages[] = __( 'Plug ChatBot sends leads to your HubSpot account. Delete this person in HubSpot too.', 'plug-chatbot' );
            }
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => $messages,
            'done'           => count( $ids ) < 50 || ! $removed,
        );
    }
}

if ( ! function_exists( 'nafcorp_privacy_export_appointments' ) ) {
    /**
     * Personal data exporter for appointments (found by email).
     *
     * @param string $email_address Email.
     * @param int    $page          Page, from 1.
     * @return array
     */
    function nafcorp_privacy_export_appointments( $email_address, $page = 1 ) {
        global $wpdb;

        $per_page = 100;
        $page     = max( 1, (int) $page );
        $email    = sanitize_email( (string) $email_address );
        $items    = array();
        if ( '' === $email ) {
            return array( 'data' => array(), 'done' => true );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
                nafcorp_table( 'appointments' ),
                $email,
                $per_page,
                ( $page - 1 ) * $per_page
            ),
            ARRAY_A
        );

        foreach ( (array) $rows as $row ) {
            $items[] = array(
                'group_id'    => 'plug-chatbot-appointments',
                'group_label' => __( 'Plug ChatBot appointments', 'plug-chatbot' ),
                'item_id'     => 'plug-chatbot-appointment-' . (int) $row['id'],
                'data'        => array(
                    array( 'name' => __( 'Booking number', 'plug-chatbot' ), 'value' => $row['ref'] ),
                    array( 'name' => __( 'Service', 'plug-chatbot' ), 'value' => $row['service'] ),
                    array( 'name' => __( 'Starts', 'plug-chatbot' ), 'value' => $row['starts_at'] . ' UTC' ),
                    array( 'name' => __( 'Ends', 'plug-chatbot' ), 'value' => $row['ends_at'] . ' UTC' ),
                    array( 'name' => __( 'Status', 'plug-chatbot' ), 'value' => $row['status'] ),
                    array( 'name' => __( 'Name', 'plug-chatbot' ), 'value' => $row['name'] ),
                    array( 'name' => __( 'Email', 'plug-chatbot' ), 'value' => $row['email'] ),
                    array( 'name' => __( 'Phone', 'plug-chatbot' ), 'value' => $row['phone'] ),
                    array( 'name' => __( 'Note', 'plug-chatbot' ), 'value' => (string) $row['notes'] ),
                    array( 'name' => __( 'Booked', 'plug-chatbot' ), 'value' => $row['created_at'] . ' UTC' ),
                ),
            );
        }

        return array(
            'data' => $items,
            'done' => count( (array) $rows ) < $per_page,
        );
    }
}

if ( ! function_exists( 'nafcorp_privacy_erase_appointments' ) ) {
    /**
     * Personal data eraser for appointments: deletes them, 100 at a time.
     *
     * @param string $email_address Email.
     * @param int    $page          Page (unused: rows are deleted as it goes).
     * @return array
     */
    function nafcorp_privacy_erase_appointments( $email_address, $page = 1 ) {
        global $wpdb;

        $email = sanitize_email( (string) $email_address );
        $ids   = array();
        if ( '' !== $email ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s ORDER BY id ASC LIMIT 100', nafcorp_table( 'appointments' ), $email ) ) );
        }

        $removed = false;
        foreach ( $ids as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            if ( $wpdb->delete( nafcorp_table( 'appointments' ), array( 'id' => $id ), array( '%d' ) ) ) {
                $removed = true;
                do_action( 'nafcorp_appointment_deleted', $id, null );
            }
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => count( $ids ) < 100 || ! $removed,
        );
    }
}

add_filter(
    'wp_privacy_personal_data_exporters',
    static function ( $exporters ) {
        $exporters['plug-chatbot-appointments'] = array(
            'exporter_friendly_name' => __( 'Plug ChatBot appointments', 'plug-chatbot' ),
            'callback'               => 'nafcorp_privacy_export_appointments',
        );
        return $exporters;
    }
);

add_filter(
    'wp_privacy_personal_data_erasers',
    static function ( $erasers ) {
        $erasers['plug-chatbot-appointments'] = array(
            'eraser_friendly_name' => __( 'Plug ChatBot appointments', 'plug-chatbot' ),
            'callback'             => 'nafcorp_privacy_erase_appointments',
        );
        return $erasers;
    }
);

add_filter(
    'wp_privacy_personal_data_exporters',
    static function ( $exporters ) {
        $exporters['plug-chatbot-conversations'] = array(
            'exporter_friendly_name' => __( 'Plug ChatBot conversations and leads', 'plug-chatbot' ),
            'callback'               => 'nafcorp_privacy_export_conversations',
        );
        return $exporters;
    }
);

add_filter(
    'wp_privacy_personal_data_erasers',
    static function ( $erasers ) {
        $erasers['plug-chatbot-conversations'] = array(
            'eraser_friendly_name' => __( 'Plug ChatBot conversations and leads', 'plug-chatbot' ),
            'callback'             => 'nafcorp_privacy_erase_conversations',
        );
        return $erasers;
    }
);
