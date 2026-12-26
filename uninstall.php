<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wbis_settings = (array) get_option( 'wbis_settings', array() );
if ( ! empty( $wbis_settings['keep_data'] ) ) {
	return;
}

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'wbis_subscriptions' ) );
delete_option( 'wbis_settings' );
delete_option( 'wbis_db_version' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'wbis_send_batch' );
}
