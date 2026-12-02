<?php
/** Uninstall cleanup for Acrirail Hosted Checkout for WooCommerce. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'acrihoch_settings' );
delete_option( 'acrihoch_db_version' );
delete_option( 'acrihoch_debug' );
wp_clear_scheduled_hook( 'acrihoch_reconcile' );
wp_clear_scheduled_hook( 'acrihoch_process_webhook' );

global $wpdb;
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name LIKE %s', '_transient_acrihoch_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name LIKE %s', '_transient_timeout_acrihoch_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

if ( 'yes' === get_option( 'acrihoch_delete_all_data', 'no' ) ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'acrihoch_webhook_events' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'acrihoch_transactions' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
}
