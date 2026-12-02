<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** WooCommerce money adapter. */
class ACRIHOCH_Money {
	public static function order_minor( $order ) {
		return ACRIHOCH_Support::to_minor( $order->get_total(), $order->get_currency() );
	}
	public static function to_minor( $amount, $currency ) { return ACRIHOCH_Support::to_minor( $amount, $currency ); }
	public static function to_major( $amount, $currency ) { return ACRIHOCH_Support::to_major( $amount, $currency ); }
}
