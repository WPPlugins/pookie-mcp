<?php
/**
 * Check: Application Passwords are available.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Auth\Agent;
use Sovlix\PookieMCP\Health\AbstractCheck;
use Sovlix\PookieMCP\Health\Fix;

defined( 'ABSPATH' ) || exit;

/**
 * An assistant signs in with a WordPress Application Password and nothing
 * else, so a site where they are unavailable cannot be connected at all.
 *
 * WordPress turns them off on a site served over http, unless it is marked as
 * a local development site, and any plugin can turn them off for everybody or
 * for one account. This says which one happened.
 */
class Https extends AbstractCheck {

	/**
	 * Stable slug.
	 *
	 * @return string
	 */
	public function id() {
		return 'app_passwords';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Application Passwords', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		$scheme = (string) wp_parse_url( rest_url(), PHP_URL_SCHEME );

		if ( ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			if ( 'https' !== $scheme && 'local' !== wp_get_environment_type() ) {
				return $this->fail(
					'http',
					__( 'WordPress only offers Application Passwords on a site served over https. Switch the site address to https to connect an assistant.', 'pookie-mcp' ),
					'app_passwords_off',
					Fix::screen( __( 'Open site address settings', 'pookie-mcp' ), admin_url( 'options-general.php' ) )
				);
			}

			return $this->fail(
				__( 'Turned off', 'pookie-mcp' ),
				__( 'Another plugin or a setting has turned off Application Passwords for this site. Turn them back on to connect an assistant.', 'pookie-mcp' ),
				'app_passwords_off'
			);
		}

		$agent = Agent::find();

		if ( null !== $agent && function_exists( 'wp_is_application_passwords_available_for_user' ) && ! wp_is_application_passwords_available_for_user( $agent ) ) {
			return $this->fail(
				__( 'Turned off for the agent account', 'pookie-mcp' ),
				__( 'Another plugin has turned off Application Passwords for the Pookie MCP agent account.', 'pookie-mcp' ),
				'app_passwords_off'
			);
		}

		return $this->pass( 'https' === $scheme ? __( 'Available', 'pookie-mcp' ) : __( 'Available on this local site', 'pookie-mcp' ) );
	}
}
