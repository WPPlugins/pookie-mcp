<?php
/**
 * Tool: wp_check_proposal.
 *
 * @package PookieMCP
 */

namespace Sovlix\PookieMCP\Abilities\Read;

use Sovlix\PookieMCP\Abilities\AbstractAbility;
use Sovlix\PookieMCP\Approval\Approvals;
use Sovlix\PookieMCP\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Asks whether a person has applied or rejected a proposal yet.
 *
 * **A connection can only see its own proposals.** An id belonging to another
 * connection returns exactly the same error as an id that does not exist, so
 * polling cannot be used to discover which ids are real or what anybody else
 * proposed.
 */
class CheckProposal extends AbstractAbility {

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_check_proposal';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Check a proposal', 'pookie-mcp' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return 'Reports whether a person has applied or rejected a proposal you made, using the proposal_id from wp_propose_update. Returns pending, approved, denied, stale, failed or expired. Do not poll in a tight loop; a person has to read it first.';
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function capability() {
		return 'edit_posts';
	}

	/**
	 * Only useful to a connection that can propose, so it sits with the
	 * content tools.
	 *
	 * @return string
	 */
	public function group() {
		return 'content';
	}

	/**
	 * Input shape.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'proposal_id' => self::id( 'The proposal_id returned by wp_propose_update.' ),
			),
			'required'             => array( 'proposal_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Output shape.
	 *
	 * @return array<string, mixed>
	 */
	public function output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'proposal_id' => array( 'type' => 'integer' ),
				'status'      => array( 'type' => 'string' ),
				'settled'     => array( 'type' => 'boolean' ),
				'summary'     => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Look it up.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function run( $input ) {
		$id        = is_array( $input ) && isset( $input['proposal_id'] ) ? (int) $input['proposal_id'] : 0;
		$approvals = new Approvals();
		$row       = null;

		if ( $id > 0 ) {
			$approvals->recover_stuck();
			$row = $approvals->find( $id );
		}
		$connection = Plugin::instance()->gatekeeper()->connection();

		// One error for both cases on purpose. Distinguishing "does not exist"
		// from "not yours" would turn this into a way to enumerate ids.
		$mine = null !== $row
			&& null !== $connection
			&& $connection->id() > 0
			&& (int) $row['connection_id'] === $connection->id();

		if ( ! $mine ) {
			return new WP_Error(
				'pkmcp_no_such_approval',
				__( 'There is no proposal with that id for this connection.', 'pookie-mcp' )
			);
		}

		$status = (string) $row['status'];

		if ( 'pending' === $status && strtotime( (string) $row['expires_at'] . ' UTC' ) < time() ) {
			$status = 'expired';
		}

		return array(
			'proposal_id' => $id,
			'status'      => $status,
			'settled'     => ! in_array( $status, array( 'pending', 'applying' ), true ),
			'summary'     => (string) $row['summary'],
		);
	}
}
