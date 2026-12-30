<?php
/**
 * Playground: admins test a chatbot template before visitors see it.
 * The test chat uses the same chat code as the widget, with the template's
 * saved settings, but nothing is saved to Conversations, Leads or the
 * Dashboard. Saved test questions are graded the same way as the
 * PluginChatBot app (no extra AI call):
 *   expect "answer"   it answered (not the fallback) and mentions every
 *                     must-mention word (any case)
 *   expect "fallback" it said it does not know
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_TEST_QUESTIONS_MAX' ) ) {
    define( 'NAFCORP_TEST_QUESTIONS_MAX', 30 );
}

if ( ! function_exists( 'nafcorp_is_playground' ) ) {
    /**
     * Whether this request is a Playground test.
     *
     * @param bool|null $set Pass true to mark this request.
     */
    function nafcorp_is_playground( $set = null ) {
        static $on = false;
        if ( null !== $set ) {
            $on = (bool) $set;
        }
        return $on;
    }
}

if ( ! function_exists( 'nafcorp_playground_settings' ) ) {
    /**
     * The settings a template runs with: the site settings, the AI Builder
     * defaults and the template's own saved settings.
     *
     * @return array|null
     */
    function nafcorp_playground_settings( $template_id ) {
        $template = nafcorp_template_get( (string) $template_id );
        if ( ! $template ) {
            return null;
        }
        $live = nafcorp_live_settings_raw();
        if ( $template_id === nafcorp_template_active_id() ) {
            return $live;
        }
        return array_merge( $live, nafcorp_template_defaults(), (array) $template['settings'] );
    }
}

if ( ! function_exists( 'nafcorp_response_sources' ) ) {
    /**
     * Files and pages an AI reply cites, for "Sources" under the answer.
     * A cited file that is a page learned from your site or another website
     * gets that page's link; uploaded files keep only their name.
     *
     * @return array<int, array{title: string, url: string}>
     */
    function nafcorp_response_sources( $result ) {
        $out   = array();
        $seen  = array();
        $files = array();
        foreach ( (array) ( is_array( $result ) ? ( $result['output'] ?? array() ) : array() ) as $item ) {
            if ( ! is_array( $item ) || 'message' !== ( $item['type'] ?? '' ) ) {
                continue;
            }
            foreach ( (array) ( $item['content'] ?? array() ) as $content ) {
                foreach ( (array) ( is_array( $content ) ? ( $content['annotations'] ?? array() ) : array() ) as $note ) {
                    if ( ! is_array( $note ) ) {
                        continue;
                    }
                    $type    = (string) ( $note['type'] ?? '' );
                    $title   = '';
                    $url     = '';
                    $file_id = '';
                    if ( 'file_citation' === $type ) {
                        $title   = (string) ( $note['filename'] ?? ( $note['file_id'] ?? '' ) );
                        $file_id = substr( (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $note['file_id'] ?? '' ) ), 0, 100 );
                        if ( '' !== $file_id ) {
                            $files[ $file_id ] = true;
                        }
                    } elseif ( 'url_citation' === $type ) {
                        $url   = esc_url_raw( (string) ( $note['url'] ?? '' ), array( 'http', 'https' ) );
                        $title = (string) ( $note['title'] ?? $url );
                        if ( '' === $url ) {
                            continue; // Not a web link.
                        }
                    }
                    $title = trim( sanitize_text_field( $title ) );
                    $key   = strtolower( $title . '|' . $url );
                    if ( '' === $title || isset( $seen[ $key ] ) ) {
                        continue;
                    }
                    $seen[ $key ] = true;
                    $out[]        = array(
                        'title' => substr( $title, 0, 120 ),
                        'url'   => $url,
                        'file'  => $file_id,
                    );
                    if ( count( $out ) >= 6 ) {
                        break 3;
                    }
                }
            }
        }

        // Pages learned from your site or other websites: use the page's link and title.
        $pages = array();
        $ids   = array_slice( array_keys( $files ), 0, 10 );
        if ( $ids && function_exists( 'nafcorp_table' ) ) {
            global $wpdb;
            $placeholders = implode( ', ', array_fill( 0, count( $ids ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $rows = $wpdb->get_results( $wpdb->prepare( "SELECT file_id, url, title FROM %i WHERE file_id IN ($placeholders) AND url <> '' LIMIT 10", array_merge( array( nafcorp_table( 'kb_items' ) ), $ids ) ), ARRAY_A );
            foreach ( (array) $rows as $row ) {
                $pages[ (string) $row['file_id'] ] = $row;
            }
        }
        $final = array();
        $urls  = array();
        foreach ( $out as $source ) {
            if ( '' !== $source['file'] && isset( $pages[ $source['file'] ] ) ) {
                $page            = $pages[ $source['file'] ];
                $source['url']   = esc_url_raw( (string) $page['url'], array( 'http', 'https' ) );
                $source['title'] = '' !== trim( (string) $page['title'] ) ? substr( sanitize_text_field( (string) $page['title'] ), 0, 120 ) : $source['title'];
            }
            unset( $source['file'] );
            if ( '' !== $source['url'] ) {
                if ( isset( $urls[ $source['url'] ] ) ) {
                    continue;
                }
                $urls[ $source['url'] ] = true;
            }
            $final[] = $source;
        }
        return $final;
    }
}

if ( ! function_exists( 'nafcorp_visitor_sources' ) ) {
    /**
     * The sources a visitor may see: only those with a web link. Uploaded
     * files are never named to visitors (their names can be private); the
     * Playground shows them, marked "only you see this".
     *
     * @param array $sources Output of nafcorp_response_sources().
     * @param bool  $owner   The site owner is testing (Playground).
     * @return array<int, array{title: string, url: string, private?: bool}>
     */
    function nafcorp_visitor_sources( $sources, $owner = false ) {
        $out = array();
        foreach ( (array) $sources as $source ) {
            if ( ! is_array( $source ) ) {
                continue;
            }
            $url = (string) ( $source['url'] ?? '' );
            if ( '' !== $url ) {
                $out[] = array( 'title' => (string) $source['title'], 'url' => $url );
            } elseif ( $owner ) {
                $out[] = array( 'title' => (string) $source['title'], 'url' => '', 'private' => true );
            }
        }
        return $out;
    }
}

/* ------------------------------------------------------------------ test questions */

if ( ! function_exists( 'nafcorp_test_must_words' ) ) {
    /**
     * Must-mention words: comma separated, at most 10.
     *
     * @return string[]
     */
    function nafcorp_test_must_words( $value ) {
        $words = array();
        foreach ( explode( ',', (string) $value ) as $word ) {
            $word = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( $word ) ) );
            if ( '' !== $word ) {
                $words[] = $word;
            }
        }
        return array_slice( $words, 0, 10 );
    }
}

if ( ! function_exists( 'nafcorp_test_grade' ) ) {
    /**
     * Did the reply do what the test question expects? (app rule)
     */
    function nafcorp_test_grade( $expect, $must_mention, $answer, $no_answer ) {
        if ( 'fallback' === $expect ) {
            return (bool) $no_answer;
        }
        if ( $no_answer || '' === trim( (string) $answer ) ) {
            return false;
        }
        $text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $answer ) : strtolower( (string) $answer );
        foreach ( nafcorp_test_must_words( $must_mention ) as $word ) {
            $word = function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word );
            if ( false === strpos( $text, $word ) ) {
                return false;
            }
        }
        return true;
    }
}

if ( ! function_exists( 'nafcorp_test_questions' ) ) {
    /**
     * One template's test questions, oldest first.
     *
     * @return array<int, array>
     */
    function nafcorp_test_questions( $template_id ) {
        $all = get_option( 'nafcorp_test_questions', array() );
        $all = is_array( $all ) ? $all : array();
        $list = isset( $all[ $template_id ] ) && is_array( $all[ $template_id ] ) ? $all[ $template_id ] : array();
        return array_values( array_slice( $list, 0, NAFCORP_TEST_QUESTIONS_MAX ) );
    }
}

if ( ! function_exists( 'nafcorp_test_questions_save' ) ) {
    function nafcorp_test_questions_save( $template_id, $list ) {
        $all = get_option( 'nafcorp_test_questions', array() );
        $all = is_array( $all ) ? $all : array();
        // Templates that are gone lose their questions.
        foreach ( array_keys( $all ) as $id ) {
            if ( ! nafcorp_template_get( (string) $id ) ) {
                unset( $all[ $id ] );
            }
        }
        if ( $list ) {
            $all[ $template_id ] = array_values( $list );
        } else {
            unset( $all[ $template_id ] );
        }
        return update_option( 'nafcorp_test_questions', $all, false );
    }
}

if ( ! function_exists( 'nafcorp_test_question_add' ) ) {
    /**
     * @return array|WP_Error The saved question.
     */
    function nafcorp_test_question_add( $template_id, $question, $expect, $must_mention ) {
        if ( ! nafcorp_template_get( (string) $template_id ) ) {
            return new WP_Error( 'template', __( 'Template not found.', 'plug-chatbot' ) );
        }
        $question = trim( sanitize_text_field( (string) $question ) );
        if ( nafcorp_message_length( $question ) < 3 ) {
            return new WP_Error( 'question', __( 'Write the question to test (at least 3 characters).', 'plug-chatbot' ) );
        }
        if ( nafcorp_message_length( $question ) > 500 ) {
            return new WP_Error( 'question', __( 'Keep the question under 500 characters.', 'plug-chatbot' ) );
        }
        $expect = 'fallback' === $expect ? 'fallback' : 'answer';
        $must   = 'answer' === $expect ? implode( ', ', nafcorp_test_must_words( substr( (string) $must_mention, 0, 300 ) ) ) : '';
        $list   = nafcorp_test_questions( $template_id );
        if ( count( $list ) >= NAFCORP_TEST_QUESTIONS_MAX ) {
            /* translators: %d: maximum number of test questions. */
            return new WP_Error( 'full', sprintf( __( 'A chatbot can have up to %d test questions. Remove one first.', 'plug-chatbot' ), NAFCORP_TEST_QUESTIONS_MAX ) );
        }
        $next = 1;
        foreach ( $list as $item ) {
            $next = max( $next, (int) $item['id'] + 1 );
        }
        $item   = array(
            'id'           => $next,
            'question'     => $question,
            'expect'       => $expect,
            'must_mention' => $must,
            'last_passed'  => null,
            'last_answer'  => '',
            'last_run_at'  => '',
        );
        $list[] = $item;
        nafcorp_test_questions_save( $template_id, $list );
        return $item;
    }
}

if ( ! function_exists( 'nafcorp_test_question_remove' ) ) {
    function nafcorp_test_question_remove( $template_id, $id ) {
        $list = nafcorp_test_questions( $template_id );
        $kept = array_values( array_filter( $list, static function ( $item ) use ( $id ) {
            return (int) $item['id'] !== (int) $id;
        } ) );
        if ( count( $kept ) === count( $list ) ) {
            return false;
        }
        nafcorp_test_questions_save( $template_id, $kept );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_test_question_result' ) ) {
    /**
     * Grade a reply and keep the result.
     *
     * @return bool|WP_Error Passed.
     */
    function nafcorp_test_question_result( $template_id, $id, $answer, $no_answer ) {
        $list = nafcorp_test_questions( $template_id );
        foreach ( $list as $i => $item ) {
            if ( (int) $item['id'] !== (int) $id ) {
                continue;
            }
            $answer = nafcorp_truncate_text( sanitize_textarea_field( (string) $answer ), 2000 );
            $passed = nafcorp_test_grade( $item['expect'], $item['must_mention'], $answer, $no_answer );
            $list[ $i ]['last_passed'] = $passed;
            $list[ $i ]['last_answer'] = $answer;
            $list[ $i ]['last_run_at'] = gmdate( 'Y-m-d H:i:s' );
            nafcorp_test_questions_save( $template_id, $list );
            return $passed;
        }
        return new WP_Error( 'not_found', __( 'Test question not found.', 'plug-chatbot' ) );
    }
}

/* ------------------------------------------------------------------ ajax */

if ( ! function_exists( 'nafcorp_playground_check' ) ) {
    /**
     * Admin + nonce + the template. Sends an error and stops if not allowed.
     *
     * @return string Template id.
     */
    function nafcorp_playground_check() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'error' => __( 'You are not allowed to do this.', 'plug-chatbot' ) ), 403 );
        }
        check_ajax_referer( 'nafcorp_playground', 'pg_nonce' );
        $template_id = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : '';
        if ( ! nafcorp_template_get( $template_id ) ) {
            wp_send_json_error( array( 'error' => __( 'Template not found.', 'plug-chatbot' ) ), 404 );
        }
        return $template_id;
    }
}

if ( ! function_exists( 'nafcorp_playground_begin' ) ) {
    /**
     * Make this request a Playground test: the template's settings, a test
     * session of its own and saving switched off. Checks the admin's limit.
     *
     * @param string $template_id Template being tested.
     * @param string $session     Test session from the page.
     * @param bool   $is_test     A saved test question (skips visitor details).
     * @return array The settings used.
     */
    function nafcorp_playground_begin( $template_id, $session = '', $is_test = false ) {
        $user = get_current_user_id();
        // 40 a minute and 500 a day for each admin.
        if ( ! nafcorp_rate_counters_allow( array( array( 'pg_min|' . $user, 40 ) ), MINUTE_IN_SECONDS ) || ! nafcorp_rate_counters_allow( array( array( 'pg_day|' . $user, 500 ) ), DAY_IN_SECONDS ) ) {
            wp_send_json_error( array( 'error' => __( 'Too many test messages. Please wait a little.', 'plug-chatbot' ) ), 429 );
        }
        $session = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $session ) );
        if ( strlen( $session ) < 8 ) {
            wp_send_json_error( array( 'error' => __( 'Please reset the test and try again.', 'plug-chatbot' ) ), 400 );
        }
        $settings = nafcorp_playground_settings( $template_id );
        // Never saved: no conversation, lead, stats or memory.
        $settings['enable_wp_chat_history'] = false;
        $settings['memory_enabled']         = false;
        // Test questions skip the visitor details so the question is answered.
        if ( $is_test ) {
            $settings['visitor_capture_enabled'] = false;
        }
        nafcorp_is_playground( true );
        add_filter(
            'pre_option_nafcorp_ai_intake_settings',
            static function ( $pre ) use ( $settings ) {
                return nafcorp_is_playground() ? $settings : $pre;
            },
            999
        );
        nafcorp_state_hold( 'override', md5( 'nafcorp_pg|' . $user . '|' . substr( $session, 0, 40 ) ) );
        return $settings;
    }
}

if ( ! function_exists( 'nafcorp_playground_ajax_chat' ) ) {
    /**
     * One test message, through the normal chat code.
     */
    function nafcorp_playground_ajax_chat() {
        check_ajax_referer( 'nafcorp_playground', 'pg_nonce' );
        nafcorp_playground_begin(
            nafcorp_playground_check(),
            isset( $_POST['session'] ) ? sanitize_key( wp_unslash( $_POST['session'] ) ) : '',
            isset( $_POST['test'] ) && '1' === sanitize_key( wp_unslash( $_POST['test'] ) )
        );
        if ( ! function_exists( 'nafcorp_chat_answer_message' ) ) {
            wp_send_json_error( array( 'error' => __( 'The chat is not available.', 'plug-chatbot' ) ), 500 );
        }
        // Checked above with the Playground nonce and admin access.
        nafcorp_chat_answer_message( isset( $_POST['message'] ) ? sanitize_text_field( wp_unslash( $_POST['message'] ) ) : '' );
    }
}

if ( ! function_exists( 'nafcorp_playground_ajax_capture' ) ) {
    /**
     * The visitor details form (form mode), through the normal form code.
     * The test visitor is kept only in the test session, never as a lead.
     */
    function nafcorp_playground_ajax_capture() {
        check_ajax_referer( 'nafcorp_playground', 'pg_nonce' );
        nafcorp_playground_begin(
            nafcorp_playground_check(),
            isset( $_POST['session'] ) ? sanitize_key( wp_unslash( $_POST['session'] ) ) : ''
        );
        nafcorp_visitor_capture_submit();
    }
}
add_action( 'wp_ajax_nafcorp_playground_capture', 'nafcorp_playground_ajax_capture' );
add_action( 'wp_ajax_nafcorp_playground_chat', 'nafcorp_playground_ajax_chat' );

if ( ! function_exists( 'nafcorp_playground_ajax_tests' ) ) {
    function nafcorp_playground_ajax_tests() {
        check_ajax_referer( 'nafcorp_playground', 'pg_nonce' );
        $template_id = nafcorp_playground_check();
        $op          = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'list';
        if ( 'add' === $op ) {
            $item = nafcorp_test_question_add(
                $template_id,
                isset( $_POST['question'] ) ? sanitize_text_field( wp_unslash( $_POST['question'] ) ) : '',
                isset( $_POST['expect'] ) ? sanitize_key( wp_unslash( $_POST['expect'] ) ) : 'answer',
                isset( $_POST['must_mention'] ) ? sanitize_text_field( wp_unslash( $_POST['must_mention'] ) ) : ''
            );
            if ( is_wp_error( $item ) ) {
                wp_send_json_error( array( 'error' => $item->get_error_message() ), 400 );
            }
        } elseif ( 'remove' === $op ) {
            nafcorp_test_question_remove( $template_id, isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
        } elseif ( 'result' === $op ) {
            $passed = nafcorp_test_question_result(
                $template_id,
                isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0,
                isset( $_POST['answer'] ) ? sanitize_textarea_field( wp_unslash( $_POST['answer'] ) ) : '',
                isset( $_POST['no_answer'] ) && in_array( sanitize_key( wp_unslash( $_POST['no_answer'] ) ), array( '1', 'true' ), true )
            );
            if ( is_wp_error( $passed ) ) {
                wp_send_json_error( array( 'error' => $passed->get_error_message() ), 404 );
            }
        }
        wp_send_json_success(
            array(
                'questions' => nafcorp_test_questions( $template_id ),
                'max'       => NAFCORP_TEST_QUESTIONS_MAX,
            )
        );
    }
}
add_action( 'wp_ajax_nafcorp_playground_tests', 'nafcorp_playground_ajax_tests' );

/* ------------------------------------------------------------------ quick edit */

if ( ! function_exists( 'nafcorp_playground_quick_values' ) ) {
    /**
     * The settings the Quick edit tab shows, from a template's settings.
     *
     * @param array $s Template settings.
     * @return array
     */
    function nafcorp_playground_quick_values( $s ) {
        $color = sanitize_hex_color( (string) ( $s['primary_color'] ?? '' ) );
        return array(
            'bot_name'        => (string) ( $s['bot_name'] ?? '' ),
            'opening_message' => (string) ( $s['opening_message'] ?? '' ),
            'starters'        => implode( "\n", is_array( $s['starters'] ?? null ) ? array_map( 'strval', $s['starters'] ) : array() ),
            'system_prompt'   => (string) ( $s['system_prompt'] ?? '' ),
            'primary_color'   => $color ? $color : '#1DFF85',
            'enable_tts'      => ! empty( $s['enable_tts'] ),
            'voice'           => in_array( (string) ( $s['voice'] ?? '' ), nafcorp_get_allowed_tts_voices(), true ) ? (string) $s['voice'] : 'alloy',
        );
    }
}

if ( ! function_exists( 'nafcorp_playground_quick_clean' ) ) {
    /**
     * Clean the Quick edit fields with the same rules as the AI Builder.
     *
     * @param array $in      Fields (already sanitized at the read).
     * @param array $current Current template settings (kept when a field is missing).
     * @return array Changed settings.
     */
    function nafcorp_playground_quick_clean( $in, $current ) {
        $in    = is_array( $in ) ? $in : array();
        $color = sanitize_hex_color( (string) ( $in['primary_color'] ?? '' ) );
        $old   = sanitize_hex_color( (string) ( $current['primary_color'] ?? '' ) );
        return array(
            'bot_name'        => nafcorp_cut( trim( sanitize_text_field( (string) ( $in['bot_name'] ?? '' ) ) ), 120 ),
            'opening_message' => nafcorp_cut( trim( sanitize_textarea_field( (string) ( $in['opening_message'] ?? '' ) ) ), 700 ),
            'starters'        => nafcorp_clean_lines( sanitize_textarea_field( (string) ( $in['starters'] ?? '' ) ), 6, 120 ),
            'system_prompt'   => nafcorp_cut( trim( sanitize_textarea_field( (string) ( $in['system_prompt'] ?? '' ) ) ), 8000 ),
            'primary_color'   => $color ? $color : ( $old ? $old : '#1DFF85' ),
            'enable_tts'      => ! empty( $in['enable_tts'] ),
            'voice'           => nafcorp_sanitize_allowed_key( (string) ( $in['voice'] ?? '' ), nafcorp_get_allowed_tts_voices(), 'alloy' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_playground_quick_save' ) ) {
    /**
     * Save Quick edit changes to a template. The live template is saved to
     * the live settings (its template copy follows); other templates keep
     * their own copy and the live chatbot is not touched.
     *
     * @param string $template_id Template.
     * @param array  $in          Fields.
     * @return array|WP_Error The saved values.
     */
    function nafcorp_playground_quick_save( $template_id, $in ) {
        $template = nafcorp_template_get( $template_id );
        if ( null === $template ) {
            return new WP_Error( 'not_found', __( 'Template not found.', 'plug-chatbot' ) );
        }
        $changes = nafcorp_playground_quick_clean( $in, nafcorp_playground_settings( $template_id ) );
        if ( $template_id === nafcorp_template_active_id() ) {
            update_option( 'nafcorp_ai_intake_settings', array_merge( nafcorp_live_settings_raw(), $changes ) );
        } else {
            $list                             = nafcorp_templates();
            $list[ $template_id ]['settings'] = array_merge( (array) $list[ $template_id ]['settings'], $changes );
            $list[ $template_id ]['updated']  = gmdate( 'Y-m-d H:i:s' );
            update_option( 'nafcorp_templates', $list, false );
        }
        return nafcorp_playground_quick_values( nafcorp_playground_settings( $template_id ) );
    }
}

if ( ! function_exists( 'nafcorp_playground_ajax_save' ) ) {
    /**
     * Quick edit "Save & test".
     */
    function nafcorp_playground_ajax_save() {
        check_ajax_referer( 'nafcorp_playground', 'pg_nonce' );
        $template_id = nafcorp_playground_check();
        $in          = nafcorp_post_fields(
            array(
                'bot_name'        => 'text',
                'opening_message' => 'textarea',
                'starters'        => 'textarea',
                'system_prompt'   => 'textarea',
                'primary_color'   => 'text',
                'enable_tts'      => 'flag',
                'voice'           => 'key',
            )
        );
        $saved = nafcorp_playground_quick_save( $template_id, $in );
        if ( is_wp_error( $saved ) ) {
            wp_send_json_error( array( 'error' => $saved->get_error_message() ), 404 );
        }
        wp_send_json_success( array( 'values' => $saved ) );
    }
}
add_action( 'wp_ajax_nafcorp_playground_save', 'nafcorp_playground_ajax_save' );
