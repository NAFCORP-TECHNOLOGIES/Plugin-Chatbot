<?php
/**
 * Ratings: the visitor rates a chat (Bad / Okay / Good, plus a reason when
 * it was bad) and marks single AI answers helpful or not helpful.
 *
 * Same rules as the PluginChatBot app:
 * - A chat is rated once (a later rating replaces the first one).
 * - It is asked when the visitor ends a chat with at least 2 messages, or
 *   when the team closes a live chat.
 * - A reason is kept only with "Bad"; a comment sent on its own keeps the
 *   reason given before.
 * - The first time a chat becomes "Bad" the team gets a note in the chat.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_csat_scores' ) ) {
    /**
     * Score key => number (1 = Bad, 3 = Good).
     */
    function nafcorp_csat_scores() {
        return array(
            'bad'  => 1,
            'okay' => 2,
            'good' => 3,
        );
    }
}

if ( ! function_exists( 'nafcorp_csat_score_labels' ) ) {
    function nafcorp_csat_score_labels() {
        return array(
            'bad'  => __( 'Bad', 'plug-chatbot' ),
            'okay' => __( 'Okay', 'plug-chatbot' ),
            'good' => __( 'Good', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_csat_reasons' ) ) {
    /**
     * Reasons a visitor can give with a "Bad" rating.
     */
    function nafcorp_csat_reasons() {
        return array(
            'wrong_answer'   => __( 'Wrong answer', 'plug-chatbot' ),
            'too_slow'       => __( 'Too slow', 'plug-chatbot' ),
            'no_person'      => __( 'Couldn’t reach a person', 'plug-chatbot' ),
            'not_understood' => __( 'Didn’t understand me', 'plug-chatbot' ),
            'other'          => __( 'Other', 'plug-chatbot' ),
        );
    }
}

if ( ! defined( 'NAFCORP_CSAT_MIN_MESSAGES' ) ) {
    // A chat can be rated after this many visitor messages (app rule).
    define( 'NAFCORP_CSAT_MIN_MESSAGES', 2 );
}

if ( ! function_exists( 'nafcorp_csat_question' ) ) {
    function nafcorp_csat_question( $settings ) {
        $q = trim( (string) nafcorp_setting( $settings, 'csat_question' ) );
        if ( '' !== $q ) {
            return $q;
        }
        // The default question follows the visitor's language.
        return function_exists( 'nafcorp_vl_text' ) ? nafcorp_vl_text( 'csat_question', __( 'How was your chat?', 'plug-chatbot' ) ) : __( 'How was your chat?', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_csat_asked_on' ) ) {
    /**
     * Whether the rating card is shown at this point.
     *
     * @param array  $settings Live settings.
     * @param string $place    end (visitor ends the chat) | team_close |
     *                         channels (WhatsApp, Messenger, Instagram) | email (ticket replies).
     */
    function nafcorp_csat_asked_on( $settings, $place ) {
        if ( ! nafcorp_setting( $settings, 'csat_enabled' ) ) {
            return false;
        }
        $keys = array(
            'end'        => 'csat_on_end',
            'team_close' => 'csat_on_team_close',
            'channels'   => 'csat_on_channels',
            'email'      => 'csat_on_email',
        );
        return (bool) nafcorp_setting( $settings, $keys[ $place ] ?? 'csat_on_end' );
    }
}

if ( ! function_exists( 'nafcorp_csat_token' ) ) {
    /**
     * Proof that the visitor holding it may rate this chat. Only handed to the
     * browser that had the chat.
     */
    function nafcorp_csat_token( $conversation_id ) {
        return substr( hash_hmac( 'sha256', 'nafcorp_csat|' . absint( $conversation_id ), wp_salt( 'auth' ) ), 0, 32 );
    }
}

if ( ! function_exists( 'nafcorp_csat_offer' ) ) {
    /**
     * What the widget needs to show the rating card for a conversation, or
     * null when it should not be asked (too short, already rated, turned off).
     *
     * @param int    $conversation_id Conversation.
     * @param string $place           end | team_close.
     * @param array  $settings        Live settings (read when null).
     * @return array|null
     */
    function nafcorp_csat_offer( $conversation_id, $place, $settings = null ) {
        $settings = is_array( $settings ) ? $settings : get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) || ! nafcorp_csat_asked_on( $settings, $place ) ) {
            return null;
        }
        $row = function_exists( 'nafcorp_inbox_get' ) ? nafcorp_inbox_get( $conversation_id ) : null;
        if ( ! $row || '' !== (string) $row['rating'] || (int) $row['visitor_message_count'] < NAFCORP_CSAT_MIN_MESSAGES ) {
            return null;
        }
        return array(
            'conv'     => (int) $row['id'],
            'token'    => nafcorp_csat_token( (int) $row['id'] ),
            'question' => nafcorp_csat_question( $settings ),
        );
    }
}

if ( ! function_exists( 'nafcorp_csat_save' ) ) {
    /**
     * Save a rating (one per chat; a new one replaces the old).
     *
     * @param int    $conversation_id Conversation.
     * @param string $score           bad | okay | good, or '' to only add a comment.
     * @param string $reason          Reason key (kept only with bad).
     * @param string $comment         Up to 500 characters.
     * @return array|WP_Error { score, became_bad }
     */
    function nafcorp_csat_save( $conversation_id, $score, $reason = '', $comment = '' ) {
        global $wpdb;
        $row = function_exists( 'nafcorp_inbox_get' ) ? nafcorp_inbox_get( $conversation_id ) : null;
        if ( ! $row ) {
            return new WP_Error( 'missing', __( 'This chat was not found.', 'plug-chatbot' ) );
        }
        $score   = sanitize_key( (string) $score );
        $comment = nafcorp_truncate_text( trim( sanitize_textarea_field( (string) $comment ) ), 500 );
        $before  = (string) $row['rating'];

        if ( '' === $score ) {
            // A comment on its own: needs a rating first, keeps the reason.
            if ( '' === $before ) {
                return new WP_Error( 'no_rating', __( 'Please choose a rating first.', 'plug-chatbot' ) );
            }
            nafcorp_inbox_update( $row['id'], array( 'rating_comment' => $comment ) );
            return array( 'score' => $before, 'became_bad' => false );
        }
        if ( ! isset( nafcorp_csat_scores()[ $score ] ) ) {
            return new WP_Error( 'bad_score', __( 'Please choose Bad, Okay or Good.', 'plug-chatbot' ) );
        }

        $reason = sanitize_key( (string) $reason );
        if ( 'bad' !== $score || ! isset( nafcorp_csat_reasons()[ $reason ] ) ) {
            $reason = '';
        }

        // Who handled the chat: the team when anyone replied, else the AI.
        $team  = (int) $row['agent_message_count'] > 0;
        $agent = 0;
        if ( $team ) {
            $agent = (int) $row['assignee_id'];
            if ( $agent <= 0 ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $agent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE conversation_id = %d AND sender = %s ORDER BY id DESC LIMIT 1', nafcorp_table( 'messages' ), (int) $row['id'], 'agent' ) );
            }
        }

        $fields = array(
            'rating'        => $score,
            'rating_reason' => $reason,
            'rated_at'      => nafcorp_now(),
            'rating_by'     => $team ? 'team' : 'ai',
            'rating_agent'  => $agent,
        );
        if ( '' !== $comment ) {
            $fields['rating_comment'] = $comment;
        }
        nafcorp_inbox_update( $row['id'], $fields );

        $became_bad = 'bad' === $score && 'bad' !== $before;
        if ( $became_bad && function_exists( 'nafcorp_inbox_add_message' ) ) {
            $line = '' !== $reason
                /* translators: %s: reason, e.g. "Wrong answer". */
                ? sprintf( __( 'The visitor rated this chat Bad: %s.', 'plug-chatbot' ), nafcorp_csat_reasons()[ $reason ] )
                : __( 'The visitor rated this chat Bad.', 'plug-chatbot' );
            nafcorp_inbox_add_message( (int) $row['id'], 'system', $line, 0, 'team_only' );
            /**
             * A chat was rated Bad for the first time.
             *
             * @param int    $conversation_id Conversation.
             * @param string $reason          Reason key or ''.
             */
            do_action( 'nafcorp_csat_bad', (int) $row['id'], $reason );
        }
        return array( 'score' => $score, 'became_bad' => $became_bad );
    }
}

if ( ! function_exists( 'nafcorp_csat_ajax_rate' ) ) {
    /**
     * Widget: save the visitor's rating.
     */
    function nafcorp_csat_ajax_rate() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_limit_check( 'chat_rate', 10, 600 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ), 429 );
        }
        $conv  = isset( $_POST['conv'] ) ? absint( $_POST['conv'] ) : 0;
        $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        if ( $conv <= 0 || ! hash_equals( nafcorp_csat_token( $conv ), $token ) ) {
            wp_send_json_error( array( 'error' => __( 'This chat can’t be rated.', 'plug-chatbot' ) ), 403 );
        }
        $result = nafcorp_csat_save(
            $conv,
            isset( $_POST['score'] ) ? sanitize_key( wp_unslash( $_POST['score'] ) ) : '',
            isset( $_POST['reason'] ) ? sanitize_key( wp_unslash( $_POST['reason'] ) ) : '',
            isset( $_POST['comment'] ) ? sanitize_textarea_field( wp_unslash( $_POST['comment'] ) ) : ''
        );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message() ), 400 );
        }
        wp_send_json_success( array( 'score' => $result['score'] ) );
    }
}
add_action( 'wp_ajax_nafcorp_chat_rate', 'nafcorp_csat_ajax_rate' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_rate', 'nafcorp_csat_ajax_rate' );

/* ------------------------------------------------------------------ helpful / not helpful */

if ( ! function_exists( 'nafcorp_last_recorded_message' ) ) {
    /**
     * ID of the message saved last in this request (0 when none).
     *
     * @param int|null $set Store a new ID.
     */
    function nafcorp_last_recorded_message( $set = null ) {
        static $id = 0;
        if ( null !== $set ) {
            $id = absint( $set );
        }
        return $id;
    }
}

if ( ! function_exists( 'nafcorp_reply_feedback_save' ) ) {
    /**
     * Mark an AI answer helpful (up), not helpful (down) or take it back (none).
     * Only answers in the visitor's own chat can be marked.
     *
     * @return true|WP_Error
     */
    function nafcorp_reply_feedback_save( $reply_id, $rating, $conversation_id ) {
        global $wpdb;
        $rating = in_array( $rating, array( 'up', 'down', 'none' ), true ) ? $rating : '';
        if ( '' === $rating || $reply_id <= 0 || $conversation_id <= 0 ) {
            return new WP_Error( 'bad', __( 'This answer can’t be rated.', 'plug-chatbot' ) );
        }
        $table = nafcorp_table( 'messages' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, sender FROM %i WHERE id = %d AND conversation_id = %d', $table, $reply_id, $conversation_id ), ARRAY_A );
        if ( ! $row || 'ai' !== $row['sender'] ) {
            return new WP_Error( 'bad', __( 'This answer can’t be rated.', 'plug-chatbot' ) );
        }
        $wpdb->update( $table, array( 'feedback' => 'none' === $rating ? '' : $rating ), array( 'id' => $reply_id ), array( '%s' ), array( '%d' ) );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_reply_feedback_ajax' ) ) {
    function nafcorp_reply_feedback_ajax() {
        check_ajax_referer( 'nafcorp_chat_nonce', 'nonce' );
        if ( ! nafcorp_rate_limit_check( 'chat_feedback', 30, 600 ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many requests. Please wait.', 'plug-chatbot' ) ), 429 );
        }
        // The visitor's chat, even just after it was ended.
        $conv   = (int) nafcorp_state_get( 'nafcorp_conversation_id', 0 );
        $result = nafcorp_reply_feedback_save(
            isset( $_POST['reply_id'] ) ? absint( $_POST['reply_id'] ) : 0,
            isset( $_POST['rating'] ) ? sanitize_key( wp_unslash( $_POST['rating'] ) ) : '',
            $conv
        );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'error' => $result->get_error_message() ), 400 );
        }
        wp_send_json_success();
    }
}
add_action( 'wp_ajax_nafcorp_chat_feedback', 'nafcorp_reply_feedback_ajax' );
add_action( 'wp_ajax_nopriv_nafcorp_chat_feedback', 'nafcorp_reply_feedback_ajax' );

/* ------------------------------------------------------------------ numbers for the Dashboard */

if ( ! function_exists( 'nafcorp_csat_summary' ) ) {
    /**
     * Ratings given between two times: counts per score, the share rated
     * Good, the Bad reasons, and AI vs team.
     *
     * @param string $from    MySQL datetime (site time).
     * @param string $to      MySQL datetime (site time).
     * @param string $channel One channel, '' for all.
     */
    function nafcorp_csat_summary( $from, $to, $channel = '' ) {
        global $wpdb;
        $channel = (string) $channel;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT rating, rating_reason, rating_by, channel, COUNT(*) AS n FROM %i
                 WHERE rating IN (%s, %s, %s) AND rated_at >= %s AND rated_at < %s AND (%s = %s OR channel = %s)
                 GROUP BY rating, rating_reason, rating_by, channel LIMIT 500',
                nafcorp_table( 'conversations' ),
                'bad',
                'okay',
                'good',
                $from,
                $to,
                $channel,
                '',
                $channel
            ),
            ARRAY_A
        );
        $out = array(
            'total'      => 0,
            'scores'     => array( 'good' => 0, 'okay' => 0, 'bad' => 0 ),
            'reasons'    => array(),
            'by'         => array(
                'ai'   => array( 'total' => 0, 'good' => 0 ),
                'team' => array( 'total' => 0, 'good' => 0 ),
            ),
            'by_channel' => array(),
        );
        foreach ( (array) $rows as $r ) {
            $n                            = (int) $r['n'];
            $out['total']                += $n;
            $out['scores'][ $r['rating'] ] += $n;
            $ch                           = '' === (string) $r['channel'] ? 'website' : (string) $r['channel'];
            if ( ! isset( $out['by_channel'][ $ch ] ) ) {
                $out['by_channel'][ $ch ] = array( 'total' => 0, 'good' => 0, 'okay' => 0, 'bad' => 0 );
            }
            $out['by_channel'][ $ch ]['total']        += $n;
            $out['by_channel'][ $ch ][ $r['rating'] ] += $n;
            $by                           = 'team' === $r['rating_by'] ? 'team' : 'ai';
            $out['by'][ $by ]['total']   += $n;
            if ( 'good' === $r['rating'] ) {
                $out['by'][ $by ]['good'] += $n;
            }
            if ( 'bad' === $r['rating'] && '' !== $r['rating_reason'] ) {
                $out['reasons'][ $r['rating_reason'] ] = ( $out['reasons'][ $r['rating_reason'] ] ?? 0 ) + $n;
            }
        }
        arsort( $out['reasons'] );
        uasort(
            $out['by_channel'],
            static function ( $a, $b ) {
                return $b['total'] <=> $a['total'];
            }
        );
        $out['good_rate'] = $out['total'] > 0 ? (int) round( 100 * $out['scores']['good'] / $out['total'] ) : null;
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_reply_feedback_summary' ) ) {
    /**
     * Helpful / not helpful marks on AI answers between two times.
     *
     * @param string $channel One channel, '' for all.
     */
    function nafcorp_reply_feedback_summary( $from, $to, $channel = '' ) {
        global $wpdb;
        if ( '' === (string) $channel ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT feedback, COUNT(*) AS n FROM %i WHERE feedback IN (%s, %s) AND created_at >= %s AND created_at < %s GROUP BY feedback',
                    nafcorp_table( 'messages' ),
                    'up',
                    'down',
                    $from,
                    $to
                ),
                ARRAY_A
            );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT m.feedback, COUNT(*) AS n FROM %i m JOIN %i c ON c.id = m.conversation_id WHERE m.feedback IN (%s, %s) AND m.created_at >= %s AND m.created_at < %s AND c.channel = %s GROUP BY m.feedback',
                    nafcorp_table( 'messages' ),
                    nafcorp_table( 'conversations' ),
                    'up',
                    'down',
                    $from,
                    $to,
                    (string) $channel
                ),
                ARRAY_A
            );
        }
        $up   = 0;
        $down = 0;
        foreach ( (array) $rows as $r ) {
            if ( 'up' === $r['feedback'] ) {
                $up = (int) $r['n'];
            } else {
                $down = (int) $r['n'];
            }
        }
        return array( 'up' => $up, 'down' => $down, 'rated' => $up + $down );
    }
}
