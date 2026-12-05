<?php
/**
 * Requests this site makes to itself.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * One place for the HTTP quirks, so the checks only handle verdicts.
 *
 * A loopback request is the only way to see this site the way an assistant
 * sees it. Reading options tells you what WordPress intends; leaving the
 * server and coming back tells you what a firewall, a redirect or a plugin
 * printing to the output buffer actually does to the answer.
 *
 * Two settings here are deliberate and both would be wrong anywhere else:
 *
 * - **Redirects are not followed.** Following one is how the `/register` 301
 *   that some hosts add stays invisible: the client is told the endpoint does
 *   not exist, and a checker that follows the redirect reports success
 * - **Certificates are not verified.** A local development certificate is
 *   normal and is not what is being tested here. This applies to a request the
 *   site makes to itself and nowhere else in the plugin
 */
class Loopback {

	/**
	 * How long to wait, in seconds.
	 *
	 * Six rather than the usual ten, because three checks make loopback
	 * requests and a host whose PHP worker pool is full will hang every one of
	 * them. Thirty seconds of a blank screen is how a diagnostics page becomes
	 * a page nobody opens.
	 *
	 * @var int
	 */
	const TIMEOUT = 6;

	/**
	 * Responses already fetched during this request.
	 *
	 * The Health screen asks several checks about the same two or three URLs,
	 * and a page load that makes the same request four times is both slow and
	 * capable of reporting two different answers on one screen.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $cache = array();

	/**
	 * Fetch a URL.
	 *
	 * @param string               $url  Absolute URL.
	 * @param array<string, mixed> $args Extra request arguments.
	 * @return array<string, mixed> Response record.
	 */
	public function get( $url, array $args = array() ) {
		$key = 'GET ' . $url;

		if ( ! isset( $this->cache[ $key ] ) ) {
			$this->cache[ $key ] = $this->request( 'GET', $url, $args );
		}

		return $this->cache[ $key ];
	}

	/**
	 * Post a body to a URL. Never cached, because a POST is not a question.
	 *
	 * @param string               $url  Absolute URL.
	 * @param array<string, mixed> $args Extra request arguments.
	 * @return array<string, mixed> Response record.
	 */
	public function post( $url, array $args = array() ) {
		return $this->request( 'POST', $url, $args );
	}

	/**
	 * Make the request and record what came back.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $url    Absolute URL.
	 * @param array<string, mixed> $args   Extra request arguments.
	 * @return array<string, mixed>
	 */
	private function request( $method, $url, array $args ) {
		$started = microtime( true );

		$defaults = array(
			'method'      => $method,
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			// The same filter core's own loopback checks use, so a site with a
			// valid certificate verifies it and a local self-signed one can opt out.
			'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, read exactly as core reads it.
			'headers'     => array(
				// Named so a site owner reading a firewall log can see which
				// requests were ours and allow them deliberately.
				'X-Pookie-AI-Loopback' => '1',
				'Accept'               => 'application/json',
			),
		);

		if ( isset( $args['headers'] ) ) {
			$args['headers'] = array_merge( $defaults['headers'], $args['headers'] );
		}

		$response = wp_remote_request( $url, array_merge( $defaults, $args ) );
		$ms       = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return array(
				'url'     => $url,
				'code'    => 0,
				'headers' => array(),
				'body'    => '',
				'ms'      => $ms,
				'error'   => $response->get_error_message(),
			);
		}

		return array(
			'url'     => $url,
			'code'    => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => wp_remote_retrieve_headers( $response ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'ms'      => $ms,
			'error'   => '',
		);
	}

	/**
	 * A header from a response record, lowercased lookup.
	 *
	 * @param array<string, mixed> $response Response record.
	 * @param string               $name     Header name.
	 * @return string
	 */
	public static function header( array $response, $name ) {
		$headers = isset( $response['headers'] ) ? $response['headers'] : array();

		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}

		if ( ! is_array( $headers ) ) {
			return '';
		}

		foreach ( $headers as $key => $value ) {
			if ( strtolower( (string) $key ) === strtolower( $name ) ) {
				return is_array( $value ) ? (string) reset( $value ) : (string) $value;
			}
		}

		return '';
	}

	/**
	 * "200 in 84ms", the evidence a person can compare after a change.
	 *
	 * @param array<string, mixed> $response Response record.
	 * @return string
	 */
	public static function evidence( array $response ) {
		if ( '' !== $response['error'] ) {
			// A raw transport message is a stack trace wearing a hat. The one
			// piece of it worth reading is how long we waited, and the full
			// string survives in the fingerprint and the detail line.
			if ( false !== stripos( $response['error'], 'timed out' ) || false !== stripos( $response['error'], 'error 28' ) ) {
				return sprintf(
					/* translators: %d: seconds waited */
					__( 'No answer in %ds', 'pookie-mcp' ),
					self::TIMEOUT
				);
			}

			return __( 'No answer', 'pookie-mcp' );
		}

		return sprintf(
			/* translators: 1: HTTP status code, 2: milliseconds */
			__( '%1$d in %2$dms', 'pookie-mcp' ),
			(int) $response['code'],
			(int) $response['ms']
		);
	}
}
