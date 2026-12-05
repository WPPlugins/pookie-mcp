<?php
/**
 * Tool: wp_list_posts.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities\Read;

use Sovlix\PookieMCP\Abilities\AbstractAbility;

defined( 'ABSPATH' ) || exit;

/**
 * Lists posts or pages, optionally filtered by status and a search phrase.
 *
 * Posts and pages only, four statuses only, and every row is checked with
 * `read_post` for the calling account before it is returned. A row the
 * account could not open in wp-admin is left out rather than redacted, so a
 * list cannot be used to learn that something exists.
 */
class ListPosts extends AbstractAbility {

	/**
	 * Statuses a caller may ask for.
	 *
	 * Private and trashed content is not offered at all.
	 *
	 * @var array<int, string>
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'future' );

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_list_posts';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'List posts and pages', 'pookie-mcp' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return 'Lists posts or pages, newest first, with an optional status filter and search phrase. Returns ids, titles, status, dates, links and author names but not content: fetch that with wp_get_post.';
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
	 * The calling account must be able to edit items of the requested type.
	 *
	 * @param mixed $input Raw input.
	 * @return bool
	 */
	public function can( $input = null ) {
		$type   = is_array( $input ) && isset( $input['post_type'] ) ? (string) $input['post_type'] : 'post';
		$object = in_array( $type, self::POST_TYPES, true ) ? get_post_type_object( $type ) : null;

		if ( null === $object ) {
			return false;
		}

		return current_user_can( $object->cap->edit_posts );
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
				'post_type' => array(
					'type'        => 'string',
					'enum'        => self::POST_TYPES,
					'default'     => 'post',
					'description' => 'post or page. Defaults to post.',
				),
				'status'    => array(
					'type'        => 'string',
					'enum'        => self::STATUSES,
					'description' => 'Only return items with this status. Leave out for all four.',
				),
				'search'    => self::string( 200, 'Optional search phrase.' ),
				'per_page'  => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 50,
					'default'     => 20,
					'description' => 'How many to return, up to 50.',
				),
				'page'      => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 1000,
					'default' => 1,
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
				'page'     => array( 'type' => 'integer' ),
				'has_more' => array( 'type' => 'boolean' ),
				'posts'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'     => array( 'type' => 'integer' ),
							'title'  => array( 'type' => 'string' ),
							'status' => array( 'type' => 'string' ),
							'date'   => array( 'type' => 'string' ),
							'link'   => array( 'type' => 'string' ),
							'author' => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Run the query.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function run( $input ) {
		$input     = is_array( $input ) ? $input : array();
		$post_type = isset( $input['post_type'] ) ? (string) $input['post_type'] : 'post';
		$status    = isset( $input['status'] ) ? (string) $input['status'] : '';
		$per_page  = isset( $input['per_page'] ) ? max( 1, min( 50, (int) $input['per_page'] ) ) : 20;
		$page      = isset( $input['page'] ) ? max( 1, min( 1000, (int) $input['page'] ) ) : 1;

		// Checked again here rather than trusted from the schema, because this
		// method can be reached by anything that calls the ability directly.
		if ( ! in_array( $post_type, self::POST_TYPES, true ) || ( '' !== $status && ! in_array( $status, self::STATUSES, true ) ) ) {
			return new \WP_Error( 'pkmcp_invalid_input', __( 'Only posts and pages with a published, draft, pending or scheduled status can be listed.', 'pookie-mcp' ) );
		}

		$args = array(
			'post_type'           => $post_type,
			'post_status'         => '' === $status ? self::STATUSES : $status,
			'posts_per_page'      => $per_page,
			'paged'               => $page,
			'orderby'             => 'date',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);

		$type        = get_post_type_object( $post_type );
		$sees_others = $type && current_user_can( $type->cap->edit_others_posts );
		$where       = '';

		if ( ! $sees_others ) {
			global $wpdb;

			// WP_Query returns everybody's drafts, pending and scheduled posts
			// for these statuses. Someone who cannot edit other people's
			// content sees only what is published and what they wrote.
			$where = $wpdb->prepare( " AND ( {$wpdb->posts}.post_status = 'publish' OR {$wpdb->posts}.post_author = %d )", get_current_user_id() );
		}

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $input['search'] );

			// Core leaves password-protected bodies out of search only for
			// visitors who are logged out. A match would reveal words from a
			// body the caller is not allowed to read, unless the caller wrote it.
			if ( ! $sees_others ) {
				global $wpdb;

				$where .= $wpdb->prepare( " AND ( {$wpdb->posts}.post_password = '' OR {$wpdb->posts}.post_author = %d )", get_current_user_id() );
			}
		}

		$query = self::scoped_query( $args, $where );
		$posts = array();

		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'read_post', (int) $post->ID ) ) {
				continue;
			}

			$posts[] = array(
				'id'     => (int) $post->ID,
				'title'  => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'status' => (string) $post->post_status,
				'date'   => (string) $post->post_date_gmt,
				'link'   => (string) get_permalink( $post ),
				'author' => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
			);
		}

		return array(
			'page'     => $page,
			'has_more' => $page < (int) $query->max_num_pages,
			'posts'    => $posts,
		);
	}
}
