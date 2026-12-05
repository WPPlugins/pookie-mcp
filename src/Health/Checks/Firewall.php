<?php
/**
 * Check: what sits between an assistant and this site.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Health\AbstractCheck;
use Sovlix\PookieMCP\Health\Interference;
use Sovlix\PookieMCP\Health\Loopback;

defined( 'ABSPATH' ) || exit;

/**
 * Reports the products in the way, and fails for the one that ends the story.
 *
 * A firewall being present is not a fault, so this warns. There is exactly one
 * exception, and it is a genuine one: a password box in front of the whole site
 * answers with `WWW-Authenticate: Basic`, and a request carries a single
 * Authorization header, so the sign-in an assistant sends is replaced by the
 * one the box demands. No configuration on either side resolves that. A site
 * behind Basic Auth cannot serve MCP at all, and saying anything softer than
 * "this cannot work" would cost somebody an afternoon.
 */
class Firewall extends AbstractCheck {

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
		return 'firewall';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'In front of your site', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		$findings = ( new Interference() )->detect( $this->loopback );

		if ( empty( $findings ) ) {
			return $this->pass( __( 'Nothing detected', 'pookie-mcp' ) );
		}

		$names = array();

		foreach ( $findings as $finding ) {
			$names[] = $finding['name'];

			if ( 'basic_auth' === $finding['id'] ) {
				return $this->fail( $finding['name'], $finding['advice'], 'basic_auth' );
			}
		}

		$first = $findings[0];

		return $this->warn( implode( ', ', $names ), $first['advice'], $first['id'] );
	}
}
