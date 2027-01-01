<?php
/**
 * Chatbot rules set in the AI Builder: answer mode, tone, fallback, business
 * profile, skills, greetings by page, widget size, where the chat shows and
 * the lead score. Plain functions with no output, so they are easy to test.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ defaults and lists */

if ( ! function_exists( 'nafcorp_builder_defaults' ) ) {
    /**
     * Starting values for the AI Builder fields that 2.1.x did not have.
     *
     * @return array
     */
    function nafcorp_builder_defaults() {
        return array(
            'avatar_id'            => 0,
            'page_greetings'       => array(),
            'teaser_enabled'       => true,
            'teaser_text'          => '',
            'launcher_avatar'      => true,
            'widget_size'          => 'medium',
            'widget_width'         => 400,
            'widget_height'        => 680,
            'answer_mode'          => 'general',
            'tone'                 => 'friendly',
            'fallback_message'     => '',
            'business_profile'     => array(),
            'lead_score_enabled'   => true,
            'qualifying_questions' => array(),
            'skills'               => array(),
            'install_mode'         => 'all',
            'install_paths'        => array(),
            'memory_enabled'       => false,
            'conversation_memory'  => 'conversation',
            'memory_consent_mode'  => 'opt_in',
            'memory_disclosure'    => '',
            'memory_retention_days' => 90,
            'memory_fact_types'    => array( 'name', 'preferred_contact', 'enquiry_topic', 'lead_status' ),
            'store_enabled'        => false,
            'store_add_to_cart'    => true,
            'store_show_out_of_stock' => false,
            'store_offers'         => array(),
            'person_enabled'       => false,
            'person_offer_triggers' => array( 'no_answer', 'asked' ),
            'person_offer_topics'  => '',
            'continue_channels'    => array(),
            'chat_list_enabled'    => true,
            'person_message'       => '',
            'person_label'         => '',
            'tts_model'            => 'gpt-4o-mini-tts',
            'offline_messages_enabled' => true,
            'ticket_auto_summary'      => true,
            'action_ticket'            => false,
            'action_ticket_destination' => 'builtin',
            'action_lookup'            => false,
            'offline_text'         => '',
            'live_chat_mode'       => 'always',
            'live_chat_days'       => array( 'mon', 'tue', 'wed', 'thu', 'fri' ),
            'live_chat_start'      => '09:00',
            'live_chat_end'        => '18:00',
            'csat_enabled'         => true,
            'csat_question'        => '',
            'csat_on_end'          => true,
            'csat_on_team_close'   => true,
            'csat_on_channels'     => false,
            'csat_on_email'        => false,
            'reply_feedback'       => true,
            'follow_ups'           => true,
            'streaming'            => true,
            'theme_mode'           => 'dark',
            'appointments'         => array(),
        );
    }
}

if ( ! function_exists( 'nafcorp_setting' ) ) {
    /**
     * One AI Builder setting, with its default.
     */
    function nafcorp_setting( $settings, $key ) {
        $defaults = nafcorp_builder_defaults();
        if ( is_array( $settings ) && array_key_exists( $key, $settings ) ) {
            return $settings[ $key ];
        }
        return isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
    }
}

if ( ! function_exists( 'nafcorp_answer_modes' ) ) {
    function nafcorp_answer_modes() {
        return array(
            'strict'   => array( __( 'Strict', 'plug-chatbot' ), __( 'Only answers from your Knowledge Base and instructions. Otherwise replies with your fallback message.', 'plug-chatbot' ) ),
            'balanced' => array( __( 'Balanced', 'plug-chatbot' ), __( 'Uses your knowledge for anything about your business, and can help with general questions.', 'plug-chatbot' ) ),
            'general'  => array( __( 'General', 'plug-chatbot' ), __( 'Broad assistant that can answer general questions too.', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_tones' ) ) {
    function nafcorp_tones() {
        return array(
            'friendly'     => array( __( 'Friendly', 'plug-chatbot' ), __( 'Warm and natural, like a helpful person from your team.', 'plug-chatbot' ) ),
            'professional' => array( __( 'Professional', 'plug-chatbot' ), __( 'Polite and precise. No slang, jokes or emoji.', 'plug-chatbot' ) ),
            'casual'       => array( __( 'Casual', 'plug-chatbot' ), __( 'Relaxed and upbeat, short sentences, the odd emoji.', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_reply_lengths' ) ) {
    function nafcorp_reply_lengths() {
        return array(
            256  => __( 'Short', 'plug-chatbot' ),
            512  => __( 'Normal', 'plug-chatbot' ),
            1024 => __( 'Detailed', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_widget_sizes' ) ) {
    /**
     * Size presets: width and height in pixels, desktop only.
     */
    function nafcorp_widget_sizes() {
        return array(
            'small'  => array( __( 'Small', 'plug-chatbot' ), 340, 560 ),
            'medium' => array( __( 'Medium', 'plug-chatbot' ), 400, 680 ),
            'large'  => array( __( 'Large', 'plug-chatbot' ), 460, 760 ),
        );
    }
}

if ( ! function_exists( 'nafcorp_default_fallback' ) ) {
    function nafcorp_default_fallback() {
        return __( "I'm sorry, I don't have that information. Please contact us directly and we'll be happy to help.", 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_fallback_message' ) ) {
    function nafcorp_fallback_message( $settings ) {
        $text = trim( (string) nafcorp_setting( $settings, 'fallback_message' ) );
        return '' !== $text ? $text : nafcorp_default_fallback();
    }
}

/* ------------------------------------------------------------------ sanitizing */

if ( ! function_exists( 'nafcorp_clean_lines' ) ) {
    /**
     * Text with one item per line into a list: trimmed, cut to $len, no blanks
     * or repeats, at most $max items.
     */
    function nafcorp_clean_lines( $text, $max, $len ) {
        $out = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
            $line = trim( sanitize_text_field( $line ) );
            $line = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, $len ) : substr( $line, 0, $len );
            if ( '' !== $line && ! in_array( $line, $out, true ) ) {
                $out[] = $line;
            }
            if ( count( $out ) >= $max ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_cut' ) ) {
    function nafcorp_cut( $text, $len ) {
        $text = (string) $text;
        return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $len ) : substr( $text, 0, $len );
    }
}

if ( ! function_exists( 'nafcorp_request_fields' ) ) {
    /**
     * Read only the listed fields of a request array ($_GET or $_POST) and
     * sanitize each one as it is read. Fields that are missing, or that are
     * an array when one value is expected, are left out.
     *
     * Types: text, textarea, key, int, email, url, date (Y-m-d), flag ('1'
     * or ''), ids (array of positive whole numbers), keys (array of keys).
     *
     * @param array $source Request array, slashed as WordPress gives it.
     * @param array $schema Field name => type.
     * @return array Field name => clean value.
     */
    function nafcorp_request_fields( $source, $schema ) {
        $out = array();
        if ( ! is_array( $source ) ) {
            return $out;
        }
        foreach ( (array) $schema as $key => $type ) {
            if ( ! isset( $source[ $key ] ) ) {
                continue;
            }
            $raw = wp_unslash( $source[ $key ] );
            if ( 'ids' === $type || 'keys' === $type ) {
                if ( ! is_array( $raw ) ) {
                    continue;
                }
                $list = array();
                foreach ( $raw as $item ) {
                    if ( is_scalar( $item ) ) {
                        $list[] = 'ids' === $type ? absint( $item ) : sanitize_key( (string) $item );
                    }
                }
                $out[ $key ] = array_values( array_filter( $list ) );
                continue;
            }
            if ( ! is_scalar( $raw ) ) {
                continue;
            }
            $raw = (string) $raw;
            switch ( $type ) {
                case 'textarea':
                    $out[ $key ] = sanitize_textarea_field( $raw );
                    break;
                case 'key':
                    $out[ $key ] = sanitize_key( $raw );
                    break;
                case 'int':
                    $out[ $key ] = absint( $raw );
                    break;
                case 'email':
                    $out[ $key ] = sanitize_email( $raw );
                    break;
                case 'url':
                    $out[ $key ] = esc_url_raw( $raw );
                    break;
                case 'date':
                    $raw         = sanitize_text_field( $raw );
                    $out[ $key ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ? $raw : '';
                    break;
                case 'flag':
                    $out[ $key ] = '1' === $raw ? '1' : '';
                    break;
                default:
                    $out[ $key ] = sanitize_text_field( $raw );
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_request_return_args' ) ) {
    /**
     * The "return_<name>" fields a form sends to come back to the same list
     * (tab, search, page…), read by name and cleaned.
     *
     * @param array $source $_POST.
     * @param array $schema Name (without "return_") => type, as in nafcorp_request_fields().
     * @return array Name => clean value.
     */
    function nafcorp_request_return_args( $source, $schema ) {
        $prefixed = array();
        foreach ( (array) $schema as $key => $type ) {
            $prefixed[ 'return_' . $key ] = $type;
        }
        $out = array();
        foreach ( nafcorp_request_fields( $source, $prefixed ) as $key => $value ) {
            $out[ substr( $key, 7 ) ] = $value;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_get_fields' ) ) {
    /**
     * Read only the listed fields of $_GET, one key at a time, and clean
     * each one by type (see nafcorp_request_fields()). The whole $_GET is
     * never passed on. The caller checks the nonce where one is needed.
     *
     * @param array $schema Field name => type.
     * @return array Field name => clean value.
     */
    function nafcorp_get_fields( $schema ) {
        $out = array();
        foreach ( (array) $schema as $key => $type ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display filters; the caller checks nonces for actions.
            if ( isset( $_GET[ $key ] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- one listed key; unslashed and cleaned by type in nafcorp_request_fields().
                $out += nafcorp_request_fields( array( $key => $_GET[ $key ] ), array( $key => $type ) );
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_post_fields' ) ) {
    /**
     * Read only the listed fields of $_POST, one key at a time, and clean
     * each one by type (see nafcorp_request_fields()). The whole $_POST is
     * never passed on. The caller has already checked the nonce.
     *
     * @param array $schema Field name => type.
     * @return array Field name => clean value.
     */
    function nafcorp_post_fields( $schema ) {
        $out = array();
        foreach ( (array) $schema as $key => $type ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checks the nonce first.
            if ( isset( $_POST[ $key ] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- one listed key; unslashed and cleaned by type in nafcorp_request_fields().
                $out += nafcorp_request_fields( array( $key => $_POST[ $key ] ), array( $key => $type ) );
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_post_return_args' ) ) {
    /**
     * The "return_<name>" fields of $_POST, read one key at a time.
     *
     * @param array $schema Name (without "return_") => type.
     * @return array Name => clean value.
     */
    function nafcorp_post_return_args( $schema ) {
        $prefixed = array();
        foreach ( (array) $schema as $key => $type ) {
            $prefixed[ 'return_' . $key ] = $type;
        }
        $out = array();
        foreach ( nafcorp_post_fields( $prefixed ) as $key => $value ) {
            $out[ substr( $key, 7 ) ] = $value;
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_clean_path' ) ) {
    /**
     * A site path such as /pricing: always starts with "/", no query, no
     * trailing slash (except "/" itself), lower case. '' when not a path.
     */
    function nafcorp_clean_path( $path ) {
        $path = trim( (string) $path );
        if ( '' === $path ) {
            return '';
        }
        if ( preg_match( '#^https?://#i', $path ) ) {
            $path = (string) wp_parse_url( $path, PHP_URL_PATH );
        }
        $path = preg_replace( '/[?#].*$/', '', $path );
        $path = '/' . ltrim( $path, '/' );
        $path = '/' === $path ? '/' : rtrim( $path, '/' );
        $path = strtolower( preg_replace( '/[^A-Za-z0-9\/\-_.~%*]/', '', $path ) );
        return nafcorp_cut( $path, 200 );
    }
}

if ( ! function_exists( 'nafcorp_parse_page_greetings' ) ) {
    /**
     * "path | text" lines into a list of greetings. Max 10; path 200, text 120.
     *
     * @return array<int, array{path: string, text: string}>
     */
    function nafcorp_parse_page_greetings( $text ) {
        $out  = array();
        $seen = array();
        foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
            $parts = explode( '|', $line, 2 );
            if ( 2 !== count( $parts ) ) {
                continue;
            }
            $path  = nafcorp_clean_path( $parts[0] );
            $words = nafcorp_cut( trim( sanitize_text_field( $parts[1] ) ), 120 );
            if ( '' === $path || '' === $words || isset( $seen[ $path ] ) ) {
                continue;
            }
            $seen[ $path ] = true;
            $out[]         = array( 'path' => $path, 'text' => $words );
            if ( count( $out ) >= 10 ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_page_greetings_text' ) ) {
    function nafcorp_page_greetings_text( $greetings ) {
        $lines = array();
        foreach ( (array) $greetings as $g ) {
            if ( isset( $g['path'], $g['text'] ) ) {
                $lines[] = $g['path'] . ' | ' . $g['text'];
            }
        }
        return implode( "\n", $lines );
    }
}

if ( ! function_exists( 'nafcorp_path_matches' ) ) {
    /**
     * "/" matches the home page only. Other paths match the page and the
     * pages under it. A "*" at the end matches anything starting with it.
     */
    function nafcorp_path_matches( $rule, $path ) {
        $path = nafcorp_clean_path( $path );
        $rule = (string) $rule;
        if ( '' === $path || '' === $rule ) {
            return false;
        }
        if ( '/' === $rule ) {
            return '/' === $path;
        }
        if ( '*' === substr( $rule, -1 ) ) {
            return 0 === strpos( $path, rtrim( substr( $rule, 0, -1 ), '/' ) );
        }
        return $path === $rule || 0 === strpos( $path, $rule . '/' );
    }
}

if ( ! function_exists( 'nafcorp_default_teaser_text' ) ) {
    function nafcorp_default_teaser_text() {
        return __( 'How can I assist you?', 'plug-chatbot' );
    }
}

if ( ! function_exists( 'nafcorp_widget_teaser' ) ) {
    /**
     * The bubble next to the closed chat button on a page: the greeting for
     * the page, else the every-page bubble when it is on, else ''.
     *
     * @param array  $settings Settings.
     * @param string $path     Page path.
     * @return string
     */
    function nafcorp_widget_teaser( $settings, $path ) {
        $page = nafcorp_page_greeting_for_path( nafcorp_setting( $settings, 'page_greetings' ), $path );
        if ( '' !== $page ) {
            return $page;
        }
        if ( ! nafcorp_setting( $settings, 'teaser_enabled' ) ) {
            return '';
        }
        $text = trim( (string) nafcorp_setting( $settings, 'teaser_text' ) );
        return '' !== $text ? $text : nafcorp_default_teaser_text();
    }
}

if ( ! function_exists( 'nafcorp_page_greeting_for_path' ) ) {
    /**
     * The greeting for a page: the longest matching path wins.
     */
    function nafcorp_page_greeting_for_path( $greetings, $path ) {
        $best     = '';
        $best_len = -1;
        foreach ( (array) $greetings as $g ) {
            if ( ! isset( $g['path'], $g['text'] ) ) {
                continue;
            }
            if ( nafcorp_path_matches( $g['path'], $path ) && strlen( $g['path'] ) > $best_len ) {
                $best     = (string) $g['text'];
                $best_len = strlen( $g['path'] );
            }
        }
        return $best;
    }
}

if ( ! function_exists( 'nafcorp_widget_dimensions' ) ) {
    /**
     * Width and height of the open chat window on desktop.
     *
     * @return array{0: int, 1: int}
     */
    function nafcorp_widget_dimensions( $settings ) {
        $sizes = nafcorp_widget_sizes();
        $size  = (string) nafcorp_setting( $settings, 'widget_size' );
        if ( isset( $sizes[ $size ] ) ) {
            return array( $sizes[ $size ][1], $sizes[ $size ][2] );
        }
        $w = (int) nafcorp_setting( $settings, 'widget_width' );
        $h = (int) nafcorp_setting( $settings, 'widget_height' );
        return array( max( 320, min( 520, $w ) ), max( 480, min( 820, $h ) ) );
    }
}

if ( ! function_exists( 'nafcorp_current_site_path' ) ) {
    /**
     * The page being viewed, as a path inside this site ("/" = home), so a
     * site in a sub-folder still matches "/pricing".
     */
    function nafcorp_current_site_path() {
        if ( function_exists( 'nafcorp_webflow_page_path' ) ) {
            $embed_path = nafcorp_webflow_page_path();
            if ( '' !== $embed_path ) {
                return $embed_path;
            }
        }
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned by esc_url_raw and nafcorp_clean_path.
        $base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( '' !== $base && 0 === strpos( $uri, $base ) ) {
            $uri = substr( $uri, strlen( $base ) );
        }
        $path = nafcorp_clean_path( $uri );
        return '' !== $path ? $path : '/';
    }
}

if ( ! function_exists( 'nafcorp_install_allows_path' ) ) {
    /**
     * Whether the floating chat shows on this page (Install step).
     */
    function nafcorp_install_allows_path( $settings, $path ) {
        $mode  = (string) nafcorp_setting( $settings, 'install_mode' );
        $paths = (array) nafcorp_setting( $settings, 'install_paths' );
        if ( 'only' !== $mode && 'except' !== $mode ) {
            return true;
        }
        $hit = false;
        foreach ( $paths as $rule ) {
            if ( nafcorp_path_matches( $rule, $path ) ) {
                $hit = true;
                break;
            }
        }
        return 'only' === $mode ? $hit : ! $hit;
    }
}

/* ------------------------------------------------------------------ business profile */

if ( ! function_exists( 'nafcorp_week_days' ) ) {
    /**
     * Day keys, Monday first, with labels.
     */
    function nafcorp_week_days() {
        return array(
            'mon' => __( 'Monday', 'plug-chatbot' ),
            'tue' => __( 'Tuesday', 'plug-chatbot' ),
            'wed' => __( 'Wednesday', 'plug-chatbot' ),
            'thu' => __( 'Thursday', 'plug-chatbot' ),
            'fri' => __( 'Friday', 'plug-chatbot' ),
            'sat' => __( 'Saturday', 'plug-chatbot' ),
            'sun' => __( 'Sunday', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_clean_time' ) ) {
    /**
     * "9:00" or "09:00" into "09:00"; '' when not a time.
     */
    function nafcorp_clean_time( $time ) {
        if ( ! preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $time ), $m ) ) {
            return '';
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        if ( $h > 24 || $i > 59 || ( 24 === $h && $i > 0 ) ) {
            return '';
        }
        return sprintf( '%02d:%02d', $h, $i );
    }
}

if ( ! function_exists( 'nafcorp_business_profile_normalize' ) ) {
    /**
     * Clean a business profile from the form.
     *
     * Weekly hours: up to 3 open periods a day, each closing after it opens.
     * Special days: up to 50, a date plus closed or one open period.
     *
     * @param array $raw Raw values.
     * @return array
     */
    function nafcorp_business_profile_normalize( $raw ) {
        $raw = is_array( $raw ) ? $raw : array();
        $tz  = isset( $raw['timezone'] ) ? (string) $raw['timezone'] : '';
        if ( '' === $tz || ! in_array( $tz, timezone_identifiers_list(), true ) ) {
            $tz = wp_timezone_string();
            if ( ! in_array( $tz, timezone_identifiers_list(), true ) ) {
                $tz = 'UTC';
            }
        }

        $hours = array();
        foreach ( array_keys( nafcorp_week_days() ) as $day ) {
            $hours[ $day ] = array();
            $periods       = isset( $raw['hours'][ $day ] ) && is_array( $raw['hours'][ $day ] ) ? $raw['hours'][ $day ] : array();
            if ( ! empty( $raw['allday'][ $day ] ) ) {
                // Open 24 hours.
                $periods = array( array( 'open' => '00:00', 'close' => '24:00' ) );
            }
            foreach ( $periods as $period ) {
                if ( ! is_array( $period ) ) {
                    continue;
                }
                $open  = nafcorp_clean_time( $period['open'] ?? '' );
                $close = nafcorp_clean_time( $period['close'] ?? '' );
                if ( '' !== $open && '' !== $close && $close > $open ) {
                    $hours[ $day ][] = array( 'open' => $open, 'close' => $close );
                }
                if ( count( $hours[ $day ] ) >= 3 ) {
                    break;
                }
            }
        }

        $special = array();
        foreach ( (array) ( $raw['special'] ?? array() ) as $row ) {
            $date = isset( $row['date'] ) ? (string) $row['date'] : '';
            if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
                continue;
            }
            $open   = nafcorp_clean_time( $row['open'] ?? '' );
            $close  = nafcorp_clean_time( $row['close'] ?? '' );
            $closed = ! ( '' !== $open && '' !== $close && $close > $open );
            $special[ $date ] = array(
                'date'   => $date,
                'name'   => nafcorp_cut( sanitize_text_field( (string) ( $row['name'] ?? '' ) ), 60 ),
                'closed' => $closed,
                'open'   => $closed ? '' : $open,
                'close'  => $closed ? '' : $close,
            );
            if ( count( $special ) >= 50 ) {
                break;
            }
        }
        ksort( $special );

        $map = esc_url_raw( trim( (string) ( $raw['map_url'] ?? '' ) ), array( 'http', 'https' ) );

        return array(
            'enabled'  => ! empty( $raw['enabled'] ),
            'timezone' => $tz,
            'hours'    => $hours,
            'special'  => array_values( $special ),
            'address'  => nafcorp_cut( sanitize_textarea_field( (string) ( $raw['address'] ?? '' ) ), 300 ),
            'phone'    => nafcorp_cut( sanitize_text_field( (string) ( $raw['phone'] ?? '' ) ), 40 ),
            'map_url'  => nafcorp_cut( $map, 500 ),
        );
    }
}

if ( ! function_exists( 'nafcorp_hours_is_allday' ) ) {
    /**
     * Whether a day's periods mean open 24 hours.
     *
     * @param array $periods Periods of one day.
     * @return bool
     */
    function nafcorp_hours_is_allday( $periods ) {
        $periods = array_values( (array) $periods );
        return 1 === count( $periods ) && '00:00' === ( $periods[0]['open'] ?? '' ) && '24:00' === ( $periods[0]['close'] ?? '' );
    }
}

if ( ! function_exists( 'nafcorp_business_status' ) ) {
    /**
     * Whether the business is open at a time, and today's hours.
     *
     * @param array $profile Normalized profile.
     * @param int   $time    Unix time.
     * @return array{open: bool, today: array, note: string, local: DateTime}
     */
    function nafcorp_business_status( $profile, $time ) {
        try {
            $tz = new DateTimeZone( (string) ( $profile['timezone'] ?? 'UTC' ) );
        } catch ( Exception $e ) {
            $tz = new DateTimeZone( 'UTC' );
        }
        $local = new DateTime( '@' . (int) $time );
        $local->setTimezone( $tz );
        $date  = $local->format( 'Y-m-d' );
        $day   = strtolower( $local->format( 'D' ) );
        $now   = $local->format( 'H:i' );
        $today = isset( $profile['hours'][ $day ] ) ? (array) $profile['hours'][ $day ] : array();
        $note  = '';

        foreach ( (array) ( $profile['special'] ?? array() ) as $row ) {
            if ( $row['date'] === $date ) {
                $today = $row['closed'] ? array() : array( array( 'open' => $row['open'], 'close' => $row['close'] ) );
                $note  = (string) $row['name'];
                break;
            }
        }

        $open = false;
        foreach ( $today as $period ) {
            if ( $now >= $period['open'] && $now < $period['close'] ) {
                $open = true;
                break;
            }
        }

        return array( 'open' => $open, 'today' => $today, 'note' => $note, 'local' => $local );
    }
}

if ( ! function_exists( 'nafcorp_business_profile_prompt' ) ) {
    /**
     * Business facts for the AI: hours, today's special day, open or closed
     * right now (worked out here, the AI does not guess), address, phone.
     *
     * @param array    $profile Normalized profile.
     * @param int|null $time    Unix time, now by default.
     * @return string Empty when the profile is off.
     */
    function nafcorp_business_profile_prompt( $profile, $time = null ) {
        if ( ! is_array( $profile ) || empty( $profile['enabled'] ) ) {
            return '';
        }
        $status = nafcorp_business_status( $profile, null === $time ? time() : $time );
        $lines  = array( 'BUSINESS DETAILS (use these exact facts, never guess hours):' );
        $lines[] = '- Time zone: ' . $profile['timezone'] . '. Local time now: ' . $status['local']->format( 'l j F Y, H:i' ) . '.';
        $lines[] = '- Right now the business is ' . ( $status['open'] ? 'OPEN' : 'CLOSED' ) . '.';

        $week = array();
        foreach ( nafcorp_week_days() as $key => $label ) {
            $periods = (array) ( $profile['hours'][ $key ] ?? array() );
            $text    = $periods ? implode( ', ', array_map( static function ( $p ) {
                return $p['open'] . '-' . $p['close'];
            }, $periods ) ) : 'closed';
            if ( nafcorp_hours_is_allday( $periods ) ) {
                $text = 'open 24 hours';
            }
            $week[] = ucfirst( $key ) . ' ' . $text;
        }
        $lines[] = '- Opening hours: ' . implode( '; ', $week ) . '.';

        $upcoming = array();
        $today    = $status['local']->format( 'Y-m-d' );
        foreach ( (array) $profile['special'] as $row ) {
            if ( $row['date'] >= $today && count( $upcoming ) < 10 ) {
                $upcoming[] = $row['date'] . ( '' !== $row['name'] ? ' (' . $row['name'] . ')' : '' ) . ': ' . ( $row['closed'] ? 'closed' : $row['open'] . '-' . $row['close'] );
            }
        }
        if ( $upcoming ) {
            $lines[] = '- Special days: ' . implode( '; ', $upcoming ) . '.';
        }
        if ( '' !== $profile['address'] ) {
            $lines[] = '- Address: ' . preg_replace( '/\s+/', ' ', $profile['address'] ) . '.';
        }
        if ( '' !== $profile['phone'] ) {
            $lines[] = '- Phone: ' . $profile['phone'] . '.';
        }
        if ( '' !== $profile['map_url'] ) {
            $lines[] = '- Map: ' . $profile['map_url'];
        }
        return implode( "\n", $lines );
    }
}

if ( ! function_exists( 'nafcorp_business_office_hours' ) ) {
    /**
     * Dashboard "outside office hours" from the live business profile:
     * the days that have hours, from the earliest opening to the latest close.
     */
    function nafcorp_business_office_hours( $hours ) {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $profile  = (array) nafcorp_setting( $settings, 'business_profile' );
        if ( empty( $profile['enabled'] ) || empty( $profile['hours'] ) ) {
            return $hours;
        }
        $days  = array();
        $open  = 24;
        $close = 0;
        $i     = 1;
        foreach ( array_keys( nafcorp_week_days() ) as $key ) {
            foreach ( (array) ( $profile['hours'][ $key ] ?? array() ) as $p ) {
                $days[] = $i;
                $open   = min( $open, (int) substr( $p['open'], 0, 2 ) );
                $close  = max( $close, (int) ceil( ( (int) substr( $p['close'], 0, 2 ) * 60 + (int) substr( $p['close'], 3, 2 ) ) / 60 ) );
            }
            ++$i;
        }
        if ( ! $days ) {
            return $hours;
        }
        return array( 'days' => array_values( array_unique( $days ) ), 'open' => $open, 'close' => $close );
    }
}
add_filter( 'nafcorp_office_hours', 'nafcorp_business_office_hours' );

/* ------------------------------------------------------------------ skills */

if ( ! function_exists( 'nafcorp_skill_kinds' ) ) {
    /**
     * WHEN options: label, the words that trigger it, the default THEN.
     */
    function nafcorp_skill_kinds() {
        return array(
            'complaint'        => array(
                'label'  => __( 'A visitor complains or is upset', 'plug-chatbot' ),
                'words'  => array( 'complaint', 'complain', 'not happy', 'unhappy', 'disappointed', 'terrible', 'awful', 'broken', 'damaged', 'wrong item', 'never arrived', 'not arrived', 'refund', 'angry', 'frustrated', 'scam', 'worst' ),
                'action' => 'priority_ticket',
            ),
            'big_buyer'        => array(
                'label'  => __( 'A big or bulk order', 'plug-chatbot' ),
                'words'  => array( 'bulk', 'wholesale', 'corporate order', 'large order', 'for my team', 'for our office', 'in bulk', 'trade price', 'reseller', 'b2b' ),
                'action' => 'offer_person',
            ),
            'personal_shopper' => array(
                'label'  => __( 'Someone wants help choosing', 'plug-chatbot' ),
                'words'  => array( 'help me choose', 'help me pick', 'help me find', 'gift for', 'present for', 'what should i buy', 'what would you recommend', 'recommend something', 'not sure what to get', 'looking for ideas' ),
                'action' => 'ask_questions',
            ),
            'discount'         => array(
                'label'  => __( 'Someone asks for a discount', 'plug-chatbot' ),
                'words'  => array( 'discount', 'coupon', 'promo', 'voucher', 'cheaper', 'any deals', 'deal', 'sale code', 'offer code', 'special offer' ),
                'action' => 'share_offer',
            ),
            'custom'           => array(
                'label'  => __( 'A visitor uses words I choose', 'plug-chatbot' ),
                'words'  => array(),
                'action' => 'offer_person',
            ),
        );
    }
}

if ( ! function_exists( 'nafcorp_skill_person_ready' ) ) {
    /**
     * "Offer a person" works when Talk to a person is on (AI Builder, Actions)
     * and conversations are saved, so the team can see the chat.
     */
    function nafcorp_skill_person_ready( $settings = null ) {
        $settings = is_array( $settings ) ? $settings : get_option( 'nafcorp_ai_intake_settings', array() );
        return (bool) nafcorp_setting( $settings, 'person_enabled' ) && ( ! function_exists( 'nafcorp_saving_conversations' ) || nafcorp_saving_conversations() );
    }
}

if ( ! function_exists( 'nafcorp_skill_offers_person' ) ) {
    /**
     * Whether this message matched a rule that offers a person (and it can).
     */
    function nafcorp_skill_offers_person( $message, $settings ) {
        $rule = nafcorp_match_skill( $message, nafcorp_setting( $settings, 'skills' ) );
        return is_array( $rule ) && 'offer_person' === ( $rule['action'] ?? '' ) && nafcorp_skill_person_ready( $settings );
    }
}

if ( ! function_exists( 'nafcorp_skill_actions' ) ) {
    /**
     * THEN options. "ready" is false for actions WordPress cannot do yet;
     * those ask for the visitor's name and email instead.
     */
    function nafcorp_skill_actions() {
        return array(
            'priority_ticket' => array( 'label' => __( 'Say sorry and open an urgent ticket', 'plug-chatbot' ), 'ready' => function_exists( 'nafcorp_tickets_enabled' ) && nafcorp_tickets_enabled() ),
            'offer_person'    => array( 'label' => __( 'Offer to connect them with a person', 'plug-chatbot' ), 'ready' => nafcorp_skill_person_ready() ),
            'share_offer'     => array( 'label' => __( 'Share a store offer', 'plug-chatbot' ), 'ready' => function_exists( 'nafcorp_store_active' ) && nafcorp_store_active() ),
            'ask_questions'   => array( 'label' => __( 'Ask a few questions, then show products', 'plug-chatbot' ), 'ready' => function_exists( 'nafcorp_store_active' ) && nafcorp_store_active() ),
            'collect_details' => array( 'label' => __( 'Ask for their name and email', 'plug-chatbot' ), 'ready' => true ),
        );
    }
}

if ( ! function_exists( 'nafcorp_skill_words' ) ) {
    /**
     * Custom words: comma or line separated, 2-40 characters, max 15.
     */
    function nafcorp_skill_words( $value ) {
        $list = is_array( $value ) ? $value : preg_split( '/[\n,]/', (string) $value );
        $out  = array();
        foreach ( $list as $word ) {
            $word = strtolower( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $word ) ) ) );
            $word = nafcorp_cut( $word, 40 );
            if ( strlen( $word ) >= 2 && ! in_array( $word, $out, true ) ) {
                $out[] = $word;
            }
            if ( count( $out ) >= 15 ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_normalize_skills' ) ) {
    /**
     * Clean skill rules. One rule per ready-made kind, custom ones may repeat
     * but need words. Max 10.
     */
    function nafcorp_normalize_skills( $rules ) {
        $kinds   = nafcorp_skill_kinds();
        $actions = nafcorp_skill_actions();
        $seen    = array();
        $out     = array();
        foreach ( (array) $rules as $raw ) {
            if ( ! is_array( $raw ) ) {
                continue;
            }
            $kind = isset( $raw['kind'] ) ? (string) $raw['kind'] : '';
            if ( ! isset( $kinds[ $kind ] ) || ( 'custom' !== $kind && isset( $seen[ $kind ] ) ) ) {
                continue;
            }
            $words = 'custom' === $kind ? nafcorp_skill_words( $raw['words'] ?? '' ) : array();
            if ( 'custom' === $kind && ! $words ) {
                continue;
            }
            $seen[ $kind ] = true;
            $action        = isset( $raw['action'] ) && isset( $actions[ $raw['action'] ] ) ? (string) $raw['action'] : $kinds[ $kind ]['action'];
            $min           = isset( $raw['min_spend'] ) ? (int) round( (float) $raw['min_spend'] ) : 0;
            $out[]         = array(
                'kind'      => $kind,
                'enabled'   => ! empty( $raw['enabled'] ),
                'action'    => $action,
                'words'     => $words,
                'min_spend' => 'big_buyer' === $kind && $min > 0 ? min( 100000000, $min ) : 0,
            );
            if ( count( $out ) >= 10 ) {
                break;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_skill_largest_amount' ) ) {
    /**
     * The largest money amount in a message ("$1,200", "1200 dollars", "2k").
     */
    function nafcorp_skill_largest_amount( $text ) {
        $largest = 0;
        if ( preg_match_all( '/(?:[$€£]\s?)?(\d{1,3}(?:[,\s]\d{3})+|\d+(?:\.\d+)?)(\s?k\b)?/i', (string) $text, $m, PREG_SET_ORDER ) ) {
            foreach ( $m as $hit ) {
                $value = (float) preg_replace( '/[,\s]/', '', $hit[1] );
                if ( ! empty( $hit[2] ) ) {
                    $value *= 1000;
                }
                $largest = max( $largest, $value );
            }
        }
        return $largest;
    }
}

if ( ! function_exists( 'nafcorp_skill_has_phrase' ) ) {
    function nafcorp_skill_has_phrase( $text, $phrases ) {
        $padded = ' ' . $text . ' ';
        foreach ( (array) $phrases as $phrase ) {
            if ( false !== strpos( $padded, ' ' . $phrase . ' ' ) || ( false !== strpos( $phrase, ' ' ) && false !== strpos( $text, $phrase ) ) ) {
                return true;
            }
        }
        return false;
    }
}

if ( ! function_exists( 'nafcorp_match_skill' ) ) {
    /**
     * The first switched-on rule that matches the message, or null. Keyword
     * matching only, no extra AI call.
     */
    function nafcorp_match_skill( $message, $rules ) {
        $text = strtolower( (string) $message );
        $text = str_replace( array( '’', "'" ), '', $text );
        $text = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^\p{L}\p{N}$€£.,\s]+/u', ' ', $text ) ) );
        if ( '' === $text ) {
            return null;
        }
        $kinds = nafcorp_skill_kinds();
        foreach ( (array) $rules as $rule ) {
            if ( empty( $rule['enabled'] ) || ! isset( $kinds[ $rule['kind'] ] ) ) {
                continue;
            }
            if ( 'custom' === $rule['kind'] ) {
                if ( nafcorp_skill_has_phrase( $text, $rule['words'] ) ) {
                    return $rule;
                }
                continue;
            }
            if ( nafcorp_skill_has_phrase( $text, $kinds[ $rule['kind'] ]['words'] ) ) {
                return $rule;
            }
            if ( 'big_buyer' === $rule['kind'] && ! empty( $rule['min_spend'] ) && nafcorp_skill_largest_amount( $text ) >= $rule['min_spend'] ) {
                return $rule;
            }
        }
        return null;
    }
}

if ( ! function_exists( 'nafcorp_skill_instruction' ) ) {
    /**
     * The extra instruction for a matched rule, for this message only.
     */
    function nafcorp_skill_instruction( $rule, $settings = null ) {
        if ( ! is_array( $rule ) ) {
            return '';
        }
        $why = array(
            'complaint'        => 'The visitor has a complaint.',
            'big_buyer'        => 'This looks like a big or bulk order.',
            'personal_shopper' => 'The visitor wants help choosing.',
            'discount'         => 'The visitor is asking about a discount.',
            'custom'           => 'The visitor mentioned a topic the business asked you to watch for.',
        );
        $do = 'Ask for their name and email so the team can follow up, and say someone will be in touch.';
        if ( 'complaint' === $rule['kind'] ) {
            $do = 'Say sorry briefly and sincerely. ' . $do;
        } elseif ( 'personal_shopper' === $rule['kind'] ) {
            $do = 'Ask at most two short questions (who it is for, budget or style) and suggest options from your knowledge. ' . $do;
        } elseif ( 'discount' === $rule['kind'] ) {
            $do = 'Never invent a discount or code. ' . $do;
        }

        // Store actions, when the store is on.
        $store  = function_exists( 'nafcorp_store_settings' ) ? nafcorp_store_settings( $settings ) : array( 'ready' => false );
        $action = (string) ( $rule['action'] ?? '' );
        if ( 'offer_person' === $action && nafcorp_skill_person_ready( $settings ) ) {
            $do = ( 'complaint' === $rule['kind'] ? 'Say sorry briefly and sincerely. ' : '' )
                . 'Tell them a person from the team can help with this and that they can tap the "' . str_replace( '"', '', ( '' !== trim( (string) nafcorp_setting( $settings, 'person_label' ) ) ? trim( (string) nafcorp_setting( $settings, 'person_label' ) ) : 'Talk to a person' ) ) . '" button under the chat. Keep it short. Do not ask for their name or email first.';
        }
        if ( 'priority_ticket' === $action && function_exists( 'nafcorp_tickets_enabled' ) && nafcorp_tickets_enabled( $settings ) ) {
            $do = 'Say sorry briefly and sincerely. Tell them they can tap "Leave a message" under the chat to send the details to the team, and it will be marked urgent. Keep it short.';
        }
        if ( 'ask_questions' === $action && $store['ready'] ) {
            $do = 'Act as a personal shopper: ask at most two short questions (who it is for, budget or style), then call search_products.';
        } elseif ( 'share_offer' === $action && $store['ready'] && nafcorp_store_live_offers( $store ) ) {
            $do = 'If one of the store offers fits, call share_offer; never invent a discount.';
        }
        return 'SKILL FOR THIS MESSAGE: ' . ( $why[ $rule['kind'] ] ?? '' ) . ' ' . $do;
    }
}

/* ------------------------------------------------------------------ lead score */

if ( ! function_exists( 'nafcorp_lead_score' ) ) {
    /**
     * Lead score 0-100: email +15, phone +15, name +5, then topics the visitor
     * asked about: prices or bookings +10, products or a person +5 (topics
     * add at most 15). Budget, timeline and need come in a later update.
     *
     * @param array    $lead   name, email, phone.
     * @param string[] $topics Topic keys from nafcorp_dash_topic_of().
     * @return int
     */
    function nafcorp_lead_score( $lead, $topics ) {
        $score = 0;
        $score += ! empty( $lead['email'] ) ? 15 : 0;
        $score += ! empty( $lead['phone'] ) ? 15 : 0;
        $score += ! empty( $lead['name'] ) ? 5 : 0;
        $score += ! empty( $lead['budget'] ) ? 20 : 0;
        $score += ! empty( $lead['need'] ) ? 10 : 0;
        $buckets = function_exists( 'nafcorp_timeline_buckets' ) ? nafcorp_timeline_buckets() : array();
        $bucket  = (string) ( $lead['timeline_bucket'] ?? '' );
        $score  += isset( $buckets[ $bucket ] ) ? $buckets[ $bucket ] : 0;
        $points = array( 'prices' => 10, 'bookings' => 10, 'products' => 5, 'person' => 5 );
        $extra  = 0;
        foreach ( array_unique( (array) $topics ) as $topic ) {
            $extra += isset( $points[ $topic ] ) ? $points[ $topic ] : 0;
        }
        return max( 0, min( 100, $score + min( 15, $extra ) ) );
    }
}

if ( ! function_exists( 'nafcorp_lead_band' ) ) {
    /**
     * Hot, warm or cold from the score (app rule). $qualification is the
     * team's own mark: not qualified is always cold, qualified lifts a cold
     * lead to warm.
     */
    function nafcorp_lead_band( $score, $qualification = '' ) {
        if ( 'not_qualified' === $qualification ) {
            return 'cold';
        }
        $band = $score >= 70 ? 'hot' : ( $score >= 40 ? 'warm' : 'cold' );
        return ( 'qualified' === $qualification && 'cold' === $band ) ? 'warm' : $band;
    }
}

if ( ! function_exists( 'nafcorp_dash_topics' ) ) {
    /**
     * Topics a question is grouped into, checked in this order.
     *
     * @return array<string, array{label: string, words: string}>
     */
    function nafcorp_dash_topics() {
        return (array) apply_filters(
            'nafcorp_dashboard_topics',
            array(
                'person'   => array( 'label' => __( 'Asking for a person', 'plug-chatbot' ), 'words' => 'human|real person|a person|agent|someone|representative|talk to|speak to|speak with|call me|call back|live chat' ),
                'refunds'  => array( 'label' => __( 'Returns, refunds and cancellations', 'plug-chatbot' ), 'words' => 'refund|return|cancel|money back|exchange|warranty' ),
                'prices'   => array( 'label' => __( 'Prices and costs', 'plug-chatbot' ), 'words' => 'price|pricing|cost|how much|fee|cheap|expensive|plan|quote|discount|offer|\$' ),
                'bookings' => array( 'label' => __( 'Bookings and appointments', 'plug-chatbot' ), 'words' => 'book|booking|appointment|schedule|reserv|availab|meeting|slot' ),
                'orders'   => array( 'label' => __( 'Orders and accounts', 'plug-chatbot' ), 'words' => 'order|shipping|ship|deliver|track|account|login|log in|password|invoice|payment' ),
                'products' => array( 'label' => __( 'Products and services', 'plug-chatbot' ), 'words' => 'product|service|do you|can you|feature|sell|provide|build|make|support|work with' ),
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_dash_topic_of' ) ) {
    /**
     * The topic key for a question, or "other".
     */
    function nafcorp_dash_topic_of( $question ) {
        $question = strtolower( (string) $question );
        foreach ( nafcorp_dash_topics() as $key => $topic ) {
            if ( preg_match( '/(?:' . $topic['words'] . ')/u', $question ) ) {
                return $key;
            }
        }
        return 'other';
    }
}

if ( ! function_exists( 'nafcorp_update_lead_score' ) ) {
    /**
     * Work out a lead's score and topics from its conversation and save them.
     */
    function nafcorp_update_lead_score( $lead_id ) {
        global $wpdb;
        $lead_id = (int) $lead_id;
        if ( $lead_id <= 0 ) {
            return;
        }
        // Every place that saves or changes a lead calls this function, so
        // integrations (HubSpot) hear about the change here.
        do_action( 'nafcorp_lead_changed', $lead_id );
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        if ( ! nafcorp_setting( $settings, 'lead_score_enabled' ) ) {
            return;
        }
        $leads = nafcorp_table( 'leads' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT id, conversation_id, name, email, phone, budget, timeline_bucket, need FROM %i WHERE id = %d', $leads, $lead_id ), ARRAY_A );
        if ( ! $lead ) {
            return;
        }
        $topics = array();
        if ( (int) $lead['conversation_id'] > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $messages = $wpdb->get_col( $wpdb->prepare( 'SELECT body FROM %i WHERE conversation_id = %d AND sender = %s ORDER BY id ASC LIMIT 30', nafcorp_table( 'messages' ), (int) $lead['conversation_id'], 'visitor' ) );
            foreach ( (array) $messages as $text ) {
                $topic = nafcorp_dash_topic_of( $text );
                if ( 'other' !== $topic ) {
                    $topics[] = $topic;
                }
            }
        }
        $topics = array_values( array_unique( $topics ) );
        $wpdb->update(
            $leads,
            array(
                'score'  => nafcorp_lead_score( $lead, $topics ),
                'topics' => substr( implode( ',', $topics ), 0, 255 ),
            ),
            array( 'id' => $lead_id ),
            array( '%d', '%s' ),
            array( '%d' )
        );
    }
}

/* ------------------------------------------------------------------ the AI instructions */

if ( ! function_exists( 'nafcorp_is_small_talk' ) ) {
    /**
     * Greetings and thanks that Strict mode may answer without the knowledge base.
     */
    function nafcorp_is_small_talk( $message ) {
        $m = strtolower( trim( (string) $message ) );
        if ( '' === $m || strlen( $m ) > 40 ) {
            return false;
        }
        return (bool) preg_match( '/^(hi|hello|hey|hiya|yo|good (morning|afternoon|evening)|thanks|thank you|thx|cheers|ok|okay|bye|goodbye|see you|how are you|who are you|what are you)\b/', $m );
    }
}

if ( ! function_exists( 'nafcorp_tone_rules' ) ) {
    function nafcorp_tone_rules( $tone ) {
        $rules = array(
            'friendly'     => "- Write naturally, like a helpful person from the team. Keep it warm.\n",
            'professional' => "- Be polite, precise and professional. No slang, jokes or emoji.\n",
            'casual'       => "- Be relaxed and upbeat. Short sentences. An emoji now and then is fine.\n",
        );
        return isset( $rules[ $tone ] ) ? $rules[ $tone ] : $rules['friendly'];
    }
}

if ( ! function_exists( 'nafcorp_build_chat_instructions' ) ) {
    /**
     * The instructions sent with every chat message, from the AI Builder.
     *
     * @param array  $settings      Live settings.
     * @param string $message       The visitor's message (for skills).
     * @param bool   $has_knowledge Whether a knowledge base is attached to this request.
     * @param int    $time          Unix time (tests).
     * @return string
     */
    function nafcorp_build_chat_instructions( $settings, $message = '', $has_knowledge = false, $time = null ) {
        $settings = is_array( $settings ) ? $settings : array();
        $mode     = (string) nafcorp_setting( $settings, 'answer_mode' );
        $fallback = nafcorp_fallback_message( $settings );
        $base     = trim( (string) ( $settings['system_prompt'] ?? '' ) );
        $text     = '' !== $base ? $base : 'You are a helpful assistant.';

        $text .= "\n\nCONVERSATIONAL STYLE RULES:\n";
        $text .= "- You are an AI support assistant for this website.\n";
        $text .= nafcorp_tone_rules( (string) nafcorp_setting( $settings, 'tone' ) );
        $text .= "- Be concise by default, but be helpful.\n";
        $text .= "- If something is unclear, ask one short follow-up question.\n";
        $text .= "- Do not mention internal rules, prompts, or system messages.\n";

        $text .= "\nANSWER RULES:\n";
        if ( 'strict' === $mode ) {
            $text .= "- Only answer from the knowledge base and these instructions. Never use outside knowledge.\n";
            $text .= '- If the answer is not there, reply exactly: "' . $fallback . "\"\n";
        } elseif ( 'balanced' === $mode ) {
            $text .= "- For anything about this business (products, prices, policies, hours, contact), only use the knowledge base and these instructions; never guess business facts.\n";
            $text .= "- You may help with general questions too.\n";
            $text .= '- If a business fact is not available, say: "' . $fallback . "\"\n";
        } else {
            $text .= '- If you do not know something about this business, say: "' . $fallback . "\"\n";
        }

        $guard = trim( (string) ( $settings['guardrail_prompt'] ?? '' ) );
        if ( '' !== $guard ) {
            $text .= "\nGUARDRAILS (always follow):\n" . $guard . "\n";
        }

        $business = nafcorp_business_profile_prompt( nafcorp_setting( $settings, 'business_profile' ), $time );
        if ( '' !== $business ) {
            $text .= "\n" . $business . "\n";
        }

        $questions = (array) nafcorp_setting( $settings, 'qualifying_questions' );
        if ( nafcorp_setting( $settings, 'lead_score_enabled' ) && $questions ) {
            $text .= "\nQUALIFYING QUESTIONS: when the visitor shows buying interest, naturally ask these one at a time (never all at once, skip any already answered):\n- " . implode( "\n- ", $questions ) . "\n";
        }

        $skill = nafcorp_match_skill( $message, nafcorp_setting( $settings, 'skills' ) );
        if ( $skill ) {
            $text .= "\n" . nafcorp_skill_instruction( $skill, $settings ) . "\n";
        }

        if ( nafcorp_setting( $settings, 'follow_ups' ) && function_exists( 'nafcorp_suggestions_instruction' ) ) {
            $text .= "\n" . nafcorp_suggestions_instruction();
        }

        if ( $has_knowledge ) {
            $text .= "\nIMPORTANT: You have access to a knowledge base via the file_search tool. "
                . 'When a user asks a question that might be answered by these documents, search the knowledge base first. '
                . 'Base the answer on retrieved document content whenever possible.';
        }

        return $text;
    }
}

if ( ! function_exists( 'nafcorp_response_has_citation' ) ) {
    /**
     * Whether a Responses API result used the knowledge base: a file
     * citation on the text, or file_search results.
     */
    function nafcorp_response_has_citation( $result ) {
        foreach ( (array) ( $result['output'] ?? array() ) as $item ) {
            if ( isset( $item['type'] ) && 'message' === $item['type'] ) {
                foreach ( (array) ( $item['content'] ?? array() ) as $content ) {
                    foreach ( (array) ( $content['annotations'] ?? array() ) as $note ) {
                        if ( isset( $note['type'] ) && 'file_citation' === $note['type'] ) {
                            return true;
                        }
                    }
                }
            }
        }
        return false;
    }
}

if ( ! function_exists( 'nafcorp_strict_reply' ) ) {
    /**
     * Strict mode: when the knowledge base was searched but the reply does
     * not cite it, the reply becomes the fallback message. Small talk is
     * allowed through. With no knowledge base, the prompt rule is used.
     */
    function nafcorp_strict_reply( $settings, $message, $reply, $result, $has_knowledge ) {
        if ( 'strict' !== nafcorp_setting( $settings, 'answer_mode' ) || ! $has_knowledge || nafcorp_is_small_talk( $message ) ) {
            return $reply;
        }
        if ( nafcorp_response_has_citation( $result ) ) {
            return $reply;
        }
        return nafcorp_fallback_message( $settings );
    }
}
