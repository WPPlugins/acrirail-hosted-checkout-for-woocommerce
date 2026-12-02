<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** WooCommerce Checkout Blocks payment method integration. */
class ACRIHOCH_Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {
	protected $name;
	public function __construct( $name ) { $this->name = $name; }
	public function get_name() { return $this->name; }
	public function initialize() {}
	public static function gateway_title( $name ) { $settings = get_option( 'woocommerce_' . sanitize_key( $name ) . '_settings', array() ); $default = ucfirst( str_replace( array( 'acrihoch_', '_payments' ), '', $name ) ); return ! empty( $settings['title'] ) ? sanitize_text_field( $settings['title'] ) : sprintf( /* translators: %s: payment provider name */ __( 'Pay with %s', 'acrirail-hosted-checkout-for-woocommerce' ), $default ); }
	public static function gateway_description( $name ) { $settings = get_option( 'woocommerce_' . sanitize_key( $name ) . '_settings', array() ); $default = ucfirst( str_replace( array( 'acrihoch_', '_payments' ), '', $name ) ); return ! empty( $settings['description'] ) ? sanitize_textarea_field( $settings['description'] ) : sprintf( /* translators: %s: payment provider name */ __( 'You will be taken to %s to complete payment.', 'acrirail-hosted-checkout-for-woocommerce' ), $default ); }
	public function is_active() { $provider = str_replace( 'acrihoch_', '', $this->name ); $currency = function_exists( 'get_woocommerce_currency' ) ? strtoupper( get_woocommerce_currency() ) : ''; $adapter = ACRIHOCH_Router::adapter( $provider ); if ( ! $adapter || ! ACRIHOCH_Router::enabled( $provider ) || ! in_array( $currency, $adapter->supported_currencies(), true ) || ! ACRIHOCH_Router::is_allowed( $provider, $currency ) ) { return false; } return 'B' === ACRIHOCH_Router::checkout_mode() || ACRIHOCH_Router::is_primary( $provider, $currency ); }
	public function get_payment_method_script_handles() { wp_register_script( 'acrihoch-blocks-' . $this->name, ACRIHOCH_URL . 'assets/js/blocks.js', array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ), ACRIHOCH_VERSION, true ); return array( 'acrihoch-blocks-' . $this->name ); }
	public function get_payment_method_data() { return array( 'title' => self::gateway_title( $this->name ), 'description' => self::gateway_description( $this->name ), 'is_active' => $this->is_active() ); }
}
