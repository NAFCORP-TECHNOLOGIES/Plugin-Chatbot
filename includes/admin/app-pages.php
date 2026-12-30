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
            'nafcorp-ai-intake-analytics'     => array(
                'title'  => __( 'Analytics', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_analytics',
            ),
            'nafcorp-ai-intake-conversations' => array(
                'title'  => __( 'Conversations', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_conversations',
                'badge'  => 'nafcorp_inbox_waiting_count',
                'agent'  => true,
            ),
            'nafcorp-ai-intake-tickets'       => array(
                'title'  => __( 'Tickets', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_tickets',
                'badge'  => 'nafcorp_tickets_waiting_count',
                'agent'  => true,
            ),
            'nafcorp-ai-intake-appointments'  => array(
                'title'  => __( 'Appointments', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_appointments',
                'badge'  => 'nafcorp_appt_waiting_count',
                'agent'  => true,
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
            'nafcorp-ai-intake-playground'    => array(
                'title'  => __( 'Playground', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_playground',
            ),
            'nafcorp-ai-intake-improve'       => array(
                'title'  => __( 'Improve answers', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_improve',
            ),
            'nafcorp-ai-intake-integrations'  => array(
                'title'  => __( 'Integrations', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_integrations',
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
            'nafcorp-ai-intake-deleted'       => array(
                'title'  => __( 'Recently deleted', 'plug-chatbot' ),
                'render' => 'nafcorp_app_render_trash',
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_app_register_menu' ) ) {
    function nafcorp_app_register_menu() {
        // Chat agents (team members) see only the pages they work on, and
        // the menu opens Conversations for them instead of the Dashboard.
        $agent_cap = function_exists( 'nafcorp_inbox_capability' ) ? nafcorp_inbox_capability() : 'manage_options';
        $parent    = NAFCORP_APP_DASHBOARD;
        if ( ! current_user_can( 'manage_options' ) && current_user_can( $agent_cap ) ) {
            $parent = 'nafcorp-ai-intake-conversations';
        }
        add_menu_page(
            __( 'Plug ChatBot', 'plug-chatbot' ),
            __( 'Plug ChatBot', 'plug-chatbot' ),
            NAFCORP_APP_DASHBOARD === $parent ? 'manage_options' : $agent_cap,
            $parent,
            NAFCORP_APP_DASHBOARD === $parent ? 'nafcorp_app_render_dashboard' : 'nafcorp_app_render_conversations',
            NAFCORP_AI_INTAKE_URL . 'assets/images/admin-menu-icon.png?ver=' . (int) filemtime( plugin_dir_path( NAFCORP_CHATBOT_FILE ) . 'assets/images/admin-menu-icon.png' ),
            58
        );

        // Menu counts are kept for a minute, so other admin screens do not
        // count waiting chats, tickets and bookings on every page load.
        $badges = get_transient( 'nafcorp_menu_badges' );
        $fresh  = ! is_array( $badges );
        $badges = $fresh ? array() : $badges;
        foreach ( nafcorp_app_pages() as $slug => $page ) {
            if ( empty( $page['hidden'] ) ) {
                $menu_title = $page['title'];
                $count      = 0;
                if ( ! empty( $page['badge'] ) && is_callable( $page['badge'] ) ) {
                    if ( ! isset( $badges[ $slug ] ) ) {
                        $badges[ $slug ] = (int) call_user_func( $page['badge'] );
                        $fresh           = true;
                    }
                    $count = (int) $badges[ $slug ];
                }
                if ( $count > 0 ) {
                    $menu_title .= ' <span class="awaiting-mod count-' . (int) $count . '"><span class="pending-count">' . esc_html( $count > 99 ? '99+' : (string) $count ) . '</span></span>';
                }
                add_submenu_page( $parent, $page['title'], $menu_title, empty( $page['agent'] ) ? 'manage_options' : $agent_cap, $slug, $page['render'] );
            }
        }
        if ( $fresh ) {
            set_transient( 'nafcorp_menu_badges', $badges, MINUTE_IN_SECONDS );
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
        wp_add_inline_style( 'nafcorp-admin-menu', str_replace( '%s', current_user_can( 'manage_options' ) ? NAFCORP_APP_DASHBOARD : 'nafcorp-ai-intake-conversations', '#adminmenu .toplevel_page_%s .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;object-fit:contain;opacity:.85}#adminmenu .toplevel_page_%s.wp-has-current-submenu .wp-menu-image img,#adminmenu .toplevel_page_%s:hover .wp-menu-image img{opacity:1}' ) );

        if ( '' === nafcorp_app_current_page() ) {
            return;
        }

        $file = dirname( __DIR__, 2 ) . '/assets/css/admin-app.css';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_style( 'nafcorp-admin-app', NAFCORP_AI_INTAKE_URL . 'assets/css/admin-app.css', array(), $ver );

        // "Are you sure?" for delete buttons on pages without their own script.
        if ( in_array( nafcorp_app_current_page(), array( 'nafcorp-ai-intake-templates', 'nafcorp-ai-intake-site-settings', 'nafcorp-ai-intake-integrations', 'nafcorp-ai-intake-deleted', NAFCORP_APP_DASHBOARD ), true ) ) {
            wp_register_script( 'nafcorp-admin-confirm', false, array(), NAFCORP_AI_INTAKE_VERSION, true );
            wp_enqueue_script( 'nafcorp-admin-confirm' );
            wp_add_inline_script( 'nafcorp-admin-confirm', 'document.querySelectorAll("form[data-confirm]").forEach(function(f){f.addEventListener("submit",function(e){if(!window.confirm(f.getAttribute("data-confirm"))){e.preventDefault();}});});document.querySelectorAll("input[data-select-all]").forEach(function(i){i.addEventListener("focus",function(){i.select();});});document.querySelectorAll("select[data-nafcorp-autosubmit]").forEach(function(s){s.addEventListener("change",function(){if(s.form){s.form.submit();}});});' );
        }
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
            'search'        => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
            'bell'          => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
            'refresh'       => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
            'lock'          => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
            'mail'          => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
            'phone'         => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/>',
            'plus'          => '<path d="M5 12h14"/><path d="M12 5v14"/>',
            'send'          => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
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
            'link'          => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
            'globe'         => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>',
            'megaphone'     => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
            'tag'           => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
            'cart'          => '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
            'book'          => '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20"/>',
            'package'       => '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><path d="m3.3 7 8.7 5 8.7-5"/>',
            'calendar'      => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/>',
            'monitor'       => '<rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
            'phone-device'  => '<rect width="14" height="20" x="5" y="2" rx="2"/><path d="M12 18h.01"/>',
        );
        $inner = isset( $paths[ $name ] ) ? $paths[ $name ] : '<circle cx="12" cy="12" r="2"/>';
        $size  = (int) $size;

        return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
    }
}

if ( ! function_exists( 'nafcorp_kses_ui_allowed' ) ) {
    /**
     * Tags allowed when small pieces of page markup (icons, charts, pills) are
     * printed with wp_kses(): normal post HTML plus the SVG tags these pages
     * draw and the small inline forms some cards hold.
     *
     * @return array
     */
    function nafcorp_kses_ui_allowed() {
        static $allowed = null;
        if ( null === $allowed ) {
            $paint   = array(
                'class'             => true,
                'fill'              => true,
                'stroke'            => true,
                'stroke-width'      => true,
                'stroke-linecap'    => true,
                'stroke-linejoin'   => true,
                'stroke-dasharray'  => true,
                'stroke-dashoffset' => true,
                'opacity'           => true,
                'transform'         => true,
                'vector-effect'     => true,
                'style'             => true,
            );
            $allowed = array_merge(
                wp_kses_allowed_html( 'post' ),
                array(
                    'svg'            => array_merge(
                        $paint,
                        array(
                            'width'               => true,
                            'height'              => true,
                            'viewbox'             => true,
                            'preserveaspectratio' => true,
                            'aria-hidden'         => true,
                            'aria-label'          => true,
                            'role'                => true,
                            'focusable'           => true,
                            'xmlns'               => true,
                        )
                    ),
                    'g'              => $paint,
                    'path'           => array_merge( $paint, array( 'd' => true ) ),
                    'circle'         => array_merge( $paint, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
                    'rect'           => array_merge( $paint, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
                    'line'           => array_merge( $paint, array( 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true ) ),
                    'polyline'       => array_merge( $paint, array( 'points' => true ) ),
                    'polygon'        => array_merge( $paint, array( 'points' => true ) ),
                    'text'           => array_merge( $paint, array( 'x' => true, 'y' => true, 'dx' => true, 'dy' => true, 'text-anchor' => true, 'dominant-baseline' => true, 'font-size' => true ) ),
                    'title'          => array(),
                    'defs'           => array(),
                    'lineargradient' => array( 'id' => true, 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true ),
                    'stop'           => array( 'offset' => true, 'stop-color' => true, 'stop-opacity' => true ),
                    'form'           => array( 'action' => true, 'method' => true, 'class' => true, 'id' => true ),
                    'input'          => array( 'type' => true, 'name' => true, 'value' => true, 'id' => true, 'class' => true, 'min' => true, 'max' => true, 'step' => true, 'placeholder' => true, 'required' => true, 'checked' => true, 'disabled' => true, 'aria-label' => true ),
                )
            );
        }
        return $allowed;
    }
}

if ( ! function_exists( 'nafcorp_app_card_head' ) ) {
    function nafcorp_app_card_head( $icon, $title, $subtitle = '', $link = '', $link_label = '', $tone = '' ) {
        ?>
        <div class="nafcorp-ui-card-head">
            <span class="nafcorp-ui-card-icon<?php echo $tone ? ' is-' . esc_attr( $tone ) : ''; ?>" aria-hidden="true"><?php echo wp_kses( nafcorp_app_icon( $icon, 16 ), nafcorp_kses_ui_allowed() ); ?></span>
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
            <span class="nafcorp-ui-stat-icon <?php echo esc_attr( $tone ); ?>"><?php echo wp_kses( nafcorp_app_icon( $icon, 18 ), nafcorp_kses_ui_allowed() ); ?></span>
            <div class="nafcorp-ui-stat-body">
                <div class="nafcorp-ui-stat-label"><?php echo esc_html( $label ); ?></div>
                <div class="nafcorp-ui-stat-value"><?php echo wp_kses( $value, nafcorp_kses_ui_allowed() ); ?></div>
                <?php echo wp_kses( $note, nafcorp_kses_ui_allowed() ); ?>
            </div>
            <?php if ( $visual ) : ?>
                <div class="nafcorp-ui-stat-visual" aria-hidden="true"><?php echo wp_kses( $visual, nafcorp_kses_ui_allowed() ); ?></div>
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
                <div class="notice notice-<?php echo esc_attr( $messages[ $notice ][0] ); ?> is-dismissible">
                    <p>
                        <?php echo esc_html( $messages[ $notice ][1] ); ?>
                        <?php if ( ! empty( $messages[ $notice ][2] ) && is_array( $messages[ $notice ][2] ) ) : ?>
                            <a class="nafcorp-ui-notice-link" href="<?php echo esc_url( $messages[ $notice ][2][0] ); ?>"><?php echo esc_html( $messages[ $notice ][2][1] ); ?></a>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
            <?php if ( ! nafcorp_saving_conversations() ) : ?>
                <div class="notice notice-warning">
                    <p>
                        <?php esc_html_e( 'Saving conversations is turned off, so new chats and leads are not kept and these pages only show daily counts.', 'plug-chatbot' ); ?>
                        <?php if ( nafcorp_is_chat_manager() ) : ?>
                        <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-chatlogs' ) ); ?>"><?php esc_html_e( 'Turn it on', 'plug-chatbot' ); ?></a>
                        <?php endif; ?>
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

if ( ! function_exists( 'nafcorp_app_require_cap' ) ) {
    /**
     * Stop unless the current user may manage Plug ChatBot, or with $agent
     * also a Chat agent (answering chats, tickets and appointments).
     * Handlers call check_admin_referer() themselves right after this.
     *
     * @param bool $agent Chat agents are allowed too.
     */
    function nafcorp_app_require_cap( $agent = false ) {
        $cap = $agent && function_exists( 'nafcorp_inbox_capability' ) ? nafcorp_inbox_capability() : 'manage_options';
        if ( ! current_user_can( $cap ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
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
require_once __DIR__ . '/analytics-page.php';
require_once __DIR__ . '/templates.php';
require_once __DIR__ . '/builder.php';
require_once __DIR__ . '/inbox-page.php';
require_once __DIR__ . '/leads-page.php';
require_once __DIR__ . '/tickets-page.php';
require_once __DIR__ . '/appointments-page.php';
require_once __DIR__ . '/improve-page.php';
require_once __DIR__ . '/integrations-page.php';
require_once __DIR__ . '/playground-page.php';
require_once __DIR__ . '/trash-page.php';

/* ------------------------------------------------------------------ leads */

// The Leads page is in leads-page.php.

/* ------------------------------------------------------------------ conversations */

// The Conversations inbox page is in inbox-page.php.

if ( ! function_exists( 'nafcorp_app_handle_delete_conversation' ) ) {
    function nafcorp_app_handle_delete_conversation() {
        global $wpdb;

        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_delete_conversation' );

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
