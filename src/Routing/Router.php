<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Selects enabled providers. Currency routing and fallback are provided by Acrirail Pro. */
class ACRIHOCH_Router {
	public static function providers() { return array( 'cray', 'paystack', 'flutterwave', 'dodo' ); }
	public static function adapter( $id ) { $classes = array( 'cray' => 'ACRIHOCH_Cray_Adapter', 'paystack' => 'ACRIHOCH_Paystack_Adapter', 'flutterwave' => 'ACRIHOCH_Flutterwave_Adapter', 'dodo' => 'ACRIHOCH_Dodo_Adapter' ); return isset( $classes[ $id ] ) && class_exists( $classes[ $id ] ) ? new $classes[ $id ]() : null; }
	public static function enabled( $id ) { return 'yes' === (string) ACRIHOCH_Settings::get( $id, 'enabled', 'no' ) && ! self::conflict( $id ); }
	public static function conflict( $id ) { if ( 'cray' !== $id ) { return false; } $active = (array) get_option( 'active_plugins', array() ); return ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'cray-wc-secure/cray-wc-secure.php' ) ) || in_array( 'cray-wc-secure/cray-wc-secure.php', $active, true ); }
	public static function for_currency( $currency ) {
		$currency = strtoupper( (string) $currency );
		$out = array();
		foreach ( self::providers() as $id ) {
			$adapter = self::adapter( $id );
			if ( $adapter && self::enabled( $id ) && in_array( $currency, $adapter->supported_currencies(), true ) ) {
				$out[] = $id;
			}
		}
		return apply_filters( 'acrihoch_providers_for_currency', $out, $currency );
	}
	public static function is_allowed( $provider, $currency ) {
		$allowed = in_array( $provider, self::for_currency( $currency ), true );
		return (bool) apply_filters( 'acrihoch_provider_is_allowed', $allowed, $provider, $currency );
	}
	public static function checkout_mode() {
		return apply_filters( 'acrihoch_checkout_mode', 'B' ) === 'A' ? 'A' : 'B';
	}
	public static function is_primary( $provider, $currency ) {
		$available = self::for_currency( $currency );
		$primary = $available && $available[0] === $provider;
		return (bool) apply_filters( 'acrihoch_provider_is_primary', $primary, $provider, $currency );
	}
}
