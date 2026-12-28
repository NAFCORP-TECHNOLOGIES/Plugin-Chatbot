<?php
/**
 * Store: WooCommerce products, comparisons and offers in the chat.
 *
 * When the Store step is on and WooCommerce is active, the chatbot gets
 * three tools (function calls): search_products, compare_products and
 * share_offer. They run here, inside WordPress, on the site's own products.
 * The AI only sees names and prices; the visitor sees product cards.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_store_active' ) ) {
    /**
     * WooCommerce is active on this site.
     *
     * @return bool
     */
    function nafcorp_store_active() {
        return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
    }
}

if ( ! function_exists( 'nafcorp_store_settings' ) ) {
    /**
     * Store settings of a chatbot, cleaned.
     *
     * @param array|null $settings Settings (default: live chatbot).
     * @return array{enabled: bool, ready: bool, add_to_cart: bool, show_out_of_stock: bool, offers: array}
     */
    function nafcorp_store_settings( $settings = null ) {
        if ( ! is_array( $settings ) ) {
            $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        }
        $enabled = ! empty( $settings['store_enabled'] );
        return array(
            'enabled'           => $enabled,
            'ready'             => $enabled && nafcorp_store_active(),
            'add_to_cart'       => ! array_key_exists( 'store_add_to_cart', $settings ) || ! empty( $settings['store_add_to_cart'] ),
            'show_out_of_stock' => ! empty( $settings['store_show_out_of_stock'] ),
            'offers'            => nafcorp_store_normalize_offers( $settings['store_offers'] ?? array() ),
            'orders'            => ! empty( $settings['store_orders'] ) && nafcorp_store_active(),
            'stock_alerts'      => ! empty( $settings['store_stock_alerts'] ),
        );
    }
}

if ( ! function_exists( 'nafcorp_store_normalize_offers' ) ) {
    /**
     * Offers: at most 5, with the app's limits.
     *
     * @param mixed $offers Raw offers.
     * @return array<int, array{id: string, title: string, code: string, note: string, when: string, min_spend: float, keyword: string, ends_on: string, active: bool}>
     */
    function nafcorp_store_normalize_offers( $offers ) {
        $out = array();
        $ids = array();
        foreach ( is_array( $offers ) ? $offers : array() as $offer ) {
            if ( ! is_array( $offer ) ) {
                continue;
            }
            $title = nafcorp_cut( sanitize_text_field( (string) ( $offer['title'] ?? '' ) ), 80 );
            $code  = strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( (string) ( $offer['code'] ?? '' ) ) ) );
            if ( '' === $title || ! preg_match( '/^[A-Z0-9_-]{3,30}$/', $code ) ) {
                continue;
            }
            $when    = in_array( $offer['when'] ?? '', array( 'always', 'min_spend', 'keyword' ), true ) ? $offer['when'] : 'always';
            $keyword = 'keyword' === $when ? nafcorp_cut( strtolower( sanitize_text_field( (string) ( $offer['keyword'] ?? '' ) ) ), 40 ) : '';
            if ( 'keyword' === $when && '' === $keyword ) {
                $when = 'always';
            }
            $ends = (string) ( $offer['ends_on'] ?? '' );
            $id   = strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $code ) );
            $n    = 2;
            $base = $id;
            while ( in_array( $id, $ids, true ) ) {
                $id = $base . '-' . $n++;
            }
            $ids[] = $id;
            $out[] = array(
                'id'        => substr( $id, 0, 30 ),
                'title'     => $title,
                'code'      => $code,
                'note'      => nafcorp_cut( sanitize_text_field( (string) ( $offer['note'] ?? '' ) ), 140 ),
                'when'      => $when,
                'min_spend' => 'min_spend' === $when ? max( 0, round( (float) ( $offer['min_spend'] ?? 0 ), 2 ) ) : 0,
                'keyword'   => $keyword,
                'ends_on'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ends ) ? $ends : '',
                'active'    => ! array_key_exists( 'active', $offer ) || ! empty( $offer['active'] ),
            );
            if ( count( $out ) >= 5 ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_store_live_offers' ) ) {
    /**
     * Offers that are on and not past their last day (site time zone).
     *
     * @param array $store nafcorp_store_settings().
     * @return array
     */
    function nafcorp_store_live_offers( $store ) {
        $today = wp_date( 'Y-m-d' );
        return array_values(
            array_filter(
                $store['offers'],
                static function ( $offer ) use ( $today ) {
                    return $offer['active'] && ( '' === $offer['ends_on'] || $offer['ends_on'] >= $today );
                }
            )
        );
    }
}

/* ------------------------------------------------------------------ tools + prompt */

if ( ! function_exists( 'nafcorp_store_tools' ) ) {
    /**
     * Function tools for the Responses API.
     *
     * @param array $store nafcorp_store_settings().
     * @return array
     */
    function nafcorp_store_tools( $store ) {
        $orders = function_exists( 'nafcorp_orders_ready' ) && nafcorp_orders_ready( $store ) ? array( nafcorp_orders_tool() ) : array();
        if ( ! $store['ready'] ) {
            return $orders;
        }
        $tools = array(
            array(
                'type'        => 'function',
                'name'        => 'search_products',
                'description' => 'Search this online store for products to show the visitor. Call it whenever the visitor asks for a product, a kind of product, a gift idea or anything within a price range, and again when they change what they want. The products are shown to the visitor as cards.',
                'strict'      => true,
                'parameters'  => array(
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => array(
                        'query'     => array( 'type' => 'string', 'description' => 'What the visitor is looking for, in a few words.' ),
                        'min_price' => array( 'type' => array( 'number', 'null' ) ),
                        'max_price' => array( 'type' => array( 'number', 'null' ) ),
                    ),
                    'required'             => array( 'query', 'min_price', 'max_price' ),
                ),
            ),
            array(
                'type'        => 'function',
                'name'        => 'compare_products',
                'description' => 'Compare two products from the last product search side by side, by their numbers (1 to 6). Call it when the visitor asks which of two products is better, cheaper or different.',
                'strict'      => true,
                'parameters'  => array(
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => array(
                        'first'  => array( 'type' => 'integer' ),
                        'second' => array( 'type' => 'integer' ),
                    ),
                    'required'             => array( 'first', 'second' ),
                ),
            ),
        );
        if ( nafcorp_store_live_offers( $store ) ) {
            $tools[] = array(
                'type'        => 'function',
                'name'        => 'share_offer',
                'description' => 'Show one of the store offers to the visitor as a card with its code.',
                'strict'      => true,
                'parameters'  => array(
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'properties'           => array(
                        'offer_id' => array( 'type' => 'string' ),
                    ),
                    'required'             => array( 'offer_id' ),
                ),
            );
        }
        return array_merge( $tools, $orders );
    }
}

if ( ! function_exists( 'nafcorp_store_prompt' ) ) {
    /**
     * Lines for the chatbot's instructions when the store is on.
     *
     * @param array $store nafcorp_store_settings().
     * @return string
     */
    function nafcorp_store_prompt( $store ) {
        $orders = function_exists( 'nafcorp_orders_ready' ) && nafcorp_orders_ready( $store ) ? nafcorp_orders_prompt() : '';
        if ( ! $store['ready'] ) {
            return $orders;
        }
        $lines = array(
            'STORE: This website is an online store. When the visitor asks for a product, a kind of product, a gift idea or a price range, call search_products. Put the price range in min_price and max_price (for "between 200 and 500": 200 and 500; for "under 50": null and 50).',
            'The products you find are shown to the visitor as cards with prices, links and buttons. Write one or two short sentences that point to them by name; do not list prices, links or product details yourself, and never mention products the search did not return.',
            'When the visitor wants to compare two of the products shown, call compare_products with their numbers.',
        );
        $offers = nafcorp_store_live_offers( $store );
        if ( $offers ) {
            $lines[] = 'Store offers you may share by calling share_offer with the offer id (at most one per reply; never write a discount code yourself, the card shows it):';
            foreach ( $offers as $offer ) {
                $when = 'always';
                if ( 'min_spend' === $offer['when'] ) {
                    $when = 'only when the visitor plans to spend at least ' . $offer['min_spend'];
                } elseif ( 'keyword' === $offer['when'] ) {
                    $when = 'only when the visitor mentions "' . $offer['keyword'] . '"';
                }
                $lines[] = '- ' . $offer['id'] . ': "' . $offer['title'] . '", ' . $when . '.';
            }
        }
        if ( '' !== $orders ) {
            $lines[] = $orders;
        }
        return implode( "\n", $lines );
    }
}

/* ------------------------------------------------------------------ search */

if ( ! function_exists( 'nafcorp_store_search_words' ) ) {
    /**
     * Up to 4 search words: no numbers, filler or price words, simple plurals.
     *
     * @param string $query Query.
     * @return string[]
     */
    function nafcorp_store_search_words( $query ) {
        $stop  = array( 'a', 'an', 'the', 'and', 'or', 'for', 'with', 'of', 'in', 'on', 'to', 'my', 'me', 'i', 'im', 'some', 'any', 'show', 'find', 'need', 'want', 'looking', 'look', 'buy', 'get', 'please', 'something', 'thing', 'things', 'under', 'over', 'below', 'above', 'between', 'less', 'more', 'than', 'cheap', 'cheaper', 'cheapest', 'price', 'prices', 'budget', 'around', 'about', 'up', 'usd', 'eur', 'gbp', 'bdt', 'dollar', 'dollars', 'euro', 'euros', 'taka', 'do', 'you', 'have', 'sell', 'is', 'are', 'it', 'that', 'this', 'one', 'ones', 'good', 'best', 'new', 'nice' );
        $words = preg_split( '/[^\p{L}\p{N}]+/u', strtolower( (string) $query ), -1, PREG_SPLIT_NO_EMPTY );
        $out   = array();
        foreach ( $words as $word ) {
            if ( is_numeric( $word ) || mb_strlen( $word ) < 2 || in_array( $word, $stop, true ) ) {
                continue;
            }
            if ( preg_match( '/(ch|sh|ss|x)es$/', $word ) ) {
                $word = substr( $word, 0, -2 );
            } elseif ( preg_match( '/[^aeiou]ies$/', $word ) ) {
                $word = substr( $word, 0, -3 ) . 'y';
            } elseif ( preg_match( '/[^s]s$/', $word ) && mb_strlen( $word ) > 3 ) {
                $word = substr( $word, 0, -1 );
            }
            if ( ! in_array( $word, $out, true ) ) {
                $out[] = $word;
            }
            if ( count( $out ) >= 4 ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_store_query_ids' ) ) {
    /**
     * Product ids for search words and a price range.
     *
     * @param string[]   $words Words (all must match).
     * @param float|null $min   Min price.
     * @param float|null $max   Max price.
     * @param bool       $show_out_of_stock Include products not in stock.
     * @return int[]
     */
    function nafcorp_store_query_ids( $words, $min, $max, $show_out_of_stock ) {
        $hidden = array( 'exclude-from-search' );
        if ( ! $show_out_of_stock ) {
            $hidden[] = 'outofstock';
        }
        $args = array(
            'post_type'           => 'product',
            'post_status'         => 'publish',
            'posts_per_page'      => 6,
            'fields'              => 'ids',
            'no_found_rows'       => true,
            'ignore_sticky_posts' => true,
            's'                   => implode( ' ', $words ),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- product visibility, as WooCommerce itself does.
            'tax_query'           => array(
                array(
                    'taxonomy' => 'product_visibility',
                    'field'    => 'name',
                    'terms'    => $hidden,
                    'operator' => 'NOT IN',
                ),
            ),
        );
        $price = array();
        if ( null !== $min ) {
            $price[] = array( 'key' => '_price', 'value' => (float) $min, 'compare' => '>=', 'type' => 'DECIMAL(12,2)' );
        }
        if ( null !== $max ) {
            $price[] = array( 'key' => '_price', 'value' => (float) $max, 'compare' => '<=', 'type' => 'DECIMAL(12,2)' );
        }
        if ( $price ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- price range filter, limited to 6 results.
            $args['meta_query'] = $price;
        }
        $query = new WP_Query( $args );
        return array_map( 'intval', (array) $query->posts );
    }
}

if ( ! function_exists( 'nafcorp_store_card' ) ) {
    /**
     * A product card for the widget, or null.
     *
     * @param WC_Product $product     Product.
     * @param array      $store       Store settings.
     * @return array|null
     */
    function nafcorp_store_card( $product, $store ) {
        if ( ! $product || ! $product->is_visible() ) {
            return null;
        }
        $price = (float) wc_get_price_to_display( $product );
        $title = nafcorp_cut( wp_strip_all_tags( $product->get_name() ), 120 );
        $url   = (string) get_permalink( $product->get_id() );
        if ( '' === $title || '' === $url || $price <= 0 ) {
            return null;
        }
        $regular = (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) );
        $image   = '';
        $image_id = $product->get_image_id();
        if ( $image_id ) {
            $src   = wp_get_attachment_image_src( $image_id, 'woocommerce_thumbnail' );
            $image = $src ? (string) $src[0] : '';
        }
        $in_stock = $product->is_in_stock();
        $cart     = '';
        if ( $store['add_to_cart'] && $in_stock && $product->is_type( 'simple' ) && $product->is_purchasable() ) {
            $cart = add_query_arg( 'add-to-cart', $product->get_id(), $url );
        }
        $summary = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $product->get_short_description() ) ) );
        return array(
            'id'          => $product->get_id(),
            'title'       => $title,
            'url'         => esc_url_raw( $url ),
            'image'       => esc_url_raw( $image ),
            'price'       => (int) round( $price * 100 ),
            'compareAt'   => $product->is_on_sale() && $regular > $price ? (int) round( $regular * 100 ) : 0,
            'currency'    => get_woocommerce_currency(),
            'inStock'     => $in_stock,
            'addToCartUrl' => esc_url_raw( $cart ),
            'notifyMe'    => ! $in_stock && ! empty( $store['stock_alerts'] ) && nafcorp_store_active(),
            'summary'     => nafcorp_cut( $summary, 160 ),
        );
    }
}

if ( ! function_exists( 'nafcorp_store_money' ) ) {
    function nafcorp_store_money( $cents, $currency ) {
        return number_format( $cents / 100, 2, '.', '' ) . ' ' . $currency;
    }
}

if ( ! function_exists( 'nafcorp_store_search' ) ) {
    /**
     * Search products. Returns the cards and what the AI is told.
     *
     * @param array $args  query, min_price, max_price.
     * @param array $store Store settings.
     * @return array{cards: array, model: array}
     */
    function nafcorp_store_search( $args, $store ) {
        $query = nafcorp_cut( sanitize_text_field( (string) ( $args['query'] ?? '' ) ), 120 );
        $min   = isset( $args['min_price'] ) && is_numeric( $args['min_price'] ) ? max( 0, (float) $args['min_price'] ) : null;
        $max   = isset( $args['max_price'] ) && is_numeric( $args['max_price'] ) ? max( 0, (float) $args['max_price'] ) : null;
        if ( null !== $min && null !== $max && $min > $max ) {
            list( $min, $max ) = array( $max, $min );
        }
        $words = nafcorp_store_search_words( $query );
        $ids   = nafcorp_store_query_ids( $words, $min, $max, $store['show_out_of_stock'] );
        // Nothing with every word: try the longest word alone.
        if ( ! $ids && count( $words ) > 1 ) {
            $longest = $words;
            usort(
                $longest,
                static function ( $a, $b ) {
                    return mb_strlen( $b ) - mb_strlen( $a );
                }
            );
            $ids = nafcorp_store_query_ids( array( $longest[0] ), $min, $max, $store['show_out_of_stock'] );
        }

        $cards = array();
        foreach ( $ids as $id ) {
            $card = nafcorp_store_card( wc_get_product( $id ), $store );
            if ( $card ) {
                $cards[] = $card;
            }
        }

        $products = array();
        foreach ( $cards as $i => $card ) {
            $row = array(
                'n'     => $i + 1,
                'name'  => $card['title'],
                'price' => nafcorp_store_money( $card['price'], $card['currency'] ),
            );
            if ( $card['compareAt'] ) {
                $row['was'] = nafcorp_store_money( $card['compareAt'], $card['currency'] );
            }
            if ( ! $card['inStock'] ) {
                $row['in_stock'] = false;
            }
            $products[] = $row;
        }

        return array(
            'cards' => $cards,
            'model' => array(
                'found'    => count( $cards ),
                'searched' => implode( ' ', $words ),
                'note'     => $cards
                    ? 'These products are shown to the visitor as cards with prices and links. Mention only these products, by name.'
                    : 'No products matched. Say so briefly and ask what else they would like, or suggest a broader search.',
                'products' => $products,
            ),
        );
    }
}

/* ------------------------------------------------------------------ running tools */

if ( ! function_exists( 'nafcorp_store_tool_allowed' ) ) {
    /**
     * Per-visitor hourly limits for each tool.
     *
     * @param string $name Tool.
     * @return bool
     */
    function nafcorp_store_tool_allowed( $name ) {
        $limits = array(
            'search_products'  => 60,
            'compare_products' => 30,
            'share_offer'      => 20,
            'order_status'     => 20,
        );
        if ( ! isset( $limits[ $name ] ) ) {
            return false;
        }
        return nafcorp_rate_counters_allow( array( array( 'store|' . $name . '|' . nafcorp_get_client_state_id(), $limits[ $name ] ) ), HOUR_IN_SECONDS );
    }
}

if ( ! function_exists( 'nafcorp_store_recent_visitor_text' ) ) {
    /**
     * The visitor's newest message and up to 5 before it (lowercase).
     *
     * @param string $message Newest message.
     * @return string
     */
    function nafcorp_store_recent_visitor_text( $message ) {
        $texts = array( (string) $message );
        $history = function_exists( 'nafcorp_get_session_chat_history' ) ? (array) nafcorp_get_session_chat_history() : array();
        $count   = 0;
        for ( $i = count( $history ) - 1; $i >= 0 && $count < 6; $i-- ) {
            if ( 'user' === ( $history[ $i ]['role'] ?? '' ) ) {
                $texts[] = (string) $history[ $i ]['content'];
                $count++;
            }
        }
        return strtolower( mb_substr( implode( ' ', $texts ), 0, 4000 ) );
    }
}

if ( ! function_exists( 'nafcorp_store_run_tool' ) ) {
    /**
     * Run one tool call. Cards for the widget are collected in $extras.
     *
     * @param string $name    Tool name.
     * @param array  $args    Arguments.
     * @param array  $store   Store settings.
     * @param string $message The visitor's message.
     * @param array  $extras  products / compare / offer for the reply (by reference).
     * @return array What the AI is told.
     */
    function nafcorp_store_run_tool( $name, $args, $store, $message, &$extras ) {
        // Appointment tools share the same loop.
        if ( function_exists( 'nafcorp_appt_is_tool' ) && nafcorp_appt_is_tool( $name ) ) {
            return nafcorp_appt_run_tool( $name, $args, nafcorp_appt_chat_context(), $extras );
        }
        if ( function_exists( 'nafcorp_actions_is_tool' ) && nafcorp_actions_is_tool( $name ) ) {
            return nafcorp_actions_run_tool( $name, $args, nafcorp_actions_ctx(), $extras );
        }
        if ( 'order_status' === $name ) {
            if ( ! nafcorp_store_tool_allowed( $name ) ) {
                return array( 'error' => 'Too many requests right now. Ask the visitor to try again later.' );
            }
            return nafcorp_orders_run_tool( $args, $store, $extras );
        }
        if ( ! $store['ready'] ) {
            return array( 'error' => 'The store is not available.' );
        }
        if ( ! nafcorp_store_tool_allowed( $name ) ) {
            return array( 'error' => 'Too many requests right now. Answer without this tool.' );
        }
        $args = is_array( $args ) ? $args : array();

        if ( 'search_products' === $name ) {
            $found              = nafcorp_store_search( $args, $store );
            $extras['products'] = $found['cards'];
            nafcorp_state_set( 'nafcorp_store_last_ids', wp_list_pluck( $found['cards'], 'id' ) );
            return $found['model'];
        }

        if ( 'compare_products' === $name ) {
            $ids    = array_values( (array) nafcorp_state_get( 'nafcorp_store_last_ids', array() ) );
            $first  = (int) ( $args['first'] ?? 0 );
            $second = (int) ( $args['second'] ?? 0 );
            if ( $first < 1 || $second < 1 || $first === $second || ! isset( $ids[ $first - 1 ], $ids[ $second - 1 ] ) ) {
                return array( 'error' => 'Those product numbers are not in the last search. Search again first.' );
            }
            $cards = array();
            foreach ( array( $ids[ $first - 1 ], $ids[ $second - 1 ] ) as $id ) {
                $card = nafcorp_store_card( wc_get_product( (int) $id ), $store );
                if ( ! $card ) {
                    return array( 'error' => 'One of the products is no longer available.' );
                }
                $cards[] = $card;
            }
            $extras['compare'] = array( 'items' => $cards );
            $rows              = array();
            foreach ( $cards as $card ) {
                $rows[] = array(
                    'name'     => $card['title'],
                    'price'    => nafcorp_store_money( $card['price'], $card['currency'] ),
                    'on_sale'  => $card['compareAt'] > 0,
                    'in_stock' => $card['inStock'],
                    'summary'  => $card['summary'],
                );
            }
            return array(
                'note'     => 'The two products are shown side by side. Point out the main difference in one or two sentences.',
                'products' => $rows,
            );
        }

        if ( 'share_offer' === $name ) {
            $id = sanitize_key( (string) ( $args['offer_id'] ?? '' ) );
            foreach ( nafcorp_store_live_offers( $store ) as $offer ) {
                if ( $offer['id'] !== $id ) {
                    continue;
                }
                if ( 'keyword' === $offer['when'] && false === strpos( nafcorp_store_recent_visitor_text( $message ), $offer['keyword'] ) ) {
                    return array( 'error' => 'This offer is only for visitors who mention "' . $offer['keyword'] . '".' );
                }
                $extras['offer'] = array(
                    'id'     => $offer['id'],
                    'title'  => $offer['title'],
                    'code'   => $offer['code'],
                    'note'   => $offer['note'],
                    'endsOn' => $offer['ends_on'],
                );
                return array(
                    'shared' => true,
                    'note'   => 'The offer card with the code is shown to the visitor. Mention it in one short sentence without writing the code.',
                );
            }
            return array( 'error' => 'No such offer.' );
        }

        return array( 'error' => 'Unknown tool.' );
    }
}

if ( ! function_exists( 'nafcorp_store_function_calls' ) ) {
    /**
     * Function calls in a Responses API result.
     *
     * @param array $result Decoded result.
     * @return array<int, array{name: string, call_id: string, arguments: array}>
     */
    function nafcorp_store_function_calls( $result ) {
        $calls = array();
        foreach ( (array) ( $result['output'] ?? array() ) as $item ) {
            if ( 'function_call' !== ( $item['type'] ?? '' ) || empty( $item['call_id'] ) ) {
                continue;
            }
            $args    = json_decode( (string) ( $item['arguments'] ?? '' ), true );
            $calls[] = array(
                'name'      => (string) ( $item['name'] ?? '' ),
                'call_id'   => (string) $item['call_id'],
                'arguments' => is_array( $args ) ? $args : array(),
            );
            if ( count( $calls ) >= 4 ) {
                break;
            }
        }
        return $calls;
    }
}

if ( ! function_exists( 'nafcorp_store_follow_up' ) ) {
    /**
     * Run the tool calls of a result and ask the AI to finish its reply,
     * at most twice. Returns the final result.
     *
     * @param array  $result   First result.
     * @param array  $payload  The first request (model, instructions, tools...).
     * @param string $provider openai | xai.
     * @param string $api_key  Key.
     * @param array  $store    Store settings.
     * @param string $message  The visitor's message.
     * @param array  $extras   Cards for the reply (by reference).
     * @return array
     */
    function nafcorp_store_follow_up( $result, $payload, $provider, $api_key, $store, $message, &$extras ) {
        for ( $round = 0; $round < 2; $round++ ) {
            $calls = nafcorp_store_function_calls( $result );
            if ( ! $calls || empty( $result['id'] ) ) {
                break;
            }
            $outputs = array();
            foreach ( $calls as $call ) {
                $outputs[] = array(
                    'type'    => 'function_call_output',
                    'call_id' => $call['call_id'],
                    'output'  => wp_json_encode( nafcorp_store_run_tool( $call['name'], $call['arguments'], $store, $message, $extras ) ),
                );
            }
            $next                         = $payload;
            $next['input']                = $outputs;
            $next['previous_response_id'] = (string) $result['id'];
            unset( $next['tool_choice'] );
            if ( $round > 0 ) {
                $next['tool_choice'] = 'none';
            }
            $response = nafcorp_ai_responses_request( $provider, $next, $api_key );
            if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 300 ) {
                break;
            }
            $decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
            if ( ! is_array( $decoded ) || empty( $decoded['id'] ) ) {
                break;
            }
            $result = $decoded;
        }
        return $result;
    }
}

/* ------------------------------------------------------------------ admin: try a search */

if ( ! function_exists( 'nafcorp_store_ajax_try' ) ) {
    /**
     * AI Builder: try a product search without the AI.
     */
    function nafcorp_store_ajax_try() {
        check_ajax_referer( 'nafcorp_store_try', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'error' => __( 'Not allowed.', 'plug-chatbot' ) ), 403 );
        }
        if ( ! nafcorp_store_active() ) {
            wp_send_json_error( array( 'error' => __( 'WooCommerce is not active.', 'plug-chatbot' ) ) );
        }
        $store          = nafcorp_store_settings();
        $store['ready'] = true;
        $query          = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
        $found          = nafcorp_store_search( array( 'query' => $query ), $store );
        wp_send_json_success( array( 'products' => $found['cards'] ) );
    }
}
add_action( 'wp_ajax_nafcorp_store_try', 'nafcorp_store_ajax_try' );
