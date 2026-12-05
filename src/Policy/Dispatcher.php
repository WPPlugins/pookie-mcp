<?php
/**
 * The one path a tool call takes.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Policy;

use Sovlix\PookieMCP\Abilities\AbstractAbility;
use Sovlix\PookieMCP\Approval\Approvals;
use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Mcp\Envelope;
use Sovlix\PookieMCP\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Checks, then runs or proposes. Every call from MCP and from Ask Pookie comes
 * through here.
 *
 * The checks run in this class, in this order, before anything executes or is
 * queued, on every WordPress version the plugin supports:
 *
 * 1. **The tool is one of ours.** An unknown name is refused, never forwarded.
 * 2. **The connection gates:** profile and allowlist, the read-only ceiling,
 *    and a per-tool Deny. Deny always wins.
 * 3. **The input matches the schema:** types, enums, lengths, ranges, and no
 *    properties beyond the declared ones.
 * 4. **The calling account's capability on the specific object.** A request
 *    the caller could never make is refused, never queued for somebody else
 *    to approve.
 * 5. **Allow or Ask.** Ask records a proposal for a person and changes
 *    nothing. Allow executes through core, where the ability's permission
 *    callback and, from WordPress 7.1, the `wp_pre_execute_ability` gate run
 *    the same checks a second time.
 */
class Dispatcher {

	/**
	 * Connection making the call.
	 *
	 * @var Connection
	 */
	private $connection;

	/**
	 * Where the call came from, recorded on the journal row.
	 *
	 * @var string
	 */
	private $surface;

	/**
	 * Build for one caller.
	 *
	 * @param Connection $connection Authenticated connection.
	 * @param string     $surface    'mcp' or 'assistant'.
	 */
	public function __construct( Connection $connection, $surface = 'mcp' ) {
		$this->connection = $connection;
		$this->surface    = (string) $surface;
	}

	/**
	 * Run a tool, or propose it and return the proposal.
	 *
	 * @param string $name Bare tool name.
	 * @param mixed  $args Arguments as sent.
	 * @return array<string, mixed>|WP_Error
	 */
	public function dispatch( $name, $args ) {
		$name    = (string) $name;
		$plugin  = Plugin::instance();
		$started = microtime( true );

		if ( '' === $name ) {
			return new WP_Error(
				'pkmcp_no_tool',
				__( 'The call did not name a tool.', 'pookie-mcp' ),
				array( 'jsonrpc_code' => Envelope::INVALID_PARAMS )
			);
		}

		$ability = $plugin->abilities()->get( $name );
		$core    = null === $ability ? null : wp_get_ability( AbstractAbility::ability_name( $name ) );

		if ( null === $ability || null === $core ) {
			return new WP_Error(
				'pkmcp_unknown_tool',
				sprintf(
					/* translators: %s: the tool name that was requested */
					__( 'There is no tool called %s on this site.', 'pookie-mcp' ),
					mb_substr( $name, 0, 100 )
				),
				array( 'jsonrpc_code' => Envelope::METHOD_NOT_FOUND )
			);
		}

		// The connection is bound for the whole call and released afterwards,
		// whatever happens, so the gates and the abilities all see the same
		// caller and nothing that runs later in the request inherits it.
		$gatekeeper = $plugin->gatekeeper();
		$previous   = $gatekeeper->connection();

		$gatekeeper->set_connection( $this->connection );

		try {
			$result = $this->checked( $ability, $core, $name, $args );
		} finally {
			$gatekeeper->set_connection( $previous );
		}

		$this->audit( $name, $result, $started );

		return $result;
	}

	/**
	 * Run every check, then execute or propose.
	 *
	 * @param AbstractAbility $ability Our ability object.
	 * @param \WP_Ability     $core    The ability as core holds it.
	 * @param string          $name    Tool name.
	 * @param mixed           $args    Arguments as sent.
	 * @return array<string, mixed>|WP_Error
	 */
	private function checked( AbstractAbility $ability, $core, $name, $args ) {
		$gate = Plugin::instance()->gatekeeper()->check( $name );

		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		$input = $ability->validate( $args );

		if ( is_wp_error( $input ) ) {
			return new WP_Error(
				'pkmcp_invalid_input',
				$input->get_error_message(),
				array(
					'status'       => 400,
					'deny_reason'  => 'invalid_input',
					'jsonrpc_code' => Envelope::INVALID_PARAMS,
				)
			);
		}

		$allowed = $ability->authorize( $input );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$decision = $ability->decide( Policy::resolve( $this->connection, $name ), $input );

		if ( Policy::DENY === $decision ) {
			return new WP_Error(
				'pkmcp_denied',
				__( 'That is switched off for this connection.', 'pookie-mcp' ),
				array(
					'status'      => 403,
					'deny_reason' => 'policy_denied',
				)
			);
		}

		if ( Policy::ASK === $decision ) {
			return $this->propose( $name, $input );
		}

		return $core->execute( $input );
	}

	/**
	 * Turn a call into something a person has to answer.
	 *
	 * Nothing is kept open waiting. The agent is handed an id, and it checks
	 * back or the person acts; neither blocks the other.
	 *
	 * @param string               $name Tool name.
	 * @param array<string, mixed> $args Validated arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	private function propose( $name, array $args ) {
		$proposal = ( new Approvals() )->propose(
			array(
				'connection' => $this->connection,
				'tool'       => $name,
				'arguments'  => $args,
				'surface'    => $this->surface,
			)
		);

		if ( is_wp_error( $proposal ) ) {
			return $proposal;
		}

		$out = array(
			'approval_required' => true,
			'proposal_id'       => (int) $proposal['approval_id'],
			'approval_id'       => (int) $proposal['approval_id'],
			'summary'           => $proposal['summary'],
			'expires_at'        => $proposal['expires_at'],
			'message'           => __( 'Saved as a proposal. A person reviews it in wp-admin. Nothing has been changed yet.', 'pookie-mcp' ),
		);

		// The link is for the person using Ask Pookie inside wp-admin. An
		// external assistant has no use for an admin address.
		if ( 'assistant' === $this->surface ) {
			$out['review_url'] = $proposal['review_url'];
		}

		return $out;
	}

	/**
	 * Record the outcome in the audit log.
	 *
	 * @param string                        $name    Tool name.
	 * @param array<string, mixed>|WP_Error $result  Outcome.
	 * @param float                         $started When the call began.
	 * @return void
	 */
	private function audit( $name, $result, $started ) {
		$audit = Plugin::instance()->audit();
		$entry = array(
			'connection_id' => $this->connection->id(),
			'user_id'       => $this->connection->user_id(),
			'client_name'   => $this->connection->client_name(),
			'tool'          => $name,
			'duration_ms'   => (int) round( ( microtime( true ) - $started ) * 1000 ),
		);

		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$reason = ( is_array( $data ) && isset( $data['deny_reason'] ) ) ? (string) $data['deny_reason'] : '';

			if ( '' !== $reason ) {
				$audit->denied( $entry, $reason );
			} else {
				$audit->error( $entry, $result->get_error_code() );
			}

			return;
		}

		if ( is_array( $result ) && ! empty( $result['approval_required'] ) ) {
			$audit->denied( $entry, 'approval_required' );

			return;
		}

		$audit->success( $entry );
	}
}
