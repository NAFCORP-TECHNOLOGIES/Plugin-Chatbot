<?php
/**
 * Integrations page: WhatsApp, and Messenger & Instagram set-up views.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_integrations_meta_error' ) ) {
    /**
     * The reason the last "Connect" failed for this user (shown once).
     *
     * @param string|null $set Reason to keep.
     * @return string
     */
    function nafcorp_integrations_meta_error( $set = null ) {
        $key = 'nafcorp_meta_err_' . get_current_user_id();
        if ( null !== $set ) {
            set_transient( $key, (string) $set, 5 * MINUTE_IN_SECONDS );
            return (string) $set;
        }
        $text = get_transient( $key );
        delete_transient( $key );
        return is_string( $text ) ? $text : '';
    }
}

if ( ! function_exists( 'nafcorp_integrations_meta_field' ) ) {
    /**
     * One labelled input.
     */
    function nafcorp_integrations_meta_field( $name, $label, $help, $type = 'text', $value = '', $required = true ) {
        $id = 'nafcorp-mc-' . sanitize_html_class( $name );
        ?>
        <div class="nafcorp-in-field">
            <label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
            <input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" autocomplete="off" spellcheck="false" <?php echo $required ? 'required' : ''; ?>>
            <?php if ( '' !== $help ) : ?>
                <small><?php echo esc_html( $help ); ?></small>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_meta_form' ) ) {
    /**
     * The details form (connect, or change details when $editing).
     *
     * @param string $view    whatsapp | messenger.
     * @param bool   $editing Already connected.
     */
    function nafcorp_integrations_meta_form( $view, $editing ) {
        $settings = nafcorp_meta_settings();
        $keep     = $editing ? __( 'Leave empty to keep the saved one.', 'plug-chatbot' ) : '';
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-in-form">
            <?php wp_nonce_field( 'nafcorp_meta_connect' ); ?>
            <input type="hidden" name="action" value="nafcorp_meta_connect">
            <input type="hidden" name="channel" value="<?php echo esc_attr( $view ); ?>">
            <?php
            if ( 'whatsapp' === $view ) {
                nafcorp_integrations_meta_field( 'phone_id', __( 'Phone number ID', 'plug-chatbot' ), __( 'From WhatsApp, then API Setup. It is a long number, not your phone number.', 'plug-chatbot' ), 'text', $settings['wa']['phone_id'] );
                nafcorp_integrations_meta_field( 'waba_id', __( 'WhatsApp Business Account ID', 'plug-chatbot' ), __( 'On the same page, under the phone number ID.', 'plug-chatbot' ), 'text', $settings['wa']['waba_id'] );
                nafcorp_integrations_meta_field( 'token', __( 'Access token', 'plug-chatbot' ), '' !== $keep ? $keep : __( 'A system user token that does not expire.', 'plug-chatbot' ), 'password', '', ! $editing );
            } else {
                nafcorp_integrations_meta_field( 'token', __( 'Page access token', 'plug-chatbot' ), '' !== $keep ? $keep : __( 'The token for your Facebook Page, from Messenger API settings.', 'plug-chatbot' ), 'password', '', ! $editing );
            }
            nafcorp_integrations_meta_field( 'secret', __( 'App secret', 'plug-chatbot' ), '' !== $keep ? $keep : __( 'From App settings, then Basic. Used to check that messages really come from Meta.', 'plug-chatbot' ), 'password', '', ! $editing );
            ?>
            <p class="nafcorp-in-save">
                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php echo $editing ? esc_html__( 'Save details', 'plug-chatbot' ) : esc_html__( 'Connect', 'plug-chatbot' ); ?></button>
            </p>
            <small class="nafcorp-ui-help"><?php esc_html_e( 'We check the details with Meta first. The token and secret are saved encrypted in WordPress.', 'plug-chatbot' ); ?></small>
        </form>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_meta_webhook' ) ) {
    /**
     * The webhook details to paste in Meta.
     *
     * @param string $view whatsapp | messenger.
     */
    function nafcorp_integrations_meta_webhook( $view ) {
        $url = nafcorp_meta_webhook_url();
        ?>
        <section class="nafcorp-ui-card nafcorp-in-panel">
            <?php
            nafcorp_app_card_head(
                'link',
                __( 'Webhook for Meta', 'plug-chatbot' ),
                'whatsapp' === $view
                    ? __( 'In your Meta app, open WhatsApp, then Configuration. Press Edit next to Webhook, paste these two values, then subscribe to the "messages" field.', 'plug-chatbot' )
                    : __( 'In your Meta app, open Messenger (and Instagram), then the webhook settings. Paste these two values, then subscribe to "messages" and "messaging_postbacks".', 'plug-chatbot' )
            );
            ?>
            <?php if ( 0 !== strpos( $url, 'https://' ) ) : ?>
                <p class="nafcorp-in-warn"><?php esc_html_e( 'Meta only sends messages to an https address that anyone on the internet can open. This site\'s address starts with http, so Meta cannot reach it yet.', 'plug-chatbot' ); ?></p>
            <?php endif; ?>
            <div class="nafcorp-in-copy">
                <label for="nafcorp-mc-url"><?php esc_html_e( 'Callback URL', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-mc-url" readonly value="<?php echo esc_attr( $url ); ?>" data-select-all>
                <label for="nafcorp-mc-verify"><?php esc_html_e( 'Verify token', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-mc-verify" readonly value="<?php echo esc_attr( nafcorp_meta_verify_token() ); ?>" data-select-all>
            </div>
        </section>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_meta_view' ) ) {
    /**
     * @param string $view whatsapp | messenger.
     */
    function nafcorp_integrations_meta_view( $view ) {
        $settings  = nafcorp_meta_settings();
        $part      = 'whatsapp' === $view ? 'wa' : 'fb';
        $mine      = $settings[ $part ];
        $connected = nafcorp_meta_connected( $view );
        $error     = nafcorp_integrations_meta_error();
        $icon      = 'whatsapp' === $view ? 'phone' : 'messageCircle';
        $title     = 'whatsapp' === $view ? __( 'WhatsApp', 'plug-chatbot' ) : __( 'Messenger & Instagram', 'plug-chatbot' );
        $privacy   = 'whatsapp' === $view
            ? __( 'When WhatsApp is connected, messages sent to your WhatsApp Business number come to this site from Meta and are saved in Conversations with the sender\'s phone number and WhatsApp name. The replies are sent through Meta. Meta\'s terms and privacy policy apply.', 'plug-chatbot' )
            : __( 'When Messenger and Instagram are connected, messages sent to your Page and Instagram account come to this site from Meta and are saved in Conversations. The replies are sent through Meta. Meta\'s terms and privacy policy apply.', 'plug-chatbot' );
        $policy    = 'whatsapp' === $view ? 'https://www.whatsapp.com/legal/business-policy' : 'https://www.facebook.com/privacy/policy';
        ?>
        <div class="nafcorp-in">
            <p><a class="nafcorp-in-back" href="<?php echo esc_url( nafcorp_integrations_url() ); ?>">&larr; <?php esc_html_e( 'All integrations', 'plug-chatbot' ); ?></a></p>

            <?php if ( '' !== $error ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel nafcorp-in-alert" role="alert">
                    <?php
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which heading to show only.
                    $test_failed = isset( $_GET['nafcorp_notice'] ) && 'wa_test_failed' === sanitize_key( wp_unslash( $_GET['nafcorp_notice'] ) );
                    nafcorp_app_card_head( 'alertCircle', $test_failed ? __( 'The test message was not sent', 'plug-chatbot' ) : __( 'Could not connect', 'plug-chatbot' ), $error, '', '', 'pink' );
                    ?>
                </section>
            <?php endif; ?>

            <?php if ( ! $connected ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel">
                    <?php
                    nafcorp_app_card_head(
                        $icon,
                        'whatsapp' === $view ? __( 'Connect WhatsApp', 'plug-chatbot' ) : __( 'Connect Messenger & Instagram', 'plug-chatbot' ),
                        'whatsapp' === $view
                            ? __( 'Customers message your WhatsApp Business number and the chatbot answers, with the same knowledge as on your website.', 'plug-chatbot' )
                            : __( 'Customers message your Facebook Page or Instagram account and the chatbot answers, with the same knowledge as on your website.', 'plug-chatbot' )
                    );
                    ?>
                    <p class="nafcorp-in-need">
                        <?php
                        echo 'whatsapp' === $view
                            ? esc_html__( 'You need: a Meta business account, a phone number added to WhatsApp in Meta (it cannot be used in the normal WhatsApp app at the same time), and this site on https.', 'plug-chatbot' )
                            : esc_html__( 'You need: a Facebook Page you manage, an Instagram professional account linked to that Page (only for Instagram), and this site on https.', 'plug-chatbot' );
                        ?>
                    </p>
                    <ol class="nafcorp-in-steps">
                        <?php if ( 'whatsapp' === $view ) : ?>
                            <li><?php esc_html_e( 'Open developers.facebook.com, create an app of the Business type and add WhatsApp to it.', 'plug-chatbot' ); ?></li>
                            <li><?php esc_html_e( 'In WhatsApp, then API Setup, copy the Phone number ID and the WhatsApp Business Account ID.', 'plug-chatbot' ); ?></li>
                            <li>
                                <?php esc_html_e( 'In Meta Business settings, then System users, add a system user, give it your app and WhatsApp account, and make a token that never expires with these permissions:', 'plug-chatbot' ); ?>
                                <code>whatsapp_business_messaging</code> <code>whatsapp_business_management</code>
                            </li>
                            <li><?php esc_html_e( 'In your app, open App settings, then Basic, and copy the App secret.', 'plug-chatbot' ); ?></li>
                            <li><?php esc_html_e( 'Paste the four values below and press Connect. Then add the webhook shown on this page.', 'plug-chatbot' ); ?></li>
                        <?php else : ?>
                            <li><?php esc_html_e( 'Open developers.facebook.com, create an app of the Business type and add Messenger to it. For Instagram, also add Instagram and link your Instagram professional account to the Page.', 'plug-chatbot' ); ?></li>
                            <li>
                                <?php esc_html_e( 'In Messenger API settings, add your Facebook Page and make a Page access token with these permissions:', 'plug-chatbot' ); ?>
                                <code>pages_messaging</code> <code>pages_manage_metadata</code> <code>pages_show_list</code>
                                <?php esc_html_e( 'For Instagram also:', 'plug-chatbot' ); ?>
                                <code>instagram_basic</code> <code>instagram_manage_messages</code>
                            </li>
                            <li><?php esc_html_e( 'In your app, open App settings, then Basic, and copy the App secret.', 'plug-chatbot' ); ?></li>
                            <li><?php esc_html_e( 'Paste them below and press Connect. We turn on messages for the Page for you. Then add the webhook shown on this page.', 'plug-chatbot' ); ?></li>
                        <?php endif; ?>
                    </ol>
                    <?php nafcorp_integrations_meta_form( $view, false ); ?>
                </section>
                <?php nafcorp_integrations_meta_webhook( $view ); ?>
                <?php if ( 'messenger' === $view ) : ?>
                    <section class="nafcorp-ui-card nafcorp-in-panel">
                        <?php nafcorp_app_card_head( 'lightbulb', __( 'Before you answer the public', 'plug-chatbot' ), __( 'Until Meta approves your app, only people with a role on the app (you and your testers) can chat with it. When the test works, ask Meta for Advanced Access to pages_messaging (and instagram_manage_messages) in App Review, then switch the app to Live.', 'plug-chatbot' ) ); ?>
                    </section>
                <?php endif; ?>
                <p class="nafcorp-ui-help nafcorp-in-privacy">
                    <?php echo esc_html( $privacy ); ?>
                    <a href="<?php echo esc_url( $policy ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Meta terms', 'plug-chatbot' ); ?></a>
                </p>
            </div>
                <?php
                return;
            endif;

            $counts   = nafcorp_meta_counts( $part );
            $errors   = nafcorp_meta_recent_errors( $part );
            $channels = 'wa' === $part ? array( 'whatsapp' ) : array( 'messenger', 'instagram' );
            $health   = array( 'in' => 0, 'out' => 0, 'delivered' => 0, 'read' => 0, 'failed' => 0, 'waiting' => 0 );
            if ( function_exists( 'nafcorp_channel_health' ) ) {
                foreach ( array_intersect_key( nafcorp_channel_health(), array_flip( $channels ) ) as $one ) {
                    foreach ( $one as $k => $v ) {
                        $health[ $k ] += $v;
                    }
                }
                // Replies the team sent that Meta did not accept, with the
                // chatbot's own, newest first, without repeats.
                $seen = array();
                foreach ( $errors as $row ) {
                    $seen[ $row['channel'] . '|' . $row['error'] . '|' . substr( (string) $row['created_at'], 0, 16 ) ] = true;
                }
                foreach ( nafcorp_channel_out_recent_failed( $channels ) as $row ) {
                    if ( ! isset( $seen[ $row['channel'] . '|' . $row['error'] . '|' . substr( (string) $row['created_at'], 0, 16 ) ] ) ) {
                        $errors[] = $row;
                    }
                }
                usort(
                    $errors,
                    static function ( $a, $b ) {
                        return strcmp( (string) $b['created_at'], (string) $a['created_at'] );
                    }
                );
                $errors = array_slice( $errors, 0, 5 );
            }
            ?>

            <?php if ( 'token' === $mine['problem'] ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel nafcorp-in-alert">
                    <?php nafcorp_app_card_head( 'alertCircle', __( 'Meta stopped accepting the access token', 'plug-chatbot' ), __( 'The token was deleted, changed or expired. Make a new one in Meta and paste it under "Change details". Replies cannot be sent until then.', 'plug-chatbot' ), '', '', 'pink' ); ?>
                </section>
            <?php endif; ?>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <div class="nafcorp-in-status">
                    <span class="nafcorp-in-icon <?php echo 'whatsapp' === $view ? 'is-green' : 'is-purple'; ?>"><?php echo wp_kses( nafcorp_app_icon( $icon, 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                    <div>
                        <h2><?php echo esc_html( $title ); ?>
                            <?php if ( '' === $mine['problem'] ) : ?>
                                <span class="nafcorp-ui-pill is-good"><?php esc_html_e( 'Connected', 'plug-chatbot' ); ?></span>
                            <?php else : ?>
                                <span class="nafcorp-ui-pill is-bad"><?php esc_html_e( 'Needs attention', 'plug-chatbot' ); ?></span>
                            <?php endif; ?>
                        </h2>
                        <p>
                            <?php
                            $bits = array();
                            if ( 'whatsapp' === $view ) {
                                $bits[] = trim( $mine['number'] . ( '' !== $mine['name'] ? ' (' . $mine['name'] . ')' : '' ) );
                            } else {
                                $bits[] = $mine['page_name'];
                                if ( '' !== $mine['ig_id'] ) {
                                    $bits[] = '@' . $mine['ig_name'];
                                }
                            }
                            /* translators: %s: date. */
                            $bits[] = sprintf( __( 'connected %s', 'plug-chatbot' ), nafcorp_app_when( $mine['connected_at'] ) );
                            $bits[] = '' !== $mine['last_in']
                                /* translators: %s: date. */
                                ? sprintf( __( 'last message %s', 'plug-chatbot' ), nafcorp_app_when( $mine['last_in'] ) )
                                : __( 'no message received yet', 'plug-chatbot' );
                            echo esc_html( implode( ' · ', array_filter( $bits ) ) );
                            ?>
                        </p>
                    </div>
                </div>

                <p class="nafcorp-in-figures-title"><?php esc_html_e( 'Last 7 days', 'plug-chatbot' ); ?></p>
                <div class="nafcorp-in-figures is-four">
                    <div><strong><?php echo esc_html( number_format_i18n( $health['in'] ) ); ?></strong><span><?php esc_html_e( 'Messages received', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( number_format_i18n( $health['out'] ) ); ?></strong><span><?php esc_html_e( 'Replies sent', 'plug-chatbot' ); ?></span></div>
                    <div>
                        <strong><?php echo esc_html( number_format_i18n( $health['delivered'] ) ); ?></strong>
                        <span>
                            <?php
                            /* translators: %s: number of replies the customer read. */
                            echo esc_html( sprintf( __( 'Delivered (%s read)', 'plug-chatbot' ), number_format_i18n( $health['read'] ) ) );
                            ?>
                        </span>
                    </div>
                    <div class="<?php echo $health['failed'] + $counts['failed'] > 0 ? 'is-bad' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( max( $health['failed'], $counts['failed'] ) ) ); ?></strong><span><?php esc_html_e( 'Not delivered', 'plug-chatbot' ); ?></span></div>
                </div>
                <?php if ( $counts['queued'] > 0 ) : ?>
                    <p class="nafcorp-ui-help">
                        <?php
                        /* translators: %s: number of messages. */
                        echo esc_html( sprintf( _n( '%s message is waiting for an answer.', '%s messages are waiting for an answer.', $counts['queued'], 'plug-chatbot' ), number_format_i18n( $counts['queued'] ) ) );
                        ?>
                    </p>
                <?php endif; ?>

                <div class="nafcorp-in-actions">
                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations' ) ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'messageCircle', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Open Conversations', 'plug-chatbot' ); ?></a>
                    <details class="nafcorp-in-change">
                        <summary class="nafcorp-ui-btn"><?php esc_html_e( 'Change details', 'plug-chatbot' ); ?></summary>
                        <?php nafcorp_integrations_meta_form( $view, true ); ?>
                    </details>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Disconnect? The keys are deleted and the chatbot stops answering here. Conversations stay.', 'plug-chatbot' ); ?>">
                        <?php wp_nonce_field( 'nafcorp_meta_disconnect' ); ?>
                        <input type="hidden" name="action" value="nafcorp_meta_disconnect">
                        <input type="hidden" name="channel" value="<?php echo esc_attr( $view ); ?>">
                        <button type="submit" class="nafcorp-ui-btn is-quiet is-danger"><?php esc_html_e( 'Disconnect', 'plug-chatbot' ); ?></button>
                    </form>
                </div>
            </section>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <?php nafcorp_app_card_head( 'zap', __( 'How messages are answered', 'plug-chatbot' ), __( 'The live chatbot template\'s AI Builder settings and knowledge are used.', 'plug-chatbot' ) ); ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'nafcorp_meta_save' ); ?>
                    <input type="hidden" name="action" value="nafcorp_meta_save">
                    <input type="hidden" name="channel" value="<?php echo esc_attr( $view ); ?>">
                    <?php
                    nafcorp_integrations_switch( 'ai', ! empty( $mine['ai'] ), __( 'The chatbot answers', 'plug-chatbot' ), __( 'Off: messages wait in Conversations and your team answers them. A chat your team has taken over is never answered by the chatbot.', 'plug-chatbot' ) );
                    if ( 'messenger' === $view ) {
                        nafcorp_integrations_switch(
                            'instagram',
                            ! empty( $mine['instagram'] ),
                            __( 'Answer Instagram messages too', 'plug-chatbot' ),
                            '' !== $mine['ig_id']
                                /* translators: %s: Instagram username. */
                                ? sprintf( __( 'Messages to @%s, the Instagram account linked to your Page.', 'plug-chatbot' ), $mine['ig_name'] )
                                : __( 'No Instagram account is linked to this Page yet. Link one in Meta, then press Save details under "Change details".', 'plug-chatbot' )
                        );
                    }
                    ?>
                    <p class="nafcorp-in-save"><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></p>
                </form>
                <p class="nafcorp-ui-help"><?php esc_html_e( 'Meta\'s rule: you can reply up to 24 hours after the customer\'s last message. Photos and voice messages are saved as a line; the chatbot answers text. Appointment booking stays on your website.', 'plug-chatbot' ); ?></p>
            </section>

            <?php nafcorp_integrations_meta_webhook( $view ); ?>

            <?php
            if ( 'whatsapp' === $view && '' === $mine['problem'] && function_exists( 'nafcorp_wa_render_test_box' ) ) {
                nafcorp_wa_render_test_box();
            }
            ?>

            <?php if ( $errors ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel">
                    <?php nafcorp_app_card_head( 'alertCircle', __( 'Not delivered', 'plug-chatbot' ), __( 'The newest replies that Meta did not accept.', 'plug-chatbot' ) ); ?>
                    <div class="nafcorp-ui-table-scroll">
                        <table class="nafcorp-in-table">
                            <thead><tr><th><?php esc_html_e( 'App', 'plug-chatbot' ); ?></th><th><?php esc_html_e( 'Reason', 'plug-chatbot' ); ?></th><th><?php esc_html_e( 'When', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $errors as $row ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( nafcorp_channel_label( $row['channel'] ) ); ?></td>
                                        <td class="nafcorp-in-error"><?php echo esc_html( $row['error'] ); ?></td>
                                        <td><?php echo esc_html( nafcorp_app_when( $row['created_at'] ) ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ( 'messenger' === $view ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel">
                    <?php nafcorp_app_card_head( 'lightbulb', __( 'Answering the public', 'plug-chatbot' ), __( 'Until Meta approves your app, only people with a role on the app can chat with it. Ask for Advanced Access to pages_messaging (and instagram_manage_messages) in App Review, then switch the app to Live.', 'plug-chatbot' ) ); ?>
                </section>
            <?php endif; ?>

            <p class="nafcorp-ui-help nafcorp-in-privacy">
                <?php echo esc_html( $privacy ); ?>
                <a href="<?php echo esc_url( $policy ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Meta terms', 'plug-chatbot' ); ?></a>
            </p>
        </div>
        <?php
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_integrations_meta_channel' ) ) {
    /**
     * The channel a form posted: whatsapp | messenger.
     */
    function nafcorp_integrations_meta_channel() {
        $channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- each handler checks its nonce first.
        return 'whatsapp' === $channel ? 'whatsapp' : 'messenger';
    }
}

add_action(
    'admin_post_nafcorp_meta_connect',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_meta_connect' );
        $channel = nafcorp_integrations_meta_channel();
        // IDs, tokens and secrets are checked with Meta and stored encrypted.
        $in = array(
            'phone_id' => isset( $_POST['phone_id'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_id'] ) ) : '',
            'waba_id'  => isset( $_POST['waba_id'] ) ? sanitize_text_field( wp_unslash( $_POST['waba_id'] ) ) : '',
            'token'    => isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '',
            'secret'   => isset( $_POST['secret'] ) ? sanitize_text_field( wp_unslash( $_POST['secret'] ) ) : '',
        );
        $res = 'whatsapp' === $channel ? nafcorp_meta_connect_whatsapp( $in ) : nafcorp_meta_connect_messenger( $in );
        if ( is_wp_error( $res ) ) {
            nafcorp_integrations_meta_error( $res->get_error_message() );
            nafcorp_integrations_back( 'mc_error', $channel );
        }
        nafcorp_integrations_back( 'mc_connected', $channel );
    }
);

add_action(
    'admin_post_nafcorp_meta_save',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_meta_save' );
        $channel = nafcorp_integrations_meta_channel();
        $changes = array( 'ai' => ! empty( $_POST['ai'] ) );
        if ( 'messenger' === $channel ) {
            $changes['instagram'] = ! empty( $_POST['instagram'] );
        }
        nafcorp_meta_save( nafcorp_meta_part( $channel ), $changes );
        nafcorp_integrations_back( 'mc_saved', $channel );
    }
);

add_action(
    'admin_post_nafcorp_meta_disconnect',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_meta_disconnect' );
        $channel = nafcorp_integrations_meta_channel();
        nafcorp_meta_disconnect( nafcorp_meta_part( $channel ) );
        nafcorp_integrations_back( 'mc_disconnected', $channel );
    }
);
