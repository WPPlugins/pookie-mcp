<?php
/**
 * Naming the cause behind a failed request.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a response nobody can read into a cause with a name.
 *
 * Every response classified here reaches the assistant as the same sentence:
 * could not connect. A Cloudflare challenge, a Wordfence block page, a PHP
 * notice printed before the JSON and a host level redirect are four different
 * problems with four different fixes, and the client cannot tell them apart.
 *
 * Two rules keep this honest. **A firewall being present is never a finding**,
 * only a firewall that blocked something; naming Cloudflare on a healthy site
 * behind Cloudflare sends somebody to fix what was never broken. And the
 * classifier returns nothing rather than guessing, because an unnamed failure
 * is recoverable and a wrongly named one wastes an afternoon.
 */
class Fingerprints {

	/**
	 * Classify a response record from Loopback.
	 *
	 * Order matters, most specific first.
	 *
	 * @param array<string, mixed> $response Record with code, headers, body, error.
	 * @return string Fingerprint id, or an empty string when nothing matches.
	 */
	public static function classify( array $response ) {
		$code    = isset( $response['code'] ) ? (int) $response['code'] : 0;
		$body    = isset( $response['body'] ) ? (string) $response['body'] : '';
		$error   = isset( $response['error'] ) ? (string) $response['error'] : '';
		$headers = self::normalise_headers( isset( $response['headers'] ) ? $response['headers'] : array() );

		if ( '' !== $error ) {
			// A timeout and a refusal mean different things, and treating them
			// alike costs somebody an afternoon. Nothing listening is a real
			// fault. A request that hung is usually this site being unable to
			// call itself while it is busy answering the page that asked, which
			// says nothing at all about whether an assistant can reach it.
			return self::looks_like_a_timeout( $error ) ? 'loopback_blocked' : 'unreachable';
		}

		$challenge = isset( $headers['www-authenticate'] ) ? $headers['www-authenticate'] : '';

		// Our own endpoint challenges with realm "Pookie MCP" when a request is
		// not signed in. That is a healthy answer, not a password box in front
		// of the site.
		if ( 401 === $code && 0 === stripos( $challenge, 'basic' ) && false === stripos( $challenge, 'realm="Pookie MCP"' ) ) {
			return 'basic_auth';
		}

		// A security product is only a finding when it refused the request.
		if ( $code >= 400 ) {
			$named = self::named_blocker( $headers, $body );

			if ( '' !== $named ) {
				return $named;
			}
		}

		if ( $code >= 300 && $code < 400 && isset( $headers['location'] ) ) {
			return 'redirected';
		}

		if ( self::has_stray_output( $body ) ) {
			return 'php_output';
		}

		$type = isset( $headers['content-type'] ) ? $headers['content-type'] : '';

		if ( 0 === strpos( ltrim( $body ), '<' ) && false === stripos( $type, 'json' ) ) {
			return 'html_error_page';
		}

		return '';
	}

	/**
	 * Whether a transport error was a timeout rather than a refusal.
	 *
	 * @param string $error Message from the HTTP transport.
	 * @return bool
	 */
	private static function looks_like_a_timeout( $error ) {
		return false !== stripos( $error, 'timed out' )
			|| false !== stripos( $error, 'timeout' )
			|| false !== stripos( $error, 'error 28' );
	}

	/**
	 * Whether this response means the test could not run, rather than that the
	 * site is broken.
	 *
	 * @param array<string, mixed> $response Response record.
	 * @return bool
	 */
	public static function is_inconclusive( array $response ) {
		return 'loopback_blocked' === self::classify( $response );
	}

	/**
	 * Which security product refused this, if any.
	 *
	 * @param array<string, string> $headers Lowercased headers.
	 * @param string                $body    Response body.
	 * @return string
	 */
	private static function named_blocker( array $headers, $body ) {
		$server = isset( $headers['server'] ) ? $headers['server'] : '';

		if ( isset( $headers['x-sucuri-id'] ) || isset( $headers['x-sucuri-block'] ) || false !== stripos( $body, 'sucuri' ) ) {
			return 'sucuri';
		}

		if ( isset( $headers['cf-ray'] ) || false !== stripos( $server, 'cloudflare' ) ) {
			return 'cloudflare';
		}

		if ( false !== stripos( $server, 'imunify360' ) || false !== stripos( $body, 'imunify360' ) ) {
			return 'imunify360';
		}

		if ( false !== stripos( $body, 'bitninja' ) ) {
			return 'bitninja';
		}

		if ( false !== stripos( $body, 'wordfence' ) || self::has_prefixed_header( $headers, 'x-wf-' ) ) {
			return 'wordfence';
		}

		if ( false !== stripos( $body, 'mod_security' ) || false !== stripos( $body, 'modsecurity' ) || false !== stripos( $body, 'Not Acceptable!' ) ) {
			return 'modsecurity';
		}

		return '';
	}

	/**
	 * Whether any header name starts with this prefix.
	 *
	 * @param array<string, string> $headers Lowercased headers.
	 * @param string                $prefix  Lowercase prefix.
	 * @return bool
	 */
	private static function has_prefixed_header( array $headers, $prefix ) {
		foreach ( array_keys( $headers ) as $name ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether something was printed before the JSON body.
	 *
	 * Three bytes of PHP notice in front of a document is enough to make it
	 * unparseable, and the client reports a protocol error rather than a
	 * warning about a plugin on this site.
	 *
	 * @param string $body Response body.
	 * @return bool
	 */
	private static function has_stray_output( $body ) {
		$brace = strpos( $body, '{' );

		if ( false === $brace || 0 === $brace ) {
			return false;
		}

		$leading = trim( substr( $body, 0, $brace ) );

		if ( '' === $leading ) {
			return false;
		}

		if ( preg_match( '/\b(Notice|Warning|Deprecated|Fatal error|Parse error|Strict Standards)\b/i', $leading ) ) {
			return true;
		}

		// Anything else in front of a JSON document is only stray output when
		// the document is genuinely a document. An HTML page that happens to
		// contain a brace is a different finding.
		return 0 !== strpos( $leading, '<' ) && null !== json_decode( substr( $body, $brace ) );
	}

	/**
	 * Pull the file and line out of a PHP diagnostic.
	 *
	 * "There is stray output" is not actionable. A path and a line number is.
	 *
	 * @param string $body Response body.
	 * @return string Empty when the source cannot be read.
	 */
	public static function source_of_stray_output( $body ) {
		if ( preg_match( '#in <b>(.+?)</b> on line <b>(\d+)</b>#', $body, $m ) ) {
			return $m[1] . ' line ' . $m[2];
		}

		if ( preg_match( '#in (/[^\s]+\.php) on line (\d+)#', $body, $m ) ) {
			return $m[1] . ' line ' . $m[2];
		}

		return '';
	}

	/**
	 * Every fingerprint this plugin can report.
	 *
	 * Exported to JavaScript so a finding maps to its explanation and its fix
	 * without a round trip to the server.
	 *
	 * @return array<int, string>
	 */
	public static function all() {
		return array_keys( self::explanations() );
	}

	/**
	 * What this cause means, in plain words.
	 *
	 * @param string $id Fingerprint id.
	 * @return string Empty when the id is unknown.
	 */
	public static function explain( $id ) {
		$all = self::explanations();

		return isset( $all[ $id ] ) ? $all[ $id ] : '';
	}

	/**
	 * The map.
	 *
	 * Every id any check can return appears here. A finding whose fingerprint
	 * is missing from this map reaches somebody as a slug, which is the same as
	 * telling them nothing, so a test walks this list.
	 *
	 * @return array<string, string>
	 */
	private static function explanations() {
		return array(
			'app_passwords_off'  => __( 'WordPress Application Passwords are not available on this site, and an assistant has no other way to sign in.', 'pookie-mcp' ),
			'placeholder_salts'  => __( 'This site is still using the security keys WordPress ships with, so a stored proposal could be altered unnoticed.', 'pookie-mcp' ),
			'tables_missing'     => __( 'Storage this plugin needs is missing, usually after a site copy or a partial restore.', 'pookie-mcp' ),
			'php_too_old'        => __( 'This site runs a version of PHP older than this plugin supports.', 'pookie-mcp' ),
			'wordpress_too_old'  => __( 'This site runs a version of WordPress older than this plugin supports.', 'pookie-mcp' ),
			'check_error'        => __( 'This check could not run.', 'pookie-mcp' ),
			'unreachable'        => __( 'Nothing answered at all. The address is not being served, and an assistant would meet the same wall.', 'pookie-mcp' ),
			'loopback_blocked'   => __( 'This site could not call itself while it was busy answering this page, so the test could not finish. On most hosts that is a limit on how many requests run at once, and it says nothing about whether an assistant can reach the site.', 'pookie-mcp' ),
			'basic_auth'         => __( 'A password box in front of the whole site answers before WordPress does. Assistants cannot get past it, because the sign-in they send is replaced by the one this box demands.', 'pookie-mcp' ),
			'cloudflare'         => __( 'Cloudflare refused the request before it reached this site.', 'pookie-mcp' ),
			'sucuri'             => __( 'The Sucuri firewall refused the request before it reached this site.', 'pookie-mcp' ),
			'imunify360'         => __( 'Imunify360 on this server refused the request.', 'pookie-mcp' ),
			'bitninja'           => __( 'BitNinja on this server refused the request.', 'pookie-mcp' ),
			'wordfence'          => __( 'Wordfence blocked the request.', 'pookie-mcp' ),
			'modsecurity'        => __( 'A server firewall rule, usually ModSecurity, refused the request.', 'pookie-mcp' ),
			'redirected'         => __( 'The address answers with a redirect, and assistants read a redirect here as the address not existing.', 'pookie-mcp' ),
			'php_output'         => __( 'Something on this site printed text before the answer, which leaves the answer unreadable.', 'pookie-mcp' ),
			'local_hostname'     => __( 'This site address only resolves on the machine it runs on, so hosted assistants cannot reach it at all.', 'pookie-mcp' ),
			'html_error_page'    => __( 'A web page came back where machine readable settings were expected.', 'pookie-mcp' ),
			'json_invalid'       => __( 'The answer arrived but could not be read as data.', 'pookie-mcp' ),
			'wrong_content_type' => __( 'The answer was not labelled as data, and strict clients discard it unread.', 'pookie-mcp' ),
			'bad_status'         => __( 'The address answered with an error code.', 'pookie-mcp' ),
			'schema_invalid'     => __( 'The tool list came back in a shape strict clients reject.', 'pookie-mcp' ),
			'handshake_failed'   => __( 'The opening exchange with our own server did not complete.', 'pookie-mcp' ),
			'server_off'         => __( 'The server is switched off, so nothing is answering yet.', 'pookie-mcp' ),
		);
	}

	/**
	 * Lowercase header keys, and flatten repeated headers to the first value.
	 *
	 * @param mixed $headers Headers from the response record.
	 * @return array<string, string>
	 */
	private static function normalise_headers( $headers ) {
		// WordPress returns headers as a case insensitive dictionary object, and
		// the class behind it has been renamed once already. Asking whether it
		// can flatten itself outlives the next rename.
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}

		if ( ! is_array( $headers ) ) {
			return array();
		}

		$out = array();

		foreach ( $headers as $key => $value ) {
			$out[ strtolower( (string) $key ) ] = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		}

		return $out;
	}
}
