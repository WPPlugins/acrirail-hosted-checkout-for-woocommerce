<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Fast webhook intake: verify, store, acknowledge, then queue resolution. */
class ACRIHOCH_RestController {
	public static function init() { add_action( 'rest_api_init', array( __CLASS__, 'routes' ) ); }
	public static function routes() { register_rest_route( 'acrihoch/v1', '/webhook/(?P<provider>cray|paystack|flutterwave|dodo)', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'handle' ), 'permission_callback' => '__return_true' ) ); register_rest_route( 'cray-secure/v1', '/webhook', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'legacy_cray' ), 'permission_callback' => '__return_true' ) ); }
	public static function legacy_cray( $request ) { if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'cray-wc-secure/cray-wc-secure.php' ) ) { return new WP_REST_Response( array( 'ok' => false ), 409 ); } $request->set_param( 'provider', 'cray' ); return self::handle( $request ); }
	public static function handle( $request ) {
		$provider = sanitize_key( $request->get_param( 'provider' ) );
		$adapter = ACRIHOCH_Router::adapter( $provider );
		if ( ! $adapter ) { return new WP_REST_Response( array( 'ok' => false ), 404 ); }
		$parsed = $adapter->parse_webhook( $request );
		$raw = (string) $request->get_body();
		$hash = hash( 'sha256', $raw );
		$dedupe = hash( 'sha256', $provider . '|' . ( isset( $parsed['event_id'] ) && $parsed['event_id'] ? $parsed['event_id'] : $hash ) );
		$valid = $adapter->verify_signature( $request, ACRIHOCH_Settings::provider( $provider ) );
		$decoded = json_decode( $raw, true );
		$event = array( 'provider' => $provider, 'event_id' => isset( $parsed['event_id'] ) ? substr( sanitize_text_field( $parsed['event_id'] ), 0, 190 ) : '', 'dedupe_key' => $dedupe, 'event_type' => isset( $parsed['type'] ) ? substr( sanitize_text_field( $parsed['type'] ), 0, 100 ) : '', 'merchant_reference' => isset( $parsed['reference'] ) ? substr( sanitize_text_field( $parsed['reference'] ), 0, 100 ) : '', 'provider_reference' => isset( $parsed['provider_reference'] ) ? substr( sanitize_text_field( $parsed['provider_reference'] ), 0, 100 ) : '', 'signature_valid' => $valid ? 1 : 0, 'verify_result' => $valid ? 'queued' : 'rejected', 'status' => 'received', 'redacted_payload' => wp_json_encode( ACRIHOCH_Support::redact( isset( $parsed['payload'] ) ? $parsed['payload'] : array(), $adapter->redact_keys() ) ), 'raw_body' => $valid ? ( is_array( $decoded ) ? wp_json_encode( ACRIHOCH_Support::redact( $decoded, $adapter->redact_keys() ) ) : ACRIHOCH_Support::redact( $raw, $adapter->redact_keys() ) ) : '', 'payload_hash' => $hash, 'attempts' => 0 );
		if ( ! $valid ) {
			$event['dedupe_key'] = hash( 'sha256', $dedupe . '|rejected|' . self::signature_fingerprint( $request ) );
			$event['status'] = 'rejected';
			$event['verify_result'] = 'rejected';
			if ( ACRIHOCH_Store::claim_event( $event ) ) { ACRIHOCH_Store::update_event( $event['dedupe_key'], array( 'error' => 'invalid signature', 'processed_at' => current_time( 'mysql', true ) ) ); }
			return new WP_REST_Response( array( 'ok' => false ), 403 );
		}
		if ( ! ACRIHOCH_Store::claim_event( $event ) ) { return new WP_REST_Response( array( 'ok' => true, 'duplicate' => true ), 200 ); }
		if ( ! empty( $parsed['reference'] ) ) { self::queue( $provider, $parsed['reference'], $dedupe ); }
		return new WP_REST_Response( array( 'ok' => true, 'queued' => true ), 200 );
	}
	private static function signature_fingerprint( $request ) { return hash( 'sha256', implode( '|', array( $request->get_header( 'x-paystack-signature' ), $request->get_header( 'verif-hash' ), $request->get_header( 'webhook-signature' ), $request->get_header( 'x-cray-signature' ), $request->get_header( 'cray-signature' ) ) ) ); }
	public static function queue( $provider, $reference, $dedupe ) { $args = array( 'provider' => $provider, 'reference' => $reference, 'dedupe' => $dedupe ); if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'acrihoch_process_webhook', $args, 'acrirail-hosted-checkout-for-woocommerce' ) ) { return; } if ( function_exists( 'as_enqueue_async_action' ) ) { as_enqueue_async_action( 'acrihoch_process_webhook', $args, 'acrirail-hosted-checkout-for-woocommerce' ); } elseif ( ! wp_next_scheduled( 'acrihoch_process_webhook', array( $provider, $reference, $dedupe ) ) ) { wp_schedule_single_event( time() + 1, 'acrihoch_process_webhook', array( $provider, $reference, $dedupe ) ); } }
	public static function process( $provider, $reference, $dedupe ) { $event = ACRIHOCH_Store::get_event( $dedupe ); if ( ! $event ) { return; } if ( in_array( strtolower( (string) $event['status'] ), array( 'paid', 'success', 'failed', 'abandoned', 'reversed', 'mismatch', 'second_payment', 'ignored' ), true ) ) { return; } $order = ACRIHOCH_Store::find_order( $provider, $reference ); if ( ! $order ) { ACRIHOCH_Store::update_event( $dedupe, array( 'status' => 'ignored', 'processed_at' => current_time( 'mysql', true ) ) ); return; } $outcome = ACRIHOCH_Engine::verify_order( $order, 'webhook', array() ); ACRIHOCH_Store::update_event( $dedupe, array( 'status' => $outcome, 'verify_result' => $outcome, 'attempts' => (int) $event['attempts'] + 1, 'processed_at' => current_time( 'mysql', true ) ) ); }
}
