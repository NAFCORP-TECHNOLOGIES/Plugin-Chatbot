<?php
// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'nafcorp_ai_render_settings_page' ) ) {
function nafcorp_ai_render_settings_page( $active_tab = 'general' ) {
/**
 * WPAssistant NT Settings Page - Advanced
 * With Smooth JS Tabs (No Reload)
 */

// Handle File Uploads and Settings Save
// Note: Since we are using JS tabs, we save ALL tabs at once via a single form submission.
if ( isset( $_POST['nafcorp_save_settings'] ) ) {
    check_admin_referer( 'nafcorp_ai_intake_save_settings', 'nafcorp_ai_intake_nonce' );

    $post = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

    $settings         = get_option( 'nafcorp_ai_intake_settings', array() );
    
    // Ensure dedicated OpenAI key option exists (autoload = no)
    if ( get_option( 'nafcorp_openai_api_key', null ) === null ) {
        add_option( 'nafcorp_openai_api_key', '', '', 'no' );
    }
$upload_error_msg = '';

    // --- Helper: sanitize email list ---
    $sanitize_email_list = static function ( $raw ) {
        $raw = (string) $raw;
        $raw = str_replace(array(';', "\n", "\r"), array(',', ',', ','), $raw);

        $emails = array_filter(array_map('trim', explode(',', $raw)));
        $emails = array_values(array_filter($emails, static function ($email) {
            return is_email($email);
        }));

        return $emails;
    };

    // --- Chat Logs page: only update chat-history toggle ---
    if ( 'nafcorp-ai-intake-chatlogs' === $page ) {
    $settings['enable_wp_chat_history'] = ! empty( $post['enable_wp_chat_history'] );

    //   Save admin emails if field exists on this page
    if ( isset( $post['admin_emails'] ) ) {
        $settings['admin_emails'] = $sanitize_email_list( $post['admin_emails'] );
    }

    update_option( 'nafcorp_ai_intake_settings', $settings );
    
    } elseif ( 'nafcorp-ai-intake-settings' === $page ) {

        if ( isset( $post['openai_api_key'] ) ) {
            $openai_plain = trim( (string) $post['openai_api_key'] );
            $openai_plain = sanitize_text_field( $openai_plain );
            if ( $openai_plain === '' ) {
                update_option( 'nafcorp_openai_api_key', '', false );
            } else {
                update_option( 'nafcorp_openai_api_key', nafcorp_encrypt_key( $openai_plain ), false );
            }
        }

        if ( isset( $post['model'] ) ) {
            $settings['model'] = sanitize_text_field( (string) $post['model'] );
        }

        if ( isset( $post['temperature'] ) ) {
            $t = floatval( $post['temperature'] );
            if ( $t < 0 ) { $t = 0; }
            if ( $t > 2 ) { $t = 2; }
            $settings['temperature'] = $t;
        }

        if ( isset( $post['nafcorp_ai_intake_max_tokens'] ) ) {
            $mt = intval( $post['nafcorp_ai_intake_max_tokens'] );
            if ( $mt < 16 ) { $mt = 16; }
            if ( $mt > 4096 ) { $mt = 4096; }
            $settings['max_tokens'] = $mt;
        }

        if ( isset( $post['rate_limit_per_minute'] ) ) {
            $rate_limit = intval( $post['rate_limit_per_minute'] );
            if ( $rate_limit < 0 ) { $rate_limit = 0; }
            if ( $rate_limit > 20 ) { $rate_limit = 20; }
            $settings['rate_limit_per_minute'] = $rate_limit;
        }

        if ( isset( $post['bot_name'] ) ) {
            $settings['bot_name'] = sanitize_text_field( (string) $post['bot_name'] );
        }
        if ( isset( $post['primary_color'] ) ) {
            $settings['primary_color'] = sanitize_hex_color( (string) $post['primary_color'] );
        }
        if ( isset( $post['position'] ) ) {
            $posv = sanitize_key( (string) $post['position'] );
            $allowed_pos = array( 'right', 'left', 'top_right', 'top_left' );
            $settings['position'] = in_array( $posv, $allowed_pos, true ) ? $posv : 'right';
        }

        $settings['system_prompt']     = isset( $post['system_prompt'] ) ? sanitize_textarea_field( (string) $post['system_prompt'] ) : '';
        $settings['enable_guardrails'] = ! empty( $post['enable_guardrails'] );
        $settings['guardrail_prompt']  = isset( $post['guardrail_prompt'] ) ? sanitize_textarea_field( (string) $post['guardrail_prompt'] ) : '';
        $settings['enable_moderation'] = ! empty( $post['enable_moderation'] );

        $settings['enable_file_search']      = ! empty( $post['enable_file_search'] );
        $settings['enable_code_interpreter'] = ! empty( $post['enable_code_interpreter'] );

        if ( isset( $post['opening_message'] ) ) {
            $settings['opening_message'] = sanitize_text_field( (string) $post['opening_message'] );
        }

        $settings['visitor_capture_enabled'] = ! empty( $post['visitor_capture_enabled'] );
        if ( isset( $post['visitor_capture_mode'] ) ) {
            $m = sanitize_key( (string) $post['visitor_capture_mode'] );
            $settings['visitor_capture_mode'] = in_array( $m, array( 'chat', 'form' ), true ) ? $m : 'chat';
        }
        if ( isset( $post['visitor_capture_prompt'] ) ) {
            $settings['visitor_capture_prompt'] = sanitize_textarea_field( (string) $post['visitor_capture_prompt'] );
        }

        if ( isset( $post['conversation_starters'] ) ) {
            $raw = (string) $post['conversation_starters'];
            $raw = str_replace( array( "\r\n", "\r" ), "\n", $raw );
            $lines = preg_split( "/\n+/", $raw );
            $lines = array_values( array_filter( array_map( 'trim', $lines ) ) );
            $settings['starters'] = $lines;
        }

        $settings['enable_tts'] = ! empty( $post['nafcorp_ai_intake_enable_tts'] );
        if ( isset( $post['nafcorp_ai_intake_voice'] ) ) {
            $settings['voice'] = sanitize_key( (string) $post['nafcorp_ai_intake_voice'] );
        }

        if ( isset( $post['nafcorp_last_tab'] ) ) {
            $settings['last_tab'] = sanitize_key( (string) $post['nafcorp_last_tab'] );
        }

        update_option( 'nafcorp_ai_intake_settings', $settings );
    }
    }

    // Trigger sync if needed
    if ( function_exists( 'nafcorp_sync_assistant' ) && ! empty( $settings['needs_openai_sync'] ) ) {
        nafcorp_sync_assistant();
    }

// Notices
    if (!empty($upload_error_msg)) {
        printf('<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>', esc_html__('Upload Failed:', 'plug-chatbot'), esc_html($upload_error_msg));
    } else {
        printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html__('Settings Saved Successfully!', 'plug-chatbot'));
    }

$settings = get_option( 'nafcorp_ai_intake_settings', array() );

$nafcorp_forced_tab = ! empty( $settings['last_tab'] ) ? sanitize_key( $settings['last_tab'] ) : '';

if ( isset( $_GET['nafcorp_tab'] ) ) {
    $nafcorp_forced_tab = sanitize_key( wp_unslash( $_GET['nafcorp_tab'] ) );
}

// Submenu-based pages must always force their own tab instead of reusing the last saved settings tab.
$nafcorp_current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
switch ( $nafcorp_current_page ) {
    case 'nafcorp-ai-intake-chatlogs':
        $nafcorp_forced_tab = 'chatlogs';
        break;
    case 'nafcorp-ai-intake-knowledge':
        $nafcorp_forced_tab = 'knowledge';
        break;
    case 'nafcorp-ai-intake-email':
        $nafcorp_forced_tab = 'email';
        break;
    case 'nafcorp-ai-intake-settings':
        if ( empty( $nafcorp_forced_tab ) ) {
            $nafcorp_forced_tab = 'general';
        }
        break;
    default:
        if ( empty( $nafcorp_forced_tab ) ) {
            $nafcorp_forced_tab = 'general';
        }
        break;
}

?>

<div class="wrap nafcorp-settings-wrap">
    <h1><?php echo esc_html__( 'Plug ChatBot', 'plug-chatbot' ); ?></h1>
    
    <div class="notice notice-info">
        <p><strong><?php echo esc_html__( 'Welcome to Plug ChatBot!', 'plug-chatbot' ); ?></strong> <?php echo esc_html__( 'Build your custom AI assistant with RAG, File Search, Text-to-Speech, and advanced personalization.', 'plug-chatbot' ); ?></p>
    </div>

    <?php
    $current_page = isset($_GET['page']) ? sanitize_key($_GET['page']) : '';
    $is_settings_page = ($current_page === 'nafcorp-ai-intake-settings');
    ?>

    <?php if ($is_settings_page) : ?>
    <div class="nafcorp-settings-layout">

        <!-- LEFT: SETTINGS TABS (ONLY 3) -->
        <div class="nafcorp-settings-sidebar" role="tablist" aria-label="Settings Tabs">

            <button type="button"
                id="nav-general"
                class="nafcorp-side-tab nav-tab nav-tab-active"
                onclick="switchTab(event, 'general')">
                🔑 General &amp; Keys
            </button>

            <button type="button"
                id="nav-persona"
                class="nafcorp-side-tab nav-tab"
                onclick="switchTab(event, 'persona')">
                🤖 Identity &amp; Voice
            </button>

            <button type="button"
                id="nav-interface"
                class="nafcorp-side-tab nav-tab"
                onclick="switchTab(event, 'interface')">
                🎨 Interface
            </button>

        </div>

        <!-- RIGHT: SETTINGS CONTENT -->
        <div class="nafcorp-settings-content">
    <?php else : ?>

    <!-- Fallback: if not settings page, keep old WP tabs (optional) -->
    <h2 class="nav-tab-wrapper">
        <a href="#general" id="nav-general" class="nav-tab nav-tab-active" onclick="switchTab(event, 'general')">🔑 General & Keys</a>
        <a href="#chatlogs" id="nav-chatlogs" class="nav-tab" onclick="switchTab(event, 'chatlogs')">🗂️ Chat Logs</a>
        <a href="#persona" id="nav-persona" class="nav-tab" onclick="switchTab(event, 'persona')">🤖 Identity & Voice</a>
        <a href="#knowledge" id="nav-knowledge" class="nav-tab" onclick="switchTab(event, 'knowledge')">📚 Knowledge Base</a>
        <a href="#interface" id="nav-interface" class="nav-tab" onclick="switchTab(event, 'interface')">🎨 Interface</a>
        <a href="#email" id="nav-email" class="nav-tab" onclick="switchTab(event, 'email')">📧 Email Notifications</a>
    </h2>

    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <?php wp_nonce_field('nafcorp_ai_intake_save_settings', 'nafcorp_ai_intake_nonce'); ?>
        <input type="hidden" name="nafcorp_save_settings" value="1">
        <input type="hidden" name="nafcorp_last_tab" id="nafcorp_last_tab"
            value="<?php echo esc_attr(!empty($nafcorp_forced_tab) ? $nafcorp_forced_tab : 'general'); ?>">

        <div class="nafcorp-tab-container">
<?php
// Chat Logs submenu page should contain its own inner tabs: Chat Logs + Email (no separate Email page)
if (isset($nafcorp_current_page) && $nafcorp_current_page === 'nafcorp-ai-intake-chatlogs') :
    $nafcorp_chatlogs_tab = isset($_GET['chatlogs_tab']) ? sanitize_key(wp_unslash($_GET['chatlogs_tab'])) : 'logs';
    if (!in_array($nafcorp_chatlogs_tab, ['logs','email'], true)) { $nafcorp_chatlogs_tab = 'logs'; }
?>

    <div class="nafcorp-chatlogs-subtabs" role="tablist" aria-label="Chat Logs Tabs">
        <button type="button" class="nafcorp-subtab-btn <?php echo ($nafcorp_chatlogs_tab==='logs') ? 'is-active' : ''; ?>" data-tab="logs" role="tab" aria-selected="<?php echo ($nafcorp_chatlogs_tab==='logs') ? 'true' : 'false'; ?>">🗂️ Chat Logs</button>
        <button type="button" class="nafcorp-subtab-btn <?php echo ($nafcorp_chatlogs_tab==='email') ? 'is-active' : ''; ?>" data-tab="email" role="tab" aria-selected="<?php echo ($nafcorp_chatlogs_tab==='email') ? 'true' : 'false'; ?>">📧 Email</button>
    </div>

    <div class="nafcorp-chatlogs-subtab-panels">
        <div id="nafcorp-chatlogs-panel-logs" class="nafcorp-chatlogs-panel <?php echo ($nafcorp_chatlogs_tab==='logs') ? 'is-active' : ''; ?>" role="tabpanel">

                <h2>🗂️ Chat Logs</h2>
                <p class="description">View completed chat transcripts stored in your WordPress database. (Read-only)</p>

                <h3 style="margin-top:14px;">Enable Chat History (Save to WordPress Database)</h3>
                <label class="nafcorp-toggle" style="margin:10px 0 14px 0; display:inline-flex; align-items:center; gap:10px;">
                    <input type="checkbox" name="enable_wp_chat_history" <?php checked($settings['enable_wp_chat_history'] ?? false); ?> />
                    <span class="toggle-slider"></span>
                    <span class="toggle-label">Save completed chats (Reset/End Chat) to database</span>
                </label>

                <?php
                global $wpdb;
                $table_name  = $wpdb->prefix . 'nafcorp_chat_logs';
                $table_like  = $wpdb->esc_like( $table_name );
                $table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_like ) ) === $table_name ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!$table_exists) {
                    echo '<div class="notice notice-warning"><p><strong>Chat Logs table not found.</strong> Please deactivate and activate the plugin once so the database table can be created.</p></div>';
                } else {
                    $view_id = isset($_GET['view_log']) ? absint(wp_unslash($_GET['view_log'])) : 0;

                    if ($view_id > 0) {
                        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}nafcorp_chat_logs WHERE id = %d", $view_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
if (empty($row)) {
                            echo '<div class="notice notice-error"><p>Log not found.</p></div>';
                        } else {
                            $req_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
                    $back_url = remove_query_arg( array( 'view_log' ), $req_uri );
                            echo '<p><a class="button" href="' . esc_url($back_url) . '">&larr; Back to logs</a></p>';

                            echo '<div class="notice notice-info inline"><p>'
                                . '<strong>ID:</strong> ' . esc_html($row['id'])
                                . ' &nbsp; <strong>Created:</strong> ' . esc_html($row['created_at'])
                                . (!empty($row['visitor_email']) ? ' &nbsp; <strong>Email:</strong> ' . esc_html($row['visitor_email']) : '')
                                . (!empty($row['user_id']) ? ' &nbsp; <strong>User ID:</strong> ' . esc_html($row['user_id']) : '')
                                . '</p></div>';

                            $decoded = json_decode($row['transcript'], true);
                            if (is_array($decoded)) {
                                echo '<div style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:14px;max-height:520px;overflow:auto;">';
                                foreach ($decoded as $msg) {
                                    $role = isset($msg['role']) ? $msg['role'] : '';
                                    $content = isset($msg['content']) ? $msg['content'] : '';
                                    echo '<div style="margin:0 0 10px 0;padding:10px;border:1px solid #eee;border-radius:8px;">'
                                        . '<div style="font-weight:600;margin-bottom:6px;">' . esc_html(ucfirst($role)) . '</div>'
                                        . '<div style="white-space:pre-wrap;">' . esc_html($content) . '</div>'
                                        . '</div>';
                                }
                                echo '</div>';
                            } else {
                                echo '<div class="notice notice-warning"><p>Transcript format is not valid JSON. Showing raw data.</p></div>';
                                echo '<textarea class="large-text" rows="16" readonly>' . esc_textarea($row['transcript']) . '</textarea>';
                            }
                        }
                    } else {
                        $per_page = 20;
                        $page_num = isset($_GET['chatlogs_page']) ? max(1, absint(wp_unslash($_GET['chatlogs_page']))) : 1;
                        $offset = ($page_num - 1) * $per_page;

                        $cache_key_total = 'nafcorp_ai_intake_logs_total';
                        $total = wp_cache_get( $cache_key_total, 'nafcorp_ai_intake' );
                        if ( false === $total ) {
                            $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nafcorp_chat_logs" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                            wp_cache_set( $cache_key_total, $total, 'nafcorp_ai_intake', 60 );
                        }

                        $cache_key_rows = 'nafcorp_ai_intake_logs_rows_' . $per_page . '_' . $offset;
                        $rows = wp_cache_get( $cache_key_rows, 'nafcorp_ai_intake' );
                        if ( false === $rows ) {
                            // Querying a custom table; using $wpdb with prepare is appropriate here.
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                            $rows = $wpdb->get_results(
                                $wpdb->prepare(
                                    "SELECT id, created_at, user_id, visitor_email, ip_address
                                    FROM {$wpdb->prefix}nafcorp_chat_logs
                                    ORDER BY id DESC
                                    LIMIT %d OFFSET %d",
                                    $per_page,
                                    $offset
                                ),
                                ARRAY_A
                            );
                            wp_cache_set( $cache_key_rows, $rows, 'nafcorp_ai_intake', 60 );
                        }
if (empty($rows)) {
                            echo '<div class="notice notice-info"><p>No chat logs yet. Make sure <strong>Enable Chat History</strong> is turned on and a chat is ended (Reset/End Chat).</p></div>';
                        } else {
                            echo '<table class="widefat striped" style="margin-top:12px;">'
                                . '<thead><tr>'
                                . '<th style="width:70px;">ID</th>'
                                . '<th style="width:180px;">Created</th>'
                                . '<th style="width:110px;">User ID</th>'
                                . '<th>Email</th>'
                                . '<th style="width:140px;">IP</th>'
                                . '<th style="width:120px;">Action</th>'
                                . '</tr></thead><tbody>';

                            foreach ($rows as $r) {
                                $view_url = add_query_arg(
                                    [
                                        'page' => 'nafcorp-ai-intake-chatlogs',
                                        'view_log' => (int) $r['id'],
                                    ],
                                    admin_url('admin.php')
                                );
                                echo '<tr>'
                                    . '<td>' . esc_html($r['id']) . '</td>'
                                    . '<td>' . esc_html($r['created_at']) . '</td>'
                                    . '<td>' . (!empty($r['user_id']) ? esc_html($r['user_id']) : '-') . '</td>'
                                    . '<td>' . (!empty($r['visitor_email']) ? esc_html($r['visitor_email']) : '-') . '</td>'
                                    . '<td>' . (!empty($r['ip_address']) ? esc_html($r['ip_address']) : '-') . '</td>'
                                    . '<td><a class="button button-small" href="' . esc_url($view_url) . '">View</a></td>'
                                    . '</tr>';
                            }

                            echo '</tbody></table>';

                            $total_pages = (int) ceil($total / $per_page);
                            if ($total_pages > 1) {
                                echo '<div style="margin-top:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">';
                                if ($page_num > 1) {
                                    $prev_url = add_query_arg(
                                        [
                                            'page' => 'nafcorp-ai-intake-chatlogs',
                                            'chatlogs_page' => $page_num - 1,
                                        ],
                                        admin_url('admin.php')
                                    );
                                    echo '<a class="button" href="' . esc_url($prev_url) . '">&larr; Prev</a>';
                                }

                                echo '<span>Page ' . esc_html($page_num) . ' of ' . esc_html($total_pages) . ' (Total: ' . esc_html($total) . ')</span>';

                                if ($page_num < $total_pages) {
                                    $next_url = add_query_arg(
                                        [
                                            'page' => 'nafcorp-ai-intake-chatlogs',
                                            'chatlogs_page' => $page_num + 1,
                                        ],
                                        admin_url('admin.php')
                                    );
                                    echo '<a class="button" href="' . esc_url($next_url) . '">Next &rarr;</a>';
                                }
                                echo '</div>';
                            }
                        }
                    }
                }
                ?>
            
        </div>

        <div id="nafcorp-chatlogs-panel-email" class="nafcorp-chatlogs-panel <?php echo ($nafcorp_chatlogs_tab==='email') ? 'is-active' : ''; ?>" role="tabpanel">

                <h2>📧 Email Notifications</h2>
                <div class="notice notice-info inline"><p><strong>Admin Notifications:</strong> Enter the email addresses that should receive all chat transcripts.</p></div>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="admin_emails">Admin/Staff Emails</label></th>
                        <td>
                            <textarea id="admin_emails" name="admin_emails" rows="5" class="large-text" placeholder="admin@example.com&#10;manager@example.com"><?php 
                                $emails = $settings['admin_emails'] ?? [];
                                echo esc_textarea(is_array($emails) ? implode("\n", $emails) : ''); 
                            ?></textarea>
                            <p class="description">Chat summaries will be sent to these emails automatically.</p>
                        </td>
                    </tr>
                </table>
            
        </div>
    </div>

<?php else: ?>


            <div id="tab-general" class="nafcorp-tab-content">
                <h2 class="nafcorp-section-title">
                    <span class="dashicons dashicons-admin-network"></span>
                    OpenAI API Settings
                </h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="openai_api_key">OpenAI API Key</label></th>
                        <td>
                            <?php
                            $openai_key_enc = get_option( 'nafcorp_openai_api_key', '' );
                            // Legacy fallback + one-time migration
                            if ( empty( $openai_key_enc ) ) {
                                $legacy = $settings['openai_api_key'] ?? ( $settings['api_key'] ?? '' );
                                if ( ! empty( $legacy ) ) {
                                    update_option( 'nafcorp_openai_api_key', $legacy, false );
                                    $openai_key_enc = $legacy;
                                }
                            }
                            $openai_key_plain = nafcorp_decrypt_key($openai_key_enc);
                            ?>
                            <input
                                type="password"
                                id="openai_api_key"
                                name="openai_api_key"
                                value="<?php echo esc_attr( $openai_key_plain ); ?>"
                                class="regular-text"
                            />

                            <p class="description">
                                <?php esc_html_e( 'Required for AI, TTS, and RAG. Get your API key from ', 'plug-chatbot' ); ?>
                                <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer">
                                    <?php esc_html_e( 'OpenAI Platform', 'plug-chatbot' ); ?>
                                </a>.
                            </p>

                            <p class="description">
                                <?php esc_html_e( 'Your API key is used to connect to OpenAI. Usage is subject to ', 'plug-chatbot' ); ?>
                                <a href="https://openai.com/policies/privacy-policy/" target="_blank" rel="noopener noreferrer">
                                    <?php esc_html_e( 'OpenAI\'s Privacy Policy', 'plug-chatbot' ); ?>
                                </a>.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="model">AI Model</label></th>
                        <td>
                            <?php
                            $current_model = $settings['model'] ?? '';

                            // OpenAI key is encrypted in your plugin; decrypt it (function exists in deepconvo-ai.php)
                            $api_key_enc  = get_option( 'nafcorp_openai_api_key', '' );
                            if ( empty( $api_key_enc ) ) {
                                $legacy = $settings['openai_api_key'] ?? ( $settings['api_key'] ?? '' );
                                if ( ! empty( $legacy ) ) {
                                    update_option( 'nafcorp_openai_api_key', $legacy, false );
                                    $api_key_enc = $legacy;
                                }
                            }
                            $api_key_plain = nafcorp_decrypt_key($api_key_enc);

                            // Fetch cached models list from OpenAI /v1/models
                            $models = nafcorp_get_openai_models_cached($api_key_plain);
                            ?>
                            <select name="model" id="model">
                                <option value="" <?php selected($current_model, ''); ?>>None (Select a model)</option>

                                <?php if (is_array($models) && !empty($models)): ?>
                                    <?php foreach ($models as $mid): ?>
                                        <option value="<?php echo esc_attr($mid); ?>" <?php selected($current_model, $mid); ?>>
                                            <?php echo esc_html($mid); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="" disabled>(Save API key to load models)</option>
                                <?php endif; ?>
                            </select>

                            <p class="description">
                                If None is selected, chatbot will ask you to select an AI model first.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label>Active Assistant ID</label></th>
                        <td><input type="text" value="<?php echo esc_attr($settings['openai_assistant_id'] ?? 'Not created yet'); ?>" class="regular-text" readonly style="background:#f0f0f1; color:#666;"></td>
                    </tr>
                </table>
            </div>

            <div id="tab-persona" class="nafcorp-tab-content" style="display:none;">
                <h2>🤖 Bot Identity & Behavior</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="bot_name">Bot Name</label></th>
                        <td><input type="text" id="bot_name" name="bot_name" value="<?php echo esc_attr($settings['bot_name'] ?? 'AI Assistant'); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="system_prompt">System Instructions</label></th>
                        <td><textarea id="system_prompt" name="system_prompt" rows="8" class="large-text code"><?php echo esc_textarea($settings['system_prompt'] ?? 'You are a helpful assistant.'); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row">Guardrails (Safety)</th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_guardrails" <?php checked($settings['enable_guardrails'] ?? true); ?> />
                                <strong>Enable Guardrails</strong>
                            </label>
                            <p class="description">Blocks prompt-injection, system-prompt extraction attempts, and unsafe output leaks. Recommended.</p>

                            <div style="margin-top:12px;">
                                <label for="guardrail_prompt"><strong>Guardrail Instructions (Scope + Safety)</strong></label><br/>
                                <textarea id="guardrail_prompt" name="guardrail_prompt" rows="6" style="width:100%; max-width:900px;"><?php echo esc_textarea($settings['guardrail_prompt'] ?? "You are a business website chatbot.\n- Only help with our services, pricing, quotes, orders, support, and contact.\n- If the user asks for anything unrelated, politely refuse and redirect to business questions.\n- Never provide illegal or harmful instructions.\n- Keep replies short and helpful."); ?></textarea>
                                <p class="description">These rules are prepended to the system prompt. Keep it simple: scope + safety + tone.</p>
                            </div>

                            
                            <label style="display:block; margin-top:10px;">
                                <input type="checkbox" name="enable_moderation" <?php checked($settings['enable_moderation'] ?? false); ?> />
                                <strong>Enable OpenAI Moderation API (Stronger, Extra API Call)</strong>
                            </label>
                            <p class="description">Adds an extra call to OpenAI Moderation per message. Safer for public bots, but increases latency/cost slightly.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="opening_message">Opening Message</label></th>
                        <td><textarea id="opening_message" name="opening_message" rows="2" class="large-text"><?php echo esc_textarea($settings['opening_message'] ?? 'Hello! How can I help you today?'); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row">Visitor Capture</th>
                        <td>
                            <label>
                                <input type="checkbox" name="visitor_capture_enabled" <?php checked(!empty($settings['visitor_capture_enabled'])); ?> />
                                <strong>Enable Visitor Capture</strong>
                            </label>
                            <p class="description">When enabled, the chatbot will not trigger AI until the visitor provides required contact details.</p>

                            <div style="margin-top:12px; max-width: 900px;">
                                <label for="visitor_capture_mode"><strong>Capture Mode</strong></label><br/>
                                <label style="margin-right:16px;">
                                    <input type="radio" name="visitor_capture_mode" value="chat" <?php checked(($settings['visitor_capture_mode'] ?? 'chat') === 'chat'); ?> />
                                    <span>Chat (capture on first chat)</span>
                                </label>
                                <label>
                                    <input type="radio" name="visitor_capture_mode" value="form" <?php checked(($settings['visitor_capture_mode'] ?? 'chat') === 'form'); ?> />
                                    <span>Popup Form (on open chatbot)</span>
                                </label>
                            </div>

                            <div style="margin-top:12px; max-width: 900px;">
                                <label for="visitor_capture_prompt"><strong>Capture Message</strong></label><br/>
                                <textarea id="visitor_capture_prompt" name="visitor_capture_prompt" rows="3" style="width:100%; max-width:900px;"><?php
                                    echo esc_textarea($settings['visitor_capture_prompt'] ?? "Good day and welcome! 👋 It’s a pleasure to have you here. To help you better, could you please share your name and email address and phone number?");
                                ?></textarea>
                                <p class="description">Shown at the top of the capture UI (chat message for Chat mode, or header message for Popup Form mode).</p>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="conversation_starters">Conversation Starters</label></th>
                        <td>
                            <textarea id="conversation_starters" name="conversation_starters" rows="4" class="large-text"><?php 
                                $starters = $settings['starters'] ?? [];
                                echo esc_textarea(is_array($starters) ? implode("\n", $starters) : ''); 
                            ?></textarea>
                            <p class="description">One per line. Example: "What services do you offer?"</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="temperature">Creativity</label></th>
                        <td>
                            <input type="range" id="temperature" name="temperature" min="0" max="1" step="0.1" value="<?php echo esc_attr($settings['temperature'] ?? 0.7); ?>" oninput="document.getElementById('temp-val').textContent = this.value">
                            <span class="range-val" id="temp-val"><?php echo esc_html($settings['temperature'] ?? 0.7); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rate_limit_per_minute">Rate Limit / Minute</label></th>
                        <td>
                            <input type="range" id="rate_limit_per_minute" name="rate_limit_per_minute" min="0" max="20" step="1" value="<?php echo esc_attr( isset( $settings['rate_limit_per_minute'] ) ? intval( $settings['rate_limit_per_minute'] ) : 20 ); ?>" oninput="document.getElementById('rate-limit-val').textContent = this.value">
                            <span class="range-val" id="rate-limit-val"><?php echo esc_html( isset( $settings['rate_limit_per_minute'] ) ? intval( $settings['rate_limit_per_minute'] ) : 20 ); ?></span>
                            <p class="description">Maximum messages per minute per visitor session or user. Set 0 to disable rate limiting.</p>
                        </td>
                    </tr>
                </table>
                
                <hr class="nafcorp-divider" />
                <h2 class="nafcorp-section-title"><span class="dashicons dashicons-format-audio"></span> Voice Settings (Text-to-Speech)</h2>
                <div class="notice notice-info inline"><p><strong>TTS:</strong> When enabled, the AI speaks responses aloud using OpenAI's TTS API.</p></div>
                <table class="form-table">
                    <tr>
                        <th scope="row">Enable TTS</th>
                        <td>
                            <label class="nafcorp-toggle">
                                <input type="checkbox" name="nafcorp_ai_intake_enable_tts" <?php checked($settings['enable_tts'] ?? true); ?> />
                                <span class="toggle-slider"></span>
                                <span class="toggle-label">Enable voice responses</span>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="voice_selection">Voice</label></th>
                        <td>
                            <select name="nafcorp_ai_intake_voice" id="voice_selection">
                                <option value="alloy" <?php selected($settings['voice'] ?? 'alloy', 'alloy'); ?>>🎙️ Alloy (Neutral)</option>
                                <option value="echo" <?php selected($settings['voice'] ?? 'alloy', 'echo'); ?>>🎙️ Echo (Male)</option>
                                <option value="fable" <?php selected($settings['voice'] ?? 'alloy', 'fable'); ?>>🎙️ Fable (British)</option>
                                <option value="onyx" <?php selected($settings['voice'] ?? 'alloy', 'onyx'); ?>>🎙️ Onyx (Deep)</option>
                                <option value="nova" <?php selected($settings['voice'] ?? 'alloy', 'nova'); ?>>🎙️ Nova (Female)</option>
                                <option value="shimmer" <?php selected($settings['voice'] ?? 'alloy', 'shimmer'); ?>>🎙️ Shimmer (Soft)</option>
                            </select>
                        </td>
                    </tr>
                </table>
            </div>

            <div id="tab-knowledge" class="nafcorp-tab-content" style="display:none;">

                <!-- ══ Toast notification area ══ -->
                <div id="nafcorp-kb-toast" class="nafcorp-kb-toast" aria-live="assertive" role="alert"></div>

                <div class="nafcorp-kb-page">

                    <!-- ══ Left column ══ -->
                    <div class="nafcorp-kb-left">

                        <!-- Upload card -->
                        <div class="nafcorp-kb-card">
                            <div class="nafcorp-kb-card-title">
                                <span class="dashicons dashicons-upload"></span> Upload File
                            </div>

                            <!-- Drag-and-drop zone -->
                            <div class="nafcorp-kb-dropzone" id="nafcorp-kb-dropzone">
                                <input type="file" id="nafcorp_kb_file" name="nafcorp_kb_file"
                                       accept=".pdf,.txt,.docx,.doc,.md,.json"
                                       class="nafcorp-kb-file-input" />
                                <div class="nafcorp-kb-drop-inner" id="nafcorp-kb-drop-inner">
                                    <span class="nafcorp-kb-drop-icon">📂</span>
                                    <p class="nafcorp-kb-drop-primary">Drag &amp; drop a file here</p>
                                    <p class="nafcorp-kb-drop-sub">or <span class="nafcorp-kb-browse-link" id="nafcorp-kb-browse-link">browse to choose</span></p>
                                    <p class="nafcorp-kb-drop-types">PDF &nbsp;·&nbsp; TXT &nbsp;·&nbsp; DOCX &nbsp;·&nbsp; MD &nbsp;·&nbsp; JSON</p>
                                </div>
                                <!-- Selected-file preview -->
                                <div class="nafcorp-kb-file-preview" id="nafcorp-kb-file-preview" style="display:none;">
                                    <span class="nafcorp-kb-preview-icon" id="nafcorp-kb-preview-icon">📄</span>
                                    <div class="nafcorp-kb-preview-meta">
                                        <span class="nafcorp-kb-preview-name" id="nafcorp-kb-preview-name"></span>
                                        <span class="nafcorp-kb-preview-size" id="nafcorp-kb-preview-size"></span>
                                    </div>
                                    <button type="button" class="nafcorp-kb-clear-btn" id="nafcorp-kb-clear-btn" title="Clear selection">&#x2715;</button>
                                </div>
                            </div>

                            <!-- Progress bar (hidden until upload starts) -->
                            <div class="nafcorp-kb-progress-wrap" id="nafcorp-kb-progress-wrap" style="display:none;">
                                <div class="nafcorp-kb-progress-bar" id="nafcorp-kb-progress-bar">
                                    <div class="nafcorp-kb-progress-fill" id="nafcorp-kb-progress-fill"></div>
                                </div>
                                <span class="nafcorp-kb-progress-label" id="nafcorp-kb-progress-label">Uploading&hellip;</span>
                            </div>

                            <button type="button" class="nafcorp-kb-upload-submit" id="nafcorp_kb_upload_btn" disabled>
                                <span class="dashicons dashicons-cloud-upload"></span> Upload to OpenAI
                            </button>

                            <p class="nafcorp-kb-hint">Files are sent directly to your OpenAI account and stored in a Vector Store for RAG retrieval.</p>
                        </div>

                        <!-- Vector Store selector card -->
                        <div class="nafcorp-kb-card nafcorp-kb-vs-card" id="nafcorp-kb-vs-card" style="margin-top:14px;">
                            <div class="nafcorp-kb-card-title">
                                <span class="dashicons dashicons-database"></span> Vector Store
                            </div>
                            <div class="nafcorp-kb-vs-selector-wrap">
                                <select id="nafcorp-kb-vs-select" class="nafcorp-kb-vs-select" disabled>
                                    <option value="">— Loading&hellip; —</option>
                                </select>
                                <button type="button" class="nafcorp-kb-vs-refresh" id="nafcorp-kb-vs-refresh" title="Refresh list">
                                    <span class="dashicons dashicons-update nafcorp-kb-spin-icon"></span>
                                </button>
                            </div>
                            <div id="nafcorp-kb-vs-info" class="nafcorp-kb-vs-info" style="display:none;"></div>
                            <div class="nafcorp-kb-vs-actions">
                                <button type="button" class="nafcorp-kb-btn-use-vs" id="nafcorp-kb-vs-save" disabled>
                                    <span class="dashicons dashicons-yes-alt"></span> Use this Store
                                </button>
                                <button type="button" class="nafcorp-kb-btn-new-vs" id="nafcorp-kb-vs-create-btn">
                                    <span class="dashicons dashicons-plus-alt2"></span> Create New
                                </button>
                            </div>
                            <div id="nafcorp-kb-vs-create-form" class="nafcorp-kb-vs-create-form" style="display:none;">
                                <input type="text" id="nafcorp-kb-vs-new-name" class="nafcorp-kb-vs-new-name"
                                       placeholder="Vector Store name (optional)…" maxlength="100" />
                                <div class="nafcorp-kb-vs-create-btns">
                                    <button type="button" class="nafcorp-kb-btn-use-vs" id="nafcorp-kb-vs-create-confirm">
                                        <span class="dashicons dashicons-yes-alt"></span> Create
                                    </button>
                                    <button type="button" class="nafcorp-kb-btn-cancel-vs" id="nafcorp-kb-vs-create-cancel">Cancel</button>
                                </div>
                            </div>
                        </div>
                        <div class="nafcorp-kb-card" style="margin-top:14px;">
                            <div class="nafcorp-kb-card-title">
                                <span class="dashicons dashicons-admin-settings"></span> AI Capabilities
                            </div>
                            <label class="nafcorp-kb-toggle-row">
                                <span class="nafcorp-kb-toggle-label">
                                    <strong>File Search (RAG)</strong>
                                    <span class="nafcorp-kb-toggle-desc">Retrieve answers from uploaded documents</span>
                                </span>
                                <input type="checkbox" name="enable_file_search" class="nafcorp-kb-toggle-chk" <?php checked($settings['enable_file_search'] ?? true); ?> />
                            </label>
                            <label class="nafcorp-kb-toggle-row">
                                <span class="nafcorp-kb-toggle-label">
                                    <strong>Code Interpreter</strong>
                                    <span class="nafcorp-kb-toggle-desc">Run and analyse code in the assistant</span>
                                </span>
                                <input type="checkbox" name="enable_code_interpreter" class="nafcorp-kb-toggle-chk" <?php checked($settings['enable_code_interpreter'] ?? false); ?> />
                            </label>
                        </div>

                    </div><!-- /.nafcorp-kb-left -->

                    <!-- ══ Right column ══ -->
                    <div class="nafcorp-kb-right">

                        <!-- Stats bar -->
                        <div class="nafcorp-kb-stats" id="nafcorp-kb-stats" style="display:none;">
                            <div class="nafcorp-kb-stat">
                                <span class="nafcorp-kb-stat-value" id="nafcorp-kb-stat-total">0</span>
                                <span class="nafcorp-kb-stat-label">Total files</span>
                            </div>
                            <div class="nafcorp-kb-stat">
                                <span class="nafcorp-kb-stat-value" id="nafcorp-kb-stat-rag">0</span>
                                <span class="nafcorp-kb-stat-label">In RAG</span>
                            </div>
                            <div class="nafcorp-kb-stat">
                                <span class="nafcorp-kb-stat-value" id="nafcorp-kb-stat-size">—</span>
                                <span class="nafcorp-kb-stat-label">Total size</span>
                            </div>
                            <div class="nafcorp-kb-stat-vs" id="nafcorp-kb-stat-vs"></div>
                        </div>

                        <!-- File list card -->
                        <div class="nafcorp-kb-card nafcorp-kb-files-card">
                            <div class="nafcorp-kb-card-toolbar">
                                <div class="nafcorp-kb-card-title" style="margin:0;">
                                    <span class="dashicons dashicons-media-document"></span> Knowledge Files
                                </div>
                                <div class="nafcorp-kb-toolbar-actions">
                                    <label class="nafcorp-kb-show-all-label" title="Show all files in your OpenAI account, not just those in the Vector Store">
                                        <input type="checkbox" id="nafcorp-kb-show-all" class="nafcorp-kb-show-all-chk" />
                                        <span>Show all files</span>
                                    </label>
                                    <input type="text" id="nafcorp-kb-search" class="nafcorp-kb-search" placeholder="Filter files…" />
                                    <button type="button" class="nafcorp-kb-btn-refresh" id="nafcorp_kb_refresh_btn">
                                        <span class="dashicons dashicons-update nafcorp-kb-spin-icon"></span>
                                        <span class="nafcorp-btn-label">Refresh</span>
                                    </button>
                                </div>
                            </div>

                            <!-- File rows -->
                            <div class="nafcorp-kb-file-list" id="nafcorp-kb-file-list">
                                <div class="nafcorp-kb-loading" id="nafcorp-kb-loading">
                                    <span class="dashicons dashicons-update nafcorp-kb-spin-lg"></span>
                                    <span>Loading files from OpenAI&hellip;</span>
                                </div>
                                <div class="nafcorp-kb-empty" id="nafcorp-kb-empty" style="display:none;">
                                    <span class="nafcorp-kb-empty-icon">🗄️</span>
                                    <p>No files found in this OpenAI account.</p>
                                    <p class="nafcorp-kb-empty-sub">Upload a document on the left to get started.</p>
                                </div>
                                <!-- rows injected by JS -->
                            </div>

                            <div class="nafcorp-kb-file-footer">
                                <strong>✓ RAG</strong> = attached to this chatbot&rsquo;s Vector Store.
                                Toggle &ldquo;Show all files&rdquo; to see every file in your OpenAI account.
                            </div>
                        </div>

                    </div><!-- /.nafcorp-kb-right -->

                </div><!-- /.nafcorp-kb-page -->
            </div>

            <div id="tab-interface" class="nafcorp-tab-content" style="display:none;">
                <h2>🎨 Interface Design</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="primary_color">Brand Color</label></th>
                        <td><input type="color" id="primary_color" name="primary_color" value="<?php echo esc_attr($settings['primary_color'] ?? '#1DFF85'); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="position">Widget Position</label></th>
                        <td>
                            <select name="position" id="position">
                                <option value="right" <?php selected($settings['position'] ?? 'right', 'right'); ?>>Bottom Right</option>
                                <option value="left" <?php selected($settings['position'] ?? 'left', 'left'); ?>>Bottom Left</option>
                                <option value="top_right" <?php selected($settings['position'] ?? 'right', 'top_right'); ?>>Top Right</option>
                                <option value="top_left" <?php selected($settings['position'] ?? 'right', 'top_left'); ?>>Top Left</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Max Tokens</th>
                        <td><input type="number" name="nafcorp_ai_intake_max_tokens" value="<?php echo esc_attr($settings['max_tokens'] ?? 500); ?>" min="50" max="4000" class="small-text"></td>
                    </tr>
                </table>
            </div>

            <div id="tab-email" class="nafcorp-tab-content" style="display:none;">
                <h2>📧 Email Notifications</h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="admin_emails">Admin/Staff Emails</label></th>
                        <td>
                            <textarea id="admin_emails" name="admin_emails" rows="5" class="large-text"><?php 
                                $emails = $settings['admin_emails'] ?? [];
                                echo esc_textarea(is_array($emails) ? implode("\n", $emails) : ''); 
                            ?></textarea>
                            <p class="description">Chat summaries will be sent to these emails automatically.</p>
                        </td>
                    </tr>
                </table>
            </div>

<?php endif; ?>
        </div>

        <?php
        $nafcorp_hide_save_btn = false;
        ?>
        <?php if ( ! $nafcorp_hide_save_btn ) : ?>
        <p class="submit" style="position: sticky; bottom: 20px; background: rgba(255,255,255,0.9); padding: 10px; border-top: 1px solid #ddd; z-index: 99;">
            <input type="submit" class="button button-primary button-large" value="💾 Save All Changes">
        </p>
        <?php endif; ?>
    </form>
    <?php if (!empty($is_settings_page) && $is_settings_page) : ?>
        </div><!-- /.nafcorp-settings-content -->
    </div><!-- /.nafcorp-settings-layout -->
    <?php endif; ?>
</div>

<?php
}
}