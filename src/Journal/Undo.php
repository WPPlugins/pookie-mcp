<?php
/**
 * Taking a change back, from wp-admin.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Journal;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reverses journalled changes for a person signed in to wp-admin.
 *
 * This is not a tool and no assistant can reach it. It runs as the person who
 * pressed Undo, and checks that person's own capability on the object first:
 * `delete_post` to remove a draft, `edit_post` to restore a changed one.
 */
class Undo {

	/**
	 * Journal.
	 *
	 * @var Journal
	 */
	private $journal;

	/**
	 * Build.
	 *
	 * @param Journal|null $journal Journal, or null for a new one.
	 */
	public function __construct( $journal = null ) {
		$this->journal = $journal instanceof Journal ? $journal : new Journal();
	}

	/**
	 * Reverse one change.
	 *
	 * @param int $change_id Journal row id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function undo( $change_id ) {
		$id    = (int) $change_id;
		$entry = $this->journal->find( $id );

		if ( null === $entry ) {
			return new WP_Error( 'pkmcp_no_such_change', __( 'There is no change with that id.', 'pookie-mcp' ) );
		}

		if ( 'undone' === $entry['status'] ) {
			return new WP_Error( 'pkmcp_already_undone', __( 'That change was already undone.', 'pookie-mcp' ) );
		}

		$strategy = Strategies::for_tool( (string) $entry['tool'] );

		if ( null === $strategy ) {
			$reason = Strategies::reason( (string) $entry['tool'] );

			return new WP_Error(
				'pkmcp_not_reversible',
				'' === $reason ? __( 'That change cannot be undone.', 'pookie-mcp' ) : $reason
			);
		}

		$allowed = $this->can_undo( $entry );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$conflict = $this->check_for_conflict( $entry );

		if ( is_wp_error( $conflict ) ) {
			return $conflict;
		}

		$reversed = call_user_func( $strategy, $entry, $this->journal );

		if ( is_wp_error( $reversed ) ) {
			return $reversed;
		}

		$this->journal->mark_undone( $id );

		// Outside any batch: an undo is not part of what the agent did
		// together, and grouping it there would offer to undo the undo.
		$undo_id = $this->journal->record(
			array(
				'batch_id'      => null,
				'connection_id' => null,
				'surface'       => 'admin',
				'tool'          => 'wp_undo_change',
				'object_type'   => $entry['object_type'],
				'object_id'     => $entry['object_id'],
				'reversible'    => 0,
				'undo_of'       => $id,
			)
		);

		return array(
			'undone'    => true,
			'tool'      => (string) $entry['tool'],
			'change_id' => $undo_id,
		);
	}

	/**
	 * Reverse every applied change in one batch, newest first.
	 *
	 * @param string $batch_id Batch id.
	 * @return array{undone:int,skipped:int}
	 */
	public function undo_batch( $batch_id ) {
		global $wpdb;

		$table = \Sovlix\PookieMCP\Installer::table( 'journal' );

		// Newest first. Reversing forwards would try to restore a field onto
		// something an earlier undo in the same batch already removed.
		$sql = $wpdb->prepare( 'SELECT id FROM %i WHERE batch_id = %s AND status = %s ORDER BY id DESC LIMIT 100', $table, (string) $batch_id, 'applied' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$rows = (array) $wpdb->get_col( $sql );

		$undone  = 0;
		$skipped = 0;

		foreach ( $rows as $change_id ) {
			if ( is_wp_error( $this->undo( (int) $change_id ) ) ) {
				++$skipped;
			} else {
				++$undone;
			}
		}

		return array(
			'undone'  => $undone,
			'skipped' => $skipped,
		);
	}

	/**
	 * Whether the person pressing Undo may make the reversing change.
	 *
	 * @param array<string, mixed> $entry Journal row.
	 * @return true|WP_Error
	 */
	private function can_undo( array $entry ) {
		$id   = (int) $entry['object_id'];
		$post = get_post( $id );

		if ( ! $post ) {
			// Nothing left to touch, and every strategy treats that as done.
			return true;
		}

		$cap = 'wp_create_draft' === $entry['tool'] ? 'delete_post' : 'edit_post';

		if ( ! current_user_can( $cap, $id ) ) {
			return new WP_Error(
				'pkmcp_cannot_undo',
				__( 'Your account cannot change that post, so it was left as it is.', 'pookie-mcp' )
			);
		}

		return true;
	}

	/**
	 * Refuse when the object no longer matches what the change left behind.
	 *
	 * An agent creates a draft, a person edits it, and somebody presses undo
	 * an hour later. Reversing blindly would delete the person's work rather
	 * than the agent's.
	 *
	 * @param array<string, mixed> $entry Journal row.
	 * @return true|WP_Error
	 */
	private function check_for_conflict( array $entry ) {
		if ( empty( $entry['after_hash'] ) ) {
			return true;
		}

		$now = $this->journal->hash_object( (string) $entry['object_type'], $entry['object_id'] );

		if ( null === $now ) {
			return true;
		}

		if ( ! hash_equals( (string) $entry['after_hash'], $now ) ) {
			return new WP_Error(
				'pkmcp_undo_conflict',
				__( 'This was edited after the change, so undoing it would remove newer work.', 'pookie-mcp' ),
				array( 'object_id' => $entry['object_id'] )
			);
		}

		return true;
	}
}
