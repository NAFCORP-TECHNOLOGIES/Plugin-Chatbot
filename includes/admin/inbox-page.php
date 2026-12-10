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
            'all'        => __( 'All', 'plug-chatbot' ),
            'waiting'    => __( 'Waiting', 'plug-chatbot' ),
            'mine'       => __( 'Mine', 'plug-chatbot' ),
            'unassigned' => __( 'Unassigned', 'plug-chatbot' ),
            'open'       => __( 'Open', 'plug-chatbot' ),
            'closed'     => __( 'Closed', 'plug-chatbot' ),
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
            case 'unassigned':
                $where[] = "status = 'open' AND handled_by = 'team' AND assignee_id = 0";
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
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( nafcorp_table( 'conversations' ) ), $values ) ) );
    }
}

if ( ! function_exists( 'nafcorp_inbox_latest_activity' ) ) {
    /**
     * Newest message time across all conversations (for "new activity").
     */
    function nafcorp_inbox_latest_activity() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(last_message_at) FROM %i', nafcorp_table( 'conversations' ) ) );
    }
}

/* ------------------------------------------------------------------ helpers */

if ( ! function_exists( 'nafcorp_inbox_who' ) ) {
    function nafcorp_inbox_who( $conversation ) {
        if ( '' !== (string) $conversation['visitor_name'] ) {
            return (string) $conversation['visitor_name'];
        }
        if ( '' !== (string) $conversation['visitor_email'] ) {
            return (string) $conversation['visitor_email'];
        }
        return __( 'Website visitor', 'plug-chatbot' );
    }
}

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
            'time'   => nafcorp_app_when( $message['created_at'] ),
            'iso'    => gmdate( 'c', (int) strtotime( $message['created_at'] . ' UTC' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_inbox_render_message' ) ) {
    function nafcorp_inbox_render_message( $view ) {
        if ( 'system' === $view['sender'] ) {
            ?>
            <li class="nafcorp-ui-msg is-system" data-id="<?php echo (int) $view['id']; ?>"><span><?php echo esc_html( $view['body'] ); ?></span></li>
            <?php
            return;
        }
        ?>
        <li class="nafcorp-ui-msg is-<?php echo esc_attr( $view['sender'] ); ?>" data-id="<?php echo (int) $view['id']; ?>">
            <span class="nafcorp-ui-msg-who"><?php echo esc_html( $view['who'] ); ?><time datetime="<?php echo esc_attr( $view['iso'] ); ?>"><?php echo esc_html( $view['time'] ); ?></time></span>
            <div class="nafcorp-ui-msg-body"><?php echo nl2br( esc_html( $view['body'] ) ); ?></div>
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
        );
        $page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
        $current = isset( $_GET['conversation'] ) ? absint( $_GET['conversation'] ) : 0;
        $view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'all';
        $tab     = isset( $_GET['pane'] ) && 'notes' === $_GET['pane'] ? 'notes' : 'chat';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $views = nafcorp_inbox_views();
        $view  = isset( $views[ $view ] ) ? $view : 'all';
        if ( ! isset( nafcorp_inbox_priorities()[ $filters['priority'] ] ) ) {
            $filters['priority'] = '';
        }

        $per_page = 25;
        $table    = nafcorp_table( 'conversations' );
        $order    = 'waiting' === $view ? 'waiting_since ASC, id ASC' : 'last_message_at DESC, id DESC';
        list( $where, $values ) = nafcorp_inbox_where( $view, $filters );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, status, handled_by, assignee_id, priority, waiting_since, visitor_name, visitor_email, visitor_phone, last_message, last_message_at FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d",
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
        $notes        = array();
        if ( $conversation ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, sender, user_id, body, created_at FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT 300', nafcorp_table( 'messages' ), $current ), ARRAY_A );
            foreach ( array_reverse( $rows ) as $row ) {
                $messages[] = nafcorp_inbox_message_view( $row, $conversation );
            }
            $notes = nafcorp_inbox_notes( $current );
            nafcorp_inbox_mark_seen( $current );
        }

        $tags      = nafcorp_inbox_tags();
        $tag_map   = array();
        foreach ( $tags as $tag ) {
            $tag_map[ (int) $tag['id'] ] = $tag;
        }
        $colors    = nafcorp_inbox_tag_colors();
        $members   = nafcorp_inbox_team_members();
        $base_args = array(
            'view'     => $view,
            's'        => $filters['s'],
            'priority' => $filters['priority'],
            'tag'      => $filters['tag'],
        );
        $return    = nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page > 1 ? $page : 0, 'conversation' => $current ) ) );
        $counts    = array(
            'waiting'    => nafcorp_inbox_count( 'waiting' ),
            'mine'       => nafcorp_inbox_count( 'mine' ),
            'unassigned' => nafcorp_inbox_count( 'unassigned' ),
        );

        // Tags on the listed conversations, in one query.
        $list_tags = array();
        if ( $items && $tag_map ) {
            $ids          = array_map( 'intval', wp_list_pluck( $items, 'id' ) );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $links = (array) $wpdb->get_results( $wpdb->prepare( "SELECT conversation_id, tag_id FROM %i WHERE conversation_id IN ($placeholders)", array_merge( array( nafcorp_table( 'conversation_tags' ) ), $ids ) ), ARRAY_A );
            foreach ( $links as $link ) {
                $list_tags[ (int) $link['conversation_id'] ][] = (int) $link['tag_id'];
            }
        }

        nafcorp_inbox_page_assets( $conversation, $messages );

        nafcorp_app_open_page(
            NAFCORP_INBOX_SLUG,
            array(
                'deleted'  => array( 'success', __( 'Conversation deleted.', 'plug-chatbot' ) ),
                'replied'  => array( 'success', __( 'Reply sent.', 'plug-chatbot' ) ),
                'saved'    => array( 'success', __( 'Saved.', 'plug-chatbot' ) ),
                'taken'    => array( 'success', __( 'You have the chat now. The AI will not answer until you hand it back.', 'plug-chatbot' ) ),
                'returned' => array( 'success', __( 'The AI is answering this chat again.', 'plug-chatbot' ) ),
                'closed'   => array( 'success', __( 'Conversation closed.', 'plug-chatbot' ) ),
                'reopened' => array( 'success', __( 'Conversation reopened.', 'plug-chatbot' ) ),
                'note'     => array( 'success', __( 'Note added.', 'plug-chatbot' ) ),
                'summary'         => array( 'success', __( 'AI summary added to the private notes.', 'plug-chatbot' ) ),
                'summary_empty'   => array( 'error', __( 'There is nothing to summarize yet.', 'plug-chatbot' ) ),
                'summary_limit'   => array( 'error', __( 'You have made 20 AI summaries today. Try again tomorrow.', 'plug-chatbot' ) ),
                'summary_failed'  => array( 'error', __( 'Your AI service could not write the summary. Check the AI on the Settings page, then try again.', 'plug-chatbot' ) ),
                'invalid'  => array( 'error', __( 'Please check what you entered and try again.', 'plug-chatbot' ) ),
            )
        );
        ?>
        <div class="nafcorp-ui-toolbar nafcorp-ui-inbox-toolbar">
            <nav class="nafcorp-ui-tabs" aria-label="<?php esc_attr_e( 'Conversation views', 'plug-chatbot' ); ?>">
                <?php foreach ( $views as $key => $label ) : ?>
                    <a href="<?php echo esc_url( nafcorp_inbox_url( array( 'view' => $key ) ) ); ?>" class="<?php echo esc_attr( $key === $view ? 'is-current' : '' ); ?>"<?php echo $key === $view ? ' aria-current="page"' : ''; ?>>
                        <?php echo esc_html( $label ); ?>
                        <?php if ( isset( $counts[ $key ] ) && $counts[ $key ] > 0 ) : ?>
                            <span class="nafcorp-ui-badge<?php echo 'waiting' === $key ? ' is-alert' : ''; ?>"><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <p class="nafcorp-ui-inbox-live" data-inbox-live hidden>
                <?php esc_html_e( 'New messages arrived.', 'plug-chatbot' ); ?>
                <a href="<?php echo esc_url( $return ); ?>"><?php esc_html_e( 'Refresh', 'plug-chatbot' ); ?></a>
            </p>
        </div>

        <div class="nafcorp-ui-inbox nafcorp-ui-inbox-3<?php echo $conversation ? '' : ' is-empty'; ?>">
            <section class="nafcorp-ui-card nafcorp-ui-inbox-list" aria-label="<?php esc_attr_e( 'Conversations', 'plug-chatbot' ); ?>">
                <form method="get" class="nafcorp-ui-inbox-filters" role="search">
                    <input type="hidden" name="page" value="<?php echo esc_attr( NAFCORP_INBOX_SLUG ); ?>">
                    <input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
                    <div class="nafcorp-ui-inline">
                        <label class="screen-reader-text" for="nafcorp-conv-search"><?php esc_html_e( 'Search conversations', 'plug-chatbot' ); ?></label>
                        <input type="search" id="nafcorp-conv-search" name="s" value="<?php echo esc_attr( $filters['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, phone, question', 'plug-chatbot' ); ?>">
                        <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Search', 'plug-chatbot' ); ?></button>
                    </div>
                    <div class="nafcorp-ui-inbox-selects">
                        <label class="screen-reader-text" for="nafcorp-conv-priority"><?php esc_html_e( 'Priority', 'plug-chatbot' ); ?></label>
                        <select id="nafcorp-conv-priority" name="priority" data-autosubmit>
                            <option value=""><?php esc_html_e( 'Any priority', 'plug-chatbot' ); ?></option>
                            <?php foreach ( nafcorp_inbox_priorities() as $key => $label ) : ?>
                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['priority'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ( $tags ) : ?>
                            <label class="screen-reader-text" for="nafcorp-conv-tag"><?php esc_html_e( 'Tag', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-conv-tag" name="tag" data-autosubmit>
                                <option value="0"><?php esc_html_e( 'Any tag', 'plug-chatbot' ); ?></option>
                                <?php foreach ( $tags as $tag ) : ?>
                                    <option value="<?php echo (int) $tag['id']; ?>" <?php selected( $filters['tag'], (int) $tag['id'] ); ?>><?php echo esc_html( $tag['name'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ( ! $items ) : ?>
                    <div class="nafcorp-ui-empty">
                        <strong>
                            <?php
                            if ( '' !== $filters['s'] || $filters['priority'] || $filters['tag'] ) {
                                esc_html_e( 'No conversations match', 'plug-chatbot' );
                            } elseif ( 'waiting' === $view ) {
                                esc_html_e( 'Nobody is waiting', 'plug-chatbot' );
                            } elseif ( 'mine' === $view ) {
                                esc_html_e( 'No open chats assigned to you', 'plug-chatbot' );
                            } else {
                                esc_html_e( 'No conversations yet', 'plug-chatbot' );
                            }
                            ?>
                        </strong>
                        <?php esc_html_e( 'Chats with your website visitors show here.', 'plug-chatbot' ); ?>
                    </div>
                <?php else : ?>
                    <ul class="nafcorp-ui-conv-list">
                        <?php foreach ( $items as $item ) : ?>
                            <?php
                            $who        = nafcorp_inbox_who( $item );
                            $is_current = (int) $item['id'] === $current;
                            ?>
                            <li class="<?php echo esc_attr( $is_current ? 'is-current' : '' ); ?>">
                                <a href="<?php echo esc_url( nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page > 1 ? $page : 0, 'conversation' => (int) $item['id'] ) ) ) ); ?>"<?php echo $is_current ? ' aria-current="true"' : ''; ?>>
                                    <span class="nafcorp-ui-initials" aria-hidden="true"><?php echo esc_html( nafcorp_inbox_initials( $who ) ); ?></span>
                                    <span class="nafcorp-ui-conv-main">
                                        <span class="nafcorp-ui-conv-top">
                                            <strong><?php echo esc_html( $who ); ?></strong>
                                            <span class="nafcorp-ui-conv-time"><?php echo esc_html( nafcorp_app_ago( $item['last_message_at'] ) ); ?></span>
                                        </span>
                                        <span class="nafcorp-ui-conv-preview"><?php echo esc_html( $item['last_message'] ); ?></span>
                                        <span class="nafcorp-ui-conv-pills">
                                            <?php if ( null !== $item['waiting_since'] && 'open' === $item['status'] ) : ?>
                                                <span class="nafcorp-ui-pill is-bad"><?php esc_html_e( 'Waiting', 'plug-chatbot' ); ?></span>
                                            <?php endif; ?>
                                            <span class="nafcorp-ui-pill<?php echo 'team' === $item['handled_by'] ? ' is-good' : ''; ?>"><?php echo 'team' === $item['handled_by'] ? esc_html__( 'Team', 'plug-chatbot' ) : esc_html__( 'AI', 'plug-chatbot' ); ?></span>
                                            <?php if ( in_array( $item['priority'], array( 'high', 'urgent' ), true ) ) : ?>
                                                <span class="nafcorp-ui-pill is-<?php echo esc_attr( $item['priority'] ); ?>"><?php echo esc_html( nafcorp_inbox_priorities()[ $item['priority'] ] ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( 'closed' === $item['status'] ) : ?>
                                                <span class="nafcorp-ui-pill"><?php esc_html_e( 'Closed', 'plug-chatbot' ); ?></span>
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
                        <nav class="nafcorp-ui-pagination" aria-label="<?php esc_attr_e( 'Pages', 'plug-chatbot' ); ?>">
                            <?php if ( $page > 1 ) : ?>
                                <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page - 1 ) ) ) ); ?>">&larr; <?php esc_html_e( 'Newer', 'plug-chatbot' ); ?></a>
                            <?php endif; ?>
                            <?php if ( $has_more ) : ?>
                                <a class="nafcorp-ui-btn" href="<?php echo esc_url( nafcorp_inbox_url( array_merge( $base_args, array( 'paged' => $page + 1 ) ) ) ); ?>"><?php esc_html_e( 'Older', 'plug-chatbot' ); ?> &rarr;</a>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <?php if ( ! $conversation ) : ?>
                <section class="nafcorp-ui-card nafcorp-ui-inbox-thread">
                    <div class="nafcorp-ui-empty"><?php esc_html_e( 'Choose a conversation to read it.', 'plug-chatbot' ); ?></div>
                </section>
            <?php else : ?>
                <?php
                $who      = nafcorp_inbox_who( $conversation );
                $is_team  = 'team' === $conversation['handled_by'];
                $is_open  = 'open' === $conversation['status'];
                $conv_id  = (int) $conversation['id'];
                $replies  = nafcorp_inbox_saved_replies();
                ?>
                <section class="nafcorp-ui-card nafcorp-ui-inbox-thread" aria-label="<?php esc_attr_e( 'Conversation', 'plug-chatbot' ); ?>">
                    <div class="nafcorp-ui-thread-head">
                        <div>
                            <h2><?php echo esc_html( $who ); ?></h2>
                            <p class="nafcorp-ui-thread-state" data-inbox-state>
                                <?php if ( ! $is_open ) : ?>
                                    <?php esc_html_e( 'Closed', 'plug-chatbot' ); ?>
                                <?php elseif ( $is_team ) : ?>
                                    <?php
                                    /* translators: %s: team member name. */
                                    echo esc_html( (int) $conversation['assignee_id'] > 0 ? sprintf( __( 'Team is answering · %s', 'plug-chatbot' ), $members[ (int) $conversation['assignee_id'] ] ?? __( 'Team', 'plug-chatbot' ) ) : __( 'Team is answering', 'plug-chatbot' ) );
                                    ?>
                                <?php else : ?>
                                    <?php esc_html_e( 'AI is answering', 'plug-chatbot' ); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="nafcorp-ui-thread-actions">
                            <?php if ( $is_team ) : ?>
                                <?php nafcorp_inbox_action_form( 'return', $conv_id, $return ); ?>
                                    <button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Return to AI', 'plug-chatbot' ); ?></button>
                                </form>
                            <?php else : ?>
                                <?php nafcorp_inbox_action_form( 'takeover', $conv_id, $return ); ?>
                                    <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Take over', 'plug-chatbot' ); ?></button>
                                </form>
                            <?php endif; ?>
                            <?php nafcorp_inbox_action_form( $is_open ? 'close' : 'reopen', $conv_id, $return ); ?>
                                <button type="submit" class="nafcorp-ui-btn"><?php echo $is_open ? esc_html__( 'Close', 'plug-chatbot' ) : esc_html__( 'Reopen', 'plug-chatbot' ); ?></button>
                            </form>
                            <?php nafcorp_inbox_action_form( 'delete', $conv_id, nafcorp_inbox_url( $base_args ), 'nafcorp-ui-inline-form', __( 'Delete this conversation and its messages? This cannot be undone.', 'plug-chatbot' ) ); ?>
                                <button type="submit" class="nafcorp-ui-btn is-quiet nafcorp-ui-btn-danger"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                            </form>
                        </div>
                    </div>

                    <div class="nafcorp-ui-thread-meta">
                        <?php nafcorp_inbox_action_form( 'assign', $conv_id, $return ); ?>
                            <label for="nafcorp-assign"><?php esc_html_e( 'Assigned to', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-assign" name="assignee_id" data-autosubmit>
                                <option value="0"><?php esc_html_e( 'Nobody', 'plug-chatbot' ); ?></option>
                                <?php foreach ( $members as $member_id => $member_name ) : ?>
                                    <option value="<?php echo (int) $member_id; ?>" <?php selected( (int) $conversation['assignee_id'], $member_id ); ?>><?php echo esc_html( $member_id === get_current_user_id() ? sprintf( /* translators: %s: your name. */ __( '%s (you)', 'plug-chatbot' ), $member_name ) : $member_name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
                        </form>
                        <?php nafcorp_inbox_action_form( 'priority', $conv_id, $return ); ?>
                            <label for="nafcorp-priority"><?php esc_html_e( 'Priority', 'plug-chatbot' ); ?></label>
                            <select id="nafcorp-priority" name="priority" data-autosubmit>
                                <?php foreach ( nafcorp_inbox_priorities() as $key => $label ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $conversation['priority'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <noscript><button type="submit" class="nafcorp-ui-btn"><?php esc_html_e( 'Save', 'plug-chatbot' ); ?></button></noscript>
                        </form>
                    </div>

                    <div class="nafcorp-ui-panes" role="tablist" aria-label="<?php esc_attr_e( 'Conversation sections', 'plug-chatbot' ); ?>">
                        <a role="tab" href="<?php echo esc_url( add_query_arg( 'pane', 'chat', $return ) ); ?>" data-pane="chat" aria-selected="<?php echo 'chat' === $tab ? 'true' : 'false'; ?>" class="<?php echo 'chat' === $tab ? 'is-current' : ''; ?>"><?php esc_html_e( 'Chat', 'plug-chatbot' ); ?></a>
                        <a role="tab" href="<?php echo esc_url( add_query_arg( 'pane', 'notes', $return ) ); ?>" data-pane="notes" aria-selected="<?php echo 'notes' === $tab ? 'true' : 'false'; ?>" class="<?php echo 'notes' === $tab ? 'is-current' : ''; ?>">
                            <?php esc_html_e( 'Private notes', 'plug-chatbot' ); ?>
                            <?php if ( $notes ) : ?>
                                <span class="nafcorp-ui-badge"><?php echo esc_html( number_format_i18n( count( $notes ) ) ); ?></span>
                            <?php endif; ?>
                        </a>
                    </div>

                    <div class="nafcorp-ui-pane" data-pane-body="chat"<?php echo 'chat' !== $tab ? ' hidden' : ''; ?>>
                        <ol class="nafcorp-ui-thread" data-inbox-thread aria-live="polite">
                            <?php foreach ( $messages as $message ) : ?>
                                <?php nafcorp_inbox_render_message( $message ); ?>
                            <?php endforeach; ?>
                        </ol>

                        <?php nafcorp_inbox_action_form( 'reply', $conv_id, $return, 'nafcorp-ui-reply' ); ?>
                            <?php if ( ! $is_team ) : ?>
                                <p class="nafcorp-ui-reply-hint"><?php esc_html_e( 'Sending a reply takes the chat over from the AI.', 'plug-chatbot' ); ?></p>
                            <?php endif; ?>
                            <label class="screen-reader-text" for="nafcorp-reply-body"><?php esc_html_e( 'Your reply', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-reply-body" name="body" rows="3" maxlength="<?php echo (int) NAFCORP_INBOX_REPLY_MAX; ?>" placeholder="<?php esc_attr_e( 'Write a reply. Type / for saved replies. Ctrl+Enter sends.', 'plug-chatbot' ); ?>" required></textarea>
                            <div class="nafcorp-ui-reply-bar">
                                <div class="nafcorp-ui-saved-replies" data-saved-replies>
                                    <button type="button" class="nafcorp-ui-btn is-quiet" aria-expanded="false" aria-controls="nafcorp-saved-list" data-saved-toggle><?php esc_html_e( 'Saved replies', 'plug-chatbot' ); ?></button>
                                    <div class="nafcorp-ui-saved-menu" id="nafcorp-saved-list" hidden>
                                        <?php if ( ! $replies ) : ?>
                                            <p class="nafcorp-ui-help"><?php esc_html_e( 'No saved replies yet.', 'plug-chatbot' ); ?> <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'replies' ) ) ); ?>"><?php esc_html_e( 'Add one', 'plug-chatbot' ); ?></a></p>
                                        <?php else : ?>
                                            <ul role="listbox" aria-label="<?php esc_attr_e( 'Saved replies', 'plug-chatbot' ); ?>">
                                                <?php foreach ( $replies as $reply ) : ?>
                                                    <li><button type="button" role="option" data-reply-body="<?php echo esc_attr( $reply['body'] ); ?>"><strong><?php echo esc_html( $reply['title'] ); ?></strong><span><?php echo esc_html( wp_html_excerpt( $reply['body'], 90, '…' ) ); ?></span></button></li>
                                                <?php endforeach; ?>
                                            </ul>
                                            <p class="nafcorp-ui-saved-manage"><a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'replies' ) ) ); ?>"><?php esc_html_e( 'Manage saved replies', 'plug-chatbot' ); ?></a></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="nafcorp-ui-reply-status" data-reply-status role="status"></span>
                                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Send', 'plug-chatbot' ); ?></button>
                            </div>
                        </form>
                    </div>

                    <div class="nafcorp-ui-pane" data-pane-body="notes"<?php echo 'notes' !== $tab ? ' hidden' : ''; ?>>
                        <div class="nafcorp-ui-summary-bar">
                            <p><?php esc_html_e( 'Let the AI read this chat and write a short summary for your team: what the visitor wants, key facts, mood, what was done and the next step.', 'plug-chatbot' ); ?></p>
                            <?php nafcorp_inbox_action_form( 'summary', $conv_id, add_query_arg( 'pane', 'notes', $return ), 'nafcorp-ui-inline-form nafcorp-ui-summary-form' ); ?>
                                <button type="submit" class="nafcorp-ui-btn"><?php echo nafcorp_app_icon( 'sparkles', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG markup. ?> <?php esc_html_e( 'Write an AI summary', 'plug-chatbot' ); ?></button>
                            </form>
                        </div>
                        <?php nafcorp_inbox_action_form( 'note', $conv_id, add_query_arg( 'pane', 'notes', $return ), 'nafcorp-ui-note-form' ); ?>
                            <label for="nafcorp-note-body"><?php esc_html_e( 'Add a note for your team. The visitor never sees it.', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-note-body" name="body" rows="3" maxlength="<?php echo (int) NAFCORP_INBOX_NOTE_MAX; ?>" required></textarea>
                            <p><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Add note', 'plug-chatbot' ); ?></button></p>
                        </form>
                        <?php if ( ! $notes ) : ?>
                            <p class="nafcorp-ui-help"><?php esc_html_e( 'No notes yet.', 'plug-chatbot' ); ?></p>
                        <?php else : ?>
                            <ul class="nafcorp-ui-notes">
                                <?php foreach ( $notes as $note ) : ?>
                                    <li>
                                        <div class="nafcorp-ui-note-top">
                                            <strong><?php echo esc_html( $members[ (int) $note['user_id'] ] ?? nafcorp_inbox_agent_name( (int) $note['user_id'] ) ); ?></strong>
                                            <time><?php echo esc_html( nafcorp_app_when( $note['created_at'] ) ); ?></time>
                                            <?php nafcorp_inbox_action_form( 'delete_note', $conv_id, add_query_arg( 'pane', 'notes', $return ), 'nafcorp-ui-inline-form', __( 'Delete this note?', 'plug-chatbot' ) ); ?>
                                                <input type="hidden" name="note_id" value="<?php echo (int) $note['id']; ?>">
                                                <button type="submit" class="nafcorp-ui-link-btn"><?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                                            </form>
                                        </div>
                                        <p><?php echo nl2br( esc_html( $note['body'] ) ); ?></p>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </section>

                <?php nafcorp_inbox_render_customer( $conversation, $return, $tags, $colors ); ?>
            <?php endif; ?>
        </div>
        <?php
        nafcorp_app_close_page();
    }
}

/* ------------------------------------------------------------------ customer panel */

if ( ! function_exists( 'nafcorp_inbox_render_customer' ) ) {
    function nafcorp_inbox_render_customer( $conversation, $return, $tags, $colors ) {
        global $wpdb;
        $conv_id = (int) $conversation['id'];
        $who     = nafcorp_inbox_who( $conversation );
        $lead    = null;
        if ( (int) $conversation['lead_id'] > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', nafcorp_table( 'leads' ), (int) $conversation['lead_id'] ), ARRAY_A );
        }
        $facts = ( '' !== (string) $conversation['visitor_key'] && function_exists( 'nafcorp_memory_facts' ) ) ? nafcorp_memory_facts( $conversation['visitor_key'] ) : array();

        // Earlier chats from the same browser or email.
        $past = array();
        if ( '' !== (string) $conversation['visitor_key'] || '' !== (string) $conversation['visitor_email'] ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $past = (array) $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT id, first_question, last_message_at, status FROM %i WHERE id <> %d AND message_count > 0 AND ( ( visitor_key <> %s AND visitor_key = %s ) OR ( visitor_email <> %s AND visitor_email = %s ) ) ORDER BY last_message_at DESC LIMIT 5',
                    nafcorp_table( 'conversations' ),
                    $conv_id,
                    '',
                    (string) $conversation['visitor_key'],
                    '',
                    (string) $conversation['visitor_email']
                ),
                ARRAY_A
            );
        }
        $on      = nafcorp_inbox_conversation_tag_ids( $conv_id );
        $details = array_filter(
            array(
                __( 'Page', 'plug-chatbot' )     => '' !== (string) $conversation['source_url'] ? nafcorp_app_path( $conversation['source_url'] ) : '',
                __( 'Started', 'plug-chatbot' )  => nafcorp_app_when( $conversation['created_at'] ),
                __( 'Messages', 'plug-chatbot' ) => number_format_i18n( (int) $conversation['message_count'] ),
                __( 'Language', 'plug-chatbot' ) => strtoupper( (string) $conversation['language'] ),
                __( 'Country', 'plug-chatbot' )  => (string) $conversation['country'],
                __( 'Visitor', 'plug-chatbot' )  => ! empty( $conversation['is_returning'] ) ? __( 'Returning', 'plug-chatbot' ) : __( 'New', 'plug-chatbot' ),
            )
        );
        ?>
        <aside class="nafcorp-ui-card nafcorp-ui-inbox-customer" aria-label="<?php esc_attr_e( 'Customer', 'plug-chatbot' ); ?>">
            <div class="nafcorp-ui-customer-head">
                <span class="nafcorp-ui-initials is-large" aria-hidden="true"><?php echo esc_html( nafcorp_inbox_initials( $who ) ); ?></span>
                <div>
                    <strong><?php echo esc_html( $who ); ?></strong>
                    <?php if ( '' !== (string) $conversation['visitor_email'] ) : ?>
                        <a href="<?php echo esc_url( 'mailto:' . $conversation['visitor_email'] ); ?>"><?php echo esc_html( $conversation['visitor_email'] ); ?></a>
                    <?php endif; ?>
                    <?php if ( '' !== (string) $conversation['visitor_phone'] ) : ?>
                        <a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $conversation['visitor_phone'] ) ); ?>"><?php echo esc_html( $conversation['visitor_phone'] ); ?></a>
                    <?php endif; ?>
                </div>
            </div>

            <dl class="nafcorp-ui-details">
                <?php foreach ( $details as $label => $value ) : ?>
                    <dt><?php echo esc_html( $label ); ?></dt>
                    <dd>
                        <?php if ( __( 'Page', 'plug-chatbot' ) === $label ) : ?>
                            <a href="<?php echo esc_url( $conversation['source_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $value ); ?></a>
                        <?php else : ?>
                            <?php echo esc_html( $value ); ?>
                        <?php endif; ?>
                    </dd>
                <?php endforeach; ?>
            </dl>

            <?php if ( $lead ) : ?>
                <?php
                $band  = nafcorp_lead_band( (int) $lead['score'], (string) $lead['status'] );
                $bands = array(
                    'hot'  => __( 'Hot', 'plug-chatbot' ),
                    'warm' => __( 'Warm', 'plug-chatbot' ),
                    'cold' => __( 'Cold', 'plug-chatbot' ),
                );
                ?>
                <div class="nafcorp-ui-customer-block">
                    <h3><?php esc_html_e( 'Lead', 'plug-chatbot' ); ?> <span class="nafcorp-ui-score is-<?php echo esc_attr( $band ); ?>"><?php echo esc_html( $bands[ $band ] ); ?> <b><?php echo esc_html( number_format_i18n( (int) $lead['score'] ) ); ?></b></span></h3>
                    <dl class="nafcorp-ui-details">
                        <?php foreach ( array( 'budget' => __( 'Budget', 'plug-chatbot' ), 'timeline' => __( 'When', 'plug-chatbot' ), 'need' => __( 'Need', 'plug-chatbot' ) ) as $key => $label ) : ?>
                            <?php if ( ! empty( $lead[ $key ] ) ) : ?>
                                <dt><?php echo esc_html( $label ); ?></dt>
                                <dd><?php echo esc_html( $lead[ $key ] ); ?></dd>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </dl>
                    <a class="nafcorp-ui-card-link" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-leads', array( 's' => $lead['email'] ) ) ); ?>"><?php esc_html_e( 'Open in Leads', 'plug-chatbot' ); ?> &rarr;</a>
                </div>
            <?php endif; ?>

            <div class="nafcorp-ui-customer-block">
                <h3><?php esc_html_e( 'Tags', 'plug-chatbot' ); ?> <a class="nafcorp-ui-h3-link" href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'tags' ) ) ); ?>"><?php esc_html_e( 'Manage', 'plug-chatbot' ); ?></a></h3>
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
                    <div class="nafcorp-ui-inline">
                        <label class="screen-reader-text" for="nafcorp-new-tag"><?php esc_html_e( 'New tag', 'plug-chatbot' ); ?></label>
                        <input type="text" id="nafcorp-new-tag" name="new_tag" maxlength="40" size="8" placeholder="<?php esc_attr_e( 'New tag, for example Refund', 'plug-chatbot' ); ?>">
                        <button type="submit" class="nafcorp-ui-btn"><?php echo $tags ? esc_html__( 'Save', 'plug-chatbot' ) : esc_html__( 'Add', 'plug-chatbot' ); ?></button>
                    </div>
                </form>
            </div>

            <?php if ( $facts ) : ?>
                <div class="nafcorp-ui-customer-block">
                    <h3><?php esc_html_e( 'The chatbot remembers', 'plug-chatbot' ); ?></h3>
                    <dl class="nafcorp-ui-details">
                        <?php foreach ( $facts as $type => $value ) : ?>
                            <dt><?php echo esc_html( nafcorp_memory_fact_types()[ $type ]['label'] ?? $type ); ?></dt>
                            <dd><?php echo esc_html( $value ); ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php endif; ?>

            <div class="nafcorp-ui-customer-block">
                <h3><?php esc_html_e( 'Earlier chats', 'plug-chatbot' ); ?></h3>
                <?php if ( ! $past ) : ?>
                    <p class="nafcorp-ui-help"><?php esc_html_e( 'This is their first chat.', 'plug-chatbot' ); ?></p>
                <?php else : ?>
                    <ul class="nafcorp-ui-past">
                        <?php foreach ( $past as $row ) : ?>
                            <li>
                                <a href="<?php echo esc_url( nafcorp_inbox_url( array( 'conversation' => (int) $row['id'] ) ) ); ?>"><?php echo esc_html( '' !== $row['first_question'] ? wp_html_excerpt( $row['first_question'], 60, '…' ) : __( 'Conversation', 'plug-chatbot' ) ); ?></a>
                                <span><?php echo esc_html( nafcorp_app_ago( $row['last_message_at'] ) ); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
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
                'text'         => array(
                    'sending' => __( 'Sending…', 'plug-chatbot' ),
                    'sent'    => __( 'Sent', 'plug-chatbot' ),
                    'failed'  => __( 'Not sent. Try again.', 'plug-chatbot' ),
                    'team'    => __( 'Team is answering', 'plug-chatbot' ),
                    'ai'      => __( 'AI is answering', 'plug-chatbot' ),
                    'closed'  => __( 'Closed', 'plug-chatbot' ),
                    'summarizing' => __( 'Writing the summary…', 'plug-chatbot' ),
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
            $value = wp_unslash( $post[ $key ] );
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
            case 'reply':
                $result = nafcorp_inbox_agent_reply( $conversation_id, $user_id, $text( 'body', true ) );
                return is_wp_error( $result ) ? array( 'notice' => 'invalid', 'error' => $result->get_error_message() ) : array( 'notice' => 'replied', 'message_id' => $result );
            case 'note':
                return array( 'notice' => is_wp_error( nafcorp_inbox_add_note( $conversation_id, $user_id, $text( 'body', true ) ) ) ? 'invalid' : 'note' );
            case 'summary':
                $note = nafcorp_inbox_summarize( $conversation_id, $user_id );
                return array( 'notice' => is_wp_error( $note ) ? 'summary_' . $note->get_error_code() : 'summary' );
            case 'delete_note':
                return array( 'notice' => nafcorp_inbox_delete_note( absint( $post['note_id'] ?? 0 ) ) ? 'saved' : 'error' );
            case 'tags':
                $ids = isset( $post['tag_ids'] ) && is_array( $post['tag_ids'] ) ? array_map( 'absint', wp_unslash( $post['tag_ids'] ) ) : array();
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
                global $wpdb;
                $wpdb->delete( nafcorp_table( 'messages' ), array( 'conversation_id' => $conversation_id ), array( '%d' ) );
                $done = $wpdb->delete( nafcorp_table( 'conversations' ), array( 'id' => $conversation_id ), array( '%d' ) );
                do_action( 'nafcorp_conversations_deleted', array( $conversation_id ) );
                return array( 'notice' => $done ? 'deleted' : 'error' );
        }
        return array( 'notice' => 'error' );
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
        $return = nafcorp_inbox_safe_return( isset( $_POST['return'] ) ? wp_unslash( $_POST['return'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw in nafcorp_inbox_safe_return.
        $result = nafcorp_inbox_run_action( $do, $id, $_POST );
        wp_safe_redirect( add_query_arg( 'nafcorp_notice', $result['notice'], $return ) );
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
        $result = nafcorp_inbox_run_action( 'reply', $id, $_POST );
        if ( 'replied' !== $result['notice'] ) {
            wp_send_json_error( array( 'error' => $result['error'] ?? __( 'Not sent. Try again.', 'plug-chatbot' ) ), 400 );
        }
        wp_send_json_success( nafcorp_inbox_poll_payload( $id, absint( $_POST['after'] ?? 0 ), '' ) );
    }
}
add_action( 'wp_ajax_nafcorp_inbox_reply', 'nafcorp_inbox_ajax_reply' );

if ( ! function_exists( 'nafcorp_inbox_poll_payload' ) ) {
    function nafcorp_inbox_poll_payload( $id, $after, $since ) {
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
                nafcorp_inbox_update( $id, array( 'team_seen_id' => (int) end( $out['messages'] )['id'] ) );
            }
        }
        $latest              = nafcorp_inbox_latest_activity();
        $out['since']        = $latest;
        $out['listChanged']  = '' !== $since && '' !== $latest && $latest > $since;
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_inbox_ajax_poll' ) ) {
    /**
     * Live updates: new messages in the open chat, and whether any other
     * chat changed. Two indexed queries.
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
        wp_send_json_success( nafcorp_inbox_poll_payload( $id, $after, $since ) );
    }
}
add_action( 'wp_ajax_nafcorp_inbox_poll', 'nafcorp_inbox_ajax_poll' );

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
        <form method="post" class="<?php echo esc_attr( $class ); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo '' !== $confirm ? ' onsubmit="return window.confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : ''; ?>>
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
            <textarea id="<?php echo esc_attr( $prefix ); ?>-body" name="body" rows="3" maxlength="2000" required placeholder="<?php esc_attr_e( 'Hi {first_name}, we are open Monday to Friday, 9am to 5pm.', 'plug-chatbot' ); ?>"><?php echo esc_textarea( $body ); ?></textarea>
            <span class="nafcorp-ui-help"><?php esc_html_e( 'Up to 2,000 characters. {first_name}, {name} and {email} are filled in with the visitor’s details.', 'plug-chatbot' ); ?></span>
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
                    echo esc_html( sprintf( __( '%s of 100 saved replies', 'plug-chatbot' ), number_format_i18n( count( $replies ) ) ) );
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
            $value = wp_unslash( $post[ $key ] );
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
        if ( ! current_user_can( nafcorp_inbox_capability() ) ) {
            wp_die( esc_html__( 'You are not allowed to do this.', 'plug-chatbot' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'nafcorp_inbox_settings', 'nafcorp_inbox_settings_nonce' );
        $do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
        $result = nafcorp_inbox_settings_run( $do, $_POST );
        if ( ! empty( $result['error'] ) ) {
            set_transient( 'nafcorp_inbox_err_' . get_current_user_id(), $result['error'], MINUTE_IN_SECONDS );
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => $result['tab'], 'nafcorp_notice' => $result['notice'] ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_inbox_settings', 'nafcorp_inbox_settings_handle_post' );
