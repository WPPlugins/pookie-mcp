<?php
/**
 * Check: nothing is printed before the answer.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health\Checks;

use Sovlix\PookieMCP\Health\AbstractCheck;
use Sovlix\PookieMCP\Health\Fingerprints;
use Sovlix\PookieMCP\Health\Loopback;

defined( 'ABSPATH' ) || exit;

/**
 * Three bytes of stray output make the whole answer unreadable.
 *
 * A PHP notice from any plugin on the site, a stray newline after a closing
 * tag, a debug line somebody left in: each of them lands in front of the JSON
 * and the client reports a protocol error. Nothing in that message names the
 * plugin responsible, and the site owner sees a working site in their browser.
 *
 * The content type is the same class of fault seen from the other side. A
 * strict client discards a body labelled `text/html` without reading it, so the
 * answer can be perfect and still never be looked at.
 */
class JsonPurity extends AbstractCheck {

	/**
	 * Shared loopback client.
	 *
	 * @var Loopback
	 */
	private $loopback;

	/**
	 * Build the check.
	 *
	 * @param Loopback $loopback Shared client.
	 */
	public function __construct( Loopback $loopback ) {
		$this->loopback = $loopback;
	}

	/**
	 * Stable slug.
	 *
	 * @return string
	 */
	public function id() {
		return 'json_purity';
	}

	/**
	 * Short name.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Answer is clean', 'pookie-mcp' );
	}

	/**
	 * Run it.
	 *
	 * @return \Sovlix\PookieMCP\Health\Check
	 */
	public function run() {
		$response = $this->loopback->get( rest_url() );

		if ( '' !== $response['error'] ) {
			return $this->warn(
				Loopback::evidence( $response ),
				__( 'Nothing could be read, because the request never arrived. The reachability result above explains why.', 'pookie-mcp' ),
				'unreachable'
			);
		}

		$body = (string) $response['body'];

		if ( 'php_output' === Fingerprints::classify( $response ) ) {
			$source = Fingerprints::source_of_stray_output( $body );

			return $this->fail(
				$this->first_bytes( $body ),
				'' === $source
					? __( 'Something on this site printed text before the answer, which leaves the answer unreadable.', 'pookie-mcp' )
					: sprintf(
						/* translators: %s: file path and line number */
						__( 'Text was printed before the answer by %s, which leaves the answer unreadable.', 'pookie-mcp' ),
						$source
					),
				'php_output'
			);
		}

		$type = Loopback::header( $response, 'content-type' );

		if ( false === stripos( $type, 'json' ) ) {
			return $this->fail(
				'' === $type ? __( 'Not labelled', 'pookie-mcp' ) : $type,
				__( 'The answer is not labelled as data, and strict assistants discard it unread even when its contents are correct.', 'pookie-mcp' ),
				'wrong_content_type'
			);
		}

		return $this->pass( $type );
	}

	/**
	 * The first stray characters, which is what makes the fix possible.
	 *
	 * @param string $body Response body.
	 * @return string
	 */
	private function first_bytes( $body ) {
		$brace   = strpos( $body, '{' );
		$leading = false === $brace ? $body : substr( $body, 0, $brace );

		$leading = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $leading ) ) );

		return mb_substr( $leading, 0, 80 );
	}
}
