<?php
/**
 * Tool: wp_list_media.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities\Read;

use Sovlix\PookieMCP\Abilities\AbstractAbility;

defined( 'ABSPATH' ) || exit;

/**
 * Lists images in the media library, so a draft can use one as its featured
 * image.
 *
 * Images only. No file paths, file names, sizes or upload metadata are
 * returned, and every row is checked with `read_post` for the calling account.
 */
class ListMedia extends AbstractAbility {

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_list_media';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'List images', 'pookie-mcp' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return 'Lists images in the media library, newest first, with id, title, alt text and URL. Use an id as featured_image when creating a draft or proposing a change.';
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
				'search' => self::string( 100, 'Optional title or alt text filter.' ),
				'limit'  => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 50,
					'default' => 20,
				),
				'page'   => array(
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
				'images'   => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'    => array( 'type' => 'integer' ),
							'title' => array( 'type' => 'string' ),
							'alt'   => array( 'type' => 'string' ),
							'url'   => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Query the library.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>
	 */
	public function run( $input ) {
		$input = is_array( $input ) ? $input : array();
		$limit = isset( $input['limit'] ) ? max( 1, min( 50, (int) $input['limit'] ) ) : 20;
		$page  = isset( $input['page'] ) ? max( 1, min( 1000, (int) $input['page'] ) ) : 1;

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image',
			'posts_per_page' => $limit,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $input['search'] );
		}

		$where = '';

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			global $wpdb;

			// As core decides read_post for an attachment: readable when it
			// is attached to nothing, was uploaded by the caller, or belongs
			// to a published post. Narrowing the query keeps the page count
			// from revealing the others.
			$where = $wpdb->prepare(
				" AND ( {$wpdb->posts}.post_parent = 0 OR {$wpdb->posts}.post_author = %d OR EXISTS ( SELECT 1 FROM {$wpdb->posts} AS parent WHERE parent.ID = {$wpdb->posts}.post_parent AND parent.post_status = 'publish' ) )",
				get_current_user_id()
			);
		}

		$query  = self::scoped_query( $args, $where );
		$images = array();

		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'read_post', (int) $post->ID ) ) {
				continue;
			}

			$images[] = array(
				'id'    => (int) $post->ID,
				'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'alt'   => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
				'url'   => (string) wp_get_attachment_url( $post->ID ),
			);
		}

		return array(
			'page'     => $page,
			'has_more' => $page < (int) $query->max_num_pages,
			'images'   => $images,
		);
	}
}
