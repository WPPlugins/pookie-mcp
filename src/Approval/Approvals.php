<?php
/**
 * Proposals a person applies or rejects.
 *
 * @package PookieMCP
 */

namespace Sovlix\PookieMCP\Approval;

use Sovlix\PookieMCP\Abilities\Write\ProposeUpdate;
use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Installer;
use Sovlix\PookieMCP\Journal\Journal;
use Sovlix\PookieMCP\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Holds proposals until a person answers them.
 *
 * The design is shaped by two attacks.
 *
 * The first: an agent proposes something small, a person reads the summary
 * and applies it, and something else runs instead. Three rules stop it:
 *
 * 1. **The arguments are stored, never re-sent.** Applying runs what was
 *    proposed, and nothing supplied at apply time can change it.
 * 2. **The arguments are hashed at proposal time and verified before
 *    applying**, so tampering with the stored row is detected.
 * 3. **A proposal is settled exactly once.**
 *
 * The second: a low-privilege agent proposes a change it could never make, and
 * borrows the administrator's capabilities by having them approve it. So a
 * proposal is only recorded after the requester's own capability check, and it
 * is applied **as the person who applies it**, only after `edit_post` is
 * checked for that person on that exact post, and only if the post has not
 * changed since the proposal was made.
 */
class Approvals {

	/**
	 * How long a proposal waits before it stops being answerable.
	 *
	 * Three days. A content change can sit until the next working session;
	 * the drift check, not the clock, is what stops a stale one being applied.
	 *
	 * @var int
	 */
	const TTL_SECONDS = 259200;

	/**
	 * Capability required to open the Proposals screen at all.
	 *
	 * Applying also needs `edit_post` on the target, checked per proposal.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * The only tool that produces proposals.
	 *
	 * @var string
	 */
	const TOOL = 'wp_propose_update';

	/**
	 * Most proposals one connection may have waiting at once.
	 *
	 * Each one is a decision a person has to make. An assistant stuck in a
	 * loop would otherwise bury the screen faster than anybody could read it.
	 *
	 * @var int
	 */
	const MAX_PENDING = 50;

	/**
	 * How long an apply may take before it is treated as having died.
	 *
	 * @var int
	 */
	const STUCK_SECONDS = 600;

	/**
	 * Record a proposal without changing anything.
	 *
	 * @param array<string, mixed> $proposal Connection, tool and validated arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public function propose( array $proposal ) {
		global $wpdb;

		$connection = isset( $proposal['connection'] ) ? $proposal['connection'] : null;
		$tool       = isset( $proposal['tool'] ) ? (string) $proposal['tool'] : '';
		$arguments  = isset( $proposal['arguments'] ) && is_array( $proposal['arguments'] ) ? $proposal['arguments'] : array();

		if ( self::TOOL !== $tool ) {
			return new WP_Error(
				'pkmcp_no_tool',
				__( 'Only a change to a post or page can be proposed.', 'pookie-mcp' )
			);
		}

		if ( ! ( $connection instanceof Connection ) ) {
			return new WP_Error(
				'pkmcp_no_connection',
				__( 'A proposal has to come from a connection.', 'pookie-mcp' )
			);
		}

		$waiting = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE connection_id = %d AND status = %s AND expires_at >= %s',
			Installer::table( 'approvals' ),
			$connection->id(),
			'pending',
			gmdate( 'Y-m-d H:i:s' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		if ( (int) $wpdb->get_var( $waiting ) >= self::MAX_PENDING ) {
			return new WP_Error(
				'pkmcp_queue_full',
				__( 'Too many proposals are already waiting for a person. Wait until some are applied or rejected, then try again.', 'pookie-mcp' ),
				array(
					'status'      => 429,
					'deny_reason' => 'rate_limited',
				)
			);
		}

		$encoded = (string) wp_json_encode( $arguments, JSON_UNESCAPED_UNICODE );

		// Written here rather than left to the column default, because the
		// database clock is often not UTC and every reader treats this as UTC.
		$row = array(
			'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			'expires_at'     => gmdate( 'Y-m-d H:i:s', time() + self::TTL_SECONDS ),
			'connection_id'  => $connection->id(),
			'user_id'        => $connection->user_id(),
			'client_name'    => $connection->client_name(),
			'surface'        => isset( $proposal['surface'] ) ? (string) $proposal['surface'] : $connection->surface(),
			'tool'           => $tool,
			'summary'        => $this->summarise( $arguments ),
			'arguments'      => $encoded,
			'arguments_hash' => $this->hash( $encoded ),
			'status'         => 'pending',
		);

		$row = array_merge( $row, $this->subject( $arguments ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert( Installer::table( 'approvals' ), $row );

		$id = (int) $wpdb->insert_id;

		if ( $id <= 0 ) {
			return new WP_Error(
				'pkmcp_insert_failed',
				__( 'The proposal could not be saved.', 'pookie-mcp' )
			);
		}

		return array(
			'approval_id' => $id,
			'summary'     => $row['summary'],
			'expires_at'  => $row['expires_at'],
			'review_url'  => self::review_url( $id ),
		);
	}

	/**
	 * Apply a proposal, as the person signed in to wp-admin.
	 *
	 * @param int $id Proposal id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function apply( $id ) {
		$row = $this->claim( $id, true );

		if ( is_wp_error( $row ) ) {
			return $row;
		}

		if ( self::TOOL !== (string) $row['tool'] ) {
			$this->settle( (int) $row['id'], 'failed', null );

			return new WP_Error(
				'pkmcp_unknown_tool',
				__( 'This proposal cannot be applied, because it was not made by the propose update tool.', 'pookie-mcp' )
			);
		}

		$arguments = json_decode( (string) $row['arguments'], true );
		$arguments = is_array( $arguments ) ? $arguments : array();
		$target    = isset( $arguments['id'] ) ? (int) $arguments['id'] : 0;

		// The person applying is checked on the exact post, not on a general
		// capability. Approving a proposal never lends anybody's access to the
		// account that made it.
		if ( $target <= 0 || ! current_user_can( 'edit_post', $target ) ) {
			return new WP_Error(
				'pkmcp_cannot_approve',
				__( 'Your account cannot edit that post or page, so the proposal was left as it is.', 'pookie-mcp' )
			);
		}

		// Two people, or one double click, can both read the proposal as
		// pending. Only the request that moves it out of pending goes on.
		if ( ! $this->take( (int) $row['id'] ) ) {
			return new WP_Error(
				'pkmcp_approval_settled',
				__( 'That proposal has already been answered.', 'pookie-mcp' )
			);
		}

		$tool   = new ProposeUpdate();
		$result = $tool->apply_proposal(
			$arguments,
			null === $row['connection_id'] ? null : (int) $row['connection_id']
		);

		if ( is_wp_error( $result ) ) {
			$this->settle( (int) $row['id'], 'failed', null, 'applying' );

			return $result;
		}

		$change_id = isset( $result['change_id'] ) ? (int) $result['change_id'] : null;

		$this->settle( (int) $row['id'], 'approved', $change_id, 'applying' );

		return array(
			'approval_id' => (int) $row['id'],
			'result'      => $result,
		);
	}

	/**
	 * Record that a person said no.
	 *
	 * @param int $id Proposal id.
	 * @return true|WP_Error
	 */
	public function deny( $id ) {
		$row = $this->claim( $id, false );

		if ( is_wp_error( $row ) ) {
			return $row;
		}

		if ( ! $this->settle( (int) $row['id'], 'denied', null ) ) {
			return new WP_Error(
				'pkmcp_approval_settled',
				__( 'That proposal has already been answered.', 'pookie-mcp' )
			);
		}

		return true;
	}

	/**
	 * Fetch one proposal.
	 *
	 * @param int $id Proposal id.
	 * @return array<string, mixed>|null
	 */
	public function find( $id ) {
		global $wpdb;

		$table = Installer::table( 'approvals' );

		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return null === $row ? null : $row;
	}

	/**
	 * Proposals still waiting for an answer and not yet expired.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function pending() {
		global $wpdb;

		$this->recover_stuck();

		$table = Installer::table( 'approvals' );

		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE status = %s AND expires_at >= %s ORDER BY id DESC LIMIT 100',
			$table,
			'pending',
			gmdate( 'Y-m-d H:i:s' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		return (array) $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * Close proposals whose apply never finished.
	 *
	 * A request that dies between taking a proposal and recording the result
	 * leaves it in applying, where nobody can answer it and an assistant
	 * checking on it would wait forever. After STUCK_SECONDS it is failed, and
	 * the assistant can propose it again.
	 *
	 * @return void
	 */
	public function recover_stuck() {
		global $wpdb;

		$sql = $wpdb->prepare(
			'UPDATE %i SET status = %s WHERE status = %s AND decided_at < %s',
			Installer::table( 'approvals' ),
			'failed',
			'applying',
			gmdate( 'Y-m-d H:i:s', time() - self::STUCK_SECONDS )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $sql );
	}

	/**
	 * How many proposals are waiting, for the menu badge.
	 *
	 * Counted in the database, because the badge is drawn on every wp-admin
	 * page and the rows carry whole post bodies.
	 *
	 * @return int
	 */
	public function pending_count() {
		global $wpdb;

		$sql = $wpdb->prepare(
			'SELECT COUNT(*) FROM %i WHERE status = %s AND expires_at >= %s',
			Installer::table( 'approvals' ),
			'pending',
			gmdate( 'Y-m-d H:i:s' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Delete proposals that were answered or expired more than $days ago.
	 *
	 * @param int $days Days to keep.
	 * @return void
	 */
	public function prune( $days ) {
		global $wpdb;

		$this->recover_stuck();

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );

		$sql = $wpdb->prepare(
			'DELETE FROM %i WHERE created_at < %s AND ( status NOT IN (%s, %s) OR expires_at < %s )',
			Installer::table( 'approvals' ),
			$cutoff,
			'pending',
			'applying',
			$cutoff
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $sql );
	}

	/**
	 * Record what the post looked like when the proposal was made.
	 *
	 * A person reads a proposal, and somebody else edits the post before they
	 * click. Applying it then would overwrite work the person never saw. This
	 * is the state they were reasoning about, and `claim()` compares against it.
	 *
	 * @param array<string, mixed> $arguments Proposed arguments.
	 * @return array<string, string|null>
	 */
	private function subject( array $arguments ) {
		$type = $this->object_type_for( self::TOOL );

		if ( '' === $type || empty( $arguments['id'] ) ) {
			return array(
				'subject_type' => null,
				'subject_id'   => null,
				'subject_hash' => null,
			);
		}

		$id = (string) (int) $arguments['id'];

		return array(
			'subject_type' => $type,
			'subject_id'   => $id,
			'subject_hash' => ( new Journal() )->hash_object( $type, $id ),
		);
	}

	/**
	 * What kind of object a tool writes, read from the ability itself.
	 *
	 * @param string $tool Tool name.
	 * @return string
	 */
	private function object_type_for( $tool ) {
		$ability = Plugin::instance()->abilities()->get( $tool );

		if ( null === $ability || ! method_exists( $ability, 'object_type' ) ) {
			return '';
		}

		return (string) $ability->object_type();
	}

	/**
	 * Check a proposal is answerable, and by this person.
	 *
	 * @param int  $id          Proposal id.
	 * @param bool $check_drift Whether to refuse when the post changed since.
	 * @return array<string, mixed>|WP_Error
	 */
	private function claim( $id, $check_drift ) {
		$row = $this->find( $id );

		if ( null === $row ) {
			return new WP_Error(
				'pkmcp_no_such_approval',
				__( 'There is no proposal with that id.', 'pookie-mcp' )
			);
		}

		if ( ! is_user_logged_in() || ! current_user_can( self::CAPABILITY ) ) {
			return new WP_Error(
				'pkmcp_cannot_approve',
				__( 'Your account cannot answer proposals.', 'pookie-mcp' )
			);
		}

		if ( 'pending' !== $row['status'] ) {
			return new WP_Error(
				'pkmcp_approval_settled',
				__( 'That proposal has already been answered.', 'pookie-mcp' )
			);
		}

		if ( strtotime( (string) $row['expires_at'] . ' UTC' ) < time() ) {
			$this->settle( (int) $row['id'], 'expired', null );

			return new WP_Error(
				'pkmcp_approval_expired',
				__( 'That proposal waited too long and has expired.', 'pookie-mcp' )
			);
		}

		if ( ! hash_equals( (string) $row['arguments_hash'], $this->hash( (string) $row['arguments'] ) ) ) {
			$this->settle( (int) $row['id'], 'failed', null );

			return new WP_Error(
				'pkmcp_approval_tampered',
				__( 'This proposal changed after it was made, so it was not applied.', 'pookie-mcp' )
			);
		}

		if ( $check_drift && ! empty( $row['subject_hash'] ) ) {
			$now = ( new Journal() )->hash_object( (string) $row['subject_type'], (string) $row['subject_id'] );

			// A post deleted since the proposal is drift too: there is nothing
			// left that matches what the person read.
			if ( null === $now || ! hash_equals( (string) $row['subject_hash'], $now ) ) {
				$this->settle( (int) $row['id'], 'stale', null );

				return new WP_Error(
					'pkmcp_subject_moved',
					__( 'The post changed after this proposal was made, so it was not applied. Ask the assistant to propose it again.', 'pookie-mcp' )
				);
			}
		}

		return $row;
	}

	/**
	 * Move a pending proposal to applying, if nobody else has.
	 *
	 * One conditional UPDATE, so the database decides which of two requests
	 * wins rather than a read followed by a write.
	 *
	 * @param int $id Proposal id.
	 * @return bool Whether this request took it.
	 */
	private function take( $id ) {
		global $wpdb;

		$sql = $wpdb->prepare(
			'UPDATE %i SET status = %s, decided_at = %s WHERE id = %d AND status = %s',
			Installer::table( 'approvals' ),
			'applying',
			gmdate( 'Y-m-d H:i:s' ),
			(int) $id,
			'pending'
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		return 1 === (int) $wpdb->query( $sql );
	}

	/**
	 * Close a proposal that is still open.
	 *
	 * A proposal somebody else has already answered is left as it is.
	 *
	 * Only a row still in the state this caller saw is closed: pending for
	 * every answer given before the write, applying for the two that follow
	 * it. A reject that read the row before an apply took it therefore cannot
	 * overwrite the record of a change that did happen.
	 *
	 * @param int      $id        Proposal id.
	 * @param string   $status    New status.
	 * @param int|null $change_id Journal row the change produced, if any.
	 * @param string   $from      The state the row must still be in.
	 * @return bool Whether this call closed it.
	 */
	private function settle( $id, $status, $change_id, $from = 'pending' ) {
		global $wpdb;

		$table = Installer::table( 'approvals' );

		$sql = $wpdb->prepare(
			'UPDATE %i SET status = %s, decided_at = %s, decided_by = %d WHERE id = %d AND status = %s',
			$table,
			$status,
			gmdate( 'Y-m-d H:i:s' ),
			get_current_user_id(),
			(int) $id,
			(string) $from
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		if ( 1 !== (int) $wpdb->query( $sql ) ) {
			return false;
		}

		if ( null !== $change_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
			$wpdb->update( $table, array( 'change_id' => (int) $change_id ), array( 'id' => (int) $id ) );
		}

		return true;
	}

	/**
	 * Hash the stored arguments.
	 *
	 * Keyed with the site's auth salt so a hash cannot be recomputed by
	 * somebody who can write to the table but cannot read the salt.
	 *
	 * @param string $encoded JSON arguments.
	 * @return string
	 */
	private function hash( $encoded ) {
		return hash_hmac( 'sha256', $encoded, wp_salt( 'auth' ) );
	}

	/**
	 * A sentence a person can read without knowing what JSON is.
	 *
	 * @param array<string, mixed> $arguments Proposed arguments.
	 * @return string
	 */
	private function summarise( array $arguments ) {
		$id    = isset( $arguments['id'] ) ? (int) $arguments['id'] : 0;
		$title = $id > 0 ? (string) get_post_field( 'post_title', $id ) : '';

		if ( '' === $title ) {
			/* translators: %d: post id */
			$title = sprintf( __( 'item %d', 'pookie-mcp' ), $id );
		}

		/* translators: %s: the title of the post or page the change is for */
		return sprintf( __( 'Change to %s', 'pookie-mcp' ), wp_strip_all_tags( $title ) );
	}

	/**
	 * Where a person goes to answer a proposal.
	 *
	 * @param int $id Proposal id.
	 * @return string
	 */
	public static function review_url( $id ) {
		return add_query_arg(
			array(
				'page'     => 'pookie-mcp-proposals',
				'proposal' => (int) $id,
			),
			admin_url( 'admin.php' )
		);
	}
}
