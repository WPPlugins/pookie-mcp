<?php
/**
 * Check: WordPress and PHP meet the floors.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Health\AbstractCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Below either floor the plugin never booted, so this row explains a blank page.
 *
 * The plugin halts with an admin notice when a floor is unmet, and a person who
 * dismissed that notice a week ago is left with a Pookie screen that shows
 * nothing. This check states both numbers so the reason is on the screen they
 * are actually looking at.
 */
class Versions extends AbstractCheck {

	/**
	 * Stable slug.
	 *
	 * @return string
	 */
	public function id() {
		return 'versions';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'WordPress and PHP', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		$wp  = get_bloginfo( 'version' );
		$php = PHP_VERSION;

		$evidence = sprintf(
			/* translators: 1: WordPress version, 2: PHP version */
			__( 'WordPress %1$s, PHP %2$s', 'pookie-mcp' ),
			$wp,
			$php
		);

		if ( version_compare( $php, PKMCP_MIN_PHP, '<' ) ) {
			return $this->fail(
				$evidence,
				sprintf(
					/* translators: %s: minimum PHP version */
					__( 'This needs PHP %s or newer. Your host can change it for you, usually from their control panel.', 'pookie-mcp' ),
					PKMCP_MIN_PHP
				),
				'php_too_old'
			);
		}

		if ( version_compare( $wp, PKMCP_MIN_WP, '<' ) ) {
			return $this->fail(
				$evidence,
				sprintf(
					/* translators: %s: minimum WordPress version */
					__( 'This needs WordPress %s or newer, because the tools are registered through a part of WordPress that arrived in that version.', 'pookie-mcp' ),
					PKMCP_MIN_WP
				),
				'wordpress_too_old'
			);
		}

		return $this->pass( $evidence );
	}
}
