<?php
/**
 * Plugin Name: Acrirail Hosted Checkout for WooCommerce
 * Description: Hosted checkout for WooCommerce that works with Cray, Paystack, Flutterwave and Dodo Payments. An order is marked paid only after server-side verification.
 * Version: 1.0.2
 * Requires at least: 6.3
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.2
 * Author: Vant, Inc.
 * Author URI: https://vanthq.io
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: acrirail-hosted-checkout-for-woocommerce
 * Domain Path: /languages
 *
 * @package Acrihoch
 */


/*
 * Copyright (C) 2026 Vant, Inc.
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation; either version 2 of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
 * PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */

defined( 'ABSPATH' ) || exit;

define( 'ACRIHOCH_VERSION', '1.0.2' );
define( 'ACRIHOCH_FILE', __FILE__ );
define( 'ACRIHOCH_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACRIHOCH_URL', plugin_dir_url( __FILE__ ) );

require_once ACRIHOCH_DIR . 'src/Core/Support.php';
require_once ACRIHOCH_DIR . 'src/Core/Logger.php';
require_once ACRIHOCH_DIR . 'src/Core/Settings.php';
require_once ACRIHOCH_DIR . 'src/Core/Money.php';
require_once ACRIHOCH_DIR . 'src/Data/Schema.php';
require_once ACRIHOCH_DIR . 'src/Data/Store.php';
require_once ACRIHOCH_DIR . 'src/Adapters/AdapterInterface.php';
require_once ACRIHOCH_DIR . 'src/Adapters/AbstractAdapter.php';
require_once ACRIHOCH_DIR . 'src/Adapters/Cray/Adapter.php';
require_once ACRIHOCH_DIR . 'src/Adapters/Paystack/Adapter.php';
require_once ACRIHOCH_DIR . 'src/Adapters/Flutterwave/Adapter.php';
require_once ACRIHOCH_DIR . 'src/Adapters/Dodo/Adapter.php';
require_once ACRIHOCH_DIR . 'src/Routing/Router.php';
require_once ACRIHOCH_DIR . 'src/Resolution/Engine.php';
require_once ACRIHOCH_DIR . 'src/Resolution/Matcher.php';
require_once ACRIHOCH_DIR . 'src/Resolution/Shortfall.php';
require_once ACRIHOCH_DIR . 'src/Resolution/StatusGuard.php';
require_once ACRIHOCH_DIR . 'src/Resolution/StatusChecks.php';
require_once ACRIHOCH_DIR . 'src/Webhooks/RestController.php';
require_once ACRIHOCH_DIR . 'src/Migration/FromCray.php';
require_once ACRIHOCH_DIR . 'src/Cli/Commands.php';
require_once ACRIHOCH_DIR . 'src/Insights/Admin.php';
require_once ACRIHOCH_DIR . 'src/Insights/Reports.php';
require_once ACRIHOCH_DIR . 'src/Insights/FailureReasons.php';

register_activation_hook( __FILE__, 'acrihoch_activate' );
function acrihoch_activate() { ACRIHOCH_Schema::install(); if ( ACRIHOCH_Router::conflict( 'cray' ) ) { update_option( 'acrihoch_cray_migration_pending', 'yes', false ); } elseif ( get_option( 'woocommerce_cray_payments_settings', array() ) && ! get_option( 'acrihoch_cray_migrated_at' ) ) { ACRIHOCH_Migration::from_cray( false ); acrihoch_sync_woo_gateway_settings( array( 'cray' ) ); } if ( ! wp_next_scheduled( 'acrihoch_reconcile' ) ) { wp_schedule_event( time() + 300, 'acrihoch_five_minutes', 'acrihoch_reconcile' ); } }
register_deactivation_hook( __FILE__, 'acrihoch_deactivate' );
function acrihoch_deactivate() { wp_clear_scheduled_hook( 'acrihoch_reconcile' ); wp_clear_scheduled_hook( 'acrihoch_process_webhook' ); }

add_filter( 'cron_schedules', 'acrihoch_cron_schedules' );
function acrihoch_cron_schedules( $schedules ) { $schedules['acrihoch_five_minutes'] = array( 'interval' => 300, 'display' => esc_html__( 'Every five minutes', 'acrirail-hosted-checkout-for-woocommerce' ) ); return $schedules; }

add_action( 'before_woocommerce_init', 'acrihoch_declare_compatibility' );
function acrihoch_declare_compatibility() { if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) { \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ACRIHOCH_FILE, true ); \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ACRIHOCH_FILE, true ); } }

add_action( 'woocommerce_blocks_loaded', 'acrihoch_register_blocks', 1 );

add_action( 'plugins_loaded', 'acrihoch_init', 20 );
function acrihoch_init() {
	ACRIHOCH_Schema::maybe_install();
	acrihoch_maybe_migrate_cray();
	ACRIHOCH_RestController::init();
	ACRIHOCH_StatusGuard::init();
	ACRIHOCH_Cli::init();
	add_action( 'acrihoch_process_webhook', 'acrihoch_process_webhook_job', 10, 3 );
	add_action( 'acrihoch_status_check', 'acrihoch_status_check_job', 10, 2 );
	add_action( 'acrihoch_reconcile', 'acrihoch_reconcile_job' );
	if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Payment_Gateway' ) ) { return; }
	require_once ACRIHOCH_DIR . 'src/Gateways/Gateway.php';
	require_once ACRIHOCH_DIR . 'src/Gateways/ProviderGateways.php';
	add_filter( 'woocommerce_payment_gateways', 'acrihoch_register_gateways' );
	add_filter( 'woocommerce_payment_gateways', 'acrihoch_hide_legacy_gateways', 999 );
	if ( did_action( 'woocommerce_blocks_loaded' ) ) { acrihoch_register_blocks(); }
	if ( is_admin() ) { ACRIHOCH_Admin::init(); }
	do_action( 'acrihoch_loaded' );
}
function acrihoch_maybe_migrate_cray() { if ( ACRIHOCH_Router::conflict( 'cray' ) ) { return; } if ( ( 'yes' === get_option( 'acrihoch_cray_migration_pending' ) || get_option( 'woocommerce_cray_payments_settings', array() ) ) && ! get_option( 'acrihoch_cray_migrated_at' ) ) { ACRIHOCH_Migration::from_cray( false ); acrihoch_sync_woo_gateway_settings( array( 'cray' ) ); delete_option( 'acrihoch_cray_migration_pending' ); } }
function acrihoch_register_gateways( $gateways ) { foreach ( array( 'cray', 'paystack', 'flutterwave', 'dodo' ) as $provider ) { $gateways[] = 'ACRIHOCH_' . ucfirst( $provider ) . '_Gateway'; } return $gateways; }
function acrihoch_hide_legacy_gateways( $gateways ) { foreach ( $gateways as $key => $gateway ) { $class = is_object( $gateway ) ? get_class( $gateway ) : (string) $gateway; if ( 0 === strpos( $class, 'VantPay_' ) ) { unset( $gateways[ $key ] ); } } return $gateways; }
function acrihoch_register_blocks() { static $registered = false; if ( $registered || ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) { return; } $registered = true; require_once ACRIHOCH_DIR . 'src/Gateways/Blocks.php'; add_action( 'woocommerce_blocks_payment_method_type_registration', function ( $registry ) { foreach ( array( 'acrihoch_cray', 'acrihoch_paystack', 'acrihoch_flutterwave', 'acrihoch_dodo' ) as $id ) { $registry->register( new ACRIHOCH_Blocks( $id ) ); } }, 1 ); }
function acrihoch_sync_woo_gateway_settings( $providers ) { foreach ( (array) $providers as $provider ) { $id = 'acrihoch_' . sanitize_key( $provider ); $settings = get_option( 'woocommerce_' . $id . '_settings', array() ); $settings['enabled'] = 'yes' === (string) ACRIHOCH_Settings::get( $provider, 'enabled', 'no' ) ? 'yes' : 'no'; update_option( 'woocommerce_' . $id . '_settings', $settings, false ); } }
function acrihoch_process_webhook_job( $provider, $reference, $dedupe ) { ACRIHOCH_RestController::process( sanitize_key( $provider ), sanitize_text_field( $reference ), sanitize_key( $dedupe ) ); }
function acrihoch_status_check_job( $provider, $reference ) { ACRIHOCH_StatusChecks::run( sanitize_key( $provider ), sanitize_text_field( $reference ) ); }
function acrihoch_reconcile_job() { if ( ! ACRIHOCH_Store::lock( 'reconcile', 240 ) ) { return; } try { $orders = wc_get_orders( array( 'limit' => 30, 'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - 72 * HOUR_IN_SECONDS ), 'status' => array( 'pending', 'on-hold', 'failed', 'cancelled' ), 'meta_key' => '_acrihoch_payment_verified', 'meta_compare' => 'NOT EXISTS' ) ); $calls = 0; foreach ( $orders as $order ) { if ( $calls >= 30 ) { break; } ACRIHOCH_Engine::verify_order( $order, 'reconcile', array() ); ++$calls; } ACRIHOCH_Logger::write( 'acrihoch-reconcile', 'Reconcile run complete', 'notice', array( 'calls' => $calls ) ); } finally { ACRIHOCH_Store::unlock( 'reconcile' ); } }

add_action( 'woocommerce_api_acrihoch_return', 'acrihoch_legacy_return_handler' );
add_action( 'woocommerce_api_cray_wcs_return', 'acrihoch_legacy_return_handler' );
function acrihoch_legacy_return_handler() { $order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; $key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; $order = $order_id ? wc_get_order( $order_id ) : false; if ( ! $order || ! hash_equals( (string) $order->get_order_key(), $key ) ) { wp_safe_redirect( wc_get_page_permalink( 'cart' ) ); exit; } if ( ! $order->get_meta( '_acrihoch_provider' ) && $order->get_meta( '_cray_reference' ) ) { $order->update_meta_data( '_acrihoch_provider', 'cray' ); $order->update_meta_data( '_acrihoch_reference', $order->get_meta( '_cray_reference' ) ); $order->save(); } ACRIHOCH_Engine::verify_order( $order, 'return', array() ); wp_safe_redirect( $order->get_checkout_order_received_url() ); exit; }
