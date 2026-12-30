<?php
/**
 * Ticket routing: departments, automatic assignment to the team member with
 * the fewest open chats, out of office with a "back on" date, and a check
 * every 5 minutes for chats still waiting for someone. Off by default.
 *
 * The department is found from words in the visitor's messages (keywords
 * the business sets). No AI is used and nothing is sent to another service.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_ROUTING_OPTION' ) ) {
    define( 'NAFCORP_ROUTING_OPTION', 'nafcorp_routing' );
}
if ( ! defined( 'NAFCORP_AWAY_META' ) ) {
    define( 'NAFCORP_AWAY_META', 'nafcorp_away_until' );
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_routing_clean_keywords' ) ) {
    /**
     * "price, quote" or one per line -> up to 30 lowercase keywords.
     *
     * @param string|array $raw Keywords.
     * @return string[]
     */
    function nafcorp_routing_clean_keywords( $raw ) {
        $list = is_array( $raw ) ? $raw : preg_split( '/[\r\n,;]+/', (string) $raw );
        $out  = array();
        foreach ( (array) $list as $word ) {
            $word = trim( mb_strtolower( sanitize_text_field( (string) $word ) ) );
            if ( '' !== $word && mb_strlen( $word ) <= 40 && ! in_array( $word, $out, true ) ) {
                $out[] = $word;
            }
        }
        return array_slice( $out, 0, 30 );
    }
}

if ( ! function_exists( 'nafcorp_routing_normalize' ) ) {
    /**
     * Clean stored or submitted routing settings.
     *
     * @param mixed $raw Settings.
     * @return array
     */
    function nafcorp_routing_normalize( $raw ) {
        $raw   = is_array( $raw ) ? $raw : array();
        $depts = array();
        $ids   = array();
        foreach ( (array) ( $raw['departments'] ?? array() ) as $d ) {
            if ( ! is_array( $d ) ) {
                continue;
            }
            $name = trim( sanitize_text_field( (string) ( $d['name'] ?? '' ) ) );
            if ( '' === $name ) {
                continue;
            }
            $id = sanitize_key( (string) ( $d['id'] ?? '' ) );
            if ( ! preg_match( '/^d_[a-z0-9]{6,12}$/', $id ) || isset( $ids[ $id ] ) ) {
                $id = 'd_' . strtolower( wp_generate_password( 8, false, false ) );
            }
            $ids[ $id ] = true;
            $members    = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $d['members'] ?? array() ) ) ) ) );
            $depts[]    = array(
                'id'       => $id,
                'name'     => mb_substr( $name, 0, 40 ),
                'members'  => array_slice( $members, 0, 100 ),
                'keywords' => nafcorp_routing_clean_keywords( $d['keywords'] ?? array() ),
            );
            if ( count( $depts ) >= 20 ) {
                break;
            }
        }
        $default = sanitize_key( (string) ( $raw['default'] ?? '' ) );
        return array(
            'enabled'     => ! empty( $raw['enabled'] ),
            'max_open'    => min( 50, max( 1, (int) ( $raw['max_open'] ?? 5 ) ) ),
            'default'     => isset( $ids[ $default ] ) ? $default : '',
            'departments' => $depts,
        );
    }
}

if ( ! function_exists( 'nafcorp_routing_settings' ) ) {
    /**
     * @return array{enabled: bool, max_open: int, default: string, departments: array}
     */
    function nafcorp_routing_settings() {
        return nafcorp_routing_normalize( get_option( NAFCORP_ROUTING_OPTION, array() ) );
    }
}

if ( ! function_exists( 'nafcorp_routing_departments' ) ) {
    /**
     * Department id => name.
     *
     * @return array<string, string>
     */
    function nafcorp_routing_departments() {
        $out = array();
        foreach ( nafcorp_routing_settings()['departments'] as $d ) {
            $out[ $d['id'] ] = $d['name'];
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_routing_on' ) ) {
    /**
     * Automatic assignment is on (never in the Playground).
     *
     * @return bool
     */
    function nafcorp_routing_on() {
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return false;
        }
        return nafcorp_routing_settings()['enabled'];
    }
}

/* ------------------------------------------------------------------ out of office */

if ( ! function_exists( 'nafcorp_routing_today' ) ) {
    function nafcorp_routing_today() {
        return wp_date( 'Y-m-d' );
    }
}

if ( ! function_exists( 'nafcorp_routing_away_until' ) ) {
    /**
     * The "back on" date (Y-m-d, site time zone) while away, or ''.
     *
     * @param int $user_id Team member.
     * @return string
     */
    function nafcorp_routing_away_until( $user_id ) {
        $date = (string) get_user_meta( (int) $user_id, NAFCORP_AWAY_META, true );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
            return '';
        }
        return $date > nafcorp_routing_today() ? $date : '';
    }
}

if ( ! function_exists( 'nafcorp_routing_set_away' ) ) {
    /**
     * Out of office until a date, or back now with ''. Open chats of an away
     * member move to someone else while routing is on.
     *
     * @param int    $user_id Team member.
     * @param string $date    Back on (Y-m-d), or ''.
     * @return bool|WP_Error
     */
    function nafcorp_routing_set_away( $user_id, $date ) {
        $user_id = (int) $user_id;
        if ( $user_id <= 0 || ! user_can( $user_id, nafcorp_inbox_capability() ) ) {
            return new WP_Error( 'user', __( 'This person cannot answer chats.', 'plug-chatbot' ) );
        }
        $date = trim( (string) $date );
        if ( '' === $date ) {
            delete_user_meta( $user_id, NAFCORP_AWAY_META );
            nafcorp_routing_sweep();
            return true;
        }
        $max = wp_date( 'Y-m-d', time() + YEAR_IN_SECONDS );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) || $date <= nafcorp_routing_today() || $date > $max ) {
            return new WP_Error( 'date', __( 'Pick a back-on date after today and within a year.', 'plug-chatbot' ) );
        }
        update_user_meta( $user_id, NAFCORP_AWAY_META, $date );
        nafcorp_routing_release_member( $user_id );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_routing_date_label' ) ) {
    function nafcorp_routing_date_label( $date ) {
        $ts = strtotime( $date . ' 12:00:00' );
        return $ts ? wp_date( (string) get_option( 'date_format', 'j M Y' ), $ts ) : (string) $date;
    }
}

/* ------------------------------------------------------------------ choosing */

if ( ! function_exists( 'nafcorp_routing_keyword_hits' ) ) {
    /**
     * How often a keyword appears in a text (whole words for Latin letters).
     *
     * @param string $text    Lowercase text.
     * @param string $keyword Lowercase keyword.
     * @return int
     */
    function nafcorp_routing_keyword_hits( $text, $keyword ) {
        if ( '' === $keyword ) {
            return 0;
        }
        if ( preg_match( '/^[\p{Latin}0-9 \'-]+$/u', $keyword ) ) {
            return (int) preg_match_all( '/(?<![\p{L}0-9])' . preg_quote( $keyword, '/' ) . '(?![\p{L}0-9])/u', $text );
        }
        return substr_count( $text, $keyword );
    }
}

if ( ! function_exists( 'nafcorp_routing_detect' ) ) {
    /**
     * The department for a chat from the visitor's words, else the default.
     *
     * @param array $conversation Conversation row.
     * @return string Department id or ''.
     */
    function nafcorp_routing_detect( $conversation ) {
        global $wpdb;
        $s = nafcorp_routing_settings();
        if ( ! $s['departments'] ) {
            return '';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $bodies = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT body FROM %i WHERE conversation_id = %d AND sender = %s ORDER BY id DESC LIMIT 20', nafcorp_table( 'messages' ), (int) $conversation['id'], 'visitor' ) );
        $text   = mb_strtolower( (string) ( $conversation['first_question'] ?? '' ) . "\n" . implode( "\n", $bodies ) );
        $best   = '';
        $score  = 0;
        foreach ( $s['departments'] as $d ) {
            $hits = 0;
            foreach ( $d['keywords'] as $word ) {
                $hits += nafcorp_routing_keyword_hits( $text, $word );
            }
            if ( $hits > $score ) {
                $best  = $d['id'];
                $score = $hits;
            }
        }
        return '' !== $best ? $best : $s['default'];
    }
}

if ( ! function_exists( 'nafcorp_routing_open_counts' ) ) {
    /**
     * Open chats per team member, in one indexed query.
     *
     * @param int[] $user_ids Team members.
     * @return array<int, int>
     */
    function nafcorp_routing_open_counts( $user_ids ) {
        global $wpdb;
        $user_ids = array_values( array_filter( array_map( 'absint', (array) $user_ids ) ) );
        $out      = array_fill_keys( $user_ids, 0 );
        if ( ! $user_ids ) {
            return $out;
        }
        $place = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = (array) $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $wpdb->prepare(
                "SELECT assignee_id, COUNT(*) AS c FROM %i WHERE assignee_id IN ({$place}) AND status = %s GROUP BY assignee_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %d placeholders.
                array_merge( array( nafcorp_table( 'conversations' ) ), $user_ids, array( 'open' ) )
            ),
            ARRAY_A
        );
        foreach ( $rows as $row ) {
            $out[ (int) $row['assignee_id'] ] = (int) $row['c'];
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_routing_members' ) ) {
    /**
     * Who can take chats of a department: its members, or the whole team
     * when there is no department or it has no members.
     *
     * @param string $dept Department id.
     * @return int[]
     */
    function nafcorp_routing_members( $dept ) {
        $team = array_keys( nafcorp_inbox_team_members() );
        foreach ( nafcorp_routing_settings()['departments'] as $d ) {
            if ( $d['id'] === $dept && $d['members'] ) {
                return array_values( array_intersect( $d['members'], $team ) );
            }
        }
        return $team;
    }
}

if ( ! function_exists( 'nafcorp_routing_pick' ) ) {
    /**
     * The available member with the fewest open chats, under the limit.
     *
     * @param string $dept    Department id.
     * @param int    $exclude Member to skip.
     * @return int User id or 0.
     */
    function nafcorp_routing_pick( $dept, $exclude = 0 ) {
        $max    = nafcorp_routing_settings()['max_open'];
        $people = array();
        foreach ( nafcorp_routing_members( $dept ) as $uid ) {
            if ( (int) $uid !== (int) $exclude && '' === nafcorp_routing_away_until( $uid ) ) {
                $people[] = (int) $uid;
            }
        }
        $best  = 0;
        $least = PHP_INT_MAX;
        foreach ( nafcorp_routing_open_counts( $people ) as $uid => $open ) {
            if ( $open < $max && $open < $least ) {
                $best  = (int) $uid;
                $least = $open;
            }
        }
        return $best;
    }
}

/* ------------------------------------------------------------------ assigning */

if ( ! function_exists( 'nafcorp_routing_set_department' ) ) {
    /**
     * Set a chat's department ('' = none).
     *
     * @param int    $id   Conversation.
     * @param string $dept Department id.
     * @return bool
     */
    function nafcorp_routing_set_department( $id, $dept ) {
        $dept = sanitize_key( (string) $dept );
        if ( '' !== $dept && ! isset( nafcorp_routing_departments()[ $dept ] ) ) {
            return false;
        }
        if ( ! nafcorp_inbox_get( $id ) ) {
            return false;
        }
        return nafcorp_inbox_update( $id, array( 'department' => $dept ) );
    }
}

if ( ! function_exists( 'nafcorp_routing_route' ) ) {
    /**
     * Assign an open, unassigned chat that needs the team.
     *
     * @param int    $id   Conversation.
     * @param string $note Extra line for the private note (why it moved).
     * @return int The team member it went to, or 0.
     */
    function nafcorp_routing_route( $id, $note = '' ) {
        global $wpdb;
        if ( ! nafcorp_routing_on() ) {
            return 0;
        }
        $c = nafcorp_inbox_get( (int) $id );
        if ( ! $c || 'open' !== $c['status'] || (int) $c['assignee_id'] > 0 ) {
            return 0;
        }
        $dept = (string) ( $c['department'] ?? '' );
        if ( '' === $dept || ! isset( nafcorp_routing_departments()[ $dept ] ) ) {
            $dept = nafcorp_routing_detect( $c );
            if ( $dept !== (string) ( $c['department'] ?? '' ) ) {
                nafcorp_inbox_update( (int) $id, array( 'department' => $dept ) );
            }
        }
        $uid = nafcorp_routing_pick( $dept );
        if ( $uid <= 0 ) {
            return 0;
        }
        // Only if still unassigned, so two requests never assign it twice.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET assignee_id = %d WHERE id = %d AND assignee_id = 0 AND status = %s', nafcorp_table( 'conversations' ), $uid, (int) $id, 'open' ) );
        if ( ! $done ) {
            return 0;
        }
        $names = nafcorp_routing_departments();
        $who   = nafcorp_inbox_agent_name( $uid );
        $line  = isset( $names[ $dept ] )
            /* translators: 1: team member, 2: department. */
            ? sprintf( __( 'Auto-assigned to %1$s (%2$s).', 'plug-chatbot' ), $who, $names[ $dept ] )
            /* translators: %s: team member. */
            : sprintf( __( 'Auto-assigned to %s.', 'plug-chatbot' ), $who );
        nafcorp_inbox_add_note( (int) $id, 0, trim( $line . ' ' . $note ) . ' ' . __( 'They had the fewest open chats.', 'plug-chatbot' ) );
        /** This action is documented in includes/inbox.php */
        do_action( 'nafcorp_conversation_assigned', (int) $id, $uid );
        return $uid;
    }
}

if ( ! function_exists( 'nafcorp_routing_release_member' ) ) {
    /**
     * Move the open chats of someone who is away to the rest of the team.
     *
     * @param int $user_id Team member.
     * @param int $limit   Most chats to move now (the rest on the next check).
     * @return int Chats moved or unassigned.
     */
    function nafcorp_routing_release_member( $user_id, $limit = 50 ) {
        global $wpdb;
        if ( ! nafcorp_routing_on() ) {
            return 0;
        }
        $back = nafcorp_routing_away_until( $user_id );
        if ( '' === $back ) {
            return 0;
        }
        $table = nafcorp_table( 'conversations' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $ids = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE assignee_id = %d AND status = %s ORDER BY last_message_at DESC LIMIT %d', $table, (int) $user_id, 'open', max( 1, (int) $limit ) ) );
        $who = nafcorp_inbox_agent_name( (int) $user_id );
        /* translators: 1: team member, 2: date. */
        $why = sprintf( __( '%1$s is out of office until %2$s.', 'plug-chatbot' ), $who, nafcorp_routing_date_label( $back ) );
        $n   = 0;
        foreach ( $ids as $id ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            if ( ! $wpdb->query( $wpdb->prepare( 'UPDATE %i SET assignee_id = 0 WHERE id = %d AND assignee_id = %d', $table, (int) $id, (int) $user_id ) ) ) {
                continue;
            }
            ++$n;
            if ( ! nafcorp_routing_route( (int) $id, $why ) ) {
                nafcorp_inbox_add_note( (int) $id, 0, $why . ' ' . __( 'Nobody else is free right now, so the chat waits for the next free team member.', 'plug-chatbot' ) );
            }
        }
        return $n;
    }
}

if ( ! function_exists( 'nafcorp_routing_sweep' ) ) {
    /**
     * Every 5 minutes (and when someone is back): move chats of people who
     * are away, then assign chats still waiting for someone. At most 50 each.
     *
     * @return int Chats assigned.
     */
    function nafcorp_routing_sweep() {
        global $wpdb;
        if ( ! nafcorp_routing_on() ) {
            return 0;
        }
        foreach ( array_keys( nafcorp_inbox_team_members() ) as $uid ) {
            if ( '' !== nafcorp_routing_away_until( $uid ) ) {
                nafcorp_routing_release_member( $uid, 20 );
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $ids = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE waiting_since IS NOT NULL AND status = %s AND assignee_id = 0 ORDER BY waiting_since ASC LIMIT 50', nafcorp_table( 'conversations' ), 'open' ) );
        $n   = 0;
        foreach ( $ids as $id ) {
            if ( nafcorp_routing_route( (int) $id ) ) {
                ++$n;
            }
        }
        return $n;
    }
}
add_action( 'nafcorp_routing_sweep', 'nafcorp_routing_sweep', 10, 0 );

if ( ! function_exists( 'nafcorp_routing_on_request' ) ) {
    /**
     * A visitor asked for a person or left a ticket.
     *
     * @param int $id Conversation.
     */
    function nafcorp_routing_on_request( $id ) {
        nafcorp_routing_route( (int) $id );
    }
}
add_action( 'nafcorp_person_requested', 'nafcorp_routing_on_request', 5 );
add_action( 'nafcorp_ticket_created', 'nafcorp_routing_on_request', 5 );

/* ------------------------------------------------------------------ schedule */

if ( ! function_exists( 'nafcorp_routing_cron_schedules' ) ) {
    function nafcorp_routing_cron_schedules( $schedules ) {
        if ( ! isset( $schedules['nafcorp_five_minutes'] ) ) {
            $schedules['nafcorp_five_minutes'] = array(
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display'  => __( 'Every 5 minutes (Plug ChatBot routing)', 'plug-chatbot' ),
            );
        }
        return $schedules;
    }
}
add_filter( 'cron_schedules', 'nafcorp_routing_cron_schedules' );

if ( ! function_exists( 'nafcorp_routing_schedule' ) ) {
    /**
     * Keep the 5-minute check only while routing is on.
     */
    function nafcorp_routing_schedule() {
        $on   = nafcorp_routing_settings()['enabled'];
        $next = wp_next_scheduled( 'nafcorp_routing_sweep' );
        if ( $on && ! $next ) {
            wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'nafcorp_five_minutes', 'nafcorp_routing_sweep' );
        } elseif ( ! $on && $next ) {
            wp_unschedule_hook( 'nafcorp_routing_sweep' );
        }
    }
}
add_action( 'admin_init', 'nafcorp_routing_schedule' );

/* ------------------------------------------------------------------ saving */

if ( ! function_exists( 'nafcorp_routing_save_post' ) ) {
    /**
     * Settings, Routing: save.
     */
    function nafcorp_routing_save_post() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_routing_save' );
        // Every value is cleaned again in nafcorp_routing_normalize().
        $depts = isset( $_POST['dept'] ) && is_array( $_POST['dept'] ) ? map_deep( wp_unslash( $_POST['dept'] ), 'sanitize_textarea_field' ) : array();
        $away  = isset( $_POST['away'] ) && is_array( $_POST['away'] ) ? map_deep( wp_unslash( $_POST['away'] ), 'sanitize_text_field' ) : array();
        $raw   = array(
            'enabled'     => ! empty( $_POST['routing_enabled'] ),
            'max_open'    => isset( $_POST['routing_max_open'] ) ? absint( $_POST['routing_max_open'] ) : 5,
            'default'     => isset( $_POST['routing_default'] ) ? sanitize_key( wp_unslash( $_POST['routing_default'] ) ) : '',
            'departments' => array(),
        );
        foreach ( $depts as $d ) {
            if ( ! is_array( $d ) || ! empty( $d['remove'] ) ) {
                continue;
            }
            $id = (string) ( $d['id'] ?? '' );
            if ( '' === $id && '' !== trim( (string) ( $d['name'] ?? '' ) ) ) {
                // The "Add a department" row: its id is made here so it can be the default.
                $id = 'd_' . strtolower( wp_generate_password( 8, false, false ) );
                if ( 'new' === $raw['default'] ) {
                    $raw['default'] = $id;
                }
            }
            $raw['departments'][] = array(
                'id'       => $id,
                'name'     => (string) ( $d['name'] ?? '' ),
                'members'  => (array) ( $d['members'] ?? array() ),
                'keywords' => (string) ( $d['keywords'] ?? '' ),
            );
        }
        $clean = nafcorp_routing_normalize( $raw );
        update_option( NAFCORP_ROUTING_OPTION, $clean, false );
        nafcorp_routing_schedule();

        $bad = false;
        foreach ( $away as $uid => $date ) {
            $uid  = absint( $uid );
            $date = (string) $date;
            if ( $uid <= 0 || $date === (string) get_user_meta( $uid, NAFCORP_AWAY_META, true ) || ( '' === $date && '' === nafcorp_routing_away_until( $uid ) ) ) {
                continue;
            }
            if ( is_wp_error( nafcorp_routing_set_away( $uid, $date ) ) ) {
                $bad = true;
            }
        }
        if ( $clean['enabled'] ) {
            nafcorp_routing_sweep();
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-site-settings', array( 'tab' => 'routing', 'nafcorp_notice' => $bad ? 'routing_date' : 'saved' ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_routing_save', 'nafcorp_routing_save_post' );

if ( ! function_exists( 'nafcorp_routing_away_post' ) ) {
    /**
     * Conversations page: "I'm away until" / "I'm back" for yourself.
     */
    function nafcorp_routing_away_post() {
        nafcorp_app_require_cap( true );
        check_admin_referer( 'nafcorp_routing_away' );
        $date   = isset( $_POST['away_until'] ) && ! isset( $_POST['back'] ) ? sanitize_text_field( wp_unslash( $_POST['away_until'] ) ) : '';
        $result = nafcorp_routing_set_away( get_current_user_id(), $date );
        $notice = is_wp_error( $result ) ? 'routing_date' : ( '' === $date ? 'back' : 'away' );
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'nafcorp_notice' => $notice ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_routing_away', 'nafcorp_routing_away_post' );

/* ------------------------------------------------------------------ settings tab */

if ( ! function_exists( 'nafcorp_routing_render_settings' ) ) {
    /**
     * Settings, Routing tab.
     */
    function nafcorp_routing_render_settings() {
        $s       = nafcorp_routing_settings();
        $team    = nafcorp_inbox_team_members();
        $counts  = nafcorp_routing_open_counts( array_keys( $team ) );
        $rows    = $s['departments'];
        $rows[]  = array(
            'id'       => '',
            'name'     => '',
            'members'  => array(),
            'keywords' => array(),
        );
        ?>
        <form class="nafcorp-ui-card nafcorp-rt" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
            <input type="hidden" name="action" value="nafcorp_routing_save">
            <?php wp_nonce_field( 'nafcorp_routing_save' ); ?>
            <?php nafcorp_app_card_head( 'users', __( 'Ticket routing', 'plug-chatbot' ), __( 'Send each chat that needs a person, and each ticket, to the right department and to the team member with the fewest open chats.', 'plug-chatbot' ) ); ?>

            <?php nafcorp_builder_switch( 'routing_enabled', $s['enabled'], __( 'Assign chats and tickets automatically', 'plug-chatbot' ), __( 'When a visitor asks for a person or leaves a ticket. Chats nobody can take yet are checked again every 5 minutes.', 'plug-chatbot' ) ); ?>
            <p class="nafcorp-rt-field">
                <label for="nafcorp-rt-max"><?php esc_html_e( 'Most open chats per person', 'plug-chatbot' ); ?></label>
                <input type="number" id="nafcorp-rt-max" name="routing_max_open" min="1" max="50" value="<?php echo (int) $s['max_open']; ?>">
                <small><?php esc_html_e( 'Someone with this many open chats gets no new ones until they close one.', 'plug-chatbot' ); ?></small>
            </p>

            <h3><?php esc_html_e( 'Departments', 'plug-chatbot' ); ?></h3>
            <p class="nafcorp-ui-help"><?php esc_html_e( 'A chat goes to the department whose words the visitor uses most. Leave the people empty to let the whole team take that department\'s chats.', 'plug-chatbot' ); ?></p>
            <?php if ( ! $team ) : ?>
                <p class="nafcorp-ui-help"><?php esc_html_e( 'Add team members first (Email & logs, Team members).', 'plug-chatbot' ); ?></p>
            <?php endif; ?>
            <div class="nafcorp-rt-depts">
                <?php foreach ( $rows as $i => $d ) : ?>
                    <?php $is_new = '' === $d['id']; ?>
                    <fieldset class="nafcorp-rt-dept<?php echo $is_new ? ' is-new' : ''; ?>">
                        <legend><?php echo $is_new ? esc_html__( 'Add a department', 'plug-chatbot' ) : esc_html( $d['name'] ); ?></legend>
                        <input type="hidden" name="dept[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( $d['id'] ); ?>">
                        <p class="nafcorp-rt-field">
                            <label for="nafcorp-rt-name-<?php echo (int) $i; ?>"><?php esc_html_e( 'Name', 'plug-chatbot' ); ?></label>
                            <input type="text" id="nafcorp-rt-name-<?php echo (int) $i; ?>" name="dept[<?php echo (int) $i; ?>][name]" maxlength="40" value="<?php echo esc_attr( $d['name'] ); ?>" placeholder="<?php esc_attr_e( 'For example Sales', 'plug-chatbot' ); ?>">
                        </p>
                        <p class="nafcorp-rt-field">
                            <label for="nafcorp-rt-words-<?php echo (int) $i; ?>"><?php esc_html_e( 'Words visitors use', 'plug-chatbot' ); ?></label>
                            <textarea id="nafcorp-rt-words-<?php echo (int) $i; ?>" name="dept[<?php echo (int) $i; ?>][keywords]" rows="2" placeholder="<?php esc_attr_e( 'price, quote, buy, discount', 'plug-chatbot' ); ?>"><?php echo esc_textarea( implode( ', ', $d['keywords'] ) ); ?></textarea>
                        </p>
                        <?php if ( $team ) : ?>
                            <div class="nafcorp-rt-field">
                                <span class="nafcorp-rt-label"><?php esc_html_e( 'People', 'plug-chatbot' ); ?></span>
                                <div class="nafcorp-rt-people">
                                    <?php foreach ( $team as $uid => $name ) : ?>
                                        <label><input type="checkbox" name="dept[<?php echo (int) $i; ?>][members][]" value="<?php echo (int) $uid; ?>" <?php checked( in_array( (int) $uid, $d['members'], true ) ); ?>> <?php echo esc_html( $name ); ?></label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                        <div class="nafcorp-rt-row">
                            <label><input type="radio" name="routing_default" value="<?php echo esc_attr( $is_new ? 'new' : $d['id'] ); ?>" <?php checked( ! $is_new && $s['default'] === $d['id'] ); ?>> <?php esc_html_e( 'Default when no words match', 'plug-chatbot' ); ?></label>
                            <?php if ( ! $is_new ) : ?>
                                <label class="nafcorp-rt-remove"><input type="checkbox" name="dept[<?php echo (int) $i; ?>][remove]" value="1"> <?php esc_html_e( 'Remove', 'plug-chatbot' ); ?></label>
                            <?php endif; ?>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </div>
            <p class="nafcorp-rt-row"><label><input type="radio" name="routing_default" value="" <?php checked( '', $s['default'] ); ?>> <?php esc_html_e( 'No default: chats with no matching words go to the whole team', 'plug-chatbot' ); ?></label></p>

            <?php if ( $team ) : ?>
                <h3><?php esc_html_e( 'Team status', 'plug-chatbot' ); ?></h3>
                <p class="nafcorp-ui-help"><?php esc_html_e( 'Team members can also set this themselves on the Conversations page.', 'plug-chatbot' ); ?></p>
                <table class="nafcorp-rt-team">
                    <thead><tr><th><?php esc_html_e( 'Team member', 'plug-chatbot' ); ?></th><th><?php esc_html_e( 'Open chats', 'plug-chatbot' ); ?></th><th><?php esc_html_e( 'Out of office until', 'plug-chatbot' ); ?></th></tr></thead>
                    <tbody>
                        <?php foreach ( $team as $uid => $name ) : ?>
                            <?php $back = nafcorp_routing_away_until( $uid ); ?>
                            <tr>
                                <td><?php echo esc_html( $name ); ?> <span class="nafcorp-rt-status<?php echo '' !== $back ? ' is-away' : ''; ?>"><?php echo '' !== $back ? esc_html__( 'Away', 'plug-chatbot' ) : esc_html__( 'Available', 'plug-chatbot' ); ?></span></td>
                                <td><?php echo esc_html( number_format_i18n( $counts[ $uid ] ?? 0 ) ); ?></td>
                                <td><label class="screen-reader-text" for="nafcorp-rt-away-<?php echo (int) $uid; ?>"><?php /* translators: %s: team member. */ echo esc_html( sprintf( __( 'Out of office until, %s', 'plug-chatbot' ), $name ) ); ?></label><input type="date" id="nafcorp-rt-away-<?php echo (int) $uid; ?>" name="away[<?php echo (int) $uid; ?>]" value="<?php echo esc_attr( $back ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) ); ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p><button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Save routing', 'plug-chatbot' ); ?></button></p>
        </form>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_routing_render_away' ) ) {
    /**
     * Conversations page: your own out-of-office switch (only while routing is on).
     */
    function nafcorp_routing_render_away() {
        if ( ! nafcorp_routing_settings()['enabled'] ) {
            return;
        }
        $back = nafcorp_routing_away_until( get_current_user_id() );
        ?>
        <details class="nafcorp-ib-away<?php echo '' !== $back ? ' is-away' : ''; ?>">
            <summary>
                <i aria-hidden="true"></i>
                <?php
                echo '' !== $back
                    /* translators: %s: date. */
                    ? esc_html( sprintf( __( 'Away until %s', 'plug-chatbot' ), nafcorp_routing_date_label( $back ) ) )
                    : esc_html__( 'Available', 'plug-chatbot' );
                ?>
            </summary>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="nafcorp_routing_away">
                <?php wp_nonce_field( 'nafcorp_routing_away' ); ?>
                <?php if ( '' !== $back ) : ?>
                    <p><?php esc_html_e( 'You get no new chats while you are away.', 'plug-chatbot' ); ?></p>
                    <button type="submit" name="back" value="1" class="nafcorp-ib-btn is-primary is-small"><?php esc_html_e( 'I am back', 'plug-chatbot' ); ?></button>
                <?php else : ?>
                    <label for="nafcorp-away-until"><?php esc_html_e( 'Out of office, back on', 'plug-chatbot' ); ?></label>
                    <input type="date" id="nafcorp-away-until" name="away_until" required min="<?php echo esc_attr( wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ) ); ?>">
                    <p><?php esc_html_e( 'Your open chats move to the rest of the team, and you get no new ones until that day.', 'plug-chatbot' ); ?></p>
                    <button type="submit" class="nafcorp-ib-btn is-primary is-small"><?php esc_html_e( 'Set out of office', 'plug-chatbot' ); ?></button>
                <?php endif; ?>
            </form>
        </details>
        <?php
    }
}
