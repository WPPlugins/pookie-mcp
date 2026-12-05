<?php
/**
 * Tool: wp_propose_update.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities\Write;

use Sovlix\PookieMCP\Abilities\AbstractWrite;
use Sovlix\PookieMCP\Abilities\ContentFields;
use Sovlix\PookieMCP\Abilities\Read\GetPost;
use Sovlix\PookieMCP\Journal\Journal;
use Sovlix\PookieMCP\Policy\Policy;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Proposes a change to an existing post or page.
 *
 * **A call from an assistant never writes to the post.** It becomes a pending
 * proposal, and a person reads the diff in wp-admin and applies or rejects it.
 * Applying runs under that person's own account, after a check that they can
 * edit the post and that it has not changed since the proposal was made.
 *
 * One exception, and it is narrow: a draft that `wp_create_draft` created
 * through the same connection is not live and belongs to nobody else, so a
 * change to it is applied directly, journalled, and can be undone from Activity
 * like any other. Every other post is queued.
 */
class ProposeUpdate extends AbstractWrite {

	/**
	 * Input keys mapped to the post fields they set.
	 *
	 * @var array<string, string>
	 */
	const FIELDS = ContentFields::FIELDS;

	/**
	 * Every input key that changes something.
	 *
	 * @var array<int, string>
	 */
	const CHANGE_KEYS = array( 'title', 'content', 'excerpt', 'categories', 'tags', 'featured_image' );

	/**
	 * Bare tool name.
	 *
	 * @return string
	 */
	public function slug() {
		return 'wp_propose_update';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Propose a change', 'pookie-mcp' );
	}

	/**
	 * Description, written for the agent choosing between tools.
	 *
	 * @return string
	 */
	public function description() {
		return 'Proposes a change to an existing post or page: title, content, excerpt, categories, tags or featured image. A person reviews the proposal in wp-admin and applies or rejects it; nothing changes until then. Returns a proposal_id to check with wp_check_proposal. Changes to a draft this connection created with wp_create_draft are applied directly.';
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
	 * The object type this tool writes.
	 *
	 * @return string
	 */
	public function object_type() {
		return 'post';
	}

	/**
	 * Input shape.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array_merge(
				array( 'id' => self::id( 'The post or page to change.' ) ),
				ContentFields::properties()
			),
			'required'             => array( 'id' ),
			'minProperties'        => 2,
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
				'id'                => array( 'type' => 'integer' ),
				'changed'           => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'edit_link'         => array( 'type' => 'string' ),
				'change_id'         => array( 'type' => 'integer' ),
				'reversible'        => array( 'type' => 'boolean' ),
				'approval_required' => array( 'type' => 'boolean' ),
				'proposal_id'       => array( 'type' => 'integer' ),
				'message'           => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * The requester must be able to read the target before anything is queued.
	 *
	 * Reading, not editing, is the bar for proposing: a contributor can suggest
	 * a fix to a page they cannot edit, and the person who applies it is
	 * checked separately for `edit_post`.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return true|WP_Error
	 */
	public function authorize( array $input ) {
		$id   = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post = $id > 0 ? get_post( $id ) : null;

		// A password-protected body is hidden from an account that cannot edit
		// the post, so a change to it would be written blind. Refused the same
		// way as a post that cannot be read at all.
		$hidden = $post && '' !== $post->post_password && ! current_user_can( 'edit_post', $id );

		if ( ! $post || ! in_array( $post->post_type, self::POST_TYPES, true ) || ! current_user_can( 'read_post', $id ) || $hidden ) {
			return new WP_Error(
				'pkmcp_forbidden',
				__( 'There is no post or page with that id that this account can read.', 'pookie-mcp' ),
				array(
					'status'      => 403,
					'deny_reason' => 'capability',
				)
			);
		}

		if ( array() === array_intersect( self::CHANGE_KEYS, array_keys( $input ) ) ) {
			return new WP_Error(
				'pkmcp_invalid_input',
				__( 'Name at least one thing to change: title, content, excerpt, categories, tags or featured_image.', 'pookie-mcp' ),
				array(
					'status'      => 400,
					'deny_reason' => 'invalid_input',
				)
			);
		}

		$references = ContentFields::check_references( $input, $post->post_type );

		if ( is_wp_error( $references ) ) {
			return $references;
		}

		if ( ! $this->changes_anything( $post, $input ) ) {
			return new WP_Error(
				'pkmcp_nothing_to_change',
				__( 'The post already has these values, so there is nothing to propose.', 'pookie-mcp' ),
				array(
					'status'      => 400,
					'deny_reason' => 'invalid_input',
				)
			);
		}

		return true;
	}

	/**
	 * Whether the input differs from the post in at least one field.
	 *
	 * A proposal identical to the post would ask a person to review and apply
	 * nothing, so it is refused before it reaches the queue.
	 *
	 * @param \WP_Post             $post  Target post.
	 * @param array<string, mixed> $input Validated input.
	 * @return bool
	 */
	private function changes_anything( $post, array $input ) {
		foreach ( ContentFields::clean( $input ) as $field => $value ) {
			if ( $value !== (string) $post->$field ) {
				return true;
			}
		}

		foreach ( ContentFields::TAXONOMIES as $key => $taxonomy ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}

			$ids = array_values( array_map( 'intval', (array) $input[ $key ] ) );
			sort( $ids );

			if ( GetPost::term_ids_of( (int) $post->ID, $taxonomy ) !== $ids ) {
				return true;
			}
		}

		return isset( $input['featured_image'] ) && (int) get_post_thumbnail_id( $post ) !== (int) $input['featured_image'];
	}

	/**
	 * Permission callback handed to core.
	 *
	 * Core runs this only when the change is applied directly, which happens
	 * only for the caller's own draft, so it asks for `edit_post` as well.
	 *
	 * @param mixed $input Raw input.
	 * @return bool
	 */
	public function can( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		return true === $this->authorize( $input ) && $this->is_own_draft( $input );
	}

	/**
	 * Never Allow, whatever was configured. Deny still wins.
	 *
	 * The only change that skips the queue is one to the caller's own draft.
	 *
	 * @param string               $resolved Decision from the policy layers.
	 * @param array<string, mixed> $input    Validated input.
	 * @return string
	 */
	public function decide( $resolved, array $input ) {
		if ( Policy::DENY === $resolved ) {
			return Policy::DENY;
		}

		return $this->is_own_draft( $input ) ? Policy::ALLOW : Policy::ASK;
	}

	/**
	 * Whether the target is a draft this same connection created.
	 *
	 * All of these must hold: the post is still a draft, `wp_create_draft`
	 * created it through the connection making this call (recorded in
	 * protected post meta at creation), the current account is its author,
	 * and the current account can edit it. Anything else, including a draft
	 * an administrator wrote by hand and then edits through Ask Pookie, is
	 * queued as a proposal.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return bool
	 */
	public function is_own_draft( array $input ) {
		$id         = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post       = $id > 0 ? get_post( $id ) : null;
		$user_id    = get_current_user_id();
		$connection = $this->connection_id();

		if ( null === $post || $user_id <= 0 || null === $connection || $connection <= 0 ) {
			return false;
		}

		$created_by = (int) get_post_meta( $id, CreateDraft::CREATED_BY, true );

		return 'draft' === $post->post_status
			&& $created_by === (int) $connection
			&& (int) $post->post_author === $user_id
			&& current_user_can( 'edit_post', $id );
	}

	/**
	 * Apply a proposal a person has accepted, as that person.
	 *
	 * Called only from the Proposals screen, after the proposal has been
	 * claimed and checked for drift. The person's own `edit_post` on the target
	 * is checked again inside `apply()`.
	 *
	 * @param array<string, mixed> $input         The stored, verified arguments.
	 * @param int|null             $connection_id Connection that proposed it.
	 * @return array<string, mixed>|WP_Error
	 */
	public function apply_proposal( array $input, $connection_id ) {
		$clean = $this->validate( $input );

		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		return $this->run_journaled( $clean, $connection_id, 'proposal' );
	}

	/**
	 * Capture everything this tool can change, as it stands now.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|null
	 */
	protected function before_state( $input ) {
		$id   = is_array( $input ) && isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post = $id > 0 ? get_post( $id ) : null;

		if ( ! $post ) {
			return null;
		}

		$state = array();

		foreach ( self::FIELDS as $field ) {
			$state[ $field ] = (string) $post->$field;
		}

		$state['categories']     = GetPost::term_ids_of( $id, 'category' );
		$state['tags']           = GetPost::term_ids_of( $id, 'post_tag' );
		$state['featured_image'] = (int) get_post_thumbnail_id( $id );

		return $state;
	}

	/**
	 * Write the change to the post, as the current account.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	protected function apply( $input ) {
		$input = is_array( $input ) ? $input : array();
		$id    = isset( $input['id'] ) ? (int) $input['id'] : 0;
		$post  = $id > 0 ? get_post( $id ) : null;

		if ( ! $post || ! in_array( $post->post_type, self::POST_TYPES, true ) ) {
			return new WP_Error( 'pkmcp_no_such_post', __( 'That post or page no longer exists.', 'pookie-mcp' ) );
		}

		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error(
				'pkmcp_forbidden',
				__( 'Your account cannot edit that post or page.', 'pookie-mcp' ),
				array(
					'status'      => 403,
					'deny_reason' => 'capability',
				)
			);
		}

		$references = ContentFields::check_references( $input, $post->post_type );

		if ( is_wp_error( $references ) ) {
			return $references;
		}

		$update  = array( 'ID' => $id );
		$changed = array();

		foreach ( ContentFields::clean( $input ) as $field => $value ) {
			if ( $value === (string) $post->$field ) {
				continue;
			}

			$update[ $field ] = $value;
			$changed[]        = (string) array_search( $field, self::FIELDS, true );
		}

		if ( count( $update ) > 1 ) {
			$result = wp_update_post( wp_slash( $update ), true );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$changed = array_merge( $changed, ContentFields::attach( $id, $input ) );

		if ( empty( $changed ) ) {
			return new WP_Error(
				'pkmcp_nothing_to_change',
				__( 'Nothing was different, so nothing was changed.', 'pookie-mcp' )
			);
		}

		return array(
			'id'        => $id,
			'changed'   => $changed,
			'edit_link' => (string) get_edit_post_link( $id, 'raw' ),
		);
	}

	/**
	 * Put a post back the way it was.
	 *
	 * @param array<string, mixed> $entry   Journal row.
	 * @param Journal              $journal Journal.
	 * @return true|WP_Error
	 */
	public static function undo( array $entry, Journal $journal ) {
		$id     = (int) $entry['object_id'];
		$before = $journal->unpack( $entry['before_state'] );

		if ( null === $before ) {
			return new WP_Error(
				'pkmcp_no_before_state',
				__( 'The saved copy of this post is missing or unreadable, so this entry can no longer be undone.', 'pookie-mcp' )
			);
		}

		if ( ! get_post( $id ) ) {
			return new WP_Error(
				'pkmcp_object_gone',
				__( 'That post no longer exists, so there is nothing to put back.', 'pookie-mcp' )
			);
		}

		$fields = array( 'ID' => $id );

		foreach ( self::FIELDS as $field ) {
			if ( isset( $before[ $field ] ) ) {
				$fields[ $field ] = (string) $before[ $field ];
			}
		}

		$restored = wp_update_post( wp_slash( $fields ), true );

		if ( is_wp_error( $restored ) ) {
			return $restored;
		}

		foreach ( ContentFields::TAXONOMIES as $key => $taxonomy ) {
			if ( isset( $before[ $key ] ) && is_object_in_taxonomy( get_post_type( $id ), $taxonomy ) ) {
				wp_set_object_terms( $id, array_map( 'intval', (array) $before[ $key ] ), $taxonomy );
			}
		}

		if ( array_key_exists( 'featured_image', $before ) ) {
			if ( (int) $before['featured_image'] > 0 ) {
				set_post_thumbnail( $id, (int) $before['featured_image'] );
			} else {
				delete_post_thumbnail( $id );
			}
		}

		return true;
	}
}
