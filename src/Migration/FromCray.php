<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Copies legacy Cray settings, accounting rows, events and order metadata. */
class ACRIHOCH_Migration {
	public static function from_cray( $dry_run = true ) {
		$legacy = get_option( 'woocommerce_cray_payments_settings', array() );
		$mapped = self::map_settings( is_array( $legacy ) ? $legacy : array() );
		$summary = array( 'settings' => array(), 'orders' => self::legacy_order_ids(), 'transactions' => self::count_table( 'cray_wcs_transactions' ), 'events' => self::count_table( 'cray_webhook_events' ), 'dry_run' => (bool) $dry_run );
		foreach ( $mapped as $key => $value ) { $summary['settings'][ $key ] = ACRIHOCH_Settings::is_secret( $key ) ? ( '' !== (string) $value ? __( '(set)', 'acrirail-hosted-checkout-for-woocommerce' ) : __( '(not set)', 'acrirail-hosted-checkout-for-woocommerce' ) ) : $value; }
		if ( ! $dry_run ) { ACRIHOCH_Settings::save( array( 'cray' => $mapped ) ); self::copy_meta(); self::copy_tables(); self::copy_events(); update_option( 'acrihoch_cray_migrated_at', current_time( 'mysql', true ), false ); }
		return $summary;
	}

	public static function map_settings( $legacy ) {
		$environment = strtolower( (string) ( isset( $legacy['environment'] ) ? $legacy['environment'] : 'sandbox' ) );
		$mode = 'live' === $environment ? 'live' : 'test';
		$secret = self::first( $legacy, array( 'live' === $mode ? 'live_secret_key' : 'sandbox_secret_key', 'secret_key', 'live' === $mode ? 'sandbox_secret_key' : 'live_secret_key' ) );
		$webhook = self::first( $legacy, array( 'live' === $mode ? 'live_webhook_key' : 'sandbox_webhook_key', 'webhook_key', 'live' === $mode ? 'sandbox_webhook_key' : 'live_webhook_key' ) );
		$subaccount = self::first( $legacy, array( $mode . '_subaccount_token', 'subaccount_token' ) );
		$mapped = array( 'environment' => $mode, 'secret_key' => $secret, 'webhook_key' => $webhook, 'subaccount_token' => $subaccount, 'payment_mode' => self::first( $legacy, array( 'payment_mode', 'flow' ), 'hosted' ), 'fee_bearer' => self::first( $legacy, array( 'fee_bearer' ), 'merchant' ), 'amount_format' => self::first( $legacy, array( 'amount_format' ), 'number' ), 'whole_unit_totals' => self::first( $legacy, array( 'whole_unit_totals' ), 'no' ), 'debug' => self::first( $legacy, array( 'debug' ), 'no' ) );
		$mapped['enabled'] = 'yes' === self::first( $legacy, array( 'enabled' ), 'no' ) ? 'yes' : 'no';
		return $mapped;
	}

	public static function map_transaction_status( $source_status, $order_meta = array(), $order_cancelled = false ) {
		$raw = strtolower( trim( (string) $source_status ) );
		$status = self::status( $raw );
		if ( '' !== $raw && 'initiated' !== $raw ) { return $status; }
		if ( ! empty( $order_meta['mismatch'] ) || ! empty( $order_meta['second_payment'] ) ) { return 'mismatch'; }
		$payment_status = strtolower( (string) ( isset( $order_meta['payment_status'] ) ? $order_meta['payment_status'] : '' ) );
		if ( in_array( $payment_status, array( 'failed', 'declined', 'error' ), true ) ) { return 'failed'; }
		if ( in_array( $payment_status, array( 'successful', 'success', 'paid', 'completed' ), true ) || ! empty( $order_meta['payment_verified'] ) ) { return 'success'; }
		if ( in_array( $payment_status, array( 'abandoned', 'cancelled', 'canceled' ), true ) || $order_cancelled ) { return 'abandoned'; }
		return $status;
	}

	public static function transaction_reason( $row ) {
		$code = self::row_value( $row, array( 'reason_code', 'failure_code', 'gateway_code', 'decline_code', 'code' ) );
		$message = self::row_value( $row, array( 'reason_message', 'failure_reason', 'error_message', 'gateway_message', 'message' ) );
		$raw = self::row_value( $row, array( 'reason_raw', 'failure_raw', 'raw_response', 'response' ) );
		$source = self::row_value( $row, array( 'reason_source', 'failure_source' ), 'migration' );
		return array( 'reason_code' => $code, 'reason_message' => $message, 'reason_raw' => $raw, 'reason_source' => $source );
	}

	private static function first( $data, $keys, $default = '' ) { foreach ( $keys as $key ) { if ( isset( $data[ $key ] ) && '' !== (string) $data[ $key ] ) { return sanitize_text_field( (string) $data[ $key ] ); } } return $default; }
	private static function row_value( $row, $keys, $default = '' ) { foreach ( $keys as $key ) { if ( isset( $row[ $key ] ) && '' !== (string) $row[ $key ] ) { return is_scalar( $row[ $key ] ) ? sanitize_text_field( (string) $row[ $key ] ) : wp_json_encode( ACRIHOCH_Support::redact( $row[ $key ] ) ); } } return $default; }
	private static function legacy_order_ids() { global $wpdb; $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", '_cray_reference' ) ); if ( function_exists( 'wc_get_orders' ) ) { $orders = wc_get_orders( array( 'limit' => -1, 'status' => 'any', 'return' => 'ids' ) ); foreach ( (array) $orders as $id ) { $order = wc_get_order( $id ); if ( $order && $order->get_meta( '_cray_reference', true ) ) { $ids[] = $id; } } } return array_values( array_unique( array_map( 'absint', $ids ) ) ); }
	private static function copy_meta() { foreach ( self::legacy_order_ids() as $id ) { $order = wc_get_order( $id ); if ( ! $order ) { continue; } $reference = (string) $order->get_meta( '_cray_reference', true ); if ( '' === $reference ) { continue; } $order->update_meta_data( '_acrihoch_provider', 'cray' ); foreach ( array( 'reference', 'customer_reference', 'transaction_reference', 'amount', 'amount_paid', 'currency', 'payment_verified', 'payment_verified_at', 'verified_at', 'payment_status', 'failed_transaction_reference', 'channel', 'event', 'card_masked', 'charge', 'net_amount', 'paid_at', 'paycode', 'environment', 'flow', 'mismatch', 'second_payment', 'settlement', 'shortfall', 'shortfall_accepted_at', 'shortfall_accepted_by', 'shortfall_accepted_by_name', 'status_check_exhausted', 'email_diff_noted', 'failure_code', 'failure_reason', 'failure_raw', 'failure_source', 'reason_code', 'reason_message', 'reason_raw', 'reason_source' ) as $suffix ) { $value = $order->get_meta( '_cray_' . $suffix, true ); if ( '' !== (string) $value ) { $order->update_meta_data( '_acrihoch_' . $suffix, sanitize_text_field( (string) $value ) ); } } $order->save(); } }
	private static function copy_tables() {
		global $wpdb;
		$old = $wpdb->prefix . 'cray_wcs_transactions';
		if ( self::table_missing( $old ) ) { return; }
		$rows = $wpdb->get_results( "SELECT * FROM {$old}", ARRAY_A );
		foreach ( $rows as $row ) {
			$reference = isset( $row['reference'] ) ? (string) $row['reference'] : ''; if ( '' === $reference ) { continue; }
			$order_id = isset( $row['order_id'] ) ? (int) $row['order_id'] : 0; $order = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
			$currency = strtoupper( (string) ( isset( $row['currency'] ) && $row['currency'] ? $row['currency'] : '' ) ); if ( ! $currency && $order ) { $currency = strtoupper( $order->get_currency() ); } $currency = $currency ? $currency : 'NGN';
			$source_amount = isset( $row['amount_minor'] ) && '' !== (string) $row['amount_minor'] ? (int) $row['amount_minor'] : ( isset( $row['amount'] ) && '' !== (string) $row['amount'] ? $row['amount'] : ( $order ? $order->get_meta( '_cray_amount_paid', true ) : '' ) ); if ( '' === (string) $source_amount && $order ) { $source_amount = $order->get_meta( '_cray_amount', true ); }
			$amount = isset( $row['amount_minor'] ) && '' !== (string) $row['amount_minor'] ? (int) $source_amount : ( '' !== (string) $source_amount ? ACRIHOCH_Money::to_minor( $source_amount, $currency ) : 0 );
			$raw_status = isset( $row['status'] ) ? (string) $row['status'] : ''; $status = self::map_transaction_status( $raw_status );
			if ( '' === strtolower( trim( $raw_status ) ) || 'initiated' === strtolower( trim( $raw_status ) ) ) { $status = self::row_status( $status, $order_id ); }
			$reason = self::transaction_reason( $row );
			ACRIHOCH_Store::upsert( 'cray', $reference, array( 'order_id' => $order_id, 'status' => $status, 'amount_minor' => $amount, 'currency' => $currency, 'fee_minor' => isset( $row['charge'] ) && '' !== (string) $row['charge'] ? ACRIHOCH_Money::to_minor( $row['charge'], $currency ) : null, 'net_minor' => isset( $row['net_amount'] ) && '' !== (string) $row['net_amount'] ? ACRIHOCH_Money::to_minor( $row['net_amount'], $currency ) : null, 'reason_code' => $reason['reason_code'], 'reason_message' => $reason['reason_message'], 'reason_raw' => $reason['reason_raw'], 'reason_source' => $reason['reason_source'], 'provider_reference' => isset( $row['provider_reference'] ) ? $row['provider_reference'] : '', 'source' => 'migration', 'environment' => isset( $row['environment'] ) ? $row['environment'] : '', 'provider_created' => isset( $row['provider_created'] ) ? $row['provider_created'] : '', 'created_at' => isset( $row['created_at'] ) ? $row['created_at'] : '', 'updated_at' => isset( $row['updated_at'] ) ? $row['updated_at'] : '' ) );
		}
	}
	private static function copy_events() {
		global $wpdb;
		$old = $wpdb->prefix . 'cray_webhook_events';
		if ( self::table_missing( $old ) ) { return; }
		$rows = $wpdb->get_results( "SELECT * FROM {$old}", ARRAY_A );
		foreach ( $rows as $row ) {
			$payload = isset( $row['payload'] ) ? (string) $row['payload'] : '';
			$hash = isset( $row['payload_hash'] ) && $row['payload_hash'] ? $row['payload_hash'] : hash( 'sha256', $payload );
			$reference = isset( $row['reference'] ) ? (string) $row['reference'] : '';
			$dedupe = isset( $row['dedupe_key'] ) && $row['dedupe_key'] ? $row['dedupe_key'] : hash( 'sha256', 'cray|' . $hash . '|' . $reference );
			if ( ACRIHOCH_Store::get_event( $dedupe ) ) { continue; }
			$decoded = json_decode( $payload, true );
			ACRIHOCH_Store::claim_event( array(
				'provider' => 'cray', 'event_id' => '', 'dedupe_key' => $dedupe,
				'event_type' => isset( $row['event_type'] ) ? $row['event_type'] : '',
				'merchant_reference' => $reference,
				'provider_reference' => isset( $row['transaction_reference'] ) ? $row['transaction_reference'] : '',
				'signature_valid' => isset( $row['signature_valid'] ) ? (int) $row['signature_valid'] : 0,
				'verify_result' => isset( $row['verification_result'] ) ? $row['verification_result'] : '',
				'status' => isset( $row['status'] ) ? $row['status'] : 'received',
				'error' => isset( $row['error_message'] ) ? $row['error_message'] : '',
				'redacted_payload' => wp_json_encode( ACRIHOCH_Support::redact( is_array( $decoded ) ? $decoded : array() ) ),
				'raw_body' => '', 'payload_hash' => $hash,
				'attempts' => isset( $row['attempts'] ) ? (int) $row['attempts'] : 0,
				'processed_at' => isset( $row['processed_at'] ) ? $row['processed_at'] : null,
			) );
		}
	}
	private static function row_status( $status, $order_id ) { if ( $order_id && function_exists( 'wc_get_order' ) ) { $order = wc_get_order( $order_id ); if ( $order ) { return self::map_transaction_status( '', array( 'mismatch' => $order->get_meta( '_cray_mismatch', true ), 'second_payment' => $order->get_meta( '_cray_second_payment', true ), 'payment_status' => $order->get_meta( '_cray_payment_status', true ), 'payment_verified' => $order->get_meta( '_cray_payment_verified', true ) ), $order->has_status( array( 'cancelled', 'refunded' ) ) ); } } return $status; }
	private static function status( $status ) { $status = strtolower( trim( (string) $status ) ); if ( in_array( $status, array( 'successful', 'success', 'paid', 'completed' ), true ) ) { return 'success'; } if ( in_array( $status, array( 'failed', 'declined', 'error' ), true ) ) { return 'failed'; } if ( in_array( $status, array( 'abandoned', 'cancelled', 'canceled' ), true ) ) { return 'abandoned'; } if ( in_array( $status, array( 'reversed', 'reversal' ), true ) ) { return 'reversed'; } return 'pending'; }
	private static function count_table( $suffix ) { global $wpdb; $table = $wpdb->prefix . $suffix; return self::table_missing( $table ) ? 0 : (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); }
	private static function table_missing( $table ) { global $wpdb; return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table; }
}
