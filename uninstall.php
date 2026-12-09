<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'nafcorp_ai_intake_settings' );
delete_option( 'nafcorp_openai_api_key' );
delete_option( 'nafcorp_xai_api_key' );
delete_option( 'nafcorp_xai_management_api_key' );
delete_option( 'nafcorp_ai_intake_version' );

global $wpdb;

$nafcorp_table_name = $wpdb->prefix . 'nafcorp_chat_logs';
$nafcorp_table_name = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $nafcorp_table_name );

if ( '' !== $nafcorp_table_name ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
    $wpdb->query(
        $wpdb->prepare(
            'DROP TABLE IF EXISTS %i',
            $nafcorp_table_name
        )
    );
}

wp_clear_scheduled_hook( 'nafcorp_cleanup_audio_files' );

$nafcorp_upload_dir = wp_upload_dir();
$nafcorp_audio_dir  = trailingslashit( $nafcorp_upload_dir['basedir'] ) . 'nafcorp-ai/';

if ( is_dir( $nafcorp_audio_dir ) ) {
    $nafcorp_files = glob( $nafcorp_audio_dir . '*' );

    if ( is_array( $nafcorp_files ) ) {
        foreach ( $nafcorp_files as $nafcorp_file ) {
            if ( is_file( $nafcorp_file ) ) {
                wp_delete_file( $nafcorp_file );
            }
        }
    }
}