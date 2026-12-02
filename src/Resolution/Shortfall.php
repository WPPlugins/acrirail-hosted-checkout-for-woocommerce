<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Admin-only shortfall acceptance facade. */
class ACRIHOCH_Shortfall {
	public static function accept( $order, $expected_provider_reference = '' ) { return ACRIHOCH_Engine::accept_shortfall( $order, $expected_provider_reference ); }
	public static function allowed( $order_minor, $provider_minor, $currency, $reported_currency ) { $difference = (int) $order_minor - (int) $provider_minor; $limit = (int) pow( 10, ACRIHOCH_Support::decimals( $currency ) ); return $difference > 0 && $difference < $limit && strtoupper( (string) $currency ) === strtoupper( (string) $reported_currency ); }
}
