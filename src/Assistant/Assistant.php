<?php
/**
 * Ask Pookie.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

use Sovlix\PookieMCP\Plugin;
use Sovlix\PookieMCP\Policy\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * The assistant inside wp-admin, built on what WordPress already ships.
 *
 * **We are not building a chat product.** WordPress 7.1 ships `wp_supports_ai()`,
 * `wp_ai_client_prompt()`, `using_abilities()` and a resolver whose own docblock
 * reads "Resolves and executes WordPress Abilities API function calls from AI
 * models". Core owns the provider, the credential and the function-calling loop.
 * We own a screen and the safety layer around it, and anything here that starts
 * to look like a provider SDK of our own is a signal we have taken a wrong turn.
 *
 * What this class is actually for is the two things core cannot do for us:
 *
 * - **Binding the assistant's identity for the length of a turn**, so the four
 *   gates apply to it exactly as they apply to Claude Code
 * - **Saying why it is unavailable in words a person can act on**, rather than
 *   a blank screen, because this whole surface is optional and a site with no
 *   provider must keep working perfectly
 */
class Assistant {

	/**
	 * Why the assistant might not be usable, and what to do about each.
	 *
	 * A named state rather than a boolean, because "unavailable" with no reason
	 * is the same blank wall this plugin exists to replace.
	 *
	 * @return array<string, string>
	 */
	public static function reasons() {
		return array(
			'no_ai_support'    => __( 'This site has AI features switched off. A plugin or a setting in wp-config.php can turn them off for everybody, and that is what has happened here.', 'pookie-mcp' ),
			'no_provider'      => __( 'No AI service is connected to this site yet. WordPress handles that connection itself, in Settings, so Pookie MCP never asks you for a key.', 'pookie-mcp' ),
			'not_signed_in'    => __( 'Asking works as the person signed in, and this request has no account behind it.', 'pookie-mcp' ),
			'cannot_use_tools' => __( 'This account cannot use any of the tools, so there would be nothing for the assistant to do.', 'pookie-mcp' ),
		);
	}

	/**
	 * Whether the assistant can be used, and why not when it cannot.
	 *
	 * @return array{available:bool,reason:string,detail:string}
	 */
	public function availability() {
		if ( ! function_exists( 'wp_supports_ai' ) || ! wp_supports_ai() ) {
			return self::unavailable( 'no_ai_support' );
		}

		if ( get_current_user_id() <= 0 ) {
			return self::unavailable( 'not_signed_in' );
		}

		if ( ! $this->has_provider() ) {
			return self::unavailable( 'no_provider' );
		}

		if ( empty( $this->available_tools() ) ) {
			return self::unavailable( 'cannot_use_tools' );
		}

		return array(
			'available' => true,
			'reason'    => '',
			'detail'    => '',
		);
	}

	/**
	 * The abilities this person's assistant may actually use.
	 *
	 * Offering the model a tool that would be refused wastes its context and
	 * teaches it that our refusals are arbitrary, so the list handed to core is
	 * already filtered by the same gates that would refuse the call.
	 *
	 * @return array<string, \WP_Ability> Keyed by full ability name.
	 */
	public function available_tools() {
		$connection = ( new LocalConnection() )->get();

		if ( null === $connection ) {
			return array();
		}

		$out = array();

		foreach ( Plugin::instance()->abilities()->all() as $slug => $ability ) {
			if ( Policy::DENY === Policy::resolve( $connection, $slug ) ) {
				continue;
			}

			$name = \Sovlix\PookieMCP\Abilities\AbstractAbility::ability_name( $slug );
			$core = wp_get_ability( $name );

			if ( null !== $core ) {
				$out[ $name ] = $core;
			}
		}

		return $out;
	}

	/**
	 * Run something as the assistant, with its identity bound.
	 *
	 * Bound for the length of the turn and released afterwards whatever
	 * happens, because a connection left bound would apply the assistant's
	 * permissions to whatever ran next in the same request.
	 *
	 * @param callable $turn What to do while the identity is bound.
	 * @return mixed Whatever the callable returned.
	 */
	public function with_identity( callable $turn ) {
		$gatekeeper = Plugin::instance()->gatekeeper();
		$previous   = $gatekeeper->connection();

		$gatekeeper->set_connection( ( new LocalConnection() )->get() );

		try {
			return $turn();
		} finally {
			$gatekeeper->set_connection( $previous );
		}
	}

	/**
	 * Whether any AI service is actually connected to this site.
	 *
	 * **Pookie never asks anybody for a key.** WordPress owns that connection,
	 * so the honest answer to "can this work" is whether core has a configured
	 * provider, not whether we have a setting of our own.
	 *
	 * Cached for a few minutes because the answer changes rarely and this runs
	 * on every page load of the chat screen.
	 *
	 * @return bool
	 */
	private function has_provider() {
		$cached = get_transient( 'pkmcp_has_provider' );

		if ( false !== $cached ) {
			return '1' === $cached;
		}

		$found = false;

		try {
			if ( class_exists( '\WordPress\AiClient\AiClient' ) ) {
				$registry = \WordPress\AiClient\AiClient::defaultRegistry();

				foreach ( $registry->getRegisteredProviderIds() as $id ) {
					if ( $registry->isProviderConfigured( $id ) ) {
						$found = true;
						break;
					}
				}
			}
		} catch ( \Throwable $e ) {
			// A registry that cannot answer is not a reason to take the screen
			// down. Treated as configured, so the person meets a real error
			// from a real attempt rather than a guess made here.
			unset( $e );
			$found = true;
		}

		set_transient( 'pkmcp_has_provider', $found ? '1' : '0', 5 * MINUTE_IN_SECONDS );

		return $found;
	}

	/**
	 * Build an unavailable state.
	 *
	 * @param string $reason Reason key.
	 * @return array{available:bool,reason:string,detail:string}
	 */
	private static function unavailable( $reason ) {
		$reasons = self::reasons();

		return array(
			'available' => false,
			'reason'    => $reason,
			'detail'    => isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : '',
		);
	}
}
