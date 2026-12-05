<?php
/**
 * The four-step setup flow.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * Check, Agent, Connect, Done.
 *
 * Check the site, create the agent account the assistant will act as, create
 * a connection for one app, and see it work. **The check runs the moment you
 * arrive**, so there is no Welcome screen holding a Start button.
 *
 * **Going back never loses a choice already made.** A flow that forgets what
 * you picked when you step back to re-read something teaches people not to step
 * back, and a person who will not step back guesses instead.
 *
 * State is per person, not per site, because two administrators setting up at
 * the same time must not overwrite each other.
 */
class Wizard {

	/**
	 * Is anything in the way.
	 *
	 * @var string
	 */
	const CHECK = 'check';

	/**
	 * Create the agent account.
	 *
	 * @var string
	 */
	const AGENT = 'agent';

	/**
	 * Create a connection and show its password once.
	 *
	 * @var string
	 */
	const CONNECT = 'connect';

	/**
	 * Try asking it something.
	 *
	 * @var string
	 */
	const DONE = 'done';

	/**
	 * Option recording that setup has been finished at least once.
	 *
	 * @var string
	 */
	const COMPLETED_OPTION = 'pkmcp_setup_completed';

	/**
	 * Prefix for the per-user state transient.
	 *
	 * @var string
	 */
	const STATE_PREFIX = 'pkmcp_setup_';

	/**
	 * The steps, in order, with the name each one shows in the header.
	 *
	 * @return array<string, string>
	 */
	public static function steps() {
		return array(
			self::CHECK   => __( 'Check', 'pookie-mcp' ),
			self::AGENT   => __( 'Agent account', 'pookie-mcp' ),
			self::CONNECT => __( 'Connect', 'pookie-mcp' ),
			self::DONE    => __( 'Done', 'pookie-mcp' ),
		);
	}

	/**
	 * Resolve a requested step, falling back to the first.
	 *
	 * @param string $requested Step slug from the request.
	 * @return string
	 */
	public function step( $requested = '' ) {
		$steps = self::steps();

		return isset( $steps[ $requested ] ) ? $requested : self::CHECK;
	}

	/**
	 * Which of the four this is, counting from one.
	 *
	 * @param string $step Step slug.
	 * @return int
	 */
	public function position( $step ) {
		$order = array_keys( self::steps() );
		$index = array_search( $step, $order, true );

		return false === $index ? 1 : (int) $index + 1;
	}

	/**
	 * The step after this one, or an empty string at the end.
	 *
	 * @param string $step Step slug.
	 * @return string
	 */
	public function next( $step ) {
		$order = array_keys( self::steps() );
		$index = array_search( $step, $order, true );

		return ( false !== $index && isset( $order[ $index + 1 ] ) ) ? $order[ $index + 1 ] : '';
	}

	/**
	 * The step before this one, or an empty string at the start.
	 *
	 * @param string $step Step slug.
	 * @return string
	 */
	public function previous( $step ) {
		$order = array_keys( self::steps() );
		$index = array_search( $step, $order, true );

		return ( false !== $index && $index > 0 ) ? $order[ $index - 1 ] : '';
	}

	/**
	 * What has been chosen so far.
	 *
	 * @return array<string, mixed>
	 */
	public function state() {
		$stored = get_transient( $this->key() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Merge choices into the stored state.
	 *
	 * Merge rather than replace, so a step that only knows about one field
	 * cannot erase what an earlier step decided.
	 *
	 * @param array<string, mixed> $values Values to keep.
	 * @return void
	 */
	public function remember( array $values ) {
		set_transient( $this->key(), array_merge( $this->state(), $values ), DAY_IN_SECONDS );
	}

	/**
	 * Drop the state.
	 *
	 * @return void
	 */
	public function forget() {
		delete_transient( $this->key() );
	}

	/**
	 * Whether anybody has ever finished setup on this site.
	 *
	 * The menu sends a first-time visitor into setup and everybody else to the
	 * connections screen, so this is the answer that decides which.
	 *
	 * @return bool
	 */
	public static function has_been_completed() {
		return '1' === get_option( self::COMPLETED_OPTION, '0' );
	}

	/**
	 * Record that setup has been finished.
	 *
	 * @return void
	 */
	public static function mark_completed() {
		update_option( self::COMPLETED_OPTION, '1', false );
	}

	/**
	 * Transient key for the current person.
	 *
	 * @return string
	 */
	private function key() {
		return self::STATE_PREFIX . get_current_user_id();
	}
}
