<?php
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

class WP_Error {
    private $code;
    private $message;

    public function __construct( $code, $message = '' ) {
        $this->code    = $code;
        $this->message = $message;
    }

    public function get_error_code() {
        return $this->code;
    }

    public function get_error_message() {
        return $this->message;
    }
}

class EmailVerificationJsonResponse extends Exception {
    public $success;
    public $data;

    public function __construct( $success, $data ) {
        $this->success = $success;
        $this->data    = $data;
    }
}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function __( $text, $domain = '' ) {
    return $text;
}

function add_action() {}

function check_ajax_referer() {}

function wp_send_json_success( $data, $status_code = 200 ) {
    throw new EmailVerificationJsonResponse( true, $data );
}

function wp_send_json_error( $data, $status_code = null ) {
    throw new EmailVerificationJsonResponse( false, $data );
}

function sanitize_text_field( $value ) {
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

function wp_unslash( $value ) {
    return $value;
}

function wp_rand( $min, $max ) {
    return 123456;
}

function wp_salt( $scheme = 'auth' ) {
    return 'email-verification-test-salt';
}

function get_bloginfo( $show = '' ) {
    return 'Test Site';
}

function wp_specialchars_decode( $text, $quote_style = ENT_NOQUOTES ) {
    return html_entity_decode( $text, $quote_style );
}

function set_transient( $key, $value, $expiration = 0 ) {
    $GLOBALS['email_verification_transients'][ $key ] = array(
        'value'   => $value,
        'expires' => time() + (int) $expiration,
    );
    return true;
}

function get_transient( $key ) {
    $item = $GLOBALS['email_verification_transients'][ $key ] ?? null;
    if ( ! is_array( $item ) || (int) $item['expires'] < time() ) {
        unset( $GLOBALS['email_verification_transients'][ $key ] );
        return false;
    }
    return $item['value'];
}

function delete_transient( $key ) {
    unset( $GLOBALS['email_verification_transients'][ $key ] );
    return true;
}

function wp_mail( $to, $subject, $message ) {
    $GLOBALS['email_verification_mail'][] = array(
        'to'      => $to,
        'subject' => $subject,
        'message' => $message,
    );
    return $GLOBALS['email_verification_mail_result'];
}

function nafcorp_get_client_state_id() {
    return 'verification-test-state';
}

function nafcorp_get_rate_limit_ip() {
    return '192.0.2.1';
}

function nafcorp_rate_counters_allow( $counters, $window ) {
    return $GLOBALS['email_verification_rate_allowed'];
}

$email_verification_state = array();

function nafcorp_state_set( $key, $value ) {
    global $email_verification_state;
    $email_verification_state[ $key ] = $value;
}

function nafcorp_state_get( $key, $default = null ) {
    global $email_verification_state;
    return $email_verification_state[ $key ] ?? $default;
}

$email_verification_settings = array(
    'enabled'       => true,
    'confirm_mode'  => 'auto',
    'email_visitor' => false,
    'timezone'      => 'UTC',
);
$email_verification_created = array();
$email_verification_rows    = array();

function nafcorp_appt_settings( $template_id = '' ) {
    global $email_verification_settings;
    return $email_verification_settings;
}

function nafcorp_appt_create( $input ) {
    global $email_verification_created, $email_verification_rows;
    if ( ! empty( $GLOBALS['email_verification_create_error'] ) ) {
        return new WP_Error( 'taken', 'That time was just taken.' );
    }
    $email_verification_created[] = $input;
    $id                            = count( $email_verification_created );
    $email_verification_rows[ $id ] = array(
        'id'         => $id,
        'ref'        => 'A-TEST000' . $id,
        'status'     => 'confirmed',
        'start_ts'   => (int) $input['start'],
        'service'    => (string) $input['service'],
        'staff_name' => '',
    );
    return $id;
}

function nafcorp_appt_get( $id ) {
    global $email_verification_rows;
    return $email_verification_rows[ (int) $id ] ?? null;
}

function nafcorp_appt_card( $row, $settings ) {
    return array( 'ref' => (string) $row['ref'], 'status' => (string) $row['status'] );
}

function nafcorp_appt_when_label( $timestamp, $settings ) {
    return gmdate( 'Y-m-d H:i', (int) $timestamp );
}

function nafcorp_appt_visitor_key() {
    return 'test-visitor-key';
}

function nafcorp_appt_remember_browser() {}

$GLOBALS['email_verification_conversation_id'] = 42;

function nafcorp_current_conversation_id( $create = true ) {
    return $GLOBALS['email_verification_conversation_id'];
}

function expect_email_verification( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$GLOBALS['email_verification_transients'] = array();
$GLOBALS['email_verification_mail'] = array();
$GLOBALS['email_verification_mail_result'] = true;
$GLOBALS['email_verification_rate_allowed'] = true;
$GLOBALS['email_verification_create_error'] = false;

require __DIR__ . '/../includes/appointments-chat.php';

function email_verification_pending( $token, $email, $at = null ) {
    nafcorp_state_set(
        'nafcorp_appt_pending',
        array(
            'token'    => $token,
            'kind'     => 'book',
            'data'     => array(
                'email'   => $email,
                'name'    => 'Test Visitor',
                'service' => 'Consultation',
                'start'   => time() + HOUR_IN_SECONDS,
            ),
            'template' => 'email-test-bot',
            'test'     => false,
            'at'       => null === $at ? time() : $at,
        )
    );
}

email_verification_pending( 'booking-token-1', 'visitor@example.com' );
$first = nafcorp_appt_confirm( 'booking-token-1' );
expect_email_verification( ! is_wp_error( $first ), 'A valid booking begins email verification.' );
expect_email_verification( 0 === count( $email_verification_created ), 'A booking is not saved before the email code is verified.' );
expect_email_verification( 'booking' === $first['appt_code']['purpose'], 'The confirmation response opens the booking verification UI.' );
expect_email_verification( 'booking-token-1' === nafcorp_state_get( 'nafcorp_appt_pending' )['token'], 'The pending booking remains available while its email is verified.' );
expect_email_verification( 'visitor@example.com' === $email_verification_mail[0]['to'], 'The code is sent to the email attached to the pending booking.' );
preg_match( '/\b(\d{6})\b/', $email_verification_mail[0]['message'], $matches );
$code = $matches[1] ?? '';
expect_email_verification( '123456' === $code, 'The email contains the six-digit verification code.' );

$transient_key = nafcorp_appt_code_key( 'booking' );
$challenge     = get_transient( $transient_key );
expect_email_verification( is_array( $challenge ) && $code !== $challenge['hash'], 'The transient stores a hash, not the verification code.' );

$wrong = nafcorp_appt_check_code( '999999', 'booking' );
expect_email_verification( is_wp_error( $wrong ) && 'wrong' === $wrong->get_error_code(), 'A wrong code is rejected.' );
expect_email_verification( 0 === count( $email_verification_created ), 'A wrong code does not create the booking.' );
$resent = nafcorp_appt_confirm( 'booking-token-1', 'resend' );
expect_email_verification( ! is_wp_error( $resent ) && 2 === count( $email_verification_mail ), 'A visitor can request a new code for the same pending booking.' );
expect_email_verification( 0 === get_transient( $transient_key )['tries'], 'Resending a code resets the attempt count for the new code.' );

$ajax_response = null;
$_POST          = array(
    'code'    => $code,
    'purpose' => 'booking',
);
try {
    nafcorp_appt_ajax_code();
} catch ( EmailVerificationJsonResponse $response ) {
    $ajax_response = $response;
}
expect_email_verification( $ajax_response instanceof EmailVerificationJsonResponse && $ajax_response->success, 'A correct code returns a successful booking verification response.' );
expect_email_verification( ! empty( $ajax_response->data['appointment'] ), 'The code endpoint completes the verified booking and returns its card.' );
expect_email_verification( 'visitor@example.com' === nafcorp_state_get( 'nafcorp_appt_ok' ), 'The verified email is saved in the current chat state.' );
expect_email_verification( 1 === count( $email_verification_created ), 'A verified booking is saved once.' );
expect_email_verification( 'visitor@example.com' === $email_verification_created[0]['email'], 'The saved booking uses the verified email.' );
expect_email_verification( is_wp_error( nafcorp_appt_confirm( 'booking-token-1' ) ) && 1 === count( $email_verification_created ), 'A used booking token cannot create a duplicate.' );

$mail_count = count( $email_verification_mail );
email_verification_pending( 'booking-token-2', 'visitor@example.com' );
$same_chat = nafcorp_appt_confirm( 'booking-token-2' );
expect_email_verification( ! is_wp_error( $same_chat ) && empty( $same_chat['appt_code'] ), 'A previously verified address in the same chat does not need another code.' );
expect_email_verification( $mail_count === count( $email_verification_mail ), 'Reusing verified email does not send another code.' );
expect_email_verification( 2 === count( $email_verification_created ), 'The same-chat verified booking is saved.' );

$GLOBALS['email_verification_conversation_id'] = 43;
email_verification_pending( 'booking-token-other-chat', 'visitor@example.com' );
$other_chat = nafcorp_appt_confirm( 'booking-token-other-chat' );
expect_email_verification( ! is_wp_error( $other_chat ) && 'booking' === $other_chat['appt_code']['purpose'], 'Email proof from another chat cannot skip booking verification.' );
expect_email_verification( 2 === count( $email_verification_created ), 'A different chat cannot book using another chat\'s proof.' );
nafcorp_appt_confirm( 'booking-token-other-chat', 'dismiss' );
$GLOBALS['email_verification_conversation_id'] = 42;

$mail_count = count( $email_verification_mail );
email_verification_pending( 'booking-token-locked', 'locked@example.com' );
nafcorp_appt_confirm( 'booking-token-locked' );
for ( $attempt = 0; $attempt < 5; $attempt++ ) {
    $locked = nafcorp_appt_check_code( '999999', 'booking' );
}
expect_email_verification( is_wp_error( $locked ) && 'locked' === $locked->get_error_code(), 'Five incorrect codes lock the current code.' );
$unlocked = nafcorp_appt_confirm( 'booking-token-locked', 'resend' );
expect_email_verification( ! is_wp_error( $unlocked ) && count( $email_verification_mail ) === $mail_count + 2, 'A new code can be requested after incorrect attempts are locked.' );
expect_email_verification( 0 === get_transient( $transient_key )['tries'], 'A resent code starts with a fresh attempt count.' );
expect_email_verification( 2 === count( $email_verification_created ), 'Locked verification attempts do not create a booking.' );

$GLOBALS['email_verification_mail_result'] = false;
email_verification_pending( 'booking-token-3', 'another@example.com' );
$mail_failure = nafcorp_appt_confirm( 'booking-token-3' );
expect_email_verification( is_wp_error( $mail_failure ) && 'email_send' === $mail_failure->get_error_code(), 'Email delivery failure is reported explicitly.' );
expect_email_verification( 2 === count( $email_verification_created ), 'A booking is not created when its verification email cannot be sent.' );
expect_email_verification( false === get_transient( $transient_key ), 'A failed email send does not leave a usable verification code.' );

$GLOBALS['email_verification_mail_result'] = true;
email_verification_pending( 'booking-token-4', 'expired@example.com' );
nafcorp_appt_confirm( 'booking-token-4' );
$expired = get_transient( $transient_key );
$expired['expires'] = time() - 1;
$GLOBALS['email_verification_transients'][ $transient_key ]['value'] = $expired;
$expired_result = nafcorp_appt_check_code( $code, 'booking' );
expect_email_verification( is_wp_error( $expired_result ) && 'expired' === $expired_result->get_error_code(), 'An expired code cannot verify a booking.' );
expect_email_verification( 2 === count( $email_verification_created ), 'An expired code does not create a booking.' );

email_verification_pending( 'booking-token-5', 'late@example.com', time() - NAFCORP_APPT_CONFIRM_TTL - 1 );
$expired_card = nafcorp_appt_confirm( 'booking-token-5' );
expect_email_verification( is_wp_error( $expired_card ) && 'expired' === $expired_card->get_error_code(), 'An expired booking card cannot start verification.' );
expect_email_verification( 2 === count( $email_verification_created ), 'An expired booking card does not create a booking.' );

$GLOBALS['email_verification_conversation_id'] = 44;
email_verification_pending( 'booking-token-taken', 'taken@example.com' );
nafcorp_appt_confirm( 'booking-token-taken' );
$GLOBALS['email_verification_create_error'] = true;
$_POST = array(
    'code'    => $code,
    'purpose' => 'booking',
);
$terminal_response = null;
try {
    nafcorp_appt_ajax_code();
} catch ( EmailVerificationJsonResponse $response ) {
    $terminal_response = $response;
}
expect_email_verification( $terminal_response instanceof EmailVerificationJsonResponse && ! $terminal_response->success && ! empty( $terminal_response->data['terminal'] ), 'A booking failure after code verification is reported as terminal.' );
expect_email_verification( 2 === count( $email_verification_created ), 'A slot taken before code verification cannot be saved afterward.' );

fwrite( STDOUT, "Appointment email verification tests passed.\n" );
