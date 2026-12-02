<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Provider-fed reporting helpers. */
class ACRIHOCH_Reports {
	public static function store_day( $timestamp, $timezone = null ) {
		$timezone = $timezone instanceof DateTimeZone ? $timezone : ( function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ) );
		$date = new DateTimeImmutable( (string) $timestamp, new DateTimeZone( 'UTC' ) );
		return $date->setTimezone( $timezone )->format( 'Y-m-d' );
	}

	public static function shortfall_minor( $value, $currency ) {
		$value = (string) $value;
		return false !== strpos( $value, '.' ) ? ACRIHOCH_Money::to_minor( $value, $currency ) : (int) $value;
	}

	public static function daily_balance( $from, $to, $provider = '' ) {
		$first = ACRIHOCH_Store::first_payment_at( $provider );
		if ( $first && $first > $from ) { $from = $first; }
		$rows = ACRIHOCH_Store::rows_for_insights( $from, $to, $provider ); $days = array();
		foreach ( $rows as $row ) {
			$day = self::store_day( $row['created_at'] );
			if ( ! isset( $days[ $day ] ) ) { $days[ $day ] = self::empty_day(); }
			if ( 'success' === $row['status'] ) {
				$currency = strtoupper( (string) $row['currency'] ); $fee = (int) $row['fee_minor']; $net = null !== $row['net_minor'] ? (int) $row['net_minor'] : (int) $row['amount_minor'] - $fee;
				if ( ! isset( $days[ $day ]['currencies'][ $currency ] ) ) { $days[ $day ]['currencies'][ $currency ] = array( 'charged' => 0, 'fee' => 0, 'net' => 0 ); }
				$days[ $day ]['currencies'][ $currency ]['charged'] += (int) $row['amount_minor']; $days[ $day ]['currencies'][ $currency ]['fee'] += $fee; $days[ $day ]['currencies'][ $currency ]['net'] += $net;
				$days[ $day ]['charged'] += (int) $row['amount_minor']; $days[ $day ]['fee'] += $fee; $days[ $day ]['net'] += $net;
				if ( function_exists( 'wc_get_order' ) && ! empty( $row['order_id'] ) ) {
					$order = wc_get_order( (int) $row['order_id'] );
					if ( $order ) { $shortfall = $order->get_meta( '_acrihoch_shortfall', true ); if ( '' !== (string) $shortfall ) { $minor = self::shortfall_minor( $shortfall, $currency ); $days[ $day ]['shortfalls'] += (float) ACRIHOCH_Money::to_major( $minor, $currency ); $days[ $day ]['shortfalls_by_currency'][ $currency ] = ( $days[ $day ]['shortfalls_by_currency'][ $currency ] ?? 0 ) + $minor; } }
				}
			}
			if ( 'mismatch' === $row['status'] ) { $days[ $day ]['balanced'] = false; }
		}
		$start = self::day_start( $from ); $end = self::day_start( $to );
		for ( $date = $start; $date < $end; $date = $date->modify( '+1 day' ) ) { $day = $date->format( 'Y-m-d' ); if ( ! isset( $days[ $day ] ) ) { $days[ $day ] = self::empty_day(); } }
		ksort( $days ); return $days;
	}

	public static function failure_groups( $from, $to, $provider = '' ) {
		$rows = ACRIHOCH_Store::rows_for_insights( $from, $to, $provider ); $groups = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( $row['status'], array( 'failed', 'abandoned', 'reversed' ), true ) ) { continue; }
			$key = ! empty( $row['reason_code'] ) ? $row['reason_code'] : ''; $message = (string) $row['reason_message'];
			if ( 'abandoned' === $row['status'] && ! $key && ! $message ) { $key = 'cancelled'; $message = __( 'Customer cancelled or abandoned', 'acrirail-hosted-checkout-for-woocommerce' ); }
			$lower = strtolower( $key . ' ' . $message );
			foreach ( array( 'insufficient_funds' => array( 'insufficient', 'funds', 'balance' ), 'expired_card' => array( 'expired', 'expiry' ), 'limit_velocity' => array( 'limit', 'velocity' ), 'fraud_security' => array( 'fraud', 'security', 'risk' ), 'authentication' => array( 'pin', 'otp', 'auth', '3ds' ), 'timeout' => array( 'timeout' ), 'invalid_instrument' => array( 'invalid card', 'invalid account', 'invalid number' ), 'processor_error' => array( 'processor', 'system', 'internal' ), 'issuer_declined' => array( 'declined', 'referred', 'do_not_proceed', ' 01', ' 02', ' 05' ), 'cancelled' => array( 'cancel', 'abandon' ) ) as $group => $needles ) { foreach ( $needles as $needle ) { if ( false !== strpos( $lower, $needle ) ) { $key = $group; break 2; } } }
			if ( ! $key ) { $key = $message ? 'unclassified' : 'failed_no_reason'; }
			if ( ! isset( $groups[ $key ] ) ) { $groups[ $key ] = array( 'count' => 0, 'message' => $message, 'raw' => isset( $row['reason_raw'] ) ? $row['reason_raw'] : '' ); }
			++$groups[ $key ]['count'];
		}
		return $groups;
	}

	private static function empty_day() { return array( 'charged' => 0, 'fee' => 0, 'net' => 0, 'shortfalls' => 0.0, 'shortfalls_by_currency' => array(), 'currencies' => array(), 'balanced' => true ); }
	private static function day_start( $timestamp ) { $timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ); $date = new DateTimeImmutable( (string) $timestamp, new DateTimeZone( 'UTC' ) ); return $date->setTimezone( $timezone )->setTime( 0, 0, 0 ); }
}
