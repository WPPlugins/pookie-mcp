<?php
/**
 * A resolved connection: who is calling, and what they may do.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Auth;

use Sovlix\PookieMCP\Policy\Profiles;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value object describing one authenticated caller.
 */
class Connection {

	/**
	 * Row id.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * Human label.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * WordPress user this connection acts as.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Kind of connection: agent for an external assistant, assistant for Ask
	 * Pookie, loopback for the health self-test.
	 *
	 * @var string
	 */
	private $kind;

	/**
	 * UUID of the Application Password this connection was issued, if any.
	 *
	 * @var string
	 */
	private $app_password_uuid;

	/**
	 * Profile slug: read or content.
	 *
	 * @var string
	 */
	private $profile;

	/**
	 * Whether writes are refused regardless of anything else.
	 *
	 * @var bool
	 */
	private $read_only;

	/**
	 * Allowed tool names, or null to mean the profile default.
	 *
	 * @var array<int, string>|null
	 */
	private $allowed_tools;

	/**
	 * Per-tool policy map of tool name to allow, ask or deny.
	 *
	 * @var array<string, string>
	 */
	private $policies;

	/**
	 * Client name reported at initialize.
	 *
	 * @var string
	 */
	private $client_name;

	/**
	 * Build from a database row.
	 *
	 * @param array<string, mixed> $row Row from the connections table.
	 */
	public function __construct( array $row ) {
		$this->id                = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$this->label             = isset( $row['label'] ) ? (string) $row['label'] : '';
		$this->kind              = isset( $row['kind'] ) ? (string) $row['kind'] : '';
		$this->app_password_uuid = isset( $row['app_password_uuid'] ) ? (string) $row['app_password_uuid'] : '';
		$this->user_id           = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
		$this->profile           = isset( $row['profile'] ) ? (string) $row['profile'] : 'read';
		$this->read_only         = empty( $row['read_only'] ) ? false : true;
		$this->client_name       = isset( $row['client_name'] ) ? (string) $row['client_name'] : '';
		$this->allowed_tools     = self::decode_list( isset( $row['allowed_tools'] ) ? $row['allowed_tools'] : null );
		$this->policies          = self::decode_map( isset( $row['policies'] ) ? $row['policies'] : null );
	}

	/**
	 * Decode a JSON array column into a list of strings, or null.
	 *
	 * @param mixed $raw Column value.
	 * @return array<int, string>|null
	 */
	private static function decode_list( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? array_values( array_map( 'strval', $decoded ) ) : null;
	}

	/**
	 * Decode a JSON object column into a map of strings.
	 *
	 * @param mixed $raw Column value.
	 * @return array<string, string>
	 */
	private static function decode_map( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? array_map( 'strval', $decoded ) : array();
	}

	/**
	 * Row id.
	 *
	 * @return int
	 */
	public function id() {
		return $this->id;
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label() {
		return $this->label;
	}

	/**
	 * Kind of connection.
	 *
	 * @return string
	 */
	public function kind() {
		return $this->kind;
	}

	/**
	 * UUID of the Application Password behind this connection.
	 *
	 * @return string
	 */
	public function app_password_uuid() {
		return $this->app_password_uuid;
	}

	/**
	 * Which surface a call through this connection comes from.
	 *
	 * @return string assistant or mcp.
	 */
	public function surface() {
		return 'assistant' === $this->kind ? 'assistant' : 'mcp';
	}

	/**
	 * Bound WordPress user id.
	 *
	 * @return int
	 */
	public function user_id() {
		return $this->user_id;
	}

	/**
	 * The name to show for this connection.
	 *
	 * The stored client name when there is one, otherwise the label the
	 * person gave the connection when they created it.
	 *
	 * @return string
	 */
	public function client_name() {
		return '' !== $this->client_name ? $this->client_name : $this->label();
	}

	/**
	 * Whether this connection refuses every write.
	 *
	 * @return bool
	 */
	public function is_read_only() {
		return $this->read_only;
	}

	/**
	 * The access profile this connection was created with.
	 *
	 * @return string
	 */
	public function profile() {
		return $this->profile;
	}

	/**
	 * Gate 1. Whether a tool is in this connection's allowlist.
	 *
	 * Two layers, and the order between them is the point. **The profile is the
	 * ceiling and a picked list can only narrow it**, never widen it.
	 *
	 * A null picked list means the profile alone decides. An empty array is not
	 * the same thing: it means nothing is allowed, and is honoured as written.
	 *
	 * @param string $tool Tool name.
	 * @return bool
	 */
	public function allows_tool( $tool ) {
		if ( ! Profiles::offers( $this->profile, $tool ) ) {
			return false;
		}

		if ( null === $this->allowed_tools ) {
			return true;
		}

		return in_array( $tool, $this->allowed_tools, true );
	}

	/**
	 * Gate 3. Policy for one tool.
	 *
	 * @param string $tool Tool name.
	 * @return string One of allow, ask or deny.
	 */
	public function policy_for( $tool ) {
		if ( isset( $this->policies[ $tool ] ) ) {
			return $this->policies[ $tool ];
		}

		return 'allow';
	}

	/**
	 * Whether a tool has an explicit setting, as opposed to falling through.
	 *
	 * `policy_for()` answers 'allow' both when somebody chose allow and when
	 * nothing is set at all, which is fine for the gate but not enough for a
	 * settings screen that has to show which value is actually stored.
	 *
	 * @param string $tool Tool name.
	 * @return bool
	 */
	public function has_policy_for( $tool ) {
		return isset( $this->policies[ $tool ] );
	}
}
