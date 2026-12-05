<?php
/**
 * JSON-RPC envelope and strict output.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Builds JSON-RPC 2.0 responses and guarantees the body is only JSON.
 *
 * This class exists because of a specific, repeated failure in this category.
 * Rival plugins have live bug reports titled "returns invalid JSON-RPC version"
 * and "connection resets", and the cause is almost never the protocol. It is a
 * PHP notice, a deprecation warning or a stray echo from an unrelated plugin
 * printed before the JSON, which makes the whole body unparseable. Buffering
 * and discarding that output is the single highest-value thing the transport
 * does.
 */
class Envelope {

	/**
	 * JSON-RPC parse error.
	 */
	const PARSE_ERROR = -32700;

	/**
	 * JSON-RPC invalid request.
	 */
	const INVALID_REQUEST = -32600;

	/**
	 * JSON-RPC method not found.
	 */
	const METHOD_NOT_FOUND = -32601;

	/**
	 * JSON-RPC invalid params.
	 */
	const INVALID_PARAMS = -32602;

	/**
	 * JSON-RPC internal error.
	 */
	const INTERNAL_ERROR = -32603;

	/**
	 * Server error: switched off, or otherwise unable to serve.
	 */
	const SERVER_ERROR = -32000;

	/**
	 * Not signed in, or the credential was refused.
	 */
	const UNAUTHORIZED = -32001;

	/**
	 * Signed in, but this account or connection may not do that.
	 */
	const FORBIDDEN = -32003;

	/**
	 * Too many requests from one connection.
	 */
	const RATE_LIMITED = -32029;

	/**
	 * The JSON-RPC error code that matches an HTTP status.
	 *
	 * @param int $status HTTP status.
	 * @return int
	 */
	public static function code_for_status( $status ) {
		$map = array(
			400 => self::INVALID_REQUEST,
			401 => self::UNAUTHORIZED,
			403 => self::FORBIDDEN,
			413 => self::INVALID_REQUEST,
			429 => self::RATE_LIMITED,
		);

		return isset( $map[ (int) $status ] ) ? $map[ (int) $status ] : self::SERVER_ERROR;
	}

	/**
	 * Run some work with its output captured, and hand back what it printed.
	 *
	 * The buffer is opened and closed here, in one function, and the close is
	 * in a `finally` so an exception thrown by the work cannot leave it open.
	 * The level we came in at is a local variable, so a request served inside
	 * another request (any plugin can call `rest_do_request()`) closes only
	 * its own buffer and never the outer one.
	 *
	 * Only buffers above that level are closed: ours, and any the work opened
	 * and left open. Buffers at or below it belong to somebody else, such as a
	 * caching plugin, a template engine or a theme, and are never touched.
	 *
	 * The printed output is returned rather than dropped, because a plugin
	 * printing warnings into the response is something the site owner can act
	 * on once it is recorded.
	 *
	 * @param callable $work Work to run. Its return value is passed through.
	 * @return array{0: mixed, 1: string} The work's return value, then what it printed.
	 */
	public static function capture( callable $work ) {
		$level = ob_get_level();

		ob_start();

		try {
			$result = $work();
		} finally {
			$printed = '';

			while ( ob_get_level() > $level ) {
				$depth = ob_get_level();
				$chunk = ob_get_clean();

				if ( is_string( $chunk ) ) {
					$printed = $chunk . $printed;
				}

				// A buffer opened without the removable flag cannot be closed
				// by anyone but PHP itself, and ob_get_clean() then returns its
				// contents while leaving it in place. Stop rather than loop.
				if ( false === $chunk || ob_get_level() >= $depth ) {
					break;
				}
			}
		}

		return array( $result, trim( $printed ) );
	}

	/**
	 * A successful JSON-RPC result.
	 *
	 * @param mixed $id     Request id, echoed back verbatim.
	 * @param mixed $result Result payload.
	 * @return array<string, mixed>
	 */
	public static function result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * A JSON-RPC error.
	 *
	 * @param mixed      $id      Request id, echoed back verbatim.
	 * @param int        $code    JSON-RPC error code.
	 * @param string     $message Plain sentence describing the problem.
	 * @param mixed|null $data    Optional structured detail.
	 * @return array<string, mixed>
	 */
	public static function error( $id, $code, $message, $data = null ) {
		$error = array(
			'code'    => (int) $code,
			'message' => (string) $message,
		);

		if ( null !== $data ) {
			$error['data'] = $data;
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}

	/**
	 * Encode a payload the way MCP clients expect.
	 *
	 * Slashes and unicode are left unescaped because endpoints and post titles
	 * are the two things most often shown to a human out of these responses,
	 * and escaped output is unreadable in both.
	 *
	 * @param array<string, mixed> $payload Response payload.
	 * @return string
	 */
	public static function encode( array $payload ) {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === $json ) {
			return '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"The response could not be encoded."}}';
		}

		return $json;
	}
}
