<?php
/**
 * The diagnostic report.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * Plain text somebody can paste into a support thread.
 *
 * The alternative is a screenshot, and a screenshot of a diagnostics screen is
 * unsearchable, unquotable, and usually cropped one line above the thing that
 * mattered. This is the same data as the screen, in a form a forum will not
 * mangle and a search engine can index.
 *
 * **It never contains a credential.** It is written to be pasted into a public
 * place by somebody who will not read it first, so nothing here touches the
 * connections table, and a test asserts on the token prefix.
 */
class Report {

	/**
	 * Build the report.
	 *
	 * Accepts either live results or the stored rows from a previous run, so
	 * the screen never has to run the checks again just to build the text.
	 *
	 * @param array<string, Check|array<string, mixed>> $results Results from Registry::run(), or stored rows.
	 * @return string
	 */
	public static function text( array $results ) {
		$lines = array(
			'Pookie MCP ' . PKMCP_VERSION,
			'WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION,
			'Taken ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
			'',
		);

		foreach ( $results as $id => $result ) {
			$check = $result instanceof Check ? $result->to_array() : (array) $result;

			$line = sprintf(
				'[%s] %-22s %s',
				strtoupper( $check['status'] ),
				$id,
				$check['evidence']
			);

			$lines[] = rtrim( $line );

			if ( '' !== $check['fingerprint'] ) {
				$lines[] = '       cause: ' . $check['fingerprint'];
			}

			if ( '' !== $check['detail'] ) {
				$lines[] = '       ' . self::flatten( $check['detail'] );
			}
		}

		$lines[] = '';
		$lines[] = 'Active plugins: ' . count( (array) get_option( 'active_plugins', array() ) );
		$lines[] = 'Theme: ' . self::theme_name();

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * One line, no markup, nothing a forum will reformat.
	 *
	 * @param string $text Sentence from a check.
	 * @return string
	 */
	private static function flatten( $text ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	}

	/**
	 * Active theme name and version, which is the second thing anybody asks.
	 *
	 * @return string
	 */
	private static function theme_name() {
		$theme = wp_get_theme();

		return $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );
	}
}
