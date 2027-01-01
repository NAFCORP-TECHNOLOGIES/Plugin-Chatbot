<?php
/**
 * Conversations inbox page: chat list, thread with team reply, notes, and
 * the customer panel. Data functions are in includes/inbox.php.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_INBOX_SLUG' ) ) {
    define( 'NAFCORP_INBOX_SLUG', 'nafcorp-ai-intake-conversations' );
}

/* ------------------------------------------------------------------ list query */

if ( ! function_exists( 'nafcorp_inbox_views' ) ) {
    function nafcorp_inbox_views() {
        return array(
            'all'      => __( 'All', 'plug-chatbot' ),
            'open'     => __( 'Open', 'plug-chatbot' ),
            'mine'     => __( 'My chats', 'plug-chatbot' ),
            'waiting'  => __( 'Waiting', 'plug-chatbot' ),
            'assigned' => __( 'Assigned', 'plug-chatbot' ),
            'closed'   => __( 'Closed', 'plug-chatbot' ),
            'unhappy'  => __( 'Unhappy', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_where' ) ) {
    /**
     * WHERE clause for a view and filters.
     *
     * @return array{0: string, 1: array}
     */
    function nafcorp_inbox_where( $view, $filters = array() ) {
        global $wpdb;
        $where  = array( 'message_count > 0' );
        $values = array();
        switch ( $view ) {
            case 'waiting':
                $where[] = "status = 'open' AND waiting_since IS NOT NULL";
                break;
            case 'mine':
                $where[]  = "status = 'open' AND assignee_id = %d";
                $values[] = get_current_user_id();
                break;
            case 'assigned':
                $where[] = "status = 'open' AND assignee_id > 0";
                break;
            case 'unassigned':
                $where[] = "status = 'open' AND handled_by = 'team' AND assignee_id = 0";
                break;
            case 'unhappy':
                // Chats the visitor rated Bad.
                $where[] = "rating = 'bad'";
                break;
            case 'open':
            case 'closed':
                $where[]  = 'status = %s';
                $values[] = $view;
                break;
        }
        if ( ! empty( $filters['priority'] ) && isset( nafcorp_inbox_priorities()[ $filters['priority'] ] ) ) {
            $where[]  = 'priority = %s';
            $values[] = $filters['priority'];
        }
        if ( ! empty( $filters['channel'] ) && isset( nafcorp_inbox_channels()[ $filters['channel'] ] ) ) {
            $where[]  = 'channel = %s';
            $values[] = $filters['channel'];
        }
        if ( ! empty( $filters['department'] ) && function_exists( 'nafcorp_routing_departments' ) && isset( nafcorp_routing_departments()[ $filters['department'] ] ) ) {
            $where[]  = 'department = %s';
            $values[] = $filters['department'];
        }
        if ( ! empty( $filters['agent'] ) ) {
            $where[]  = 'assignee_id = %d';
            $values[] = absint( $filters['agent'] );
        }
        if ( ! empty( $filters['tag'] ) ) {
            $where[]  = 'id IN (SELECT conversation_id FROM ' . esc_sql( nafcorp_table( 'conversation_tags' ) ) . ' WHERE tag_id = %d)';
            $values[] = absint( $filters['tag'] );
        }
        if ( ! empty( $filters['s'] ) ) {
            $like     = '%' . $wpdb->esc_like( $filters['s'] ) . '%';
            $where[]  = '(visitor_name LIKE %s OR visitor_email LIKE %s OR visitor_phone LIKE %s OR first_question LIKE %s)';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }
        return array( implode( ' AND ', $where ), $values );
    }
}

if ( ! function_exists( 'nafcorp_inbox_count' ) ) {
    function nafcorp_inbox_count( $view ) {
        global $wpdb;
        list( $where, $values ) = nafcorp_inbox_where( $view );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( nafcorp_table( 'conversations' ) ), $values ) ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_latest_activity' ) ) {
    /**
     * Newest message time across all conversations (for "new activity").
     */
    function nafcorp_inbox_latest_activity() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(last_message_at) FROM %i', nafcorp_table( 'conversations' ) ) );
    }
}

/* ------------------------------------------------------------------ helpers */

if ( ! function_exists( 'nafcorp_inbox_initials' ) ) {
    function nafcorp_inbox_initials( $name ) {
        $parts = preg_split( '/[\s@._-]+/', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
        $out   = '';
        foreach ( array_slice( (array) $parts, 0, 2 ) as $part ) {
            $out .= function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $part, 0, 1 ) ) : strtoupper( substr( $part, 0, 1 ) );
        }
        return '' !== $out ? $out : '?';
    }
}

if ( ! function_exists( 'nafcorp_inbox_letter' ) ) {
    /**
     * One letter for an avatar, like the app.
     */
    function nafcorp_inbox_letter( $name ) {
        $initials = nafcorp_inbox_initials( $name );
        return function_exists( 'mb_substr' ) ? mb_substr( $initials, 0, 1 ) : substr( $initials, 0, 1 );
    }
}

if ( ! function_exists( 'nafcorp_inbox_message_view' ) ) {
    /**
     * One message as plain data (for the page and live updates).
     */
    function nafcorp_inbox_message_view( $message, $conversation ) {
        $sender = in_array( $message['sender'], array( 'visitor', 'ai', 'agent', 'system' ), true ) ? $message['sender'] : 'system';
        switch ( $sender ) {
            case 'visitor':
                $who = nafcorp_inbox_who( $conversation );
                break;
            case 'ai':
                $who = __( 'AI assistant', 'plug-chatbot' );
                break;
            case 'agent':
                $who = nafcorp_inbox_agent_name( (int) $message['user_id'] );
                break;
            default:
                $who = '';
        }
        return array(
            'id'     => (int) $message['id'],
            'sender' => $sender,
            'who'    => $who,
            'body'   => (string) $message['body'],
            'tag'    => 'template' === (string) ( $message['flag'] ?? '' ) ? __( 'WhatsApp template', 'plug-chatbot' ) : '',
            'time'   => wp_date( 'M j, g:i A', (int) strtotime( $message['created_at'] . ' UTC' ) ),
            'iso'    => gmdate( 'c', (int) strtotime( $message['created_at'] . ' UTC' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_render_message' ) ) {
    function nafcorp_inbox_render_message( $view ) {
        if ( 'system' === $view['sender'] ) {
            ?>
            <li class="nafcorp-ib-msg is-system" data-id="<?php echo (int) $view['id']; ?>"><span><?php echo esc_html( $view['body'] ); ?></span></li>
            <?php
            return;
        }
        ?>
        <li class="nafcorp-ib-msg is-<?php echo esc_attr( $view['sender'] ); ?>" data-id="<?php echo (int) $view['id']; ?>">
            <div class="nafcorp-ib-bubble">
                <?php if ( 'agent' === $view['sender'] ) : ?>
                    <span class="nafcorp-ib-who"><?php echo esc_html( $view['who'] ); ?><?php if ( ! empty( $view['tag'] ) ) : ?> <em class="nafcorp-ib-msg-tag"><?php echo esc_html( $view['tag'] ); ?></em><?php endif; ?></span>
                <?php endif; ?>
                <div class="nafcorp-ib-body"><?php echo nl2br( esc_html( $view['body'] ) ); ?></div>
                <time datetime="<?php echo esc_attr( $view['iso'] ); ?>"><?php echo esc_html( $view['time'] ); ?></time>
            </div>
        </li>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_inbox_url' ) ) {
    function nafcorp_inbox_url( $args = array() ) {
        return nafcorp_app_url( NAFCORP_INBOX_SLUG, array_filter( $args, static function ( $v ) { return '' !== $v && null !== $v && 0 !== $v; } ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_action_form' ) ) {
    /**
     * Opening tag + hidden fields of a small action form.
     */
    function nafcorp_inbox_action_form( $do, $conversation_id, $return, $class = 'nafcorp-ui-inline-form', $confirm = '' ) {
        ?>
        <form method="post" class="<?php echo esc_attr( $class ); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
            <input type="hidden" name="action" value="nafcorp_inbox">
            <input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
            <input type="hidden" name="conversation_id" value="<?php echo (int) $conversation_id; ?>">
            <input type="hidden" name="return" value="<?php echo esc_attr( $return ); ?>">
            <?php wp_nonce_field( 'nafcorp_inbox', 'nafcorp_inbox_nonce' ); ?>
        <?php
    }
}

/* ------------------------------------------------------------------ page */

if ( ! function_exists( 'nafcorp_inbox_short_ago' ) ) {
    /**
     * Compact age for the list, like the app: now, 5m, 3h, 7d, 2w.
     */
    function nafcorp_inbox_short_ago( $utc ) {
        $time = $utc ? strtotime( $utc . ' UTC' ) : false;
        if ( ! $time ) {
            return '';
        }
        $diff = max( 0, time() - $time );
        if ( $diff < MINUTE_IN_SECONDS ) {
            return __( 'now', 'plug-chatbot' );
        }
        if ( $diff < HOUR_IN_SECONDS ) {
            /* translators: %d: minutes. */
            return sprintf( __( '%dm', 'plug-chatbot' ), floor( $diff / MINUTE_IN_SECONDS ) );
        }
        if ( $diff < DAY_IN_SECONDS ) {
            /* translators: %d: hours. */
            return sprintf( __( '%dh', 'plug-chatbot' ), floor( $diff / HOUR_IN_SECONDS ) );
        }
        if ( $diff < WEEK_IN_SECONDS * 2 ) {
            /* translators: %d: days. */
            return sprintf( __( '%dd', 'plug-chatbot' ), floor( $diff / DAY_IN_SECONDS ) );
        }
        if ( $diff < YEAR_IN_SECONDS ) {
            /* translators: %d: weeks. */
            return sprintf( __( '%dw', 'plug-chatbot' ), floor( $diff / WEEK_IN_SECONDS ) );
        }
        return wp_date( 'M j, Y', $time );
    }
}

if ( ! function_exists( 'nafcorp_inbox_state_label' ) ) {
    /**
     * Status pill text and style for a conversation row.
     *
     * @return array{0: string, 1: string} Label and class.
     */
    function nafcorp_inbox_state_label( $row ) {
        if ( 'closed' === $row['status'] ) {
            return array( __( 'Closed', 'plug-chatbot' ), 'is-closed' );
        }
        if ( null !== $row['waiting_since'] ) {
            return array( __( 'Waiting', 'plug-chatbot' ), 'is-waiting' );
        }
        if ( 'team' === $row['handled_by'] ) {
            return array( __( 'Team chat', 'plug-chatbot' ), 'is-team' );
        }
        return array( __( 'AI chat', 'plug-chatbot' ), 'is-ai' );
    }
}

if ( ! function_exists( 'nafcorp_app_render_conversations' ) ) {
    function nafcorp_app_render_conversations() {
        global $wpdb;

        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters for display.
        $filters = array(
            's'        => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
            'priority' => isset( $_GET['priority'] ) ? sanitize_key( wp_unslash( $_GET['priority'] ) ) : '',
            'tag'      => isset( $_GET['tag'] ) ? absint( $_GET['tag'] ) : 0,
            'agent'    => isset( $_GET['agent'] ) ? absint( $_GET['agent'] ) : 0,
            'channel'  => isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '',
            'department' => isset( $_GET['department'] ) ? sanitize_key( wp_unslash( $_GET['department'] ) ) : '',
        );
        $departments = function_exists( 'nafcorp_routing_departments' ) ? nafcorp_routing_departments() : array();
        if ( ! isset( $departments[ $filters['department'] ] ) ) {
            $filters['department'] = '';
        }
        $page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        $current = isset( $_GET['conversation'] ) ? absint( $_GET['conversation'] ) : 0;
        $view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $views = nafcorp_inbox_views();
        $view  = isset( $views[ $view ] ) || 'unassigned' === $view ? $view : 'all';
        if ( ! isset( nafcorp_inbox_priorities()[ $filters['priority'] ] ) ) {
            $filters['priority'] = '';
        }

        $per_page = 25;
        $table    = nafcorp_table( 'conversations' );
        $order    = 'waiting' === $view ? 'waiting_since ASC, id ASC' : ( 'unhappy' === $view ? 'rated_at DESC, id DESC' : 'last_message_at DESC, id DESC' );
        list( $where, $values ) = nafcorp_inbox_where( $view, $filters );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, channel, status, handled_by, assignee_id, priority, waiting_since, visitor_name, visitor_email, visitor_phone, last_message, last_message_at, rating, rating_reason FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d",
                array_merge( array( $table ), $values, array( $per_page + 1, ( $page - 1 ) * $per_page ) )
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $has_more = count( $items ) > $per_page;
        $items    = array_slice( $items, 0, $per_page );

        if ( 0 === $current && $items ) {
            $current = (int) $items[0]['id'];
        }

        $conversation = $current > 0 ? nafcorp_inbox_get( $current ) : null;
        $messages     = array();
        if ( $conversation ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, user_id, body, flag, created_at FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT 300', nafcorp_table( 'messages' ), $current ), ARRAY_A );
            foreach ( array_reverse( $rows ) as $row ) {
                $messages[] = nafcorp_inbox_message_view( $row, $conversation );
            }
            if ( ! nafcorp_inbox_mark_seen( $current ) ) {
                wp_die( esc_html__( 'This conversation could not be marked as read. Please try again.', 'plug-chatbot' ) );
            }
        }
        $unread_counts = nafcorp_inbox_unread_counts( wp_list_pluck( $items, 'id' ) );
        if ( is_wp_error( $unread_counts ) ) {
            wp_die( esc_html( $unread_counts->get_error_message() ) );
        }
        foreach ( $items as $index => $item ) {
            $items[ $index ]['unread_count'] = $unread_counts[ (int) $item['id'] ];
        }

        $tags    = nafcorp_inbox_tags();
        $tag_map = array();
        foreach ( $tags as $tag ) {
            $tag_map[ (int) $tag['id'] ] = $tag;
        }
        $colors    = nafcorp_inbox_tag_colors();
        $base_args = array(
            'view'     => $view,
            's'        => $filters['s'],
            'priority' => $filters['priority'],
            'tag'      => $filters['tag'],
            'agent'    => $filters['agent'],
            'channel'  => $filters['channel'],
            'department' => $filters['department'],
        );
        $return    = nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page > 1 ? $page : 0, 'conversation' => $current ) ) );
        $counts    = array(
            'waiting' => nafcorp_inbox_count( 'waiting' ),
            'mine'    => nafcorp_inbox_count( 'mine' ),
        );
        $filtered  = $filters['priority'] || $filters['tag'] || $filters['agent'] || $filters['channel'] || $filters['department'];
        $members   = nafcorp_inbox_team_members();

        // Tags on the listed conversations, in one query.
        $list_tags = array();
        if ( $items && $tag_map ) {
            $ids          = array_map( 'intval', wp_list_pluck( $items, 'id' ) );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $links = (array) $wpdb->get_results( $wpdb->prepare( "SELECT conversation_id, tag_id FROM %i WHERE conversation_id IN ($placeholders)", array_merge( array( nafcorp_table( 'conversation_tags' ) ), $ids ) ), ARRAY_A );
            foreach ( $links as $link ) {
                $list_tags[ (int) $link['conversation_id'] ][] = (int) $link['tag_id'];
            }
        }

        nafcorp_inbox_page_assets( $conversation, $messages );

        nafcorp_app_open_page(
            NAFCORP_INBOX_SLUG,
            array(
                'deleted'        => array( 'success', __( 'Conversation moved to Recently deleted.', 'plug-chatbot' ), nafcorp_trash_undo_link() ),
                'restored'       => array( 'success', __( 'Restored. The conversation is back with all its messages and notes.', 'plug-chatbot' ) ),
                'replied'        => array( 'success', __( 'Reply sent.', 'plug-chatbot' ) ),
                'saved'          => array( 'success', __( 'Saved.', 'plug-chatbot' ) ),
                'taken'          => array( 'success', __( 'You have the chat now. The AI will not answer until you hand it back.', 'plug-chatbot' ) ),
                'returned'       => array( 'success', __( 'The AI is answering this chat again.', 'plug-chatbot' ) ),
                'closed'         => array( 'success', __( 'Conversation closed.', 'plug-chatbot' ) ),
                'reopened'       => array( 'success', __( 'Conversation reopened.', 'plug-chatbot' ) ),
                'note'           => array( 'success', __( 'Note added.', 'plug-chatbot' ) ),
                'summary'        => array( 'success', __( 'AI summary added to the private notes.', 'plug-chatbot' ) ),
                'summary_empty'  => array( 'error', __( 'There is nothing to summarize yet.', 'plug-chatbot' ) ),
                'summary_limit'  => array( 'error', __( 'You have made 20 AI summaries today. Try again tomorrow.', 'plug-chatbot' ) ),
                'summary_failed' => array( 'error', __( 'Your AI service could not write the summary. Check the AI on the Settings page, then try again.', 'plug-chatbot' ) ),
                'invalid'        => array( 'error', __( 'Please check what you entered and try again.', 'plug-chatbot' ) ),
                'away'           => array( 'success', __( 'You are out of office. Your open chats moved to the rest of the team.', 'plug-chatbot' ) ),
                'back'           => array( 'success', __( 'Welcome back. You get new chats again.', 'plug-chatbot' ) ),
                'routing_date'   => array( 'error', __( 'Pick a back-on date after today and within a year.', 'plug-chatbot' ) ),
                'contact_saved'  => array( 'success', __( 'Contact details saved.', 'plug-chatbot' ) ),
                'contact_email'  => array( 'error', __( 'Please enter a valid email address.', 'plug-chatbot' ) ),
                'contact_phone'  => array( 'error', __( 'Please enter a valid phone number (7 to 20 digits).', 'plug-chatbot' ) ),
                'note_edited'    => array( 'success', __( 'Note saved.', 'plug-chatbot' ) ),
                'note_not_yours' => array( 'error', __( 'You can edit only your own notes.', 'plug-chatbot' ) ),
                'wa_sent'        => array( 'success', __( 'Template sent on WhatsApp.', 'plug-chatbot' ) ),
                'wa_failed'      => array( 'error', __( 'The template was not delivered. The reason is shown in the chat.', 'plug-chatbot' ) ),
                'wa_vars'        => array( 'error', __( 'Fill in every value of the template.', 'plug-chatbot' ) ),
                'wa_refreshed'   => array( 'success', __( 'Templates loaded again.', 'plug-chatbot' ) ),
            )
        );
        ?>
        <div class="nafcorp-ib<?php echo $conversation ? '' : ' is-empty'; ?>">
            <section class="nafcorp-ib-list" aria-label="<?php esc_attr_e( 'Conversations', 'plug-chatbot' ); ?>">
                <div class="nafcorp-ib-list-head">
                    <div>
                        <h2><?php esc_html_e( 'Conversations', 'plug-chatbot' ); ?></h2>
                        <p><?php esc_html_e( 'Every chat in one inbox', 'plug-chatbot' ); ?></p>
                    </div>
                    <div class="nafcorp-ib-updated">
                        <?php if ( function_exists( 'nafcorp_routing_render_away' ) ) : ?>
                            <?php nafcorp_routing_render_away(); ?>
                        <?php endif; ?>
                        <button type="button" class="nafcorp-ib-icon-btn nafcorp-ib-alerts" data-inbox-alerts hidden aria-pressed="false" title="<?php esc_attr_e( 'Desktop alerts: Off', 'plug-chatbot' ); ?>">
                            <?php echo wp_kses( nafcorp_app_icon( 'bell', 15 ), nafcorp_kses_ui_allowed() ); ?>
                            <span class="screen-reader-text" data-inbox-alerts-label><?php esc_html_e( 'Desktop alerts: Off', 'plug-chatbot' ); ?></span>
                        </button>
                        <span data-inbox-updated><?php esc_html_e( 'Updated now', 'plug-chatbot' ); ?></span>
                        <a class="nafcorp-ib-icon-btn" href="<?php echo esc_url( $return ); ?>" title="<?php esc_attr_e( 'Refresh', 'plug-chatbot' ); ?>">
                            <?php echo wp_kses( nafcorp_app_icon( 'refresh', 15 ), nafcorp_kses_ui_allowed() ); ?>
                            <span class="screen-reader-text"><?php esc_html_e( 'Refresh', 'plug-chatbot' ); ?></span>
                        </a>
                    </div>
                </div>
                <p class="nafcorp-ib-live" data-inbox-live hidden>
                    <?php esc_html_e( 'New messages arrived.', 'plug-chatbot' ); ?>
                    <a href="<?php echo esc_url( $return ); ?>"><?php esc_html_e( 'Show them', 'plug-chatbot' ); ?></a>
                </p>
                <p class="nafcorp-ib-live" data-inbox-error role="alert" hidden></p>

                <form method="get" class="nafcorp-ib-search" role="search">
                    <input type="hidden" name="page" value="<?php echo esc_attr( NAFCORP_INBOX_SLUG ); ?>">
                    <input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
                    <div class="nafcorp-ib-search-box">
                        <?php echo wp_kses( nafcorp_app_icon( 'search', 15 ), nafcorp_kses_ui_allowed() ); ?>
                        <label class="screen-reader-text" for="nafcorp-conv-search"><?php esc_html_e( 'Search conversations', 'plug-chatbot' ); ?></label>
                        <input type="search" id="nafcorp-conv-search" name="s" value="<?php echo esc_attr( $filters['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone, message', 'plug-chatbot' ); ?>">
                    </div>
                    <details class="nafcorp-ib-filter"<?php echo $filtered ? ' open' : ''; ?>>
                        <summary title="<?php esc_attr_e( 'Filter', 'plug-chatbot' ); ?>">
                            <?php echo wp_kses( nafcorp_app_icon( 'filter', 14 ), nafcorp_kses_ui_allowed() ); ?>
                            <span class="screen-reader-text"><?php esc_html_e( 'Filter by channel, priority, tag or agent', 'plug-chatbot' ); ?></span>
                            <?php if ( $filtered ) : ?>
                                <i class="nafcorp-ib-dot" aria-hidden="true"></i>
                            <?php endif; ?>
                        </summary>
                        <div class="nafcorp-ib-filter-body">
                            <label for="nafcorp-conv-channel"><?php esc_html_e( 'Channel', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-conv-channel" name="channel" data-autosubmit>
                                <option value=""><?php esc_html_e( 'All channels', 'plug-chatbot' ); ?></option>
                                <?php foreach ( nafcorp_inbox_channels() as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['channel'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="nafcorp-conv-priority"><?php esc_html_e( 'Priority', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-conv-priority" name="priority" data-autosubmit>
                                <option value=""><?php esc_html_e( 'Any priority', 'plug-chatbot' ); ?></option>
                                <?php foreach ( nafcorp_inbox_priorities() as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['priority'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="nafcorp-conv-tag"><?php esc_html_e( 'Tag', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-conv-tag" name="tag" data-autosubmit>
                                <option value="0"><?php esc_html_e( 'Any tag', 'plug-chatbot' ); ?></option>
                                <?php foreach ( $tags as $tag ) : ?>
                                    <option value="<?php echo (int) $tag['id']; ?>" <?php selected( $filters['tag'], (int) $tag['id'] ); ?>><?php echo esc_html( $tag['name'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ( $departments ) : ?>
                                <label for="nafcorp-conv-department"><?php esc_html_e( 'Department', 'plug-chatbot' ); ?></label>
                                <select id="nafcorp-conv-department" name="department" data-autosubmit>
                                    <option value=""><?php esc_html_e( 'All departments', 'plug-chatbot' ); ?></option>
                                    <?php foreach ( $departments as $dkey => $dname ) : ?>
                                        <option value="<?php echo esc_attr( $dkey ); ?>" <?php selected( $filters['department'], $dkey ); ?>><?php echo esc_html( $dname ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                            <label for="nafcorp-conv-agent"><?php esc_html_e( 'Assigned to', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-conv-agent" name="agent" data-autosubmit>
                                <option value="0"><?php esc_html_e( 'Anyone', 'plug-chatbot' ); ?></option>
                                <?php foreach ( $members as $member_id => $member_name ) : ?>
                                    <option value="<?php echo (int) $member_id; ?>" <?php selected( $filters['agent'], (int) $member_id ); ?>><?php echo esc_html( $member_name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Apply', 'plug-chatbot' ); ?></button></noscript>
                        </div>
                    </details>
                </form>

                <nav class="nafcorp-ib-pills" aria-label="<?php esc_attr_e( 'Conversation views', 'plug-chatbot' ); ?>">
                    <?php foreach ( $views as $key => $label ) : ?>
                        <a href="<?php echo esc_url( nafcorp_inbox_url( array( 'view' => $key ) ) ); ?>" class="<?php echo esc_attr( $key === $view ? 'is-current' : '' ); ?>"<?php echo $key === $view ? ' aria-current="page"' : ''; ?>>
                            <?php echo esc_html( $label ); ?>
                            <?php if ( ! empty( $counts[ $key ] ) ) : ?>
                                <span class="nafcorp-ib-count<?php echo 'waiting' === $key ? ' is-alert' : ''; ?>"><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <div class="nafcorp-ib-items-wrap">
                    <?php if ( ! $items ) : ?>
                        <div class="nafcorp-ib-empty">
                            <strong>
                                <?php
                                if ( '' !== $filters['s'] || $filtered ) {
                                    esc_html_e( 'No conversations match', 'plug-chatbot' );
                                } elseif ( 'waiting' === $view ) {
                                    esc_html_e( 'Nobody is waiting', 'plug-chatbot' );
                                } elseif ( 'mine' === $view ) {
                                    esc_html_e( 'No open chats assigned to you', 'plug-chatbot' );
                                } elseif ( 'unhappy' === $view ) {
                                    esc_html_e( 'No chats rated Bad', 'plug-chatbot' );
                                } else {
                                    esc_html_e( 'No conversations yet', 'plug-chatbot' );
                                }
                                ?>
                            </strong>
                            <span><?php esc_html_e( 'Chats with your website visitors show here.', 'plug-chatbot' ); ?></span>
                        </div>
                    <?php else : ?>
                        <ul class="nafcorp-ib-items">
                            <?php foreach ( $items as $item ) : ?>
                                <?php
                                $who        = nafcorp_inbox_who( $item );
                                $is_current = (int) $item['id'] === $current;
                                $unread     = (int) $item['unread_count'];
                                $row_classes = array_filter( array( $is_current ? 'is-current' : '', $unread > 0 ? 'has-unread' : '' ) );
                                $unread_label = '';
                                if ( $unread > 0 ) {
                                    /* translators: %s: unread message count. */
                                    $unread_label = sprintf( _n( '%s unread message', '%s unread messages', $unread, 'plug-chatbot' ), number_format_i18n( $unread ) );
                                }
                                list( $state_label, $state_class ) = nafcorp_inbox_state_label( $item );
                                ?>
                                <li class="<?php echo esc_attr( implode( ' ', $row_classes ) ); ?>" data-conversation-id="<?php echo (int) $item['id']; ?>">
                                    <a href="<?php echo esc_url( nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page > 1 ? $page : 0, 'conversation' => (int) $item['id'] ) ) ) ); ?>"<?php echo $is_current ? ' aria-current="true"' : ''; ?>>
                                        <span class="nafcorp-ib-avatar" aria-hidden="true"><?php echo esc_html( nafcorp_inbox_letter( $who ) ); ?><i></i></span>
                                        <span class="nafcorp-ib-item-main">
                                            <span class="nafcorp-ib-item-top">
                                                <strong><?php echo esc_html( $who ); ?></strong>
                                                <span class="nafcorp-ib-unread" data-unread-badge<?php echo $unread > 0 ? ' aria-label="' . esc_attr( $unread_label ) . '"' : ' hidden aria-hidden="true"'; ?>><?php echo $unread > 0 ? esc_html( number_format_i18n( $unread ) ) : ''; ?></span>
                                                <time datetime="<?php echo esc_attr( gmdate( 'c', (int) strtotime( $item['last_message_at'] . ' UTC' ) ) ); ?>" title="<?php echo esc_attr( nafcorp_app_when( $item['last_message_at'] ) ); ?>"><?php echo esc_html( nafcorp_inbox_short_ago( $item['last_message_at'] ) ); ?></time>
                                            </span>
                                            <span class="nafcorp-ib-preview"><?php echo esc_html( $item['last_message'] ); ?></span>
                                            <span class="nafcorp-ib-item-pills">
                                                <span class="nafcorp-ib-state <?php echo esc_attr( $state_class ); ?>">
                                                    <?php if ( 'is-ai' === $state_class ) : ?>
                                                        <?php echo wp_kses( nafcorp_app_icon( 'sparkles', 11 ), nafcorp_kses_ui_allowed() ); ?>
                                                    <?php endif; ?>
                                                    <?php echo esc_html( $state_label ); ?>
                                                </span>
                                                <?php if ( 'bad' === $item['rating'] ) : ?>
                                                    <span class="nafcorp-ib-state is-bad">
                                                        <?php
                                                        $bad_reason = nafcorp_csat_reasons()[ $item['rating_reason'] ] ?? '';
                                                        /* translators: %s: reason such as "Wrong answer". */
                                                        echo esc_html( '' !== $bad_reason ? sprintf( __( 'Rated Bad: %s', 'plug-chatbot' ), $bad_reason ) : __( 'Rated Bad', 'plug-chatbot' ) );
                                                        ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ( in_array( $item['priority'], array( 'high', 'urgent' ), true ) ) : ?>
                                                    <span class="nafcorp-ib-state is-<?php echo esc_attr( $item['priority'] ); ?>"><?php echo esc_html( nafcorp_inbox_priorities()[ $item['priority'] ] ); ?></span>
                                                <?php endif; ?>
                                                <?php foreach ( $list_tags[ (int) $item['id'] ] ?? array() as $tag_id ) : ?>
                                                    <?php if ( isset( $tag_map[ $tag_id ] ) ) : ?>
                                                        <span class="nafcorp-ui-tag" style="--tag:<?php echo esc_attr( $colors[ $tag_map[ $tag_id ]['color'] ] ?? $colors['blue'] ); ?>"><?php echo esc_html( $tag_map[ $tag_id ]['name'] ); ?></span>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </span>
                                        </span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ( $page > 1 || $has_more ) : ?>
                            <nav class="nafcorp-ib-pages" aria-label="<?php esc_attr_e( 'Pages', 'plug-chatbot' ); ?>">
                                <?php if ( $page > 1 ) : ?>
                                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page - 1 ) ) ) ); ?>">&larr; <?php esc_html_e( 'Newer', 'plug-chatbot' ); ?></a>
                                <?php endif; ?>
                                <?php if ( $has_more ) : ?>
                                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Older', 'plug-chatbot' ); ?> &rarr;</a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ( ! $conversation ) : ?>
                <section class="nafcorp-ib-thread">
                    <div class="nafcorp-ib-empty is-center">
                        <?php echo wp_kses( nafcorp_app_icon( 'messageCircle', 28 ), nafcorp_kses_ui_allowed() ); ?>
                        <strong><?php esc_html_e( 'Choose a conversation to read it.', 'plug-chatbot' ); ?></strong>
                    </div>
                </section>
            <?php else : ?>
                <?php
                $who      = nafcorp_inbox_who( $conversation );
                $is_team  = 'team' === $conversation['handled_by'];
                $is_open  = 'open' === $conversation['status'];
                $conv_id  = (int) $conversation['id'];
                $replies  = nafcorp_inbox_saved_replies();
                $on       = nafcorp_inbox_conversation_tag_ids( $conv_id );
                $settings = get_option( 'nafcorp_ai_intake_settings', array() );
                $bot      = '' !== (string) ( $settings['bot_name'] ?? '' ) ? (string) $settings['bot_name'] : __( 'AI Assistant', 'plug-chatbot' );
                ?>
                <section class="nafcorp-ib-thread" aria-label="<?php esc_attr_e( 'Conversation', 'plug-chatbot' ); ?>">
                    <div class="nafcorp-ib-thread-head">
                        <span class="nafcorp-ib-avatar is-brand" aria-hidden="true"><?php echo esc_html( nafcorp_inbox_letter( $who ) ); ?><i></i></span>
                        <div class="nafcorp-ib-thread-title">
                            <h2><?php echo esc_html( $who ); ?></h2>
                            <p>
                                <?php
                                $where_from = function_exists( 'nafcorp_conversation_channel_label' ) ? nafcorp_conversation_channel_label( $conversation ) : ( function_exists( 'nafcorp_channel_label' ) ? nafcorp_channel_label( (string) ( $conversation['channel'] ?? 'website' ) ) : __( 'Website', 'plug-chatbot' ) );
                                /* translators: 1: Website, Website and WhatsApp, WhatsApp, Messenger or Instagram, 2: chatbot name. */
                                echo esc_html( sprintf( __( '%1$s chat · %2$s', 'plug-chatbot' ), $where_from, $bot ) );
                                ?>
                                · <span data-inbox-state><?php echo esc_html( ! $is_open ? __( 'Closed', 'plug-chatbot' ) : ( $is_team ? __( 'Team is answering', 'plug-chatbot' ) : __( 'AI is answering', 'plug-chatbot' ) ) ); ?></span>
                            </p>
                        </div>
                        <div class="nafcorp-ib-thread-actions">
                            <?php if ( $is_team ) : ?>
                                <?php nafcorp_inbox_action_form( 'return', $conv_id, $return ); ?>
                                    <button type="submit" class="nafcorp-ib-btn"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Return to AI', 'plug-chatbot' ); ?></button>
                                </form>
                            <?php else : ?>
                                <?php nafcorp_inbox_action_form( 'takeover', $conv_id, $return ); ?>
                                    <button type="submit" class="nafcorp-ib-btn is-primary"><?php esc_html_e( 'Take over', 'plug-chatbot' ); ?></button>
                                </form>
                            <?php endif; ?>
                            <?php nafcorp_inbox_action_form( $is_open ? 'close' : 'reopen', $conv_id, $return ); ?>
                                <button type="submit" class="nafcorp-ib-btn"><?php echo $is_open ? esc_html__( 'Close', 'plug-chatbot' ) : esc_html__( 'Reopen', 'plug-chatbot' ); ?></button>
                            </form>
                            <?php if ( nafcorp_is_chat_manager() ) : ?>
                            <?php nafcorp_inbox_action_form( 'delete', $conv_id, nafcorp_inbox_url( $base_args ), 'nafcorp-ui-inline-form', __( 'Delete this conversation? It moves to Recently deleted, where you can restore it for 30 days.', 'plug-chatbot' ) ); ?>
                                <button type="submit" class="nafcorp-ib-icon-btn is-danger" title="<?php esc_attr_e( 'Delete', 'plug-chatbot' ); ?>">
                                    <?php echo wp_kses( nafcorp_app_icon( 'trash', 15 ), nafcorp_kses_ui_allowed() ); ?>
                                    <span class="screen-reader-text"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></span>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="nafcorp-ib-tags">
                        <?php foreach ( $on as $tag_id ) : ?>
                            <?php if ( isset( $tag_map[ $tag_id ] ) ) : ?>
                                <span class="nafcorp-ui-tag" style="--tag:<?php echo esc_attr( $colors[ $tag_map[ $tag_id ]['color'] ] ?? $colors['blue'] ); ?>"><?php echo esc_html( $tag_map[ $tag_id ]['name'] ); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <details class="nafcorp-ib-tag-menu">
                            <summary><?php echo wp_kses( nafcorp_app_icon( 'plus', 12 ), nafcorp_kses_ui_allowed() ); ?> <?php echo $on ? esc_html__( 'Edit tags', 'plug-chatbot' ) : esc_html__( 'Add tag', 'plug-chatbot' ); ?></summary>
                            <div class="nafcorp-ib-tag-pop">
                                <?php nafcorp_inbox_action_form( 'tags', $conv_id, $return, 'nafcorp-ui-tag-form' ); ?>
                                    <?php if ( $tags ) : ?>
                                        <div class="nafcorp-ui-tag-picks">
                                            <?php foreach ( $tags as $tag ) : ?>
                                                <label class="nafcorp-ui-tag-pick" style="--tag:<?php echo esc_attr( $colors[ $tag['color'] ] ?? $colors['blue'] ); ?>">
                                                    <input type="checkbox" name="tag_ids[]" value="<?php echo (int) $tag['id']; ?>" <?php checked( in_array( (int) $tag['id'], $on, true ) ); ?> data-autosubmit>
                                                    <span><?php echo esc_html( $tag['name'] ); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="nafcorp-ib-tag-new">
                                        <label class="screen-reader-text" for="nafcorp-new-tag"><?php esc_html_e( 'New tag', 'plug-chatbot' ); ?></label>
                                        <input type="text" id="nafcorp-new-tag" name="new_tag" maxlength="40" placeholder="<?php esc_attr_e( 'New tag, for example Refund', 'plug-chatbot' ); ?>">
                                        <button type="submit" class="nafcorp-ib-btn"><?php echo $tags ? esc_html__( 'Save', 'plug-chatbot' ) : esc_html__( 'Add', 'plug-chatbot' ); ?></button>
                                    </div>
                                    <?php if ( nafcorp_is_chat_manager() ) : ?>
                                    <a class="nafcorp-ib-small-link" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'tags' ) ) ); ?>"><?php esc_html_e( 'Manage tags', 'plug-chatbot' ); ?></a>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </details>
                    </div>

                    <ol class="nafcorp-ib-messages" data-inbox-thread aria-live="polite">
                        <?php foreach ( $messages as $message ) : ?>
                            <?php nafcorp_inbox_render_message( $message ); ?>
                        <?php endforeach; ?>
                    </ol>

                    <p class="nafcorp-ib-typing" data-inbox-typing hidden><span aria-hidden="true"><i></i><i></i><i></i></span> <?php esc_html_e( 'The visitor is typing…', 'plug-chatbot' ); ?></p>

                    <?php if ( $is_open && nafcorp_wa_window_closed( $conversation ) ) : ?>
                        <?php nafcorp_wa_render_template_box( $conversation, $return ); ?>
                    <?php endif; ?>

                    <?php nafcorp_inbox_action_form( 'reply', $conv_id, $return, 'nafcorp-ui-reply nafcorp-ib-composer' ); ?>
                        <?php if ( ! $is_team ) : ?>
                            <p class="nafcorp-ui-reply-hint"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'This is an AI conversation. Sending a reply takes the chat over from the AI.', 'plug-chatbot' ); ?></p>
                        <?php endif; ?>
                        <div class="nafcorp-ib-composer-box">
                            <label class="screen-reader-text" for="nafcorp-reply-body"><?php esc_html_e( 'Your reply', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-reply-body" name="body" rows="2" maxlength="<?php echo (int) NAFCORP_INBOX_REPLY_MAX; ?>" placeholder="<?php esc_attr_e( 'Write a reply. Type / for saved replies. Ctrl+Enter sends.', 'plug-chatbot' ); ?>" required></textarea>
                            <div class="nafcorp-ui-reply-bar">
                                <div class="nafcorp-ui-saved-replies" data-saved-replies>
                                    <button type="button" class="nafcorp-ib-btn is-quiet" aria-expanded="false" aria-controls="nafcorp-saved-list" data-saved-toggle><?php echo wp_kses( nafcorp_app_icon( 'zap', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Saved replies', 'plug-chatbot' ); ?></button>
                                    <div class="nafcorp-ui-saved-menu" id="nafcorp-saved-list" hidden>
                                        <?php if ( ! $replies ) : ?>
                                            <p class="nafcorp-ui-help"><?php esc_html_e( 'No saved replies yet.', 'plug-chatbot' ); ?><?php if ( nafcorp_is_chat_manager() ) : ?> <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'replies' ) ) ); ?>"><?php esc_html_e( 'Add one', 'plug-chatbot' ); ?></a><?php endif; ?></p>
                                        <?php else : ?>
                                            <ul role="listbox" aria-label="<?php esc_attr_e( 'Saved replies', 'plug-chatbot' ); ?>">
                                                <?php foreach ( $replies as $reply ) : ?>
                                                    <li><button type="button" role="option" data-reply-body="<?php echo esc_attr( $reply['body'] ); ?>"><strong><?php echo esc_html( $reply['title'] ); ?></strong><span><?php echo esc_html( wp_html_excerpt( $reply['body'], 90, '…' ) ); ?></span></button></li>
                                                <?php endforeach; ?>
                                            </ul>
                                            <?php if ( nafcorp_is_chat_manager() ) : ?>
                                            <p class="nafcorp-ui-saved-manage"><a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'replies' ) ) ); ?>"><?php esc_html_e( 'Manage saved replies', 'plug-chatbot' ); ?></a></p>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="nafcorp-ui-reply-status" data-reply-status role="status"></span>
                                <button type="submit" class="nafcorp-ib-btn is-primary"><?php echo wp_kses( nafcorp_app_icon( 'send', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Send', 'plug-chatbot' ); ?></button>
                            </div>
                        </div>
                    </form>
                </section>

                <?php nafcorp_inbox_render_customer( $conversation, $return, $bot ); ?>
            <?php endif; ?>
        </div>
        <?php
        nafcorp_app_close_page();
    }
}

/* ------------------------------------------------------------------ customer panel */

if ( ! function_exists( 'nafcorp_inbox_render_customer' ) ) {
    function nafcorp_inbox_render_customer( $conversation, $return, $bot = '' ) {
        global $wpdb;
        $conv_id = (int) $conversation['id'];
        $who     = nafcorp_inbox_who( $conversation );
        $is_team = 'team' === $conversation['handled_by'];
        $is_open = 'open' === $conversation['status'];
        $members = nafcorp_inbox_team_members();
        $notes   = nafcorp_inbox_notes( $conv_id );
        $lead    = null;
        if ( (int) $conversation['lead_id'] > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'leads' ), (int) $conversation['lead_id'] ), ARRAY_A );
        }
        $key     = (string) $conversation['visitor_key'];
        $facts   = ( '' !== $key && function_exists( 'nafcorp_memory_facts' ) ) ? nafcorp_memory_facts( $key ) : array();
        $consent = ( '' !== $key && function_exists( 'nafcorp_memory_row' ) ) ? nafcorp_memory_row( $key ) : null;
        $consent = $consent ? (string) $consent['consent'] : '';

        // Earlier chats from the same browser or email.
        $past = array();
        if ( '' !== $key || '' !== (string) $conversation['visitor_email'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $past = (array) $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, first_question, last_message_at, status FROM %i WHERE id <> %d AND message_count > 0 AND ( ( visitor_key <> %s AND visitor_key = %s ) OR ( visitor_email <> %s AND visitor_email = %s ) ) ORDER BY last_message_at DESC LIMIT 5',
                    nafcorp_table( 'conversations' ),
                    $conv_id,
                    '',
                    $key,
                    '',
                    (string) $conversation['visitor_email']
                ),
                ARRAY_A
            );
        }
        list( $state_label, $state_class ) = nafcorp_inbox_state_label( $conversation );
        $context = array_filter(
            array(
                __( 'Chatbot', 'plug-chatbot' )  => $bot,
                __( 'Channel', 'plug-chatbot' )  => function_exists( 'nafcorp_conversation_channel_label' ) ? nafcorp_conversation_channel_label( $conversation ) : ( function_exists( 'nafcorp_channel_label' ) ? nafcorp_channel_label( (string) ( $conversation['channel'] ?? 'website' ) ) : '' ),
                __( 'Started', 'plug-chatbot' )  => nafcorp_app_when( $conversation['created_at'] ),
                __( 'Messages', 'plug-chatbot' ) => number_format_i18n( (int) $conversation['message_count'] ),
                __( 'Language', 'plug-chatbot' ) => strtoupper( (string) $conversation['language'] ),
                __( 'Country', 'plug-chatbot' )  => (string) $conversation['country'],
                __( 'Visitor', 'plug-chatbot' )  => ! empty( $conversation['is_returning'] ) ? __( 'Returning', 'plug-chatbot' ) : __( 'New', 'plug-chatbot' ),
            )
        );
        $notes_return = $return;
        ?>
        <aside class="nafcorp-ib-side nafcorp-ui-inbox-customer" aria-label="<?php esc_attr_e( 'Customer', 'plug-chatbot' ); ?>">
            <div class="nafcorp-ib-profile">
                <span class="nafcorp-ib-avatar is-brand is-large" aria-hidden="true"><?php echo esc_html( nafcorp_inbox_letter( $who ) ); ?><i></i></span>
                <strong><?php echo esc_html( $who ); ?> <span class="nafcorp-ib-mini <?php echo esc_attr( $is_team ? 'is-team' : 'is-ai' ); ?>"><?php echo $is_team ? esc_html__( 'Team', 'plug-chatbot' ) : esc_html__( 'AI', 'plug-chatbot' ); ?></span></strong>
                <span>
                    <?php
                    /* translators: %s: Website, Website and WhatsApp, WhatsApp, Messenger or Instagram. */
                    echo esc_html( sprintf( __( '%s chat', 'plug-chatbot' ), function_exists( 'nafcorp_conversation_channel_label' ) ? nafcorp_conversation_channel_label( $conversation ) : ( function_exists( 'nafcorp_channel_label' ) ? nafcorp_channel_label( (string) ( $conversation['channel'] ?? 'website' ) ) : __( 'Website', 'plug-chatbot' ) ) ) );
                    ?>
                </span>
            </div>

            <div class="nafcorp-ib-contact">
                <?php if ( '' !== (string) $conversation['visitor_email'] ) : ?>
                    <a class="nafcorp-ib-field" href="<?php echo esc_url( 'mailto:' . $conversation['visitor_email'] ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'mail', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php echo esc_html( $conversation['visitor_email'] ); ?></a>
                <?php else : ?>
                    <span class="nafcorp-ib-field is-empty"><?php echo wp_kses( nafcorp_app_icon( 'mail', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'No email address', 'plug-chatbot' ); ?></span>
                <?php endif; ?>
                <?php if ( '' !== (string) $conversation['visitor_phone'] ) : ?>
                    <a class="nafcorp-ib-field" href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $conversation['visitor_phone'] ) ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'phone', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php echo esc_html( $conversation['visitor_phone'] ); ?></a>
                <?php else : ?>
                    <span class="nafcorp-ib-field is-empty"><?php echo wp_kses( nafcorp_app_icon( 'phone', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'No phone number', 'plug-chatbot' ); ?></span>
                <?php endif; ?>
                <details class="nafcorp-ib-edit">
                    <summary><?php esc_html_e( 'Edit contact details', 'plug-chatbot' ); ?></summary>
                    <?php nafcorp_inbox_action_form( 'contact', (int) $conversation['id'], $return, 'nafcorp-ib-edit-form' ); ?>
                        <label for="nafcorp-contact-email"><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></label>
                        <input type="email" id="nafcorp-contact-email" name="email" maxlength="190" value="<?php echo esc_attr( $conversation['visitor_email'] ); ?>" placeholder="<?php esc_attr_e( 'name@example.com', 'plug-chatbot' ); ?>">
                        <label for="nafcorp-contact-phone"><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></label>
                        <input type="tel" id="nafcorp-contact-phone" name="phone" maxlength="40" value="<?php echo esc_attr( $conversation['visitor_phone'] ); ?>" placeholder="<?php esc_attr_e( '+1 555 123 4567', 'plug-chatbot' ); ?>">
                        <p class="nafcorp-ib-sub"><?php esc_html_e( 'The lead from this chat is updated too. Leave a box empty to remove it.', 'plug-chatbot' ); ?></p>
                        <p><button type="submit" class="nafcorp-ib-btn is-primary is-small"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></p>
                    </form>
                </details>
            </div>

            <div class="nafcorp-ib-section">
                <span class="nafcorp-ib-label"><?php esc_html_e( 'Status', 'plug-chatbot' ); ?></span>
                <span class="nafcorp-ib-state is-big <?php echo esc_attr( $state_class ); ?>"><?php echo esc_html( $state_label ); ?></span>
            </div>

            <?php if ( null !== $conversation['waiting_since'] && $is_open ) : ?>
                <div class="nafcorp-ib-section is-note is-waiting">
                    <span class="nafcorp-ib-label"><?php echo wp_kses( nafcorp_app_icon( 'clock', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Waiting for a person', 'plug-chatbot' ); ?></span>
                    <p>
                        <?php
                        /* translators: %s: how long ago. */
                        echo esc_html( sprintf( __( 'The visitor has been waiting since %s. Reply to answer them.', 'plug-chatbot' ), nafcorp_app_ago( $conversation['waiting_since'] ) ) );
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if ( ! $is_team ) : ?>
                <div class="nafcorp-ib-section is-note">
                    <span class="nafcorp-ib-label is-brand"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Handled by the chatbot', 'plug-chatbot' ); ?></span>
                    <p><?php esc_html_e( 'Nobody has taken this chat over, so the AI is answering.', 'plug-chatbot' ); ?></p>
                    <p class="nafcorp-ib-sub"><?php esc_html_e( 'Take over or send a reply to answer the visitor yourself. Then you can assign it and set the priority here.', 'plug-chatbot' ); ?></p>
                </div>
            <?php else : ?>
                <div class="nafcorp-ib-section">
                    <?php nafcorp_inbox_action_form( 'assign', $conv_id, $return, 'nafcorp-ib-select-form' ); ?>
                        <label class="nafcorp-ib-label" for="nafcorp-assign"><?php esc_html_e( 'Assigned agent', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-assign" name="assignee_id" data-autosubmit>
                            <option value="0"><?php esc_html_e( 'Unassigned', 'plug-chatbot' ); ?></option>
                            <?php foreach ( $members as $member_id => $member_name ) : ?>
                                <option value="<?php echo (int) $member_id; ?>" <?php selected( (int) $conversation['assignee_id'], $member_id ); ?>><?php echo esc_html( get_current_user_id() === $member_id ? sprintf( /* translators: %s: your name. */ __( '%s (you)', 'plug-chatbot' ), $member_name ) : $member_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="nafcorp-ib-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
                    </form>
                </div>
                <?php $departments = function_exists( 'nafcorp_routing_departments' ) ? nafcorp_routing_departments() : array(); ?>
                <?php if ( $departments ) : ?>
                    <div class="nafcorp-ib-section">
                        <?php nafcorp_inbox_action_form( 'department', $conv_id, $return, 'nafcorp-ib-select-form' ); ?>
                            <label class="nafcorp-ib-label" for="nafcorp-department"><?php esc_html_e( 'Department', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-department" name="department" data-autosubmit>
                                <option value=""><?php esc_html_e( 'No department', 'plug-chatbot' ); ?></option>
                                <?php foreach ( $departments as $dkey => $dname ) : ?>
                                    <option value="<?php echo esc_attr( $dkey ); ?>" <?php selected( (string) ( $conversation['department'] ?? '' ), $dkey ); ?>><?php echo esc_html( $dname ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button type="submit" class="nafcorp-ib-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
                        </form>
                    </div>
                <?php endif; ?>
                <div class="nafcorp-ib-section">
                    <?php nafcorp_inbox_action_form( 'priority', $conv_id, $return, 'nafcorp-ib-select-form' ); ?>
                        <label class="nafcorp-ib-label" for="nafcorp-priority"><?php esc_html_e( 'Priority', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-priority" name="priority" data-autosubmit>
                            <?php foreach ( nafcorp_inbox_priorities() as $pkey => $plabel ) : ?>
                                <option value="<?php echo esc_attr( $pkey ); ?>" <?php selected( $conversation['priority'], $pkey ); ?>><?php echo esc_html( $plabel ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="nafcorp-ib-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
                    </form>
                </div>
            <?php endif; ?>

            <div class="nafcorp-ib-section" id="nafcorp-notes">
                <div class="nafcorp-ib-heading">
                    <span class="nafcorp-ib-label is-brand"><?php echo wp_kses( nafcorp_app_icon( 'lock', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Private notes', 'plug-chatbot' ); ?></span>
                    <?php nafcorp_inbox_action_form( 'summary', $conv_id, $notes_return, 'nafcorp-ui-inline-form nafcorp-ui-summary-form' ); ?>
                        <button type="submit" class="nafcorp-ib-link" title="<?php esc_attr_e( 'Let the AI read this chat and save a short summary for your team as a note.', 'plug-chatbot' ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 12 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Write an AI summary', 'plug-chatbot' ); ?></button>
                    </form>
                </div>
                <p class="nafcorp-ib-sub"><?php esc_html_e( 'Only your team can see these notes. Customers never see them.', 'plug-chatbot' ); ?></p>
                <?php nafcorp_inbox_action_form( 'note', $conv_id, $notes_return, 'nafcorp-ui-note-form nafcorp-ib-note-form' ); ?>
                    <label class="screen-reader-text" for="nafcorp-note-body"><?php esc_html_e( 'Add a note for your team', 'plug-chatbot' ); ?></label>
                    <textarea id="nafcorp-note-body" name="body" rows="3" maxlength="<?php echo (int) NAFCORP_INBOX_NOTE_MAX; ?>" placeholder="<?php esc_attr_e( 'Add a note for your team…', 'plug-chatbot' ); ?>" required></textarea>
                    <p><button type="submit" class="nafcorp-ib-btn is-primary is-small"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></p>
                </form>
                <?php if ( ! $notes ) : ?>
                    <p class="nafcorp-ib-sub"><?php esc_html_e( 'No notes yet.', 'plug-chatbot' ); ?></p>
                <?php else : ?>
                    <ul class="nafcorp-ib-notes">
                        <?php foreach ( $notes as $note ) : ?>
                            <li>
                                <div class="nafcorp-ib-note-top">
                                    <strong><?php echo esc_html( 0 === (int) $note['user_id'] ? __( 'Automatic routing', 'plug-chatbot' ) : ( $members[ (int) $note['user_id'] ] ?? nafcorp_inbox_agent_name( (int) $note['user_id'] ) ) ); ?></strong>
                                    <time><?php echo esc_html( nafcorp_app_ago( $note['created_at'] ) ); ?></time>
                                    <?php nafcorp_inbox_action_form( 'delete_note', $conv_id, $notes_return, 'nafcorp-ui-inline-form', __( 'Delete this note?', 'plug-chatbot' ) ); ?>
                                        <input type="hidden" name="note_id" value="<?php echo (int) $note['id']; ?>">
                                        <button type="submit" class="nafcorp-ib-link is-danger"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                                    </form>
                                </div>
                                <p><?php echo nl2br( esc_html( $note['body'] ) ); ?><?php if ( ! empty( $note['updated_at'] ) ) : ?> <span class="nafcorp-ib-edited" title="<?php echo esc_attr( wp_date( 'M j, g:i A', (int) strtotime( $note['updated_at'] . ' UTC' ) ) ); ?>"><?php esc_html_e( '(edited)', 'plug-chatbot' ); ?></span><?php endif; ?></p>
                                <?php if ( 0 !== (int) $note['user_id'] && nafcorp_inbox_can_edit_note( $note ) ) : ?>
                                    <details class="nafcorp-ib-edit">
                                        <summary><?php esc_html_e( 'Edit', 'plug-chatbot' ); ?></summary>
                                        <?php nafcorp_inbox_action_form( 'edit_note', $conv_id, $notes_return, 'nafcorp-ib-edit-form' ); ?>
                                            <input type="hidden" name="note_id" value="<?php echo (int) $note['id']; ?>">
                                            <label class="screen-reader-text" for="nafcorp-note-edit-<?php echo (int) $note['id']; ?>"><?php esc_html_e( 'Edit note', 'plug-chatbot' ); ?></label>
                                            <textarea id="nafcorp-note-edit-<?php echo (int) $note['id']; ?>" name="body" rows="3" maxlength="<?php echo (int) NAFCORP_INBOX_NOTE_MAX; ?>" required><?php echo esc_textarea( $note['body'] ); ?></textarea>
                                            <p><button type="submit" class="nafcorp-ib-btn is-primary is-small"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></p>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <?php if ( $lead ) : ?>
                <?php
                $band  = nafcorp_lead_band( (int) $lead['score'], (string) $lead['qualification'] );
                $bands = array(
                    'hot'  => __( 'Hot', 'plug-chatbot' ),
                    'warm' => __( 'Warm', 'plug-chatbot' ),
                    'cold' => __( 'Cold', 'plug-chatbot' ),
                );
                ?>
                <div class="nafcorp-ib-section">
                    <div class="nafcorp-ib-heading">
                        <span class="nafcorp-ib-label"><?php esc_html_e( 'Lead', 'plug-chatbot' ); ?></span>
                        <span class="nafcorp-ui-score is-<?php echo esc_attr( $band ); ?>"><?php echo esc_html( $bands[ $band ] ); ?> <b><?php echo esc_html( number_format_i18n( (int) $lead['score'] ) ); ?></b></span>
                    </div>
                    <div class="nafcorp-ib-rows">
                        <?php foreach ( array( 'budget' => __( 'Budget', 'plug-chatbot' ), 'timeline' => __( 'When', 'plug-chatbot' ), 'need' => __( 'Need', 'plug-chatbot' ) ) as $lkey => $llabel ) : ?>
                            <?php if ( ! empty( $lead[ $lkey ] ) ) : ?>
                                <div><span><?php echo esc_html( $llabel ); ?></span><b><?php echo esc_html( $lead[ $lkey ] ); ?></b></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <?php if ( nafcorp_is_chat_manager() ) : ?>
                    <a class="nafcorp-ib-small-link" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-leads', array( 's' => $lead['email'] ) ) ); ?>"><?php esc_html_e( 'Open in Leads', 'plug-chatbot' ); ?> &rarr;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php nafcorp_visitor_appointments_render( nafcorp_visitor_appointments( (int) $conversation['id'], (string) $conversation['visitor_email'] ), 'nafcorp-ib-section' ); ?>

            <?php $chat_actions = function_exists( 'nafcorp_action_log_rows' ) ? nafcorp_action_log_rows( (int) $conversation['id'], 10 ) : array(); ?>
            <?php if ( $chat_actions ) : ?>
                <div class="nafcorp-ib-section">
                    <span class="nafcorp-ib-label"><?php esc_html_e( 'Actions', 'plug-chatbot' ); ?></span>
                    <?php nafcorp_action_log_render( $chat_actions ); ?>
                </div>
            <?php endif; ?>

            <?php $chat_summary = function_exists( 'nafcorp_convmem_get' ) ? nafcorp_convmem_get( (int) $conversation['id'] ) : null; ?>
            <?php if ( $chat_summary ) : ?>
                <div class="nafcorp-ib-section">
                    <span class="nafcorp-ib-label"><?php esc_html_e( 'Chat summary', 'plug-chatbot' ); ?></span>
                    <p class="nafcorp-ib-summary"><?php echo nl2br( esc_html( $chat_summary['summary'] ) ); ?></p>
                    <span class="nafcorp-ui-muted"><?php esc_html_e( 'Written for the chatbot by your AI service.', 'plug-chatbot' ); ?></span>
                </div>
            <?php endif; ?>

            <?php if ( $facts ) : ?>
                <div class="nafcorp-ib-section">
                    <span class="nafcorp-ib-label"><?php esc_html_e( 'The chatbot remembers', 'plug-chatbot' ); ?></span>
                    <div class="nafcorp-ib-rows">
                        <?php foreach ( $facts as $type => $value ) : ?>
                            <div><span><?php echo esc_html( nafcorp_memory_fact_types()[ $type ]['label'] ?? $type ); ?></span><b><?php echo esc_html( nafcorp_memory_fact_display( $type, (string) $value ) ); ?></b></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="nafcorp-ib-section">
                <span class="nafcorp-ib-label"><?php esc_html_e( 'History', 'plug-chatbot' ); ?></span>
                <p class="nafcorp-ib-history">
                    <b><?php echo esc_html( number_format_i18n( count( $past ) + 1 ) ); ?></b>
                    <span>
                        <?php
                        echo esc_html(
                            $past
                                /* translators: %d: number of earlier chats. */
                                ? sprintf( _n( 'chats · %d earlier chat', 'chats · %d earlier chats', count( $past ), 'plug-chatbot' ), count( $past ) )
                                : __( 'chat · this one', 'plug-chatbot' )
                        );
                        ?>
                    </span>
                </p>
                <?php if ( $past ) : ?>
                    <ul class="nafcorp-ib-past">
                        <?php foreach ( $past as $row ) : ?>
                            <li>
                                <a href="<?php echo esc_url( nafcorp_inbox_url( array( 'conversation' => (int) $row['id'] ) ) ); ?>"><?php echo esc_html( '' !== $row['first_question'] ? wp_html_excerpt( $row['first_question'], 60, '…' ) : __( 'Conversation', 'plug-chatbot' ) ); ?></a>
                                <span><?php echo esc_html( nafcorp_inbox_short_ago( $row['last_message_at'] ) ); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <?php if ( '' !== (string) $conversation['rating'] && isset( nafcorp_csat_score_labels()[ $conversation['rating'] ] ) ) : ?>
                <div class="nafcorp-ib-section nafcorp-ib-rating">
                    <span class="nafcorp-ib-label"><?php esc_html_e( 'Visitor rating', 'plug-chatbot' ); ?></span>
                    <div class="nafcorp-ib-rows">
                        <div><span><?php esc_html_e( 'Rating', 'plug-chatbot' ); ?></span><b class="nafcorp-ib-score is-<?php echo esc_attr( $conversation['rating'] ); ?>"><?php echo esc_html( nafcorp_csat_score_labels()[ $conversation['rating'] ] ); ?></b></div>
                        <?php if ( isset( nafcorp_csat_reasons()[ $conversation['rating_reason'] ] ) ) : ?>
                            <div><span><?php esc_html_e( 'Reason', 'plug-chatbot' ); ?></span><b><?php echo esc_html( nafcorp_csat_reasons()[ $conversation['rating_reason'] ] ); ?></b></div>
                        <?php endif; ?>
                        <div><span><?php esc_html_e( 'Handled by', 'plug-chatbot' ); ?></span><b><?php echo 'team' === $conversation['rating_by'] ? esc_html__( 'Team', 'plug-chatbot' ) : esc_html__( 'AI', 'plug-chatbot' ); ?></b></div>
                        <?php if ( ! empty( $conversation['rated_at'] ) ) : ?>
                            <div><span><?php esc_html_e( 'Rated', 'plug-chatbot' ); ?></span><b><?php echo esc_html( nafcorp_app_when( $conversation['rated_at'] ) ); ?></b></div>
                        <?php endif; ?>
                    </div>
                    <?php if ( '' !== (string) $conversation['rating_comment'] ) : ?>
                        <blockquote class="nafcorp-ib-rating-comment"><?php echo esc_html( $conversation['rating_comment'] ); ?></blockquote>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="nafcorp-ib-section">
                <span class="nafcorp-ib-label"><?php esc_html_e( 'Context', 'plug-chatbot' ); ?></span>
                <div class="nafcorp-ib-rows">
                    <?php if ( '' !== (string) $conversation['source_url'] ) : ?>
                        <div><span><?php esc_html_e( 'Source page', 'plug-chatbot' ); ?></span><a href="<?php echo esc_url( $conversation['source_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( nafcorp_app_path( $conversation['source_url'] ) ); ?></a></div>
                    <?php endif; ?>
                    <?php foreach ( $context as $label => $value ) : ?>
                        <div><span><?php echo esc_html( $label ); ?></span><b><?php echo esc_html( $value ); ?></b></div>
                    <?php endforeach; ?>
                    <div><span><?php esc_html_e( 'Consent', 'plug-chatbot' ); ?></span><b class="<?php echo 'granted' === $consent ? 'is-yes' : ''; ?>"><?php echo 'granted' === $consent ? esc_html__( 'Given', 'plug-chatbot' ) : ( 'declined' === $consent ? esc_html__( 'Declined', 'plug-chatbot' ) : esc_html__( 'Not recorded', 'plug-chatbot' ) ); ?></b></div>
                </div>
            </div>
        </aside>
        <?php
    }
}

/* ------------------------------------------------------------------ assets */

if ( ! function_exists( 'nafcorp_inbox_page_assets' ) ) {
    function nafcorp_inbox_page_assets( $conversation, $messages ) {
        $file = dirname( __DIR__, 2 ) . '/assets/js/admin-inbox.js';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-inbox', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-inbox.js', array(), $ver, true );
        $last = $messages ? (int) end( $messages )['id'] : 0;
        wp_localize_script(
            'nafcorp-admin-inbox',
            'nafcorpInbox',
            array(
                'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
                'nonce'        => wp_create_nonce( 'nafcorp_inbox' ),
                'conversation' => $conversation ? (int) $conversation['id'] : 0,
                'lastId'       => $last,
                'since'        => nafcorp_inbox_latest_activity(),
                'interval'     => 5000,
                'waitingSince' => function_exists( 'nafcorp_inbox_waiting_latest' ) ? (string) ( nafcorp_inbox_waiting_latest()['since'] ?? '' ) : '',
                'chatUrl'      => nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'view' => 'waiting' ) ),
                'text'         => array(
                    'sending' => __( 'Sending…', 'plug-chatbot' ),
                    'sent'    => __( 'Sent', 'plug-chatbot' ),
                    'failed'  => __( 'Not sent. Try again.', 'plug-chatbot' ),
                    'team'    => __( 'Team is answering', 'plug-chatbot' ),
                    'ai'      => __( 'AI is answering', 'plug-chatbot' ),
                    'closed'  => __( 'Closed', 'plug-chatbot' ),
                    'summarizing' => __( 'Writing the summary…', 'plug-chatbot' ),
                    'updatedNow'  => __( 'Updated now', 'plug-chatbot' ),
                    /* translators: %d: minutes. */
                    'updatedAgo'  => __( 'Updated %dm ago', 'plug-chatbot' ),
                    'alertsOn'    => __( 'Desktop alerts: On', 'plug-chatbot' ),
                    'alertsOff'   => __( 'Desktop alerts: Off', 'plug-chatbot' ),
                    'alertsHelp'  => __( 'Click to get a desktop notification when a visitor is waiting, also while this tab is in the background.', 'plug-chatbot' ),
                    'alertsBlocked' => __( 'Desktop alerts are blocked in your browser settings for this site.', 'plug-chatbot' ),
                    'alertTitle'  => __( 'A visitor is waiting', 'plug-chatbot' ),
                    /* translators: %s: visitor name. */
                    'alertBody'   => __( '%s is waiting for a reply.', 'plug-chatbot' ),
                    /* translators: %s: unread message count. */
                    'unreadOne'   => __( '%s unread message', 'plug-chatbot' ),
                    /* translators: %s: unread message count. */
                    'unreadMany'  => __( '%s unread messages', 'plug-chatbot' ),
                ),
            )
        );
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_inbox_run_action' ) ) {
    /**
     * Run one inbox action for the current user.
     *
     * @return array{notice: string, message_id?: int}
     */
    function nafcorp_inbox_run_action( $do, $conversation_id, $post ) {
        $user_id = get_current_user_id();
        if ( ! nafcorp_inbox_get( $conversation_id ) ) {
            return array( 'notice' => 'error' );
        }
        $text = static function ( $key, $multiline = false ) use ( $post ) {
            if ( ! isset( $post[ $key ] ) || is_array( $post[ $key ] ) ) {
                return '';
            }
            $value = (string) $post[ $key ];
            return $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
        };
        switch ( $do ) {
            case 'takeover':
                return array( 'notice' => nafcorp_inbox_take_over( $conversation_id, $user_id ) ? 'taken' : 'error' );
            case 'return':
                return array( 'notice' => nafcorp_inbox_return_to_ai( $conversation_id ) ? 'returned' : 'error' );
            case 'close':
                return array( 'notice' => nafcorp_inbox_set_status( $conversation_id, 'closed' ) ? 'closed' : 'error' );
            case 'reopen':
                return array( 'notice' => nafcorp_inbox_set_status( $conversation_id, 'open' ) ? 'reopened' : 'error' );
            case 'assign':
                return array( 'notice' => nafcorp_inbox_assign( $conversation_id, absint( $post['assignee_id'] ?? 0 ) ) ? 'saved' : 'invalid' );
            case 'priority':
                return array( 'notice' => nafcorp_inbox_set_priority( $conversation_id, $text( 'priority' ) ) ? 'saved' : 'invalid' );
            case 'department':
                return array( 'notice' => function_exists( 'nafcorp_routing_set_department' ) && nafcorp_routing_set_department( $conversation_id, $text( 'department' ) ) ? 'saved' : 'invalid' );
            case 'reply':
                $result = nafcorp_inbox_agent_reply( $conversation_id, $user_id, $text( 'body', true ) );
                return is_wp_error( $result ) ? array( 'notice' => 'invalid', 'error' => $result->get_error_message() ) : array( 'notice' => 'replied', 'message_id' => $result );
            case 'note':
                return array( 'notice' => is_wp_error( nafcorp_inbox_add_note( $conversation_id, $user_id, $text( 'body', true ) ) ) ? 'invalid' : 'note' );
            case 'summary':
                $note = nafcorp_inbox_summarize( $conversation_id, $user_id );
                return array( 'notice' => is_wp_error( $note ) ? 'summary_' . $note->get_error_code() : 'summary' );
            case 'contact':
                $saved = nafcorp_conv_contact_update( $conversation_id, $text( 'email' ), $text( 'phone' ), $user_id );
                if ( is_wp_error( $saved ) ) {
                    $code = $saved->get_error_code();
                    return array( 'notice' => in_array( $code, array( 'email', 'phone' ), true ) ? 'contact_' . $code : 'invalid' );
                }
                return array( 'notice' => 'contact_saved' );
            case 'edit_note':
                $edited = nafcorp_inbox_edit_note( $conversation_id, absint( $post['note_id'] ?? 0 ), $user_id, $text( 'body', true ) );
                if ( is_wp_error( $edited ) ) {
                    return array( 'notice' => 'not_yours' === $edited->get_error_code() ? 'note_not_yours' : 'invalid' );
                }
                return array( 'notice' => 'note_edited' );
            case 'wa_template':
                $vars = array();
                for ( $i = 1; $i <= NAFCORP_WA_TEMPLATE_VARS; $i++ ) {
                    $vars[] = $text( 'var_' . $i );
                }
                $sent = nafcorp_wa_send_template( $conversation_id, $user_id, $text( 'template' ), $vars );
                if ( is_wp_error( $sent ) ) {
                    $code = $sent->get_error_code();
                    return array( 'notice' => 'meta' === $code ? 'wa_failed' : ( 'vars' === $code ? 'wa_vars' : 'invalid' ) );
                }
                return array( 'notice' => 'wa_sent', 'message_id' => $sent );
            case 'wa_refresh':
                nafcorp_wa_templates( true );
                return array( 'notice' => 'wa_refreshed' );
            case 'delete_note':
                return array( 'notice' => nafcorp_inbox_delete_note( absint( $post['note_id'] ?? 0 ) ) ? 'saved' : 'error' );
            case 'tags':
                $ids = isset( $post['tag_ids'] ) && is_array( $post['tag_ids'] ) ? array_map( 'absint', $post['tag_ids'] ) : array();
                $new = $text( 'new_tag' );
                if ( '' !== $new ) {
                    $colors = array_keys( nafcorp_inbox_tag_colors() );
                    $tag_id = nafcorp_inbox_create_tag( $new, $colors[ count( nafcorp_inbox_tags() ) % count( $colors ) ] );
                    if ( is_wp_error( $tag_id ) ) {
                        return array( 'notice' => 'invalid' );
                    }
                    $ids[] = $tag_id;
                }
                return array( 'notice' => nafcorp_inbox_set_conversation_tags( $conversation_id, $ids ) ? 'saved' : 'error' );
            case 'delete':
                // Kept in Recently deleted for 30 days. Not for Chat agents.
                if ( ! nafcorp_is_chat_manager() ) {
                    return array( 'notice' => 'error' );
                }
                $trash = nafcorp_trash_conversation( $conversation_id, 'conversation' );
                return array( 'notice' => $trash ? 'deleted' : 'error', 'trash' => $trash );
        }
        return array( 'notice' => 'error' );
    }
}

if ( ! function_exists( 'nafcorp_inbox_action_fields' ) ) {
    /**
     * The fields inbox actions read, cleaned at the read.
     *
     * @param array|null $source Fields to read (tests); null = $_POST, read key by key (the caller checked the nonce).
     * @return array
     */
    function nafcorp_inbox_action_fields( $source = null ) {
        $schema = array(
            'priority'    => 'key',
            'department'  => 'key',
            'body'        => 'textarea',
            'assignee_id' => 'int',
            'note_id'     => 'int',
            'tag_ids'     => 'ids',
            'new_tag'     => 'text',
            'email'       => 'text',
            'phone'       => 'text',
            'template'    => 'text',
            'var_1'       => 'text',
            'var_2'       => 'text',
            'var_3'       => 'text',
            'var_4'       => 'text',
            'var_5'       => 'text',
            'var_6'       => 'text',
            'var_7'       => 'text',
            'var_8'       => 'text',
            'var_9'       => 'text',
            'var_10'      => 'text',
        );
        return null === $source ? nafcorp_post_fields( $schema ) : nafcorp_request_fields( $source, $schema );
    }
}

if ( ! function_exists( 'nafcorp_inbox_safe_return' ) ) {
    /**
     * Only go back to the inbox page itself.
     */
    function nafcorp_inbox_safe_return( $url ) {
        $base = admin_url( 'admin.php?page=' . NAFCORP_INBOX_SLUG );
        $url  = esc_url_raw( (string) $url );
        return 0 === strpos( $url, $base ) ? $url : $base;
    }
}

if ( ! function_exists( 'nafcorp_inbox_handle_post' ) ) {
    function nafcorp_inbox_handle_post() {
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nafcorp_inbox', 'nafcorp_inbox_nonce' );
        $do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $id     = isset( $_POST['conversation_id'] ) ? absint( $_POST['conversation_id'] ) : 0;
        $return = nafcorp_inbox_safe_return( isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : '' );
        $result = nafcorp_inbox_run_action( $do, $id, nafcorp_inbox_action_fields() );
        $args   = array( 'nafcorp_notice' => $result['notice'] );
        if ( ! empty( $result['trash'] ) ) {
            $args['nafcorp_trash'] = (int) $result['trash'];
        }
        wp_safe_redirect( add_query_arg( $args, $return ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_inbox', 'nafcorp_inbox_handle_post' );

if ( ! function_exists( 'nafcorp_inbox_ajax_reply' ) ) {
    /**
     * Send a reply without reloading the page.
     */
    function nafcorp_inbox_ajax_reply() {
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_send_json_error( array(), 403 );
        }
        check_ajax_referer( 'nafcorp_inbox', 'nafcorp_inbox_nonce' );
        $id     = isset( $_POST['conversation_id'] ) ? absint( $_POST['conversation_id'] ) : 0;
        $result = nafcorp_inbox_run_action( 'reply', $id, nafcorp_inbox_action_fields() );
        if ( 'replied' !== $result['notice'] ) {
            wp_send_json_error( array( 'error' => $result['error'] ?? __( 'Not sent. Try again.', 'plug-chatbot' ) ), 400 );
        }
        wp_send_json_success( nafcorp_inbox_poll_payload( $id, absint( $_POST['after'] ?? 0 ), '' ) );
    }
}
add_action( 'wp_ajax_nafcorp_inbox_reply', 'nafcorp_inbox_ajax_reply' );

if ( ! function_exists( 'nafcorp_inbox_poll_payload' ) ) {
    function nafcorp_inbox_poll_payload( $id, $after, $since, $list_ids = array() ) {
        $conversation = $id > 0 ? nafcorp_inbox_get( $id ) : null;
        $out          = array(
            'messages' => array(),
            'state'    => null,
        );
        if ( $conversation ) {
            foreach ( nafcorp_inbox_messages_after( $id, $after ) as $row ) {
                $out['messages'][] = nafcorp_inbox_message_view( $row, $conversation );
            }
            $out['state'] = array(
                'handledBy' => (string) $conversation['handled_by'],
                'status'    => (string) $conversation['status'],
            );
            if ( $out['messages'] ) {
                if ( ! nafcorp_inbox_update( $id, array( 'team_seen_id' => (int) end( $out['messages'] )['id'] ) ) ) {
                    return new WP_Error( 'inbox_seen_update_failed', __( 'The conversation could not be marked as read. Please try again.', 'plug-chatbot' ) );
                }
            }
        }
        if ( $list_ids ) {
            $unread_counts = nafcorp_inbox_unread_counts( $list_ids );
            if ( is_wp_error( $unread_counts ) ) {
                return $unread_counts;
            }
            $out['unreadCounts'] = $unread_counts;
        }
        $out['visitorTyping'] = $conversation && null !== nafcorp_inbox_typing( $id, 'visitor' );
        $latest              = nafcorp_inbox_latest_activity();
        $out['since']        = $latest;
        $out['listChanged']  = '' !== $since && '' !== $latest && $latest > $since;
        // Waiting chats: the page title count and browser alerts.
        $out['waiting']       = function_exists( 'nafcorp_inbox_waiting_count' ) ? nafcorp_inbox_waiting_count() : 0;
        $out['waitingLatest'] = $out['waiting'] > 0 && function_exists( 'nafcorp_inbox_waiting_latest' ) ? nafcorp_inbox_waiting_latest() : null;
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_inbox_ajax_poll' ) ) {
    /**
     * Live updates for the open chat and unread counts for the visible list.
     */
    function nafcorp_inbox_ajax_poll() {
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_send_json_error( array(), 403 );
        }
        check_ajax_referer( 'nafcorp_inbox', 'nonce' );
        $id    = isset( $_POST['conversation'] ) ? absint( $_POST['conversation'] ) : 0;
        $after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
        $since = isset( $_POST['since'] ) ? sanitize_text_field( wp_unslash( $_POST['since'] ) ) : '';
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since ) ) {
            $since = '';
        }
        $raw_ids = isset( $_POST['conversation_ids'] ) && is_string( $_POST['conversation_ids'] )
            ? sanitize_text_field( wp_unslash( $_POST['conversation_ids'] ) )
            : '';
        $list_ids = '' !== $raw_ids ? array_slice( array_filter( array_map( 'absint', explode( ',', $raw_ids ) ) ), 0, 25 ) : array();
        $payload  = nafcorp_inbox_poll_payload( $id, $after, $since, $list_ids );
        if ( is_wp_error( $payload ) ) {
            wp_send_json_error( array( 'error' => $payload->get_error_message() ), 500 );
            return;
        }
        wp_send_json_success( $payload );
    }
}
add_action( 'wp_ajax_nafcorp_inbox_poll', 'nafcorp_inbox_ajax_poll' );

if ( ! function_exists( 'nafcorp_inbox_ajax_typing' ) ) {
    /**
     * The agent is typing a reply (sent at most every 3 seconds).
     */
    function nafcorp_inbox_ajax_typing() {
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_send_json_error( array(), 403 );
        }
        check_ajax_referer( 'nafcorp_inbox', 'nonce' );
        $id = isset( $_POST['conversation'] ) ? absint( $_POST['conversation'] ) : 0;
        if ( $id > 0 && nafcorp_inbox_get( $id ) ) {
            nafcorp_inbox_set_typing( $id, 'agent', nafcorp_inbox_agent_name( get_current_user_id() ) );
        }
        wp_send_json_success();
    }
}
add_action( 'wp_ajax_nafcorp_inbox_typing', 'nafcorp_inbox_ajax_typing' );

/* ------------------------------------------------------------------ Settings: saved replies + tags */

if ( ! function_exists( 'nafcorp_inbox_settings_error' ) ) {
    /**
     * The last error from a saved reply / tag form (shown once).
     */
    function nafcorp_inbox_settings_error() {
        $key   = 'nafcorp_inbox_err_' . get_current_user_id();
        $error = get_transient( $key );
        if ( $error ) {
            delete_transient( $key );
            return (string) $error;
        }
        return __( 'Please check what you entered and try again.', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_inbox_settings_form' ) ) {
    function nafcorp_inbox_settings_form( $do, $class = '', $confirm = '' ) {
        ?>
        <form method="post" class="<?php echo esc_attr( $class ); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php if ( '' !== $confirm ) : ?> data-confirm="<?php echo esc_attr( $confirm ); ?>"<?php endif; ?>>
            <input type="hidden" name="action" value="nafcorp_inbox_settings">
            <input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
            <?php wp_nonce_field( 'nafcorp_inbox_settings', 'nafcorp_inbox_settings_nonce' ); ?>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_inbox_reply_fields' ) ) {
    function nafcorp_inbox_reply_fields( $prefix, $title = '', $body = '' ) {
        ?>
        <p class="nafcorp-ui-field">
            <label for="<?php echo esc_attr( $prefix ); ?>-title"><?php esc_html_e( 'Title', 'plug-chatbot' ); ?></label>
            <input type="text" id="<?php echo esc_attr( $prefix ); ?>-title" name="title" maxlength="80" required value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'For example Opening hours', 'plug-chatbot' ); ?>">
        </p>
        <p class="nafcorp-ui-field">
            <label for="<?php echo esc_attr( $prefix ); ?>-body"><?php esc_html_e( 'Reply', 'plug-chatbot' ); ?></label>
            <textarea id="<?php echo esc_attr( $prefix ); ?>-body" name="body" rows="3" maxlength="2000" required placeholder="<?php esc_attr_e( 'Hi {customer_name}, you can ask for a refund within 30 days.', 'plug-chatbot' ); ?>" data-reply-body><?php echo esc_textarea( $body ); ?></textarea>
            <span class="nafcorp-ui-reply-insert">
                <button type="button" class="button button-small" data-insert-placeholder="customer_name"><?php esc_html_e( 'Customer name', 'plug-chatbot' ); ?></button>
                <button type="button" class="button button-small" data-insert-placeholder="agent_name"><?php esc_html_e( 'Your name', 'plug-chatbot' ); ?></button>
                <button type="button" class="button button-small" data-insert-placeholder="business_name"><?php esc_html_e( 'Business name', 'plug-chatbot' ); ?></button>
            </span>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Up to 2,000 characters. {customer_name}, {agent_name} and {business_name} are filled in when the reply is sent.', 'plug-chatbot' ); ?></span>
        </p>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_inbox_render_replies_settings' ) ) {
    function nafcorp_inbox_render_replies_settings() {
        $replies = nafcorp_inbox_saved_replies();
        ?>
        <div class="nafcorp-ui-card">
            <?php nafcorp_app_card_head( 'messageCircle', __( 'Saved replies', 'plug-chatbot' ), __( 'Ready-made answers your team can insert while replying in Conversations. Click “Saved replies” next to the reply box, or type / at its start.', 'plug-chatbot' ) ); ?>
            <details class="nafcorp-ui-add"<?php echo $replies ? '' : ' open'; ?>>
                <summary class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( '+ Add a saved reply', 'plug-chatbot' ); ?></summary>
                <?php nafcorp_inbox_settings_form( 'reply_save', 'nafcorp-ui-add-form' ); ?>
                    <input type="hidden" name="reply_id" value="0">
                    <?php nafcorp_inbox_reply_fields( 'nafcorp-reply-new' ); ?>
                    <p><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save reply', 'plug-chatbot' ); ?></button></p>
                </form>
            </details>

            <?php if ( ! $replies ) : ?>
                <p class="nafcorp-ui-help"><?php esc_html_e( 'No saved replies yet. Add your first one, for example your refund policy or opening hours.', 'plug-chatbot' ); ?></p>
            <?php else : ?>
                <p class="nafcorp-ui-help">
                    <?php
                    /* translators: %s: number of saved replies. */
                    echo esc_html( sprintf( __( '%s of 200 saved replies', 'plug-chatbot' ), number_format_i18n( count( $replies ) ) ) );
                    ?>
                </p>
                <ul class="nafcorp-ui-reply-list">
                    <?php foreach ( $replies as $reply ) : ?>
                        <li>
                            <div class="nafcorp-ui-reply-item">
                                <div>
                                    <strong><?php echo esc_html( $reply['title'] ); ?></strong>
                                    <p><?php echo nl2br( esc_html( $reply['body'] ) ); ?></p>
                                </div>
                                <?php nafcorp_inbox_settings_form( 'reply_delete', 'nafcorp-ui-inline-form', __( 'Delete this saved reply?', 'plug-chatbot' ) ); ?>
                                    <input type="hidden" name="reply_id" value="<?php echo (int) $reply['id']; ?>">
                                    <button type="submit" class="nafcorp-ui-link-btn"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                                </form>
                            </div>
                            <details class="nafcorp-ui-edit">
                                <summary><?php esc_html_e( 'Edit', 'plug-chatbot' ); ?></summary>
                                <?php nafcorp_inbox_settings_form( 'reply_save', 'nafcorp-ui-add-form' ); ?>
                                    <input type="hidden" name="reply_id" value="<?php echo (int) $reply['id']; ?>">
                                    <?php nafcorp_inbox_reply_fields( 'nafcorp-reply-' . (int) $reply['id'], $reply['title'], $reply['body'] ); ?>
                                    <p><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save changes', 'plug-chatbot' ); ?></button></p>
                                </form>
                            </details>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_inbox_color_picker' ) ) {
    function nafcorp_inbox_color_picker( $prefix, $selected ) {
        $labels = array(
            'red'    => __( 'Red', 'plug-chatbot' ),
            'orange' => __( 'Orange', 'plug-chatbot' ),
            'amber'  => __( 'Amber', 'plug-chatbot' ),
            'green'  => __( 'Green', 'plug-chatbot' ),
            'teal'   => __( 'Teal', 'plug-chatbot' ),
            'blue'   => __( 'Blue', 'plug-chatbot' ),
            'purple' => __( 'Purple', 'plug-chatbot' ),
            'gray'   => __( 'Gray', 'plug-chatbot' ),
        );
        ?>
        <fieldset class="nafcorp-ui-colors">
            <legend class="screen-reader-text"><?php esc_html_e( 'Colour', 'plug-chatbot' ); ?></legend>
            <?php foreach ( nafcorp_inbox_tag_colors() as $key => $hex ) : ?>
                <label style="--tag:<?php echo esc_attr( $hex ); ?>" title="<?php echo esc_attr( $labels[ $key ] ); ?>">
                    <input type="radio" name="color" value="<?php echo esc_attr( $key ); ?>" <?php checked( $selected, $key ); ?>>
                    <span class="screen-reader-text"><?php echo esc_html( $labels[ $key ] ); ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <?php
        unset( $prefix );
    }
}

if ( ! function_exists( 'nafcorp_inbox_render_tags_settings' ) ) {
    function nafcorp_inbox_render_tags_settings() {
        $tags   = nafcorp_inbox_tags();
        $usage  = nafcorp_inbox_tag_usage();
        $colors = nafcorp_inbox_tag_colors();
        ?>
        <div class="nafcorp-ui-card">
            <?php nafcorp_app_card_head( 'tag', __( 'Conversation tags', 'plug-chatbot' ), __( 'Labels your team puts on conversations, such as “Refund” or “Billing”, to sort them and find them again. Visitors never see them.', 'plug-chatbot' ) ); ?>
            <?php nafcorp_inbox_settings_form( 'tag_save', 'nafcorp-ui-tag-add' ); ?>
                <input type="hidden" name="tag_id" value="0">
                <label class="screen-reader-text" for="nafcorp-tag-new"><?php esc_html_e( 'New tag name', 'plug-chatbot' ); ?></label>
                <input type="text" id="nafcorp-tag-new" name="name" maxlength="40" required placeholder="<?php esc_attr_e( 'New tag name, for example Refund', 'plug-chatbot' ); ?>">
                <?php nafcorp_inbox_color_picker( 'new', array_keys( $colors )[ count( $tags ) % count( $colors ) ] ); ?>
                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Add tag', 'plug-chatbot' ); ?></button>
            </form>

            <?php if ( ! $tags ) : ?>
                <p class="nafcorp-ui-help"><?php esc_html_e( 'No tags yet. Add a few your team will use often, for example Refund, Billing and Technical issue.', 'plug-chatbot' ); ?></p>
            <?php else : ?>
                <p class="nafcorp-ui-help">
                    <?php
                    /* translators: %s: number of tags. */
                    echo esc_html( sprintf( __( '%s of 50 tags', 'plug-chatbot' ), number_format_i18n( count( $tags ) ) ) );
                    ?>
                </p>
                <ul class="nafcorp-ui-tag-list">
                    <?php foreach ( $tags as $tag ) : ?>
                        <?php $used = $usage[ (int) $tag['id'] ] ?? 0; ?>
                        <li>
                            <div class="nafcorp-ui-tag-row">
                                <span class="nafcorp-ui-tag" style="--tag:<?php echo esc_attr( $colors[ $tag['color'] ] ?? $colors['blue'] ); ?>"><?php echo esc_html( $tag['name'] ); ?></span>
                                <a class="nafcorp-ui-tag-used" href="<?php echo esc_url( nafcorp_inbox_url( array( 'tag' => (int) $tag['id'] ) ) ); ?>">
                                    <?php
                                    /* translators: %s: number of conversations. */
                                    echo esc_html( sprintf( _n( '%s chat', '%s chats', $used, 'plug-chatbot' ), number_format_i18n( $used ) ) );
                                    ?>
                                </a>
                                <details class="nafcorp-ui-edit">
                                    <summary><?php esc_html_e( 'Edit', 'plug-chatbot' ); ?></summary>
                                    <?php nafcorp_inbox_settings_form( 'tag_save', 'nafcorp-ui-tag-add' ); ?>
                                        <input type="hidden" name="tag_id" value="<?php echo (int) $tag['id']; ?>">
                                        <label class="screen-reader-text" for="nafcorp-tag-<?php echo (int) $tag['id']; ?>"><?php esc_html_e( 'Tag name', 'plug-chatbot' ); ?></label>
                                        <input type="text" id="nafcorp-tag-<?php echo (int) $tag['id']; ?>" name="name" maxlength="40" required value="<?php echo esc_attr( $tag['name'] ); ?>">
                                        <?php nafcorp_inbox_color_picker( (string) $tag['id'], $tag['color'] ); ?>
                                        <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button>
                                    </form>
                                </details>
                                <?php
                                /* translators: %s: number of conversations. */
                                $confirm = $used > 0 ? sprintf( _n( 'Delete this tag? It is removed from %s chat.', 'Delete this tag? It is removed from %s chats.', $used, 'plug-chatbot' ), number_format_i18n( $used ) ) : __( 'Delete this tag?', 'plug-chatbot' );
                                nafcorp_inbox_settings_form( 'tag_delete', 'nafcorp-ui-inline-form', $confirm );
                                ?>
                                    <input type="hidden" name="tag_id" value="<?php echo (int) $tag['id']; ?>">
                                    <button type="submit" class="nafcorp-ui-link-btn"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                                </form>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_inbox_settings_run' ) ) {
    /**
     * Saved reply / tag actions from the Settings page.
     *
     * @return array{tab: string, notice: string, error?: string}
     */
    function nafcorp_inbox_settings_run( $do, $post ) {
        $text = static function ( $key, $multiline = false ) use ( $post ) {
            if ( ! isset( $post[ $key ] ) || is_array( $post[ $key ] ) ) {
                return '';
            }
            $value = (string) $post[ $key ];
            return $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
        };
        switch ( $do ) {
            case 'reply_save':
                $r = nafcorp_inbox_save_reply( absint( $post['reply_id'] ?? 0 ), $text( 'title' ), $text( 'body', true ) );
                return is_wp_error( $r ) ? array( 'tab' => 'replies', 'notice' => 'invalid', 'error' => $r->get_error_message() ) : array( 'tab' => 'replies', 'notice' => 'reply_saved' );
            case 'reply_delete':
                return array( 'tab' => 'replies', 'notice' => nafcorp_inbox_delete_reply( absint( $post['reply_id'] ?? 0 ) ) ? 'reply_deleted' : 'error' );
            case 'tag_save':
                $id = absint( $post['tag_id'] ?? 0 );
                $r  = $id > 0 ? nafcorp_inbox_update_tag( $id, $text( 'name' ), $text( 'color' ) ) : nafcorp_inbox_create_tag( $text( 'name' ), $text( 'color' ) );
                return is_wp_error( $r ) ? array( 'tab' => 'tags', 'notice' => 'invalid', 'error' => $r->get_error_message() ) : array( 'tab' => 'tags', 'notice' => 'tag_saved' );
            case 'tag_delete':
                return array( 'tab' => 'tags', 'notice' => nafcorp_inbox_delete_tag( absint( $post['tag_id'] ?? 0 ) ) ? 'tag_deleted' : 'error' );
        }
        return array( 'tab' => 'replies', 'notice' => 'error' );
    }
}

if ( ! function_exists( 'nafcorp_inbox_settings_handle_post' ) ) {
    function nafcorp_inbox_settings_handle_post() {
        // Saved replies and tags are managed in Settings: not for Chat agents.
        if ( ! nafcorp_is_chat_manager() ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nafcorp_inbox_settings', 'nafcorp_inbox_settings_nonce' );
        $do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $result = nafcorp_inbox_settings_run(
            $do,
            nafcorp_post_fields(
                array(
                    'title'    => 'text',
                    'body'     => 'textarea',
                    'name'     => 'text',
                    'color'    => 'key',
                    'reply_id' => 'int',
                    'tag_id'   => 'int',
                )
            )
        );
        if ( ! empty( $result['error'] ) ) {
            set_transient( 'nafcorp_inbox_err_' . get_current_user_id(), $result['error'], MINUTE_IN_SECONDS );
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => $result['tab'], 'nafcorp_notice' => $result['notice'] ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_inbox_settings', 'nafcorp_inbox_settings_handle_post' );
