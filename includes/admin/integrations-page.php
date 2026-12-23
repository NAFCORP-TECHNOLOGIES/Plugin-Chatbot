<?php
/**
 * Integrations page: one place for what the chatbot connects to (live chat
 * with the team, WhatsApp, Messenger and Instagram, HubSpot), like the
 * PluginChatBot app.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_INTEGRATIONS_PAGE' ) ) {
    define( 'NAFCORP_INTEGRATIONS_PAGE', 'nafcorp-ai-intake-integrations' );
}

if ( ! function_exists( 'nafcorp_integrations_url' ) ) {
    function nafcorp_integrations_url( $args = array() ) {
        return nafcorp_app_url( NAFCORP_INTEGRATIONS_PAGE, $args );
    }
}

if ( ! function_exists( 'nafcorp_integrations_cards' ) ) {
    /**
     * The integrations and their state.
     *
     * @return array[]
     */
    function nafcorp_integrations_cards() {
        $live   = (bool) nafcorp_setting( get_option( 'nafcorp_ai_intake_settings', array() ), 'person_enabled' );
        $hs     = nafcorp_hubspot_settings();
        $hs_on  = nafcorp_hubspot_connected();
        $hs_bad = $hs_on && '' !== $hs['problem'];

        if ( $hs_bad ) {
            $hs_state = array( 'is-bad', __( 'Needs attention', 'plug-chatbot' ) );
        } elseif ( $hs_on ) {
            $hs_state = array( 'is-good', __( 'Connected', 'plug-chatbot' ) );
        } else {
            $hs_state = array( '', __( 'Not connected', 'plug-chatbot' ) );
        }

        $meta  = nafcorp_meta_settings();
        $wa_on = nafcorp_meta_connected( 'whatsapp' );
        $fb_on = nafcorp_meta_connected( 'messenger' );
        $state = static function ( $on, $problem ) {
            if ( $on && '' !== $problem ) {
                return array( 'is-bad', __( 'Needs attention', 'plug-chatbot' ) );
            }
            return $on ? array( 'is-good', __( 'Connected', 'plug-chatbot' ) ) : array( '', __( 'Not connected', 'plug-chatbot' ) );
        };
        $fb_foot = '';
        if ( $fb_on ) {
            $fb_foot = $meta['fb']['page_name'];
            if ( nafcorp_meta_connected( 'instagram' ) ) {
                $fb_foot .= ' · @' . $meta['fb']['ig_name'];
            }
        }

        return array(
            'live'    => array(
                'icon'   => 'messageCircle',
                'tone'   => 'is-blue',
                'kind'   => __( 'Website', 'plug-chatbot' ),
                'title'  => __( 'Live chat with your team', 'plug-chatbot' ),
                'text'   => __( 'Let visitors ask for a person and carry on the chat with your team in Conversations.', 'plug-chatbot' ),
                'chips'  => array( __( 'Talk to a person', 'plug-chatbot' ), __( 'Live chat hours', 'plug-chatbot' ), __( 'Leave a message', 'plug-chatbot' ) ),
                'on'     => $live,
                'state'  => $live ? array( 'is-good', __( 'On', 'plug-chatbot' ) ) : array( '', __( 'Off', 'plug-chatbot' ) ),
                'foot'   => $live ? __( 'Turned on for the live chatbot', 'plug-chatbot' ) : __( 'Turned off', 'plug-chatbot' ),
                'link'   => nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'step' => 'actions' ) ),
                'action' => $live ? __( 'Manage', 'plug-chatbot' ) : __( 'Set up', 'plug-chatbot' ),
            ),
            'whatsapp'  => array(
                'icon'   => 'phone',
                'tone'   => 'is-green',
                'kind'   => __( 'Messaging app', 'plug-chatbot' ),
                'title'  => __( 'WhatsApp', 'plug-chatbot' ),
                'text'   => __( 'The chatbot answers messages sent to your WhatsApp Business number. Your team can reply from Conversations.', 'plug-chatbot' ),
                'chips'  => array( __( 'AI replies', 'plug-chatbot' ), __( 'Team replies', 'plug-chatbot' ), __( 'Same knowledge', 'plug-chatbot' ) ),
                'on'     => $wa_on && '' === $meta['wa']['problem'],
                'state'  => $state( $wa_on, $meta['wa']['problem'] ),
                'foot'   => $wa_on ? $meta['wa']['number'] : __( 'Not set up yet', 'plug-chatbot' ),
                'link'   => nafcorp_integrations_url( array( 'integration' => 'whatsapp' ) ),
                'action' => $wa_on ? __( 'Manage', 'plug-chatbot' ) : __( 'Set up', 'plug-chatbot' ),
            ),
            'messenger' => array(
                'icon'   => 'messageCircle',
                'tone'   => 'is-purple',
                'kind'   => __( 'Messaging app', 'plug-chatbot' ),
                'title'  => __( 'Messenger & Instagram', 'plug-chatbot' ),
                'text'   => __( 'The chatbot answers messages to your Facebook Page and to the Instagram account linked to it.', 'plug-chatbot' ),
                'chips'  => array( __( 'Messenger', 'plug-chatbot' ), __( 'Instagram messages', 'plug-chatbot' ), __( 'Team replies', 'plug-chatbot' ) ),
                'on'     => $fb_on && '' === $meta['fb']['problem'],
                'state'  => $state( $fb_on, $meta['fb']['problem'] ),
                'foot'   => $fb_on ? $fb_foot : __( 'Not set up yet', 'plug-chatbot' ),
                'link'   => nafcorp_integrations_url( array( 'integration' => 'messenger' ) ),
                'action' => $fb_on ? __( 'Manage', 'plug-chatbot' ) : __( 'Set up', 'plug-chatbot' ),
            ),
            'hubspot' => array(
                'icon'   => 'users',
                'tone'   => 'is-orange',
                'kind'   => __( 'CRM', 'plug-chatbot' ),
                'title'  => __( 'HubSpot', 'plug-chatbot' ),
                'text'   => __( 'Send every lead from the chatbot to your HubSpot contacts, with the chat as a note.', 'plug-chatbot' ),
                'chips'  => array( __( 'Lead sync', 'plug-chatbot' ), __( 'Chat notes', 'plug-chatbot' ), __( 'AI summaries', 'plug-chatbot' ) ),
                'on'     => $hs_on && ! $hs_bad,
                'state'  => $hs_state,
                /* translators: %d: HubSpot account ID. */
                'foot'   => $hs_on ? ( (int) $hs['portal_id'] > 0 ? sprintf( __( 'HubSpot account %d', 'plug-chatbot' ), (int) $hs['portal_id'] ) : __( 'Connected', 'plug-chatbot' ) ) : __( 'Not set up yet', 'plug-chatbot' ),
                'link'   => nafcorp_integrations_url( array( 'integration' => 'hubspot' ) ),
                'action' => $hs_on ? __( 'Manage', 'plug-chatbot' ) : __( 'Set up', 'plug-chatbot' ),
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_app_render_integrations' ) ) {
    function nafcorp_app_render_integrations() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $view = isset( $_GET['integration'] ) ? sanitize_key( wp_unslash( $_GET['integration'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- picks the view, changes nothing.

        nafcorp_app_open_page(
            NAFCORP_INTEGRATIONS_PAGE,
            array(
                'hs_connected'    => array( 'success', __( 'HubSpot is connected. New leads are sent to it about a minute after they are saved.', 'plug-chatbot' ) ),
                'hs_saved'        => array( 'success', __( 'HubSpot settings saved.', 'plug-chatbot' ) ),
                'hs_disconnected' => array( 'success', __( 'HubSpot is disconnected and the key was deleted. Contacts already in HubSpot stay there.', 'plug-chatbot' ) ),
                'hs_queued'       => array( 'success', __( 'Your leads are being sent to HubSpot, 10 at a time. This page shows the progress.', 'plug-chatbot' ) ),
                'hs_retry'        => array( 'success', __( 'Failed leads will be tried again in a moment.', 'plug-chatbot' ) ),
                'hs_empty'        => array( 'error', __( 'Paste your HubSpot key.', 'plug-chatbot' ) ),
                'hs_token'        => array( 'error', __( 'HubSpot did not accept this key. Copy it again from HubSpot and paste the whole key.', 'plug-chatbot' ) ),
                'hs_scope'        => array( 'error', __( 'This key cannot read contacts. In HubSpot, give it the crm.objects.contacts.read and crm.objects.contacts.write scopes.', 'plug-chatbot' ) ),
                'hs_network'      => array( 'error', __( 'Could not reach HubSpot from this site. Try again in a moment.', 'plug-chatbot' ) ),
                'hs_encrypt'      => array( 'error', __( 'The key could not be saved safely on this server (OpenSSL is missing).', 'plug-chatbot' ) ),
                'mc_connected'    => array( 'success', __( 'Connected. Now add the webhook in Meta (step below), then send a test message.', 'plug-chatbot' ) ),
                'mc_saved'        => array( 'success', __( 'Settings saved.', 'plug-chatbot' ) ),
                'mc_disconnected' => array( 'success', __( 'Disconnected and the keys were deleted. Conversations stay in Conversations.', 'plug-chatbot' ) ),
                'mc_error'        => array( 'error', __( 'Could not connect. See the reason below.', 'plug-chatbot' ) ),
            )
        );

        if ( 'hubspot' === $view ) {
            nafcorp_integrations_hubspot_view();
        } elseif ( 'whatsapp' === $view || 'messenger' === $view ) {
            nafcorp_integrations_meta_view( $view );
        } else {
            nafcorp_integrations_overview();
        }
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_integrations_overview' ) ) {
    function nafcorp_integrations_overview() {
        $cards = nafcorp_integrations_cards();
        $on    = count( array_filter( wp_list_pluck( $cards, 'on' ) ) );
        ?>
        <div class="nafcorp-in">
            <section class="nafcorp-ui-card nafcorp-in-hero">
                <div>
                    <p class="nafcorp-in-eyebrow"><?php esc_html_e( 'For every chatbot', 'plug-chatbot' ); ?></p>
                    <h2><?php esc_html_e( 'Connect once, use everywhere', 'plug-chatbot' ); ?></h2>
                    <p><?php esc_html_e( 'Set up live chat, WhatsApp, Messenger, Instagram and HubSpot one time. Every chatbot template on this site uses the same connections, so leads and conversations stay in one place.', 'plug-chatbot' ); ?></p>
                    <p class="nafcorp-in-count">
                        <strong><?php echo esc_html( number_format_i18n( $on ) ); ?></strong>
                        <?php
                        /* translators: %d: number of integrations. */
                        echo esc_html( sprintf( __( 'of %d turned on', 'plug-chatbot' ), count( $cards ) ) );
                        ?>
                        <span class="nafcorp-in-dots" aria-hidden="true">
                            <?php foreach ( $cards as $card ) : ?>
                                <i class="<?php echo $card['on'] ? 'is-on' : ''; ?>"></i>
                            <?php endforeach; ?>
                        </span>
                    </p>
                </div>
                <div class="nafcorp-in-hub" aria-hidden="true">
                    <div class="nafcorp-in-hub-col">
                        <?php foreach ( array( 'live', 'whatsapp' ) as $key ) : ?>
                            <span class="nafcorp-in-hub-node is-live<?php echo $cards[ $key ]['on'] ? ' is-on' : ''; ?>"><?php echo wp_kses( nafcorp_app_icon( $cards[ $key ]['icon'], 18 ), nafcorp_kses_ui_allowed() ); ?></span>
                        <?php endforeach; ?>
                    </div>
                    <span class="nafcorp-in-hub-core"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                    <div class="nafcorp-in-hub-col">
                        <?php foreach ( array( 'messenger', 'hubspot' ) as $key ) : ?>
                            <span class="nafcorp-in-hub-node is-crm<?php echo $cards[ $key ]['on'] ? ' is-on' : ''; ?>"><?php echo wp_kses( nafcorp_app_icon( $cards[ $key ]['icon'], 18 ), nafcorp_kses_ui_allowed() ); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>

            <div class="nafcorp-in-grid">
                <?php foreach ( $cards as $key => $card ) : ?>
                    <section class="nafcorp-ui-card nafcorp-in-card" id="nafcorp-in-<?php echo esc_attr( $key ); ?>">
                        <div class="nafcorp-in-card-top">
                            <span class="nafcorp-in-icon <?php echo esc_attr( $card['tone'] ); ?>"><?php echo wp_kses( nafcorp_app_icon( $card['icon'], 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                            <span class="nafcorp-ui-pill <?php echo esc_attr( $card['state'][0] ); ?>"><?php echo esc_html( $card['state'][1] ); ?></span>
                        </div>
                        <p class="nafcorp-in-eyebrow"><?php echo esc_html( $card['kind'] ); ?></p>
                        <h2><?php echo esc_html( $card['title'] ); ?></h2>
                        <p class="nafcorp-in-text"><?php echo esc_html( $card['text'] ); ?></p>
                        <ul class="nafcorp-in-chips">
                            <?php foreach ( $card['chips'] as $chip ) : ?>
                                <li><?php echo esc_html( $chip ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="nafcorp-in-foot">
                            <span><?php echo esc_html( $card['foot'] ); ?></span>
                            <a href="<?php echo esc_url( $card['link'] ); ?>"><?php echo esc_html( $card['action'] ); ?> &rarr;</a>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_key_form' ) ) {
    /**
     * The "paste your key" form.
     *
     * @param string $button Button text.
     */
    function nafcorp_integrations_key_form( $button ) {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-in-key">
            <?php wp_nonce_field( 'nafcorp_hubspot_connect' ); ?>
            <input type="hidden" name="action" value="nafcorp_hubspot_connect">
            <label for="nafcorp-hs-key"><?php esc_html_e( 'HubSpot key', 'plug-chatbot' ); ?></label>
            <div class="nafcorp-in-key-row">
                <input type="password" id="nafcorp-hs-key" name="hubspot_key" autocomplete="off" spellcheck="false" required placeholder="<?php esc_attr_e( 'Paste the key from HubSpot', 'plug-chatbot' ); ?>">
                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php echo esc_html( $button ); ?></button>
            </div>
            <small><?php esc_html_e( 'We check the key with HubSpot first. It is saved encrypted in WordPress and only used to send your leads to HubSpot.', 'plug-chatbot' ); ?></small>
        </form>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_hubspot_view' ) ) {
    function nafcorp_integrations_hubspot_view() {
        $settings  = nafcorp_hubspot_settings();
        $connected = nafcorp_hubspot_connected();
        $privacy   = __( 'When HubSpot is connected, this site sends each lead\'s name, email and phone, and (if you keep notes on) the chat, the page it started on and the lead details to your HubSpot account. HubSpot\'s own terms and privacy policy apply.', 'plug-chatbot' );
        ?>
        <div class="nafcorp-in">
            <p><a class="nafcorp-in-back" href="<?php echo esc_url( nafcorp_integrations_url() ); ?>">&larr; <?php esc_html_e( 'All integrations', 'plug-chatbot' ); ?></a></p>

            <?php if ( ! $connected ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel">
                    <?php nafcorp_app_card_head( 'users', __( 'Connect HubSpot', 'plug-chatbot' ), __( 'Leads from the chatbot become HubSpot contacts, with the chat as a note.', 'plug-chatbot' ) ); ?>
                    <ol class="nafcorp-in-steps">
                        <li><?php esc_html_e( 'In HubSpot, open Development, then Keys, then Service keys, and create a key. (If your account still has a private app, its access token works too.)', 'plug-chatbot' ); ?></li>
                        <li>
                            <?php esc_html_e( 'Give the key these two scopes:', 'plug-chatbot' ); ?>
                            <code>crm.objects.contacts.read</code> <code>crm.objects.contacts.write</code>
                        </li>
                        <li><?php esc_html_e( 'Copy the key and paste it below.', 'plug-chatbot' ); ?></li>
                    </ol>
                    <?php nafcorp_integrations_key_form( __( 'Connect', 'plug-chatbot' ) ); ?>
                    <p class="nafcorp-ui-help nafcorp-in-privacy">
                        <?php echo esc_html( $privacy ); ?>
                        <a href="https://legal.hubspot.com/privacy-policy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'HubSpot privacy policy', 'plug-chatbot' ); ?></a>
                    </p>
                </section>
                <?php
                return;
            endif;

            $counts = nafcorp_hubspot_counts();
            $recent = nafcorp_hubspot_recent( 10 );
            ?>

            <?php if ( '' !== $settings['problem'] ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel nafcorp-in-alert">
                    <?php
                    nafcorp_app_card_head(
                        'alertCircle',
                        __( 'HubSpot stopped accepting the key', 'plug-chatbot' ),
                        'scope' === $settings['problem']
                            ? __( 'The key lost the contacts scopes. Give it crm.objects.contacts.read and crm.objects.contacts.write, or paste a new key. Leads wait and are sent once it works.', 'plug-chatbot' )
                            : __( 'The key was deleted, rotated or expired in HubSpot. Paste a new key. Leads wait and are sent once it works.', 'plug-chatbot' ),
                        '',
                        '',
                        'pink'
                    );
                    nafcorp_integrations_key_form( __( 'Save new key', 'plug-chatbot' ) );
                    ?>
                </section>
            <?php endif; ?>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <div class="nafcorp-in-status">
                    <span class="nafcorp-in-icon is-orange"><?php echo wp_kses( nafcorp_app_icon( 'users', 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                    <div>
                        <h2><?php esc_html_e( 'HubSpot', 'plug-chatbot' ); ?>
                            <?php if ( '' === $settings['problem'] ) : ?>
                                <span class="nafcorp-ui-pill is-good"><?php esc_html_e( 'Connected', 'plug-chatbot' ); ?></span>
                            <?php else : ?>
                                <span class="nafcorp-ui-pill is-bad"><?php esc_html_e( 'Needs attention', 'plug-chatbot' ); ?></span>
                            <?php endif; ?>
                        </h2>
                        <p>
                            <?php
                            $bits = array();
                            if ( (int) $settings['portal_id'] > 0 ) {
                                /* translators: %d: HubSpot account ID. */
                                $bits[] = sprintf( __( 'Account %d', 'plug-chatbot' ), (int) $settings['portal_id'] );
                            }
                            if ( '' !== $settings['connected_at'] ) {
                                /* translators: %s: date. */
                                $bits[] = sprintf( __( 'connected %s', 'plug-chatbot' ), nafcorp_app_when( $settings['connected_at'] ) );
                            }
                            echo esc_html( implode( ' · ', $bits ) );
                            ?>
                        </p>
                    </div>
                </div>

                <div class="nafcorp-in-figures">
                    <div><strong><?php echo esc_html( number_format_i18n( $counts['synced'] ) ); ?></strong><span><?php esc_html_e( 'Leads sent', 'plug-chatbot' ); ?></span></div>
                    <div><strong><?php echo esc_html( number_format_i18n( $counts['queued'] ) ); ?></strong><span><?php esc_html_e( 'Waiting to send', 'plug-chatbot' ); ?></span></div>
                    <div class="<?php echo $counts['failed'] > 0 ? 'is-bad' : ''; ?>"><strong><?php echo esc_html( number_format_i18n( $counts['failed'] ) ); ?></strong><span><?php esc_html_e( 'Failed', 'plug-chatbot' ); ?></span></div>
                </div>

                <div class="nafcorp-in-actions">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Send your newest 1,000 leads to HubSpot? Contacts that are already there are updated, not copied.', 'plug-chatbot' ); ?>">
                        <?php wp_nonce_field( 'nafcorp_hubspot_send_all' ); ?>
                        <input type="hidden" name="action" value="nafcorp_hubspot_send_all">
                        <button type="submit" class="nafcorp-ui-btn"><?php echo wp_kses( nafcorp_app_icon( 'send', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Send all leads now', 'plug-chatbot' ); ?></button>
                    </form>
                    <?php if ( $counts['failed'] > 0 ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                            <?php wp_nonce_field( 'nafcorp_hubspot_retry' ); ?>
                            <input type="hidden" name="action" value="nafcorp_hubspot_retry">
                            <button type="submit" class="nafcorp-ui-btn"><?php echo wp_kses( nafcorp_app_icon( 'refresh', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Try failed leads again', 'plug-chatbot' ); ?></button>
                        </form>
                    <?php endif; ?>
                    <details class="nafcorp-in-change">
                        <summary class="nafcorp-ui-btn"><?php esc_html_e( 'Change key', 'plug-chatbot' ); ?></summary>
                        <?php nafcorp_integrations_key_form( __( 'Save new key', 'plug-chatbot' ) ); ?>
                    </details>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Disconnect HubSpot? The key is deleted and new leads are no longer sent. Contacts already in HubSpot stay there.', 'plug-chatbot' ); ?>">
                        <?php wp_nonce_field( 'nafcorp_hubspot_disconnect' ); ?>
                        <input type="hidden" name="action" value="nafcorp_hubspot_disconnect">
                        <button type="submit" class="nafcorp-ui-btn is-quiet is-danger"><?php esc_html_e( 'Disconnect', 'plug-chatbot' ); ?></button>
                    </form>
                </div>
            </section>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <?php nafcorp_app_card_head( 'zap', __( 'What is sent', 'plug-chatbot' ), __( 'For every chatbot template on this site.', 'plug-chatbot' ) ); ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'nafcorp_hubspot_save' ); ?>
                    <input type="hidden" name="action" value="nafcorp_hubspot_save">
                    <?php
                    nafcorp_integrations_switch( 'sync_leads', (bool) $settings['sync_leads'], __( 'Send new leads to HubSpot', 'plug-chatbot' ), __( 'Name, email and phone. A lead with an email already in HubSpot updates that contact instead of making a new one.', 'plug-chatbot' ) );
                    nafcorp_integrations_switch( 'notes', (bool) $settings['notes'], __( 'Add the chat as a note', 'plug-chatbot' ), __( 'The page it started on, the lead score and details, and the chat. The note is updated when the chat ends.', 'plug-chatbot' ) );
                    nafcorp_integrations_switch( 'summaries', (bool) $settings['summaries'], __( 'Add an AI summary to the note', 'plug-chatbot' ), __( 'Your AI service writes a few lines about what the visitor wants and the next step, once the chat ends. Up to 50 a day.', 'plug-chatbot' ) );
                    ?>
                    <p class="nafcorp-in-save"><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></p>
                </form>
                <p class="nafcorp-ui-help nafcorp-in-privacy">
                    <?php echo esc_html( $privacy ); ?>
                    <a href="https://legal.hubspot.com/privacy-policy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'HubSpot privacy policy', 'plug-chatbot' ); ?></a>
                </p>
            </section>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <?php nafcorp_app_card_head( 'clock', __( 'Newest leads', 'plug-chatbot' ), __( 'Leads are sent about a minute after their last change.', 'plug-chatbot' ), nafcorp_app_url( 'nafcorp-ai-intake-leads' ), __( 'All leads', 'plug-chatbot' ) ); ?>
                <?php if ( ! $recent ) : ?>
                    <div class="nafcorp-ui-empty"><strong><?php esc_html_e( 'Nothing sent yet', 'plug-chatbot' ); ?></strong><?php esc_html_e( 'New leads show here. Use "Send all leads now" for leads saved before you connected HubSpot.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <div class="nafcorp-ui-table-scroll">
                        <table class="nafcorp-in-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Lead', 'plug-chatbot' ); ?></th>
                                    <th><?php esc_html_e( 'Status', 'plug-chatbot' ); ?></th>
                                    <th><?php esc_html_e( 'When', 'plug-chatbot' ); ?></th>
                                    <th><span class="screen-reader-text"><?php esc_html_e( 'HubSpot link', 'plug-chatbot' ); ?></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $recent as $row ) : ?>
                                    <?php
                                    $pill = array(
                                        'synced' => array( 'is-good', __( 'Sent', 'plug-chatbot' ) ),
                                        'queued' => array( 'is-free', __( 'Sending soon', 'plug-chatbot' ) ),
                                        'failed' => array( 'is-bad', __( 'Failed', 'plug-chatbot' ) ),
                                    )[ $row['status'] ] ?? array( '', $row['status'] );
                                    $who  = '' !== (string) $row['name'] ? $row['name'] : ( '' !== (string) $row['email'] ? $row['email'] : __( 'Visitor', 'plug-chatbot' ) );
                                    $url  = 'synced' === $row['status'] ? nafcorp_hubspot_contact_url( $row['contact_id'] ) : '';
                                    ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-leads', array( 'lead' => (int) $row['lead_id'] ) ) ); ?>"><?php echo esc_html( $who ); ?></a>
                                            <?php if ( '' !== (string) $row['name'] && '' !== (string) $row['email'] ) : ?>
                                                <small><?php echo esc_html( $row['email'] ); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="nafcorp-ui-pill <?php echo esc_attr( $pill[0] ); ?>"><?php echo esc_html( $pill[1] ); ?></span>
                                            <?php if ( '' !== (string) $row['error'] ) : ?>
                                                <small class="nafcorp-in-error"><?php echo esc_html( $row['error'] ); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo esc_html( nafcorp_app_when( 'synced' === $row['status'] ? $row['synced_at'] : $row['next_at'] ) ); ?></td>
                                        <td>
                                            <?php if ( '' !== $url ) : ?>
                                                <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in HubSpot', 'plug-chatbot' ); ?></a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_switch' ) ) {
    function nafcorp_integrations_switch( $name, $checked, $title, $text ) {
        $id = 'nafcorp-hs-' . sanitize_html_class( $name );
        ?>
        <div class="nafcorp-ui-switch-row">
            <span>
                <label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $title ); ?></strong></label>
                <small><?php echo esc_html( $text ); ?></small>
            </span>
            <span class="nafcorp-ui-switch">
                <input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $checked ); ?>>
                <span aria-hidden="true"></span>
            </span>
        </div>
        <?php
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_integrations_back' ) ) {
    function nafcorp_integrations_back( $notice, $integration = 'hubspot' ) {
        wp_safe_redirect(
            nafcorp_integrations_url(
                array(
                    'integration'    => $integration,
                    'nafcorp_notice' => $notice,
                )
            )
        );
        exit;
    }
}

add_action(
    'admin_post_nafcorp_hubspot_connect',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_hubspot_connect' );
        // The key is checked with HubSpot and stored encrypted; it is not
        // changed by sanitize_text_field (keys are letters, digits and dashes).
        $key = isset( $_POST['hubspot_key'] ) ? sanitize_text_field( wp_unslash( $_POST['hubspot_key'] ) ) : '';
        $res = nafcorp_hubspot_connect( $key );
        if ( is_wp_error( $res ) ) {
            $code = $res->get_error_code();
            nafcorp_integrations_back( in_array( $code, array( 'empty', 'token', 'scope', 'encrypt' ), true ) ? 'hs_' . $code : 'hs_network' );
        }
        nafcorp_integrations_back( 'hs_connected' );
    }
);

add_action(
    'admin_post_nafcorp_hubspot_save',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_hubspot_save' );
        nafcorp_hubspot_save_settings(
            array(
                'sync_leads' => ! empty( $_POST['sync_leads'] ),
                'notes'      => ! empty( $_POST['notes'] ),
                'summaries'  => ! empty( $_POST['summaries'] ),
            )
        );
        nafcorp_integrations_back( 'hs_saved' );
    }
);

add_action(
    'admin_post_nafcorp_hubspot_send_all',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_hubspot_send_all' );
        nafcorp_hubspot_queue_all();
        // Start the first 10 now, so the page shows progress right away.
        nafcorp_hubspot_run();
        nafcorp_integrations_back( 'hs_queued' );
    }
);

add_action(
    'admin_post_nafcorp_hubspot_retry',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_hubspot_retry' );
        nafcorp_hubspot_retry_failed();
        nafcorp_integrations_back( 'hs_retry' );
    }
);

add_action(
    'admin_post_nafcorp_hubspot_disconnect',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_hubspot_disconnect' );
        nafcorp_hubspot_disconnect();
        nafcorp_integrations_back( 'hs_disconnected' );
    }
);

require_once __DIR__ . '/integrations-meta.php';
