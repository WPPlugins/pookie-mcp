<?php
/**
 * Audit log writer.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Audit;

use Sovlix\PookieMCP\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Records what was attempted.
 *
 * The journal records what changed; this records what was tried, including
 * every refusal. Tool arguments are never written. They routinely contain post
 * content, search terms and option values, and an audit log that quietly
 * accumulates them becomes a second copy of the site's data with none of its
 * access controls.
 */
class Logger {

	/**
	 * Record a successful call.
	 *
	 * @param array<string, mixed> $entry Fields to record.
	 * @return void
	 */
	public function success( array $entry ) {
		$entry['outcome'] = 'success';
		$this->write( $entry );
	}

	/**
	 * Record a refusal, naming the gate that refused.
	 *
	 * @param array<string, mixed> $entry Fields to record.
	 * @param string               $reason Machine-readable gate name.
	 * @return void
	 */
	public function denied( array $entry, $reason ) {
		$entry['outcome']     = 'denied';
		$entry['deny_reason'] = $reason;
		$this->write( $entry );
	}

	/**
	 * Record a failure that was not a refusal.
	 *
	 * @param array<string, mixed> $entry Fields to record.
	 * @param string               $reason Short machine-readable cause.
	 * @return void
	 */
	public function error( array $entry, $reason ) {
		$entry['outcome']     = 'error';
		$entry['deny_reason'] = $reason;
		$this->write( $entry );
	}

	/**
	 * Insert one row.
	 *
	 * @param array<string, mixed> $entry Fields to record.
	 * @return void
	 */
	private function write( array $entry ) {
		global $wpdb;

		$row = array(
			'created_at'    => current_time( 'mysql', true ),
			'connection_id' => isset( $entry['connection_id'] ) ? (int) $entry['connection_id'] : null,
			'user_id'       => isset( $entry['user_id'] ) ? (int) $entry['user_id'] : null,
			'client_name'   => isset( $entry['client_name'] ) ? $this->clip( $entry['client_name'], 191 ) : null,
			'tool'          => isset( $entry['tool'] ) ? $this->clip( $entry['tool'], 100 ) : null,
			'outcome'       => isset( $entry['outcome'] ) ? $this->clip( $entry['outcome'], 12 ) : 'success',
			'deny_reason'   => isset( $entry['deny_reason'] ) ? $this->clip( $entry['deny_reason'], 64 ) : null,
			'object_type'   => isset( $entry['object_type'] ) ? $this->clip( $entry['object_type'], 32 ) : null,
			'object_id'     => isset( $entry['object_id'] ) ? $this->clip( $entry['object_id'], 191 ) : null,
			'duration_ms'   => isset( $entry['duration_ms'] ) ? (int) $entry['duration_ms'] : null,
		);

		// Direct insert into our own table. There is no caching layer to
		// invalidate and no WP_Query equivalent for an append-only log.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert( Installer::table( 'audit' ), $row );
	}

	/**
	 * Delete audit rows older than $days.
	 *
	 * @param int $days Days to keep.
	 * @return void
	 */
	public function prune( $days ) {
		global $wpdb;

		$sql = $wpdb->prepare(
			'DELETE FROM %i WHERE created_at < %s',
			Installer::table( 'audit' ),
			gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $sql );
	}

	/**
	 * Truncate a value to a column width, safely for multibyte input.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Maximum characters.
	 * @return string
	 */
	private function clip( $value, $length ) {
		$value = is_scalar( $value ) ? (string) $value : '';

		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length ) : substr( $value, 0, $length );
	}
}
