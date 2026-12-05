<?php
/**
 * JSON-RPC dispatch.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Mcp;

use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Parses one JSON-RPC message and routes it to a handler.
 *
 * Dispatch only. Each method's real work lives in its own class, so this file
 * stays readable no matter how many methods the protocol grows.
 */
class Server {

	/**
	 * Connection serving the current request.
	 *
	 * @var Connection
	 */
	private $connection;

	/**
	 * Session id for the current request, if any.
	 *
	 * @var string
	 */
	private $session_id;

	/**
	 * Build for one request.
	 *
	 * @param Connection $connection Authenticated connection.
	 * @param string     $session_id Session id from the request header.
	 */
	public function __construct( Connection $connection, $session_id = '' ) {
		$this->connection = $connection;
		$this->session_id = (string) $session_id;
	}

	/**
	 * Handle one decoded JSON-RPC message.
	 *
	 * @param mixed $message Decoded request body.
	 * @return array<string, mixed>|null Response payload, or null for a notification.
	 */
	public function handle( $message ) {
		if ( ! is_array( $message ) ) {
			return Envelope::error( null, Envelope::INVALID_REQUEST, __( 'The request was not a JSON-RPC object.', 'pookie-mcp' ) );
		}

		$id     = array_key_exists( 'id', $message ) ? $message['id'] : null;
		$method = isset( $message['method'] ) ? (string) $message['method'] : '';
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		if ( ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] ) {
			return Envelope::error( $id, Envelope::INVALID_REQUEST, __( 'Every request must set jsonrpc to "2.0".', 'pookie-mcp' ) );
		}

		if ( '' === $method ) {
			return Envelope::error( $id, Envelope::INVALID_REQUEST, __( 'The request did not name a method.', 'pookie-mcp' ) );
		}

		// A message with no id is a notification: act on it, answer nothing.
		$is_notification = ! array_key_exists( 'id', $message );

		$result = $this->route( $method, $params );

		if ( $is_notification ) {
			return null;
		}

		if ( is_wp_error( $result ) ) {
			return $this->from_wp_error( $id, $result );
		}

		return Envelope::result( $id, $result );
	}

	/**
	 * Route one method.
	 *
	 * @param string               $method Method name.
	 * @param array<string, mixed> $params Method params.
	 * @return mixed|WP_Error
	 */
	private function route( $method, array $params ) {
		switch ( $method ) {
			case 'initialize':
				return $this->initialize( $params );

			case 'notifications/initialized':
				return array();

			case 'ping':
				return new \stdClass();

			case 'tools/list':
				return $this->tools()->list_tools( $params );

			case 'tools/call':
				return $this->tools()->call_tool( $params );

			case 'resources/list':
				return array( 'resources' => array() );

			case 'prompts/list':
				return array( 'prompts' => array() );

			case 'logging/setLevel':
				return new \stdClass();

			default:
				return new WP_Error(
					'pkmcp_unknown_method',
					sprintf(
						/* translators: %s: the JSON-RPC method that was requested */
						__( 'This server does not have a method called %s.', 'pookie-mcp' ),
						$method
					),
					array( 'jsonrpc_code' => Envelope::METHOD_NOT_FOUND )
				);
		}
	}

	/**
	 * Answer initialize.
	 *
	 * @param array<string, mixed> $params Method params.
	 * @return array<string, mixed>
	 */
	private function initialize( array $params ) {
		$requested = isset( $params['protocolVersion'] ) ? $params['protocolVersion'] : '';
		$client    = isset( $params['clientInfo']['name'] ) ? (string) $params['clientInfo']['name'] : '';

		if ( '' !== $client ) {
			Session::remember_client( $this->session_id, $client );
		}

		return array(
			'protocolVersion' => Protocol::negotiate( $requested ),
			'capabilities'    => Protocol::capabilities(),
			'serverInfo'      => Protocol::server_info(),
		);
	}

	/**
	 * Tools handler.
	 *
	 * @return Handlers\Tools
	 */
	private function tools() {
		return new Handlers\Tools( $this->connection );
	}

	/**
	 * Convert a WP_Error into a JSON-RPC error response.
	 *
	 * @param mixed    $id    Request id.
	 * @param WP_Error $error Error to convert.
	 * @return array<string, mixed>
	 */
	private function from_wp_error( $id, WP_Error $error ) {
		$data = $error->get_error_data();
		$code = Envelope::INTERNAL_ERROR;

		if ( is_array( $data ) && isset( $data['jsonrpc_code'] ) ) {
			$code = (int) $data['jsonrpc_code'];
		}

		$detail = array( 'code' => $error->get_error_code() );

		if ( is_array( $data ) && isset( $data['deny_reason'] ) ) {
			$detail['reason'] = $data['deny_reason'];
		}

		return Envelope::error( $id, $code, $error->get_error_message(), $detail );
	}
}
