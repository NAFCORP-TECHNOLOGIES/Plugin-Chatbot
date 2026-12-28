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
        $mfile = dirname( __DIR__, 2 ) . '/assets/js/admin-kb-more.js';
        wp_enqueue_script( 'nafcorp-admin-kb-more', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-kb-more.js', array( 'nafcorp-admin-kb-sources' ), NAFCORP_AI_INTAKE_VERSION . ( is_readable( $mfile ) ? '.' . filemtime( $mfile ) : '' ), true );
        $wfile = dirname( __DIR__, 2 ) . '/assets/js/admin-kb-web.js';
        wp_enqueue_script( 'nafcorp-admin-kb-web', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-kb-web.js', array( 'nafcorp-admin-kb-sources' ), NAFCORP_AI_INTAKE_VERSION . ( is_readable( $wfile ) ? '.' . filemtime( $wfile ) : '' ), true );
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
                    /* translators: %s: number of pages left. */
                    'working'  => __( 'Syncing… %s left', 'plug-chatbot' ),
                    'done'     => __( 'All pages are up to date.', 'plug-chatbot' ),
                    'error'    => __( 'Something went wrong. Please try again.', 'plug-chatbot' ),
                    /* translators: 1: learned, 2: waiting, 3: failed, 4: too short, 5: left out (numbers). */
                    'counts'   => __( '%1$s learned · %2$s waiting · %3$s failed · %4$s too short · %5$s left out', 'plug-chatbot' ),
                    'prev'     => __( 'Previous', 'plug-chatbot' ),
                    'next'     => __( 'Next', 'plug-chatbot' ),
                    /* translators: 1: page number, 2: number of pages. */
                    'page'     => __( 'Page %1$s of %2$s', 'plug-chatbot' ),
                    /* translators: %s: number of characters. */
                    'chars'    => __( '%s characters', 'plug-chatbot' ),
                    'read'     => __( 'Read or edit', 'plug-chatbot' ),
                    'edited'   => __( 'Edited', 'plug-chatbot' ),
                    'k'        => array(
                        'title'     => __( 'What the chatbot learned', 'plug-chatbot' ),
                        'help'      => __( 'Change the text to fix or add details. This only changes what the chatbot learns; the page itself stays as it is.', 'plug-chatbot' ),
                        'keep'      => __( 'Your edited text is kept when the page changes or the website is read again.', 'plug-chatbot' ),
                        /* translators: %s: date. */
                        'editedOn'  => __( 'Edited %s', 'plug-chatbot' ),
                        'save'      => __( 'Save text', 'plug-chatbot' ),
                        'reset'     => __( "Use the page's own text again", 'plug-chatbot' ),
                        'resetQ'    => __( "Go back to the page's own text? Your edited text is removed.", 'plug-chatbot' ),
                        'close'     => __( 'Close', 'plug-chatbot' ),
                        'saved'     => __( 'Saved. The chatbot is learning the new text.', 'plug-chatbot' ),
                        'resetDone' => __( "Back to the page's own text.", 'plug-chatbot' ),
                        /* translators: 1: characters used, 2: maximum. */
                        'count'     => __( '%1$s of %2$s characters', 'plug-chatbot' ),
                        'open'      => __( 'Open page', 'plug-chatbot' ),
                        'loading'   => __( 'Loading…', 'plug-chatbot' ),
                        /* translators: 1: learned, 2: waiting. */
                        'rowCount'  => __( '%1$s learned · %2$s waiting', 'plug-chatbot' ),
                        /* translators: %s: number of websites. */
                        'sites'     => __( '%s websites', 'plug-chatbot' ),
                        /* translators: %s: number edited. */
                        'nEdited'   => __( '%s edited', 'plug-chatbot' ),
                        /* translators: %s: number failed. */
                        'nFailed'   => __( '%s failed', 'plug-chatbot' ),
                        /* translators: %s: number of files. */
                        'files'     => __( '%s files used for answers', 'plug-chatbot' ),
                        'filesNone' => __( 'No files yet', 'plug-chatbot' ),
                        /* translators: %s: number of answers. */
                        'tplAns'    => __( '+ %s for other templates', 'plug-chatbot' ),
                        /* translators: %s: number of items. */
                        'attn'      => __( 'Needs attention: %s', 'plug-chatbot' ),
                        'allGood'   => __( 'Everything is learned. Nothing needs attention.', 'plug-chatbot' ),
                        'retry'     => __( 'Try again', 'plug-chatbot' ),
                        'fileErr'   => __( 'A file could not be prepared. Delete it and upload it again.', 'plug-chatbot' ),
                        'filesWhere' => __( 'Files', 'plug-chatbot' ),
                    ),
                    'w'        => array(
                        'scanning' => __( 'Reading pages…', 'plug-chatbot' ),
                        'review'   => __( 'Waiting for you', 'plug-chatbot' ),
                        'ready'    => __( 'Learned', 'plug-chatbot' ),
                        'failed'   => __( 'Needs attention', 'plug-chatbot' ),
                        'removing' => __( 'Removing', 'plug-chatbot' ),
                        'refresh'  => __( 'Refresh now', 'plug-chatbot' ),
                        'remove'   => __( 'Remove', 'plug-chatbot' ),
                        'pages'    => __( 'Choose pages', 'plug-chatbot' ),
                        'confirm'  => __( 'Remove this website? The chatbot forgets its pages.', 'plug-chatbot' ),
                        /* translators: 1: learned, 2: found, 3: left out, 4: skipped (numbers). */
                        'summary'  => __( '%1$s learned · %2$s found · %3$s left out · %4$s skipped', 'plug-chatbot' ),
                        /* translators: %s: date. */
                        'last'     => __( 'Last read %s', 'plug-chatbot' ),
                        /* translators: %s: date. */
                        'next'     => __( 'Next read %s', 'plug-chatbot' ),
                        'empty'    => __( 'No websites yet.', 'plug-chatbot' ),
                        'added'    => __( 'Reading the website… This takes a minute. Keep this page open or come back later.', 'plug-chatbot' ),
                        /* translators: %s: website address. */
                        'reviewT'  => __( 'Pages found on %s', 'plug-chatbot' ),
                        'reviewH'  => __( 'Tick the pages the chatbot should learn.', 'plug-chatbot' ),
                        'all'      => __( 'Select all', 'plug-chatbot' ),
                        'none'     => __( 'Select none', 'plug-chatbot' ),
                        'save'     => __( 'Learn selected pages', 'plug-chatbot' ),
                        'cancel'   => __( 'Close', 'plug-chatbot' ),
                        'saved'    => __( 'Saved. The chatbot is learning the pages you chose.', 'plug-chatbot' ),
                        'skipped'  => __( 'Skipped', 'plug-chatbot' ),
                        'why'      => array(
                            'too_short'  => __( 'too little text', 'plug-chatbot' ),
                            'robots'     => __( 'blocked by robots.txt', 'plug-chatbot' ),
                            'noindex'    => __( 'marked noindex', 'plug-chatbot' ),
                            'duplicate'  => __( 'same as another page', 'plug-chatbot' ),
                            'not_found'  => __( 'page not found', 'plug-chatbot' ),
                            'not_a_page' => __( 'not a web page', 'plug-chatbot' ),
                            'other_site' => __( 'moved to another site', 'plug-chatbot' ),
                            'unreachable' => __( 'could not be read', 'plug-chatbot' ),
                        ),
                    ),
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
                'edited'   => ! empty( $row['edited'] ),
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

/* ------------------------------------------------------------------ other websites */

if ( ! function_exists( 'nafcorp_kbw_render' ) ) {
    /**
     * "Other websites" card in the Knowledge step.
     */
    function nafcorp_kbw_render() {
        nafcorp_builder_card_open( 'link', __( 'Other websites', 'plug-chatbot' ), __( 'Add a help centre, another site or a sitemap. The chatbot reads the pages, you choose which ones it learns.', 'plug-chatbot' ), 'blue' );
        ?>
        <div class="nafcorp-kbw" data-kbw>
            <div class="nafcorp-kbw-add">
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-kbw-url"><?php esc_html_e( 'Web address or sitemap', 'plug-chatbot' ); ?></label>
                    <input type="url" id="nafcorp-kbw-url" placeholder="https://example.com/help" maxlength="500" data-kbw-url>
                </p>
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-kbw-max"><?php esc_html_e( 'Pages at most', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-kbw-max" data-kbw-max>
                        <?php foreach ( array( 10, 25, 50, 100 ) as $n ) : ?>
                            <option value="<?php echo esc_attr( $n ); ?>" <?php selected( 25, $n ); ?>><?php echo esc_html( number_format_i18n( $n ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p class="nafcorp-ui-field">
                    <label for="nafcorp-kbw-refresh"><?php esc_html_e( 'Read again', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-kbw-refresh" data-kbw-refresh>
                        <option value="daily"><?php esc_html_e( 'Every day', 'plug-chatbot' ); ?></option>
                        <option value="weekly" selected><?php esc_html_e( 'Every week', 'plug-chatbot' ); ?></option>
                        <option value="monthly"><?php esc_html_e( 'Every month', 'plug-chatbot' ); ?></option>
                        <option value="off"><?php esc_html_e( 'Only when I ask', 'plug-chatbot' ); ?></option>
                    </select>
                </p>
                <p class="nafcorp-kbw-add-btn"><button type="button" class="nafcorp-ui-btn nafcorp-ui-btn-primary" data-kbw-add><?php esc_html_e( 'Read website', 'plug-chatbot' ); ?></button></p>
            </div>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'Only pages on the same site are read, robots.txt is respected, and pages with less than 120 characters of text are skipped. Up to 10 reads a day.', 'plug-chatbot' ); ?></p>
            <p class="nafcorp-kbs-msg" role="status" data-kbw-msg></p>
            <div data-kbw-list></div>
            <div class="nafcorp-kbw-review" data-kbw-review hidden></div>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

if ( ! function_exists( 'nafcorp_kbw_state' ) ) {
    /**
     * Websites with counts.
     *
     * @return array
     */
    function nafcorp_kbw_state() {
        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s ORDER BY id DESC LIMIT %d', nafcorp_table( 'kb_sources' ), 'web', NAFCORP_WEB_MAX_SOURCES ), ARRAY_A );
        $fmt  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        $out  = array();
        foreach ( $rows as $r ) {
            $out[] = array(
                'id'      => (int) $r['id'],
                'url'     => $r['url'],
                'title'   => $r['title'],
                'status'  => $r['status'],
                'refresh' => $r['refresh'],
                'error'   => $r['error'],
                'counts'  => nafcorp_kb_counts( (int) $r['id'] ),
                'last'    => $r['last_run_at'] ? wp_date( $fmt, strtotime( $r['last_run_at'] . ' UTC' ) ) : '',
                'next'    => $r['next_run_at'] && 'off' !== $r['refresh'] ? wp_date( $fmt, strtotime( $r['next_run_at'] . ' UTC' ) ) : '',
            );
        }
        return array( 'sources' => $out, 'pending' => nafcorp_kb_pending_count() );
    }
}

if ( ! function_exists( 'nafcorp_kbw_ajax' ) ) {
    /**
     * All "Other websites" actions: list, add, refresh, remove, pages, select, run.
     */
    function nafcorp_kbw_ajax() {
        nafcorp_kbs_check();
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in nafcorp_kbs_check().
        $op  = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'list';
        $id  = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
        $res = true;
        if ( 'add' === $op ) {
            $res = nafcorp_web_add_source(
                isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '',
                isset( $_POST['max'] ) ? absint( $_POST['max'] ) : 25,
                isset( $_POST['refresh'] ) ? sanitize_key( wp_unslash( $_POST['refresh'] ) ) : 'weekly'
            );
        } elseif ( 'refresh' === $op ) {
            $res = nafcorp_web_refresh_now( $id );
        } elseif ( 'remove' === $op ) {
            $res = nafcorp_web_remove_source( $id ) ? true : new WP_Error( 'none', __( 'That website was not found.', 'plug-chatbot' ) );
        } elseif ( 'select' === $op ) {
            $chosen = isset( $_POST['pages'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['pages'] ) ) : array();
            $res    = nafcorp_web_source( $id ) ? nafcorp_web_select( $id, $chosen ) : new WP_Error( 'none', __( 'That website was not found.', 'plug-chatbot' ) );
        } elseif ( 'run' === $op ) {
            nafcorp_kb_sync_run();
        } elseif ( 'pages' === $op ) {
            global $wpdb;
            $src = nafcorp_web_source( $id );
            if ( ! $src ) {
                wp_send_json_error( array( 'error' => __( 'That website was not found.', 'plug-chatbot' ) ), 404 );
            }
            $pages = $wpdb->get_results( $wpdb->prepare( "SELECT id, url, title, status, chars, excluded, error, (custom_body IS NOT NULL AND custom_body <> '') AS edited FROM %i WHERE source_id = %d AND status IN ('found','queued','synced','excluded','skipped','failed','pending') ORDER BY FIELD(status,'found','queued','synced','excluded','pending','skipped','failed'), id ASC LIMIT %d", nafcorp_table( 'kb_items' ), $id, NAFCORP_WEB_MAX_PAGES * 2 ), ARRAY_A );
            wp_send_json_success( array( 'source' => array( 'id' => $id, 'url' => $src['url'], 'status' => $src['status'] ), 'pages' => $pages ) );
        }
        // phpcs:enable
        if ( is_wp_error( $res ) ) {
            wp_send_json_error( array( 'error' => $res->get_error_message() ) );
        }
        wp_send_json_success( nafcorp_kbw_state() );
    }
}
add_action( 'wp_ajax_nafcorp_kbw', 'nafcorp_kbw_ajax' );
