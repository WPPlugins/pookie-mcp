<?php
/**
 * What a connection is allowed to do, and why.
 *
 * @package PookieMCP
 */

namespace Sovlix\PookieMCP\Policy;

use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves Allow, Ask or Deny for one tool on one connection.
 *
 * **The layers resolve in a fixed order, and a lower one can never widen a
 * higher one.** Setting a tool to Allow cannot get it past a read-only
 * connection, past a profile that excludes it, or past WordPress deciding the
 * account cannot do it.
 *
 * The order, strictest first:
 *
 * 1. **The tool exists.** An unknown name denies rather than defaulting open.
 * 2. **The profile, then the connection allowlist.** Not in them, not available.
 * 3. **The read-only ceiling.** A read-only connection never writes.
 * 4. **The per-tool setting**, if somebody has set one.
 * 5. **The tool's own default.**
 *
 * After that the tool itself may only narrow the answer. `wp_propose_update`
 * turns any Allow into Ask, so no setting can make it write without a person.
 *
 * WordPress capability is deliberately absent from this list. The dispatcher
 * checks it for the specific object before anything runs or is queued.
 */
class Policy {

	/**
	 * Allow, Ask, Deny.
	 *
	 * @var string
	 */
	const ALLOW = 'allow';
	const ASK   = 'ask';
	const DENY  = 'deny';

	/**
	 * The decision for one tool on one connection, before the tool's own say.
	 *
	 * @param Connection $connection Connection making the call.
	 * @param string     $tool       Bare tool name.
	 * @return string One of allow, ask or deny.
	 */
	public static function resolve( Connection $connection, $tool ) {
		$reason = self::explain( $connection, $tool );

		if ( in_array( $reason, array( 'unknown_tool', 'outside_profile', 'tool_not_allowed', 'read_only_connection' ), true ) ) {
			return self::DENY;
		}

		$decision = 'per_tool' === $reason
			? (string) $connection->policy_for( $tool )
			: self::default_for( $tool );

		return self::clamp( $tool, $decision );
	}

	/**
	 * Which layer decided, so a screen can say why a setting is being ignored.
	 *
	 * @param Connection $connection Connection making the call.
	 * @param string     $tool       Bare tool name.
	 * @return string Layer name.
	 */
	public static function explain( Connection $connection, $tool ) {
		$abilities = Plugin::instance()->abilities()->all();

		if ( ! isset( $abilities[ $tool ] ) ) {
			return 'unknown_tool';
		}

		if ( ! Profiles::offers( $connection->profile(), $tool ) ) {
			return 'outside_profile';
		}

		if ( ! $connection->allows_tool( $tool ) ) {
			return 'tool_not_allowed';
		}

		if ( $connection->is_read_only() && $abilities[ $tool ]->is_write() ) {
			return 'read_only_connection';
		}

		if ( self::has_explicit_setting( $connection, $tool ) ) {
			return 'per_tool';
		}

		return 'default';
	}

	/**
	 * What this tool does when nobody has configured anything.
	 *
	 * @param string $tool Bare tool name.
	 * @return string
	 */
	public static function default_for( $tool ) {
		$abilities = Plugin::instance()->abilities()->all();

		if ( ! isset( $abilities[ $tool ] ) ) {
			return self::DENY;
		}

		return self::clamp( $tool, $abilities[ $tool ]->default_policy() );
	}

	/**
	 * The answers a person may pick for a tool.
	 *
	 * `wp_propose_update` cannot be set to Allow, because a proposal is the
	 * whole point of it. Every other tool cannot be set to Ask, because only a
	 * change to a post can wait in the Proposals queue. Offering either choice
	 * and then ignoring it, or failing every call, would be a control that lies.
	 *
	 * @param string $tool Bare tool name.
	 * @return array<int, string>
	 */
	public static function choices( $tool ) {
		if ( 'wp_propose_update' === $tool ) {
			return array( self::ASK, self::DENY );
		}

		return array( self::ALLOW, self::DENY );
	}

	/**
	 * Merge what a form submitted into what a connection already stores.
	 *
	 * A tool the form did not send keeps its stored setting. A locked row on
	 * the Permissions screen submits nothing, and replacing the whole set
	 * would silently drop a Deny somebody chose for it before.
	 *
	 * Only tools that exist and answers the tool offers are kept, and nothing
	 * is stored for a tool left on its default, so the shipped defaults keep
	 * applying as they change rather than being frozen into every connection.
	 *
	 * @param array<string, mixed> $existing  Stored tool to decision.
	 * @param array<string, mixed> $submitted Submitted tool to decision.
	 * @return array<string, string>
	 */
	public static function merge( array $existing, array $submitted ) {
		$abilities = Plugin::instance()->abilities()->all();
		$merged    = array();

		foreach ( $existing as $tool => $decision ) {
			if ( isset( $abilities[ $tool ] ) && is_string( $decision ) ) {
				$merged[ (string) $tool ] = $decision;
			}
		}

		foreach ( $submitted as $tool => $decision ) {
			$tool     = sanitize_key( (string) $tool );
			$decision = sanitize_key( is_string( $decision ) ? $decision : '' );

			if ( ! isset( $abilities[ $tool ] ) || ! in_array( $decision, self::choices( $tool ), true ) ) {
				continue;
			}

			if ( self::default_for( $tool ) === $decision ) {
				unset( $merged[ $tool ] );
				continue;
			}

			$merged[ $tool ] = $decision;
		}

		return $merged;
	}

	/**
	 * Keep a decision inside what the tool permits.
	 *
	 * An unrecognised value becomes Deny. A choice the tool does not offer
	 * becomes Ask where the tool offers it and Deny where it does not, so the
	 * result is never wider than what was stored.
	 *
	 * @param string $tool     Bare tool name.
	 * @param string $decision Raw decision.
	 * @return string
	 */
	private static function clamp( $tool, $decision ) {
		if ( ! in_array( $decision, array( self::ALLOW, self::ASK, self::DENY ), true ) ) {
			return self::DENY;
		}

		$choices = self::choices( $tool );

		if ( ! in_array( $decision, $choices, true ) ) {
			return in_array( self::ASK, $choices, true ) ? self::ASK : self::DENY;
		}

		return $decision;
	}

	/**
	 * Whether somebody has set this tool explicitly on this connection.
	 *
	 * @param Connection $connection Connection.
	 * @param string     $tool       Bare tool name.
	 * @return bool
	 */
	private static function has_explicit_setting( Connection $connection, $tool ) {
		$set = $connection->policy_for( $tool );

		return in_array( $set, array( self::ALLOW, self::ASK, self::DENY ), true )
			&& $connection->has_policy_for( $tool );
	}
}
