<?php
/**
 * Undo strategies, one per write tool.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Journal;

use Sovlix\PookieMCP\Abilities\Write\ProposeUpdate;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a write tool to the action that reverses it.
 *
 * Every write tool appears in exactly one of two places: it has a strategy, or
 * it has a written reason it cannot have one. A test asserts that against the
 * tools the registry actually exposes.
 *
 * Undo is a human action in wp-admin. No tool an assistant can call reaches
 * this class.
 */
class Strategies {

	/**
	 * The compensating action for a tool, if it has one.
	 *
	 * @param string $tool Bare tool name.
	 * @return callable|null Callable taking ( array $entry, Journal $journal ), or null when not reversible.
	 */
	public static function for_tool( $tool ) {
		$map = array(
			'wp_create_draft'   => array( self::class, 'undo_create_post' ),
			'wp_propose_update' => array( ProposeUpdate::class, 'undo' ),
		);

		return isset( $map[ $tool ] ) ? $map[ $tool ] : null;
	}

	/**
	 * Why a tool has no compensating action.
	 *
	 * Written for the person reading the Activity screen, not for a developer.
	 *
	 * @param string $tool Bare tool name.
	 * @return string Empty string when the tool is reversible.
	 */
	public static function reason( $tool ) {
		if ( null !== self::for_tool( $tool ) ) {
			return '';
		}

		if ( 'wp_undo_change' === $tool ) {
			return __( 'An undo cannot itself be undone. Make the change again instead.', 'pookie-mcp' );
		}

		return __( 'This change cannot be undone here. Use the post revisions screen instead.', 'pookie-mcp' );
	}

	/**
	 * Reverse a created draft by removing it.
	 *
	 * Force delete rather than trash. The post did not exist before the write,
	 * so it must not exist after the undo.
	 *
	 * @param array<string, mixed> $entry Journal row.
	 * @return true|WP_Error
	 */
	public static function undo_create_post( array $entry ) {
		$id = (int) $entry['object_id'];

		if ( ! get_post( $id ) ) {
			// Already gone by some other route. The end state is the one that
			// was wanted, so this is a success rather than an error.
			return true;
		}

		$deleted = wp_delete_post( $id, true );

		if ( ! $deleted ) {
			return new WP_Error(
				'pkmcp_undo_failed',
				__( 'That draft could not be removed.', 'pookie-mcp' )
			);
		}

		return true;
	}
}
