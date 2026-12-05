<?php
/**
 * Check: this site has its own security keys.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Health\AbstractCheck;

defined( 'ABSPATH' ) || exit;

/**
 * Placeholder salts make every approval forgeable.
 *
 * Approval hashes are keyed with wp_salt('auth'), and connection tokens are
 * hashed the same way. On a site where wp-config.php still carries the shipped
 * "put your unique phrase here" text, those values are computed from a string
 * that is public and identical on every such install, so an approval hash can
 * be produced by anybody who knows the arguments.
 *
 * There is no button. Rewriting wp-config.php signs every user out of the site,
 * which is not something a diagnostics screen should do to somebody who pressed
 * a button labelled "fix". The detail names the file and the phrase instead.
 */
class Secrets extends AbstractCheck {

	/**
	 * The text WordPress ships in wp-config-sample.php.
	 *
	 * @var string
	 */
	const PLACEHOLDER = 'put your unique phrase here';

	/**
	 * Stable slug.
	 *
	 * @return string
	 */
	public function id() {
		return 'secrets';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Security keys', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		$weak = array();

		foreach ( array( 'AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT' ) as $name ) {
			if ( ! defined( $name ) || '' === (string) constant( $name ) || self::PLACEHOLDER === constant( $name ) ) {
				$weak[] = $name;
			}
		}

		if ( empty( $weak ) ) {
			return $this->pass( __( 'Unique to this site', 'pookie-mcp' ) );
		}

		return $this->fail(
			sprintf(
				/* translators: %s: comma separated list of key names */
				__( 'Default: %s', 'pookie-mcp' ),
				implode( ', ', $weak )
			),
			__( 'Proposals are signed with these keys, and while they carry the text WordPress ships with, a proposal could be altered without anyone noticing. Replace them in wp-config.php with values from the WordPress salt generator.', 'pookie-mcp' ),
			'placeholder_salts'
		);
	}
}
