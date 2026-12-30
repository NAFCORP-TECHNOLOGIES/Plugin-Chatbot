<?php
/**
 * Improve answers: questions the chatbot could not answer, answers marked
 * not helpful, and AI chats rated Bad for a wrong answer, from the last 30
 * days. The owner writes the right answer; it is added to the knowledge
 * library as "Question: … Answer: …" (same rules as the PluginChatBot app).
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_IMPROVE_DAYS' ) ) {
    define( 'NAFCORP_IMPROVE_DAYS', 30 );
}

if ( ! function_exists( 'nafcorp_improve_since' ) ) {
    function nafcorp_improve_since() {
        return gmdate( 'Y-m-d H:i:s', time() - NAFCORP_IMPROVE_DAYS * DAY_IN_SECONDS );
    }
}

if ( ! function_exists( 'nafcorp_improve_clean_question' ) ) {
    /**
     * @param string $q Question.
     * @return string Spaces collapsed, at most 500 characters.
     */
    function nafcorp_improve_clean_question( $q ) {
        return nafcorp_cut( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $q ) ) ), 500 );
    }
}

if ( ! function_exists( 'nafcorp_improve_key' ) ) {
    /**
     * One key per question, whatever the case.
     *
     * @param string $q Question.
     * @return string
     */
    function nafcorp_improve_key( $q ) {
        return md5( mb_strtolower( nafcorp_improve_clean_question( $q ) ) );
    }
}

if ( ! function_exists( 'nafcorp_improve_unanswered' ) ) {
    /**
     * Questions that got the fallback reply, grouped, most asked first.
     *
     * @return array[] {question, total, last, conversation_id, key}
     */
    function nafcorp_improve_unanswered() {
        global $wpdb;
        $rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT body, conversation_id, created_at FROM %i WHERE flag = %s AND created_at >= %s ORDER BY id DESC LIMIT 60', nafcorp_table( 'messages' ), 'unanswered', nafcorp_improve_since() ), ARRAY_A );
        $groups = array();
        foreach ( $rows as $r ) {
            $q = nafcorp_improve_clean_question( $r['body'] );
            if ( '' === $q ) {
                continue;
            }
            $k = nafcorp_improve_key( $q );
            if ( ! isset( $groups[ $k ] ) ) {
                $groups[ $k ] = array( 'question' => $q, 'total' => 0, 'last' => $r['created_at'], 'conversation_id' => (int) $r['conversation_id'], 'key' => $k );
            }
            $groups[ $k ]['total']++;
            $groups[ $k ]['question'] = $q; // Rows are newest first: keep the first wording asked.
        }
        $groups = array_values( $groups );
        usort(
            $groups,
            static function ( $a, $b ) {
                return $b['total'] <=> $a['total'] ?: strcmp( $b['last'], $a['last'] );
            }
        );
        return $groups;
    }
}

if ( ! function_exists( 'nafcorp_improve_question_before' ) ) {
    /**
     * The visitor message just before a reply.
     *
     * @param int $conversation_id Conversation.
     * @param int $message_id      Reply.
     * @return string
     */
    function nafcorp_improve_question_before( $conversation_id, $message_id ) {
        global $wpdb;
        return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE conversation_id = %d AND id < %d AND sender = %s ORDER BY id DESC LIMIT 1', nafcorp_table( 'messages' ), (int) $conversation_id, (int) $message_id, 'visitor' ) );
    }
}

if ( ! function_exists( 'nafcorp_improve_not_helpful' ) ) {
    /**
     * Answers marked not helpful (up to 40) and AI chats rated Bad for a
     * wrong answer (up to 20), newest first.
     *
     * @return array[] {kind, question, reply, date, comment, conversation_id, key}
     */
    function nafcorp_improve_not_helpful() {
        global $wpdb;
        $m     = nafcorp_table( 'messages' );
        $since = nafcorp_improve_since();
        $out   = array();
        $downs = $wpdb->get_results( $wpdb->prepare( 'SELECT id, conversation_id, body, created_at FROM %i WHERE feedback = %s AND created_at >= %s ORDER BY id DESC LIMIT 40', $m, 'down', $since ), ARRAY_A );
        foreach ( $downs as $r ) {
            $q     = nafcorp_improve_clean_question( nafcorp_improve_question_before( (int) $r['conversation_id'], (int) $r['id'] ) );
            $out[] = array(
                'kind'            => 'down',
                'question'        => $q,
                'reply'           => nafcorp_cut( (string) $r['body'], 1200 ),
                'date'            => $r['created_at'],
                'comment'         => '',
                'conversation_id' => (int) $r['conversation_id'],
                'key'             => '' !== $q ? nafcorp_improve_key( $q ) : '',
            );
        }
        $bad = $wpdb->get_results( $wpdb->prepare( 'SELECT id, rating_comment, rated_at FROM %i WHERE rating = %s AND rating_reason = %s AND rating_by = %s AND rated_at >= %s ORDER BY rated_at DESC LIMIT 20', nafcorp_table( 'conversations' ), 'bad', 'wrong_answer', 'ai', $since ), ARRAY_A );
        foreach ( $bad as $c ) {
            $reply = $wpdb->get_row( $wpdb->prepare( 'SELECT id, body FROM %i WHERE conversation_id = %d AND sender = %s ORDER BY id DESC LIMIT 1', $m, (int) $c['id'], 'ai' ), ARRAY_A );
            if ( ! $reply ) {
                continue;
            }
            $q     = nafcorp_improve_clean_question( nafcorp_improve_question_before( (int) $c['id'], (int) $reply['id'] ) );
            $out[] = array(
                'kind'            => 'bad',
                'question'        => $q,
                'reply'           => nafcorp_cut( (string) $reply['body'], 1200 ),
                'date'            => $c['rated_at'],
                'comment'         => (string) $c['rating_comment'],
                'conversation_id' => (int) $c['id'],
                'key'             => '' !== $q ? nafcorp_improve_key( $q ) : '',
            );
        }
        usort(
            $out,
            static function ( $a, $b ) {
                return strcmp( (string) $b['date'], (string) $a['date'] );
            }
        );
        return $out;
    }
}

/* ------------------------------------------------------------------ answers */

if ( ! function_exists( 'nafcorp_improve_source_id' ) ) {
    /**
     * The "Answers you wrote" source of the live chatbot, or of a template
     * that is not live.
     *
     * @param bool   $create      Create if missing.
     * @param string $template_id Template ('' = live chatbot).
     * @return int
     */
    function nafcorp_improve_source_id( $create = true, $template_id = '' ) {
        global $wpdb;
        $tpl = function_exists( 'nafcorp_kb_template_target' ) ? nafcorp_kb_template_target( $template_id ) : '';
        $t   = nafcorp_table( 'kb_sources' );
        $id  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s AND template_id = %s ORDER BY id ASC LIMIT 1', $t, 'answers', $tpl ) );
        if ( $id || ! $create ) {
            return $id;
        }
        $wpdb->insert( $t, array( 'kind' => 'answers', 'title' => 'Answers you wrote', 'template_id' => $tpl, 'status' => 'ready', 'created_at' => nafcorp_now() ) );
        return (int) $wpdb->insert_id;
    }
}

if ( ! function_exists( 'nafcorp_improve_answers' ) ) {
    /**
     * Answers written so far, keyed by question key.
     *
     * @param string $template_id Template ('' = live chatbot).
     * @return array<string,array>
     */
    function nafcorp_improve_answers( $template_id = '' ) {
        global $wpdb;
        $src = nafcorp_improve_source_id( false, $template_id );
        if ( ! $src ) {
            return array();
        }
        $out = array();
        foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, url_key, title, body, status, error, synced_at, updated_at FROM %i WHERE source_id = %d AND status <> 'remove' ORDER BY updated_at DESC LIMIT 500", nafcorp_table( 'kb_items' ), $src ), ARRAY_A ) as $r ) {
            $parts       = explode( "\n\nAnswer: ", (string) $r['body'], 2 );
            $r['question'] = preg_replace( '/^Question: /', '', $parts[0] );
            $r['answer']   = isset( $parts[1] ) ? rtrim( $parts[1] ) : '';
            $out[ $r['url_key'] ] = $r;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_improve_save_answer' ) ) {
    /**
     * Add (or replace) the answer to a question in the knowledge library.
     *
     * @param string $question    Question (3-500).
     * @param string $answer      Answer (2-4000).
     * @param string $template_id Template ('' = live chatbot).
     * @return string|WP_Error saved|same
     */
    function nafcorp_improve_save_answer( $question, $answer, $template_id = '' ) {
        global $wpdb;
        $q = nafcorp_improve_clean_question( $question );
        $a = trim( sanitize_textarea_field( (string) $answer ) );
        if ( mb_strlen( $q ) < 3 ) {
            return new WP_Error( 'nafcorp_improve_q', __( 'The question needs at least 3 characters.', 'plug-chatbot' ) );
        }
        if ( mb_strlen( $a ) < 2 ) {
            return new WP_Error( 'nafcorp_improve_a', __( 'Write the answer first.', 'plug-chatbot' ) );
        }
        if ( mb_strlen( $a ) > 4000 ) {
            return new WP_Error( 'nafcorp_improve_a', __( 'The answer can have at most 4,000 characters.', 'plug-chatbot' ) );
        }
        $t    = nafcorp_table( 'kb_items' );
        $src  = nafcorp_improve_source_id( true, $template_id );
        $key  = nafcorp_improve_key( $q );
        $item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source_id = %d AND url_key = %s LIMIT 1', $t, $src, $key ), ARRAY_A );
        // Keep the question as first written, whatever the case now.
        if ( $item && preg_match( '/^Question: (.*?)\n\nAnswer: /s', (string) $item['body'], $m ) ) {
            $q = $m[1];
        }
        $body = 'Question: ' . $q . "\n\nAnswer: " . $a . "\n";
        if ( $item && $item['body'] === $body && 'synced' === $item['status'] ) {
            return 'same';
        }
        $fields = array(
            'title'      => nafcorp_cut( 'Answer: ' . $q, 180 ),
            'body'       => $body,
            'body_hash'  => md5( $body ),
            'status'     => 'queued',
            'excluded'   => 0,
            'error'      => '',
            'updated_at' => nafcorp_now(),
        );
        if ( $item ) {
            $wpdb->update( $t, $fields, array( 'id' => (int) $item['id'] ) );
            $id = (int) $item['id'];
        } else {
            $wpdb->insert( $t, $fields + array( 'source_id' => $src, 'url_key' => $key ) );
            $id = (int) $wpdb->insert_id;
        }
        // Learn it now, so the owner sees the result straight away.
        $row    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, $id ), ARRAY_A );
        $lib    = function_exists( 'nafcorp_kb_item_library' ) ? nafcorp_kb_item_library( $row, nafcorp_kb_live_library() ) : nafcorp_kb_live_library();
        if ( is_wp_error( $lib ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->update( $t, array( 'status' => 'failed', 'error' => nafcorp_cut( $lib->get_error_message(), 255 ) ), array( 'id' => $id ) );
            return new WP_Error( 'nafcorp_improve_upload', $lib->get_error_message() );
        }
        $result = nafcorp_kb_sync_item( $row, $lib );
        if ( 'failed' === $result ) {
            $err = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT error FROM %i WHERE id = %d', $t, $id ) );
            return new WP_Error( 'nafcorp_improve_upload', '' !== $err ? $err : __( 'The answer was saved but could not be added to the knowledge library yet.', 'plug-chatbot' ) );
        }
        return 'saved';
    }
}

if ( ! function_exists( 'nafcorp_improve_remove_answer' ) ) {
    /**
     * Take a written answer out of the knowledge library.
     *
     * @param int    $item_id     Item.
     * @param string $template_id Template ('' = live chatbot).
     * @return bool
     */
    function nafcorp_improve_remove_answer( $item_id, $template_id = '' ) {
        global $wpdb;
        $t    = nafcorp_table( 'kb_items' );
        $src  = nafcorp_improve_source_id( false, $template_id );
        $item = $src ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND source_id = %d', $t, (int) $item_id, $src ), ARRAY_A ) : null;
        if ( ! $item ) {
            return false;
        }
        $item['status']   = 'remove';
        $item['excluded'] = 0;
        $wpdb->update( $t, array( 'status' => 'remove', 'excluded' => 0 ), array( 'id' => (int) $item_id ) );
        nafcorp_kb_sync_item( $item, nafcorp_kb_live_library() );
        nafcorp_kb_schedule_run( 30 );
        return true;
    }
}
