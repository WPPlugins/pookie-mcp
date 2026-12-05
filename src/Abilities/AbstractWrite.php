<?php
/**
 * Shared shape for every write ability.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities;

use Sovlix\PookieMCP\Journal\Journal;
use Sovlix\PookieMCP\Journal\Strategies;
use Sovlix\PookieMCP\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * A write tool that journals what it did.
 *
 * Journalling is inherited rather than repeated in each tool, because a write
 * that forgets to journal is a write that cannot be undone, and that is exactly
 * the failure the product exists to prevent. A subclass implements `apply()`
 * and never touches the journal itself.
 */
abstract class AbstractWrite extends AbstractAbility {

	/**
	 * Journal.
	 *
	 * @var Journal|null
	 */
	private $journal = null;

	/**
	 * Perform the change and describe what it touched.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|\WP_Error Must carry object_type and object_id on success.
	 */
	abstract protected function apply( $input );

	/**
	 * The object type this tool writes, for example 'post'.
	 *
	 * @return string
	 */
	abstract public function object_type();

	/**
	 * Capture the object as it stands before the change.
	 *
	 * Null is a meaningful answer: it means the object did not exist, which is
	 * what the restore path reads as "it should not exist afterwards". Tools
	 * that create something leave this as null.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|null
	 */
	protected function before_state( $input ) {
		unset( $input );

		return null;
	}

	/**
	 * Writes belong to the content profile.
	 *
	 * @return string
	 */
	public function group() {
		return 'content';
	}

	/**
	 * Writes change things, which is what gate 2 checks.
	 *
	 * @return bool
	 */
	public function is_write() {
		return true;
	}

	/**
	 * A write is not safe to repeat blindly.
	 *
	 * @return bool
	 */
	public function is_idempotent() {
		return false;
	}

	/**
	 * Whether calling this twice would make a second thing.
	 *
	 * Only tools that answer true consult the retry cache. An edit to the value
	 * a post already holds refuses on its own, and that refusal is both the
	 * idempotency and a useful answer. Creating a draft would cheerfully make a
	 * second copy, so it opts in.
	 *
	 * @return bool
	 */
	protected function repeat_creates_duplicate() {
		return false;
	}

	/**
	 * Run the change, then journal it.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function run( $input ) {
		return $this->run_journaled(
			is_array( $input ) ? $input : array(),
			$this->connection_id(),
			$this->surface()
		);
	}

	/**
	 * Run the change and journal it under an explicit attribution.
	 *
	 * Split out so a proposal applied by a person in wp-admin is journalled
	 * against the connection that proposed it and the person who applied it,
	 * without pretending a connection is bound when none is.
	 *
	 * @param array<string, mixed> $input         Validated input.
	 * @param int|null             $connection_id Connection the change is attributed to.
	 * @param string               $surface       mcp, assistant or proposal.
	 * @return array<string, mixed>|\WP_Error
	 */
	protected function run_journaled( array $input, $connection_id, $surface ) {
		$journal     = $this->journal();
		$fingerprint = $journal->fingerprint( $connection_id, $this->slug(), $input );

		// A retry, a double click or a client that resent the request. Inside
		// the window the first result is handed back rather than the write
		// running a second time. Outside it, an identical call is intent, not
		// an accident, and runs normally.
		$recent = $this->repeat_creates_duplicate() ? $journal->recent_for_fingerprint( $fingerprint ) : null;

		if ( null !== $recent && null !== $recent['result'] ) {
			$stored = json_decode( (string) $recent['result'], true );

			if ( is_array( $stored ) ) {
				$stored['change_id']  = (int) $recent['id'];
				$stored['reversible'] = ! empty( $recent['reversible'] );
				$stored['repeated']   = true;

				return $stored;
			}
		}

		$before = $this->before_state( $input );
		$result = $this->apply( $input );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$object_id  = isset( $result['id'] ) ? $result['id'] : null;
		$reversible = null !== Strategies::for_tool( $this->slug() );

		$change_id = $journal->record(
			array(
				'connection_id' => $connection_id,
				'surface'       => (string) $surface,
				'tool'          => $this->slug(),
				'object_type'   => $this->object_type(),
				'object_id'     => $object_id,
				'before_state'  => $journal->pack( $before ),
				'after_hash'    => $journal->hash_object( $this->object_type(), $object_id ),
				'reversible'    => $reversible ? 1 : 0,
				'fingerprint'   => $fingerprint,
				'result'        => (string) wp_json_encode( $result ),
			)
		);

		$result['change_id']  = $change_id;
		$result['reversible'] = $reversible;
		$result['repeated']   = false;

		return $result;
	}

	/**
	 * Journal, created on first use.
	 *
	 * @return Journal
	 */
	protected function journal() {
		if ( null === $this->journal ) {
			$this->journal = new Journal();
		}

		return $this->journal;
	}

	/**
	 * Which surface asked for this change.
	 *
	 * One action layer serves both MCP and the assistant, so the row has to say
	 * which one it was or the history cannot answer "who did this".
	 *
	 * @return string
	 */
	protected function surface() {
		$connection = Plugin::instance()->gatekeeper()->connection();

		return null === $connection ? 'assistant' : $connection->surface();
	}

	/**
	 * Connection behind the current request, if any.
	 *
	 * @return int|null
	 */
	protected function connection_id() {
		$connection = Plugin::instance()->gatekeeper()->connection();

		return null === $connection ? null : $connection->id();
	}
}
