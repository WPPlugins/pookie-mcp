<?php
/**
 * The mark.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A cloud with rings. No face, ever.
 *
 * **Nothing in this product depicts a face or a living being**: no eyes, no
 * mouth, no expression, no figure, no emoticon. That is a standing requirement
 * and it is never traded against how friendly something would look. Charm here
 * comes from geometry, warmth and motion instead.
 *
 * The body is a cloud: three lobes on top and a flat base, sitting on a soft
 * shadow. An earlier drawing used three crests over a deep rounded bowl, and at
 * large sizes that read as an open mouth, so it was replaced. The flat base is
 * what keeps the shape an object; a body that curves away underneath starts to
 * read as a lip. A plain filled circle was ruled out too, because a solid dot
 * inside concentric rings reads as an eye.
 *
 * **The rings are the whole idea.** They travel outward when Pookie does
 * something and inward when the action is taken back, so undo is literally this
 * animation played backwards. That is the product's promise expressed as
 * motion, and no competitor's mark can do it because no competitor's product is
 * built around reversal.
 *
 * Three rules constrain every use:
 *
 * - **It never appears on a data screen.** Not on the history, not on a diff,
 *   not beside a log row. Personality lives in the chrome; anything carrying
 *   consequence is exact and carries no flourish
 * - **It goes large exactly once**, on the last step of setup, at 88px
 * - **It never carries information alone.** A blocked body always sits beside a
 *   written headline, because colour and shape are not a message
 */
class Pookie {

	/**
	 * Waiting. Slow breathe.
	 *
	 * @var string
	 */
	const IDLE = 'idle';

	/**
	 * Something is running. Rings travel outward.
	 *
	 * @var string
	 */
	const WORKING = 'working';

	/**
	 * It worked. One spring, then still.
	 *
	 * @var string
	 */
	const DONE = 'done';

	/**
	 * A change is being taken back. Rings travel inward.
	 *
	 * @var string
	 */
	const UNDOING = 'undoing';

	/**
	 * Something is in the way. One broken ring, still.
	 *
	 * @var string
	 */
	const BLOCKED = 'blocked';

	/**
	 * Nothing to say. No rings.
	 *
	 * @var string
	 */
	const QUIET = 'quiet';

	/**
	 * Render the mark.
	 *
	 * @param string $state One of the state constants.
	 * @param int    $size  Pixel size.
	 * @return string Safe markup, built entirely from fixed values.
	 */
	public static function svg( $state = self::IDLE, $size = 28 ) {
		$states = array( self::IDLE, self::WORKING, self::DONE, self::UNDOING, self::BLOCKED, self::QUIET );
		$state  = in_array( $state, $states, true ) ? $state : self::IDLE;
		$size   = (int) $size;

		// The body is near-white in its resting state and carries no contrast
		// of its own, so the outline is what makes the shape visible. It is
		// structural and never thins below 1.5px.
		$body = array(
			self::IDLE    => '#FDF6F0',
			self::WORKING => '#C2410C',
			self::DONE    => '#15803D',
			self::UNDOING => '#C2410C',
			self::BLOCKED => '#A16207',
			self::QUIET   => '#78716C',
		);

		$outline = self::IDLE === $state ? '#C2410C' : $body[ $state ];

		return sprintf(
			'<span class="pkmcp-pookie pkmcp-pookie-%1$s" role="img" aria-label="%2$s" style="width:%3$dpx;height:%3$dpx">'
				. '<svg viewBox="0 0 48 48" width="%3$d" height="%3$d" fill="none" aria-hidden="true" focusable="false">'
					. '<ellipse class="pkmcp-pookie-shadow" cx="24" cy="34" rx="9" ry="2.2" fill="%4$s" opacity=".18"/>'
					. '<circle class="pkmcp-pookie-ring pkmcp-pookie-ring-2" cx="24" cy="23" r="21" stroke="%4$s" stroke-width="1.5" opacity=".35"/>'
					. '<circle class="pkmcp-pookie-ring pkmcp-pookie-ring-1" cx="24" cy="23" r="17" stroke="%4$s" stroke-width="1.5" opacity=".55"/>'
					. '<path class="pkmcp-pookie-body" d="M15.78 29.42a3.8 3.8 0 0 1-.46-7.57a5.32 5.32 0 0 1 10.03-2.43a4.18 4.18 0 0 1 7.45 2.74a3.65 3.65 0 0 1-.3 7.27Z" fill="%5$s" stroke="%4$s" stroke-width="1.8" stroke-linejoin="round"/>'
				. '</svg>'
			. '</span>',
			esc_attr( $state ),
			esc_attr( self::label( $state ) ),
			$size,
			esc_attr( $outline ),
			esc_attr( $body[ $state ] )
		);
	}

	/**
	 * What the mark is saying, for anybody who cannot see it.
	 *
	 * Decorative, but its state is not, so the label names the state rather
	 * than the shape.
	 *
	 * @param string $state State constant.
	 * @return string
	 */
	private static function label( $state ) {
		$labels = array(
			self::IDLE    => __( 'Pookie MCP, waiting', 'pookie-mcp' ),
			self::WORKING => __( 'Pookie MCP, working', 'pookie-mcp' ),
			self::DONE    => __( 'Pookie MCP, finished', 'pookie-mcp' ),
			self::UNDOING => __( 'Pookie MCP, putting it back', 'pookie-mcp' ),
			self::BLOCKED => __( 'Pookie MCP, blocked', 'pookie-mcp' ),
			self::QUIET   => __( 'Pookie MCP, resting', 'pookie-mcp' ),
		);

		return isset( $labels[ $state ] ) ? $labels[ $state ] : $labels[ self::IDLE ];
	}
}
