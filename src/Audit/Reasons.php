<?php
/**
 * Why a call was refused, in the words of the person reading it.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * The audit log stores a code, and the History screen showed it.
 *
 * `approval_required` and `ability_callback_exception` are the right thing to
 * store: they are stable, greppable, and a support thread can quote one. They
 * are the wrong thing to show. Somebody reading their own site's history to
 * find out why an assistant was stopped should get a sentence, and the code
 * stays available underneath for the support thread.
 *
 * An unmapped code returns nothing rather than a guess, and the screen shows
 * the raw code in monospace instead. A wrong explanation of a refusal is worse
 * than an unexplained one.
 */
final class Reasons {

	/**
	 * Every code this plugin can write, and what it means.
	 *
	 * @return array<string, string>
	 */
	public static function all() {
		return array(
			// The four gates.
			'tool_not_allowed'           => __( 'This connection is not allowed to use that tool.', 'pookie-mcp' ),
			'read_only_connection'       => __( 'This connection can read but not change anything.', 'pookie-mcp' ),
			'policy_denied'              => __( 'The policy for that tool is set to refuse.', 'pookie-mcp' ),
			'approval_required'          => __( 'It was saved as a proposal for a person to review, so nothing changed yet.', 'pookie-mcp' ),
			'outside_profile'            => __( 'The access level of this connection does not include that tool.', 'pookie-mcp' ),
			'unknown_tool'               => __( 'There is no tool by that name on this site.', 'pookie-mcp' ),
			'no_connection'              => __( 'The request was not signed in.', 'pookie-mcp' ),
			'capability'                 => __( 'The account behind the connection is not allowed to do that to that item.', 'pookie-mcp' ),
			'invalid_input'              => __( 'The request did not match what the tool accepts.', 'pookie-mcp' ),
			'rate_limited'               => __( 'Too many proposals were already waiting for a person.', 'pookie-mcp' ),

			// Proposals.
			'pkmcp_approval_expired'     => __( 'The proposal expired before anybody answered it.', 'pookie-mcp' ),
			'pkmcp_approval_settled'     => __( 'That proposal had already been answered.', 'pookie-mcp' ),
			'pkmcp_approval_tampered'    => __( 'The stored proposal did not match what was proposed, so nothing was applied.', 'pookie-mcp' ),
			'pkmcp_no_such_approval'     => __( 'There was no such proposal to answer.', 'pookie-mcp' ),
			'pkmcp_cannot_approve'       => __( 'That account cannot edit the post the proposal is for.', 'pookie-mcp' ),
			'pkmcp_subject_moved'        => __( 'The post had changed since the proposal was made, so it was not applied.', 'pookie-mcp' ),

			// Undo.
			'undo_conflict'              => __( 'Something had changed since, so putting it back would have removed newer work.', 'pookie-mcp' ),

			// The tool itself.
			'pkmcp_unknown_tool'         => __( 'There is no tool by that name on this site.', 'pookie-mcp' ),
			'pkmcp_no_tool'              => __( 'There is no tool by that name on this site.', 'pookie-mcp' ),
			'ability_callback_exception' => __( 'The tool failed while it was running.', 'pookie-mcp' ),
			'pkmcp_denied'               => __( 'A permission check refused it.', 'pookie-mcp' ),
		);
	}

	/**
	 * One code, explained.
	 *
	 * @param string $code Stored deny reason.
	 * @return string A sentence, or an empty string when the code is unknown.
	 */
	public static function explain( $code ) {
		$code = (string) $code;
		$all  = self::all();

		if ( isset( $all[ $code ] ) ) {
			return $all[ $code ];
		}

		/*
		 * Rows written before the plugin was renamed carry the old prefix, and
		 * a site upgrading from an early build still has them. History that
		 * stops explaining itself at a rename is not history.
		 */
		if ( '' !== $code && preg_match( '/_(undo_conflict)$/', $code, $found ) ) {
			return $all[ $found[1] ];
		}

		return '';
	}
}
