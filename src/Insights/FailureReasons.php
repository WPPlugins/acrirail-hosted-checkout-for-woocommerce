<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;

/** Shared failure-reason grouping and bounded fill facade. */
class ACRIHOCH_Failure_Reasons {
	public static function groups( $from, $to, $provider = '' ) { return ACRIHOCH_Reports::failure_groups( $from, $to, $provider ); }
	public static function fill_missing( $from, $to, $max_calls = 150, $dry_run = true, $recheck = false ) { $rows = ACRIHOCH_Store::rows_for_insights( $from, $to ); $limit = min( 150, max( 0, absint( $max_calls ) ) ); $calls = 0; $updated = 0; $errors = 0; foreach ( $rows as $row ) { if ( $calls >= $limit || ! in_array( $row['status'], array( 'failed', 'abandoned', 'reversed' ), true ) || $row['reason_message'] || $row['reason_code'] ) { continue; } $reason = array(); $raw = json_decode( (string) $row['reason_raw'], true ); $adapter = ACRIHOCH_Router::adapter( $row['provider'] ); if ( $adapter && is_array( $raw ) ) { $reason = $adapter->reason_fields( $raw ); } if ( ( ! $reason || empty( $reason['message'] ) ) && $recheck && $adapter ) { ++$calls; $attempt = ACRIHOCH_Store::get( $row['provider'], $row['merchant_reference'] ); $result = $adapter->verify( $row['merchant_reference'], $attempt ? $attempt : $row ); if ( is_array( $result ) && ! empty( $result['reason'] ) ) { $reason = $result['reason']; } else { ++$errors; } } if ( $reason && ( ! empty( $reason['message'] ) || ! empty( $reason['code'] ) ) ) { if ( ! $dry_run ) { ACRIHOCH_Store::update_reason( $row['provider'], $row['merchant_reference'], $reason, 'fill' ); } ++$updated; } if ( $errors >= 3 ) { break; } } return array( 'from' => $from, 'to' => $to, 'max_calls' => $limit, 'dry_run' => (bool) $dry_run, 'provider_calls' => $calls, 'transactions_updated' => $updated, 'orders_changed' => 0 ); }
}
