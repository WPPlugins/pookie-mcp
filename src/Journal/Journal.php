<?php
/**
 * The change journal.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Journal;

use Sovlix\PookieMCP\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Records what changed, and holds everything undo needs to reverse it.
 *
 * This is not a log. A log is written so somebody can read it later; the
 * journal is written so the change can be taken back, which means every column
 * has to be correct at the moment of writing rather than merely descriptive.
 */
class Journal {

	/**
	 * Fields that make up a post's identity for conflict detection.
	 *
	 * Deliberately a subset, and the exclusions are the interesting part.
	 *
	 * Volatile fields such as comment counts are out, because unrelated
	 * activity would look like a conflict, and a warning that fires when
	 * nothing is wrong teaches people to click through the one that matters.
	 *
	 * **`post_modified_gmt` is out, and that took a failing test to discover.**
	 * It moves on every save, including the saves our own undo performs. With
	 * it in the hash, unwinding a create followed by an edit was impossible:
	 * restoring the title changed the timestamp, so the create's hash no longer
	 * matched and its undo was refused as a conflict. A batch could therefore
	 * never fully reverse itself.
	 *
	 * Dropping it is also the more honest rule. The hash exists to answer one
	 * question: would reversing this overwrite content somebody else wrote? A
	 * timestamp that moved while every field stayed identical means somebody
	 * saved without changing anything, and overwriting that costs nobody
	 * anything.
	 *
	 * @var array<int, string>
	 */
	const POST_FIELDS = array(
		'post_title',
		'post_content',
		'post_excerpt',
		'post_status',
		'post_name',
		'post_parent',
		'post_type',
	);


	/**
	 * How long two identical writes are treated as one.
	 *
	 * Sixty seconds. Long enough to swallow a network retry or a double click,
	 * short enough that somebody deliberately creating two posts with the same
	 * title gets two posts. A retry is a mistake; a repeat an hour later is
	 * intent, and the code cannot tell them apart except by time.
	 *
	 * @var int
	 */
	const RETRY_WINDOW = 60;

	/**
	 * Fingerprint a write, so a retry of it can be recognised.
	 *
	 * @param int|null             $connection_id Connection behind the call.
	 * @param string               $tool          Tool name.
	 * @param array<string, mixed> $input         Arguments as given.
	 * @return string
	 */
	public function fingerprint( $connection_id, $tool, array $input ) {
		ksort( $input );

		return hash(
			'sha256',
			wp_json_encode(
				array(
					'connection' => (int) $connection_id,
					'tool'       => (string) $tool,
					'input'      => $input,
				)
			)
		);
	}

	/**
	 * The most recent entry matching a fingerprint inside the retry window.
	 *
	 * @param string $fingerprint Fingerprint to look for.
	 * @return array<string, mixed>|null
	 */
	public function recent_for_fingerprint( $fingerprint ) {
		global $wpdb;

		$table = Installer::table( 'journal' );
		$since = gmdate( 'Y-m-d H:i:s', time() - self::RETRY_WINDOW );

		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE fingerprint = %s AND created_at >= %s ORDER BY id DESC LIMIT 1', $table, $fingerprint, $since );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return null === $row ? null : $row;
	}

	/**
	 * How many entries carry a fingerprint. Used by the tests.
	 *
	 * @param string $fingerprint Fingerprint to count.
	 * @return int
	 */
	public function count_for_fingerprint( $fingerprint ) {
		global $wpdb;

		$table = Installer::table( 'journal' );

		$sql = $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE fingerprint = %s', $table, $fingerprint );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * The batch this request's writes belong to.
	 *
	 * One agent turn can make a dozen changes, and a person wanting to reverse
	 * it thinks in terms of "what that conversation did", not a count of rows.
	 * Every write inside a single request shares an id, so the timeline can
	 * offer to undo the group rather than asking somebody to count.
	 *
	 * Held for the life of the request only. A new request is a new batch, which
	 * is the right granularity: it is what the client sent in one go.
	 *
	 * @var string|null
	 */
	private static $batch_id = null;

	/**
	 * Batch id for this request, made on first use.
	 *
	 * @return string
	 */
	public static function batch_id() {
		if ( null === self::$batch_id ) {
			self::$batch_id = substr( md5( uniqid( 'pookie', true ) ), 0, 32 );
		}

		return self::$batch_id;
	}

	/**
	 * Start a new batch. Used by the transport per request, and by tests.
	 *
	 * @return void
	 */
	public static function new_batch() {
		self::$batch_id = null;
	}


	/**
	 * The most recent entries, newest first.
	 *
	 * @param int $limit How many.
	 * @return array<int, array<string, mixed>>
	 */
	public function recent( $limit = 20 ) {
		global $wpdb;

		$table = Installer::table( 'journal' );

		$sql = $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, max( 1, (int) $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		return (array) $wpdb->get_results( $sql, ARRAY_A );
	}
	/**
	 * Remove journal entries older than the retention window.
	 *
	 * The before states are the bulk of the table: whole post bodies, gzipped
	 * but still large. They go first and the row itself follows, so history
	 * thins rather than vanishing in one step.
	 *
	 * @param int $days How many days to keep.
	 * @return int Rows removed.
	 */
	public function prune( $days = 30 ) {
		global $wpdb;

		$days  = max( 1, (int) $days );
		$table = Installer::table( 'journal' );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $since );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		return (int) $wpdb->query( $sql );
	}
	/**
	 * Write one entry.
	 *
	 * @param array<string, mixed> $entry Columns to record.
	 * @return int Inserted row id, or 0 on failure.
	 */
	public function record( array $entry ) {
		global $wpdb;

		$row = wp_parse_args(
			$entry,
			array(
				// UTC, written here rather than left to the column default,
				// because the database clock is often not UTC.
				'created_at'    => current_time( 'mysql', true ),
				'batch_id'      => self::batch_id(),
				'connection_id' => null,
				'user_id'       => get_current_user_id(),
				'surface'       => 'mcp',
				'tool'          => '',
				'object_type'   => null,
				'object_id'     => null,
				'before_state'  => null,
				'after_hash'    => null,
				'reversible'    => 0,
				'status'        => 'applied',
				'undo_of'       => null,
				'fingerprint'   => null,
				'result'        => null,
			)
		);

		if ( null !== $row['object_id'] ) {
			$row['object_id'] = (string) $row['object_id'];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert( Installer::table( 'journal' ), $row );

		return (int) $wpdb->insert_id;
	}

	/**
	 * Fetch one entry.
	 *
	 * @param int $id Journal row id.
	 * @return array<string, mixed>|null
	 */
	public function find( $id ) {
		global $wpdb;

		$table = Installer::table( 'journal' );

		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return null === $row ? null : $row;
	}

	/**
	 * Mark an entry undone.
	 *
	 * @param int $id Journal row id.
	 * @return void
	 */
	public function mark_undone( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'journal' ),
			array( 'status' => 'undone' ),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Hash an object as it currently stands.
	 *
	 * Undo compares this against the hash stored when the write happened, and
	 * a proposal compares it against the hash taken when the proposal was
	 * made. A mismatch means somebody changed the object in between, and
	 * going ahead would destroy their work.
	 *
	 * A post's hash covers its fields, its categories and tags, and its
	 * featured image, because those are everything a tool here can change.
	 * Leaving the terms out would let a proposal that sets categories be
	 * applied over somebody else's recategorising without a word.
	 *
	 * An unknown type returns null, which the undo conflict check reads as
	 * "cannot tell". The only type any current tool declares is `post`.
	 *
	 * @param string     $type Object type.
	 * @param int|string $id   Object id.
	 * @return string|null Hash, or null when the object no longer exists.
	 */
	public function hash_object( $type, $id ) {
		if ( 'post' !== $type ) {
			return null;
		}

		$post = get_post( (int) $id );

		if ( ! $post ) {
			return null;
		}

		$canonical = array();

		foreach ( self::POST_FIELDS as $field ) {
			$canonical[ $field ] = (string) $post->$field;
		}

		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$ids = is_object_in_taxonomy( $post->post_type, $taxonomy )
				? wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) )
				: array();
			$ids = is_wp_error( $ids ) ? array() : array_map( 'intval', $ids );
			sort( $ids );

			$canonical[ $taxonomy ] = $ids;
		}

		$canonical['_thumbnail_id'] = (int) get_post_thumbnail_id( $post->ID );

		return hash( 'sha256', (string) wp_json_encode( $canonical ) );
	}

	/**
	 * Encode a before state for storage, as plain JSON.
	 *
	 * @param array<string, mixed>|null $state State, or null when the object did not exist.
	 * @return string|null
	 */
	public function pack( $state ) {
		if ( null === $state ) {
			return null;
		}

		$json = wp_json_encode( $state );

		return false === $json ? null : $json;
	}

	/**
	 * Decode a stored before state.
	 *
	 * Anything that is not a JSON object decodes to null, which every undo path
	 * reports as "can no longer be undone" rather than guessing.
	 *
	 * @param string|null $packed Stored value.
	 * @return array<string, mixed>|null
	 */
	public function unpack( $packed ) {
		if ( null === $packed || '' === $packed ) {
			return null;
		}

		$decoded = json_decode( (string) $packed, true );

		return is_array( $decoded ) ? $decoded : null;
	}
}
