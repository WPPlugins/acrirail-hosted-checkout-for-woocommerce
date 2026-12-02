<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Prevents unverified provider payments from being moved to a paid status. */
class ACRIHOCH_StatusGuard {
	private static $busy = false;
	public static function init() { add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'changed' ), 100, 4 ); add_action( 'woocommerce_before_order_object_save', array( __CLASS__, 'before_save' ), 100, 2 ); add_filter( 'acrihoch_block_unverified_paid_status', '__return_true' ); }
	public static function before_save( $order, $data_store ) { if ( self::$busy || ! $order || ! in_array( $order->get_status(), wc_get_is_paid_statuses(), true ) || $order->get_meta( '_acrihoch_payment_verified' ) ) { return; } if ( $order->get_meta( '_acrihoch_provider' ) || $order->get_meta( '_cray_reference' ) || in_array( $order->get_payment_method(), array( 'acrihoch_cray', 'cray_payments' ), true ) ) { $order->set_status( 'on-hold' ); $order->set_date_paid( null ); } }
	public static function changed( $order_id, $from, $to, $order ) { if ( self::$busy || ! $order || ! in_array( $to, wc_get_is_paid_statuses(), true ) || ! $order->get_payment_method() ) { return; } if ( $order->get_meta( '_acrihoch_payment_verified' ) ) { return; } $provider = (string) $order->get_meta( '_acrihoch_provider' ); if ( ! $provider && $order->get_meta( '_cray_reference' ) ) { $provider = 'cray'; } if ( ! $provider ) { return; } self::$busy = true; try { $order->set_date_paid( null ); $order->save(); $order->update_status( 'on-hold', sprintf( /* translators: 1: attempted order status, 2: payment provider name, 3: transaction reference, 4: user name */ __( 'Status change to %1$s blocked: %2$s has not confirmed payment (txn %3$s). Attempted by %4$s. Order kept on hold.', 'acrirail-hosted-checkout-for-woocommerce' ), ucfirst( $to ), ucfirst( $provider ), (string) $order->get_meta( '_acrihoch_transaction_reference' ), wp_get_current_user()->display_name ? wp_get_current_user()->display_name : __( 'system', 'acrirail-hosted-checkout-for-woocommerce' ) ) ); } finally { self::$busy = false; } }
}
