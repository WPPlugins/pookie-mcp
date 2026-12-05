<?php
/**
 * What to press about a failing check.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * A fix is a button. It is never a link to documentation.
 *
 * Telling somebody their rewrite rules are stale and then handing them an
 * article about rewrite rules moves the work back onto them, and the work is
 * one function call we can make ourselves. So there are exactly two kinds
 * here, and neither of them is a help page:
 *
 * - `button` runs something of ours, through admin-post, with a nonce
 * - `screen` lands them on the exact WordPress screen where the setting lives,
 *   used only where changing it for them would be wrong
 *
 * Permalinks are the clearest case of the second kind. We could set them, and
 * we must not: the structure a site uses is a decision with consequences for
 * every URL on it, so the button opens Settings, Permalinks with the reason
 * already known rather than choosing on somebody's behalf.
 */
final class Fix {

	/**
	 * Either 'button' or 'screen'.
	 *
	 * @var string
	 */
	private $kind;

	/**
	 * What the button says. A verb, in the person's words.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * The admin-post action, for a button.
	 *
	 * @var string
	 */
	private $action;

	/**
	 * Destination, for a screen.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Use the named constructors.
	 *
	 * @param string $kind   Kind of fix.
	 * @param string $label  Button text.
	 * @param string $action admin-post action.
	 * @param string $url    Destination.
	 */
	private function __construct( $kind, $label, $action = '', $url = '' ) {
		$this->kind   = (string) $kind;
		$this->label  = (string) $label;
		$this->action = (string) $action;
		$this->url    = (string) $url;
	}

	/**
	 * A button that runs something of ours.
	 *
	 * @param string $label  Button text.
	 * @param string $action admin-post action, without the pkmcp_fix_ prefix assumed anywhere.
	 * @return Fix
	 */
	public static function button( $label, $action ) {
		return new self( 'button', $label, $action );
	}

	/**
	 * A button that lands them on the screen where the setting lives.
	 *
	 * @param string $label Button text.
	 * @param string $url   Admin URL.
	 * @return Fix
	 */
	public static function screen( $label, $url ) {
		return new self( 'screen', $label, '', $url );
	}

	/**
	 * The admin-post action, empty for a screen fix.
	 *
	 * @return string
	 */
	public function action() {
		return $this->action;
	}

	/**
	 * Serialise for the screen and for JavaScript.
	 *
	 * @return array<string, string>
	 */
	public function to_array() {
		return array(
			'kind'   => $this->kind,
			'label'  => $this->label,
			'action' => $this->action,
			'url'    => $this->url,
		);
	}
}
