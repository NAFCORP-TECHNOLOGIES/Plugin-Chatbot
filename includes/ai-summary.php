<?php
/**
 * AI summary on tickets and leads (with Regenerate), and the visitor's
 * appointments in the Conversations, Tickets and Leads panels.
 *
 * The summary is written when someone on the team clicks the button (counts
 * toward the 20 AI summaries a day) and, if "Write an AI summary for each new
 * ticket" is on, automatically a few seconds after a ticket is made (up to 30
 * a day). Always with the business's own AI service. It is saved on the
 * conversation.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'nafcorp_ai_summary_get' ) ) {
    /**
     * The saved summary of a conversation.
     *
     * @param int $conversation_id Conversation.
     * @return array{summary: string, at: string}|null
     */
    function nafcorp_ai_summary_get( $conversation_id ) {
        global $wpdb;
        $conversation_id = absint( $conversation_id );
        if ( ! $conversation_id ) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT ai_summary, ai_summary_at FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), $conversation_id ), ARRAY_A );
        if ( ! $row || '' === trim( (string) $row['ai_summary'] ) ) {
            return null;
        }
        return array(
            'summary' => (string) $row['ai_summary'],
            'at'      => (string) $row['ai_summary_at'],
        );
    }
}

if ( ! function_exists( 'nafcorp_ai_summary_write' ) ) {
    /**
     * Write (or write again) the summary of a conversation and save it.
     *
     * @param int  $conversation_id Conversation.
     * @param bool $auto            Written automatically for a new ticket.
     * @return string|WP_Error The summary.
     */
    function nafcorp_ai_summary_write( $conversation_id, $auto = false ) {
        global $wpdb;
        $conversation_id = absint( $conversation_id );
        if ( ! $conversation_id || ! nafcorp_inbox_get( $conversation_id ) ) {
            return new WP_Error( 'empty', __( 'There is nothing to summarize yet.', 'plug-chatbot' ) );
        }
        $summary = nafcorp_inbox_summary_text( $conversation_id, $auto );
        if ( is_wp_error( $summary ) ) {
            return $summary;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $wpdb->update(
            nafcorp_table( 'conversations' ),
            array(
                'ai_summary'    => $summary,
                'ai_summary_at' => nafcorp_now(),
            ),
            array( 'id' => $conversation_id ),
            array( '%s', '%s' ),
            array( '%d' )
        );
        return $summary;
    }
}

if ( ! function_exists( 'nafcorp_ai_summary_is_stale' ) ) {
    /**
     * Whether the chat has new messages since its summary was written.
     *
     * @param int $conversation_id Conversation.
     * @return bool
     */
    function nafcorp_ai_summary_is_stale( $conversation_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT last_message_at, ai_summary_at FROM %i WHERE id = %d', nafcorp_table( 'conversations' ), absint( $conversation_id ) ), ARRAY_A );
        return $row && ! empty( $row['ai_summary_at'] ) && ! empty( $row['last_message_at'] ) && strcmp( (string) $row['last_message_at'], (string) $row['ai_summary_at'] ) > 0;
    }
}

if ( ! function_exists( 'nafcorp_ticket_auto_summary_on' ) ) {
    /**
     * "Write an AI summary for each new ticket" (AI Builder, on by default).
     */
    function nafcorp_ticket_auto_summary_on() {
        return (bool) nafcorp_setting( get_option( 'nafcorp_ai_intake_settings', array() ), 'ticket_auto_summary' );
    }
}

if ( ! function_exists( 'nafcorp_ticket_auto_summary_schedule' ) ) {
    /**
     * A few seconds after a ticket is made, write its summary in the
     * background so the visitor never waits for the AI.
     *
     * @param int $conversation_id Ticket conversation.
     */
    function nafcorp_ticket_auto_summary_schedule( $conversation_id ) {
        $conversation_id = absint( $conversation_id );
        if ( ! $conversation_id || ! nafcorp_ticket_auto_summary_on() || ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) ) {
            return;
        }
        $args = array( $conversation_id );
        if ( ! wp_next_scheduled( 'nafcorp_ticket_auto_summary', $args ) ) {
            wp_schedule_single_event( time() + 15, 'nafcorp_ticket_auto_summary', $args );
        }
    }
}
add_action( 'nafcorp_ticket_created', 'nafcorp_ticket_auto_summary_schedule', 30 );

if ( ! function_exists( 'nafcorp_ticket_auto_summary_run' ) ) {
    /**
     * Write the summary of a new ticket, unless one is already there or the
     * switch was turned off in the meantime.
     *
     * @param int $conversation_id Ticket conversation.
     */
    function nafcorp_ticket_auto_summary_run( $conversation_id ) {
        $conversation_id = absint( $conversation_id );
        if ( ! $conversation_id || ! nafcorp_ticket_auto_summary_on() || nafcorp_ai_summary_get( $conversation_id ) ) {
            return;
        }
        $result = nafcorp_ai_summary_write( $conversation_id, true );
        if ( is_wp_error( $result ) && function_exists( 'nafcorp_debug_log' ) ) {
            nafcorp_debug_log( 'Automatic ticket summary not written: ' . $result->get_error_code() );
        }
    }
}
add_action( 'nafcorp_ticket_auto_summary', 'nafcorp_ticket_auto_summary_run' );

if ( ! function_exists( 'nafcorp_ai_summary_notices' ) ) {
    /**
     * Notices for the summary button, by key.
     */
    function nafcorp_ai_summary_notices() {
        return array(
            'summary_saved'  => array( 'success', __( 'AI summary written.', 'plug-chatbot' ) ),
            'summary_empty'  => array( 'error', __( 'There is nothing to summarize yet.', 'plug-chatbot' ) ),
            'summary_limit'  => array( 'error', __( 'You have made 20 AI summaries today. Try again tomorrow.', 'plug-chatbot' ) ),
            'summary_failed' => array( 'error', __( 'Your AI service could not write the summary. Check the AI on the Settings page, then try again.', 'plug-chatbot' ) ),
        );
    }
}

if ( ! function_exists( 'nafcorp_ai_summary_notice_for' ) ) {
    /**
     * Notice key for the result of nafcorp_ai_summary_write().
     *
     * @param string|WP_Error $result Result.
     */
    function nafcorp_ai_summary_notice_for( $result ) {
        if ( ! is_wp_error( $result ) ) {
            return 'summary_saved';
        }
        $code = $result->get_error_code();
        return in_array( $code, array( 'empty', 'limit' ), true ) ? 'summary_' . $code : 'summary_failed';
    }
}

if ( ! function_exists( 'nafcorp_ai_summary_render' ) ) {
    /**
     * The "AI summary" block with its Write / Regenerate button.
     *
     * @param int      $conversation_id Conversation.
     * @param string   $class           Wrapper class.
     * @param callable $hidden          Prints the form's hidden fields and nonce.
     */
    function nafcorp_ai_summary_render( $conversation_id, $class, $hidden ) {
        $row = nafcorp_ai_summary_get( $conversation_id );
        ?>
        <section class="<?php echo esc_attr( $class ); ?> nafcorp-ai-summary">
            <h3><?php esc_html_e( 'AI summary', 'plug-chatbot' ); ?></h3>
            <?php if ( $row ) : ?>
                <p class="nafcorp-ai-summary-text"><?php echo nl2br( esc_html( $row['summary'] ) ); ?></p>
                <?php if ( nafcorp_ai_summary_is_stale( $conversation_id ) ) : ?>
                    <p class="nafcorp-ai-summary-stale" role="status"><?php esc_html_e( 'There are new messages since this summary. Regenerate it to include them.', 'plug-chatbot' ); ?></p>
                <?php endif; ?>
                <p class="nafcorp-ai-summary-foot">
                    <?php
                    /* translators: %s: date and time. */
                    echo esc_html( sprintf( __( 'Written by your AI service on %s. Check important details in the chat.', 'plug-chatbot' ), nafcorp_app_when( $row['at'] ) ) );
                    ?>
                </p>
            <?php else : ?>
                <p class="nafcorp-ai-summary-foot"><?php esc_html_e( 'A short summary of what the visitor wanted, written by your AI service.', 'plug-chatbot' ); ?></p>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php call_user_func( $hidden ); ?>
                <button type="submit" class="nafcorp-ui-btn"><?php echo wp_kses( nafcorp_app_icon( 'sparkles', 14 ), nafcorp_kses_ui_allowed() ); ?> <?php echo $row ? esc_html__( 'Regenerate', 'plug-chatbot' ) : esc_html__( 'Write a summary', 'plug-chatbot' ); ?></button>
            </form>
        </section>
        <?php
    }
}

/* ------------------------------------------------------------------ appointments in panels */

if ( ! function_exists( 'nafcorp_visitor_appointments' ) ) {
    /**
     * Appointments booked in this chat or with this email, newest first.
     *
     * @param int    $conversation_id Conversation (0 for none).
     * @param string $email           Email ('' for none).
     * @param int    $limit           Max rows (1-10).
     * @return array[]
     */
    function nafcorp_visitor_appointments( $conversation_id, $email, $limit = 5 ) {
        global $wpdb;
        $table = nafcorp_table( 'appointments' );
        $limit = max( 1, min( 10, (int) $limit ) );
        $email = sanitize_email( (string) $email );
        $rows  = array();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( (int) $conversation_id > 0 ) {
            foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, template_id, service, staff_name, starts_at, ends_at, status, source FROM %i WHERE conversation_id = %d ORDER BY starts_at DESC LIMIT %d', $table, (int) $conversation_id, $limit ), ARRAY_A ) as $row ) {
                $rows[ (int) $row['id'] ] = $row;
            }
        }
        if ( '' !== $email ) {
            foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, template_id, service, staff_name, starts_at, ends_at, status, source FROM %i WHERE email = %s ORDER BY starts_at DESC LIMIT %d', $table, $email, $limit ), ARRAY_A ) as $row ) {
                $rows[ (int) $row['id'] ] = $row;
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        usort(
            $rows,
            static function ( $a, $b ) {
                return strcmp( $b['starts_at'], $a['starts_at'] );
            }
        );
        foreach ( $rows as &$row ) {
            $row['start_ts'] = (int) strtotime( $row['starts_at'] . ' UTC' );
            $row['end_ts']   = (int) strtotime( $row['ends_at'] . ' UTC' );
        }
        unset( $row );
        return array_slice( $rows, 0, $limit );
    }
}

if ( ! function_exists( 'nafcorp_visitor_appointments_render' ) ) {
    /**
     * "Appointments" block: when, what and status, with a link to each one.
     *
     * @param array[] $rows  From nafcorp_visitor_appointments().
     * @param string  $class Wrapper class.
     */
    function nafcorp_visitor_appointments_render( $rows, $class ) {
        if ( ! $rows || ! function_exists( 'nafcorp_appt_statuses' ) ) {
            return;
        }
        $statuses = nafcorp_appt_statuses();
        $classes  = array(
            'pending'   => 'is-waiting',
            'confirmed' => 'is-booked',
            'completed' => 'is-done',
            'cancelled' => 'is-cancelled',
            'no_show'   => 'is-missed',
        );
        $page     = defined( 'NAFCORP_APPT_PAGE' ) ? NAFCORP_APPT_PAGE : 'nafcorp-ai-intake-appointments';
        ?>
        <section class="<?php echo esc_attr( $class ); ?> nafcorp-visitor-appts">
            <h3><?php esc_html_e( 'Appointments', 'plug-chatbot' ); ?></h3>
            <ul>
                <?php foreach ( $rows as $row ) : ?>
                    <?php
                    $a    = nafcorp_appt_settings( (string) $row['template_id'] );
                    $what = trim( implode( ' · ', array_filter( array( (string) $row['service'], (string) $row['staff_name'] ) ) ) );
                    ?>
                    <li>
                        <a href="<?php echo esc_url( nafcorp_app_url( $page, array( 'tab' => 'all', 'appointment' => (int) $row['id'] ) ) ); ?>">
                            <b><?php echo esc_html( nafcorp_appt_when_label( $row['start_ts'], $a ) ); ?></b>
                            <?php if ( '' !== $what ) : ?>
                                <span><?php echo esc_html( $what ); ?></span>
                            <?php endif; ?>
                        </a>
                        <span class="nafcorp-tk-pill <?php echo esc_attr( $classes[ $row['status'] ] ?? '' ); ?>"><?php echo esc_html( $statuses[ $row['status'] ] ?? $row['status'] ); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
    }
}
