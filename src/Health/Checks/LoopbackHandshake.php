<?php
/**
 * Check: the server answers a real MCP conversation.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Health\AbstractCheck;
use Sovlix\PookieMCP\Health\Fingerprints;
use Sovlix\PookieMCP\Health\Loopback;
use Sovlix\PookieMCP\Mcp\Handlers\Tools;
use Sovlix\PookieMCP\Mcp\Protocol;
use Sovlix\PookieMCP\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The only check that proves anything, because it speaks the protocol.
 *
 * In M1 the endpoint returned 200 to everything, every test passed, and a real
 * client still reported "tools fetch failed". An empty `properties` array had
 * serialised as `[]` where the specification requires `{}`, and a strict client
 * discarded the entire catalogue. A self-test asserting on the status code
 * would have reported a healthy server with total confidence.
 *
 * So this one does two things. It sends an unsigned `initialize` to the real
 * endpoint over HTTP and expects a JSON-RPC refusal with a Basic challenge,
 * which proves the address is served, the output is clean and sign-in is
 * enforced. Then it builds the tool list exactly as `tools/list` does and
 * reads its shape the way a strict client would. It never creates or holds a
 * credential.
 */
class LoopbackHandshake extends AbstractCheck {

	/**
	 * Shared loopback client.
	 *
	 * @var Loopback
	 */
	private $loopback;

	/**
	 * Build the check.
	 *
	 * @param Loopback $loopback Shared client.
	 */
	public function __construct( Loopback $loopback ) {
		$this->loopback = $loopback;
	}

	/**
	 * Stable slug.
	 *
	 * @return string
	 */
	public function id() {
		return 'loopback';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Assistant handshake', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		if ( ! Plugin::instance()->is_enabled() ) {
			return $this->warn(
				__( 'Server is off', 'pookie-mcp' ),
				__( 'Nothing is answering yet because the server has not been switched on. Everything else on this screen is still accurate.', 'pookie-mcp' ),
				'server_off'
			);
		}

		$opened = $this->call(
			rest_url( 'pookie-mcp/v1/mcp' ),
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'initialize',
				'params'  => array(
					'protocolVersion' => Protocol::LATEST,
					'capabilities'    => new \stdClass(),
					'clientInfo'      => array(
						'name'    => 'Pookie MCP health check',
						'version' => PKMCP_VERSION,
					),
				),
			)
		);

		$failure = $this->transport_failure( $opened );

		if ( null !== $failure ) {
			return $failure;
		}

		// The catalogue is built in this process, exactly as tools/list builds
		// it, then encoded and decoded the way a strict client reads it.
		$catalogue = ( new Tools(
			new Connection(
				array(
					'id'        => 0,
					'kind'      => 'loopback',
					'profile'   => 'content',
					'read_only' => 0,
				)
			)
		) )->list_tools( array() );

		$decoded = json_decode( (string) wp_json_encode( $catalogue ) );
		$tools   = is_object( $decoded ) && isset( $decoded->tools ) && is_array( $decoded->tools ) ? $decoded->tools : array();

		return $this->judge_catalogue( $tools, (int) $opened['ms'] );
	}

	/**
	 * Check the tool list the way a strict client does.
	 *
	 * @param array<int, mixed> $tools Decoded tool list.
	 * @param int               $ms    How long the endpoint took to answer.
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	private function judge_catalogue( array $tools, $ms ) {
		if ( array() === $tools ) {
			return $this->fail(
				__( 'No tools offered', 'pookie-mcp' ),
				__( 'The endpoint answered and the tool list was empty, so an assistant would connect and then find there is nothing it can do.', 'pookie-mcp' ),
				'schema_invalid'
			);
		}

		$broken = self::first_malformed_tool( $tools );

		if ( '' !== $broken ) {
			return $this->fail(
				sprintf(
					/* translators: %d: number of tools offered */
					_n( '%d tool, one malformed', '%d tools, one malformed', count( $tools ), 'pookie-mcp' ),
					count( $tools )
				),
				$broken,
				'schema_invalid'
			);
		}

		return $this->pass(
			sprintf(
				/* translators: 1: number of tools, 2: milliseconds */
				__( '%1$d tools, sign-in required, %2$dms', 'pookie-mcp' ),
				count( $tools ),
				(int) $ms
			)
		);
	}

	/**
	 * The first thing wrong with a tool, described so it can be found.
	 *
	 * Decoded as objects rather than arrays on purpose. In an associative
	 * decode an empty object and an empty array are both an empty PHP array,
	 * which makes the one bug this check exists for invisible.
	 *
	 * @param array<int, mixed> $tools Decoded tool list.
	 * @return string Empty when every tool is well formed.
	 */
	public static function first_malformed_tool( array $tools ) {
		foreach ( $tools as $index => $tool ) {
			$name = is_object( $tool ) && isset( $tool->name ) ? (string) $tool->name : '';

			if ( '' === $name ) {
				return sprintf(
					/* translators: %d: position in the list */
					__( 'Tool number %d has no name, and clients index the catalogue by name.', 'pookie-mcp' ),
					(int) $index + 1
				);
			}

			if ( ! isset( $tool->description ) || '' === (string) $tool->description ) {
				return sprintf(
					/* translators: %s: tool name */
					__( '%s has no description, so an assistant has nothing to choose it by.', 'pookie-mcp' ),
					$name
				);
			}

			// The protocol names this field in camelCase, so it is read from the
			// decoded object's fields rather than as a property.
			$fields = get_object_vars( $tool );
			$schema = isset( $fields['inputSchema'] ) ? $fields['inputSchema'] : null;

			if ( ! is_object( $schema ) ) {
				return sprintf(
					/* translators: %s: tool name */
					__( 'The input schema for %s is not an object. Strict assistants discard the whole tool list over this, and report only that tools could not be fetched.', 'pookie-mcp' ),
					$name
				);
			}

			if ( isset( $schema->properties ) && ! is_object( $schema->properties ) ) {
				return sprintf(
					/* translators: %s: tool name */
					__( 'The properties of %s came back as a list where an object is required. This is what an empty array looks like once it has been encoded, and strict assistants discard the whole catalogue over it.', 'pookie-mcp' ),
					$name
				);
			}
		}

		return '';
	}

	/**
	 * Send one JSON-RPC message without credentials.
	 *
	 * @param string               $url     Endpoint.
	 * @param array<string, mixed> $message Message to send.
	 * @return array<string, mixed> Response record.
	 */
	private function call( $url, array $message ) {
		return $this->loopback->post(
			$url,
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json, text/event-stream',
				),
				'body'    => wp_json_encode( $message ),
			)
		);
	}

	/**
	 * Turn a transport level problem into a named finding.
	 *
	 * @param array<string, mixed> $response Response record.
	 * @return \Sovlix\PookieMCP\Health\Check|null Null when the transport was fine.
	 */
	private function transport_failure( array $response ) {
		$fingerprint = Fingerprints::classify( $response );

		if ( 'loopback_blocked' === $fingerprint ) {
			// The conversation could not be held, which is not the same as the
			// server failing to hold one. A site whose PHP worker pool is busy
			// serving this very page cannot answer a second request from
			// itself, and assistants do not come from inside.
			return $this->warn(
				Loopback::evidence( $response ),
				Fingerprints::explain( $fingerprint ),
				$fingerprint
			);
		}

		if ( '' !== $fingerprint ) {
			return $this->fail(
				Loopback::evidence( $response ),
				Fingerprints::explain( $fingerprint ),
				$fingerprint
			);
		}

		$decoded = json_decode( (string) $response['body'] );

		// A request with no credentials must be refused, in JSON-RPC, with a
		// challenge. That proves the endpoint is served, its output is clean,
		// and sign-in is enforced, without this check ever holding a password.
		if ( 401 === (int) $response['code'] && is_object( $decoded ) && isset( $decoded->jsonrpc, $decoded->error ) ) {
			return null;
		}

		if ( 200 === (int) $response['code'] ) {
			return $this->fail(
				Loopback::evidence( $response ),
				__( 'The endpoint answered a request that was not signed in. Something on this site is signing requests in on its own.', 'pookie-mcp' ),
				'handshake_failed'
			);
		}

		return $this->fail(
			Loopback::evidence( $response ),
			$this->message_of( $response, Fingerprints::explain( 'bad_status' ) ),
			'handshake_failed'
		);
	}

	/**
	 * The error message the server sent, when it sent one.
	 *
	 * @param array<string, mixed> $response Response record.
	 * @param string               $fallback Used when the body carries no message.
	 * @return string
	 */
	private function message_of( array $response, $fallback ) {
		$decoded = json_decode( (string) $response['body'] );

		if ( is_object( $decoded ) && isset( $decoded->error->message ) ) {
			return (string) $decoded->error->message;
		}

		return $fallback;
	}
}
