<?php
/**
 * Ability registry.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities;

use Sovlix\PookieMCP\Abilities\Read\CheckProposal;
use Sovlix\PookieMCP\Abilities\Read\GetPost;
use Sovlix\PookieMCP\Abilities\Read\ListMedia;
use Sovlix\PookieMCP\Abilities\Read\ListPosts;
use Sovlix\PookieMCP\Abilities\Read\ListTerms;
use Sovlix\PookieMCP\Abilities\Write\CreateDraft;
use Sovlix\PookieMCP\Abilities\Write\ProposeUpdate;
use Sovlix\PookieMCP\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the tool catalogue and registers it with core.
 */
class Registry {

	/**
	 * Instantiated abilities, keyed by bare tool name.
	 *
	 * @var array<string, AbstractAbility>|null
	 */
	private $abilities = null;

	/**
	 * Register the category this plugin owns.
	 *
	 * @return void
	 */
	public function register_categories() {
		wp_register_ability_category(
			AbstractAbility::CATEGORY,
			array(
				'label'       => __( 'Pookie MCP', 'pookie-mcp' ),
				'description' => __( 'Read posts and pages, create drafts and propose changes for a person to review.', 'pookie-mcp' ),
			)
		);
	}

	/**
	 * Register every ability.
	 *
	 * @return void
	 */
	public function register_all() {
		foreach ( $this->all() as $ability ) {
			$ability->register();
		}

		Plugin::instance()->gatekeeper()->set_write_tools( $this->write_tools() );
	}

	/**
	 * Every ability, built once.
	 *
	 * @return array<string, AbstractAbility>
	 */
	public function all() {
		if ( null !== $this->abilities ) {
			return $this->abilities;
		}

		$built = array();

		foreach ( $this->classes() as $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}

			$ability = new $class();

			if ( $ability instanceof AbstractAbility ) {
				$built[ $ability->slug() ] = $ability;
			}
		}

		$this->abilities = $built;

		return $this->abilities;
	}

	/**
	 * One ability by bare tool name.
	 *
	 * @param string $slug Bare tool name.
	 * @return AbstractAbility|null
	 */
	public function get( $slug ) {
		$all = $this->all();

		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * Bare names of every tool that changes something.
	 *
	 * @return array<int, string>
	 */
	public function write_tools() {
		$writes = array();

		foreach ( $this->all() as $slug => $ability ) {
			if ( $ability->is_write() ) {
				$writes[] = $slug;
			}
		}

		return $writes;
	}

	/**
	 * Ability class names.
	 *
	 * A fixed list, and deliberately not filterable. Every tool an assistant
	 * can reach is named here and nowhere else, so the complete remote surface
	 * of this plugin can be read in one place, and no other plugin can add to
	 * it.
	 *
	 * @return array<int, string>
	 */
	private function classes() {
		// Ordered as an agent meets them: find content, read it, then draft
		// or propose.
		return array(
			ListPosts::class,
			GetPost::class,
			ListTerms::class,
			ListMedia::class,
			CreateDraft::class,
			ProposeUpdate::class,
			CheckProposal::class,
		);
	}
}
