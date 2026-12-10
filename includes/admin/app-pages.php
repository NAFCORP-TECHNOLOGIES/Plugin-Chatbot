<?php
/**
 * Plug ChatBot admin pages: the branded header and tabs, the Dashboard,
 * Conversations and Leads pages. Everything is read from this site's own
 * database (see includes/data.php).
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_APP_DASHBOARD' ) ) {
    define( 'NAFCORP_APP_DASHBOARD', 'nafcorp-ai-intake-dashboard' );
}

/* ------------------------------------------------------------------ pages and menu */

if ( ! function_exists( 'nafcorp_app_pages' ) ) {
    /**
     * The Plug ChatBot pages, in menu order.
     *
     * @return array<string, array{title: string, render: string}>
     */
    function nafcorp_app_pages() {
        return array(
            NAFCORP_APP_DASHBOARD             => array(
                'title'  => __( 'Dashboard', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_dashboard',
            ),
            'nafcorp-ai-intake-conversations' => array(
                'title'  => __( 'Conversations', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_conversations',
            ),
            'nafcorp-ai-intake-leads'         => array(
                'title'  => __( 'Leads', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_leads',
            ),
            'nafcorp-ai-intake-templates'     => array(
                'title'  => __( 'Templates', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_templates',
            ),
            'nafcorp-ai-intake-settings'      => array(
                'title'  => __( 'AI Builder', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_builder',
            ),
            // Knowledge lives in the AI Builder Knowledge step (same as the
            // app). The old address still works and opens that step.
            'nafcorp-ai-intake-knowledge'     => array(
                'title'  => __( 'Knowledge', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_knowledge',
                'hidden' => true,
            ),
            'nafcorp-ai-intake-site-settings' => array(
                'title'  => __( 'Settings', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_site_settings',
            ),
            'nafcorp-ai-intake-chatlogs'      => array(
                'title'  => __( 'Email & logs', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_email_logs',
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_app_register_menu' ) ) {
    function nafcorp_app_register_menu() {
        add_menu_page(
            __( 'Plug ChatBot', 'plug-chatbot' ),
            __( 'Plug ChatBot', 'plug-chatbot' ),
            'manage_options',
            NAFCORP_APP_DASHBOARD,
            'nafcorp_app_render_dashboard',
            NAFCORP_AI_INTAKE_URL . 'assets/images/admin-menu-icon.png',
            58
        );

        foreach ( nafcorp_app_pages() as $slug => $page ) {
            if ( empty( $page['hidden'] ) ) {
                add_submenu_page( NAFCORP_APP_DASHBOARD, $page['title'], $page['title'], 'manage_options', $slug, $page['render'] );
            }
        }

        // The old Knowledge address (bookmarks, older links) opens the AI
        // Builder Knowledge step. Done here, before WordPress checks the page.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks where to go.
        if ( 'nafcorp-ai-intake-knowledge' === $page && current_user_can( 'manage_options' ) ) {
            nafcorp_app_open_knowledge_step();
        }
    }
}

if ( ! function_exists( 'nafcorp_app_knowledge_url' ) ) {
    /**
     * The AI Builder Knowledge step.
     *
     * @return string
     */
    function nafcorp_app_knowledge_url() {
        return nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'step' => 'knowledge' ) );
    }
}

if ( ! function_exists( 'nafcorp_app_open_knowledge_step' ) ) {
    /**
     * The old Knowledge page opens the AI Builder Knowledge step.
     */
    function nafcorp_app_open_knowledge_step() {
        wp_safe_redirect( nafcorp_app_knowledge_url() );
        exit;
    }
}

if ( ! function_exists( 'nafcorp_app_current_page' ) ) {
    /**
     * The Plug ChatBot page being shown, or ''.
     *
     * @return string
     */
    function nafcorp_app_current_page() {
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is open.
        return array_key_exists( $page, nafcorp_app_pages() ) ? $page : '';
    }
}

if ( ! function_exists( 'nafcorp_app_admin_assets' ) ) {
    function nafcorp_app_admin_assets() {
        // Menu icon at 20px on every admin screen (WordPress shows image icons full size).
        wp_register_style( 'nafcorp-admin-menu', false, array(), NAFCORP_AI_INTAKE_VERSION );
        wp_enqueue_style( 'nafcorp-admin-menu' );
        wp_add_inline_style( 'nafcorp-admin-menu', '#adminmenu .toplevel_page_' . NAFCORP_APP_DASHBOARD . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;object-fit:contain;opacity:.85}#adminmenu .toplevel_page_' . NAFCORP_APP_DASHBOARD . '.wp-has-current-submenu .wp-menu-image img,#adminmenu .toplevel_page_' . NAFCORP_APP_DASHBOARD . ':hover .wp-menu-image img{opacity:1}' );

        if ( '' === nafcorp_app_current_page() ) {
            return;
        }

        $file = dirname( __DIR__, 2 ) . '/assets/css/admin-app.css';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_style( 'nafcorp-admin-app', NAFCORP_AI_INTAKE_URL . 'assets/css/admin-app.css', array(), $ver );
    }
}
add_action( 'admin_enqueue_scripts', 'nafcorp_app_admin_assets' );

if ( ! function_exists( 'nafcorp_app_url' ) ) {
    function nafcorp_app_url( $slug, $args = array() ) {
        return add_query_arg( $args, admin_url( 'admin.php?page=' . $slug ) );
    }
}

/* ------------------------------------------------------------------ formatting helpers */

if ( ! function_exists( 'nafcorp_app_number' ) ) {
    function nafcorp_app_number( $value ) {
        return number_format_i18n( (float) $value );
    }
}

if ( ! function_exists( 'nafcorp_app_when' ) ) {
    /**
     * A UTC MySQL time shown in the site's date and time format.
     */
    function nafcorp_app_when( $utc ) {
        $time = $utc ? strtotime( $utc . ' UTC' ) : false;
        return $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) : '—';
    }
}

if ( ! function_exists( 'nafcorp_app_ago' ) ) {
    function nafcorp_app_ago( $utc ) {
        $time = $utc ? strtotime( $utc . ' UTC' ) : false;
        /* translators: %s: how long ago, for example 3 hours. */
        return $time ? sprintf( __( '%s ago', 'plug-chatbot' ), human_time_diff( $time ) ) : '';
    }
}

if ( ! function_exists( 'nafcorp_app_path' ) ) {
    /**
     * Just the path of a page address, for compact tables.
     */
    function nafcorp_app_path( $url ) {
        if ( '' === (string) $url ) {
            return '—';
        }
        $path = (string) wp_parse_url( $url, PHP_URL_PATH );
        return '' !== $path ? $path : '/';
    }
}

if ( ! function_exists( 'nafcorp_app_delta' ) ) {
    /**
     * "+12% vs previous period", or "New" when there was nothing before.
     *
     * @return string Escaped markup.
     */
    function nafcorp_app_delta( $current, $previous ) {
        $current  = (float) $current;
        $previous = (float) $previous;

        if ( $previous <= 0 ) {
            return $current > 0 ? '<span class="nafcorp-ui-delta is-up">' . esc_html__( 'New', 'plug-chatbot' ) . '</span>' : '';
        }

        $change = (int) round( ( $current - $previous ) / $previous * 100 );
        $class  = $change > 0 ? 'is-up' : ( $change < 0 ? 'is-down' : '' );
        /* translators: %s: change against the previous period, for example +12%. */
        $label = sprintf( __( '%s vs previous period', 'plug-chatbot' ), ( $change > 0 ? '+' : '' ) . $change . '%' );

        return '<span class="nafcorp-ui-delta ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</span>';
    }
}

/* ------------------------------------------------------------------ icons and cards */

if ( ! function_exists( 'nafcorp_app_icon' ) ) {
    /**
     * A line icon as inline SVG. Fixed markup, never user input.
     */
    function nafcorp_app_icon( $name, $size = 18 ) {
        $paths = array(
            'trash'         => '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
            'messageCircle' => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
            'users'         => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            'userPlus'      => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/>',
            'checkCircle'   => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/>',
            'filter'        => '<path d="M22 3H2l8 9.46V19l4 2v-8.54z"/>',
            'sparkles'      => '<path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3z"/>',
            'contact'       => '<path d="M16 2v4"/><path d="M8 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><circle cx="12" cy="13" r="3"/><path d="M8 21v-1a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v1"/>',
            'alertCircle'   => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
            'download'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
            'clock'         => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
            'thumbsUp'      => '<path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/>',
            'zap'           => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
            'trendingUp'    => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
            'lightbulb'     => '<path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.1 14a5 5 0 1 0-6.2 0c.6.5 1.1 1.2 1.1 2h4c0-.8.5-1.5 1.1-2Z"/>',
            'globe'         => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
            'megaphone'     => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
            'tag'           => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
            'calendar'      => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
        );
        $inner = isset( $paths[ $name ] ) ? $paths[ $name ] : '<circle cx="12" cy="12" r="2"/>';
        $size  = (int) $size;

        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
    }
}

if ( ! function_exists( 'nafcorp_app_card_head' ) ) {
    function nafcorp_app_card_head( $icon, $title, $subtitle = '', $link = '', $link_label = '', $tone = '' ) {
        ?>
        <div class="nafcorp-ui-card-head">
            <span class="nafcorp-ui-card-icon<?php echo $tone ? ' is-' . esc_attr( $tone ) : ''; ?>" aria-hidden="true"><?php echo nafcorp_app_icon( $icon, 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?></span>
            <div>
                <h2><?php echo esc_html( $title ); ?></h2>
                <?php if ( $subtitle ) : ?>
                    <p><?php echo esc_html( $subtitle ); ?></p>
                <?php endif; ?>
            </div>
            <?php if ( $link ) : ?>
                <a class="nafcorp-ui-card-link" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $link_label ); ?> &rarr;</a>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_stat_card' ) ) {
    /**
     * @param string $value Escaped value markup.
     * @param string $note   Escaped note markup.
     * @param string $visual Small chart markup (numbers only) shown on the right.
     */
    function nafcorp_app_stat_card( $icon, $tone, $label, $value, $note = '', $visual = '' ) {
        ?>
        <div class="nafcorp-ui-card nafcorp-ui-stat <?php echo esc_attr( $tone ); ?><?php echo $visual ? ' has-visual' : ''; ?>">
            <span class="nafcorp-ui-stat-icon <?php echo esc_attr( $tone ); ?>"><?php echo nafcorp_app_icon( $icon, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?></span>
            <div class="nafcorp-ui-stat-body">
                <div class="nafcorp-ui-stat-label"><?php echo esc_html( $label ); ?></div>
                <div class="nafcorp-ui-stat-value"><?php echo $value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller. ?></div>
                <?php echo $note; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller. ?>
            </div>
            <?php if ( $visual ) : ?>
                <div class="nafcorp-ui-stat-visual" aria-hidden="true"><?php echo $visual; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers only, built by the caller. ?></div>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_pagination' ) ) {
    function nafcorp_app_pagination( $slug, $page, $pages, $args ) {
        if ( $pages < 2 ) {
            return;
        }
        ?>
        <nav class="nafcorp-ui-pagination" aria-label="<?php esc_attr_e( 'Pages', 'plug-chatbot' ); ?>">
            <?php if ( $page > 1 ) : ?>
                <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $args, array( 'paged' => $page - 1 ) ) ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'plug-chatbot' ); ?></a>
            <?php endif; ?>
            <span>
                <?php
                /* translators: 1: page number, 2: number of pages. */
                echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'plug-chatbot' ), $page, $pages ) );
                ?>
            </span>
            <?php if ( $page < $pages ) : ?>
                <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $args, array( 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Next', 'plug-chatbot' ); ?> &rarr;</a>
            <?php endif; ?>
        </nav>
        <?php
    }
}

/* ------------------------------------------------------------------ header and tabs */

if ( ! function_exists( 'nafcorp_app_header' ) ) {
    /**
     * The page title, in the standard WordPress style.
     *
     * @param string $current This page's slug.
     */
    function nafcorp_app_header( $current ) {
        $pages = nafcorp_app_pages();
        $title = isset( $pages[ $current ] ) ? $pages[ $current ]['title'] : __( 'Plug ChatBot', 'plug-chatbot' );
        ?>
        <h1 class="wp-heading-inline"><?php echo esc_html( $title ); ?></h1>
        <hr class="wp-header-end">
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_open_page' ) ) {
    /**
     * Start a Plug ChatBot page: wrapper, title and notice.
     *
     * @param string $current  This page's slug.
     * @param array  $messages Notices this page understands, keyed by nafcorp_notice.
     */
    function nafcorp_app_open_page( $current, $messages = array() ) {
        $notice = isset( $_GET['nafcorp_notice'] ) ? sanitize_key( wp_unslash( $_GET['nafcorp_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
        $messages['error'] = array( 'error', __( 'That did not work. Try again in a moment.', 'plug-chatbot' ) );
        ?>
        <div class="wrap nafcorp-ui-wrap">
            <?php nafcorp_app_header( $current ); ?>
            <?php if ( isset( $messages[ $notice ] ) ) : ?>
                <div class="notice notice-<?php echo esc_attr( $messages[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $messages[ $notice ][1] ); ?></p></div>
            <?php endif; ?>
            <?php if ( ! nafcorp_saving_conversations() ) : ?>
                <div class="notice notice-warning">
                    <p>
                        <?php esc_html_e( 'Saving conversations is turned off, so new chats and leads are not kept and these pages only show daily counts.', 'plug-chatbot' ); ?>
                        <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-chatlogs' ) ); ?>"><?php esc_html_e( 'Turn it on', 'plug-chatbot' ); ?></a>
                    </p>
                </div>
            <?php endif; ?>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_close_page' ) ) {
    function nafcorp_app_close_page() {
        echo '</div>';
    }
}

if ( ! function_exists( 'nafcorp_app_require_admin' ) ) {
    /**
     * Stop unless the current user may manage Plug ChatBot and the nonce is valid.
     */
    function nafcorp_app_require_admin( $nonce_action ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( $nonce_action );
    }
}

/* ------------------------------------------------------------------ settings pages inside the shell */

if ( ! function_exists( 'nafcorp_app_render_settings_in_shell' ) ) {
    /**
     * Existing settings screens (they have their own heading).
     */
    function nafcorp_app_render_settings_in_shell( $slug, $callback ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        unset( $slug );
        if ( function_exists( $callback ) ) {
            call_user_func( $callback );
        }
    }
}

if ( ! function_exists( 'nafcorp_app_render_knowledge' ) ) {
    function nafcorp_app_render_knowledge() {
        nafcorp_app_render_settings_in_shell( 'nafcorp-ai-intake-knowledge', 'nafcorp_ai_intake_knowledge_page' );
    }
}

if ( ! function_exists( 'nafcorp_app_render_email_logs' ) ) {
    function nafcorp_app_render_email_logs() {
        nafcorp_app_render_settings_in_shell( 'nafcorp-ai-intake-chatlogs', 'nafcorp_ai_intake_chatlogs_page' );
    }
}

/* ------------------------------------------------------------------ dashboard */

require_once __DIR__ . '/dashboard.php';
require_once __DIR__ . '/templates.php';
require_once __DIR__ . '/builder.php';

/* ------------------------------------------------------------------ leads */

if ( ! function_exists( 'nafcorp_app_lead_statuses' ) ) {
    function nafcorp_app_lead_statuses() {
        return array(
            'new'           => __( 'New', 'plug-chatbot' ),
            'qualified'     => __( 'Qualified', 'plug-chatbot' ),
            'not_qualified' => __( 'Not qualified', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_app_leads_table' ) ) {
    /**
     * Leads table. With $editable, each row has a status picker.
     *
     * @param array $leads    Rows from the leads table.
     * @param bool  $editable Show the status picker.
     * @param array $return   Filters to come back to after a change.
     */
    function nafcorp_app_leads_table( $leads, $editable, $return = array() ) {
        $statuses = nafcorp_app_lead_statuses();
        ?>
        <div class="nafcorp-ui-table-scroll">
            <table class="nafcorp-ui-table">
                <thead><tr>
                    <th scope="col"><?php esc_html_e( 'Name', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Captured', 'plug-chatbot' ); ?></th>
                    <?php if ( $editable ) : ?>
                        <th scope="col"><?php esc_html_e( 'Score', 'plug-chatbot' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Status', 'plug-chatbot' ); ?></th>
                    <?php endif; ?>
                </tr></thead>
                <tbody>
                    <?php foreach ( $leads as $lead ) : ?>
                        <tr>
                            <td>
                                <?php if ( $editable && ! empty( $lead['conversation_id'] ) ) : ?>
                                    <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $lead['conversation_id'] ) ) ); ?>"><?php echo esc_html( '' !== $lead['name'] ? $lead['name'] : __( 'View chat', 'plug-chatbot' ) ); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html( '' !== $lead['name'] ? $lead['name'] : '—' ); ?>
                                <?php endif; ?>
                            </td>
                            <td><?php echo '' !== $lead['email'] ? '<a href="' . esc_url( 'mailto:' . $lead['email'] ) . '">' . esc_html( $lead['email'] ) . '</a>' : '—'; ?></td>
                            <td class="nafcorp-ui-nowrap"><?php echo esc_html( '' !== $lead['phone'] ? $lead['phone'] : '—' ); ?></td>
                            <td><?php echo esc_html( nafcorp_app_path( $lead['source_url'] ) ); ?></td>
                            <td class="nafcorp-ui-nowrap"><?php echo esc_html( nafcorp_app_when( $lead['created_at'] ) ); ?></td>
                            <?php if ( $editable ) : ?>
                                <td class="nafcorp-ui-nowrap">
                                    <?php
                                    $band   = nafcorp_lead_band( (int) ( $lead['score'] ?? 0 ), (string) $lead['status'] );
                                    $bands  = array(
                                        'hot'  => __( 'Hot', 'plug-chatbot' ),
                                        'warm' => __( 'Warm', 'plug-chatbot' ),
                                        'cold' => __( 'Cold', 'plug-chatbot' ),
                                    );
                                    ?>
                                    <span class="nafcorp-ui-score is-<?php echo esc_attr( $band ); ?>"><?php echo esc_html( $bands[ $band ] ); ?> <b><?php echo esc_html( number_format_i18n( (int) ( $lead['score'] ?? 0 ) ) ); ?></b></span>
                                    <?php
                                    $details = array_filter(
                                        array(
                                            /* translators: %s: the budget the visitor mentioned. */
                                            ! empty( $lead['budget'] ) ? sprintf( __( 'Budget: %s', 'plug-chatbot' ), $lead['budget'] ) : '',
                                            /* translators: %s: when the visitor wants it. */
                                            ! empty( $lead['timeline'] ) ? sprintf( __( 'When: %s', 'plug-chatbot' ), $lead['timeline'] ) : '',
                                            /* translators: %s: what the visitor wants. */
                                            ! empty( $lead['need'] ) ? sprintf( __( 'Needs: %s', 'plug-chatbot' ), $lead['need'] ) : '',
                                        )
                                    );
                                    foreach ( $details as $detail ) :
                                        ?>
                                        <span class="nafcorp-ui-lead-detail"><?php echo esc_html( $detail ); ?></span>
                                    <?php endforeach; ?>
                                </td>
                                <td>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-ui-inline-form">
                                        <input type="hidden" name="action" value="nafcorp_app_lead_status">
                                        <input type="hidden" name="lead_id" value="<?php echo esc_attr( (int) $lead['id'] ); ?>">
                                        <input type="hidden" name="return_status" value="<?php echo esc_attr( $return['status'] ?? 'all' ); ?>">
                                        <input type="hidden" name="return_s" value="<?php echo esc_attr( $return['s'] ?? '' ); ?>">
                                        <input type="hidden" name="return_paged" value="<?php echo esc_attr( (int) ( $return['paged'] ?? 1 ) ); ?>">
                                        <?php wp_nonce_field( 'nafcorp_app_lead_status' ); ?>
                                        <span class="nafcorp-ui-pill <?php echo esc_attr( 'qualified' === $lead['status'] ? 'is-good' : '' ); ?>"><?php echo esc_html( $statuses[ $lead['status'] ] ?? $statuses['new'] ); ?></span>
                                        <label class="screen-reader-text" for="nafcorp-lead-<?php echo esc_attr( (int) $lead['id'] ); ?>"><?php esc_html_e( 'Change status', 'plug-chatbot' ); ?></label>
                                        <select id="nafcorp-lead-<?php echo esc_attr( (int) $lead['id'] ); ?>" name="status" onchange="this.form.submit()">
                                            <?php foreach ( $statuses as $key => $name ) : ?>
                                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $lead['status'] ); ?>><?php echo esc_html( $name ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_leads_where' ) ) {
    /**
     * WHERE clause and values for the leads filters.
     *
     * @return array{0: string, 1: array}
     */
    function nafcorp_app_leads_where( $status, $search ) {
        global $wpdb;

        $where  = array( '1=1' );
        $values = array();

        if ( 'all' !== $status ) {
            $where[]  = 'status = %s';
            $values[] = $status;
        }

        if ( '' !== $search ) {
            $like     = '%' . $wpdb->esc_like( $search ) . '%';
            $where[]  = '(name LIKE %s OR email LIKE %s OR phone LIKE %s)';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }

        return array( implode( ' AND ', $where ), $values );
    }
}

if ( ! function_exists( 'nafcorp_app_render_leads' ) ) {
    function nafcorp_app_render_leads() {
        global $wpdb;

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $slug     = 'nafcorp-ai-intake-leads';
        $statuses = nafcorp_app_lead_statuses();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters for display.
        $status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
        $search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $status   = isset( $statuses[ $status ] ) ? $status : 'all';
        $per_page = 25;
        $table    = nafcorp_table( 'leads' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $count_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', $table ), ARRAY_A );
        $counts     = array( 'all' => 0 );
        foreach ( (array) $count_rows as $row ) {
            $counts[ $row['status'] ] = (int) $row['total'];
            $counts['all']           += (int) $row['total'];
        }

        list( $where, $values ) = nafcorp_app_leads_where( $status, $search );
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $values ) ) );
        $pages = max( 1, (int) ceil( $total / $per_page ) );
        $page  = min( $page, $pages );
        $leads = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $tabs = array_merge( array( 'all' => __( 'All', 'plug-chatbot' ) ), $statuses );
        $csv  = wp_nonce_url( admin_url( 'admin-post.php?action=nafcorp_app_leads_csv' ), 'nafcorp_app_leads_csv' );

        nafcorp_app_open_page( $slug, array( 'lead_saved' => array( 'success', __( 'Lead updated.', 'plug-chatbot' ) ) ) );
        ?>
        <div class="nafcorp-ui-toolbar">
            <nav class="nafcorp-ui-tabs" aria-label="<?php esc_attr_e( 'Lead status', 'plug-chatbot' ); ?>">
                <?php foreach ( $tabs as $key => $label ) : ?>
                    <a href="<?php echo esc_url( nafcorp_app_url( $slug, array( 'status' => $key, 's' => $search ) ) ); ?>" class="<?php echo esc_attr( $key === $status ? 'is-current' : '' ); ?>" <?php echo $key === $status ? 'aria-current="page"' : ''; ?>>
                        <?php echo esc_html( $label ); ?> <span class="nafcorp-ui-tab-count"><?php echo esc_html( nafcorp_app_number( $counts[ $key ] ?? 0 ) ); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="nafcorp-ui-toolbar-actions">
                <form method="get" class="nafcorp-ui-search" role="search">
                    <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                    <input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
                    <label class="screen-reader-text" for="nafcorp-lead-search"><?php esc_html_e( 'Search leads', 'plug-chatbot' ); ?></label>
                    <input type="search" id="nafcorp-lead-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone', 'plug-chatbot' ); ?>">
                    <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Search', 'plug-chatbot' ); ?></button>
                </form>
                <a class="nafcorp-ui-btn nafcorp-ui-btn-primary" href="<?php echo esc_url( $csv ); ?>"><?php echo nafcorp_app_icon( 'download', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?><?php esc_html_e( 'Download CSV', 'plug-chatbot' ); ?></a>
            </div>
        </div>

        <section class="nafcorp-ui-card">
            <?php if ( ! $leads ) : ?>
                <div class="nafcorp-ui-empty">
                    <strong><?php echo esc_html( '' !== $search ? __( 'No leads match your search', 'plug-chatbot' ) : __( 'No leads yet', 'plug-chatbot' ) ); ?></strong>
                    <?php esc_html_e( 'Visitors who leave their details in the chat will show here.', 'plug-chatbot' ); ?>
                </div>
            <?php else : ?>
                <?php nafcorp_app_leads_table( $leads, true, array( 'status' => $status, 's' => $search, 'paged' => $page ) ); ?>
                <?php nafcorp_app_pagination( $slug, $page, $pages, array( 'status' => $status, 's' => $search ) ); ?>
            <?php endif; ?>
        </section>
        <?php
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_app_handle_lead_status' ) ) {
    function nafcorp_app_handle_lead_status() {
        global $wpdb;

        nafcorp_app_require_admin( 'nafcorp_app_lead_status' );

        $statuses = nafcorp_app_lead_statuses();
        $lead_id  = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        $status   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        $args     = array(
            'status' => isset( $_POST['return_status'] ) ? sanitize_key( wp_unslash( $_POST['return_status'] ) ) : 'all',
            's'      => isset( $_POST['return_s'] ) ? sanitize_text_field( wp_unslash( $_POST['return_s'] ) ) : '',
            'paged'  => isset( $_POST['return_paged'] ) ? absint( $_POST['return_paged'] ) : 1,
        );
        $notice = 'error';

        if ( $lead_id > 0 && isset( $statuses[ $status ] ) ) {
            $updated = $wpdb->update(
                nafcorp_table( 'leads' ),
                array( 'status' => $status, 'qualification' => $status, 'updated_at' => nafcorp_now() ),
                array( 'id' => $lead_id ),
                array( '%s', '%s', '%s' ),
                array( '%d' )
            );
            $notice = false === $updated ? 'error' : 'lead_saved';
        }

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', array_merge( $args, array( 'nafcorp_notice' => $notice ) ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_lead_status', 'nafcorp_app_handle_lead_status' );

if ( ! function_exists( 'nafcorp_app_csv_cell' ) ) {
    /**
     * A CSV cell that spreadsheet apps will not run as a formula.
     */
    function nafcorp_app_csv_cell( $value ) {
        $value = (string) $value;
        // A plain phone number such as +8801700000000 cannot run as a formula.
        if ( preg_match( '/^\+?[0-9][0-9 ()\-]*$/', $value ) ) {
            return $value;
        }
        if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
            $value = "'" . $value;
        }
        return $value;
    }
}

if ( ! function_exists( 'nafcorp_app_handle_leads_csv' ) ) {
    function nafcorp_app_handle_leads_csv() {
        global $wpdb;

        nafcorp_app_require_admin( 'nafcorp_app_leads_csv' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $leads = $wpdb->get_results(
            $wpdb->prepare( 'SELECT name, email, phone, status, score, budget, timeline, need, source_url, created_at FROM %i ORDER BY created_at DESC LIMIT %d', nafcorp_table( 'leads' ), 5000 ),
            ARRAY_A
        );

        $statuses = nafcorp_app_lead_statuses();
        $filename = 'plug-chatbot-leads-' . wp_date( 'Y-m-d' ) . '.csv';

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
        header( 'X-Content-Type-Options: nosniff' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
        fputcsv( $out, array( __( 'Name', 'plug-chatbot' ), __( 'Email', 'plug-chatbot' ), __( 'Phone', 'plug-chatbot' ), __( 'Status', 'plug-chatbot' ), __( 'Score', 'plug-chatbot' ), __( 'Budget', 'plug-chatbot' ), __( 'Timeline', 'plug-chatbot' ), __( 'Need', 'plug-chatbot' ), __( 'Page', 'plug-chatbot' ), __( 'Captured', 'plug-chatbot' ) ) );
        foreach ( (array) $leads as $lead ) {
            fputcsv(
                $out,
                array_map(
                    'nafcorp_app_csv_cell',
                    array(
                        $lead['name'],
                        $lead['email'],
                        $lead['phone'],
                        $statuses[ $lead['status'] ] ?? $lead['status'],
                        (int) $lead['score'],
                        $lead['budget'],
                        $lead['timeline'],
                        $lead['need'],
                        $lead['source_url'],
                        nafcorp_app_when( $lead['created_at'] ),
                    )
                )
            );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_leads_csv', 'nafcorp_app_handle_leads_csv' );

/* ------------------------------------------------------------------ conversations */

if ( ! function_exists( 'nafcorp_app_render_conversations' ) ) {
    function nafcorp_app_render_conversations() {
        global $wpdb;

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $slug = 'nafcorp-ai-intake-conversations';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters for display.
        $search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
        $page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        $current = isset( $_GET['conversation'] ) ? absint( $_GET['conversation'] ) : 0;
        $view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $views    = array(
            'all'    => __( 'All', 'plug-chatbot' ),
            'open'   => __( 'Open', 'plug-chatbot' ),
            'closed' => __( 'Closed', 'plug-chatbot' ),
        );
        $view     = isset( $views[ $view ] ) ? $view : 'all';
        $per_page = 20;
        $table    = nafcorp_table( 'conversations' );

        $where  = array( 'message_count > 0' );
        $values = array();
        if ( 'all' !== $view ) {
            $where[]  = 'status = %s';
            $values[] = $view;
        }
        if ( '' !== $search ) {
            $like     = '%' . $wpdb->esc_like( $search ) . '%';
            $where[]  = '(visitor_name LIKE %s OR visitor_email LIKE %s OR visitor_phone LIKE %s OR first_question LIKE %s)';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }
        $where_sql = implode( ' AND ', $where );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, status, handled_by, visitor_name, visitor_email, visitor_phone, last_message, last_message_at FROM %i WHERE {$where_sql} ORDER BY last_message_at DESC, id DESC LIMIT %d OFFSET %d",
                array_merge( array( $table ), $values, array( $per_page + 1, ( $page - 1 ) * $per_page ) )
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items    = (array) $items;
        $has_more = count( $items ) > $per_page;
        $items    = array_slice( $items, 0, $per_page );

        if ( 0 === $current && $items ) {
            $current = (int) $items[0]['id'];
        }

        $conversation = null;
        $messages     = array();
        if ( $current > 0 ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $current ), ARRAY_A );
            if ( $conversation ) {
                $messages = (array) $wpdb->get_results(
                    $wpdb->prepare( 'SELECT sender, body, created_at FROM %i WHERE conversation_id = %d ORDER BY id ASC LIMIT 500', nafcorp_table( 'messages' ), $current ),
                    ARRAY_A
                );
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }

        $base_args = array( 'view' => $view, 's' => $search );
        $senders   = array(
            'visitor' => __( 'Visitor', 'plug-chatbot' ),
            'ai'      => __( 'Chatbot', 'plug-chatbot' ),
            'agent'   => __( 'Team', 'plug-chatbot' ),
            'system'  => __( 'Note', 'plug-chatbot' ),
        );

        nafcorp_app_open_page( $slug, array( 'deleted' => array( 'success', __( 'Conversation deleted.', 'plug-chatbot' ) ) ) );
        ?>
        <div class="nafcorp-ui-toolbar">
            <nav class="nafcorp-ui-tabs" aria-label="<?php esc_attr_e( 'Conversation status', 'plug-chatbot' ); ?>">
                <?php foreach ( $views as $key => $label ) : ?>
                    <a href="<?php echo esc_url( nafcorp_app_url( $slug, array( 'view' => $key, 's' => $search ) ) ); ?>" class="<?php echo esc_attr( $key === $view ? 'is-current' : '' ); ?>" <?php echo $key === $view ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="nafcorp-ui-inbox">
            <section class="nafcorp-ui-card nafcorp-ui-inbox-list">
                <form method="get" class="nafcorp-ui-search" role="search">
                    <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                    <input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
                    <label class="screen-reader-text" for="nafcorp-conv-search"><?php esc_html_e( 'Search conversations', 'plug-chatbot' ); ?></label>
                    <input type="search" id="nafcorp-conv-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone, question', 'plug-chatbot' ); ?>">
                    <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Search', 'plug-chatbot' ); ?></button>
                </form>
                <?php if ( ! $items ) : ?>
                    <div class="nafcorp-ui-empty">
                        <strong><?php echo esc_html( '' !== $search ? __( 'No conversations match your search', 'plug-chatbot' ) : __( 'No conversations yet', 'plug-chatbot' ) ); ?></strong>
                        <?php esc_html_e( 'Chats with your website visitors will show here.', 'plug-chatbot' ); ?>
                    </div>
                <?php else : ?>
                    <ul class="nafcorp-ui-conv-list">
                        <?php foreach ( $items as $item ) : ?>
                            <?php
                            $who = '' !== $item['visitor_name'] ? $item['visitor_name'] : ( '' !== $item['visitor_email'] ? $item['visitor_email'] : __( 'Website visitor', 'plug-chatbot' ) );
                            $is_current = (int) $item['id'] === $current;
                            ?>
                            <li class="<?php echo esc_attr( $is_current ? 'is-current' : '' ); ?>">
                                <a href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $base_args, array( 'paged' => $page, 'conversation' => (int) $item['id'] ) ) ) ); ?>" <?php echo $is_current ? 'aria-current="true"' : ''; ?>>
                                    <span class="nafcorp-ui-conv-top">
                                        <strong><?php echo esc_html( $who ); ?></strong>
                                        <span class="nafcorp-ui-conv-time"><?php echo esc_html( nafcorp_app_ago( $item['last_message_at'] ) ); ?></span>
                                    </span>
                                    <span class="nafcorp-ui-conv-preview"><?php echo esc_html( $item['last_message'] ); ?></span>
                                    <span class="nafcorp-ui-pill <?php echo esc_attr( 'ai' === $item['handled_by'] ? '' : 'is-good' ); ?>"><?php echo esc_html( 'ai' === $item['handled_by'] ? __( 'AI', 'plug-chatbot' ) : __( 'Team', 'plug-chatbot' ) ); ?></span>
                                    <?php if ( 'closed' === $item['status'] ) : ?>
                                        <span class="nafcorp-ui-pill"><?php esc_html_e( 'Closed', 'plug-chatbot' ); ?></span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <nav class="nafcorp-ui-pagination" aria-label="<?php esc_attr_e( 'Pages', 'plug-chatbot' ); ?>">
                        <?php if ( $page > 1 ) : ?>
                            <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $base_args, array( 'paged' => $page - 1 ) ) ) ); ?>">&larr; <?php esc_html_e( 'Newer', 'plug-chatbot' ); ?></a>
                        <?php endif; ?>
                        <?php if ( $has_more ) : ?>
                            <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $base_args, array( 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Older', 'plug-chatbot' ); ?> &rarr;</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>

            <section class="nafcorp-ui-card nafcorp-ui-inbox-thread">
                <?php if ( ! $conversation ) : ?>
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'Choose a conversation to read it.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <?php $who = '' !== $conversation['visitor_name'] ? $conversation['visitor_name'] : __( 'Website visitor', 'plug-chatbot' ); ?>
                    <div class="nafcorp-ui-thread-head">
                        <div>
                            <h2><?php echo esc_html( $who ); ?></h2>
                            <p>
                                <?php
                                $details = array_filter(
                                    array(
                                        $conversation['visitor_email'],
                                        $conversation['visitor_phone'],
                                        '' !== $conversation['source_url'] ? nafcorp_app_path( $conversation['source_url'] ) : '',
                                        nafcorp_app_when( $conversation['created_at'] ),
                                        ! empty( $conversation['is_returning'] ) ? __( 'Returning visitor', 'plug-chatbot' ) : '',
                                    )
                                );
                                echo esc_html( implode( ' · ', $details ) );
                                ?>
                            </p>
                        </div>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(<?php echo esc_attr( wp_json_encode( __( 'Delete this conversation and its messages? This cannot be undone.', 'plug-chatbot' ) ) ); ?>);">
                            <input type="hidden" name="action" value="nafcorp_app_delete_conversation">
                            <input type="hidden" name="conversation_id" value="<?php echo esc_attr( (int) $conversation['id'] ); ?>">
                            <?php wp_nonce_field( 'nafcorp_app_delete_conversation' ); ?>
                            <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                        </form>
                    </div>
                    <?php if ( ! $messages ) : ?>
                        <div class="nafcorp-ui-empty"><?php esc_html_e( 'No messages in this conversation.', 'plug-chatbot' ); ?></div>
                    <?php else : ?>
                        <ol class="nafcorp-ui-thread">
                            <?php foreach ( $messages as $message ) : ?>
                                <li class="nafcorp-ui-msg is-<?php echo esc_attr( isset( $senders[ $message['sender'] ] ) ? $message['sender'] : 'system' ); ?>">
                                    <span class="nafcorp-ui-msg-who">
                                        <?php echo esc_html( $senders[ $message['sender'] ] ?? $senders['system'] ); ?>
                                        <time datetime="<?php echo esc_attr( gmdate( 'c', (int) strtotime( $message['created_at'] . ' UTC' ) ) ); ?>"><?php echo esc_html( nafcorp_app_when( $message['created_at'] ) ); ?></time>
                                    </span>
                                    <div class="nafcorp-ui-msg-body"><?php echo nl2br( esc_html( $message['body'] ) ); ?></div>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
        <?php
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_app_handle_delete_conversation' ) ) {
    function nafcorp_app_handle_delete_conversation() {
        global $wpdb;

        nafcorp_app_require_admin( 'nafcorp_app_delete_conversation' );

        $id     = isset( $_POST['conversation_id'] ) ? absint( $_POST['conversation_id'] ) : 0;
        $notice = 'error';

        if ( $id > 0 ) {
            $wpdb->delete( nafcorp_table( 'messages' ), array( 'conversation_id' => $id ), array( '%d' ) );
            $notice = $wpdb->delete( nafcorp_table( 'conversations' ), array( 'id' => $id ), array( '%d' ) ) ? 'deleted' : 'error';
            do_action( 'nafcorp_conversations_deleted', array( $id ) );
        }

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'nafcorp_notice' => $notice ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_delete_conversation', 'nafcorp_app_handle_delete_conversation' );
