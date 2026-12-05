<?php
/**
 * Tool: wp_list_terms.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities\Read;

use Sovlix\PookieMCP\Abilities\AbstractAbility;

defined( 'ABSPATH' ) || exit;

/**
 * Lists categories or tags, so a draft can be filed under ones that exist.
 */
class ListTerms extends AbstractAbility {

	/**
	 * Taxonomies a caller may ask for.
	 *
	 * @var array<int, string>
	 */
	const TAXONOMIES = array( 'category', 'post_tag' );

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_list_terms';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'List categories and tags', 'pookie-mcp' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return 'Lists categories or tags with their ids, names and slugs. Use the ids when creating a draft or proposing a change.';
	}

	/**
	 * Required capability.
	 *
	 * @return string
	 */
	public function capability() {
		return 'edit_posts';
	}

	/**
	 * Input shape.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'taxonomy' => array(
					'type'        => 'string',
					'enum'        => self::TAXONOMIES,
					'default'     => 'category',
					'description' => 'category or post_tag. Defaults to category.',
				),
				'search'   => self::string( 100, 'Optional name filter.' ),
				'limit'    => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
					'default' => 100,
				),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * Output shape.
	 *
	 * @return array<string, mixed>
	 */
	public function output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'taxonomy' => array( 'type' => 'string' ),
				'terms'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'   => array( 'type' => 'integer' ),
							'name' => array( 'type' => 'string' ),
							'slug' => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * List them.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function run( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$taxonomy = isset( $input['taxonomy'] ) ? (string) $input['taxonomy'] : 'category';

		if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) ) {
			return new \WP_Error( 'pkmcp_invalid_input', __( 'Only categories and tags can be listed.', 'pookie-mcp' ) );
		}

		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => isset( $input['limit'] ) ? max( 1, min( 100, (int) $input['limit'] ) ) : 100,
			'orderby'    => 'name',
		);

		if ( ! empty( $input['search'] ) ) {
			$args['search'] = sanitize_text_field( (string) $input['search'] );
		}

		$terms = get_terms( $args );

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$out = array();

		foreach ( $terms as $term ) {
			$out[] = array(
				'id'   => (int) $term->term_id,
				'name' => html_entity_decode( (string) $term->name, ENT_QUOTES, 'UTF-8' ),
				'slug' => (string) $term->slug,
			);
		}

		return array(
			'taxonomy' => $taxonomy,
			'terms'    => $out,
		);
	}
}
