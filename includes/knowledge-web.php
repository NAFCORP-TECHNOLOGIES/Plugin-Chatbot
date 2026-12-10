<?php
/**
 * Knowledge sources: other websites (a page address or a sitemap).
 *
 * Same rules as the PluginChatBot app crawler: only the same site (with or
 * without www), robots.txt and "noindex" respected, sitemaps first, links
 * followed two levels deep when there is no sitemap, 25 pages by default
 * (100 at most), pages with less than 120 characters of text skipped,
 * identical pages kept once. The owner reviews the pages found and picks
 * which ones the chatbot learns. Refresh daily, weekly or monthly.
 *
 * Work runs in small batches by WP-Cron, and also while the owner watches.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_WEB_MAX_PAGES' ) ) {
    define( 'NAFCORP_WEB_MAX_PAGES', 100 );
}
if ( ! defined( 'NAFCORP_WEB_MAX_SOURCES' ) ) {
    define( 'NAFCORP_WEB_MAX_SOURCES', 20 );
}
if ( ! defined( 'NAFCORP_WEB_CRAWLS_PER_DAY' ) ) {
    define( 'NAFCORP_WEB_CRAWLS_PER_DAY', 10 );
}

/* ------------------------------------------------------------------ addresses */

if ( ! function_exists( 'nafcorp_web_host' ) ) {
    /**
     * Host without "www.", lower case.
     *
     * @param string $url Address.
     * @return string
     */
    function nafcorp_web_host( $url ) {
        $host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
        return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
    }
}

if ( ! function_exists( 'nafcorp_web_normalize' ) ) {
    /**
     * Clean an address: http(s) only, no login, no #part, no tracking
     * parameters, the rest sorted. Returns '' when it can't be used.
     *
     * @param string $url  Address (absolute or relative).
     * @param string $base Page it was found on.
     * @return string
     */
    function nafcorp_web_normalize( $url, $base = '' ) {
        $url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
        if ( '' === $url || preg_match( '#^(mailto|tel|javascript|data|ftp|sms):#i', $url ) || 0 === strpos( $url, '#' ) ) {
            return '';
        }
        if ( '' !== $base && ! preg_match( '#^https?://#i', $url ) ) {
            $b = wp_parse_url( $base );
            if ( empty( $b['scheme'] ) || empty( $b['host'] ) ) {
                return '';
            }
            $origin = $b['scheme'] . '://' . $b['host'] . ( ! empty( $b['port'] ) ? ':' . $b['port'] : '' );
            if ( 0 === strpos( $url, '//' ) ) {
                $url = $b['scheme'] . ':' . $url;
            } elseif ( 0 === strpos( $url, '/' ) ) {
                $url = $origin . $url;
            } else {
                $dir = isset( $b['path'] ) ? preg_replace( '#/[^/]*$#', '/', $b['path'] ) : '/';
                $url = $origin . ( '' !== $dir ? $dir : '/' ) . $url;
            }
        }
        $p = wp_parse_url( $url );
        if ( ! $p || empty( $p['host'] ) || empty( $p['scheme'] ) || ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) || isset( $p['user'] ) || isset( $p['pass'] ) ) {
            return '';
        }
        // Resolve ./ and ../ in the path.
        $segs = array();
        foreach ( explode( '/', isset( $p['path'] ) ? $p['path'] : '/' ) as $seg ) {
            if ( '..' === $seg ) {
                array_pop( $segs );
            } elseif ( '.' !== $seg ) {
                $segs[] = $seg;
            }
        }
        $path = implode( '/', $segs );
        $path = '' === $path || '/' !== $path[0] ? '/' . $path : $path;

        $query = '';
        if ( isset( $p['query'] ) && '' !== $p['query'] ) {
            parse_str( $p['query'], $q );
            foreach ( array_keys( $q ) as $k ) {
                if ( preg_match( '/^(utm_.*|gclid|gbraid|wbraid|fbclid|msclkid|dclid|yclid|mc_cid|mc_eid|_ga|_gl|_hs.*|__hs.*|igshid|ref_src|srsltid)$/i', (string) $k ) ) {
                    unset( $q[ $k ] );
                }
            }
            ksort( $q );
            $query = $q ? '?' . http_build_query( $q ) : '';
        }
        return strtolower( $p['scheme'] ) . '://' . strtolower( $p['host'] ) . ( ! empty( $p['port'] ) ? ':' . (int) $p['port'] : '' ) . $path . $query;
    }
}

if ( ! function_exists( 'nafcorp_web_key' ) ) {
    /**
     * Comparison key: no scheme, no www, no trailing slash or index file.
     *
     * @param string $url Normalised address.
     * @return string
     */
    function nafcorp_web_key( $url ) {
        $p    = wp_parse_url( $url );
        $path = isset( $p['path'] ) ? preg_replace( '#/index\.(html?|php|aspx?)$#i', '/', $p['path'] ) : '/';
        $path = rtrim( (string) $path, '/' );
        return nafcorp_web_host( $url ) . ( ! empty( $p['port'] ) ? ':' . $p['port'] : '' ) . $path . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
    }
}

if ( ! function_exists( 'nafcorp_web_skip_extension' ) ) {
    /**
     * Files that are not web pages.
     *
     * @param string $url Address.
     * @return bool
     */
    function nafcorp_web_skip_extension( $url ) {
        $path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
        return (bool) preg_match( '/\.(pdf|jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?|mp4|m4v|mov|avi|webm|mkv|mp3|wav|ogg|flac|zip|rar|7z|gz|tar|tgz|bz2|exe|dmg|msi|apk|iso|docx?|xlsx?|pptx?|csv|json|m?js|css|woff2?|ttf|otf|eot|rss|atom)$/', $path );
    }
}

if ( ! function_exists( 'nafcorp_web_same_site' ) ) {
    /**
     * @param string $url  Address.
     * @param string $root Start address.
     * @return bool
     */
    function nafcorp_web_same_site( $url, $root ) {
        return '' !== nafcorp_web_host( $url ) && nafcorp_web_host( $url ) === nafcorp_web_host( $root );
    }
}

/* ------------------------------------------------------------------ fetching */

if ( ! function_exists( 'nafcorp_web_user_agent' ) ) {
    function nafcorp_web_user_agent() {
        return 'PlugChatBotBot/' . NAFCORP_AI_INTAKE_VERSION . ' (+' . home_url( '/' ) . ')';
    }
}

if ( ! function_exists( 'nafcorp_web_fetch' ) ) {
    /**
     * Fetch an address safely (no private addresses, size and time limits).
     *
     * @param string $url   Address.
     * @param int    $bytes Size limit.
     * @return array{code:int,type:string,body:string,url:string}|WP_Error
     */
    function nafcorp_web_fetch( $url, $bytes = 2097152 ) {
        $res = wp_safe_remote_get(
            $url,
            array(
                'timeout'             => 12,
                'redirection'         => 4,
                'user-agent'          => nafcorp_web_user_agent(),
                'limit_response_size' => $bytes,
                'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml,text/plain,application/xml;q=0.9,*/*;q=0.5' ),
            )
        );
        if ( is_wp_error( $res ) ) {
            return $res;
        }
        $final = $url;
        if ( isset( $res['http_response'] ) && is_object( $res['http_response'] ) && method_exists( $res['http_response'], 'get_response_object' ) ) {
            $obj = $res['http_response']->get_response_object();
            if ( is_object( $obj ) && ! empty( $obj->url ) ) {
                $final = (string) $obj->url;
            }
        }
        return array(
            'code' => (int) wp_remote_retrieve_response_code( $res ),
            'type' => strtolower( (string) wp_remote_retrieve_header( $res, 'content-type' ) ),
            'body' => (string) wp_remote_retrieve_body( $res ),
            'url'  => $final,
        );
    }
}

/* ------------------------------------------------------------------ robots.txt */

if ( ! function_exists( 'nafcorp_web_robots_parse' ) ) {
    /**
     * Rules for our bot (its own group, else "*"), and Sitemap lines.
     *
     * @param string $txt robots.txt.
     * @return array{rules:array,sitemaps:string[]}
     */
    function nafcorp_web_robots_parse( $txt ) {
        $groups   = array();
        $sitemaps = array();
        $agents   = array();
        $rules    = array();
        $in_rules = false;
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $txt ) as $line ) {
            $line = trim( preg_replace( '/#.*$/', '', $line ) );
            if ( ! preg_match( '/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m ) ) {
                continue;
            }
            $field = strtolower( $m[1] );
            $value = trim( $m[2] );
            if ( 'sitemap' === $field ) {
                $sitemaps[] = $value;
                continue;
            }
            if ( 'user-agent' === $field ) {
                if ( $in_rules ) {
                    foreach ( $agents as $a ) {
                        $groups[ $a ] = array_merge( $groups[ $a ] ?? array(), $rules );
                    }
                    $agents   = array();
                    $rules    = array();
                    $in_rules = false;
                }
                $agents[] = strtolower( $value );
            } elseif ( 'allow' === $field || 'disallow' === $field ) {
                $in_rules = true;
                if ( '' !== $value ) {
                    $rules[] = array( 'allow' => 'allow' === $field, 'path' => $value );
                }
            }
        }
        foreach ( $agents as $a ) {
            $groups[ $a ] = array_merge( $groups[ $a ] ?? array(), $rules );
        }
        $mine = array();
        foreach ( $groups as $agent => $r ) {
            if ( '' !== $agent && '*' !== $agent && ( false !== strpos( 'plugchatbotbot', $agent ) || false !== strpos( $agent, 'plugchatbot' ) ) ) {
                $mine = array_merge( $mine, $r );
            }
        }
        return array(
            'rules'    => $mine ? $mine : ( $groups['*'] ?? array() ),
            'sitemaps' => $sitemaps,
        );
    }
}

if ( ! function_exists( 'nafcorp_web_robots_allows' ) ) {
    /**
     * Longest matching rule wins; Allow wins a tie. * and $ supported.
     *
     * @param array  $rules Rules.
     * @param string $url   Address.
     * @return bool
     */
    function nafcorp_web_robots_allows( array $rules, $url ) {
        $p      = wp_parse_url( $url );
        $target = ( isset( $p['path'] ) ? $p['path'] : '/' ) . ( isset( $p['query'] ) ? '?' . $p['query'] : '' );
        $best   = -1;
        $allow  = true;
        foreach ( $rules as $r ) {
            $re = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $r['path'], '#' ) ) . '#';
            if ( preg_match( $re, $target ) ) {
                $len = strlen( $r['path'] );
                if ( $len > $best || ( $len === $best && $r['allow'] ) ) {
                    $best  = $len;
                    $allow = $r['allow'];
                }
            }
        }
        return $allow;
    }
}

/* ------------------------------------------------------------------ pages */

if ( ! function_exists( 'nafcorp_web_page' ) ) {
    /**
     * Read a fetched HTML page: title, text, links, canonical, noindex.
     *
     * @param string $html HTML.
     * @param string $url  Page address.
     * @return array
     */
    function nafcorp_web_page( $html, $url ) {
        $html    = (string) $html;
        $title   = preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ? nafcorp_cut( trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) ), 200 ) : '';
        $noindex = (bool) preg_match( '#<meta[^>]+name=["\']?(robots|plugchatbotbot)["\']?[^>]+content=["\'][^"\']*(noindex|none)#i', $html )
            || (bool) preg_match( '#<meta[^>]+content=["\'][^"\']*(noindex|none)[^"\']*["\'][^>]+name=["\']?(robots|plugchatbotbot)#i', $html );
        $canonical = '';
        if ( preg_match( '#<link[^>]+rel=["\']?canonical["\']?[^>]*>#i', $html, $cm ) && preg_match( '#href=["\']([^"\']+)#i', $cm[0], $hm ) ) {
            $canonical = nafcorp_web_normalize( $hm[1], $url );
        }
        $links = array();
        if ( preg_match_all( '#<a\b([^>]*)>#i', $html, $am ) ) {
            foreach ( $am[1] as $attrs ) {
                if ( preg_match( '#rel=["\'][^"\']*nofollow#i', $attrs ) || ! preg_match( '#href=["\']([^"\']+)["\']#i', $attrs, $h ) ) {
                    continue;
                }
                $n = nafcorp_web_normalize( $h[1], $url );
                if ( '' !== $n ) {
                    $links[ $n ] = true;
                }
            }
        }
        $body = preg_replace( '#<head\b.*?</head>#is', ' ', $html );
        $body = preg_replace( '#<!--.*?-->#s', ' ', (string) $body );
        $text = nafcorp_kb_html_to_text( (string) $body );
        return array(
            'title'     => $title,
            'text'      => mb_substr( $text, 0, NAFCORP_KB_MAX_CHARS ),
            'links'     => array_keys( $links ),
            'canonical' => $canonical,
            'noindex'   => $noindex,
        );
    }
}

if ( ! function_exists( 'nafcorp_web_sitemap_urls' ) ) {
    /**
     * Addresses in a sitemap (XML, gzip or plain text) and child sitemaps.
     *
     * @param string $body Sitemap.
     * @return array{pages:string[],maps:string[]}
     */
    function nafcorp_web_sitemap_urls( $body ) {
        $body = (string) $body;
        if ( "\x1f\x8b" === substr( $body, 0, 2 ) && function_exists( 'gzdecode' ) ) {
            $body = (string) gzdecode( $body );
        }
        $pages = array();
        $maps  = array();
        if ( false !== stripos( $body, '<sitemapindex' ) ) {
            preg_match_all( '#<loc>\s*(.*?)\s*</loc>#is', $body, $m );
            $maps = array_map( 'trim', $m[1] );
        } elseif ( false !== stripos( $body, '<urlset' ) ) {
            preg_match_all( '#<loc>\s*(.*?)\s*</loc>#is', $body, $m );
            $pages = array_map( 'trim', $m[1] );
        } elseif ( false === strpos( $body, '<' ) ) {
            foreach ( preg_split( '/\s+/', $body ) as $line ) {
                if ( preg_match( '#^https?://#i', $line ) ) {
                    $pages[] = $line;
                }
            }
        }
        $clean = function ( $u ) {
            return html_entity_decode( preg_replace( '#^<!\[CDATA\[(.*)\]\]>$#s', '$1', $u ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
        };
        return array( 'pages' => array_map( $clean, $pages ), 'maps' => array_map( $clean, $maps ) );
    }
}

/* ------------------------------------------------------------------ sources */

if ( ! function_exists( 'nafcorp_web_add_source' ) ) {
    /**
     * Add a website (page address or sitemap) and start the first crawl.
     *
     * @param string $url       Address.
     * @param int    $max_pages 1-100.
     * @param string $refresh   off|daily|weekly|monthly.
     * @return int|WP_Error Source ID.
     */
    function nafcorp_web_add_source( $url, $max_pages = 25, $refresh = 'weekly' ) {
        global $wpdb;
        $url = nafcorp_web_normalize( esc_url_raw( trim( (string) $url ) ) );
        if ( '' === $url || ! wp_http_validate_url( $url ) ) {
            return new WP_Error( 'nafcorp_web_url', __( 'Enter a full web address, like https://example.com/help.', 'plug-chatbot' ) );
        }
        $t = nafcorp_table( 'kb_sources' );
        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kind = %s', $t, 'web' ) ) >= NAFCORP_WEB_MAX_SOURCES ) {
            return new WP_Error( 'nafcorp_web_many', __( 'You can add up to 20 websites. Remove one first.', 'plug-chatbot' ) );
        }
        foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT url FROM %i WHERE kind = %s LIMIT 50', $t, 'web' ) ) as $have ) {
            if ( nafcorp_web_key( $have ) === nafcorp_web_key( $url ) ) {
                return new WP_Error( 'nafcorp_web_dup', __( 'This address is already in your list. Use Refresh now to read it again.', 'plug-chatbot' ) );
            }
        }
        if ( ! nafcorp_web_crawl_allowed() ) {
            return new WP_Error( 'nafcorp_web_limit', __( 'You can start 10 website reads a day. Please try again tomorrow.', 'plug-chatbot' ) );
        }
        $wpdb->insert(
            $t,
            array(
                'kind'       => 'web',
                'url'        => nafcorp_cut( $url, 500 ),
                'title'      => nafcorp_cut( nafcorp_web_host( $url ) . (string) wp_parse_url( $url, PHP_URL_PATH ), 200 ),
                'status'     => 'scanning',
                'refresh'    => in_array( $refresh, array( 'off', 'daily', 'weekly', 'monthly' ), true ) ? $refresh : 'weekly',
                'max_pages'  => max( 1, min( NAFCORP_WEB_MAX_PAGES, (int) $max_pages ) ),
                'rules'      => wp_json_encode( array( 'phase' => 'discover', 'first' => true ) ),
                'created_at' => nafcorp_now(),
            )
        );
        $id = (int) $wpdb->insert_id;
        nafcorp_kb_schedule_run( 1 );
        return $id;
    }
}

if ( ! function_exists( 'nafcorp_web_crawl_allowed' ) ) {
    /**
     * Ten crawls (new websites and refreshes started by hand) a day.
     *
     * @return bool
     */
    function nafcorp_web_crawl_allowed() {
        return nafcorp_rate_counters_allow( array( array( 'web_crawl', NAFCORP_WEB_CRAWLS_PER_DAY ) ), DAY_IN_SECONDS );
    }
}

if ( ! function_exists( 'nafcorp_web_source' ) ) {
    /**
     * @param int $id Source.
     * @return array|null
     */
    function nafcorp_web_source( $id ) {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND kind = %s', nafcorp_table( 'kb_sources' ), (int) $id, 'web' ), ARRAY_A );
        if ( $row ) {
            $row['state'] = json_decode( (string) $row['rules'], true );
            $row['state'] = is_array( $row['state'] ) ? $row['state'] : array();
        }
        return $row ? $row : null;
    }
}

if ( ! function_exists( 'nafcorp_web_source_update' ) ) {
    /**
     * @param int   $id     Source.
     * @param array $fields Columns (state => array is saved in rules).
     */
    function nafcorp_web_source_update( $id, array $fields ) {
        global $wpdb;
        if ( isset( $fields['state'] ) ) {
            $fields['rules'] = wp_json_encode( $fields['state'] );
            unset( $fields['state'] );
        }
        $wpdb->update( nafcorp_table( 'kb_sources' ), $fields, array( 'id' => (int) $id ) );
    }
}

if ( ! function_exists( 'nafcorp_web_refresh_now' ) ) {
    /**
     * Read the website again (pages already chosen stay chosen).
     *
     * @param int  $id     Source.
     * @param bool $manual Started by the owner (counts against the daily limit).
     * @return true|WP_Error
     */
    function nafcorp_web_refresh_now( $id, $manual = true ) {
        $src = nafcorp_web_source( $id );
        if ( ! $src ) {
            return new WP_Error( 'nafcorp_web_none', __( 'That website was not found.', 'plug-chatbot' ) );
        }
        if ( 'scanning' === $src['status'] ) {
            return true;
        }
        if ( $manual && ! nafcorp_web_crawl_allowed() ) {
            return new WP_Error( 'nafcorp_web_limit', __( 'You can start 10 website reads a day. Please try again tomorrow.', 'plug-chatbot' ) );
        }
        nafcorp_web_source_update( $id, array( 'status' => 'scanning', 'error' => '', 'state' => array( 'phase' => 'discover', 'first' => 'review' === $src['status'] ) ) );
        nafcorp_kb_schedule_run( 1 );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_web_remove_source' ) ) {
    /**
     * Remove a website: its files are deleted, then the source goes.
     *
     * @param int $id Source.
     * @return bool
     */
    function nafcorp_web_remove_source( $id ) {
        global $wpdb;
        if ( ! nafcorp_web_source( $id ) ) {
            return false;
        }
        $t = nafcorp_table( 'kb_items' );
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'remove', excluded = 0 WHERE source_id = %d AND file_id <> ''", $t, (int) $id ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source_id = %d AND file_id = ''", $t, (int) $id ) );
        nafcorp_web_source_update( $id, array( 'status' => 'removing' ) );
        nafcorp_kb_schedule_run( 1 );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_web_select' ) ) {
    /**
     * The owner's choice after review: chosen pages are learned, the others
     * are left out (and forgotten if they were learned before).
     *
     * @param int   $id     Source.
     * @param int[] $chosen Item IDs.
     * @return int Pages queued.
     */
    function nafcorp_web_select( $id, array $chosen ) {
        global $wpdb;
        $t      = nafcorp_table( 'kb_items' );
        $chosen = array_flip( array_map( 'absint', $chosen ) );
        $rows   = $wpdb->get_results( $wpdb->prepare( "SELECT id, status, file_id FROM %i WHERE source_id = %d AND status IN ('found','queued','synced','excluded','failed') LIMIT %d", $t, (int) $id, NAFCORP_WEB_MAX_PAGES * 2 ), ARRAY_A );
        $queued = 0;
        foreach ( $rows as $r ) {
            if ( isset( $chosen[ (int) $r['id'] ] ) ) {
                if ( 'synced' !== $r['status'] ) {
                    $wpdb->update( $t, array( 'status' => 'queued', 'excluded' => 0, 'updated_at' => nafcorp_now() ), array( 'id' => (int) $r['id'] ) );
                    $queued++;
                }
            } else {
                $wpdb->update( $t, array( 'status' => '' !== $r['file_id'] ? 'remove' : 'excluded', 'excluded' => 1, 'synced_at' => null, 'updated_at' => nafcorp_now() ), array( 'id' => (int) $r['id'] ) );
            }
        }
        nafcorp_web_source_update( $id, array( 'status' => 'ready' ) );
        nafcorp_kb_schedule_run( 1 );
        return $queued;
    }
}

/* ------------------------------------------------------------------ crawl steps */

if ( ! function_exists( 'nafcorp_web_store_page' ) ) {
    /**
     * Add a discovered address to a source (if new and allowed).
     *
     * @param array  $src   Source.
     * @param string $url   Address.
     * @param int    $depth Link depth.
     * @return bool Added.
     */
    function nafcorp_web_store_page( array $src, $url, $depth ) {
        global $wpdb;
        $t   = nafcorp_table( 'kb_items' );
        $url = nafcorp_web_normalize( $url );
        if ( '' === $url || ! nafcorp_web_same_site( $url, $src['url'] ) || nafcorp_web_skip_extension( $url ) ) {
            return false;
        }
        $key = md5( nafcorp_web_key( $url ) );
        if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source_id = %d AND url_key = %s LIMIT 1', $t, (int) $src['id'], $key ) ) ) {
            return false;
        }
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source_id = %d AND status NOT IN ('remove')", $t, (int) $src['id'] ) );
        if ( $count >= (int) $src['max_pages'] ) {
            return false;
        }
        $wpdb->insert(
            $t,
            array(
                'source_id'  => (int) $src['id'],
                'url'        => nafcorp_cut( $url, 500 ),
                'title'      => '',
                'status'     => 'pending',
                'url_key'    => $key,
                'depth'      => min( 255, (int) $depth ),
                'updated_at' => nafcorp_now(),
            )
        );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_web_discover' ) ) {
    /**
     * First step of a crawl: robots.txt and sitemaps; the start page first.
     *
     * @param array $src Source.
     */
    function nafcorp_web_discover( array $src ) {
        global $wpdb;
        $state  = $src['state'];
        $origin = preg_replace( '#^(https?://[^/]+).*$#i', '$1', $src['url'] );
        $robots = array( 'rules' => array(), 'sitemaps' => array() );
        $r      = nafcorp_web_fetch( $origin . '/robots.txt', 262144 );
        if ( ! is_wp_error( $r ) && 200 === $r['code'] ) {
            $robots = nafcorp_web_robots_parse( $r['body'] );
        }
        $state['robots'] = $robots['rules'];

        // A refresh re-reads every known page; new pages are added after them.
        $t = nafcorp_table( 'kb_items' );
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'pending' WHERE source_id = %d AND status IN ('found','skipped','failed')", $t, (int) $src['id'] ) );
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET error = 'recheck' WHERE source_id = %d AND status IN ('synced','excluded','queued')", $t, (int) $src['id'] ) );

        $is_map = (bool) preg_match( '#(sitemap[^/]*\.xml(\.gz)?|\.xml)$#i', (string) wp_parse_url( $src['url'], PHP_URL_PATH ) );
        $maps   = $is_map ? array( $src['url'] ) : array_merge( $robots['sitemaps'], array( $origin . '/sitemap.xml', $origin . '/sitemap_index.xml', $origin . '/wp-sitemap.xml' ) );
        if ( ! $is_map ) {
            nafcorp_web_store_page( $src, $src['url'], 0 );
        }
        $found = 0;
        $seen  = array();
        $read  = 0;
        $depth = 0;
        while ( $maps && $read < 10 && $depth < 3 ) {
            $next = array();
            foreach ( array_unique( $maps ) as $map ) {
                $map = nafcorp_web_normalize( $map );
                if ( '' === $map || isset( $seen[ $map ] ) || ! nafcorp_web_same_site( $map, $src['url'] ) || $read >= 10 ) {
                    continue;
                }
                $seen[ $map ] = true;
                $read++;
                $res = nafcorp_web_fetch( $map, 5242880 );
                if ( is_wp_error( $res ) || 200 !== $res['code'] ) {
                    continue;
                }
                $list = nafcorp_web_sitemap_urls( $res['body'] );
                $next = array_merge( $next, $list['maps'] );
                foreach ( $list['pages'] as $page ) {
                    if ( nafcorp_web_robots_allows( $robots['rules'], $page ) && nafcorp_web_store_page( $src, $page, 0 ) ) {
                        $found++;
                    }
                }
            }
            $maps = $next;
            $depth++;
            if ( $found > 0 && ! $is_map ) {
                break; // Sitemaps gave pages: enough.
            }
        }
        $state['phase']  = 'fetch';
        $state['follow'] = 0 === $found; // No sitemap pages: follow links.
        nafcorp_web_source_update( (int) $src['id'], array( 'state' => $state ) );
    }
}

if ( ! function_exists( 'nafcorp_web_fetch_page' ) ) {
    /**
     * Read one waiting page.
     *
     * @param array $src  Source.
     * @param array $item Item.
     */
    function nafcorp_web_fetch_page( array $src, array $item ) {
        global $wpdb;
        $t     = nafcorp_table( 'kb_items' );
        $id    = (int) $item['id'];
        $state = $src['state'];
        $known = in_array( $item['status'], array( 'synced', 'excluded', 'queued' ), true );
        $set   = function ( $fields ) use ( $wpdb, $t, $id ) {
            $fields['updated_at'] = nafcorp_now();
            $wpdb->update( $t, $fields, array( 'id' => $id ) );
        };
        $skip = function ( $why ) use ( $set, $known ) {
            // A learned page that fails this time keeps its old file.
            $set( $known ? array( 'error' => $why ) : array( 'status' => 'skipped', 'error' => $why, 'chars' => 0 ) );
        };

        if ( ! nafcorp_web_robots_allows( (array) ( $state['robots'] ?? array() ), $item['url'] ) ) {
            $skip( 'robots' );
            return;
        }
        $res = nafcorp_web_fetch( $item['url'] );
        if ( is_wp_error( $res ) || $res['code'] >= 500 ) {
            $known ? $set( array( 'error' => 'unreachable' ) ) : $set( array( 'status' => 'failed', 'error' => 'unreachable', 'chars' => 0 ) );
            return;
        }
        if ( $res['code'] >= 400 ) {
            $skip( 'not_found' );
            return;
        }
        if ( ! nafcorp_web_same_site( $res['url'], $src['url'] ) ) {
            $skip( 'other_site' );
            return;
        }
        if ( '' !== $res['type'] && ! preg_match( '#text/html|application/xhtml|text/plain#', $res['type'] ) ) {
            $skip( 'not_a_page' );
            return;
        }
        $page = false !== strpos( $res['type'], 'text/plain' )
            ? array( 'title' => '', 'text' => trim( mb_substr( $res['body'], 0, NAFCORP_KB_MAX_CHARS ) ), 'links' => array(), 'canonical' => '', 'noindex' => false )
            : nafcorp_web_page( $res['body'], $res['url'] );
        if ( $page['noindex'] ) {
            $skip( 'noindex' );
            return;
        }
        // Follow links (no sitemap), two levels from the start page.
        if ( ! empty( $state['follow'] ) && (int) $item['depth'] < 2 && 'pending' === $item['status'] ) {
            foreach ( $page['links'] as $link ) {
                if ( nafcorp_web_robots_allows( (array) ( $state['robots'] ?? array() ), $link ) ) {
                    nafcorp_web_store_page( $src, $link, (int) $item['depth'] + 1 );
                }
            }
        }
        // The canonical address of another page we have: keep one.
        if ( '' !== $page['canonical'] && nafcorp_web_key( $page['canonical'] ) !== nafcorp_web_key( $item['url'] ) && nafcorp_web_same_site( $page['canonical'], $src['url'] ) ) {
            $other = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source_id = %d AND url_key = %s AND id <> %d LIMIT 1', $t, (int) $src['id'], md5( nafcorp_web_key( $page['canonical'] ) ), $id ) );
            if ( $other ) {
                $skip( 'duplicate' );
                return;
            }
        }
        if ( mb_strlen( $page['text'] ) < NAFCORP_KB_MIN_CHARS ) {
            $skip( 'too_short' );
            return;
        }
        $hash = md5( $page['text'] );
        $dup  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source_id = %d AND body_hash = %s AND id <> %d AND status IN ('found','queued','synced') LIMIT 1", $t, (int) $src['id'], $hash, $id ) );
        if ( $dup ) {
            $skip( 'duplicate' );
            return;
        }
        $title  = '' !== $page['title'] ? $page['title'] : nafcorp_cut( (string) wp_parse_url( $item['url'], PHP_URL_PATH ), 200 );
        $fields = array( 'title' => $title, 'body' => $page['text'], 'body_hash' => $hash, 'error' => '' );
        if ( 'pending' === $item['status'] ) {
            $fields['status'] = 'found';
            $fields['chars']  = mb_strlen( $page['text'] );
        } elseif ( 'synced' === $item['status'] && $hash !== (string) $item['body_hash'] ) {
            $fields['status'] = 'queued'; // Changed: learn the new text.
            $fields['chars']  = mb_strlen( $page['text'] );
        }
        $set( $fields );
    }
}

if ( ! function_exists( 'nafcorp_web_finish' ) ) {
    /**
     * All pages read: first crawl waits for the owner's review; a refresh
     * learns new pages (the owner's earlier choices stay) and forgets pages
     * that are gone, unless too many failed (then nothing changes).
     *
     * @param array $src Source.
     */
    function nafcorp_web_finish( array $src ) {
        global $wpdb;
        $t     = nafcorp_table( 'kb_items' );
        $id    = (int) $src['id'];
        $state = $src['state'];
        $next  = array( 'daily' => DAY_IN_SECONDS, 'weekly' => WEEK_IN_SECONDS, 'monthly' => 30 * DAY_IN_SECONDS );
        $when  = isset( $next[ $src['refresh'] ] ) ? gmdate( 'Y-m-d H:i:s', time() + $next[ $src['refresh'] ] + wp_rand( 0, 3540 ) ) : null;
        $found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source_id = %d AND status IN ('found','queued','synced')", $t, $id ) );

        if ( ! empty( $state['first'] ) ) {
            nafcorp_web_source_update(
                $id,
                array(
                    'status'      => $found ? 'review' : 'failed',
                    'error'       => $found ? '' : __( 'No pages with enough text were found at this address.', 'plug-chatbot' ),
                    'last_run_at' => nafcorp_now(),
                    'next_run_at' => $when,
                    'state'       => array( 'phase' => 'done', 'robots' => $state['robots'] ?? array() ),
                )
            );
            return;
        }

        // Refresh. Too many failures or removals at once: change nothing.
        $gone   = "'not_found','robots','noindex','other_site','too_short','duplicate','not_a_page'";
        $failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source_id = %d AND status IN ('synced','queued') AND error = 'unreachable'", $t, $id ) );
        $remove = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source_id = %d AND status IN ('synced','queued') AND error IN ({$gone})", $t, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed list.
        $prev   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source_id = %d AND status IN ('synced','queued')", $t, $id ) );
        if ( ( $failed >= 2 && $failed * 2 > max( 1, $prev ) ) || ( $remove >= 2 && $remove * 2 > max( 1, $prev ) ) ) {
            // Too many failures: keep everything as it was.
            $wpdb->query( $wpdb->prepare( "UPDATE %i SET error = '' WHERE source_id = %d AND status IN ('synced','queued','excluded')", $t, $id ) );
            nafcorp_web_source_update( $id, array( 'status' => 'ready', 'error' => __( 'The last refresh could not read most pages, so nothing was changed.', 'plug-chatbot' ), 'last_run_at' => nafcorp_now(), 'next_run_at' => $when, 'state' => array( 'phase' => 'done', 'robots' => $state['robots'] ?? array() ) ) );
            return;
        }
        // Gone or blocked: forget them.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'remove', excluded = 0 WHERE source_id = %d AND status IN ('synced','queued') AND error IN ({$gone})", $t, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed list.
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source_id = %d AND status = 'excluded' AND error = 'not_found'", $t, $id ) );
        // New pages found by a refresh are learned (no rule left them out).
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'queued' WHERE source_id = %d AND status = 'found'", $t, $id ) );
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET error = '' WHERE source_id = %d AND status IN ('synced','queued','excluded')", $t, $id ) );
        nafcorp_web_source_update( $id, array( 'status' => 'ready', 'error' => '', 'last_run_at' => nafcorp_now(), 'next_run_at' => $when, 'state' => array( 'phase' => 'done', 'robots' => $state['robots'] ?? array() ) ) );
    }
}

if ( ! function_exists( 'nafcorp_web_crawl_step' ) ) {
    /**
     * Do a little crawl work for one source.
     *
     * @param array $src   Source.
     * @param float $until Stop after this time.
     */
    function nafcorp_web_crawl_step( array $src, $until ) {
        global $wpdb;
        if ( 'discover' === ( $src['state']['phase'] ?? '' ) ) {
            nafcorp_web_discover( $src );
            return;
        }
        $t = nafcorp_table( 'kb_items' );
        while ( microtime( true ) < $until ) {
            $item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE source_id = %d AND (status = 'pending' OR error = 'recheck') ORDER BY id ASC LIMIT 1", $t, (int) $src['id'] ), ARRAY_A );
            if ( ! $item ) {
                nafcorp_web_finish( nafcorp_web_source( (int) $src['id'] ) );
                return;
            }
            if ( 'recheck' === $item['error'] ) {
                $wpdb->update( $t, array( 'error' => 'checking' ), array( 'id' => (int) $item['id'] ) );
                $item['error'] = 'checking';
            }
            nafcorp_web_fetch_page( nafcorp_web_source( (int) $src['id'] ), $item );
            $wpdb->query( $wpdb->prepare( "UPDATE %i SET error = '' WHERE id = %d AND error = 'checking'", $t, (int) $item['id'] ) );
        }
    }
}

if ( ! function_exists( 'nafcorp_web_run' ) ) {
    /**
     * Crawl work for all websites, a few seconds at a time. Called from the
     * knowledge sync run.
     *
     * @param float $seconds Time budget.
     */
    function nafcorp_web_run( $seconds = 12 ) {
        global $wpdb;
        $until = microtime( true ) + $seconds;
        $ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s AND status = %s ORDER BY id ASC LIMIT 5', nafcorp_table( 'kb_sources' ), 'web', 'scanning' ) );
        foreach ( $ids as $id ) {
            if ( microtime( true ) >= $until ) {
                break;
            }
            $src = nafcorp_web_source( (int) $id );
            if ( $src ) {
                nafcorp_web_crawl_step( $src, $until );
            }
        }
        // Websites being removed: gone once their files are deleted.
        foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s AND status = %s LIMIT 20', nafcorp_table( 'kb_sources' ), 'web', 'removing' ) ) as $id ) {
            if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source_id = %d', nafcorp_table( 'kb_items' ), (int) $id ) ) ) {
                $wpdb->delete( nafcorp_table( 'kb_sources' ), array( 'id' => (int) $id ) );
            }
        }
    }
}

if ( ! function_exists( 'nafcorp_web_scanning_count' ) ) {
    function nafcorp_web_scanning_count() {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind = %s AND status IN ('scanning','removing')", nafcorp_table( 'kb_sources' ), 'web' ) );
    }
}

/* ------------------------------------------------------------------ text + refresh */

if ( ! function_exists( 'nafcorp_web_item_text' ) ) {
    /**
     * Text for a website page's knowledge file.
     *
     * @param string $text Text so far.
     * @param array  $item Item row.
     * @return string
     */
    function nafcorp_web_item_text( $text, $item ) {
        if ( '' !== $text || empty( $item['source_id'] ) || (int) $item['post_id'] ) {
            return $text;
        }
        global $wpdb;
        $body = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE id = %d', nafcorp_table( 'kb_items' ), (int) $item['id'] ) );
        if ( '' === (string) $item['url'] ) {
            return $body; // An answer written on the Improve answers page.
        }
        if ( mb_strlen( $body ) < NAFCORP_KB_MIN_CHARS ) {
            return '';
        }
        return 'Source: ' . $item['url'] . "\nTitle: " . $item['title'] . "\n\n" . $body;
    }
}
add_filter( 'nafcorp_kb_item_text', 'nafcorp_web_item_text', 10, 2 );

if ( ! function_exists( 'nafcorp_web_refresh_due' ) ) {
    /**
     * Daily: start refreshes that are due.
     */
    function nafcorp_web_refresh_due() {
        global $wpdb;
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE kind = %s AND status = 'ready' AND refresh <> 'off' AND next_run_at IS NOT NULL AND next_run_at <= %s LIMIT 10", nafcorp_table( 'kb_sources' ), 'web', nafcorp_now() ) );
        foreach ( $ids as $id ) {
            nafcorp_web_refresh_now( (int) $id, false );
        }
        // Reviews left for 7 days are given up.
        $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'failed', error = %s WHERE kind = 'web' AND status = 'review' AND last_run_at < %s", nafcorp_table( 'kb_sources' ), __( 'The pages found were not reviewed within 7 days. Use Refresh now to read the website again.', 'plug-chatbot' ), gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) );
    }
}
add_action( 'nafcorp_kb_refresh', 'nafcorp_web_refresh_due' );

if ( ! function_exists( 'nafcorp_web_schedule_daily' ) ) {
    function nafcorp_web_schedule_daily() {
        if ( ! wp_next_scheduled( 'nafcorp_kb_refresh' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nafcorp_kb_refresh' );
        }
    }
}
add_action( 'admin_init', 'nafcorp_web_schedule_daily' );
