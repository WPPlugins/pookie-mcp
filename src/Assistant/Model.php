<?php
/**
 * The seam between us and whatever is answering.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

defined( 'ABSPATH' ) || exit;

/**
 * One round trip to a model.
 *
 * This interface exists so the conversation loop can be tested without a
 * provider, an API key or a network. Everything worth getting right about a
 * turn is ours: which tools are offered, how a call is executed, what happens
 * when policy says ask, what is stored, and what the person is shown. None of
 * that should be untestable because a model is involved.
 *
 * The real implementation is a thin adapter over `wp_ai_client_prompt()`, and
 * thin is the point: the less of this that cannot be tested, the better.
 */
interface Model {

	/**
	 * Ask the model, offering it a set of tools.
	 *
	 * @param array<int, array<string, mixed>> $messages Conversation so far, oldest first.
	 * @param array<string, \WP_Ability>       $tools    Abilities the model may call, keyed by ability name.
	 * @return array{text:string,calls:array<int, array<string, mixed>>}|\WP_Error
	 */
	public function respond( array $messages, array $tools );
}
