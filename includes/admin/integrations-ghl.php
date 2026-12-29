<?php
/**
 * Integrations, GoHighLevel: connect with a Private Integration token and
 * the Location ID, choose what is sent, and see how sending goes.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_integrations_ghl_key_form' ) ) {
    /**
     * The "paste your token" form.
     *
     * @param string $button Button text.
     */
    function nafcorp_integrations_ghl_key_form( $button ) {
        $settings = nafcorp_ghl_settings();
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-in-key">
            <?php wp_nonce_field( 'nafcorp_ghl_connect' ); ?>
            <input type="hidden" name="action" value="nafcorp_ghl_connect">
            <label for="nafcorp-ghl-location"><?php esc_html_e( 'Location ID', 'plug-chatbot' ); ?></label>
            <div class="nafcorp-in-key-row">
                <input type="text" id="nafcorp-ghl-location" name="location_id" maxlength="64" autocomplete="off" spellcheck="false" required value="<?php echo esc_attr( $settings['location_id'] ); ?>" placeholder="<?php esc_attr_e( 'For example ve9EPM428h8vShlRW1KT', 'plug-chatbot' ); ?>">
            </div>
            <label for="nafcorp-ghl-key"><?php esc_html_e( 'Private Integration token', 'plug-chatbot' ); ?></label>
            <div class="nafcorp-in-key-row">
                <input type="password" id="nafcorp-ghl-key" name="ghl_token" autocomplete="off" spellcheck="false" required placeholder="<?php esc_attr_e( 'Paste the token from GoHighLevel', 'plug-chatbot' ); ?>">
                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php echo esc_html( $button ); ?></button>
            </div>
            <small><?php esc_html_e( 'We check the token with GoHighLevel first. It is saved encrypted in WordPress and only used to send your leads and notes to GoHighLevel.', 'plug-chatbot' ); ?></small>
        </form>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_integrations_ghl_view' ) ) {
    function nafcorp_integrations_ghl_view() {
        $settings  = nafcorp_ghl_settings();
        $connected = nafcorp_ghl_connected();
        $error     = function_exists( 'nafcorp_integrations_meta_error' ) ? nafcorp_integrations_meta_error() : '';
        $privacy   = __( 'When GoHighLevel is connected, this site sends each lead\'s name, email, phone, country and city, and (if you keep notes on) the chat, the page it started on, the lead details and appointment and ticket details to your GoHighLevel sub-account. GoHighLevel\'s own terms and privacy policy apply.', 'plug-chatbot' );
        $policy    = 'https://www.gohighlevel.com/privacy-policy';
        ?>
        <div class="nafcorp-in">
            <p><a class="nafcorp-in-back" href="<?php echo esc_url( nafcorp_integrations_url() ); ?>">&larr; <?php esc_html_e( 'All integrations', 'plug-chatbot' ); ?></a></p>

            <?php if ( '' !== $error ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel nafcorp-in-alert">
                    <?php nafcorp_app_card_head( 'alertCircle', __( 'Could not connect', 'plug-chatbot' ), $error, '', '', 'pink' ); ?>
                </section>
            <?php endif; ?>

            <?php if ( ! $connected ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel">
                    <?php nafcorp_app_card_head( 'trendingUp', __( 'Connect GoHighLevel', 'plug-chatbot' ), __( 'Leads from the chatbot become GoHighLevel contacts, with the chat as a note.', 'plug-chatbot' ) ); ?>
                    <ol class="nafcorp-in-steps">
                        <li><?php esc_html_e( 'In GoHighLevel, open the sub-account, then Settings, then Private Integrations, and create a new integration.', 'plug-chatbot' ); ?></li>
                        <li>
                            <?php esc_html_e( 'Give it these scopes:', 'plug-chatbot' ); ?>
                            <code>contacts.readonly</code> <code>contacts.write</code> <code>locations.readonly</code>
                        </li>
                        <li><?php esc_html_e( 'Copy the token. Then open Settings, then Business Profile, and copy the Location ID.', 'plug-chatbot' ); ?></li>
                        <li><?php esc_html_e( 'Paste both below and press Connect.', 'plug-chatbot' ); ?></li>
                    </ol>
                    <?php nafcorp_integrations_ghl_key_form( __( 'Connect', 'plug-chatbot' ) ); ?>
                    <p class="nafcorp-ui-help nafcorp-in-privacy">
                        <?php echo esc_html( $privacy ); ?>
                        <a href="<?php echo esc_url( $policy ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'GoHighLevel privacy policy', 'plug-chatbot' ); ?></a>
                    </p>
                </section>
            </div>
                <?php
                return;
            endif;

            $counts = nafcorp_ghl_counts();
            ?>

            <?php if ( '' !== $settings['problem'] ) : ?>
                <section class="nafcorp-ui-card nafcorp-in-panel nafcorp-in-alert">
                    <?php
                    nafcorp_app_card_head(
                        'alertCircle',
                        __( 'GoHighLevel stopped accepting the token', 'plug-chatbot' ),
                        'scope' === $settings['problem']
                            ? __( 'The token cannot use contacts in this location any more. Give it contacts.readonly and contacts.write, or paste a new token. Leads wait and are sent once it works.', 'plug-chatbot' )
                            : __( 'The token was deleted or changed in GoHighLevel. Paste a new token. Leads wait and are sent once it works.', 'plug-chatbot' ),
                        '',
                        '',
                        'pink'
                    );
                    nafcorp_integrations_ghl_key_form( __( 'Save new token', 'plug-chatbot' ) );
                    ?>
                </section>
            <?php endif; ?>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <div class="nafcorp-in-status">
                    <span class="nafcorp-in-icon is-teal"><?php echo wp_kses( nafcorp_app_icon( 'trendingUp', 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                    <div>
                        <h2><?php esc_html_e( 'GoHighLevel', 'plug-chatbot' ); ?>
                            <?php if ( '' === $settings['problem'] ) : ?>
                                <span class="nafcorp-ui-pill is-good"><?php esc_html_e( 'Connected', 'plug-chatbot' ); ?></span>
                            <?php else : ?>
                                <span class="nafcorp-ui-pill is-bad"><?php esc_html_e( 'Needs attention', 'plug-chatbot' ); ?></span>
                            <?php endif; ?>
                        </h2>
                        <p>
                            <?php
                            $bits = array( '' !== $settings['location_name'] ? $settings['location_name'] : $settings['location_id'] );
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
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Send your newest 1,000 leads to GoHighLevel? Contacts with the same email or phone are updated, not copied.', 'plug-chatbot' ); ?>">
                        <?php wp_nonce_field( 'nafcorp_ghl_send_all' ); ?>
                        <input type="hidden" name="action" value="nafcorp_ghl_send_all">
                        <button type="submit" class="nafcorp-ui-btn"><?php echo wp_kses( nafcorp_app_icon( 'send', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Send all leads now', 'plug-chatbot' ); ?></button>
                    </form>
                    <?php if ( $counts['failed'] > 0 ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                            <?php wp_nonce_field( 'nafcorp_ghl_retry' ); ?>
                            <input type="hidden" name="action" value="nafcorp_ghl_retry">
                            <button type="submit" class="nafcorp-ui-btn"><?php echo wp_kses( nafcorp_app_icon( 'refresh', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Try failed leads again', 'plug-chatbot' ); ?></button>
                        </form>
                    <?php endif; ?>
                    <details class="nafcorp-in-change">
                        <summary class="nafcorp-ui-btn"><?php esc_html_e( 'Change token', 'plug-chatbot' ); ?></summary>
                        <?php nafcorp_integrations_ghl_key_form( __( 'Save new token', 'plug-chatbot' ) ); ?>
                    </details>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Disconnect GoHighLevel? The token is deleted and new leads are no longer sent. Contacts already in GoHighLevel stay there.', 'plug-chatbot' ); ?>">
                        <?php wp_nonce_field( 'nafcorp_ghl_disconnect' ); ?>
                        <input type="hidden" name="action" value="nafcorp_ghl_disconnect">
                        <button type="submit" class="nafcorp-ui-btn is-quiet is-danger"><?php esc_html_e( 'Disconnect', 'plug-chatbot' ); ?></button>
                    </form>
                </div>
            </section>

            <section class="nafcorp-ui-card nafcorp-in-panel">
                <?php nafcorp_app_card_head( 'zap', __( 'What is sent', 'plug-chatbot' ), __( 'For every chatbot template on this site.', 'plug-chatbot' ) ); ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <?php wp_nonce_field( 'nafcorp_ghl_save' ); ?>
                    <input type="hidden" name="action" value="nafcorp_ghl_save">
                    <?php
                    nafcorp_integrations_switch( 'sync_leads', (bool) $settings['sync_leads'], __( 'Send new leads to GoHighLevel', 'plug-chatbot' ), __( 'Name, email, phone, country and city. A lead with the same email or phone updates that contact instead of making a new one.', 'plug-chatbot' ) );
                    nafcorp_integrations_switch( 'notes', (bool) $settings['notes'], __( 'Add the chat as a note', 'plug-chatbot' ), __( 'The page it started on, the lead details and the chat. The note is updated when the chat ends.', 'plug-chatbot' ) );
                    nafcorp_integrations_switch( 'activity_notes', (bool) $settings['activity_notes'], __( 'Add appointments and tickets as notes', 'plug-chatbot' ), __( 'When a visitor books, moves or cancels an appointment, or leaves a ticket, a short note is added to their contact.', 'plug-chatbot' ) );
                    ?>
                    <?php if ( '' !== (string) $settings['note_problem'] ) : ?>
                        <p class="nafcorp-ui-warn"><?php echo esc_html( sprintf( /* translators: %s: error from GoHighLevel. */ __( 'The last appointment or ticket note could not be sent: %s', 'plug-chatbot' ), (string) $settings['note_problem'] ) ); ?></p>
                    <?php endif; ?>
                    <p class="nafcorp-in-save"><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></p>
                </form>
                <p class="nafcorp-ui-help nafcorp-in-privacy">
                    <?php echo esc_html( $privacy ); ?>
                    <a href="<?php echo esc_url( $policy ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'GoHighLevel privacy policy', 'plug-chatbot' ); ?></a>
                </p>
            </section>
        </div>
        <?php
    }
}

add_action(
    'admin_post_nafcorp_ghl_connect',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_ghl_connect' );
        // The token is checked with GoHighLevel and stored encrypted.
        $token    = isset( $_POST['ghl_token'] ) ? sanitize_text_field( wp_unslash( $_POST['ghl_token'] ) ) : '';
        $location = isset( $_POST['location_id'] ) ? sanitize_text_field( wp_unslash( $_POST['location_id'] ) ) : '';
        $res      = nafcorp_ghl_connect( $token, $location );
        if ( is_wp_error( $res ) ) {
            nafcorp_integrations_meta_error( $res->get_error_message() );
            nafcorp_integrations_back( 'ghl_error', 'gohighlevel' );
        }
        nafcorp_integrations_back( 'ghl_connected', 'gohighlevel' );
    }
);

add_action(
    'admin_post_nafcorp_ghl_save',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_ghl_save' );
        nafcorp_ghl_save_settings(
            array(
                'sync_leads'     => ! empty( $_POST['sync_leads'] ),
                'notes'          => ! empty( $_POST['notes'] ),
                'activity_notes' => ! empty( $_POST['activity_notes'] ),
            )
        );
        nafcorp_integrations_back( 'ghl_saved', 'gohighlevel' );
    }
);

add_action(
    'admin_post_nafcorp_ghl_send_all',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_ghl_send_all' );
        nafcorp_ghl_queue_all();
        nafcorp_integrations_back( 'ghl_sending', 'gohighlevel' );
    }
);

add_action(
    'admin_post_nafcorp_ghl_retry',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_ghl_retry' );
        nafcorp_ghl_retry_failed();
        nafcorp_integrations_back( 'ghl_retry', 'gohighlevel' );
    }
);

add_action(
    'admin_post_nafcorp_ghl_disconnect',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_ghl_disconnect' );
        nafcorp_ghl_disconnect();
        nafcorp_integrations_back( 'ghl_disconnected', 'gohighlevel' );
    }
);
