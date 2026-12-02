<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Administrative setup, insights and provider settings. */
class ACRIHOCH_Admin {
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ) );
		add_action( 'woocommerce_order_action_acrihoch_check_status', array( __CLASS__, 'order_check_status' ) );
		add_action( 'woocommerce_order_action_acrihoch_accept_shortfall', array( __CLASS__, 'order_accept_shortfall' ) );
		add_action( 'admin_post_acrihoch_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_acrihoch_save_wizard', array( __CLASS__, 'save_wizard' ) );
		add_action( 'admin_post_acrihoch_migrate_cray', array( __CLASS__, 'migrate_cray' ) );
		add_action( 'admin_post_acrihoch_accept_shortfall', array( __CLASS__, 'accept_shortfall' ) );
	}
	public static function notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_GET['page'] ) || 'acrihoch-insights' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'cray-wc-secure/cray-wc-secure.php' ) ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Deactivate Cray Secure Payments first; your settings and orders will be carried over.', 'acrirail-hosted-checkout-for-woocommerce' ) . '</p></div>';
		}
	}
	public static function order_actions( $actions ) { $actions['acrihoch_check_status'] = __( 'Check payment status', 'acrirail-hosted-checkout-for-woocommerce' ); $actions['acrihoch_accept_shortfall'] = __( 'Accept payment with shortfall', 'acrirail-hosted-checkout-for-woocommerce' ); return $actions; }
	public static function order_check_status( $order ) { ACRIHOCH_Engine::verify_order( $order, 'order-action', array() ); }
	public static function order_accept_shortfall( $order ) { if ( current_user_can( 'manage_woocommerce' ) ) { ACRIHOCH_Engine::accept_shortfall( $order ); } }
	public static function assets( $hook ) { if ( false !== strpos( $hook, 'acrihoch-insights' ) ) { wp_enqueue_style( 'acrihoch-admin', ACRIHOCH_URL . 'assets/css/admin.css', array(), ACRIHOCH_VERSION ); } }
	public static function menu() { add_submenu_page( 'woocommerce', __( 'Acrirail Hosted Checkout', 'acrirail-hosted-checkout-for-woocommerce' ), __( 'Acrirail', 'acrirail-hosted-checkout-for-woocommerce' ), 'manage_woocommerce', 'acrihoch-insights', array( __CLASS__, 'page' ) ); }
	private static function guard() { if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'acrirail-hosted-checkout-for-woocommerce' ) ); } check_admin_referer( 'acrihoch_admin' ); }
	public static function redirect( $tab ) { wp_safe_redirect( admin_url( 'admin.php?page=acrihoch-insights&tab=' . sanitize_key( $tab ) . '&saved=1' ) ); exit; }
	public static function save_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		check_admin_referer( 'acrihoch_admin' );
		$input = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : array();
		ACRIHOCH_Settings::save( $input ); acrihoch_sync_woo_gateway_settings( array_keys( $input ) ); self::redirect( 'settings' );
	}
	public static function save_wizard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		check_admin_referer( 'acrihoch_admin' );
		$input = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? map_deep( wp_unslash( $_POST['settings'] ), 'sanitize_text_field' ) : array();
		ACRIHOCH_Settings::save( $input ); acrihoch_sync_woo_gateway_settings( array_keys( $input ) ); self::redirect( apply_filters( 'acrihoch_wizard_next_tab', 'settings' ) );
	}

	public static function migrate_cray() { self::guard(); if ( ! ACRIHOCH_Router::conflict( 'cray' ) ) { ACRIHOCH_Migration::from_cray( false ); acrihoch_sync_woo_gateway_settings( array( 'cray' ) ); } self::redirect( 'wizard' ); }
	public static function accept_shortfall() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'You do not have permission to access this page.', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		check_admin_referer( 'acrihoch_admin' );
		$order = isset( $_POST['order_id'] ) ? wc_get_order( absint( wp_unslash( $_POST['order_id'] ) ) ) : false;
		if ( $order ) { ACRIHOCH_Engine::accept_shortfall( $order, isset( $_POST['expect'] ) ? sanitize_text_field( wp_unslash( $_POST['expect'] ) ) : '' ); }
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=acrihoch-insights' ) ); exit;
	}

	public static function dates() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only date filters.
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$to = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$from = self::valid_date( $from ); $to = self::valid_date( $to );
		return array( $from ? self::store_boundary( $from ) : '1970-01-01 00:00:00', $to ? self::store_boundary( $to, true ) : self::store_boundary( self::store_date() , true ), $from, $to );
	}
	private static function range() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only range filter on a capability-restricted screen.
		$choice = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '7d';
		if ( 'all' === $choice ) { $first = ACRIHOCH_Store::first_payment_at(); if ( ! $first ) { $first = '1970-01-01 00:00:00'; } return array( $first, self::store_boundary( self::store_date(), true ), $choice ); }
		if ( 'custom' === $choice ) { $dates = self::dates(); return array( $dates[0], $dates[1], $choice ); }
		$today = self::store_date();
		if ( 'month' === $choice ) { $from = substr( $today, 0, 7 ) . '-01'; }
		else { $days = 'today' === $choice ? 0 : ( '30d' === $choice ? 30 : 7 ); $from = ( new DateTimeImmutable( $today, self::store_timezone() ) )->modify( '-' . $days . ' days' )->format( 'Y-m-d' ); }
		return array( self::store_boundary( $from ), self::store_boundary( $today, true ), $choice );
	}
	private static function valid_date( $date ) { if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) { return ''; } $parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, self::store_timezone() ); return $parsed && $parsed->format( 'Y-m-d' ) === $date ? $date : ''; }
	private static function store_timezone() { return function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' ); }
	private static function store_date() { return ( new DateTimeImmutable( 'now', self::store_timezone() ) )->format( 'Y-m-d' ); }
	private static function store_boundary( $date, $exclusive_end = false ) { $time = $exclusive_end ? '00:00:00' : '00:00:00'; $value = new DateTimeImmutable( $date . ' ' . $time, self::store_timezone() ); if ( $exclusive_end ) { $value = $value->modify( '+1 day' ); } return $value->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ); }
	public static function currencies() { $list = array( get_woocommerce_currency() ); foreach ( ACRIHOCH_Router::providers() as $provider ) { $adapter = ACRIHOCH_Router::adapter( $provider ); if ( $adapter ) { $list = array_merge( $list, $adapter->supported_currencies() ); } } return array_values( array_unique( array_map( 'strtoupper', $list ) ) ); }
	public static function tabs() { $tabs = array( 'insights' => __( 'Insights', 'acrirail-hosted-checkout-for-woocommerce' ), 'wizard' => __( 'Setup wizard', 'acrirail-hosted-checkout-for-woocommerce' ), 'settings' => __( 'Providers', 'acrirail-hosted-checkout-for-woocommerce' ) ); return apply_filters( 'acrihoch_admin_tabs', $tabs ); }
	private static function nav( $tab ) { echo '<nav class="nav-tab-wrapper">'; foreach ( self::tabs() as $key => $label ) { echo '<a class="nav-tab ' . ( $tab === $key ? 'nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=acrihoch-insights&tab=' . $key ) ) . '">' . esc_html( $label ) . '</a>'; } do_action( 'acrihoch_admin_nav_after' ); echo '</nav>'; }
	public static function page() { if ( ! current_user_can( 'manage_woocommerce' ) ) { return; } $tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selector on a capability-restricted screen.
		$candidate = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'insights'; $tab = isset( $tabs[ $candidate ] ) ? $candidate : 'insights'; echo '<div class="wrap acrihoch-wrap"><h1>' . esc_html__( 'Acrirail Hosted Checkout', 'acrirail-hosted-checkout-for-woocommerce' ) . '</h1>'; self::nav( $tab ); if ( 'wizard' === $tab ) { self::wizard(); } elseif ( 'settings' === $tab ) { self::settings(); } elseif ( 'insights' === $tab ) { self::insights(); } else { do_action( 'acrihoch_admin_render_tab', $tab ); } echo '</div>'; }

	private static function field_label( $key ) {
		$labels = array(
			'environment'       => __( 'Environment', 'acrirail-hosted-checkout-for-woocommerce' ),
			'secret_key'        => __( 'Secret key', 'acrirail-hosted-checkout-for-woocommerce' ),
			'secret_hash'       => __( 'Verification hash', 'acrirail-hosted-checkout-for-woocommerce' ),
			'webhook_key'       => __( 'Webhook key', 'acrirail-hosted-checkout-for-woocommerce' ),
			'webhook_secret'    => __( 'Webhook secret', 'acrirail-hosted-checkout-for-woocommerce' ),
			'api_key'           => __( 'API key', 'acrirail-hosted-checkout-for-woocommerce' ),
			'product_id'        => __( 'Product ID', 'acrirail-hosted-checkout-for-woocommerce' ),
			'subaccount_token'  => __( 'Subaccount token', 'acrirail-hosted-checkout-for-woocommerce' ),
			'channels'          => __( 'Channels', 'acrirail-hosted-checkout-for-woocommerce' ),
			'payment_options'   => __( 'Payment options', 'acrirail-hosted-checkout-for-woocommerce' ),
			'payment_mode'      => __( 'Payment mode', 'acrirail-hosted-checkout-for-woocommerce' ),
			'fee_bearer'        => __( 'Fee bearer', 'acrirail-hosted-checkout-for-woocommerce' ),
			'amount_format'     => __( 'Amount format', 'acrirail-hosted-checkout-for-woocommerce' ),
			'whole_unit_totals' => __( 'Whole-unit totals', 'acrirail-hosted-checkout-for-woocommerce' ),
			'enabled'           => __( 'Enabled', 'acrirail-hosted-checkout-for-woocommerce' ),
		);
		return isset( $labels[ $key ] ) ? $labels[ $key ] : ucwords( str_replace( '_', ' ', $key ) );
	}

	private static function provider_field( $provider, $key, $default, $current, $wizard = false ) {
		$is_secret = ACRIHOCH_Settings::is_secret( $key );
		$value = isset( $current[ $key ] ) ? $current[ $key ] : $default;
		if ( is_array( $value ) ) { $value = implode( ',', array_map( 'sanitize_text_field', $value ) ); }
		if ( $is_secret ) { $value = ''; }
		$options = array();
		if ( 'environment' === $key ) { $options = array( 'test' => __( 'Test', 'acrirail-hosted-checkout-for-woocommerce' ), 'live' => __( 'Live', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		if ( 'payment_mode' === $key ) { $options = array( 'hosted' => __( 'Hosted', 'acrirail-hosted-checkout-for-woocommerce' ), 'direct' => __( 'Direct', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		if ( 'fee_bearer' === $key ) { $options = array( 'merchant' => __( 'Merchant', 'acrirail-hosted-checkout-for-woocommerce' ), 'customer' => __( 'Customer', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		if ( 'amount_format' === $key ) { $options = array( 'number' => __( 'Minor-unit number', 'acrirail-hosted-checkout-for-woocommerce' ), 'string' => __( 'Major-unit string', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		if ( 'whole_unit_totals' === $key ) { $options = array( 'no' => __( 'No', 'acrirail-hosted-checkout-for-woocommerce' ), 'yes' => __( 'Yes', 'acrirail-hosted-checkout-for-woocommerce' ) ); }
		$name = 'settings[' . $provider . '][' . $key . ']';
		echo '<p><label>' . esc_html( self::field_label( $key ) ) . ' ';
		if ( $options ) { echo '<select name="' . esc_attr( $name ) . '">'; foreach ( $options as $option => $label ) { echo '<option value="' . esc_attr( $option ) . '" ' . selected( (string) $value, $option, false ) . '>' . esc_html( $label ) . '</option>'; } echo '</select>'; }
		else { echo '<input type="' . ( $is_secret ? 'password' : 'text' ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" autocomplete="off" />'; }
		echo '</label>';
		if ( $is_secret && ! empty( $current[ $key ] ) ) { echo ' <span class="description">' . esc_html__( '(saved; blank keeps it)', 'acrirail-hosted-checkout-for-woocommerce' ) . '</span>'; if ( ! $wizard ) { echo '<label><input type="checkbox" name="settings[' . esc_attr( $provider ) . '][' . esc_attr( $key ) . '_clear]" value="1" /> ' . esc_html__( 'Clear', 'acrirail-hosted-checkout-for-woocommerce' ) . '</label>'; } }
		echo '</p>';
	}
	private static function provider_form( $provider, $settings, $wizard = false ) {
		$adapter = ACRIHOCH_Router::adapter( $provider ); $current = isset( $settings[ $provider ] ) ? $settings[ $provider ] : array();
		$needs = array( 'cray' => __( 'You need: secret key and webhook key', 'acrirail-hosted-checkout-for-woocommerce' ), 'paystack' => __( 'You need: secret key', 'acrirail-hosted-checkout-for-woocommerce' ), 'flutterwave' => __( 'You need: secret key and verification hash', 'acrirail-hosted-checkout-for-woocommerce' ), 'dodo' => __( 'You need: API key, webhook secret and product ID', 'acrirail-hosted-checkout-for-woocommerce' ) );
		echo '<fieldset><legend>' . esc_html( $adapter->label() ) . '</legend>';
		if ( $wizard ) { echo '<p>' . esc_html( $needs[ $provider ] ) . '</p>'; }
		echo '<p><input type="hidden" name="settings[' . esc_attr( $provider ) . '][enabled]" value="no" /><label><input type="checkbox" name="settings[' . esc_attr( $provider ) . '][enabled]" value="yes" ' . checked( 'yes', isset( $current['enabled'] ) ? $current['enabled'] : 'no', false ) . ' /> ' . esc_html__( 'Enable provider', 'acrirail-hosted-checkout-for-woocommerce' ) . '</label> &mdash; ' . sprintf( /* translators: %s: comma-separated currency codes */ esc_html__( 'supported: %s', 'acrirail-hosted-checkout-for-woocommerce' ), esc_html( implode( ', ', $adapter->supported_currencies() ) ) ) . '</p>';
		foreach ( $adapter->settings_fields() as $key => $default ) { if ( 'enabled' !== $key ) { self::provider_field( $provider, $key, $default, $current, $wizard ); } }
		echo '<p class="description">' . esc_html__( 'Webhook URL:', 'acrirail-hosted-checkout-for-woocommerce' ) . ' <code>' . esc_html( ACRIHOCH_Settings::webhook_url( $provider ) ) . '</code>'; if ( 'cray' === $provider ) { echo '<br />' . esc_html__( 'Legacy Cray alias:', 'acrirail-hosted-checkout-for-woocommerce' ) . ' <code>' . esc_html( ACRIHOCH_Settings::legacy_webhook_url() ) . '</code>'; } echo '</p></fieldset>';
	}
	private static function wizard() { $settings = ACRIHOCH_Settings::all(); echo '<section class="acrihoch-panel"><h2>' . esc_html__( 'Setup wizard', 'acrirail-hosted-checkout-for-woocommerce' ) . '</h2><p>' . sprintf( /* translators: 1: store country code, 2: store currency code */ esc_html__( 'Store country: %1$s. Store currency: %2$s.', 'acrirail-hosted-checkout-for-woocommerce' ), esc_html( function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_base_country() : '' ), esc_html( get_woocommerce_currency() ) ) . '</p><p>' . esc_html__( 'Secrets are encrypted and never displayed after saving.', 'acrirail-hosted-checkout-for-woocommerce' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="acrihoch_save_wizard" />'; wp_nonce_field( 'acrihoch_admin' ); foreach ( ACRIHOCH_Router::providers() as $provider ) { self::provider_form( $provider, $settings, true ); } submit_button( __( 'Save and continue', 'acrirail-hosted-checkout-for-woocommerce' ) ); echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="acrihoch_migrate_cray" />'; wp_nonce_field( 'acrihoch_admin' ); submit_button( __( 'Import existing Cray data', 'acrirail-hosted-checkout-for-woocommerce' ), 'secondary' ); echo '</form></section>'; }
	private static function settings() { $settings = ACRIHOCH_Settings::all(); echo '<section class="acrihoch-panel"><h2>' . esc_html__( 'Provider settings', 'acrirail-hosted-checkout-for-woocommerce' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="acrihoch_save_settings" />'; wp_nonce_field( 'acrihoch_admin' ); foreach ( ACRIHOCH_Router::providers() as $provider ) { self::provider_form( $provider, $settings ); } submit_button( __( 'Save settings', 'acrirail-hosted-checkout-for-woocommerce' ) ); echo '</form></section>'; }

	private static function insights() { list( $from, $to, $choice ) = self::range(); // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only insights filters on a capability-restricted screen.
		$provider = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : ''; $rows = ACRIHOCH_Store::rows_for_insights( $from, $to, $provider ); $counts = array( 'started' => count( $rows ), 'success' => 0, 'failed' => 0, 'pending' => 0, 'abandoned' => 0, 'review' => 0, 'gross' => array(), 'net' => array() ); foreach ( $rows as $row ) { $status = strtolower( (string) $row['status'] ); if ( 'successful' === $status ) { $status = 'success'; } if ( isset( $counts[ $status ] ) && is_int( $counts[ $status ] ) ) { ++$counts[ $status ]; } if ( in_array( $status, array( 'mismatch', 'second_payment' ), true ) ) { ++$counts['review']; } if ( 'success' === $status ) { $currency = strtoupper( $row['currency'] ); if ( ! isset( $counts['gross'][ $currency ] ) ) { $counts['gross'][ $currency ] = 0; $counts['net'][ $currency ] = 0; } $counts['gross'][ $currency ] += (int) $row['amount_minor']; $counts['net'][ $currency ] += null !== $row['net_minor'] ? (int) $row['net_minor'] : (int) $row['amount_minor'] - (int) $row['fee_minor']; } } echo '<section class="acrihoch-panel"><h2>' . esc_html__( 'Insights', 'acrirail-hosted-checkout-for-woocommerce' ) . '</h2><form method="get"><input type="hidden" name="page" value="acrihoch-insights" /><input type="hidden" name="tab" value="insights" /><label>' . esc_html__( 'Range', 'acrirail-hosted-checkout-for-woocommerce' ) . ' <select name="range"><option value="today" ' . selected( 'today', $choice, false ) . '>' . esc_html__( 'Today', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option><option value="7d" ' . selected( '7d', $choice, false ) . '>' . esc_html__( 'Last 7 days', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option><option value="30d" ' . selected( '30d', $choice, false ) . '>' . esc_html__( 'Last 30 days', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option><option value="month" ' . selected( 'month', $choice, false ) . '>' . esc_html__( 'This month', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option><option value="all" ' . selected( 'all', $choice, false ) . '>' . esc_html__( 'All time', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option><option value="custom" ' . selected( 'custom', $choice, false ) . '>' . esc_html__( 'Custom range', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option></select></label> <label>' . esc_html__( 'From', 'acrirail-hosted-checkout-for-woocommerce' ) . ' <input type="date" name="from" value="' . esc_attr( isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '' ) . '" /></label> <label>' . esc_html__( 'To', 'acrirail-hosted-checkout-for-woocommerce' ) . ' <input type="date" name="to" value="' . esc_attr( isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' ) . '" /></label> <label>' . esc_html__( 'Provider', 'acrirail-hosted-checkout-for-woocommerce' ) . ' <select name="provider"><option value="">' . esc_html__( 'All', 'acrirail-hosted-checkout-for-woocommerce' ) . '</option>'; foreach ( ACRIHOCH_Router::providers() as $id ) { echo '<option value="' . esc_attr( $id ) . '" ' . selected( $provider, $id, false ) . '>' . esc_html( ucfirst( $id ) ) . '</option>'; } echo '</select></label> <button class="button">' . esc_html__( 'Apply', 'acrirail-hosted-checkout-for-woocommerce' ) . '</button></form><div class="acrihoch-cards">'; foreach ( array( 'started' => __( 'Started', 'acrirail-hosted-checkout-for-woocommerce' ), 'success' => __( 'Successful', 'acrirail-hosted-checkout-for-woocommerce' ), 'failed' => __( 'Failed', 'acrirail-hosted-checkout-for-woocommerce' ), 'pending' => __( 'Pending', 'acrirail-hosted-checkout-for-woocommerce' ), 'abandoned' => __( 'Abandoned', 'acrirail-hosted-checkout-for-woocommerce' ), 'review' => __( 'Needs review', 'acrirail-hosted-checkout-for-woocommerce' ) ) as $key => $label ) { echo '<div class="acrihoch-card"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( number_format_i18n( $counts[ $key ] ) ) . '</strong></div>'; } echo '</div>'; foreach ( $counts['gross'] as $currency => $gross ) { echo '<p><strong>' . esc_html( $currency ) . '</strong>: ' . sprintf( /* translators: 1: gross amount, 2: net amount */ esc_html__( 'gross %1$s, net %2$s', 'acrirail-hosted-checkout-for-woocommerce' ), esc_html( ACRIHOCH_Money::to_major( $gross, $currency ) ), esc_html( ACRIHOCH_Money::to_major( $counts['net'][ $currency ], $currency ) ) ) . '</p>'; } echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Provider', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Status', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Amount', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Currency', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Reason', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Reference', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th></tr></thead><tbody>'; foreach ( array_slice( $rows, 0, 50 ) as $row ) { echo '<tr><td>' . esc_html( $row['provider'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( ACRIHOCH_Money::to_major( (int) $row['amount_minor'], $row['currency'] ) ) . '</td><td>' . esc_html( $row['currency'] ) . '</td><td>' . esc_html( $row['reason_message'] ) . '</td><td><code>' . esc_html( $row['merchant_reference'] ) . '</code></td></tr>'; } if ( ! $rows ) { echo '<tr><td colspan="6">' . esc_html__( 'No payment attempts in this range.', 'acrirail-hosted-checkout-for-woocommerce' ) . '</td></tr>'; } echo '</tbody></table></section>';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		self::reports( $from, $to, $provider ); do_action( 'acrihoch_insights_after', $from, $to, $provider ); }
	private static function reports( $from, $to, $provider ) {
		do_action( 'acrihoch_insights_daily_balance', $from, $to, $provider );
		$failures = ACRIHOCH_Failure_Reasons::groups( $from, $to, $provider );
		echo '<section class="acrihoch-panel"><h2>' . esc_html__( 'Failure reasons', 'acrirail-hosted-checkout-for-woocommerce' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Reason', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Count', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th><th>' . esc_html__( 'Message', 'acrirail-hosted-checkout-for-woocommerce' ) . '</th></tr></thead><tbody>';
		foreach ( $failures as $key => $row ) { echo '<tr><td>' . esc_html( $key ) . '</td><td>' . esc_html( $row['count'] ) . '</td><td>' . esc_html( $row['message'] ) . '</td></tr>'; }
		echo '</tbody></table></section>';
	}

	public static function display_store_date( $timestamp ) { $date = new DateTimeImmutable( (string) $timestamp, new DateTimeZone( 'UTC' ) ); return $date->setTimezone( self::store_timezone() )->modify( '-1 second' )->format( 'Y-m-d' ); }

	public static function attempts( $order ) { $attempts = ACRIHOCH_Store::attempts_for_order( $order->get_id() ); $selected = $attempts ? end( $attempts ) : array(); foreach ( $attempts as $attempt ) { if ( 'success' === strtolower( $attempt['status'] ) ) { $selected = $attempt; } } return $selected; }

}
