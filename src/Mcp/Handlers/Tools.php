<?php
/**
 * Handlers for tools/list and tools/call.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Mcp\Handlers;

use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Plugin;
use Sovlix\PookieMCP\Policy\Dispatcher;
use Sovlix\PookieMCP\Policy\Policy;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Presents abilities as MCP tools and executes them.
 */
class Tools {

	/**
	 * Connection serving this request.
	 *
	 * @var Connection
	 */
	private $connection;

	/**
	 * Build for one request.
	 *
	 * @param Connection $connection Authenticated connection.
	 */
	public function __construct( Connection $connection ) {
		$this->connection = $connection;
	}

	/**
	 * Answer tools/list.
	 *
	 * Only tools this connection may actually call are listed. Listing tools
	 * that would be refused wastes the agent's context and its time, and
	 * teaches it that our refusals are arbitrary.
	 *
	 * @param array<string, mixed> $params Method params.
	 * @return array<string, mixed>
	 */
	public function list_tools( array $params ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Every method handler receives its params; seven tools need no pagination cursor.
		$registry = Plugin::instance()->abilities();
		$tools    = array();

		foreach ( $registry->all() as $slug => $ability ) {
			if ( ! $this->connection->allows_tool( $slug ) ) {
				continue;
			}

			if ( Policy::DENY === Policy::resolve( $this->connection, $slug ) ) {
				continue;
			}

			if ( $this->connection->is_read_only() && $ability->is_write() ) {
				continue;
			}

			$tools[] = array(
				'name'         => $slug,
				'title'        => $ability->label(),
				'description'  => $ability->description(),
				'inputSchema'  => self::as_schema( $ability->input_schema() ),
				'outputSchema' => self::as_schema( $ability->output_schema() ),
				'annotations'  => array(
					'title'           => $ability->label(),
					'readOnlyHint'    => ! $ability->is_write(),
					'destructiveHint' => $ability->is_destructive(),
					'idempotentHint'  => $ability->is_idempotent(),
					'openWorldHint'   => false,
				),
			);
		}

		return array( 'tools' => $tools );
	}

	/**
	 * Make a schema safe to serialize as JSON.
	 *
	 * An empty PHP array encodes as `[]`, which is a JSON array, but JSON Schema
	 * requires `properties` to be an object. Strict clients validate the whole
	 * tools/list payload and reject all of it over one such node, which is how a
	 * server that answers every request correctly still reports as "tools fetch
	 * failed" with nothing useful in any log. Found against Claude Code 2.1.199,
	 * where four no-argument tools poisoned the list for the other fourteen.
	 *
	 * @param array<string, mixed> $schema A JSON Schema fragment.
	 * @return array<string, mixed>
	 */
	private static function as_schema( array $schema ) {
		if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
			if ( empty( $schema['properties'] ) ) {
				$schema['properties'] = new \stdClass();
			} else {
				foreach ( $schema['properties'] as $key => $value ) {
					if ( is_array( $value ) ) {
						$schema['properties'][ $key ] = self::as_schema( $value );
					}
				}
			}
		}

		foreach ( array( 'items', 'additionalProperties' ) as $nested ) {
			if ( isset( $schema[ $nested ] ) && is_array( $schema[ $nested ] ) ) {
				$schema[ $nested ] = self::as_schema( $schema[ $nested ] );
			}
		}

		return $schema;
	}

	/**
	 * Answer tools/call.
	 *
	 * @param array<string, mixed> $params Method params.
	 * @return array<string, mixed>|WP_Error
	 */
	public function call_tool( array $params ) {
		$name = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
		$args = array_key_exists( 'arguments', $params ) ? $params['arguments'] : array();

		// Everything that decides whether this runs lives in the dispatcher,
		// because Ask Pookie asks for the same tools and the answer has to be
		// identical. Arguments are passed as sent, so a malformed value is
		// refused by validation rather than silently replaced. This handler's
		// job is the MCP envelope and nothing else.
		$result = ( new Dispatcher( $this->connection, $this->connection->surface() ) )->dispatch( $name, $args );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();

			// A malformed or unknown call is a protocol error, and the Server
			// turns it into one. A refusal is not: that message was understood
			// perfectly and the answer was no, which is a normal tool result
			// carrying isError.
			if ( is_array( $data ) && isset( $data['jsonrpc_code'] ) ) {
				return $result;
			}

			return $this->as_tool_error( $result );
		}

		return $this->as_tool_result( $result );
	}

	/**
	 * Wrap a successful result in the MCP tool result shape.
	 *
	 * Both forms are sent: structuredContent for the agent to parse, and a text
	 * block for clients that only render text. Sending one without the other
	 * breaks a real subset of clients in each direction.
	 *
	 * @param mixed $result Ability return value.
	 * @return array<string, mixed>
	 */
	private function as_tool_result( $result ) {
		$json = wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

		$payload = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => false === $json ? '' : $json,
				),
			),
			'isError' => false,
		);

		if ( is_array( $result ) ) {
			$payload['structuredContent'] = $result;
		}

		return $payload;
	}

	/**
	 * Wrap a failure in the MCP tool result shape.
	 *
	 * A refused or failed tool call is a normal result with isError true, not a
	 * JSON-RPC protocol error. Protocol errors mean the message was malformed;
	 * this one was understood perfectly and the answer was no.
	 *
	 * @param WP_Error $error Failure.
	 * @return array<string, mixed>
	 */
	private function as_tool_error( WP_Error $error ) {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $error->get_error_message(),
				),
			),
			'isError' => true,
		);
	}
}
