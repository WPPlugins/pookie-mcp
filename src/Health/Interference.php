<?php
/**
 * What sits between an assistant and this site.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Names the thing in the way, rather than reporting that something is.
 *
 * "A firewall is blocking this" is not actionable. "Wordfence is blocking this,
 * and here is where its allowlist lives" is. The whole product promise is the
 * difference between those two sentences, so this class carries real product
 * names and real next steps.
 *
 * **A security product being present is never a finding on its own where it
 * would be a false alarm.** Most sites on Cloudflare work perfectly. What is
 * reported is a product that actually refused a request, a security plugin
 * installed on this site (which is the first place to look when a connection
 * stops working later), and the one arrangement that cannot work at all.
 */
class Interference {

	/**
	 * Security plugins worth naming when they are active.
	 *
	 * @var array<string, array<string, string>>
	 */
	const PLUGINS = array(
		'wordfence/wordfence.php'         => array(
			'id'   => 'wordfence',
			'name' => 'Wordfence',
		),
		'sucuri-scanner/sucuri.php'       => array(
			'id'   => 'sucuri',
			'name' => 'Sucuri',
		),
		'cloudflare/cloudflare.php'       => array(
			'id'   => 'cloudflare',
			'name' => 'Cloudflare',
		),
		'imunify360-wp/imunify360-wp.php' => array(
			'id'   => 'imunify360',
			'name' => 'Imunify360',
		),
	);

	/**
	 * Find everything in the way.
	 *
	 * @param Loopback $loopback Shared client.
	 * @return array<int, array<string, string>> Findings, each with id, name, effect and advice.
	 */
	public function detect( Loopback $loopback ) {
		$found = array();

		foreach ( $this->from_plugins() as $finding ) {
			$found[ $finding['id'] ] = $finding;
		}

		foreach ( $this->from_server() as $finding ) {
			$found[ $finding['id'] ] = $finding;
		}

		foreach ( $this->from_response( $loopback ) as $finding ) {
			// A product that actually refused something replaces the milder
			// note about it merely being installed.
			$found[ $finding['id'] ] = $finding;
		}

		$hostname = $this->from_hostname();

		if ( null !== $hostname ) {
			$found[ $hostname['id'] ] = $hostname;
		}

		return array_values( $found );
	}

	/**
	 * Security plugins active on this site.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function from_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		$found  = array();

		foreach ( self::PLUGINS as $file => $product ) {
			if ( ! in_array( $file, $active, true ) ) {
				continue;
			}

			$found[] = array(
				'id'     => $product['id'],
				'name'   => $product['name'],
				'effect' => __( 'Installed on this site', 'pookie-mcp' ),
				'advice' => sprintf(
					/* translators: %s: product name */
					__( 'Nothing is blocked right now. If a connection stops working later, %s is the first place to look, and its allowlist is where to add this site own address.', 'pookie-mcp' ),
					$product['name']
				),
			);
		}

		return $found;
	}

	/**
	 * Things the web server itself brings.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function from_server() {
		$found = array();

		if ( function_exists( 'apache_get_modules' ) ) {
			foreach ( apache_get_modules() as $module ) {
				if ( 0 === strpos( $module, 'mod_security' ) ) {
					$found[] = array(
						'id'     => 'modsecurity',
						'name'   => 'ModSecurity',
						'effect' => __( 'Running on this server', 'pookie-mcp' ),
						'advice' => __( 'It usually allows this through. If requests start being refused with a 403, your host can add a rule exception for this site own address.', 'pookie-mcp' ),
					);
					break;
				}
			}
		}

		return $found;
	}

	/**
	 * What a real request revealed.
	 *
	 * This is the only angle that can see a wall in front of WordPress, because
	 * the request leaves the server and comes back through everything an
	 * assistant would pass through.
	 *
	 * @param Loopback $loopback Shared client.
	 * @return array<int, array<string, string>>
	 */
	private function from_response( Loopback $loopback ) {
		$response    = $loopback->get( rest_url() );
		$fingerprint = Fingerprints::classify( $response );

		$named = array(
			'basic_auth'  => 'A password box',
			'cloudflare'  => 'Cloudflare',
			'sucuri'      => 'Sucuri',
			'wordfence'   => 'Wordfence',
			'modsecurity' => 'ModSecurity',
			'imunify360'  => 'Imunify360',
			'bitninja'    => 'BitNinja',
		);

		if ( ! isset( $named[ $fingerprint ] ) ) {
			return array();
		}

		return array(
			array(
				'id'     => $fingerprint,
				'name'   => $named[ $fingerprint ],
				'effect' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'Refused a request with %d', 'pookie-mcp' ),
					(int) $response['code']
				),
				'advice' => 'basic_auth' === $fingerprint
					? __( 'Assistants cannot get past this at all, because the sign-in they send is replaced by the one this box demands. Remove it, or use a site that does not have one.', 'pookie-mcp' )
					: sprintf(
						/* translators: %s: product name */
						__( 'Add this site own address to the %s allowlist, then run this check again.', 'pookie-mcp' ),
						$named[ $fingerprint ]
					),
			),
		);
	}

	/**
	 * An address no assistant can reach.
	 *
	 * A development hostname resolves on this machine and nowhere else. Every
	 * hosted assistant reports the same "could not connect" as a firewall
	 * block, and the site owner has no way to tell the two apart.
	 *
	 * @return array<string, string>|null
	 */
	private function from_hostname() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( '' === $host ) {
			return null;
		}

		$private = 'localhost' === $host
			|| false === strpos( $host, '.' )
			|| (bool) preg_match( '/\.(local|test|localhost|internal|lan|dev)$/', $host )
			|| (bool) filter_var( $host, FILTER_VALIDATE_IP );

		if ( ! $private ) {
			return null;
		}

		return array(
			'id'     => 'local_hostname',
			'name'   => $host,
			'effect' => __( 'Reachable only from this machine', 'pookie-mcp' ),
			'advice' => __( 'AI apps running on your own computer, such as Claude Desktop, Claude Code and Cursor, can reach this address. Services hosted elsewhere cannot.', 'pookie-mcp' ),
		);
	}
}
