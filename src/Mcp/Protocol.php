<?php
/**
 * Protocol version negotiation and capability advertisement.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Mcp;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which protocol version to speak and what to claim we can do.
 */
class Protocol {

	/**
	 * Newest revision this server implements.
	 *
	 * @var string
	 */
	const LATEST = '2025-06-18';

	/**
	 * Oldest revision this server will accept.
	 *
	 * @var string
	 */
	const FLOOR = '2025-06-18';

	/**
	 * Revisions we can speak, newest first.
	 *
	 * @return array<int, string>
	 */
	public static function supported() {
		return array( self::LATEST );
	}

	/**
	 * Pick a version for this session.
	 *
	 * The spec says a server that cannot speak the client's version should
	 * answer with one it does speak, and let the client decide whether to
	 * continue. Refusing outright is what produces "connection failed" with no
	 * explanation, which is the failure this product exists to remove.
	 *
	 * @param mixed $requested Version string sent by the client.
	 * @return string
	 */
	public static function negotiate( $requested ) {
		$requested = is_string( $requested ) ? $requested : '';

		if ( in_array( $requested, self::supported(), true ) ) {
			return $requested;
		}

		return self::LATEST;
	}

	/**
	 * What this server tells clients it can do.
	 *
	 * Only what we actually serve is listed. Sampling, elicitation and
	 * completions are deliberately absent: they need a server-to-client
	 * channel that plain HTTP does not have, and advertising them causes a
	 * client to wait for messages that never arrive. Several competitors do
	 * exactly that, and their support forums show the result.
	 *
	 * @return array<string, mixed>
	 */
	public static function capabilities() {
		return array(
			'tools'     => array( 'listChanged' => true ),
			'resources' => array(
				'subscribe'   => false,
				'listChanged' => false,
			),
			'prompts'   => array( 'listChanged' => false ),
			'logging'   => new \stdClass(),
		);
	}

	/**
	 * Server identity returned at initialize.
	 *
	 * @return array<string, mixed>
	 */
	public static function server_info() {
		return array(
			'name'    => 'Pookie MCP',
			'title'   => 'Pookie MCP',
			'version' => PKMCP_VERSION,
		);
	}
}
