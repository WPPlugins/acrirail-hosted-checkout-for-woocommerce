<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Common adapter plumbing. */
abstract class ACRIHOCH_Abstract_Adapter implements ACRIHOCH_Adapter {
	protected $settings = array();
	protected $provider = '';
	public function __construct() { $this->settings = ACRIHOCH_Settings::provider( $this->id() ); }
	public function label() { return ucfirst( $this->id() ); }
	public function settings_fields() { return array(); }
	public function supports( $feature ) { return in_array( $feature, array( 'hosted', 'refunds' ), true ); }
	public function refund( $request ) { return new WP_Error( 'acrihoch_refunds_unsupported', __( 'Refunds are not configured for this provider.', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
	public function field_limits() { return array( 'state' => 50, 'city' => 50, 'street' => 100, 'postcode' => 20, 'first_name' => 50, 'last_name' => 50, 'phone' => 20, 'customer_name' => 100 ); }
	public function redact_keys() { return array(); }
	public function reason_groups() { return array( 'insufficient_funds' => array( 'insufficient', 'funds', 'balance' ), 'expired_card' => array( 'expired', 'expiry' ), 'limit_velocity' => array( 'limit', 'velocity', 'exceed' ), 'fraud_security' => array( 'fraud', 'security', 'risk', 'suspect' ), 'timeout' => array( 'timeout', 'timed out' ), 'invalid_instrument' => array( 'invalid card', 'invalid account', 'invalid number' ), 'processor_error' => array( 'processor', 'system', 'internal', 'server' ), 'issuer_declined' => array( 'declined', 'referred', 'refer', 'do_not_proceed', ' 01', ' 02', ' 05' ), 'authentication' => array( 'pin', 'otp', 'auth', '3ds' ), 'cancelled' => array( 'cancel', 'abandon' ) ); }
	public function status_map() { return array( 'success' => 'success', 'successful' => 'success', 'succeeded' => 'success', 'failed' => 'failed', 'declined' => 'failed', 'cancelled' => 'abandoned', 'canceled' => 'abandoned', 'abandoned' => 'abandoned', 'reversed' => 'reversed', 'pending' => 'pending', 'processing' => 'pending' ); }
	public function reason_fields( $data ) {
		foreach ( array( 'gateway_response', 'processor_response', 'response' ) as $json_key ) { if ( isset( $data[ $json_key ] ) && is_string( $data[ $json_key ] ) ) { $decoded = json_decode( $data[ $json_key ], true ); if ( is_array( $decoded ) ) { $data[ $json_key ] = $decoded; } } }
		$paths = array( 'provider_message', 'gateway_response.gatewayCode', 'gateway_response.gatewayRecommendation', 'gateway_response.acquirerCode', 'gateway_response.acquirerMessage', 'gatewayCode', 'gatewayRecommendation', 'acquirerCode', 'acquirerMessage', 'response_code', 'response_message', 'status_reason', 'failure_reason', 'decline_code', 'processor_code', 'processor_response', 'processor_response.message', 'processor_response.code', 'message', 'error.message', 'error.code', 'response.message', 'response.code' );
		$found = array();
		foreach ( $paths as $path ) { $value = ACRIHOCH_Support::path( $data, $path ); if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) { $found[ $path ] = sanitize_text_field( (string) $value ); } }
		$approval = array( 'approved', 'approve', '00', 'proceed', 'success', 'successful' );
		foreach ( $found as $path => $value ) { if ( in_array( strtolower( trim( $value ) ), $approval, true ) ) { unset( $found[ $path ] ); } }
		$message = '';
		foreach ( array( 'gateway_response.gatewayRecommendation', 'gateway_response.acquirerMessage', 'gatewayRecommendation', 'acquirerMessage', 'provider_message', 'response_message', 'failure_reason', 'processor_response.message', 'response.message', 'message', 'error.message' ) as $path ) { if ( isset( $found[ $path ] ) ) { $message = $found[ $path ]; break; } }
		$code = '';
		foreach ( array( 'gateway_response.gatewayCode', 'gateway_response.acquirerCode', 'gatewayCode', 'acquirerCode', 'response_code', 'decline_code', 'processor_code', 'processor_response.code', 'error.code', 'response.code' ) as $path ) { if ( isset( $found[ $path ] ) ) { $code = $found[ $path ]; break; } }
		return array( 'code' => $code, 'message' => $message, 'raw' => $found, 'group' => $this->group_reason( trim( $code . ' ' . $message ) ) );
	}
	protected function group_reason( $message ) { $message = ' ' . strtolower( (string) $message ); foreach ( $this->reason_groups() as $group => $needles ) { foreach ( $needles as $needle ) { if ( false !== strpos( $message, strtolower( $needle ) ) ) { return $group; } } } return $message ? 'unclassified' : 'failed_no_reason'; }
	protected function key( $name ) { return trim( (string) ( isset( $this->settings[ $name ] ) ? $this->settings[ $name ] : '' ) ); }
	protected function environment() { return 'live' === (string) $this->key( 'environment' ) ? 'live' : 'test'; }
	protected function request( $method, $url, $headers = array(), $body = null ) {
		$args = array( 'headers' => array_merge( array( 'Accept' => 'application/json', 'Content-Type' => 'application/json' ), $headers ) );
		if ( null !== $body ) { $args['body'] = wp_json_encode( $body ); }
		return ACRIHOCH_Support::request( $method, $url, $args, 'acrihoch-' . $this->id() );
	}
	protected function bearer_headers( $key ) { return array( 'Authorization' => 'Bearer ' . $key ); }
	protected function amount( $request, $currency = '' ) { return ACRIHOCH_Money::to_minor( isset( $request['amount'] ) ? $request['amount'] : 0, $currency ? $currency : ( isset( $request['currency'] ) ? $request['currency'] : '' ) ); }
	protected function result( $status = 'pending' ) { return array( 'status' => $status, 'reference_echo' => '', 'provider_reference' => '', 'amount_minor' => 0, 'currency' => '', 'fee_minor' => null, 'net_minor' => null, 'channel' => '', 'card_masked' => '', 'reason' => array( 'code' => '', 'message' => '', 'raw' => array() ), 'raw' => array(), 'transport_error' => false, 'top_level_success' => null ); }
	protected function normalize_status( $value ) { $map = $this->status_map(); $key = strtolower( trim( (string) $value ) ); return isset( $map[ $key ] ) ? $map[ $key ] : 'unknown'; }
	protected function customer( $request ) { $name = trim( (string) ( isset( $request['first_name'] ) ? $request['first_name'] : '' ) . ' ' . (string) ( isset( $request['last_name'] ) ? $request['last_name'] : '' ) ); return array( 'email' => (string) ( isset( $request['email'] ) ? $request['email'] : '' ), 'name' => ACRIHOCH_Support::fit( $name, 100 ), 'phone' => ACRIHOCH_Support::fit( isset( $request['phone'] ) ? $request['phone'] : '', 20 ) ); }
}
