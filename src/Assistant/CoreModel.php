<?php
/**
 * The adapter over what WordPress already ships.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Everything model-shaped, in one small class.
 *
 * **This is the only part of Ask Pookie that cannot be tested here**, because
 * testing it needs a provider, a credential and a network. So it is kept as
 * thin as it can be: it translates our message shape into core's, asks, and
 * translates the answer back. Every decision worth getting right happens in
 * Turn, on the other side of the Model interface, where a fake model makes it
 * all testable.
 *
 * Core owns the provider, the credential and the transport. **Pookie never asks
 * anybody for an API key**, and there is no key field anywhere in this plugin:
 * WordPress handles that in its own settings, which is also why a site can
 * change provider without touching us.
 */
class CoreModel implements Model {

	/**
	 * Ask the model.
	 *
	 * @param array<int, array<string, mixed>> $messages Conversation so far.
	 * @param array<string, \WP_Ability>       $tools    Abilities it may call.
	 * @return array{text:string,calls:array<int, array<string, mixed>>}|WP_Error
	 */
	public function respond( array $messages, array $tools ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error(
				'pkmcp_no_ai_client',
				__( 'This version of WordPress does not include the AI client that Pookie MCP builds on.', 'pookie-mcp' )
			);
		}

		$builder = wp_ai_client_prompt( $this->as_prompt( $messages ) )
			->using_system_instruction( $this->instruction() );

		if ( ! empty( $tools ) ) {
			$builder = $builder->using_abilities( ...array_values( $tools ) );
		}

		$result = $builder->generate_result();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->as_reply( $result );
	}

	/**
	 * How the assistant is told to behave.
	 *
	 * Short on purpose. A long instruction is a long bill on every single turn,
	 * and most of what a model needs to know is already in the tool
	 * descriptions, which core sends anyway.
	 *
	 * @return string
	 */
	private function instruction() {
		return implode(
			' ',
			array(
				'You are helping somebody manage their own WordPress site from inside wp-admin.',
				'Use the tools to look things up rather than guessing, and say plainly when you are not sure.',
				'Some changes stop and wait for the person to approve them; when that happens, say so and stop rather than pretending the change was made.',
				'Answer in plain language. Do not mention tool names, JSON, or the words endpoint or token unless the person used them first.',
			)
		);
	}

	/**
	 * Flatten our stored messages into a prompt core accepts.
	 *
	 * Deliberately simple: role and text. Tool results are already text by the
	 * time they reach here, because Turn encodes them before adding them.
	 *
	 * @param array<int, array<string, mixed>> $messages Conversation so far.
	 * @return string
	 */
	private function as_prompt( array $messages ) {
		$lines = array();

		foreach ( $messages as $message ) {
			$role = isset( $message['role'] ) ? (string) $message['role'] : 'user';
			$text = isset( $message['content'] ) ? (string) $message['content'] : '';

			if ( '' === trim( $text ) ) {
				continue;
			}

			if ( 'tool' === $role ) {
				$lines[] = 'Tool results: ' . $text;
				continue;
			}

			$lines[] = ( 'assistant' === $role ? 'Assistant: ' : 'Person: ' ) . $text;
		}

		return implode( "\n\n", $lines );
	}

	/**
	 * Pull the text and any function calls out of core's result.
	 *
	 * Every accessor is guarded. This runs against a provider's response, which
	 * is the least predictable input in the whole plugin, and a fatal here
	 * would take down the screen rather than showing an error on it.
	 *
	 * @param mixed $result Result object from core.
	 * @return array{text:string,calls:array<int, array<string, mixed>>}|WP_Error
	 */
	private function as_reply( $result ) {
		if ( ! is_object( $result ) || ! method_exists( $result, 'getCandidates' ) ) {
			return new WP_Error(
				'pkmcp_unreadable_reply',
				__( 'The answer came back in a shape Pookie MCP could not read.', 'pookie-mcp' )
			);
		}

		$candidates = $result->getCandidates();
		$candidate  = is_array( $candidates ) ? reset( $candidates ) : null;

		if ( ! is_object( $candidate ) || ! method_exists( $candidate, 'getMessage' ) ) {
			return new WP_Error(
				'pkmcp_empty_reply',
				__( 'The model returned nothing at all.', 'pookie-mcp' )
			);
		}

		$text  = '';
		$calls = array();

		foreach ( $candidate->getMessage()->getParts() as $part ) {
			if ( ! is_object( $part ) ) {
				continue;
			}

			if ( method_exists( $part, 'getText' ) && null !== $part->getText() ) {
				$text .= $part->getText();
			}

			if ( ! method_exists( $part, 'getFunctionCall' ) ) {
				continue;
			}

			$call = $part->getFunctionCall();

			if ( null === $call ) {
				continue;
			}

			$args = $call->getArgs();

			$calls[] = array(
				'id'        => (string) $call->getId(),
				'name'      => (string) $call->getName(),
				'arguments' => is_array( $args ) ? $args : array(),
			);
		}

		return array(
			'text'  => trim( $text ),
			'calls' => $calls,
		);
	}
}
