<?php
/**
 * Flutterwave Standard adapter. Endpoints and fields follow the public Standard,
 * Verify Transaction and Webhooks documentation read 15 Nov 2026.
 * @package Acrihoch
 */
defined( 'ABSPATH' ) || exit;

class ACRIHOCH_Flutterwave_Adapter extends ACRIHOCH_Abstract_Adapter {
	public function id() { return 'flutterwave'; }
	public function label() { return 'Flutterwave'; }
	public function settings_fields() { return array( 'environment' => 'test', 'secret_key' => '', 'secret_hash' => '', 'payment_options' => array( 'card', 'banktransfer', 'ussd', 'account', 'mobilemoney' ) ); }
	public function supported_currencies() { return array( 'NGN', 'GHS', 'KES', 'UGX', 'TZS', 'ZAR', 'USD', 'GBP', 'EUR' ); }
	public function supports( $feature ) { return in_array( $feature, array( 'hosted', 'refunds', 'partial_refunds' ), true ); }
	private function base() { return 'https://api.flutterwave.com/v3'; }
	public function initialize( $request ) {
		$body = array( 'tx_ref' => $request['reference'], 'amount' => ACRIHOCH_Money::to_major( ACRIHOCH_Money::to_minor( $request['amount'], $request['currency'] ), $request['currency'] ), 'currency' => strtoupper( $request['currency'] ), 'redirect_url' => $request['return_url'], 'customer' => array( 'email' => $request['email'], 'name' => ACRIHOCH_Support::fit( trim( $request['first_name'] . ' ' . $request['last_name'] ), 100 ), 'phonenumber' => ACRIHOCH_Support::fit( preg_replace( '/\s+/', '', $request['phone'] ), 20 ) ), 'meta' => array( array( 'metaname' => 'acrihoch_order_id', 'metavalue' => (string) $request['order_id'] ), array( 'metaname' => 'acrihoch_reference', 'metavalue' => $request['reference'] ) ), 'customizations' => array( 'title' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), 'description' => sprintf( /* translators: %s: order number */ __( 'Order %s', 'acrirail-hosted-checkout-for-woocommerce' ), $request['order_id'] ) ) );
		$options = isset( $this->settings['payment_options'] ) && is_array( $this->settings['payment_options'] ) ? array_map( 'sanitize_key', $this->settings['payment_options'] ) : array(); if ( $options ) { $body['payment_options'] = implode( ',', $options ); }
		$res = $this->request( 'POST', $this->base() . '/payments', $this->bearer_headers( $this->key( 'secret_key' ) ), $body ); if ( is_wp_error( $res ) ) { return $res; }
		if ( 'success' !== ( isset( $res['status'] ) ? $res['status'] : '' ) || empty( $res['data']['link'] ) ) { return new WP_Error( 'acrihoch_flutterwave_initialize', sanitize_text_field( isset( $res['message'] ) ? $res['message'] : __( 'Payment initialization failed', 'acrirail-hosted-checkout-for-woocommerce' ) ) ); }
		return array( 'url' => esc_url_raw( $res['data']['link'] ), 'provider_reference' => '' );
	}
	public function verify( $reference, $attempt ) {
		$id = ! empty( $attempt['provider_reference'] ) && ctype_digit( (string) $attempt['provider_reference'] ) ? (string) $attempt['provider_reference'] : '';
		$url = $id ? $this->base() . '/transactions/' . rawurlencode( $id ) . '/verify' : add_query_arg( 'tx_ref', rawurlencode( $reference ), $this->base() . '/transactions/verify_by_reference' );
		$res = $this->request( 'GET', $url, $this->bearer_headers( $this->key( 'secret_key' ) ) ); if ( is_wp_error( $res ) ) { return array_merge( $this->result( 'unknown' ), array( 'transport_error' => true ) ); }
		$data = isset( $res['data'] ) && is_array( $res['data'] ) ? $res['data'] : array(); $out = $this->result( $this->normalize_status( isset( $data['status'] ) ? $data['status'] : '' ) ); $currency = strtoupper( (string) ( isset( $data['currency'] ) ? $data['currency'] : '' ) ); $type = strtolower( (string) ( isset( $data['payment_type'] ) ? $data['payment_type'] : '' ) ); $card = isset( $data['card'] ) && is_array( $data['card'] ) ? $data['card'] : array();
		$out['reference_echo'] = (string) ( isset( $data['tx_ref'] ) ? $data['tx_ref'] : '' ); $out['provider_reference'] = (string) ( isset( $data['flw_ref'] ) ? $data['flw_ref'] : ( isset( $data['id'] ) ? $data['id'] : '' ) ); $out['amount_minor'] = ACRIHOCH_Money::to_minor( isset( $data['amount'] ) ? $data['amount'] : 0, $currency ); $out['currency'] = $currency; $out['channel'] = $type; $out['card_masked'] = ! empty( $card['last_4digits'] ) ? '**** ' . substr( preg_replace( '/\D/', '', $card['last_4digits'] ), -4 ) : ''; $out['reason'] = $this->reason_fields( $data ); $out['raw'] = ACRIHOCH_Support::redact( $data, $this->redact_keys() ); $out['top_level_success'] = 'success' === ( isset( $res['status'] ) ? $res['status'] : '' );
		if ( isset( $data['app_fee'] ) || isset( $data['merchant_fee'] ) ) { $out['fee_minor'] = ACRIHOCH_Money::to_minor( (float) ( isset( $data['app_fee'] ) ? $data['app_fee'] : 0 ) + (float) ( isset( $data['merchant_fee'] ) ? $data['merchant_fee'] : 0 ), $currency ); } return $out;
	}
	public function parse_webhook( $request ) { $body = json_decode( (string) $request->get_body(), true ); if ( ! is_array( $body ) ) { return array(); } $data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : $body; return array( 'event_id' => (string) ( isset( $body['event'] ) ? $body['event'] : 'charge.completed' ) . ':' . (string) ( isset( $data['id'] ) ? $data['id'] : '' ), 'type' => (string) ( isset( $body['event'] ) ? $body['event'] : 'charge.completed' ), 'reference' => (string) ( isset( $data['tx_ref'] ) ? $data['tx_ref'] : ( isset( $body['tx_ref'] ) ? $body['tx_ref'] : '' ) ), 'provider_reference' => (string) ( isset( $data['id'] ) ? $data['id'] : '' ), 'payload' => $body ); }
	public function verify_signature( $request, $keys ) { $sig = (string) $request->get_header( 'verif-hash' ); $expected = (string) $this->key( 'secret_hash' ); return '' !== $sig && '' !== $expected && hash_equals( $expected, $sig ); }
	public function refund( $request ) { $body = array( 'amount' => ACRIHOCH_Money::to_major( $request['amount_minor'], $request['currency'] ), 'id' => (int) $request['provider_reference'] ); $res = $this->request( 'POST', $this->base() . '/transactions/' . (int) $request['provider_reference'] . '/refund', $this->bearer_headers( $this->key( 'secret_key' ) ), $body ); return is_wp_error( $res ) ? $res : ( 'success' === ( isset( $res['status'] ) ? $res['status'] : '' ) ? $res : new WP_Error( 'acrihoch_flutterwave_refund', __( 'Refund request failed.', 'acrirail-hosted-checkout-for-woocommerce' ) ) ); }
}
