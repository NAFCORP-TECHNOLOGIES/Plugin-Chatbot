<?php
/**
 * Playground page: chat with a template (desktop or phone width) before
 * visitors do, see the sources behind each answer, and keep test questions
 * to run again after changing knowledge or settings.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_playground_checklist' ) ) {
    /**
     * What this template has switched on, with where to change it.
     *
     * @return array<int, array{label: string, value: string, ok: bool, step: string}>
     */
    function nafcorp_playground_checklist( $s ) {
        $provider  = nafcorp_get_ai_provider( $s );
        $has_key   = '' !== (string) nafcorp_get_provider_api_key( $provider );
        $model     = (string) nafcorp_get_provider_model( $provider, $s );
        $knowledge = (string) nafcorp_get_provider_knowledge_id( $provider, $s );
        $search    = (bool) nafcorp_get_provider_tool_setting( $provider, 'file_search', $s );
        $starters  = is_array( $s['starters'] ?? null ) ? count( array_filter( $s['starters'] ) ) : 0;
        $skills    = count( array_filter( (array) nafcorp_setting( $s, 'skills' ), static function ( $r ) {
            return is_array( $r ) && ! empty( $r['enabled'] );
        } ) );
        $modes     = array(
            'strict'   => __( 'Strict: only from your knowledge', 'plug-chatbot' ),
            'balanced' => __( 'Balanced', 'plug-chatbot' ),
            'general'  => __( 'General', 'plug-chatbot' ),
        );
        $mode      = (string) nafcorp_setting( $s, 'answer_mode' );
        $on        = __( 'On', 'plug-chatbot' );
        $off       = __( 'Off', 'plug-chatbot' );
        $person    = (bool) nafcorp_setting( $s, 'person_enabled' );
        $hours     = 'hours' === nafcorp_setting( $s, 'live_chat_mode' );
        $install   = (string) nafcorp_setting( $s, 'install_mode' );

        return array(
            array(
                'label' => __( 'AI service', 'plug-chatbot' ),
                'value' => $has_key ? ( '' !== $model ? nafcorp_get_provider_label( $provider ) . ' · ' . $model : __( 'No model chosen', 'plug-chatbot' ) ) : __( 'No API key', 'plug-chatbot' ),
                'ok'    => $has_key && '' !== $model,
                'step'  => $has_key ? 'behaviour' : 'site-settings',
            ),
            array(
                'label' => __( 'Knowledge library', 'plug-chatbot' ),
                'value' => '' !== $knowledge && $search ? __( 'Connected', 'plug-chatbot' ) : ( '' !== $knowledge ? __( 'Searching is off', 'plug-chatbot' ) : __( 'None yet', 'plug-chatbot' ) ),
                'ok'    => '' !== $knowledge && $search,
                'step'  => 'knowledge',
            ),
            array(
                'label' => __( 'Answer mode', 'plug-chatbot' ),
                'value' => $modes[ $mode ] ?? $modes['general'],
                'ok'    => true,
                'step'  => 'behaviour',
            ),
            array(
                'label' => __( 'Opening message', 'plug-chatbot' ),
                'value' => '' !== trim( (string) ( $s['opening_message'] ?? '' ) ) ? $on : $off,
                'ok'    => '' !== trim( (string) ( $s['opening_message'] ?? '' ) ),
                'step'  => 'basics',
            ),
            array(
                'label' => __( 'Conversation starters', 'plug-chatbot' ),
                'value' => (string) $starters,
                'ok'    => $starters > 0,
                'step'  => 'basics',
            ),
            array(
                'label' => __( 'Visitor details', 'plug-chatbot' ),
                'value' => ! empty( $s['visitor_capture_enabled'] ) ? ( 'form' === ( $s['visitor_capture_mode'] ?? 'chat' ) ? __( 'Form', 'plug-chatbot' ) : __( 'In the chat', 'plug-chatbot' ) ) : $off,
                'ok'    => ! empty( $s['visitor_capture_enabled'] ),
                'step'  => 'leads',
            ),
            array(
                'label' => __( 'Lead score', 'plug-chatbot' ),
                'value' => nafcorp_setting( $s, 'lead_score_enabled' ) ? $on : $off,
                'ok'    => (bool) nafcorp_setting( $s, 'lead_score_enabled' ),
                'step'  => 'leads',
            ),
            array(
                'label' => __( 'Talk to a person', 'plug-chatbot' ),
                'value' => $person ? ( $hours ? __( 'On, set hours', 'plug-chatbot' ) : __( 'On, always', 'plug-chatbot' ) ) : $off,
                'ok'    => $person,
                'step'  => 'actions',
            ),
            array(
                'label' => __( 'Leave a message / Request a call', 'plug-chatbot' ),
                'value' => nafcorp_setting( $s, 'offline_messages_enabled' ) ? $on : $off,
                'ok'    => (bool) nafcorp_setting( $s, 'offline_messages_enabled' ),
                'step'  => 'actions',
            ),
            array(
                'label' => __( 'Skills', 'plug-chatbot' ),
                'value' => (string) $skills,
                'ok'    => $skills > 0,
                'step'  => 'actions',
            ),
            array(
                'label' => __( 'Voice replies', 'plug-chatbot' ),
                'value' => ! empty( $s['enable_tts'] ) ? $on : $off,
                'ok'    => ! empty( $s['enable_tts'] ),
                'step'  => 'behaviour',
            ),
            array(
                'label' => __( 'Shows on', 'plug-chatbot' ),
                'value' => 'only' === $install ? __( 'Only some pages', 'plug-chatbot' ) : ( 'except' === $install ? __( 'All pages but some', 'plug-chatbot' ) : __( 'Every page', 'plug-chatbot' ) ),
                'ok'    => true,
                'step'  => 'install',
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_playground_action_prompts' ) ) {
    /**
     * Sample messages for the actions switched on in this template, so they
     * can be tried in one click.
     *
     * @param string $template_id Template.
     * @param array  $settings    Its settings.
     * @return array<int,array{title:string,prompt:string}>
     */
    function nafcorp_playground_action_prompts( $template_id, $settings ) {
        $out = array();
        if ( function_exists( 'nafcorp_appt_settings' ) && nafcorp_appt_ready( nafcorp_appt_settings( $template_id ) ) ) {
            $out[] = array(
                'title'  => __( 'Book an appointment', 'plug-chatbot' ),
                'prompt' => __( 'Do you have any free appointment times tomorrow?', 'plug-chatbot' ),
            );
        }
        if ( nafcorp_setting( $settings, 'person_enabled' ) ) {
            $out[] = array(
                'title'  => __( 'Talk to a person', 'plug-chatbot' ),
                'prompt' => __( 'Can I talk to a real person, please?', 'plug-chatbot' ),
            );
        }
        if ( nafcorp_setting( $settings, 'offline_messages_enabled' ) ) {
            $out[] = array(
                'title'  => __( 'Request a call', 'plug-chatbot' ),
                'prompt' => __( 'Can someone call me back today?', 'plug-chatbot' ),
            );
        }
        if ( nafcorp_setting( $settings, 'store_enabled' ) && class_exists( 'WooCommerce' ) ) {
            $out[] = array(
                'title'  => __( 'Find a product', 'plug-chatbot' ),
                'prompt' => __( 'What are your best selling products?', 'plug-chatbot' ),
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_app_render_playground' ) ) {
    function nafcorp_app_render_playground() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $slug      = 'nafcorp-ai-intake-playground';
        $templates = array_filter( nafcorp_templates(), static function ( $t ) {
            return empty( $t['deleted'] );
        } );
        $active    = nafcorp_template_active_id();
        $id        = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : $active; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which template to test.
        if ( ! isset( $templates[ $id ] ) ) {
            $id = $active;
        }

        nafcorp_app_open_page( $slug );

        if ( ! $templates || '' === $id ) {
            echo '<div class="nafcorp-ui-empty"><strong>' . esc_html__( 'No templates yet', 'plug-chatbot' ) . '</strong>' . esc_html__( 'Create a chatbot in AI Builder first.', 'plug-chatbot' ) . '</div>';
            nafcorp_app_close_page();
            return;
        }

        $s          = nafcorp_playground_settings( $id );
        $avatar_id  = (int) nafcorp_setting( $s, 'avatar_id' );
        $avatar_url = $avatar_id > 0 ? (string) wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) : '';
        $bot_name   = trim( (string) ( $s['bot_name'] ?? '' ) );
        $bot_name   = '' !== $bot_name ? $bot_name : __( 'Assistant', 'plug-chatbot' );
        $color      = sanitize_hex_color( (string) ( $s['primary_color'] ?? '' ) );
        $on_color   = '#ffffff';
        if ( $color ) {
            // Dark text on light brand colours, so the header stays readable.
            $rgb = array_map( 'hexdec', str_split( substr( $color, 1 ), 2 ) );
            if ( 3 === count( $rgb ) && ( 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2] ) > 160 ) {
                $on_color = '#17171a';
            }
        }
        $starters   = is_array( $s['starters'] ?? null ) ? array_slice( array_values( array_filter( array_map( 'sanitize_text_field', $s['starters'] ) ) ), 0, 4 ) : array();
        $editor     = nafcorp_app_url( 'nafcorp-ai-intake-settings', $id !== $active ? array( 'nafcorp_template' => $id ) : array() );
        $is_live    = $id === $active;
        $questions  = nafcorp_test_questions( $id );
        $actions    = nafcorp_playground_action_prompts( $id, $s );
        ?>
        <div class="nafcorp-pg" style="<?php echo $color ? esc_attr( '--nafcorp-pg-accent:' . $color . ';--nafcorp-pg-on-accent:' . $on_color ) : ''; ?>">
            <div class="nafcorp-pg-toolbar">
                <form method="get" class="nafcorp-pg-pick">
                    <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                    <label for="nafcorp-pg-template"><?php esc_html_e( 'Template', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-pg-template" name="template" data-pg-autosubmit>
                        <?php foreach ( $templates as $tid => $t ) : ?>
                            <option value="<?php echo esc_attr( $tid ); ?>" <?php selected( $tid, $id ); ?>>
                                <?php
                                echo esc_html( (string) $t['name'] );
                                if ( $tid === $active ) {
                                    echo esc_html( ' · ' . __( 'Live', 'plug-chatbot' ) );
                                }
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Open', 'plug-chatbot' ); ?></button></noscript>
                </form>
                <a class="nafcorp-ui-btn" href="<?php echo esc_url( $editor ); ?>"><?php esc_html_e( 'Edit in AI Builder', 'plug-chatbot' ); ?></a>
                <span class="nafcorp-pg-spacer"></span>
                <div class="nafcorp-pg-devices" role="group" aria-label="<?php esc_attr_e( 'Preview width', 'plug-chatbot' ); ?>">
                    <button type="button" class="is-current" data-pg-device="desktop" aria-pressed="true"><?php echo wp_kses( nafcorp_app_icon( 'monitor', 15 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Desktop', 'plug-chatbot' ); ?></button>
                    <button type="button" data-pg-device="mobile" aria-pressed="false"><?php echo wp_kses( nafcorp_app_icon( 'phone-device', 15 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Mobile', 'plug-chatbot' ); ?></button>
                </div>
                <button type="button" class="nafcorp-ui-btn" data-pg-reset><?php echo wp_kses( nafcorp_app_icon( 'refresh', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Reset test', 'plug-chatbot' ); ?></button>
            </div>
            <p class="nafcorp-pg-note">
                <?php
                echo esc_html(
                    $is_live
                        ? __( 'This is your live chatbot. Test chats use its saved settings and are not saved to Conversations, Leads or the Dashboard. No emails are sent.', 'plug-chatbot' )
                        : __( 'This template is not live. Test chats use its saved settings and are not saved to Conversations, Leads or the Dashboard. No emails are sent.', 'plug-chatbot' )
                );
                ?>
            </p>

            <div class="nafcorp-pg-grid">
                <section class="nafcorp-pg-stage" aria-label="<?php esc_attr_e( 'Test chat', 'plug-chatbot' ); ?>">
                    <div class="nafcorp-pg-frame" data-pg-frame data-device="desktop">
                        <header class="nafcorp-pg-head">
                            <span class="nafcorp-pg-avatar" aria-hidden="true">
                                <?php if ( $avatar_url ) : ?>
                                    <img src="<?php echo esc_url( $avatar_url ); ?>" alt="">
                                <?php else : ?>
                                    <?php echo esc_html( function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $bot_name, 0, 1 ) ) : strtoupper( substr( $bot_name, 0, 1 ) ) ); ?>
                                <?php endif; ?>
                            </span>
                            <span>
                                <strong><?php echo esc_html( $bot_name ); ?></strong>
                                <small><?php esc_html_e( 'Test chat', 'plug-chatbot' ); ?></small>
                            </span>
                        </header>
                        <ol class="nafcorp-pg-msgs" data-pg-msgs aria-live="polite"></ol>
                        <div class="nafcorp-pg-starters" data-pg-starters>
                            <?php foreach ( $starters as $starter ) : ?>
                                <button type="button" data-pg-starter><?php echo esc_html( $starter ); ?></button>
                            <?php endforeach; ?>
                        </div>
                        <?php if ( $actions ) : ?>
                            <div class="nafcorp-pg-actions" role="group" aria-label="<?php esc_attr_e( 'Test an action', 'plug-chatbot' ); ?>">
                                <span><?php esc_html_e( 'Test an action:', 'plug-chatbot' ); ?></span>
                                <?php foreach ( $actions as $action ) : ?>
                                    <button type="button" data-pg-fill="<?php echo esc_attr( $action['prompt'] ); ?>" title="<?php echo esc_attr( $action['prompt'] ); ?>"><?php echo esc_html( $action['title'] ); ?></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <form class="nafcorp-pg-input" data-pg-form>
                            <label class="screen-reader-text" for="nafcorp-pg-message"><?php esc_html_e( 'Message', 'plug-chatbot' ); ?></label>
                            <input type="text" id="nafcorp-pg-message" maxlength="5000" autocomplete="off" placeholder="<?php esc_attr_e( 'Ask what a visitor would ask…', 'plug-chatbot' ); ?>">
                            <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary" aria-label="<?php esc_attr_e( 'Send', 'plug-chatbot' ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'send', 15 ), nafcorp_kses_ui_allowed() ); ?></button>
                        </form>
                        <div class="nafcorp-pg-foot" role="group" aria-label="<?php esc_attr_e( 'Test chat tools', 'plug-chatbot' ); ?>">
                            <button type="button" data-pg-theme aria-pressed="false"><?php esc_html_e( 'Dark', 'plug-chatbot' ); ?></button>
                            <button type="button" data-pg-export><?php echo wp_kses( nafcorp_app_icon( 'download', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Export', 'plug-chatbot' ); ?></button>
                            <button type="button" class="is-end" data-pg-end><?php esc_html_e( 'End chat', 'plug-chatbot' ); ?></button>
                        </div>
                    </div>
                </section>

                <aside class="nafcorp-pg-side">
                    <div class="nafcorp-pg-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Playground panels', 'plug-chatbot' ); ?>">
                        <button type="button" role="tab" id="nafcorp-pg-tab-tests" aria-controls="nafcorp-pg-tests" aria-selected="true" class="is-current" data-pg-tab="tests"><?php esc_html_e( 'Test questions', 'plug-chatbot' ); ?></button>
                        <button type="button" role="tab" id="nafcorp-pg-tab-check" aria-controls="nafcorp-pg-check" aria-selected="false" data-pg-tab="check" tabindex="-1"><?php esc_html_e( 'Checklist', 'plug-chatbot' ); ?></button>
                        <button type="button" role="tab" id="nafcorp-pg-tab-edit" aria-controls="nafcorp-pg-edit" aria-selected="false" data-pg-tab="edit" tabindex="-1"><?php esc_html_e( 'Quick edit', 'plug-chatbot' ); ?></button>
                    </div>

                    <div class="nafcorp-pg-panel" id="nafcorp-pg-tests" role="tabpanel" aria-labelledby="nafcorp-pg-tab-tests">
                        <div class="nafcorp-pg-tests-head">
                            <p data-pg-summary></p>
                            <button type="button" class="nafcorp-ui-btn nafcorp-ui-btn-primary" data-pg-run><?php echo wp_kses( nafcorp_app_icon( 'refresh', 14 ), nafcorp_kses_ui_allowed() ); ?> <span><?php esc_html_e( 'Run all', 'plug-chatbot' ); ?></span></button>
                        </div>
                        <p class="nafcorp-pg-help"><?php esc_html_e( 'Save the questions visitors ask most. After you change knowledge or settings, run them all to check the answers. Each run is a new chat.', 'plug-chatbot' ); ?></p>
                        <ul class="nafcorp-pg-tests" data-pg-tests></ul>
                        <form class="nafcorp-pg-add" data-pg-add>
                            <label for="nafcorp-pg-q"><?php esc_html_e( 'Question', 'plug-chatbot' ); ?></label>
                            <input type="text" id="nafcorp-pg-q" name="question" maxlength="500" placeholder="<?php esc_attr_e( 'A question visitors ask', 'plug-chatbot' ); ?>" required>
                            <label for="nafcorp-pg-expect"><?php esc_html_e( 'A good reply', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-pg-expect" name="expect">
                                <option value="answer"><?php esc_html_e( 'Should answer', 'plug-chatbot' ); ?></option>
                                <option value="fallback"><?php esc_html_e( 'Should say it does not know', 'plug-chatbot' ); ?></option>
                            </select>
                            <span data-pg-must-wrap>
                                <label for="nafcorp-pg-must"><?php esc_html_e( 'Words the answer must mention (optional)', 'plug-chatbot' ); ?></label>
                                <input type="text" id="nafcorp-pg-must" name="must_mention" maxlength="300" placeholder="<?php esc_attr_e( 'Comma separated, e.g. 14 days, receipt', 'plug-chatbot' ); ?>">
                            </span>
                            <p class="nafcorp-pg-error" role="alert" hidden></p>
                            <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Add test question', 'plug-chatbot' ); ?></button>
                        </form>
                    </div>

                    <div class="nafcorp-pg-panel" id="nafcorp-pg-check" role="tabpanel" aria-labelledby="nafcorp-pg-tab-check" hidden>
                        <ul class="nafcorp-pg-check">
                            <?php foreach ( nafcorp_playground_checklist( $s ) as $row ) : ?>
                                <?php
                                $href = 'site-settings' === $row['step']
                                    ? nafcorp_app_url( 'nafcorp-ai-intake-site-settings' )
                                    : nafcorp_app_url( 'nafcorp-ai-intake-settings', array_filter( array( 'step' => $row['step'], 'nafcorp_template' => $is_live ? '' : $id ) ) );
                                ?>
                                <li class="<?php echo $row['ok'] ? 'is-on' : 'is-off'; ?>">
                                    <span class="nafcorp-pg-dot" aria-hidden="true"></span>
                                    <span><?php echo esc_html( $row['label'] ); ?></span>
                                    <a href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $row['value'] ); ?></a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="nafcorp-pg-panel" id="nafcorp-pg-edit" role="tabpanel" aria-labelledby="nafcorp-pg-tab-edit" hidden>
                        <?php $quick = nafcorp_playground_quick_values( $s ); ?>
                        <form class="nafcorp-pg-edit" data-pg-edit>
                            <p class="nafcorp-pg-help">
                                <?php
                                echo esc_html(
                                    $is_live
                                        ? __( 'Change the basics here and test them right away. This is your live chatbot, so visitors see the changes too.', 'plug-chatbot' )
                                        : __( 'Change the basics here and test them right away. This template is not live, so visitors do not see the changes.', 'plug-chatbot' )
                                );
                                ?>
                            </p>
                            <label for="nafcorp-pg-e-name"><?php esc_html_e( 'Chatbot name', 'plug-chatbot' ); ?></label>
                            <input type="text" id="nafcorp-pg-e-name" name="bot_name" maxlength="120" value="<?php echo esc_attr( $quick['bot_name'] ); ?>">
                            <label for="nafcorp-pg-e-opening"><?php esc_html_e( 'Opening message', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-pg-e-opening" name="opening_message" rows="3" maxlength="700"><?php echo esc_textarea( $quick['opening_message'] ); ?></textarea>
                            <label for="nafcorp-pg-e-starters"><?php esc_html_e( 'Conversation starters (one per line, up to 6)', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-pg-e-starters" name="starters" rows="4"><?php echo esc_textarea( $quick['starters'] ); ?></textarea>
                            <label for="nafcorp-pg-e-prompt"><?php esc_html_e( 'Instructions for the chatbot', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-pg-e-prompt" name="system_prompt" rows="6" maxlength="8000"><?php echo esc_textarea( $quick['system_prompt'] ); ?></textarea>
                            <label for="nafcorp-pg-e-color"><?php esc_html_e( 'Brand colour', 'plug-chatbot' ); ?></label>
                            <input type="color" id="nafcorp-pg-e-color" name="primary_color" value="<?php echo esc_attr( $quick['primary_color'] ); ?>">
                            <label class="nafcorp-pg-check-row" for="nafcorp-pg-e-tts">
                                <input type="checkbox" id="nafcorp-pg-e-tts" name="enable_tts" value="1" <?php checked( $quick['enable_tts'] ); ?>>
                                <?php esc_html_e( 'Voice replies (OpenAI only)', 'plug-chatbot' ); ?>
                            </label>
                            <label for="nafcorp-pg-e-voice"><?php esc_html_e( 'Voice', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-pg-e-voice" name="voice">
                                <?php foreach ( nafcorp_get_allowed_tts_voices() as $voice ) : ?>
                                    <option value="<?php echo esc_attr( $voice ); ?>" <?php selected( $quick['voice'], $voice ); ?>><?php echo esc_html( ucfirst( $voice ) ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="nafcorp-pg-error" role="alert" hidden></p>
                            <div class="nafcorp-pg-edit-actions">
                                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save & test', 'plug-chatbot' ); ?></button>
                                <a href="<?php echo esc_url( $editor ); ?>"><?php esc_html_e( 'More settings in AI Builder', 'plug-chatbot' ); ?></a>
                            </div>
                        </form>
                    </div>
                </aside>
            </div>
        </div>
        <?php
        $pg_file = dirname( __DIR__, 2 ) . '/assets/js/admin-playground.js';
        $pg_ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $pg_file ) ? '.' . filemtime( $pg_file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-playground', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-playground.js', array(), $pg_ver, true );
        wp_localize_script(
            'nafcorp-admin-playground',
            'nafcorpPlayground',
            array(
                'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
                'nonce'     => wp_create_nonce( 'nafcorp_playground' ),
                'chatNonce' => wp_create_nonce( 'nafcorp_chat_nonce' ),
                'template'  => $id,
                'botName'   => $bot_name,
                'opening'   => sanitize_textarea_field( (string) ( $s['opening_message'] ?? '' ) ),
                'questions' => $questions,
                'max'       => NAFCORP_TEST_QUESTIONS_MAX,
                'pageUrl'   => nafcorp_app_url( $slug, array( 'template' => $id ) ),
                'rating'    => array(
                    'on'       => function_exists( 'nafcorp_csat_asked_on' ) && nafcorp_csat_asked_on( $s, 'end' ),
                    'question' => function_exists( 'nafcorp_csat_question' ) ? nafcorp_csat_question( $s ) : __( 'How was your chat?', 'plug-chatbot' ),
                ),
                'i18n'      => array(
                    'you'          => __( 'You', 'plug-chatbot' ),
                    'thinking'     => __( 'Thinking…', 'plug-chatbot' ),
                    'source'       => __( 'Source', 'plug-chatbot' ),
                    'sources'      => __( 'Sources', 'plug-chatbot' ),
                    'onlyYou'      => __( 'only you see this', 'plug-chatbot' ),
                    'onlyYouHelp'  => __( 'An uploaded file. Visitors see only sources with a web link, never file names.', 'plug-chatbot' ),
                    'noAnswer'     => __( 'Counted as "could not answer"', 'plug-chatbot' ),
                    'offerTicket'  => __( 'The widget shows "Leave a message" here', 'plug-chatbot' ),
                    'offerCall'    => __( 'The widget shows "Request a call" here', 'plug-chatbot' ),
                    'offerPerson'  => __( 'The widget highlights "Talk to a person" here', 'plug-chatbot' ),
                    'products'     => __( 'Products shown:', 'plug-chatbot' ),
                    'apptSlots'    => __( 'Free times shown:', 'plug-chatbot' ),
                    'apptConfirm'  => __( 'Confirm card shown (test chat, nothing is booked):', 'plug-chatbot' ),
                    'apptList'     => __( 'Appointments shown:', 'plug-chatbot' ),
                    'error'        => __( 'Something went wrong. Please try again.', 'plug-chatbot' ),
                    'none'         => __( 'No test questions yet.', 'plug-chatbot' ),
                    /* translators: 1: passed count, 2: total. */
                    'summary'      => __( '%1$d of %2$d passed', 'plug-chatbot' ),
                    /* translators: 1: number of questions, 2: maximum. */
                    'count'        => __( '%1$d of %2$d questions', 'plug-chatbot' ),
                    'notRun'       => __( 'Not run yet', 'plug-chatbot' ),
                    'passed'       => __( 'Passed', 'plug-chatbot' ),
                    'failed'       => __( 'Failed', 'plug-chatbot' ),
                    'running'      => __( 'Running…', 'plug-chatbot' ),
                    'runAll'       => __( 'Run all', 'plug-chatbot' ),
                    'remove'       => __( 'Remove', 'plug-chatbot' ),
                    /* translators: %s: test question. */
                    'removeLabel'  => __( 'Remove test question: %s', 'plug-chatbot' ),
                    'expectAnswer' => __( 'Should answer', 'plug-chatbot' ),
                    /* translators: %s: words. */
                    'expectMust'   => __( 'Should answer and mention: %s', 'plug-chatbot' ),
                    'expectNo'     => __( 'Should say it does not know', 'plug-chatbot' ),
                    'lastAnswer'   => __( 'Last answer', 'plug-chatbot' ),
                    'notReady'     => __( 'The AI is not set up, so nothing was tested.', 'plug-chatbot' ),
                    'formName'     => __( 'Your name', 'plug-chatbot' ),
                    'formEmail'    => __( 'Email', 'plug-chatbot' ),
                    'formPhone'    => __( 'Phone (optional)', 'plug-chatbot' ),
                    'formSend'     => __( 'Start chat', 'plug-chatbot' ),
                    'dark'         => __( 'Dark', 'plug-chatbot' ),
                    'light'        => __( 'Light', 'plug-chatbot' ),
                    'transcript'   => __( 'Test chat', 'plug-chatbot' ),
                    'nothing'      => __( 'Nothing to export yet. Send a message first.', 'plug-chatbot' ),
                    'exported'     => __( 'Transcript downloaded.', 'plug-chatbot' ),
                    'rateBad'      => __( 'Bad', 'plug-chatbot' ),
                    'rateOkay'     => __( 'Okay', 'plug-chatbot' ),
                    'rateGood'     => __( 'Good', 'plug-chatbot' ),
                    'rateTest'     => __( 'Test chat: this rating is not saved. Visitors see the same question when they end a chat.', 'plug-chatbot' ),
                    'rateOff'      => __( 'Chat ended. Ratings are off for this chatbot, so visitors are not asked. Turn them on in AI Builder.', 'plug-chatbot' ),
                    'newChat'      => __( 'Start a new test chat', 'plug-chatbot' ),
                    'voiceLabel'   => __( 'Voice reply (AI-generated)', 'plug-chatbot' ),
                    'saving'       => __( 'Saving…', 'plug-chatbot' ),
                    'saved'        => __( 'Saved. The test chat now uses the new settings.', 'plug-chatbot' ),
                ),
            )
        );
        nafcorp_app_close_page();
    }
}
