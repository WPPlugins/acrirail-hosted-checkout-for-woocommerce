<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Exact integer-unit success matcher used by the resolution engine. */
class ACRIHOCH_Matcher {
	public static function success( $result, $reference, $amount_minor, $currency, $initiated_currency = '' ) {
		$actual_currency = strtoupper( (string) ( ! empty( $result['currency'] ) ? $result['currency'] : $initiated_currency ) );
		return ! empty( $result['top_level_success'] ) && 'success' === (string) $result['status'] && hash_equals( (string) $reference, (string) ( isset( $result['reference_echo'] ) ? $result['reference_echo'] : '' ) ) && (int) $amount_minor === (int) ( isset( $result['amount_minor'] ) ? $result['amount_minor'] : 0 ) && strtoupper( (string) $currency ) === $actual_currency;
	}
}
