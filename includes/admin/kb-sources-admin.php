<?php
/**
 * Knowledge step: "This site's pages and posts" card and its actions.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_kbs_render' ) ) {
    /**
     * Cards shown in AI Builder, step Knowledge (live chatbot only).
     */
    function nafcorp_kbs_render() {
        $s     = nafcorp_kb_site_settings();
        $types = nafcorp_kb_site_types();
        nafcorp_builder_card_open( 'globe', __( "This site's pages and posts", 'plug-chatbot' ), __( 'The chatbot learns your published pages. When you update a page, it learns the new text; when you unpublish or delete it, the chatbot forgets it.', 'plug-chatbot' ), 'teal' );
        ?>
        <div class="nafcorp-kbs" data-kbs data-source="site">
            <?php nafcorp_builder_switch( 'kbs_site_enabled', $s['enabled'], __( 'Learn from this site', 'plug-chatbot' ), __( 'Pages with a password, drafts and private pages are never used.', 'plug-chatbot' ), 'data-kbs-enabled' ); ?>
            <fieldset class="nafcorp-ui-field">
                <legend><?php esc_html_e( 'What to learn', 'plug-chatbot' ); ?></legend>
                <div class="nafcorp-ui-checks">
                    <?php foreach ( $types as $slug => $label ) : ?>
                        <label class="nafcorp-ui-check"><input type="checkbox" value="<?php echo esc_attr( $slug ); ?>" data-kbs-type <?php checked( in_array( $slug, $s['types'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <p class="nafcorp-ui-help">
                <?php
                /* translators: 1: page limit, 2: minimum characters. */
                echo esc_html( sprintf( __( 'Up to %1$s pages, newest first. Pages with less than %2$s characters of text are skipped.', 'plug-chatbot' ), number_format_i18n( NAFCORP_KB_SITE_MAX ), number_format_i18n( NAFCORP_KB_MIN_CHARS ) ) );
                ?>
            </p>
            <p><button type="button" class="nafcorp-ui-btn nafcorp-ui-btn-primary" data-kbs-save><?php esc_html_e( 'Save and sync', 'plug-chatbot' ); ?></button> <span class="nafcorp-kbs-msg" role="status" data-kbs-msg></span></p>
            <div class="nafcorp-kbs-counts" data-kbs-counts></div>
            <div class="nafcorp-kbs-tools">
                <label class="screen-reader-text" for="nafcorp-kbs-search"><?php esc_html_e( 'Search pages', 'plug-chatbot' ); ?></label>
                <input type="search" id="nafcorp-kbs-search" placeholder="<?php esc_attr_e( 'Search pages', 'plug-chatbot' ); ?>" data-kbs-search>
                <label class="screen-reader-text" for="nafcorp-kbs-filter"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></label>
                <select id="nafcorp-kbs-filter" data-kbs-filter>
                    <option value=""><?php esc_html_e( 'All', 'plug-chatbot' ); ?></option>
                    <option value="synced"><?php esc_html_e( 'Learned', 'plug-chatbot' ); ?></option>
                    <option value="queued"><?php esc_html_e( 'Waiting', 'plug-chatbot' ); ?></option>
                    <option value="failed"><?php esc_html_e( 'Failed', 'plug-chatbot' ); ?></option>
                    <option value="skipped"><?php esc_html_e( 'Too short', 'plug-chatbot' ); ?></option>
                    <option value="excluded"><?php esc_html_e( 'Left out', 'plug-chatbot' ); ?></option>
                </select>
            </div>
            <div class="nafcorp-ui-table-scroll"><table class="nafcorp-ui-table nafcorp-kbs-table">
                <thead><tr>
                    <th scope="col"><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Status', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Last learned', 'plug-chatbot' ); ?></th>
                    <th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'plug-chatbot' ); ?></span></th>
                </tr></thead>
                <tbody data-kbs-rows></tbody>
            </table></div>
            <div class="nafcorp-kbs-pager" data-kbs-pager></div>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

if ( ! function_exists( 'nafcorp_kbs_assets' ) ) {
    /**
     * Script for the cards (Knowledge step of the live chatbot).
     */
    function nafcorp_kbs_assets() {
        if ( 'nafcorp-ai-intake-settings' !== nafcorp_app_current_page() || ! current_user_can( 'manage_options' ) || '' !== nafcorp_template_editing_id() ) {
            return;
        }
        $file = dirname( __DIR__, 2 ) . '/assets/js/admin-kb-sources.js';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-kb-sources', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-kb-sources.js', array(), $ver, true );
        wp_localize_script(
            'nafcorp-admin-kb-sources',
            'nafcorpKbs',
            array(
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'nafcorp_kb_sources' ),
                'i18n'    => array(
                    'synced'   => __( 'Learned', 'plug-chatbot' ),
                    'queued'   => __( 'Waiting', 'plug-chatbot' ),
                    'remove'   => __( 'Removing', 'plug-chatbot' ),
                    'failed'   => __( 'Failed', 'plug-chatbot' ),
                    'skipped'  => __( 'Too short', 'plug-chatbot' ),
                    'excluded' => __( 'Left out', 'plug-chatbot' ),
                    'never'    => __( 'Not yet', 'plug-chatbot' ),
                    'leaveOut' => __( 'Leave out', 'plug-chatbot' ),
                    'useAgain' => __( 'Use again', 'plug-chatbot' ),
                    'resync'   => __( 'Learn again', 'plug-chatbot' ),
                    'empty'    => __( 'No pages yet. Turn on "Learn from this site", pick what to learn and press Save and sync.', 'plug-chatbot' ),
                    'saved'    => __( 'Saved. Syncing…', 'plug-chatbot' ),
                    'working'  => __( 'Syncing… %s left', 'plug-chatbot' ),
                    'done'     => __( 'All pages are up to date.', 'plug-chatbot' ),
                    'error'    => __( 'Something went wrong. Please try again.', 'plug-chatbot' ),
                    'counts'   => __( '%1$s learned · %2$s waiting · %3$s failed · %4$s too short · %5$s left out', 'plug-chatbot' ),
                    'prev'     => __( 'Previous', 'plug-chatbot' ),
                    'next'     => __( 'Next', 'plug-chatbot' ),
                    'page'     => __( 'Page %1$s of %2$s', 'plug-chatbot' ),
                    'chars'    => __( '%s characters', 'plug-chatbot' ),
                ),
            )
        );
    }
}
add_action( 'admin_enqueue_scripts', 'nafcorp_kbs_assets' );

if ( ! function_exists( 'nafcorp_kbs_check' ) ) {
    /**
     * Admin + nonce for every action.
     */
    function nafcorp_kbs_check() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'error' => __( 'You are not allowed to do this.', 'plug-chatbot' ) ), 403 );
        }
        check_ajax_referer( 'nafcorp_kb_sources', 'nonce' );
    }
}

if ( ! function_exists( 'nafcorp_kbs_state' ) ) {
    /**
     * Counts and one page of items for the list.
     *
     * @return array
     */
    function nafcorp_kbs_state() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in nafcorp_kbs_check().
        $status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        $page   = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
        $search = isset( $_POST['search'] ) ? nafcorp_cut( sanitize_text_field( wp_unslash( $_POST['search'] ) ), 100 ) : '';
        // phpcs:enable
        $status = in_array( $status, array( 'synced', 'queued', 'failed', 'skipped', 'excluded' ), true ) ? $status : '';
        $src    = nafcorp_kb_site_source_id( false );
        $list   = $src ? nafcorp_kb_items_page( $src, $status, $page, $search ) : array( 'items' => array(), 'total' => 0, 'per' => 20 );
        $items  = array();
        foreach ( $list['items'] as $row ) {
            $items[] = array(
                'id'       => (int) $row['id'],
                'title'    => '' !== $row['title'] ? $row['title'] : __( '(no title)', 'plug-chatbot' ),
                'url'      => $row['url'],
                'edit'     => (int) $row['post_id'] ? (string) get_edit_post_link( (int) $row['post_id'], 'raw' ) : '',
                'status'   => $row['status'],
                'error'    => 'too_short' === $row['error'] ? '' : $row['error'],
                'chars'    => (int) $row['chars'],
                'synced'   => $row['synced_at'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['synced_at'] . ' UTC' ) ) : '',
                'excluded' => (bool) $row['excluded'],
            );
        }
        return array(
            'counts'  => $src ? nafcorp_kb_counts( $src ) : nafcorp_kb_counts( 0 ),
            'items'   => $items,
            'total'   => (int) $list['total'],
            'per'     => (int) $list['per'],
            'page'    => max( 1, $page ),
            'pending' => nafcorp_kb_pending_count(),
        );
    }
}

if ( ! function_exists( 'nafcorp_kbs_ajax_list' ) ) {
    function nafcorp_kbs_ajax_list() {
        nafcorp_kbs_check();
        wp_send_json_success( nafcorp_kbs_state() );
    }
}
add_action( 'wp_ajax_nafcorp_kbs_list', 'nafcorp_kbs_ajax_list' );

if ( ! function_exists( 'nafcorp_kbs_ajax_save' ) ) {
    function nafcorp_kbs_ajax_save() {
        nafcorp_kbs_check();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in nafcorp_kbs_check().
        $enabled = ! empty( $_POST['enabled'] );
        $types   = isset( $_POST['types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['types'] ) ) : array();
        // phpcs:enable
        nafcorp_kb_site_save_settings( $enabled, $types );
        nafcorp_kb_site_queue_all();
        wp_send_json_success( nafcorp_kbs_state() );
    }
}
add_action( 'wp_ajax_nafcorp_kbs_save', 'nafcorp_kbs_ajax_save' );

if ( ! function_exists( 'nafcorp_kbs_ajax_run' ) ) {
    /**
     * One sync batch while the owner watches (works without WP-Cron).
     */
    function nafcorp_kbs_ajax_run() {
        nafcorp_kbs_check();
        nafcorp_kb_sync_run();
        wp_send_json_success( nafcorp_kbs_state() );
    }
}
add_action( 'wp_ajax_nafcorp_kbs_run', 'nafcorp_kbs_ajax_run' );

if ( ! function_exists( 'nafcorp_kbs_ajax_item' ) ) {
    function nafcorp_kbs_ajax_item() {
        nafcorp_kbs_check();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in nafcorp_kbs_check().
        $id = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
        $op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
        // phpcs:enable
        if ( ! nafcorp_kb_item_action( $id, $op ) ) {
            wp_send_json_error( array( 'error' => __( 'That page was not found.', 'plug-chatbot' ) ), 404 );
        }
        wp_send_json_success( nafcorp_kbs_state() );
    }
}
add_action( 'wp_ajax_nafcorp_kbs_item', 'nafcorp_kbs_ajax_item' );
