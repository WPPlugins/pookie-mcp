<?php
/**
 * Everything that can leave the site.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * One list, read by three places.
 *
 * The Privacy screen, WordPress's own privacy policy guide and the test suite
 * all read this. Writing it three times would mean the three drifting apart,
 * and a privacy statement is only worth its accuracy on the day somebody reads
 * it. A test fails the build when the plugin gains an outbound call this list
 * does not name.
 */
final class Statement {

	/**
	 * Hook the suggested policy text into WordPress.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( __( 'Pookie MCP', 'pookie-mcp' ), self::policy_text() );
	}

	/**
	 * Every outbound request the plugin can make.
	 *
	 * `source` is the file that makes the request, and is checked against the
	 * source tree by a test. An entry with no source is a request WordPress
	 * makes on our behalf.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function destinations() {
		return array(
			array(
				'id'     => 'provider',
				'where'  => __( 'Your AI provider', 'pookie-mcp' ),
				'when'   => __( 'You press Send in Ask Pookie', 'pookie-mcp' ),
				'sent'   => __( 'Your question, the last twenty messages of that conversation, the descriptions of the tools your access level permits, and the results of any tool the assistant uses while answering. The tools run with your own permissions, so this can include private posts and drafts you are able to read. With Include this screen ticked, also the name of the admin screen, or the title and id of the post being edited.', 'pookie-mcp' ),
				'never'  => __( 'Keys, tokens, salts and passwords. Results are trimmed before they leave, and anything named like a credential is removed.', 'pookie-mcp' ),
				'source' => '',
				'note'   => __( 'This is the provider WordPress itself is configured with. Pookie MCP never asks you for an API key and never stores one. With no provider configured, Ask Pookie says so and sends nothing.', 'pookie-mcp' ),
			),
			array(
				'id'     => 'loopback',
				'where'  => __( 'This site itself', 'pookie-mcp' ),
				'when'   => __( 'A health check runs', 'pookie-mcp' ),
				'sent'   => __( 'A request to your own address, with no credentials, to see whether the connection endpoint answers and refuses requests that are not signed in.', 'pookie-mcp' ),
				'never'  => __( 'Anything at all to a third party. The request never leaves your own site.', 'pookie-mcp' ),
				'source' => 'src/Health/Loopback.php',
				'note'   => __( 'Health runs when you open the screen or press Recheck, never on a schedule.', 'pookie-mcp' ),
			),
		);
	}

	/**
	 * Assistants connect the other way round, which surprises people.
	 *
	 * @return string
	 */
	public static function inbound() {
		return __( 'A connected assistant such as Claude or Cursor talks to your site rather than the other way round. It signs in as a dedicated Pookie MCP agent account with a WordPress Application Password, which you create and can revoke on the Connections screen. That account can read posts and pages and write drafts, and cannot publish, delete or change settings. Your site sends the assistant only the posts, pages, categories, tags and images it asks for and is allowed to see: never email addresses, settings, post meta or server details.', 'pookie-mcp' );
	}

	/**
	 * Suggested text for the site's privacy policy.
	 *
	 * @return string
	 */
	public static function policy_text() {
		$out = '<p class="privacy-policy-tutorial">' . esc_html__( 'Pookie MCP has no server of its own and sends nothing to its makers. It can send data to the places below, and each one happens only when you ask for it.', 'pookie-mcp' ) . '</p>';

		foreach ( self::destinations() as $destination ) {
			$out .= '<p><strong>' . esc_html( $destination['where'] ) . '</strong> ' . esc_html( $destination['when'] ) . '. ' . esc_html( $destination['sent'] ) . '</p>';
		}

		$out .= '<p>' . esc_html( self::inbound() ) . '</p>';

		return $out;
	}
}
