<?php
/**
 * Paystack adapter. Endpoints and fields follow Paystack's public Accept Payments,
 * Verify Transaction and Webhooks documentation read 15 Nov 2026.
 * @package Acrihoch
 */
defined( 'ABSPATH' ) || exit;

class ACRIHOCH_Paystack_Adapter extends ACRIHOCH_Abstract_Adapter {
	public function id() { return 'paystack'; }
	public function label() { return 'Paystack'; }
	public function settings_fields() { return array( 'environment' => 'test', 'secret_key' => '', 'channels' => array( 'card', 'bank', 'bank_transfer', 'ussd', 'qr', 'mobile_money' ) ); }
	public function supported_currencies() { return array( 'NGN', 'GHS', 'ZAR', 'USD', 'KES' ); }
	public function supports( $feature ) { return in_array( $feature, array( 'hosted', 'refunds', 'partial_refunds' ), true ); }
	private function base() { return 'https://api.paystack.co'; }
	public function initialize( $request ) {
		$body = array( 'email' => $request['email'], 'amount' => (string) ACRIHOCH_Money::to_minor( $request['amount'], $request['currency'] ), 'currency' => strtoupper( $request['currency'] ), 'reference' => $request['reference'], 'callback_url' => $request['return_url'], 'metadata' => array( 'acrihoch_order_id' => (int) $request['order_id'], 'acrihoch_reference' => $request['reference'] ) );
		$channels = array_values( array_intersect( (array) $this->key( 'channels' ), array( 'card', 'bank', 'bank_transfer', 'ussd', 'qr', 'mobile_money', 'eft', 'apple_pay' ) ) );
		if ( $channels ) { $body['channels'] = $channels; }
		$res = $this->request( 'POST', $this->base() . '/transaction/initialize', $this->bearer_headers( $this->key( 'secret_key' ) ), $body );
		if ( is_wp_error( $res ) ) { return $res; }
		if ( empty( $res['status'] ) || empty( $res['data']['authorization_url'] ) ) { return new WP_Error( 'acrihoch_paystack_initialize', sanitize_text_field( isset( $res['message'] ) ? $res['message'] : __( 'Payment initialization failed', 'acrirail-hosted-checkout-for-woocommerce' ) ) ); }
		return array( 'url' => esc_url_raw( $res['data']['authorization_url'] ), 'provider_reference' => (string) ( isset( $res['data']['reference'] ) ? $res['data']['reference'] : '' ), 'session_id' => (string) ( isset( $res['data']['access_code'] ) ? $res['data']['access_code'] : '' ) );
	}
	public function verify( $reference, $attempt ) {
		$res = $this->request( 'GET', $this->base() . '/transaction/verify/' . rawurlencode( $reference ), $this->bearer_headers( $this->key( 'secret_key' ) ) );
		if ( is_wp_error( $res ) ) { return array_merge( $this->result( 'unknown' ), array( 'transport_error' => true ) ); }
		$data = isset( $res['data'] ) && is_array( $res['data'] ) ? $res['data'] : array(); $out = $this->result( $this->normalize_status( isset( $data['status'] ) ? $data['status'] : '' ) );
		$currency = strtoupper( (string) ( isset( $data['currency'] ) ? $data['currency'] : '' ) ); $auth = isset( $data['authorization'] ) && is_array( $data['authorization'] ) ? $data['authorization'] : array();
		$out['reference_echo'] = (string) ( isset( $data['reference'] ) ? $data['reference'] : '' ); $out['provider_reference'] = (string) ( isset( $data['id'] ) ? $data['id'] : '' ); $out['amount_minor'] = (int) ( isset( $data['requested_amount'] ) && is_numeric( $data['requested_amount'] ) ? $data['requested_amount'] : ( isset( $data['amount'] ) ? $data['amount'] : 0 ) ); $out['currency'] = $currency; $out['channel'] = (string) ( isset( $data['channel'] ) ? $data['channel'] : '' ); $out['card_masked'] = ! empty( $auth['last4'] ) ? '**** ' . substr( preg_replace( '/\D/', '', $auth['last4'] ), -4 ) : '';
		if ( isset( $data['fees'] ) && is_numeric( $data['fees'] ) ) { $out['fee_minor'] = (int) $data['fees']; $out['net_minor'] = (int) ( isset( $data['amount'] ) ? $data['amount'] : 0 ) - (int) $data['fees']; }
		$out['reason'] = $this->reason_fields( $data ); $out['raw'] = ACRIHOCH_Support::redact( $data, $this->redact_keys() ); $out['top_level_success'] = ! empty( $res['status'] ); return $out;
	}
	public function parse_webhook( $request ) { $body = json_decode( (string) $request->get_body(), true ); if ( ! is_array( $body ) ) { return array(); } $data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array(); return array( 'event_id' => (string) ( isset( $body['event'] ) ? $body['event'] : '' ) . ':' . (string) ( isset( $data['id'] ) ? $data['id'] : '' ), 'type' => (string) ( isset( $body['event'] ) ? $body['event'] : '' ), 'reference' => (string) ( isset( $data['reference'] ) ? $data['reference'] : '' ), 'provider_reference' => (string) ( isset( $data['id'] ) ? $data['id'] : '' ), 'payload' => $body ); }
	public function verify_signature( $request, $keys ) { $signature = (string) $request->get_header( 'x-paystack-signature' ); return '' !== $signature && hash_equals( strtolower( hash_hmac( 'sha512', (string) $request->get_body(), (string) $this->key( 'secret_key' ) ) ), strtolower( $signature ) ); }
	public function refund( $request ) { $body = array( 'transaction' => (string) $request['provider_reference'], 'amount' => (int) $request['amount_minor'] ); $res = $this->request( 'POST', $this->base() . '/refund', $this->bearer_headers( $this->key( 'secret_key' ) ), $body ); return is_wp_error( $res ) ? $res : ( ! empty( $res['status'] ) ? $res : new WP_Error( 'acrihoch_paystack_refund', __( 'Refund request failed.', 'acrirail-hosted-checkout-for-woocommerce' ) ) ); }
}
