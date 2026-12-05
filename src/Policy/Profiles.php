<?php
/**
 * Access profiles.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Policy;

use Sovlix\PookieMCP\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Two named choices: read, or read and draft.
 *
 * A profile is the only access decision most people will ever make, which makes
 * it the real permission system. Per-tool Allow, Ask and Deny can narrow a
 * profile further on the Permissions screen; nothing can widen it.
 *
 * Every profile is per connection and never global, so a site can give one
 * assistant read access and another the content tools.
 */
class Profiles {

	/**
	 * Reads only. The shipped default.
	 *
	 * @var string
	 */
	const READ = 'read';

	/**
	 * Reads, drafts and proposals.
	 *
	 * @var string
	 */
	const CONTENT = 'content';

	/**
	 * What a new connection gets.
	 *
	 * @var string
	 */
	const DEFAULT_PROFILE = self::READ;

	/**
	 * Every group a tool may declare.
	 *
	 * @var array<int, string>
	 */
	const GROUPS = array( 'read', 'content' );

	/**
	 * Which groups each profile includes.
	 *
	 * @var array<string, array<int, string>>
	 */
	const MEMBERSHIP = array(
		self::READ    => array( 'read' ),
		self::CONTENT => array( 'read', 'content' ),
	);

	/**
	 * The profiles, in the order the choice is offered.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function all() {
		return array(
			self::READ    => array(
				'label'   => __( 'Read only', 'pookie-mcp' ),
				'summary' => __( 'Lists and reads posts, pages, categories, tags and images. Changes nothing.', 'pookie-mcp' ),
			),
			self::CONTENT => array(
				'label'   => __( 'Drafts and proposals', 'pookie-mcp' ),
				'summary' => __( 'Also creates drafts and proposes changes. You apply every change to existing content.', 'pookie-mcp' ),
			),
		);
	}

	/**
	 * Whether a slug names a real profile.
	 *
	 * @param string $profile Profile slug.
	 * @return bool
	 */
	public static function exists( $profile ) {
		return array_key_exists( (string) $profile, self::all() );
	}

	/**
	 * The tools a profile offers.
	 *
	 * An unknown profile falls back to Read rather than to everything. Failing open on an old value in
	 * a database column is how a read-only connection quietly becomes more.
	 *
	 * @param string $profile Profile slug.
	 * @return array<string, \Sovlix\PookieMCP\Abilities\AbstractAbility>
	 */
	public static function tools( $profile ) {
		$abilities = Plugin::instance()->abilities()->all();
		$groups    = isset( self::MEMBERSHIP[ $profile ] ) ? self::MEMBERSHIP[ $profile ] : self::MEMBERSHIP[ self::READ ];
		$out       = array();

		foreach ( $abilities as $slug => $ability ) {
			if ( in_array( $ability->group(), $groups, true ) ) {
				$out[ $slug ] = $ability;
			}
		}

		return $out;
	}

	/**
	 * Whether a profile offers a tool.
	 *
	 * @param string $profile Profile slug.
	 * @param string $tool    Bare tool name.
	 * @return bool
	 */
	public static function offers( $profile, $tool ) {
		return array_key_exists( (string) $tool, self::tools( $profile ) );
	}

	/**
	 * What a profile costs to put in front of a model.
	 *
	 * Tokens are estimated at four characters each, which is close enough for
	 * a comparison between profiles and is labelled as an estimate wherever it
	 * is shown.
	 *
	 * @param string $profile Profile slug.
	 * @return array{tools:int,tokens:int,bytes:int}
	 */
	public static function cost( $profile ) {
		$tools = self::tools( $profile );
		$shape = array();

		foreach ( $tools as $slug => $ability ) {
			$shape[] = array(
				'name'         => $slug,
				'title'        => $ability->label(),
				'description'  => $ability->description(),
				'inputSchema'  => $ability->input_schema(),
				'outputSchema' => $ability->output_schema(),
			);
		}

		$json  = wp_json_encode( $shape );
		$bytes = false === $json ? 0 : strlen( $json );

		return array(
			'tools'  => count( $tools ),
			'bytes'  => $bytes,
			'tokens' => (int) ceil( $bytes / 4 ),
		);
	}
}
