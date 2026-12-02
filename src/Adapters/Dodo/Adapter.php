<?php
/**
 * Dodo Payments adapter. Uses documented checkout sessions, payment retrieval and
 * Standard Webhooks endpoints read 15 Nov 2026.
 * @package Acrihoch
 */
defined( 'ABSPATH' ) || exit;

class ACRIHOCH_Dodo_Adapter extends ACRIHOCH_Abstract_Adapter {
	public function id() { return 'dodo'; }
	public function label() { return 'Dodo Payments'; }
	public function settings_fields() { return array( 'environment' => 'test', 'api_key' => '', 'webhook_secret' => '', 'product_id' => '' ); }
	public function supported_currencies() { return array( 'USD', 'EUR', 'GBP', 'NGN', 'ZAR', 'KES', 'GHS', 'INR', 'CAD', 'AUD' ); }
	public function supports( $feature ) { return in_array( $feature, array( 'hosted', 'refunds', 'partial_refunds' ), true ); }
	public function status_map() { return array_merge( parent::status_map(), array( 'paid' => 'success' ) ); }
	private function base() { return 'https://' . ( 'live' === $this->environment() ? 'live' : 'test' ) . '.dodopayments.com'; }
	private function headers() { return array( 'Authorization' => 'Bearer ' . $this->key( 'api_key' ) ); }
	public function initialize( $request ) {
		$body = array( 'product_cart' => array( array( 'product_id' => $this->key( 'product_id' ), 'quantity' => 1, 'amount' => ACRIHOCH_Money::to_minor( $request['amount'], $request['currency'] ) ) ), 'customer' => array( 'email' => $request['email'], 'name' => ACRIHOCH_Support::fit( trim( $request['first_name'] . ' ' . $request['last_name'] ), 100 ) ), 'return_url' => $request['return_url'], 'metadata' => array( 'acrihoch_reference' => $request['reference'], 'acrihoch_order_id' => (string) $request['order_id'] ) );
		$res = $this->request( 'POST', $this->base() . '/checkouts', $this->headers(), $body ); if ( is_wp_error( $res ) ) { return $res; }
		$url = isset( $res['checkout_url'] ) ? $res['checkout_url'] : ( isset( $res['url'] ) ? $res['url'] : '' ); if ( '' === $url ) { return new WP_Error( 'acrihoch_dodo_initialize', __( 'Payment initialization failed.', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		return array( 'url' => esc_url_raw( $url ), 'session_id' => (string) ( isset( $res['session_id'] ) ? $res['session_id'] : '' ) );
	}
	public function verify( $reference, $attempt ) {
		$pid = (string) ( isset( $attempt['provider_reference'] ) ? $attempt['provider_reference'] : '' ); if ( '' === $pid ) { return array_merge( $this->result( 'pending' ), array( 'reference_echo' => $reference ) ); }
		$res = $this->request( 'GET', $this->base() . '/payments/' . rawurlencode( $pid ), $this->headers() ); if ( is_wp_error( $res ) ) { return array_merge( $this->result( 'unknown' ), array( 'transport_error' => true ) ); }
		$status = isset( $res['status'] ) ? $res['status'] : ''; $out = $this->result( $this->normalize_status( $status ) ); $metadata = isset( $res['metadata'] ) && is_array( $res['metadata'] ) ? $res['metadata'] : array(); $currency = strtoupper( (string) ( isset( $res['currency'] ) ? $res['currency'] : '' ) );
		$out['reference_echo'] = (string) ( isset( $metadata['acrihoch_reference'] ) ? $metadata['acrihoch_reference'] : $reference ); $out['provider_reference'] = (string) ( isset( $res['payment_id'] ) ? $res['payment_id'] : $pid ); $tax = (int) ( isset( $res['tax'] ) ? $res['tax'] : 0 ); $out['amount_minor'] = (int) ( isset( $res['total_amount'] ) ? $res['total_amount'] : ( isset( $res['amount'] ) ? $res['amount'] : 0 ) ) - $tax; $out['currency'] = $currency; $out['channel'] = (string) ( isset( $res['payment_method_type'] ) ? $res['payment_method_type'] : 'hosted' ); $out['reason'] = $this->reason_fields( $res ); $out['raw'] = ACRIHOCH_Support::redact( $res, $this->redact_keys() ); $out['top_level_success'] = in_array( strtolower( (string) $status ), array( 'succeeded', 'success', 'paid' ), true ); return $out;
	}
	public function parse_webhook( $request ) { $body = json_decode( (string) $request->get_body(), true ); if ( ! is_array( $body ) ) { return array(); } $data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : $body; return array( 'event_id' => (string) $request->get_header( 'webhook-id' ), 'type' => (string) ( isset( $body['type'] ) ? $body['type'] : ( isset( $body['event_type'] ) ? $body['event_type'] : '' ) ), 'reference' => (string) ( isset( $data['metadata']['acrihoch_reference'] ) ? $data['metadata']['acrihoch_reference'] : '' ), 'provider_reference' => (string) ( isset( $data['payment_id'] ) ? $data['payment_id'] : '' ), 'payload' => $body ); }
	public function verify_signature( $request, $keys ) {
		$id = (string) $request->get_header( 'webhook-id' ); $timestamp = (string) $request->get_header( 'webhook-timestamp' ); $signature = (string) $request->get_header( 'webhook-signature' ); $secret = $this->key( 'webhook_secret' ); if ( '' === $id || '' === $timestamp || '' === $signature || '' === $secret || abs( time() - (int) $timestamp ) > 300 ) { return false; }
		$key = 0 === strpos( $secret, 'whsec_' ) ? base64_decode( substr( $secret, 6 ), true ) : $secret; if ( false === $key || '' === $key ) { return false; } $expected = base64_encode( hash_hmac( 'sha256', $id . '.' . $timestamp . '.' . (string) $request->get_body(), $key, true ) ); foreach ( preg_split( '/\s+/', trim( $signature ) ) as $part ) { $bits = explode( ',', $part, 2 ); if ( 2 === count( $bits ) && 'v1' === $bits[0] && hash_equals( $expected, $bits[1] ) ) { return true; } } return false;
	}
	public function refund( $request ) { $body = array( 'payment_id' => (string) $request['provider_reference'], 'amount' => (int) $request['amount_minor'] ); $res = $this->request( 'POST', $this->base() . '/refunds', $this->headers(), $body ); return is_wp_error( $res ) ? $res : $res; }
}
