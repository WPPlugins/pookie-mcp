<?php
/**
 * The connection gates.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Policy;

use Sovlix\PookieMCP\Abilities\AbstractAbility;
use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a connection may use a tool at all.
 *
 * Every gate fails closed and returns its own reason, so the audit log records
 * which one refused rather than a single flat denial.
 *
 * **These gates run in two places, and the first one is the one relied on.**
 * `Dispatcher` calls `check()` before anything runs or is
 * queued, which holds on every WordPress version this plugin supports. The
 * same check is also hung off core's `wp_pre_execute_ability` filter, which
 * exists from WordPress 7.1, as a second layer for anything that reaches an
 * ability through core while a connection is bound.
 */
class Gatekeeper {

	/**
	 * Connection for the request currently being served, if any.
	 *
	 * Null outside our transport and the assistant. That is what stops these
	 * gates interfering with abilities another plugin invokes for its own
	 * reasons.
	 *
	 * @var Connection|null
	 */
	private $connection = null;

	/**
	 * Tool names declared as writing, in addition to what the registry says.
	 *
	 * @var array<int, string>
	 */
	private $write_tools = array();

	/**
	 * Bind a connection for the current request.
	 *
	 * @param Connection|null $connection Resolved connection, or null to clear.
	 * @return void
	 */
	public function set_connection( $connection ) {
		$this->connection = $connection;
	}

	/**
	 * Connection for the current request.
	 *
	 * @return Connection|null
	 */
	public function connection() {
		return $this->connection;
	}

	/**
	 * Filter callback for wp_pre_execute_ability.
	 *
	 * Returns the sentinel untouched to allow execution, or a WP_Error to
	 * refuse. Anything other than the sentinel short-circuits core, so the
	 * return value must be the exact value received when allowing.
	 *
	 * @param mixed  $pre     Sentinel supplied by core.
	 * @param string $ability Fully qualified ability name.
	 * @return mixed
	 */
	public function filter( $pre, $ability ) {
		if ( null === $this->connection ) {
			return $pre;
		}

		$tool = AbstractAbility::tool_name( (string) $ability );

		if ( null === $tool ) {
			return $pre;
		}

		$denial = $this->check( $tool );

		return is_wp_error( $denial ) ? $denial : $pre;
	}

	/**
	 * Run the connection gates for one tool.
	 *
	 * @param string $tool Bare tool name, without the namespace.
	 * @return true|WP_Error True to proceed, WP_Error naming the gate that refused.
	 */
	public function check( $tool ) {
		if ( null === $this->connection ) {
			return $this->deny(
				'no_connection',
				__( 'This request is not signed in.', 'pookie-mcp' ),
				401
			);
		}

		if ( null === Plugin::instance()->abilities()->get( $tool ) ) {
			return $this->deny(
				'unknown_tool',
				__( 'There is no tool by that name on this site.', 'pookie-mcp' )
			);
		}

		if ( ! $this->connection->allows_tool( $tool ) ) {
			return $this->deny(
				'tool_not_allowed',
				__( 'This connection is not allowed to use that.', 'pookie-mcp' )
			);
		}

		if ( $this->connection->is_read_only() && $this->is_write( $tool ) ) {
			return $this->deny(
				'read_only_connection',
				__( 'This connection can read but not change anything.', 'pookie-mcp' )
			);
		}

		if ( Policy::DENY === Policy::resolve( $this->connection, $tool ) ) {
			return $this->deny(
				'policy_denied',
				__( 'That is switched off for this connection.', 'pookie-mcp' )
			);
		}

		return true;
	}

	/**
	 * Whether a tool changes anything.
	 *
	 * Read from the registry, so a gate never depends on a list that has to be
	 * filled in before it is consulted.
	 *
	 * @param string $tool Bare tool name.
	 * @return bool
	 */
	public function is_write( $tool ) {
		if ( in_array( $tool, $this->write_tools, true ) ) {
			return true;
		}

		$ability = Plugin::instance()->abilities()->get( $tool );

		return null !== $ability && $ability->is_write();
	}

	/**
	 * Declare additional write tools. Called by the ability registry.
	 *
	 * @param array<int, string> $tools Bare tool names that change something.
	 * @return void
	 */
	public function set_write_tools( array $tools ) {
		$this->write_tools = $tools;
	}

	/**
	 * Build a denial carrying the gate that refused.
	 *
	 * @param string $reason  Machine-readable gate name, recorded in the audit log.
	 * @param string $message Plain sentence for the agent and the user.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private function deny( $reason, $message, $status = 403 ) {
		return new WP_Error(
			'pkmcp_denied',
			$message,
			array(
				'status'      => (int) $status,
				'deny_reason' => $reason,
			)
		);
	}
}
