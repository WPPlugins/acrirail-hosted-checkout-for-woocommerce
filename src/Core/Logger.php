<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Redacting WooCommerce logger. */
class ACRIHOCH_Logger {
	public static function write( $source, $message, $level = 'notice', $context = array() ) {
		if ( 'debug' === $level && 'yes' !== get_option( 'acrihoch_debug', 'no' ) ) {
			return;
		}
		$line = (string) $message;
		if ( $context ) {
			$line .= ' ' . wp_json_encode( ACRIHOCH_Support::redact( $context ) );
		}
		$line = (string) ACRIHOCH_Support::redact( $line );
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( in_array( $level, array( 'emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug' ), true ) ? $level : 'notice', $line, array( 'source' => sanitize_key( $source ) ) );
		}
	}
}
