<?php
/**
 * Knowledge extras:
 *
 * - "All knowledge" overview in AI Builder, step Knowledge, with a
 *   "Needs attention" list.
 * - Read or edit the text learned from this site's pages and from other
 *   websites. Edited text is kept when the page changes or the website is
 *   read again, until the owner goes back to the page's own text.
 * - Answers written on Improve answers for a template that is not live go
 *   into that template's own knowledge library.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_KB_EDIT_MAX' ) ) {
    define( 'NAFCORP_KB_EDIT_MAX', 50000 );
}

/* ------------------------------------------------------------------ templates */

if ( ! function_exists( 'nafcorp_kb_template_target' ) ) {
    /**
     * The template answers are written for: '' for the live chatbot (also
     * when the id is the live template, unknown or deleted).
     *
     * @param string $template_id Template id.
     * @return string
     */
    function nafcorp_kb_template_target( $template_id ) {
        $id = sanitize_key( (string) $template_id );
        if ( '' === $id ) {
            return '';
        }
        $list = get_option( 'nafcorp_templates', array() );
        if ( ! is_array( $list ) || empty( $list[ $id ] ) || ! empty( $list[ $id ]['deleted'] ) ) {
            return '';
        }
        return (string) get_option( 'nafcorp_active_template', '' ) === $id ? '' : $id;
    }
}

if ( ! function_exists( 'nafcorp_kb_template_choices' ) ) {
    /**
     * Chatbots to write answers for: '' => live, then the other templates.
     *
     * @return array<string,string>
     */
    function nafcorp_kb_template_choices() {
        $out  = array( '' => __( 'Live chatbot', 'plug-chatbot' ) );
        $list = function_exists( 'nafcorp_templates' ) ? nafcorp_templates() : get_option( 'nafcorp_templates', array() );
        foreach ( (array) $list as $id => $tpl ) {
            if ( '' === nafcorp_kb_template_target( $id ) ) {
                continue;
            }
            $out[ (string) $id ] = sprintf(
                /* translators: %s: template name. */
                __( 'Template: %s', 'plug-chatbot' ),
                (string) ( $tpl['name'] ?? $id )
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_kb_create_library' ) ) {
    /**
     * Make a new, empty knowledge library with the site's own AI key.
     *
     * @param string $provider openai | xai.
     * @return string|WP_Error Library id.
     */
    function nafcorp_kb_create_library( $provider ) {
        if ( 'xai' === $provider ) {
            if ( '' === nafcorp_get_xai_management_api_key_plain() ) {
                return new WP_Error( 'nafcorp_kb_lib', __( 'Add the xAI Management API Key in Settings first.', 'plug-chatbot' ) );
            }
            $id = nafcorp_kb_new_xai_collection();
        } else {
            $key = nafcorp_get_openai_api_key_plain();
            if ( '' === $key ) {
                return new WP_Error( 'nafcorp_kb_lib', __( 'Connect your OpenAI API key in Settings first.', 'plug-chatbot' ) );
            }
            $id = nafcorp_kb_new_vector_store( $key );
        }
        if ( '' === $id ) {
            return new WP_Error( 'nafcorp_kb_lib', __( 'Could not make a knowledge library for this template. Check the AI key in Settings, then try again.', 'plug-chatbot' ) );
        }
        return $id;
    }
}

if ( ! function_exists( 'nafcorp_kb_template_library' ) ) {
    /**
     * Provider and library of a template that is not live. Makes the library
     * when the template has none yet and $create is true.
     *
     * @param string $template_id Template id.
     * @param bool   $create      Make one if missing.
     * @return array{provider:string,library:string}|WP_Error
     */
    function nafcorp_kb_template_library( $template_id, $create = true ) {
        $list = get_option( 'nafcorp_templates', array() );
        if ( ! is_array( $list ) || empty( $list[ $template_id ] ) ) {
            return new WP_Error( 'nafcorp_kb_lib', __( 'That template no longer exists.', 'plug-chatbot' ) );
        }
        $live     = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings = array_merge( is_array( $live ) ? $live : array(), (array) ( $list[ $template_id ]['settings'] ?? array() ) );
        $provider = nafcorp_get_ai_provider( $settings );
        $key      = 'xai' === $provider ? 'xai_collection_id' : 'openai_vector_store_id';
        $library  = nafcorp_validate_remote_resource_id( (string) ( $list[ $template_id ]['settings'][ $key ] ?? '' ) );
        if ( '' === $library && $create ) {
            $made = nafcorp_kb_create_library( $provider );
            if ( is_wp_error( $made ) ) {
                return $made;
            }
            $library                                   = $made;
            $list[ $template_id ]['settings'][ $key ] = $library;
            $list[ $template_id ]['settings'][ 'xai' === $provider ? 'xai_enable_file_search' : 'openai_enable_file_search' ] = true;
            update_option( 'nafcorp_templates', $list, false );
        }
        return array(
            'provider' => $provider,
            'library'  => $library,
        );
    }
}

if ( ! function_exists( 'nafcorp_kb_source_template' ) ) {
    /**
     * Template id of a source ('' = live chatbot).
     *
     * @param int $source_id Source.
     * @return string
     */
    function nafcorp_kb_source_template( $source_id ) {
        static $cache = array();
        $source_id = (int) $source_id;
        if ( ! isset( $cache[ $source_id ] ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $cache[ $source_id ] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT template_id FROM %i WHERE id = %d', nafcorp_table( 'kb_sources' ), $source_id ) );
        }
        return $cache[ $source_id ];
    }
}

if ( ! function_exists( 'nafcorp_kb_item_library' ) ) {
    /**
     * Where an item is learned: the live library, or a template's own.
     *
     * @param array $item Item row.
     * @param array $live Live provider and library.
     * @return array|WP_Error
     */
    function nafcorp_kb_item_library( array $item, array $live ) {
        $target = nafcorp_kb_template_target( nafcorp_kb_source_template( (int) $item['source_id'] ) );
        return '' === $target ? $live : nafcorp_kb_template_library( $target, true );
    }
}

/* ------------------------------------------------------------------ read or edit text */

if ( ! function_exists( 'nafcorp_kb_text_item' ) ) {
    /**
     * A site page or website page (not a written answer).
     *
     * @param int $item_id Item.
     * @return array|null
     */
    function nafcorp_kb_text_item( $item_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT i.*, s.kind FROM %i i INNER JOIN %i s ON s.id = i.source_id WHERE i.id = %d AND s.kind IN ('site','web')", nafcorp_table( 'kb_items' ), nafcorp_table( 'kb_sources' ), absint( $item_id ) ), ARRAY_A );
        return $row ? $row : null;
    }
}

if ( ! function_exists( 'nafcorp_kb_original_text' ) ) {
    /**
     * The text the chatbot would learn without the owner's edit.
     *
     * @param array $item Item row.
     * @return string
     */
    function nafcorp_kb_original_text( array $item ) {
        $item['custom_body'] = '';
        if ( (int) $item['post_id'] ) {
            $post = get_post( (int) $item['post_id'] );
            return $post ? nafcorp_kb_post_text( $post ) : '';
        }
        $text = (string) apply_filters( 'nafcorp_kb_item_text', '', $item );
        if ( '' === $text && '' !== (string) $item['body'] ) {
            // Too short to learn; still show what was read.
            $text = 'Source: ' . $item['url'] . "\nTitle: " . $item['title'] . "\n\n" . $item['body'];
        }
        return $text;
    }
}

if ( ! function_exists( 'nafcorp_kb_text_view' ) ) {
    /**
     * What the "Read or edit" panel shows.
     *
     * @param int $item_id Item.
     * @return array|WP_Error
     */
    function nafcorp_kb_text_view( $item_id ) {
        $item = nafcorp_kb_text_item( $item_id );
        if ( ! $item ) {
            return new WP_Error( 'nafcorp_kb_text', __( 'That page was not found.', 'plug-chatbot' ) );
        }
        $original = nafcorp_kb_original_text( $item );
        $edited   = '' !== (string) $item['custom_body'];
        return array(
            'id'       => (int) $item['id'],
            'title'    => '' !== (string) $item['title'] ? (string) $item['title'] : __( '(no title)', 'plug-chatbot' ),
            'url'      => (string) $item['url'],
            'kind'     => (string) $item['kind'],
            'text'     => $edited ? (string) $item['custom_body'] : $original,
            'edited'   => $edited,
            'editedAt' => $edited && $item['edited_at'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item['edited_at'] . ' UTC' ) ) : '',
            'status'   => (string) $item['status'],
            'max'      => NAFCORP_KB_EDIT_MAX,
        );
    }
}

if ( ! function_exists( 'nafcorp_kb_text_queue' ) ) {
    /**
     * Learn an item again after its text changed (unless it is left out).
     *
     * @param array $item   Item row.
     * @param array $fields Fields to save.
     */
    function nafcorp_kb_text_queue( array $item, array $fields ) {
        global $wpdb;
        if ( ! (int) $item['excluded'] && in_array( (string) $item['status'], array( 'synced', 'failed', 'skipped', 'queued' ), true ) ) {
            $fields['status'] = 'queued';
            $fields['error']  = '';
        }
        $fields['updated_at'] = nafcorp_now();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update( nafcorp_table( 'kb_items' ), $fields, array( 'id' => (int) $item['id'] ) );
        nafcorp_kb_schedule_run( 5 );
    }
}

if ( ! function_exists( 'nafcorp_kb_text_save' ) ) {
    /**
     * Save the owner's text for a page.
     *
     * @param int    $item_id Item.
     * @param string $text    New text.
     * @return array|WP_Error View.
     */
    function nafcorp_kb_text_save( $item_id, $text ) {
        $item = nafcorp_kb_text_item( $item_id );
        if ( ! $item ) {
            return new WP_Error( 'nafcorp_kb_text', __( 'That page was not found.', 'plug-chatbot' ) );
        }
        $text = trim( str_replace( "\r\n", "\n", sanitize_textarea_field( (string) $text ) ) );
        if ( mb_strlen( $text ) < NAFCORP_KB_MIN_CHARS ) {
            /* translators: %s: number of characters. */
            return new WP_Error( 'nafcorp_kb_text', sprintf( __( 'Write at least %s characters.', 'plug-chatbot' ), number_format_i18n( NAFCORP_KB_MIN_CHARS ) ) );
        }
        if ( mb_strlen( $text ) > NAFCORP_KB_EDIT_MAX ) {
            /* translators: %s: number of characters. */
            return new WP_Error( 'nafcorp_kb_text', sprintf( __( 'The text can have at most %s characters.', 'plug-chatbot' ), number_format_i18n( NAFCORP_KB_EDIT_MAX ) ) );
        }
        if ( trim( nafcorp_kb_original_text( $item ) ) === $text ) {
            return nafcorp_kb_text_reset( $item_id );
        }
        if ( (string) $item['custom_body'] !== $text ) {
            nafcorp_kb_text_queue(
                $item,
                array(
                    'custom_body' => $text,
                    'edited_at'   => nafcorp_now(),
                )
            );
        }
        return nafcorp_kb_text_view( $item_id );
    }
}

if ( ! function_exists( 'nafcorp_kb_text_reset' ) ) {
    /**
     * Go back to the page's own text.
     *
     * @param int $item_id Item.
     * @return array|WP_Error View.
     */
    function nafcorp_kb_text_reset( $item_id ) {
        $item = nafcorp_kb_text_item( $item_id );
        if ( ! $item ) {
            return new WP_Error( 'nafcorp_kb_text', __( 'That page was not found.', 'plug-chatbot' ) );
        }
        if ( '' !== (string) $item['custom_body'] ) {
            nafcorp_kb_text_queue(
                $item,
                array(
                    'custom_body' => null,
                    'edited_at'   => null,
                )
            );
        }
        return nafcorp_kb_text_view( $item_id );
    }
}

/* ------------------------------------------------------------------ overview */

if ( ! function_exists( 'nafcorp_kb_overview' ) ) {
    /**
     * Counts of everything learned, and what needs attention.
     *
     * @return array
     */
    function nafcorp_kb_overview() {
        global $wpdb;
        $items   = nafcorp_table( 'kb_items' );
        $sources = nafcorp_table( 'kb_sources' );
        $blank   = array( 'learned' => 0, 'waiting' => 0, 'failed' => 0, 'edited' => 0 );
        $out     = array(
            'site'      => $blank,
            'web'       => $blank + array( 'sites' => 0 ),
            'answers'   => $blank,
            'templates' => $blank,
            'attention' => array(),
            'total'     => 0,
        );
        // One small grouped count (admin page only).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.kind, s.template_id, i.status, COUNT(*) AS n, SUM(CASE WHEN i.custom_body IS NOT NULL AND i.custom_body <> '' THEN 1 ELSE 0 END) AS edited FROM %i i INNER JOIN %i s ON s.id = i.source_id GROUP BY s.kind, s.template_id, i.status LIMIT 200", $items, $sources ), ARRAY_A );
        foreach ( $rows as $r ) {
            $kind = 'answers' === $r['kind'] ? ( '' === nafcorp_kb_template_target( $r['template_id'] ) ? 'answers' : 'templates' ) : $r['kind'];
            if ( ! isset( $out[ $kind ] ) ) {
                continue;
            }
            $n = (int) $r['n'];
            if ( 'synced' === $r['status'] ) {
                $out[ $kind ]['learned'] += $n;
            } elseif ( in_array( $r['status'], array( 'queued', 'remove' ), true ) ) {
                $out[ $kind ]['waiting'] += $n;
            } elseif ( 'failed' === $r['status'] ) {
                $out[ $kind ]['failed'] += $n;
            }
            $out[ $kind ]['edited'] += (int) $r['edited'];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $out['web']['sites'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s', $sources, 'web' ) );

        $labels = array(
            'site'    => __( "This site's pages", 'plug-chatbot' ),
            'web'     => __( 'Other websites', 'plug-chatbot' ),
            'answers' => __( 'Answers you wrote', 'plug-chatbot' ),
        );
        // Websites that could not be read.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, url, error FROM %i WHERE kind = %s AND status = %s ORDER BY id DESC LIMIT 5', $sources, 'web', 'failed' ), ARRAY_A ) as $s ) {
            $out['attention'][] = array(
                'type'  => 'source',
                'id'    => (int) $s['id'],
                'title' => (string) $s['url'],
                'where' => $labels['web'],
                'error' => '' !== (string) $s['error'] ? (string) $s['error'] : __( 'The website could not be read.', 'plug-chatbot' ),
            );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $failed_sources = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s AND status = %s', $sources, 'web', 'failed' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT i.id, i.title, i.url, i.error, s.kind, s.template_id FROM %i i INNER JOIN %i s ON s.id = i.source_id WHERE i.status = %s ORDER BY i.updated_at DESC LIMIT 10', $items, $sources, 'failed' ), ARRAY_A ) as $i ) {
            $where = $labels[ $i['kind'] ] ?? $labels['answers'];
            if ( 'answers' === $i['kind'] && '' !== nafcorp_kb_template_target( $i['template_id'] ) ) {
                $where = __( 'Answers for a template', 'plug-chatbot' );
            }
            $out['attention'][] = array(
                'type'  => 'item',
                'id'    => (int) $i['id'],
                'title' => '' !== (string) $i['title'] ? (string) $i['title'] : (string) $i['url'],
                'where' => $where,
                'error' => '' !== (string) $i['error'] ? (string) $i['error'] : __( 'Could not be learned.', 'plug-chatbot' ),
            );
        }
        $out['total'] = $failed_sources + $out['site']['failed'] + $out['web']['failed'] + $out['answers']['failed'] + $out['templates']['failed'];
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_kb_retry' ) ) {
    /**
     * "Try again" from the Needs attention list.
     *
     * @param string $type item | source.
     * @param int    $id   Id.
     * @return bool|WP_Error
     */
    function nafcorp_kb_retry( $type, $id ) {
        if ( 'source' === $type ) {
            return function_exists( 'nafcorp_web_refresh_now' ) ? nafcorp_web_refresh_now( (int) $id ) : false;
        }
        return nafcorp_kb_item_action( (int) $id, 'resync' );
    }
}

if ( ! function_exists( 'nafcorp_kb_overview_render' ) ) {
    /**
     * The "All knowledge" card (live chatbot, step Knowledge). Filled by
     * admin-kb-more.js.
     */
    function nafcorp_kb_overview_render() {
        nafcorp_builder_card_open( 'book', __( 'All knowledge', 'plug-chatbot' ), __( 'Everything the live chatbot has learned, in one place.', 'plug-chatbot' ), 'green' );
        $rows = array(
            'files'   => array( __( 'Files', 'plug-chatbot' ), '#nafcorp-kb-files-card' ),
            'site'    => array( __( "This site's pages", 'plug-chatbot' ), '#nafcorp-kb-site-card' ),
            'web'     => array( __( 'Other websites', 'plug-chatbot' ), '#nafcorp-kb-web-card' ),
            'answers' => array( __( 'Answers you wrote', 'plug-chatbot' ), nafcorp_app_url( 'nafcorp-ai-intake-improve' ) ),
        );
        ?>
        <div class="nafcorp-kbo" data-kbo>
            <p class="nafcorp-kbo-attn" data-kbo-attn hidden></p>
            <ul class="nafcorp-kbo-rows">
                <?php foreach ( $rows as $key => $row ) : ?>
                    <li data-kbo-row="<?php echo esc_attr( $key ); ?>">
                        <a href="<?php echo esc_url( $row[1] ); ?>"><?php echo esc_html( $row[0] ); ?></a>
                        <span class="nafcorp-kbs-sub" data-kbo-count><?php esc_html_e( 'Loading…', 'plug-chatbot' ); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="nafcorp-kbo-list" data-kbo-list hidden></div>
        </div>
        <?php
        nafcorp_builder_card_close();
    }
}

/* ------------------------------------------------------------------ ajax */

if ( ! function_exists( 'nafcorp_kb_more_ajax' ) ) {
    /**
     * overview | get | save | reset | retry.
     */
    function nafcorp_kb_more_ajax() {
        check_ajax_referer( 'nafcorp_kb_sources', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'error' => __( 'You are not allowed to do this.', 'plug-chatbot' ) ), 403 );
        }
        $op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'overview';
        $id   = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
        $type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'item';
        $text = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
        switch ( $op ) {
            case 'get':
                $res = nafcorp_kb_text_view( $id );
                break;
            case 'save':
                $res = nafcorp_kb_text_save( $id, $text );
                break;
            case 'reset':
                $res = nafcorp_kb_text_reset( $id );
                break;
            case 'retry':
                $ok  = nafcorp_kb_retry( 'source' === $type ? 'source' : 'item', $id );
                $res = is_wp_error( $ok ) ? $ok : ( $ok ? nafcorp_kb_overview() : new WP_Error( 'nafcorp_kb_retry', __( 'That was not found.', 'plug-chatbot' ) ) );
                break;
            default:
                $res = nafcorp_kb_overview();
        }
        if ( is_wp_error( $res ) ) {
            wp_send_json_error( array( 'error' => $res->get_error_message() ) );
        }
        wp_send_json_success( $res );
    }
}
add_action( 'wp_ajax_nafcorp_kb_more', 'nafcorp_kb_more_ajax' );
