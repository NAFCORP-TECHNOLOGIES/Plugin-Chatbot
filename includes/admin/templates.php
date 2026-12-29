<?php
/**
 * Templates: several saved chatbots on one site, one of them live.
 *
 * The live chatbot always reads the `nafcorp_ai_intake_settings` option, so
 * nothing on the front end changes. A template keeps only the chatbot's own
 * fields (name, model, prompts, look, lead capture). API keys, knowledge,
 * rate limits, logs and email settings stay shared by the whole site.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_TEMPLATES_MAX' ) ) {
    define( 'NAFCORP_TEMPLATES_MAX', 20 );
}

/* ------------------------------------------------------------------ data */

if ( ! function_exists( 'nafcorp_template_keys' ) ) {
    /**
     * Settings that belong to one chatbot template.
     *
     * @return string[]
     */
    function nafcorp_template_keys() {
        return array(
            'ai_provider',
            'openai_model',
            'xai_model',
            'model',
            'temperature',
            'max_tokens',
            'voice',
            'tts_model',
            'enable_tts',
            'bot_name',
            'opening_message',
            'starters',
            'system_prompt',
            'guardrail_prompt',
            'enable_guardrails',
            'enable_moderation',
            'visitor_capture_enabled',
            'visitor_capture_mode',
            'visitor_capture_prompt',
            'primary_color',
            'position',
            'enable_file_search',
            'enable_code_interpreter',
            'openai_enable_file_search',
            'openai_enable_code_interpreter',
            'xai_enable_file_search',
            'xai_enable_code_interpreter',
            'openai_vector_store_id',
            'xai_collection_id',
            // AI Builder fields.
            'avatar_id',
            'page_greetings',
            'teaser_enabled',
            'teaser_text',
            'launcher_avatar',
            'widget_size',
            'widget_width',
            'widget_height',
            'answer_mode',
            'tone',
            'fallback_message',
            'business_profile',
            'lead_score_enabled',
            'person_enabled',
            'continue_channels',
            'chat_list_enabled',
            'person_offer_triggers',
            'person_offer_topics',
            'person_message',
            'person_label',
            'offline_messages_enabled',
            'action_ticket',
            'action_lookup',
            'offline_text',
            'live_chat_mode',
            'live_chat_days',
            'live_chat_start',
            'live_chat_end',
            'qualifying_questions',
            'skills',
            'install_mode',
            'install_paths',
            'memory_enabled',
            'memory_consent_mode',
            'memory_disclosure',
            'memory_retention_days',
            'memory_fact_types',
            'store_enabled',
            'store_add_to_cart',
            'store_show_out_of_stock',
            'store_offers',
            'csat_enabled',
            'csat_question',
            'csat_on_end',
            'csat_on_team_close',
            'csat_on_channels',
            'csat_on_email',
            'reply_feedback',
            'follow_ups',
            'streaming',
            'theme_mode',
            'appointments',
        );
    }
}

if ( ! function_exists( 'nafcorp_template_pick' ) ) {
    /**
     * Only the template fields of a settings array.
     */
    function nafcorp_template_pick( $settings ) {
        return array_intersect_key( is_array( $settings ) ? $settings : array(), array_flip( nafcorp_template_keys() ) );
    }
}

if ( ! function_exists( 'nafcorp_template_defaults' ) ) {
    /**
     * Starting values for a new, empty template.
     */
    function nafcorp_template_defaults() {
        return nafcorp_builder_defaults() + array(
            'ai_provider'             => 'openai',
            'openai_model'            => '',
            'xai_model'               => '',
            'model'                   => '',
            'temperature'             => 0.7,
            'max_tokens'              => 500,
            'voice'                   => 'alloy',
            'enable_tts'              => false,
            'bot_name'                => __( 'AI Assistant', 'plug-chatbot' ),
            'opening_message'         => __( 'Hello! How can I help you today?', 'plug-chatbot' ),
            'starters'                => array(),
            'system_prompt'           => 'You are a helpful and professional AI business assistant. Your goal is to assist users efficiently based on the specific business context provided in these settings. Always be polite, concise, and solution-oriented.',
            'guardrail_prompt'        => '',
            'enable_guardrails'       => false,
            'enable_moderation'       => false,
            'visitor_capture_enabled' => false,
            'visitor_capture_mode'    => 'chat',
            'visitor_capture_prompt'  => '',
            'primary_color'           => '#1DFF85',
            'position'                => 'right',
        );
    }
}

if ( ! function_exists( 'nafcorp_live_settings_raw' ) ) {
    /**
     * The live settings, without the "editing a template" view.
     */
    function nafcorp_live_settings_raw() {
        remove_filter( 'option_nafcorp_ai_intake_settings', 'nafcorp_template_filter_settings' );
        $live = get_option( 'nafcorp_ai_intake_settings', array() );
        add_filter( 'option_nafcorp_ai_intake_settings', 'nafcorp_template_filter_settings' );
        return is_array( $live ) ? $live : array();
    }
}

if ( ! function_exists( 'nafcorp_templates' ) ) {
    /**
     * All templates, id => template. The first call makes one from the
     * current settings, so existing sites keep their chatbot as it is.
     *
     * @return array<string, array>
     */
    function nafcorp_templates() {
        $list = get_option( 'nafcorp_templates', array() );
        $list = is_array( $list ) ? $list : array();

        if ( ! $list ) {
            $live = nafcorp_live_settings_raw();
            $id   = nafcorp_template_new_id();
            $now  = gmdate( 'Y-m-d H:i:s' );
            $name = isset( $live['bot_name'] ) && '' !== trim( (string) $live['bot_name'] ) ? (string) $live['bot_name'] : __( 'Main chatbot', 'plug-chatbot' );

            $list[ $id ] = array(
                'name'     => $name,
                'settings' => nafcorp_template_pick( $live ),
                'created'  => $now,
                'updated'  => $now,
                'deleted'  => '',
            );
            update_option( 'nafcorp_templates', $list, false );
            update_option( 'nafcorp_active_template', $id, false );
        }

        // Deleted templates are kept for 30 days, then removed.
        $cutoff  = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
        $changed = false;
        foreach ( $list as $id => $template ) {
            if ( ! empty( $template['deleted'] ) && $template['deleted'] < $cutoff ) {
                unset( $list[ $id ] );
                $changed = true;
            }
        }
        if ( $changed ) {
            update_option( 'nafcorp_templates', $list, false );
        }

        return $list;
    }
}

if ( ! function_exists( 'nafcorp_template_new_id' ) ) {
    function nafcorp_template_new_id() {
        return 'tpl_' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 );
    }
}

if ( ! function_exists( 'nafcorp_template_active_id' ) ) {
    function nafcorp_template_active_id() {
        $list = nafcorp_templates();
        $id   = (string) get_option( 'nafcorp_active_template', '' );
        if ( isset( $list[ $id ] ) && empty( $list[ $id ]['deleted'] ) ) {
            return $id;
        }
        // The active one went missing: use the first template that is not deleted.
        foreach ( $list as $key => $template ) {
            if ( empty( $template['deleted'] ) ) {
                update_option( 'nafcorp_active_template', $key, false );
                return $key;
            }
        }
        return '';
    }
}

if ( ! function_exists( 'nafcorp_template_get' ) ) {
    /**
     * One template that is not deleted, or null.
     */
    function nafcorp_template_get( $id ) {
        $list = nafcorp_templates();
        return isset( $list[ $id ] ) && empty( $list[ $id ]['deleted'] ) ? $list[ $id ] : null;
    }
}

if ( ! function_exists( 'nafcorp_template_editing_id' ) ) {
    /**
     * The template opened in Chatbot settings, when it is not the live one.
     *
     * @return string Template id, or '' when the live chatbot is being edited.
     */
    function nafcorp_template_editing_id() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- only picks which template to show; saving checks its own nonce.
        $id = isset( $_REQUEST['nafcorp_template'] ) ? sanitize_key( wp_unslash( $_REQUEST['nafcorp_template'] ) ) : '';
        if ( '' === $id || $id === nafcorp_template_active_id() || null === nafcorp_template_get( $id ) ) {
            return '';
        }
        return $id;
    }
}

if ( ! function_exists( 'nafcorp_template_filter_settings' ) ) {
    /**
     * While a saved template is open in Chatbot settings, the form shows and
     * saves that template instead of the live chatbot.
     */
    function nafcorp_template_filter_settings( $value ) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- read-only checks of which screen is open.
        $page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        $action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
        $form   = isset( $_POST['settings_context'] ) ? sanitize_key( wp_unslash( $_POST['settings_context'] ) ) : '';
        // phpcs:enable
        $saving = ( 'nafcorp_save_settings' === $action && 'settings' === $form ) || 'nafcorp_builder_save' === $action;
        if ( 'nafcorp-ai-intake-settings' !== $page && ! $saving ) {
            return $value;
        }
        $id = nafcorp_template_editing_id();
        if ( '' === $id ) {
            return $value;
        }
        $template = nafcorp_template_get( $id );
        return array_merge( is_array( $value ) ? $value : array(), nafcorp_template_defaults(), (array) $template['settings'] );
    }
}
add_filter( 'option_nafcorp_ai_intake_settings', 'nafcorp_template_filter_settings' );

if ( ! function_exists( 'nafcorp_template_store_settings' ) ) {
    /**
     * Save the Chatbot settings form. Template fields go to the template being
     * edited; shared fields (rate limits and so on) always go to the site.
     *
     * @param array $settings Sanitized settings from the form.
     * @return string Template id that was edited, or '' for the live chatbot.
     */
    function nafcorp_template_store_settings( $settings ) {
        $id = nafcorp_template_editing_id();
        if ( '' === $id ) {
            update_option( 'nafcorp_ai_intake_settings', $settings );
            return '';
        }

        $keys = array_flip( nafcorp_template_keys() );
        $live = nafcorp_live_settings_raw();
        update_option( 'nafcorp_ai_intake_settings', array_merge( $live, array_diff_key( $settings, $keys ) ) );

        $list                     = nafcorp_templates();
        $list[ $id ]['settings']  = nafcorp_template_pick( $settings );
        $list[ $id ]['updated']   = gmdate( 'Y-m-d H:i:s' );
        update_option( 'nafcorp_templates', $list, false );
        return $id;
    }
}

if ( ! function_exists( 'nafcorp_template_sync_active' ) ) {
    /**
     * Whenever the live settings change, keep the active template's copy the same.
     */
    function nafcorp_template_sync_active( $old_value, $value ) {
        $list = get_option( 'nafcorp_templates', array() );
        $id   = (string) get_option( 'nafcorp_active_template', '' );
        if ( ! is_array( $list ) || ! isset( $list[ $id ] ) ) {
            return;
        }
        $picked = nafcorp_template_pick( $value );
        if ( nafcorp_template_pick( $old_value ) === $picked && $list[ $id ]['settings'] === $picked ) {
            return;
        }
        $list[ $id ]['settings'] = $picked;
        $list[ $id ]['updated']  = gmdate( 'Y-m-d H:i:s' );
        update_option( 'nafcorp_templates', $list, false );
    }
}
add_action( 'update_option_nafcorp_ai_intake_settings', 'nafcorp_template_sync_active', 10, 2 );

if ( ! function_exists( 'nafcorp_template_activate' ) ) {
    /**
     * Make a template live.
     */
    function nafcorp_template_activate( $id ) {
        $template = nafcorp_template_get( $id );
        if ( null === $template ) {
            return false;
        }
        $live = nafcorp_live_settings_raw();
        $next = array_merge( $live, nafcorp_template_defaults(), (array) $template['settings'] );
        update_option( 'nafcorp_active_template', $id, false );
        update_option( 'nafcorp_ai_intake_settings', $next );
        return true;
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_template_redirect' ) ) {
    function nafcorp_template_redirect( $notice, $args = array() ) {
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-templates', array_merge( $args, array( 'nafcorp_notice' => $notice ) ) ) );
        exit;
    }
}

if ( ! function_exists( 'nafcorp_template_post_id' ) ) {
    function nafcorp_template_post_id() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers check the nonce first.
        return isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
    }
}

if ( ! function_exists( 'nafcorp_app_handle_template_create' ) ) {
    function nafcorp_app_handle_template_create() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_template_create' );
        $list   = nafcorp_templates();
        $active = array_filter(
            $list,
            static function ( $t ) {
                return empty( $t['deleted'] );
            }
        );
        if ( count( $active ) >= NAFCORP_TEMPLATES_MAX ) {
            nafcorp_template_redirect( 'too_many' );
        }

        $name  = isset( $_POST['name'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 80 ) : '';
        $start = isset( $_POST['start'] ) ? sanitize_key( wp_unslash( $_POST['start'] ) ) : 'blank';
        if ( '' === $name ) {
            nafcorp_template_redirect( 'name_missing' );
        }

        $source = nafcorp_template_get( $start );
        if ( null !== $source ) {
            $settings = (array) $source['settings'];
        } else {
            $settings = nafcorp_template_defaults();
        }
        $settings['bot_name'] = $name;

        $id          = nafcorp_template_new_id();
        $now         = gmdate( 'Y-m-d H:i:s' );
        $list[ $id ] = array(
            'name'     => $name,
            'settings' => nafcorp_template_pick( $settings ),
            'created'  => $now,
            'updated'  => $now,
            'deleted'  => '',
        );
        update_option( 'nafcorp_templates', $list, false );
        nafcorp_template_redirect( 'created', array( 'highlight' => $id ) );
    }
}
add_action( 'admin_post_nafcorp_template_create', 'nafcorp_app_handle_template_create' );

if ( ! function_exists( 'nafcorp_app_handle_template_activate' ) ) {
    function nafcorp_app_handle_template_activate() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_template_activate' );
        nafcorp_template_redirect( nafcorp_template_activate( nafcorp_template_post_id() ) ? 'activated' : 'error' );
    }
}
add_action( 'admin_post_nafcorp_template_activate', 'nafcorp_app_handle_template_activate' );

if ( ! function_exists( 'nafcorp_app_handle_template_rename' ) ) {
    function nafcorp_app_handle_template_rename() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_template_rename' );
        $id   = nafcorp_template_post_id();
        $name = isset( $_POST['name'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 80 ) : '';
        $list = nafcorp_templates();
        if ( '' === $name || null === nafcorp_template_get( $id ) ) {
            nafcorp_template_redirect( 'error' );
        }
        $list[ $id ]['name']    = $name;
        $list[ $id ]['updated'] = gmdate( 'Y-m-d H:i:s' );
        update_option( 'nafcorp_templates', $list, false );
        nafcorp_template_redirect( 'renamed', array( 'highlight' => $id ) );
    }
}
add_action( 'admin_post_nafcorp_template_rename', 'nafcorp_app_handle_template_rename' );

if ( ! function_exists( 'nafcorp_app_handle_template_delete' ) ) {
    function nafcorp_app_handle_template_delete() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_template_delete' );
        $id = nafcorp_template_post_id();
        if ( $id === nafcorp_template_active_id() ) {
            nafcorp_template_redirect( 'active_delete' );
        }
        $list = nafcorp_templates();
        if ( null === nafcorp_template_get( $id ) ) {
            nafcorp_template_redirect( 'error' );
        }
        $list[ $id ]['deleted'] = gmdate( 'Y-m-d H:i:s' );
        update_option( 'nafcorp_templates', $list, false );
        nafcorp_template_redirect( 'deleted' );
    }
}
add_action( 'admin_post_nafcorp_template_delete', 'nafcorp_app_handle_template_delete' );

if ( ! function_exists( 'nafcorp_app_handle_template_restore' ) ) {
    function nafcorp_app_handle_template_restore() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_template_restore' );
        $id   = nafcorp_template_post_id();
        $list = nafcorp_templates();
        if ( ! isset( $list[ $id ] ) || empty( $list[ $id ]['deleted'] ) ) {
            nafcorp_template_redirect( 'error' );
        }
        $list[ $id ]['deleted'] = '';
        update_option( 'nafcorp_templates', $list, false );
        nafcorp_template_redirect( 'restored', array( 'highlight' => $id ) );
    }
}
add_action( 'admin_post_nafcorp_template_restore', 'nafcorp_app_handle_template_restore' );

if ( ! function_exists( 'nafcorp_app_handle_template_purge' ) ) {
    function nafcorp_app_handle_template_purge() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_template_purge' );
        $id   = nafcorp_template_post_id();
        $list = nafcorp_templates();
        if ( ! isset( $list[ $id ] ) || empty( $list[ $id ]['deleted'] ) ) {
            nafcorp_template_redirect( 'error' );
        }
        unset( $list[ $id ] );
        update_option( 'nafcorp_templates', $list, false );
        nafcorp_template_redirect( 'purged' );
    }
}
add_action( 'admin_post_nafcorp_template_purge', 'nafcorp_app_handle_template_purge' );

/* ------------------------------------------------------------------ page */

if ( ! function_exists( 'nafcorp_template_button' ) ) {
    /**
     * A one-button form that posts to an admin-post action.
     */
    function nafcorp_template_button( $action, $id, $label, $class = '', $confirm = '' ) {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php if ( $confirm ) : ?> data-confirm="<?php echo esc_attr( $confirm ); ?>"<?php endif; ?>>
            <input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
            <input type="hidden" name="template" value="<?php echo esc_attr( $id ); ?>">
            <?php wp_nonce_field( $action ); ?>
            <button type="submit" class="nafcorp-ui-btn <?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
        </form>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_template_model_label' ) ) {
    function nafcorp_template_model_label( $settings ) {
        $provider = isset( $settings['ai_provider'] ) && 'xai' === $settings['ai_provider'] ? 'xai' : 'openai';
        $model    = 'xai' === $provider ? (string) ( $settings['xai_model'] ?? '' ) : (string) ( $settings['openai_model'] ?? '' );
        $service  = 'xai' === $provider ? 'xAI' : 'OpenAI';
        return '' === $model ? sprintf( /* translators: %s: AI service name. */ __( '%s · not chosen', 'plug-chatbot' ), $service ) : $service . ' · ' . $model;
    }
}

if ( ! function_exists( 'nafcorp_app_render_templates' ) ) {
    function nafcorp_app_render_templates() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $list      = nafcorp_templates();
        $active_id = nafcorp_template_active_id();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
        $highlight = isset( $_GET['highlight'] ) ? sanitize_key( wp_unslash( $_GET['highlight'] ) ) : '';

        $live    = array();
        $deleted = array();
        foreach ( $list as $id => $template ) {
            if ( empty( $template['deleted'] ) ) {
                $live[ $id ] = $template;
            } else {
                $deleted[ $id ] = $template;
            }
        }
        // Active first, then newest.
        uksort(
            $live,
            static function ( $a, $b ) use ( $live, $active_id ) {
                if ( $a === $active_id ) {
                    return -1;
                }
                if ( $b === $active_id ) {
                    return 1;
                }
                return strcmp( $live[ $b ]['created'], $live[ $a ]['created'] );
            }
        );

        nafcorp_app_open_page(
            'nafcorp-ai-intake-templates',
            array(
                'created'       => array( 'success', __( 'Template created. Edit it, then set it as active when it is ready.', 'plug-chatbot' ) ),
                'activated'     => array( 'success', __( 'Template is now live on your site.', 'plug-chatbot' ) ),
                'renamed'       => array( 'success', __( 'Template renamed.', 'plug-chatbot' ) ),
                'deleted'       => array( 'success', __( 'Template moved to Recently deleted. You can restore it for 30 days.', 'plug-chatbot' ) ),
                'restored'      => array( 'success', __( 'Template restored.', 'plug-chatbot' ) ),
                'purged'        => array( 'success', __( 'Template deleted for good.', 'plug-chatbot' ) ),
                'name_missing'  => array( 'error', __( 'Give the template a name.', 'plug-chatbot' ) ),
                'too_many'      => array( 'error', __( 'You have reached the most templates allowed. Delete one first.', 'plug-chatbot' ) ),
                'active_delete' => array( 'error', __( 'The live template cannot be deleted. Set another template as active first.', 'plug-chatbot' ) ),
            )
        );
        ?>
        <p class="nafcorp-ui-subtitle"><?php esc_html_e( 'Save different chatbots and switch which one is live on your site. API keys, knowledge, limits and email settings are shared by all templates.', 'plug-chatbot' ); ?></p>

        <div class="nafcorp-ui-templates">
            <section class="nafcorp-ui-card nafcorp-ui-template-new">
                <span class="nafcorp-ui-template-plus" aria-hidden="true">+</span>
                <h2><?php esc_html_e( 'Build another template', 'plug-chatbot' ); ?></h2>
                <p><?php esc_html_e( 'A separate chatbot with its own name, model, instructions and look. It stays saved until you set it as active.', 'plug-chatbot' ); ?></p>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-ui-template-form">
                    <input type="hidden" name="action" value="nafcorp_template_create">
                    <?php wp_nonce_field( 'nafcorp_template_create' ); ?>
                    <label for="nafcorp-template-name"><?php esc_html_e( 'Template name', 'plug-chatbot' ); ?></label>
                    <input type="text" id="nafcorp-template-name" name="name" maxlength="80" required placeholder="<?php esc_attr_e( 'For example: Sales assistant', 'plug-chatbot' ); ?>">
                    <label for="nafcorp-template-start"><?php esc_html_e( 'Start from', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-template-start" name="start">
                        <option value="blank"><?php esc_html_e( 'A fresh chatbot', 'plug-chatbot' ); ?></option>
                        <?php foreach ( $live as $id => $template ) : ?>
                            <option value="<?php echo esc_attr( $id ); ?>">
                                <?php
                                /* translators: %s: template name. */
                                echo esc_html( sprintf( __( 'A copy of “%s”', 'plug-chatbot' ), $template['name'] ) );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary">+ <?php esc_html_e( 'Build template', 'plug-chatbot' ); ?></button>
                </form>
            </section>

            <?php foreach ( $live as $id => $template ) : ?>
                <?php
                $s         = array_merge( nafcorp_template_defaults(), (array) $template['settings'] );
                $is_active = $id === $active_id;
                $edit_url  = $is_active ? nafcorp_app_url( 'nafcorp-ai-intake-settings' ) : nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'nafcorp_template' => $id ) );
                $know_url  = $is_active ? nafcorp_app_knowledge_url() : nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'nafcorp_template' => $id, 'step' => 'knowledge' ) );
                ?>
                <section class="nafcorp-ui-card nafcorp-ui-template<?php echo $is_active ? ' is-active' : ''; ?><?php echo $highlight === $id ? ' is-highlight' : ''; ?>" id="<?php echo esc_attr( $id ); ?>">
                    <div class="nafcorp-ui-template-head">
                        <span class="nafcorp-ui-template-swatch" style="background: <?php echo esc_attr( sanitize_hex_color( $s['primary_color'] ) ? $s['primary_color'] : '#1DFF85' ); ?>" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( 'messageCircle', 18 ), nafcorp_kses_ui_allowed() ); ?></span>
                        <div>
                            <h2><?php echo esc_html( $template['name'] ); ?></h2>
                            <code><?php echo esc_html( $id ); ?></code>
                        </div>
                        <?php if ( $is_active ) : ?>
                            <span class="nafcorp-ui-pill is-live"><?php esc_html_e( 'Active', 'plug-chatbot' ); ?></span>
                        <?php else : ?>
                            <span class="nafcorp-ui-pill"><?php esc_html_e( 'Saved', 'plug-chatbot' ); ?></span>
                        <?php endif; ?>
                    </div>

                    <dl class="nafcorp-ui-template-facts">
                        <div><dt><?php esc_html_e( 'Bot', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( $s['bot_name'] ); ?></dd></div>
                        <div><dt><?php esc_html_e( 'Model', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( nafcorp_template_model_label( $s ) ); ?></dd></div>
                        <div><dt><?php esc_html_e( 'Last edited', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( nafcorp_app_ago( $template['updated'] ) ); ?></dd></div>
                    </dl>

                    <details class="nafcorp-ui-template-details">
                        <summary><?php esc_html_e( 'View template details', 'plug-chatbot' ); ?></summary>
                        <dl>
                            <dt><?php esc_html_e( 'Opening message', 'plug-chatbot' ); ?></dt>
                            <dd><?php echo '' === trim( (string) $s['opening_message'] ) ? '&mdash;' : esc_html( $s['opening_message'] ); ?></dd>
                            <dt><?php esc_html_e( 'Starter questions', 'plug-chatbot' ); ?></dt>
                            <dd><?php echo $s['starters'] ? esc_html( implode( ' · ', (array) $s['starters'] ) ) : '&mdash;'; ?></dd>
                            <dt><?php esc_html_e( 'Instructions', 'plug-chatbot' ); ?></dt>
                            <dd><?php echo esc_html( nafcorp_truncate_text( (string) $s['system_prompt'], 220 ) ); ?></dd>
                            <dt><?php esc_html_e( 'Look', 'plug-chatbot' ); ?></dt>
                            <dd>
                                <span class="nafcorp-ui-template-dot" style="background: <?php echo esc_attr( sanitize_hex_color( $s['primary_color'] ) ? $s['primary_color'] : '#1DFF85' ); ?>"></span>
                                <?php
                                $positions = array(
                                    'right'     => __( 'bottom right', 'plug-chatbot' ),
                                    'left'      => __( 'bottom left', 'plug-chatbot' ),
                                    'top_right' => __( 'top right', 'plug-chatbot' ),
                                    'top_left'  => __( 'top left', 'plug-chatbot' ),
                                );
                                echo esc_html( strtoupper( (string) $s['primary_color'] ) . ' · ' . ( $positions[ $s['position'] ] ?? $s['position'] ) );
                                ?>
                            </dd>
                            <dt><?php esc_html_e( 'Visitor details', 'plug-chatbot' ); ?></dt>
                            <dd><?php echo esc_html( empty( $s['visitor_capture_enabled'] ) ? __( 'Not asked', 'plug-chatbot' ) : ( 'form' === $s['visitor_capture_mode'] ? __( 'Asked with a form', 'plug-chatbot' ) : __( 'Asked in the chat', 'plug-chatbot' ) ) ); ?></dd>
                            <dt><?php esc_html_e( 'Safety', 'plug-chatbot' ); ?></dt>
                            <dd><?php echo esc_html( ( empty( $s['enable_guardrails'] ) ? __( 'Guardrails off', 'plug-chatbot' ) : __( 'Guardrails on', 'plug-chatbot' ) ) . ' · ' . ( empty( $s['enable_moderation'] ) ? __( 'moderation off', 'plug-chatbot' ) : __( 'moderation on', 'plug-chatbot' ) ) ); ?></dd>
                            <dt><?php esc_html_e( 'Voice replies', 'plug-chatbot' ); ?></dt>
                            <dd><?php echo esc_html( empty( $s['enable_tts'] ) ? __( 'Off', 'plug-chatbot' ) : ucfirst( (string) $s['voice'] ) ); ?></dd>
                        </dl>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-ui-template-rename">
                            <input type="hidden" name="action" value="nafcorp_template_rename">
                            <input type="hidden" name="template" value="<?php echo esc_attr( $id ); ?>">
                            <?php wp_nonce_field( 'nafcorp_template_rename' ); ?>
                            <label for="nafcorp-rename-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Template name', 'plug-chatbot' ); ?></label>
                            <input type="text" id="nafcorp-rename-<?php echo esc_attr( $id ); ?>" name="name" maxlength="80" required value="<?php echo esc_attr( $template['name'] ); ?>">
                            <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Rename', 'plug-chatbot' ); ?></button>
                        </form>
                    </details>

                    <div class="nafcorp-ui-template-actions">
                        <?php if ( ! $is_active ) : ?>
                            <?php
                            /* translators: %s: template name. */
                            nafcorp_template_button( 'nafcorp_template_activate', $id, __( 'Set as active', 'plug-chatbot' ), 'nafcorp-ui-btn-primary', sprintf( __( 'Make “%s” the live chatbot on your site?', 'plug-chatbot' ), $template['name'] ) );
                            ?>
                        <?php endif; ?>
                        <a class="nafcorp-ui-btn<?php echo $is_active ? ' nafcorp-ui-btn-primary' : ''; ?>" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'plug-chatbot' ); ?></a>
                        <a class="nafcorp-ui-btn" href="<?php echo esc_url( $know_url ); ?>"><?php esc_html_e( 'Knowledge', 'plug-chatbot' ); ?></a>
                        <?php if ( ! $is_active ) : ?>
                            <?php
                            /* translators: %s: template name. */
                            nafcorp_template_button( 'nafcorp_template_delete', $id, __( 'Delete', 'plug-chatbot' ), 'is-danger', sprintf( __( 'Delete “%s”? You can restore it for 30 days.', 'plug-chatbot' ), $template['name'] ) );
                            ?>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>

        <?php if ( $deleted ) : ?>
            <section class="nafcorp-ui-card nafcorp-ui-gap">
                <?php nafcorp_app_card_head( 'trash', __( 'Recently deleted', 'plug-chatbot' ), __( 'Deleted templates are kept for 30 days.', 'plug-chatbot' ), '', '', 'pink' ); ?>
                <ul class="nafcorp-ui-list">
                    <?php foreach ( $deleted as $id => $template ) : ?>
                        <li>
                            <div>
                                <strong><?php echo esc_html( $template['name'] ); ?></strong>
                                <span>
                                    <?php
                                    /* translators: %s: how long ago. */
                                    echo esc_html( sprintf( __( 'Deleted %s', 'plug-chatbot' ), nafcorp_app_ago( $template['deleted'] ) ) );
                                    ?>
                                </span>
                            </div>
                            <span class="nafcorp-ui-list-actions">
                                <?php nafcorp_template_button( 'nafcorp_template_restore', $id, __( 'Restore', 'plug-chatbot' ) ); ?>
                                <?php
                                /* translators: %s: template name. */
                                nafcorp_template_button( 'nafcorp_template_purge', $id, __( 'Delete for good', 'plug-chatbot' ), 'is-danger', sprintf( __( 'Delete “%s” for good? This cannot be undone.', 'plug-chatbot' ), $template['name'] ) );
                                ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <?php
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_template_settings_notice' ) ) {
    /**
     * Line above the Chatbot settings that says which template is open.
     */
    function nafcorp_template_settings_notice() {
        $editing = nafcorp_template_editing_id();
        $id      = '' !== $editing ? $editing : nafcorp_template_active_id();
        $tpl     = nafcorp_template_get( $id );
        if ( null === $tpl ) {
            return;
        }
        ?>
        <div class="nafcorp-ui-template-bar<?php echo '' !== $editing ? ' is-draft' : ''; ?>">
            <span>
                <?php if ( '' !== $editing ) : ?>
                    <?php
                    /* translators: %s: template name. */
                    echo wp_kses( sprintf( __( 'Editing template <strong>%s</strong>. It is saved but not live on your site.', 'plug-chatbot' ), esc_html( $tpl['name'] ) ), array( 'strong' => array() ) );
                    ?>
                <?php else : ?>
                    <?php
                    /* translators: %s: template name. */
                    echo wp_kses( sprintf( __( 'Editing <strong>%s</strong>, the live template.', 'plug-chatbot' ), esc_html( $tpl['name'] ) ), array( 'strong' => array() ) );
                    ?>
                <?php endif; ?>
            </span>
            <span class="nafcorp-ui-template-bar-actions">
                <?php if ( '' !== $editing ) : ?>
                    <?php nafcorp_template_button( 'nafcorp_template_activate', $editing, __( 'Set as active', 'plug-chatbot' ), 'nafcorp-ui-btn-primary' ); ?>
                <?php endif; ?>
                <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-templates' ) ); ?>"><?php esc_html_e( 'All templates', 'plug-chatbot' ); ?></a>
            </span>
        </div>
        <?php
    }
}
