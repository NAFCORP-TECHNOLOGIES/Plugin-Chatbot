<?php
/**
 * Tickets page: messages left while the team was offline and call
 * requests. Tabs Open / Replied / Closed, search, My tickets, priority,
 * reply by email with Sent / Failed and resend. Same rules as the
 * PluginChatBot app Tickets page.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_tickets_filters' ) ) {
    /**
     * List filters from already-clean fields (see nafcorp_tickets_request()).
     */
    function nafcorp_tickets_filters( $src ) {
        $src      = (array) $src;
        $get      = static function ( $k ) use ( $src ) {
            return isset( $src[ $k ] ) && is_scalar( $src[ $k ] ) ? (string) $src[ $k ] : '';
        };
        $tab      = sanitize_key( $get( 'tab' ) );
        $priority = sanitize_key( $get( 'priority' ) );
        $dept     = sanitize_key( $get( 'department' ) );
        $depts    = function_exists( 'nafcorp_routing_departments' ) ? nafcorp_routing_departments() : array();
        return array(
            'tab'      => in_array( $tab, array( 'open', 'replied', 'closed' ), true ) ? $tab : 'open',
            's'        => substr( sanitize_text_field( $get( 's' ) ), 0, 100 ),
            'mine'     => '1' === $get( 'mine' ) ? '1' : '',
            'priority' => isset( nafcorp_inbox_priorities()[ $priority ] ) ? $priority : '',
            'department' => isset( $depts[ $dept ] ) ? $dept : '',
        );
    }
}

if ( ! function_exists( 'nafcorp_tickets_fields' ) ) {
    /**
     * The filter fields of the Tickets list and their types.
     */
    function nafcorp_tickets_fields() {
        return array(
            'tab'      => 'key',
            's'        => 'text',
            'mine'     => 'flag',
            'priority' => 'key',
            'department' => 'key',
        );
    }
}

if ( ! function_exists( 'nafcorp_tickets_tab_sql' ) ) {
    /**
     * Open: not answered yet. Replied: the team answered and the visitor has
     * not written again. Closed: closed.
     */
    function nafcorp_tickets_tab_sql( $tab ) {
        if ( 'closed' === $tab ) {
            return "status = 'closed'";
        }
        if ( 'replied' === $tab ) {
            return "status = 'open' AND waiting_since IS NULL AND agent_message_count > 0";
        }
        return "status = 'open' AND (waiting_since IS NOT NULL OR agent_message_count = 0)";
    }
}

if ( ! function_exists( 'nafcorp_tickets_where' ) ) {
    /**
     * @return array{0: string, 1: array}
     */
    function nafcorp_tickets_where( $f, $with_tab = true ) {
        global $wpdb;
        $where  = array( "handoff_reason IN ('offline_message', 'call_request')" );
        $values = array();
        if ( $with_tab ) {
            $where[] = nafcorp_tickets_tab_sql( $f['tab'] );
        }
        if ( '' !== $f['s'] ) {
            $like     = '%' . $wpdb->esc_like( $f['s'] ) . '%';
            $where[]  = '(visitor_name LIKE %s OR visitor_email LIKE %s OR visitor_phone LIKE %s OR first_question LIKE %s OR last_message LIKE %s)';
            $values   = array_merge( $values, array( $like, $like, $like, $like, $like ) );
        }
        if ( '1' === $f['mine'] ) {
            $where[]  = 'assignee_id = %d';
            $values[] = get_current_user_id();
        }
        if ( '' !== $f['priority'] ) {
            $where[]  = 'priority = %s';
            $values[] = $f['priority'];
        }
        if ( '' !== ( $f['department'] ?? '' ) ) {
            $where[]  = 'department = %s';
            $values[] = $f['department'];
        }
        return array( implode( ' AND ', $where ), $values );
    }
}

if ( ! function_exists( 'nafcorp_tickets_args' ) ) {
    function nafcorp_tickets_args( $f, $extra = array() ) {
        $args = array();
        foreach ( $f as $k => $v ) {
            if ( '' !== $v && ! ( 'tab' === $k && 'open' === $v ) ) {
                $args[ $k ] = $v;
            }
        }
        return array_merge( $args, $extra );
    }
}

if ( ! function_exists( 'nafcorp_tickets_delivery_labels' ) ) {
    function nafcorp_tickets_delivery_labels() {
        return array(
            'emailed'      => array( 'is-good', __( 'Sent by email', 'plug-chatbot' ) ),
            'email_failed' => array( 'is-bad', __( 'Email not sent: the email could not be sent from this site. Check your email (SMTP) settings.', 'plug-chatbot' ) ),
            'email_limit'  => array( 'is-bad', __( 'Email not sent: the daily email limit was reached.', 'plug-chatbot' ) ),
            'no_email'     => array( '', __( 'No email address, so this reply only shows in the chat.', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_app_render_tickets' ) ) {
    function nafcorp_app_render_tickets() {
        global $wpdb;
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            return;
        }
        $slug     = 'nafcorp-ai-intake-tickets';
        $f        = nafcorp_tickets_filters( nafcorp_get_fields( nafcorp_tickets_fields() ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filters for display.
        $page     = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page and filter values.
        $open_id  = isset( $_GET['ticket'] ) ? absint( $_GET['ticket'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page and filter values.
        $table    = nafcorp_table( 'conversations' );
        $per_page = 30;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        list( $base, $base_values ) = nafcorp_tickets_where( $f, false );
        $counts = array();
        foreach ( array( 'open', 'replied', 'closed' ) as $tab ) {
            $tab_sql        = nafcorp_tickets_tab_sql( $tab );
            $counts[ $tab ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$base} AND {$tab_sql}", array_merge( array( $table ), $base_values ) ) );
        }
        list( $where, $values ) = nafcorp_tickets_where( $f );
        $total   = $counts[ $f['tab'] ];
        $pages   = max( 1, (int) ceil( $total / $per_page ) );
        $page    = min( $page, $pages );
        $tickets = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY last_message_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
        // The ticket messages for the list, in one query.
        $first = array();
        $ids   = array_filter( array_map( 'intval', wp_list_pluck( $tickets, 'ticket_message_id' ) ) );
        if ( $ids ) {
            $marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, body, meta FROM %i WHERE id IN ({$marks})", array_merge( array( nafcorp_table( 'messages' ) ), $ids ) ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
                $first[ (int) $row['id'] ] = $row;
            }
        }
        $open = $open_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND handoff_reason IN ('offline_message', 'call_request')", $table, $open_id ), ARRAY_A ) : null;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ( ! $open && ! $open_id && $tickets ) {
            $open = $tickets[0];
        }
        $args       = nafcorp_tickets_args( $f, $page > 1 ? array( 'paged' => $page ) : array() );
        $priorities = nafcorp_inbox_priorities();
        $tabs       = array(
            'open'    => __( 'Open', 'plug-chatbot' ),
            'replied' => __( 'Replied', 'plug-chatbot' ),
            'closed'  => __( 'Closed', 'plug-chatbot' ),
        );

        nafcorp_app_open_page(
            $slug,
            array(
                'ticket_replied'  => array( 'success', __( 'Reply sent.', 'plug-chatbot' ) ),
                'ticket_saved'    => array( 'success', __( 'Ticket updated.', 'plug-chatbot' ) ),
                'ticket_deleted'  => array( 'success', __( 'Ticket moved to Recently deleted. The lead stays in Leads.', 'plug-chatbot' ), nafcorp_trash_undo_link() ),
                'restored'        => array( 'success', __( 'Restored. The ticket is back with all its messages.', 'plug-chatbot' ) ),
                'ticket_resent'   => array( 'success', __( 'Email sent again.', 'plug-chatbot' ) ),
                'ticket_unsent'   => array( 'error', __( 'Your reply was saved, but the email was not sent. See the note under the reply.', 'plug-chatbot' ) ),
                'ticket_empty'    => array( 'error', __( 'Write a reply first.', 'plug-chatbot' ) ),
                'ticket_sync_queued' => array( 'success', __( 'HubSpot ticket retry queued.', 'plug-chatbot' ) ),
                'ticket_sync_failed' => array( 'error', __( 'The HubSpot ticket retry could not be queued. Check the ticket details and try again.', 'plug-chatbot' ) ),
            ) + nafcorp_ai_summary_notices()
        );
        ?>
        <div class="nafcorp-tk">
            <div class="nafcorp-tk-toolbar">
                <nav class="nafcorp-ld-tabs" aria-label="<?php esc_attr_e( 'Ticket status', 'plug-chatbot' ); ?>">
                    <?php foreach ( $tabs as $key => $label ) : ?>
                        <a href="<?php echo esc_url( nafcorp_app_url( $slug, nafcorp_tickets_args( array_merge( $f, array( 'tab' => $key ) ) ) ) ); ?>" class="<?php echo esc_attr( $key === $f['tab'] ? 'is-current' : '' ); ?>" <?php echo $key === $f['tab'] ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?> <span><?php echo esc_html( nafcorp_app_number( $counts[ $key ] ) ); ?></span></a>
                    <?php endforeach; ?>
                </nav>
                <form method="get" class="nafcorp-tk-filters" data-tk-autosubmit>
                    <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                    <input type="hidden" name="tab" value="<?php echo esc_attr( $f['tab'] ); ?>">
                    <span class="nafcorp-ld-search">
                        <?php echo wp_kses( nafcorp_app_icon( 'search', 14 ), nafcorp_kses_ui_allowed() ); ?>
                        <label class="screen-reader-text" for="nafcorp-tk-search"><?php esc_html_e( 'Search tickets', 'plug-chatbot' ); ?></label>
                        <input type="search" id="nafcorp-tk-search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone or message…', 'plug-chatbot' ); ?>">
                    </span>
                    <label class="nafcorp-tk-mine"><input type="checkbox" name="mine" value="1" <?php checked( '1', $f['mine'] ); ?>> <?php esc_html_e( 'My tickets', 'plug-chatbot' ); ?></label>
                    <label class="screen-reader-text" for="nafcorp-tk-priority"><?php esc_html_e( 'Priority', 'plug-chatbot' ); ?></label>
                    <select id="nafcorp-tk-priority" name="priority">
                        <option value=""><?php esc_html_e( 'Any priority', 'plug-chatbot' ); ?></option>
                        <?php foreach ( $priorities as $key => $label ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $f['priority'] ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php $tk_depts = function_exists( 'nafcorp_routing_departments' ) ? nafcorp_routing_departments() : array(); ?>
                    <?php if ( $tk_depts ) : ?>
                        <label class="screen-reader-text" for="nafcorp-tk-department"><?php esc_html_e( 'Department', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-tk-department" name="department">
                            <option value=""><?php esc_html_e( 'All departments', 'plug-chatbot' ); ?></option>
                            <?php foreach ( $tk_depts as $dkey => $dname ) : ?>
                                <option value="<?php echo esc_attr( $dkey ); ?>" <?php selected( $dkey, $f['department'] ); ?>><?php echo esc_html( $dname ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Filter', 'plug-chatbot' ); ?></button></noscript>
                </form>
            </div>

            <div class="nafcorp-tk-grid">
                <section class="nafcorp-tk-list" aria-label="<?php esc_attr_e( 'Tickets', 'plug-chatbot' ); ?>">
                    <?php if ( ! $tickets ) : ?>
                        <div class="nafcorp-ui-empty">
                            <strong><?php echo esc_html( '' !== $f['s'] || $f['mine'] || $f['priority'] || $f['department'] ? __( 'No tickets match your filters', 'plug-chatbot' ) : __( 'No tickets here', 'plug-chatbot' ) ); ?></strong>
                            <?php esc_html_e( 'Messages visitors leave while your team is offline, and call requests, show here.', 'plug-chatbot' ); ?>
                        </div>
                    <?php else : ?>
                        <ul>
                            <?php foreach ( $tickets as $ticket ) : ?>
                                <?php
                                $msg     = $first[ (int) $ticket['ticket_message_id'] ] ?? null;
                                $meta    = $msg ? (array) json_decode( (string) $msg['meta'], true ) : array();
                                $hs_state = function_exists( 'nafcorp_hubspot_ticket_state' ) ? nafcorp_hubspot_ticket_state( $meta ) : array();
                                $is_call = 'call_request' === $ticket['handoff_reason'];
                                $name    = '' !== $ticket['visitor_name'] ? $ticket['visitor_name'] : ( '' !== $ticket['visitor_email'] ? $ticket['visitor_email'] : __( 'Visitor', 'plug-chatbot' ) );
                                $assignee = (int) $ticket['assignee_id'] ? get_userdata( (int) $ticket['assignee_id'] ) : null;
                                ?>
                                <li class="<?php echo $open && (int) $open['id'] === (int) $ticket['id'] ? 'is-active' : ''; ?>">
                                    <a href="<?php echo esc_url( nafcorp_app_url( $slug, array_merge( $args, array( 'ticket' => (int) $ticket['id'] ) ) ) ); ?>">
                                        <span class="nafcorp-tk-row1"><strong><?php echo esc_html( $name ); ?></strong><time><?php echo esc_html( nafcorp_app_ago( $ticket['last_message_at'] ) ); ?></time></span>
                                        <span class="nafcorp-tk-snippet"><?php echo esc_html( nafcorp_truncate_text( preg_replace( '/\s+/', ' ', $msg ? $msg['body'] : $ticket['last_message'] ), 160 ) ); ?></span>
                                        <?php $tk_sum = trim( (string) strtok( (string) ( $ticket['ai_summary'] ?? '' ), "\n" ) ); ?>
                                        <?php if ( '' !== $tk_sum ) : ?>
                                            <span class="nafcorp-tk-aisum"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 12 ), nafcorp_kses_ui_allowed() ); ?> <span class="screen-reader-text"><?php esc_html_e( 'AI summary:', 'plug-chatbot' ); ?></span><?php echo esc_html( nafcorp_truncate_text( ltrim( $tk_sum, '- ' ), 140 ) ); ?></span>
                                        <?php endif; ?>
                                        <?php if ( $is_call && ! empty( $meta['bestTime'] ) ) : ?>
                                            <span class="nafcorp-tk-best">
                                                <?php
                                                /* translators: %s: when the visitor wants a call. */
                                                echo esc_html( sprintf( __( 'Best time: %s', 'plug-chatbot' ), $meta['bestTime'] ) );
                                                ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="nafcorp-tk-pills">
                                            <?php if ( $is_call ) : ?>
                                                <span class="nafcorp-tk-pill is-call"><?php esc_html_e( 'Call request', 'plug-chatbot' ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( 'open' === $ticket['status'] && null !== $ticket['waiting_since'] ) : ?>
                                                <span class="nafcorp-tk-pill is-waiting"><?php esc_html_e( 'Waiting', 'plug-chatbot' ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( 'normal' !== $ticket['priority'] ) : ?>
                                                <span class="nafcorp-tk-pill is-<?php echo esc_attr( $ticket['priority'] ); ?>"><?php echo esc_html( $priorities[ $ticket['priority'] ] ?? $ticket['priority'] ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( $assignee ) : ?>
                                                <span class="nafcorp-tk-pill"><?php echo esc_html( $assignee->display_name ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( 'sent' === ( $hs_state['status'] ?? '' ) ) : ?>
                                                <span class="nafcorp-tk-pill is-good"><?php esc_html_e( 'In HubSpot', 'plug-chatbot' ); ?></span>
                                            <?php elseif ( 'pending' === ( $hs_state['status'] ?? '' ) || 'sending' === ( $hs_state['status'] ?? '' ) ) : ?>
                                                <span class="nafcorp-tk-pill"><?php esc_html_e( 'Sending to HubSpot', 'plug-chatbot' ); ?></span>
                                            <?php elseif ( 'failed' === ( $hs_state['status'] ?? '' ) ) : ?>
                                                <span class="nafcorp-tk-pill is-waiting"><?php esc_html_e( 'HubSpot issue', 'plug-chatbot' ); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php nafcorp_app_pagination( $slug, $page, $pages, nafcorp_tickets_args( $f ) ); ?>
                    <?php endif; ?>
                </section>

                <section class="nafcorp-tk-detail" aria-label="<?php esc_attr_e( 'Ticket', 'plug-chatbot' ); ?>">
                    <?php
                    if ( $open ) {
                        nafcorp_tickets_render_detail( $open, $args );
                    } else {
                        echo '<div class="nafcorp-ui-empty"><strong>' . esc_html__( 'Pick a ticket', 'plug-chatbot' ) . '</strong></div>';
                    }
                    ?>
                </section>
            </div>
        </div>
        <?php
        nafcorp_tickets_page_assets();
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_tickets_hidden' ) ) {
    function nafcorp_tickets_hidden( $action, $ticket_id, $args ) {
        ?>
        <input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
        <input type="hidden" name="ticket_id" value="<?php echo esc_attr( (int) $ticket_id ); ?>">
        <?php foreach ( $args as $k => $v ) : ?>
            <input type="hidden" name="return_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $v ); ?>">
        <?php endforeach; ?>
        <?php
        wp_nonce_field( $action );
    }
}

if ( ! function_exists( 'nafcorp_tickets_render_detail' ) ) {
    function nafcorp_tickets_render_detail( $t, $args ) {
        global $wpdb;
        $id         = (int) $t['id'];
        $is_call    = 'call_request' === $t['handoff_reason'];
        $priorities = nafcorp_inbox_priorities();
        $members    = nafcorp_inbox_team_members();
        $labels     = nafcorp_tickets_delivery_labels();
        $name       = '' !== $t['visitor_name'] ? $t['visitor_name'] : __( 'Visitor', 'plug-chatbot' );
        $post       = admin_url( 'admin-post.php' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $thread = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, user_id, body, meta, created_at FROM %i WHERE conversation_id = %d AND id >= %d AND flag <> %s ORDER BY id ASC LIMIT 100', nafcorp_table( 'messages' ), $id, (int) $t['ticket_message_id'], 'team_only' ), ARRAY_A );
        $ticket_msg = null;
        foreach ( $thread as $i => $m ) {
            if ( (int) $m['id'] === (int) $t['ticket_message_id'] ) {
                $ticket_msg = $m;
                unset( $thread[ $i ] );
            }
        }
        // The chat before the ticket (the AI chat, an earlier form), newest 30.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $earlier = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, user_id, body, created_at FROM %i WHERE conversation_id = %d AND id < %d AND flag <> %s ORDER BY id DESC LIMIT 30', nafcorp_table( 'messages' ), $id, (int) $t['ticket_message_id'], 'team_only' ), ARRAY_A ) );
        $meta    = $ticket_msg ? (array) json_decode( (string) $ticket_msg['meta'], true ) : array();
        $hs_state = function_exists( 'nafcorp_hubspot_ticket_state' ) ? nafcorp_hubspot_ticket_state( $meta ) : array();
        $who     = array(
            'visitor' => $name,
            'ai'      => __( 'AI', 'plug-chatbot' ),
            'system'  => __( 'Note', 'plug-chatbot' ),
        );
        $back  = array_merge( $args, array( 'ticket' => $id ) );
        ?>
        <header class="nafcorp-tk-head">
            <div>
                <h2><?php echo esc_html( $name ); ?></h2>
                <p>
                    <?php if ( $is_call ) : ?>
                        <span class="nafcorp-tk-pill is-call"><?php esc_html_e( 'Call request', 'plug-chatbot' ); ?></span>
                    <?php elseif ( ! empty( $meta['aiSuggested'] ) ) : ?>
                        <span class="nafcorp-tk-pill is-ai"><?php esc_html_e( 'Suggested by the chatbot', 'plug-chatbot' ); ?></span>
                    <?php else : ?>
                        <span class="nafcorp-tk-pill"><?php esc_html_e( 'Message left while chat was closed', 'plug-chatbot' ); ?></span>
                    <?php endif; ?>
                    <?php $tk_dept = function_exists( 'nafcorp_routing_departments' ) ? ( nafcorp_routing_departments()[ (string) ( $t['department'] ?? '' ) ] ?? '' ) : ''; ?>
                    <?php if ( '' !== $tk_dept ) : ?>
                        <span class="nafcorp-tk-pill is-dept"><?php echo esc_html( $tk_dept ); ?></span>
                    <?php endif; ?>
                    <?php if ( 'sent' === ( $hs_state['status'] ?? '' ) ) : ?>
                        <span class="nafcorp-tk-pill is-good"><?php esc_html_e( 'In HubSpot', 'plug-chatbot' ); ?></span>
                    <?php elseif ( 'pending' === ( $hs_state['status'] ?? '' ) || 'sending' === ( $hs_state['status'] ?? '' ) ) : ?>
                        <span class="nafcorp-tk-pill"><?php esc_html_e( 'Sending to HubSpot', 'plug-chatbot' ); ?></span>
                    <?php elseif ( 'failed' === ( $hs_state['status'] ?? '' ) ) : ?>
                        <span class="nafcorp-tk-pill is-waiting"><?php esc_html_e( 'HubSpot issue', 'plug-chatbot' ); ?></span>
                    <?php endif; ?>
                    <span class="nafcorp-tk-muted"><?php echo esc_html( nafcorp_app_when( $ticket_msg ? $ticket_msg['created_at'] : $t['created_at'] ) ); ?></span>
                </p>
            </div>
            <div class="nafcorp-tk-head-actions">
                <form method="post" action="<?php echo esc_url( $post ); ?>">
                    <?php nafcorp_tickets_hidden( 'nafcorp_ticket_status', $id, $back ); ?>
                    <input type="hidden" name="status" value="<?php echo 'closed' === $t['status'] ? 'open' : 'closed'; ?>">
                    <button type="submit" class="nafcorp-ui-btn"><?php echo 'closed' === $t['status'] ? esc_html__( 'Reopen', 'plug-chatbot' ) : esc_html__( 'Close', 'plug-chatbot' ); ?></button>
                </form>
                <?php if ( ! empty( $hs_state['id'] ) && function_exists( 'nafcorp_hubspot_ticket_url' ) ) : ?>
                    <?php $hs_url = nafcorp_hubspot_ticket_url( $hs_state['id'] ); ?>
                    <?php if ( '' !== $hs_url ) : ?>
                        <a class="nafcorp-ui-btn" href="<?php echo esc_url( $hs_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in HubSpot', 'plug-chatbot' ); ?></a>
                    <?php endif; ?>
                <?php elseif ( function_exists( 'nafcorp_hubspot_ticket_retryable' ) && nafcorp_hubspot_ticket_retryable( $hs_state ) && $ticket_msg && current_user_can( nafcorp_inbox_capability() ) ) : ?>
                    <form method="post" action="<?php echo esc_url( $post ); ?>">
                        <input type="hidden" name="action" value="nafcorp_hubspot_ticket_retry">
                        <input type="hidden" name="conversation_id" value="<?php echo esc_attr( $id ); ?>">
                        <input type="hidden" name="message_id" value="<?php echo esc_attr( (int) $ticket_msg['id'] ); ?>">
                        <?php wp_nonce_field( 'nafcorp_hubspot_ticket_retry_' . (int) $ticket_msg['id'] ); ?>
                        <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Retry HubSpot', 'plug-chatbot' ); ?></button>
                    </form>
                <?php endif; ?>
                <?php if ( nafcorp_is_chat_manager() ) : ?>
                <form method="post" action="<?php echo esc_url( $post ); ?>" data-confirm="<?php /* translators: %s: visitor name. */ echo esc_attr( sprintf( __( 'Delete the ticket from %s? It moves to Recently deleted, where you can restore it for 30 days. The lead stays in Leads.', 'plug-chatbot' ), $name ) ); ?>">
                    <?php nafcorp_tickets_hidden( 'nafcorp_ticket_delete', $id, $args ); ?>
                    <button type="submit" class="nafcorp-ui-btn nafcorp-ld-danger" aria-label="<?php esc_attr_e( 'Delete ticket', 'plug-chatbot' ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'trash', 14 ), nafcorp_kses_ui_allowed() ); ?></button>
                </form>
                <?php endif; ?>
            </div>
        </header>
        <?php if ( 'failed' === ( $hs_state['status'] ?? '' ) ) : ?>
            <p class="nafcorp-tk-muted" role="status"><?php echo esc_html( nafcorp_hubspot_ticket_error_label( $hs_state['error'] ?? '' ) ); ?></p>
        <?php endif; ?>

        <div class="nafcorp-tk-body">
            <dl class="nafcorp-ld-facts nafcorp-tk-facts">
                <div><dt><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></dt><dd><?php echo '' !== $t['visitor_email'] ? '<a href="' . esc_url( 'mailto:' . $t['visitor_email'] ) . '">' . esc_html( $t['visitor_email'] ) . '</a>' : '—'; ?></dd></div>
                <div><dt><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></dt><dd><?php echo '' !== $t['visitor_phone'] ? '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $t['visitor_phone'] ) ) . '">' . esc_html( $t['visitor_phone'] ) . '</a>' : '—'; ?></dd></div>
                <div><dt><?php esc_html_e( 'Consent', 'plug-chatbot' ); ?></dt><dd><?php echo ! empty( $meta['consentAt'] ) ? esc_html( sprintf( /* translators: %s: date and time. */ __( 'Given on %s', 'plug-chatbot' ), nafcorp_app_when( $meta['consentAt'] ) ) ) : '—'; ?></dd></div>
                <div><dt><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></dt><dd><?php echo '' !== $t['source_url'] ? '<span title="' . esc_attr( $t['source_url'] ) . '">' . esc_html( nafcorp_app_path( $t['source_url'] ) ) . '</span>' : '—'; ?></dd></div>
                <?php if ( '' !== (string) $t['rating'] ) : ?>
                    <div><dt><?php esc_html_e( 'Rating', 'plug-chatbot' ); ?></dt><dd><?php echo esc_html( ucfirst( (string) $t['rating'] ) ); ?></dd></div>
                <?php endif; ?>
            </dl>

            <form method="post" action="<?php echo esc_url( $post ); ?>" class="nafcorp-tk-controls" data-tk-autosubmit>
                <?php nafcorp_tickets_hidden( 'nafcorp_ticket_update', $id, $back ); ?>
                <label><?php esc_html_e( 'Assigned to', 'plug-chatbot' ); ?>
                    <select name="assignee">
                        <option value="0"><?php esc_html_e( 'Nobody', 'plug-chatbot' ); ?></option>
                        <?php foreach ( $members as $member_id => $member_name ) : ?>
                            <option value="<?php echo esc_attr( (int) $member_id ); ?>" <?php selected( (int) $member_id, (int) $t['assignee_id'] ); ?>><?php echo esc_html( $member_name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?php esc_html_e( 'Priority', 'plug-chatbot' ); ?>
                    <select name="priority">
                        <?php foreach ( $priorities as $key => $label ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $t['priority'] ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
            </form>

            <?php if ( $ticket_msg ) : ?>
                <div class="nafcorp-tk-card<?php echo $is_call ? ' is-call' : ''; ?>">
                    <?php if ( $is_call ) : ?>
                        <p class="nafcorp-tk-call">
                            <?php echo wp_kses( nafcorp_app_icon( 'phone', 15 ), nafcorp_kses_ui_allowed() ); ?>
                            <?php if ( '' !== $t['visitor_phone'] ) : ?>
                                <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $t['visitor_phone'] ) ); ?>"><?php echo esc_html( $t['visitor_phone'] ); ?></a>
                            <?php endif; ?>
                            <span>
                                <?php
                                echo esc_html(
                                    ! empty( $meta['bestTime'] )
                                        /* translators: %s: when the visitor wants a call. */
                                        ? sprintf( __( 'Best time: %s', 'plug-chatbot' ), $meta['bestTime'] )
                                        : __( 'Any time', 'plug-chatbot' )
                                );
                                ?>
                            </span>
                        </p>
                    <?php endif; ?>
                    <p class="nafcorp-tk-text"><?php echo esc_html( $ticket_msg['body'] ); ?></p>
                </div>
            <?php endif; ?>

            <?php
            nafcorp_ai_summary_render(
                $id,
                'nafcorp-tk-section',
                static function () use ( $id, $back ) {
                    nafcorp_tickets_hidden( 'nafcorp_ticket_summary', $id, $back );
                }
            );
            nafcorp_visitor_appointments_render( nafcorp_visitor_appointments( $id, (string) $t['visitor_email'] ), 'nafcorp-tk-section' );
            ?>

            <?php if ( $earlier ) : ?>
                <details class="nafcorp-tk-earlier">
                    <summary>
                        <?php
                        /* translators: %d: number of messages. */
                        echo esc_html( sprintf( _n( 'Earlier in this chat (%d message)', 'Earlier in this chat (%d messages)', count( $earlier ), 'plug-chatbot' ), count( $earlier ) ) );
                        ?>
                    </summary>
                    <ol class="nafcorp-ld-chat">
                        <?php foreach ( $earlier as $m ) : ?>
                            <li class="is-<?php echo esc_attr( $m['sender'] ); ?>">
                                <span><?php echo esc_html( ( 'agent' === $m['sender'] ? nafcorp_inbox_agent_name( (int) $m['user_id'] ) : ( $who[ $m['sender'] ] ?? $m['sender'] ) ) . ' · ' . nafcorp_app_when( $m['created_at'] ) ); ?></span>
                                <p><?php echo esc_html( $m['body'] ); ?></p>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </details>
            <?php endif; ?>

            <?php if ( $thread ) : ?>
                <ol class="nafcorp-ld-chat nafcorp-tk-thread">
                    <?php foreach ( $thread as $m ) : ?>
                        <?php $mm = (array) json_decode( (string) $m['meta'], true ); ?>
                        <li class="is-<?php echo esc_attr( $m['sender'] ); ?>">
                            <span>
                                <?php echo esc_html( ( 'agent' === $m['sender'] ? nafcorp_inbox_agent_name( (int) $m['user_id'] ) : ( $who[ $m['sender'] ] ?? $m['sender'] ) ) . ' · ' . nafcorp_app_when( $m['created_at'] ) ); ?>
                            </span>
                            <p><?php echo esc_html( $m['body'] ); ?></p>
                            <?php if ( 'agent' === $m['sender'] && ! empty( $mm['delivery'] ) && isset( $labels[ $mm['delivery'] ] ) ) : ?>
                                <em class="nafcorp-tk-delivery <?php echo esc_attr( $labels[ $mm['delivery'] ][0] ); ?>"><?php echo esc_html( $labels[ $mm['delivery'] ][1] ); ?></em>
                                <?php if ( in_array( $mm['delivery'], array( 'email_failed', 'email_limit' ), true ) ) : ?>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-tk-resend">
                                        <?php nafcorp_tickets_hidden( 'nafcorp_ticket_resend', $id, $back ); ?>
                                        <input type="hidden" name="message_id" value="<?php echo esc_attr( (int) $m['id'] ); ?>">
                                        <button type="submit"><?php esc_html_e( 'Send email again', 'plug-chatbot' ); ?></button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url( $post ); ?>" class="nafcorp-tk-reply">
                <?php nafcorp_tickets_hidden( 'nafcorp_ticket_reply', $id, $back ); ?>
                <label for="nafcorp-tk-reply"><?php esc_html_e( 'Reply', 'plug-chatbot' ); ?></label>
                <textarea id="nafcorp-tk-reply" name="reply" rows="5" maxlength="<?php echo esc_attr( NAFCORP_INBOX_REPLY_MAX ); ?>" placeholder="<?php esc_attr_e( 'Write your reply…', 'plug-chatbot' ); ?>"></textarea>
                <div class="nafcorp-tk-reply-foot">
                    <span class="nafcorp-tk-muted">
                        <?php
                        echo esc_html(
                            '' !== $t['visitor_email']
                                /* translators: %s: email address. */
                                ? sprintf( __( 'Your reply is emailed to %s and shows in the chat.', 'plug-chatbot' ), $t['visitor_email'] )
                                : __( 'No email address, so your reply only shows in the chat.', 'plug-chatbot' )
                        );
                        ?>
                    </span>
                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php echo wp_kses( nafcorp_app_icon( 'send', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Send reply', 'plug-chatbot' ); ?></button>
                </div>
            </form>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_tickets_page_assets' ) ) {
    function nafcorp_tickets_page_assets() {
        wp_register_script( 'nafcorp-admin-tickets', false, array(), NAFCORP_AI_INTAKE_VERSION, true );
        wp_enqueue_script( 'nafcorp-admin-tickets' );
        wp_add_inline_script(
            'nafcorp-admin-tickets',
            "document.querySelectorAll('[data-tk-autosubmit]').forEach(function(f){f.addEventListener('change',function(e){if(e.target.matches('select,input[type=checkbox]')){f.submit();}});});" .
            "document.querySelectorAll('form[data-confirm]').forEach(function(f){f.addEventListener('submit',function(e){if(!window.confirm(f.getAttribute('data-confirm'))){e.preventDefault();}});});"
        );
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_tickets_return' ) ) {
    function nafcorp_tickets_return( $notice, $keep_ticket = true, $extra = array() ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
        $src  = nafcorp_post_return_args( array_merge( nafcorp_tickets_fields(), array( 'paged' => 'int', 'ticket' => 'int' ) ) );
        $args = nafcorp_tickets_args( nafcorp_tickets_filters( $src ) );
        if ( ! empty( $src['paged'] ) ) {
            $args['paged'] = absint( $src['paged'] );
        }
        if ( $keep_ticket && ! empty( $src['ticket'] ) ) {
            $args['ticket'] = absint( $src['ticket'] );
        }
        $args['nafcorp_notice'] = $notice;
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-tickets', array_merge( $args, $extra ) ) );
        exit;
    }
}

if ( ! function_exists( 'nafcorp_tickets_post_id' ) ) {
    /**
     * The posted ticket id, if it is a ticket.
     */
    function nafcorp_tickets_post_id() {
        $id = isset( $_POST['ticket_id'] ) ? absint( $_POST['ticket_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
        $c  = $id ? nafcorp_inbox_get( $id ) : null;
        return ( $c && in_array( $c['handoff_reason'], array( 'offline_message', 'call_request' ), true ) ) ? $id : 0;
    }
}

add_action(
    'admin_post_nafcorp_ticket_reply',
    static function () {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_ticket_reply' );
        $id   = nafcorp_tickets_post_id();
        $body = isset( $_POST['reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reply'] ) ) : '';
        if ( ! $id ) {
            nafcorp_tickets_return( 'error' );
        }
        if ( '' === trim( $body ) ) {
            nafcorp_tickets_return( 'ticket_empty' );
        }
        $result = nafcorp_ticket_reply( $id, get_current_user_id(), $body );
        if ( is_wp_error( $result ) ) {
            nafcorp_tickets_return( 'error' );
        }
        nafcorp_tickets_return( in_array( $result['delivery'], array( 'emailed', 'no_email' ), true ) ? 'ticket_replied' : 'ticket_unsent' );
    }
);

add_action(
    'admin_post_nafcorp_ticket_resend',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_ticket_resend' );
        $id  = nafcorp_tickets_post_id();
        $mid = isset( $_POST['message_id'] ) ? absint( $_POST['message_id'] ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $ok = $id && $mid && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND conversation_id = %d AND sender = %s', nafcorp_table( 'messages' ), $mid, $id, 'agent' ) );
        if ( ! $ok ) {
            nafcorp_tickets_return( 'error' );
        }
        nafcorp_tickets_return( 'emailed' === nafcorp_ticket_email_reply( $id, $mid ) ? 'ticket_resent' : 'ticket_unsent' );
    }
);

add_action(
    'admin_post_nafcorp_ticket_update',
    static function () {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_ticket_update' );
        $id = nafcorp_tickets_post_id();
        if ( ! $id ) {
            nafcorp_tickets_return( 'error' );
        }
        $assignee = isset( $_POST['assignee'] ) ? absint( $_POST['assignee'] ) : 0;
        $priority = isset( $_POST['priority'] ) ? sanitize_key( wp_unslash( $_POST['priority'] ) ) : 'normal';
        $ok       = false !== nafcorp_inbox_assign( $id, $assignee ) && false !== nafcorp_inbox_set_priority( $id, $priority );
        nafcorp_tickets_return( $ok ? 'ticket_saved' : 'error' );
    }
);

add_action(
    'admin_post_nafcorp_ticket_status',
    static function () {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_ticket_status' );
        $id     = nafcorp_tickets_post_id();
        $status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        nafcorp_tickets_return( $id && nafcorp_inbox_set_status( $id, $status ) ? 'ticket_saved' : 'error' );
    }
);

add_action(
    'admin_post_nafcorp_ticket_summary',
    static function () {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_ticket_summary' );
        $id = nafcorp_tickets_post_id();
        if ( ! $id ) {
            nafcorp_tickets_return( 'error' );
        }
        nafcorp_tickets_return( nafcorp_ai_summary_notice_for( nafcorp_ai_summary_write( $id ) ) );
    }
);

add_action(
    'admin_post_nafcorp_ticket_delete',
    static function () {
        global $wpdb;
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_ticket_delete' );
        $id = nafcorp_tickets_post_id();
        if ( ! $id ) {
            nafcorp_tickets_return( 'error', false );
        }
        // Kept in Recently deleted for 30 days.
        $trash = nafcorp_trash_conversation( $id, 'ticket' );
        nafcorp_tickets_return( $trash ? 'ticket_deleted' : 'error', false, $trash ? array( 'nafcorp_trash' => $trash ) : array() );
    }
);
