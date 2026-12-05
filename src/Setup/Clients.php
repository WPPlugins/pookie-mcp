<?php
/**
 * The assistants somebody might be connecting.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * Setup snippets for the clients a connection can be made for.
 *
 * Every client signs in the same way: HTTP Basic with the agent account's
 * user name and Application Password, sent in an Authorization header. Clients that cannot
 * send a header to a remote server themselves go through `mcp-remote`, a small
 * bridge run with npx on the person's own computer.
 *
 * `Other` is last and always present, so a client that ships next month is
 * never blocked by this list being out of date.
 */
class Clients {

	/**
	 * Runs as an application on the machine.
	 *
	 * @var string
	 */
	const DESKTOP = 'desktop';

	/**
	 * Runs in a terminal.
	 *
	 * @var string
	 */
	const TERMINAL = 'terminal';

	/**
	 * Runs inside a code editor.
	 *
	 * @var string
	 */
	const EDITOR = 'editor';

	/**
	 * Every client, in the order they are offered.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function all() {
		return array(
			array(
				'id'     => 'claude-desktop',
				'name'   => 'Claude Desktop',
				'kind'   => self::DESKTOP,
				'file'   => 'claude_desktop_config.json',
				'config' => "{\n  \"mcpServers\": {\n    \"pookie\": {\n      \"command\": \"npx\",\n      \"args\": [\"-y\", \"mcp-remote\", \"{{address}}\", \"--header\", \"Authorization:\${POOKIE_AUTH}\"],\n      \"env\": { \"POOKIE_AUTH\": \"{{auth}}\" }\n    }\n  }\n}",
			),
			array(
				'id'     => 'claude-code',
				'name'   => 'Claude Code',
				'kind'   => self::TERMINAL,
				'file'   => '',
				'config' => 'claude mcp add --transport http pookie {{address}} --header "Authorization: {{auth}}"',
			),
			array(
				'id'     => 'cursor',
				'name'   => 'Cursor',
				'kind'   => self::EDITOR,
				'file'   => '.cursor/mcp.json',
				'config' => "{\n  \"mcpServers\": {\n    \"pookie\": {\n      \"url\": \"{{address}}\",\n      \"headers\": { \"Authorization\": \"{{auth}}\" }\n    }\n  }\n}",
			),
			array(
				'id'     => 'vscode',
				'name'   => 'VS Code',
				'kind'   => self::EDITOR,
				'file'   => '.vscode/mcp.json',
				'config' => "{\n  \"servers\": {\n    \"pookie\": {\n      \"type\": \"http\",\n      \"url\": \"{{address}}\",\n      \"headers\": { \"Authorization\": \"{{auth}}\" }\n    }\n  }\n}",
			),
			array(
				'id'     => 'other',
				'name'   => __( 'Other', 'pookie-mcp' ),
				'kind'   => self::TERMINAL,
				'file'   => '',
				'config' => 'npx -y mcp-remote {{address}} --header "Authorization: {{auth}}"',
			),
		);
	}

	/**
	 * One client by id.
	 *
	 * @param string $id Client id.
	 * @return array<string, string>|null
	 */
	public static function find( $id ) {
		foreach ( self::all() as $client ) {
			if ( $client['id'] === $id ) {
				return $client;
			}
		}

		return null;
	}

	/**
	 * Placeholder for the base64 of "user:password" in a snippet.
	 *
	 * The browser replaces it with the real value on the screen that shows a
	 * new connection, so the server never has to encode a credential.
	 *
	 * @var string
	 */
	const CREDENTIALS = 'YOUR_CREDENTIALS';

	/**
	 * Fill an address into a snippet, leaving the HTTP Basic value as a
	 * placeholder for the browser to complete.
	 *
	 * @param string $template Snippet with placeholders.
	 * @param string $address  MCP address.
	 * @return string
	 */
	public static function fill( $template, $address ) {
		return str_replace(
			array( '{{address}}', '{{auth}}' ),
			array( $address, 'Basic ' . self::CREDENTIALS ),
			(string) $template
		);
	}
}
