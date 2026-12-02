<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Database schema for attempts and webhook audit events. */
class ACRIHOCH_Schema {
	const VERSION = '1.0.2';
	public static function transactions_table() { global $wpdb; return $wpdb->prefix . 'acrihoch_transactions'; }
	public static function events_table() { global $wpdb; return $wpdb->prefix . 'acrihoch_webhook_events'; }
	public static function install() {
		global $wpdb;
		$tx = self::transactions_table(); $ev = self::events_table();
		if ( is_a( $wpdb, 'WP_SQLite_DB' ) ) {
			$wpdb->query( "CREATE TABLE IF NOT EXISTS {$tx} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, provider varchar(32) NOT NULL, merchant_reference varchar(100) NOT NULL, provider_reference varchar(100) NOT NULL DEFAULT '', order_id bigint(20) unsigned NOT NULL DEFAULT 0, status varchar(20) NOT NULL DEFAULT 'pending', amount_minor bigint(20) NOT NULL DEFAULT 0, currency varchar(10) NOT NULL DEFAULT '', fee_minor bigint(20) DEFAULT NULL, net_minor bigint(20) DEFAULT NULL, channel varchar(80) NOT NULL DEFAULT '', card_masked varchar(40) NOT NULL DEFAULT '', reason_code varchar(100) NOT NULL DEFAULT '', reason_message varchar(255) NOT NULL DEFAULT '', reason_raw varchar(2000) NOT NULL DEFAULT '', reason_source varchar(40) NOT NULL DEFAULT '', type varchar(20) NOT NULL DEFAULT 'payment', source varchar(30) NOT NULL DEFAULT '', environment varchar(10) NOT NULL DEFAULT '', status_checks tinyint(3) unsigned NOT NULL DEFAULT 0, last_status_check varchar(30) NOT NULL DEFAULT '', check_state varchar(20) NOT NULL DEFAULT '', provider_created varchar(30) NOT NULL DEFAULT '', payload_hash varchar(64) NOT NULL DEFAULT '', created_at varchar(30) NOT NULL, updated_at varchar(30) NOT NULL, PRIMARY KEY (id))" );
			$wpdb->query( "CREATE TABLE IF NOT EXISTS {$ev} (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, provider varchar(32) NOT NULL, event_id varchar(190) NOT NULL DEFAULT '', dedupe_key varchar(64) NOT NULL, event_type varchar(100) NOT NULL DEFAULT '', merchant_reference varchar(100) NOT NULL DEFAULT '', provider_reference varchar(100) NOT NULL DEFAULT '', signature_valid tinyint(1) NOT NULL DEFAULT 0, verify_result varchar(30) NOT NULL DEFAULT '', status varchar(20) NOT NULL DEFAULT '', error varchar(255) NOT NULL DEFAULT '', redacted_payload varchar(10000) NOT NULL DEFAULT '', raw_body varchar(10000) NOT NULL DEFAULT '', payload_hash varchar(64) NOT NULL DEFAULT '', attempts tinyint(3) unsigned NOT NULL DEFAULT 0, processed_at varchar(30) NOT NULL DEFAULT '', received_at varchar(30) NOT NULL, PRIMARY KEY (id))" );
		} else {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$charset = $wpdb->get_charset_collate();
			dbDelta( "CREATE TABLE {$tx} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider varchar(32) NOT NULL,
			merchant_reference varchar(100) NOT NULL,
			provider_reference varchar(100) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'pending',
			amount_minor bigint(20) NOT NULL DEFAULT 0,
			currency varchar(10) NOT NULL DEFAULT '',
			fee_minor bigint(20) DEFAULT NULL,
			net_minor bigint(20) DEFAULT NULL,
			channel varchar(80) NOT NULL DEFAULT '',
			card_masked varchar(40) NOT NULL DEFAULT '',
			reason_code varchar(100) NOT NULL DEFAULT '',
			reason_message varchar(255) NOT NULL DEFAULT '',
			reason_raw longtext NULL,
			reason_source varchar(40) NOT NULL DEFAULT '',
			type varchar(20) NOT NULL DEFAULT 'payment',
			source varchar(30) NOT NULL DEFAULT '',
			environment varchar(10) NOT NULL DEFAULT '',
			status_checks tinyint(3) unsigned NOT NULL DEFAULT 0,
			last_status_check datetime NULL,
			check_state varchar(20) NOT NULL DEFAULT '',
			provider_created datetime NULL,
			payload_hash char(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY provider_reference (provider,provider_reference),
			UNIQUE KEY merchant_reference (provider,merchant_reference),
			KEY order_id (order_id),
			KEY status (status),
			KEY reason_code (reason_code)
			) {$charset};" );
			dbDelta( "CREATE TABLE {$ev} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider varchar(32) NOT NULL,
			event_id varchar(190) NOT NULL DEFAULT '',
			dedupe_key char(64) NOT NULL,
			event_type varchar(100) NOT NULL DEFAULT '',
			merchant_reference varchar(100) NOT NULL DEFAULT '',
			provider_reference varchar(100) NOT NULL DEFAULT '',
			signature_valid tinyint(1) NOT NULL DEFAULT 0,
			verify_result varchar(30) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			error text NULL,
			redacted_payload longtext NULL,
			raw_body longtext NULL,
			payload_hash char(64) NOT NULL DEFAULT '',
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			processed_at datetime NULL,
			received_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY dedupe_key (dedupe_key),
			KEY merchant_reference (merchant_reference),
			KEY provider (provider),
			KEY signature_valid (signature_valid)
			) {$charset};" );
		}
		self::ensure_indexes( $tx, $ev );
		update_option( 'acrihoch_db_version', self::VERSION, false );
	}
	private static function ensure_indexes( $tx, $ev ) {
		global $wpdb;
		if ( ! is_a( $wpdb, 'WP_SQLite_DB' ) ) { return; }
		$indexes = array(
			array( $tx, 'acrihoch_tx_merchant_reference', 'provider,merchant_reference' ),
			array( $ev, 'acrihoch_event_dedupe_key', 'dedupe_key' ),
		);
		foreach ( $indexes as $index ) {
			$table = esc_sql( $index[0] );
			$name  = esc_sql( $index[1] );
			$cols  = esc_sql( $index[2] );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM sqlite_master WHERE type = 'index' AND name IN (%s,%s)", $name, $table . '__' . $name ) );
			if ( ! $exists ) {
				$wpdb->query( "CREATE UNIQUE INDEX {$name} ON {$table} ({$cols})" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
	}
	public static function maybe_install() { if ( self::VERSION !== get_option( 'acrihoch_db_version' ) ) { self::install(); } }
}
