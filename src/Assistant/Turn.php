<?php
/**
 * One exchange with the assistant.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

use Sovlix\PookieMCP\Abilities\AbstractAbility;
use Sovlix\PookieMCP\Journal\Diff;
use Sovlix\PookieMCP\Journal\Strategies;
use Sovlix\PookieMCP\Plugin;
use Sovlix\PookieMCP\Policy\Dispatcher;

defined( 'ABSPATH' ) || exit;

/**
 * The loop: ask, run what it asked for, ask again, answer.
 *
 * **The loop is ours on purpose.** WordPress ships
 * `WP_AI_Client_Ability_Function_Resolver`, which takes a model's function
 * calls and executes the matching abilities. Using it would be less code and it
 * would route every write straight past the approval flow. The four gates would
 * still fire, because they hang off core's own execute filter, but **a policy of
 * "ask" is not a gate refusal**: it is a decision made one layer above, in the
 * Dispatcher, and a resolver that calls `execute()` directly never reaches it.
 * A tool the site owner set to stop and ask would simply run.
 *
 * So the calls come back to us, each one goes through the same Dispatcher that
 * `tools/call` uses, and core is handed the results. Decision D16 in one
 * sentence: one action layer, two surfaces, and no way around it.
 *
 * Three other properties, each with a test:
 *
 * - **A pending approval ends the turn.** Nothing is held open waiting for a
 *   human, and the model is never told a write happened when it has not
 * - **The identity is bound for the whole turn**, so the gates apply
 * - **The loop cannot run away.** A model that keeps calling tools would
 *   otherwise hold the request open until PHP gave up, which reaches the person
 *   as a blank screen
 */
class Turn {

	/**
	 * How many tool calls one turn may make.
	 *
	 * Enough for a real piece of work, few enough that a runaway loop ends in
	 * an answer rather than a timeout.
	 *
	 * @var int
	 */
	const MAX_STEPS = 8;

	/**
	 * Whatever is answering.
	 *
	 * @var Model
	 */
	private $model;

	/**
	 * Build a turn.
	 *
	 * @param Model $model The model to ask.
	 */
	public function __construct( Model $model ) {
		$this->model = $model;
	}

	/**
	 * Ask a question and see it through.
	 *
	 * @param int    $conversation_id Conversation to speak in.
	 * @param string $question        What the person asked.
	 * @param string $screen          One sentence naming the screen they are on, when they ticked the box.
	 * @return array{answer:string,steps:array<int, array<string, mixed>>,awaiting:array<int, array<string, mixed>>}
	 */
	public function ask( $conversation_id, $question, $screen = '' ) {
		$conversations = new Conversations();
		$assistant     = new Assistant();

		$conversations->add( $conversation_id, 'user', $question );

		// Opt-in, per message, and it is one sentence naming the screen rather
		// than the screen itself.
		if ( '' !== $screen ) {
			$conversations->add( $conversation_id, 'tool', $screen );
		}

		$tools    = $assistant->available_tools();
		$messages = $this->history( $conversations, $conversation_id );

		$steps    = array();
		$awaiting = array();
		$answer   = '';

		$assistant->with_identity(
			function () use ( &$steps, &$awaiting, &$answer, $messages, $tools ) {
				$connection = ( new LocalConnection() )->get();

				// Missing only when the plugin's tables are gone. Health offers
				// the repair; here it is a sentence rather than a fatal error.
				if ( null === $connection ) {
					$answer = __( 'Ask Pookie cannot reach its storage. Open Pookie MCP, Health to repair it.', 'pookie-mcp' );
					return;
				}

				$dispatcher = new Dispatcher( $connection, 'assistant' );

				for ( $round = 0; $round < self::MAX_STEPS; $round++ ) {
					$reply = $this->model->respond( $messages, $tools );

					if ( is_wp_error( $reply ) ) {
						$answer = $reply->get_error_message();
						return;
					}

					$calls = isset( $reply['calls'] ) && is_array( $reply['calls'] ) ? $reply['calls'] : array();

					if ( empty( $calls ) ) {
						$answer = isset( $reply['text'] ) ? (string) $reply['text'] : '';
						return;
					}

					$results = array();

					foreach ( $calls as $call ) {
						$step = $this->run( $dispatcher, $call );

						$steps[] = $step;

						if ( ! empty( $step['awaiting'] ) ) {
							$awaiting[] = $step['awaiting'];
						}

						$results[] = array(
							'id'     => isset( $call['id'] ) ? (string) $call['id'] : '',
							'tool'   => $step['tool'],
							'result' => $step['result'],
						);
					}

					// A proposal is the end of the turn. Carrying on would mean
					// telling the model a change happened while it is sitting
					// on the approvals screen untouched.
					if ( ! empty( $awaiting ) ) {
						$answer = __( 'Saved as a proposal for you to review. Nothing has been changed yet.', 'pookie-mcp' );
						return;
					}

					$messages[] = array(
						'role'    => 'tool',
						'content' => wp_json_encode( $results ),
					);
				}

				// The loop ran out rather than finishing. Saying so is better
				// than presenting whatever the last partial thought was as an
				// answer.
				$answer = __( 'That turned into more steps than one answer should take, so I stopped. Ask me for a smaller piece of it.', 'pookie-mcp' );
			}
		);

		$conversations->add(
			$conversation_id,
			'assistant',
			$answer,
			array(
				'steps'    => $steps,
				'awaiting' => $awaiting,
			)
		);

		return array(
			'answer'   => $answer,
			'steps'    => $steps,
			'awaiting' => $awaiting,
		);
	}

	/**
	 * Run one call the model asked for.
	 *
	 * @param Dispatcher           $dispatcher Shared dispatch path.
	 * @param array<string, mixed> $call       Function call from the model.
	 * @return array<string, mixed>
	 */
	private function run( Dispatcher $dispatcher, array $call ) {
		$called = isset( $call['name'] ) ? (string) $call['name'] : '';
		$args   = isset( $call['arguments'] ) && is_array( $call['arguments'] ) ? $call['arguments'] : array();
		$slug   = $this->slug_from( $called );

		// Reversibility is known before anything runs, which is the only time
		// saying so is worth anything. "That was permanent" arriving after the
		// fact is the worst message this product could send.
		$reversible = '' !== $slug && null !== Strategies::for_tool( $slug );

		$step = array(
			'tool'       => $slug,
			'label'      => $this->label_for( $slug ),
			'ok'         => false,
			'error'      => '',
			'result'     => null,
			'awaiting'   => null,
			'reversible' => $reversible,
			'reason'     => $reversible ? '' : (string) Strategies::reason( $slug ),
			'change_id'  => 0,
		);

		if ( '' === $slug ) {
			$step['error'] = __( 'That tool does not belong to this plugin.', 'pookie-mcp' );

			return $step;
		}

		$result = $dispatcher->dispatch( $slug, $args );

		if ( is_wp_error( $result ) ) {
			$step['error'] = $result->get_error_message();

			return $step;
		}

		if ( isset( $result['approval_required'] ) ) {
			// The proposal carries the same diff the approval screen renders,
			// so what somebody is shown here is what they approve there. Two
			// renderings of one change is two chances to disagree.
			$result['diff']       = Diff::preview( Diff::for_proposal( $slug, $args ) );
			$result['reversible'] = $reversible;
			$result['reason']     = $step['reason'];

			$step['awaiting'] = $result;
			$step['ok']       = true;
			$step['result']   = array( 'awaiting_approval' => true );

			return $step;
		}

		$step['ok']     = true;
		$step['result'] = $result;

		// Undo belongs on the row where the mistake is visible, so the change
		// id travels with the step rather than being looked up later.
		if ( is_array( $result ) && isset( $result['change_id'] ) ) {
			$step['change_id'] = (int) $result['change_id'];
		}

		return $step;
	}

	/**
	 * Turn a function name from the model back into one of our tools.
	 *
	 * Returns an empty string for anything that is not ours, including
	 * abilities registered by other plugins: the assistant offers our
	 * catalogue and nothing else, so a call outside it is a mistake rather
	 * than a request.
	 *
	 * @param string $called Function name as the model wrote it.
	 * @return string Bare tool name, or empty.
	 */
	private function slug_from( $called ) {
		if ( ! class_exists( '\WP_AI_Client_Ability_Function_Resolver' ) ) {
			return '';
		}

		$ability = \WP_AI_Client_Ability_Function_Resolver::function_name_to_ability_name( $called );
		$slug    = AbstractAbility::tool_name( $ability );

		if ( null === $slug ) {
			return '';
		}

		$abilities = Plugin::instance()->abilities()->all();

		return isset( $abilities[ $slug ] ) ? $slug : '';
	}

	/**
	 * What to show a person while a tool runs.
	 *
	 * The tool's own label, in the words the permissions screen uses, never the
	 * machine name. The machine name is kept beside it in the row's disclosure
	 * for anybody who wants it.
	 *
	 * @param string $slug Bare tool name.
	 * @return string
	 */
	private function label_for( $slug ) {
		$abilities = Plugin::instance()->abilities()->all();

		return isset( $abilities[ $slug ] ) ? $abilities[ $slug ]->label() : __( 'Something unrecognised', 'pookie-mcp' );
	}

	/**
	 * The conversation so far, in the shape a model expects.
	 *
	 * @param Conversations $conversations Storage.
	 * @param int           $id            Conversation id.
	 * @return array<int, array<string, mixed>>
	 */
	private function history( Conversations $conversations, $id ) {
		// Trimmed and redacted before it leaves. Context is both a privacy
		// question and a bill, and both point the same way.
		return Context::history( $conversations->messages( $id ) );
	}
}
