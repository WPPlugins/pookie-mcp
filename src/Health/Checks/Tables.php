<?php
/**
 * Check: the plugin's own tables exist.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Health\AbstractCheck;
use Sovlix\PookieMCP\Health\Fix;
use Sovlix\PookieMCP\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * A missing table breaks a connection in a way nobody would guess.
 *
 * Tables are created on activation, and a site restored from a partial backup,
 * copied between environments, or migrated by a plugin that skips unknown
 * tables can end up running this code against a database that has never seen
 * them. Sessions is the one that hurts: the handshake succeeds, the session id
 * is issued, and the next request cannot find the session.
 *
 * This one has a real button, because recreating our own tables is idempotent
 * and touches nothing else.
 */
class Tables extends AbstractCheck {

	/**
	 * Tables the plugin cannot work without.
	 *
	 * @var array<int, string>
	 */
	const REQUIRED = array( 'connections', 'sessions', 'audit', 'journal', 'approvals', 'conversations', 'messages' );

	/**
	 * Stable slug.
	 *
	 * @return string
	 */
	public function id() {
		return 'tables';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Storage', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		global $wpdb;

		$missing = array();

		foreach ( self::REQUIRED as $name ) {
			$table = Installer::table( $name );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence of our own table, and a cached answer would defeat the check.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

			if ( $found !== $table ) {
				$missing[] = $name;
			}
		}

		$total = count( self::REQUIRED );

		if ( empty( $missing ) ) {
			return $this->pass(
				sprintf(
					/* translators: 1: tables found, 2: tables expected */
					__( '%1$d of %2$d tables', 'pookie-mcp' ),
					$total,
					$total
				)
			);
		}

		return $this->fail(
			sprintf(
				/* translators: 1: tables found, 2: tables expected */
				__( '%1$d of %2$d tables', 'pookie-mcp' ),
				$total - count( $missing ),
				$total
			),
			sprintf(
				/* translators: %s: comma separated list of missing table names */
				__( 'These are missing: %s. This usually follows a site copy or a restore that skipped them. Recreating them is safe and keeps whatever is already stored.', 'pookie-mcp' ),
				implode( ', ', $missing )
			),
			'tables_missing',
			Fix::button( __( 'Create the missing tables', 'pookie-mcp' ), 'pkmcp_fix_tables' )
		);
	}
}
