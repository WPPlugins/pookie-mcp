<?php
/**
 * Tool: wp_get_post.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities\Read;

use Sovlix\PookieMCP\Abilities\AbstractAbility;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Returns one post or page with the fields an editor works on.
 *
 * Requires `read_post` on that exact item, the same bar wp_propose_update
 * uses, so the agent can read what it may propose a change to. Drafts by
 * other authors, private posts and password-protected bodies stay hidden.
 * No meta, no author email, no template, no password.
 */
class GetPost extends AbstractAbility {

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_get_post';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Read a post or page', 'pookie-mcp' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return 'Returns one post or page: title, raw content, excerpt, status, category ids, tag ids and featured image id. Use wp_list_posts first to find the id.';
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
	 * The calling account must be able to read this exact item.
	 *
	 * @param mixed $input Raw input.
	 * @return bool
	 */
	public function can( $input = null ) {
		$id   = is_array( $input ) && isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post || ! in_array( $post->post_type, self::POST_TYPES, true ) ) {
			// Refused the same way as a post the account cannot edit, so the
			// answer does not reveal which ids exist.
			return false;
		}

		if ( ! current_user_can( 'read_post', $id ) ) {
			return false;
		}

		// A password is the author asking for the body to stay hidden. The
		// agent never holds it, so only an account that could already open
		// the post in the editor sees what is behind it.
		return '' === $post->post_password || current_user_can( 'edit_post', $id );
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
				'id' => self::id( 'The post or page id.' ),
			),
			'required'             => array( 'id' ),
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
				'id'             => array( 'type' => 'integer' ),
				'post_type'      => array( 'type' => 'string' ),
				'title'          => array( 'type' => 'string' ),
				'content'        => array( 'type' => 'string' ),
				'excerpt'        => array( 'type' => 'string' ),
				'status'         => array( 'type' => 'string' ),
				'categories'     => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'tags'           => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'featured_image' => array( 'type' => 'integer' ),
			),
		);
	}

	/**
	 * Fetch the post.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function run( $input ) {
		if ( ! $this->can( $input ) ) {
			return new WP_Error(
				'pkmcp_post_forbidden',
				__( 'There is no post or page with that id that this account can read.', 'pookie-mcp' ),
				array( 'deny_reason' => 'capability' )
			);
		}

		$id   = (int) $input['id'];
		$post = get_post( $id );

		return array(
			'id'             => $id,
			'post_type'      => (string) $post->post_type,
			'title'          => (string) $post->post_title,
			'content'        => (string) $post->post_content,
			'excerpt'        => (string) $post->post_excerpt,
			'status'         => (string) $post->post_status,
			'categories'     => self::term_ids_of( $id, 'category' ),
			'tags'           => self::term_ids_of( $id, 'post_tag' ),
			'featured_image' => (int) get_post_thumbnail_id( $id ),
		);
	}

	/**
	 * Term ids attached to a post in one taxonomy.
	 *
	 * @param int    $id       Post id.
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int, int>
	 */
	public static function term_ids_of( $id, $taxonomy ) {
		if ( ! is_object_in_taxonomy( get_post_type( $id ), $taxonomy ) ) {
			return array();
		}

		$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );

		if ( is_wp_error( $ids ) ) {
			return array();
		}

		$ids = array_map( 'intval', $ids );
		sort( $ids );

		return $ids;
	}
}
