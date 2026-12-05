<?php
/**
 * The fields an agent may write, and the checks on each.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One definition of title, content, excerpt, terms and featured image.
 *
 * Creating a draft and proposing a change accept the same fields with the same
 * limits, so they are defined once. Two copies of a length limit or a
 * sanitizer drift apart, and the looser one becomes the way in.
 */
final class ContentFields {

	/**
	 * Longest title, in characters.
	 *
	 * @var int
	 */
	const TITLE_MAX = 300;

	/**
	 * Longest content, in characters.
	 *
	 * @var int
	 */
	const CONTENT_MAX = 200000;

	/**
	 * Longest excerpt, in characters.
	 *
	 * @var int
	 */
	const EXCERPT_MAX = 1000;

	/**
	 * Input keys mapped to the post fields they set.
	 *
	 * @var array<string, string>
	 */
	const FIELDS = array(
		'title'   => 'post_title',
		'content' => 'post_content',
		'excerpt' => 'post_excerpt',
	);

	/**
	 * Input keys mapped to the taxonomies they set.
	 *
	 * @var array<string, string>
	 */
	const TAXONOMIES = array(
		'categories' => 'category',
		'tags'       => 'post_tag',
	);

	/**
	 * Schema properties for the writable fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function properties() {
		return array(
			'title'          => array(
				'type'        => 'string',
				'maxLength'   => self::TITLE_MAX,
				'description' => 'Plain text title.',
			),
			'content'        => array(
				'type'        => 'string',
				'maxLength'   => self::CONTENT_MAX,
				'description' => 'Body as blocks or HTML. Scripts, iframes and other unsafe markup are removed.',
			),
			'excerpt'        => array(
				'type'        => 'string',
				'maxLength'   => self::EXCERPT_MAX,
				'description' => 'Plain text excerpt.',
			),
			'categories'     => array(
				'type'        => 'array',
				'items'       => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'maxItems'    => 20,
				'uniqueItems' => true,
				'description' => 'Existing category ids from wp_list_terms. Posts only.',
			),
			'tags'           => array(
				'type'        => 'array',
				'items'       => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'maxItems'    => 20,
				'uniqueItems' => true,
				'description' => 'Existing tag ids from wp_list_terms. Posts only.',
			),
			'featured_image' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => 'An image id from wp_list_media.',
			),
		);
	}

	/**
	 * Sanitized post fields for whichever of title, content and excerpt were sent.
	 *
	 * Content is filtered with `wp_kses_post` whoever the current account is,
	 * so a proposal applied by an administrator who holds `unfiltered_html`
	 * still cannot carry a script written by the agent.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, string> Post field name to value.
	 */
	public static function clean( array $input ) {
		$out = array();

		if ( array_key_exists( 'title', $input ) ) {
			$out['post_title'] = sanitize_text_field( mb_substr( (string) $input['title'], 0, self::TITLE_MAX ) );
		}

		if ( array_key_exists( 'content', $input ) ) {
			$out['post_content'] = wp_kses_post( mb_substr( (string) $input['content'], 0, self::CONTENT_MAX ) );
		}

		if ( array_key_exists( 'excerpt', $input ) ) {
			$out['post_excerpt'] = sanitize_textarea_field( mb_substr( (string) $input['excerpt'], 0, self::EXCERPT_MAX ) );
		}

		return $out;
	}

	/**
	 * Check every term and image reference in the input against a post type.
	 *
	 * Terms must already exist in the right taxonomy, the post type must use
	 * that taxonomy, and the current account must hold that taxonomy's
	 * `assign_terms` capability. The featured image must be an image
	 * attachment the current account can read.
	 *
	 * @param array<string, mixed> $input     Validated input.
	 * @param string               $post_type post or page.
	 * @return true|WP_Error
	 */
	public static function check_references( array $input, $post_type ) {
		foreach ( self::TAXONOMIES as $key => $taxonomy ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}

			$ids = array_map( 'intval', (array) $input[ $key ] );

			if ( count( $ids ) > 20 ) {
				return self::refuse( __( 'At most 20 categories or tags can be set at once.', 'pookie-mcp' ), 'invalid_input' );
			}

			if ( ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				return self::refuse( __( 'Pages do not use categories or tags.', 'pookie-mcp' ), 'invalid_input' );
			}

			$object = get_taxonomy( $taxonomy );

			if ( ! $object || ! current_user_can( $object->cap->assign_terms ) ) {
				return self::refuse( __( 'The account behind this connection cannot assign these terms.', 'pookie-mcp' ), 'capability' );
			}

			foreach ( $ids as $term_id ) {
				$term = get_term( $term_id, $taxonomy );

				if ( ! ( $term instanceof \WP_Term ) ) {
					return self::refuse(
						/* translators: %d: term id */
						sprintf( __( 'There is no category or tag with id %d. Use wp_list_terms to find one.', 'pookie-mcp' ), $term_id ),
						'invalid_input'
					);
				}
			}
		}

		if ( isset( $input['featured_image'] ) ) {
			$image = (int) $input['featured_image'];

			if ( ! post_type_supports( $post_type, 'thumbnail' ) ) {
				return self::refuse( __( 'This type of content has no featured image.', 'pookie-mcp' ), 'invalid_input' );
			}

			$attachment = get_post( $image );

			if ( ! $attachment || 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $image ) || ! current_user_can( 'read_post', $image ) ) {
				return self::refuse( __( 'That featured image is not an image this account can use. Use wp_list_media to find one.', 'pookie-mcp' ), 'invalid_input' );
			}
		}

		return true;
	}

	/**
	 * Attach terms and the featured image to a post.
	 *
	 * @param int                  $post_id Post id.
	 * @param array<string, mixed> $input   Validated input.
	 * @return array<int, string> Input keys that were applied.
	 */
	public static function attach( $post_id, array $input ) {
		$changed = array();

		foreach ( self::TAXONOMIES as $key => $taxonomy ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}

			$ids = array_values( array_map( 'intval', (array) $input[ $key ] ) );
			sort( $ids );

			$current = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			$current = is_wp_error( $current ) ? array() : array_map( 'intval', $current );
			sort( $current );

			if ( $current === $ids ) {
				continue;
			}

			$set = wp_set_object_terms( $post_id, $ids, $taxonomy );

			if ( ! is_wp_error( $set ) ) {
				$changed[] = $key;
			}
		}

		if ( isset( $input['featured_image'] ) && (int) get_post_thumbnail_id( $post_id ) !== (int) $input['featured_image'] ) {
			if ( set_post_thumbnail( $post_id, (int) $input['featured_image'] ) ) {
				$changed[] = 'featured_image';
			}
		}

		return $changed;
	}

	/**
	 * Build a refusal carrying the reason recorded in the audit log.
	 *
	 * @param string $message Plain sentence.
	 * @param string $reason  Machine-readable reason.
	 * @return WP_Error
	 */
	private static function refuse( $message, $reason ) {
		return new WP_Error(
			'capability' === $reason ? 'pkmcp_forbidden' : 'pkmcp_invalid_input',
			$message,
			array(
				'status'      => 'capability' === $reason ? 403 : 400,
				'deny_reason' => $reason,
			)
		);
	}
}
