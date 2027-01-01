<?php
/**
 * Appointments page: bookings made in the chat and added by hand.
 * Tabs Upcoming / Waiting for OK / Past / Cancelled / All, search,
 * accept, decline, move, complete, missed, cancel, note, CSV.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_APPT_PAGE' ) ) {
    define( 'NAFCORP_APPT_PAGE', 'nafcorp-ai-intake-appointments' );
}

/* ------------------------------------------------------------------ data */

if ( ! function_exists( 'nafcorp_appt_page_tabs' ) ) {
    function nafcorp_appt_page_tabs() {
        return array(
            'upcoming'  => __( 'Upcoming', 'plug-chatbot' ),
            'waiting'   => __( 'Waiting for OK', 'plug-chatbot' ),
            'past'      => __( 'Past', 'plug-chatbot' ),
            'cancelled' => __( 'Cancelled', 'plug-chatbot' ),
            'all'       => __( 'All', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_page_filters' ) ) {
    /**
     * List filters from already-clean fields (see nafcorp_appt_page_fields()).
     */
    function nafcorp_appt_page_filters( $src ) {
        $src  = (array) $src;
        $get  = static function ( $k ) use ( $src ) {
            return isset( $src[ $k ] ) && is_scalar( $src[ $k ] ) ? (string) $src[ $k ] : '';
        };
        $tab  = sanitize_key( $get( 'tab' ) );
        $bot  = sanitize_key( $get( 'bot' ) );
        $bots = nafcorp_appt_page_bots();
        return array(
            'tab' => isset( nafcorp_appt_page_tabs()[ $tab ] ) ? $tab : 'upcoming',
            's'   => substr( sanitize_text_field( $get( 's' ) ), 0, 100 ),
            'bot' => isset( $bots[ $bot ] ) ? $bot : '',
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_page_fields' ) ) {
    /**
     * The filter fields of the list and their types.
     */
    function nafcorp_appt_page_fields() {
        return array(
            'tab' => 'key',
            's'   => 'text',
            'bot' => 'key',
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_page_bots' ) ) {
    /**
     * Chatbots (templates) that are not deleted: id => name.
     */
    function nafcorp_appt_page_bots() {
        $out = array();
        if ( function_exists( 'nafcorp_templates' ) ) {
            foreach ( nafcorp_templates() as $id => $template ) {
                if ( empty( $template['deleted'] ) ) {
                    $out[ (string) $id ] = '' !== trim( (string) ( $template['name'] ?? '' ) ) ? (string) $template['name'] : __( 'Chatbot', 'plug-chatbot' );
                }
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_appt_page_tab_sql' ) ) {
    /**
     * Where-part and order for a tab. Upcoming = waiting or booked and not
     * over yet. Past = over and not cancelled.
     *
     * @return array{0: string, 1: array, 2: string}
     */
    function nafcorp_appt_page_tab_sql( $tab, $now ) {
        $stamp = gmdate( 'Y-m-d H:i:s', (int) $now );
        switch ( $tab ) {
            case 'waiting':
                // Not started yet: Accept / Decline is only offered before the start.
                return array( 'status = %s AND starts_at > %s', array( 'pending', $stamp ), 'starts_at ASC, id ASC' );
            case 'past':
                return array( 'status <> %s AND ends_at < %s', array( 'cancelled', $stamp ), 'starts_at DESC, id DESC' );
            case 'cancelled':
                return array( 'status = %s', array( 'cancelled' ), 'starts_at DESC, id DESC' );
            case 'all':
                return array( '1 = 1', array(), 'starts_at DESC, id DESC' );
            default:
                return array( 'status IN (%s, %s) AND ends_at >= %s', array( 'pending', 'confirmed', $stamp ), 'starts_at ASC, id ASC' );
        }
    }
}

if ( ! function_exists( 'nafcorp_appt_page_where' ) ) {
    /**
     * @return array{0: string, 1: array}
     */
    function nafcorp_appt_page_where( $f ) {
        global $wpdb;
        $where  = array();
        $values = array();
        if ( '' !== $f['s'] ) {
            $like    = '%' . $wpdb->esc_like( $f['s'] ) . '%';
            $where[] = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR ref LIKE %s OR service LIKE %s)';
            $values  = array_merge( $values, array( $like, $like, $like, $like, $like ) );
        }
        if ( '' !== $f['bot'] ) {
            $where[]  = 'template_id = %s';
            $values[] = $f['bot'];
        }
        return array( $where ? implode( ' AND ', $where ) : '1 = 1', $values );
    }
}

if ( ! function_exists( 'nafcorp_appt_page_args' ) ) {
    function nafcorp_appt_page_args( $f, $extra = array() ) {
        $args = array();
        foreach ( $f as $k => $v ) {
            if ( '' !== $v && ! ( 'tab' === $k && 'upcoming' === $v ) ) {
                $args[ $k ] = $v;
            }
        }
        return array_merge( $args, $extra );
    }
}

if ( ! function_exists( 'nafcorp_appt_waiting_count' ) ) {
    /**
     * Bookings waiting for the business to say OK (for the menu badge).
     */
    function nafcorp_appt_waiting_count() {
        global $wpdb;
        static $count = null;
        if ( null === $count ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND starts_at > %s', nafcorp_table( 'appointments' ), 'pending', gmdate( 'Y-m-d H:i:s' ) ) );
        }
        return $count;
    }
}

if ( ! function_exists( 'nafcorp_appt_page_settings' ) ) {
    /**
     * Settings of a booking's chatbot, cached per page load.
     */
    function nafcorp_appt_page_settings( $template_id ) {
        static $cache = array();
        $template_id = (string) $template_id;
        if ( ! isset( $cache[ $template_id ] ) ) {
            $cache[ $template_id ] = nafcorp_appt_settings( $template_id );
        }
        return $cache[ $template_id ];
    }
}

if ( ! function_exists( 'nafcorp_appt_page_row' ) ) {
    /**
     * Add times and labels to a database row.
     */
    function nafcorp_appt_page_row( $row ) {
        $row['id']       = (int) $row['id'];
        $row['start_ts'] = (int) strtotime( $row['starts_at'] . ' UTC' );
        $row['end_ts']   = (int) strtotime( $row['ends_at'] . ' UTC' );
        return $row;
    }
}

if ( ! function_exists( 'nafcorp_appt_page_today' ) ) {
    /**
     * Small summary for the top of the page: today, waiting, next 7 days.
     */
    function nafcorp_appt_page_today( $now ) {
        global $wpdb;
        $a     = nafcorp_appt_page_settings( '' );
        $tz    = nafcorp_appt_tz( $a );
        $today = nafcorp_appt_local_date( $now, $tz );
        $start = nafcorp_appt_local_ts( $today, 0, $tz );
        $end   = nafcorp_appt_local_ts( nafcorp_appt_add_days( $today, 1 ), 0, $tz );
        $week  = nafcorp_appt_local_ts( nafcorp_appt_add_days( $today, 7 ), 0, $tz );
        $table = nafcorp_table( 'appointments' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $day = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status IN (%s, %s, %s, %s) AND starts_at >= %s AND starts_at < %s', $table, 'pending', 'confirmed', 'completed', 'no_show', gmdate( 'Y-m-d H:i:s', $start ? $start : $now ), gmdate( 'Y-m-d H:i:s', $end ? $end : $now + DAY_IN_SECONDS ) ) );
        $wk  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status IN (%s, %s) AND starts_at >= %s AND starts_at < %s', $table, 'pending', 'confirmed', gmdate( 'Y-m-d H:i:s', (int) $now ), gmdate( 'Y-m-d H:i:s', $week ? $week : $now + 7 * DAY_IN_SECONDS ) ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return array(
            'today'   => $day,
            'waiting' => nafcorp_appt_waiting_count(),
            'week'    => $wk,
        );
    }
}

/* ------------------------------------------------------------------ page */

if ( ! function_exists( 'nafcorp_appt_page_notices' ) ) {
    function nafcorp_appt_page_notices() {
        return array(
            'appt_added'     => array( 'success', __( 'Appointment added.', 'plug-chatbot' ) ),
            'appt_accepted'  => array( 'success', __( 'Appointment accepted. It is now booked.', 'plug-chatbot' ) ),
            'appt_declined'  => array( 'success', __( 'Appointment declined.', 'plug-chatbot' ) ),
            'appt_cancelled' => array( 'success', __( 'Appointment cancelled.', 'plug-chatbot' ) ),
            'appt_completed' => array( 'success', __( 'Marked as completed.', 'plug-chatbot' ) ),
            'appt_missed'    => array( 'success', __( 'Marked as missed.', 'plug-chatbot' ) ),
            'appt_moved'     => array( 'success', __( 'Appointment moved to the new time.', 'plug-chatbot' ) ),
            'appt_noted'     => array( 'success', __( 'Note saved.', 'plug-chatbot' ) ),
            'appt_deleted'   => array( 'success', __( 'Appointment deleted.', 'plug-chatbot' ) ),
            'appt_name'      => array( 'error', __( 'Add the customer name (at least 2 letters).', 'plug-chatbot' ) ),
            'appt_email'     => array( 'error', __( 'That email does not look right.', 'plug-chatbot' ) ),
            'appt_time'      => array( 'error', __( 'Pick a day and a time.', 'plug-chatbot' ) ),
            'appt_staff'     => array( 'error', __( 'Choose an active staff member.', 'plug-chatbot' ) ),
            'appt_taken'     => array( 'error', __( 'That time clashes with another appointment. Pick another time.', 'plug-chatbot' ) ),
            'appt_status'    => array( 'error', __( 'This appointment was already changed. Here is how it looks now.', 'plug-chatbot' ) ),
            'appt_early'     => array( 'error', __( 'You can mark it completed or missed once the appointment has started.', 'plug-chatbot' ) ),
            'appt_busy'      => array( 'error', __( 'Please try again in a moment.', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_app_render_appointments' ) ) {
    function nafcorp_app_render_appointments() {
        global $wpdb;
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            return;
        }
        $slug     = NAFCORP_APPT_PAGE;
        $now      = time();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filters for display only.
        $get      = nafcorp_get_fields( array_merge( nafcorp_appt_page_fields(), array( 'paged' => 'int', 'appointment' => 'int', 'new' => 'flag', 'move' => 'flag' ) ) );
        $f        = nafcorp_appt_page_filters( $get );
        $page     = max( 1, (int) ( $get['paged'] ?? 1 ) );
        $open_id  = (int) ( $get['appointment'] ?? 0 );
        $adding   = '1' === ( $get['new'] ?? '' );
        $table    = nafcorp_table( 'appointments' );
        $per_page = 30;
        $tabs     = nafcorp_appt_page_tabs();

        list( $base, $base_values ) = nafcorp_appt_page_where( $f );
        $counts                     = array();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        foreach ( array_keys( $tabs ) as $tab ) {
            list( $tw, $tv ) = nafcorp_appt_page_tab_sql( $tab, $now );
            $counts[ $tab ]  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$base} AND {$tw}", array_merge( array( $table ), $base_values, $tv ) ) );
        }
        list( $tw, $tv, $order ) = nafcorp_appt_page_tab_sql( $f['tab'], $now );
        $total                   = $counts[ $f['tab'] ];
        $pages                   = max( 1, (int) ceil( $total / $per_page ) );
        $page                    = min( $page, $pages );
        $rows                    = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$base} AND {$tw} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( array( $table ), $base_values, $tv, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = array_map( 'nafcorp_appt_page_row', $rows );

        $open = $open_id ? nafcorp_appt_get( $open_id ) : null;
        if ( ! $open && ! $open_id && ! $adding && $rows ) {
            $open = $rows[0];
        }
        $args     = nafcorp_appt_page_args( $f, $page > 1 ? array( 'paged' => $page ) : array() );
        $summary  = nafcorp_appt_page_today( $now );
        $live     = nafcorp_appt_page_settings( '' );
        $bots     = nafcorp_appt_page_bots();
        $statuses = nafcorp_appt_statuses();
        $filtered = '' !== $f['s'] || '' !== $f['bot'];

        nafcorp_app_open_page( $slug, nafcorp_appt_page_notices() );
        ?>
        <div class="nafcorp-ap">
            <?php if ( empty( $live['enabled'] ) ) : ?>
                <div class="nafcorp-ap-off">
                    <div>
                        <strong><?php esc_html_e( 'Online booking is off', 'plug-chatbot' ); ?></strong>
                        <p><?php esc_html_e( 'Turn it on so visitors can book a free day and time in the chat. You can still add appointments here yourself.', 'plug-chatbot' ); ?></p>
                    </div>
                    <?php if ( nafcorp_is_chat_manager() ) : ?>
                    <a class="nafcorp-ui-btn nafcorp-ui-btn-primary" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'step' => 'behaviour' ) ) ); ?>"><?php esc_html_e( 'Set up booking', 'plug-chatbot' ); ?></a>
                    <?php endif; ?>
                </div>
            <?php elseif ( nafcorp_appt_problems( $live ) ) : ?>
                <div class="nafcorp-ap-off is-warn">
                    <div>
                        <strong><?php esc_html_e( 'Visitors cannot book yet', 'plug-chatbot' ); ?></strong>
                        <p><?php echo esc_html( implode( ' ', nafcorp_appt_problems( $live ) ) ); ?></p>
                    </div>
                    <?php if ( nafcorp_is_chat_manager() ) : ?>
                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-settings', array( 'step' => 'behaviour' ) ) ); ?>"><?php esc_html_e( 'Fix booking settings', 'plug-chatbot' ); ?></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="nafcorp-ap-summary">
                <div><span><?php esc_html_e( 'Today', 'plug-chatbot' ); ?></span><strong><?php echo esc_html( nafcorp_app_number( $summary['today'] ) ); ?></strong></div>
                <a href="<?php echo esc_url( nafcorp_app_url( $slug, array( 'tab' => 'waiting' ) ) ); ?>" class="<?php echo $summary['waiting'] ? 'is-attention' : ''; ?>"><span><?php esc_html_e( 'Waiting for your OK', 'plug-chatbot' ); ?></span><strong><?php echo esc_html( nafcorp_app_number( $summary['waiting'] ) ); ?></strong></a>
                <div><span><?php esc_html_e( 'Next 7 days', 'plug-chatbot' ); ?></span><strong><?php echo esc_html( nafcorp_app_number( $summary['week'] ) ); ?></strong></div>
                <p class="nafcorp-ap-zone">
                    <?php
                    /* translators: %s: time zone, for example "Dhaka time". */
                    echo esc_html( sprintf( __( 'Times are shown in %s.', 'plug-chatbot' ), nafcorp_appt_zone_label( $live ) ) );
                    ?>
                </p>
            </div>

            <div class="nafcorp-tk-toolbar">
                <nav class="nafcorp-ld-tabs" aria-label="<?php esc_attr_e( 'Appointment status', 'plug-chatbot' ); ?>">
                    <?php foreach ( $tabs as $key => $label ) : ?>
                        <a href="<?php echo esc_url( nafcorp_app_url( $slug, nafcorp_appt_page_args( array_merge( $f, array( 'tab' => $key ) ) ) ) ); ?>" class="<?php echo esc_attr( $key === $f['tab'] ? 'is-current' : '' ); ?>" <?php echo $key === $f['tab'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?> <span><?php echo esc_html( nafcorp_app_number( $counts[ $key ] ) ); ?></span></a>
                    <?php endforeach; ?>
                </nav>
                <div class="nafcorp-ap-tools">
                    <form method="get" class="nafcorp-tk-filters" data-ap-autosubmit>
                        <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                        <input type="hidden" name="tab" value="<?php echo esc_attr( $f['tab'] ); ?>">
                        <span class="nafcorp-ld-search">
                            <?php echo wp_kses( nafcorp_app_icon( 'search', 14 ), nafcorp_kses_ui_allowed() ); ?>
                            <label class="screen-reader-text" for="nafcorp-ap-search"><?php esc_html_e( 'Search appointments', 'plug-chatbot' ); ?></label>
                            <input type="search" id="nafcorp-ap-search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone, service or reference…', 'plug-chatbot' ); ?>">
                        </span>
                        <?php if ( count( $bots ) > 1 ) : ?>
                            <label class="screen-reader-text" for="nafcorp-ap-bot"><?php esc_html_e( 'Chatbot', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-ap-bot" name="bot">
                                <option value=""><?php esc_html_e( 'All chatbots', 'plug-chatbot' ); ?></option>
                                <?php foreach ( $bots as $id => $name ) : ?>
                                    <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $f['bot'] ); ?>><?php echo esc_html( $name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Filter', 'plug-chatbot' ); ?></button></noscript>
                    </form>
                    <?php if ( nafcorp_is_chat_manager() ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="nafcorp_appt_csv">
                        <?php foreach ( nafcorp_appt_page_args( $f ) as $k => $v ) : ?>
                            <input type="hidden" name="return_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                        <?php endforeach; ?>
                        <?php wp_nonce_field( 'nafcorp_appt_csv' ); ?>
                        <button type="submit" class="nafcorp-ui-btn" <?php disabled( 0, $total ); ?>><?php echo wp_kses( nafcorp_app_icon( 'download', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Download CSV', 'plug-chatbot' ); ?></button>
                    </form>
                    <?php endif; ?>
                    <a class="nafcorp-ui-btn nafcorp-ui-btn-primary" href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( nafcorp_appt_page_args( $f ), array( 'new' => 1 ) ) ) ); ?>">+ <?php esc_html_e( 'Add appointment', 'plug-chatbot' ); ?></a>
                </div>
            </div>

            <div class="nafcorp-tk-grid">
                <section class="nafcorp-tk-list nafcorp-ap-list" aria-label="<?php esc_attr_e( 'Appointments', 'plug-chatbot' ); ?>">
                    <?php if ( ! $rows ) : ?>
                        <div class="nafcorp-ui-empty">
                            <strong>
                                <?php
                                if ( $filtered ) {
                                    esc_html_e( 'No appointments match your search', 'plug-chatbot' );
                                } elseif ( 'waiting' === $f['tab'] ) {
                                    esc_html_e( 'Nothing is waiting for your OK', 'plug-chatbot' );
                                } elseif ( 'upcoming' === $f['tab'] ) {
                                    esc_html_e( 'No upcoming appointments', 'plug-chatbot' );
                                } else {
                                    esc_html_e( 'No appointments here', 'plug-chatbot' );
                                }
                                ?>
                            </strong>
                            <?php esc_html_e( 'Bookings made in the chat, and ones you add yourself, show here.', 'plug-chatbot' ); ?>
                        </div>
                    <?php else : ?>
                        <?php
                        $last_day = '';
                        echo '<ul>';
                        foreach ( $rows as $row ) :
                            $a   = nafcorp_appt_page_settings( $row['template_id'] );
                            $day = nafcorp_appt_local_date( $row['start_ts'], nafcorp_appt_tz( $a ) );
                            if ( $day !== $last_day ) :
                                $last_day = $day;
                                ?>
                                <li class="nafcorp-ap-day"><?php echo esc_html( nafcorp_appt_page_day_title( $row['start_ts'], $a, $now ) ); ?></li>
                            <?php endif; ?>
                            <li class="<?php echo $open && (int) $open['id'] === $row['id'] ? 'is-active' : ''; ?>">
                                <a href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $args, array( 'appointment' => $row['id'] ) ) ) ); ?>">
                                    <span class="nafcorp-tk-row1">
                                        <strong><?php echo esc_html( '' !== $row['name'] ? $row['name'] : __( 'Visitor', 'plug-chatbot' ) ); ?></strong>
                                        <time datetime="<?php echo esc_attr( gmdate( 'c', $row['start_ts'] ) ); ?>"><?php echo esc_html( nafcorp_appt_time_label( $row['start_ts'], $a ) ); ?></time>
                                    </span>
                                    <span class="nafcorp-tk-snippet">
                                        <?php
                                        echo esc_html(
                                            ( '' !== $row['service'] ? $row['service'] : __( 'Appointment', 'plug-chatbot' ) ) . ' · ' .
                                            /* translators: %d: minutes. */
                                            sprintf( __( '%d min', 'plug-chatbot' ), (int) $row['minutes'] ) .
                                            ( '' !== (string) $row['staff_name'] ? ' · ' . $row['staff_name'] : '' )
                                        );
                                        ?>
                                    </span>
                                    <span class="nafcorp-tk-pills"><?php nafcorp_appt_page_status_pill( $row, $statuses, $now ); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                        <?php nafcorp_app_pagination( $slug, $page, $pages, nafcorp_appt_page_args( $f ) ); ?>
                    <?php endif; ?>
                </section>

                <section class="nafcorp-tk-detail" aria-label="<?php esc_attr_e( 'Appointment', 'plug-chatbot' ); ?>">
                    <?php
                    if ( $adding ) {
                        nafcorp_appt_page_render_new( $f, $bots );
                    } elseif ( $open ) {
                        nafcorp_appt_page_render_detail( $open, $args, $now, '1' === ( $get['move'] ?? '' ) );
                    } else {
                        echo '<div class="nafcorp-ui-empty"><strong>' . esc_html__( 'Pick an appointment', 'plug-chatbot' ) . '</strong>' . esc_html__( 'Or add one with the Add appointment button.', 'plug-chatbot' ) . '</div>';
                    }
                    ?>
                </section>
            </div>
        </div>
        <?php
        nafcorp_appt_page_assets();
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_appt_page_day_title' ) ) {
    /**
     * "Today · Mon 15 Dec", "Tomorrow · …" or "Wed 17 Dec".
     */
    function nafcorp_appt_page_day_title( $ts, $a, $now ) {
        $tz    = nafcorp_appt_tz( $a );
        $day   = nafcorp_appt_local_date( $ts, $tz );
        $today = nafcorp_appt_local_date( $now, $tz );
        $label = nafcorp_appt_day_label( $ts, $a );
        if ( $day === $today ) {
            /* translators: %s: date. */
            return sprintf( __( 'Today · %s', 'plug-chatbot' ), $label );
        }
        if ( nafcorp_appt_add_days( $today, 1 ) === $day ) {
            /* translators: %s: date. */
            return sprintf( __( 'Tomorrow · %s', 'plug-chatbot' ), $label );
        }
        if ( nafcorp_appt_add_days( $today, -1 ) === $day ) {
            /* translators: %s: date. */
            return sprintf( __( 'Yesterday · %s', 'plug-chatbot' ), $label );
        }
        return substr( $day, 0, 4 ) !== substr( $today, 0, 4 ) ? $label . ' ' . substr( $day, 0, 4 ) : $label;
    }
}

if ( ! function_exists( 'nafcorp_appt_page_status_pill' ) ) {
    function nafcorp_appt_page_status_pill( $row, $statuses, $now ) {
        $status = (string) $row['status'];
        $class  = array(
            'pending'   => 'is-waiting',
            'confirmed' => 'is-booked',
            'completed' => 'is-done',
            'cancelled' => 'is-cancelled',
            'no_show'   => 'is-missed',
        );
        echo '<span class="nafcorp-tk-pill ' . esc_attr( $class[ $status ] ?? '' ) . '">' . esc_html( $statuses[ $status ] ?? $status ) . '</span>';
        if ( 'confirmed' === $status && $row['end_ts'] < $now ) {
            echo '<span class="nafcorp-tk-pill is-waiting">' . esc_html__( 'Mark how it went', 'plug-chatbot' ) . '</span>';
        } elseif ( 'pending' === $status && $row['end_ts'] < $now ) {
            echo '<span class="nafcorp-tk-pill">' . esc_html__( 'Never answered', 'plug-chatbot' ) . '</span>';
        }
        if ( 'team' === $row['source'] ) {
            echo '<span class="nafcorp-tk-pill">' . esc_html__( 'Added by you', 'plug-chatbot' ) . '</span>';
        }
    }
}

if ( ! function_exists( 'nafcorp_appt_page_hidden' ) ) {
    function nafcorp_appt_page_hidden( $action, $id, $args ) {
        ?>
        <input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
        <input type="hidden" name="appointment_id" value="<?php echo esc_attr( (int) $id ); ?>">
        <?php foreach ( $args as $k => $v ) : ?>
            <input type="hidden" name="return_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
        <?php endforeach; ?>
        <?php
        wp_nonce_field( $action );
    }
}

if ( ! function_exists( 'nafcorp_appt_page_render_detail' ) ) {
    function nafcorp_appt_page_render_detail( $r, $args, $now, $move_open = false ) {
        $id       = (int) $r['id'];
        $a        = nafcorp_appt_page_settings( $r['template_id'] );
        $tz       = nafcorp_appt_tz( $a );
        $statuses = nafcorp_appt_statuses();
        $post     = admin_url( 'admin-post.php' );
        $back     = array_merge( $args, array( 'appointment' => $id ) );
        $status   = (string) $r['status'];
        $started  = $r['start_ts'] <= $now;
        // Once it is over it can only be marked, not moved or cancelled.
        $open     = in_array( $status, array( 'pending', 'confirmed' ), true ) && $r['end_ts'] >= $now;
        $bots     = nafcorp_appt_page_bots();
        $name     = '' !== $r['name'] ? $r['name'] : __( 'Visitor', 'plug-chatbot' );
        ?>
        <header class="nafcorp-tk-head">
            <div>
                <h2><?php echo esc_html( $name ); ?></h2>
                <p>
                    <span class="nafcorp-tk-pills"><?php nafcorp_appt_page_status_pill( $r, $statuses, $now ); ?></span>
                    <span class="nafcorp-tk-muted">
                        <?php
                        /* translators: %s: booking reference such as A-7KQ2M9XP. */
                        echo esc_html( sprintf( __( 'Reference %s', 'plug-chatbot' ), $r['ref'] ) );
                        ?>
                    </span>
                </p>
            </div>
            <div class="nafcorp-tk-head-actions">
                <?php if ( nafcorp_is_chat_manager() ) : ?>
                <form method="post" action="<?php echo esc_url( $post ); ?>" data-confirm="<?php /* translators: %s: customer name. */ echo esc_attr( sprintf( __( 'Delete the appointment with %s? This cannot be undone. Nothing is sent to the customer.', 'plug-chatbot' ), $name ) ); ?>">
                    <?php nafcorp_appt_page_hidden( 'nafcorp_appt_delete', $id, $args ); ?>
                    <button type="submit" class="nafcorp-ui-btn nafcorp-ld-danger" aria-label="<?php esc_attr_e( 'Delete appointment', 'plug-chatbot' ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'trash', 14 ), nafcorp_kses_ui_allowed() ); ?></button>
                </form>
                <?php endif; ?>
            </div>
        </header>

        <div class="nafcorp-tk-body">
            <div class="nafcorp-ap-when">
                <?php echo wp_kses( nafcorp_app_icon( 'calendar', 18 ), nafcorp_kses_ui_allowed() ); ?>
                <div>
                    <strong><?php echo esc_html( nafcorp_appt_page_day_title( $r['start_ts'], $a, $now ) ); ?></strong>
                    <span>
                        <?php
                        echo esc_html(
                            nafcorp_appt_time_label( $r['start_ts'], $a ) . ' – ' . nafcorp_appt_time_label( $r['end_ts'], $a ) . ' · ' .
                            /* translators: %d: minutes. */
                            sprintf( __( '%d minutes', 'plug-chatbot' ), (int) $r['minutes'] ) . ' · ' . nafcorp_appt_zone_label( $a )
                        );
                        ?>
                    </span>
                </div>
            </div>

            <?php if ( 'pending' === $status && ! $started ) : ?>
                <div class="nafcorp-ap-ask">
                    <p><?php esc_html_e( 'This customer is waiting for your OK.', 'plug-chatbot' ); ?></p>
                    <div class="nafcorp-ap-buttons">
                        <form method="post" action="<?php echo esc_url( $post ); ?>">
                            <?php nafcorp_appt_page_hidden( 'nafcorp_appt_status', $id, $back ); ?>
                            <input type="hidden" name="do" value="accept">
                            <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Accept', 'plug-chatbot' ); ?></button>
                        </form>
                        <?php nafcorp_appt_page_reason_form( 'decline', __( 'Decline', 'plug-chatbot' ), $id, $back ); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ( $started && in_array( $status, array( 'confirmed', 'completed', 'no_show' ), true ) ) : ?>
                <div class="nafcorp-ap-ask">
                    <p><?php echo 'confirmed' === $status ? esc_html__( 'How did it go?', 'plug-chatbot' ) : esc_html__( 'Change how it went', 'plug-chatbot' ); ?></p>
                    <div class="nafcorp-ap-buttons">
                        <?php if ( 'completed' !== $status ) : ?>
                            <form method="post" action="<?php echo esc_url( $post ); ?>">
                                <?php nafcorp_appt_page_hidden( 'nafcorp_appt_status', $id, $back ); ?>
                                <input type="hidden" name="do" value="complete">
                                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Completed', 'plug-chatbot' ); ?></button>
                            </form>
                        <?php endif; ?>
                        <?php if ( 'no_show' !== $status ) : ?>
                            <form method="post" action="<?php echo esc_url( $post ); ?>">
                                <?php nafcorp_appt_page_hidden( 'nafcorp_appt_status', $id, $back ); ?>
                                <input type="hidden" name="do" value="no_show">
                                <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Customer did not come', 'plug-chatbot' ); ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <dl class="nafcorp-ld-facts nafcorp-tk-facts">
                <div><dt><?php esc_html_e( 'Service', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( '' !== $r['service'] ? $r['service'] : '—' ); ?></dd></div>
                <div><dt><?php esc_html_e( 'Staff member', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( '' !== (string) $r['staff_name'] ? $r['staff_name'] : '—' ); ?></dd></div>
                <div><dt><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></dt><dd><?php echo '' !== $r['email'] ? '<a href="' . esc_url( 'mailto:' . $r['email'] ) . '">' . esc_html( $r['email'] ) . '</a>' : '—'; ?></dd></div>
                <div><dt><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></dt><dd><?php echo '' !== $r['phone'] ? '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $r['phone'] ) ) . '">' . esc_html( $r['phone'] ) . '</a>' : '—'; ?></dd></div>
                <div>
                    <dt><?php esc_html_e( 'Booked', 'plug-chatbot' ); ?></dt>
                    <dd>
                        <?php
                        echo esc_html(
                            ( 'team' === $r['source'] ? __( 'Added by you', 'plug-chatbot' ) : __( 'In the chat', 'plug-chatbot' ) ) . ' · ' . nafcorp_app_when( $r['created_at'] )
                        );
                        ?>
                        <?php if ( (int) $r['conversation_id'] ) : ?>
                            · <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $r['conversation_id'] ) ) ); ?>"><?php esc_html_e( 'View chat', 'plug-chatbot' ); ?></a>
                        <?php endif; ?>
                    </dd>
                </div>
                <?php if ( count( $bots ) > 1 && isset( $bots[ $r['template_id'] ] ) ) : ?>
                    <div><dt><?php esc_html_e( 'Chatbot', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( $bots[ $r['template_id'] ] ); ?></dd></div>
                <?php endif; ?>
                <?php if ( 'cancelled' === $status && '' !== $r['reason'] ) : ?>
                    <div><dt><?php esc_html_e( 'Reason', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( $r['reason'] ); ?></dd></div>
                <?php endif; ?>
            </dl>

            <?php if ( '' !== trim( (string) $r['notes'] ) ) : ?>
                <div class="nafcorp-tk-card">
                    <span class="nafcorp-tk-muted"><?php esc_html_e( 'Note from the customer', 'plug-chatbot' ); ?></span>
                    <p class="nafcorp-tk-text"><?php echo esc_html( $r['notes'] ); ?></p>
                </div>
            <?php endif; ?>

            <?php if ( $open ) : ?>
                <details class="nafcorp-ap-move" <?php echo $move_open ? 'open' : ''; ?>>
                    <summary class="nafcorp-ui-btn"><?php esc_html_e( 'Move to another time', 'plug-chatbot' ); ?></summary>
                    <form method="post" action="<?php echo esc_url( $post ); ?>" class="nafcorp-ap-form">
                        <?php nafcorp_appt_page_hidden( 'nafcorp_appt_move', $id, $back ); ?>
                        <?php if ( $a['staff'] ) : ?>
                            <?php nafcorp_appt_page_staff_select( $a, 'move-' . $id, (string) $r['staff_id'], true ); ?>
                        <?php endif; ?>
                        <?php nafcorp_appt_page_time_fields( 'move-' . $id, $r['template_id'], (int) $r['minutes'], nafcorp_appt_local_date( $r['start_ts'], $tz ), wp_date( 'H:i', $r['start_ts'], $tz ), $id, $a['staff'] ? (string) $r['staff_id'] : '', (bool) nafcorp_appt_active_staff( $a ) ); ?>
                        <p class="nafcorp-tk-muted"><?php esc_html_e( 'The length stays the same. You can pick any time that does not clash with another appointment.', 'plug-chatbot' ); ?></p>
                        <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Move appointment', 'plug-chatbot' ); ?></button>
                    </form>
                </details>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url( $post ); ?>" class="nafcorp-ap-note">
                <?php nafcorp_appt_page_hidden( 'nafcorp_appt_note', $id, $back ); ?>
                <label for="nafcorp-ap-note-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Your note', 'plug-chatbot' ); ?> <span class="nafcorp-tk-muted"><?php esc_html_e( '(only you see this)', 'plug-chatbot' ); ?></span></label>
                <textarea id="nafcorp-ap-note-<?php echo esc_attr( $id ); ?>" name="team_note" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'For example: wants a window seat, bring the old report…', 'plug-chatbot' ); ?>"><?php echo esc_textarea( (string) $r['team_note'] ); ?></textarea>
                <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Save note', 'plug-chatbot' ); ?></button>
            </form>

            <?php if ( $open ) : ?>
                <div class="nafcorp-ap-footer">
                    <?php nafcorp_appt_page_reason_form( 'cancel', __( 'Cancel appointment', 'plug-chatbot' ), $id, $back ); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_appt_page_reason_form' ) ) {
    /**
     * A button that opens a small "why" box (decline or cancel).
     */
    function nafcorp_appt_page_reason_form( $action, $label, $id, $back ) {
        ?>
        <details class="nafcorp-ap-reason">
            <summary class="nafcorp-ui-btn nafcorp-ld-danger"><?php echo esc_html( $label ); ?></summary>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php nafcorp_appt_page_hidden( 'nafcorp_appt_status', $id, $back ); ?>
                <input type="hidden" name="do" value="<?php echo esc_attr( $action ); ?>">
                <label for="nafcorp-ap-why-<?php echo esc_attr( $action . '-' . $id ); ?>"><?php esc_html_e( 'Reason (optional)', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-ap-why-<?php echo esc_attr( $action . '-' . $id ); ?>" name="reason" maxlength="300" placeholder="<?php esc_attr_e( 'For example: we are closed that day', 'plug-chatbot' ); ?>">
                <button type="submit" class="nafcorp-ui-btn nafcorp-ld-danger"><?php echo 'decline' === $action ? esc_html__( 'Yes, decline', 'plug-chatbot' ) : esc_html__( 'Yes, cancel it', 'plug-chatbot' ); ?></button>
            </form>
        </details>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_appt_page_time_fields' ) ) {
    /**
     * Day + time inputs with a "free times" helper filled by JS.
     */
    function nafcorp_appt_page_time_fields( $key, $template_id, $minutes, $date, $time, $exclude = 0, $staff_id = '', $requires_staff = false ) {
        ?>
        <div class="nafcorp-ap-time" data-ap-free data-template="<?php echo esc_attr( $template_id ); ?>" data-minutes="<?php echo esc_attr( (int) $minutes ); ?>" data-exclude="<?php echo esc_attr( (int) $exclude ); ?>" data-staff="<?php echo esc_attr( $staff_id ); ?>" data-requires-staff="<?php echo $requires_staff ? '1' : '0'; ?>">
            <p>
                <label for="nafcorp-ap-date-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Day', 'plug-chatbot' ); ?></label>
                <input type="date" id="nafcorp-ap-date-<?php echo esc_attr( $key ); ?>" name="date" value="<?php echo esc_attr( $date ); ?>" required data-ap-date>
            </p>
            <p>
                <label for="nafcorp-ap-clock-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Time', 'plug-chatbot' ); ?></label>
                <input type="time" id="nafcorp-ap-clock-<?php echo esc_attr( $key ); ?>" name="time" value="<?php echo esc_attr( $time ); ?>" step="300" required data-ap-clock>
            </p>
            <div class="nafcorp-ap-chips" data-ap-chips aria-live="polite"></div>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_appt_page_staff_select' ) ) {
    /**
     * Select an active staff member for a team booking or move.
     *
     * @param array  $a        Appointment settings.
     * @param string $key      Unique field key.
     * @param string $selected Selected staff ID.
     * @param bool   $required Whether an active member is required.
     */
    function nafcorp_appt_page_staff_select( $a, $key, $selected = '', $required = false ) {
        $active = nafcorp_appt_active_staff( $a );
        if ( '' === $selected && 1 === count( $active ) ) {
            $selected = $active[0]['id'];
        }
        $known = null;
        foreach ( $a['staff'] as $person ) {
            if ( $person['id'] === $selected ) {
                $known = $person;
                break;
            }
        }
        ?>
        <p class="nafcorp-ap-staff">
            <label for="nafcorp-ap-staff-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Staff member', 'plug-chatbot' ); ?></label>
            <select id="nafcorp-ap-staff-<?php echo esc_attr( $key ); ?>" name="staff_id" data-ap-staff <?php echo $required && $active ? 'required' : ''; ?>>
                <option value="" <?php selected( '', $selected ); ?>><?php echo $active ? esc_html__( 'Choose a staff member', 'plug-chatbot' ) : esc_html__( 'Unassigned', 'plug-chatbot' ); ?></option>
                <?php if ( $known && empty( $known['active'] ) ) : ?>
                    <option value="<?php echo esc_attr( $known['id'] ); ?>" selected disabled><?php echo esc_html( $known['name'] . ' (' . __( 'inactive', 'plug-chatbot' ) . ')' ); ?></option>
                <?php endif; ?>
                <?php foreach ( $active as $person ) : ?>
                    <option value="<?php echo esc_attr( $person['id'] ); ?>" <?php selected( $person['id'], $selected ); ?>><?php echo esc_html( $person['name'] ); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_appt_page_render_new' ) ) {
    function nafcorp_appt_page_render_new( $f, $bots ) {
        $old      = get_transient( 'nafcorp_appt_form_' . get_current_user_id() );
        $old      = is_array( $old ) ? $old : array();
        $bot      = isset( $old['bot'], $bots[ $old['bot'] ] ) ? $old['bot'] : ( '' !== $f['bot'] ? $f['bot'] : (string) ( function_exists( 'nafcorp_template_active_id' ) ? nafcorp_template_active_id() : '' ) );
        $a        = nafcorp_appt_page_settings( $bot );
        $tz       = nafcorp_appt_tz( $a );
        $service  = (string) ( $old['service'] ?? ( $a['services'][0]['name'] ?? '' ) );
        $minutes  = (int) ( $old['minutes'] ?? nafcorp_appt_duration( $a, $service ) );
        $staff_id = (string) ( $old['staff_id'] ?? '' );
        $active_staff = nafcorp_appt_active_staff( $a );
        if ( '' === $staff_id && 1 === count( $active_staff ) ) {
            $staff_id = $active_staff[0]['id'];
        }
        $tomorrow = nafcorp_appt_add_days( nafcorp_appt_local_date( time(), $tz ), 1 );
        $cancel   = nafcorp_app_url( NAFCORP_APPT_PAGE, nafcorp_appt_page_args( $f ) );
        $durs     = array();
        foreach ( $a['services'] as $s ) {
            $durs[ $s['name'] ] = (int) $s['minutes'];
        }
        ?>
        <header class="nafcorp-tk-head">
            <div>
                <h2><?php esc_html_e( 'Add an appointment', 'plug-chatbot' ); ?></h2>
                <p class="nafcorp-tk-muted nafcorp-ap-sub"><?php esc_html_e( 'For bookings made by phone, email or in person. It is booked straight away.', 'plug-chatbot' ); ?></p>
            </div>
        </header>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-tk-body nafcorp-ap-form" data-ap-new data-durations="<?php echo esc_attr( wp_json_encode( $durs ) ); ?>">
            <?php nafcorp_appt_page_hidden( 'nafcorp_appt_add', 0, nafcorp_appt_page_args( $f ) ); ?>
            <div class="nafcorp-ap-grid">
                <?php if ( count( $bots ) > 1 ) : ?>
                    <p>
                        <label for="nafcorp-ap-new-bot"><?php esc_html_e( 'Chatbot', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-ap-new-bot" name="bot">
                            <?php foreach ( $bots as $id => $name ) : ?>
                                <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $id, $bot ); ?>><?php echo esc_html( $name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                <?php else : ?>
                    <input type="hidden" name="bot" value="<?php echo esc_attr( $bot ); ?>">
                <?php endif; ?>
                <p>
                    <label for="nafcorp-ap-new-service"><?php esc_html_e( 'Service', 'plug-chatbot' ); ?></label>
                    <input type="text" id="nafcorp-ap-new-service" name="service" value="<?php echo esc_attr( $service ); ?>" maxlength="60" list="nafcorp-ap-services" placeholder="<?php esc_attr_e( 'For example: Consultation', 'plug-chatbot' ); ?>" data-ap-service>
                    <datalist id="nafcorp-ap-services">
                        <?php foreach ( $durs as $name => $m ) : ?>
                            <option value="<?php echo esc_attr( $name ); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                </p>
                <p>
                    <label for="nafcorp-ap-new-minutes"><?php esc_html_e( 'Length (minutes)', 'plug-chatbot' ); ?></label>
                    <input type="number" id="nafcorp-ap-new-minutes" name="minutes" value="<?php echo esc_attr( $minutes ); ?>" min="5" max="480" step="5" required data-ap-minutes>
                </p>
            </div>
            <?php if ( $a['staff'] ) : ?>
                <?php nafcorp_appt_page_staff_select( $a, 'new', $staff_id, true ); ?>
            <?php endif; ?>
            <?php nafcorp_appt_page_time_fields( 'new', $bot, $minutes, (string) ( $old['date'] ?? $tomorrow ), (string) ( $old['time'] ?? '' ), 0, $a['staff'] ? $staff_id : '', (bool) nafcorp_appt_active_staff( $a ) ); ?>
            <div class="nafcorp-ap-grid">
                <p>
                    <label for="nafcorp-ap-new-name"><?php esc_html_e( 'Customer name', 'plug-chatbot' ); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="nafcorp-ap-new-name" name="name" value="<?php echo esc_attr( (string) ( $old['name'] ?? '' ) ); ?>" maxlength="140" required autocomplete="off">
                </p>
                <p>
                    <label for="nafcorp-ap-new-email"><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></label>
                    <input type="email" id="nafcorp-ap-new-email" name="email" value="<?php echo esc_attr( (string) ( $old['email'] ?? '' ) ); ?>" maxlength="190" autocomplete="off">
                </p>
                <p>
                    <label for="nafcorp-ap-new-phone"><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></label>
                    <input type="tel" id="nafcorp-ap-new-phone" name="phone" value="<?php echo esc_attr( (string) ( $old['phone'] ?? '' ) ); ?>" maxlength="40" autocomplete="off">
                </p>
            </div>
            <p>
                <label for="nafcorp-ap-new-note"><?php esc_html_e( 'Note', 'plug-chatbot' ); ?> <span class="nafcorp-tk-muted"><?php esc_html_e( '(only you see this)', 'plug-chatbot' ); ?></span></label>
                <textarea id="nafcorp-ap-new-note" name="team_note" rows="3" maxlength="1000"><?php echo esc_textarea( (string) ( $old['team_note'] ?? '' ) ); ?></textarea>
            </p>
            <p class="nafcorp-tk-muted">
                <?php
                /* translators: %s: time zone, for example "Dhaka time". */
                echo esc_html( sprintf( __( 'Day and time are in %s.', 'plug-chatbot' ), nafcorp_appt_zone_label( $a ) ) );
                ?>
            </p>
            <div class="nafcorp-ap-buttons">
                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Add appointment', 'plug-chatbot' ); ?></button>
                <a class="nafcorp-ui-btn" href="<?php echo esc_url( $cancel ); ?>"><?php esc_html_e( 'Cancel', 'plug-chatbot' ); ?></a>
            </div>
        </form>
        <?php
        delete_transient( 'nafcorp_appt_form_' . get_current_user_id() );
    }
}

if ( ! function_exists( 'nafcorp_appt_page_assets' ) ) {
    function nafcorp_appt_page_assets() {
        $file = dirname( __DIR__, 2 ) . '/assets/js/admin-appointments.js';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-appointments', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-appointments.js', array(), $ver, true );
        wp_localize_script(
            'nafcorp-admin-appointments',
            'nafcorpAppt',
            array(
                'ajax'     => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'nafcorp_appt_admin_free' ),
                'free'     => __( 'Free times in your opening hours:', 'plug-chatbot' ),
                /* translators: %s: day, for example Wed 17 Dec. */
                'next'     => __( 'No free times that day. Next free day is %s:', 'plug-chatbot' ),
                'none'     => __( 'No free times in your opening hours that day. You can still type any time.', 'plug-chatbot' ),
                'loading'  => __( 'Looking for free times…', 'plug-chatbot' ),
                'chooseStaff' => __( 'Choose a staff member to see their free times.', 'plug-chatbot' ),
                'selectStaff' => __( 'Choose a staff member', 'plug-chatbot' ),
                'unassigned' => __( 'Unassigned', 'plug-chatbot' ),
            )
        );
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_appt_page_return' ) ) {
    function nafcorp_appt_page_return( $notice, $extra = array() ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
        $src  = nafcorp_post_return_args( array_merge( nafcorp_appt_page_fields(), array( 'paged' => 'int', 'appointment' => 'int' ) ) );
        $args = nafcorp_appt_page_args( nafcorp_appt_page_filters( $src ) );
        if ( ! empty( $src['paged'] ) ) {
            $args['paged'] = absint( $src['paged'] );
        }
        if ( ! empty( $src['appointment'] ) ) {
            $args['appointment'] = absint( $src['appointment'] );
        }
        $args = array_merge( $args, $extra );
        foreach ( $args as $k => $v ) {
            if ( null === $v ) {
                unset( $args[ $k ] );
            }
        }
        $args['nafcorp_notice'] = $notice;
        wp_safe_redirect( nafcorp_app_url( NAFCORP_APPT_PAGE, $args ) );
        exit;
    }
}

if ( ! function_exists( 'nafcorp_appt_page_error_notice' ) ) {
    /**
     * A WP_Error from the booking functions as a page notice key.
     */
    function nafcorp_appt_page_error_notice( $error ) {
        $code = is_wp_error( $error ) ? $error->get_error_code() : '';
        $map  = array(
            'name'      => 'appt_name',
            'email'     => 'appt_email',
            'time'      => 'appt_time',
            'staff'     => 'appt_staff',
            'taken'     => 'appt_taken',
            'status'    => 'appt_status',
            'early'     => 'appt_early',
            'busy'      => 'appt_busy',
            'too_close' => 'appt_status',
        );
        return $map[ $code ] ?? 'error';
    }
}

if ( ! function_exists( 'nafcorp_appt_page_check_input' ) ) {
    /**
     * Checks the "Add appointment" form before saving. A wrong email is
     * not dropped quietly.
     *
     * @return string Error code ('' = fine).
     */
    function nafcorp_appt_page_check_input( $in ) {
        if ( mb_strlen( trim( (string) $in['name'] ) ) < 2 ) {
            return 'name';
        }
        if ( '' !== trim( (string) $in['email'] ) && ! is_email( trim( (string) $in['email'] ) ) ) {
            return 'email';
        }
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $in['date'] ) || ! preg_match( '/^\d{1,2}:\d{2}$/', (string) $in['time'] ) ) {
            return 'time';
        }
        $a = nafcorp_appt_settings( (string) ( $in['bot'] ?? '' ) );
        if ( nafcorp_appt_active_staff( $a ) ) {
            $person = nafcorp_appt_staff_by_id( $a, (string) ( $in['staff_id'] ?? '' ) );
            if ( ! $person || empty( $person['active'] ) ) {
                return 'staff';
            }
        }
        return '';
    }
}

if ( ! function_exists( 'nafcorp_appt_page_post_id' ) ) {
    function nafcorp_appt_page_post_id() {
        $id = isset( $_POST['appointment_id'] ) ? absint( $_POST['appointment_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
        return $id && nafcorp_appt_get( $id ) ? $id : 0;
    }
}

add_action(
    'admin_post_nafcorp_appt_status',
    static function () {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_appt_status' );
        $id     = nafcorp_appt_page_post_id();
        $do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
        if ( ! $id || ! isset( nafcorp_appt_actions()[ $do ] ) ) {
            nafcorp_appt_page_return( 'error' );
        }
        $result = nafcorp_appt_set_status( $id, $do, $reason, 'team' );
        if ( is_wp_error( $result ) ) {
            nafcorp_appt_page_return( nafcorp_appt_page_error_notice( $result ) );
        }
        $done = array(
            'accept'   => 'appt_accepted',
            'decline'  => 'appt_declined',
            'cancel'   => 'appt_cancelled',
            'complete' => 'appt_completed',
            'no_show'  => 'appt_missed',
        );
        nafcorp_appt_page_return( $done[ $do ] );
    }
);

add_action(
    'admin_post_nafcorp_appt_move',
    static function () {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_appt_move' );
        $id  = nafcorp_appt_page_post_id();
        $row = $id ? nafcorp_appt_get( $id ) : null;
        if ( ! $row ) {
            nafcorp_appt_page_return( 'error' );
        }
        $date  = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
        $time  = isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : '';
        $start = nafcorp_appt_parse_start( nafcorp_appt_settings( (string) $row['template_id'] ), $date, $time );
        $move_staff = isset( $_POST['staff_id'] ) ? sanitize_key( wp_unslash( $_POST['staff_id'] ) ) : (string) $row['staff_id'];
        if ( in_array( $row['status'], array( 'pending', 'confirmed' ), true ) && $start === (int) $row['start_ts'] && $move_staff === (string) $row['staff_id'] ) {
            nafcorp_appt_page_return( 'appt_moved' );
        }
        $move_opts = array();
        if ( isset( $_POST['staff_id'] ) ) {
            $move_opts['staff_id'] = sanitize_key( wp_unslash( $_POST['staff_id'] ) );
        }
        $result = nafcorp_appt_move( $id, $start, 'team', $move_opts );
        if ( is_wp_error( $result ) ) {
            nafcorp_appt_page_return( nafcorp_appt_page_error_notice( $result ), array( 'move' => 1 ) );
        }
        nafcorp_appt_page_return( 'appt_moved' );
    }
);

add_action(
    'admin_post_nafcorp_appt_note',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_appt_note' );
        $id = nafcorp_appt_page_post_id();
        if ( ! $id ) {
            nafcorp_appt_page_return( 'error' );
        }
        $note = nafcorp_appt_clean_text( isset( $_POST['team_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['team_note'] ) ) : '', 1000 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update( nafcorp_table( 'appointments' ), array( 'team_note' => $note, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ), array( '%s', '%s' ), array( '%d' ) );
        nafcorp_appt_page_return( 'appt_noted' );
    }
);

add_action(
    'admin_post_nafcorp_appt_delete',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_appt_delete' );
        $id = nafcorp_appt_page_post_id();
        if ( ! $id ) {
            nafcorp_appt_page_return( 'error' );
        }
        $row = nafcorp_appt_get( $id );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->delete( nafcorp_table( 'appointments' ), array( 'id' => $id ), array( '%d' ) );
        do_action( 'nafcorp_appointment_deleted', $id, $row );
        nafcorp_appt_page_return( 'appt_deleted', array( 'appointment' => null ) );
    }
);

add_action(
    'admin_post_nafcorp_appt_add',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_appt_add' );
        $bots = nafcorp_appt_page_bots();
        $in   = array_merge(
            array_fill_keys( array( 'bot', 'service', 'date', 'time', 'name', 'email', 'phone', 'team_note', 'staff_id' ), '' ),
            array( 'minutes' => 0 ),
            nafcorp_post_fields(
                array(
                    'bot'       => 'key',
                    'service'   => 'text',
                    'staff_id'  => 'key',
                    'minutes'   => 'int',
                    'date'      => 'text',
                    'time'      => 'text',
                    'name'      => 'text',
                    'email'     => 'text',
                    'phone'     => 'text',
                    'team_note' => 'textarea',
                )
            )
        );
        $bot       = isset( $bots[ $in['bot'] ] ) ? $in['bot'] : ( function_exists( 'nafcorp_template_active_id' ) ? nafcorp_template_active_id() : '' );
        $in['bot'] = $bot;
        $a         = nafcorp_appt_settings( $bot );
        $problem = nafcorp_appt_page_check_input( $in );
        $result  = '' !== $problem ? new WP_Error( $problem, '' ) : nafcorp_appt_create(
            array(
                'template_id' => $bot,
                'settings'    => $a,
                'source'      => 'team',
                'service'     => $in['service'],
                'minutes'     => $in['minutes'],
                'start'       => nafcorp_appt_parse_start( $a, $in['date'], $in['time'] ),
                'name'        => $in['name'],
                'email'       => $in['email'],
                'phone'       => $in['phone'],
                'staff_id'    => $in['staff_id'],
            )
        );
        if ( is_wp_error( $result ) ) {
            set_transient( 'nafcorp_appt_form_' . get_current_user_id(), $in, 10 * MINUTE_IN_SECONDS );
            nafcorp_appt_page_return( nafcorp_appt_page_error_notice( $result ), array( 'new' => 1 ) );
        }
        $note = nafcorp_appt_clean_text( $in['team_note'], 1000 );
        if ( '' !== $note ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( nafcorp_table( 'appointments' ), array( 'team_note' => $note ), array( 'id' => (int) $result ), array( '%s' ), array( '%d' ) );
        }
        // Show it in Upcoming (or Past when it was added for an earlier day).
        $row = nafcorp_appt_get( (int) $result );
        $tab = $row && $row['end_ts'] < time() ? 'past' : null;
        nafcorp_appt_page_return( 'appt_added', array( 'appointment' => (int) $result, 'tab' => $tab, 'paged' => null ) );
    }
);

add_action(
    'wp_ajax_nafcorp_appt_admin_free',
    static function () {
        check_ajax_referer( 'nafcorp_appt_admin_free', 'nonce' );
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_send_json_error( null, 403 );
        }
        $bots    = nafcorp_appt_page_bots();
        $bot     = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
        $bot     = isset( $bots[ $bot ] ) ? $bot : '';
        $date    = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
        $minutes = isset( $_POST['minutes'] ) ? max( 5, min( 480, absint( $_POST['minutes'] ) ) ) : 30;
        $exclude = isset( $_POST['exclude'] ) ? absint( $_POST['exclude'] ) : 0;
        $staff   = isset( $_POST['staff'] ) ? sanitize_key( wp_unslash( $_POST['staff'] ) ) : '';
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
            wp_send_json_success( array( 'days' => array() ) );
        }
        $a                    = nafcorp_appt_settings( $bot );
        $a['days_ahead']      = 60;
        $a['min_notice_hours'] = 0;
        $days                 = nafcorp_appt_find_free(
            $a,
            $bot,
            array(
                'date'     => $date,
                'duration' => $minutes,
                'days'     => 1,
                'per_day'  => 24,
                'notice'   => 0,
                'exclude'  => $exclude,
                'staff'    => $staff,
            )
        );
        $staff_options = array();
        foreach ( nafcorp_appt_active_staff( $a ) as $person ) {
            $staff_options[] = array(
                'id'   => $person['id'],
                'name' => $person['name'],
            );
        }
        wp_send_json_success(
            array(
                'asked'          => $date,
                'days'           => $days,
                'staff'          => $staff_options,
                'requires_staff' => (bool) $staff_options,
            )
        );
    }
);

/* ------------------------------------------------------------------ CSV */

add_action(
    'admin_post_nafcorp_appt_csv',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_appt_csv' );
        $f                          = nafcorp_appt_page_filters( nafcorp_post_return_args( nafcorp_appt_page_fields() ) );
        list( $base, $base_values ) = nafcorp_appt_page_where( $f );
        list( $tw, $tv, $order )    = nafcorp_appt_page_tab_sql( $f['tab'], time() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $rows     = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$base} AND {$tw} ORDER BY {$order} LIMIT %d", array_merge( array( nafcorp_table( 'appointments' ) ), $base_values, $tv, array( 5000 ) ) ), ARRAY_A );
        $statuses = nafcorp_appt_statuses();
        $bots     = nafcorp_appt_page_bots();

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'plug-chatbot-appointments-' . $f['tab'] . '-' . wp_date( 'Y-m-d' ) . '.csv' ) . '"' );
        header( 'X-Content-Type-Options: nosniff' );
        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
        fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM so Excel reads UTF-8.
        $head = array( __( 'Reference', 'plug-chatbot' ), __( 'Status', 'plug-chatbot' ), __( 'Day', 'plug-chatbot' ), __( 'Time', 'plug-chatbot' ), __( 'Time zone', 'plug-chatbot' ), __( 'Minutes', 'plug-chatbot' ), __( 'Service', 'plug-chatbot' ), __( 'Staff member', 'plug-chatbot' ), __( 'Name', 'plug-chatbot' ), __( 'Email', 'plug-chatbot' ), __( 'Phone', 'plug-chatbot' ), __( 'Note from the customer', 'plug-chatbot' ), __( 'Your note', 'plug-chatbot' ), __( 'Reason', 'plug-chatbot' ), __( 'Booked', 'plug-chatbot' ), __( 'Booked on', 'plug-chatbot' ) );
        if ( count( $bots ) > 1 ) {
            $head[] = __( 'Chatbot', 'plug-chatbot' );
        }
        fputcsv( $out, $head );
        foreach ( $rows as $row ) {
            $row   = nafcorp_appt_page_row( $row );
            $a     = nafcorp_appt_page_settings( $row['template_id'] );
            $tz    = nafcorp_appt_tz( $a );
            $cells = array(
                $row['ref'],
                $statuses[ $row['status'] ] ?? $row['status'],
                wp_date( 'Y-m-d', $row['start_ts'], $tz ),
                wp_date( 'H:i', $row['start_ts'], $tz ),
                (string) $a['timezone'],
                (int) $row['minutes'],
                $row['service'],
                (string) $row['staff_name'],
                $row['name'],
                $row['email'],
                $row['phone'],
                (string) $row['notes'],
                (string) $row['team_note'],
                $row['reason'],
                'team' === $row['source'] ? __( 'Added by you', 'plug-chatbot' ) : __( 'In the chat', 'plug-chatbot' ),
                nafcorp_app_when( $row['created_at'] ),
            );
            if ( count( $bots ) > 1 ) {
                $cells[] = $bots[ $row['template_id'] ] ?? '';
            }
            fputcsv( $out, array_map( 'nafcorp_app_csv_cell', $cells ) );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream opened above for the download.
        exit;
    }
);
