<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Provider adapter contract. */
interface ACRIHOCH_Adapter {
	public function id();
	public function label();
	public function settings_fields();
	public function supported_currencies();
	public function supports( $feature );
	public function initialize( $request );
	public function verify( $reference, $attempt );
	public function parse_webhook( $request );
	public function verify_signature( $request, $keys );
	public function refund( $request );
	public function field_limits();
	public function reason_fields( $data );
	public function reason_groups();
	public function redact_keys();
	public function status_map();
}
