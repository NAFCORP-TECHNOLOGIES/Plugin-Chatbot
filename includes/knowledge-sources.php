<?php
/**
 * Knowledge sources: this site's own pages and posts (and, later, other
 * websites) kept in the chatbot's knowledge library.
 *
 * Each page becomes one text file in the live chatbot's library (OpenAI
 * vector store or xAI collection). Pages are read straight from the
 * WordPress database, so no crawling is needed. When a page is updated it is
 * synced again; when it is unpublished or deleted its file is removed.
 * Work runs in small batches by WP-Cron, and also while the owner has the
 * Knowledge step open.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_KB_SITE_MAX' ) ) {
    define( 'NAFCORP_KB_SITE_MAX', 500 );      // Pages and posts synced at most.
}
if ( ! defined( 'NAFCORP_KB_MIN_CHARS' ) ) {
    define( 'NAFCORP_KB_MIN_CHARS', 120 );     // Shorter pages are skipped (same as the app).
}
if ( ! defined( 'NAFCORP_KB_MAX_CHARS' ) ) {
    define( 'NAFCORP_KB_MAX_CHARS', 100000 );  // Longer text is cut.
}
if ( ! defined( 'NAFCORP_KB_BATCH' ) ) {
    define( 'NAFCORP_KB_BATCH', 8 );           // Items per run.
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_kb_site_settings' ) ) {
    /**
     * @return array{enabled:bool,types:string[]}
     */
    function nafcorp_kb_site_settings() {
        $s = get_option( 'nafcorp_kb_site', array() );
        $s = is_array( $s ) ? $s : array();
        return array(
            'enabled' => ! empty( $s['enabled'] ),
            'types'   => array_values( array_intersect( (array) ( $s['types'] ?? array( 'page', 'post' ) ), array_keys( nafcorp_kb_site_types() ) ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_kb_site_types' ) ) {
    /**
     * Public post types the owner can sync (slug => label).
     *
     * @return array<string,string>
     */
    function nafcorp_kb_site_types() {
        $out = array();
        foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
            if ( 'attachment' === $type->name ) {
                continue;
            }
            $out[ $type->name ] = (string) $type->labels->name;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_kb_site_save_settings' ) ) {
    /**
     * @param bool  $enabled Sync on.
     * @param array $types   Post types.
     */
    function nafcorp_kb_site_save_settings( $enabled, array $types ) {
        $types = array_values( array_intersect( array_map( 'sanitize_key', $types ), array_keys( nafcorp_kb_site_types() ) ) );
        update_option( 'nafcorp_kb_site', array( 'enabled' => (bool) $enabled, 'types' => $types ), false );
    }
}

/* ------------------------------------------------------------------ sources */

if ( ! function_exists( 'nafcorp_kb_site_source_id' ) ) {
    /**
     * The one "This site" source row.
     *
     * @param bool $create Create it if missing.
     * @return int
     */
    function nafcorp_kb_site_source_id( $create = true ) {
        global $wpdb;
        $t  = nafcorp_table( 'kb_sources' );
        $id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s ORDER BY id ASC LIMIT 1', $t, 'site' ) );
        if ( $id || ! $create ) {
            return $id;
        }
        $wpdb->insert(
            $t,
            array(
                'kind'       => 'site',
                'url'        => home_url( '/' ),
                'title'      => get_bloginfo( 'name' ),
                'status'     => 'ready',
                'created_at' => nafcorp_now(),
            )
        );
        return (int) $wpdb->insert_id;
    }
}

/* ------------------------------------------------------------------ page text */

if ( ! function_exists( 'nafcorp_kb_html_to_text' ) ) {
    /**
     * Plain text from HTML: no scripts, styles or tags, line breaks kept.
     *
     * @param string $html HTML.
     * @return string
     */
    function nafcorp_kb_html_to_text( $html ) {
        $html = (string) $html;
        $html = preg_replace( '#<(script|style|noscript|template|svg|iframe)\b[^>]*>.*?</\1>#is', ' ', $html );
        $html = preg_replace( '#<br\s*/?>|</(p|div|h[1-6]|li|tr|section|article|blockquote|pre|table|ul|ol|dt|dd)>#i', "\n", (string) $html );
        $html = preg_replace( '#<(li)\b[^>]*>#i', '- ', (string) $html );
        $text = wp_strip_all_tags( (string) $html );
        $text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $text = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $text );
        $text = preg_replace( "/ *\n */", "\n", (string) $text );
        $text = preg_replace( "/\n{2,}/", "\n", (string) $text ); // Blank lines dropped, as in the app.
        return trim( (string) $text );
    }
}

if ( ! function_exists( 'nafcorp_kb_post_text' ) ) {
    /**
     * The text of a page or post for the knowledge library.
     *
     * @param WP_Post $post Post.
     * @return string Header + text, or '' when there is nothing to keep.
     */
    function nafcorp_kb_post_text( $post ) {
        $content = strip_shortcodes( (string) $post->post_content );
        $content = preg_replace( '/\[\/?[a-z0-9_\-]+[^\]]*\]/i', ' ', (string) $content );
        $body    = nafcorp_kb_html_to_text( $content );
        $excerpt = has_excerpt( $post ) ? nafcorp_kb_html_to_text( $post->post_excerpt ) : '';
        if ( '' !== $excerpt && false === strpos( $body, $excerpt ) ) {
            $body = $excerpt . "\n\n" . $body;
        }

        // WooCommerce products: price and stock help answers.
        $extra = '';
        if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( $post->ID );
            if ( $product ) {
                $price = wp_strip_all_tags( html_entity_decode( (string) $product->get_price_html(), ENT_QUOTES, 'UTF-8' ) );
                $extra = ( '' !== trim( $price ) ? 'Price: ' . trim( $price ) . "\n" : '' )
                    . 'In stock: ' . ( $product->is_in_stock() ? 'yes' : 'no' ) . "\n";
            }
        }

        if ( mb_strlen( trim( $body . $extra ) ) < NAFCORP_KB_MIN_CHARS ) {
            return '';
        }
        $title  = nafcorp_kb_html_to_text( get_the_title( $post ) );
        $header = 'Title: ' . $title . "\n" . 'Address: ' . get_permalink( $post ) . "\n" . 'Updated: ' . get_the_modified_date( 'Y-m-d', $post ) . "\n" . $extra . "\n";
        return $header . mb_substr( $body, 0, NAFCORP_KB_MAX_CHARS );
    }
}

if ( ! function_exists( 'nafcorp_kb_post_eligible' ) ) {
    /**
     * Whether a post belongs in the library: published, public, no password,
     * of a chosen type, and not hidden from search engines by the owner.
     *
     * @param WP_Post|null $post  Post.
     * @param string[]     $types Chosen types.
     * @return bool
     */
    function nafcorp_kb_post_eligible( $post, array $types ) {
        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
            return false;
        }
        if ( ! in_array( $post->post_type, $types, true ) ) {
            return false;
        }
        return (bool) apply_filters( 'nafcorp_kb_post_eligible', true, $post );
    }
}

/* ------------------------------------------------------------------ queue */

if ( ! function_exists( 'nafcorp_kb_site_queue_post' ) ) {
    /**
     * Mark one post for syncing (or for removal when it no longer belongs).
     *
     * @param int $post_id Post ID.
     * @return string queued|remove|none
     */
    function nafcorp_kb_site_queue_post( $post_id ) {
        global $wpdb;
        $s = nafcorp_kb_site_settings();
        if ( ! $s['enabled'] ) {
            return 'none';
        }
        $t    = nafcorp_table( 'kb_items' );
        $src  = nafcorp_kb_site_source_id();
        $post = get_post( $post_id );
        $item = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, excluded, file_id FROM %i WHERE source_id = %d AND post_id = %d LIMIT 1', $t, $src, (int) $post_id ), ARRAY_A );

        if ( nafcorp_kb_post_eligible( $post, $s['types'] ) ) {
            if ( $item ) {
                if ( (int) $item['excluded'] ) {
                    return 'none';
                }
                $wpdb->update( $t, array( 'status' => 'queued', 'title' => nafcorp_cut( get_the_title( $post ), 200 ), 'url' => nafcorp_cut( (string) get_permalink( $post ), 500 ), 'updated_at' => nafcorp_now() ), array( 'id' => (int) $item['id'] ) );
                return 'queued';
            }
            $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source_id = %d', $t, $src ) );
            if ( $count >= NAFCORP_KB_SITE_MAX ) {
                return 'none';
            }
            $wpdb->insert(
                $t,
                array(
                    'source_id'  => $src,
                    'post_id'    => (int) $post_id,
                    'url'        => nafcorp_cut( (string) get_permalink( $post ), 500 ),
                    'title'      => nafcorp_cut( get_the_title( $post ), 200 ),
                    'status'     => 'queued',
                    'updated_at' => nafcorp_now(),
                )
            );
            return 'queued';
        }

        if ( $item && ! (int) $item['excluded'] ) {
            $wpdb->update( $t, array( 'status' => 'remove', 'updated_at' => nafcorp_now() ), array( 'id' => (int) $item['id'] ) );
            return 'remove';
        }
        return 'none';
    }
}

if ( ! function_exists( 'nafcorp_kb_site_queue_all' ) ) {
    /**
     * Queue every page of the chosen types, and removal of pages that no
     * longer belong (type unticked, sync off).
     *
     * @return int Items queued.
     */
    function nafcorp_kb_site_queue_all() {
        global $wpdb;
        $t   = nafcorp_table( 'kb_items' );
        $src = nafcorp_kb_site_source_id();
        $s   = nafcorp_kb_site_settings();

        $ids = array();
        if ( $s['enabled'] && $s['types'] ) {
            $ids = get_posts(
                array(
                    'post_type'        => $s['types'],
                    'post_status'      => 'publish',
                    'has_password'     => false,
                    'posts_per_page'   => NAFCORP_KB_SITE_MAX,
                    'orderby'          => 'modified',
                    'order'            => 'DESC',
                    'fields'           => 'ids',
                    'no_found_rows'    => true,
                    'suppress_filters' => false,
                )
            );
        }

        // Items whose page is no longer chosen: remove their files.
        $known = $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id, excluded FROM %i WHERE source_id = %d LIMIT %d', $t, $src, NAFCORP_KB_SITE_MAX * 2 ), ARRAY_A );
        $want  = array_flip( array_map( 'intval', $ids ) );
        foreach ( $known as $row ) {
            if ( ! isset( $want[ (int) $row['post_id'] ] ) && ! (int) $row['excluded'] ) {
                $wpdb->update( $t, array( 'status' => 'remove', 'updated_at' => nafcorp_now() ), array( 'id' => (int) $row['id'] ) );
            }
        }

        $queued = 0;
        foreach ( $ids as $id ) {
            if ( 'queued' === nafcorp_kb_site_queue_post( (int) $id ) ) {
                $queued++;
            }
        }
        nafcorp_kb_schedule_run( 5 );
        return $queued;
    }
}

if ( ! function_exists( 'nafcorp_kb_schedule_run' ) ) {
    /**
     * Run the sync soon (one event at a time).
     *
     * @param int $delay Seconds.
     */
    function nafcorp_kb_schedule_run( $delay = 30 ) {
        if ( ! wp_next_scheduled( 'nafcorp_kb_sync' ) ) {
            wp_schedule_single_event( time() + max( 1, (int) $delay ), 'nafcorp_kb_sync' );
        }
    }
}

/* ------------------------------------------------------------------ library files */

if ( ! function_exists( 'nafcorp_kb_live_library' ) ) {
    /**
     * Provider and library of the live chatbot.
     *
     * @return array{provider:string,library:string}
     */
    function nafcorp_kb_live_library() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $settings = is_array( $settings ) ? $settings : array();
        $provider = nafcorp_get_ai_provider( $settings );
        return array(
            'provider' => $provider,
            'library'  => (string) nafcorp_get_provider_knowledge_id( $provider, $settings ),
        );
    }
}

if ( ! function_exists( 'nafcorp_kb_remove_remote_file' ) ) {
    /**
     * Take a file out of a library and delete it.
     *
     * @param string $provider openai or xai.
     * @param string $library  Library ID.
     * @param string $file_id  File ID.
     * @return bool
     */
    function nafcorp_kb_remove_remote_file( $provider, $library, $file_id ) {
        $file_id = nafcorp_validate_remote_resource_id( (string) $file_id );
        if ( '' === $file_id ) {
            return true;
        }
        if ( 'xai' === $provider ) {
            $api_key = nafcorp_get_xai_api_key_plain();
            $mgmt    = nafcorp_get_xai_management_api_key_plain();
            if ( '' === $api_key ) {
                return false;
            }
            if ( '' !== $library && '' !== $mgmt ) {
                nafcorp_kb_remote_request( 'https://management-api.x.ai/v1/collections/' . rawurlencode( $library ) . '/documents/' . rawurlencode( $file_id ), $mgmt, 'DELETE' );
            }
            $res = nafcorp_kb_remote_request( 'https://api.x.ai/v1/files/' . rawurlencode( $file_id ), $api_key, 'DELETE' );
        } else {
            $api_key = nafcorp_get_openai_api_key_plain();
            if ( '' === $api_key ) {
                return false;
            }
            if ( '' !== $library ) {
                nafcorp_kb_openai_delete( 'https://api.openai.com/v1/vector_stores/' . rawurlencode( $library ) . '/files/' . rawurlencode( $file_id ), $api_key, true );
            }
            $res = nafcorp_kb_openai_delete( 'https://api.openai.com/v1/files/' . rawurlencode( $file_id ), $api_key, false );
        }
        if ( is_wp_error( $res ) ) {
            return false;
        }
        $code = (int) wp_remote_retrieve_response_code( $res );
        return ( $code >= 200 && $code < 300 ) || 404 === $code;
    }
}

if ( ! function_exists( 'nafcorp_kb_item_file' ) ) {
    /**
     * File data for an item's text.
     *
     * @param array  $item Item row.
     * @param string $text Text.
     * @return array
     */
    function nafcorp_kb_item_file( array $item, $text ) {
        $slug = sanitize_title( (string) $item['title'] );
        $slug = '' !== $slug ? $slug : 'page';
        if ( ! (int) $item['post_id'] && '' === (string) $item['url'] && ! empty( $item['url_key'] ) ) {
            $name = 'answer-' . substr( (string) $item['url_key'], 0, 12 );
        } else {
            $name = ( (int) $item['post_id'] ? 'site-' . (int) $item['post_id'] : 'web-' . (int) $item['id'] ) . '-' . $slug;
        }
        return array(
            'name'    => nafcorp_cut( sanitize_file_name( $name ), 90 ) . '.txt',
            'size'    => strlen( $text ),
            'mime'    => 'text/plain',
            'content' => $text,
        );
    }
}

/* ------------------------------------------------------------------ runner */

if ( ! function_exists( 'nafcorp_kb_item_text' ) ) {
    /**
     * Text of an item, or a WP_Error / '' (too short).
     *
     * @param array $item Item row.
     * @return string|WP_Error
     */
    function nafcorp_kb_item_text( array $item ) {
        if ( (int) $item['post_id'] ) {
            $post = get_post( (int) $item['post_id'] );
            if ( ! $post ) {
                return new WP_Error( 'nafcorp_kb_gone', 'The page no longer exists.' );
            }
            if ( isset( $item['custom_body'] ) && '' !== (string) $item['custom_body'] ) {
                return (string) $item['custom_body']; // Text the owner edited.
            }
            return nafcorp_kb_post_text( $post );
        }
        if ( '' !== (string) $item['url'] && isset( $item['custom_body'] ) && '' !== (string) $item['custom_body'] ) {
            return (string) $item['custom_body'];
        }
        return (string) apply_filters( 'nafcorp_kb_item_text', '', $item );
    }
}

if ( ! function_exists( 'nafcorp_kb_sync_item' ) ) {
    /**
     * Sync or remove one item.
     *
     * @param array $item Item row.
     * @param array $lib  Live provider and library.
     * @return string Result status.
     */
    function nafcorp_kb_sync_item( array $item, array $lib ) {
        global $wpdb;
        $t  = nafcorp_table( 'kb_items' );
        $id = (int) $item['id'];

        if ( 'remove' === $item['status'] ) {
            $ok = '' === (string) $item['file_id'] || nafcorp_kb_remove_remote_file( (string) $item['provider'], (string) $item['library'], (string) $item['file_id'] );
            if ( ! $ok ) {
                $wpdb->update( $t, array( 'error' => 'Could not delete the file yet; will try again.', 'updated_at' => nafcorp_now() ), array( 'id' => $id ) );
                return 'remove';
            }
            if ( (int) $item['excluded'] ) {
                $wpdb->update( $t, array( 'status' => 'excluded', 'file_id' => '', 'library' => '', 'content_hash' => '', 'error' => '', 'updated_at' => nafcorp_now() ), array( 'id' => $id ) );
                return 'excluded';
            }
            $wpdb->delete( $t, array( 'id' => $id ) );
            return 'removed';
        }

        $text = nafcorp_kb_item_text( $item );
        if ( is_wp_error( $text ) ) {
            $wpdb->update( $t, array( 'status' => 'remove', 'updated_at' => nafcorp_now() ), array( 'id' => $id ) );
            return 'remove';
        }
        if ( '' === $text ) {
            if ( '' !== (string) $item['file_id'] ) {
                nafcorp_kb_remove_remote_file( (string) $item['provider'], (string) $item['library'], (string) $item['file_id'] );
            }
            $wpdb->update( $t, array( 'status' => 'skipped', 'error' => 'too_short', 'file_id' => '', 'content_hash' => '', 'chars' => 0, 'updated_at' => nafcorp_now() ), array( 'id' => $id ) );
            return 'skipped';
        }

        $hash = md5( $text );
        if ( $hash === (string) $item['content_hash'] && '' !== (string) $item['file_id'] && $lib['provider'] === $item['provider'] && $lib['library'] === $item['library'] && '' !== $lib['library'] ) {
            $wpdb->update( $t, array( 'status' => 'synced', 'error' => '', 'updated_at' => nafcorp_now() ), array( 'id' => $id ) );
            return 'unchanged';
        }

        $uploaded = nafcorp_kb_upload_data( $lib['provider'], nafcorp_kb_item_file( $item, $text ), $lib['library'] );
        if ( is_wp_error( $uploaded ) ) {
            $wpdb->update( $t, array( 'status' => 'failed', 'error' => nafcorp_cut( sanitize_text_field( $uploaded->get_error_message() ), 255 ), 'updated_at' => nafcorp_now() ), array( 'id' => $id ) );
            return 'failed';
        }
        // The old copy goes once the new one is in.
        if ( '' !== (string) $item['file_id'] ) {
            nafcorp_kb_remove_remote_file( (string) $item['provider'], (string) $item['library'], (string) $item['file_id'] );
        }
        // A new live library may have been made by the upload.
        $now_lib = '' !== $lib['library'] ? $lib : nafcorp_kb_live_library();
        $wpdb->update(
            $t,
            array(
                'status'       => 'synced',
                'provider'     => $lib['provider'],
                'library'      => nafcorp_cut( $now_lib['library'], 100 ),
                'file_id'      => nafcorp_cut( (string) $uploaded['file_id'], 100 ),
                'content_hash' => $hash,
                'chars'        => mb_strlen( $text ),
                'error'        => '',
                'synced_at'    => nafcorp_now(),
                'updated_at'   => nafcorp_now(),
            ),
            array( 'id' => $id )
        );
        return 'synced';
    }
}

if ( ! function_exists( 'nafcorp_kb_sync_run' ) ) {
    /**
     * One batch of syncing. Runs from WP-Cron and while the owner watches.
     *
     * @param int $limit Items.
     * @return array{done:int,left:int}
     */
    function nafcorp_kb_sync_run( $limit = NAFCORP_KB_BATCH ) {
        global $wpdb;
        if ( get_transient( 'nafcorp_kb_sync_lock' ) ) {
            return array( 'done' => 0, 'left' => nafcorp_kb_pending_count() );
        }
        set_transient( 'nafcorp_kb_sync_lock', 1, 120 );

        // Websites being read: a few seconds of crawling first.
        if ( function_exists( 'nafcorp_web_run' ) && nafcorp_web_scanning_count() > 0 ) {
            nafcorp_web_run( 8 );
        }

        $t     = nafcorp_table( 'kb_items' );
        $lib   = nafcorp_kb_live_library();
        $rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status IN (%s, %s) ORDER BY status = %s DESC, id ASC LIMIT %d', $t, 'remove', 'queued', 'remove', max( 1, (int) $limit ) ), ARRAY_A );
        $done  = 0;
        $start = microtime( true );
        foreach ( $rows as $row ) {
            // Answers written for a template that is not live go to its own library.
            // (Removing uses the item's own library, so it never waits for this.)
            $row_lib = 'remove' !== $row['status'] && function_exists( 'nafcorp_kb_item_library' ) ? nafcorp_kb_item_library( $row, $lib ) : $lib;
            if ( is_wp_error( $row_lib ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $wpdb->update( $t, array( 'status' => 'failed', 'error' => nafcorp_cut( $row_lib->get_error_message(), 255 ), 'updated_at' => nafcorp_now() ), array( 'id' => (int) $row['id'] ) );
                $done++;
                continue;
            }
            $result = nafcorp_kb_sync_item( $row, $row_lib );
            $done++;
            // No API key: stop, every other item would fail the same way.
            if ( 'failed' === $result && '' === ( 'xai' === $lib['provider'] ? nafcorp_get_xai_api_key_plain() : nafcorp_get_openai_api_key_plain() ) ) {
                break;
            }
            if ( 'remove' === $result && ! empty( $row['file_id'] ) && 'remove' === $row['status'] ) {
                break; // Delete failed; try later.
            }
            if ( microtime( true ) - $start > 20 ) {
                break;
            }
        }
        delete_transient( 'nafcorp_kb_sync_lock' );

        $left = nafcorp_kb_pending_count();
        if ( $left > 0 ) {
            nafcorp_kb_schedule_run( 20 );
        }
        return array( 'done' => $done, 'left' => $left );
    }
}
add_action( 'nafcorp_kb_sync', 'nafcorp_kb_sync_run' );

if ( ! function_exists( 'nafcorp_kb_pending_count' ) ) {
    /**
     * @return int Items waiting to sync or to be removed.
     */
    function nafcorp_kb_pending_count() {
        global $wpdb;
        $n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status IN (%s, %s)', nafcorp_table( 'kb_items' ), 'remove', 'queued' ) );
        return $n + ( function_exists( 'nafcorp_web_scanning_count' ) ? nafcorp_web_scanning_count() : 0 );
    }
}

/* ------------------------------------------------------------------ WordPress hooks */

if ( ! function_exists( 'nafcorp_kb_on_post_change' ) ) {
    /**
     * A page was published, updated, unpublished or trashed.
     *
     * @param int $post_id Post ID.
     */
    function nafcorp_kb_on_post_change( $post_id ) {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }
        if ( ! nafcorp_kb_site_settings()['enabled'] ) {
            return;
        }
        if ( 'none' !== nafcorp_kb_site_queue_post( (int) $post_id ) ) {
            nafcorp_kb_schedule_run( 30 );
        }
    }
}
add_action( 'save_post', 'nafcorp_kb_on_post_change', 20 );
add_action( 'trashed_post', 'nafcorp_kb_on_post_change', 20 );
add_action( 'woocommerce_product_set_stock_status', 'nafcorp_kb_on_post_change', 20 );

if ( ! function_exists( 'nafcorp_kb_on_post_delete' ) ) {
    /**
     * A page was deleted for good: its file goes too.
     *
     * @param int $post_id Post ID.
     */
    function nafcorp_kb_on_post_delete( $post_id ) {
        global $wpdb;
        $src = nafcorp_kb_site_source_id( false );
        if ( ! $src ) {
            return;
        }
        $t = nafcorp_table( 'kb_items' );
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, excluded = 0 WHERE source_id = %d AND post_id = %d', $t, 'remove', $src, (int) $post_id ) );
        nafcorp_kb_schedule_run( 30 );
    }
}
add_action( 'before_delete_post', 'nafcorp_kb_on_post_delete' );

/* ------------------------------------------------------------------ owner actions */

if ( ! function_exists( 'nafcorp_kb_item_action' ) ) {
    /**
     * Leave a page out, take it back, or sync it again.
     *
     * @param int    $item_id Item.
     * @param string $op      exclude|include|resync.
     * @return bool
     */
    function nafcorp_kb_item_action( $item_id, $op ) {
        global $wpdb;
        $t    = nafcorp_table( 'kb_items' );
        $item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $t, (int) $item_id ), ARRAY_A );
        if ( ! $item ) {
            return false;
        }
        if ( 'exclude' === $op ) {
            $status = '' !== (string) $item['file_id'] ? 'remove' : 'excluded';
            $wpdb->update( $t, array( 'excluded' => 1, 'status' => $status, 'synced_at' => null, 'updated_at' => nafcorp_now() ), array( 'id' => (int) $item_id ) );
        } elseif ( 'include' === $op || 'resync' === $op ) {
            $wpdb->update( $t, array( 'excluded' => 0, 'status' => 'queued', 'content_hash' => 'resync' === $op ? '' : $item['content_hash'], 'updated_at' => nafcorp_now() ), array( 'id' => (int) $item_id ) );
        } else {
            return false;
        }
        nafcorp_kb_schedule_run( 5 );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_kb_counts' ) ) {
    /**
     * Item counts by status for a source.
     *
     * @param int $source_id Source.
     * @return array<string,int>
     */
    function nafcorp_kb_counts( $source_id ) {
        global $wpdb;
        $out  = array( 'synced' => 0, 'queued' => 0, 'remove' => 0, 'failed' => 0, 'skipped' => 0, 'excluded' => 0, 'found' => 0, 'pending' => 0 );
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i WHERE source_id = %d GROUP BY status', nafcorp_table( 'kb_items' ), (int) $source_id ), ARRAY_A );
        foreach ( $rows as $r ) {
            $out[ $r['status'] ] = (int) $r['n'];
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_kb_items_page' ) ) {
    /**
     * A page of items for the list.
     *
     * @param int    $source_id Source.
     * @param string $status    Filter ('' = all).
     * @param int    $page      Page (1+).
     * @param string $search    Title search.
     * @return array{items:array,total:int}
     */
    function nafcorp_kb_items_page( $source_id, $status = '', $page = 1, $search = '' ) {
        global $wpdb;
        $t      = nafcorp_table( 'kb_items' );
        $where  = 'source_id = %d';
        $args   = array( (int) $source_id );
        if ( '' !== $status ) {
            $where .= ' AND status = %s';
            $args[] = $status;
        }
        if ( '' !== $search ) {
            $where .= ' AND title LIKE %s';
            $args[] = '%' . $wpdb->esc_like( $search ) . '%';
        }
        $per   = 20;
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $t ), $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built from fixed strings above.
        $items = $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, url, title, status, error, chars, synced_at, excluded, (custom_body IS NOT NULL AND custom_body <> '') AS edited FROM %i WHERE {$where} ORDER BY title ASC, id ASC LIMIT %d OFFSET %d", array_merge( array( $t ), $args, array( $per, ( max( 1, (int) $page ) - 1 ) * $per ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        return array( 'items' => $items, 'total' => $total, 'per' => $per );
    }
}
