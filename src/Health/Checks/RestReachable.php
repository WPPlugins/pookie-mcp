<?php
/**
 * Check: the REST API answers a request from outside.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Health\AbstractCheck;
use Sovlix\PookieMCP\Health\Fingerprints;
use Sovlix\PookieMCP\Health\Loopback;

defined( 'ABSPATH' ) || exit;

/**
 * The first thing an assistant does, done the same way.
 *
 * Everything the plugin serves is a REST route, so a site whose REST API is
 * unreachable cannot serve a single tool. Plenty of security plugins and hosts
 * close it deliberately, and the person who did it usually has no idea it is
 * the same thing an assistant needs.
 */
class RestReachable extends AbstractCheck {

	/**
	 * Shared loopback client.
	 *
	 * @var Loopback
	 */
	private $loopback;

	/**
	 * Build the check.
	 *
	 * @param Loopback $loopback Shared client, so the same URL is fetched once per screen.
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
		return 'rest_reachable';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Site can be reached', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		$response = $this->loopback->get( rest_url() );
		$evidence = Loopback::evidence( $response );

		if ( 200 === (int) $response['code'] && null !== json_decode( $response['body'], true ) ) {
			return $this->pass( $evidence );
		}

		$fingerprint = Fingerprints::classify( $response );

		if ( 'loopback_blocked' === $fingerprint ) {
			// The test could not finish. Saying the site is unreachable would
			// be a claim we have no evidence for, and it is the claim that
			// sends somebody to fix a firewall that was never in the way.
			return $this->warn( $evidence, Fingerprints::explain( $fingerprint ), $fingerprint );
		}

		if ( '' === $fingerprint ) {
			$fingerprint = 200 === (int) $response['code'] ? 'json_invalid' : 'bad_status';
		}

		return $this->fail( $evidence, Fingerprints::explain( $fingerprint ), $fingerprint );
	}
}
