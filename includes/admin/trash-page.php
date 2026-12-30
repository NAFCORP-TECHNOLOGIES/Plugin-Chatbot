<?php
/**
 * Recently deleted page: conversations, tickets and leads deleted in the
 * last 30 days. Restore one with everything it had, or delete it for good.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_trash_item_url' ) ) {
    /**
     * Where a restored item lives.
     */
    function nafcorp_trash_item_url( $kind, $id ) {
        $id = absint( $id );
        if ( 'lead' === $kind ) {
            return nafcorp_app_url( 'nafcorp-ai-intake-leads', array( 'lead' => $id ) );
        }
        if ( 'ticket' === $kind ) {
            return nafcorp_app_url( 'nafcorp-ai-intake-tickets', array( 'ticket' => $id ) );
        }
        return nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => $id ) );
    }
}

if ( ! function_exists( 'nafcorp_trash_restore_url' ) ) {
    /**
     * A link that restores one item.
     *
     * @param int    $trash_id Trash row ID.
     * @param string $back     'item' opens the item after, 'page' stays on Recently deleted.
     */
    function nafcorp_trash_restore_url( $trash_id, $back = 'item' ) {
        $trash_id = absint( $trash_id );
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'nafcorp_trash_restore',
                    'id'     => $trash_id,
                    'back'   => 'page' === $back ? 'page' : 'item',
                ),
                admin_url( 'admin-post.php' )
            ),
            'nafcorp_trash_restore_' . $trash_id
        );
    }
}

if ( ! function_exists( 'nafcorp_trash_undo_link' ) ) {
    /**
     * "Undo" link for the notice shown right after a delete, or null.
     *
     * @return array|null array( url, label ).
     */
    function nafcorp_trash_undo_link() {
        $trash_id = isset( $_GET['nafcorp_trash'] ) ? absint( $_GET['nafcorp_trash'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only builds a link; the link has its own nonce.
        if ( ! $trash_id || ! nafcorp_trash_get( $trash_id ) ) {
            return null;
        }
        return array( nafcorp_trash_restore_url( $trash_id, 'item' ), __( 'Undo', 'plug-chatbot' ) );
    }
}

if ( ! function_exists( 'nafcorp_trash_days_left' ) ) {
    /**
     * Whole days until an item is deleted for good (at least 0).
     */
    function nafcorp_trash_days_left( $deleted_at ) {
        $deleted = strtotime( (string) $deleted_at . ' UTC' );
        if ( ! $deleted ) {
            return 0;
        }
        return max( 0, (int) ceil( ( $deleted + NAFCORP_TRASH_DAYS * DAY_IN_SECONDS - time() ) / DAY_IN_SECONDS ) );
    }
}

if ( ! function_exists( 'nafcorp_app_render_trash' ) ) {
    function nafcorp_app_render_trash() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and notice details for display only.
        $kind     = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
        $page     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        $done_k   = isset( $_GET['rk'] ) ? sanitize_key( wp_unslash( $_GET['rk'] ) ) : '';
        $done_id  = isset( $_GET['rid'] ) ? absint( $_GET['rid'] ) : 0;
        // phpcs:enable
        $kinds    = nafcorp_trash_kinds();
        $kind     = isset( $kinds[ $kind ] ) ? $kind : '';
        $counts   = nafcorp_trash_counts();
        $total    = '' === $kind ? $counts['all'] : $counts[ $kind ];
        $per_page = 25;
        $pages    = max( 1, (int) ceil( $total / $per_page ) );
        $page     = min( $page, $pages );
        $rows     = nafcorp_trash_list( $kind, $page, $per_page );
        $icons    = array(
            'conversation' => 'messageCircle',
            'ticket'       => 'mail',
            'lead'         => 'userPlus',
        );
        $plural   = array(
            'conversation' => __( 'Conversations', 'plug-chatbot' ),
            'ticket'       => __( 'Tickets', 'plug-chatbot' ),
            'lead'         => __( 'Leads', 'plug-chatbot' ),
        );
        $open     = isset( $kinds[ $done_k ] ) && $done_id ? array( nafcorp_trash_item_url( $done_k, $done_id ), __( 'Open it', 'plug-chatbot' ) ) : null;

        $deleted_templates = 0;
        if ( function_exists( 'nafcorp_templates' ) ) {
            foreach ( (array) nafcorp_templates() as $template ) {
                $deleted_templates += empty( $template['deleted'] ) ? 0 : 1;
            }
        }

        nafcorp_app_open_page(
            'nafcorp-ai-intake-deleted',
            array(
                'restored' => array( 'success', __( 'Restored. Everything is back as it was.', 'plug-chatbot' ), $open ),
                'removed'  => array( 'success', __( 'Deleted for good.', 'plug-chatbot' ) ),
                'emptied'  => array( 'success', __( 'Recently deleted was emptied.', 'plug-chatbot' ) ),
                'missing'  => array( 'error', __( 'This item is not in Recently deleted any more.', 'plug-chatbot' ) ),
            )
        );
        ?>
        <div class="nafcorp-rd">
            <section class="nafcorp-ui-card nafcorp-rd-intro">
                <span class="nafcorp-rd-intro-icon"><?php echo wp_kses( nafcorp_app_icon( 'trash', 22 ), nafcorp_kses_ui_allowed() ); ?></span>
                <div>
                    <h2><?php esc_html_e( 'Deleted by mistake? Bring it back.', 'plug-chatbot' ); ?></h2>
                    <p>
                        <?php
                        /* translators: %d: number of days. */
                        echo esc_html( sprintf( __( 'Conversations, tickets and leads you delete stay here for %d days. Restore one with everything it had, or delete it for good. After that they are deleted for good on their own.', 'plug-chatbot' ), NAFCORP_TRASH_DAYS ) );
                        ?>
                    </p>
                </div>
            </section>

            <nav class="nafcorp-rd-tabs" aria-label="<?php esc_attr_e( 'Show', 'plug-chatbot' ); ?>">
                <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-deleted' ) ); ?>"<?php echo '' === $kind ? ' class="is-current" aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'plug-chatbot' ); ?> <span><?php echo esc_html( number_format_i18n( $counts['all'] ) ); ?></span></a>
                <?php foreach ( $plural as $key => $label ) : ?>
                    <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-deleted', array( 'kind' => $key ) ) ); ?>"<?php echo $key === $kind ? ' class="is-current" aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?> <span><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span></a>
                <?php endforeach; ?>
            </nav>

            <section class="nafcorp-ui-card nafcorp-rd-list">
                <?php if ( ! $rows ) : ?>
                    <div class="nafcorp-rd-empty">
                        <span><?php echo wp_kses( nafcorp_app_icon( 'checkCircle', 26 ), nafcorp_kses_ui_allowed() ); ?></span>
                        <h3><?php esc_html_e( 'Nothing here', 'plug-chatbot' ); ?></h3>
                        <p><?php esc_html_e( 'When you delete a conversation, ticket or lead, it shows here so you can restore it.', 'plug-chatbot' ); ?></p>
                    </div>
                <?php else : ?>
                    <table class="nafcorp-rd-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e( 'Item', 'plug-chatbot' ); ?></th>
                                <th scope="col"><?php esc_html_e( 'Deleted', 'plug-chatbot' ); ?></th>
                                <th scope="col"><?php esc_html_e( 'Deleted for good', 'plug-chatbot' ); ?></th>
                                <th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'plug-chatbot' ); ?></span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $rows as $row ) : ?>
                                <?php
                                $user = (int) $row['deleted_by'] > 0 ? get_userdata( (int) $row['deleted_by'] ) : false;
                                $left = nafcorp_trash_days_left( $row['deleted_at'] );
                                ?>
                                <tr>
                                    <td>
                                        <div class="nafcorp-rd-item">
                                            <span class="nafcorp-rd-icon is-<?php echo esc_attr( $row['kind'] ); ?>"><?php echo wp_kses( nafcorp_app_icon( $icons[ $row['kind'] ] ?? 'trash', 16 ), nafcorp_kses_ui_allowed() ); ?></span>
                                            <div>
                                                <strong><?php echo esc_html( '' !== $row['label'] ? $row['label'] : __( 'Visitor', 'plug-chatbot' ) ); ?></strong>
                                                <span class="nafcorp-rd-kind"><?php echo esc_html( $kinds[ $row['kind'] ] ?? $row['kind'] ); ?></span>
                                                <?php if ( '' !== $row['detail'] ) : ?>
                                                    <small><?php echo esc_html( wp_html_excerpt( $row['detail'], 90, '…' ) ); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php echo esc_html( nafcorp_app_when( $row['deleted_at'] ) ); ?>
                                        <?php if ( $user ) : ?>
                                            <small>
                                                <?php
                                                /* translators: %s: name of the person who deleted it. */
                                                echo esc_html( sprintf( __( 'by %s', 'plug-chatbot' ), $user->display_name ) );
                                                ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="nafcorp-rd-left<?php echo $left <= 3 ? ' is-soon' : ''; ?>">
                                            <?php
                                            echo esc_html(
                                                $left > 0
                                                    /* translators: %s: number of days. */
                                                    ? sprintf( _n( 'In %s day', 'In %s days', $left, 'plug-chatbot' ), number_format_i18n( $left ) )
                                                    : __( 'Today', 'plug-chatbot' )
                                            );
                                            ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="nafcorp-rd-actions">
                                            <a class="nafcorp-ui-btn nafcorp-ui-btn-primary" href="<?php echo esc_url( nafcorp_trash_restore_url( (int) $row['id'], 'page' ) ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'refresh', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Restore', 'plug-chatbot' ); ?></a>
                                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php /* translators: %s: item name. */ echo esc_attr( sprintf( __( 'Delete %s for good? This cannot be undone.', 'plug-chatbot' ), '' !== $row['label'] ? $row['label'] : __( 'this item', 'plug-chatbot' ) ) ); ?>">
                                                <input type="hidden" name="action" value="nafcorp_trash_remove">
                                                <input type="hidden" name="id" value="<?php echo esc_attr( (int) $row['id'] ); ?>">
                                                <input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
                                                <?php wp_nonce_field( 'nafcorp_trash_remove' ); ?>
                                                <button type="submit" class="nafcorp-ui-btn nafcorp-rd-danger"><?php esc_html_e( 'Delete for good', 'plug-chatbot' ); ?></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="nafcorp-rd-foot">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php echo esc_attr( '' === $kind ? __( 'Delete everything in Recently deleted for good? This cannot be undone.', 'plug-chatbot' ) : sprintf( /* translators: %s: Conversations, Tickets or Leads. */ __( 'Delete all %s in Recently deleted for good? This cannot be undone.', 'plug-chatbot' ), strtolower( $plural[ $kind ] ) ) ); ?>">
                            <input type="hidden" name="action" value="nafcorp_trash_empty">
                            <input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
                            <?php wp_nonce_field( 'nafcorp_trash_empty' ); ?>
                            <button type="submit" class="nafcorp-ui-link-btn nafcorp-rd-danger-link"><?php echo '' === $kind ? esc_html__( 'Empty Recently deleted', 'plug-chatbot' ) : esc_html( sprintf( /* translators: %s: Conversations, Tickets or Leads. */ __( 'Delete all %s for good', 'plug-chatbot' ), strtolower( $plural[ $kind ] ) ) ); ?></button>
                        </form>
                        <?php if ( $pages > 1 ) : ?>
                            <nav class="nafcorp-rd-pages" aria-label="<?php esc_attr_e( 'Pages', 'plug-chatbot' ); ?>">
                                <?php if ( $page > 1 ) : ?>
                                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-deleted', array_filter( array( 'kind' => $kind, 'paged' => $page - 1 ) ) ) ); ?>">&larr; <?php esc_html_e( 'Newer', 'plug-chatbot' ); ?></a>
                                <?php endif; ?>
                                <span>
                                    <?php
                                    /* translators: 1: page number, 2: number of pages. */
                                    echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'plug-chatbot' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) );
                                    ?>
                                </span>
                                <?php if ( $page < $pages ) : ?>
                                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-deleted', array_filter( array( 'kind' => $kind, 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Older', 'plug-chatbot' ); ?> &rarr;</a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ( $deleted_templates > 0 ) : ?>
                <p class="nafcorp-rd-note">
                    <?php
                    /* translators: %s: number of templates. */
                    echo esc_html( sprintf( _n( '%s deleted chatbot template is kept on the Templates page.', '%s deleted chatbot templates are kept on the Templates page.', $deleted_templates, 'plug-chatbot' ), number_format_i18n( $deleted_templates ) ) );
                    ?>
                    <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-templates' ) ); ?>"><?php esc_html_e( 'Open Templates', 'plug-chatbot' ); ?> &rarr;</a>
                </p>
            <?php endif; ?>
        </div>
        <?php
        nafcorp_app_close_page();
    }
}

/* ------------------------------------------------------------------ actions */

add_action(
    'admin_post_nafcorp_trash_restore',
    static function () {
        nafcorp_app_require_cap();
        $trash_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is for this ID and is checked on the next line.
        check_admin_referer( 'nafcorp_trash_restore_' . $trash_id );
        $back   = isset( $_GET['back'] ) && 'page' === sanitize_key( wp_unslash( $_GET['back'] ) ) ? 'page' : 'item'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above.
        $result = nafcorp_trash_restore( $trash_id );

        if ( is_wp_error( $result ) ) {
            $notice = 'missing' === $result->get_error_code() ? 'missing' : 'error';
            wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-deleted', array( 'nafcorp_notice' => $notice ) ) );
            exit;
        }
        if ( 'page' === $back ) {
            wp_safe_redirect(
                nafcorp_app_url(
                    'nafcorp-ai-intake-deleted',
                    array(
                        'nafcorp_notice' => 'restored',
                        'rk'             => $result['kind'],
                        'rid'            => $result['id'],
                    )
                )
            );
            exit;
        }
        wp_safe_redirect( add_query_arg( 'nafcorp_notice', 'restored', nafcorp_trash_item_url( $result['kind'], $result['id'] ) ) );
        exit;
    }
);

add_action(
    'admin_post_nafcorp_trash_remove',
    static function () {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_trash_remove' );
        $trash_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
        $kind     = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
        $done     = $trash_id && nafcorp_trash_remove( $trash_id );
        $args     = array( 'nafcorp_notice' => $done ? 'removed' : 'missing' );
        if ( isset( nafcorp_trash_kinds()[ $kind ] ) ) {
            $args['kind'] = $kind;
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-deleted', $args ) );
        exit;
    }
);

add_action(
    'admin_post_nafcorp_trash_empty',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_trash_empty' );
        $kind  = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
        $table = nafcorp_table( 'trash' );
        for ( $i = 0; $i < 50; $i++ ) {
            if ( isset( nafcorp_trash_kinds()[ $kind ] ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $done = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE kind = %s LIMIT 200', $table, $kind ) );
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $done = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i LIMIT 200', $table ) );
            }
            if ( $done < 200 ) {
                break;
            }
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-deleted', array( 'nafcorp_notice' => 'emptied' ) ) );
        exit;
    }
);
