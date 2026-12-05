<?php
/**
 * Resolves a request to a connection.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Auth;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Works out who is calling, or refuses clearly.
 *
 * **There is exactly one way in: a WordPress core Application Password for the
 * Pookie MCP agent account, sent as HTTP Basic.** This class does not parse or
 * verify the password itself. WordPress core does that, before this plugin's
 * permission callback runs, and records which Application Password it
 * accepted. This class then checks three things core cannot know:
 *
 * 1. The account is the agent account: its only role is `pkmcp_agent`, and
 *    it holds none of the capabilities that role must never have.
 * 2. The Application Password core accepted belongs to an active connection
 *    created on the Connections screen, so revoking the connection works even
 *    if somebody made another password for the account by hand.
 * 3. A cookie session, a bearer token, or any other account's Application
 *    Password is refused.
 */
class Authenticator {

	/**
	 * Connection store.
	 *
	 * @var ConnectionRepository
	 */
	private $connections;

	/**
	 * Build.
	 */
	public function __construct() {
		$this->connections = new ConnectionRepository();
	}

	/**
	 * Resolve a request.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return Connection|WP_Error
	 */
	public function authenticate( WP_REST_Request $request ) {
		// Core resolves the Application Password from the Basic header before
		// any permission callback runs, and records which one it accepted. A
		// missing UUID means the user, if any, came from somewhere other than
		// an Application Password, such as a cookie, and that is not accepted.
		$uuid    = function_exists( 'rest_get_authenticated_app_password' ) ? (string) rest_get_authenticated_app_password() : '';
		$user_id = get_current_user_id();

		if ( '' === $uuid || $user_id <= 0 ) {
			$header = trim( (string) $request->get_header( 'authorization' ) );

			if ( '' === $header ) {
				return $this->refuse(
					__( 'Send the Application Password of the Pookie MCP agent account as HTTP Basic authentication.', 'pookie-mcp' ),
					401
				);
			}

			if ( 0 !== stripos( $header, 'basic ' ) ) {
				return $this->refuse(
					__( 'Only HTTP Basic authentication with an Application Password is accepted. Bearer keys are not supported.', 'pookie-mcp' ),
					401
				);
			}

			return $this->refuse(
				__( 'That Application Password was not accepted. Check the user name and password, and that Application Passwords are available on this site.', 'pookie-mcp' ),
				401
			);
		}

		if ( ! Agent::is_agent( get_userdata( $user_id ) ) ) {
			return $this->refuse(
				__( 'Only the Pookie MCP agent account can connect here. Create a connection on the Pookie MCP Connections screen and use the password it shows.', 'pookie-mcp' ),
				403
			);
		}

		$connection = $this->connections->find_for_app_password( $user_id, $uuid );

		if ( null === $connection ) {
			return $this->refuse(
				__( 'This Application Password is not linked to an active Pookie MCP connection. It may have been disconnected.', 'pookie-mcp' ),
				403
			);
		}

		$this->connections->touch( $connection->id() );

		return $connection;
	}

	/**
	 * Build a refusal.
	 *
	 * @param string $message Plain sentence describing the problem.
	 * @param int    $status  401 or 403.
	 * @return WP_Error
	 */
	private function refuse( $message, $status ) {
		return new WP_Error(
			401 === $status ? 'pkmcp_unauthorized' : 'pkmcp_forbidden',
			$message,
			array( 'status' => (int) $status )
		);
	}
}
