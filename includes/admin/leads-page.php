<?php
/**
 * Leads page: tabs (All, Hot, New, Qualified, Not qualified), filters,
 * sorting, bulk actions, add a lead by hand, CSV export and a details
 * panel with the chat and remembered facts. Same rules as the
 * PluginChatBot app Leads page.
 *
 * @package Plug_ChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_app_lead_statuses' ) ) {
    function nafcorp_app_lead_statuses() {
        return array(
            'new'           => __( 'New', 'plug-chatbot' ),
            'qualified'     => __( 'Qualified', 'plug-chatbot' ),
            'not_qualified' => __( 'Not qualified', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_leads_came_from' ) ) {
    /**
     * Where a lead came from.
     *
     * @return array<string, string>
     */
    function nafcorp_leads_came_from() {
        return array(
            'website' => __( 'Website chatbot', 'plug-chatbot' ),
            'manual'  => __( 'Added by hand', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_leads_channel_map' ) ) {
    /**
     * The channel of each lead's chat: conversation id => channel. One
     * query per 500 leads.
     *
     * @param array[] $leads Rows with conversation_id.
     * @return array<int, string>
     */
    function nafcorp_leads_channel_map( $leads ) {
        global $wpdb;
        $ids = array_values( array_unique( array_filter( array_map( 'absint', wp_list_pluck( (array) $leads, 'conversation_id' ) ) ) ) );
        $map = array();
        foreach ( array_chunk( $ids, 500 ) as $chunk ) {
            $marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, channel FROM %i WHERE id IN ({$marks})", array_merge( array( nafcorp_table( 'conversations' ) ), $chunk ) ), ARRAY_A );
            foreach ( $rows as $row ) {
                $map[ (int) $row['id'] ] = '' === (string) $row['channel'] ? 'website' : (string) $row['channel'];
            }
        }
        return $map;
    }
}

if ( ! function_exists( 'nafcorp_leads_completeness' ) ) {
    /**
     * How complete a lead is, like the app: name, email, phone and
     * region (country or city), 0 to 4.
     *
     * @param array $lead Lead row.
     * @return int
     */
    function nafcorp_leads_completeness( $lead ) {
        $region = '' !== (string) ( $lead['country'] ?? '' ) || '' !== (string) ( $lead['city'] ?? '' );
        return count( array_filter( array( '' !== (string) ( $lead['name'] ?? '' ), '' !== (string) ( $lead['email'] ?? '' ), '' !== (string) ( $lead['phone'] ?? '' ), $region ) ) );
    }
}

if ( ! function_exists( 'nafcorp_leads_company' ) ) {
    /**
     * The company of a lead, from the part of the email after the @.
     *
     * @param string $email Email.
     * @return string
     */
    function nafcorp_leads_company( $email ) {
        $at = strrpos( (string) $email, '@' );
        return false === $at ? '' : strtolower( substr( (string) $email, $at + 1 ) );
    }
}

if ( ! function_exists( 'nafcorp_leads_bot_map' ) ) {
    /**
     * Conversation id => chatbot name, for the leads given (leads added by
     * hand have no chatbot).
     *
     * @param array $leads Lead rows with conversation_id.
     * @return array<int, string>
     */
    function nafcorp_leads_bot_map( $leads ) {
        global $wpdb;
        $ids   = array_values( array_unique( array_filter( array_map( 'absint', wp_list_pluck( (array) $leads, 'conversation_id' ) ) ) ) );
        $names = function_exists( 'nafcorp_an_bot_names' ) ? nafcorp_an_bot_names() : array();
        $map   = array();
        foreach ( array_chunk( $ids, 500 ) as $chunk ) {
            $marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, template_id FROM %i WHERE id IN ({$marks})", array_merge( array( nafcorp_table( 'conversations' ) ), $chunk ) ), ARRAY_A );
            foreach ( $rows as $row ) {
                $template = (string) $row['template_id'];
                $map[ (int) $row['id'] ] = '' === $template ? '' : ( $names[ $template ] ?? __( 'Removed chatbot', 'plug-chatbot' ) );
            }
        }
        return $map;
    }
}

if ( ! function_exists( 'nafcorp_leads_hubspot_synced' ) ) {
    /**
     * The ids of the given leads that are in HubSpot.
     *
     * @param int[] $lead_ids Lead ids.
     * @return array<int, true>
     */
    function nafcorp_leads_hubspot_synced( $lead_ids ) {
        global $wpdb;
        $ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $lead_ids ) ) ) );
        $out = array();
        foreach ( array_chunk( $ids, 500 ) as $chunk ) {
            $marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
            $rows = (array) $wpdb->get_col( $wpdb->prepare( "SELECT lead_id FROM %i WHERE status = 'synced' AND lead_id IN ({$marks})", array_merge( array( nafcorp_table( 'hubspot_sync' ) ), $chunk ) ) );
            foreach ( $rows as $id ) {
                $out[ (int) $id ] = true;
            }
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_leads_came_label' ) ) {
    /**
     * Where a lead came from: "Added by hand", "Website chatbot", or the app
     * (WhatsApp, Messenger, Instagram) its chat was on.
     *
     * @param array $lead Lead row.
     * @param array $map  From nafcorp_leads_channel_map().
     * @return array{0: string, 1: string} Chip key and label.
     */
    function nafcorp_leads_came_label( $lead, $map ) {
        $came_from = nafcorp_leads_came_from();
        if ( 'manual' === (string) $lead['source'] ) {
            return array( 'manual', $came_from['manual'] );
        }
        $channel = $map[ (int) $lead['conversation_id'] ] ?? (string) $lead['source'];
        if ( 'website' !== $channel && function_exists( 'nafcorp_report_channels' ) && isset( nafcorp_report_channels()[ $channel ] ) ) {
            return array( $channel, nafcorp_report_channels()[ $channel ] );
        }
        return array( 'website', $came_from['website'] );
    }
}

if ( ! function_exists( 'nafcorp_leads_filters' ) ) {
    /**
     * List filters from already-clean fields (see nafcorp_leads_fields()).
     *
     * @param array $src Output of nafcorp_request_fields().
     * @return array
     */
    function nafcorp_leads_filters( $src ) {
        $src  = (array) $src;
        $get  = static function ( $key ) use ( $src ) {
            return isset( $src[ $key ] ) && is_scalar( $src[ $key ] ) ? (string) $src[ $key ] : '';
        };
        $tabs = array( 'all', 'hot', 'new', 'qualified', 'not_qualified' );
        $tab  = sanitize_key( $get( 'status' ) );
        $date = static function ( $value ) {
            return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
        };
        $topic = sanitize_key( $get( 'topic' ) );
        $came  = sanitize_key( $get( 'came' ) );
        $sort  = sanitize_key( $get( 'orderby' ) );
        $chan  = function_exists( 'nafcorp_report_channel_from' ) ? nafcorp_report_channel_from( $get( 'channel' ) ) : '';
        $hs    = sanitize_key( $get( 'hubspot' ) );

        return array(
            'status'  => in_array( $tab, $tabs, true ) ? $tab : 'all',
            's'       => substr( sanitize_text_field( $get( 's' ) ), 0, 100 ),
            'src'     => substr( sanitize_text_field( $get( 'src' ) ), 0, 200 ),
            'topic'   => isset( nafcorp_dash_topics()[ $topic ] ) ? $topic : '',
            'came'    => isset( nafcorp_leads_came_from()[ $came ] ) ? $came : '',
            'channel' => $chan,
            'hubspot' => in_array( $hs, array( 'synced', 'failed', 'not' ), true ) ? $hs : '',
            'from'    => $date( $get( 'from' ) ),
            'to'      => $date( $get( 'to' ) ),
            'orderby' => in_array( $sort, array( 'name', 'score', 'captured', 'status', 'completeness' ), true ) ? $sort : 'captured',
            'order'   => 'asc' === strtolower( $get( 'order' ) ) ? 'asc' : 'desc',
        );
    }
}

if ( ! function_exists( 'nafcorp_leads_fields' ) ) {
    /**
     * The filter fields of the Leads list and their types.
     */
    function nafcorp_leads_fields() {
        return array(
            'status'  => 'key',
            's'       => 'text',
            'src'     => 'text',
            'topic'   => 'key',
            'came'    => 'key',
            'channel' => 'key',
            'hubspot' => 'key',
            'from'    => 'date',
            'to'      => 'date',
            'orderby' => 'key',
            'order'   => 'key',
        );
    }
}

if ( ! function_exists( 'nafcorp_leads_hot_sql' ) ) {
    /**
     * SQL that matches nafcorp_lead_band() = hot.
     */
    function nafcorp_leads_hot_sql() {
        return "(qualification <> 'not_qualified' AND score >= 70)";
    }
}

if ( ! function_exists( 'nafcorp_leads_where' ) ) {
    /**
     * WHERE clause and values for the leads filters.
     *
     * @param array $f Filters from nafcorp_leads_filters().
     * @return array{0: string, 1: array}
     */
    function nafcorp_leads_where( $f ) {
        global $wpdb;

        $where  = array( '1=1' );
        $values = array();

        if ( 'hot' === $f['status'] ) {
            $where[] = nafcorp_leads_hot_sql();
        } elseif ( 'all' !== $f['status'] ) {
            $where[]  = 'status = %s';
            $values[] = $f['status'];
        }
        if ( '' !== $f['s'] ) {
            $like     = '%' . $wpdb->esc_like( $f['s'] ) . '%';
            $where[]  = '(name LIKE %s OR email LIKE %s OR phone LIKE %s)';
            $values[] = $like;
            $values[] = $like;
            $values[] = $like;
        }
        if ( '' !== $f['src'] ) {
            $where[]  = 'source_url LIKE %s';
            $values[] = '%' . $wpdb->esc_like( $f['src'] ) . '%';
        }
        if ( '' !== $f['topic'] ) {
            $where[]  = 'FIND_IN_SET(%s, topics) > 0';
            $values[] = $f['topic'];
        }
        if ( '' !== $f['came'] ) {
            $where[]  = 'source = %s';
            $values[] = $f['came'];
        }
        if ( ! empty( $f['channel'] ) ) {
            // Leads saved without a chat (not added by hand) count as Website.
            $where[]  = 'website' === $f['channel']
                ? "((conversation_id = 0 AND source <> 'manual') OR conversation_id IN (SELECT id FROM %i WHERE channel = %s))"
                : 'conversation_id IN (SELECT id FROM %i WHERE channel = %s)';
            $values[] = nafcorp_table( 'conversations' );
            $values[] = $f['channel'];
        }
        if ( ! empty( $f['hubspot'] ) ) {
            // HubSpot sync state (one row per lead, by primary key).
            if ( 'not' === $f['hubspot'] ) {
                $where[] = "id NOT IN (SELECT lead_id FROM %i WHERE status IN ('synced', 'failed'))";
            } else {
                $where[]  = 'id IN (SELECT lead_id FROM %i WHERE status = %s)';
            }
            $values[] = nafcorp_table( 'hubspot_sync' );
            if ( 'not' !== $f['hubspot'] ) {
                $values[] = $f['hubspot'];
            }
        }
        if ( '' !== $f['from'] ) {
            $where[]  = 'created_at >= %s';
            $values[] = get_gmt_from_date( $f['from'] . ' 00:00:00' );
        }
        if ( '' !== $f['to'] ) {
            $where[]  = 'created_at <= %s';
            $values[] = get_gmt_from_date( $f['to'] . ' 23:59:59' );
        }

        return array( implode( ' AND ', $where ), $values );
    }
}

if ( ! function_exists( 'nafcorp_leads_order_sql' ) ) {
    /**
     * ORDER BY for the sort. Score sorts Hot, then Warm, then Cold, and by
     * the number inside each (app rule), so a lead marked Not qualified
     * never sorts above a Hot one.
     */
    function nafcorp_leads_order_sql( $f ) {
        $dir = 'asc' === $f['order'] ? 'ASC' : 'DESC';
        switch ( $f['orderby'] ) {
            case 'name':
                return "name {$dir}, id DESC";
            case 'score':
                return "(CASE WHEN qualification = 'not_qualified' THEN 1 WHEN score >= 70 THEN 3 WHEN score >= 40 OR qualification = 'qualified' THEN 2 ELSE 1 END) * 1000 + score {$dir}, id DESC";
            case 'status':
                return "status {$dir}, id DESC";
            case 'completeness':
                return "((name <> '') + (email <> '') + (phone <> '') + (country <> '' OR city <> '')) {$dir}, id DESC";
            default:
                return "created_at {$dir}, id {$dir}";
        }
    }
}

if ( ! function_exists( 'nafcorp_leads_args' ) ) {
    /**
     * Filters as URL args, without the defaults.
     */
    function nafcorp_leads_args( $f, $extra = array() ) {
        $args = array();
        foreach ( $f as $key => $value ) {
            if ( '' === $value || ( 'status' === $key && 'all' === $value ) || ( 'orderby' === $key && 'captured' === $value ) || ( 'order' === $key && 'desc' === $value ) ) {
                continue;
            }
            $args[ $key ] = $value;
        }
        return array_merge( $args, $extra );
    }
}

if ( ! function_exists( 'nafcorp_lead_score_reasons' ) ) {
    /**
     * Why a lead has its score (same points as nafcorp_lead_score()).
     *
     * @return array<int, array{0: string, 1: int}>
     */
    function nafcorp_lead_score_reasons( $lead ) {
        $out = array();
        if ( ! empty( $lead['email'] ) ) {
            $out[] = array( __( 'Left an email address', 'plug-chatbot' ), 15 );
        }
        if ( ! empty( $lead['phone'] ) ) {
            $out[] = array( __( 'Left a phone number', 'plug-chatbot' ), 15 );
        }
        if ( ! empty( $lead['name'] ) ) {
            $out[] = array( __( 'Gave their name', 'plug-chatbot' ), 5 );
        }
        if ( ! empty( $lead['budget'] ) ) {
            $out[] = array( __( 'Mentioned a budget', 'plug-chatbot' ), 20 );
        }
        $buckets = function_exists( 'nafcorp_timeline_buckets' ) ? nafcorp_timeline_buckets() : array();
        $bucket  = (string) ( $lead['timeline_bucket'] ?? '' );
        if ( ! empty( $buckets[ $bucket ] ) ) {
            $out[] = array( __( 'Said when they want it', 'plug-chatbot' ), (int) $buckets[ $bucket ] );
        }
        if ( ! empty( $lead['need'] ) ) {
            $out[] = array( __( 'Described what they need', 'plug-chatbot' ), 10 );
        }
        $points = array( 'prices' => 10, 'bookings' => 10, 'products' => 5, 'person' => 5 );
        $labels = nafcorp_dash_topics();
        $extra  = 0;
        foreach ( array_filter( explode( ',', (string) ( $lead['topics'] ?? '' ) ) ) as $topic ) {
            if ( isset( $points[ $topic ] ) && $extra < 15 ) {
                $add    = min( $points[ $topic ], 15 - $extra );
                $extra += $add;
                /* translators: %s: topic, for example "Prices and costs". */
                $out[] = array( sprintf( __( 'Asked about %s', 'plug-chatbot' ), strtolower( $labels[ $topic ]['label'] ?? $topic ) ), $add );
            }
        }
        if ( 'not_qualified' === ( $lead['qualification'] ?? '' ) ) {
            $out[] = array( __( 'Your team marked this lead not qualified', 'plug-chatbot' ), 0 );
        } elseif ( 'qualified' === ( $lead['qualification'] ?? '' ) ) {
            $out[] = array( __( 'Your team marked this lead qualified', 'plug-chatbot' ), 0 );
        }
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_leads_location' ) ) {
    /**
     * "City, Country", or a dash when neither is known.
     *
     * @param array $lead Lead row.
     * @return string
     */
    function nafcorp_leads_location( $lead ) {
        $parts = array_filter( array( trim( (string) ( $lead['city'] ?? '' ) ), nafcorp_country_name( (string) ( $lead['country'] ?? '' ) ) ), 'strlen' );
        return $parts ? implode( ', ', $parts ) : '—';
    }
}

if ( ! function_exists( 'nafcorp_leads_initials' ) ) {
    function nafcorp_leads_initials( $lead ) {
        $name = trim( (string) $lead['name'] );
        if ( '' !== $name ) {
            $parts = preg_split( '/\s+/u', $name );
            $first = function_exists( 'mb_substr' ) ? mb_substr( $parts[0], 0, 1 ) : substr( $parts[0], 0, 1 );
            $last  = count( $parts ) > 1 ? ( function_exists( 'mb_substr' ) ? mb_substr( end( $parts ), 0, 1 ) : substr( end( $parts ), 0, 1 ) ) : ( function_exists( 'mb_substr' ) ? mb_substr( $parts[0], 1, 1 ) : substr( $parts[0], 1, 1 ) );
            return strtoupper( $first . $last );
        }
        return '' !== (string) $lead['email'] ? strtoupper( substr( (string) $lead['email'], 0, 2 ) ) : '?';
    }
}

if ( ! function_exists( 'nafcorp_leads_band_pill' ) ) {
    function nafcorp_leads_band_pill( $lead, $show_value = true ) {
        $band  = nafcorp_lead_band( (int) $lead['score'], (string) $lead['qualification'] );
        $names = array(
            'hot'  => __( 'Hot', 'plug-chatbot' ),
            'warm' => __( 'Warm', 'plug-chatbot' ),
            'cold' => __( 'Cold', 'plug-chatbot' ),
        );
        $value = $show_value && ! in_array( (string) $lead['qualification'], array( 'qualified', 'not_qualified' ), true ) ? ' <b>' . esc_html( number_format_i18n( (int) $lead['score'] ) ) . '</b>' : '';
        return '<span class="nafcorp-ui-score is-' . esc_attr( $band ) . '">' . esc_html( $names[ $band ] ) . $value . '</span>';
    }
}

if ( ! function_exists( 'nafcorp_leads_status_pill' ) ) {
    function nafcorp_leads_status_pill( $lead ) {
        $statuses = nafcorp_app_lead_statuses();
        $status   = isset( $statuses[ $lead['status'] ] ) ? $lead['status'] : 'new';
        $class    = 'qualified' === $status ? 'is-good' : ( 'not_qualified' === $status ? 'is-bad' : '' );
        $auto     = '' === (string) $lead['qualification'] ? '' : ' <i>' . esc_html__( 'set by team', 'plug-chatbot' ) . '</i>';
        return '<span class="nafcorp-ui-pill ' . esc_attr( $class ) . '">' . esc_html( $statuses[ $status ] ) . '</span>' . $auto;
    }
}

if ( ! function_exists( 'nafcorp_app_leads_table' ) ) {
    /**
     * Small leads table (used on the Dashboard).
     *
     * @param array $leads    Rows from the leads table.
     * @param bool  $editable Unused, kept for older callers.
     */
    function nafcorp_app_leads_table( $leads, $editable = false, $return = array() ) {
        ?>
        <div class="nafcorp-ui-table-scroll">
            <table class="nafcorp-ui-table">
                <thead><tr>
                    <th scope="col"><?php esc_html_e( 'Name', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Captured', 'plug-chatbot' ); ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ( $leads as $lead ) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-leads', array( 'lead' => (int) $lead['id'] ) ) ); ?>"><?php echo esc_html( '' !== $lead['name'] ? $lead['name'] : __( 'Unknown', 'plug-chatbot' ) ); ?></a></td>
                            <td><?php echo '' !== $lead['email'] ? '<a href="' . esc_url( 'mailto:' . $lead['email'] ) . '">' . esc_html( $lead['email'] ) . '</a>' : '—'; ?></td>
                            <td class="nafcorp-ui-nowrap"><?php echo esc_html( '' !== $lead['phone'] ? $lead['phone'] : '—' ); ?></td>
                            <td><?php echo esc_html( nafcorp_app_path( $lead['source_url'] ) ); ?></td>
                            <td class="nafcorp-ui-nowrap"><?php echo esc_html( nafcorp_app_when( $lead['created_at'] ) ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_leads_sort_link' ) ) {
    function nafcorp_leads_sort_link( $f, $column, $label ) {
        $active = $f['orderby'] === $column;
        $next   = $active && 'desc' === $f['order'] ? 'asc' : 'desc';
        $url    = nafcorp_app_url( 'nafcorp-ai-intake-leads', nafcorp_leads_args( array_merge( $f, array( 'orderby' => $column, 'order' => $next ) ) ) );
        $sort   = $active ? ( 'asc' === $f['order'] ? 'ascending' : 'descending' ) : 'none';
        ?>
        <th scope="col" aria-sort="<?php echo esc_attr( $sort ); ?>">
            <a class="nafcorp-ld-sort<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?> <span aria-hidden="true"><?php echo $active && 'asc' === $f['order'] ? '&#9650;' : '&#9660;'; ?></span></a>
        </th>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_app_render_leads' ) ) {
    function nafcorp_app_render_leads() {
        global $wpdb;

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $slug     = 'nafcorp-ai-intake-leads';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filters for display only.
        $get      = nafcorp_get_fields( array_merge( nafcorp_leads_fields(), array( 'paged' => 'int', 'lead' => 'int' ) ) );
        $f        = nafcorp_leads_filters( $get );
        $page     = max( 1, (int) ( $get['paged'] ?? 1 ) );
        $open_id  = (int) ( $get['lead'] ?? 0 );
        $per_page = 25;
        $table    = nafcorp_table( 'leads' );
        $hot_sql  = nafcorp_leads_hot_sql();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $count_rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS total, SUM({$hot_sql}) AS hot FROM %i GROUP BY status", $table ), ARRAY_A );
        $counts     = array( 'all' => 0, 'hot' => 0, 'new' => 0, 'qualified' => 0, 'not_qualified' => 0 );
        foreach ( (array) $count_rows as $row ) {
            $counts[ $row['status'] ] = (int) $row['total'];
            $counts['all']           += (int) $row['total'];
            $counts['hot']           += (int) $row['hot'];
        }

        list( $where, $values ) = nafcorp_leads_where( $f );
        $order = nafcorp_leads_order_sql( $f );
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $values ) ) );
        $pages = max( 1, (int) ceil( $total / $per_page ) );
        $page  = min( $page, $pages );
        $leads = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( array( $table ), $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ),
            ARRAY_A
        );
        $open = $open_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $open_id ), ARRAY_A ) : null;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $statuses  = nafcorp_app_lead_statuses();
        $tabs      = array(
            'all'           => __( 'All', 'plug-chatbot' ),
            'hot'           => __( 'Hot', 'plug-chatbot' ),
            'new'           => $statuses['new'],
            'qualified'     => $statuses['qualified'],
            'not_qualified' => $statuses['not_qualified'],
        );
        $topics    = nafcorp_dash_topics();
        $came_from = nafcorp_leads_came_from();
        $ch_map    = nafcorp_leads_channel_map( $leads );
        $args      = nafcorp_leads_args( $f, $page > 1 ? array( 'paged' => $page ) : array() );
        $csv       = wp_nonce_url( add_query_arg( nafcorp_leads_args( $f ), admin_url( 'admin-post.php?action=nafcorp_app_leads_csv' ) ), 'nafcorp_app_leads_csv' );
        $active    = count( array_filter( array( $f['src'], $f['topic'], $f['came'], $f['hubspot'], $f['from'], $f['to'] ) ) );
        $hs_on     = function_exists( 'nafcorp_hubspot_connected' ) && nafcorp_hubspot_connected();
        $hs_counts = $hs_on ? nafcorp_hubspot_counts() : array();

        nafcorp_app_open_page(
            $slug,
            array(
                'lead_saved'     => array( 'success', __( 'Lead updated.', 'plug-chatbot' ) ),
                'leads_saved'    => array( 'success', __( 'Leads updated.', 'plug-chatbot' ) ),
                'lead_added'     => array( 'success', __( 'Lead added.', 'plug-chatbot' ) ),
                'lead_invalid'   => array( 'error', __( 'Add an email address or a phone number. The email address must be valid.', 'plug-chatbot' ) ),
                'none_selected'  => array( 'error', __( 'Select at least one lead first.', 'plug-chatbot' ) ),
                'lead_forgotten' => array( 'success', __( 'This visitor was forgotten: remembered facts and budget, timeline and need were deleted.', 'plug-chatbot' ) ),
                'lead_deleted'   => array( 'success', __( 'Lead moved to Recently deleted. Its chat stays in Conversations.', 'plug-chatbot' ), nafcorp_trash_undo_link() ),
                'leads_deleted'  => array( 'success', __( 'Leads moved to Recently deleted. You can restore them for 30 days.', 'plug-chatbot' ), array( nafcorp_app_url( 'nafcorp-ai-intake-deleted', array( 'kind' => 'lead' ) ), __( 'Open Recently deleted', 'plug-chatbot' ) ) ),
                'restored'       => array( 'success', __( 'Restored. The lead is back as it was.', 'plug-chatbot' ) ),
            ) + nafcorp_ai_summary_notices()
        );
        ?>
        <div class="nafcorp-ld">
        <div class="nafcorp-ui-stats<?php echo $hs_on ? ' is-five' : ''; ?>">
            <?php
            nafcorp_app_stat_card( 'users', 'is-total', __( 'Total leads', 'plug-chatbot' ), esc_html( nafcorp_app_number( $counts['all'] ) ), '<div class="nafcorp-ui-stat-note">' . esc_html__( 'All captured leads', 'plug-chatbot' ) . '</div>' );
            nafcorp_app_stat_card( 'zap', 'is-warning', __( 'Hot', 'plug-chatbot' ), esc_html( nafcorp_app_number( $counts['hot'] ) ), '<div class="nafcorp-ui-stat-note">' . esc_html__( 'Most likely to buy', 'plug-chatbot' ) . '</div>' );
            nafcorp_app_stat_card( 'checkCircle', 'is-qualified', __( 'Qualified', 'plug-chatbot' ), esc_html( nafcorp_app_number( $counts['qualified'] ) ), '<div class="nafcorp-ui-stat-note">' . esc_html__( 'Ready for follow-up', 'plug-chatbot' ) . '</div>' );
            nafcorp_app_stat_card( 'userPlus', 'is-new', __( 'New leads', 'plug-chatbot' ), esc_html( nafcorp_app_number( $counts['new'] ) ), '<div class="nafcorp-ui-stat-note">' . esc_html__( 'Not yet reviewed', 'plug-chatbot' ) . '</div>' );
            if ( $hs_on ) {
                $hs_note = '<div class="nafcorp-ui-stat-note">' . esc_html__( 'Successfully synced', 'plug-chatbot' ) . '</div>';
                if ( (int) $hs_counts['failed'] > 0 ) {
                    /* translators: %s: number of leads. */
                    $hs_failed = sprintf( _n( '%s could not be sent', '%s could not be sent', (int) $hs_counts['failed'], 'plug-chatbot' ), nafcorp_app_number( $hs_counts['failed'] ) );
                    $hs_note   = '<div class="nafcorp-ui-stat-note"><a href="' . esc_url( nafcorp_app_url( $slug, nafcorp_leads_args( array_merge( $f, array( 'hubspot' => 'failed' ) ) ) ) ) . '">' . esc_html( $hs_failed ) . '</a></div>';
                }
                nafcorp_app_stat_card( 'refresh', 'is-hubspot', __( 'Synced to HubSpot', 'plug-chatbot' ), esc_html( nafcorp_app_number( $hs_counts['synced'] ) ), $hs_note );
            }
            ?>
        </div>

        <section class="nafcorp-ui-card nafcorp-ld-card">
            <div class="nafcorp-ld-toolbar">
                <div class="nafcorp-ld-toolbar-left">
                    <details class="nafcorp-ld-filter">
                        <summary><?php echo wp_kses( nafcorp_app_icon( 'filter', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Filters', 'plug-chatbot' ); ?><?php echo $active ? ' <b>' . esc_html( number_format_i18n( $active ) ) . '</b>' : ''; ?></summary>
                        <form method="get" class="nafcorp-ld-menu nafcorp-ld-filter-menu">
                            <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                            <input type="hidden" name="status" value="<?php echo esc_attr( $f['status'] ); ?>">
                            <input type="hidden" name="s" value="<?php echo esc_attr( $f['s'] ); ?>">
                            <label><?php esc_html_e( 'Page', 'plug-chatbot' ); ?>
                                <input type="text" name="src" value="<?php echo esc_attr( $f['src'] ); ?>" placeholder="<?php esc_attr_e( 'For example /pricing', 'plug-chatbot' ); ?>">
                            </label>
                            <label><?php esc_html_e( 'Asked about', 'plug-chatbot' ); ?>
                                <select name="topic">
                                    <option value=""><?php esc_html_e( 'Any topic', 'plug-chatbot' ); ?></option>
                                    <?php foreach ( $topics as $key => $topic ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $f['topic'] ); ?>><?php echo esc_html( $topic['label'] ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label><?php esc_html_e( 'Came from', 'plug-chatbot' ); ?>
                                <select name="came">
                                    <option value=""><?php esc_html_e( 'Anywhere', 'plug-chatbot' ); ?></option>
                                    <?php foreach ( $came_from as $key => $label ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $f['came'] ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label><?php esc_html_e( 'Channel', 'plug-chatbot' ); ?>
                                <select name="channel">
                                    <option value=""><?php esc_html_e( 'All channels', 'plug-chatbot' ); ?></option>
                                    <?php foreach ( nafcorp_report_channels() as $key => $label ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $f['channel'] ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <?php if ( $hs_on || '' !== $f['hubspot'] ) : ?>
                                <label><?php esc_html_e( 'HubSpot', 'plug-chatbot' ); ?>
                                    <select name="hubspot">
                                        <option value=""><?php esc_html_e( 'Any', 'plug-chatbot' ); ?></option>
                                        <option value="synced" <?php selected( 'synced', $f['hubspot'] ); ?>><?php esc_html_e( 'Synced to HubSpot', 'plug-chatbot' ); ?></option>
                                        <option value="failed" <?php selected( 'failed', $f['hubspot'] ); ?>><?php esc_html_e( 'Could not be sent', 'plug-chatbot' ); ?></option>
                                        <option value="not" <?php selected( 'not', $f['hubspot'] ); ?>><?php esc_html_e( 'Not in HubSpot yet', 'plug-chatbot' ); ?></option>
                                    </select>
                                </label>
                            <?php endif; ?>
                            <div class="nafcorp-ld-dates">
                                <label><?php esc_html_e( 'From', 'plug-chatbot' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $f['from'] ); ?>"></label>
                                <label><?php esc_html_e( 'To', 'plug-chatbot' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $f['to'] ); ?>"></label>
                            </div>
                            <div class="nafcorp-ld-filter-actions">
                                <a href="<?php echo esc_url( nafcorp_app_url( $slug, nafcorp_leads_args( array_merge( $f, array( 'src' => '', 'topic' => '', 'came' => '', 'hubspot' => '', 'from' => '', 'to' => '' ) ) ) ) ); ?>"><?php esc_html_e( 'Clear', 'plug-chatbot' ); ?></a>
                                <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Apply', 'plug-chatbot' ); ?></button>
                            </div>
                        </form>
                    </details>

                    <form method="get" class="nafcorp-ld-search" role="search">
                        <?php foreach ( nafcorp_leads_args( array_merge( $f, array( 's' => '' ) ) ) as $key => $value ) : ?>
                            <input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
                        <?php endforeach; ?>
                        <input type="hidden" name="page" value="<?php echo esc_attr( $slug ); ?>">
                        <?php echo wp_kses( nafcorp_app_icon( 'search', 14 ), nafcorp_kses_ui_allowed() ); ?>
                        <label class="screen-reader-text" for="nafcorp-lead-search"><?php esc_html_e( 'Search leads', 'plug-chatbot' ); ?></label>
                        <input type="search" id="nafcorp-lead-search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name, email or phone…', 'plug-chatbot' ); ?>">
                    </form>

                    <nav class="nafcorp-ld-tabs" aria-label="<?php esc_attr_e( 'Lead status', 'plug-chatbot' ); ?>">
                        <?php foreach ( $tabs as $key => $label ) : ?>
                            <a href="<?php echo esc_url( nafcorp_app_url( $slug, nafcorp_leads_args( array_merge( $f, array( 'status' => $key ) ) ) ) ); ?>" class="<?php echo esc_attr( $key === $f['status'] ? 'is-current' : '' ); ?>" <?php echo $key === $f['status'] ? 'aria-current="page"' : ''; ?>>
                                <?php echo esc_html( $label ); ?> <span><?php echo esc_html( nafcorp_app_number( $counts[ $key ] ?? 0 ) ); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>

                <div class="nafcorp-ld-toolbar-right">
                    <details class="nafcorp-ld-add">
                        <summary><?php echo wp_kses( nafcorp_app_icon( 'userPlus', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Add lead', 'plug-chatbot' ); ?></summary>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-ld-menu nafcorp-ld-add-form">
                            <input type="hidden" name="action" value="nafcorp_app_lead_add">
                            <?php wp_nonce_field( 'nafcorp_app_lead_add' ); ?>
                            <h2><?php esc_html_e( 'Add lead', 'plug-chatbot' ); ?></h2>
                            <p><?php esc_html_e( 'Add a lead by hand, with the same details a captured lead has.', 'plug-chatbot' ); ?></p>
                            <label><?php esc_html_e( 'Name', 'plug-chatbot' ); ?> <input type="text" name="name" maxlength="191" autocomplete="off"></label>
                            <label><?php esc_html_e( 'Email', 'plug-chatbot' ); ?> <input type="email" name="email" maxlength="191" autocomplete="off"></label>
                            <label><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?> <input type="text" name="phone" maxlength="40" autocomplete="off"></label>
                            <label><?php esc_html_e( 'Country', 'plug-chatbot' ); ?>
                                <select name="country">
                                    <option value=""><?php esc_html_e( 'Not known', 'plug-chatbot' ); ?></option>
                                    <?php foreach ( nafcorp_countries() as $code => $country ) : ?>
                                        <option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $country ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label><?php esc_html_e( 'City', 'plug-chatbot' ); ?> <input type="text" name="city" maxlength="100" autocomplete="off"></label>
                            <label><?php esc_html_e( 'Source page', 'plug-chatbot' ); ?> <input type="url" name="source_url" maxlength="500" placeholder="<?php echo esc_attr( home_url( '/pricing' ) ); ?>"></label>
                            <small><?php esc_html_e( 'Add at least an email address or a phone number.', 'plug-chatbot' ); ?></small>
                            <fieldset>
                                <legend><?php esc_html_e( 'Status', 'plug-chatbot' ); ?></legend>
                                <label><input type="radio" name="qualification" value="" checked> <?php esc_html_e( 'Automatic', 'plug-chatbot' ); ?></label>
                                <label><input type="radio" name="qualification" value="new"> <?php echo esc_html( $statuses['new'] ); ?></label>
                                <label><input type="radio" name="qualification" value="qualified"> <?php echo esc_html( $statuses['qualified'] ); ?></label>
                            </fieldset>
                            <small><?php esc_html_e( 'Leads with a name, email and phone are qualified automatically.', 'plug-chatbot' ); ?></small>
                            <button type="submit" class="nafcorp-ui-btn nafcorp-ui-btn-primary"><?php esc_html_e( 'Add lead', 'plug-chatbot' ); ?></button>
                        </form>
                    </details>
                    <a class="nafcorp-ui-btn" href="<?php echo esc_url( $csv ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'download', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Export CSV', 'plug-chatbot' ); ?></a>
                </div>
            </div>

            <form id="nafcorp-leads-bulk" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nafcorp-ld-bulk" data-leads-bulk>
                <input type="hidden" name="action" value="nafcorp_app_leads_bulk">
                <?php wp_nonce_field( 'nafcorp_app_leads_bulk' ); ?>
                <?php foreach ( $args as $key => $value ) : ?>
                    <input type="hidden" name="return_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
                <?php endforeach; ?>
                <span class="nafcorp-ld-bulk-count" data-leads-count aria-live="polite"><?php esc_html_e( 'Select leads to change them together', 'plug-chatbot' ); ?></span>
                <button type="submit" name="do" value="qualified" class="nafcorp-ld-bulk-btn"><?php echo wp_kses( nafcorp_app_icon( 'checkCircle', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Mark qualified', 'plug-chatbot' ); ?></button>
                <button type="submit" name="do" value="not_qualified" class="nafcorp-ld-bulk-btn"><?php esc_html_e( 'Mark not qualified', 'plug-chatbot' ); ?></button>
                <button type="submit" name="do" value="auto" class="nafcorp-ld-bulk-btn"><?php esc_html_e( 'Reset to automatic', 'plug-chatbot' ); ?></button>
                <button type="submit" name="do" value="csv" class="nafcorp-ld-bulk-btn"><?php echo wp_kses( nafcorp_app_icon( 'download', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Export selected', 'plug-chatbot' ); ?></button>
                <button type="submit" name="do" value="delete" class="nafcorp-ld-bulk-btn is-danger" data-confirm="<?php esc_attr_e( 'Delete the selected leads? They move to Recently deleted, where you can restore them for 30 days. Their chats stay in Conversations.', 'plug-chatbot' ); ?>"><?php echo wp_kses( nafcorp_app_icon( 'trash', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Delete', 'plug-chatbot' ); ?></button>
                <button type="button" class="nafcorp-ld-bulk-btn is-plain" data-leads-clear hidden><?php esc_html_e( 'Clear', 'plug-chatbot' ); ?></button>
            </form>

            <?php if ( ! $leads ) : ?>
                <div class="nafcorp-ui-empty">
                    <?php if ( $counts['all'] ) : ?>
                        <strong><?php esc_html_e( 'No leads match your filters', 'plug-chatbot' ); ?></strong>
                        <?php esc_html_e( 'Try clearing the search or filters above.', 'plug-chatbot' ); ?>
                    <?php else : ?>
                        <strong><?php esc_html_e( 'No leads yet', 'plug-chatbot' ); ?></strong>
                        <?php esc_html_e( 'Visitors who leave their details in the chat, or leads you add by hand, will show here.', 'plug-chatbot' ); ?>
                    <?php endif; ?>
                </div>
            <?php else : ?>
                <?php
                $hs_on     = function_exists( 'nafcorp_hubspot_connected' ) && nafcorp_hubspot_connected();
                $hs_states = $hs_on ? nafcorp_hubspot_states( wp_list_pluck( $leads, 'id' ) ) : array();
                ?>
                <div class="nafcorp-ui-table-scroll">
                    <table class="nafcorp-ui-table nafcorp-ld-table">
                        <thead><tr>
                            <th scope="col" class="nafcorp-ld-check"><input type="checkbox" data-leads-all aria-label="<?php esc_attr_e( 'Select all leads on this page', 'plug-chatbot' ); ?>"></th>
                            <?php nafcorp_leads_sort_link( $f, 'name', __( 'Name', 'plug-chatbot' ) ); ?>
                            <?php nafcorp_leads_sort_link( $f, 'score', __( 'Score', 'plug-chatbot' ) ); ?>
                            <th scope="col"><?php esc_html_e( 'Email', 'plug-chatbot' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Phone', 'plug-chatbot' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Came from', 'plug-chatbot' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Asked about', 'plug-chatbot' ); ?></th>
                            <th scope="col"><?php esc_html_e( 'Page', 'plug-chatbot' ); ?></th>
                            <?php nafcorp_leads_sort_link( $f, 'captured', __( 'Captured', 'plug-chatbot' ) ); ?>
                            <?php nafcorp_leads_sort_link( $f, 'status', __( 'Status', 'plug-chatbot' ) ); ?>
                            <?php nafcorp_leads_sort_link( $f, 'completeness', __( 'Completeness', 'plug-chatbot' ) ); ?>
                            <?php if ( $hs_on ) : ?>
                                <th scope="col"><?php esc_html_e( 'HubSpot', 'plug-chatbot' ); ?></th>
                            <?php endif; ?>
                        </tr></thead>
                        <tbody>
                            <?php foreach ( $leads as $lead ) : ?>
                                <?php
                                $lead_topics = array_values( array_filter( explode( ',', (string) $lead['topics'] ) ) );
                                $filled      = nafcorp_leads_completeness( $lead );
                                $detail_url  = nafcorp_app_url( $slug, array_merge( $args, array( 'lead' => (int) $lead['id'] ) ) );
                                $label       = '' !== $lead['name'] ? $lead['name'] : ( '' !== $lead['email'] ? $lead['email'] : __( 'Unknown', 'plug-chatbot' ) );
                                ?>
                                <tr class="<?php echo $open && (int) $open['id'] === (int) $lead['id'] ? 'is-open' : ''; ?>" data-lead-row="<?php echo esc_url( $detail_url ); ?>">
                                    <td class="nafcorp-ld-check"><input type="checkbox" name="ids[]" value="<?php echo esc_attr( (int) $lead['id'] ); ?>" form="nafcorp-leads-bulk" data-leads-one aria-label="<?php /* translators: %s: lead name. */ echo esc_attr( sprintf( __( 'Select %s', 'plug-chatbot' ), $label ) ); ?>"></td>
                                    <td>
                                        <div class="nafcorp-ld-name">
                                            <span class="nafcorp-ld-avatar is-<?php echo esc_attr( abs( crc32( (string) ( $lead['email'] ? $lead['email'] : $lead['id'] ) ) ) % 8 ); ?>" aria-hidden="true"><?php echo esc_html( nafcorp_leads_initials( $lead ) ); ?></span>
                                            <a href="<?php echo esc_url( $detail_url ); ?>"><?php echo esc_html( '' !== $lead['name'] ? $lead['name'] : __( 'Unknown', 'plug-chatbot' ) ); ?></a>
                                        </div>
                                    </td>
                                    <td class="nafcorp-ui-nowrap"><?php echo wp_kses( nafcorp_leads_band_pill( $lead ), nafcorp_kses_ui_allowed() ); ?></td>
                                    <td class="nafcorp-ld-muted"><?php echo '' !== $lead['email'] ? esc_html( $lead['email'] ) : '—'; ?></td>
                                    <td class="nafcorp-ld-muted nafcorp-ui-nowrap"><?php echo esc_html( '' !== $lead['phone'] ? $lead['phone'] : '—' ); ?></td>
                                    <?php list( $came_key, $came_label ) = nafcorp_leads_came_label( $lead, $ch_map ); ?>
                                    <td class="nafcorp-ui-nowrap"><span class="nafcorp-ld-chip is-<?php echo esc_attr( $came_key ); ?><?php echo isset( nafcorp_report_channels()[ $came_key ] ) && 'website' !== $came_key ? ' nafcorp-ch-chip' : ''; ?>"><?php echo esc_html( $came_label ); ?></span></td>
                                    <td>
                                        <?php if ( $lead_topics ) : ?>
                                            <span class="nafcorp-ld-topic"><?php echo esc_html( $topics[ $lead_topics[0] ]['label'] ?? $lead_topics[0] ); ?></span><?php echo count( $lead_topics ) > 1 ? ' <span class="nafcorp-ld-more">+' . esc_html( number_format_i18n( count( $lead_topics ) - 1 ) ) . '</span>' : ''; ?>
                                        <?php else : ?>
                                            <span class="nafcorp-ld-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nafcorp-ld-muted nafcorp-ld-page" title="<?php echo esc_attr( $lead['source_url'] ); ?>"><?php echo esc_html( '' !== $lead['source_url'] ? nafcorp_app_path( $lead['source_url'] ) : '—' ); ?></td>
                                    <td class="nafcorp-ld-muted nafcorp-ui-nowrap" title="<?php echo esc_attr( nafcorp_app_when( $lead['created_at'] ) ); ?>"><?php echo esc_html( nafcorp_app_ago( $lead['created_at'] ) ); ?></td>
                                    <td class="nafcorp-ui-nowrap"><?php echo wp_kses( nafcorp_leads_status_pill( $lead ), nafcorp_kses_ui_allowed() ); ?></td>
                                    <td class="nafcorp-ui-nowrap" title="<?php esc_attr_e( 'Name, email, phone and country or city', 'plug-chatbot' ); ?>">
                                        <span class="nafcorp-ld-profile is-<?php echo esc_attr( 4 === $filled ? 'full' : ( $filled >= 2 ? 'part' : 'low' ) ); ?>"><i style="width:<?php echo esc_attr( (int) round( $filled / 4 * 100 ) ); ?>%"></i></span>
                                        <span class="nafcorp-ld-muted"><?php echo esc_html( $filled . '/4' ); ?></span>
                                    </td>
                                    <?php if ( $hs_on ) : ?>
                                        <td class="nafcorp-ui-nowrap"><?php echo wp_kses( nafcorp_hubspot_state_pill( $hs_states[ (int) $lead['id'] ] ?? null ), nafcorp_kses_ui_allowed() ); ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php nafcorp_app_pagination( $slug, $page, $pages, nafcorp_leads_args( $f ) ); ?>
            <?php endif; ?>
        </section>
        </div>
        <?php
        if ( $open ) {
            nafcorp_leads_render_details( $open, nafcorp_app_url( $slug, $args ), $args );
        }
        nafcorp_leads_page_assets();
        nafcorp_app_close_page();
    }
}

if ( ! function_exists( 'nafcorp_leads_status_form' ) ) {
    /**
     * A one-button form that changes a lead's status.
     */
    function nafcorp_leads_status_form( $lead_id, $status, $label, $args, $primary = false ) {
        ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="nafcorp_app_lead_status">
            <input type="hidden" name="lead_id" value="<?php echo esc_attr( (int) $lead_id ); ?>">
            <input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
            <?php foreach ( array_merge( $args, array( 'lead' => (int) $lead_id ) ) as $key => $value ) : ?>
                <input type="hidden" name="return_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
            <?php endforeach; ?>
            <?php wp_nonce_field( 'nafcorp_app_lead_status' ); ?>
            <button type="submit" class="nafcorp-ui-btn<?php echo $primary ? ' nafcorp-ui-btn-primary' : ''; ?>"><?php echo esc_html( $label ); ?></button>
        </form>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_leads_render_details' ) ) {
    /**
     * Details panel: contact, score with reasons, topics, remembered facts
     * (with Forget) and the chat.
     */
    function nafcorp_leads_render_details( $lead, $close_url, $args ) {
        global $wpdb;

        $conversation = null;
        $messages     = array();
        if ( (int) $lead['conversation_id'] > 0 ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $conversation = $wpdb->get_row( $wpdb->prepare( 'SELECT id, visitor_key, message_count FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), (int) $lead['conversation_id'] ), ARRAY_A );
            $messages     = array_reverse( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT sender, body, created_at FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT 60', nafcorp_table( 'messages' ), (int) $lead['conversation_id'] ), ARRAY_A ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
        $key       = $conversation ? (string) $conversation['visitor_key'] : '';
        $facts     = ( '' !== $key && function_exists( 'nafcorp_memory_facts' ) ) ? nafcorp_memory_facts( $key ) : array();
        $fact_name = function_exists( 'nafcorp_memory_fact_types' ) ? wp_list_pluck( nafcorp_memory_fact_types(), 'label' ) : array();
        $topics    = nafcorp_dash_topics();
        $reasons   = nafcorp_lead_score_reasons( $lead );
        $title     = '' !== $lead['name'] ? $lead['name'] : ( '' !== $lead['email'] ? $lead['email'] : __( 'Lead', 'plug-chatbot' ) );
        $senders   = array(
            'visitor' => __( 'Visitor', 'plug-chatbot' ),
            'ai'      => __( 'AI', 'plug-chatbot' ),
            'agent'   => __( 'Team', 'plug-chatbot' ),
            'system'  => __( 'Note', 'plug-chatbot' ),
        );
        $facts_list = array(
            __( 'Email', 'plug-chatbot' )     => '' !== $lead['email'] ? '<a href="' . esc_url( 'mailto:' . $lead['email'] ) . '">' . esc_html( $lead['email'] ) . '</a>' : '—',
            __( 'Phone', 'plug-chatbot' )     => '' !== $lead['phone'] ? '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $lead['phone'] ) ) . '">' . esc_html( $lead['phone'] ) . '</a>' : '—',
            __( 'Came from', 'plug-chatbot' ) => esc_html( nafcorp_leads_came_label( $lead, nafcorp_leads_channel_map( array( $lead ) ) )[1] ),
            __( 'Location', 'plug-chatbot' )  => esc_html( nafcorp_leads_location( $lead ) ),
            __( 'Page', 'plug-chatbot' )      => '' !== $lead['source_url'] ? '<span title="' . esc_attr( $lead['source_url'] ) . '">' . esc_html( nafcorp_app_path( $lead['source_url'] ) ) . '</span>' : '—',
            __( 'Captured', 'plug-chatbot' )  => esc_html( nafcorp_app_when( $lead['created_at'] ) ),
        );
        $hubspot_fact = function_exists( 'nafcorp_hubspot_lead_fact' ) ? nafcorp_hubspot_lead_fact( $lead['id'] ) : '';
        if ( '' !== $hubspot_fact ) {
            $facts_list[ __( 'HubSpot', 'plug-chatbot' ) ] = $hubspot_fact;
        }
        $ghl_fact = function_exists( 'nafcorp_ghl_lead_state' ) ? nafcorp_ghl_lead_state( $lead['id'] ) : '';
        if ( '' !== $ghl_fact ) {
            $facts_list[ __( 'GoHighLevel', 'plug-chatbot' ) ] = $ghl_fact;
        }
        ?>
        <div class="nafcorp-ld-backdrop" data-leads-close="<?php echo esc_url( $close_url ); ?>"></div>
        <aside class="nafcorp-ld-drawer" role="dialog" aria-modal="true" aria-labelledby="nafcorp-ld-title" data-leads-drawer>
            <header class="nafcorp-ld-drawer-head">
                <span class="nafcorp-ld-avatar is-large is-<?php echo esc_attr( abs( crc32( (string) ( $lead['email'] ? $lead['email'] : $lead['id'] ) ) ) % 8 ); ?>" aria-hidden="true"><?php echo esc_html( nafcorp_leads_initials( $lead ) ); ?></span>
                <div>
                    <h2 id="nafcorp-ld-title"><?php echo esc_html( $title ); ?></h2>
                    <p><?php echo wp_kses( nafcorp_leads_status_pill( $lead ), nafcorp_kses_ui_allowed() ); ?> <?php echo wp_kses( nafcorp_leads_band_pill( $lead ), nafcorp_kses_ui_allowed() ); ?></p>
                </div>
                <a class="nafcorp-ld-close" href="<?php echo esc_url( $close_url ); ?>" data-leads-close-link aria-label="<?php esc_attr_e( 'Close', 'plug-chatbot' ); ?>">&times;</a>
            </header>

            <div class="nafcorp-ld-drawer-body">
                <dl class="nafcorp-ld-facts">
                    <?php foreach ( $facts_list as $label => $value ) : ?>
                        <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo wp_kses( $value, nafcorp_kses_ui_allowed() ); ?></dd></div>
                    <?php endforeach; ?>
                </dl>

                <div class="nafcorp-ld-actions">
                    <?php
                    if ( 'qualified' !== $lead['status'] ) {
                        nafcorp_leads_status_form( $lead['id'], 'qualified', __( 'Mark qualified', 'plug-chatbot' ), $args, true );
                    }
                    if ( 'not_qualified' !== $lead['status'] ) {
                        nafcorp_leads_status_form( $lead['id'], 'not_qualified', __( 'Mark not qualified', 'plug-chatbot' ), $args );
                    }
                    if ( '' !== (string) $lead['qualification'] ) {
                        nafcorp_leads_status_form( $lead['id'], 'auto', __( 'Reset to automatic', 'plug-chatbot' ), $args );
                    }
                    ?>
                </div>

                <?php
                if ( $conversation ) {
                    nafcorp_ai_summary_render(
                        (int) $conversation['id'],
                        'nafcorp-ld-section',
                        static function () use ( $lead, $args ) {
                            ?>
                            <input type="hidden" name="action" value="nafcorp_app_lead_summary">
                            <input type="hidden" name="lead_id" value="<?php echo esc_attr( (int) $lead['id'] ); ?>">
                            <?php foreach ( array_merge( $args, array( 'lead' => (int) $lead['id'] ) ) as $k => $value ) : ?>
                                <input type="hidden" name="return_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $value ); ?>">
                            <?php endforeach; ?>
                            <?php
                            wp_nonce_field( 'nafcorp_app_lead_summary' );
                        }
                    );
                }
                nafcorp_visitor_appointments_render( nafcorp_visitor_appointments( (int) $lead['conversation_id'], (string) $lead['email'] ), 'nafcorp-ld-section' );
                ?>

                <section class="nafcorp-ld-section">
                    <h3><?php esc_html_e( 'Lead score', 'plug-chatbot' ); ?></h3>
                    <p class="nafcorp-ld-score"><?php echo wp_kses( nafcorp_leads_band_pill( $lead ), nafcorp_kses_ui_allowed() ); ?>
                        <?php if ( '' !== (string) $lead['qualification'] ) : ?>
                            <span class="nafcorp-ld-muted"><?php esc_html_e( 'Set by your team.', 'plug-chatbot' ); ?></span>
                        <?php endif; ?>
                    </p>
                    <?php if ( $reasons ) : ?>
                        <ul class="nafcorp-ld-reasons">
                            <?php foreach ( $reasons as $reason ) : ?>
                                <li><span><?php echo esc_html( $reason[0] ); ?></span><b>+<?php echo esc_html( number_format_i18n( $reason[1] ) ); ?></b></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php
                    $details = array_filter(
                        array(
                            __( 'Budget', 'plug-chatbot' )   => (string) $lead['budget'],
                            __( 'Timeline', 'plug-chatbot' ) => (string) $lead['timeline'],
                            __( 'Need', 'plug-chatbot' )     => (string) $lead['need'],
                        )
                    );
                    if ( $details ) :
                        ?>
                        <dl class="nafcorp-ld-facts is-compact">
                            <?php foreach ( $details as $label => $value ) : ?>
                                <div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>
                </section>

                <?php $lead_topics = array_values( array_filter( explode( ',', (string) $lead['topics'] ) ) ); ?>
                <?php if ( $lead_topics ) : ?>
                    <section class="nafcorp-ld-section">
                        <h3><?php esc_html_e( 'Asked about', 'plug-chatbot' ); ?></h3>
                        <p>
                            <?php foreach ( $lead_topics as $i => $topic ) : ?>
                                <span class="nafcorp-ld-topic<?php echo 0 === $i ? ' is-main' : ''; ?>"><?php echo esc_html( $topics[ $topic ]['label'] ?? $topic ); ?></span>
                            <?php endforeach; ?>
                        </p>
                    </section>
                <?php endif; ?>

                <?php if ( '' !== $key ) : ?>
                    <section class="nafcorp-ld-section">
                        <h3><?php esc_html_e( 'Remembered about this visitor', 'plug-chatbot' ); ?></h3>
                        <?php if ( $facts ) : ?>
                            <dl class="nafcorp-ld-facts is-compact">
                                <?php foreach ( $facts as $type => $fact ) : ?>
                                    <div><dt><?php echo esc_html( $fact_name[ $type ] ?? ucwords( str_replace( '_', ' ', $type ) ) ); ?></dt><dd><?php echo esc_html( nafcorp_memory_fact_display( $type, (string) $fact ) ); ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        <?php else : ?>
                            <p class="nafcorp-ld-muted"><?php esc_html_e( 'Nothing is remembered about this visitor.', 'plug-chatbot' ); ?></p>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Forget this visitor? Their remembered facts and the budget, timeline and need of their leads will be deleted.', 'plug-chatbot' ); ?>">
                            <input type="hidden" name="action" value="nafcorp_app_lead_forget">
                            <input type="hidden" name="lead_id" value="<?php echo esc_attr( (int) $lead['id'] ); ?>">
                            <?php foreach ( array_merge( $args, array( 'lead' => (int) $lead['id'] ) ) as $k => $value ) : ?>
                                <input type="hidden" name="return_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $value ); ?>">
                            <?php endforeach; ?>
                            <?php wp_nonce_field( 'nafcorp_app_lead_forget' ); ?>
                            <button type="submit" class="nafcorp-ui-btn nafcorp-ld-danger"><?php echo wp_kses( nafcorp_app_icon( 'trash', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Forget this visitor', 'plug-chatbot' ); ?></button>
                        </form>
                    </section>
                <?php endif; ?>

                <section class="nafcorp-ld-section">
                    <h3>
                        <?php
                        echo esc_html(
                            $messages
                                /* translators: %s: number of messages. */
                                ? sprintf( _n( 'Chat (%s message)', 'Chat (%s messages)', (int) $conversation['message_count'], 'plug-chatbot' ), number_format_i18n( (int) $conversation['message_count'] ) )
                                : __( 'Chat', 'plug-chatbot' )
                        );
                        ?>
                        <?php if ( $conversation ) : ?>
                            <a href="<?php echo esc_url( nafcorp_app_url( 'nafcorp-ai-intake-conversations', array( 'conversation' => (int) $conversation['id'] ) ) ); ?>"><?php esc_html_e( 'Open in Conversations', 'plug-chatbot' ); ?> &rarr;</a>
                        <?php endif; ?>
                    </h3>
                    <?php if ( $messages ) : ?>
                        <ol class="nafcorp-ld-chat">
                            <?php foreach ( $messages as $message ) : ?>
                                <li class="is-<?php echo esc_attr( $message['sender'] ); ?>">
                                    <span><?php echo esc_html( $senders[ $message['sender'] ] ?? $message['sender'] ); ?> · <?php echo esc_html( nafcorp_app_when( $message['created_at'] ) ); ?></span>
                                    <p><?php echo esc_html( $message['body'] ); ?></p>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    <?php else : ?>
                        <p class="nafcorp-ld-muted"><?php echo 'manual' === $lead['source'] ? esc_html__( 'This lead was added by hand, so there is no chat.', 'plug-chatbot' ) : esc_html__( 'The chat for this lead was not saved.', 'plug-chatbot' ); ?></p>
                    <?php endif; ?>
                </section>

                <section class="nafcorp-ld-section nafcorp-ld-delete">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-confirm="<?php esc_attr_e( 'Delete this lead? It moves to Recently deleted, where you can restore it for 30 days. The chat stays in Conversations.', 'plug-chatbot' ); ?>">
                        <input type="hidden" name="action" value="nafcorp_app_lead_delete">
                        <input type="hidden" name="lead_id" value="<?php echo esc_attr( (int) $lead['id'] ); ?>">
                        <?php foreach ( $args as $k => $value ) : ?>
                            <input type="hidden" name="return_<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( $value ); ?>">
                        <?php endforeach; ?>
                        <?php wp_nonce_field( 'nafcorp_app_lead_delete' ); ?>
                        <button type="submit" class="nafcorp-ui-btn nafcorp-ld-danger"><?php echo wp_kses( nafcorp_app_icon( 'trash', 13 ), nafcorp_kses_ui_allowed() ); ?> <?php esc_html_e( 'Delete lead', 'plug-chatbot' ); ?></button>
                    </form>
                </section>
            </div>
        </aside>
        <?php
    }
}

if ( ! function_exists( 'nafcorp_leads_page_assets' ) ) {
    function nafcorp_leads_page_assets() {
        $file = dirname( __DIR__, 2 ) . '/assets/js/admin-leads.js';
        $ver  = NAFCORP_AI_INTAKE_VERSION . ( is_readable( $file ) ? '.' . filemtime( $file ) : '' );
        wp_enqueue_script( 'nafcorp-admin-leads', NAFCORP_AI_INTAKE_URL . 'assets/js/admin-leads.js', array(), $ver, true );
        wp_localize_script(
            'nafcorp-admin-leads',
            'nafcorpLeads',
            array(
                /* translators: %s: number of selected leads. */
                'selected' => __( '%s selected', 'plug-chatbot' ),
                'none'     => __( 'Select leads to change them together', 'plug-chatbot' ),
            )
        );
    }
}

/* ------------------------------------------------------------------ actions */

if ( ! function_exists( 'nafcorp_leads_return_args' ) ) {
    /**
     * Filters posted back as return_* fields.
     */
    function nafcorp_leads_return_args() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
        $src  = nafcorp_post_return_args( array_merge( nafcorp_leads_fields(), array( 'paged' => 'int', 'lead' => 'int' ) ) );
        $args = nafcorp_leads_args( nafcorp_leads_filters( $src ) );
        if ( ! empty( $src['paged'] ) ) {
            $args['paged'] = absint( $src['paged'] );
        }
        if ( ! empty( $src['lead'] ) ) {
            $args['lead'] = absint( $src['lead'] );
        }
        return $args;
    }
}

if ( ! function_exists( 'nafcorp_leads_clean_ids' ) ) {
    /**
     * Positive, unique lead ids, at most 500.
     *
     * @return int[]
     */
    function nafcorp_leads_clean_ids( $ids ) {
        $out = array();
        foreach ( (array) $ids as $id ) {
            if ( is_scalar( $id ) && preg_match( '/^[1-9][0-9]{0,18}$/', (string) $id ) ) {
                $out[ (int) $id ] = (int) $id;
            }
        }
        return array_slice( array_values( $out ), 0, 500 );
    }
}

if ( ! function_exists( 'nafcorp_leads_set_status' ) ) {
    /**
     * Set leads to qualified / not_qualified (a team override) or back to
     * automatic.
     *
     * @param int[]  $ids    Lead ids.
     * @param string $status qualified | not_qualified | new | auto.
     * @return int Leads changed.
     */
    function nafcorp_leads_set_status( $ids, $status ) {
        global $wpdb;
        $ids = nafcorp_leads_clean_ids( $ids );
        if ( ! $ids || ! in_array( $status, array( 'qualified', 'not_qualified', 'new', 'auto' ), true ) ) {
            return 0;
        }
        $table   = nafcorp_table( 'leads' );
        $changed = 0;
        foreach ( $ids as $id ) {
            if ( 'auto' === $status ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $lead = $wpdb->get_row( $wpdb->prepare( 'SELECT name, email, phone FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
                if ( ! $lead ) {
                    continue;
                }
                $data = array( 'status' => nafcorp_lead_auto_status( $lead ), 'qualification' => '' );
            } else {
                $data = array( 'status' => $status, 'qualification' => $status );
            }
            $data['updated_at'] = nafcorp_now();
            $changed           += (int) (bool) $wpdb->update( $table, $data, array( 'id' => $id ), array( '%s', '%s', '%s' ), array( '%d' ) );
            if ( function_exists( 'nafcorp_memory_from_team' ) ) {
                nafcorp_memory_from_team( $id );
            }
        }
        return $changed;
    }
}

if ( ! function_exists( 'nafcorp_app_handle_lead_status' ) ) {
    function nafcorp_app_handle_lead_status() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_lead_status' );

        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        $status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        $notice  = nafcorp_leads_set_status( array( $lead_id ), $status ) ? 'lead_saved' : 'error';

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', array_merge( nafcorp_leads_return_args(), array( 'nafcorp_notice' => $notice ) ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_lead_status', 'nafcorp_app_handle_lead_status' );

if ( ! function_exists( 'nafcorp_app_handle_leads_bulk' ) ) {
    function nafcorp_app_handle_leads_bulk() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_leads_bulk' );

        $ids = isset( $_POST['ids'] ) ? nafcorp_leads_clean_ids( (array) wp_unslash( $_POST['ids'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned to positive integers.
        $do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

        if ( ! $ids ) {
            $notice = 'none_selected';
        } elseif ( 'csv' === $do ) {
            nafcorp_leads_send_csv( $ids, null );
        } elseif ( 'delete' === $do ) {
            // Kept in Recently deleted for 30 days.
            $moved = 0;
            foreach ( array_slice( $ids, 0, 200 ) as $lead_id ) {
                $moved += nafcorp_trash_lead( $lead_id ) ? 1 : 0;
            }
            $notice = $moved ? 'leads_deleted' : 'error';
        } else {
            $notice = nafcorp_leads_set_status( $ids, $do ) ? 'leads_saved' : 'error';
        }

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', array_merge( nafcorp_leads_return_args(), array( 'nafcorp_notice' => $notice ) ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_leads_bulk', 'nafcorp_app_handle_leads_bulk' );

if ( ! function_exists( 'nafcorp_app_handle_lead_delete' ) ) {
    /**
     * Delete one lead (kept in Recently deleted for 30 days).
     */
    function nafcorp_app_handle_lead_delete() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_lead_delete' );

        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        $trash   = $lead_id ? nafcorp_trash_lead( $lead_id ) : 0;
        $args    = nafcorp_leads_return_args();
        unset( $args['lead'] );
        $args['nafcorp_notice'] = $trash ? 'lead_deleted' : 'error';
        if ( $trash ) {
            $args['nafcorp_trash'] = $trash;
        }
        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', $args ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_lead_delete', 'nafcorp_app_handle_lead_delete' );

if ( ! function_exists( 'nafcorp_app_handle_lead_summary' ) ) {
    /**
     * Write or rewrite the AI summary of the lead's chat.
     */
    function nafcorp_app_handle_lead_summary() {
        global $wpdb;
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_lead_summary' );

        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $conv   = $lead_id ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT conversation_id FROM %i WHERE id = %d', nafcorp_table( 'leads' ), $lead_id ) ) : 0;
        $notice = $conv ? nafcorp_ai_summary_notice_for( nafcorp_ai_summary_write( $conv ) ) : 'error';

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', array_merge( nafcorp_leads_return_args(), array( 'nafcorp_notice' => $notice ) ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_lead_summary', 'nafcorp_app_handle_lead_summary' );

if ( ! function_exists( 'nafcorp_leads_add' ) ) {
    /**
     * Add a lead by hand.
     *
     * @param array $input name, email, phone, country, city, source_url, qualification ('' | new | qualified).
     * @return int|WP_Error New lead id.
     */
    function nafcorp_leads_add( $input ) {
        global $wpdb;
        $name   = substr( sanitize_text_field( (string) ( $input['name'] ?? '' ) ), 0, 191 );
        $email  = substr( sanitize_email( (string) ( $input['email'] ?? '' ) ), 0, 191 );
        $phone  = substr( sanitize_text_field( (string) ( $input['phone'] ?? '' ) ), 0, 40 );
        $url    = substr( esc_url_raw( (string) ( $input['source_url'] ?? '' ), array( 'http', 'https' ) ), 0, 500 );
        $nation = nafcorp_country_clean( (string) ( $input['country'] ?? '' ) );
        $city   = nafcorp_cut( sanitize_text_field( (string) ( $input['city'] ?? '' ) ), 100 );
        $choice = sanitize_key( (string) ( $input['qualification'] ?? '' ) );
        $raw    = trim( (string) ( $input['email'] ?? '' ) );

        if ( ( '' !== $raw && ! is_email( $email ) ) || ( '' === $email && '' === $phone ) ) {
            return new WP_Error( 'lead_invalid', 'invalid' );
        }

        $lead   = array( 'name' => $name, 'email' => $email, 'phone' => $phone );
        $choice = in_array( $choice, array( 'new', 'qualified' ), true ) ? $choice : '';
        $now    = nafcorp_now();
        $wpdb->insert(
            nafcorp_table( 'leads' ),
            array(
                'conversation_id' => 0,
                'name'            => $name,
                'email'           => $email,
                'phone'           => $phone,
                'source_url'      => $url,
                'source'          => 'manual',
                'capture_method'  => 'manual',
                'status'          => '' === $choice ? nafcorp_lead_auto_status( $lead ) : $choice,
                'qualification'   => $choice,
                'country'         => $nation,
                'city'            => $city,
                'created_at'      => $now,
                'updated_at'      => $now,
            ),
            array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );
        $id = (int) $wpdb->insert_id;
        if ( $id && function_exists( 'nafcorp_update_lead_score' ) ) {
            nafcorp_update_lead_score( $id );
        }
        return $id ? $id : new WP_Error( 'db', 'insert failed' );
    }
}

if ( ! function_exists( 'nafcorp_app_handle_lead_add' ) ) {
    function nafcorp_app_handle_lead_add() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_lead_add' );

        $id   = nafcorp_leads_add(
            nafcorp_post_fields(
                array(
                    'name'          => 'text',
                    'email'         => 'text',
                    'phone'         => 'text',
                    'country'       => 'key',
                    'city'          => 'text',
                    'source_url'    => 'text',
                    'qualification' => 'key',
                )
            )
        );
        $args = is_wp_error( $id ) ? array( 'nafcorp_notice' => 'lead_invalid' ) : array( 'nafcorp_notice' => 'lead_added', 'lead' => $id );

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', $args ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_lead_add', 'nafcorp_app_handle_lead_add' );

if ( ! function_exists( 'nafcorp_app_handle_lead_forget' ) ) {
    function nafcorp_app_handle_lead_forget() {
        global $wpdb;
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_lead_forget' );

        $lead_id = isset( $_POST['lead_id'] ) ? absint( $_POST['lead_id'] ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $key    = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT c.visitor_key FROM %i l INNER JOIN %i c ON c.id = l.conversation_id WHERE l.id = %d', nafcorp_table( 'leads' ), nafcorp_table( 'conversations' ), $lead_id ) );
        $notice = 'error';
        if ( '' !== $key && function_exists( 'nafcorp_memory_forget' ) ) {
            nafcorp_memory_forget( $key );
            if ( function_exists( 'nafcorp_update_lead_score' ) ) {
                nafcorp_update_lead_score( $lead_id );
            }
            $notice = 'lead_forgotten';
        }

        wp_safe_redirect( nafcorp_app_url( 'nafcorp-ai-intake-leads', array_merge( nafcorp_leads_return_args(), array( 'nafcorp_notice' => $notice ) ) ) );
        exit;
    }
}
add_action( 'admin_post_nafcorp_app_lead_forget', 'nafcorp_app_handle_lead_forget' );

if ( ! function_exists( 'nafcorp_app_csv_cell' ) ) {
    /**
     * A CSV cell that spreadsheet apps will not run as a formula.
     */
    function nafcorp_app_csv_cell( $value ) {
        $value = (string) $value;
        // A plain phone number such as +8801700000000 cannot run as a formula.
        if ( preg_match( '/^\+?[0-9][0-9 ()\-]*$/', $value ) ) {
            return $value;
        }
        if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
            $value = "'" . $value;
        }
        return $value;
    }
}

if ( ! function_exists( 'nafcorp_leads_send_csv' ) ) {
    /**
     * Stream leads as CSV: the selected ids, or everything matching the
     * filters (most recent 5000).
     *
     * @param int[]|null $ids     Selected leads, or null.
     * @param array|null $filters Filters when $ids is null.
     */
    function nafcorp_leads_send_csv( $ids, $filters ) {
        global $wpdb;
        $table = nafcorp_table( 'leads' );
        $cols  = 'id, name, email, phone, source, conversation_id, topics, status, qualification, score, budget, timeline, need, country, city, source_url, created_at';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        if ( null !== $ids ) {
            $ids   = nafcorp_leads_clean_ids( $ids );
            $marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            $leads = $ids ? $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM %i WHERE id IN ({$marks}) ORDER BY created_at DESC", array_merge( array( $table ), $ids ) ), ARRAY_A ) : array();
            $name  = 'plug-chatbot-leads-selected-';
        } else {
            $f                      = $filters ? $filters : nafcorp_leads_filters( array() );
            list( $where, $values ) = nafcorp_leads_where( $f );
            $order                  = nafcorp_leads_order_sql( $f );
            $leads                  = $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d", array_merge( array( $table ), $values, array( 5000 ) ) ), ARRAY_A );
            $name                   = 'plug-chatbot-leads-';
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        $statuses  = nafcorp_app_lead_statuses();
        $ch_map    = nafcorp_leads_channel_map( (array) $leads );
        $bot_map   = nafcorp_leads_bot_map( (array) $leads );
        $hs_synced = nafcorp_leads_hubspot_synced( wp_list_pluck( (array) $leads, 'id' ) );
        $topics    = nafcorp_dash_topics();
        $bands     = array(
            'hot'  => __( 'Hot', 'plug-chatbot' ),
            'warm' => __( 'Warm', 'plug-chatbot' ),
            'cold' => __( 'Cold', 'plug-chatbot' ),
        );

        nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name . wp_date( 'Y-m-d' ) . '.csv' ) . '"' );
        header( 'X-Content-Type-Options: nosniff' );

        $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
        fputcsv( $out, array( __( 'Name', 'plug-chatbot' ), __( 'Email', 'plug-chatbot' ), __( 'Phone', 'plug-chatbot' ), __( 'Chatbot', 'plug-chatbot' ), __( 'Company', 'plug-chatbot' ), __( 'Came from', 'plug-chatbot' ), __( 'Asked about', 'plug-chatbot' ), __( 'Status', 'plug-chatbot' ), __( 'Lead score', 'plug-chatbot' ), __( 'Score label', 'plug-chatbot' ), __( 'Budget', 'plug-chatbot' ), __( 'Timeline', 'plug-chatbot' ), __( 'Need', 'plug-chatbot' ), __( 'Country', 'plug-chatbot' ), __( 'City', 'plug-chatbot' ), __( 'Page', 'plug-chatbot' ), __( 'Captured', 'plug-chatbot' ), __( 'Completeness', 'plug-chatbot' ), __( 'Synced to HubSpot', 'plug-chatbot' ) ) );
        foreach ( (array) $leads as $lead ) {
            $labels = array();
            foreach ( array_filter( explode( ',', (string) $lead['topics'] ) ) as $topic ) {
                $labels[] = $topics[ $topic ]['label'] ?? $topic;
            }
            fputcsv(
                $out,
                array_map(
                    'nafcorp_app_csv_cell',
                    array(
                        $lead['name'],
                        $lead['email'],
                        $lead['phone'],
                        $bot_map[ (int) $lead['conversation_id'] ] ?? '',
                        nafcorp_leads_company( $lead['email'] ),
                        nafcorp_leads_came_label( $lead, $ch_map )[1],
                        implode( ', ', $labels ),
                        $statuses[ $lead['status'] ] ?? $lead['status'],
                        (int) $lead['score'],
                        $bands[ nafcorp_lead_band( (int) $lead['score'], (string) $lead['qualification'] ) ],
                        $lead['budget'],
                        $lead['timeline'],
                        $lead['need'],
                        nafcorp_country_name( (string) $lead['country'] ),
                        $lead['city'],
                        $lead['source_url'],
                        nafcorp_app_when( $lead['created_at'] ),
                        nafcorp_leads_completeness( $lead ) . '/4',
                        isset( $hs_synced[ (int) $lead['id'] ] ) ? __( 'Yes', 'plug-chatbot' ) : __( 'No', 'plug-chatbot' ),
                    )
                )
            );
        }
        fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream opened above for the download.
        exit;
    }
}

if ( ! function_exists( 'nafcorp_app_handle_leads_csv' ) ) {
    function nafcorp_app_handle_leads_csv() {
        nafcorp_app_require_cap();
        check_admin_referer( 'nafcorp_app_leads_csv' );
        nafcorp_leads_send_csv( null, nafcorp_leads_filters( nafcorp_get_fields( nafcorp_leads_fields() ) ) );
    }
}
add_action( 'admin_post_nafcorp_app_leads_csv', 'nafcorp_app_handle_leads_csv' );
