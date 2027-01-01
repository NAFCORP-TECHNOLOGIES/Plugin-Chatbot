<?php
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
    private $code;

    public function __construct( $code, $message = '' ) {
        $this->code = $code;
    }

    public function get_error_code() {
        return $this->code;
    }
}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function __( $text, $domain = '' ) {
    return $text;
}

function add_action() {}

function sanitize_text_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}

function sanitize_textarea_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}

function sanitize_key( $value ) {
    return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function sanitize_email( $value ) {
    return filter_var( (string) $value, FILTER_SANITIZE_EMAIL );
}

function is_email( $value ) {
    return false !== filter_var( (string) $value, FILTER_VALIDATE_EMAIL );
}

function wp_rand( $min, $max ) {
    return $min;
}

function nafcorp_cut( $value, $max ) {
    return substr( (string) $value, 0, (int) $max );
}

function nafcorp_clean_time( $value ) {
    $value = (string) $value;
    return preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
}

function nafcorp_week_days() {
    return array(
        'mon' => 'Monday',
        'tue' => 'Tuesday',
        'wed' => 'Wednesday',
        'thu' => 'Thursday',
        'fri' => 'Friday',
        'sat' => 'Saturday',
        'sun' => 'Sunday',
    );
}

function wp_timezone_string() {
    return 'UTC';
}

function wp_list_pluck( $list, $field, $index_key = null ) {
    $out = array();
    foreach ( $list as $item ) {
        if ( ! is_array( $item ) || ! array_key_exists( $field, $item ) ) {
            continue;
        }
        if ( null === $index_key ) {
            $out[] = $item[ $field ];
        } elseif ( isset( $item[ $index_key ] ) ) {
            $out[ $item[ $index_key ] ] = $item[ $field ];
        }
    }
    return $out;
}

function wp_date( $format, $timestamp, $timezone = null ) {
    $date = new DateTime( '@' . (int) $timestamp );
    $date->setTimezone( $timezone instanceof DateTimeZone ? $timezone : new DateTimeZone( 'UTC' ) );
    return $date->format( $format );
}

function get_option( $name, $default = false ) {
    return 'nafcorp_active_template' === $name ? 'staff-test-bot' : $default;
}

function wp_unslash( $value ) {
    return $value;
}

$staff_test_state = array();
$staff_test_busy  = array();

function nafcorp_state_set( $key, $value ) {
    global $staff_test_state;
    $staff_test_state[ $key ] = $value;
}

function nafcorp_state_get( $key, $default = '' ) {
    global $staff_test_state;
    return $staff_test_state[ $key ] ?? $default;
}

function nafcorp_appt_busy( $template_id, $from, $to, $exclude = 0 ) {
    global $staff_test_busy;
    return $staff_test_busy;
}

function nafcorp_appt_lock( $template_id, $release = false ) {
    return true;
}

function nafcorp_appt_upcoming_count( $template_id, $visitor_key, $email, $now ) {
    return 0;
}

function nafcorp_table( $name ) {
    return 'wp_nafcorp_' . $name;
}

function do_action() {}

class AppointmentStaffTestDb {
    public $insert_id = 0;
    public $inserted  = array();

    public function insert( $table, $row ) {
        $this->inserted = $row;
        $this->insert_id = 42;
        return 1;
    }
}

global $wpdb;
$wpdb = new AppointmentStaffTestDb();

function expect_staff_test( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require __DIR__ . '/../includes/appointments.php';
require __DIR__ . '/../includes/appointments-chat.php';

$business_hours = array(
    'mon' => array( array( 'open' => '09:00', 'close' => '12:00' ) ),
);
$raw            = array(
    'enabled'          => true,
    'timezone'         => 'UTC',
    'hours'            => $business_hours,
    'slot_minutes'     => 30,
    'min_notice_hours' => 0,
    'days_ahead'       => 30,
    'staff'            => array(
        array(
            'id'           => 'alice1234567890',
            'name'         => 'Alice',
            'active'       => true,
            'custom_hours' => true,
            'hours'        => array( 'mon' => array( array( 'open' => '09:00', 'close' => '10:00' ) ) ),
        ),
        array(
            'id'           => 'bob123456789012',
            'name'         => 'Bob',
            'active'       => true,
            'custom_hours' => true,
            'hours'        => array( 'mon' => array( array( 'open' => '10:00', 'close' => '13:00' ) ) ),
        ),
        array(
            'id'           => 'alice1234567890',
            'name'         => 'Duplicate ID',
            'active'       => true,
        ),
        array(
            'id'     => 'other12345678901',
            'name'   => ' alice ',
            'active' => true,
        ),
    ),
);
$settings       = nafcorp_appt_normalize( $raw );

expect_staff_test( 2 === count( $settings['staff'] ), 'Staff normalization keeps unique valid members only.' );
expect_staff_test(
    array(
        array( 'open' => '10:00', 'close' => '12:00' ),
    ) === nafcorp_appt_hours_for( $settings, '2026-01-05', 'bob123456789012' ),
    'Individual hours are intersected with business hours.'
);
$no_overlap = $raw;
$no_overlap['staff'][0]['hours'] = array( 'mon' => array( array( 'open' => '13:00', 'close' => '14:00' ) ) );
$no_overlap['staff'][1]['hours'] = array( 'mon' => array( array( 'open' => '13:00', 'close' => '14:00' ) ) );
expect_staff_test(
    ! empty( nafcorp_appt_problems( nafcorp_appt_normalize( $no_overlap ) ) ),
    'Booking is blocked with a clear configuration problem when nobody has bookable hours.'
);

$closed = $settings;
$closed['closed_dates'][] = '2026-01-05';
expect_staff_test( array() === nafcorp_appt_hours_for( $closed, '2026-01-05', 'bob123456789012' ), 'Closed dates override individual availability.' );
expect_staff_test( array() === nafcorp_appt_hours_for( $settings, '2026-01-05', 'missing12345678' ), 'Unknown staff IDs have no availability.' );

$staff_test_busy = array(
    array(
        'id'    => 1,
        'start' => strtotime( '2026-01-05 09:00:00 UTC' ),
        'end'   => strtotime( '2026-01-05 10:00:00 UTC' ),
        'staff' => 'alice1234567890',
    ),
);
$overlap_start = strtotime( '2026-01-05 09:00:00 UTC' );
expect_staff_test( ! nafcorp_appt_overlaps( $overlap_start, $overlap_start + 1800, $staff_test_busy, 0, 'bob123456789012' ), 'Another staff member\'s booking does not block this member.' );
expect_staff_test( nafcorp_appt_overlaps( $overlap_start, $overlap_start + 1800, $staff_test_busy, 0, 'alice1234567890' ), 'A staff member\'s own booking blocks the same time.' );
expect_staff_test( nafcorp_appt_overlaps( $overlap_start, $overlap_start + 1800, $staff_test_busy, 0 ), 'Unassigned bookings continue to block the shared calendar.' );
$days            = nafcorp_appt_find_free(
    $settings,
    'staff-test-bot',
    array(
        'date'     => '2026-01-05',
        'duration' => 30,
        'days'     => 1,
        'notice'   => 0,
        'now'      => strtotime( '2026-01-04 00:00:00 UTC' ),
    )
);
$day_times       = $days[0]['times'] ?? array();
expect_staff_test( 4 === count( $day_times ), 'Availability only includes staff-specific hours within the business schedule.' );
expect_staff_test( array( 'bob123456789012' ) === $day_times[0]['staff'], 'A conflicting appointment blocks only its assigned staff member.' );

$no_roster = nafcorp_appt_normalize(
    array(
        'enabled' => true,
        'timezone' => 'UTC',
        'hours' => array( 'mon' => array( array( 'open' => '09:00', 'close' => '12:00' ) ) ),
        'min_notice_hours' => 0,
    )
);
$legacy_days = nafcorp_appt_find_free(
    $no_roster,
    'staff-test-bot',
    array(
        'date'     => '2026-01-05',
        'duration' => 30,
        'days'     => 1,
        'notice'   => 0,
        'now'      => strtotime( '2026-01-04 00:00:00 UTC' ),
    )
);
expect_staff_test( ! empty( $legacy_days[0]['times'] ) && array() === $legacy_days[0]['times'][0]['staff'], 'A chatbot without staff retains shared-calendar availability.' );

$chat_settings = array( 'appointments' => $raw );
nafcorp_appt_chat_context( $chat_settings );
$pick_date = gmdate( 'Y-m-d', strtotime( 'next monday 12:00 UTC' ) );
$pick_ts   = ( new DateTime( $pick_date . ' 10:30:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
$_POST['appt_pick'] = gmdate( 'Y-m-d\TH:i:00\Z', $pick_ts ) . '|bob123456789012';
expect_staff_test( $pick_ts === nafcorp_appt_pick_from_request(), 'The visitor can select a currently free time for an active staff member.' );
expect_staff_test( 'bob123456789012' === nafcorp_state_get( 'nafcorp_appt_selected_staff' ), 'The selected staff ID is stored for the booking confirmation.' );

$_POST['appt_pick'] = gmdate( 'Y-m-d\TH:i:00\Z', $pick_ts ) . '|alice1234567890';
expect_staff_test( 0 === nafcorp_appt_pick_from_request(), 'The server rejects a time that is outside the selected staff member availability.' );
expect_staff_test( '' === nafcorp_state_get( 'nafcorp_appt_selected_staff' ), 'An invalid visitor selection clears the previous staff choice.' );

nafcorp_appt_chat_context(
    array(
        'appointments' => array(
            'enabled'          => true,
            'timezone'         => 'UTC',
            'hours'            => array_fill_keys( array_keys( nafcorp_week_days() ), array( array( 'open' => '09:00', 'close' => '17:00' ) ) ),
            'min_notice_hours' => 0,
            'days_ahead'       => 30,
        ),
    )
);
$legacy_pick_date = gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS );
$legacy_pick_ts   = ( new DateTime( $legacy_pick_date . ' 12:00:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
$_POST['appt_pick'] = gmdate( 'Y-m-d\TH:i:00\Z', $legacy_pick_ts );
expect_staff_test( $legacy_pick_ts === nafcorp_appt_pick_from_request(), 'A chatbot with no staff roster keeps the original time-only selection.' );

$create_start = ( new DateTime( $pick_date . ' 10:30:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
$created       = nafcorp_appt_create(
    array(
        'template_id' => 'staff-test-bot',
        'settings'    => $settings,
        'visitor_key' => '12345678901234567890123456789012',
        'staff_id'    => 'bob123456789012',
        'start'       => $create_start,
        'name'        => 'Test Visitor',
        'email'       => 'visitor@example.com',
        'now'         => time(),
    )
);
expect_staff_test( 42 === $created, 'A valid staff booking is saved.' );
expect_staff_test( 'bob123456789012' === $wpdb->inserted['staff_id'], 'The staff ID is persisted on the booking.' );
expect_staff_test( 'Bob' === $wpdb->inserted['staff_name'], 'The staff name is persisted on the booking.' );
$missing_staff = nafcorp_appt_create(
    array(
        'template_id' => 'staff-test-bot',
        'settings'    => $settings,
        'start'       => $create_start,
        'name'        => 'Test Visitor',
        'email'       => 'visitor@example.com',
        'now'         => time(),
    )
);
expect_staff_test( is_wp_error( $missing_staff ) && 'staff' === $missing_staff->get_error_code(), 'Bookings cannot bypass staff selection when the chatbot has active staff.' );

fwrite( STDOUT, "Appointment staff tests passed.\n" );
