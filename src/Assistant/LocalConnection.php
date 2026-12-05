<?php
/**
 * The assistant's own identity.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Installer;
use Sovlix\PookieMCP\Policy\Profiles;

defined( 'ABSPATH' ) || exit;

/**
 * Ask Pookie is a connection, exactly like Claude Code is a connection.
 *
 * **This class exists because of a hole, and the hole is worth stating plainly.**
 * The Gatekeeper only acts when a connection is bound, and it stands aside when
 * one is not. That is right for MCP, where a request with no connection never
 * gets past authentication in the first place. It is wrong the moment an
 * assistant runs inside wp-admin as a signed-in administrator: there is no
 * transport to bind anything, so every gate would quietly wave it through and
 * the whole safety layer would apply to one of the two surfaces.
 *
 * So the assistant gets a row in the same table, with a profile, a read-only
 * ceiling and per-tool policy, and the gates cannot tell the two apart. Decision
 * D16 says every mutation lives in one canonical ability; this is the same idea
 * applied to identity.
 *
 * Two things it deliberately is not:
 *
 * - **It holds no key.** It is reached by being signed in to wp-admin, not by
 *   presenting a secret, so there is nothing to steal and nothing to leak
 * - **It is per person, not per site.** The assistant acts as whoever is using
 *   it, and one shared identity would attribute one administrator's changes to
 *   another in the history
 */
class LocalConnection {

	/**
	 * Kind stored on the row.
	 *
	 * @var string
	 */
	const KIND = 'assistant';

	/**
	 * The connection for the current person, made on first use.
	 *
	 * @return Connection|null Null when nobody is signed in.
	 */
	public function get() {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return null;
		}

		$row = $this->row( $user_id );

		if ( null === $row ) {
			$this->create( $user_id );
			$row = $this->row( $user_id );
		}

		return null === $row ? null : new Connection( $row );
	}

	/**
	 * Change what the assistant is allowed to do.
	 *
	 * @param string $profile Profile slug.
	 * @return void
	 */
	public function set_profile( $profile ) {
		if ( ! Profiles::exists( $profile ) ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return;
		}

		// Made first if it does not exist, so setting a profile before anybody
		// has opened the chat behaves the way somebody would expect.
		$this->get();

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'connections' ),
			array(
				'profile'   => $profile,
				// The ceiling moves with the profile, so the two cannot end up
				// disagreeing about the same connection.
				'read_only' => Profiles::READ === $profile ? 1 : 0,
			),
			array(
				'user_id' => $user_id,
				'kind'    => self::KIND,
			)
		);
	}

	/**
	 * Fetch the row for one person.
	 *
	 * @param int $user_id WordPress user id.
	 * @return array<string, mixed>|null
	 */
	private function row( $user_id ) {
		global $wpdb;

		$table = Installer::table( 'connections' );

		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE kind = %s AND user_id = %d LIMIT 1',
			$table,
			self::KIND,
			$user_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return null === $row ? null : $row;
	}

	/**
	 * Make the row.
	 *
	 * Read only to begin with, like every other first connection. A person who
	 * wants more says so, and the same three cards say what it costs.
	 *
	 * @param int $user_id WordPress user id.
	 * @return void
	 */
	private function create( $user_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert(
			Installer::table( 'connections' ),
			array(
				'label'      => __( 'Ask Pookie', 'pookie-mcp' ),
				'kind'       => self::KIND,
				'user_id'    => $user_id,
				'profile'    => Profiles::DEFAULT_PROFILE,
				'read_only'  => 1,
				'status'     => 'active',
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}
}
