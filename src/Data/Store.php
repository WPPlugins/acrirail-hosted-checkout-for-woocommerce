<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Safe persistence helpers. */
class ACRIHOCH_Store {
	public static function upsert( $provider, $reference, $fields ) {
		global $wpdb; $table = ACRIHOCH_Schema::transactions_table(); $now = current_time( 'mysql', true );
		$allowed = array( 'provider_reference','order_id','status','amount_minor','currency','fee_minor','net_minor','channel','card_masked','reason_code','reason_message','reason_raw','reason_source','type','source','environment','status_checks','last_status_check','check_state','provider_created','payload_hash','created_at','updated_at' );
		$data = array();
		foreach ( $allowed as $key ) { if ( array_key_exists( $key, $fields ) ) { $data[ $key ] = null === $fields[ $key ] ? null : ( is_scalar( $fields[ $key ] ) ? (string) $fields[ $key ] : wp_json_encode( ACRIHOCH_Support::redact( $fields[ $key ] ) ) ); } }
		$created_at = ! empty( $data['created_at'] ) ? $data['created_at'] : $now;
		$data['updated_at'] = $now;
		$table = esc_sql( $table );
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE provider = %s AND merchant_reference = %s", $provider, $reference ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $id ) { $wpdb->update( $table, $data, array( 'id' => (int) $id ) ); return (int) $id; }
		$data['provider'] = sanitize_key( $provider ); $data['merchant_reference'] = substr( sanitize_text_field( $reference ), 0, 100 ); $data['created_at'] = $created_at;
		$wpdb->insert( $table, $data ); return (int) $wpdb->insert_id;
	}
	public static function get( $provider, $reference ) { global $wpdb; $table = esc_sql( ACRIHOCH_Schema::transactions_table() ); return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE provider = %s AND merchant_reference = %s", $provider, $reference ), ARRAY_A ); } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	public static function find_order( $provider, $reference ) { $row = self::get( $provider, $reference ); if ( $row && function_exists( 'wc_get_order' ) ) { return wc_get_order( (int) $row['order_id'] ); } if ( function_exists( 'wc_get_orders' ) ) { $orders = wc_get_orders( array( 'limit' => 1, 'return' => 'objects', 'meta_query' => array( 'relation' => 'OR', array( 'key' => '_acrihoch_reference', 'value' => $reference ), array( 'key' => '_cray_reference', 'value' => $reference ) ) ) ); if ( $orders ) { $order = reset( $orders ); if ( 'cray' === $provider || $order->get_meta( '_acrihoch_provider', true ) === $provider ) { return $order; } } } return null; }
	public static function attempts_for_order( $order_id ) { global $wpdb; $table = esc_sql( ACRIHOCH_Schema::transactions_table() ); return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE order_id = %d ORDER BY id ASC", $order_id ), ARRAY_A ); } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	public static function claim_event( $event ) { global $wpdb; $table = ACRIHOCH_Schema::events_table(); if ( ! empty( $event['dedupe_key'] ) && self::get_event( $event['dedupe_key'] ) ) { return false; } $event['received_at'] = current_time( 'mysql', true ); $ok = $wpdb->insert( $table, $event ); return (bool) $ok; }
	public static function update_event( $dedupe, $fields ) { global $wpdb; $wpdb->update( ACRIHOCH_Schema::events_table(), $fields, array( 'dedupe_key' => $dedupe ) ); }
	public static function get_event( $dedupe ) { global $wpdb; $table = esc_sql( ACRIHOCH_Schema::events_table() ); return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE dedupe_key = %s", $dedupe ), ARRAY_A ); } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	public static function update_reason( $provider, $reference, $reason, $source = 'fill' ) { global $wpdb; $wpdb->update( ACRIHOCH_Schema::transactions_table(), array( 'reason_code' => isset( $reason['code'] ) ? sanitize_text_field( $reason['code'] ) : '', 'reason_message' => isset( $reason['message'] ) ? sanitize_text_field( $reason['message'] ) : '', 'reason_raw' => wp_json_encode( ACRIHOCH_Support::redact( isset( $reason['raw'] ) ? $reason['raw'] : array() ) ), 'reason_source' => sanitize_key( $source ), 'updated_at' => current_time( 'mysql', true ) ), array( 'provider' => sanitize_key( $provider ), 'merchant_reference' => sanitize_text_field( $reference ) ) ); }
	public static function first_payment_at( $provider = '' ) {
		global $wpdb;
		$table = esc_sql( ACRIHOCH_Schema::transactions_table() );
		if ( $provider ) {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_at) FROM `{$table}` WHERE provider = %s", $provider ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$value = $wpdb->get_var( "SELECT MIN(created_at) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $value ? (string) $value : '';
	}
	public static function lock( $name, $ttl = 60 ) { $key = 'acrihoch_lock_' . sanitize_key( $name ); if ( add_option( $key, time(), '', false ) ) { return true; } $value = (int) get_option( $key ); if ( $value && $value < time() - $ttl ) { delete_option( $key ); return add_option( $key, time(), '', false ); } return false; }
	public static function unlock( $name ) { delete_option( 'acrihoch_lock_' . sanitize_key( $name ) ); }
	public static function rows_for_insights( $from, $to, $provider = '' ) {
		global $wpdb;
		$table = esc_sql( ACRIHOCH_Schema::transactions_table() );
		if ( $provider ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE created_at >= %s AND created_at < %s AND provider = %s ORDER BY created_at ASC", $from, $to, $provider ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE created_at >= %s AND created_at < %s ORDER BY created_at ASC", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$seen = array(); foreach ( $rows as $row ) { $seen[ $row['provider'] . '|' . $row['merchant_reference'] ] = true; }
		if ( ! function_exists( 'wc_get_orders' ) ) { return $rows; }
		$ids = wc_get_orders( array( 'limit' => -1, 'status' => 'any', 'return' => 'ids', 'meta_query' => array( 'relation' => 'OR', array( 'key' => '_acrihoch_reference', 'value' => '', 'compare' => '!=' ), array( 'key' => '_cray_reference', 'value' => '', 'compare' => '!=' ) ) ) );
		foreach ( (array) $ids as $id ) {
			$order = wc_get_order( $id ); if ( ! $order ) { continue; }
			$reference = (string) $order->get_meta( '_acrihoch_reference', true ); $provider_id = (string) $order->get_meta( '_acrihoch_provider', true ); if ( ! $reference ) { $reference = (string) $order->get_meta( '_cray_reference', true ); $provider_id = 'cray'; }
			if ( ! $reference || ( $provider && $provider !== $provider_id ) || isset( $seen[ $provider_id . '|' . $reference ] ) ) { continue; }
			$date = $order->get_date_created(); if ( ! $date ) { continue; } $created_at = gmdate( 'Y-m-d H:i:s', $date->getTimestamp() ); if ( $created_at < $from || $created_at >= $to ) { continue; }
			$currency = strtoupper( (string) $order->get_currency() ); $amount = 'cray' === $provider_id ? $order->get_meta( '_cray_amount_paid', true ) : $order->get_meta( '_acrihoch_amount', true ); if ( '' === (string) $amount || ( 0 === (float) $amount && (float) $order->get_total() > 0 ) ) { $amount = 'cray' === $provider_id ? $order->get_meta( '_cray_amount', true ) : ACRIHOCH_Money::order_minor( $order ); } if ( '' === (string) $amount || ( 0 === (float) $amount && (float) $order->get_total() > 0 ) ) { $amount = 'cray' === $provider_id ? $order->get_total() : ACRIHOCH_Money::order_minor( $order ); } $amount_minor = 'cray' === $provider_id ? ACRIHOCH_Money::to_minor( $amount, $currency ) : (int) $amount;
			$rows[] = array( 'id' => 0, 'provider' => $provider_id, 'merchant_reference' => $reference, 'order_id' => (int) $order->get_id(), 'status' => self::insight_order_status( $order, $provider_id ), 'amount_minor' => $amount_minor, 'currency' => $currency, 'fee_minor' => null, 'net_minor' => null, 'reason_code' => '', 'reason_message' => '', 'reason_raw' => '', 'created_at' => $created_at, 'updated_at' => $created_at, 'provider_reference' => (string) $order->get_meta( 'cray' === $provider_id ? '_cray_transaction_reference' : '_acrihoch_transaction_reference', true ) );
		}
		usort( $rows, static function ( $a, $b ) { return strcmp( (string) $a['created_at'], (string) $b['created_at'] ); } ); return $rows;
	}
	private static function insight_order_status( $order, $provider ) { $prefix = 'cray' === $provider ? '_cray_' : '_acrihoch_'; $status = strtolower( (string) $order->get_meta( $prefix . 'payment_status', true ) ); if ( $order->get_meta( $prefix . 'mismatch', true ) || $order->get_meta( $prefix . 'second_payment', true ) ) { return 'mismatch'; } if ( in_array( $status, array( 'failed', 'declined', 'error' ), true ) ) { return 'failed'; } if ( in_array( $status, array( 'success', 'successful', 'paid', 'completed' ), true ) || $order->get_meta( $prefix . 'payment_verified', true ) ) { return 'success'; } if ( in_array( $status, array( 'abandoned', 'cancelled', 'canceled' ), true ) || $order->has_status( array( 'cancelled', 'refunded' ) ) ) { return 'abandoned'; } return 'pending'; }
	public static function rows_for_events( $from, $to, $provider = '' ) {
		global $wpdb;
		$table = esc_sql( ACRIHOCH_Schema::events_table() );
		if ( $provider ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE received_at >= %s AND received_at < %s AND provider = %s ORDER BY received_at ASC", $from, $to, $provider ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE received_at >= %s AND received_at < %s ORDER BY received_at ASC", $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	public static function order_ids_for_export( $from, $to ) { global $wpdb; $table = esc_sql( ACRIHOCH_Schema::transactions_table() ); $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT order_id FROM `{$table}` WHERE created_at >= %s AND created_at < %s AND order_id > 0", $from, $to ) ); if ( function_exists( 'wc_get_orders' ) ) { $orders = wc_get_orders( array( 'limit' => -1, 'status' => 'any', 'return' => 'ids', 'meta_query' => array( 'relation' => 'OR', array( 'key' => '_acrihoch_reference', 'value' => '', 'compare' => '!=' ), array( 'key' => '_cray_reference', 'value' => '', 'compare' => '!=' ) ) ) ); foreach ( (array) $orders as $id ) { $ids[] = $id; } } return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ); } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
