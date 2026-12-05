<?php
/**
 * Connection storage.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Auth;

use Sovlix\PookieMCP\Installer;
use Sovlix\PookieMCP\Policy\Profiles;
use WP_Application_Passwords;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, finds and revokes connections.
 *
 * **No secret is stored here.** The credential is a WordPress core Application
 * Password, which core hashes and stores itself. A connection row records only
 * which Application Password it belongs to, by UUID, so revoking the row can
 * delete the password and nothing in this table is worth stealing.
 */
class ConnectionRepository {

	/**
	 * Kind for an external assistant.
	 *
	 * @var string
	 */
	const AGENT = 'agent';

	/**
	 * Create a connection with a new Application Password for the agent account.
	 *
	 * @param string $label   Shown on the Connections screen, usually the client name.
	 * @param string $profile read or content.
	 * @return array{id:int,password:string,username:string,uuid:string}|WP_Error
	 */
	public function create( $label, $profile ) {
		global $wpdb;

		$agent = Agent::find();

		if ( null === $agent || ! Agent::is_agent( $agent ) ) {
			return new WP_Error( 'pkmcp_no_agent', __( 'Create the agent account first.', 'pookie-mcp' ) );
		}

		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return new WP_Error( 'pkmcp_no_app_passwords', __( 'This version of WordPress has no Application Passwords.', 'pookie-mcp' ) );
		}

		$profile = Profiles::exists( $profile ) ? (string) $profile : Profiles::DEFAULT_PROFILE;
		$label   = mb_substr( sanitize_text_field( (string) $label ), 0, 100 );
		$label   = '' === $label ? __( 'Assistant', 'pookie-mcp' ) : $label;

		$created = WP_Application_Passwords::create_new_application_password(
			$agent->ID,
			array(
				/* translators: %s: the assistant this password is for */
				'name' => sprintf( __( 'Pookie MCP: %s', 'pookie-mcp' ), $label ),
			)
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		list( $password, $item ) = $created;

		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
			Installer::table( 'connections' ),
			array(
				'label'             => $label,
				'kind'              => self::AGENT,
				'user_id'           => (int) $agent->ID,
				'profile'           => $profile,
				'read_only'         => Profiles::READ === $profile ? 1 : 0,
				'app_password_uuid' => (string) $item['uuid'],
				'status'            => 'active',
				'created_at'        => current_time( 'mysql', true ),
			)
		);

		if ( ! $inserted ) {
			WP_Application_Passwords::delete_application_password( $agent->ID, $item['uuid'] );

			return new WP_Error( 'pkmcp_insert_failed', __( 'The connection could not be saved.', 'pookie-mcp' ) );
		}

		return array(
			'id'       => (int) $wpdb->insert_id,
			'password' => (string) $password,
			'username' => (string) $agent->user_login,
			'uuid'     => (string) $item['uuid'],
		);
	}

	/**
	 * Find the active connection for an authenticated Application Password.
	 *
	 * @param int    $user_id User the password belongs to.
	 * @param string $uuid    Application Password UUID.
	 * @return Connection|null
	 */
	public function find_for_app_password( $user_id, $uuid ) {
		global $wpdb;

		$uuid = (string) $uuid;

		if ( '' === $uuid || (int) $user_id <= 0 ) {
			return null;
		}

		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE app_password_uuid = %s AND user_id = %d AND status = %s AND kind = %s LIMIT 1',
			Installer::table( 'connections' ),
			$uuid,
			(int) $user_id,
			'active',
			self::AGENT
		);

		// Caching is deliberately absent: a revoked connection must stop
		// working on the next request, not when a cache expires.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return $row ? new Connection( $row ) : null;
	}

	/**
	 * One connection row by id.
	 *
	 * @param int $id Connection id.
	 * @return array<string, mixed>|null
	 */
	public function row( $id ) {
		global $wpdb;

		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Installer::table( 'connections' ), (int) $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return $row ? $row : null;
	}

	/**
	 * Revoke a connection: delete its Application Password and mark it revoked.
	 *
	 * @param int $id Connection id.
	 * @return bool Whether a connection was revoked.
	 */
	public function revoke( $id ) {
		global $wpdb;

		$row = $this->row( $id );

		if ( null === $row || 'assistant' === $row['kind'] ) {
			return false;
		}

		if ( ! empty( $row['app_password_uuid'] ) && class_exists( 'WP_Application_Passwords' ) ) {
			WP_Application_Passwords::delete_application_password( (int) $row['user_id'], (string) $row['app_password_uuid'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'connections' ),
			array( 'status' => 'revoked' ),
			array( 'id' => (int) $id )
		);

		return true;
	}

	/**
	 * Record that a connection was just used.
	 *
	 * @param int $connection_id Connection row id.
	 * @return void
	 */
	public function touch( $connection_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'connections' ),
			array( 'last_used_at' => current_time( 'mysql', true ) ),
			array( 'id' => (int) $connection_id )
		);
	}
}
