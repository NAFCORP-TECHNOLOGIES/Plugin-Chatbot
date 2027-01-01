<?php
/**
 * Appointments: settings, free times and bookings.
 *
 * Times are stored in UTC ('Y-m-d H:i:s'). Opening hours, days and labels
 * use the booking time zone from the settings.
 *
 * @package PlugChatBot
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ------------------------------------------------------------------ settings */

if ( ! function_exists( 'nafcorp_appt_choices' ) ) {
    /**
     * Allowed values for the select fields.
     *
     * @param string $field slot | buffer | notice | ahead | remind.
     * @return int[]
     */
    function nafcorp_appt_choices( $field ) {
        $choices = array(
            'slot'   => array( 10, 15, 20, 30, 45, 60 ),
            'buffer' => array( 0, 5, 10, 15, 30, 60 ),
            'notice' => array( 0, 1, 2, 4, 12, 24, 48 ),
            'ahead'  => array( 7, 14, 30, 45, 60 ),
            'remind' => array( 0, 2, 24, 48 ),
        );
        return $choices[ $field ] ?? array();
    }
}

if ( ! function_exists( 'nafcorp_appt_default_timezone' ) ) {
    /**
     * The business profile time zone, else the site's.
     *
     * @param array $settings Chatbot settings.
     * @return string
     */
    function nafcorp_appt_default_timezone( $settings = array() ) {
        $profile = isset( $settings['business_profile'] ) && is_array( $settings['business_profile'] ) ? $settings['business_profile'] : array();
        $tz      = (string) ( $profile['timezone'] ?? '' );
        if ( '' === $tz ) {
            $tz = wp_timezone_string();
        }
        return nafcorp_appt_valid_timezone( $tz ) ? $tz : 'UTC';
    }
}

if ( ! function_exists( 'nafcorp_appt_valid_timezone' ) ) {
    /**
     * A time zone name, or a "+06:00" offset as WordPress stores it.
     *
     * @param string $tz Value.
     * @return bool
     */
    function nafcorp_appt_valid_timezone( $tz ) {
        $tz = (string) $tz;
        if ( '' === $tz || strlen( $tz ) > 64 ) {
            return false;
        }
        return in_array( $tz, timezone_identifiers_list(), true ) || (bool) preg_match( '/^[+-](0\d|1[0-4]):[0-5]\d$/', $tz );
    }
}

if ( ! function_exists( 'nafcorp_appt_defaults' ) ) {
    /**
     * Starting values. A new calendar is open Monday to Friday, 9 to 5.
     *
     * @return array
     */
    function nafcorp_appt_defaults() {
        $hours = array();
        foreach ( array_keys( nafcorp_week_days() ) as $day ) {
            $hours[ $day ] = in_array( $day, array( 'sat', 'sun' ), true ) ? array() : array( array( 'open' => '09:00', 'close' => '17:00' ) );
        }
        return array(
            'enabled'          => false,
            'confirm_mode'     => 'approve',
            'timezone'         => '',
            'services'         => array(),
            'staff'            => array(),
            'default_minutes'  => 30,
            'hours'            => $hours,
            'slot_minutes'     => 30,
            'buffer_minutes'   => 0,
            'min_notice_hours' => 2,
            'days_ahead'       => 30,
            'closed_dates'     => array(),
            'ask_phone'        => false,
            'remind_hours'     => 24,
            'visitor_changes'  => true,
            'email_visitor'    => false,
            'email_team'       => false,
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_clean_name' ) ) {
    /**
     * A service or person name: one line, single spaces, 60 characters.
     *
     * @param string $name Raw.
     * @return string
     */
    function nafcorp_appt_clean_name( $name ) {
        $name = sanitize_text_field( (string) $name );
        $name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
        return nafcorp_cut( $name, 60 );
    }
}

if ( ! function_exists( 'nafcorp_appt_clean_text' ) ) {
    /**
     * Notes and reasons: plain text without control characters.
     *
     * @param string $text Raw.
     * @param int    $max  Characters.
     * @return string
     */
    function nafcorp_appt_clean_text( $text, $max ) {
        $text = sanitize_textarea_field( (string) $text );
        $text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text );
        return nafcorp_cut( trim( $text ), $max );
    }
}

if ( ! function_exists( 'nafcorp_appt_clean_hours' ) ) {
    /**
     * Weekly hours: up to 3 periods a day, sorted, no overlaps.
     *
     * @param mixed $raw day => [ {open, close} ].
     * @return array
     */
    function nafcorp_appt_clean_hours( $raw ) {
        $raw   = is_array( $raw ) ? $raw : array();
        $hours = array();
        foreach ( array_keys( nafcorp_week_days() ) as $day ) {
            $periods = array();
            foreach ( isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array() as $period ) {
                if ( ! is_array( $period ) ) {
                    continue;
                }
                $open  = nafcorp_clean_time( $period['open'] ?? '' );
                $close = nafcorp_clean_time( $period['close'] ?? '' );
                if ( '' !== $open && '' !== $close && '24:00' !== $open && $close > $open ) {
                    $periods[] = array( 'open' => $open, 'close' => $close );
                }
            }
            usort(
                $periods,
                static function ( $a, $b ) {
                    return strcmp( $a['open'], $b['open'] );
                }
            );
            $kept = array();
            foreach ( $periods as $period ) {
                $last = end( $kept );
                if ( $last && $period['open'] < $last['close'] ) {
                    continue; // Overlaps the one before.
                }
                $kept[] = $period;
                if ( count( $kept ) >= 3 ) {
                    break;
                }
            }
            $hours[ $day ] = $kept;
        }
        return $hours;
    }
}

if ( ! function_exists( 'nafcorp_appt_new_staff_id' ) ) {
    /**
     * A short, stable staff key for settings and bookings.
     *
     * @return string
     */
    function nafcorp_appt_new_staff_id() {
        return strtolower( wp_generate_password( 16, false, false ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_clean_staff' ) ) {
    /**
     * Clean the staff roster. IDs are assigned when settings are saved.
     *
     * @param mixed $raw Staff rows.
     * @return array
     */
    function nafcorp_appt_clean_staff( $raw ) {
        $raw   = is_array( $raw ) ? $raw : array();
        $staff = array();
        $ids   = array();
        $names = array();
        foreach ( $raw as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $id   = sanitize_key( (string) ( $row['id'] ?? '' ) );
            $name = nafcorp_appt_clean_name( $row['name'] ?? '' );
            $key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
            if ( ! preg_match( '/^[a-z0-9_-]{1,16}$/', $id ) || '' === $name || isset( $ids[ $id ] ) || isset( $names[ $key ] ) ) {
                continue;
            }
            $ids[ $id ]    = true;
            $names[ $key ] = true;
            $staff[]       = array(
                'id'           => $id,
                'name'         => $name,
                'active'       => ! empty( $row['active'] ),
                'custom_hours' => ! empty( $row['custom_hours'] ),
                'hours'        => nafcorp_appt_clean_hours( $row['hours'] ?? array() ),
            );
            if ( count( $staff ) >= 20 ) {
                break;
            }
        }
        return $staff;
    }
}

if ( ! function_exists( 'nafcorp_appt_staff_by_id' ) ) {
    /**
     * Find one configured staff member.
     *
     * @param array  $a  Normalized settings.
     * @param string $id Staff ID.
     * @return array|null
     */
    function nafcorp_appt_staff_by_id( $a, $id ) {
        $id = sanitize_key( (string) $id );
        foreach ( $a['staff'] ?? array() as $person ) {
            if ( $id === $person['id'] ) {
                return $person;
            }
        }
        return null;
    }
}

if ( ! function_exists( 'nafcorp_appt_active_staff' ) ) {
    /**
     * Staff members who can receive new bookings.
     *
     * @param array $a Normalized settings.
     * @return array
     */
    function nafcorp_appt_active_staff( $a ) {
        return array_values(
            array_filter(
                $a['staff'] ?? array(),
                static function ( $person ) {
                    return ! empty( $person['active'] );
                }
            )
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_clean_dates' ) ) {
    /**
     * Closed dates: real 'YYYY-MM-DD' dates, unique, sorted, at most 60.
     *
     * @param mixed $raw List or text with one date per line.
     * @return string[]
     */
    function nafcorp_appt_clean_dates( $raw ) {
        if ( ! is_array( $raw ) ) {
            $raw = preg_split( '/[\s,]+/', (string) $raw );
        }
        $dates = array();
        foreach ( $raw as $date ) {
            $date = trim( (string) $date );
            if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
                $dates[ $date ] = $date;
            }
        }
        ksort( $dates );
        return array_slice( array_values( $dates ), 0, 60 );
    }
}

if ( ! function_exists( 'nafcorp_appt_pick' ) ) {
    /**
     * An int from a list of choices, else the default.
     */
    function nafcorp_appt_pick( $value, $field, $default ) {
        $value = is_numeric( $value ) ? (int) $value : $default;
        return in_array( $value, nafcorp_appt_choices( $field ), true ) ? $value : $default;
    }
}

if ( ! function_exists( 'nafcorp_appt_normalize' ) ) {
    /**
     * Clean the appointment settings. Bad values fall back to the default.
     *
     * @param mixed $raw      Raw settings.
     * @param array $settings The chatbot settings (for the time zone default).
     * @return array
     */
    function nafcorp_appt_normalize( $raw, $settings = array() ) {
        $d   = nafcorp_appt_defaults();
        $raw = is_array( $raw ) ? $raw : array();

        $services = array();
        $seen     = array();
        foreach ( isset( $raw['services'] ) && is_array( $raw['services'] ) ? $raw['services'] : array() as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $name = nafcorp_appt_clean_name( $row['name'] ?? '' );
            $key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
            if ( '' === $name || isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $minutes      = isset( $row['minutes'] ) && is_numeric( $row['minutes'] ) ? (int) $row['minutes'] : 30;
            $services[]   = array(
                'name'    => $name,
                'minutes' => max( 10, min( 480, $minutes ) ),
            );
            if ( count( $services ) >= 10 ) {
                break;
            }
        }

        $default_minutes = isset( $raw['default_minutes'] ) && is_numeric( $raw['default_minutes'] ) ? (int) $raw['default_minutes'] : $d['default_minutes'];
        $tz              = (string) ( $raw['timezone'] ?? '' );

        $out = array(
            'enabled'          => ! empty( $raw['enabled'] ),
            'confirm_mode'     => 'auto' === ( $raw['confirm_mode'] ?? '' ) ? 'auto' : 'approve',
            'timezone'         => nafcorp_appt_valid_timezone( $tz ) ? $tz : nafcorp_appt_default_timezone( $settings ),
            'services'         => $services,
            'staff'            => nafcorp_appt_clean_staff( $raw['staff'] ?? array() ),
            'default_minutes'  => max( 10, min( 480, $default_minutes ) ),
            'hours'            => array_key_exists( 'hours', $raw ) ? nafcorp_appt_clean_hours( $raw['hours'] ) : $d['hours'],
            'slot_minutes'     => nafcorp_appt_pick( $raw['slot_minutes'] ?? null, 'slot', $d['slot_minutes'] ),
            'buffer_minutes'   => nafcorp_appt_pick( $raw['buffer_minutes'] ?? null, 'buffer', $d['buffer_minutes'] ),
            'min_notice_hours' => nafcorp_appt_pick( $raw['min_notice_hours'] ?? null, 'notice', $d['min_notice_hours'] ),
            'days_ahead'       => nafcorp_appt_pick( $raw['days_ahead'] ?? null, 'ahead', $d['days_ahead'] ),
            'closed_dates'     => nafcorp_appt_clean_dates( $raw['closed_dates'] ?? array() ),
            'ask_phone'        => ! empty( $raw['ask_phone'] ),
            'remind_hours'     => nafcorp_appt_pick( $raw['remind_hours'] ?? null, 'remind', $d['remind_hours'] ),
            'visitor_changes'  => array_key_exists( 'visitor_changes', $raw ) ? ! empty( $raw['visitor_changes'] ) : true,
            'email_visitor'    => ! empty( $raw['email_visitor'] ),
            'email_team'       => ! empty( $raw['email_team'] ),
        );
        return $out;
    }
}

if ( ! function_exists( 'nafcorp_appt_problems' ) ) {
    /**
     * Problems that stop booking from working.
     *
     * @param array $a Normalized settings.
     * @return string[]
     */
    function nafcorp_appt_problems( $a ) {
        $problems = array();
        $longest  = 0;
        foreach ( $a['hours'] as $periods ) {
            foreach ( $periods as $p ) {
                $longest = max( $longest, nafcorp_appt_minutes( $p['close'] ) - nafcorp_appt_minutes( $p['open'] ) );
            }
        }
        if ( 0 === $longest ) {
            $problems[] = __( 'No day is open. Add opening hours for at least one day.', 'plug-chatbot' );
            return $problems;
        }
        $longest_staff = $longest;
        if ( $a['staff'] ) {
            $active = nafcorp_appt_active_staff( $a );
            if ( ! $active ) {
                $problems[] = __( 'No staff member is active. Activate at least one staff member to take bookings.', 'plug-chatbot' );
                return $problems;
            }
            $longest_staff = 0;
            foreach ( $active as $person ) {
                foreach ( $a['hours'] as $day => $periods ) {
                    foreach ( $periods as $business_period ) {
                        if ( empty( $person['custom_hours'] ) ) {
                            $longest_staff = max( $longest_staff, nafcorp_appt_minutes( $business_period['close'] ) - nafcorp_appt_minutes( $business_period['open'] ) );
                            continue;
                        }
                        foreach ( $person['hours'][ $day ] ?? array() as $staff_period ) {
                            $open  = max( nafcorp_appt_minutes( $business_period['open'] ), nafcorp_appt_minutes( $staff_period['open'] ) );
                            $close = min( nafcorp_appt_minutes( $business_period['close'] ), nafcorp_appt_minutes( $staff_period['close'] ) );
                            $longest_staff = max( $longest_staff, $close - $open );
                        }
                    }
                }
            }
            if ( 0 === $longest_staff ) {
                $problems[] = __( 'No active staff member has hours within the business booking hours. Add individual hours or use the business schedule.', 'plug-chatbot' );
                return $problems;
            }
        }
        $lengths = $a['services'] ? wp_list_pluck( $a['services'], 'minutes', 'name' ) : array( __( 'An appointment', 'plug-chatbot' ) => $a['default_minutes'] );
        foreach ( $lengths as $name => $minutes ) {
            if ( $minutes > $longest ) {
                /* translators: 1: service name, 2: minutes. */
                $problems[] = sprintf( __( '%1$s takes %2$d minutes, longer than any opening period. Nobody can book it.', 'plug-chatbot' ), $name, $minutes );
            } elseif ( $minutes > $longest_staff ) {
                /* translators: 1: service name, 2: minutes. */
                $problems[] = sprintf( __( '%1$s takes %2$d minutes, longer than any active staff member\'s available period. Adjust staff hours or service length.', 'plug-chatbot' ), $name, $minutes );
            }
        }
        return $problems;
    }
}

if ( ! function_exists( 'nafcorp_appt_settings' ) ) {
    /**
     * The appointment settings of a chatbot template ('' = the live one).
     *
     * @param string $template_id Template id.
     * @return array Normalized settings.
     */
    function nafcorp_appt_settings( $template_id = '' ) {
        $active = (string) get_option( 'nafcorp_active_template', '' );
        if ( '' === $template_id || $template_id === $active ) {
            $settings = function_exists( 'nafcorp_live_settings_raw' ) ? nafcorp_live_settings_raw() : get_option( 'nafcorp_ai_intake_settings', array() );
        } else {
            $list     = get_option( 'nafcorp_templates', array() );
            $settings = is_array( $list ) && isset( $list[ $template_id ]['settings'] ) ? (array) $list[ $template_id ]['settings'] : array();
        }
        $settings = is_array( $settings ) ? $settings : array();
        return nafcorp_appt_normalize( $settings['appointments'] ?? array(), $settings );
    }
}

if ( ! function_exists( 'nafcorp_appt_ready' ) ) {
    /**
     * Whether visitors can book with these settings.
     *
     * @param array $a Normalized settings.
     * @return bool
     */
    function nafcorp_appt_ready( $a ) {
        return ! empty( $a['enabled'] ) && ! nafcorp_appt_problems( $a );
    }
}

/* ------------------------------------------------------------------ time */

if ( ! function_exists( 'nafcorp_appt_minutes' ) ) {
    /**
     * "09:30" into 570.
     */
    function nafcorp_appt_minutes( $time ) {
        $parts = explode( ':', (string) $time );
        return (int) $parts[0] * 60 + (int) ( $parts[1] ?? 0 );
    }
}

if ( ! function_exists( 'nafcorp_appt_tz' ) ) {
    /**
     * The booking time zone.
     *
     * @param array $a Settings.
     * @return DateTimeZone
     */
    function nafcorp_appt_tz( $a ) {
        try {
            return new DateTimeZone( (string) ( $a['timezone'] ?? 'UTC' ) );
        } catch ( Exception $e ) {
            return new DateTimeZone( 'UTC' );
        }
    }
}

if ( ! function_exists( 'nafcorp_appt_local_ts' ) ) {
    /**
     * Unix time of a local date and minute of the day, or 0 when that time
     * does not exist on that day (summer-time jump).
     *
     * @param string       $date   Y-m-d.
     * @param int          $minute Minutes from midnight (0-1440).
     * @param DateTimeZone $tz     Zone.
     * @return int
     */
    function nafcorp_appt_local_ts( $date, $minute, $tz ) {
        $day = DateTime::createFromFormat( '!Y-m-d', $date, $tz );
        if ( ! $day ) {
            return 0;
        }
        if ( $minute >= 1440 ) {
            $day->modify( '+1 day' );
            $minute -= 1440;
        }
        $hm  = sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
        $at  = DateTime::createFromFormat( '!Y-m-d H:i', $day->format( 'Y-m-d' ) . ' ' . $hm, $tz );
        if ( ! $at || $at->format( 'H:i' ) !== $hm ) {
            return 0;
        }
        return $at->getTimestamp();
    }
}

if ( ! function_exists( 'nafcorp_appt_local_date' ) ) {
    /**
     * The local date of a unix time.
     */
    function nafcorp_appt_local_date( $ts, $tz ) {
        $d = new DateTime( '@' . (int) $ts );
        $d->setTimezone( $tz );
        return $d->format( 'Y-m-d' );
    }
}

if ( ! function_exists( 'nafcorp_appt_add_days' ) ) {
    function nafcorp_appt_add_days( $date, $days ) {
        $d = DateTime::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
        $d->modify( ( $days >= 0 ? '+' : '' ) . (int) $days . ' days' );
        return $d->format( 'Y-m-d' );
    }
}

if ( ! function_exists( 'nafcorp_appt_window' ) ) {
    /**
     * First and last local day a visitor can book. The last day is
     * days_ahead days including today.
     *
     * @param array $a      Settings.
     * @param int   $now    Unix time.
     * @param int   $notice Seconds of notice.
     * @return array{0: string, 1: string}
     */
    function nafcorp_appt_window( $a, $now, $notice ) {
        $tz    = nafcorp_appt_tz( $a );
        $first = nafcorp_appt_local_date( $now + $notice, $tz );
        $last  = nafcorp_appt_add_days( nafcorp_appt_local_date( $now, $tz ), (int) $a['days_ahead'] - 1 );
        return array( $first, $last );
    }
}

if ( ! function_exists( 'nafcorp_appt_duration' ) ) {
    /**
     * Minutes for a service ('' = the default length).
     */
    function nafcorp_appt_duration( $a, $service ) {
        foreach ( $a['services'] as $row ) {
            if ( $row['name'] === $service ) {
                return (int) $row['minutes'];
            }
        }
        return (int) $a['default_minutes'];
    }
}

if ( ! function_exists( 'nafcorp_appt_match_service' ) ) {
    /**
     * The service the visitor means: exact (any case), then the one service
     * whose name contains the words, or the other way round. '' = none.
     *
     * @param array  $a    Settings.
     * @param string $text What the visitor or the AI wrote.
     * @return string
     */
    function nafcorp_appt_match_service( $a, $text ) {
        $text = strtolower( trim( (string) $text ) );
        if ( '' === $text ) {
            return '';
        }
        $hits = array();
        foreach ( $a['services'] as $row ) {
            $name = strtolower( $row['name'] );
            if ( $name === $text ) {
                return $row['name'];
            }
            if ( strlen( $text ) >= 3 && ( false !== strpos( $name, $text ) || false !== strpos( $text, $name ) ) ) {
                $hits[] = $row['name'];
            }
        }
        return 1 === count( $hits ) ? $hits[0] : '';
    }
}

/* ------------------------------------------------------------------ free times */

if ( ! function_exists( 'nafcorp_appt_busy' ) ) {
    /**
     * Bookings that hold time (waiting or booked) between two unix times.
     *
     * @param string $template_id Chatbot.
     * @param int    $from        Unix.
     * @param int    $to          Unix.
     * @param int    $exclude     Booking to leave out (when moving it).
     * @return array<int, array{id: int, start: int, end: int, staff: string}>
     */
    function nafcorp_appt_busy( $template_id, $from, $to, $exclude = 0 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT id, staff_id, starts_at, ends_at FROM %i WHERE template_id = %s AND status IN (%s, %s) AND starts_at < %s AND ends_at > %s AND id <> %d ORDER BY starts_at LIMIT 2000',
                nafcorp_table( 'appointments' ),
                (string) $template_id,
                'pending',
                'confirmed',
                gmdate( 'Y-m-d H:i:s', (int) $to ),
                gmdate( 'Y-m-d H:i:s', (int) $from ),
                (int) $exclude
            ),
            ARRAY_A
        );
        $busy = array();
        foreach ( (array) $rows as $row ) {
            $busy[] = array(
                'id'    => (int) $row['id'],
                'start' => (int) strtotime( $row['starts_at'] . ' UTC' ),
                'end'   => (int) strtotime( $row['ends_at'] . ' UTC' ),
                'staff' => (string) $row['staff_id'],
            );
        }
        return $busy;
    }
}

if ( ! function_exists( 'nafcorp_appt_overlaps' ) ) {
    /**
     * Whether a slot clashes with a busy booking, with the gap on both sides.
     *
     * @param int    $start  Unix.
     * @param int    $end    Unix.
     * @param array  $busy   From nafcorp_appt_busy().
     * @param int    $buffer Seconds.
     * @param string $staff  Person id ('' = the whole calendar).
     * @return bool
     */
    function nafcorp_appt_overlaps( $start, $end, $busy, $buffer, $staff = '' ) {
        foreach ( $busy as $b ) {
            // A booking without a person blocks everyone; a person's booking
            // only blocks that person.
            if ( '' !== $staff && '' !== $b['staff'] && $b['staff'] !== $staff ) {
                continue;
            }
            if ( $b['start'] - $buffer < $end && $b['end'] + $buffer > $start ) {
                return true;
            }
        }
        return false;
    }
}

if ( ! function_exists( 'nafcorp_appt_hours_for' ) ) {
    /**
     * Opening periods for a local date ('' person = the calendar's hours).
     *
     * @param array  $a     Settings.
     * @param string $date  Y-m-d.
     * @param string $staff Person id.
     * @return array
     */
    function nafcorp_appt_hours_for( $a, $date, $staff = '' ) {
        if ( in_array( $date, $a['closed_dates'], true ) ) {
            return array();
        }
        $day      = strtolower( gmdate( 'D', (int) strtotime( $date . ' 12:00 UTC' ) ) );
        $business = $a['hours'][ $day ] ?? array();
        if ( '' === $staff ) {
            return $business;
        }
        $person = nafcorp_appt_staff_by_id( $a, $staff );
        if ( ! $person || empty( $person['active'] ) ) {
            return array();
        }
        if ( empty( $person['custom_hours'] ) ) {
            return $business;
        }

        $hours = array();
        foreach ( $business as $business_period ) {
            foreach ( $person['hours'][ $day ] ?? array() as $staff_period ) {
                $open  = max( nafcorp_appt_minutes( $business_period['open'] ), nafcorp_appt_minutes( $staff_period['open'] ) );
                $close = min( nafcorp_appt_minutes( $business_period['close'] ), nafcorp_appt_minutes( $staff_period['close'] ) );
                if ( $open < $close ) {
                    $hours[] = array(
                        'open'  => sprintf( '%02d:%02d', intdiv( $open, 60 ), $open % 60 ),
                        'close' => sprintf( '%02d:%02d', intdiv( $close, 60 ), $close % 60 ),
                    );
                }
            }
        }
        usort(
            $hours,
            static function ( $a, $b ) {
                return strcmp( $a['open'], $b['open'] );
            }
        );
        return $hours;
    }
}

if ( ! function_exists( 'nafcorp_appt_free_on' ) ) {
    /**
     * Free start times on one local day.
     *
     * @param array  $a        Settings.
     * @param string $date     Y-m-d.
     * @param int    $duration Minutes.
     * @param array  $busy     Busy bookings.
     * @param int    $earliest Unix: nothing before this (now + notice).
     * @param string $staff    Person id ('' = the calendar).
     * @return int[] Unix start times.
     */
    function nafcorp_appt_free_on( $a, $date, $duration, $busy, $earliest, $staff = '' ) {
        $tz     = nafcorp_appt_tz( $a );
        $step   = max( 5, (int) $a['slot_minutes'] );
        $buffer = (int) $a['buffer_minutes'] * 60;
        $free   = array();
        foreach ( nafcorp_appt_hours_for( $a, $date, $staff ) as $period ) {
            $open  = nafcorp_appt_minutes( $period['open'] );
            $close = nafcorp_appt_minutes( $period['close'] );
            for ( $m = $open; $m + $duration <= $close; $m += $step ) {
                $start = nafcorp_appt_local_ts( $date, $m, $tz );
                if ( ! $start || $start < $earliest ) {
                    continue;
                }
                $end = $start + $duration * 60;
                if ( nafcorp_appt_overlaps( $start, $end, $busy, $buffer, $staff ) ) {
                    continue;
                }
                $free[] = $start;
            }
        }
        return $free;
    }
}

if ( ! function_exists( 'nafcorp_appt_spread' ) ) {
    /**
     * At most $max items spread evenly, first and last kept.
     */
    function nafcorp_appt_spread( $items, $max ) {
        $items = array_values( $items );
        $n     = count( $items );
        if ( $max < 1 ) {
            return array();
        }
        if ( $n <= $max || 1 === $max ) {
            return array_slice( $items, 0, $max );
        }
        $out = array();
        for ( $i = 0; $i < $max; $i++ ) {
            $out[] = $items[ (int) round( $i * ( $n - 1 ) / ( $max - 1 ) ) ];
        }
        return array_values( array_unique( $out ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_day_label' ) ) {
    function nafcorp_appt_day_label( $ts, $a ) {
        return wp_date( 'D j M', (int) $ts, nafcorp_appt_tz( $a ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_time_label' ) ) {
    function nafcorp_appt_time_label( $ts, $a ) {
        return wp_date( (string) get_option( 'time_format', 'g:i a' ), (int) $ts, nafcorp_appt_tz( $a ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_when_label' ) ) {
    /**
     * "Mon 15 Dec, 10:30 am".
     */
    function nafcorp_appt_when_label( $ts, $a ) {
        return nafcorp_appt_day_label( $ts, $a ) . ', ' . nafcorp_appt_time_label( $ts, $a );
    }
}

if ( ! function_exists( 'nafcorp_appt_zone_label' ) ) {
    /**
     * "Dhaka time", "UTC+6 time", "UTC+5:30 time" or "UTC time".
     */
    function nafcorp_appt_zone_label( $a ) {
        $tz = (string) $a['timezone'];
        if ( false !== strpos( $tz, '/' ) ) {
            $name = str_replace( '_', ' ', substr( $tz, strrpos( $tz, '/' ) + 1 ) );
        } elseif ( preg_match( '/^([+-])(\d{1,2}):?(\d{2})$/', $tz, $m ) ) {
            // WordPress stores offsets as "+06:00"; people read "UTC+6".
            $hours   = (int) $m[2];
            $minutes = (int) $m[3];
            $name    = 0 === $hours && 0 === $minutes ? 'UTC' : 'UTC' . $m[1] . $hours . ( $minutes ? ':' . $m[3] : '' );
        } else {
            $name = 'UTC';
        }
        /* translators: %s: city or UTC offset. */
        return sprintf( __( '%s time', 'plug-chatbot' ), $name );
    }
}

if ( ! function_exists( 'nafcorp_appt_find_free' ) ) {
    /**
     * Free times for the chat: up to $days days that have a free time, and
     * up to $per_day times a day. When a date is asked and it has free
     * times, only that day.
     *
     * @param array  $a           Settings.
     * @param string $template_id Chatbot.
     * @param array  $args        date, duration, staff ID, per_day, days, notice (seconds), exclude, now.
     * @return array<int, array{date: string, label: string, times: array}>
     */
    function nafcorp_appt_find_free( $a, $template_id, $args = array() ) {
        $now      = (int) ( $args['now'] ?? time() );
        $notice   = isset( $args['notice'] ) ? (int) $args['notice'] : (int) $a['min_notice_hours'] * HOUR_IN_SECONDS;
        $duration = max( 10, (int) ( $args['duration'] ?? $a['default_minutes'] ) );
        $per_day  = max( 1, (int) ( $args['per_day'] ?? 12 ) );
        $max_days = max( 1, (int) ( $args['days'] ?? 7 ) );
        $staff    = sanitize_key( (string) ( $args['staff'] ?? '' ) );
        $tz       = nafcorp_appt_tz( $a );

        list( $first, $last ) = nafcorp_appt_window( $a, $now, $notice );
        $asked                = isset( $args['date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['date'] ) ? (string) $args['date'] : '';
        $from                 = '' !== $asked && $asked > $first ? $asked : $first;
        if ( $from > $last ) {
            return array();
        }

        $buffer = (int) $a['buffer_minutes'] * 60;
        $start  = nafcorp_appt_local_ts( $from, 0, $tz );
        $end    = nafcorp_appt_local_ts( nafcorp_appt_add_days( $last, 1 ), 0, $tz );
        $busy   = nafcorp_appt_busy( $template_id, ( $start ? $start : $now ) - $buffer, ( $end ? $end : $now + 62 * DAY_IN_SECONDS ) + $buffer, (int) ( $args['exclude'] ?? 0 ) );

        if ( '' !== $staff ) {
            $person = nafcorp_appt_staff_by_id( $a, $staff );
            $people = $person && ! empty( $person['active'] ) ? array( $staff ) : array();
        } elseif ( $a['staff'] ) {
            $people = wp_list_pluck( nafcorp_appt_active_staff( $a ), 'id' );
        } else {
            $people = array( '' );
        }
        if ( ! $people ) {
            return array();
        }

        $days = array();
        for ( $date = $from; $date <= $last && count( $days ) < $max_days; $date = nafcorp_appt_add_days( $date, 1 ) ) {
            $by_start = array();
            foreach ( $people as $person ) {
                foreach ( nafcorp_appt_free_on( $a, $date, $duration, $busy, $now + $notice, (string) $person ) as $ts ) {
                    $by_start[ $ts ][] = (string) $person;
                }
            }
            if ( ! $by_start ) {
                continue;
            }
            ksort( $by_start );
            $times = array();
            $starts = array_keys( $by_start );
            if ( '' === $staff && $a['staff'] ) {
                $chosen = array();
                foreach ( $people as $person ) {
                    foreach ( $starts as $ts ) {
                        if ( in_array( $person, $by_start[ $ts ], true ) ) {
                            $chosen[ $ts ] = true;
                            break;
                        }
                    }
                    if ( count( $chosen ) >= $per_day ) {
                        break;
                    }
                }
                foreach ( nafcorp_appt_spread( $starts, $per_day ) as $ts ) {
                    if ( count( $chosen ) >= $per_day ) {
                        break;
                    }
                    $chosen[ $ts ] = true;
                }
                $chosen = array_keys( $chosen );
                sort( $chosen, SORT_NUMERIC );
            } else {
                $chosen = nafcorp_appt_spread( $starts, $per_day );
            }
            foreach ( $chosen as $ts ) {
                $times[] = array(
                    'start' => gmdate( 'Y-m-d\TH:i:s\Z', $ts ),
                    'time'  => wp_date( 'H:i', $ts, $tz ),
                    'label' => nafcorp_appt_time_label( $ts, $a ),
                    'staff' => array_values( array_filter( $by_start[ $ts ] ) ),
                );
            }
            $day = array(
                'date'  => $date,
                'label' => nafcorp_appt_day_label( nafcorp_appt_local_ts( $date, 720, $tz ), $a ),
                'times' => $times,
            );
            if ( '' !== $asked && $date === $asked ) {
                return array( $day );
            }
            $days[] = $day;
        }
        return $days;
    }
}

if ( ! function_exists( 'nafcorp_appt_slot_free' ) ) {
    /**
     * Whether a start time can still be booked.
     *
     * @param array  $a           Settings.
     * @param string $template_id Chatbot.
     * @param int    $start       Unix.
     * @param int    $duration    Minutes.
     * @param array  $opts        exclude, staff, hours (false = any time, for the team), notice, now.
     * @return bool
     */
    function nafcorp_appt_slot_free( $a, $template_id, $start, $duration, $opts = array() ) {
        $now    = (int) ( $opts['now'] ?? time() );
        $staff  = (string) ( $opts['staff'] ?? '' );
        $buffer = (int) $a['buffer_minutes'] * 60;
        $end    = $start + $duration * 60;
        $busy   = nafcorp_appt_busy( $template_id, $start - DAY_IN_SECONDS, $end + DAY_IN_SECONDS, (int) ( $opts['exclude'] ?? 0 ) );

        if ( isset( $opts['hours'] ) && false === $opts['hours'] ) {
            return ! nafcorp_appt_overlaps( $start, $end, $busy, 0, $staff );
        }

        $notice = isset( $opts['notice'] ) ? (int) $opts['notice'] : (int) $a['min_notice_hours'] * HOUR_IN_SECONDS;
        list( $first, $last ) = nafcorp_appt_window( $a, $now, $notice );
        $date                 = nafcorp_appt_local_date( $start, nafcorp_appt_tz( $a ) );
        if ( $date < $first || $date > $last ) {
            return false;
        }
        return in_array( (int) $start, nafcorp_appt_free_on( $a, $date, $duration, $busy, $now + $notice, $staff ), true );
    }
}

/* ------------------------------------------------------------------ bookings */

if ( ! function_exists( 'nafcorp_appt_statuses' ) ) {
    /**
     * Status => label.
     */
    function nafcorp_appt_statuses() {
        return array(
            'pending'   => __( 'Waiting for OK', 'plug-chatbot' ),
            'confirmed' => __( 'Booked', 'plug-chatbot' ),
            'completed' => __( 'Completed', 'plug-chatbot' ),
            'cancelled' => __( 'Cancelled', 'plug-chatbot' ),
            'no_show'   => __( 'Missed', 'plug-chatbot' ),
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_new_ref' ) ) {
    /**
     * "A-" and 8 easy-to-read characters.
     */
    function nafcorp_appt_new_ref() {
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $ref   = 'A-';
        for ( $i = 0; $i < 8; $i++ ) {
            $ref .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
        }
        return $ref;
    }
}

if ( ! function_exists( 'nafcorp_appt_parse_start' ) ) {
    /**
     * A start time from "2026-12-15T10:30:00Z" (UTC), or from a local date
     * and "10:30" in the booking zone. 0 when not valid.
     *
     * @param array  $a    Settings.
     * @param string $date Y-m-d or ISO time.
     * @param string $time H:i (with a local date).
     * @return int
     */
    function nafcorp_appt_parse_start( $a, $date, $time = '' ) {
        $date = trim( (string) $date );
        if ( preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}):(\d{2})(?::00)?Z$/', $date, $m ) ) {
            $ts = strtotime( $m[1] . ' ' . $m[2] . ':' . $m[3] . ':00 UTC' );
            return $ts ? (int) $ts : 0;
        }
        $time = nafcorp_clean_time( (string) $time );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || '' === $time || '24:00' === $time ) {
            return 0;
        }
        return nafcorp_appt_local_ts( $date, nafcorp_appt_minutes( $time ), nafcorp_appt_tz( $a ) );
    }
}

if ( ! function_exists( 'nafcorp_appt_lock' ) ) {
    /**
     * One booking at a time per chatbot calendar (MySQL named lock).
     *
     * @param string $template_id Chatbot.
     * @param bool   $release     Release instead of take.
     * @return bool
     */
    function nafcorp_appt_lock( $template_id, $release = false ) {
        global $wpdb;
        $name  = 'nafcorp_appt_' . md5( $wpdb->prefix . '|' . $template_id );
        $quiet = $wpdb->suppress_errors( true );
        if ( $release ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
            $wpdb->suppress_errors( $quiet );
            return true;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        $got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
        $wpdb->suppress_errors( $quiet );
        // Databases without named locks (such as SQLite) give no answer: book
        // without the lock (the time is still checked again before saving)
        // instead of refusing every booking.
        return null === $got || '1' === (string) $got;
    }
}

if ( ! function_exists( 'nafcorp_appt_upcoming_count' ) ) {
    /**
     * Upcoming waiting or booked appointments for a browser or an email.
     */
    function nafcorp_appt_upcoming_count( $template_id, $visitor_key, $email, $now ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE template_id = %s AND status IN (%s, %s) AND starts_at > %s AND ( ( visitor_key <> %s AND visitor_key = %s ) OR ( email <> %s AND email = %s ) )',
                nafcorp_table( 'appointments' ),
                (string) $template_id,
                'pending',
                'confirmed',
                gmdate( 'Y-m-d H:i:s', (int) $now ),
                '',
                (string) $visitor_key,
                '',
                (string) $email
            )
        );
    }
}

if ( ! defined( 'NAFCORP_APPT_MAX_UPCOMING' ) ) {
    define( 'NAFCORP_APPT_MAX_UPCOMING', 2 );
}

if ( ! function_exists( 'nafcorp_appt_create' ) ) {
    /**
     * Save a booking after checking the time is still free.
     *
     * Chat bookings must be inside opening hours, after the notice time and
     * at most 2 upcoming per browser or email. Team bookings can be at any
     * time and are always "booked", but still cannot clash.
     *
     * @param array $in template_id, conversation_id, visitor_key, service,
     *                  minutes (team only), start (unix), name, email, phone,
     *                  notes, staff_id, source (chat|team), now.
     * @return int|WP_Error Booking id.
     */
    function nafcorp_appt_create( $in ) {
        global $wpdb;
        $template_id = (string) ( $in['template_id'] ?? '' );
        $a           = isset( $in['settings'] ) ? $in['settings'] : nafcorp_appt_settings( $template_id );
        $team        = 'team' === ( $in['source'] ?? 'chat' );
        $now         = (int) ( $in['now'] ?? time() );
        $start       = (int) ( $in['start'] ?? 0 );

        $name  = nafcorp_cut( sanitize_text_field( (string) ( $in['name'] ?? '' ) ), 140 );
        $email = strtolower( sanitize_email( (string) ( $in['email'] ?? '' ) ) );
        $phone = nafcorp_cut( preg_replace( '/[^0-9+()\-. ]/', '', sanitize_text_field( (string) ( $in['phone'] ?? '' ) ) ), 40 );
        $notes = nafcorp_appt_clean_text( $in['notes'] ?? '', $team ? 1000 : 300 );

        if ( ! $team && ! $a['enabled'] ) {
            return new WP_Error( 'off', __( 'Booking is not available.', 'plug-chatbot' ) );
        }
        if ( mb_strlen( $name ) < 2 ) {
            return new WP_Error( 'name', __( 'A name is needed.', 'plug-chatbot' ) );
        }
        if ( ! $team && ( '' === $email || ! is_email( $email ) ) ) {
            return new WP_Error( 'email', __( 'A valid email is needed.', 'plug-chatbot' ) );
        }
        if ( '' !== $email && ! is_email( $email ) ) {
            return new WP_Error( 'email', __( 'That email does not look right.', 'plug-chatbot' ) );
        }
        if ( ! $team && $a['ask_phone'] && strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
            return new WP_Error( 'phone', __( 'A phone number is needed.', 'plug-chatbot' ) );
        }
        if ( $start <= 0 ) {
            return new WP_Error( 'time', __( 'Pick a day and time.', 'plug-chatbot' ) );
        }

        $service = nafcorp_appt_clean_name( (string) ( $in['service'] ?? '' ) );
        if ( ! $team ) {
            $matched = nafcorp_appt_match_service( $a, $service );
            if ( $a['services'] && '' === $matched ) {
                return new WP_Error( 'service', __( 'Pick one of the services.', 'plug-chatbot' ) );
            }
            $service  = $matched;
            $duration = nafcorp_appt_duration( $a, $service );
        } else {
            $minutes  = isset( $in['minutes'] ) && is_numeric( $in['minutes'] ) ? (int) $in['minutes'] : 0;
            $duration = $minutes > 0 ? max( 5, min( 480, $minutes ) ) : nafcorp_appt_duration( $a, $service );
        }

        $staff_id   = sanitize_key( (string) ( $in['staff_id'] ?? '' ) );
        $staff_name = '';
        $person     = '' !== $staff_id ? nafcorp_appt_staff_by_id( $a, $staff_id ) : null;
        if ( '' !== $staff_id && ( ! $person || empty( $person['active'] ) ) ) {
            return new WP_Error( 'staff', __( 'Choose an active staff member for this appointment.', 'plug-chatbot' ) );
        }
        if ( $a['staff'] && ! $person && ( ! $team || nafcorp_appt_active_staff( $a ) ) ) {
            return new WP_Error( 'staff', __( 'Choose a staff member before booking this appointment.', 'plug-chatbot' ) );
        }
        if ( $person ) {
            $staff_name = $person['name'];
        }

        if ( ! nafcorp_appt_lock( $template_id ) ) {
            return new WP_Error( 'busy', __( 'Please try again in a moment.', 'plug-chatbot' ) );
        }
        try {
            $opts = array(
                'staff' => $staff_id,
                'now'   => $now,
            );
            if ( $team ) {
                $opts['hours'] = false;
            }
            if ( ! nafcorp_appt_slot_free( $a, $template_id, $start, $duration, $opts ) ) {
                return new WP_Error( 'taken', __( 'That time was just taken. Please pick another time.', 'plug-chatbot' ) );
            }
            $visitor_key = (string) ( $in['visitor_key'] ?? '' );
            if ( ! $team && nafcorp_appt_upcoming_count( $template_id, $visitor_key, $email, $now ) >= NAFCORP_APPT_MAX_UPCOMING ) {
                return new WP_Error( 'too_many', __( 'You already have 2 upcoming appointments. Change or cancel one first.', 'plug-chatbot' ) );
            }

            $stamp = gmdate( 'Y-m-d H:i:s', $now );
            $row   = array(
                'template_id'     => substr( $template_id, 0, 20 ),
                'conversation_id' => (int) ( $in['conversation_id'] ?? 0 ),
                'visitor_key'     => substr( $visitor_key, 0, 32 ),
                'service'         => $service,
                'staff_id'        => $staff_id,
                'staff_name'      => $staff_name,
                'starts_at'       => gmdate( 'Y-m-d H:i:s', $start ),
                'ends_at'         => gmdate( 'Y-m-d H:i:s', $start + $duration * 60 ),
                'minutes'         => $duration,
                'status'          => ( $team || 'auto' === $a['confirm_mode'] ) ? 'confirmed' : 'pending',
                'source'          => $team ? 'team' : 'chat',
                'name'            => $name,
                'email'           => $email,
                'phone'           => $phone,
                'notes'           => $notes,
                'created_at'      => $stamp,
                'updated_at'      => $stamp,
            );
            for ( $try = 0; $try < 3; $try++ ) {
                $row['ref'] = nafcorp_appt_new_ref();
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
                if ( $wpdb->insert( nafcorp_table( 'appointments' ), $row ) ) {
                    $id = (int) $wpdb->insert_id;
                    do_action( 'nafcorp_appointment_created', $id, $row );
                    return $id;
                }
            }
            return new WP_Error( 'save', __( 'The appointment could not be saved.', 'plug-chatbot' ) );
        } finally {
            nafcorp_appt_lock( $template_id, true );
        }
    }
}

if ( ! function_exists( 'nafcorp_appt_get' ) ) {
    /**
     * One booking by id or reference.
     *
     * @param int|string $id Id or "A-…".
     * @return array|null
     */
    function nafcorp_appt_get( $id ) {
        global $wpdb;
        $table = nafcorp_table( 'appointments' );
        if ( is_string( $id ) && 0 === strpos( strtoupper( $id ), 'A-' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ref = %s', $table, strtoupper( $id ) ), ARRAY_A );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
        }
        if ( ! $row ) {
            return null;
        }
        $row['id']       = (int) $row['id'];
        $row['start_ts'] = (int) strtotime( $row['starts_at'] . ' UTC' );
        $row['end_ts']   = (int) strtotime( $row['ends_at'] . ' UTC' );
        return $row;
    }
}

if ( ! function_exists( 'nafcorp_appt_actions' ) ) {
    /**
     * Team actions: action => [ from statuses, to status, only after the start ].
     */
    function nafcorp_appt_actions() {
        return array(
            'accept'   => array( array( 'pending' ), 'confirmed', false ),
            'decline'  => array( array( 'pending' ), 'cancelled', false ),
            'cancel'   => array( array( 'pending', 'confirmed' ), 'cancelled', false ),
            'complete' => array( array( 'confirmed', 'no_show' ), 'completed', true ),
            'no_show'  => array( array( 'confirmed', 'completed' ), 'no_show', true ),
        );
    }
}

if ( ! function_exists( 'nafcorp_appt_set_status' ) ) {
    /**
     * Accept, decline, cancel, complete or mark missed. Only changes the row
     * when it is still in an allowed status.
     *
     * @param int    $id     Booking.
     * @param string $action Key of nafcorp_appt_actions().
     * @param string $reason Why (decline / cancel), 300 characters.
     * @param string $by     team | visitor.
     * @param int    $now    Unix.
     * @return true|WP_Error
     */
    function nafcorp_appt_set_status( $id, $action, $reason = '', $by = 'team', $now = null ) {
        global $wpdb;
        $now     = null === $now ? time() : (int) $now;
        $actions = nafcorp_appt_actions();
        if ( ! isset( $actions[ $action ] ) ) {
            return new WP_Error( 'action', __( 'Unknown action.', 'plug-chatbot' ) );
        }
        list( $from, $to, $after_start ) = $actions[ $action ];
        $row                             = nafcorp_appt_get( $id );
        if ( ! $row ) {
            return new WP_Error( 'missing', __( 'Appointment not found.', 'plug-chatbot' ) );
        }
        if ( $after_start && $row['start_ts'] > $now ) {
            return new WP_Error( 'early', __( 'This can only be marked after the appointment has started.', 'plug-chatbot' ) );
        }
        $reason = nafcorp_appt_clean_text( $reason, 300 );
        $stamp  = gmdate( 'Y-m-d H:i:s', $now );
        $place  = implode( ', ', array_fill( 0, count( $from ), '%s' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders and column names are built in code; every value goes through $wpdb->prepare().
        $done = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = %s, reason = %s, updated_at = %s WHERE id = %d AND status IN ({$place})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only %s placeholders.
                array_merge( array( nafcorp_table( 'appointments' ), $to, 'cancelled' === $to ? $reason : (string) $row['reason'], $stamp, (int) $row['id'] ), $from )
            )
        );
        if ( ! $done ) {
            return new WP_Error( 'status', __( 'This appointment was already changed. Reload to see it.', 'plug-chatbot' ) );
        }
        do_action( 'nafcorp_appointment_status', (int) $row['id'], $action, $by, $row );
        return true;
    }
}

if ( ! function_exists( 'nafcorp_appt_move' ) ) {
    /**
     * Move a waiting or booked appointment to a new start time. It keeps its
     * length. The team can move it to any free time; a visitor only inside
     * opening hours, and the status goes back to the confirm mode.
     *
     * @param int    $id    Booking.
     * @param int    $start New unix start.
     * @param string $by    team | visitor.
     * @param array  $opts  now, staff_id.
     * @return true|WP_Error
     */
    function nafcorp_appt_move( $id, $start, $by = 'team', $opts = array() ) {
        global $wpdb;
        $now = (int) ( $opts['now'] ?? time() );
        $row = nafcorp_appt_get( $id );
        if ( ! $row || ! in_array( $row['status'], array( 'pending', 'confirmed' ), true ) ) {
            return new WP_Error( 'status', __( 'Only waiting or booked appointments can be moved.', 'plug-chatbot' ) );
        }
        $a        = nafcorp_appt_settings( (string) $row['template_id'] );
        $team     = 'team' === $by;
        $duration = (int) $row['minutes'];
        $start    = (int) $start;
        if ( $start <= 0 ) {
            return new WP_Error( 'time', __( 'Pick a day and time.', 'plug-chatbot' ) );
        }
        if ( ! $team && $row['start_ts'] - $now < (int) $a['min_notice_hours'] * HOUR_IN_SECONDS ) {
            return new WP_Error( 'too_close', __( 'It is too close to the appointment to change it online. Please contact the business.', 'plug-chatbot' ) );
        }
        $staff_id = array_key_exists( 'staff_id', $opts ) ? sanitize_key( (string) $opts['staff_id'] ) : (string) $row['staff_id'];
        if ( $a['staff'] ) {
            if ( '' === $staff_id && ( ! $team || nafcorp_appt_active_staff( $a ) ) ) {
                return new WP_Error( 'staff', __( 'Choose an active staff member before moving this appointment.', 'plug-chatbot' ) );
            }
            $person = '' !== $staff_id ? nafcorp_appt_staff_by_id( $a, $staff_id ) : null;
            if ( '' !== $staff_id && ( ! $person || empty( $person['active'] ) ) ) {
                return new WP_Error( 'staff', __( 'Choose an active staff member before moving this appointment.', 'plug-chatbot' ) );
            }
            $staff_name = $person ? $person['name'] : '';
        } else {
            $staff_name = (string) $row['staff_name'];
        }
        $check_staff = $a['staff'] ? $staff_id : '';

        if ( ! nafcorp_appt_lock( (string) $row['template_id'] ) ) {
            return new WP_Error( 'busy', __( 'Please try again in a moment.', 'plug-chatbot' ) );
        }
        try {
            $check = array(
                'exclude' => (int) $row['id'],
                'staff'   => $check_staff,
                'now'     => $now,
            );
            if ( $team ) {
                $check['hours'] = false;
            }
            if ( ! nafcorp_appt_slot_free( $a, (string) $row['template_id'], $start, $duration, $check ) ) {
                return new WP_Error( 'taken', __( 'That time is not free. Please pick another time.', 'plug-chatbot' ) );
            }
            $status = $team ? (string) $row['status'] : ( 'auto' === $a['confirm_mode'] ? 'confirmed' : 'pending' );
            // The visitor's own changes are stamped (one change a minute).
            $changed = $team ? (string) $row['changed_at'] : gmdate( 'Y-m-d H:i:s', $now );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own table; WordPress has no API for it.
            $done = $wpdb->query(
                $wpdb->prepare(
                    'UPDATE %i SET starts_at = %s, ends_at = %s, staff_id = %s, staff_name = %s, status = %s, reminder_sent_at = NULL, changed_at = NULLIF(%s, %s), updated_at = %s WHERE id = %d AND status = %s AND starts_at = %s',
                    nafcorp_table( 'appointments' ),
                    gmdate( 'Y-m-d H:i:s', $start ),
                    gmdate( 'Y-m-d H:i:s', $start + $duration * 60 ),
                    $staff_id,
                    $staff_name,
                    $status,
                    $changed,
                    '',
                    gmdate( 'Y-m-d H:i:s', $now ),
                    (int) $row['id'],
                    (string) $row['status'],
                    (string) $row['starts_at']
                )
            );
            if ( ! $done ) {
                return new WP_Error( 'status', __( 'This appointment was already changed. Reload to see it.', 'plug-chatbot' ) );
            }
        } finally {
            nafcorp_appt_lock( (string) $row['template_id'], true );
        }
        do_action( 'nafcorp_appointment_moved', (int) $row['id'], $by, $row );
        return true;
    }
}
