<?php
/**
 * Plugin Name:       Pookie MCP
 * Description:       AI assistant and MCP server that drafts content and proposes edits. Nothing goes live until a person reviews the change and applies it.
 * Version:           1.0.0
 * Author:            Sovlix
 * Author URI:        https://sovlix.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pookie-mcp
 * Domain Path:       /languages
 * Requires at least: 6.9
 * Requires PHP:      7.4
 *
 * @package Pookie
 */

defined( 'ABSPATH' ) || exit;

define( 'PKMCP_VERSION', '1.0.0' );
define( 'PKMCP_FILE', __FILE__ );
define( 'PKMCP_PATH', plugin_dir_path( __FILE__ ) );
define( 'PKMCP_URL', plugin_dir_url( __FILE__ ) );
define( 'PKMCP_MIN_WP', '6.9' );
define( 'PKMCP_MIN_PHP', '7.4' );

/**
 * Report an unmet requirement and stop.
 *
 * The plugin holds credentials and answers requests from outside, so a partially
 * loaded copy is worse than no copy. Every failure below returns early rather
 * than degrading.
 *
 * @param string $message Already-translated sentence describing the problem.
 * @return void
 */
function pkmcp_halt( $message ) {
	add_filter( 'wp_authenticate_application_password_errors', 'pkmcp_lock_agent', 10, 2 );

	add_action(
		'admin_notices',
		static function () use ( $message ) {
			// Only for people who can act on it: activate, update or remove.
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
				esc_html__( 'Pookie MCP is not running.', 'pookie-mcp' ),
				esc_html( $message )
			);
		}
	);
}

/**
 * Refuse every Application Password sign-in by the agent account.
 *
 * Used only while the plugin is halted. The code that keeps the agent's
 * credentials to the plugin's endpoint is not loaded then, so the account is
 * locked out entirely instead of being left to reach every other REST route.
 *
 * @param WP_Error $error Errors collected so far.
 * @param mixed    $user  User the password belongs to.
 * @return WP_Error
 */
function pkmcp_lock_agent( $error, $user ) {
	if ( $error instanceof WP_Error && $user instanceof WP_User && in_array( 'pkmcp_agent', (array) $user->roles, true ) ) {
		$error->add( 'pkmcp_halted', __( 'Pookie MCP is not running, so its agent account cannot sign in.', 'pookie-mcp' ) );
	}

	return $error;
}

/**
 * Check requirements, then boot.
 *
 * The Abilities API landed in WordPress 6.9 and every tool is registered through
 * it, so there is no useful subset of this plugin below that version.
 *
 * @return void
 */
function pkmcp_boot() {
	if ( version_compare( PHP_VERSION, PKMCP_MIN_PHP, '<' ) ) {
		pkmcp_halt(
			sprintf(
				/* translators: 1: required PHP version, 2: current PHP version */
				esc_html__( 'It needs PHP %1$s or newer, and this site runs PHP %2$s. Your host can upgrade it for you.', 'pookie-mcp' ),
				PKMCP_MIN_PHP,
				PHP_VERSION
			)
		);
		return;
	}

	if ( version_compare( get_bloginfo( 'version' ), PKMCP_MIN_WP, '<' ) ) {
		pkmcp_halt(
			sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version */
				esc_html__( 'It needs WordPress %1$s or newer, and this site runs %2$s. Updating WordPress will fix it.', 'pookie-mcp' ),
				PKMCP_MIN_WP,
				get_bloginfo( 'version' )
			)
		);
		return;
	}

	if ( ! function_exists( 'wp_register_ability' ) ) {
		pkmcp_halt(
			esc_html__( 'The WordPress Abilities API is missing. It ships with WordPress 6.9 and newer, so updating WordPress will fix it.', 'pookie-mcp' )
		);
		return;
	}

	$autoloader = PKMCP_PATH . 'src/Autoloader.php';
	if ( ! is_readable( $autoloader ) ) {
		pkmcp_halt(
			esc_html__( 'Its files are incomplete. Reinstalling the plugin will fix it.', 'pookie-mcp' )
		);
		return;
	}

	require_once $autoloader;
	\Sovlix\PookieMCP\Autoloader::register();

	\Sovlix\PookieMCP\Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'pkmcp_boot' );

register_activation_hook(
	__FILE__,
	static function () {
		require_once PKMCP_PATH . 'src/Installer.php';
		\Sovlix\PookieMCP\Installer::activate();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		require_once PKMCP_PATH . 'src/Installer.php';
		\Sovlix\PookieMCP\Installer::deactivate();
	}
);
