<?php
/**
 * The single REST route.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Rest;

use Sovlix\PookieMCP\Auth\Authenticator;
use Sovlix\PookieMCP\Mcp\Envelope;
use Sovlix\PookieMCP\Mcp\Protocol;
use Sovlix\PookieMCP\Mcp\Server;
use Sovlix\PookieMCP\Mcp\Session;
use Sovlix\PookieMCP\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and serves /wp-json/pookie-mcp/v1/mcp.
 *
 * Limits enforced here, before any tool sees a request:
 *
 * - The server is off until an administrator turns it on (503).
 * - The body is at most 1 MB (413), checked before WordPress routes it.
 * - The caller is the agent account, signed in with an Application Password
 *   that belongs to an active connection (401 or 403).
 * - A JSON-RPC batch holds at most 10 messages.
 * - A connection sends at most 120 messages a minute (429).
 *
 * Every refusal on this route is answered in JSON-RPC, so an MCP client can
 * show the reason rather than "connection failed".
 */
class Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const NS = 'pookie-mcp/v1';

	/**
	 * Largest request body accepted, in bytes.
	 *
	 * @var int
	 */
	const MAX_BODY = 1048576;

	/**
	 * Most messages one JSON-RPC batch may hold.
	 *
	 * @var int
	 */
	const MAX_BATCH = 10;

	/**
	 * Connection resolved for the current request.
	 *
	 * @var \Sovlix\PookieMCP\Auth\Connection|null
	 */
	private $connection = null;

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NS,
			'/mcp',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
	}

	/**
	 * Hook the filters that guard and finish every response on this route.
	 *
	 * Called once at boot rather than on `rest_api_init`, so they are in place
	 * however and however often the REST server is built.
	 *
	 * @return void
	 */
	public function register_filters() {
		add_filter( 'rest_pre_dispatch', array( $this, 'reject_oversized' ), 10, 3 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'translate_error' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'finish_response' ), 10, 3 );
	}

	/**
	 * Refuse an oversized body before WordPress parses or routes it.
	 *
	 * @param mixed           $result  Short-circuit value so far.
	 * @param mixed           $server  REST server.
	 * @param WP_REST_Request $request Incoming request.
	 * @return mixed
	 */
	public function reject_oversized( $result, $server, $request ) {
		if ( null !== $result || ! $this->is_our_route( $request ) ) {
			return $result;
		}

		$declared = (int) $request->get_header( 'content_length' );

		if ( $declared > self::MAX_BODY || strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return $this->error_response(
				new WP_Error(
					'pkmcp_too_large',
					__( 'The request body is larger than 1 MB.', 'pookie-mcp' ),
					array( 'status' => 413 )
				)
			);
		}

		return $result;
	}

	/**
	 * Answer any refusal on this route in JSON-RPC.
	 *
	 * WordPress runs the permission callback, then this filter with its
	 * result, so a 401, 403 or 503 from the permission callback, and a body
	 * WordPress could not parse, all arrive here as a WP_Error.
	 *
	 * @param mixed           $response Result so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Incoming request.
	 * @return mixed
	 */
	public function translate_error( $response, $handler, $request ) {
		if ( ! $this->is_our_route( $request ) || ! is_wp_error( $response ) ) {
			return $response;
		}

		return $this->error_response( $response );
	}

	/**
	 * Finish every response on this route.
	 *
	 * Core can refuse a request before it is routed, for example when an
	 * Application Password is wrong, and that answer arrives here in the
	 * WordPress REST shape. It is rewritten into JSON-RPC, and a 401 carries a
	 * `WWW-Authenticate: Basic` challenge so a client knows what to send.
	 *
	 * @param WP_REST_Response $response Response about to be sent.
	 * @param mixed            $server   REST server instance.
	 * @param WP_REST_Request  $request  Incoming request.
	 * @return WP_REST_Response
	 */
	public function finish_response( $response, $server, $request ) {
		if ( ! $this->is_our_route( $request ) || ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}

		// A refused request never reached the callback, so nothing released
		// the connection there.
		$this->release();

		$data = $response->get_data();

		if ( $response->get_status() >= 400 && is_array( $data ) && ! isset( $data['jsonrpc'] ) && isset( $data['code'], $data['message'] ) ) {
			$response = $this->error_response(
				new WP_Error( (string) $data['code'], (string) $data['message'], array( 'status' => $response->get_status() ) )
			);
		}

		if ( 401 === $response->get_status() ) {
			$response->header( 'WWW-Authenticate', 'Basic realm="Pookie MCP"' );
		}

		return $response;
	}

	/**
	 * Whether a request is for our MCP endpoint.
	 *
	 * @param mixed $request Incoming request.
	 * @return bool
	 */
	private function is_our_route( $request ) {
		if ( ! ( $request instanceof WP_REST_Request ) ) {
			return false;
		}

		return '/' . self::NS . '/mcp' === untrailingslashit( (string) $request->get_route() );
	}

	/**
	 * Permission callback.
	 *
	 * A disabled server answers 503, because the address is right and the
	 * server is simply switched off. Everything else is the authenticator.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return true|WP_Error
	 */
	public function permission( WP_REST_Request $request ) {
		if ( ! Plugin::instance()->is_enabled() ) {
			return new WP_Error(
				'pkmcp_disabled',
				__( 'Pookie MCP is installed on this site but switched off. An administrator can turn it on in Pookie MCP, Connections.', 'pookie-mcp' ),
				array( 'status' => 503 )
			);
		}

		$result = ( new Authenticator() )->authenticate( $request );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->connection = $result;

		// The gates read this for the rest of the request. Nothing else sets
		// it, which is what keeps them off other plugins' abilities.
		Plugin::instance()->gatekeeper()->set_connection( $result );

		return true;
	}

	/**
	 * Serve one MCP request.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ) {
		// Output is captured while the request is served, so a notice or a
		// stray echo from any plugin on the site cannot corrupt the JSON. The
		// connection is released whatever happens, including an exception.
		// It is read now because a request served inside this one runs on
		// the same controller and replaces it.
		$connection = $this->connection;

		try {
			list( $answer, $stray ) = Envelope::capture(
				function () use ( $request, $connection ) {
					return $this->serve( $request, $connection );
				}
			);

			if ( '' !== $stray ) {
				// Something on this site printed into our response. The body
				// is still clean because it was captured.
				Plugin::instance()->audit()->error(
					array(
						'connection_id' => $connection ? $connection->id() : null,
						'tool'          => null,
					),
					'stray_output'
				);
			}
		} finally {
			$this->release();
		}

		list( $payload, $session_id, $status ) = $answer;

		return $this->respond( $payload, (string) $session_id, $status );
	}

	/**
	 * Work out the answer to one MCP request.
	 *
	 * @param WP_REST_Request                        $request    Incoming request.
	 * @param \Sovlix\PookieMCP\Auth\Connection|null $connection Connection this request signed in with.
	 * @return array{0: mixed, 1: string, 2: int} Payload, session id and HTTP status.
	 */
	private function serve( WP_REST_Request $request, $connection ) {
		$session_id = substr( preg_replace( '/[^a-f0-9]/', '', (string) $request->get_header( Session::HEADER ) ), 0, 64 );
		$message    = json_decode( (string) $request->get_body(), true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return array(
				Envelope::error( null, Envelope::PARSE_ERROR, __( 'The request body was not valid JSON.', 'pookie-mcp' ) ),
				$session_id,
				200,
			);
		}

		$is_batch = $this->is_batch( $message );

		if ( is_array( $message ) && array() === $message ) {
			return array(
				Envelope::error( null, Envelope::INVALID_REQUEST, __( 'The request was empty.', 'pookie-mcp' ) ),
				$session_id,
				200,
			);
		}

		if ( $is_batch && count( $message ) > self::MAX_BATCH ) {
			return array(
				Envelope::error(
					null,
					Envelope::INVALID_REQUEST,
					/* translators: %d: the largest batch accepted */
					sprintf( __( 'A batch can hold at most %d requests.', 'pookie-mcp' ), self::MAX_BATCH )
				),
				$session_id,
				200,
			);
		}

		if ( null !== $connection && ! RateLimit::hit( $connection->id(), $is_batch ? count( $message ) : 1 ) ) {
			return array(
				Envelope::error( null, Envelope::RATE_LIMITED, __( 'Too many requests from this connection. Wait a minute and try again.', 'pookie-mcp' ) ),
				$session_id,
				429,
			);
		}

		// The session exists before initialize is handled, so the client
		// information initialize carries has a row to be written to.
		$started = false;

		if ( ! $is_batch && '' === $session_id && $this->is_initialize( $message ) ) {
			$session_id = Session::start(
				$connection ? $connection->id() : 0,
				Protocol::LATEST
			);
			$started    = true;
		}

		$server = new Server( $connection, $session_id );

		if ( $is_batch ) {
			$payload = array();

			foreach ( $message as $one ) {
				$answer = $server->handle( $one );

				if ( null !== $answer ) {
					$payload[] = $answer;
				}
			}
		} else {
			$payload = $server->handle( $message );

			if ( ! $started ) {
				Session::touch( $session_id );
			}
		}

		// A batch of notifications produces nothing to send.
		if ( is_array( $payload ) && array() === $payload ) {
			return array( null, $session_id, 202 );
		}

		return array( $payload, $session_id, 200 );
	}

	/**
	 * A JSON-RPC error response carrying the HTTP status of a WP_Error.
	 *
	 * @param WP_Error $error Refusal.
	 * @return WP_REST_Response
	 */
	private function error_response( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
		$code   = 'rest_invalid_json' === $error->get_error_code()
			? Envelope::PARSE_ERROR
			: Envelope::code_for_status( $status );

		$response = $this->respond(
			Envelope::error( null, $code, $error->get_error_message(), array( 'reason' => $error->get_error_code() ) ),
			'',
			'rest_invalid_json' === $error->get_error_code() ? 200 : $status
		);

		if ( 401 === $status ) {
			$response->header( 'WWW-Authenticate', 'Basic realm="Pookie MCP"' );
		}

		return $response;
	}

	/**
	 * Unbind the connection now this request has been answered.
	 *
	 * `rest_do_request()` can be called in-process by any plugin, and a
	 * dispatch after ours would otherwise run with our connection's
	 * permissions rather than with none.
	 *
	 * @return void
	 */
	private function release() {
		if ( null === $this->connection ) {
			return;
		}

		Plugin::instance()->gatekeeper()->set_connection( null );
		$this->connection = null;
	}

	/**
	 * Whether a decoded message is a batch.
	 *
	 * @param mixed $message Decoded body.
	 * @return bool
	 */
	private function is_batch( $message ) {
		return is_array( $message ) && array() !== $message && array_keys( $message ) === range( 0, count( $message ) - 1 );
	}

	/**
	 * Whether a decoded message is an initialize call.
	 *
	 * @param mixed $message Decoded body.
	 * @return bool
	 */
	private function is_initialize( $message ) {
		return is_array( $message ) && isset( $message['method'] ) && 'initialize' === $message['method'];
	}

	/**
	 * Send a response with the headers MCP clients expect.
	 *
	 * @param mixed  $payload    Response payload, or null for no content.
	 * @param string $session_id Session id to echo back.
	 * @param int    $status     HTTP status.
	 * @return WP_REST_Response
	 */
	private function respond( $payload, $session_id, $status = 200 ) {
		$response = new WP_REST_Response( $payload, $status );

		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		$response->header( 'Cache-Control', 'no-store' );

		if ( '' !== $session_id ) {
			$response->header( Session::HEADER, $session_id );
		}

		return $response;
	}
}
