<?php
/**
 * Tool: wp_create_draft.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities\Write;

use Sovlix\PookieMCP\Abilities\AbstractWrite;
use Sovlix\PookieMCP\Abilities\ContentFields;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Creates a new draft post or page owned by the calling account.
 *
 * **The status is always draft and the author is always the caller.** Neither
 * is an input, so no argument can publish, schedule or attribute the draft to
 * somebody else. Nothing a draft contains is visible on the site until a
 * person publishes it in the editor.
 */
class CreateDraft extends AbstractWrite {

	/**
	 * Post meta key recording the connection that created a draft.
	 *
	 * @var string
	 */
	const CREATED_BY = '_pkmcp_created_by_connection';

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_create_draft';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Create a draft', 'pookie-mcp' );
	}

	/**
	 * Description, written for the agent choosing between tools.
	 *
	 * @return string
	 */
	public function description() {
		return 'Creates a new draft post or page and returns its id and edit link. It is always saved as a draft owned by this connection; a person publishes it. Use wp_propose_update to change something that already exists.';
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
	 * Creating a draft owned by the agent changes nothing anybody can see, so
	 * it runs without asking unless a person sets it otherwise.
	 *
	 * @return string
	 */
	public function default_policy() {
		return 'allow';
	}

	/**
	 * The object type this tool writes.
	 *
	 * @return string
	 */
	public function object_type() {
		return 'post';
	}

	/**
	 * A second call would make a second draft.
	 *
	 * @return bool
	 */
	protected function repeat_creates_duplicate() {
		return true;
	}

	/**
	 * Input shape.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema() {
		$properties = array_merge(
			array(
				'post_type' => array(
					'type'        => 'string',
					'enum'        => self::POST_TYPES,
					'default'     => 'post',
					'description' => 'post or page. Defaults to post.',
				),
			),
			ContentFields::properties()
		);

		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => array( 'title' ),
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
				'id'         => array( 'type' => 'integer' ),
				'title'      => array( 'type' => 'string' ),
				'status'     => array( 'type' => 'string' ),
				'post_type'  => array( 'type' => 'string' ),
				'edit_link'  => array( 'type' => 'string' ),
				'change_id'  => array( 'type' => 'integer' ),
				'reversible' => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * The caller must be able to create this post type and use every term and
	 * image it names.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return true|WP_Error
	 */
	public function authorize( array $input ) {
		$post_type = isset( $input['post_type'] ) ? (string) $input['post_type'] : 'post';
		$object    = in_array( $post_type, self::POST_TYPES, true ) ? get_post_type_object( $post_type ) : null;

		if ( null === $object ) {
			return new WP_Error(
				'pkmcp_invalid_input',
				__( 'Only posts and pages can be created.', 'pookie-mcp' ),
				array(
					'status'      => 400,
					'deny_reason' => 'invalid_input',
				)
			);
		}

		if ( ! current_user_can( $object->cap->create_posts ) ) {
			return new WP_Error(
				'pkmcp_forbidden',
				__( 'The account behind this connection cannot create that type of content.', 'pookie-mcp' ),
				array(
					'status'      => 403,
					'deny_reason' => 'capability',
				)
			);
		}

		return ContentFields::check_references( $input, $post_type );
	}

	/**
	 * Permission callback handed to core.
	 *
	 * @param mixed $input Raw input.
	 * @return bool
	 */
	public function can( $input = null ) {
		return true === $this->authorize( is_array( $input ) ? $input : array() );
	}

	/**
	 * Create the draft.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$allowed = $this->authorize( $input );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$post_type = isset( $input['post_type'] ) ? (string) $input['post_type'] : 'post';
		$fields    = ContentFields::clean( $input );

		$postarr = array_merge(
			array(
				'post_title'   => '',
				'post_content' => '',
				'post_excerpt' => '',
			),
			$fields,
			array(
				// Fixed, never read from input.
				'post_status' => 'draft',
				'post_type'   => $post_type,
				'post_author' => get_current_user_id(),
			)
		);

		// wp_insert_post() expects slashed data and strips one level itself.
		$id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		ContentFields::attach( (int) $id, $input );

		// Which connection made this draft. Protected meta (leading
		// underscore), never exposed or writable through any tool, and the
		// only thing that lets wp_propose_update change it without a person.
		$connection = $this->connection_id();

		if ( null !== $connection && $connection > 0 ) {
			update_post_meta( (int) $id, self::CREATED_BY, (int) $connection );
		}

		return array(
			'id'        => (int) $id,
			'title'     => (string) get_post_field( 'post_title', $id ),
			'status'    => (string) get_post_status( $id ),
			'post_type' => $post_type,
			'edit_link' => (string) get_edit_post_link( $id, 'raw' ),
		);
	}
}
