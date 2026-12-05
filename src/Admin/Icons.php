<?php
/**
 * Inline icons.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Admin;

use Sovlix\PookieMCP\Health\Check;

defined( 'ABSPATH' ) || exit;

/**
 * Lucide paths, inlined.
 *
 * Icons from Lucide (https://lucide.dev), ISC License. Copyright (c) for
 * portions of Lucide are held by Cole Bemis 2013-2022 as part of Feather (MIT).
 * All other copyright (c) for Lucide are held by Lucide Contributors 2022.
 * Permission to use, copy, modify and distribute is granted provided this
 * notice appears in all copies.
 *
 * Inline rather than an icon font or a sprite, because both cost a request and
 * neither can take `currentColor` without a fight. No emoji is ever used as an
 * interface icon, and no icon carries meaning on its own: every status here is
 * also written in words beside it, because colour and shape alone fail anybody
 * using a screen reader and most people with colour blindness.
 */
class Icons {

	/**
	 * The tags and attributes this plugin's icons and mark use.
	 *
	 * Every icon is printed through `wp_kses()` with this list, so even markup
	 * built from fixed values is escaped at the point of output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_svg() {
		$shape = array(
			'class'           => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'opacity'         => true,
		);

		return array(
			'span'    => array(
				'class'      => true,
				'role'       => true,
				'aria-label' => true,
				'style'      => true,
			),
			'svg'     => array_merge(
				$shape,
				array(
					'viewbox'     => true,
					'width'       => true,
					'height'      => true,
					'aria-hidden' => true,
					'focusable'   => true,
				)
			),
			'path'    => array_merge( $shape, array( 'd' => true ) ),
			'circle'  => array_merge(
				$shape,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'ellipse' => array_merge(
				$shape,
				array(
					'cx' => true,
					'cy' => true,
					'rx' => true,
					'ry' => true,
				)
			),
			'rect'    => array_merge(
				$shape,
				array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
				)
			),
		);
	}

	/**
	 * Status icon for a health check.
	 *
	 * @param string $status  One of the Check status constants.
	 * @param string $classes Extra classes for the svg element.
	 * @return string Safe markup, built from a fixed map.
	 */
	public static function status( $status, $classes = 'pkmcp-w-5 pkmcp-h-5' ) {
		$paths = array(
			Check::PASS => '<path d="m9 12 2 2 4-4"/><circle cx="12" cy="12" r="10"/>',
			Check::WARN => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
			Check::FAIL => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
		);

		$path = isset( $paths[ $status ] ) ? $paths[ $status ] : $paths[ Check::WARN ];

		return self::wrap( $path, $classes, 2 );
	}

	/**
	 * The disclosure chevron.
	 *
	 * @param string $classes Extra classes.
	 * @return string
	 */
	public static function chevron( $classes = 'pkmcp-chevron pkmcp-w-3 pkmcp-h-3' ) {
		return self::wrap( '<path d="m9 18 6-6-6-6"/>', $classes, 3 );
	}

	/**
	 * Where a client runs: a browser, a desktop app, a terminal, an editor.
	 *
	 * Context icons rather than brand marks, and the reason is a bug worth
	 * remembering. The first version of the setup list used a chat bubble per
	 * client, which meant three identical glyphs in a row and a list nobody
	 * could scan. **Where a thing runs is what tells one row from another**, and
	 * it is also the thing a person already knows about their own setup.
	 *
	 * @param string $kind    Client kind.
	 * @param string $classes Extra classes.
	 * @return string
	 */
	public static function context( $kind, $classes = 'pkmcp-w-4 pkmcp-h-4' ) {
		$paths = array(
			'browser'  => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
			'desktop'  => '<rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
			'terminal' => '<path d="m4 17 6-6-6-6"/><path d="M12 19h8"/>',
			'editor'   => '<path d="m16 18 6-6-6-6"/><path d="m8 6-6 6 6 6"/>',
		);

		$path = isset( $paths[ $kind ] ) ? $paths[ $kind ] : $paths['browser'];

		return self::wrap( $path, $classes, 2 );
	}

	/**
	 * Which way a request travels.
	 *
	 * The direction is the thing people get wrong about a connected assistant:
	 * they assume the site pushes data out to it, when the assistant asks and
	 * the site answers. Two arrows say that faster than the sentence does, and
	 * the sentence is still there beside them.
	 *
	 * @param string $direction Either "out" or "in".
	 * @param string $classes   Extra classes.
	 * @return string
	 */
	public static function direction( $direction, $classes = 'pkmcp-w-4 pkmcp-h-4' ) {
		$paths = array(
			'out' => '<path d="M7 17 17 7"/><path d="M7 7h10v10"/>',
			'in'  => '<path d="M17 7 7 17"/><path d="M17 17H7V7"/>',
		);

		$path = isset( $paths[ $direction ] ) ? $paths[ $direction ] : $paths['out'];

		return self::wrap( $path, $classes, 2 );
	}

	/**
	 * Wrap paths in an svg element.
	 *
	 * @param string $path    Path markup.
	 * @param string $classes Classes.
	 * @param int    $weight  Stroke width.
	 * @return string
	 */
	private static function wrap( $path, $classes, $weight ) {
		return sprintf(
			'<svg class="%s pkmcp-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="%d" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>',
			esc_attr( $classes ),
			(int) $weight,
			$path
		);
	}
}
