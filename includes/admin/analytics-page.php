<?php
/**
 * Analytics page: trends, funnel, chatbots, pages, questions, team and
 * ratings for any period, with drill-down lists and CSV export.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_AN_SLUG' ) ) {
    define( 'NAFCORP_AN_SLUG', 'nafcorp-ai-intake-analytics' );
}

/* ------------------------------------------------------------------ helpers */

if ( ! function_exists( 'nafcorp_an_args' ) ) {
    /**
     * Query arguments that bring back the same period, chatbot and channel.
     *
     * @param array  $p   Period.
     * @param string $bot Scope from nafcorp_an_scope(), or a template id.
     */
    function nafcorp_an_args( $p, $bot = '' ) {
        $args = 'custom' === $p['range']
            ? array( 'range' => 'custom', 'from' => $p['from'], 'to' => $p['to'] )
            : array( 'range' => $p['range'] );
        list( $template, $channel ) = nafcorp_an_scope_parts( $bot );
        if ( '' !== $template ) {
            $args['bot'] = $template;
        }
        if ( '' !== $channel ) {
            $args['channel'] = $channel;
        }
        return $args;
    }
}

if ( ! function_exists( 'nafcorp_an_format' ) ) {
    /**
     * A figure as text: number, percent or duration. Null shows a dash.
     */
    function nafcorp_an_format( $value, $unit ) {
        if ( null === $value ) {
            return '—';
        }
        if ( 'percent' === $unit ) {
            return (int) $value . '%';
        }
        if ( 'duration' === $unit ) {
            return function_exists( 'nafcorp_dash_duration' ) ? nafcorp_dash_duration( (int) $value ) : (int) $value . 's';
        }
        return nafcorp_app_number( (int) $value );
    }
}

if ( ! function_exists( 'nafcorp_an_delta' ) ) {
    /**
     * Change against the previous period. Rates change in points, other
     * figures in percent. Green when it moved the good way.
     *
     * @param string $direction 'up' when more is better, 'down' when less is.
     * @return string Escaped markup.
     */
    function nafcorp_an_delta( $current, $previous, $unit, $direction ) {
        if ( null === $current ) {
            return '';
        }
        if ( null === $previous || ( 'percent' !== $unit && (float) $previous <= 0 ) ) {
            return '<span class="nafcorp-ui-delta">' . esc_html__( 'No earlier data', 'plug-chatbot' ) . '</span>';
        }
        if ( 'percent' === $unit ) {
            $change = (int) $current - (int) $previous;
            /* translators: %s: change in percentage points, like +4. */
            $text = sprintf( __( '%s pts', 'plug-chatbot' ), ( $change > 0 ? '+' : '' ) . $change );
        } else {
            $change = nafcorp_an_change( $current, $previous );
            $text   = ( $change > 0 ? '+' : '' ) . $change . '%';
        }
        if ( 0 === $change ) {
            return '<span class="nafcorp-ui-delta">' . esc_html__( 'No change', 'plug-chatbot' ) . '</span>';
        }
        $good  = ( $change > 0 ) === ( 'up' === $direction );
        $arrow = $change > 0 ? '▲ ' : '▼ ';
        return '<span class="nafcorp-ui-delta ' . ( $good ? 'is-up' : 'is-down' ) . '">' . esc_html( $arrow . $text ) . '</span>';
    }
}

if ( ! function_exists( 'nafcorp_an_drill_url' ) ) {
    function nafcorp_an_drill_url( $p, $bot, $kind, $value = '' ) {
        $args          = nafcorp_an_args( $p, $bot );
        $args['drill'] = $kind;
        if ( '' !== (string) $value ) {
            $args['dv'] = $value;
        }
        return nafcorp_app_url( NAFCORP_AN_SLUG, $args ) . '#nafcorp-an-drill';
    }
}

if ( ! function_exists( 'nafcorp_an_chart_points' ) ) {
    /**
     * What the chart tooltip shows for each point: the dates and both values.
     *
     * @return array<int, array{d: string, p: string, n: int, b: int}>
     */
    function nafcorp_an_chart_points( $now, $before, $p ) {
        $out  = array();
        $step = (int) $p['step'];
        $fmt  = get_option( 'date_format' );
        $last = strtotime( $p['to'] . ' 12:00:00' );
        $plst = strtotime( $p['prev_to'] . ' 12:00:00' );
        foreach ( array_values( $now ) as $i => $value ) {
            $start  = strtotime( $p['from'] . ' 12:00:00 +' . ( $i * $step ) . ' days' );
            $pstart = strtotime( $p['prev_from'] . ' 12:00:00 +' . ( $i * $step ) . ' days' );
            if ( 1 === $step ) {
                $date  = wp_date( 'D, ' . $fmt, $start );
                $pdate = wp_date( $fmt, $pstart );
            } else {
                /* translators: 1: first day, 2: last day of a week. */
                $date  = sprintf( __( '%1$s – %2$s', 'plug-chatbot' ), wp_date( 'M j', $start ), wp_date( 'M j', min( $last, $start + 6 * DAY_IN_SECONDS ) ) );
                /* translators: 1: first day, 2: last day of a week. */
                $pdate = sprintf( __( '%1$s – %2$s', 'plug-chatbot' ), wp_date( 'M j', $pstart ), wp_date( 'M j', min( $plst, $pstart + 6 * DAY_IN_SECONDS ) ) );
            }
            $out[] = array(
                'd' => $date,
                'p' => $pdate,
                'n' => (int) $value,
                'b' => (int) ( $before[ $i ] ?? 0 ),
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_an_trend_chart' ) ) {
    /**
     * One metric over time: this period (solid) and the one before (dashed).
     *
     * @param int[]    $now    Values for this period.
     * @param int[]    $before Values for the period before.
     * @param string[] $labels First day of each step (Y-m-d).
     * @param string   $title  Accessible name.
     * @return string SVG markup from numbers and escaped labels.
     */
    function nafcorp_an_trend_chart( $now, $before, $labels, $title ) {
        $w     = 1000;
        $h     = 260;
        $left  = 40;
        $right = 12;
        $top   = 12;
        $base  = 228;
        $count = count( $now );
        $max   = max( 1, max( array_merge( array( 0 ), $now, $before ) ) );
        $step  = max( 1, (int) ceil( $max / 4 ) );
        $max   = $step * 4;

        $x = static function ( $i ) use ( $count, $w, $left, $right ) {
            return $count > 1 ? $left + ( $w - $left - $right ) * $i / ( $count - 1 ) : $left + ( $w - $left - $right ) / 2;
        };
        $y = static function ( $v ) use ( $max, $top, $base ) {
            return $base - ( $base - $top ) * $v / $max;
        };

        $svg = '<svg class="nafcorp-ui-chart nafcorp-an-trend" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr( $title ) . '">';
        for ( $g = 0; $g <= 4; $g++ ) {
            $gy   = round( $y( $step * $g ), 1 );
            $svg .= '<line x1="' . $left . '" x2="' . ( $w - $right ) . '" y1="' . $gy . '" y2="' . $gy . '" class="grid"/>';
            $svg .= '<text x="' . ( $left - 8 ) . '" y="' . ( $gy + 4 ) . '" text-anchor="end">' . (int) ( $step * $g ) . '</text>';
        }
        foreach ( array( 'is-before' => $before, 'is-now' => $now ) as $class => $values ) {
            $points = array();
            foreach ( array_values( $values ) as $i => $v ) {
                if ( $i >= $count ) {
                    break;
                }
                $points[] = array( round( $x( $i ), 1 ), round( $y( (int) $v ), 1 ) );
            }
            if ( $points ) {
                $line = count( $points ) > 1 && function_exists( 'nafcorp_dash_smooth_path' ) ? nafcorp_dash_smooth_path( $points ) : 'M' . $points[0][0] . ',' . $points[0][1] . ' L' . ( $points[0][0] + 0.1 ) . ',' . $points[0][1];
                if ( 'is-now' === $class ) {
                    $svg .= '<path class="area ' . $class . '" d="' . $line . ' L' . $points[ count( $points ) - 1 ][0] . ',' . $base . ' L' . $points[0][0] . ',' . $base . ' Z"/>';
                }
                $svg .= '<path class="line ' . $class . '" d="' . $line . '"/>';
            }
        }
        $every = max( 1, (int) ceil( $count / 6 ) );
        foreach ( $labels as $i => $day ) {
            if ( 0 !== $i % $every ) {
                continue;
            }
            $svg .= '<text x="' . round( $x( $i ), 1 ) . '" y="' . ( $h - 6 ) . '" text-anchor="middle">' . esc_html( wp_date( 'M j', strtotime( $day . ' 12:00:00' ) ) ) . '</text>';
        }
        return $svg . '</svg>';
    }
}

/* ------------------------------------------------------------------ page */

if ( ! function_exists( 'nafcorp_app_render_analytics' ) ) {
    function nafcorp_app_render_analytics() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display filters only.
        $req     = nafcorp_get_fields( array( 'range' => 'key', 'from' => 'text', 'to' => 'text', 'bot' => 'text', 'channel' => 'key' ) );
        $p       = nafcorp_an_period_from_request( $req );
        $bot_id  = nafcorp_an_bot_from_request( $req );
        $channel = nafcorp_an_channel_from_request( $req );
        $bot     = nafcorp_an_scope( $bot_id, $channel );
        $drill = isset( $_GET['drill'] ) ? sanitize_key( wp_unslash( $_GET['drill'] ) ) : '';
        $dv    = isset( $_GET['dv'] ) ? sanitize_text_field( wp_unslash( $_GET['dv'] ) ) : '';
        // phpcs:enable
        $d       = nafcorp_an_data( $p, $bot );
        $now     = $d['now'];
        $prev    = $d['prev'];
        $metrics = nafcorp_an_metrics();
        $args    = nafcorp_an_args( $p, $bot );
        $names   = nafcorp_an_bot_names();
        $label   = $p['label'];
        $empty   = 0 === $now['chats'] && 0 === $now['messages'] && 0 === $now['leads'];

        nafcorp_app_open_page( NAFCORP_AN_SLUG );
        ?>
        <section class="nafcorp-ui-card nafcorp-an-head">
            <div class="nafcorp-an-title">
                <p class="nafcorp-ui-muted">
                    <?php
                    $compare = $p['same_time']
                        ? __( 'compared with the same time in the period before', 'plug-chatbot' )
                        /* translators: %s: number of days. */
                        : sprintf( _n( 'compared with the %s day before', 'compared with the %s days before', $p['days'], 'plug-chatbot' ), number_format_i18n( $p['days'] ) );
                    /* translators: 1: first day, 2: last day, 3: time zone, 4: comparison text. */
                    echo esc_html( sprintf( __( '%1$s to %2$s · %3$s time · %4$s', 'plug-chatbot' ), wp_date( get_option( 'date_format' ), strtotime( $p['from'] . ' 12:00:00' ) ), wp_date( get_option( 'date_format' ), strtotime( $p['to'] . ' 12:00:00' ) ), nafcorp_dash_tz_label(), $compare ) );
                    ?>
                </p>
            </div>
            <div class="nafcorp-an-tools">
                <nav class="nafcorp-ui-segment" aria-label="<?php esc_attr_e( 'Period', 'plug-chatbot' ); ?>">
                    <?php
                    $short = array(
                        'today'     => __( 'Today', 'plug-chatbot' ),
                        'yesterday' => __( 'Yesterday', 'plug-chatbot' ),
                        '7'         => __( '7 days', 'plug-chatbot' ),
                        '30'        => __( '30 days', 'plug-chatbot' ),
                        '90'        => __( '90 days', 'plug-chatbot' ),
                        '180'       => __( '180 days', 'plug-chatbot' ),
                        '365'       => __( '1 year', 'plug-chatbot' ),
                    );
                    foreach ( $short as $key => $name ) :
                        $on   = (string) $key === (string) $p['range'];
                        $link = array_merge( array( 'range' => $key ), array_diff_key( nafcorp_an_args( $p, $bot ), array_flip( array( 'range', 'from', 'to' ) ) ) );
                        ?>
                        <a href="<?php echo esc_url( nafcorp_app_url( NAFCORP_AN_SLUG, $link ) ); ?>"<?php echo $on ? ' class="is-on" aria-current="page"' : ''; ?>><?php echo esc_html( $name ); ?></a>
                    <?php endforeach; ?>
                </nav>
                <details class="nafcorp-ui-custom-range"<?php echo 'custom' === $p['range'] ? ' open' : ''; ?>>
                    <summary class="nafcorp-ui-btn<?php echo 'custom' === $p['range'] ? ' is-on' : ''; ?>"><?php echo wp_kses( nafcorp_app_icon( 'calendar', 15 ), nafcorp_kses_ui_allowed() ); ?><?php esc_html_e( 'Custom dates', 'plug-chatbot' ); ?></summary>
                    <form method="get" class="nafcorp-ui-custom" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                        <input type="hidden" name="page" value="<?php echo esc_attr( NAFCORP_AN_SLUG ); ?>">
                        <input type="hidden" name="range" value="custom">
                        <?php foreach ( array_diff_key( nafcorp_an_args( $p, $bot ), array_flip( array( 'range', 'from', 'to' ) ) ) as $k => $v ) : ?>
                            <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                        <?php endforeach; ?>
                        <label for="nafcorp-an-from"><?php esc_html_e( 'From', 'plug-chatbot' ); ?></label>
                        <input type="date" id="nafcorp-an-from" name="from" value="<?php echo esc_attr( $p['from'] ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
                        <label for="nafcorp-an-to"><?php esc_html_e( 'To', 'plug-chatbot' ); ?></label>
                        <input type="date" id="nafcorp-an-to" name="to" value="<?php echo esc_attr( $p['to'] ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
                        <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></button>
                    </form>
                </details>
                <form method="get" class="nafcorp-an-bot" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                    <input type="hidden" name="page" value="<?php echo esc_attr( NAFCORP_AN_SLUG ); ?>">
                    <?php foreach ( nafcorp_an_args( $p, nafcorp_an_scope( '', $channel ) ) as $k => $v ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                    <?php endforeach; ?>
                    <label class="screen-reader-text" for="nafcorp-an-bot"><?php esc_html_e( 'Chatbot', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-an-bot" name="bot" data-nafcorp-autosubmit>
                        <option value=""><?php esc_html_e( 'All chatbots', 'plug-chatbot' ); ?></option>
                        <?php foreach ( $names as $id => $name ) : ?>
                            <option value="<?php echo esc_attr( $id ); ?>"<?php selected( $bot_id, $id ); ?>><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                        <option value="-"<?php selected( $bot_id, '-' ); ?>><?php esc_html_e( 'Not recorded (older chats)', 'plug-chatbot' ); ?></option>
                    </select>
                    <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></button></noscript>
                </form>
                <form method="get" class="nafcorp-an-bot nafcorp-an-channel" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                    <input type="hidden" name="page" value="<?php echo esc_attr( NAFCORP_AN_SLUG ); ?>">
                    <?php foreach ( nafcorp_an_args( $p, $bot_id ) as $k => $v ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                    <?php endforeach; ?>
                    <label class="screen-reader-text" for="nafcorp-an-channel"><?php esc_html_e( 'Channel', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-an-channel" name="channel" data-nafcorp-autosubmit>
                        <option value=""><?php esc_html_e( 'All channels', 'plug-chatbot' ); ?></option>
                        <?php foreach ( nafcorp_report_channels() as $key => $name ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>"<?php selected( $channel, $key ); ?>><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Show', 'plug-chatbot' ); ?></button></noscript>
                </form>
                <form method="get" class="nafcorp-an-export" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="nafcorp_app_analytics_csv">
                    <?php wp_nonce_field( 'nafcorp_app_analytics_csv', '_wpnonce', false ); ?>
                    <?php foreach ( $args as $k => $v ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
                    <?php endforeach; ?>
                    <label class="screen-reader-text" for="nafcorp-an-dataset"><?php esc_html_e( 'What to export', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-an-dataset" name="dataset">
                        <?php foreach ( nafcorp_an_csv_datasets() as $key => $name ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="nafcorp-ui-btn"><?php echo wp_kses( nafcorp_app_icon( 'download', 15 ), nafcorp_kses_ui_allowed() ); ?><?php esc_html_e( 'Export CSV', 'plug-chatbot' ); ?></button>
                </form>
            </div>
        </section>

        <?php if ( in_array( 'range_limited', $p['notes'], true ) ) : ?>
            <div class="nafcorp-ui-info"><?php echo wp_kses( nafcorp_app_icon( 'alertCircle', 15 ), nafcorp_kses_ui_allowed() ); ?><span><?php esc_html_e( 'Analytics shows up to two years at a time, so the start date was moved.', 'plug-chatbot' ); ?></span></div>
        <?php endif; ?>
        <?php if ( '' !== $bot_id ) : ?>
            <div class="nafcorp-ui-info"><?php echo wp_kses( nafcorp_app_icon( 'alertCircle', 15 ), nafcorp_kses_ui_allowed() ); ?><span><?php esc_html_e( 'Showing one chatbot. Chat button views and opens are counted for the whole site, so the funnel shows only with All chatbots.', 'plug-chatbot' ); ?></span></div>
        <?php elseif ( '' !== $channel ) : ?>
            <div class="nafcorp-ui-info"><?php echo wp_kses( nafcorp_app_icon( 'alertCircle', 15 ), nafcorp_kses_ui_allowed() ); ?><span><?php esc_html_e( 'Showing one channel. Chat button views and opens are counted for the website only, so the funnel shows only with All channels.', 'plug-chatbot' ); ?></span></div>
        <?php endif; ?>

        <?php
        if ( '' !== $drill && in_array( $drill, nafcorp_an_drill_kinds(), true ) ) {
            nafcorp_an_render_drill( $p, $bot, $drill, $dv, $names );
        }
        ?>

        <?php if ( $empty ) : ?>
            <section class="nafcorp-ui-card">
                <div class="nafcorp-ui-empty">
                    <strong><?php esc_html_e( 'No chatbot activity in this period', 'plug-chatbot' ); ?></strong>
                    <?php esc_html_e( 'Figures show here once visitors start chatting. Pick a longer period, or check your chatbot is set up.', 'plug-chatbot' ); ?>
                    <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-settings' ) ); ?>"><?php esc_html_e( 'Open the AI Builder', 'plug-chatbot' ); ?></a>
                </div>
            </section>
            <?php
            nafcorp_app_close_page();
            return;
        endif;
        ?>

        <div class="nafcorp-ui-stats nafcorp-an-kpis">
            <?php
            $icons = array(
                'chats'         => array( 'messageCircle', 'is-total' ),
                'visitors'      => array( 'users', 'is-new' ),
                'messages'      => array( 'send', 'is-new' ),
                'leads'         => array( 'userPlus', 'is-qualified' ),
                'lead_rate'     => array( 'trendingUp', 'is-qualified' ),
                'resolved_rate' => array( 'checkCircle', 'is-success' ),
                'helpful_rate'  => array( 'thumbsUp', 'is-warning' ),
                'handoffs'      => array( 'contact', 'is-total' ),
                'reply_seconds' => array( 'clock', 'is-new' ),
                'time_saved'    => array( 'zap', 'is-success' ),
            );
            $links = array(
                'chats'         => nafcorp_an_drill_url( $p, $bot, 'all' ),
                'resolved_rate' => nafcorp_an_drill_url( $p, $bot, 'resolved' ),
                'handoffs'      => nafcorp_an_drill_url( $p, $bot, 'team' ),
            );
            foreach ( $metrics as $key => $m ) {
                $value = $now[ $key ];
                $note  = nafcorp_an_delta( $value, $prev[ $key ], $m[1], $m[2] );
                if ( 'resolved_rate' === $key ) {
                    /* translators: 1: chats resolved, 2: chats with a question. */
                    $note .= '<span class="nafcorp-ui-note">' . esc_html( sprintf( __( '%1$s of %2$s chats', 'plug-chatbot' ), nafcorp_app_number( $now['resolved'] ), nafcorp_app_number( $now['asked'] ) ) ) . '</span>';
                } elseif ( 'helpful_rate' === $key ) {
                    $rated = $now['up'] + $now['down'];
                    /* translators: %s: rated answers. */
                    $note .= '<span class="nafcorp-ui-note">' . esc_html( 0 === $rated ? __( 'No answers marked yet', 'plug-chatbot' ) : sprintf( _n( 'From %s marked answer', 'From %s marked answers', $rated, 'plug-chatbot' ), nafcorp_app_number( $rated ) ) ) . '</span>';
                } elseif ( 'reply_seconds' === $key ) {
                    /* translators: 1: chats replied to, 2: chats still waiting. */
                    $note .= '<span class="nafcorp-ui-note">' . esc_html( sprintf( __( '%1$s replied · %2$s waiting', 'plug-chatbot' ), nafcorp_app_number( $now['reply_chats'] ), nafcorp_app_number( $now['awaiting'] ) ) ) . '</span>';
                } elseif ( 'time_saved' === $key ) {
                    /* translators: %s: minutes per chat. */
                    $note .= '<span class="nafcorp-ui-note">' . esc_html( sprintf( __( '%s min per chat', 'plug-chatbot' ), number_format_i18n( $d['minutes'] ) ) ) . '</span>';
                }
                $note .= '<span class="nafcorp-an-explain">' . esc_html( $m[3] ) . '</span>';
                $shown = esc_html( nafcorp_an_format( $value, $m[1] ) );
                if ( isset( $links[ $key ] ) && null !== $value && (int) $value > 0 ) {
                    $shown = '<a href="' . esc_url( $links[ $key ] ) . '">' . $shown . '</a>';
                }
                nafcorp_app_stat_card( $icons[ $key ][0], $icons[ $key ][1], $m[0], $shown, $note );
            }
            ?>
        </div>

        <div class="nafcorp-an-insights">
            <?php
            $tone_names = array(
                'good'        => __( 'Working well', 'plug-chatbot' ),
                'attention'   => __( 'Needs attention', 'plug-chatbot' ),
                'observation' => __( 'Observation', 'plug-chatbot' ),
            );
            foreach ( $d['insights'] as $insight ) :
                ?>
                <section class="nafcorp-ui-card nafcorp-an-insight is-<?php echo esc_attr( $insight['tone'] ); ?>">
                    <p class="nafcorp-ui-eyebrow"><?php echo esc_html( $tone_names[ $insight['tone'] ] ); ?></p>
                    <h3><?php echo esc_html( $insight['title'] ); ?></h3>
                    <p><?php echo esc_html( $insight['text'] ); ?></p>
                </section>
            <?php endforeach; ?>
            <?php
            $new_visitors_delta = 0 === (int) $prev['new_visitors'] && (int) $now['new_visitors'] > 0
                ? '<span class="nafcorp-ui-delta is-up">' . esc_html__( 'New', 'plug-chatbot' ) . '</span>'
                : nafcorp_an_delta( $now['new_visitors'], $prev['new_visitors'], 'number', 'up' );
            ?>
            <section class="nafcorp-ui-card nafcorp-an-new-customers">
                <?php
                nafcorp_app_card_head(
                    'userPlus',
                    __( 'New customers', 'plug-chatbot' ),
                    /* translators: %s: selected date range. */
                    sprintf( __( 'First-time chatbot visitors · %s', 'plug-chatbot' ), $label ),
                    nafcorp_an_drill_url( $p, $bot, 'new_visitors' ),
                    __( 'View chats', 'plug-chatbot' ),
                    'blue'
                );
                ?>
                <div class="nafcorp-an-new-customers-total">
                    <strong class="nafcorp-an-new-customers-value"><?php echo esc_html( nafcorp_app_number( $now['new_visitors'] ) ); ?></strong>
                    <?php echo wp_kses( $new_visitors_delta, nafcorp_kses_ui_allowed() ); ?>
                </div>
            </section>
        </div>

        <div class="nafcorp-ui-row<?php echo $d['funnel'] || $d['funnel_app'] ? '' : ' nafcorp-an-full'; ?>">
            <section class="nafcorp-ui-card nafcorp-an-trend-card">
                <?php
                $step_text = 1 === (int) $p['step'] ? __( 'by day', 'plug-chatbot' ) : __( 'by week', 'plug-chatbot' );
                nafcorp_app_card_head( 'trendingUp', __( 'Trend', 'plug-chatbot' ), $label . ' · ' . $step_text, '', '', 'blue' );
                $trend = array(
                    'chats'    => __( 'Conversations', 'plug-chatbot' ),
                    'visitors' => __( 'Unique visitors', 'plug-chatbot' ),
                    'messages' => __( 'Messages', 'plug-chatbot' ),
                    'leads'    => __( 'Leads', 'plug-chatbot' ),
                    'handoffs' => __( 'Handoffs', 'plug-chatbot' ),
                );
                ?>
                <div class="nafcorp-an-pills" role="tablist" aria-label="<?php esc_attr_e( 'Chart', 'plug-chatbot' ); ?>" data-nafcorp-tabs="trend">
                    <?php $first = true; ?>
                    <?php foreach ( $trend as $key => $name ) : ?>
                        <button type="button" role="tab" class="nafcorp-ui-pill<?php echo $first ? ' is-on' : ''; ?>" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" aria-controls="nafcorp-an-trend-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $name ); ?></button>
                        <?php $first = false; ?>
                    <?php endforeach; ?>
                </div>
                <?php $first = true; ?>
                <?php foreach ( $trend as $key => $name ) : ?>
                    <div class="nafcorp-an-panel" role="tabpanel" id="nafcorp-an-trend-<?php echo esc_attr( $key ); ?>"<?php echo $first ? '' : ' data-nafcorp-hide'; ?>>
                        <p class="nafcorp-an-panel-title"><?php echo esc_html( $name ); ?></p>
                        <div class="nafcorp-an-chart" tabindex="0" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: metric name. */ __( '%s chart. Use the left and right arrow keys to read each point.', 'plug-chatbot' ), $name ) ); ?>" data-points="<?php echo esc_attr( wp_json_encode( nafcorp_an_chart_points( $d['series'][ $key ], $d['series_prev'][ $key ], $p ) ) ); ?>">
                            <?php echo wp_kses( nafcorp_an_trend_chart( $d['series'][ $key ], $d['series_prev'][ $key ], $d['labels'], $name ), nafcorp_kses_ui_allowed() ); ?>
                        </div>
                    </div>
                    <?php $first = false; ?>
                <?php endforeach; ?>
                <div class="nafcorp-an-legend">
                    <span class="is-now"><?php esc_html_e( 'This period', 'plug-chatbot' ); ?></span>
                    <span class="is-before"><?php esc_html_e( 'Period before', 'plug-chatbot' ); ?></span>
                </div>
            </section>
            <?php if ( $d['funnel'] || $d['funnel_app'] ) : ?>
                <section class="nafcorp-ui-card">
                    <?php nafcorp_app_card_head( 'filter', __( 'Conversion funnel', 'plug-chatbot' ), $label . ' · ' . __( 'website visitors · % of the step before', 'plug-chatbot' ), '', '', 'amber' ); ?>
                    <?php nafcorp_app_funnel( $d['funnel'], $d['funnel_app'] ? nafcorp_web_funnel_note() : __( 'Nothing recorded in this period.', 'plug-chatbot' ) ); ?>
                </section>
            <?php endif; ?>
        </div>

        <div class="nafcorp-ui-row is-even">
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'sparkles', __( 'By chatbot', 'plug-chatbot' ), $label, '', '', 'violet' ); ?>
                <?php if ( ! $d['bots'] ) : ?>
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'No chats in this period.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <div class="nafcorp-ui-table-scroll">
                        <table class="nafcorp-ui-table">
                            <thead><tr><th scope="col"><?php esc_html_e( 'Chatbot', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Chats', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Leads', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Resolved by AI', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Handoffs', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $d['bots'] as $row ) : ?>
                                    <tr>
                                        <td><a href="<?php echo esc_url( nafcorp_an_drill_url( $p, nafcorp_an_scope( '', $channel ), 'bot', '-' === $row['bot'] ? '' : $row['bot'] ) ); ?>"><?php echo esc_html( $row['name'] ); ?></a></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['chats'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['leads'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_an_format( $row['resolved_rate'], 'percent' ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['handoffs'] ) ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="nafcorp-ui-muted"><?php echo esc_html( '' !== $channel ? __( 'For all chatbots on the chosen channel. Chats from before this update show as “Not recorded”.', 'plug-chatbot' ) : __( 'Always for all chatbots. Chats from before this update show as “Not recorded”.', 'plug-chatbot' ) ); ?></p>
                <?php endif; ?>
            </section>
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'link', __( 'By page', 'plug-chatbot' ), __( 'Where chats started', 'plug-chatbot' ) . ' · ' . $label, '', '', 'teal' ); ?>
                <?php if ( ! $d['pages'] ) : ?>
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'No pages recorded in this period.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <div class="nafcorp-ui-table-scroll">
                        <table class="nafcorp-ui-table">
                            <thead><tr><th scope="col"><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Chats', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Leads', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Lead rate', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $d['pages'] as $row ) : ?>
                                    <tr>
                                        <td class="nafcorp-an-page"><a href="<?php echo esc_url( nafcorp_an_drill_url( $p, $bot, 'page', $row['page'] ) ); ?>" title="<?php echo esc_attr( $row['page'] ); ?>"><?php echo esc_html( nafcorp_an_short_page( $row['page'] ) ); ?></a></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['chats'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['leads'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_an_format( $row['lead_rate'], 'percent' ) ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <?php nafcorp_an_render_channels( $p, $bot, $d, $label ); ?>

        <div class="nafcorp-ui-row is-even nafcorp-an-questions-team-row">
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'search', __( 'What visitors ask', 'plug-chatbot' ), $label, '', '', 'pink' ); ?>
                <?php
                $tabs = array(
                    'top'        => array( __( 'Top questions', 'plug-chatbot' ), $d['questions'], 'question', __( 'No questions in this period.', 'plug-chatbot' ) ),
                    'unanswered' => array( __( 'Not answered', 'plug-chatbot' ), $d['unanswered'], 'unanswered', __( 'The AI answered every question.', 'plug-chatbot' ) ),
                    'reasons'    => array( __( 'Handoff reasons', 'plug-chatbot' ), $d['reasons'], 'reason', __( 'No chats were passed to your team.', 'plug-chatbot' ) ),
                );
                ?>
                <div class="nafcorp-an-pills" role="tablist" aria-label="<?php esc_attr_e( 'What visitors ask', 'plug-chatbot' ); ?>" data-nafcorp-tabs="ask">
                    <?php $first = true; ?>
                    <?php foreach ( $tabs as $key => $tab ) : ?>
                        <button type="button" role="tab" class="nafcorp-ui-pill<?php echo $first ? ' is-on' : ''; ?>" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" aria-controls="nafcorp-an-ask-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $tab[0] ); ?></button>
                        <?php $first = false; ?>
                    <?php endforeach; ?>
                </div>
                <?php $first = true; ?>
                <?php foreach ( $tabs as $key => $tab ) : ?>
                    <div class="nafcorp-an-panel" role="tabpanel" id="nafcorp-an-ask-<?php echo esc_attr( $key ); ?>"<?php echo $first ? '' : ' data-nafcorp-hide'; ?>>
                        <p class="nafcorp-an-panel-title"><?php echo esc_html( $tab[0] ); ?></p>
                        <?php if ( ! $tab[1] ) : ?>
                            <div class="nafcorp-ui-empty"><?php echo esc_html( $tab[3] ); ?></div>
                        <?php else : ?>
                            <ol class="nafcorp-ui-questions is-ranked">
                                <?php foreach ( array_values( $tab[1] ) as $i => $item ) : ?>
                                    <?php
                                    $text  = 'reason' === $tab[2] ? $item['label'] : $item['question'];
                                    $value = 'reason' === $tab[2] ? $item['reason'] : $item['question'];
                                    ?>
                                    <li><span class="nafcorp-ui-rank"><?php echo esc_html( number_format_i18n( $i + 1 ) ); ?></span><a href="<?php echo esc_url( nafcorp_an_drill_url( $p, $bot, $tab[2], $value ) ); ?>"><?php echo esc_html( $text ); ?></a><span class="nafcorp-ui-count"><?php echo esc_html( nafcorp_app_number( $item['total'] ) ); ?></span></li>
                                <?php endforeach; ?>
                            </ol>
                            <?php if ( 'unanswered' === $key ) : ?>
                                <p><a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-improve' ) ); ?>"><?php esc_html_e( 'Write the missing answers in Improve answers', 'plug-chatbot' ); ?> &rarr;</a></p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php $first = false; ?>
                <?php endforeach; ?>
            </section>
            <section class="nafcorp-ui-card">
                <?php nafcorp_app_card_head( 'users', __( 'Team performance', 'plug-chatbot' ), $label, '', '', 'blue' ); ?>
                <?php if ( ! $d['agents'] ) : ?>
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'Your team did not handle any chats in this period.', 'plug-chatbot' ); ?></div>
                <?php else : ?>
                    <div class="nafcorp-ui-table-scroll">
                        <table class="nafcorp-ui-table">
                            <thead><tr><th scope="col"><?php esc_html_e( 'Team member', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Assigned', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'First reply', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Replies', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Closed', 'plug-chatbot' ); ?></th><th scope="col" class="num"><?php esc_html_e( 'Open now', 'plug-chatbot' ); ?></th></tr></thead>
                            <tbody>
                                <?php foreach ( $d['agents'] as $row ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( $row['name'] ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['assigned'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_an_format( $row['reply_seconds'], 'duration' ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['replies'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['closed'] ) ); ?></td>
                                        <td class="num"><?php echo esc_html( nafcorp_app_number( $row['open'] ) ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <?php nafcorp_an_render_csat( $d['csat'], $d['csat_prev'], $label ); ?>

        <?php if ( $d['tags'] ) : ?>
            <section class="nafcorp-ui-card nafcorp-ui-gap">
                <?php nafcorp_app_card_head( 'tag', __( 'Tags', 'plug-chatbot' ), __( 'Tags your team added to chats', 'plug-chatbot' ) . ' · ' . $label, '', '', 'amber' ); ?>
                <ul class="nafcorp-ui-bars">
                    <?php
                    $tag_top = max( 1, (int) $d['tags'][0]['total'] );
                    foreach ( $d['tags'] as $tag ) {
                        nafcorp_dash_bar( $tag['name'], nafcorp_app_number( $tag['total'] ), (int) $tag['total'] / $tag_top * 100 );
                    }
                    ?>
                </ul>
            </section>
        <?php endif; ?>
        <?php
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_an_render_channels' ) ) {
    /**
     * "By channel" table for the period, and the messages on WhatsApp,
     * Messenger and Instagram in the last 7 days.
     *
     * @param array  $p     Period.
     * @param string $bot   Scope.
     * @param array  $d     From nafcorp_an_data().
     * @param string $label Period label.
     */
    function nafcorp_an_render_channels( $p, $bot, $d, $label ) {
        $template = nafcorp_an_scope_parts( $bot )[0];
        $health   = array_filter(
            (array) $d['health'],
            static function ( $h, $key ) {
                return $h['in'] + $h['out'] > 0 || ( function_exists( 'nafcorp_meta_connected' ) && nafcorp_meta_connected( $key ) );
            },
            ARRAY_FILTER_USE_BOTH
        );
        ?>
        <section class="nafcorp-ui-card nafcorp-an-channels">
            <?php nafcorp_app_card_head( 'messageCircle', __( 'By channel', 'plug-chatbot' ), $label, '', '', 'teal' ); ?>
            <?php if ( ! $d['channels'] ) : ?>
                <div class="nafcorp-ui-empty"><?php esc_html_e( 'No chats in this period.', 'plug-chatbot' ); ?></div>
            <?php else : ?>
                <div class="nafcorp-ui-table-scroll">
                    <table class="nafcorp-ui-table">
                        <thead><tr>
                            <th scope="col"><?php esc_html_e( 'Channel', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Chats', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Leads', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Resolved by AI', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Handoffs', 'plug-chatbot' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Ratings', 'plug-chatbot' ); ?></th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ( $d['channels'] as $row ) : ?>
                                <tr>
                                    <td><a href="<?php echo esc_url( nafcorp_an_drill_url( $p, $template, 'channel', $row['channel'] ) ); ?>"><span class="nafcorp-ch-chip is-<?php echo esc_attr( $row['channel'] ); ?>"><?php echo esc_html( $row['name'] ); ?></span></a></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $row['chats'] ) ); ?></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $row['leads'] ) ); ?></td>
                                    <td class="num"><?php echo esc_html( nafcorp_an_format( $row['resolved_rate'], 'percent' ) ); ?></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $row['handoffs'] ) ); ?></td>
                                    <td class="nafcorp-an-ch-rating">
                                        <?php if ( $row['rated'] > 0 ) : ?>
                                            <?php
                                            /* translators: 1: share rated Good, 2: number of ratings. */
                                            echo esc_html( sprintf( __( '%1$s Good of %2$s', 'plug-chatbot' ), nafcorp_an_format( $row['good_rate'], 'percent' ), nafcorp_app_number( $row['rated'] ) ) );
                                            ?>
                                            <span class="nafcorp-an-ch-bar" aria-hidden="true">
                                                <i class="is-good" style="width:<?php echo esc_attr( (string) round( 100 * $row['good'] / $row['rated'] ) ); ?>%"></i><i class="is-okay" style="width:<?php echo esc_attr( (string) round( 100 * $row['okay'] / $row['rated'] ) ); ?>%"></i><i class="is-bad" style="width:<?php echo esc_attr( (string) round( 100 * $row['bad'] / $row['rated'] ) ); ?>%"></i>
                                            </span>
                                        <?php else : ?>
                                            <span class="nafcorp-ui-muted"><?php esc_html_e( 'No ratings', 'plug-chatbot' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ( $health ) : ?>
                <h3 class="nafcorp-an-sub"><?php esc_html_e( 'Messages on apps · last 7 days', 'plug-chatbot' ); ?></h3>
                <div class="nafcorp-ui-table-scroll">
                    <table class="nafcorp-ui-table">
                        <thead><tr>
                            <th scope="col"><?php esc_html_e( 'App', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Received', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Replies sent', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Delivered', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Read', 'plug-chatbot' ); ?></th>
                            <th scope="col" class="num"><?php esc_html_e( 'Not delivered', 'plug-chatbot' ); ?></th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ( $health as $key => $h ) : ?>
                                <tr>
                                    <td><span class="nafcorp-ch-chip is-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( nafcorp_channel_label( $key ) ); ?></span></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $h['in'] ) ); ?></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $h['out'] ) ); ?></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $h['delivered'] ) ); ?></td>
                                    <td class="num"><?php echo esc_html( nafcorp_app_number( $h['read'] ) ); ?></td>
                                    <td class="num<?php echo $h['failed'] > 0 ? ' is-bad' : ''; ?>"><?php echo esc_html( nafcorp_app_number( $h['failed'] ) ); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="nafcorp-ui-muted">
                    <?php esc_html_e( 'Delivered and Read come from WhatsApp, Messenger and Instagram. Read shows only when the customer allows read receipts.', 'plug-chatbot' ); ?>
                    <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-integrations' ) ); ?>"><?php esc_html_e( 'Open Integrations', 'plug-chatbot' ); ?></a>
                </p>
            <?php endif; ?>
        </section>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_an_render_csat' ) ) {
    function nafcorp_an_render_csat( $csat, $before, $label ) {
        $labels  = nafcorp_csat_score_labels();
        $reasons = nafcorp_csat_reasons();
        ?>
        <section class="nafcorp-ui-card nafcorp-ui-gap nafcorp-dash-csat">
            <?php nafcorp_app_card_head( 'thumbsUp', __( 'Visitor ratings', 'plug-chatbot' ), $label, $csat['scores']['bad'] > 0 ? nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'view' => 'unhappy' ) ) : '', __( 'See unhappy chats', 'plug-chatbot' ), 'amber' ); ?>
            <?php if ( 0 === $csat['total'] ) : ?>
                <div class="nafcorp-ui-empty"><?php esc_html_e( 'No chats rated in this period.', 'plug-chatbot' ); ?></div>
            <?php else : ?>
                <div class="nafcorp-ui-columns is-three">
                    <div class="nafcorp-dash-csat-score">
                        <?php echo wp_kses( nafcorp_dash_ring( (int) $csat['good_rate'], '#15803d', 72 ), nafcorp_kses_ui_allowed() ); ?>
                        <span>
                            <strong><?php echo esc_html( (int) $csat['good_rate'] . '%' ); ?></strong>
                            <?php
                            /* translators: %s: number of rated chats. */
                            echo esc_html( sprintf( _n( 'rated Good, from %s chat', 'rated Good, from %s chats', $csat['total'], 'plug-chatbot' ), nafcorp_app_number( $csat['total'] ) ) );
                            ?>
                            <?php echo wp_kses( nafcorp_an_delta( $csat['good_rate'], $before['good_rate'], 'percent', 'up' ), nafcorp_kses_ui_allowed() ); ?>
                        </span>
                    </div>
                    <div>
                        <span class="nafcorp-ui-muted"><?php esc_html_e( 'Good, by who answered', 'plug-chatbot' ); ?></span>
                        <ul class="nafcorp-ui-bars">
                            <?php
                            foreach ( array( 'ai' => __( 'AI chats', 'plug-chatbot' ), 'team' => __( 'Team chats', 'plug-chatbot' ) ) as $k => $name ) {
                                $rate = nafcorp_an_rate( $csat['by'][ $k ]['good'], $csat['by'][ $k ]['total'] );
                                nafcorp_dash_bar( $name, nafcorp_an_format( $rate, 'percent' ) . ' · ' . nafcorp_app_number( $csat['by'][ $k ]['total'] ), (int) $rate, 'is-csat-good' );
                            }
                            foreach ( $csat['by_agent'] as $agent ) {
                                $rate = nafcorp_an_rate( $agent['good'], $agent['total'] );
                                nafcorp_dash_bar( $agent['name'], nafcorp_an_format( $rate, 'percent' ) . ' · ' . nafcorp_app_number( $agent['total'] ), (int) $rate, 'is-csat-okay' );
                            }
                            ?>
                        </ul>
                        <span class="nafcorp-ui-muted"><?php esc_html_e( 'Ratings', 'plug-chatbot' ); ?></span>
                        <ul class="nafcorp-ui-bars">
                            <?php
                            foreach ( array( 'good', 'okay', 'bad' ) as $key ) {
                                $share = (int) round( 100 * $csat['scores'][ $key ] / $csat['total'] );
                                nafcorp_dash_bar( $labels[ $key ], nafcorp_app_number( $csat['scores'][ $key ] ) . ' · ' . $share . '%', $share, 'is-csat-' . $key );
                            }
                            ?>
                        </ul>
                    </div>
                    <div>
                        <span class="nafcorp-ui-muted"><?php esc_html_e( 'Why chats were rated Bad', 'plug-chatbot' ); ?></span>
                        <?php if ( ! $csat['reasons'] ) : ?>
                            <p class="nafcorp-ui-muted"><?php esc_html_e( 'No reasons given.', 'plug-chatbot' ); ?></p>
                        <?php else : ?>
                            <ul class="nafcorp-ui-bars">
                                <?php
                                $reason_total = array_sum( $csat['reasons'] );
                                foreach ( $csat['reasons'] as $key => $count ) {
                                    $share = (int) round( 100 * $count / $reason_total );
                                    nafcorp_dash_bar( $reasons[ $key ] ?? $key, nafcorp_app_number( $count ) . ' · ' . $share . '%', $share, 'is-csat-bad' );
                                }
                                ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_an_render_drill' ) ) {
    /**
     * The newest chats behind the number that was clicked.
     */
    function nafcorp_an_render_drill( $p, $bot, $kind, $value, $names ) {
        $rows    = nafcorp_an_drill( $p, $bot, $kind, $value );
        $reasons = nafcorp_an_reason_labels();
        $titles  = array(
            'all'          => __( 'All chats', 'plug-chatbot' ),
            'new_visitors' => __( 'First-time chats', 'plug-chatbot' ),
            'resolved'     => __( 'Chats resolved by the AI', 'plug-chatbot' ),
            'team'         => __( 'Chats passed to your team', 'plug-chatbot' ),
            'page'         => __( 'Chats that started on this page', 'plug-chatbot' ),
            'question'     => __( 'Chats that started with this question', 'plug-chatbot' ),
            'unanswered'   => __( 'Chats with this unanswered question', 'plug-chatbot' ),
            'reason'       => __( 'Chats passed to your team for this reason', 'plug-chatbot' ),
            'bot'          => __( 'Chats with this chatbot', 'plug-chatbot' ),
            'channel'      => __( 'Chats on this channel', 'plug-chatbot' ),
        );
        $detail = '';
        if ( 'reason' === $kind ) {
            $detail = $reasons[ $value ] ?? $value;
        } elseif ( 'bot' === $kind ) {
            $detail = nafcorp_an_bot_name( $value, $names );
        } elseif ( 'channel' === $kind ) {
            $detail = nafcorp_report_channels()[ $value ] ?? '';
        } elseif ( '' !== $value ) {
            $detail = 'page' === $kind ? nafcorp_an_short_page( $value ) : '“' . $value . '”';
        }
        ?>
        <section class="nafcorp-ui-card nafcorp-ui-gap nafcorp-an-drill" id="nafcorp-an-drill" tabindex="-1">
            <div class="nafcorp-ui-card-head">
                <div>
                    <h2><?php echo esc_html( $titles[ $kind ] ); ?></h2>
                    <p><?php echo esc_html( trim( $detail . ' · ' . $p['label'], ' ·' ) ); ?></p>
                </div>
                <a class="nafcorp-ui-card-link" href="<?php echo esc_url( nafcorp_app_url( NAFCORP_AN_SLUG, nafcorp_an_args( $p, $bot ) ) ); ?>"><?php esc_html_e( 'Close', 'plug-chatbot' ); ?></a>
            </div>
            <?php if ( ! $rows ) : ?>
                <div class="nafcorp-ui-empty">
                    <?php
                    if ( 'new_visitors' === $kind ) {
                        esc_html_e( 'No first-time chats found.', 'plug-chatbot' );
                    } else {
                        esc_html_e( 'No chats found.', 'plug-chatbot' );
                    }
                    ?>
                </div>
            <?php else : ?>
                <?php if ( count( $rows ) >= 50 ) : ?>
                    <p class="nafcorp-ui-muted"><?php esc_html_e( 'Showing the newest 50.', 'plug-chatbot' ); ?></p>
                <?php endif; ?>
                <div class="nafcorp-ui-table-scroll">
                    <table class="nafcorp-ui-table">
                        <thead><tr><th scope="col"><?php esc_html_e( 'Started', 'plug-chatbot' ); ?></th><th scope="col"><?php esc_html_e( 'First message', 'plug-chatbot' ); ?></th><th scope="col"><?php esc_html_e( 'Handled by', 'plug-chatbot' ); ?></th><th scope="col"><?php esc_html_e( 'Chatbot', 'plug-chatbot' ); ?></th><th scope="col"><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></th><th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Open', 'plug-chatbot' ); ?></span></th></tr></thead>
                        <tbody>
                            <?php foreach ( $rows as $row ) : ?>
                                <?php
                                $team = null !== $row['handoff_at'] || (int) $row['agent_message_count'] > 0;
                                $by   = $team
                                    ? __( 'Passed to your team', 'plug-chatbot' ) . ( '' !== $row['handoff_reason'] ? ' · ' . ( $reasons[ $row['handoff_reason'] ] ?? $row['handoff_reason'] ) : '' )
                                    : __( 'AI', 'plug-chatbot' );
                                ?>
                                <tr>
                                    <td class="nafcorp-ui-nowrap"><?php echo esc_html( nafcorp_app_when( $row['created_at'] ) ); ?></td>
                                    <td><?php echo esc_html( '' !== $row['first_question'] ? nafcorp_truncate_text( $row['first_question'], 90 ) : '—' ); ?></td>
                                    <td><?php echo esc_html( $by ); ?></td>
                                    <td><?php echo esc_html( nafcorp_an_bot_name( $row['template_id'], $names ) ); ?></td>
                                    <td class="nafcorp-an-page" title="<?php echo esc_attr( $row['source_url'] ); ?>"><?php echo esc_html( '' !== $row['source_url'] ? nafcorp_an_short_page( $row['source_url'] ) : '—' ); ?></td>
                                    <td><a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $row['id'] ) ) ); ?>"><?php esc_html_e( 'Open in inbox', 'plug-chatbot' ); ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }
}

/* ------------------------------------------------------------------ CSV */

if ( ! function_exists( 'nafcorp_an_csv_datasets' ) ) {
    function nafcorp_an_csv_datasets() {
        return array(
            'summary'  => __( 'Summary', 'plug-chatbot' ),
            'trend'    => __( 'Trend over time', 'plug-chatbot' ),
            'chatbots' => __( 'By chatbot', 'plug-chatbot' ),
            'channels' => __( 'By channel', 'plug-chatbot' ),
            'pages'    => __( 'By page', 'plug-chatbot' ),
            'team'     => __( 'Team performance', 'plug-chatbot' ),
            'all'      => __( 'Everything', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_an_csv_cell' ) ) {
    /**
     * One quoted CSV cell. Text that a spreadsheet could run as a formula
     * gets a leading apostrophe.
     */
    function nafcorp_an_csv_cell( $value ) {
        $value = null === $value ? '' : (string) $value;
        if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
            $value = "'" . $value;
        }
        return '"' . str_replace( '"', '""', $value ) . '"';
    }
}

if ( ! function_exists( 'nafcorp_an_csv_rows' ) ) {
    /**
     * Rows for one dataset. Never contact details or message text.
     *
     * @return array<int, array>
     */
    function nafcorp_an_csv_rows( $dataset, $p, $bot, $d ) {
        $rows = array();
        if ( 'summary' === $dataset || 'all' === $dataset ) {
            if ( 'all' === $dataset ) {
                $rows[] = array( __( 'Summary', 'plug-chatbot' ) );
            }
            $rows[] = array( __( 'Metric', 'plug-chatbot' ), __( 'Value', 'plug-chatbot' ), __( 'Previous period', 'plug-chatbot' ), __( 'Change', 'plug-chatbot' ), __( 'Unit', 'plug-chatbot' ) );
            foreach ( nafcorp_an_metrics() as $key => $m ) {
                $cur = $d['now'][ $key ];
                $was = $d['prev'][ $key ];
                if ( 'percent' === $m[1] ) {
                    $change = null === $cur || null === $was ? '' : ( (int) $cur - (int) $was ) . ' pts';
                } else {
                    $c      = nafcorp_an_change( $cur, $was );
                    $change = null === $c ? '' : $c . '%';
                }
                $unit   = 'duration' === $m[1] ? 'seconds' : $m[1];
                $rows[] = array( $m[0], null === $cur ? '' : (int) $cur, null === $was ? '' : (int) $was, $change, $unit );
            }
            $rows[] = array();
        }
        if ( 'trend' === $dataset || 'all' === $dataset ) {
            if ( 'all' === $dataset ) {
                /* translators: by day or by week. */
                $rows[] = array( 1 === (int) $p['step'] ? __( 'Trend by day', 'plug-chatbot' ) : __( 'Trend by week', 'plug-chatbot' ) );
            }
            $rows[] = array( __( 'Starting', 'plug-chatbot' ), __( 'Conversations', 'plug-chatbot' ), __( 'Conversations before', 'plug-chatbot' ), __( 'Unique visitors', 'plug-chatbot' ), __( 'Messages', 'plug-chatbot' ), __( 'Leads', 'plug-chatbot' ), __( 'Leads before', 'plug-chatbot' ), __( 'Handoffs', 'plug-chatbot' ) );
            foreach ( $d['labels'] as $i => $day ) {
                $rows[] = array( $day, $d['series']['chats'][ $i ], $d['series_prev']['chats'][ $i ], $d['series']['visitors'][ $i ], $d['series']['messages'][ $i ], $d['series']['leads'][ $i ], $d['series_prev']['leads'][ $i ], $d['series']['handoffs'][ $i ] );
            }
            $rows[] = array();
        }
        if ( 'chatbots' === $dataset || 'all' === $dataset ) {
            if ( 'all' === $dataset ) {
                $rows[] = array( __( 'By chatbot', 'plug-chatbot' ) );
            }
            $rows[] = array( __( 'Chatbot', 'plug-chatbot' ), __( 'Chats', 'plug-chatbot' ), __( 'Leads', 'plug-chatbot' ), __( 'Resolved by AI', 'plug-chatbot' ), __( 'Resolved by AI %', 'plug-chatbot' ), __( 'Handoffs', 'plug-chatbot' ), __( 'Lead rate %', 'plug-chatbot' ) );
            foreach ( $d['bots'] as $row ) {
                $rows[] = array( $row['name'], $row['chats'], $row['leads'], $row['resolved'], $row['resolved_rate'], $row['handoffs'], $row['lead_rate'] );
            }
            $rows[] = array();
        }
        if ( 'channels' === $dataset || 'all' === $dataset ) {
            if ( 'all' === $dataset ) {
                $rows[] = array( __( 'By channel', 'plug-chatbot' ) );
            }
            $rows[] = array( __( 'Channel', 'plug-chatbot' ), __( 'Chats', 'plug-chatbot' ), __( 'Leads', 'plug-chatbot' ), __( 'Lead rate %', 'plug-chatbot' ), __( 'Resolved by AI', 'plug-chatbot' ), __( 'Resolved by AI %', 'plug-chatbot' ), __( 'Handoffs', 'plug-chatbot' ), __( 'Rated Good', 'plug-chatbot' ), __( 'Rated Okay', 'plug-chatbot' ), __( 'Rated Bad', 'plug-chatbot' ), __( 'Good %', 'plug-chatbot' ) );
            foreach ( $d['channels'] as $row ) {
                $rows[] = array( $row['name'], $row['chats'], $row['leads'], $row['lead_rate'], $row['resolved'], $row['resolved_rate'], $row['handoffs'], $row['good'], $row['okay'], $row['bad'], $row['good_rate'] );
            }
            if ( ! empty( $d['health'] ) ) {
                $rows[] = array();
                $rows[] = array( __( 'Messages on apps, last 7 days', 'plug-chatbot' ) );
                $rows[] = array( __( 'Channel', 'plug-chatbot' ), __( 'Received', 'plug-chatbot' ), __( 'Replies sent', 'plug-chatbot' ), __( 'Delivered', 'plug-chatbot' ), __( 'Read', 'plug-chatbot' ), __( 'Not delivered', 'plug-chatbot' ) );
                foreach ( $d['health'] as $key => $h ) {
                    $rows[] = array( nafcorp_channel_label( $key ), $h['in'], $h['out'], $h['delivered'], $h['read'], $h['failed'] );
                }
            }
            $rows[] = array();
        }
        if ( 'pages' === $dataset || 'all' === $dataset ) {
            if ( 'all' === $dataset ) {
                $rows[] = array( __( 'By page', 'plug-chatbot' ) );
            }
            $rows[] = array( __( 'Page', 'plug-chatbot' ), __( 'Chats', 'plug-chatbot' ), __( 'Leads', 'plug-chatbot' ), __( 'Lead rate %', 'plug-chatbot' ) );
            foreach ( $d['pages'] as $row ) {
                $rows[] = array( $row['page'], $row['chats'], $row['leads'], $row['lead_rate'] );
            }
            $rows[] = array();
        }
        if ( 'team' === $dataset || 'all' === $dataset ) {
            if ( 'all' === $dataset ) {
                $rows[] = array( __( 'Team performance', 'plug-chatbot' ) );
            }
            $rows[] = array( __( 'Team member', 'plug-chatbot' ), __( 'Assigned', 'plug-chatbot' ), __( 'First reply (seconds)', 'plug-chatbot' ), __( 'Replies', 'plug-chatbot' ), __( 'Closed', 'plug-chatbot' ), __( 'Open now', 'plug-chatbot' ) );
            foreach ( $d['agents'] as $row ) {
                $rows[] = array( $row['name'], $row['assigned'], $row['reply_seconds'], $row['replies'], $row['closed'], $row['open'] );
            }
            $rows[] = array();
        }
        while ( $rows && array() === end( $rows ) ) {
            array_pop( $rows );
        }
        return $rows;
    }
}

if ( ! function_exists( 'nafcorp_an_csv_text' ) ) {
    /**
     * Rows as CSV text: UTF-8 with BOM, CRLF line ends, every cell quoted.
     */
    function nafcorp_an_csv_text( $rows ) {
        $lines = array();
        foreach ( $rows as $row ) {
            $lines[] = implode( ',', array_map( 'nafcorp_an_csv_cell', $row ) );
        }
        return "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";
    }
}

if ( ! function_exists( 'nafcorp_app_handle_analytics_csv' ) ) {
    function nafcorp_app_handle_analytics_csv() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), 403 );
        }
        check_admin_referer( 'nafcorp_app_analytics_csv' );
        $req     = nafcorp_get_fields( array( 'range' => 'key', 'from' => 'text', 'to' => 'text', 'bot' => 'text', 'channel' => 'key' ) );
        $p       = nafcorp_an_period_from_request( $req );
        $bot     = nafcorp_an_scope( nafcorp_an_bot_from_request( $req ), nafcorp_an_channel_from_request( $req ) );
        $dataset = isset( $_GET['dataset'] ) ? sanitize_key( wp_unslash( $_GET['dataset'] ) ) : 'summary';
        $dataset = array_key_exists( $dataset, nafcorp_an_csv_datasets() ) ? $dataset : 'summary';
        $rows    = nafcorp_an_csv_rows( $dataset, $p, $bot, nafcorp_an_data( $p, $bot ) );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="plug-chatbot-' . $dataset . '-' . $p['from'] . '_to_' . $p['to'] . '.csv"' );
        echo nafcorp_an_csv_text( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file, cells quoted.
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_analytics_csv', 'nafcorp_app_handle_analytics_csv' );

if ( ! function_exists( 'nafcorp_an_admin_assets' ) ) {
    function nafcorp_an_admin_assets() {
        // The Dashboard uses the same question tabs.
        if ( ! function_exists( 'nafcorp_app_current_page' ) || ! in_array( nafcorp_app_current_page(), array( NAFCORP_AN_SLUG, 'nafcorp-ai-intake-dashboard' ), true ) ) {
            return;
        }
        $file = dirname( __DIR__, 2 ) . '/assets/js/admin-analytics.js';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-analytics', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-analytics.js', array(), $ver, true );
        wp_localize_script(
            'nafcorp-admin-analytics',
            'nafcorpAnalytics',
            array(
                'now'    => __( 'This period', 'plug-chatbot' ),
                'before' => __( 'Period before', 'plug-chatbot' ),
            )
        );
    }
}
add_action( 'admin_enqueue_scripts', 'nafcorp_an_admin_assets', 20 );
