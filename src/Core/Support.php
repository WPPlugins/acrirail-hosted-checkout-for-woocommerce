<?php
/**
 * Shared support services.
 *
 * @package Acrihoch
 */

defined( 'ABSPATH' ) || exit;

/**
 * Small, provider-neutral helpers used by the plugin.
 */
class ACRIHOCH_Support {

	/** @var array Currency decimal overrides. */
	private static $decimals = array(
		'BIF' => 0, 'CLP' => 0, 'DJF' => 0, 'GNF' => 0, 'JPY' => 0, 'KMF' => 0,
		'KRW' => 0, 'PYG' => 0, 'RWF' => 0, 'UGX' => 0, 'VND' => 0, 'VUV' => 0,
		'XAF' => 0, 'XOF' => 0, 'XPF' => 0,
	);

	/**
	 * Generate a UUID v4 without a dependency.
	 *
	 * @return string
	 */
	public static function uuid() {
		$bytes = function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 );
		$bytes[6] = chr( ord( $bytes[6] ) & 0x0f | 0x40 );
		$bytes[8] = chr( ord( $bytes[8] ) & 0x3f | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	/**
	 * Currency decimal count.
	 *
	 * @param string $currency Currency.
	 * @return int
	 */
	public static function decimals( $currency ) {
		$currency = strtoupper( (string) $currency );
		if ( isset( self::$decimals[ $currency ] ) ) {
			return self::$decimals[ $currency ];
		}
		if ( function_exists( 'wc_get_price_decimals' ) ) {
			return (int) wc_get_price_decimals();
		}
		return 2;
	}

	/**
	 * Convert a decimal amount to integer minor units without a float comparison.
	 *
	 * @param mixed  $amount Amount.
	 * @param string $currency Currency.
	 * @return int
	 */
	public static function to_minor( $amount, $currency ) {
		$amount   = trim( (string) $amount );
		$decimals = self::decimals( $currency );
		$negative = 0 === strpos( $amount, '-' );
		$amount   = ltrim( $amount, '+-' );
		$parts    = explode( '.', $amount, 2 );
		$whole    = preg_replace( '/\D/', '', $parts[0] );
		$frac     = isset( $parts[1] ) ? preg_replace( '/\D/', '', $parts[1] ) : '';
		$whole    = '' === $whole ? '0' : $whole;
		if ( $decimals > 0 ) {
			$frac = str_pad( substr( $frac, 0, $decimals ), $decimals, '0' );
		}
		$minor = (int) $whole * (int) pow( 10, $decimals ) + ( '' === $frac ? 0 : (int) $frac );
		return $negative ? -$minor : $minor;
	}

	/**
	 * Render an integer minor amount as a two-part decimal string.
	 *
	 * @param int    $minor Minor amount.
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function to_major( $minor, $currency ) {
		$decimals = self::decimals( $currency );
		$minor    = (int) $minor;
		$sign     = $minor < 0 ? '-' : '';
		$minor    = abs( $minor );
		if ( 0 === $decimals ) {
			return $sign . (string) $minor;
		}
		$base = (int) pow( 10, $decimals );
		return $sign . (string) floor( $minor / $base ) . '.' . str_pad( (string) ( $minor % $base ), $decimals, '0', STR_PAD_LEFT );
	}

	/**
	 * Restrict a string by characters, preserving UTF-8 boundaries.
	 *
	 * @param string $value Value.
	 * @param int    $limit Limit.
	 * @return string
	 */
	public static function fit( $value, $limit ) {
		$value = trim( wp_strip_all_tags( (string) $value ) );
		$limit = max( 1, (int) $limit );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $limit, 'UTF-8' );
		}
		return substr( $value, 0, $limit );
	}

	public static function fit_field( $field, $value, $limit, $order = null ) {
		$value = (string) $value;
		if ( 'state' === $field && $order && function_exists( 'WC' ) && WC() && WC()->countries ) {
			$states = WC()->countries->get_states( strtoupper( (string) $order->get_billing_country() ) );
			$needle = self::state_key( $value );
			if ( is_array( $states ) ) {
				foreach ( $states as $code => $label ) {
					$label_key = self::state_key( $label );
					if ( $needle === self::state_key( $code ) || $needle === $label_key || ( $label_key && 0 === strpos( $needle, $label_key ) ) ) { $value = (string) $code; break; }
				}
			}
		}
		$limit = (int) apply_filters( 'acrihoch_field_limit', $limit, $field, $order );
		return self::fit( $value, $limit );
	}

	private static function state_key( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/\b(province|state|region|department)\b/u', '', $value );
		if ( function_exists( 'remove_accents' ) ) { $value = remove_accents( $value ); }
		return preg_replace( '/[^a-z0-9]+/', '', $value );
	}

	/**
	 * Redact values recursively for logs and stored webhook payloads.
	 *
	 * @param mixed $value Value.
	 * @param array $extra Extra key names.
	 * @return mixed
	 */
	public static function redact( $value, $extra = array() ) {
		$keys = array_merge(
			array( 'key', 'secret', 'token', 'authorization', 'signature', 'webhook', 'cvv', 'cvc', 'pan', 'card_number', 'number', 'expiry', 'expires', 'subaccount', 'customer_name' ),
			(array) $extra
		);
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$name = strtolower( (string) $key );
				$hide = false;
				foreach ( $keys as $needle ) {
					if ( false !== strpos( $name, strtolower( (string) $needle ) ) ) {
						$hide = true;
						break;
					}
				}
				$out[ $key ] = $hide ? ( false !== strpos( $name, 'customer_name' ) ? self::name_initials( $item ) : '[redacted]' ) : self::redact( $item, $extra );
			}
			return $out;
		}
		if ( is_object( $value ) ) {
			return self::redact( get_object_vars( $value ), $extra );
		}
		if ( is_string( $value ) ) {
			$value = preg_replace( '/\b\d{13,19}\b/', '****', $value );
			$value = preg_replace( '/([?&](?:key|token|signature|secret|order_key)=[^&]+)/i', '$1', $value );
			$value = preg_replace( '/([?&](?:key|token|signature|secret|order_key)=)[^&]+/i', '$1[redacted]', $value );
			$value = preg_replace( '/\b([A-Z0-9._%+-])[A-Z0-9._%+-]*@([A-Z0-9.-]+\.[A-Z]{2,})\b/i', '$1***@$2', $value );
		}
		return $value;
	}

	private static function name_initials( $value ) {
		if ( is_array( $value ) ) { $value = implode( ' ', array_map( 'strval', $value ) ); }
		$parts = preg_split( '/\s+/u', trim( (string) $value ), -1, PREG_SPLIT_NO_EMPTY );
		$initials = array();
		foreach ( $parts as $part ) {
			$initial = function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1, 'UTF-8' ) : substr( $part, 0, 1 );
			if ( '' !== $initial ) { $initials[] = $initial . '***'; }
		}
		return implode( ' ', $initials );
	}

	/**
	 * API request wrapper. Transport failures stay distinguishable from provider failures.
	 *
	 * @param string       $method Method.
	 * @param string       $url URL.
	 * @param array        $args Arguments.
	 * @param string       $source Log source.
	 * @return array|WP_Error
	 */
	public static function request( $method, $url, $args, $source ) {
		$args['method']  = strtoupper( $method );
		$args['timeout'] = min( 30, max( 1, isset( $args['timeout'] ) ? (int) $args['timeout'] : 30 ) );
		$res             = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			ACRIHOCH_Logger::write( $source, 'Transport error: ' . $res->get_error_code(), 'warning' );
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = (string) wp_remote_retrieve_body( $res );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			$data = array( 'raw' => self::redact( $body ) );
		}
		$data['_http_code'] = $code;
		if ( $code >= 500 ) {
			return new WP_Error( 'acrihoch_http_' . $code, __( 'Provider server error', 'acrirail-hosted-checkout-for-woocommerce' ) );
		}
		return $data;
	}

	/**
	 * Return an untrusted field from a provider payload.
	 *
	 * @param array  $data Payload.
	 * @param string $path Slash-separated path.
	 * @return mixed
	 */
	public static function path( $data, $path ) {
		$current = $data;
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $current ) || ! array_key_exists( $part, $current ) ) {
				return null;
			}
			$current = $current[ $part ];
		}
		return $current;
	}
}
