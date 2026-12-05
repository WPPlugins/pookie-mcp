<?php
/**
 * MCP session lifecycle.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Mcp;

use Sovlix\PookieMCP\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Issues and validates Mcp-Session-Id.
 */
class Session {

	/**
	 * Header clients send and receive.
	 *
	 * @var string
	 */
	const HEADER = 'Mcp-Session-Id';

	/**
	 * Idle seconds before a session is considered gone.
	 *
	 * @var int
	 */
	const IDLE_TTL = 86400;

	/**
	 * Create a session for a connection.
	 *
	 * @param int    $connection_id Connection row id.
	 * @param string $protocol      Negotiated protocol version.
	 * @return string The new session id.
	 */
	public static function start( $connection_id, $protocol ) {
		global $wpdb;

		$id = bin2hex( random_bytes( 16 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert(
			Installer::table( 'sessions' ),
			array(
				'id'            => $id,
				'connection_id' => (int) $connection_id,
				'protocol'      => (string) $protocol,
				'created_at'    => current_time( 'mysql', true ),
				'last_seen_at'  => current_time( 'mysql', true ),
			)
		);

		return $id;
	}

	/**
	 * Record the client name reported at initialize.
	 *
	 * @param string $session_id Session id.
	 * @param string $client     Client name.
	 * @return void
	 */
	public static function remember_client( $session_id, $client ) {
		if ( '' === $session_id ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'sessions' ),
			array(
				'client_name'  => $client,
				'last_seen_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $session_id )
		);
	}

	/**
	 * Mark a session as still alive.
	 *
	 * @param string $session_id Session id.
	 * @return void
	 */
	public static function touch( $session_id ) {
		if ( '' === $session_id ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'sessions' ),
			array( 'last_seen_at' => current_time( 'mysql', true ) ),
			array( 'id' => $session_id )
		);
	}

	/**
	 * Delete sessions that have gone quiet.
	 *
	 * @return void
	 */
	public static function prune() {
		global $wpdb;

		$table  = Installer::table( 'sessions' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::IDLE_TTL );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen_at < %s', $table, $cutoff ) );
	}
}
