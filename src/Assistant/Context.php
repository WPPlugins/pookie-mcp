<?php
/**
 * What leaves this site.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

defined( 'ABSPATH' ) || exit;

/**
 * Context minimisation, which is a privacy rule and a cost rule at once.
 *
 * Every word sent goes to somebody else's computer, so sending less is the only
 * honest default. The same words are also paid for on **every turn after the
 * one that added them**, so a conversation that sends all of itself forever
 * gets more expensive the longer somebody uses it. Both arguments point the
 * same way, which is unusual and worth taking.
 *
 * Three rules, each with a test:
 *
 * - **Never the whole conversation.** The recent part, which is the part the
 *   answer depends on
 * - **Never a whole tool result.** A post list on a real site can be longer
 *   than everything else put together, and it is trimmed with a note saying so,
 *   because a model handed a silently truncated list answers confidently about
 *   the half it was given
 * - **Never a whole screen.** "Include this screen" sends what somebody is
 *   looking at, not what is on it
 *
 * The privacy line under the composer describes exactly this. These rules are
 * what make that line true rather than a claim.
 */
class Context {

	/**
	 * How many messages of a conversation travel with a turn.
	 *
	 * @var int
	 */
	const MAX_MESSAGES = 20;

	/**
	 * How much of one tool result travels with a turn.
	 *
	 * @var int
	 */
	const MAX_RESULT_CHARS = 4000;

	/**
	 * Keys that never leave, whatever a tool puts in its result.
	 *
	 * @var array<int, string>
	 */
	const NEVER_SEND = array( 'token', 'key', 'secret', 'password', 'pass', 'nonce', 'hash', 'authorization' );

	/**
	 * The part of a conversation that travels.
	 *
	 * @param array<int, array<string, mixed>> $messages Stored rows, oldest first.
	 * @return array<int, array<string, mixed>>
	 */
	public static function history( array $messages ) {
		$recent = array_slice( $messages, -self::MAX_MESSAGES );
		$out    = array();

		foreach ( $recent as $message ) {
			$role    = isset( $message['role'] ) ? (string) $message['role'] : 'user';
			$content = isset( $message['content'] ) ? (string) $message['content'] : '';

			if ( 'tool' === $role ) {
				$content = self::trim_result( self::redact( $content ) );
			}

			$out[] = array(
				'role'    => $role,
				'content' => $content,
			);
		}

		return $out;
	}

	/**
	 * Shorten one tool result, and say that it was shortened.
	 *
	 * @param string $result Encoded tool result.
	 * @return string
	 */
	public static function trim_result( $result ) {
		$result = (string) $result;

		if ( strlen( $result ) <= self::MAX_RESULT_CHARS ) {
			return $result;
		}

		return substr( $result, 0, self::MAX_RESULT_CHARS )
			. ' ... [shortened. Ask for a smaller set if you need the rest.]';
	}

	/**
	 * Remove anything that looks like a credential.
	 *
	 * A tool should never put one in a result, and this is the belt to that
	 * braces: the claim under the composer is that credentials never leave, and
	 * a claim nothing enforces is a hope.
	 *
	 * @param string $encoded Encoded tool result.
	 * @return string
	 */
	public static function redact( $encoded ) {
		$decoded = json_decode( (string) $encoded, true );

		if ( ! is_array( $decoded ) ) {
			return (string) $encoded;
		}

		$clean = self::strip( $decoded );

		return (string) wp_json_encode( $clean );
	}

	/**
	 * Walk a decoded result and drop anything named like a secret.
	 *
	 * @param array<mixed> $data Decoded result.
	 * @return array<mixed>
	 */
	private static function strip( array $data ) {
		$out = array();

		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && self::looks_secret( $key ) ) {
				continue;
			}

			$out[ $key ] = is_array( $value ) ? self::strip( $value ) : $value;
		}

		return $out;
	}

	/**
	 * Whether a key name reads like a credential.
	 *
	 * @param string $key Key name.
	 * @return bool
	 */
	private static function looks_secret( $key ) {
		$key = strtolower( $key );

		foreach ( self::NEVER_SEND as $word ) {
			if ( false !== strpos( $key, $word ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * One line naming the screen somebody is looking at.
	 *
	 * The screen, never its contents. A whole admin page would carry other
	 * people's drafts, other plugins' data and a great deal of markup nobody
	 * asked to share, and none of it is what "include this screen" means to the
	 * person ticking the box.
	 *
	 * @param array<string, mixed> $request Query parameters from the screen.
	 * @return string Empty when there is nothing worth saying.
	 */
	public static function screen( array $request ) {
		$page = isset( $request['page'] ) ? (string) $request['page'] : '';
		$post = isset( $request['post'] ) ? (int) $request['post'] : 0;

		if ( $post > 0 ) {
			$object = get_post( $post );

			if ( $object ) {
				return sprintf(
					/* translators: 1: post type label, 2: post title, 3: post id */
					__( 'The person is editing the %1$s "%2$s" (id %3$d).', 'pookie-mcp' ),
					get_post_type( $object ),
					wp_strip_all_tags( get_the_title( $object ) ),
					$post
				);
			}
		}

		if ( '' !== $page ) {
			return sprintf(
				/* translators: %s: admin screen name */
				__( 'The person is on the %s screen.', 'pookie-mcp' ),
				sanitize_text_field( $page )
			);
		}

		return '';
	}
}
