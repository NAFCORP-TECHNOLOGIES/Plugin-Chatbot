<?php
/**
 * Appointment emails: the visitor hears when a booking is received,
 * accepted, declined, changed or cancelled, and gets a reminder before the
 * time. Each email has Add to calendar and a secure change or cancel link.
 * The team hears when a visitor books, changes or cancels.
 *
 * Both are switched on per chatbot in AI Builder, Appointments (default off).
 * Emails go out with wp_mail() from this site. Nothing is sent to another
 * service.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'NAFCORP_APPT_REMIND_BATCH' ) ) {
    define( 'NAFCORP_APPT_REMIND_BATCH', 50 );
}

/* ------------------------------------------------------------------ helpers */

if ( ! function_exists( 'nafcorp_appt_mail_token' ) ) {
    /**
     * Secret for the change or cancel link of one booking.
     *
     * @param array $row Booking.
     * @return string 32 hex characters.
     */
    function nafcorp_appt_mail_token( $row ) {
        return substr( hash_hmac( 'sha256', 'appt|' . (int) $row['id'] . '|' . (string) $row['ref'], wp_salt( 'auth' ) ), 0, 32 );
    }
}

if ( ! function_exists( 'nafcorp_appt_manage_url' ) ) {
    /**
     * Link to the visitor's own appointment page.
     *
     * @param array  $row    Booking.
     * @param string $action nafcorp_appt (page) | nafcorp_appt_ics (calendar file).
     * @return string
     */
    function nafcorp_appt_manage_url( $row, $action = 'nafcorp_appt' ) {
        return add_query_arg(
            array(
                'action' => 'nafcorp_appt_ics' === $action ? 'nafcorp_appt_ics' : 'nafcorp_appt',
                'a'      => (int) $row['id'],
                't'      => nafcorp_appt_mail_token( $row ),
            ),
            admin_url( 'admin-post.php' )
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_mail_title' ) ) {
    /**
     * "Haircut with Sam at Example Shop".
     *
     * @param array $row Booking.
     * @return string
     */
    function nafcorp_appt_mail_title( $row ) {
        $what = '' !== (string) $row['service'] ? (string) $row['service'] : __( 'Appointment', 'plug-chatbot' );
        /* translators: 1: service, 2: business name. */
        return sprintf( __( '%1$s at %2$s', 'plug-chatbot' ), $what, nafcorp_ticket_business_name() );
    }
}

if ( ! function_exists( 'nafcorp_appt_ics_text' ) ) {
    /**
     * Escape a value for an iCalendar line.
     *
     * @param string $text Text.
     * @return string
     */
    function nafcorp_appt_ics_text( $text ) {
        $text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $text );
        return str_replace( array( "\r\n", "\r", "\n" ), '\\n', $text );
    }
}

if ( ! function_exists( 'nafcorp_appt_ics_fold' ) ) {
    /**
     * Fold a line at 75 bytes without cutting a UTF-8 character.
     *
     * @param string $line Line.
     * @return string
     */
    function nafcorp_appt_ics_fold( $line ) {
        $out = '';
        $max = 75;
        while ( strlen( $line ) > $max ) {
            $cut = $max;
            while ( $cut > 1 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
                --$cut;
            }
            $out .= substr( $line, 0, $cut ) . "\r\n ";
            $line = substr( $line, $cut );
            $max  = 74; // The next line starts with a space.
        }
        return $out . $line;
    }
}

if ( ! function_exists( 'nafcorp_appt_ics_sequence' ) ) {
    /**
     * Calendar version number: seconds between booking and last change.
     *
     * @param array $row Booking.
     * @return int
     */
    function nafcorp_appt_ics_sequence( $row ) {
        $made    = isset( $row['created_at'] ) ? (int) strtotime( $row['created_at'] . ' UTC' ) : 0;
        $changed = isset( $row['updated_at'] ) ? (int) strtotime( $row['updated_at'] . ' UTC' ) : 0;
        return ( $made > 0 && $changed > $made ) ? min( $changed - $made, 2147483647 ) : 0;
    }
}

if ( ! function_exists( 'nafcorp_appt_ics' ) ) {
    /**
     * A calendar file (.ics) for one booking.
     *
     * @param array $row Booking (from nafcorp_appt_get()).
     * @return string
     */
    function nafcorp_appt_ics( $row ) {
        $host  = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        $notes = sprintf(
            /* translators: %s: booking reference. */
            __( 'Reference: %s', 'plug-chatbot' ),
            $row['ref']
        ) . "\n" . __( 'Change or cancel:', 'plug-chatbot' ) . ' ' . nafcorp_appt_manage_url( $row );
        $lines = array(
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Plug ChatBot//Appointments//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . strtolower( (string) $row['ref'] ) . '@' . ( '' !== $host ? $host : 'localhost' ),
            // A higher SEQUENCE tells calendars this is a newer copy of the same
            // event (moved or cancelled), so it is updated, not added again.
            'SEQUENCE:' . nafcorp_appt_ics_sequence( $row ),
            'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
            'DTSTART:' . gmdate( 'Ymd\THis\Z', (int) $row['start_ts'] ),
            'DTEND:' . gmdate( 'Ymd\THis\Z', (int) $row['end_ts'] ),
            'SUMMARY:' . nafcorp_appt_ics_text( nafcorp_appt_mail_title( $row ) ),
            'DESCRIPTION:' . nafcorp_appt_ics_text( $notes ),
            'URL:' . nafcorp_appt_ics_text( home_url( '/' ) ),
            'STATUS:' . ( 'cancelled' === $row['status'] ? 'CANCELLED' : ( 'confirmed' === $row['status'] ? 'CONFIRMED' : 'TENTATIVE' ) ),
            'END:VEVENT',
            'END:VCALENDAR',
        );
        return implode( "\r\n", array_map( 'nafcorp_appt_ics_fold', $lines ) ) . "\r\n";
    }
}

if ( ! function_exists( 'nafcorp_appt_google_url' ) ) {
    /**
     * "Add to Google Calendar" link. The visitor opens it; this site sends
     * nothing to Google.
     *
     * @param array $row Booking.
     * @return string
     */
    function nafcorp_appt_google_url( $row ) {
        return add_query_arg(
            array(
                'action'  => 'TEMPLATE',
                'text'    => rawurlencode( nafcorp_appt_mail_title( $row ) ),
                'dates'   => gmdate( 'Ymd\THis\Z', (int) $row['start_ts'] ) . '/' . gmdate( 'Ymd\THis\Z', (int) $row['end_ts'] ),
                /* translators: %s: booking reference. */
                'details' => rawurlencode( sprintf( __( 'Reference: %s', 'plug-chatbot' ), $row['ref'] ) . "\n" . nafcorp_appt_manage_url( $row ) ),
                'location' => rawurlencode( home_url( '/' ) ),
            ),
            'https://calendar.google.com/calendar/render'
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_team_emails' ) ) {
    /**
     * Team email addresses from Settings, Email & logs, or the site admin.
     *
     * @return string[]
     */
    function nafcorp_appt_team_emails() {
        $settings = get_option( 'nafcorp_ai_intake_settings', array() );
        $raw      = is_array( $settings ) ? ( $settings['admin_emails'] ?? array() ) : array();
        if ( is_string( $raw ) ) {
            $raw = preg_split( '/[\r\n,;]+/', $raw );
        }
        $list = array_values( array_filter( array_map( 'sanitize_email', array_map( 'trim', (array) $raw ) ), 'is_email' ) );
        if ( ! $list ) {
            $list = array( sanitize_email( (string) get_option( 'admin_email' ) ) );
        }
        $list = (array) apply_filters( 'nafcorp_appointment_team_emails', $list );
        return array_slice( array_values( array_unique( array_filter( array_map( 'sanitize_email', $list ), 'is_email' ) ) ), 0, 10 );
    }
}

if ( ! function_exists( 'nafcorp_appt_mail_skip' ) ) {
    /**
     * Never in the Playground, and only when the switch is on.
     *
     * @param array  $a    Settings.
     * @param string $kind email_visitor | email_team.
     * @return bool
     */
    function nafcorp_appt_mail_skip( $a, $kind ) {
        if ( function_exists( 'nafcorp_is_playground' ) && nafcorp_is_playground() ) {
            return true;
        }
        return empty( $a[ $kind ] );
    }
}

if ( ! function_exists( 'nafcorp_appt_mail_send' ) ) {
    /**
     * wp_mail with limits, and the calendar file attached when given.
     *
     * @param string|string[] $to      Address(es).
     * @param string          $subject Subject.
     * @param string[]        $lines   Body lines.
     * @param array           $limits  [ [ bucket, max ], ... ] per day.
     * @param string          $ics     Calendar file, or ''.
     * @param string          $ref     Booking reference, for the file name.
     * @return bool
     */
    function nafcorp_appt_mail_send( $to, $subject, $lines, $limits, $ics = '', $ref = '' ) {
        if ( ! nafcorp_rate_counters_allow( $limits, DAY_IN_SECONDS ) ) {
            return false;
        }
        $headers   = nafcorp_ticket_headers();
        $headers[] = 'Auto-Submitted: auto-generated';
        $attach    = null;
        if ( '' !== $ics ) {
            $name   = 'appointment-' . sanitize_file_name( strtolower( (string) $ref ) ) . '.ics';
            $attach = static function ( $mailer ) use ( $ics, $name ) {
                try {
                    $mailer->addStringAttachment( $ics, $name, 'base64', 'text/calendar' );
                } catch ( Exception $e ) {
                    unset( $e ); // The links in the email still work.
                }
            };
            add_action( 'phpmailer_init', $attach );
        }
        $sent = wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
        if ( $attach ) {
            remove_action( 'phpmailer_init', $attach );
        }
        return (bool) $sent;
    }
}

if ( ! function_exists( 'nafcorp_appt_detail_lines' ) ) {
    /**
     * When, service, with, reference.
     *
     * @param array $row Booking.
     * @param array $a   Settings.
     * @return string[]
     */
    function nafcorp_appt_detail_lines( $row, $a ) {
        $lines = array(
            /* translators: 1: day and time, 2: time zone. */
            sprintf( __( 'When: %1$s (%2$s)', 'plug-chatbot' ), nafcorp_appt_when_label( $row['start_ts'], $a ), nafcorp_appt_zone_label( $a ) ),
        );
        if ( '' !== (string) $row['service'] ) {
            /* translators: %s: service. */
            $lines[] = sprintf( __( 'Service: %s', 'plug-chatbot' ), $row['service'] );
        }
        if ( '' !== (string) ( $row['staff_name'] ?? '' ) ) {
            /* translators: %s: staff member. */
            $lines[] = sprintf( __( 'Staff member: %s', 'plug-chatbot' ), $row['staff_name'] );
        }
        /* translators: %d: minutes. */
        $lines[] = sprintf( __( 'Length: %d minutes', 'plug-chatbot' ), (int) $row['minutes'] );
        /* translators: %s: booking reference. */
        $lines[] = sprintf( __( 'Reference: %s', 'plug-chatbot' ), $row['ref'] );
        return $lines;
    }
}

/* ------------------------------------------------------------------ visitor */

if ( ! function_exists( 'nafcorp_appt_email_visitor' ) ) {
    /**
     * One email to the visitor.
     *
     * @param array  $row    Booking (fresh, from nafcorp_appt_get()).
     * @param string $kind   received | booked | accepted | declined | changed | cancelled | reminder.
     * @param string $by     team | visitor.
     * @param bool   $was_booked Confirmed before: the calendar file is sent again, marked cancelled.
     * @return bool Sent.
     */
    function nafcorp_appt_email_visitor( $row, $kind, $by = 'team', $was_booked = false ) {
        if ( ! $row || '' === (string) $row['email'] || ! is_email( $row['email'] ) ) {
            return false;
        }
        $a = nafcorp_appt_settings( (string) $row['template_id'] );
        if ( nafcorp_appt_mail_skip( $a, 'email_visitor' ) ) {
            return false;
        }
        $business = nafcorp_ticket_business_name();
        $when     = nafcorp_appt_when_label( $row['start_ts'], $a );
        $reason   = trim( (string) $row['reason'] );
        $live     = in_array( $row['status'], array( 'pending', 'confirmed' ), true ) && $row['end_ts'] > time();
        $booked   = 'confirmed' === $row['status'];

        switch ( $kind ) {
            case 'received':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'We got your booking request (%s)', 'plug-chatbot' ), $business );
                /* translators: %s: day and time. */
                $intro = sprintf( __( 'Thanks for your booking request for %s. We will email you again when it is confirmed.', 'plug-chatbot' ), $when );
                break;
            case 'booked':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'Your appointment is booked (%s)', 'plug-chatbot' ), $business );
                /* translators: %s: day and time. */
                $intro = sprintf( __( 'You are booked for %s. See you then!', 'plug-chatbot' ), $when );
                break;
            case 'accepted':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'Your appointment is confirmed (%s)', 'plug-chatbot' ), $business );
                /* translators: %s: day and time. */
                $intro = sprintf( __( 'Good news: your appointment for %s is confirmed.', 'plug-chatbot' ), $when );
                break;
            case 'declined':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'We could not take your booking (%s)', 'plug-chatbot' ), $business );
                /* translators: %s: day and time. */
                $intro = sprintf( __( 'Sorry, we could not take your booking for %s. Please pick another time on our website.', 'plug-chatbot' ), $when );
                break;
            case 'changed':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'Your appointment was changed (%s)', 'plug-chatbot' ), $business );
                $intro   = $booked
                    /* translators: %s: day and time. */
                    ? sprintf( __( 'Your appointment is now on %s.', 'plug-chatbot' ), $when )
                    /* translators: %s: day and time. */
                    : sprintf( __( 'Your appointment request is now for %s. We will email you again when it is confirmed.', 'plug-chatbot' ), $when );
                break;
            case 'cancelled':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'Your appointment is cancelled (%s)', 'plug-chatbot' ), $business );
                $intro   = 'visitor' === $by
                    /* translators: %s: day and time. */
                    ? sprintf( __( 'Your appointment for %s is cancelled, as you asked.', 'plug-chatbot' ), $when )
                    /* translators: %s: day and time. */
                    : sprintf( __( 'Sorry, your appointment for %s was cancelled.', 'plug-chatbot' ), $when );
                break;
            case 'reminder':
                /* translators: %s: business name. */
                $subject = sprintf( __( 'Reminder: your appointment (%s)', 'plug-chatbot' ), $business );
                /* translators: %s: day and time. */
                $intro = sprintf( __( 'This is a reminder of your appointment on %s.', 'plug-chatbot' ), $when );
                break;
            default:
                return false;
        }

        $lines = array(
            /* translators: %s: visitor first name. */
            sprintf( __( 'Hi %s,', 'plug-chatbot' ), strtok( (string) $row['name'], ' ' ) ),
            '',
            $intro,
            '',
        );
        $lines = array_merge( $lines, nafcorp_appt_detail_lines( $row, $a ) );
        if ( '' !== $reason && in_array( $kind, array( 'declined', 'cancelled' ), true ) && 'team' === $by ) {
            /* translators: %s: reason given by the team. */
            $lines[] = sprintf( __( 'Reason: %s', 'plug-chatbot' ), $reason );
        }

        $ics = '';
        if ( $booked && $live ) {
            $ics     = nafcorp_appt_ics( $row );
            $lines[] = '';
            $lines[] = __( 'Add to your calendar:', 'plug-chatbot' );
            /* translators: %s: link. */
            $lines[] = sprintf( __( 'Google Calendar: %s', 'plug-chatbot' ), nafcorp_appt_google_url( $row ) );
            /* translators: %s: link. */
            $lines[] = sprintf( __( 'Apple, Outlook and others: %s', 'plug-chatbot' ), nafcorp_appt_manage_url( $row, 'nafcorp_appt_ics' ) );
        } elseif ( $was_booked && 'cancelled' === $row['status'] ) {
            // Same event, marked cancelled: opening it removes it from the calendar.
            $ics     = nafcorp_appt_ics( $row );
            $lines[] = '';
            $lines[] = __( 'If you added it to your calendar, open the attached file to remove it.', 'plug-chatbot' );
        } elseif ( $was_booked && $live && 'changed' === $kind ) {
            // Moved and waiting for approval again: the same event at the new time, not yet confirmed.
            $ics     = nafcorp_appt_ics( $row );
            $lines[] = '';
            $lines[] = __( 'If you added it to your calendar, open the attached file to update the time.', 'plug-chatbot' );
        }
        if ( $live && ! empty( $a['visitor_changes'] ) ) {
            $lines[] = '';
            /* translators: %s: link. */
            $lines[] = sprintf( __( 'Need to change or cancel? %s', 'plug-chatbot' ), nafcorp_appt_manage_url( $row ) );
            $notice_hours = (int) $a['min_notice_hours'];
            if ( $notice_hours <= 0 ) {
                $lines[] = __( 'Changes online are possible until the appointment starts.', 'plug-chatbot' );
            } else {
                /* translators: %d: hours. */
                $lines[] = sprintf( _n( 'Changes online are possible until %d hour before the appointment.', 'Changes online are possible until %d hours before the appointment.', $notice_hours, 'plug-chatbot' ), $notice_hours );
            }
        }
        $lines[] = '';
        $lines[] = $business;
        $lines[] = home_url( '/' );

        $email = strtolower( (string) $row['email'] );
        return nafcorp_appt_mail_send(
            $email,
            $subject,
            $lines,
            array(
                array( 'appt_mail|' . md5( $email ), 20 ),
                array( 'appt_mail|site', 300 ),
            ),
            $ics,
            (string) $row['ref']
        );
    }
}

/* ------------------------------------------------------------------ team */

if ( ! function_exists( 'nafcorp_appt_email_team' ) ) {
    /**
     * Tell the team a visitor booked, changed or cancelled.
     *
     * @param array  $row  Booking (fresh).
     * @param string $kind new | changed | cancelled.
     * @param array  $old  Booking before the change (changed only).
     * @return bool Sent.
     */
    function nafcorp_appt_email_team( $row, $kind, $old = array() ) {
        if ( ! $row ) {
            return false;
        }
        $a = nafcorp_appt_settings( (string) $row['template_id'] );
        if ( nafcorp_appt_mail_skip( $a, 'email_team' ) ) {
            return false;
        }
        $to = nafcorp_appt_team_emails();
        if ( ! $to ) {
            return false;
        }
        $when = nafcorp_appt_when_label( $row['start_ts'], $a );
        switch ( $kind ) {
            case 'new':
                $subject = 'pending' === $row['status']
                    /* translators: 1: visitor name, 2: day and time. */
                    ? sprintf( __( 'New booking to approve: %1$s, %2$s', 'plug-chatbot' ), $row['name'], $when )
                    /* translators: 1: visitor name, 2: day and time. */
                    : sprintf( __( 'New booking: %1$s, %2$s', 'plug-chatbot' ), $row['name'], $when );
                break;
            case 'changed':
                /* translators: 1: visitor name, 2: day and time. */
                $subject = sprintf( __( 'Booking changed: %1$s, now %2$s', 'plug-chatbot' ), $row['name'], $when );
                break;
            case 'cancelled':
                /* translators: 1: visitor name, 2: day and time. */
                $subject = sprintf( __( 'Booking cancelled: %1$s, %2$s', 'plug-chatbot' ), $row['name'], $when );
                break;
            default:
                return false;
        }
        $lines = nafcorp_appt_detail_lines( $row, $a );
        if ( 'changed' === $kind && ! empty( $old['start_ts'] ) ) {
            /* translators: %s: day and time. */
            $lines[] = sprintf( __( 'Was: %s', 'plug-chatbot' ), nafcorp_appt_when_label( (int) $old['start_ts'], $a ) );
        }
        $lines[] = '';
        /* translators: %s: visitor name. */
        $lines[] = sprintf( __( 'Name: %s', 'plug-chatbot' ), $row['name'] );
        if ( '' !== (string) $row['email'] ) {
            /* translators: %s: email address. */
            $lines[] = sprintf( __( 'Email: %s', 'plug-chatbot' ), $row['email'] );
        }
        if ( '' !== (string) $row['phone'] ) {
            /* translators: %s: phone number. */
            $lines[] = sprintf( __( 'Phone: %s', 'plug-chatbot' ), $row['phone'] );
        }
        if ( '' !== (string) $row['notes'] ) {
            /* translators: %s: visitor notes. */
            $lines[] = sprintf( __( 'Notes: %s', 'plug-chatbot' ), $row['notes'] );
        }
        if ( 'cancelled' === $kind && '' !== trim( (string) $row['reason'] ) ) {
            /* translators: %s: reason. */
            $lines[] = sprintf( __( 'Reason: %s', 'plug-chatbot' ), $row['reason'] );
        }
        $lines[] = '';
        if ( 'new' === $kind && 'pending' === $row['status'] ) {
            $lines[] = __( 'This booking waits for your OK.', 'plug-chatbot' );
        }
        $page = defined( 'NAFCORP_APPT_PAGE' ) ? NAFCORP_APPT_PAGE : 'nafcorp-ai-intake-appointments';
        /* translators: %s: link. */
        $lines[] = sprintf( __( 'Open in Appointments: %s', 'plug-chatbot' ), admin_url( 'admin.php?page=' . $page . '&appointment=' . (int) $row['id'] ) );

        return nafcorp_appt_mail_send( $to, $subject, $lines, array( array( 'appt_team|site', 200 ) ) );
    }
}

/* ------------------------------------------------------------------ hooks */

if ( ! function_exists( 'nafcorp_appt_mail_on_created' ) ) {
    /**
     * A new booking from the chat or the team.
     *
     * @param int $id Booking.
     */
    function nafcorp_appt_mail_on_created( $id ) {
        $row = nafcorp_appt_get( (int) $id );
        if ( ! $row ) {
            return;
        }
        nafcorp_appt_email_visitor( $row, 'pending' === $row['status'] ? 'received' : 'booked' );
        if ( 'chat' === $row['source'] ) {
            nafcorp_appt_email_team( $row, 'new' );
        }
    }
}
add_action( 'nafcorp_appointment_created', 'nafcorp_appt_mail_on_created', 20 );

if ( ! function_exists( 'nafcorp_appt_mail_on_status' ) ) {
    /**
     * Accepted, declined or cancelled. Done and missed send nothing.
     *
     * @param int    $id     Booking.
     * @param string $action Action.
     * @param string $by     team | visitor.
     * @param array  $old    Booking before the change.
     */
    function nafcorp_appt_mail_on_status( $id, $action, $by = 'team', $old = array() ) {
        $map = array(
            'accept'  => 'accepted',
            'decline' => 'declined',
            'cancel'  => 'cancelled',
        );
        if ( ! isset( $map[ $action ] ) ) {
            return;
        }
        $row = nafcorp_appt_get( (int) $id );
        if ( ! $row ) {
            return;
        }
        nafcorp_appt_email_visitor( $row, $map[ $action ], $by, is_array( $old ) && 'confirmed' === ( $old['status'] ?? '' ) );
        if ( 'cancel' === $action && 'visitor' === $by ) {
            nafcorp_appt_email_team( $row, 'cancelled' );
        }
    }
}
add_action( 'nafcorp_appointment_status', 'nafcorp_appt_mail_on_status', 20, 4 );

if ( ! function_exists( 'nafcorp_appt_mail_on_moved' ) ) {
    /**
     * A new time.
     *
     * @param int    $id  Booking.
     * @param string $by  team | visitor.
     * @param array  $old Booking before the move.
     */
    function nafcorp_appt_mail_on_moved( $id, $by = 'team', $old = array() ) {
        $row = nafcorp_appt_get( (int) $id );
        if ( ! $row ) {
            return;
        }
        nafcorp_appt_email_visitor( $row, 'changed', $by, is_array( $old ) && 'confirmed' === ( $old['status'] ?? '' ) );
        if ( 'visitor' === $by ) {
            nafcorp_appt_email_team( $row, 'changed', (array) $old );
        }
    }
}
add_action( 'nafcorp_appointment_moved', 'nafcorp_appt_mail_on_moved', 20, 3 );

/* ------------------------------------------------------------------ reminders */

if ( ! function_exists( 'nafcorp_appt_remind_groups' ) ) {
    /**
     * Chatbots that send reminders, grouped by hours before.
     *
     * @return array<int, string[]> hours => template ids ('' = live).
     */
    function nafcorp_appt_remind_groups() {
        $groups = array();
        $active = (string) get_option( 'nafcorp_active_template', '' );
        $ids    = array( '' );
        if ( '' !== $active ) {
            $ids[] = $active;
        }
        $list = get_option( 'nafcorp_templates', array() );
        if ( is_array( $list ) ) {
            $ids = array_merge( $ids, array_slice( array_map( 'strval', array_keys( $list ) ), 0, 50 ) );
        }
        foreach ( array_unique( $ids ) as $tid ) {
            $a = nafcorp_appt_settings( $tid );
            if ( empty( $a['email_visitor'] ) || (int) $a['remind_hours'] <= 0 ) {
                continue;
            }
            $groups[ (int) $a['remind_hours'] ][] = substr( $tid, 0, 20 );
        }
        return $groups;
    }
}

if ( ! function_exists( 'nafcorp_appt_send_reminders' ) ) {
    /**
     * Hourly: one reminder per booked appointment, at most 50 a run. The
     * row is marked first, so a reminder is never sent twice.
     *
     * @param int|null $now Unix (tests).
     * @return int Reminders sent.
     */
    function nafcorp_appt_send_reminders( $now = null ) {
        global $wpdb;
        $now    = null === $now ? time() : (int) $now;
        $table  = nafcorp_table( 'appointments' );
        $budget = NAFCORP_APPT_REMIND_BATCH;
        $sent   = 0;
        foreach ( nafcorp_appt_remind_groups() as $hours => $tids ) {
            if ( $budget <= 0 ) {
                break;
            }
            $place = implode( ', ', array_fill( 0, count( $tids ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $ids = $wpdb->get_col(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per chatbot id.
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE status = 'confirmed' AND starts_at > %s AND starts_at <= %s AND reminder_sent_at IS NULL AND template_id IN ({$place}) ORDER BY starts_at LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %s placeholders.
                    array_merge( array( $table, gmdate( 'Y-m-d H:i:s', $now ), gmdate( 'Y-m-d H:i:s', $now + (int) $hours * HOUR_IN_SECONDS ) ), $tids, array( $budget ) )
                )
            );
            foreach ( (array) $ids as $id ) {
                --$budget;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
                $claimed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET reminder_sent_at = %s WHERE id = %d AND reminder_sent_at IS NULL', $table, gmdate( 'Y-m-d H:i:s', $now ), (int) $id ) );
                if ( ! $claimed ) {
                    continue;
                }
                $row = nafcorp_appt_get( (int) $id );
                // Booked inside the reminder time: the booking email was enough.
                if ( ! $row || (int) strtotime( $row['created_at'] . ' UTC' ) > $row['start_ts'] - (int) $hours * HOUR_IN_SECONDS ) {
                    continue;
                }
                if ( nafcorp_appt_email_visitor( $row, 'reminder' ) ) {
                    ++$sent;
                }
            }
        }
        return $sent;
    }
}
add_action( 'nafcorp_appt_reminders', 'nafcorp_appt_send_reminders' );

if ( ! function_exists( 'nafcorp_appt_schedule_reminders' ) ) {
    function nafcorp_appt_schedule_reminders() {
        if ( ! wp_next_scheduled( 'nafcorp_appt_reminders' ) ) {
            wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'nafcorp_appt_reminders' );
        }
    }
}
add_action( 'admin_init', 'nafcorp_appt_schedule_reminders' );

/* ------------------------------------------------------------------ visitor page */

if ( ! function_exists( 'nafcorp_appt_link_row' ) ) {
    /**
     * The booking of a link, or null.
     *
     * @return array|null
     */
    function nafcorp_appt_link_row() {
        // phpcs:disable WordPress.Security.NonceVerification -- the HMAC token in the link is the proof; POSTs also check a nonce.
        $id    = isset( $_REQUEST['a'] ) ? absint( $_REQUEST['a'] ) : 0;
        $token = isset( $_REQUEST['t'] ) ? sanitize_key( wp_unslash( $_REQUEST['t'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification
        $row = $id > 0 ? nafcorp_appt_get( $id ) : null;
        if ( ! $row || '' === $token || ! hash_equals( nafcorp_appt_mail_token( $row ), $token ) ) {
            return null;
        }
        return $row;
    }
}

if ( ! function_exists( 'nafcorp_appt_ics_download' ) ) {
    /**
     * The .ics file for "Apple, Outlook and others".
     */
    function nafcorp_appt_ics_download() {
        $row = nafcorp_appt_link_row();
        if ( ! $row ) {
            wp_die( esc_html__( 'This link is not valid.', 'plug-chatbot' ), esc_html__( 'Your appointment', 'plug-chatbot' ), array( 'response' => 404 ) );
        }
        nocache_headers();
        header( 'Content-Type: text/calendar; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="appointment-' . sanitize_file_name( strtolower( (string) $row['ref'] ) ) . '.ics"' );
        header( 'X-Content-Type-Options: nosniff' );
        echo nafcorp_appt_ics( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a text/calendar file, every value escaped for iCalendar.
        exit;
    }
}
add_action( 'admin_post_nopriv_nafcorp_appt_ics', 'nafcorp_appt_ics_download' );
add_action( 'admin_post_nafcorp_appt_ics', 'nafcorp_appt_ics_download' );

if ( ! function_exists( 'nafcorp_appt_link_can_change' ) ) {
    /**
     * Why the visitor cannot change it online, or '' when they can.
     *
     * @param array $row Booking.
     * @param array $a   Settings.
     * @return string
     */
    function nafcorp_appt_link_can_change( $row, $a ) {
        if ( ! in_array( $row['status'], array( 'pending', 'confirmed' ), true ) || $row['end_ts'] <= time() ) {
            return __( 'This appointment can no longer be changed.', 'plug-chatbot' );
        }
        if ( empty( $a['visitor_changes'] ) ) {
            return __( 'To change or cancel, please contact the business.', 'plug-chatbot' );
        }
        if ( $row['start_ts'] - time() < (int) $a['min_notice_hours'] * HOUR_IN_SECONDS ) {
            return __( 'It is too close to the appointment to change it online. Please contact the business.', 'plug-chatbot' );
        }
        return '';
    }
}

if ( ! function_exists( 'nafcorp_appt_link_out' ) ) {
    /**
     * Show the page and stop.
     *
     * @param string $html   Body.
     * @param int    $status HTTP status.
     */
    function nafcorp_appt_link_out( $html, $status = 200 ) {
        $allowed = array_merge(
            wp_kses_allowed_html( 'post' ),
            array(
                'form'     => array( 'method' => true, 'action' => true, 'style' => true ),
                'input'    => array( 'type' => true, 'name' => true, 'value' => true, 'id' => true, 'maxlength' => true, 'style' => true, 'placeholder' => true ),
                'button'   => array( 'type' => true, 'name' => true, 'value' => true, 'style' => true ),
                'label'    => array( 'for' => true, 'style' => true ),
                'fieldset' => array( 'style' => true ),
                'legend'   => array( 'style' => true ),
            )
        );
        wp_die( wp_kses( $html, $allowed ), esc_html__( 'Your appointment', 'plug-chatbot' ), array( 'response' => (int) $status ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_visitor_page' ) ) {
    /**
     * The change or cancel page. GET only shows; a POST button changes.
     */
    function nafcorp_appt_visitor_page() {
        $row = nafcorp_appt_link_row();
        if ( ! $row ) {
            nafcorp_appt_link_out( '<p>' . esc_html__( 'This link is not valid.', 'plug-chatbot' ) . '</p>', 404 );
        }
        $a    = nafcorp_appt_settings( (string) $row['template_id'] );
        $back = '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Back to the website', 'plug-chatbot' ) . '</a></p>';

        if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
            check_admin_referer( 'nafcorp_appt_' . (int) $row['id'] );
            $do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
            $start  = isset( $_POST['start'] ) ? absint( $_POST['start'] ) : 0;
            $reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
            $why    = nafcorp_appt_link_can_change( $row, $a );
            if ( '' !== $why ) {
                nafcorp_appt_link_out( '<p>' . esc_html( $why ) . '</p>' . $back, 400 );
            }
            if ( ! nafcorp_rate_counters_allow( array( array( 'appt_page|' . (int) $row['id'], 10 ) ), DAY_IN_SECONDS ) ) {
                nafcorp_appt_link_out( '<p>' . esc_html__( 'Too many tries. Please try again tomorrow.', 'plug-chatbot' ) . '</p>', 429 );
            }
            if ( ! empty( $row['changed_at'] ) && time() - (int) strtotime( $row['changed_at'] . ' UTC' ) < MINUTE_IN_SECONDS ) {
                nafcorp_appt_link_out( '<p>' . esc_html__( 'Please wait a minute before changing it again.', 'plug-chatbot' ) . '</p>' . $back, 429 );
            }
            if ( 'cancel' === $do ) {
                $done    = nafcorp_appt_set_status( (int) $row['id'], 'cancel', $reason, 'visitor' );
                /* translators: %s: booking reference. */
                $message = sprintf( __( 'Your appointment %s is cancelled.', 'plug-chatbot' ), $row['ref'] );
            } elseif ( 'move' === $do && $start > 0 ) {
                $done    = nafcorp_appt_move( (int) $row['id'], $start, 'visitor' );
                /* translators: 1: day and time, 2: time zone. */
                $message = sprintf( __( 'Your appointment is moved to %1$s (%2$s).', 'plug-chatbot' ), nafcorp_appt_when_label( $start, $a ), nafcorp_appt_zone_label( $a ) );
            } else {
                $done = new WP_Error( 'do', __( 'Please choose a new time or cancel.', 'plug-chatbot' ) );
            }
            if ( is_wp_error( $done ) ) {
                $again = '<p><a href="' . esc_url( nafcorp_appt_manage_url( $row ) ) . '">' . esc_html__( 'Try again', 'plug-chatbot' ) . '</a></p>';
                nafcorp_appt_link_out( '<p>' . esc_html( $done->get_error_message() ) . '</p>' . $again, 400 );
            }
            $fresh = nafcorp_appt_get( (int) $row['id'] );
            if ( $fresh && 'pending' === $fresh['status'] ) {
                $message .= ' ' . ( ! empty( $a['email_visitor'] ) ? __( 'The business will confirm the new time by email.', 'plug-chatbot' ) : __( 'The business will confirm the new time.', 'plug-chatbot' ) );
            }
            nafcorp_appt_link_out( '<h1>' . esc_html__( 'Done', 'plug-chatbot' ) . '</h1><p>' . esc_html( $message ) . '</p>' . $back );
        }

        $statuses = nafcorp_appt_statuses();
        $status   = $statuses[ $row['status'] ] ?? $row['status'];
        $html     = '<h1>' . esc_html( nafcorp_appt_mail_title( $row ) ) . '</h1><p>';
        foreach ( nafcorp_appt_detail_lines( $row, $a ) as $line ) {
            $html .= esc_html( $line ) . '<br>';
        }
        /* translators: %s: status, like Booked. */
        $html .= esc_html( sprintf( __( 'Status: %s', 'plug-chatbot' ), is_array( $status ) ? ( $status['label'] ?? $row['status'] ) : $status ) ) . '</p>';

        $why = nafcorp_appt_link_can_change( $row, $a );
        if ( '' !== $why ) {
            nafcorp_appt_link_out( $html . '<p>' . esc_html( $why ) . '</p>' . $back );
        }

        $btn    = 'display:inline-block;height:auto;min-height:0;margin:0 8px 8px 0;padding:8px 16px;font-size:14px;line-height:1.4;border-radius:8px;border:1px solid #c3c4c7;background:#fff;color:#1d2327;cursor:pointer;';
        $danger = 'display:inline-block;height:auto;min-height:0;margin:4px 0 0;padding:10px 20px;font-size:14px;line-height:1.4;border-radius:8px;border:1px solid #b32d2e;background:#b32d2e;color:#fff;cursor:pointer;';
        $open   = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
            . '<input type="hidden" name="action" value="nafcorp_appt">'
            . '<input type="hidden" name="a" value="' . esc_attr( (string) $row['id'] ) . '">'
            . '<input type="hidden" name="t" value="' . esc_attr( nafcorp_appt_mail_token( $row ) ) . '">'
            . wp_nonce_field( 'nafcorp_appt_' . (int) $row['id'], '_wpnonce', false, false );

        $days = nafcorp_appt_find_free(
            $a,
            (string) $row['template_id'],
            array(
                'duration' => (int) $row['minutes'],
                'service'  => (string) $row['service'],
                'exclude'  => (int) $row['id'], // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a booking id, not a WP_Query.
                'per_day'  => 8,
                'days'     => 5,
            )
        );
        $html .= '<h2>' . esc_html__( 'Change the time', 'plug-chatbot' ) . '</h2>';
        if ( $days ) {
            /* translators: %s: time zone. */
            $html .= '<p>' . esc_html( sprintf( __( 'Tap a new time (%s). It changes straight away.', 'plug-chatbot' ), nafcorp_appt_zone_label( $a ) ) ) . '</p>';
            $html .= $open . '<input type="hidden" name="do" value="move">';
            foreach ( $days as $day ) {
                $html .= '<p><strong>' . esc_html( $day['label'] ) . '</strong><br>';
                foreach ( $day['times'] as $time ) {
                    $ts = (int) strtotime( $time['start'] );
                    if ( $ts === (int) $row['start_ts'] ) {
                        continue;
                    }
                    $html .= '<button type="submit" name="start" value="' . esc_attr( (string) $ts ) . '" style="' . esc_attr( $btn ) . '">' . esc_html( $time['label'] ) . '</button>';
                }
                $html .= '</p>';
            }
            $html .= '</form>';
        } else {
            $html .= '<p>' . esc_html__( 'There are no other free times soon. Please contact the business.', 'plug-chatbot' ) . '</p>';
        }

        $html .= '<h2>' . esc_html__( 'Cancel', 'plug-chatbot' ) . '</h2>' . $open
            . '<input type="hidden" name="do" value="cancel">'
            . '<p><label for="nafcorp-appt-reason">' . esc_html__( 'Reason (optional)', 'plug-chatbot' ) . '</label><br>'
            . '<input type="text" id="nafcorp-appt-reason" name="reason" maxlength="300" style="width:100%;max-width:420px;padding:6px 8px;"></p>'
            . '<p><button type="submit" style="' . esc_attr( $danger ) . '">' . esc_html__( 'Cancel this appointment', 'plug-chatbot' ) . '</button></p></form>';

        nafcorp_appt_link_out( $html . $back );
    }
}
add_action( 'admin_post_nopriv_nafcorp_appt', 'nafcorp_appt_visitor_page' );
add_action( 'admin_post_nafcorp_appt', 'nafcorp_appt_visitor_page' );
