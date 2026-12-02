<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Encrypted provider settings and routing settings. */
class ACRIHOCH_Settings {
	private static $cache;

	public static function all() {
		if ( null !== self::$cache ) { return self::$cache; }
		$stored       = get_option( 'acrihoch_settings', array() );
		self::$cache  = is_array( $stored ) ? self::decrypt_tree( $stored ) : array();
		return self::$cache;
	}

	public static function reset_cache() { self::$cache = null; }

	public static function get( $provider, $key, $default = '' ) {
		$all = self::all();
		return isset( $all[ $provider ][ $key ] ) ? $all[ $provider ][ $key ] : $default;
	}

	public static function provider( $provider ) { $all = self::all(); return isset( $all[ $provider ] ) ? $all[ $provider ] : array(); }

	/**
	 * Merge a submitted tree into the existing tree. Missing providers are preserved.
	 * A provider form posts a hidden enabled=no field so an unchecked checkbox disables it.
	 *
	 * @param array $input Submitted settings.
	 */
	public static function save( $input ) {
		$old = self::all();
		$out = $old;
		foreach ( (array) $input as $provider => $fields ) {
			$provider = sanitize_key( $provider );
			if ( ! is_array( $fields ) ) { continue; }
			$out[ $provider ] = isset( $out[ $provider ] ) && is_array( $out[ $provider ] ) ? $out[ $provider ] : array();
			foreach ( $fields as $flag => $flag_value ) {
				$flag = self::normalise_key( $provider, $flag );
				if ( '_clear' === substr( $flag, -6 ) && '1' === (string) $flag_value ) {
					unset( $out[ $provider ][ substr( $flag, 0, -6 ) ] );
				}
			}
			foreach ( $fields as $key => $value ) {
				$key = self::normalise_key( $provider, $key );
				if ( '_clear' === substr( $key, -6 ) ) { continue; }
				if ( 'enabled' === $key ) { $out[ $provider ][ $key ] = 'yes' === (string) $value ? 'yes' : 'no'; continue; }
				if ( 'routing' === $provider ) {
					$currency = strtoupper( preg_replace( '/[^A-Z0-9]/', '', (string) $key ) );
					if ( 3 === strlen( $currency ) ) { $out[ $provider ][ $currency ] = self::provider_list( $value ); }
					continue;
				}
				if ( self::is_secret( $key ) ) {
					$value = trim( (string) $value );
					if ( '' === $value ) { continue; }
				}
				$out[ $provider ][ $key ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( (string) $value );
			}
		}
		self::$cache = $out;
		update_option( 'acrihoch_settings', self::encrypt_tree( $out ), false );
	}

	private static function provider_list( $value ) { return array_values( array_filter( array_map( 'sanitize_key', (array) $value ) ) ); }
	private static function normalise_key( $provider, $key ) { return 'routing' === $provider ? strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key ) ) : sanitize_key( $key ); }
	public static function is_secret( $key ) { return (bool) preg_match( '/(key|secret|token|hash|password|credential)/i', (string) $key ); }
	public static function has_secret( $provider, $key ) { return '' !== (string) self::get( $provider, $key, '' ); }
	public static function webhook_url( $provider ) { return rest_url( 'acrihoch/v1/webhook/' . rawurlencode( $provider ) ); }
	public static function legacy_webhook_url() { return rest_url( 'cray-secure/v1/webhook' ); }

	private static function crypt_key() { return hash( 'sha256', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true ); }
	private static function encrypt( $value ) {
		$key = self::crypt_key();
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return 'sbox:' . base64_encode( $nonce . sodium_crypto_secretbox( (string) $value, $nonce, substr( $key, 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) ) );
		}
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv = function_exists( 'random_bytes' ) ? random_bytes( 16 ) : openssl_random_pseudo_bytes( 16 );
			return 'enc2:' . base64_encode( $iv . openssl_encrypt( (string) $value, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv ) );
		}
		return 'unavailable:' . hash_hmac( 'sha256', (string) $value, $key );
	}
	private static function decrypt( $value ) {
		$value = (string) $value;
		if ( 0 === strpos( $value, 'sbox:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $value, 5 ), true );
			if ( false !== $raw && strlen( $raw ) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) { return (string) sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( self::crypt_key(), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) ); }
		}
		if ( 0 === strpos( $value, 'enc2:' ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $value, 5 ), true );
			if ( false !== $raw && strlen( $raw ) > 16 ) { return (string) openssl_decrypt( substr( $raw, 16 ), 'AES-256-CBC', self::crypt_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) ); }
		}
		if ( 0 === strpos( $value, 'enc:' ) && function_exists( 'openssl_decrypt' ) ) { $raw = base64_decode( substr( $value, 4 ), true ); if ( false !== $raw && strlen( $raw ) > 16 ) { return (string) openssl_decrypt( substr( $raw, 16 ), 'AES-256-CBC', self::crypt_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) ); } }
		return 0 === strpos( $value, 'unavailable:' ) ? '' : $value;
	}
	private static function encrypt_tree( $tree ) { $out = array(); foreach ( $tree as $provider => $fields ) { $out[ $provider ] = array(); foreach ( (array) $fields as $key => $value ) { $out[ $provider ][ $key ] = self::is_secret( $key ) ? self::encrypt( $value ) : $value; } } return $out; }
	private static function decrypt_tree( $tree ) { $out = array(); foreach ( $tree as $provider => $fields ) { $out[ $provider ] = array(); foreach ( (array) $fields as $key => $value ) { $out[ $provider ][ $key ] = self::is_secret( $key ) ? self::decrypt( $value ) : $value; } } return $out; }
}
