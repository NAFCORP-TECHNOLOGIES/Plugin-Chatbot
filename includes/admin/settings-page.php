<?php
/**
 * Plug ChatBot admin pages.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_admin_info_tip' ) ) {
    /**
     * Render an accessible information tooltip.
     *
     * @param string $text Tooltip text.
     * @param string $id   Optional tooltip id.
     * @return void
     */
    function nafcorp_admin_info_tip( $text, $id = '' ) {
        $text = sanitize_text_field( wp_strip_all_tags( (string) $text ) );
        $id   = sanitize_html_class( (string) $id );

        if ( '' === $text ) {
            return;
        }
        ?>
        <span class="nafcorp-info-tip">
            <button type="button" class="nafcorp-info-button" aria-label="<?php echo esc_attr( $text ); ?>"<?php echo '' !== $id ? ' aria-describedby="' . esc_attr( $id ) . '"' : ''; ?>>i</button>
            <span class="nafcorp-info-tooltip"<?php echo '' !== $id ? ' id="' . esc_attr( $id ) . '"' : ''; ?> role="tooltip"><?php echo esc_html( $text ); ?></span>
        </span>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_admin_field_label' ) ) {
    /**
     * Render a consistently aligned field label.
     *
     * @param string $for  Field id.
     * @param string $text Label text.
     * @param string $help Help text.
     * @return void
     */
    function nafcorp_admin_field_label( $for, $text, $help = '' ) {
        ?>
        <span class="nafcorp-field-label-row">
            <label for="<?php echo esc_attr( $for ); ?>"><?php echo esc_html( $text ); ?></label>
            <?php if ( '' !== $help ) : ?>
                <?php nafcorp_admin_info_tip( $help ); ?>
            <?php endif; ?>
        </span>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_admin_status_badge' ) ) {
    /**
     * Render a status badge.
     *
     * @param string $text Status text.
     * @param string $tone Badge tone.
     * @return void
     */
    function nafcorp_admin_status_badge( $text, $tone = 'neutral' ) {
        $allowed = array( 'success', 'warning', 'neutral', 'info' );
        $tone    = in_array( $tone, $allowed, true ) ? $tone : 'neutral';
        printf(
            '<span class="nafcorp-status-badge is-%1$s">%2$s</span>',
            esc_attr( $tone ),
            esc_html( $text )
        );
    }
}

if ( ! function_exists( 'nafcorp_admin_get_current_page' ) ) {
    /**
     * Return the current Plug ChatBot admin page.
     *
     * @return string
     */
    function nafcorp_admin_get_current_page() {
        $allowed = array(
            'nafcorp-ai-intake-dashboard',
            'nafcorp-ai-intake-settings',
            'nafcorp-ai-intake-chatlogs',
            'nafcorp-ai-intake-knowledge',
            'nafcorp-ai-intake-email',
        );
        $raw     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.

        return in_array( $raw, $allowed, true ) ? $raw : 'nafcorp-ai-intake-settings';
    }
}

if ( ! function_exists( 'nafcorp_admin_page_header' ) ) {
    /**
     * Render the shared admin page header.
     *
     * @param string $eyebrow Small heading.
     * @param string $title   Main heading.
     * @param string $copy    Supporting copy.
     * @return void
     */
    function nafcorp_admin_page_header( $eyebrow, $title, $copy ) {
        ?>
        <header class="nafcorp-page-header">
            <div>
                <p class="nafcorp-page-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
                <h1><?php echo esc_html( $title ); ?></h1>
                <p class="nafcorp-page-description"><?php echo esc_html( $copy ); ?></p>
            </div>
            <div class="nafcorp-page-actions">
                <a
                    class="nafcorp-support-link"
                    href="https://pluginchatbot.com/"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                    <?php esc_html_e( 'Visit website', 'plug-chatbot' ); ?>
                </a>

                <a
                    class="nafcorp-support-link"
                    href="mailto:support@nafcorp.com.au"
                >
                    <span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
                    <?php esc_html_e( 'Get support', 'plug-chatbot' ); ?>
                </a>
            </div>
        </header>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_admin_render_provider_card' ) ) {
    /**
     * Render one AI provider connection card.
     *
     * @param string $provider Provider key.
     * @param array  $settings Plugin settings.
     * @return void
     */
    function nafcorp_admin_render_provider_card( $provider, $settings ) {
        $is_xai       = 'xai' === $provider;
        $label        = $is_xai ? 'Grok' : 'OpenAI';
        $selected     = nafcorp_get_ai_provider( $settings ) === $provider;
        $configured   = nafcorp_is_provider_configured( $provider, $settings );
        $api_key      = $is_xai ? nafcorp_get_xai_api_key_plain() : nafcorp_get_own_openai_api_key();
        $model        = nafcorp_get_provider_model( $provider, $settings );
        $model_name   = $is_xai ? 'xai_model' : 'openai_model';
        $model_id     = 'nafcorp-' . $provider . '-model';
        $key_name     = $is_xai ? 'xai_api_key' : 'openai_api_key';
        $key_id       = 'nafcorp-' . $provider . '-key';
        $remove_name  = $is_xai ? 'remove_xai_api_key' : 'remove_openai_api_key';
        $models       = $is_xai ? nafcorp_get_xai_models_cached( $api_key ) : nafcorp_get_openai_models_cached( $api_key );
        $model_error  = $is_xai ? nafcorp_get_xai_models_last_error( $api_key ) : nafcorp_get_openai_models_last_error( $api_key );
        $description  = $is_xai
            ? __( 'Use Grok to answer customer questions and work with the business information you choose to share.', 'plug-chatbot' )
            : __( 'Use OpenAI for customer replies, uploaded business knowledge, extra content safety, and optional voice replies.', 'plug-chatbot' );
        $mark         = $is_xai ? 'zap' : 'sparkles';

        if ( '' !== $model && ! in_array( $model, $models, true ) ) {
            $models[] = $model;
        }
        ?>
        <article class="nafcorp-provider-card<?php echo $selected ? ' is-selected' : ''; ?>" data-provider-card="<?php echo esc_attr( $provider ); ?>">
            <div class="nafcorp-provider-card-head">
                <label class="nafcorp-provider-choice">
                    <input type="radio" name="ai_provider" value="<?php echo esc_attr( $provider ); ?>" <?php checked( $selected ); ?>>
                    <span class="nafcorp-provider-mark" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( $mark, 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                    <span>
                        <strong><?php echo esc_html( $label ); ?></strong>
                        <small><?php echo esc_html( $description ); ?></small>
                    </span>
                </label>
                <?php
                if ( $selected && $configured ) {
                    nafcorp_admin_status_badge( __( 'Active', 'plug-chatbot' ), 'success' );
                } elseif ( $configured ) {
                    nafcorp_admin_status_badge( __( 'Connected', 'plug-chatbot' ), 'success' );
                } elseif ( '' !== $api_key ) {
                    nafcorp_admin_status_badge( __( 'Choose a model', 'plug-chatbot' ), 'warning' );
                } else {
                    nafcorp_admin_status_badge( __( 'Not connected', 'plug-chatbot' ), 'neutral' );
                }
                ?>
            </div>

            <div class="nafcorp-provider-fields">
                <div class="nafcorp-field-group">
                    <?php
                    nafcorp_admin_field_label(
                        $key_id,
                        sprintf( /* translators: %s: provider name. */ __( '%s API key', 'plug-chatbot' ), $label ),
                        sprintf( /* translators: %s: provider name. */ __( 'This securely connects your website to your %s account. The saved key is never displayed back in the browser.', 'plug-chatbot' ), $label )
                    );
                    ?>
                    <div class="nafcorp-secret-field">
                        <input id="<?php echo esc_attr( $key_id ); ?>" name="<?php echo esc_attr( $key_name ); ?>" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== $api_key ? '••••••••••••••••••••••••••••••••••••••••••••••••••••••••••••••••' : __( 'Paste your API key', 'plug-chatbot' ) ); ?>">
                        <?php if ( '' !== $api_key ) : ?>
                            <span class="nafcorp-saved-indicator"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Key saved securely', 'plug-chatbot' ); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ( '' !== $api_key ) : ?>
                        <label class="nafcorp-remove-key">
                            <input type="checkbox" name="<?php echo esc_attr( $remove_name ); ?>" value="1">
                            <?php esc_html_e( 'Remove the saved key', 'plug-chatbot' ); ?>
                        </label>
                    <?php endif; ?>
                </div>

                <div class="nafcorp-field-group">
                    <?php
                    nafcorp_admin_field_label(
                        $model_id,
                        __( 'Reply model', 'plug-chatbot' ),
                        __( 'Choose the service that will prepare customer replies. A model must be selected before this connection can go live.', 'plug-chatbot' )
                    );
                    ?>
                    <select id="<?php echo esc_attr( $model_id ); ?>" name="<?php echo esc_attr( $model_name ); ?>">
                        <option value=""><?php esc_html_e( 'Choose a reply model', 'plug-chatbot' ); ?></option>
                        <?php foreach ( array_unique( $models ) as $available_model ) : ?>
                            <option value="<?php echo esc_attr( $available_model ); ?>" <?php selected( $model, $available_model ); ?>><?php echo esc_html( $available_model ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ( '' !== $model_error ) : ?>
                        <p class="nafcorp-field-message is-warning"><?php echo esc_html( $model_error ); ?></p>
                    <?php endif; ?>
                </div>

                <?php if ( $is_xai ) : ?>
                    <?php
                    $management_key = nafcorp_get_xai_management_api_key_plain();
                    ?>
                    <div class="nafcorp-field-group">
                        <?php
                        nafcorp_admin_field_label(
                            'nafcorp-xai-management-key',
                            __( 'xAI Management API Key', 'plug-chatbot' ),
                            __( 'Add this second key only when you want the chatbot to upload, organise, or remove business files in your Grok account.', 'plug-chatbot' )
                        );
                        ?>
                        <div class="nafcorp-secret-field">
                            <input id="nafcorp-xai-management-key" name="xai_management_api_key" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== $management_key ? '••••••••••••••••••••••••••••••••••••••••••••••••••••••••••••••••' : __( 'Paste the xAI Management API Key', 'plug-chatbot' ) ); ?>">
                            <?php if ( '' !== $management_key ) : ?>
                                <span class="nafcorp-saved-indicator"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'Key saved securely', 'plug-chatbot' ); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( '' !== $management_key ) : ?>
                            <label class="nafcorp-remove-key">
                                <input type="checkbox" name="remove_xai_management_api_key" value="1">
                                <?php esc_html_e( 'Remove the saved xAI Management API Key', 'plug-chatbot' ); ?>
                            </label>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="nafcorp-provider-links">
                <?php if ( $is_xai ) : ?>
                    <a href="https://console.x.ai/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create or manage a Grok key', 'plug-chatbot' ); ?></a>
                    <a href="https://docs.x.ai/docs/models" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review Grok models and pricing', 'plug-chatbot' ); ?></a>
                    <a href="https://x.ai/legal/privacy-policy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review data and privacy information', 'plug-chatbot' ); ?></a>
                <?php else : ?>
                    <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create or manage an OpenAI key', 'plug-chatbot' ); ?></a>
                    <a href="https://openai.com/api/pricing/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review OpenAI pricing', 'plug-chatbot' ); ?></a>
                    <a href="https://openai.com/policies/row-privacy-policy/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review data and privacy information', 'plug-chatbot' ); ?></a>
                <?php endif; ?>
            </div>
        </article>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_admin_render_settings_form' ) ) {
    /**
     * Render the main settings form.
     *
     * @param array  $settings   Plugin settings.
     * @param string $active_tab Active settings section.
     * @return void
     */
    function nafcorp_admin_render_settings_form( $settings, $active_tab ) {
        $allowed_tabs = array( 'general', 'persona', 'interface' );
        $active_tab   = in_array( $active_tab, $allowed_tabs, true ) ? $active_tab : 'general';
        $provider     = nafcorp_get_ai_provider( $settings );
        $color        = sanitize_hex_color( (string) ( $settings['primary_color'] ?? '#1DFF85' ) );
        $color        = $color ? $color : '#1DFF85';
        $position     = nafcorp_sanitize_allowed_key( (string) ( $settings['position'] ?? 'right' ), array( 'right', 'left', 'top_right', 'top_left' ), 'right' );
        $starters     = isset( $settings['starters'] ) && is_array( $settings['starters'] ) ? $settings['starters'] : array();
        $preview_voice_enabled = 'openai' === $provider && ! empty( $settings['enable_tts'] );
        $voices       = array(
            'alloy'   => __( 'Clear and balanced', 'plug-chatbot' ),
            'ash'     => __( 'Calm and professional', 'plug-chatbot' ),
            'ballad'  => __( 'Smooth and expressive', 'plug-chatbot' ),
            'coral'   => __( 'Warm and conversational', 'plug-chatbot' ),
            'echo'    => __( 'Confident and direct', 'plug-chatbot' ),
            'fable'   => __( 'Friendly and expressive', 'plug-chatbot' ),
            'nova'    => __( 'Bright and approachable', 'plug-chatbot' ),
            'onyx'    => __( 'Deep and steady', 'plug-chatbot' ),
            'sage'    => __( 'Measured and reassuring', 'plug-chatbot' ),
            'shimmer' => __( 'Light and polished', 'plug-chatbot' ),
            'verse'   => __( 'Natural and engaging', 'plug-chatbot' ),
            'marin'   => __( 'Polished and high quality', 'plug-chatbot' ),
            'cedar'   => __( 'Clear and high quality', 'plug-chatbot' ),
        );
        $voice        = nafcorp_sanitize_allowed_key( (string) ( $settings['voice'] ?? 'alloy' ), array_keys( $voices ), 'alloy' );
        ?>
        <?php nafcorp_admin_page_header( __( 'Business assistant settings', 'plug-chatbot' ), __( 'Shape every customer conversation', 'plug-chatbot' ), __( 'Connect your preferred AI service, define how the assistant should represent your business, and match the chat experience to your brand.', 'plug-chatbot' ) ); ?>

        <div class="nafcorp-settings-shell">
            <nav class="nafcorp-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'plug-chatbot' ); ?>">
                <button type="button" class="nafcorp-settings-nav-button<?php echo 'general' === $active_tab ? ' is-active' : ''; ?>" data-nafcorp-tab="general" aria-controls="nafcorp-panel-general">
                    <span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
                    <span><strong><?php esc_html_e( 'General & Keys', 'plug-chatbot' ); ?></strong><small><?php esc_html_e( 'Connect the service', 'plug-chatbot' ); ?></small></span>
                </button>
                <button type="button" class="nafcorp-settings-nav-button<?php echo 'persona' === $active_tab ? ' is-active' : ''; ?>" data-nafcorp-tab="persona" aria-controls="nafcorp-panel-persona">
                    <span class="dashicons dashicons-businessperson" aria-hidden="true"></span>
                    <span><strong><?php esc_html_e( 'Identity & Voice', 'plug-chatbot' ); ?></strong><small><?php esc_html_e( 'Control the conversation', 'plug-chatbot' ); ?></small></span>
                </button>
                <button type="button" class="nafcorp-settings-nav-button<?php echo 'interface' === $active_tab ? ' is-active' : ''; ?>" data-nafcorp-tab="interface" aria-controls="nafcorp-panel-interface">
                    <span class="dashicons dashicons-art" aria-hidden="true"></span>
                    <span><strong><?php esc_html_e( 'Interface Design', 'plug-chatbot' ); ?></strong><small><?php esc_html_e( 'Match your brand', 'plug-chatbot' ); ?></small></span>
                </button>
            </nav>

            <form class="nafcorp-settings-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" novalidate>
                <input type="hidden" name="action" value="nafcorp_save_settings">
                <input type="hidden" name="settings_context" value="settings">
                <?php if ( function_exists( 'nafcorp_template_editing_id' ) && '' !== nafcorp_template_editing_id() ) : ?>
                    <input type="hidden" name="nafcorp_template" value="<?php echo esc_attr( nafcorp_template_editing_id() ); ?>">
                <?php endif; ?>
                <input type="hidden" name="nafcorp_last_tab" id="nafcorp-last-tab" value="<?php echo esc_attr( $active_tab ); ?>">
                <?php wp_nonce_field( 'nafcorp_save_settings', 'nafcorp_settings_nonce' ); ?>

                <section id="nafcorp-panel-general" class="nafcorp-settings-panel<?php echo 'general' === $active_tab ? ' is-active' : ''; ?>" data-nafcorp-panel="general">
                    <div class="nafcorp-section-heading">
                        <div>
                            <p class="nafcorp-section-kicker"><?php esc_html_e( 'Step 1', 'plug-chatbot' ); ?></p>
                            <h2><?php esc_html_e( 'Choose how your assistant prepares replies', 'plug-chatbot' ); ?></h2>
                            <p><?php esc_html_e( 'Select one service for live customer conversations. You can save both connections and switch between them whenever your business needs change.', 'plug-chatbot' ); ?></p>
                        </div>
                    </div>
                    <div class="nafcorp-provider-grid">
                        <?php nafcorp_admin_render_provider_card( 'openai', $settings ); ?>
                        <?php nafcorp_admin_render_provider_card( 'xai', $settings ); ?>
                    </div>
                    <div class="nafcorp-callout is-info">
                        <span class="dashicons dashicons-shield" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Your keys stay private.', 'plug-chatbot' ); ?></strong><p><?php esc_html_e( 'Saved keys are encrypted before storage and are never printed back into this page. Replacing a key only happens when you enter a new one.', 'plug-chatbot' ); ?></p></div>
                    </div>
                </section>

                <section id="nafcorp-panel-persona" class="nafcorp-settings-panel<?php echo 'persona' === $active_tab ? ' is-active' : ''; ?>" data-nafcorp-panel="persona">
                    <div class="nafcorp-section-heading">
                        <div>
                            <p class="nafcorp-section-kicker"><?php esc_html_e( 'Step 2', 'plug-chatbot' ); ?></p>
                            <h2><?php esc_html_e( 'Make the assistant sound like your business', 'plug-chatbot' ); ?></h2>
                            <p><?php esc_html_e( 'Give customers a clear welcome, helpful shortcuts, and a consistent style that supports enquiries, quotes, sales, and service requests.', 'plug-chatbot' ); ?></p>
                        </div>
                    </div>

                    <div class="nafcorp-card-grid">
                        <article class="nafcorp-settings-card is-wide">
                            <div class="nafcorp-card-heading">
                                <span class="nafcorp-card-icon"><span class="dashicons dashicons-businessperson" aria-hidden="true"></span></span>
                                <div><h3><?php esc_html_e( 'AI Identity', 'plug-chatbot' ); ?></h3><p><?php esc_html_e( 'Set the name, welcome, and business context customers will experience.', 'plug-chatbot' ); ?></p></div>
                            </div>
                            <div class="nafcorp-field-grid two-columns">
                                <div class="nafcorp-field-group">
                                    <?php nafcorp_admin_field_label( 'nafcorp-bot-name', __( 'AI name', 'plug-chatbot' ), __( 'This name appears at the top of the chat window and helps the experience feel personal and trustworthy.', 'plug-chatbot' ) ); ?>
                                    <input id="nafcorp-bot-name" type="text" name="bot_name" maxlength="80" value="<?php echo esc_attr( (string) ( $settings['bot_name'] ?? 'AI Assistant' ) ); ?>">
                                </div>
                                <div class="nafcorp-field-group">
                                    <?php nafcorp_admin_field_label( 'nafcorp-opening-message', __( 'Welcome message', 'plug-chatbot' ), __( 'Use a short opening that tells visitors you are ready to help and encourages them to start a conversation.', 'plug-chatbot' ) ); ?>
                                    <textarea id="nafcorp-opening-message" name="opening_message" rows="3" maxlength="700"><?php echo esc_textarea( (string) ( $settings['opening_message'] ?? 'Hello! How can I help you today?' ) ); ?></textarea>
                                </div>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-system-prompt', __( 'What should your AI know about your business?', 'plug-chatbot' ), __( 'Describe your services, preferred tone, opening hours, pricing approach, customer promises, and anything the assistant should keep in mind when helping visitors.', 'plug-chatbot' ) ); ?>
                                <textarea id="nafcorp-system-prompt" name="system_prompt" rows="7" maxlength="8000"><?php echo esc_textarea( (string) ( $settings['system_prompt'] ?? '' ) ); ?></textarea>
                            </div>
                        </article>

                        <article class="nafcorp-settings-card is-wide">
                            <div class="nafcorp-card-heading">
                                <span class="nafcorp-card-icon"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span></span>
                                <div><h3><?php esc_html_e( 'Business Focus & Safety', 'plug-chatbot' ); ?></h3><p><?php esc_html_e( 'Keep conversations relevant, respectful, and aligned with the way your business wants to help customers.', 'plug-chatbot' ); ?></p></div>
                            </div>
                            <div class="nafcorp-setting-row">
                                <div>
                                    <div class="nafcorp-setting-title"><?php esc_html_e( 'Keep the AI focused on your business', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'When enabled, the assistant politely redirects attempts to reveal private instructions, ignore your rules, or move the conversation away from useful business support.', 'plug-chatbot' ) ); ?></div>
                                    <p><?php esc_html_e( 'Recommended for every public-facing chatbot.', 'plug-chatbot' ); ?></p>
                                </div>
                                <label class="nafcorp-switch"><input type="checkbox" name="enable_guardrails" value="1" <?php checked( ! empty( $settings['enable_guardrails'] ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-guardrail-prompt', __( 'Business and safety guidelines', 'plug-chatbot' ), __( 'Add simple rules such as topics to avoid, claims the AI must not make, or when a visitor should be referred to a staff member.', 'plug-chatbot' ) ); ?>
                                <textarea id="nafcorp-guardrail-prompt" name="guardrail_prompt" rows="5" maxlength="5000"><?php echo esc_textarea( (string) ( $settings['guardrail_prompt'] ?? '' ) ); ?></textarea>
                            </div>
                            <div class="nafcorp-setting-row nafcorp-openai-only" data-openai-only<?php echo 'openai' !== $provider ? ' hidden' : ''; ?>>
                                <div>
                                    <div class="nafcorp-setting-title"><?php esc_html_e( 'Extra content safety', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'OpenAI checks each visitor message for content that may be unsafe or inappropriate before the assistant replies. This adds another layer of protection beyond your business guidelines.', 'plug-chatbot' ) ); ?><?php nafcorp_admin_status_badge( __( 'OpenAI only', 'plug-chatbot' ), 'info' ); ?></div>
                                    <p><?php esc_html_e( 'Useful for sites that may receive high volumes of public or anonymous messages.', 'plug-chatbot' ); ?></p>
                                </div>
                                <label class="nafcorp-switch"><input type="checkbox" name="enable_moderation" value="1" <?php checked( ! empty( $settings['enable_moderation'] ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                            </div>
                        </article>

                        <article class="nafcorp-settings-card">
                            <div class="nafcorp-card-heading">
                                <span class="nafcorp-card-icon"><span class="dashicons dashicons-id" aria-hidden="true"></span></span>
                                <div><h3><?php esc_html_e( 'Visitor Follow-up', 'plug-chatbot' ); ?></h3><p><?php esc_html_e( 'Collect the details your team needs to continue promising conversations.', 'plug-chatbot' ); ?></p></div>
                            </div>
                            <div class="nafcorp-setting-row compact">
                                <div><div class="nafcorp-setting-title"><?php esc_html_e( 'Collect visitor details', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'Ask for a name and email so your team can follow up after the chat. A phone number can be provided but is optional.', 'plug-chatbot' ) ); ?></div></div>
                                <label class="nafcorp-switch"><input type="checkbox" name="visitor_capture_enabled" value="1" <?php checked( ! empty( $settings['visitor_capture_enabled'] ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-capture-mode', __( 'When to ask', 'plug-chatbot' ), __( 'Ask before the chat when every enquiry should include contact details, or ask during the conversation for a softer customer experience.', 'plug-chatbot' ) ); ?>
                                <select id="nafcorp-capture-mode" name="visitor_capture_mode">
                                    <option value="chat" <?php selected( (string) ( $settings['visitor_capture_mode'] ?? 'chat' ), 'chat' ); ?>><?php esc_html_e( 'Ask during the conversation', 'plug-chatbot' ); ?></option>
                                    <option value="form" <?php selected( (string) ( $settings['visitor_capture_mode'] ?? 'chat' ), 'form' ); ?>><?php esc_html_e( 'Ask before the chat begins', 'plug-chatbot' ); ?></option>
                                </select>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-capture-prompt', __( 'Message shown to visitors', 'plug-chatbot' ), __( 'Explain why you are asking and how the details will help your team respond.', 'plug-chatbot' ) ); ?>
                                <textarea id="nafcorp-capture-prompt" name="visitor_capture_prompt" rows="4" maxlength="500"><?php echo esc_textarea( (string) ( $settings['visitor_capture_prompt'] ?? 'Before we begin, please share your name and email. Your phone number is optional.' ) ); ?></textarea>
                            </div>
                        </article>

                        <article class="nafcorp-settings-card">
                            <div class="nafcorp-card-heading">
                                <span class="nafcorp-card-icon"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span></span>
                                <div><h3><?php esc_html_e( 'Conversation Shortcuts', 'plug-chatbot' ); ?></h3><p><?php esc_html_e( 'Show clickable questions that help visitors quickly reach your most valuable information.', 'plug-chatbot' ); ?></p></div>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-starters', __( 'Suggested questions', 'plug-chatbot' ), __( 'Add one question per line. Keep them short and focused on common sales, service, pricing, booking, or support enquiries.', 'plug-chatbot' ) ); ?>
                                <textarea id="nafcorp-starters" name="conversation_starters" rows="8" maxlength="2000" placeholder="<?php echo esc_attr__( "What services do you offer?\nCan I request a quote?\nHow can I contact your team?", 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( "\n", array_map( 'sanitize_text_field', $starters ) ) ); ?></textarea>
                            </div>
                        </article>

                        <article class="nafcorp-settings-card">
                            <div class="nafcorp-card-heading">
                                <span class="nafcorp-card-icon"><span class="dashicons dashicons-admin-customizer" aria-hidden="true"></span></span>
                                <div><h3><?php esc_html_e( 'Reply Style', 'plug-chatbot' ); ?></h3><p><?php esc_html_e( 'Balance consistency, flexibility, and protection from unusually high message activity.', 'plug-chatbot' ); ?></p></div>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-temperature', __( 'Response flexibility', 'plug-chatbot' ), __( 'Lower values keep replies more predictable. Higher values allow more variety. Balanced is the best starting point for most businesses.', 'plug-chatbot' ) ); ?>
                                <input id="nafcorp-temperature" type="range" name="temperature" min="0" max="1" step="0.1" value="<?php echo esc_attr( (string) ( $settings['temperature'] ?? 0.7 ) ); ?>">
                                <div class="nafcorp-range-labels"><span><?php esc_html_e( 'More consistent', 'plug-chatbot' ); ?></span><output id="nafcorp-temperature-output"><?php echo esc_html( number_format_i18n( (float) ( $settings['temperature'] ?? 0.7 ), 1 ) ); ?></output><span><?php esc_html_e( 'More flexible', 'plug-chatbot' ); ?></span></div>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-rate-limit', __( 'Messages allowed per minute', 'plug-chatbot' ), __( 'Limits unusually fast repeat messages from the same visitor to reduce spam and protect your AI usage allowance. Enter 0 to disable this protection.', 'plug-chatbot' ) ); ?>
                                <input id="nafcorp-rate-limit" type="number" name="rate_limit_per_minute" min="0" max="60" step="1" value="<?php echo esc_attr( (string) ( $settings['rate_limit_per_minute'] ?? 20 ) ); ?>">
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-site-rate-limit', __( 'AI replies per minute (whole site)', 'plug-chatbot' ), __( 'The most AI replies the whole site can send in one minute, from all visitors together. Protects your API credit if many visitors or bots send messages at once. Enter 0 for no limit.', 'plug-chatbot' ) ); ?>
                                <input id="nafcorp-site-rate-limit" type="number" name="site_rate_limit_per_minute" min="0" max="1000" step="1" value="<?php echo esc_attr( (string) ( $settings['site_rate_limit_per_minute'] ?? 60 ) ); ?>">
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-daily-cap', __( 'AI replies per day (whole site)', 'plug-chatbot' ), __( 'The most AI replies the whole site can send in one day. When it is reached, visitors are asked to try again later. Enter 0 for no limit.', 'plug-chatbot' ) ); ?>
                                <input id="nafcorp-daily-cap" type="number" name="daily_message_cap" min="0" max="100000" step="1" value="<?php echo esc_attr( (string) ( $settings['daily_message_cap'] ?? 1000 ) ); ?>">
                            </div>
                        </article>

                        <article class="nafcorp-settings-card nafcorp-openai-only" data-openai-only<?php echo 'openai' !== $provider ? ' hidden' : ''; ?>>
                            <div class="nafcorp-card-heading">
                                <span class="nafcorp-card-icon"><span class="dashicons dashicons-controls-volumeon" aria-hidden="true"></span></span>
                                <div><h3><?php esc_html_e( 'Voice Replies', 'plug-chatbot' ); ?> <?php nafcorp_admin_status_badge( __( 'OpenAI only', 'plug-chatbot' ), 'info' ); ?></h3><p><?php esc_html_e( 'Let visitors listen to an AI-generated audio version of the assistant reply.', 'plug-chatbot' ); ?></p></div>
                            </div>
                            <div class="nafcorp-setting-row compact">
                                <div><div class="nafcorp-setting-title"><?php esc_html_e( 'Enable voice replies', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'When enabled, eligible replies include an audio playback option. This uses your OpenAI account and visitors are shown that the voice is AI-generated.', 'plug-chatbot' ) ); ?></div></div>
                                <label class="nafcorp-switch"><input id="nafcorp-enable-tts" type="checkbox" name="nafcorp_ai_intake_enable_tts" value="1" <?php checked( ! empty( $settings['enable_tts'] ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                            </div>
                            <div class="nafcorp-field-group">
                                <?php nafcorp_admin_field_label( 'nafcorp-voice', __( 'Voice style', 'plug-chatbot' ), __( 'Choose the voice that best matches your brand. The names are sample voice styles rather than real people.', 'plug-chatbot' ) ); ?>
                                <select id="nafcorp-voice" name="nafcorp_ai_intake_voice">
                                    <?php foreach ( $voices as $voice_key => $voice_description ) : ?>
                                        <option value="<?php echo esc_attr( $voice_key ); ?>" <?php selected( $voice, $voice_key ); ?>><?php echo esc_html( ucfirst( $voice_key ) . ' — ' . $voice_description ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </article>
                    </div>

                    <div class="nafcorp-callout is-provider-note" data-grok-note<?php echo 'xai' !== $provider ? ' hidden' : ''; ?>>
                        <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Voice Replies and Extra Content Safety are available with OpenAI.', 'plug-chatbot' ); ?></strong><p><?php esc_html_e( 'Your saved preferences are kept safely while Grok is selected and will return when you switch back to OpenAI.', 'plug-chatbot' ); ?></p></div>
                    </div>
                </section>

                <section id="nafcorp-panel-interface" class="nafcorp-settings-panel<?php echo 'interface' === $active_tab ? ' is-active' : ''; ?>" data-nafcorp-panel="interface">
                    <div class="nafcorp-section-heading">
                        <div>
                            <p class="nafcorp-section-kicker"><?php esc_html_e( 'Step 3', 'plug-chatbot' ); ?></p>
                            <h2><?php esc_html_e( 'Match the chat experience to your website', 'plug-chatbot' ); ?></h2>
                            <p><?php esc_html_e( 'Adjust the main colour, placement, and reply length while the live preview updates beside you.', 'plug-chatbot' ); ?></p>
                        </div>
                    </div>

                    <div class="nafcorp-interface-layout">
                        <div class="nafcorp-interface-controls">
                            <article class="nafcorp-settings-card">
                                <div class="nafcorp-card-heading">
                                    <span class="nafcorp-card-icon"><span class="dashicons dashicons-art" aria-hidden="true"></span></span>
                                    <div><h3><?php esc_html_e( 'Widget Appearance', 'plug-chatbot' ); ?></h3><p><?php esc_html_e( 'Create a familiar, on-brand experience for website visitors.', 'plug-chatbot' ); ?></p></div>
                                </div>
                                <div class="nafcorp-field-group">
                                    <?php nafcorp_admin_field_label( 'nafcorp-primary-color', __( 'Brand colour', 'plug-chatbot' ), __( 'This colour is used for the chat header, action buttons, and customer-facing highlights.', 'plug-chatbot' ) ); ?>
                                    <div class="nafcorp-color-control">
                                        <input id="nafcorp-primary-color-picker" type="color" value="<?php echo esc_attr( $color ); ?>" aria-label="<?php esc_attr_e( 'Choose brand colour', 'plug-chatbot' ); ?>">
                                        <input id="nafcorp-primary-color" type="text" name="primary_color" pattern="^#[0-9A-Fa-f]{6}$" maxlength="7" value="<?php echo esc_attr( $color ); ?>">
                                    </div>
                                </div>
                                <div class="nafcorp-field-group">
                                    <?php nafcorp_admin_field_label( 'nafcorp-position', __( 'Widget position', 'plug-chatbot' ), __( 'Choose the corner that keeps the chat easy to find without covering important website buttons or content.', 'plug-chatbot' ) ); ?>
                                    <select id="nafcorp-position" name="position">
                                        <option value="right" <?php selected( $position, 'right' ); ?>><?php esc_html_e( 'Bottom right', 'plug-chatbot' ); ?></option>
                                        <option value="left" <?php selected( $position, 'left' ); ?>><?php esc_html_e( 'Bottom left', 'plug-chatbot' ); ?></option>
                                        <option value="top_right" <?php selected( $position, 'top_right' ); ?>><?php esc_html_e( 'Top right', 'plug-chatbot' ); ?></option>
                                        <option value="top_left" <?php selected( $position, 'top_left' ); ?>><?php esc_html_e( 'Top left', 'plug-chatbot' ); ?></option>
                                    </select>
                                </div>
                                <div class="nafcorp-field-group">
                                    <?php nafcorp_admin_field_label( 'nafcorp-max-tokens', __( 'Maximum reply length', 'plug-chatbot' ), __( 'A lower value encourages shorter answers. A higher value allows more complete explanations and may use more of your connected AI account allowance.', 'plug-chatbot' ) ); ?>
                                    <input id="nafcorp-max-tokens" type="number" name="nafcorp_ai_intake_max_tokens" min="64" max="4096" step="16" value="<?php echo esc_attr( (string) ( $settings['max_tokens'] ?? 512 ) ); ?>">
                                    <p class="nafcorp-field-hint"><?php esc_html_e( 'Recommended starting range: 400–800.', 'plug-chatbot' ); ?></p>
                                </div>
                            </article>
                        </div>

                        <aside class="nafcorp-live-preview" aria-label="<?php esc_attr_e( 'Live widget preview', 'plug-chatbot' ); ?>">
                            <div class="nafcorp-preview-heading">
                                <div><p class="nafcorp-section-kicker"><?php esc_html_e( 'Live preview', 'plug-chatbot' ); ?></p><h3><?php esc_html_e( 'See changes before you save', 'plug-chatbot' ); ?></h3></div>
                                <span class="nafcorp-live-dot"><?php esc_html_e( 'Live', 'plug-chatbot' ); ?></span>
                            </div>
                            <div class="nafcorp-preview-stage" data-preview-position="<?php echo esc_attr( $position ); ?>">
                                <div class="nafcorp-preview-widget" style="--nafcorp-preview-color: <?php echo esc_attr( $color ); ?>;">
                                    <div class="nafcorp-preview-header">
                                        <div class="nafcorp-preview-orb" aria-hidden="true"><span></span></div>
                                        <div class="nafcorp-preview-identity">
                                            <strong id="nafcorp-preview-name"><?php echo esc_html( (string) ( $settings['bot_name'] ?? 'AI Assistant' ) ); ?></strong>
                                            <small><span class="nafcorp-preview-status-dot" aria-hidden="true"></span><span id="nafcorp-preview-status-text"><?php esc_html_e( 'Online', 'plug-chatbot' ); ?><?php echo $preview_voice_enabled ? ' · ' . esc_html__( 'AI-generated voice', 'plug-chatbot' ) : ''; ?></span></small>
                                        </div>
                                        <div class="nafcorp-preview-window-actions" aria-hidden="true">
                                            <button type="button" tabindex="-1" aria-label="<?php esc_attr_e( 'Fullscreen preview control', 'plug-chatbot' ); ?>">
                                                <svg viewBox="0 0 24 24" focusable="false"><path d="M7 3H3v4M17 3h4v4M7 21H3v-4M17 21h4v-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            </button>
                                            <button type="button" tabindex="-1" aria-label="<?php esc_attr_e( 'Close preview control', 'plug-chatbot' ); ?>">
                                                <svg viewBox="0 0 24 24" focusable="false"><path d="M18 6 6 18M6 6l12 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="nafcorp-preview-body">
                                        <div class="nafcorp-preview-message" id="nafcorp-preview-opening"><?php echo esc_html( (string) ( $settings['opening_message'] ?? 'Hello! How can I help you today?' ) ); ?></div>
                                    </div>
                                    <div class="nafcorp-preview-compose">
                                        <span><?php esc_html_e( 'Type your message…', 'plug-chatbot' ); ?></span>
                                        <button type="button" tabindex="-1" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" focusable="false"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        </button>
                                    </div>
                                    <div class="nafcorp-preview-footer" aria-hidden="true">
                                        <span><span class="dashicons dashicons-lightbulb"></span><?php esc_html_e( 'Theme', 'plug-chatbot' ); ?></span>
                                        <span><span class="dashicons dashicons-image-rotate"></span><?php esc_html_e( 'Reset', 'plug-chatbot' ); ?></span>
                                        <span><span class="dashicons dashicons-download"></span><?php esc_html_e( 'Export', 'plug-chatbot' ); ?></span>
                                        <span class="is-danger"><span class="dashicons dashicons-no-alt"></span><?php esc_html_e( 'End chat', 'plug-chatbot' ); ?></span>
                                    </div>
                                </div>
                            </div>
                            <p class="nafcorp-preview-note"><?php esc_html_e( 'This preview shows appearance and content only. It does not send messages or use your AI account.', 'plug-chatbot' ); ?></p>
                        </aside>
                    </div>
                </section>

                <div class="nafcorp-save-bar">
                    <div><strong><?php esc_html_e( 'Ready to publish your changes?', 'plug-chatbot' ); ?></strong><span><?php echo function_exists( 'nafcorp_template_editing_id' ) && '' !== nafcorp_template_editing_id() ? esc_html__( 'Changes are saved to this template. Your site keeps the live template until you set this one as active.', 'plug-chatbot' ) : esc_html__( 'Saved settings are applied to the website widget immediately.', 'plug-chatbot' ); ?></span></div>
                    <button type="submit" class="button button-primary nafcorp-primary-button"><span class="dashicons dashicons-saved" aria-hidden="true"></span><?php esc_html_e( 'Save changes', 'plug-chatbot' ); ?></button>
                </div>
            </form>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_admin_render_chat_logs' ) ) {
    /**
     * Render conversation records and email settings.
     *
     * @param array $settings Plugin settings.
     * @return void
     */
    function nafcorp_admin_render_chat_logs( $settings ) {
        global $wpdb;

        $subtab_raw = isset( $_GET['chatlogs_tab'] ) ? sanitize_key( wp_unslash( $_GET['chatlogs_tab'] ) ) : 'logs'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
        $subtab     = in_array( $subtab_raw, array( 'logs', 'email' ), true ) ? $subtab_raw : 'logs';
        $view_id    = isset( $_GET['view_log'] ) ? absint( wp_unslash( $_GET['view_log'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only record selection.
        $page_num   = isset( $_GET['chatlogs_page'] ) ? max( 1, absint( wp_unslash( $_GET['chatlogs_page'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
        $table_name = $wpdb->prefix . 'nafcorp_chat_logs';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $table_ok   = $table_name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) );

        nafcorp_admin_page_header( __( 'Customer conversations', 'plug-chatbot' ), __( 'Understand what visitors need', 'plug-chatbot' ), __( 'Review completed conversations, spot common questions, and send useful copies to the people responsible for customer follow-up.', 'plug-chatbot' ) );
        ?>
        <div class="nafcorp-subnav" role="tablist" aria-label="<?php esc_attr_e( 'Conversation settings', 'plug-chatbot' ); ?>">
            <a class="<?php echo 'logs' === $subtab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'nafcorp-ai-intake-chatlogs', 'chatlogs_tab' => 'logs' ), admin_url( 'admin.php' ) ) ); ?>"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><?php esc_html_e( 'Conversation History', 'plug-chatbot' ); ?></a>
            <a class="<?php echo 'email' === $subtab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'nafcorp-ai-intake-chatlogs', 'chatlogs_tab' => 'email' ), admin_url( 'admin.php' ) ) ); ?>"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e( 'Email Copies', 'plug-chatbot' ); ?></a>
        </div>

        <?php if ( 'email' === $subtab ) : ?>
            <form class="nafcorp-standalone-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                <input type="hidden" name="action" value="nafcorp_save_settings">
                <input type="hidden" name="settings_context" value="chatlogs">
                <input type="hidden" name="chatlogs_tab" value="email">
                <?php wp_nonce_field( 'nafcorp_save_settings', 'nafcorp_settings_nonce' ); ?>
                <article class="nafcorp-settings-card is-wide">
                    <div class="nafcorp-card-heading">
                        <span class="nafcorp-card-icon"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span></span>
                        <div><h2><?php esc_html_e( 'Who should receive conversation copies?', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'Add the sales, service, or support team members who should receive a transcript when a visitor ends a chat.', 'plug-chatbot' ); ?></p></div>
                    </div>
                    <div class="nafcorp-field-group">
                        <?php nafcorp_admin_field_label( 'nafcorp-admin-emails', __( 'Team email addresses', 'plug-chatbot' ), __( 'Enter one valid email address per line. Invalid entries are ignored when you save.', 'plug-chatbot' ) ); ?>
                        <textarea id="nafcorp-admin-emails" name="admin_emails" rows="7" placeholder="sales@example.com&#10;support@example.com"><?php
                            $emails = isset( $settings['admin_emails'] ) && is_array( $settings['admin_emails'] ) ? $settings['admin_emails'] : array();
                            echo esc_textarea( implode( "\n", array_map( 'sanitize_email', $emails ) ) );
                        ?></textarea>
                    </div>
                    <div class="nafcorp-callout is-info"><span class="dashicons dashicons-email" aria-hidden="true"></span><div><strong><?php esc_html_e( 'What gets sent', 'plug-chatbot' ); ?></strong><p><?php esc_html_e( 'Configured team addresses receive the completed conversation. When a visitor has shared an email address, they may also receive their own copy for reference.', 'plug-chatbot' ); ?></p></div></div>
                    <fieldset class="nafcorp-notify-list">
                        <legend><?php esc_html_e( 'Team notifications', 'plug-chatbot' ); ?></legend>
                        <p class="nafcorp-notify-intro"><?php esc_html_e( 'Also email the team addresses above when:', 'plug-chatbot' ); ?></p>
                        <?php
                        $notify_on = function_exists( 'nafcorp_notify_settings' ) ? nafcorp_notify_settings() : array();
                        foreach ( ( function_exists( 'nafcorp_notify_kinds' ) ? nafcorp_notify_kinds() : array() ) as $notify_key => $notify_text ) :
                            ?>
                            <label class="nafcorp-notify-row" for="nafcorp-notify-<?php echo esc_attr( $notify_key ); ?>">
                                <span><strong><?php echo esc_html( $notify_text[0] ); ?></strong><small><?php echo esc_html( $notify_text[1] ); ?></small></span>
                                <span class="nafcorp-switch"><input type="checkbox" id="nafcorp-notify-<?php echo esc_attr( $notify_key ); ?>" name="notify[]" value="<?php echo esc_attr( $notify_key ); ?>" <?php checked( ! empty( $notify_on[ $notify_key ] ) ); ?>><span aria-hidden="true"></span></span>
                            </label>
                        <?php endforeach; ?>
                        <p class="nafcorp-notify-intro"><?php esc_html_e( 'Desktop alerts for waiting chats are turned on by each team member on the Conversations page.', 'plug-chatbot' ); ?></p>
                    </fieldset>
                    <div class="nafcorp-card-actions"><button type="submit" class="button button-primary nafcorp-primary-button"><?php esc_html_e( 'Save email settings', 'plug-chatbot' ); ?></button></div>
                </article>
            </form>
            <?php if ( function_exists( 'nafcorp_team_agent_count' ) ) : ?>
                <?php $agent_count = nafcorp_team_agent_count(); ?>
                <article class="nafcorp-settings-card is-wide nafcorp-team-card">
                    <div class="nafcorp-card-heading">
                        <span class="nafcorp-card-icon"><span class="dashicons dashicons-groups" aria-hidden="true"></span></span>
                        <div><h2><?php esc_html_e( 'Team members', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'Give a team member the Chat agent role so they can answer chats, tickets and appointments. They do not see Settings, the AI Builder, Analytics, Leads or the rest of the site.', 'plug-chatbot' ); ?></p></div>
                    </div>
                    <p class="nafcorp-team-count">
                        <?php
                        echo esc_html(
                            $agent_count > 0
                                /* translators: %s: number of team members. */
                                ? sprintf( _n( '%s team member has the Chat agent role.', '%s team members have the Chat agent role.', $agent_count, 'plug-chatbot' ), number_format_i18n( $agent_count ) )
                                : __( 'No team members have the Chat agent role yet.', 'plug-chatbot' )
                        );
                        ?>
                    </p>
                    <?php if ( current_user_can( 'create_users' ) || current_user_can( 'list_users' ) ) : ?>
                        <div class="nafcorp-card-actions">
                            <?php if ( current_user_can( 'create_users' ) ) : ?>
                                <a class="button button-primary nafcorp-primary-button" href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add a team member', 'plug-chatbot' ); ?></a>
                            <?php endif; ?>
                            <?php if ( current_user_can( 'list_users' ) ) : ?>
                                <a class="button" href="<?php echo esc_url( admin_url( 'users.php?role=' . NAFCORP_AGENT_ROLE ) ); ?>"><?php esc_html_e( 'See team members', 'plug-chatbot' ); ?></a>
                            <?php endif; ?>
                        </div>
                        <p class="nafcorp-notify-intro"><?php esc_html_e( 'On the new user screen, pick Chat agent as the role.', 'plug-chatbot' ); ?></p>
                    <?php endif; ?>
                </article>
            <?php endif; ?>
        <?php else : ?>
            <form class="nafcorp-history-control" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                <input type="hidden" name="action" value="nafcorp_save_settings">
                <input type="hidden" name="settings_context" value="chatlogs">
                <input type="hidden" name="chatlogs_tab" value="logs">
                <?php wp_nonce_field( 'nafcorp_save_settings', 'nafcorp_settings_nonce' ); ?>
                <div>
                    <div class="nafcorp-setting-title"><?php esc_html_e( 'Save conversations and leads', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'Store each chat message and the details visitors share in this WordPress site, so the Dashboard, Conversations and Leads pages can show them. Nothing is sent to Plug ChatBot or any other service.', 'plug-chatbot' ) ); ?></div>
                    <p><?php esc_html_e( 'Turn this off if your privacy policy does not allow keeping chat records. Daily counts are still kept, without any personal details.', 'plug-chatbot' ); ?></p>
                </div>
                <label class="nafcorp-switch"><input type="checkbox" name="enable_wp_chat_history" value="1" <?php checked( ! empty( $settings['enable_wp_chat_history'] ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                <label for="nafcorp-log-retention"><?php esc_html_e( 'Delete saved chats after (days, 0 = keep)', 'plug-chatbot' ); ?></label>
                <input id="nafcorp-log-retention" type="number" name="chat_log_retention_days" min="0" max="3650" step="1" value="<?php echo esc_attr( (string) ( $settings['chat_log_retention_days'] ?? 180 ) ); ?>">
                <button type="submit" class="button"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button>
            </form>

            <?php if ( ! $table_ok ) : ?>
                <div class="nafcorp-empty-state"><span class="dashicons dashicons-warning" aria-hidden="true"></span><h2><?php esc_html_e( 'Conversation storage is not ready', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'Deactivate and reactivate the plugin once to create the required WordPress database table, then return to this page.', 'plug-chatbot' ); ?></p></div>
            <?php elseif ( $view_id > 0 ) : ?>
                <?php
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, created_at, user_id, visitor_email, transcript FROM %i WHERE id = %d', $table_name, $view_id ), ARRAY_A );
                $back_url = add_query_arg( array( 'page' => 'nafcorp-ai-intake-chatlogs', 'chatlogs_tab' => 'logs' ), admin_url( 'admin.php' ) );
                ?>
                <div class="nafcorp-transcript-header">
                    <a class="button" href="<?php echo esc_url( $back_url ); ?>">&larr; <?php esc_html_e( 'Back to conversations', 'plug-chatbot' ); ?></a>
                    <?php if ( $row ) : ?><div><strong><?php echo esc_html( sprintf( /* translators: %d: conversation id. */ __( 'Conversation %d', 'plug-chatbot' ), (int) $row['id'] ) ); ?></strong><span><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created_at'] ) ); ?></span></div><?php endif; ?>
                </div>
                <?php if ( ! $row ) : ?>
                    <div class="nafcorp-empty-state"><h2><?php esc_html_e( 'Conversation not found', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'The requested record may have been removed.', 'plug-chatbot' ); ?></p></div>
                <?php else : ?>
                    <article class="nafcorp-transcript-card">
                        <div class="nafcorp-transcript-summary">
                            <div><span><?php esc_html_e( 'Visitor email', 'plug-chatbot' ); ?></span><strong><?php echo esc_html( '' !== $row['visitor_email'] ? $row['visitor_email'] : __( 'Not provided', 'plug-chatbot' ) ); ?></strong></div>
                            <div><span><?php esc_html_e( 'Visitor account', 'plug-chatbot' ); ?></span><strong><?php echo esc_html( ! empty( $row['user_id'] ) ? '#' . absint( $row['user_id'] ) : __( 'Guest visitor', 'plug-chatbot' ) ); ?></strong></div>
                        </div>
                        <div class="nafcorp-transcript-messages">
                            <?php
                            $messages = json_decode( (string) $row['transcript'], true );
                            if ( is_array( $messages ) ) {
                                foreach ( $messages as $message ) {
                                    $role    = isset( $message['role'] ) ? sanitize_key( (string) $message['role'] ) : '';
                                    $content = isset( $message['content'] ) ? sanitize_textarea_field( (string) $message['content'] ) : '';
                                    if ( ! in_array( $role, array( 'user', 'assistant' ), true ) || '' === $content ) {
                                        continue;
                                    }
                                    ?>
                                    <div class="nafcorp-transcript-message is-<?php echo esc_attr( $role ); ?>">
                                        <strong><?php echo esc_html( 'assistant' === $role ? __( 'AI Assistant', 'plug-chatbot' ) : __( 'Visitor', 'plug-chatbot' ) ); ?></strong>
                                        <p><?php echo nl2br( esc_html( $content ) ); ?></p>
                                    </div>
                                    <?php
                                }
                            } else {
                                ?>
                                <div class="nafcorp-callout is-warning"><span class="dashicons dashicons-warning" aria-hidden="true"></span><div><strong><?php esc_html_e( 'This older record cannot be formatted', 'plug-chatbot' ); ?></strong><p><?php esc_html_e( 'The original text is shown below.', 'plug-chatbot' ); ?></p></div></div>
                                <pre class="nafcorp-raw-transcript"><?php echo esc_html( (string) $row['transcript'] ); ?></pre>
                                <?php
                            }
                            ?>
                        </div>
                    </article>
                <?php endif; ?>
            <?php else : ?>
                <?php
                $per_page = 20;
                $offset   = ( $page_num - 1 ) * $per_page;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_name ) );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, user_id, visitor_email FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table_name, $per_page, $offset ), ARRAY_A );
                ?>
                <?php if ( empty( $rows ) ) : ?>
                    <div class="nafcorp-empty-state"><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><h2><?php esc_html_e( 'No completed conversations yet', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'Once conversation history is enabled, a record appears here after a visitor ends or resets a chat.', 'plug-chatbot' ); ?></p></div>
                <?php else : ?>
                    <div class="nafcorp-table-card">
                        <table class="nafcorp-data-table">
                            <thead><tr><th><?php esc_html_e( 'Conversation', 'plug-chatbot' ); ?></th><th><?php esc_html_e( 'Date and time', 'plug-chatbot' ); ?></th><th><?php esc_html_e( 'Visitor', 'plug-chatbot' ); ?></th><th class="nafcorp-action-column"><?php esc_html_e( 'Action', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $rows as $row ) : ?>
                                    <?php $view_url = add_query_arg( array( 'page' => 'nafcorp-ai-intake-chatlogs', 'view_log' => absint( $row['id'] ) ), admin_url( 'admin.php' ) ); ?>
                                    <tr>
                                        <td><strong><?php echo esc_html( '#' . absint( $row['id'] ) ); ?></strong></td>
                                        <td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created_at'] ) ); ?></td>
                                        <td><span class="nafcorp-table-primary"><?php echo esc_html( '' !== $row['visitor_email'] ? $row['visitor_email'] : __( 'Email not provided', 'plug-chatbot' ) ); ?></span><small><?php echo esc_html( ! empty( $row['user_id'] ) ? sprintf( /* translators: %d: WordPress user id. */ __( 'WordPress user #%d', 'plug-chatbot' ), absint( $row['user_id'] ) ) : __( 'Guest visitor', 'plug-chatbot' ) ); ?></small></td>
                                        <td><a class="button button-small" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View conversation', 'plug-chatbot' ); ?></a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $total_pages = max( 1, (int) ceil( $total / $per_page ) );
                    if ( $total_pages > 1 ) :
                        ?>
                        <nav class="nafcorp-pagination" aria-label="<?php esc_attr_e( 'Conversation pages', 'plug-chatbot' ); ?>">
                            <?php if ( $page_num > 1 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'nafcorp-ai-intake-chatlogs', 'chatlogs_page' => $page_num - 1 ), admin_url( 'admin.php' ) ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'plug-chatbot' ); ?></a><?php endif; ?>
                            <span><?php echo esc_html( sprintf( /* translators: 1: current page, 2: total pages. */ __( 'Page %1$d of %2$d', 'plug-chatbot' ), $page_num, $total_pages ) ); ?></span>
                            <?php if ( $page_num < $total_pages ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'nafcorp-ai-intake-chatlogs', 'chatlogs_page' => $page_num + 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Next', 'plug-chatbot' ); ?> &rarr;</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_admin_render_knowledge' ) ) {
    /**
     * Render the simplified Knowledge Base page.
     *
     * @param array $settings Plugin settings.
     * @param bool  $embedded True inside the AI Builder Knowledge step: no page
     *                        header and no tools card (the step has its own).
     * @return void
     */
    function nafcorp_admin_render_knowledge( $settings, $embedded = false ) {
        $provider       = nafcorp_get_ai_provider( $settings );
        if ( ! $embedded ) {
            nafcorp_admin_page_header( __( 'Business knowledge', 'plug-chatbot' ), __( 'Give your AI the right information', 'plug-chatbot' ), __( 'Upload the documents customers ask about most, then choose which files the assistant should use when answering questions.', 'plug-chatbot' ) );
        }
        ?>

        <div class="nafcorp-kb-provider-switch" role="radiogroup" aria-label="<?php esc_attr_e( 'Knowledge provider', 'plug-chatbot' ); ?>">
            <button type="button" class="nafcorp-kb-provider<?php echo 'openai' === $provider ? ' is-active' : ''; ?>" data-kb-provider="openai" aria-pressed="<?php echo 'openai' === $provider ? 'true' : 'false'; ?>"><span class="nafcorp-provider-mark" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 22 ), nafcorp_kses_ui_allowed() ); ?></span><span><strong><?php esc_html_e( 'OpenAI Business Knowledge', 'plug-chatbot' ); ?></strong><small><?php esc_html_e( 'Files available to your OpenAI assistant', 'plug-chatbot' ); ?></small></span></button>
            <button type="button" class="nafcorp-kb-provider<?php echo 'xai' === $provider ? ' is-active' : ''; ?>" data-kb-provider="xai" aria-pressed="<?php echo 'xai' === $provider ? 'true' : 'false'; ?>"><span class="nafcorp-provider-mark" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( 'zap', 22 ), nafcorp_kses_ui_allowed() ); ?></span><span><strong><?php esc_html_e( 'Grok Business Knowledge', 'plug-chatbot' ); ?></strong><small><?php esc_html_e( 'Files available to your Grok assistant', 'plug-chatbot' ); ?></small></span></button>
            <div class="nafcorp-kb-provider-help"><?php nafcorp_admin_info_tip( __( 'Each AI service keeps its own document library. Choose the same service you use for customer conversations so the assistant can use the right files.', 'plug-chatbot' ) ); ?></div>
        </div>

        <div id="nafcorp-kb-status" class="nafcorp-kb-status" role="status" aria-live="polite"></div>

        <div class="nafcorp-kb-layout<?php echo $embedded ? ' is-embedded' : ''; ?>">
            <div class="nafcorp-kb-primary">
                <article class="nafcorp-settings-card">
                    <div class="nafcorp-card-heading">
                        <span class="nafcorp-card-icon"><span class="dashicons dashicons-upload" aria-hidden="true"></span></span>
                        <div><h2><?php esc_html_e( 'Add Business Files', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'Upload the information your assistant should check before answering customers.', 'plug-chatbot' ); ?></p></div>
                    </div>
                    <div id="nafcorp-kb-dropzone" class="nafcorp-kb-dropzone" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Choose a business file to upload', 'plug-chatbot' ); ?>">
                        <input id="nafcorp-kb-file" type="file" accept=".pdf,.txt,.doc,.docx,.md,.json" hidden>
                        <span class="nafcorp-dropzone-icon"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></span>
                        <strong><?php esc_html_e( 'Drop a file here or choose from your computer', 'plug-chatbot' ); ?></strong>
                        <span><?php esc_html_e( 'PDF, TXT, DOC, DOCX, MD, or JSON — up to 10 MB', 'plug-chatbot' ); ?></span>
                        <button id="nafcorp-kb-browse" type="button" class="button"><?php esc_html_e( 'Choose file', 'plug-chatbot' ); ?></button>
                    </div>
                    <div id="nafcorp-kb-upload-summary" class="nafcorp-upload-summary" hidden>
                        <div><span class="dashicons dashicons-media-document" aria-hidden="true"></span><span><strong id="nafcorp-kb-selected-name"></strong><small id="nafcorp-kb-selected-size"></small></span></div>
                        <button id="nafcorp-kb-upload" type="button" class="button button-primary nafcorp-primary-button"><?php esc_html_e( 'Upload business file', 'plug-chatbot' ); ?></button>
                    </div>
                </article>

                <article class="nafcorp-settings-card" id="nafcorp-kb-write">
                    <div class="nafcorp-card-heading">
                        <span class="nafcorp-card-icon"><span class="dashicons dashicons-edit-page" aria-hidden="true"></span></span>
                        <div><h2><?php esc_html_e( 'Write a Knowledge Page', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'No file? Type rough notes and let your AI service turn them into a clear page, or write the page yourself. Review it, then add it.', 'plug-chatbot' ); ?></p></div>
                    </div>
                    <p class="nafcorp-kb-write-field">
                        <label for="nafcorp-kb-notes"><strong><?php esc_html_e( 'Your notes', 'plug-chatbot' ); ?></strong></label>
                        <textarea id="nafcorp-kb-notes" rows="5" maxlength="4000" placeholder="<?php esc_attr_e( 'For example: open Mon-Fri 9-6, free delivery over $50 in Dhaka, returns within 14 days with receipt…', 'plug-chatbot' ); ?>"></textarea>
                        <small><?php esc_html_e( '20 to 4,000 characters. Only facts from your notes are used. Up to 10 pages a day.', 'plug-chatbot' ); ?></small>
                    </p>
                    <p><button id="nafcorp-kb-write-ai" type="button" class="button"><span class="dashicons dashicons-admin-customizer" aria-hidden="true"></span><?php esc_html_e( 'Write with AI', 'plug-chatbot' ); ?></button></p>
                    <div id="nafcorp-kb-missing" class="nafcorp-callout is-info" hidden>
                        <span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
                        <div><strong><?php esc_html_e( 'Customers may also ask about', 'plug-chatbot' ); ?></strong><ul></ul></div>
                    </div>
                    <p class="nafcorp-kb-write-field">
                        <label for="nafcorp-kb-page-title"><strong><?php esc_html_e( 'Page title', 'plug-chatbot' ); ?></strong></label>
                        <input id="nafcorp-kb-page-title" type="text" maxlength="120">
                    </p>
                    <p class="nafcorp-kb-write-field">
                        <label for="nafcorp-kb-page-text"><strong><?php esc_html_e( 'Page text', 'plug-chatbot' ); ?></strong></label>
                        <textarea id="nafcorp-kb-page-text" rows="10" maxlength="8000"></textarea>
                        <small><?php esc_html_e( 'Up to 8,000 characters. Check every fact before adding it.', 'plug-chatbot' ); ?></small>
                    </p>
                    <p><button id="nafcorp-kb-save-text" type="button" class="button button-primary nafcorp-primary-button"><?php esc_html_e( 'Add to knowledge', 'plug-chatbot' ); ?></button></p>
                </article>

                <article class="nafcorp-settings-card">
                    <div class="nafcorp-card-heading with-action">
                        <span class="nafcorp-card-icon"><span class="dashicons dashicons-media-document" aria-hidden="true"></span></span>
                        <div><h2><?php esc_html_e( 'Files Available to the AI', 'plug-chatbot' ); ?></h2><p><?php esc_html_e( 'See which documents are ready, still preparing, or not currently used in replies.', 'plug-chatbot' ); ?></p></div>
                        <button id="nafcorp-kb-refresh" type="button" class="button"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Refresh', 'plug-chatbot' ); ?></button>
                    </div>
                    <label class="nafcorp-inline-checkbox"><input id="nafcorp-kb-show-all" type="checkbox"><?php esc_html_e( 'Show every file in this provider account', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'Leave this off to focus on files connected to this chatbot. Turn it on when you need to find an older file from the same provider account.', 'plug-chatbot' ) ); ?></label>
                    <div id="nafcorp-kb-files" class="nafcorp-kb-files" aria-live="polite">
                        <div class="nafcorp-loading-state"><span class="spinner is-active"></span><?php esc_html_e( 'Loading your business files…', 'plug-chatbot' ); ?></div>
                    </div>
                </article>
            </div>

            <aside class="nafcorp-kb-secondary">
                <?php if ( ! $embedded ) : ?>
                <article class="nafcorp-settings-card">
                    <div class="nafcorp-card-heading">
                        <span class="nafcorp-card-icon"><span class="dashicons dashicons-superhero" aria-hidden="true"></span></span>
                        <div><h2><?php esc_html_e( 'AI Answering Tools', 'plug-chatbot' ); ?><?php nafcorp_admin_info_tip( __( 'These tools control how the assistant works with your information. Uploaded files help it answer from your business documents, while analysis helps with calculations and structured information.', 'plug-chatbot' ) ); ?></h2><p><?php esc_html_e( 'Turn on only the support your customers are likely to need.', 'plug-chatbot' ); ?></p></div>
                    </div>
                    <div class="nafcorp-capability-list">
                        <div class="nafcorp-setting-row">
                            <div><div class="nafcorp-setting-title"><?php esc_html_e( 'Use uploaded files in answers', 'plug-chatbot' ); ?></div><p><?php esc_html_e( 'The AI checks selected documents before answering questions about your services, products, policies, pricing, or support.', 'plug-chatbot' ); ?></p></div>
                            <label class="nafcorp-switch"><input id="nafcorp-kb-file-search" type="checkbox" <?php checked( nafcorp_get_provider_tool_setting( $provider, 'file_search', $settings ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                        </div>
                        <div class="nafcorp-setting-row">
                            <div><div class="nafcorp-setting-title"><?php esc_html_e( 'Analyse files and calculations', 'plug-chatbot' ); ?></div><p><?php esc_html_e( 'Helps with supported documents, tables, structured information, and questions that need calculations rather than a simple text lookup.', 'plug-chatbot' ); ?></p></div>
                            <label class="nafcorp-switch"><input id="nafcorp-kb-code-interpreter" type="checkbox" <?php checked( nafcorp_get_provider_tool_setting( $provider, 'code_interpreter', $settings ) ); ?>><span aria-hidden="true"></span><em><?php esc_html_e( 'Enable', 'plug-chatbot' ); ?></em></label>
                        </div>
                    </div>
                    <p class="nafcorp-autosave-note"><span class="dashicons dashicons-saved" aria-hidden="true"></span><?php esc_html_e( 'Changes on this page are saved automatically.', 'plug-chatbot' ); ?></p>
                </article>
                <?php endif; ?>
                <div id="nafcorp-kb-provider-note" class="nafcorp-callout is-info"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><div><strong><?php esc_html_e( 'Use customer-ready content', 'plug-chatbot' ); ?></strong><p><?php esc_html_e( 'Upload current, approved information. Clear service guides, FAQs, pricing notes, and policies usually produce the most useful customer answers.', 'plug-chatbot' ); ?></p></div></div>
            </aside>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_ai_render_settings_page' ) ) {
    /**
     * Main settings page renderer.
     *
     * @param string $active_tab Requested settings tab.
     * @return void
     */
    function nafcorp_ai_render_settings_page( $active_tab = 'general' ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'plug-chatbot' ) );
        }

        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $page     = nafcorp_admin_get_current_page();

        $notice_raw = isset( $_GET['nafcorp_notice'] ) ? sanitize_key( wp_unslash( $_GET['nafcorp_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice.
        ?>
        <div class="wrap nafcorp-admin-page">
            <?php if ( 'saved' === $notice_raw ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Your Plug ChatBot settings were saved successfully.', 'plug-chatbot' ); ?></p></div>
            <?php elseif ( 'invalid' === $notice_raw ) : ?>
                <div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Some settings could not be saved because the submitted values were not valid. Please review the page and try again.', 'plug-chatbot' ); ?></p></div>
            <?php endif; ?>

            <?php
            if ( 'nafcorp-ai-intake-chatlogs' === $page || 'nafcorp-ai-intake-email' === $page ) {
                nafcorp_admin_render_chat_logs( $settings );
            } elseif ( 'nafcorp-ai-intake-knowledge' === $page ) {
                nafcorp_admin_render_knowledge( $settings );
            } else {
                if ( function_exists( 'nafcorp_template_settings_notice' ) ) {
                    nafcorp_template_settings_notice();
                }
                nafcorp_admin_render_settings_form( $settings, $active_tab );
            }
            ?>
        </div>
        <?php
    }
}
