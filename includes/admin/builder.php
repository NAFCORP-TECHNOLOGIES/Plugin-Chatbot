<?php
/**
 * AI Builder: set up a chatbot template in 8 steps with a live preview, the
 * same steps as the PluginChatBot app. Also the site-wide Settings page
 * (API keys and limits shared by every template).
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ steps */

if ( ! function_exists( 'nafcorp_builder_steps' ) ) {
    /**
     * The 8 steps, in order.
     *
     * @return array<string, array{title: string, heading: string, text: string}>
     */
    function nafcorp_builder_steps() {
        return array(
            'basics'    => array(
                'title'   => __( 'Basics', 'plug-chatbot' ),
                'heading' => __( 'Name your chatbot and say hello', 'plug-chatbot' ),
                'text'    => __( 'Give this chatbot a name and a picture, and choose how it greets visitors.', 'plug-chatbot' ),
            ),
            'look'      => array(
                'title'   => __( 'Look', 'plug-chatbot' ),
                'heading' => __( 'Match your brand', 'plug-chatbot' ),
                'text'    => __( 'Pick the colour, the corner of the page and the size of the chat. The preview updates as you go.', 'plug-chatbot' ),
            ),
            'knowledge' => array(
                'title'   => __( 'Knowledge', 'plug-chatbot' ),
                'heading' => __( 'Teach it about your business', 'plug-chatbot' ),
                'text'    => __( 'Choose the files library this chatbot answers from.', 'plug-chatbot' ),
            ),
            'store'     => array(
                'title'   => __( 'Store', 'plug-chatbot' ),
                'heading' => __( 'Sell from the chat', 'plug-chatbot' ),
                'text'    => __( 'For WooCommerce stores: show real products with photos, prices and Add to cart.', 'plug-chatbot' ),
            ),
            'behaviour' => array(
                'title'   => __( 'Behaviour', 'plug-chatbot' ),
                'heading' => __( 'Decide how it answers', 'plug-chatbot' ),
                'text'    => __( 'Write its instructions and limits, and choose how strictly it sticks to your knowledge.', 'plug-chatbot' ),
            ),
            'leads'     => array(
                'title'   => __( 'Leads & Memory', 'plug-chatbot' ),
                'heading' => __( 'Capture leads', 'plug-chatbot' ),
                'text'    => __( 'Collect visitor contact details and score how ready each lead is.', 'plug-chatbot' ),
            ),
            'actions'   => array(
                'title'   => __( 'Actions', 'plug-chatbot' ),
                'heading' => __( 'Let it react to what visitors say', 'plug-chatbot' ),
                'text'    => __( 'Skills: when a visitor says something, the chatbot does something. No extra AI cost.', 'plug-chatbot' ),
            ),
            'install'   => array(
                'title'   => __( 'Install', 'plug-chatbot' ),
                'heading' => __( 'Put it on your website', 'plug-chatbot' ),
                'text'    => __( 'The chat is added to your site automatically. Choose the pages it shows on.', 'plug-chatbot' ),
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_builder_current_step' ) ) {
    function nafcorp_builder_current_step() {
        $step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'basics'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which step to show.
        return array_key_exists( $step, nafcorp_builder_steps() ) ? $step : 'basics';
    }
}

if ( ! function_exists( 'nafcorp_builder_voices' ) ) {
    function nafcorp_builder_voices() {
        return array(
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
    }
}

if ( ! function_exists( 'nafcorp_builder_libraries' ) ) {
    /**
     * Knowledge libraries already used on this site (live settings and every
     * template), for one provider.
     *
     * @return array<string, string> id => names of the templates using it.
     */
    function nafcorp_builder_libraries( $provider ) {
        $key  = 'xai' === $provider ? 'xai_collection_id' : 'openai_vector_store_id';
        $out  = array();
        $live = nafcorp_live_settings_raw();
        if ( ! empty( $live[ $key ] ) ) {
            $out[ (string) $live[ $key ] ] = array();
        }
        foreach ( nafcorp_templates() as $tpl ) {
            if ( ! empty( $tpl['deleted'] ) ) {
                continue;
            }
            $id = isset( $tpl['settings'][ $key ] ) ? (string) $tpl['settings'][ $key ] : '';
            if ( '' !== $id ) {
                $out[ $id ][] = (string) $tpl['name'];
            }
        }
        $labels = array();
        foreach ( $out as $id => $names ) {
            if ( '' !== nafcorp_validate_remote_resource_id( $id ) ) {
                $labels[ $id ] = $names ? implode( ', ', array_unique( $names ) ) : __( 'Live chatbot', 'plug-chatbot' );
            }
        }
        return $labels;
    }
}

/* ------------------------------------------------------------------ assets */

if ( ! function_exists( 'nafcorp_builder_knowledge_assets' ) ) {
    /**
     * Files, upload and Write a Knowledge Page inside the Knowledge step.
     * Only for the live chatbot: uploads always go to the live library.
     */
    function nafcorp_builder_knowledge_assets() {
        if ( '' !== nafcorp_template_editing_id() ) {
            return;
        }
        $root     = dirname( __DIR__, 2 );
        $css_ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $root . '/assets/css/admin-settings.css' ) ? '.' . filemtime( $root . '/assets/css/admin-settings.css' ) : '' );
        $js_ver   = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $root . '/assets/js/admin-settings.js' ) ? '.' . filemtime( $root . '/assets/js/admin-settings.js' ) : '' );
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        wp_enqueue_style( 'nafcorp-admin-settings', NAFCORP_AI_INTAKE_URL . 'assets/css/admin-settings.css', array(), $css_ver );
        wp_enqueue_script( 'nafcorp-admin-settings', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-settings.js', array(), $js_ver, true );
        wp_localize_script(
            'nafcorp-admin-settings',
            'nafcorpAdminPage',
            array(
                'ajaxUrl'             => admin_url( 'admin-ajax.php' ),
                'currentPage'         => 'nafcorp-ai-intake-settings',
                'embedded'            => true,
                'kbNonce'             => wp_create_nonce( 'nafcorp_kb_nonce' ),
                'selectedProvider'    => nafcorp_get_ai_provider( $settings ),
                'activeProvider'      => nafcorp_get_active_ai_provider( $settings ),
                'hasXaiManagementKey' => '' !== nafcorp_get_xai_management_api_key_plain(),
                'providerTools'       => array(),
                'strings'             => nafcorp_admin_settings_strings(),
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_builder_assets' ) ) {
    function nafcorp_builder_assets() {
        if ( 'nafcorp-ai-intake-settings' !== nafcorp_app_current_page() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        wp_enqueue_media();
        nafcorp_builder_knowledge_assets();
        $file = dirname( __DIR__, 2 ) . '/assets/js/admin-builder.js';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-builder', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-builder.js', array(), $ver, true );
        wp_localize_script(
            'nafcorp-admin-builder',
            'nafcorpBuilder',
            array(
                'steps'    => array_map(
                    static function ( $s ) {
                        return $s['title'];
                    },
                    nafcorp_builder_steps()
                ),
                'template' => '' !== nafcorp_template_editing_id() ? nafcorp_template_editing_id() : nafcorp_template_active_id(),
                'strings'  => array(
                    'unsaved'     => __( 'Unsaved changes', 'plug-chatbot' ),
                    'saved'       => __( 'All changes saved', 'plug-chatbot' ),
                    /* translators: %s: name of the next step. */
                    'next'        => __( 'Next: %s', 'plug-chatbot' ),
                    'chooseImage' => __( 'Choose a profile image', 'plug-chatbot' ),
                    'useImage'    => __( 'Use this image', 'plug-chatbot' ),
                    'leave'       => __( 'You have unsaved changes. Leave anyway?', 'plug-chatbot' ),
                    'voice'       => __( 'AI-generated voice', 'plug-chatbot' ),
                    'online'      => __( 'Online', 'plug-chatbot' ),
                    'searching'   => __( 'Searching…', 'plug-chatbot' ),
                    'noProducts'  => __( 'No products found. Try other words.', 'plug-chatbot' ),
                    'outOfStock'  => __( 'Out of stock', 'plug-chatbot' ),
                ),
                'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
                'storeNonce' => wp_create_nonce( 'nafcorp_store_try' ),
            )
        );
    }
}
add_action( 'admin_enqueue_scripts', 'nafcorp_builder_assets' );

/* ------------------------------------------------------------------ small render helpers */

if ( ! function_exists( 'nafcorp_builder_card_open' ) ) {
    /**
     * Open a builder card with a title, help text and a fold.
     */
    function nafcorp_builder_card_open( $icon, $title, $text = '', $tone = '' ) {
        ?>
        <details class="nafcorp-ui-card nafcorp-ui-bcard" open>
            <summary class="nafcorp-ui-bcard-head">
                <span class="nafcorp-ui-card-icon<?php echo $tone ? ' is-' . esc_attr( $tone ) : ''; ?>" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( $icon, 16 ), nafcorp_kses_ui_allowed() ); ?></span>
                <span class="nafcorp-ui-bcard-title"><strong><?php echo esc_html( $title ); ?></strong><?php if ( $text ) : ?><small><?php echo esc_html( $text ); ?></small><?php endif; ?></span>
                <span class="nafcorp-ui-bcard-fold" aria-hidden="true"></span>
            </summary>
            <div class="nafcorp-ui-bcard-body">
        <?php
    }

    function nafcorp_builder_card_close() {
        echo '</div></details>';
    }
}

if ( ! function_exists( 'nafcorp_builder_switch' ) ) {
    function nafcorp_builder_switch( $name, $checked, $title, $text = '', $attrs = '' ) {
        $id = 'nafcorp-b-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
        ?>
        <div class="nafcorp-ui-switch-row">
            <span>
                <label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $title ); ?></strong></label>
                <?php if ( $text ) : ?><small><?php echo esc_html( $text ); ?></small><?php endif; ?>
            </span>
            <span class="nafcorp-ui-switch">
                <input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?> <?php echo esc_attr( $attrs ); ?>>
                <span aria-hidden="true"></span>
            </span>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_builder_count' ) ) {
    /**
     * "0 / 700" character counter for a field.
     */
    function nafcorp_builder_count( $for, $max ) {
        echo '<span class="nafcorp-ui-charcount" data-count-for="' . esc_attr( $for ) . '" data-max="' . (int) $max . '"></span>';
    }
}

if ( ! function_exists( 'nafcorp_builder_choice' ) ) {
    /**
     * Radio cards.
     *
     * @param array $options value => array( label, description ).
     */
    function nafcorp_builder_choice( $name, $options, $value, $class = '' ) {
        echo '<div class="nafcorp-ui-choices ' . esc_attr( $class ) . '" role="radiogroup">';
        foreach ( $options as $key => $opt ) {
            $label = is_array( $opt ) ? $opt[0] : $opt;
            $desc  = is_array( $opt ) && isset( $opt[1] ) ? $opt[1] : '';
            ?>
            <label class="nafcorp-ui-choice">
                <input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( (string) $value, (string) $key ); ?>>
                <span><strong><?php echo esc_html( $label ); ?></strong><?php if ( $desc ) : ?><small><?php echo esc_html( $desc ); ?></small><?php endif; ?></span>
            </label>
            <?php
        }
        echo '</div>';
    }
}

/* ------------------------------------------------------------------ page */

if ( ! function_exists( 'nafcorp_app_render_builder' ) ) {
    function nafcorp_app_render_builder() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $s        = get_option( 'nafcorp_ai_intake_settings', array() );
        $s        = is_array( $s ) ? $s : array();
        $steps    = nafcorp_builder_steps();
        $current  = nafcorp_builder_current_step();
        $editing  = nafcorp_template_editing_id();
        $tpl_id   = '' !== $editing ? $editing : nafcorp_template_active_id();
        $tpl      = nafcorp_template_get( $tpl_id );
        $provider = nafcorp_get_ai_provider( $s );
        $color    = sanitize_hex_color( (string) ( $s['primary_color'] ?? '#1DFF85' ) );
        $color    = $color ? $color : '#1DFF85';
        $position = nafcorp_sanitize_allowed_key( (string) ( $s['position'] ?? 'right' ), array( 'right', 'left', 'top_right', 'top_left' ), 'right' );
        $avatar   = (int) nafcorp_setting( $s, 'avatar_id' );
        $avatar_u = $avatar > 0 ? (string) wp_get_attachment_image_url( $avatar, 'thumbnail' ) : '';
        $starters = isset( $s['starters'] ) && is_array( $s['starters'] ) ? $s['starters'] : array();

        nafcorp_app_open_page(
            'nafcorp-ai-intake-settings',
            array(
                'stock_removed' => array( 'success', __( 'Request removed.', 'plug-chatbot' ) ),
                'saved' => array( 'success', '' !== $editing ? __( 'Template saved. It is not live until you set it as active.', 'plug-chatbot' ) : __( 'Saved. Your live chatbot is updated.', 'plug-chatbot' ) ),
            )
        );

        if ( function_exists( 'nafcorp_template_settings_notice' ) ) {
            nafcorp_template_settings_notice();
        }

        if ( ! nafcorp_is_provider_configured( 'openai', $s ) && ! nafcorp_is_provider_configured( 'xai', $s ) && '' === nafcorp_get_openai_api_key_plain() && '' === nafcorp_get_xai_api_key_plain() ) :
            ?>
            <div class="nafcorp-ui-info">
                <strong><?php esc_html_e( 'Turn on AI first.', 'plug-chatbot' ); ?></strong>
                <?php esc_html_e( 'Use PluginChatBot AI for free (no key needed), or add your own OpenAI or xAI key.', 'plug-chatbot' ); ?>
                <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings' ) ); ?>"><?php esc_html_e( 'Open Settings', 'plug-chatbot' ); ?></a>
            </div>
            <?php
        endif;
        ?>
        <form class="nafcorp-ui-builder" id="nafcorp-builder" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-step="<?php echo esc_attr( $current ); ?>" novalidate>
            <input type="hidden" name="action" value="nafcorp_builder_save">
            <input type="hidden" name="step" value="<?php echo esc_attr( $current ); ?>" data-step-field>
            <?php if ( '' !== $editing ) : ?>
                <input type="hidden" name="nafcorp_template" value="<?php echo esc_attr( $editing ); ?>">
            <?php endif; ?>
            <?php wp_nonce_field( 'nafcorp_builder_save', 'nafcorp_builder_nonce' ); ?>

            <ol class="nafcorp-ui-steps" aria-label="<?php esc_attr_e( 'AI Builder steps', 'plug-chatbot' ); ?>">
                <?php
                $n = 0;
                foreach ( $steps as $key => $step ) :
                    ++$n;
                    ?>
                    <li>
                        <a class="nafcorp-ui-step<?php echo $key === $current ? ' is-current' : ''; ?>" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-settings', array_filter( array( 'step' => $key, 'nafcorp_template' => $editing ) ) ) ); ?>" data-go="<?php echo esc_attr( $key ); ?>"<?php echo $key === $current ? ' aria-current="step"' : ''; ?>>
                            <span class="nafcorp-ui-step-num" aria-hidden="true"><?php echo (int) $n; ?></span>
                            <span class="nafcorp-ui-step-title"><?php echo esc_html( $step['title'] ); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>

            <div class="nafcorp-ui-builder-grid">
                <div class="nafcorp-ui-builder-main">
                    <?php
                    $n = 0;
                    foreach ( $steps as $key => $step ) :
                        ++$n;
                        ?>
                        <section class="nafcorp-ui-bstep<?php echo $key === $current ? ' is-current' : ''; ?>" data-panel="<?php echo esc_attr( $key ); ?>" aria-labelledby="nafcorp-step-<?php echo esc_attr( $key ); ?>">
                            <header class="nafcorp-ui-bstep-head">
                                <span class="nafcorp-ui-bstep-eyebrow">
                                    <?php
                                    /* translators: 1: step number, 2: number of steps. */
                                    echo esc_html( sprintf( __( 'Step %1$d of %2$d', 'plug-chatbot' ), $n, count( $steps ) ) );
                                    ?>
                                </span>
                                <h2 id="nafcorp-step-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $step['heading'] ); ?></h2>
                                <p><?php echo esc_html( $step['text'] ); ?></p>
                            </header>
                            <?php call_user_func( 'nafcorp_builder_step_' . $key, $s, $tpl ); ?>
                        </section>
                    <?php endforeach; ?>
                </div>

                <aside class="nafcorp-ui-preview" aria-label="<?php esc_attr_e( 'Live preview', 'plug-chatbot' ); ?>">
                    <div class="nafcorp-ui-preview-head">
                        <strong><?php esc_html_e( 'Live preview', 'plug-chatbot' ); ?></strong>
                        <span class="nafcorp-ui-pill is-live"><?php esc_html_e( 'Preview', 'plug-chatbot' ); ?></span>
                    </div>
                    <div class="nafcorp-ui-pv-stage" data-pv-position="<?php echo esc_attr( $position ); ?>" style="--pv-color: <?php echo esc_attr( $color ); ?>;">
                        <div class="nafcorp-ui-pv-window" data-pv-window>
                            <div class="nafcorp-ui-pv-header">
                                <span class="nafcorp-ui-pv-avatar" data-pv-avatar<?php echo $avatar_u ? ' style="background-image:url(' . esc_url( $avatar_u ) . ')"' : ''; ?>></span>
                                <span class="nafcorp-ui-pv-id">
                                    <strong data-pv="bot_name"><?php echo esc_html( (string) ( $s['bot_name'] ?? __( 'AI Assistant', 'plug-chatbot' ) ) ); ?></strong>
                                    <small data-pv-status><?php esc_html_e( 'Online', 'plug-chatbot' ); ?><?php echo 'openai' === $provider && ! empty( $s['enable_tts'] ) ? ' · ' . esc_html__( 'AI-generated voice', 'plug-chatbot' ) : ''; ?></small>
                                </span>
                                <span class="nafcorp-ui-pv-x" aria-hidden="true">&times;</span>
                            </div>
                            <div class="nafcorp-ui-pv-body">
                                <div class="nafcorp-ui-pv-msg" data-pv="opening_message"><?php echo esc_html( (string) ( $s['opening_message'] ?? '' ) ); ?></div>
                                <div class="nafcorp-ui-pv-starters" data-pv-starters>
                                    <?php foreach ( array_slice( $starters, 0, 4 ) as $starter ) : ?>
                                        <span><?php echo esc_html( $starter ); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="nafcorp-ui-pv-compose"><span><?php esc_html_e( 'Type your message…', 'plug-chatbot' ); ?></span><i aria-hidden="true"></i></div>
                        </div>
                        <span class="nafcorp-ui-pv-launcher" aria-hidden="true"></span>
                    </div>
                    <p class="nafcorp-ui-help" data-pv-size></p>
                    <p class="nafcorp-ui-help"><?php esc_html_e( 'The preview shows the look only. It does not send messages or use your AI account.', 'plug-chatbot' ); ?></p>
                </aside>
            </div>

            <div class="nafcorp-ui-builder-bar">
                <span class="nafcorp-ui-builder-status" data-status role="status"><?php esc_html_e( 'All changes saved', 'plug-chatbot' ); ?></span>
                <span class="nafcorp-ui-builder-nav">
                    <button type="button" class="nafcorp-ui-btn" data-back><?php esc_html_e( 'Back', 'plug-chatbot' ); ?></button>
                    <button type="button" class="nafcorp-ui-btn" data-next><?php esc_html_e( 'Next', 'plug-chatbot' ); ?></button>
                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php echo '' !== $editing ? esc_html__( 'Save template', 'plug-chatbot' ) : esc_html__( 'Save changes', 'plug-chatbot' ); ?></button>
                </span>
            </div>
        </form>
        <?php
        nafcorp_app_close_page();
    }
}

/* ------------------------------------------------------------------ step 1: basics */

if ( ! function_exists( 'nafcorp_builder_step_basics' ) ) {
    function nafcorp_builder_step_basics( $s, $tpl ) {
        $avatar   = (int) nafcorp_setting( $s, 'avatar_id' );
        $avatar_u = $avatar > 0 ? (string) wp_get_attachment_image_url( $avatar, 'thumbnail' ) : '';
        $starters = isset( $s['starters'] ) && is_array( $s['starters'] ) ? $s['starters'] : array();

        nafcorp_builder_card_open( 'sparkles', __( 'Name and picture', 'plug-chatbot' ), __( 'Visitors see the name and picture at the top of the chat.', 'plug-chatbot' ) );
        ?>
        <div class="nafcorp-ui-fields nafcorp-ui-fields-2">
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-template-name"><?php esc_html_e( 'Template name', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-b-template-name" name="template_name" maxlength="80" value="<?php echo esc_attr( $tpl ? (string) $tpl['name'] : '' ); ?>">
                <span class="nafcorp-ui-help"><?php esc_html_e( 'Only you see this, on the Templates page.', 'plug-chatbot' ); ?></span>
            </p>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-bot-name"><?php esc_html_e( 'Chatbot name', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-b-bot-name" name="bot_name" maxlength="120" value="<?php echo esc_attr( (string) ( $s['bot_name'] ?? '' ) ); ?>" data-preview="bot_name">
                <?php nafcorp_builder_count( 'nafcorp-b-bot-name', 120 ); ?>
            </p>
        </div>
        <div class="nafcorp-ui-field nafcorp-ui-avatar-field">
            <span class="nafcorp-ui-label"><?php esc_html_e( 'Profile image', 'plug-chatbot' ); ?></span>
            <div class="nafcorp-ui-avatar-row">
                <span class="nafcorp-ui-avatar" data-avatar-img<?php echo $avatar_u ? ' style="background-image:url(' . esc_url( $avatar_u ) . ')"' : ''; ?>></span>
                <input type="hidden" name="avatar_id" value="<?php echo (int) $avatar; ?>" data-avatar-id>
                <button type="button" class="nafcorp-ui-btn" data-avatar-pick><?php esc_html_e( 'Choose image', 'plug-chatbot' ); ?></button>
                <button type="button" class="nafcorp-ui-btn" data-avatar-remove<?php echo $avatar ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'plug-chatbot' ); ?></button>
            </div>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'From your Media Library. A square image works best. Shown in the chat header.', 'plug-chatbot' ); ?></span>
        </div>
        <?php
        nafcorp_builder_switch( 'launcher_avatar', (bool) nafcorp_setting( $s, 'launcher_avatar' ), __( 'Show the picture on the chat button', 'plug-chatbot' ), __( 'The round button that opens the chat shows your profile image instead of the chat icon.', 'plug-chatbot' ) );
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'messageCircle', __( 'Greeting', 'plug-chatbot' ), __( 'The first message and the quick questions visitors can tap.', 'plug-chatbot' ), 'blue' );
        ?>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-opening"><?php esc_html_e( 'Opening message', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-opening" name="opening_message" rows="3" maxlength="700" data-preview="opening_message"><?php echo esc_textarea( (string) ( $s['opening_message'] ?? '' ) ); ?></textarea>
            <?php nafcorp_builder_count( 'nafcorp-b-opening', 700 ); ?>
        </p>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-starters"><?php esc_html_e( 'Conversation starters', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-starters" name="conversation_starters" rows="5" data-preview-starters placeholder="<?php echo esc_attr__( "What services do you offer?\nHow much does it cost?\nCan I book a call?", 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( "\n", array_map( 'strval', $starters ) ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'One per line. Up to 6, 120 characters each. The chat shows the first 4.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'globe', __( 'Greetings by page', 'plug-chatbot' ), __( 'A short bubble next to the chat button on chosen pages.', 'plug-chatbot' ), 'green' );
        nafcorp_builder_switch( 'teaser_enabled', (bool) nafcorp_setting( $s, 'teaser_enabled' ), __( 'Greeting bubble on every page', 'plug-chatbot' ), __( 'A short bubble next to the closed chat button invites visitors to ask. A greeting for the page below is shown instead when there is one.', 'plug-chatbot' ) );
        ?>
        <p class="nafcorp-ui-field" data-show-when="teaser_enabled=1">
            <label for="nafcorp-b-teaser"><?php esc_html_e( 'Bubble text', 'plug-chatbot' ); ?></label>
            <input type="text" id="nafcorp-b-teaser" name="teaser_text" maxlength="120" value="<?php echo esc_attr( (string) nafcorp_setting( $s, 'teaser_text' ) ); ?>" placeholder="<?php echo esc_attr( nafcorp_default_teaser_text() ); ?>">
            <?php nafcorp_builder_count( 'nafcorp-b-teaser', 120 ); ?>
        </p>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-greetings"><?php esc_html_e( 'Page and greeting', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-greetings" name="page_greetings" rows="4" placeholder="<?php echo esc_attr__( "/pricing | Questions about our plans? Ask me!\n/contact | Want a quick answer instead?", 'plug-chatbot' ); ?>"><?php echo esc_textarea( nafcorp_page_greetings_text( nafcorp_setting( $s, 'page_greetings' ) ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'One per line: page path | greeting. Up to 10. "/" is the home page only; "/shop" also covers pages under it. The longest match wins. Visitors can close it, and it stays closed for their visit.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ step 2: look */

if ( ! function_exists( 'nafcorp_builder_step_look' ) ) {
    function nafcorp_builder_step_look( $s ) {
        $color    = sanitize_hex_color( (string) ( $s['primary_color'] ?? '#1DFF85' ) );
        $color    = $color ? $color : '#1DFF85';
        $position = nafcorp_sanitize_allowed_key( (string) ( $s['position'] ?? 'right' ), array( 'right', 'left', 'top_right', 'top_left' ), 'right' );
        $size     = (string) nafcorp_setting( $s, 'widget_size' );
        $sizes    = array();
        foreach ( nafcorp_widget_sizes() as $key => $row ) {
            /* translators: 1: width in pixels, 2: height in pixels. */
            $sizes[ $key ] = array( $row[0], sprintf( __( '%1$d × %2$d px', 'plug-chatbot' ), $row[1], $row[2] ) );
        }
        $sizes['custom'] = array( __( 'Custom', 'plug-chatbot' ), __( 'Your own width and height', 'plug-chatbot' ) );

        nafcorp_builder_card_open( 'sparkles', __( 'Brand colour', 'plug-chatbot' ), __( 'Used for the chat header, buttons and your visitor’s messages.', 'plug-chatbot' ) );
        ?>
        <div class="nafcorp-ui-field nafcorp-ui-color">
            <input type="color" value="<?php echo esc_attr( $color ); ?>" aria-label="<?php esc_attr_e( 'Pick a colour', 'plug-chatbot' ); ?>" data-color-picker>
            <input type="text" name="primary_color" maxlength="7" pattern="^#[0-9A-Fa-f]{6}$" value="<?php echo esc_attr( $color ); ?>" data-color-text aria-label="<?php esc_attr_e( 'Colour code', 'plug-chatbot' ); ?>">
        </div>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'contact', __( 'Position', 'plug-chatbot' ), __( 'The corner of the page where the chat button sits.', 'plug-chatbot' ), 'blue' );
        nafcorp_builder_choice(
            'position',
            array(
                'right'     => array( __( 'Bottom right', 'plug-chatbot' ) ),
                'left'      => array( __( 'Bottom left', 'plug-chatbot' ) ),
                'top_right' => array( __( 'Top right', 'plug-chatbot' ) ),
                'top_left'  => array( __( 'Top left', 'plug-chatbot' ) ),
            ),
            $position,
            'is-four'
        );
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'filter', __( 'Chat size', 'plug-chatbot' ), __( 'On computers. On phones the chat always fills the screen.', 'plug-chatbot' ), 'green' );
        nafcorp_builder_choice( 'widget_size', $sizes, isset( $sizes[ $size ] ) ? $size : 'medium', 'is-four' );
        ?>
        <div class="nafcorp-ui-fields nafcorp-ui-fields-2" data-show-when="widget_size=custom">
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-width"><?php esc_html_e( 'Width (320–520 px)', 'plug-chatbot' ); ?></label>
                <input type="number" id="nafcorp-b-width" name="widget_width" min="320" max="520" step="10" value="<?php echo (int) nafcorp_setting( $s, 'widget_width' ); ?>">
            </p>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-height"><?php esc_html_e( 'Height (480–820 px)', 'plug-chatbot' ); ?></label>
                <input type="number" id="nafcorp-b-height" name="widget_height" min="480" max="820" step="10" value="<?php echo (int) nafcorp_setting( $s, 'widget_height' ); ?>">
            </p>
        </div>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'monitor', __( 'Chat window', 'plug-chatbot' ), __( 'How the chat looks and helps when it opens. Visitors can still switch light or dark with the Theme button; their choice is remembered on their device.', 'plug-chatbot' ), 'violet' );
        nafcorp_builder_choice(
            'theme_mode',
            array(
                'dark'  => array( __( 'Dark', 'plug-chatbot' ), __( 'Black chat window', 'plug-chatbot' ) ),
                'light' => array( __( 'Light', 'plug-chatbot' ), __( 'White chat window', 'plug-chatbot' ) ),
                'auto'  => array( __( 'Match the device', 'plug-chatbot' ), __( 'Light or dark, as the visitor’s phone or computer is set', 'plug-chatbot' ) ),
            ),
            nafcorp_sanitize_allowed_key( (string) nafcorp_setting( $s, 'theme_mode' ), array( 'dark', 'light', 'auto' ), 'dark' ),
            'is-three'
        );
        nafcorp_builder_switch( 'follow_ups', (bool) nafcorp_setting( $s, 'follow_ups' ), __( 'Suggest next questions', 'plug-chatbot' ), __( 'Up to 3 buttons under each answer with questions the visitor may ask next, in their language.', 'plug-chatbot' ) );
        nafcorp_builder_switch( 'streaming', (bool) nafcorp_setting( $s, 'streaming' ), __( 'Show answers as they are written', 'plug-chatbot' ), __( 'Words appear one by one instead of all at the end (OpenAI). If your host holds back the answer, the full answer still shows when it is ready.', 'plug-chatbot' ) );
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'thumbsUp', __( 'Feedback from visitors', 'plug-chatbot' ), __( 'Ratings show on the Dashboard; chats rated Bad show under Unhappy in Conversations.', 'plug-chatbot' ), 'amber' );
        nafcorp_builder_switch( 'csat_enabled', (bool) nafcorp_setting( $s, 'csat_enabled' ), __( 'Ask “How was your chat?”', 'plug-chatbot' ), __( 'Bad, Okay or Good, with a reason when it was Bad. Asked once per chat, after at least 2 messages.', 'plug-chatbot' ) );
        ?>
        <div data-show-when="csat_enabled=1">
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-csat-question"><?php esc_html_e( 'Question', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-b-csat-question" name="csat_question" maxlength="120" placeholder="<?php esc_attr_e( 'How was your chat?', 'plug-chatbot' ); ?>" value="<?php echo esc_attr( (string) nafcorp_setting( $s, 'csat_question' ) ); ?>">
                <?php nafcorp_builder_count( 'nafcorp-b-csat-question', 120 ); ?>
            </p>
            <?php
            nafcorp_builder_switch( 'csat_on_end', (bool) nafcorp_setting( $s, 'csat_on_end' ), __( 'When the visitor ends the chat', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'csat_on_team_close', (bool) nafcorp_setting( $s, 'csat_on_team_close' ), __( 'When your team closes a live chat', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'csat_on_channels', (bool) nafcorp_setting( $s, 'csat_on_channels' ), __( 'On WhatsApp, Messenger and Instagram', 'plug-chatbot' ), __( 'When your team closes the chat, the customer gets “Reply 1, 2 or 3”.', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'csat_on_email', (bool) nafcorp_setting( $s, 'csat_on_email' ), __( 'In ticket reply emails', 'plug-chatbot' ), __( 'Your reply email ends with Bad, Okay and Good links.', 'plug-chatbot' ) );
            ?>
        </div>
        <?php
        nafcorp_builder_switch( 'reply_feedback', (bool) nafcorp_setting( $s, 'reply_feedback' ), __( 'Helpful / not helpful buttons under answers', 'plug-chatbot' ), __( 'Visitors can mark each AI answer. The Dashboard shows the share marked helpful.', 'plug-chatbot' ) );
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ step 3: knowledge */

if ( ! function_exists( 'nafcorp_builder_step_knowledge' ) ) {
    function nafcorp_builder_step_knowledge( $s ) {
        $editing = '' !== nafcorp_template_editing_id();
        if ( ! $editing ) {
            nafcorp_kb_overview_render();
        }
        nafcorp_builder_card_open( 'lightbulb', __( 'Knowledge library', 'plug-chatbot' ), __( 'The files this chatbot reads before it answers. Each AI service keeps its own library.', 'plug-chatbot' ) );
        foreach ( array( 'openai' => 'OpenAI', 'xai' => 'Grok (xAI)' ) as $provider => $label ) {
            $key     = 'xai' === $provider ? 'xai_collection_id' : 'openai_vector_store_id';
            $current = isset( $s[ $key ] ) ? (string) $s[ $key ] : '';
            $libs    = nafcorp_builder_libraries( $provider );
            if ( '' !== $current && ! isset( $libs[ $current ] ) ) {
                $libs[ $current ] = __( 'This template', 'plug-chatbot' );
            }
            ?>
            <p class="nafcorp-ui-field" data-provider-only="<?php echo esc_attr( $provider ); ?>">
                <label for="nafcorp-b-lib-<?php echo esc_attr( $provider ); ?>">
                    <?php
                    /* translators: %s: AI service name. */
                    echo esc_html( sprintf( __( '%s library', 'plug-chatbot' ), $label ) );
                    ?>
                </label>
                <input type="hidden" name="<?php echo esc_attr( $key ); ?>_was" value="<?php echo esc_attr( $current ); ?>">
                <select id="nafcorp-b-lib-<?php echo esc_attr( $provider ); ?>" name="<?php echo esc_attr( $key ); ?>">
                    <option value=""><?php esc_html_e( 'None yet (made when you upload the first file)', 'plug-chatbot' ); ?></option>
                    <?php foreach ( $libs as $id => $used_by ) : ?>
                        <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $current, $id ); ?>>
                            <?php
                            /* translators: 1: library id, 2: template names. */
                            echo esc_html( sprintf( __( '%1$s (used by %2$s)', 'plug-chatbot' ), $id, $used_by ) );
                            ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <?php
        }
        ?>
        <p class="nafcorp-ui-help">
            <?php
            echo $editing
                ? esc_html__( 'Files can only be added to the live chatbot. To add files to this template, set it as active first, or pick a library another template already uses.', 'plug-chatbot' )
                : esc_html__( 'A new library is made when you add the first file below.', 'plug-chatbot' );
            ?>
        </p>
        <?php
        nafcorp_builder_card_close();


        nafcorp_builder_card_open( 'zap', __( 'Answering tools', 'plug-chatbot' ), __( 'How the AI may use your files.', 'plug-chatbot' ), 'blue' );
        foreach ( array( 'openai', 'xai' ) as $provider ) {
            echo '<div data-provider-only="' . esc_attr( $provider ) . '">';
            nafcorp_builder_switch( $provider . '_enable_file_search', nafcorp_get_provider_tool_setting( $provider, 'file_search', $s ), __( 'Search your files', 'plug-chatbot' ), __( 'The AI checks your library before answering questions about your business.', 'plug-chatbot' ) );
            nafcorp_builder_switch( $provider . '_enable_code_interpreter', nafcorp_get_provider_tool_setting( $provider, 'code_interpreter', $s ), __( 'Analyse files and calculations', 'plug-chatbot' ), __( 'For tables and sums. Only site admins get it while testing, because it costs more.', 'plug-chatbot' ) );
            echo '</div>';
        }
        ?>
        <p class="nafcorp-ui-warn" data-show-when="answer_mode=strict"><?php esc_html_e( 'Strict mode is on (Behaviour step). Without a library and file search, the chatbot can only answer from its instructions.', 'plug-chatbot' ); ?></p>
        <?php
        nafcorp_builder_card_close();

        if ( ! $editing ) {
            require_once __DIR__ . '/settings-page.php';
            echo '<div class="nafcorp-kb-embed" id="nafcorp-kb-files-card" data-kb-embed>';
            nafcorp_admin_render_knowledge( $s, true );
            echo '</div>';
            echo '<div id="nafcorp-kb-site-card">';
            nafcorp_kbs_render();
            echo '</div><div id="nafcorp-kb-web-card">';
            nafcorp_kbw_render();
            echo '</div>';
        }
    }
}

/* ------------------------------------------------------------------ step 4: store */

if ( ! function_exists( 'nafcorp_builder_step_store' ) ) {
    function nafcorp_builder_step_store( $s ) {
        if ( ! nafcorp_store_active() ) {
            nafcorp_builder_card_open( 'tag', __( 'Products in the chat', 'plug-chatbot' ), __( 'Product cards, Add to cart, comparisons and offers.', 'plug-chatbot' ), 'amber' );
            ?>
            <div class="nafcorp-ui-soon">
                <span class="nafcorp-ui-pill"><?php esc_html_e( 'Needs WooCommerce', 'plug-chatbot' ); ?></span>
                <p><?php esc_html_e( 'This step is for online stores that use WooCommerce. WooCommerce is not active on this site, so there is nothing to set up here.', 'plug-chatbot' ); ?></p>
            </div>
            <?php
            nafcorp_builder_card_close();
            return;
        }

        $store  = nafcorp_store_settings( $s );
        $offers = $store['offers'];
        $shown  = count( $offers ) + 1;
        while ( count( $offers ) < 5 ) {
            $offers[] = array( 'title' => '', 'code' => '', 'note' => '', 'when' => 'always', 'min_spend' => 0, 'keyword' => '', 'ends_on' => '', 'active' => true );
        }

        nafcorp_builder_card_open( 'tag', __( 'Products in the chat', 'plug-chatbot' ), __( 'The chatbot searches your WooCommerce products and shows them as cards with price, picture and buttons.', 'plug-chatbot' ) );
        nafcorp_builder_switch( 'store_enabled', $store['enabled'], __( 'Show products in the chat', 'plug-chatbot' ), __( 'Product search runs on this site. Your AI service only sees product names and prices.', 'plug-chatbot' ) );
        ?>
        <div data-show-when="store_enabled=1">
            <?php
            nafcorp_builder_switch( 'store_add_to_cart', $store['add_to_cart'], __( 'Add to cart button', 'plug-chatbot' ), __( 'For simple products that are in stock.', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'store_show_out_of_stock', $store['show_out_of_stock'], __( 'Show products that are out of stock', 'plug-chatbot' ) );
            ?>
            <div class="nafcorp-ui-field nafcorp-ui-store-try">
                <label for="nafcorp-b-store-try"><?php esc_html_e( 'Try a search', 'plug-chatbot' ); ?></label>
                <div class="nafcorp-ui-inline">
                    <input type="search" id="nafcorp-b-store-try" placeholder="<?php esc_attr_e( 'For example: red shoes', 'plug-chatbot' ); ?>" data-store-try-input>
                    <button type="button" class="nafcorp-ui-btn" data-store-try><?php esc_html_e( 'Search', 'plug-chatbot' ); ?></button>
                </div>
                <div class="nafcorp-ui-store-results" data-store-results aria-live="polite"></div>
            </div>
        </div>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'package', __( 'Order help', 'plug-chatbot' ), __( 'Customers can ask where their order is and see its status, items, total and tracking link in the chat.', 'plug-chatbot' ), 'blue' );
        nafcorp_builder_switch( 'store_orders', $store['orders'], __( 'Help customers with their orders', 'plug-chatbot' ), __( 'Logged-in customers see their own orders. Anyone else gives the order number and email, and types the 6-digit code we email to that address. The address, phone number and payment details are never shown, and the AI never sees the code. Website chat only.', 'plug-chatbot' ) );
        nafcorp_builder_card_close();

        if ( function_exists( 'nafcorp_stock_admin_card' ) ) {
            nafcorp_stock_admin_card( $store );
        }

        nafcorp_builder_card_open( 'sparkles', __( 'Store offers', 'plug-chatbot' ), __( 'Up to 5 discount codes the chatbot may share. It never makes up a code.', 'plug-chatbot' ), 'green' );
        ?>
        <div class="nafcorp-ui-offers" data-show-when="store_enabled=1">
            <?php foreach ( $offers as $i => $offer ) : ?>
                <?php $base = 'store_offers[' . (int) $i . ']'; ?>
                <fieldset class="nafcorp-ui-offer" <?php echo $i >= $shown ? 'hidden data-extra-offer' : ''; ?>>
                    <legend>
                        <?php /* translators: %d: offer number. */ echo esc_html( sprintf( __( 'Offer %d', 'plug-chatbot' ), $i + 1 ) ); ?>
                        <label class="nafcorp-ui-offer-on"><input type="checkbox" name="<?php echo esc_attr( $base ); ?>[active]" value="1" <?php checked( $offer['active'] ); ?>> <?php esc_html_e( 'On', 'plug-chatbot' ); ?></label>
                    </legend>
                    <div class="nafcorp-ui-fields nafcorp-ui-fields-2">
                        <p class="nafcorp-ui-field"><label><?php esc_html_e( 'Title', 'plug-chatbot' ); ?><input type="text" name="<?php echo esc_attr( $base ); ?>[title]" maxlength="80" value="<?php echo esc_attr( $offer['title'] ); ?>" placeholder="<?php echo esc_attr( 0 === $i ? __( '10% off your first order', 'plug-chatbot' ) : '' ); ?>"></label></p>
                        <p class="nafcorp-ui-field"><label><?php esc_html_e( 'Code', 'plug-chatbot' ); ?><input type="text" name="<?php echo esc_attr( $base ); ?>[code]" maxlength="30" value="<?php echo esc_attr( $offer['code'] ); ?>" placeholder="<?php echo esc_attr( 0 === $i ? 'WELCOME10' : '' ); ?>"></label></p>
                    </div>
                    <p class="nafcorp-ui-field"><label><?php esc_html_e( 'Short note (optional)', 'plug-chatbot' ); ?><input type="text" name="<?php echo esc_attr( $base ); ?>[note]" maxlength="140" value="<?php echo esc_attr( $offer['note'] ); ?>"></label></p>
                    <div class="nafcorp-ui-fields nafcorp-ui-fields-3">
                        <p class="nafcorp-ui-field"><label><?php esc_html_e( 'When to share', 'plug-chatbot' ); ?>
                            <select name="<?php echo esc_attr( $base ); ?>[when]">
                                <option value="always" <?php selected( $offer['when'], 'always' ); ?>><?php esc_html_e( 'When it fits', 'plug-chatbot' ); ?></option>
                                <option value="min_spend" <?php selected( $offer['when'], 'min_spend' ); ?>><?php esc_html_e( 'Spending at least…', 'plug-chatbot' ); ?></option>
                                <option value="keyword" <?php selected( $offer['when'], 'keyword' ); ?>><?php esc_html_e( 'Visitor mentions a word', 'plug-chatbot' ); ?></option>
                            </select>
                        </label></p>
                        <p class="nafcorp-ui-field"><label><?php esc_html_e( 'Amount or word', 'plug-chatbot' ); ?><input type="text" name="<?php echo esc_attr( $base ); ?>[rule]" maxlength="40" value="<?php echo esc_attr( 'min_spend' === $offer['when'] ? (string) $offer['min_spend'] : $offer['keyword'] ); ?>"></label></p>
                        <p class="nafcorp-ui-field"><label><?php esc_html_e( 'Last day (optional)', 'plug-chatbot' ); ?><input type="date" name="<?php echo esc_attr( $base ); ?>[ends_on]" value="<?php echo esc_attr( $offer['ends_on'] ); ?>"></label></p>
                    </div>
                </fieldset>
            <?php endforeach; ?>
            <?php if ( $shown < 5 ) : ?>
                <button type="button" class="nafcorp-ui-btn" data-add-offer><?php esc_html_e( '+ Add another offer', 'plug-chatbot' ); ?></button>
            <?php endif; ?>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'An offer needs a title and a code (3–30 letters, numbers, - or _). Create the same code as a coupon in WooCommerce so it works at checkout.', 'plug-chatbot' ); ?></p>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ step 5: behaviour */

if ( ! function_exists( 'nafcorp_builder_step_behaviour' ) ) {
    function nafcorp_builder_step_behaviour( $s ) {
        $provider = nafcorp_get_ai_provider( $s );
        $max      = (int) ( $s['max_tokens'] ?? 512 );
        $lengths  = nafcorp_reply_lengths();
        $length   = isset( $lengths[ $max ] ) ? (string) $max : 'custom';

        nafcorp_builder_card_open( 'zap', __( 'AI service and model', 'plug-chatbot' ), __( 'Uses your own API key from Settings.', 'plug-chatbot' ) );
        ?>
        <div class="nafcorp-ui-choices is-two" role="radiogroup">
            <?php foreach ( array( 'openai' => 'OpenAI', 'xai' => 'Grok (xAI)' ) as $key => $label ) : ?>
                <label class="nafcorp-ui-choice">
                    <input type="radio" name="ai_provider" value="<?php echo esc_attr( $key ); ?>" <?php checked( $provider, $key ); ?>>
                    <span>
                        <strong><?php echo esc_html( $label ); ?></strong>
                        <small>
                            <?php
                            if ( 'openai' === $key && nafcorp_platform_in_use() ) {
                                esc_html_e( 'PluginChatBot AI (free, no key)', 'plug-chatbot' );
                            } elseif ( '' !== ( 'xai' === $key ? nafcorp_get_xai_api_key_plain() : nafcorp_get_own_openai_api_key() ) ) {
                                esc_html_e( 'Key saved', 'plug-chatbot' );
                            } else {
                                esc_html_e( 'No key yet: add it in Settings', 'plug-chatbot' );
                            }
                            ?>
                        </small>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php
        foreach ( array( 'openai', 'xai' ) as $p ) :
            $key    = 'xai' === $p ? nafcorp_get_xai_api_key_plain() : nafcorp_get_openai_api_key_plain();
            $models = '' !== $key ? ( 'xai' === $p ? nafcorp_get_xai_models_cached( $key ) : nafcorp_get_openai_models_cached( $key ) ) : array();
            $model  = nafcorp_get_provider_model( $p, $s );
            if ( '' !== $model && ! in_array( $model, $models, true ) ) {
                $models[] = $model;
            }
            ?>
            <p class="nafcorp-ui-field" data-provider-only="<?php echo esc_attr( $p ); ?>">
                <label for="nafcorp-b-model-<?php echo esc_attr( $p ); ?>"><?php esc_html_e( 'Model', 'plug-chatbot' ); ?></label>
                <select id="nafcorp-b-model-<?php echo esc_attr( $p ); ?>" name="<?php echo esc_attr( $p ); ?>_model" data-model-select>
                    <option value=""><?php esc_html_e( 'Choose a model', 'plug-chatbot' ); ?></option>
                    <?php foreach ( array_unique( $models ) as $m ) : ?>
                        <option value="<?php echo esc_attr( $m ); ?>" <?php selected( $model, $m ); ?>><?php echo esc_html( $m ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
        <?php endforeach; ?>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'messageCircle', __( 'Instructions', 'plug-chatbot' ), __( 'Tell the chatbot about your business and how to help.', 'plug-chatbot' ), 'blue' );
        ?>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-prompt"><?php esc_html_e( 'System instruction', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-prompt" name="system_prompt" rows="7" maxlength="8000"><?php echo esc_textarea( (string) ( $s['system_prompt'] ?? '' ) ); ?></textarea>
            <?php nafcorp_builder_count( 'nafcorp-b-prompt', 8000 ); ?>
        </p>
        <?php nafcorp_builder_switch( 'enable_guardrails', ! empty( $s['enable_guardrails'] ), __( 'Keep it on topic', 'plug-chatbot' ), __( 'Stops attempts to reveal its instructions or pull it away from your business.', 'plug-chatbot' ) ); ?>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-guard"><?php esc_html_e( 'Guardrails', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-guard" name="guardrail_prompt" rows="4" maxlength="5000" placeholder="<?php echo esc_attr__( 'Never promise delivery dates. Never give medical advice.', 'plug-chatbot' ); ?>"><?php echo esc_textarea( (string) ( $s['guardrail_prompt'] ?? '' ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Things it must never do or say.', 'plug-chatbot' ); ?></span>
        </p>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-fallback"><?php esc_html_e( 'Fallback message', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-fallback" name="fallback_message" rows="2" maxlength="600" placeholder="<?php echo esc_attr( nafcorp_default_fallback() ); ?>"><?php echo esc_textarea( (string) nafcorp_setting( $s, 'fallback_message' ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'What it says when it does not know. Leave empty for the default. These replies show on the Dashboard as unanswered questions.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'filter', __( 'How it answers', 'plug-chatbot' ), '', 'green' );
        ?>
        <span class="nafcorp-ui-label"><?php esc_html_e( 'Answer mode', 'plug-chatbot' ); ?></span>
        <?php nafcorp_builder_choice( 'answer_mode', nafcorp_answer_modes(), (string) nafcorp_setting( $s, 'answer_mode' ), 'is-three' ); ?>
        <span class="nafcorp-ui-label"><?php esc_html_e( 'Tone', 'plug-chatbot' ); ?></span>
        <?php nafcorp_builder_choice( 'tone', nafcorp_tones(), (string) nafcorp_setting( $s, 'tone' ), 'is-three' ); ?>
        <span class="nafcorp-ui-label"><?php esc_html_e( 'Reply length', 'plug-chatbot' ); ?></span>
        <?php
        $length_options = array();
        foreach ( $lengths as $tokens => $label ) {
            /* translators: %d: number of tokens. */
            $length_options[ $tokens ] = array( $label, sprintf( __( 'Up to %d tokens', 'plug-chatbot' ), $tokens ) );
        }
        $length_options['custom'] = array( __( 'Custom', 'plug-chatbot' ), __( '64 to 4096 tokens', 'plug-chatbot' ) );
        nafcorp_builder_choice( 'reply_length', $length_options, $length, 'is-four' );
        ?>
        <p class="nafcorp-ui-field nafcorp-ui-narrow" data-show-when="reply_length=custom">
            <label for="nafcorp-b-tokens"><?php esc_html_e( 'Tokens', 'plug-chatbot' ); ?></label>
            <input type="number" id="nafcorp-b-tokens" name="max_tokens" min="64" max="4096" step="16" value="<?php echo (int) $max; ?>">
        </p>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-temp"><?php esc_html_e( 'Creativity', 'plug-chatbot' ); ?> <output data-temp-out><?php echo esc_html( number_format_i18n( (float) ( $s['temperature'] ?? 0.7 ), 1 ) ); ?></output></label>
            <input type="range" id="nafcorp-b-temp" name="temperature" min="0" max="1" step="0.1" value="<?php echo esc_attr( (string) ( $s['temperature'] ?? 0.7 ) ); ?>">
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Lower is more predictable. Reasoning models (gpt-5, o-series) ignore this.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'thumbsUp', __( 'Safety and voice', 'plug-chatbot' ), __( 'OpenAI only.', 'plug-chatbot' ), 'amber' );
        ?>
        <div data-provider-only="openai">
            <?php nafcorp_builder_switch( 'enable_moderation', ! empty( $s['enable_moderation'] ), __( 'Extra content safety', 'plug-chatbot' ), __( 'OpenAI checks each visitor message before the chatbot replies.', 'plug-chatbot' ) ); ?>
            <?php nafcorp_builder_switch( 'enable_tts', ! empty( $s['enable_tts'] ), __( 'Voice replies', 'plug-chatbot' ), __( 'Visitors can listen to replies. Visitors are told the voice is AI-generated.', 'plug-chatbot' ), 'data-preview-voice' ); ?>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-voice"><?php esc_html_e( 'Voice', 'plug-chatbot' ); ?></label>
                <select id="nafcorp-b-voice" name="voice">
                    <?php foreach ( nafcorp_builder_voices() as $key => $desc ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) ( $s['voice'] ?? 'alloy' ), $key ); ?>><?php echo esc_html( ucfirst( $key ) . ' — ' . $desc ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-tts-model"><?php esc_html_e( 'Voice model', 'plug-chatbot' ); ?></label>
                <select id="nafcorp-b-tts-model" name="tts_model">
                    <?php foreach ( nafcorp_tts_models() as $key => $desc ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) nafcorp_setting( $s, 'tts_model' ), $key ); ?>><?php echo esc_html( $desc ); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'Fast and High quality have fewer voices. Ballad, Verse, Marin and Cedar always use Natural.', 'plug-chatbot' ); ?></span>
            </p>
        </div>
        <p class="nafcorp-ui-help" data-provider-only="xai"><?php esc_html_e( 'Extra content safety and voice replies need OpenAI. Your choices are kept for when you switch back.', 'plug-chatbot' ); ?></p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_business_card( $s );
        nafcorp_builder_appointments_card( $s );
    }
}

if ( ! function_exists( 'nafcorp_builder_business_card' ) ) {
    function nafcorp_builder_business_card( $s ) {
        $p   = nafcorp_business_profile_normalize( (array) nafcorp_setting( $s, 'business_profile' ) );
        $raw = (array) nafcorp_setting( $s, 'business_profile' );
        if ( ! isset( $raw['hours'] ) ) {
            // A new profile starts Monday to Friday, 9 to 5.
            foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri' ) as $day ) {
                $p['hours'][ $day ] = array( array( 'open' => '09:00', 'close' => '17:00' ) );
            }
        }
        $special = array();
        foreach ( $p['special'] as $row ) {
            $special[] = $row['date'] . ' | ' . $row['name'] . ' | ' . ( $row['closed'] ? 'closed' : $row['open'] . '-' . $row['close'] );
        }

        nafcorp_builder_card_open( 'clock', __( 'Business profile', 'plug-chatbot' ), __( 'Opening hours, holidays and contact details. The chatbot works out "open now" itself and never guesses.', 'plug-chatbot' ), 'blue' );
        nafcorp_builder_switch( 'business[enabled]', ! empty( $p['enabled'] ), __( 'Use a business profile', 'plug-chatbot' ), __( 'Also sets the office hours on the Dashboard.', 'plug-chatbot' ), 'data-business-toggle' );
        ?>
        <div class="nafcorp-ui-business" data-show-when="business[enabled]=1">
            <p class="nafcorp-ui-field nafcorp-ui-narrow">
                <label for="nafcorp-b-tz"><?php esc_html_e( 'Time zone', 'plug-chatbot' ); ?></label>
                <select id="nafcorp-b-tz" name="business[timezone]">
                    <?php foreach ( timezone_identifiers_list() as $tz ) : ?>
                        <option value="<?php echo esc_attr( $tz ); ?>" <?php selected( $p['timezone'], $tz ); ?>><?php echo esc_html( str_replace( '_', ' ', $tz ) ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <table class="nafcorp-ui-hours">
                <caption class="screen-reader-text"><?php esc_html_e( 'Weekly hours', 'plug-chatbot' ); ?></caption>
                <tbody>
                <?php foreach ( nafcorp_week_days() as $day => $label ) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html( $label ); ?></th>
                        <td>
                            <?php $allday = nafcorp_hours_is_allday( $p['hours'][ $day ] ?? array() ); ?>
                            <label class="nafcorp-ui-allday"><input type="checkbox" name="business[allday][<?php echo esc_attr( $day ); ?>]" value="1" data-allday <?php checked( $allday ); ?>> <?php esc_html_e( 'Open 24 hours', 'plug-chatbot' ); ?></label>
                            <span class="nafcorp-ui-periods" data-periods<?php echo $allday ? ' hidden' : ''; ?>>
                            <?php
                            for ( $i = 0; $i < 3; $i++ ) :
                                $period = $allday ? array( 'open' => '', 'close' => '' ) : ( $p['hours'][ $day ][ $i ] ?? array( 'open' => '', 'close' => '' ) );
                                $empty  = '' === $period['open'];
                                ?>
                                <span class="nafcorp-ui-period"<?php echo $i > 0 && $empty ? ' data-extra-period hidden' : ''; ?>>
                                    <input type="time" name="business[hours][<?php echo esc_attr( $day ); ?>][<?php echo (int) $i; ?>][open]" value="<?php echo esc_attr( $period['open'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day name. */ __( '%s opens', 'plug-chatbot' ), $label ) ); ?>">
                                    <span aria-hidden="true">–</span>
                                    <input type="time" name="business[hours][<?php echo esc_attr( $day ); ?>][<?php echo (int) $i; ?>][close]" value="<?php echo esc_attr( $period['close'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day name. */ __( '%s closes', 'plug-chatbot' ), $label ) ); ?>">
                                </span>
                            <?php endfor; ?>
                            <button type="button" class="button-link" data-add-period><?php esc_html_e( '+ Add hours', 'plug-chatbot' ); ?></button>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Leave a day empty when closed. Up to 3 periods a day, for example a lunch break. Tick Open 24 hours for a day you never close.', 'plug-chatbot' ); ?></span>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-special"><?php esc_html_e( 'Holidays and special days', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-special" name="business_special" rows="3" placeholder="<?php echo esc_attr__( "2026-12-25 | Christmas Day | closed\n2026-12-24 | Christmas Eve | 09:00-13:00", 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( "\n", $special ) ); ?></textarea>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'One per line: date | name | closed, or hours like 09:00-13:00. Up to 50.', 'plug-chatbot' ); ?></span>
            </p>
            <div class="nafcorp-ui-fields nafcorp-ui-fields-2">
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-b-address"><?php esc_html_e( 'Address', 'plug-chatbot' ); ?></label>
                    <textarea id="nafcorp-b-address" name="business[address]" rows="2" maxlength="300"><?php echo esc_textarea( $p['address'] ); ?></textarea>
                </p>
                <div class="nafcorp-ui-fields">
                    <p class="nafcorp-ui-field">
                        <label for="nafcorp-b-phone"><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></label>
                        <input type="text" id="nafcorp-b-phone" name="business[phone]" maxlength="40" value="<?php echo esc_attr( $p['phone'] ); ?>">
                    </p>
                    <p class="nafcorp-ui-field">
                        <label for="nafcorp-b-map"><?php esc_html_e( 'Map link', 'plug-chatbot' ); ?></label>
                        <input type="text" id="nafcorp-b-map" name="business[map_url]" maxlength="500" placeholder="https://maps.google.com/…" value="<?php echo esc_attr( $p['map_url'] ); ?>">
                    </p>
                </div>
            </div>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

if ( ! function_exists( 'nafcorp_builder_appt_staff_row' ) ) {
    /**
     * A staff member and their optional weekly booking hours.
     *
     * @param string $index Row key.
     * @param array  $staff Staff settings.
     */
    function nafcorp_builder_appt_staff_row( $index, $staff = array() ) {
        $name         = (string) ( $staff['name'] ?? '' );
        $active       = array_key_exists( 'active', $staff ) ? ! empty( $staff['active'] ) : true;
        $custom_hours = ! empty( $staff['custom_hours'] );
        $hours        = isset( $staff['hours'] ) && is_array( $staff['hours'] ) ? $staff['hours'] : nafcorp_appt_clean_hours( array() );
        ?>
        <fieldset class="nafcorp-ui-staff-card" data-appt-staff-row>
            <legend><?php esc_html_e( 'Staff member', 'plug-chatbot' ); ?></legend>
            <button type="button" class="button-link nafcorp-ui-staff-remove" data-remove-appt-staff><?php esc_html_e( 'Remove', 'plug-chatbot' ); ?></button>
            <input type="hidden" name="appointments[staff][<?php echo esc_attr( $index ); ?>][id]" value="<?php echo esc_attr( (string) ( $staff['id'] ?? '' ) ); ?>">
            <p class="nafcorp-ui-field">
                <label for="nafcorp-appt-staff-name-<?php echo esc_attr( $index ); ?>"><?php esc_html_e( 'Name', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-appt-staff-name-<?php echo esc_attr( $index ); ?>" name="appointments[staff][<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $name ); ?>" maxlength="60" required>
            </p>
            <label class="nafcorp-ui-staff-option">
                <input type="checkbox" name="appointments[staff][<?php echo esc_attr( $index ); ?>][active]" value="1" <?php checked( $active ); ?>>
                <?php esc_html_e( 'Available for new bookings', 'plug-chatbot' ); ?>
            </label>
            <label class="nafcorp-ui-staff-option">
                <input type="checkbox" name="appointments[staff][<?php echo esc_attr( $index ); ?>][custom_hours]" value="1" <?php checked( $custom_hours ); ?>>
                <?php esc_html_e( 'Set individual availability', 'plug-chatbot' ); ?>
            </label>
            <div class="nafcorp-ui-staff-hours" data-show-when="appointments[staff][<?php echo esc_attr( $index ); ?>][custom_hours]=1">
                <span class="nafcorp-ui-label"><?php esc_html_e( 'Individual weekly hours', 'plug-chatbot' ); ?></span>
                <table class="nafcorp-ui-hours">
                    <caption class="screen-reader-text"><?php esc_html_e( 'Individual weekly hours', 'plug-chatbot' ); ?></caption>
                    <tbody>
                    <?php foreach ( nafcorp_week_days() as $day => $label ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html( $label ); ?></th>
                            <td>
                                <?php
                                for ( $i = 0; $i < 3; $i++ ) :
                                    $period = $hours[ $day ][ $i ] ?? array( 'open' => '', 'close' => '' );
                                    $empty  = '' === $period['open'];
                                    ?>
                                    <span class="nafcorp-ui-period"<?php echo $i > 0 && $empty ? ' data-extra-period hidden' : ''; ?>>
                                        <input type="time" name="appointments[staff][<?php echo esc_attr( $index ); ?>][hours][<?php echo esc_attr( $day ); ?>][<?php echo (int) $i; ?>][open]" value="<?php echo esc_attr( $period['open'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: day name, 2: staff name. */ __( '%1$s bookings start for %2$s', 'plug-chatbot' ), $label, $name ) ); ?>">
                                        <span aria-hidden="true">–</span>
                                        <input type="time" name="appointments[staff][<?php echo esc_attr( $index ); ?>][hours][<?php echo esc_attr( $day ); ?>][<?php echo (int) $i; ?>][close]" value="<?php echo esc_attr( $period['close'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: day name, 2: staff name. */ __( '%1$s bookings end for %2$s', 'plug-chatbot' ), $label, $name ) ); ?>">
                                    </span>
                                <?php endfor; ?>
                                <button type="button" class="button-link" data-add-period><?php esc_html_e( '+ Add hours', 'plug-chatbot' ); ?></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'These hours are limited to the business booking hours above. Leave a day empty when this staff member is unavailable.', 'plug-chatbot' ); ?></span>
            </div>
        </fieldset>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_builder_appointments_card' ) ) {
    /**
     * Appointments: services, hours and booking rules for this chatbot.
     */
    function nafcorp_builder_appointments_card( $s ) {
        $a        = nafcorp_appt_normalize( (array) nafcorp_setting( $s, 'appointments' ), $s );
        $services = array();
        foreach ( $a['services'] as $row ) {
            $services[] = $row['name'] . ' | ' . $row['minutes'];
        }
        $selects = array(
            /* translators: %d: number of minutes. */
            'slot_minutes'     => array( 'slot', __( 'Start times every', 'plug-chatbot' ), __( '%d minutes', 'plug-chatbot' ) ),
            /* translators: %d: number of minutes. */
            'buffer_minutes'   => array( 'buffer', __( 'Gap between appointments', 'plug-chatbot' ), __( '%d minutes', 'plug-chatbot' ) ),
            /* translators: %d: number of hours. */
            'min_notice_hours' => array( 'notice', __( 'Book at least', 'plug-chatbot' ), __( '%d hours ahead', 'plug-chatbot' ) ),
            /* translators: %d: number of days. */
            'days_ahead'       => array( 'ahead', __( 'Book up to', 'plug-chatbot' ), __( '%d days ahead', 'plug-chatbot' ) ),
            /* translators: %d: number of hours. */
            'remind_hours'     => array( 'remind', __( 'Reminder email (when visitor emails are on)', 'plug-chatbot' ), __( '%d hours before', 'plug-chatbot' ) ),
        );

        nafcorp_builder_card_open( 'calendar', __( 'Appointments', 'plug-chatbot' ), __( 'Visitors book a free day and time in the chat. Bookings show on the Appointments page.', 'plug-chatbot' ), 'green' );
        nafcorp_builder_switch( 'appointments[enabled]', $a['enabled'], __( 'Let visitors book appointments', 'plug-chatbot' ), __( 'When off, the chatbot does not offer or take bookings.', 'plug-chatbot' ) );
        ?>
        <div class="nafcorp-ui-appt" data-show-when="appointments[enabled]=1">
            <?php
            $problems = nafcorp_appt_problems( $a );
            foreach ( $problems as $problem ) :
                ?>
                <p class="nafcorp-ui-warn"><?php echo esc_html( $problem ); ?></p>
            <?php endforeach; ?>
            <span class="nafcorp-ui-label"><?php esc_html_e( 'New bookings', 'plug-chatbot' ); ?></span>
            <?php
            nafcorp_builder_choice(
                'appointments[confirm_mode]',
                array(
                    'approve' => array( __( 'I approve each one', 'plug-chatbot' ), __( 'Bookings wait for your OK on the Appointments page.', 'plug-chatbot' ) ),
                    'auto'    => array( __( 'Book straight away', 'plug-chatbot' ), __( 'Free times are booked as soon as the visitor confirms.', 'plug-chatbot' ) ),
                ),
                $a['confirm_mode'],
                'is-two'
            );
            ?>
            <div class="nafcorp-ui-fields nafcorp-ui-fields-2">
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-b-appt-services"><?php esc_html_e( 'Services', 'plug-chatbot' ); ?></label>
                    <textarea id="nafcorp-b-appt-services" name="appointments_services" rows="4" placeholder="<?php echo esc_attr__( "Haircut | 45\nConsultation | 30", 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( "\n", $services ) ); ?></textarea>
                    <span class="nafcorp-ui-help"><?php esc_html_e( 'One per line: name | minutes (10 to 480). Up to 10. Leave empty to book one kind of appointment.', 'plug-chatbot' ); ?></span>
                </p>
                <div class="nafcorp-ui-fields">
                    <p class="nafcorp-ui-field">
                        <label for="nafcorp-b-appt-length"><?php esc_html_e( 'Length without a service (minutes)', 'plug-chatbot' ); ?></label>
                        <input type="number" id="nafcorp-b-appt-length" name="appointments[default_minutes]" min="10" max="480" step="5" value="<?php echo (int) $a['default_minutes']; ?>">
                    </p>
                    <p class="nafcorp-ui-field">
                        <label for="nafcorp-b-appt-tz"><?php esc_html_e( 'Time zone', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-b-appt-tz" name="appointments[timezone]">
                            <?php if ( ! in_array( $a['timezone'], timezone_identifiers_list(), true ) ) : ?>
                                <option value="<?php echo esc_attr( $a['timezone'] ); ?>" selected><?php echo esc_html( 'UTC' === $a['timezone'] ? 'UTC' : 'UTC' . $a['timezone'] ); ?></option>
                            <?php endif; ?>
                            <?php foreach ( timezone_identifiers_list() as $tz ) : ?>
                                <option value="<?php echo esc_attr( $tz ); ?>" <?php selected( $a['timezone'], $tz ); ?>><?php echo esc_html( str_replace( '_', ' ', $tz ) ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                </div>
            </div>
            <span class="nafcorp-ui-label"><?php esc_html_e( 'Booking hours', 'plug-chatbot' ); ?></span>
            <table class="nafcorp-ui-hours">
                <caption class="screen-reader-text"><?php esc_html_e( 'Booking hours', 'plug-chatbot' ); ?></caption>
                <tbody>
                <?php foreach ( nafcorp_week_days() as $day => $label ) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html( $label ); ?></th>
                        <td>
                            <?php
                            for ( $i = 0; $i < 3; $i++ ) :
                                $period = $a['hours'][ $day ][ $i ] ?? array( 'open' => '', 'close' => '' );
                                $empty  = '' === $period['open'];
                                ?>
                                <span class="nafcorp-ui-period"<?php echo $i > 0 && $empty ? ' data-extra-period hidden' : ''; ?>>
                                    <input type="time" name="appointments[hours][<?php echo esc_attr( $day ); ?>][<?php echo (int) $i; ?>][open]" value="<?php echo esc_attr( $period['open'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day name. */ __( '%s bookings start', 'plug-chatbot' ), $label ) ); ?>">
                                    <span aria-hidden="true">–</span>
                                    <input type="time" name="appointments[hours][<?php echo esc_attr( $day ); ?>][<?php echo (int) $i; ?>][close]" value="<?php echo esc_attr( $period['close'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day name. */ __( '%s bookings end', 'plug-chatbot' ), $label ) ); ?>">
                                </span>
                            <?php endfor; ?>
                            <button type="button" class="button-link" data-add-period><?php esc_html_e( '+ Add hours', 'plug-chatbot' ); ?></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Leave a day empty when nobody can book. An appointment must end before the period ends.', 'plug-chatbot' ); ?></span>
            <span class="nafcorp-ui-label"><?php esc_html_e( 'Appointment staff', 'plug-chatbot' ); ?></span>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'If you do not add staff, bookings use the existing shared calendar. Active staff can use the business hours above or have their own weekly hours.', 'plug-chatbot' ); ?></p>
            <div class="nafcorp-ui-staff-list" data-appt-staff-list data-next-index="<?php echo (int) count( $a['staff'] ); ?>">
                <?php foreach ( $a['staff'] as $index => $staff ) : ?>
                    <?php nafcorp_builder_appt_staff_row( (string) $index, $staff ); ?>
                <?php endforeach; ?>
            </div>
            <template data-appt-staff-template><?php nafcorp_builder_appt_staff_row( '__INDEX__' ); ?></template>
            <button type="button" class="button" data-add-appt-staff><?php esc_html_e( '+ Add staff member', 'plug-chatbot' ); ?></button>
            <div class="nafcorp-ui-fields nafcorp-ui-fields-3">
                <?php foreach ( $selects as $key => $select ) : ?>
                    <p class="nafcorp-ui-field">
                        <label for="nafcorp-b-appt-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $select[1] ); ?></label>
                        <select id="nafcorp-b-appt-<?php echo esc_attr( $key ); ?>" name="appointments[<?php echo esc_attr( $key ); ?>]">
                            <?php foreach ( nafcorp_appt_choices( $select[0] ) as $value ) : ?>
                                <option value="<?php echo (int) $value; ?>" <?php selected( (int) $a[ $key ], $value ); ?>>
                                    <?php
                                    if ( 'remind_hours' === $key && 0 === $value ) {
                                        esc_html_e( 'No reminder', 'plug-chatbot' );
                                    } elseif ( 'buffer_minutes' === $key && 0 === $value ) {
                                        esc_html_e( 'No gap', 'plug-chatbot' );
                                    } elseif ( 'min_notice_hours' === $key && 0 === $value ) {
                                        esc_html_e( 'Any time', 'plug-chatbot' );
                                    } else {
                                        echo esc_html( sprintf( $select[2], $value ) );
                                    }
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                <?php endforeach; ?>
            </div>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-appt-closed"><?php esc_html_e( 'Closed dates', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-appt-closed" name="appointments_closed" rows="2" placeholder="2026-12-25&#10;2026-12-26"><?php echo esc_textarea( implode( "\n", $a['closed_dates'] ) ); ?></textarea>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'One date per line (YYYY-MM-DD). Up to 60. Nobody can book on these days.', 'plug-chatbot' ); ?></span>
            </p>
            <?php
            nafcorp_builder_switch( 'appointments[ask_phone]', $a['ask_phone'], __( 'Ask for a phone number', 'plug-chatbot' ), __( 'Name and email are always asked.', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'appointments[visitor_changes]', $a['visitor_changes'], __( 'Visitors can change or cancel', 'plug-chatbot' ), __( 'In the chat, and with the link in their email when visitor emails are on, until the "book at least" time before the appointment.', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'appointments[email_visitor]', $a['email_visitor'], __( 'Email the visitor', 'plug-chatbot' ), __( 'When a booking is received, accepted, declined, changed or cancelled, and a reminder before the time. Each email has Add to calendar and a change or cancel link.', 'plug-chatbot' ) );
            nafcorp_builder_switch( 'appointments[email_team]', $a['email_team'], __( 'Email the team', 'plug-chatbot' ), __( 'When a visitor books, changes or cancels. Sent to the team email addresses in Settings, Email & logs.', 'plug-chatbot' ) );
            ?>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ step 6: leads */

if ( ! function_exists( 'nafcorp_builder_step_leads' ) ) {
    function nafcorp_builder_step_leads( $s ) {
        nafcorp_builder_card_open( 'userPlus', __( 'Visitor details', 'plug-chatbot' ), __( 'Ask for a name and email so your team can follow up. Phone is optional.', 'plug-chatbot' ) );
        nafcorp_builder_switch( 'visitor_capture_enabled', ! empty( $s['visitor_capture_enabled'] ), __( 'Collect visitor details', 'plug-chatbot' ) );
        ?>
        <span class="nafcorp-ui-label"><?php esc_html_e( 'When to ask', 'plug-chatbot' ); ?></span>
        <?php
        nafcorp_builder_choice(
            'visitor_capture_mode',
            array(
                'chat' => array( __( 'During the chat', 'plug-chatbot' ), __( 'Softer: the chatbot asks when it fits.', 'plug-chatbot' ) ),
                'form' => array( __( 'Before the chat', 'plug-chatbot' ), __( 'A short form before the first message.', 'plug-chatbot' ) ),
            ),
            (string) ( $s['visitor_capture_mode'] ?? 'chat' ),
            'is-two'
        );
        ?>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-capture"><?php esc_html_e( 'Message shown to visitors', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-capture" name="visitor_capture_prompt" rows="3" maxlength="1000"><?php echo esc_textarea( (string) ( $s['visitor_capture_prompt'] ?? '' ) ); ?></textarea>
        </p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'trendingUp', __( 'Lead score', 'plug-chatbot' ), __( 'Each lead gets a score from 0 to 100 and shows as Hot, Warm or Cold on the Leads page.', 'plug-chatbot' ), 'green' );
        nafcorp_builder_switch( 'lead_score_enabled', (bool) nafcorp_setting( $s, 'lead_score_enabled' ), __( 'Score leads', 'plug-chatbot' ), __( 'Email +15, phone +15, name +5, a budget +20, when they want it up to +20, what they need +10, asked about prices or bookings +10, products or a person +5. Hot is 70 or more, Warm 40 or more. Budget, timeline and need are read from the chat by your AI service after the visitor shares their email.', 'plug-chatbot' ) );
        ?>
        <p class="nafcorp-ui-field">
            <label for="nafcorp-b-questions"><?php esc_html_e( 'Qualifying questions', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-questions" name="qualifying_questions" rows="3" placeholder="<?php echo esc_attr__( "What is your budget?\nWhen do you need it?", 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( "\n", (array) nafcorp_setting( $s, 'qualifying_questions' ) ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'One per line, up to 3. When a visitor shows interest, the chatbot asks them naturally, one at a time.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_card_close();

        $memory = nafcorp_memory_settings( array_merge( $s, array( 'memory_enabled' => true ) ) );
        nafcorp_builder_card_open( 'users', __( 'Visitor memory', 'plug-chatbot' ), __( 'With the visitor’s consent, the chatbot remembers a few details they shared and uses them the next time they chat. Visitors can say “Forget me” at any time.', 'plug-chatbot' ), 'amber' );
        ?>
        <span class="nafcorp-ui-label"><?php esc_html_e( 'Chat summaries', 'plug-chatbot' ); ?></span>
        <?php
        nafcorp_builder_choice(
            'conversation_memory',
            array(
                'off'          => array( __( 'Off', 'plug-chatbot' ), __( 'No summaries.', 'plug-chatbot' ) ),
                'conversation' => array( __( 'This conversation', 'plug-chatbot' ), __( 'In long chats, older messages become a short summary, so the chatbot keeps the thread and uses fewer tokens.', 'plug-chatbot' ) ),
                'visitor'      => array( __( 'Returning visitors', 'plug-chatbot' ), __( 'Also tells the chatbot what a returning visitor asked last time. Only for visitors who agreed to be remembered (turn on Remember returning visitors below).', 'plug-chatbot' ) ),
            ),
            nafcorp_convmem_mode( $s ),
            'is-three'
        );
        ?>
        <p class="nafcorp-ui-help"><?php esc_html_e( 'Summaries are written by your AI service, kept in your WordPress database for the days set below, and deleted with the chat or when the visitor says “Forget me”.', 'plug-chatbot' ); ?></p>
        <?php
        nafcorp_builder_switch( 'memory_enabled', (bool) nafcorp_setting( $s, 'memory_enabled' ), __( 'Remember returning visitors', 'plug-chatbot' ), __( 'Off by default. Details are read from the chat by your AI service and kept in your WordPress database.', 'plug-chatbot' ) );
        ?>
        <div data-show-when="memory_enabled=1">
            <span class="nafcorp-ui-label"><?php esc_html_e( 'Consent', 'plug-chatbot' ); ?></span>
            <?php
            nafcorp_builder_choice(
                'memory_consent_mode',
                array(
                    'opt_in' => array( __( 'Ask first', 'plug-chatbot' ), __( 'Nothing is remembered until the visitor clicks “Remember me”. Recommended.', 'plug-chatbot' ) ),
                    'notice' => array( __( 'Tell them', 'plug-chatbot' ), __( 'Shows the notice with a “Don’t remember me” button. Use only if your privacy policy allows it.', 'plug-chatbot' ) ),
                    'site'   => array( __( 'Your website decides', 'plug-chatbot' ), __( 'Your cookie banner or consent tool turns memory on or off. The chat shows no question.', 'plug-chatbot' ) ),
                ),
                $memory['mode'],
                'is-three'
            );
            ?>
            <div class="nafcorp-ui-help" data-show-when="memory_consent_mode=site">
                <p><?php esc_html_e( 'Ask your website developer to add this to your consent tool. Nothing is remembered until it says yes.', 'plug-chatbot' ); ?></p>
                <code>window.PlugChatBot.setMemoryConsent(true);</code> <code>window.PlugChatBot.setMemoryConsent(false);</code>
                <p><?php esc_html_e( 'If the choice is known before the chat loads, set window.PlugChatBot = { memoryConsent: true } instead.', 'plug-chatbot' ); ?></p>
            </div>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-memory-text"><?php esc_html_e( 'Notice shown to visitors', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-memory-text" name="memory_disclosure" rows="3" maxlength="600" placeholder="<?php echo esc_attr( nafcorp_memory_default_disclosure() ); ?>"><?php echo esc_textarea( (string) nafcorp_setting( $s, 'memory_disclosure' ) ); ?></textarea>
                <?php nafcorp_builder_count( 'nafcorp-b-memory-text', 600 ); ?>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'Leave empty to use the default text. Changing it asks visitors again.', 'plug-chatbot' ); ?></span>
            </p>
            <span class="nafcorp-ui-label"><?php esc_html_e( 'What it may remember', 'plug-chatbot' ); ?></span>
            <div class="nafcorp-ui-checks">
                <?php foreach ( nafcorp_memory_fact_types() as $type => $info ) : ?>
                    <label><input type="checkbox" name="memory_fact_types[]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) nafcorp_setting( $s, 'memory_fact_types' ), true ) ); ?>> <?php echo esc_html( $info['label'] ); ?></label>
                <?php endforeach; ?>
            </div>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'Lead status, email and phone come only from the visitor’s details form and your team on the Leads page, never from the chat. Email and phone are also shared with your AI service when the visitor returns, so tick them only if you need them.', 'plug-chatbot' ); ?></p>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-memory-days"><?php esc_html_e( 'Keep details for', 'plug-chatbot' ); ?></label>
                <select id="nafcorp-b-memory-days" name="memory_retention_days">
                    <?php foreach ( nafcorp_memory_retention_choices() as $days ) : ?>
                        <?php /* translators: %d: number of days. */ ?>
                        <option value="<?php echo esc_attr( $days ); ?>" <?php selected( $days, $memory['days'] ); ?>><?php echo esc_html( sprintf( _n( '%d day', '%d days', $days, 'plug-chatbot' ), $days ) ); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'What they asked about is kept for at most 90 days. Health, money and other sensitive details are never remembered.', 'plug-chatbot' ); ?></span>
            </p>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ step 7: actions */

if ( ! function_exists( 'nafcorp_builder_step_actions' ) ) {
    function nafcorp_builder_step_actions( $s ) {
        $kinds   = nafcorp_skill_kinds();
        $actions = nafcorp_skill_actions();
        $rules   = nafcorp_normalize_skills( nafcorp_setting( $s, 'skills' ) );
        $by_kind = array();
        $custom  = array();
        foreach ( $rules as $rule ) {
            if ( 'custom' === $rule['kind'] ) {
                $custom[] = $rule;
            } else {
                $by_kind[ $rule['kind'] ] = $rule;
            }
        }
        while ( count( $custom ) < 3 ) {
            $custom[] = array( 'kind' => 'custom', 'enabled' => false, 'action' => 'collect_details', 'words' => array(), 'min_spend' => 0 );
        }

        nafcorp_builder_card_open( 'users', __( 'Talk to a person', 'plug-chatbot' ), __( 'Shows a “Talk to a person” button in the chat. When a visitor clicks it, the AI stops answering and the chat waits for your team in Conversations → Waiting.', 'plug-chatbot' ), 'green' );
        nafcorp_builder_switch( 'person_enabled', (bool) nafcorp_setting( $s, 'person_enabled' ), __( 'Show the “Talk to a person” button', 'plug-chatbot' ), __( 'Turn this on only when someone checks Conversations, so visitors are not left waiting. You can hand any chat back to the AI there.', 'plug-chatbot' ) );
        ?>
        <p class="nafcorp-ui-field nafcorp-ui-narrow" data-show-when="person_enabled=1">
            <label for="nafcorp-b-person-label"><?php esc_html_e( 'Button text', 'plug-chatbot' ); ?></label>
            <input type="text" id="nafcorp-b-person-label" name="person_label" maxlength="40" value="<?php echo esc_attr( (string) nafcorp_setting( $s, 'person_label' ) ); ?>" placeholder="<?php esc_attr_e( 'Talk to a person', 'plug-chatbot' ); ?>">
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Up to 40 characters. Leave empty to show "Talk to a person" in the visitor\'s language.', 'plug-chatbot' ); ?></span>
        </p>
        <p class="nafcorp-ui-field" data-show-when="person_enabled=1">
            <label for="nafcorp-b-person-message"><?php esc_html_e( 'Message the visitor sees', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-person-message" name="person_message" rows="2" maxlength="300" placeholder="<?php echo esc_attr( nafcorp_person_message_default() ); ?>"><?php echo esc_textarea( (string) nafcorp_setting( $s, 'person_message' ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Up to 300 characters. Leave empty to use the text shown.', 'plug-chatbot' ); ?></span>
        </p>
        <?php $offer = nafcorp_person_offer_settings( $s ); ?>
        <div class="nafcorp-ui-field" data-show-when="person_enabled=1">
            <span class="nafcorp-ui-label"><?php esc_html_e( 'Offer “Talk to a person” by itself when…', 'plug-chatbot' ); ?></span>
            <div class="nafcorp-ui-checks">
                <?php foreach ( nafcorp_person_offer_triggers() as $trigger => $label ) : ?>
                    <label><input type="checkbox" name="person_offer_triggers[]" value="<?php echo esc_attr( $trigger ); ?>" <?php checked( in_array( $trigger, $offer['triggers'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                <?php endforeach; ?>
            </div>
            <p class="nafcorp-ui-field" data-show-when="person_offer_triggers[]=topics">
                <label for="nafcorp-b-offer-topics"><?php esc_html_e( 'Topics', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-b-offer-topics" name="person_offer_topics" maxlength="600" value="<?php echo esc_attr( implode( ', ', $offer['topics'] ) ); ?>" placeholder="<?php echo esc_attr__( 'refund, complaint, cancel my order', 'plug-chatbot' ); ?>">
                <span class="nafcorp-ui-help"><?php esc_html_e( 'Separate with commas. Up to 20.', 'plug-chatbot' ); ?></span>
            </p>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'The button is highlighted under the reply, at most once every 3 messages. When your team is offline, “Leave a message” is offered instead (if it is on below).', 'plug-chatbot' ); ?></span>
        </div>
        <?php
        $hours = nafcorp_live_chat_hours_clean( nafcorp_setting( $s, 'live_chat_mode' ), nafcorp_setting( $s, 'live_chat_days' ), nafcorp_setting( $s, 'live_chat_start' ), nafcorp_setting( $s, 'live_chat_end' ) );
        ?>
        <fieldset class="nafcorp-ui-field nafcorp-b-hours" data-show-when="person_enabled=1">
            <legend><?php esc_html_e( 'When is your team online?', 'plug-chatbot' ); ?></legend>
            <label><input type="radio" name="live_chat_mode" value="always" <?php checked( 'always', $hours['mode'] ); ?>> <?php esc_html_e( 'Always', 'plug-chatbot' ); ?></label>
            <label><input type="radio" name="live_chat_mode" value="hours" <?php checked( 'hours', $hours['mode'] ); ?>> <?php esc_html_e( 'Only at these times', 'plug-chatbot' ); ?></label>
            <div class="nafcorp-b-hours-row" data-show-when="live_chat_mode=hours">
                <?php foreach ( nafcorp_live_chat_days() as $day => $label ) : ?>
                    <label class="nafcorp-b-day"><input type="checkbox" name="live_chat_days[]" value="<?php echo esc_attr( $day ); ?>" <?php checked( in_array( $day, $hours['days'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                <?php endforeach; ?>
                <label><?php esc_html_e( 'From', 'plug-chatbot' ); ?> <input type="time" name="live_chat_start" value="<?php echo esc_attr( $hours['start'] ); ?>"></label>
                <label><?php esc_html_e( 'To', 'plug-chatbot' ); ?> <input type="time" name="live_chat_end" value="<?php echo esc_attr( $hours['end'] ); ?>"></label>
                <span class="nafcorp-ui-help">
                    <?php
                    /* translators: %s: the site time zone, for example Asia/Dhaka. */
                    echo esc_html( sprintf( __( 'Times are in your site time zone (%s, from Settings → General). Outside these times visitors see “Leave a message” instead.', 'plug-chatbot' ), wp_timezone_string() ) );
                    ?>
                </span>
            </div>
        </fieldset>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'messageCircle', __( 'Continue on other apps', 'plug-chatbot' ), __( 'Buttons in the chat that open WhatsApp, Messenger or Instagram, so visitors can keep talking to you there.', 'plug-chatbot' ), 'green' );
        $continue = (array) nafcorp_setting( $s, 'continue_channels' );
        ?>
        <div class="nafcorp-ui-checks">
            <?php foreach ( nafcorp_meta_channels() as $channel => $label ) : ?>
                <?php $ready = nafcorp_meta_connected( $channel ); ?>
                <label>
                    <input type="checkbox" name="continue_channels[]" value="<?php echo esc_attr( $channel ); ?>" <?php checked( $ready && in_array( $channel, $continue, true ) ); ?> <?php disabled( ! $ready ); ?>>
                    <?php
                    /* translators: %s: WhatsApp, Messenger or Instagram. */
                    echo esc_html( sprintf( __( 'Continue on %s', 'plug-chatbot' ), $label ) );
                    ?>
                    <?php if ( ! $ready ) : ?>
                        <em><?php esc_html_e( '(not connected)', 'plug-chatbot' ); ?></em>
                    <?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <p class="nafcorp-ui-help">
            <?php esc_html_e( 'Only connected apps can be shown.', 'plug-chatbot' ); ?>
            <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-integrations' ) ); ?>"><?php esc_html_e( 'Open Integrations', 'plug-chatbot' ); ?></a>
        </p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'clock', __( 'Your chats', 'plug-chatbot' ), __( 'A list of the visitor’s past chats in the chat window, where they can start a new chat, rename one or remove it from the list.', 'plug-chatbot' ), 'blue' );
        nafcorp_builder_switch( 'chat_list_enabled', (bool) nafcorp_setting( $s, 'chat_list_enabled' ), __( 'Show “Your chats”', 'plug-chatbot' ), __( 'The list is kept in the visitor’s own browser. It needs “Save conversations and leads” on (Settings).', 'plug-chatbot' ) );
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'mail', __( 'Leave a message and Request a call', 'plug-chatbot' ), __( 'When your team is offline, visitors can leave a message, and anyone can ask for a phone call. Each one becomes a ticket in Tickets, and your reply is emailed to the visitor.', 'plug-chatbot' ), 'blue' );
        nafcorp_builder_switch( 'offline_messages_enabled', (bool) nafcorp_setting( $s, 'offline_messages_enabled' ), __( 'Let visitors leave a message or request a call', 'plug-chatbot' ), __( 'The visitor gives their name, email or phone and agrees to be contacted. Your team email addresses (in Settings) get an email for each new ticket.', 'plug-chatbot' ) );
        ?>
        <p class="nafcorp-ui-field" data-show-when="offline_messages_enabled=1">
            <label for="nafcorp-b-offline-text"><?php esc_html_e( 'Text when the team is offline', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-offline-text" name="offline_text" rows="2" maxlength="600" placeholder="<?php echo esc_attr( nafcorp_offline_text_default() ); ?>"><?php echo esc_textarea( (string) nafcorp_setting( $s, 'offline_text' ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Up to 600 characters. Leave empty to use the text shown.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_switch( 'ticket_auto_summary', (bool) nafcorp_setting( $s, 'ticket_auto_summary' ), __( 'Write an AI summary for each new ticket', 'plug-chatbot' ), __( 'Your AI service writes a short summary a few seconds after a ticket comes in, so your team can see what each ticket is about in the Tickets list. Up to 30 a day.', 'plug-chatbot' ) );
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'sparkles', __( 'Skills', 'plug-chatbot' ), __( 'When this happens, do that. The first rule that matches a message is used, for that message only.', 'plug-chatbot' ) );
        echo '<div class="nafcorp-ui-skills">';
        $row = 0;
        foreach ( $kinds as $kind => $info ) {
            if ( 'custom' === $kind ) {
                continue;
            }
            $rule = isset( $by_kind[ $kind ] ) ? $by_kind[ $kind ] : array( 'enabled' => false, 'action' => $info['action'], 'min_spend' => 1000 );
            nafcorp_builder_skill_row( $row++, $kind, $info['label'], $rule, $actions );
        }
        foreach ( $custom as $rule ) {
            nafcorp_builder_skill_row( $row++, 'custom', $kinds['custom']['label'], $rule, $actions );
        }
        echo '</div>';
        ?>
        <p class="nafcorp-ui-help"><?php esc_html_e( 'Offers and product suggestions work when the Store step is on. Offering a person works when "Talk to a person" is on (above). Urgent tickets work when "Leave a message or request a call" is on (above): the visitor sends their details and the ticket is marked urgent for your team.', 'plug-chatbot' ); ?></p>
        <?php
        nafcorp_builder_card_close();

        $appt         = function_exists( 'nafcorp_appt_normalize' ) ? nafcorp_appt_normalize( (array) nafcorp_setting( $s, 'appointments' ), $s ) : array();
        $agent_action = array(
            array(
                'name' => __( 'Book a time', 'plug-chatbot' ),
                'text' => __( 'The visitor picks a free day and time in the chat. Bookings show on the Appointments page.', 'plug-chatbot' ),
                'on'   => ! empty( $appt['enabled'] ),
                'url'  => nafcorp_app_url( 'nafcorp-ai-intake-settings', array_filter( array( 'step' => 'behaviour', 'nafcorp_template' => nafcorp_template_editing_id() ) ) ),
            ),
            array(
                'name' => __( 'Leave a message or request a call', 'plug-chatbot' ),
                'text' => __( 'The visitor sends their details and a ticket opens for your team on the Tickets page.', 'plug-chatbot' ),
                'on'   => (bool) nafcorp_setting( $s, 'offline_messages_enabled' ),
                'url'  => '',
            ),
        );
        nafcorp_builder_card_open( 'zap', __( 'Agent actions', 'plug-chatbot' ), __( 'Things the chatbot can do for the visitor. Each one asks the visitor to confirm their details first.', 'plug-chatbot' ), 'amber' );
        ?>
        <ul class="nafcorp-ui-agent-actions">
            <?php foreach ( $agent_action as $item ) : ?>
                <li>
                    <div>
                        <strong><?php echo esc_html( $item['name'] ); ?></strong>
                        <span><?php echo esc_html( $item['text'] ); ?></span>
                    </div>
                    <span class="nafcorp-ui-pill<?php echo $item['on'] ? ' is-good' : ''; ?>"><?php echo $item['on'] ? esc_html__( 'On', 'plug-chatbot' ) : esc_html__( 'Off', 'plug-chatbot' ); ?></span>
                    <?php if ( '' !== $item['url'] ) : ?>
                        <a class="nafcorp-ui-btn" href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Change', 'plug-chatbot' ); ?></a>
                    <?php else : ?>
                        <span class="nafcorp-ui-agent-where"><?php esc_html_e( 'Switch above', 'plug-chatbot' ); ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
        nafcorp_builder_switch( 'action_ticket', (bool) nafcorp_setting( $s, 'action_ticket' ), __( 'Support ticket with Confirm', 'plug-chatbot' ), __( 'When a visitor reports a problem the chatbot cannot solve, it shows the ticket details in the chat. The ticket opens on the Tickets page only after the visitor presses Confirm.', 'plug-chatbot' ) );
        ?>
        <div class="nafcorp-ui-field">
            <label class="nafcorp-ui-label" for="nafcorp-action-ticket-destination"><?php esc_html_e( 'Send confirmed tickets to', 'plug-chatbot' ); ?></label>
            <select id="nafcorp-action-ticket-destination" name="action_ticket_destination">
                <option value="builtin" <?php selected( 'builtin', nafcorp_setting( $s, 'action_ticket_destination' ) ); ?>><?php esc_html_e( 'PluginChatBot only', 'plug-chatbot' ); ?></option>
                <option value="hubspot" <?php selected( 'hubspot', nafcorp_setting( $s, 'action_ticket_destination' ) ); ?>><?php esc_html_e( 'PluginChatBot and HubSpot', 'plug-chatbot' ); ?></option>
            </select>
            <p class="nafcorp-ui-help">
                <?php esc_html_e( 'This controls whether a HubSpot ticket record is created. Only AI support tickets are sent after the visitor confirms, and the visitor is told before confirming. The WordPress ticket remains saved if HubSpot is unavailable or rejects it. The separate “Add appointments and tickets as notes” setting still controls ticket notes. HubSpot must grant ticket permissions.', 'plug-chatbot' ); ?>
            </p>
        </div>
        <?php
        $hubspot_on = function_exists( 'nafcorp_hubspot_connected' ) && nafcorp_hubspot_connected();
        nafcorp_builder_switch(
            'action_lookup',
            (bool) nafcorp_setting( $s, 'action_lookup' ),
            __( 'Customer look-up in HubSpot', 'plug-chatbot' ),
            $hubspot_on
                ? __( 'Visitors can see their own details from HubSpot (name, status, last contact). A code is emailed to them first, and HubSpot is asked only after they type the right code.', 'plug-chatbot' )
                : __( 'Connect HubSpot on the Integrations page first. Then visitors can see their own details from HubSpot after typing a code that is emailed to them.', 'plug-chatbot' )
        );
        $recent = function_exists( 'nafcorp_action_log_rows' ) ? nafcorp_action_log_rows( 0, 10 ) : array();
        ?>
        <div class="nafcorp-ui-field nafcorp-ui-recent-actions">
            <span class="nafcorp-ui-label"><?php esc_html_e( 'Recent actions', 'plug-chatbot' ); ?></span>
            <?php if ( $recent ) : ?>
                <?php nafcorp_action_log_render( $recent, true ); ?>
            <?php else : ?>
                <p class="nafcorp-ui-help"><?php esc_html_e( 'Nothing yet. Tickets, look-ups and bookings the chatbot does will show here.', 'plug-chatbot' ); ?></p>
            <?php endif; ?>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

if ( ! function_exists( 'nafcorp_builder_skill_row' ) ) {
    function nafcorp_builder_skill_row( $i, $kind, $label, $rule, $actions ) {
        $base = 'skills[' . (int) $i . ']';
        $id   = 'nafcorp-b-skill-' . (int) $i;
        ?>
        <div class="nafcorp-ui-skill">
            <input type="hidden" name="<?php echo esc_attr( $base ); ?>[kind]" value="<?php echo esc_attr( $kind ); ?>">
            <label class="nafcorp-ui-skill-on">
                <input type="checkbox" name="<?php echo esc_attr( $base ); ?>[enabled]" value="1" <?php checked( ! empty( $rule['enabled'] ) ); ?>>
                <span><small><?php esc_html_e( 'When', 'plug-chatbot' ); ?></small><strong><?php echo esc_html( $label ); ?></strong></span>
            </label>
            <?php if ( 'custom' === $kind ) : ?>
                <input type="text" class="nafcorp-ui-skill-words" name="<?php echo esc_attr( $base ); ?>[words]" value="<?php echo esc_attr( implode( ', ', (array) $rule['words'] ) ); ?>" placeholder="<?php esc_attr_e( 'Words, separated by commas', 'plug-chatbot' ); ?>" aria-label="<?php esc_attr_e( 'Words to watch for', 'plug-chatbot' ); ?>">
            <?php elseif ( 'big_buyer' === $kind ) : ?>
                <label class="nafcorp-ui-skill-min">
                    <span><?php esc_html_e( 'or a budget of', 'plug-chatbot' ); ?></span>
                    <input type="number" min="0" step="1" name="<?php echo esc_attr( $base ); ?>[min_spend]" value="<?php echo (int) ( $rule['min_spend'] ? $rule['min_spend'] : 1000 ); ?>">
                </label>
            <?php endif; ?>
            <label class="nafcorp-ui-skill-then">
                <small><?php esc_html_e( 'Then', 'plug-chatbot' ); ?></small>
                <select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $base ); ?>[action]">
                    <?php foreach ( $actions as $key => $action ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $rule['action'], $key ); ?>><?php echo esc_html( $action['label'] . ( $action['ready'] ? '' : ' ' . __( '(later)', 'plug-chatbot' ) ) ); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <?php
    }
}

/* ------------------------------------------------------------------ step 8: install */

if ( ! function_exists( 'nafcorp_builder_step_install' ) ) {
    function nafcorp_builder_step_install( $s, $tpl ) {
        $editing  = '' !== nafcorp_template_editing_id();
        $provider = nafcorp_get_ai_provider( $s );
        $model    = nafcorp_get_provider_model( $provider, $s );
        $lengths  = nafcorp_reply_lengths();
        $max      = (int) ( $s['max_tokens'] ?? 512 );
        $starters = isset( $s['starters'] ) && is_array( $s['starters'] ) ? count( $s['starters'] ) : 0;
        $where    = array(
            'right'     => __( 'Bottom right', 'plug-chatbot' ),
            'left'      => __( 'Bottom left', 'plug-chatbot' ),
            'top_right' => __( 'Top right', 'plug-chatbot' ),
            'top_left'  => __( 'Top left', 'plug-chatbot' ),
        );
        $summary  = array(
            __( 'Template', 'plug-chatbot' )         => $tpl ? $tpl['name'] : '—',
            __( 'Mode', 'plug-chatbot' )             => $editing ? __( 'Saved template (not live)', 'plug-chatbot' ) : __( 'Live on your site', 'plug-chatbot' ),
            __( 'Chatbot name', 'plug-chatbot' )     => (string) ( $s['bot_name'] ?? '' ),
            __( 'Model', 'plug-chatbot' )            => '' !== $model ? $model : __( 'Not chosen', 'plug-chatbot' ),
            __( 'Reply length', 'plug-chatbot' )     => isset( $lengths[ $max ] ) ? $lengths[ $max ] : sprintf( /* translators: %d: tokens. */ __( '%d tokens', 'plug-chatbot' ), $max ),
            __( 'Answer mode', 'plug-chatbot' )      => nafcorp_answer_modes()[ (string) nafcorp_setting( $s, 'answer_mode' ) ][0] ?? '',
            __( 'Position', 'plug-chatbot' )         => $where[ (string) ( $s['position'] ?? 'right' ) ] ?? '',
            __( 'Voice replies', 'plug-chatbot' )    => 'openai' === $provider && ! empty( $s['enable_tts'] ) ? __( 'On', 'plug-chatbot' ) : __( 'Off', 'plug-chatbot' ),
            __( 'Visitor details', 'plug-chatbot' )  => ! empty( $s['visitor_capture_enabled'] ) ? __( 'On', 'plug-chatbot' ) : __( 'Off', 'plug-chatbot' ),
            __( 'Starters', 'plug-chatbot' )         => (string) $starters,
        );

        nafcorp_builder_card_open( 'checkCircle', __( 'Summary', 'plug-chatbot' ), __( 'What this template will do. Save to keep your changes.', 'plug-chatbot' ), 'green' );
        echo '<dl class="nafcorp-ui-summary">';
        foreach ( $summary as $label => $value ) {
            echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
        }
        echo '</dl>';
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'globe', __( 'Where the chat shows', 'plug-chatbot' ), __( 'The floating chat is added to your site automatically. No code needed.', 'plug-chatbot' ) );
        nafcorp_builder_choice(
            'install_mode',
            array(
                'all'    => array( __( 'Every page', 'plug-chatbot' ) ),
                'only'   => array( __( 'Only these pages', 'plug-chatbot' ) ),
                'except' => array( __( 'Every page except these', 'plug-chatbot' ) ),
            ),
            (string) nafcorp_setting( $s, 'install_mode' ),
            'is-three'
        );
        ?>
        <p class="nafcorp-ui-field" data-show-when="install_mode=only,except">
            <label for="nafcorp-b-paths"><?php esc_html_e( 'Pages', 'plug-chatbot' ); ?></label>
            <textarea id="nafcorp-b-paths" name="install_paths" rows="4" placeholder="<?php echo esc_attr__( "/\n/pricing\n/shop", 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( "\n", (array) nafcorp_setting( $s, 'install_paths' ) ) ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'One page path per line, up to 50. "/" is the home page only; "/shop" also covers pages under it; "/blog*" covers anything starting with /blog.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'messageCircle', __( 'Shortcode', 'plug-chatbot' ), __( 'Put the chat inside a page instead.', 'plug-chatbot' ), 'blue' );
        ?>
        <p><code class="nafcorp-ui-code">[nafcorp_ai_intake]</code></p>
        <p class="nafcorp-ui-help"><?php esc_html_e( 'Add it with a Shortcode block. Pages with the shortcode always show the chat, even if the page is not in the list above.', 'plug-chatbot' ); ?></p>
        <?php
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'globe', __( 'Webflow website', 'plug-chatbot' ), __( 'Embed this live WordPress chatbot on an HTTPS Webflow site.', 'plug-chatbot' ), 'blue' );
        if ( $editing ) {
            ?>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'Webflow uses the live chatbot. Return to the live chatbot to configure its allowed Webflow site and embed code.', 'plug-chatbot' ); ?></p>
            <?php
        } else {
            nafcorp_builder_switch(
                'webflow_embed_enabled',
                ! empty( $s['webflow_embed_enabled'] ),
                __( 'Allow Webflow embedding', 'plug-chatbot' ),
                __( 'Only the HTTPS site origins listed below can load this chatbot.', 'plug-chatbot' )
            );
            ?>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-webflow-origins"><?php esc_html_e( 'Allowed Webflow site origins', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-webflow-origins" name="webflow_embed_origins" rows="4" placeholder="https://your-site.webflow.io&#10;https://www.example.com"><?php echo esc_textarea( implode( "\n", (array) ( $s['webflow_embed_origins'] ?? array() ) ) ); ?></textarea>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'Enter one full HTTPS origin per line, including your webflow.io staging origin if you use it. Up to 10 origins; no paths or wildcards.', 'plug-chatbot' ); ?></span>
            </p>
            <?php
            $embed_code = nafcorp_webflow_embed_code();
            ?>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-webflow-code"><?php esc_html_e( 'Webflow embed code', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-webflow-code" rows="3" readonly><?php echo esc_textarea( $embed_code ); ?></textarea>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'Save these settings, then paste this code in Webflow Site settings > Custom code > Footer code and publish the site. Webflow requires a plan that supports custom code. The widget and conversations are served and stored by this WordPress site.', 'plug-chatbot' ); ?></span>
            </p>
            <?php
        }
        nafcorp_builder_card_close();

        nafcorp_builder_card_open( 'globe', __( 'Wix website', 'plug-chatbot' ), __( 'Show this chatbot on your Wix website too.', 'plug-chatbot' ), 'blue' );
        if ( $editing ) {
            ?>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'Wix uses the live chatbot. Go back to the live chatbot to add your Wix website and get the code.', 'plug-chatbot' ); ?></p>
            <?php
        } else {
            nafcorp_builder_switch(
                'wix_embed_enabled',
                ! empty( $s['wix_embed_enabled'] ),
                __( 'Show the chat on Wix', 'plug-chatbot' ),
                __( 'Only the Wix website addresses listed below can load this chatbot.', 'plug-chatbot' )
            );
            ?>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-wix-origins"><?php esc_html_e( 'Your Wix website addresses', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-wix-origins" name="wix_embed_origins" rows="3" placeholder="https://www.example.com&#10;https://example.com"><?php echo esc_textarea( implode( "\n", (array) ( $s['wix_embed_origins'] ?? array() ) ) ); ?></textarea>
                <span class="nafcorp-ui-help"><?php esc_html_e( 'One address per line, starting with https://. Use the domain connected to your Wix site, and add it with and without www if both open your site. Up to 10 addresses; no page paths.', 'plug-chatbot' ); ?></span>
            </p>
            <p class="nafcorp-ui-field">
                <label for="nafcorp-b-wix-code"><?php esc_html_e( 'Wix embed code', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-b-wix-code" rows="3" readonly><?php echo esc_textarea( nafcorp_webflow_embed_code() ); ?></textarea>
            </p>
            <ol class="nafcorp-ui-help">
                <li><?php esc_html_e( 'Save these settings.', 'plug-chatbot' ); ?></li>
                <li><?php esc_html_e( 'In your Wix dashboard, open Settings > Custom code and click Add Custom Code.', 'plug-chatbot' ); ?></li>
                <li><?php esc_html_e( 'Paste the code, choose All pages and Load code once, and place it in Body - end.', 'plug-chatbot' ); ?></li>
                <li><?php esc_html_e( 'Click Apply, then publish your Wix site.', 'plug-chatbot' ); ?></li>
            </ol>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'Wix only allows custom code on sites with a Premium plan and a connected domain. Do not use the Embed HTML element: it runs inside a frame and cannot show the chat button. Chats and settings stay in this plugin.', 'plug-chatbot' ); ?></p>
            <?php
        }
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ save */

if ( ! function_exists( 'nafcorp_builder_post' ) ) {
    /**
     * A posted text value. Callers check the nonce first.
     */
    function nafcorp_builder_post( $key, $default = '', $multiline = false ) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked in nafcorp_builder_handle_save.
        if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
            return $default;
        }
        $value = $multiline ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return $value;
    }
}

if ( ! function_exists( 'nafcorp_builder_field_names' ) ) {
    /**
     * Every field the AI Builder form sends. Only these are read on save.
     *
     * @return string[]
     */
    function nafcorp_builder_field_names() {
        return array(
            'ai_provider',
            'answer_mode',
            'appointments_closed',
            'appointments_services',
            'avatar_id',
            'bot_name',
            'business_special',
            'conversation_starters',
            'csat_enabled',
            'csat_on_channels',
            'csat_on_email',
            'csat_on_end',
            'csat_on_team_close',
            'csat_question',
            'enable_guardrails',
            'enable_moderation',
            'enable_tts',
            'fallback_message',
            'follow_ups',
            'guardrail_prompt',
            'install_mode',
            'install_paths',
            'lead_score_enabled',
            'live_chat_end',
            'live_chat_mode',
            'live_chat_start',
            'max_tokens',
            'conversation_memory',
            'memory_consent_mode',
            'memory_disclosure',
            'memory_enabled',
            'memory_retention_days',
            'offline_messages_enabled',
            'ticket_auto_summary',
            'action_ticket',
            'action_ticket_destination',
            'action_lookup',
            'offline_text',
            'openai_model',
            'opening_message',
            'page_greetings',
            'teaser_enabled',
            'teaser_text',
            'launcher_avatar',
            'person_enabled',
            'continue_channels',
            'chat_list_enabled',
            'person_offer_triggers',
            'person_offer_topics',
            'person_message',
            'person_label',
            'position',
            'primary_color',
            'qualifying_questions',
            'reply_feedback',
            'reply_length',
            'store_add_to_cart',
            'store_enabled',
            'store_orders',
            'store_stock_alerts',
            'store_show_out_of_stock',
            'streaming',
            'system_prompt',
            'temperature',
            'theme_mode',
            'tone',
            'visitor_capture_enabled',
            'visitor_capture_mode',
            'visitor_capture_prompt',
            'voice',
            'webflow_embed_enabled',
            'webflow_embed_origins',
            'wix_embed_enabled',
            'wix_embed_origins',
            'tts_model',
            'widget_height',
            'widget_size',
            'widget_width',
            'xai_model',
            'openai_vector_store_id',
            'openai_vector_store_id_was',
            'xai_collection_id',
            'xai_collection_id_was',
            'openai_enable_file_search',
            'openai_enable_code_interpreter',
            'xai_enable_file_search',
            'xai_enable_code_interpreter',
            'appointments',
            'business',
            'memory_fact_types',
            'skills',
            'store_offers',
            'live_chat_days',
        );
    }
}

if ( ! function_exists( 'nafcorp_builder_clean_value' ) ) {
    /**
     * Clean one posted AI Builder value (lists are cleaned item by item).
     * Web addresses keep their %-codes; other text is cleaned as text.
     *
     * @param mixed  $value Unslashed value.
     * @param string $key   Field name.
     * @return mixed
     */
    function nafcorp_builder_clean_value( $value, $key = '' ) {
        if ( is_array( $value ) ) {
            $out = array();
            foreach ( $value as $k => $v ) {
                $out[ is_int( $k ) ? $k : sanitize_key( $k ) ] = nafcorp_builder_clean_value( $v, (string) $k );
            }
            return $out;
        }
        if ( ! is_scalar( $value ) ) {
            return '';
        }
        return 'url' === substr( (string) $key, -3 ) ? esc_url_raw( (string) $value ) : sanitize_textarea_field( (string) $value );
    }
}

if ( ! function_exists( 'nafcorp_builder_request' ) ) {
    /**
     * The AI Builder form fields, read by name and cleaned at the read.
     *
     * @param array|null $source Fields to read (tests); null = $_POST, read key by key (the caller checked the nonce).
     * @return array
     */
    function nafcorp_builder_request( $source = null ) {
        $out = array();
        foreach ( nafcorp_builder_field_names() as $key ) {
            if ( null === $source ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checks the nonce first.
                if ( isset( $_POST[ $key ] ) ) {
                    // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- one listed field, cleaned in nafcorp_builder_clean_value().
                    $out[ $key ] = nafcorp_builder_clean_value( wp_unslash( $_POST[ $key ] ), $key );
                }
            } elseif ( isset( $source[ $key ] ) ) {
                $out[ $key ] = nafcorp_builder_clean_value( wp_unslash( $source[ $key ] ), $key );
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_builder_sanitize' ) ) {
    /**
     * Apply the posted AI Builder fields to a settings array.
     *
     * @param array $settings Current settings.
     * @param array $post     Unslashed $_POST.
     * @return array
     */
    function nafcorp_builder_sanitize( $settings, $post ) {
        $text = static function ( $key, $default = '' ) use ( $post ) {
            return isset( $post[ $key ] ) && ! is_array( $post[ $key ] ) ? sanitize_text_field( (string) $post[ $key ] ) : $default;
        };
        $area = static function ( $key ) use ( $post ) {
            return isset( $post[ $key ] ) && ! is_array( $post[ $key ] ) ? sanitize_textarea_field( (string) $post[ $key ] ) : '';
        };
        $on   = static function ( $key ) use ( $post ) {
            return isset( $post[ $key ] ) && '1' === (string) $post[ $key ];
        };

        // Basics.
        $settings['bot_name']        = nafcorp_cut( $text( 'bot_name' ), 120 );
        $settings['opening_message'] = nafcorp_cut( $area( 'opening_message' ), 700 );
        $settings['starters']        = nafcorp_clean_lines( $area( 'conversation_starters' ), 6, 120 );
        $settings['page_greetings']  = nafcorp_parse_page_greetings( $area( 'page_greetings' ) );
        $settings['teaser_enabled']  = $on( 'teaser_enabled' );
        $settings['teaser_text']     = nafcorp_cut( $text( 'teaser_text' ), 120 );
        $settings['launcher_avatar'] = $on( 'launcher_avatar' );
        $avatar                      = absint( $text( 'avatar_id', '0' ) );
        $settings['avatar_id']       = $avatar > 0 && wp_attachment_is_image( $avatar ) ? $avatar : 0;

        // Look.
        $color                     = sanitize_hex_color( $text( 'primary_color' ) );
        $settings['primary_color'] = $color ? $color : '#1DFF85';
        $settings['position']      = nafcorp_sanitize_allowed_key( $text( 'position', 'right' ), array( 'right', 'left', 'top_right', 'top_left' ), 'right' );
        $settings['widget_size']   = nafcorp_sanitize_allowed_key( $text( 'widget_size', 'medium' ), array( 'small', 'medium', 'large', 'custom' ), 'medium' );
        $settings['csat_enabled']       = $on( 'csat_enabled' );
        $settings['csat_question']      = nafcorp_cut( trim( $text( 'csat_question', '' ) ), 120 );
        $settings['csat_on_end']        = $on( 'csat_on_end' );
        $settings['csat_on_team_close'] = $on( 'csat_on_team_close' );
        $settings['csat_on_channels']   = $on( 'csat_on_channels' );
        $settings['csat_on_email']      = $on( 'csat_on_email' );
        $settings['reply_feedback']     = $on( 'reply_feedback' );
        $settings['follow_ups']         = $on( 'follow_ups' );
        $settings['streaming']          = $on( 'streaming' );
        $settings['theme_mode']         = nafcorp_sanitize_allowed_key( $text( 'theme_mode', 'dark' ), array( 'dark', 'light', 'auto' ), 'dark' );
        $width                     = (int) round( (int) $text( 'widget_width', '400' ) / 10 ) * 10;
        $height                    = (int) round( (int) $text( 'widget_height', '680' ) / 10 ) * 10;
        $settings['widget_width']  = max( 320, min( 520, $width ) );
        $settings['widget_height'] = max( 480, min( 820, $height ) );

        // Knowledge.
        foreach ( array( 'openai_vector_store_id', 'xai_collection_id' ) as $key ) {
            $posted = nafcorp_validate_remote_resource_id( $text( $key ) );
            // Unchanged in the form: keep the saved value, because adding the
            // first file on this page can make a new library meanwhile.
            if ( $posted !== nafcorp_validate_remote_resource_id( $text( $key . '_was' ) ) ) {
                $settings[ $key ] = $posted;
            } else {
                $settings[ $key ] = nafcorp_validate_remote_resource_id( (string) ( $settings[ $key ] ?? '' ) );
            }
        }
        foreach ( array( 'openai', 'xai' ) as $p ) {
            $settings[ $p . '_enable_file_search' ]      = $on( $p . '_enable_file_search' );
            $settings[ $p . '_enable_code_interpreter' ] = $on( $p . '_enable_code_interpreter' );
        }

        // Behaviour.
        $settings['ai_provider']  = nafcorp_sanitize_allowed_key( $text( 'ai_provider', 'openai' ), array( 'openai', 'xai' ), 'openai' );
        $openai_model             = strtolower( $text( 'openai_model' ) );
        $xai_model                = strtolower( $text( 'xai_model' ) );
        $settings['openai_model'] = nafcorp_is_responses_chat_model( $openai_model ) ? $openai_model : '';
        $settings['xai_model']    = nafcorp_is_xai_chat_model( $xai_model ) ? $xai_model : '';
        $settings['model']        = $settings['openai_model'];

        $settings['system_prompt']     = nafcorp_cut( $area( 'system_prompt' ), 8000 );
        $settings['guardrail_prompt']  = nafcorp_cut( $area( 'guardrail_prompt' ), 5000 );
        $settings['enable_guardrails'] = $on( 'enable_guardrails' );
        $settings['fallback_message']  = nafcorp_cut( trim( $area( 'fallback_message' ) ), 600 );
        $settings['answer_mode']       = nafcorp_sanitize_allowed_key( $text( 'answer_mode', 'general' ), array_keys( nafcorp_answer_modes() ), 'general' );
        $settings['tone']              = nafcorp_sanitize_allowed_key( $text( 'tone', 'friendly' ), array_keys( nafcorp_tones() ), 'friendly' );

        $length = $text( 'reply_length', '512' );
        if ( 'custom' !== $length && array_key_exists( (int) $length, nafcorp_reply_lengths() ) ) {
            $settings['max_tokens'] = (int) $length;
        } else {
            $settings['max_tokens'] = max( 64, min( 4096, (int) $text( 'max_tokens', '512' ) ) );
        }
        $temp                    = $text( 'temperature', '0.7' );
        $settings['temperature'] = is_numeric( $temp ) ? max( 0, min( 1, round( (float) $temp, 1 ) ) ) : 0.7;

        $settings['enable_moderation'] = $on( 'enable_moderation' );
        $settings['enable_tts']        = $on( 'enable_tts' );
        $settings['voice']             = nafcorp_sanitize_allowed_key( $text( 'voice', 'alloy' ), nafcorp_get_allowed_tts_voices(), 'alloy' );
        $tts_model                     = $text( 'tts_model', 'gpt-4o-mini-tts' );
        $settings['tts_model']         = isset( nafcorp_tts_models()[ $tts_model ] ) ? $tts_model : 'gpt-4o-mini-tts';

        $business            = isset( $post['business'] ) && is_array( $post['business'] ) ? $post['business'] : array();
        $business['special'] = nafcorp_builder_parse_special_days( $area( 'business_special' ) );
        $settings['business_profile'] = nafcorp_business_profile_normalize( $business );

        // Appointments.
        $appt = isset( $post['appointments'] ) && is_array( $post['appointments'] ) ? $post['appointments'] : array();
        if ( ! isset( $appt['hours'] ) ) {
            $appt['hours'] = array();
        }
        $staff = isset( $appt['staff'] ) && is_array( $appt['staff'] ) ? array_slice( array_values( $appt['staff'] ), 0, 20 ) : array();
        $staff_ids = array();
        foreach ( $staff as &$person ) {
            if ( ! is_array( $person ) || '' === nafcorp_appt_clean_name( $person['name'] ?? '' ) ) {
                continue;
            }
            $id = sanitize_key( (string) ( $person['id'] ?? '' ) );
            if ( ! preg_match( '/^[a-z0-9_-]{1,16}$/', $id ) || isset( $staff_ids[ $id ] ) ) {
                do {
                    $id = nafcorp_appt_new_staff_id();
                } while ( isset( $staff_ids[ $id ] ) );
            }
            $person['id'] = $id;
            $staff_ids[ $id ] = true;
        }
        unset( $person );
        $appt['staff'] = $staff;
        $appt['services'] = array();
        foreach ( nafcorp_clean_lines( $area( 'appointments_services' ), 20, 200 ) as $line ) {
            $parts              = array_map( 'trim', explode( '|', $line ) );
            $appt['services'][] = array(
                'name'    => $parts[0],
                'minutes' => isset( $parts[1] ) && is_numeric( $parts[1] ) ? (int) $parts[1] : 30,
            );
        }
        $appt['closed_dates']     = $area( 'appointments_closed' );
        $appt['visitor_changes']  = ! empty( $appt['visitor_changes'] );
        $appt['email_visitor']    = ! empty( $appt['email_visitor'] );
        $appt['email_team']       = ! empty( $appt['email_team'] );
        $settings['appointments'] = nafcorp_appt_normalize( $appt, $settings );

        // Leads.
        $settings['visitor_capture_enabled'] = $on( 'visitor_capture_enabled' );
        $settings['visitor_capture_mode']    = nafcorp_sanitize_allowed_key( $text( 'visitor_capture_mode', 'chat' ), array( 'chat', 'form' ), 'chat' );
        $settings['visitor_capture_prompt']  = nafcorp_cut( $area( 'visitor_capture_prompt' ), 1000 );
        $settings['lead_score_enabled']      = $on( 'lead_score_enabled' );
        $settings['person_enabled']          = $on( 'person_enabled' );
        $triggers                            = isset( $post['person_offer_triggers'] ) && is_array( $post['person_offer_triggers'] ) ? array_map( 'sanitize_key', $post['person_offer_triggers'] ) : array();
        $settings['person_offer_triggers']   = array_values( array_intersect( array_keys( nafcorp_person_offer_triggers() ), $triggers ) );
        $settings['person_offer_topics']     = implode( ', ', nafcorp_person_offer_clean_topics( $text( 'person_offer_topics' ) ) );
        $settings['chat_list_enabled']       = $on( 'chat_list_enabled' );
        $continue                            = isset( $post['continue_channels'] ) && is_array( $post['continue_channels'] ) ? array_map( 'sanitize_key', $post['continue_channels'] ) : array();
        $settings['continue_channels']       = array_values( array_intersect( array_keys( nafcorp_meta_channels() ), $continue ) );
        $settings['person_message']          = nafcorp_cut( trim( $area( 'person_message' ) ), 300 );
        $settings['person_label']            = nafcorp_cut( trim( $text( 'person_label' ) ), 40 );
        $live_hours                          = nafcorp_live_chat_hours_clean( $text( 'live_chat_mode', 'always' ), isset( $post['live_chat_days'] ) && is_array( $post['live_chat_days'] ) ? array_map( 'sanitize_key', $post['live_chat_days'] ) : array(), $text( 'live_chat_start', '09:00' ), $text( 'live_chat_end', '18:00' ) );
        $settings['live_chat_mode']          = $live_hours['mode'];
        $settings['live_chat_days']          = $live_hours['days'];
        $settings['live_chat_start']         = $live_hours['start'];
        $settings['live_chat_end']           = $live_hours['end'];
        $settings['offline_messages_enabled'] = $on( 'offline_messages_enabled' );
        $settings['ticket_auto_summary']      = $on( 'ticket_auto_summary' );
        $settings['action_ticket']            = $on( 'action_ticket' );
        $settings['action_ticket_destination'] = nafcorp_sanitize_allowed_key( $text( 'action_ticket_destination', 'builtin' ), array( 'builtin', 'hubspot' ), 'builtin' );
        $settings['action_lookup']            = $on( 'action_lookup' );
        $settings['offline_text']            = nafcorp_cut( trim( $area( 'offline_text' ) ), 600 );
        $settings['qualifying_questions']    = nafcorp_clean_lines( $area( 'qualifying_questions' ), 3, 160 );

        // Memory.
        $settings['conversation_memory']   = nafcorp_sanitize_allowed_key( $text( 'conversation_memory', 'conversation' ), array( 'off', 'conversation', 'visitor' ), 'conversation' );
        $settings['memory_enabled']        = $on( 'memory_enabled' );
        $settings['memory_consent_mode']   = nafcorp_sanitize_allowed_key( $text( 'memory_consent_mode', 'opt_in' ), array( 'opt_in', 'notice', 'site' ), 'opt_in' );
        $settings['memory_disclosure']     = nafcorp_cut( trim( $area( 'memory_disclosure' ) ), 600 );
        $days                              = (int) $text( 'memory_retention_days', '90' );
        $settings['memory_retention_days'] = in_array( $days, nafcorp_memory_retention_choices(), true ) ? $days : 90;
        $types                             = isset( $post['memory_fact_types'] ) && is_array( $post['memory_fact_types'] ) ? array_map( 'sanitize_key', $post['memory_fact_types'] ) : array();
        $settings['memory_fact_types']     = array_values( array_intersect( array_keys( nafcorp_memory_fact_types() ), $types ) );

        // Store.
        $settings['store_enabled']           = $on( 'store_enabled' );
        $settings['store_orders']            = $on( 'store_orders' );
        $settings['store_stock_alerts']      = $on( 'store_stock_alerts' );
        $settings['store_add_to_cart']       = $on( 'store_add_to_cart' );
        $settings['store_show_out_of_stock'] = $on( 'store_show_out_of_stock' );
        $offers                              = array();
        foreach ( isset( $post['store_offers'] ) && is_array( $post['store_offers'] ) ? $post['store_offers'] : array() as $offer ) {
            if ( ! is_array( $offer ) ) {
                continue;
            }
            $rule              = isset( $offer['rule'] ) ? sanitize_text_field( (string) $offer['rule'] ) : '';
            $offer['min_spend'] = is_numeric( $rule ) ? (float) $rule : 0;
            $offer['keyword']   = $rule;
            $offer['active']    = ! empty( $offer['active'] );
            $offers[]           = $offer;
        }
        $settings['store_offers'] = nafcorp_store_normalize_offers( $offers );

        // Actions.
        $settings['skills'] = nafcorp_normalize_skills( isset( $post['skills'] ) && is_array( $post['skills'] ) ? array_values( $post['skills'] ) : array() );

        // Install.
        $settings['install_mode']  = nafcorp_sanitize_allowed_key( $text( 'install_mode', 'all' ), array( 'all', 'only', 'except' ), 'all' );
        $paths                     = array();
        foreach ( nafcorp_clean_lines( $area( 'install_paths' ), 50, 200 ) as $line ) {
            $path = nafcorp_clean_path( $line );
            if ( '' !== $path && ! in_array( $path, $paths, true ) ) {
                $paths[] = $path;
            }
        }
        $settings['install_paths'] = $paths;
        $settings['webflow_embed_origins'] = function_exists( 'nafcorp_webflow_normalize_origins' )
            ? nafcorp_webflow_normalize_origins( $area( 'webflow_embed_origins' ) )
            : array();
        $settings['webflow_embed_enabled'] = $on( 'webflow_embed_enabled' ) && ! empty( $settings['webflow_embed_origins'] );
        $settings['wix_embed_origins']     = function_exists( 'nafcorp_webflow_normalize_origins' )
            ? nafcorp_webflow_normalize_origins( $area( 'wix_embed_origins' ) )
            : array();
        $settings['wix_embed_enabled']     = $on( 'wix_embed_enabled' ) && ! empty( $settings['wix_embed_origins'] );

        return $settings;
    }
}

if ( ! function_exists( 'nafcorp_builder_parse_special_days' ) ) {
    /**
     * "2026-12-25 | Christmas | closed" lines into special-day rows.
     */
    function nafcorp_builder_parse_special_days( $text ) {
        $rows = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
            $parts = array_map( 'trim', explode( '|', $line ) );
            if ( '' === $parts[0] ) {
                continue;
            }
            $hours = isset( $parts[2] ) ? $parts[2] : ( isset( $parts[1] ) && preg_match( '/^\d{1,2}:\d{2}\s*-/', $parts[1] ) ? $parts[1] : 'closed' );
            $name  = isset( $parts[2] ) || ( isset( $parts[1] ) && $parts[1] !== $hours ) ? ( $parts[1] ?? '' ) : '';
            $open  = '';
            $close = '';
            if ( preg_match( '/^(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $hours, $m ) ) {
                $open  = $m[1];
                $close = $m[2];
            }
            $rows[] = array( 'date' => $parts[0], 'name' => $name, 'open' => $open, 'close' => $close );
        }
        return $rows;
    }
}

if ( ! function_exists( 'nafcorp_builder_handle_save' ) ) {
    function nafcorp_builder_handle_save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nafcorp_builder_save', 'nafcorp_builder_nonce' );

        // The template being edited (the option filter shows it while saving).
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $settings = nafcorp_builder_sanitize( $settings, nafcorp_builder_request() );

        $template_id = nafcorp_template_store_settings( $settings );

        // Rename the template.
        $name = nafcorp_cut( nafcorp_builder_post( 'template_name' ), 80 );
        $id   = '' !== $template_id ? $template_id : nafcorp_template_active_id();
        if ( '' !== trim( $name ) && '' !== $id ) {
            $list = nafcorp_templates();
            if ( isset( $list[ $id ] ) && $list[ $id ]['name'] !== $name ) {
                $list[ $id ]['name'] = $name;
                update_option( 'nafcorp_templates', $list, false );
            }
        }

        if ( function_exists( 'nafcorp_clear_kb_connection_error' ) ) {
            nafcorp_clear_kb_connection_error();
        }

        $step = sanitize_key( nafcorp_builder_post( 'step', 'basics' ) );
        $step = array_key_exists( $step, nafcorp_builder_steps() ) ? $step : 'basics';

        wp_safe_redirect(
            nafcorp_app_url(
                'nafcorp-ai-intake-settings',
                array_filter(
                    array(
                        'step'             => $step,
                        'nafcorp_notice'   => 'saved',
                        'nafcorp_template' => $template_id,
                    )
                )
            )
        );
        exit;
    }
}
add_action( 'admin_post_nafcorp_builder_save', 'nafcorp_builder_handle_save' );

/* ------------------------------------------------------------------ Settings page (site-wide) */

if ( ! function_exists( 'nafcorp_save_api_keys_from_post' ) ) {
    /**
     * Save, replace or remove the API keys from a posted form. Keys are
     * encrypted and never shown again. Callers check the nonce first.
     */
    function nafcorp_save_api_keys_from_post() {
        $keys = array(
            array( 'openai_api_key', 'remove_openai_api_key', 'nafcorp_openai_api_key' ),
            array( 'xai_api_key', 'remove_xai_api_key', 'nafcorp_xai_api_key' ),
            array( 'xai_management_api_key', 'remove_xai_management_api_key', 'nafcorp_xai_management_api_key' ),
        );
        foreach ( $keys as $k ) {
            if ( null === get_option( $k[2], null ) ) {
                add_option( $k[2], '', '', 'no' );
            }
            // phpcs:disable WordPress.Security.NonceVerification.Missing -- callers check the nonce.
            $remove = isset( $_POST[ $k[1] ] ) && '1' === sanitize_text_field( wp_unslash( $_POST[ $k[1] ] ) );
            $plain  = isset( $_POST[ $k[0] ] ) ? nafcorp_sanitize_api_key( sanitize_text_field( wp_unslash( $_POST[ $k[0] ] ) ) ) : '';
            // phpcs:enable
            if ( $remove ) {
                update_option( $k[2], '', false );
            } elseif ( '' !== $plain ) {
                update_option( $k[2], nafcorp_encrypt_key( $plain ), false );
            }
        }
    }
}

if ( ! function_exists( 'nafcorp_site_settings_key_field' ) ) {
    function nafcorp_site_settings_key_field( $name, $remove, $label, $saved, $help, $link = '' ) {
        $id = 'nafcorp-s-' . sanitize_html_class( $name );
        ?>
        <div class="nafcorp-ui-field">
            <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
            <div class="nafcorp-ui-key">
                <input type="password" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" autocomplete="new-password" placeholder="<?php echo $saved ? esc_attr__( 'Saved. Paste a new key to replace it.', 'plug-chatbot' ) : esc_attr__( 'Paste your key', 'plug-chatbot' ); ?>">
                <?php if ( $saved ) : ?>
                    <span class="nafcorp-ui-pill is-good"><?php esc_html_e( 'Saved', 'plug-chatbot' ); ?></span>
                <?php endif; ?>
            </div>
            <span class="nafcorp-ui-help">
                <?php echo esc_html( $help ); ?>
                <?php if ( $link ) : ?>
                    <a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a key', 'plug-chatbot' ); ?></a>
                <?php endif; ?>
            </span>
            <?php if ( $saved ) : ?>
                <label class="nafcorp-ui-check"><input type="checkbox" name="<?php echo esc_attr( $remove ); ?>" value="1"> <?php esc_html_e( 'Remove the saved key', 'plug-chatbot' ); ?></label>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_site_settings_render_check' ) ) {
    /**
     * Small "Setup check" list next to the AI card on the Settings page.
     */
    function nafcorp_site_settings_render_check( $live ) {
        $ai_ready = '' !== nafcorp_get_own_openai_api_key() || '' !== nafcorp_get_xai_api_key_plain() || nafcorp_platform_connected();
        $items    = array(
            array( $ai_ready, __( 'AI can answer', 'plug-chatbot' ), '' ),
            array( '' !== (string) ( $live['openai_vector_store_id'] ?? '' ) || '' !== (string) ( $live['xai_collection_id'] ?? '' ), __( 'Knowledge files added', 'plug-chatbot' ), nafcorp_app_knowledge_url() ),
            array( (int) ( $live['rate_limit_per_minute'] ?? 20 ) > 0 && (int) ( $live['daily_message_cap'] ?? 1000 ) > 0, __( 'Spam limits on', 'plug-chatbot' ), nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'limits' ) ) ),
        );
        $done = count( array_filter( wp_list_pluck( $items, 0 ) ) );
        ?>
        <aside class="nafcorp-ui-card nafcorp-ui-setup-check">
            <?php nafcorp_app_card_head( 'checkCircle', __( 'Setup check', 'plug-chatbot' ) ); ?>
            <p class="nafcorp-ui-setup-count">
                <?php
                /* translators: 1: steps done, 2: all steps. */
                echo esc_html( sprintf( __( '%1$d of %2$d done', 'plug-chatbot' ), $done, count( $items ) ) );
                ?>
            </p>
            <div class="nafcorp-ui-meter-bar"><span style="width:<?php echo (int) round( $done * 100 / count( $items ) ); ?>%"></span></div>
            <ul>
                <?php foreach ( $items as $item ) : ?>
                    <li class="<?php echo $item[0] ? 'is-done' : ''; ?>">
                        <span class="nafcorp-ui-setup-dot" aria-hidden="true"></span>
                        <?php if ( ! $item[0] && $item[2] ) : ?>
                            <a href="<?php echo esc_url( $item[2] ); ?>"><?php echo esc_html( $item[1] ); ?></a>
                        <?php else : ?>
                            <span><?php echo esc_html( $item[1] ); ?></span>
                        <?php endif; ?>
                        <span class="screen-reader-text"><?php echo $item[0] ? esc_html__( '(done)', 'plug-chatbot' ) : esc_html__( '(not done)', 'plug-chatbot' ); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'Your own key is always used first. Without one, PluginChatBot AI answers within its free limit.', 'plug-chatbot' ); ?></p>
        </aside>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_render_site_settings' ) ) {
    function nafcorp_app_render_site_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $live = nafcorp_live_settings_raw();
        $tabs = array(
            'ai'     => array( 'sparkles', __( 'AI service', 'plug-chatbot' ) ),
            'keys'   => array( 'zap', __( 'Your own AI keys', 'plug-chatbot' ) ),
            'limits' => array( 'alertCircle', __( 'Limits', 'plug-chatbot' ) ),
            'replies' => array( 'messageCircle', __( 'Saved replies', 'plug-chatbot' ) ),
            'tags'    => array( 'tag', __( 'Conversation tags', 'plug-chatbot' ) ),
            'routing' => array( 'users', __( 'Ticket routing', 'plug-chatbot' ) ),
        );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab choice.
        $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'ai';
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'ai';
        }
        nafcorp_app_open_page(
            'nafcorp-ai-intake-site-settings',
            array(
                'saved'          => array( 'success', __( 'Settings saved.', 'plug-chatbot' ) ),
                'platform_on'    => array( 'success', __( 'PluginChatBot AI is on. Your chatbot can answer now.', 'plug-chatbot' ) ),
                'platform_off'   => array( 'success', __( 'PluginChatBot AI is off.', 'plug-chatbot' ) ),
                'platform_error' => array( 'error', __( 'PluginChatBot AI could not be turned on.', 'plug-chatbot' ) ),
                'reply_saved'    => array( 'success', __( 'Saved reply saved.', 'plug-chatbot' ) ),
                'reply_deleted'  => array( 'success', __( 'Saved reply deleted.', 'plug-chatbot' ) ),
                'tag_saved'      => array( 'success', __( 'Tag saved.', 'plug-chatbot' ) ),
                'tag_deleted'    => array( 'success', __( 'Tag deleted.', 'plug-chatbot' ) ),
                'invalid'        => array( 'error', nafcorp_inbox_settings_error() ),
                'routing_date'   => array( 'error', __( 'Routing saved, but an out-of-office date was not: pick a date after today and within a year.', 'plug-chatbot' ) ),
            )
        );
        ?>
        <p class="nafcorp-ui-intro"><?php esc_html_e( 'These settings are shared by every template on this site.', 'plug-chatbot' ); ?></p>
        <div class="nafcorp-ui-settings-layout">
            <nav class="nafcorp-ui-settings-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'plug-chatbot' ); ?>">
                <?php foreach ( $tabs as $key => $item ) : ?>
                    <a class="<?php echo $key === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => $key ) ) ); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
                        <?php echo wp_kses( nafcorp_app_icon( $item[0], 16 ), nafcorp_kses_ui_allowed() ); ?>
                        <span><?php echo esc_html( $item[1] ); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <div class="nafcorp-ui-settings-main">
                <?php if ( 'ai' === $tab ) : ?>
                    <div class="nafcorp-ui-settings-split">
                        <?php nafcorp_platform_render_card(); ?>
                        <?php nafcorp_site_settings_render_check( $live ); ?>
                    </div>
                <?php elseif ( 'replies' === $tab ) : ?>
                    <?php nafcorp_inbox_render_replies_settings(); ?>
                <?php elseif ( 'tags' === $tab ) : ?>
                    <?php nafcorp_inbox_render_tags_settings(); ?>
                <?php elseif ( 'routing' === $tab ) : ?>
                    <?php nafcorp_routing_render_settings(); ?>
                <?php else : ?>
                    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                        <input type="hidden" name="action" value="nafcorp_site_settings_save">
                        <input type="hidden" name="section" value="<?php echo esc_attr( $tab ); ?>">
                        <?php wp_nonce_field( 'nafcorp_site_settings_save', 'nafcorp_site_nonce' ); ?>

                        <?php if ( 'keys' === $tab ) : ?>
                            <div class="nafcorp-ui-card">
                                <?php nafcorp_app_card_head( 'zap', __( 'Your own AI keys', 'plug-chatbot' ), __( 'Optional. With your own key there is no message limit and you pay your AI service directly. Keys are encrypted and never shown again.', 'plug-chatbot' ) ); ?>
                                <div class="nafcorp-ui-fields nafcorp-ui-fields-2">
                                    <?php
                                    nafcorp_site_settings_key_field( 'openai_api_key', 'remove_openai_api_key', __( 'OpenAI API key', 'plug-chatbot' ), '' !== nafcorp_get_own_openai_api_key(), __( 'For replies, knowledge files, content safety and voice.', 'plug-chatbot' ), 'https://platform.openai.com/api-keys' );
                                    nafcorp_site_settings_key_field( 'xai_api_key', 'remove_xai_api_key', __( 'xAI (Grok) API key', 'plug-chatbot' ), '' !== nafcorp_get_xai_api_key_plain(), __( 'For replies with Grok.', 'plug-chatbot' ), 'https://console.x.ai/' );
                                    nafcorp_site_settings_key_field( 'xai_management_api_key', 'remove_xai_management_api_key', __( 'xAI Management API key', 'plug-chatbot' ), '' !== nafcorp_get_xai_management_api_key_plain(), __( 'Only needed to upload or remove knowledge files in your Grok account.', 'plug-chatbot' ) );
                                    ?>
                                </div>
                                <div class="nafcorp-ui-settings-foot">
                                    <p class="nafcorp-ui-help"><?php esc_html_e( 'Choose the AI service and model for each chatbot in AI Builder → Behaviour.', 'plug-chatbot' ); ?></p>
                                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save keys', 'plug-chatbot' ); ?></button>
                                </div>
                            </div>
                        <?php else : ?>
                            <div class="nafcorp-ui-card">
                                <?php nafcorp_app_card_head( 'alertCircle', __( 'Limits', 'plug-chatbot' ), __( 'Protect your AI credit from spam and busy days. Enter 0 for no limit.', 'plug-chatbot' ), '', '', 'amber' ); ?>
                                <div class="nafcorp-ui-fields nafcorp-ui-fields-3">
                                    <p class="nafcorp-ui-field">
                                        <label for="nafcorp-s-rate"><?php esc_html_e( 'Messages per visitor per minute', 'plug-chatbot' ); ?></label>
                                        <input type="number" id="nafcorp-s-rate" name="rate_limit_per_minute" min="0" max="60" value="<?php echo (int) ( $live['rate_limit_per_minute'] ?? 20 ); ?>">
                                        <span class="nafcorp-ui-help"><?php esc_html_e( 'Stops one visitor from flooding the chat.', 'plug-chatbot' ); ?></span>
                                    </p>
                                    <p class="nafcorp-ui-field">
                                        <label for="nafcorp-s-site-rate"><?php esc_html_e( 'AI replies per minute (whole site)', 'plug-chatbot' ); ?></label>
                                        <input type="number" id="nafcorp-s-site-rate" name="site_rate_limit_per_minute" min="0" max="1000" value="<?php echo (int) ( $live['site_rate_limit_per_minute'] ?? 60 ); ?>">
                                        <span class="nafcorp-ui-help"><?php esc_html_e( 'All visitors together, in one minute.', 'plug-chatbot' ); ?></span>
                                    </p>
                                    <p class="nafcorp-ui-field">
                                        <label for="nafcorp-s-daily"><?php esc_html_e( 'AI replies per day (whole site)', 'plug-chatbot' ); ?></label>
                                        <input type="number" id="nafcorp-s-daily" name="daily_message_cap" min="0" max="100000" value="<?php echo (int) ( $live['daily_message_cap'] ?? 1000 ); ?>">
                                        <span class="nafcorp-ui-help"><?php esc_html_e( 'After this, the chatbot asks visitors to come back tomorrow.', 'plug-chatbot' ); ?></span>
                                    </p>
                                </div>
                                <div class="nafcorp-ui-settings-foot">
                                    <span></span>
                                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save limits', 'plug-chatbot' ); ?></button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_site_settings_handle_save' ) ) {
    function nafcorp_site_settings_handle_save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nafcorp_site_settings_save', 'nafcorp_site_nonce' );

        // Each tab saves only its own fields; no section = both (older form).
        $section = nafcorp_builder_post( 'section', '' );
        if ( 'limits' !== $section ) {
            nafcorp_save_api_keys_from_post();
        }

        if ( 'keys' !== $section ) {
            $live = nafcorp_live_settings_raw();
            $num  = static function ( $key, $default, $max ) {
                $raw = nafcorp_builder_post( $key, (string) $default );
                return ctype_digit( $raw ) ? min( $max, absint( $raw ) ) : $default;
            };
            $live['rate_limit_per_minute']      = $num( 'rate_limit_per_minute', 20, 60 );
            $live['site_rate_limit_per_minute'] = $num( 'site_rate_limit_per_minute', 60, 1000 );
            $live['daily_message_cap']          = $num( 'daily_message_cap', 1000, 100000 );
            update_option( 'nafcorp_ai_intake_settings', $live );
        }

        $args = array( 'nafcorp_notice' => 'saved' );
        if ( in_array( $section, array( 'keys', 'limits' ), true ) ) {
            $args['tab'] = $section;
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', $args ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_site_settings_save', 'nafcorp_site_settings_handle_save' );
