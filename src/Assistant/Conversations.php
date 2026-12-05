<?php
/**
 * Conversation storage.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Assistant;

use Sovlix\PookieMCP\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * What was said, kept for a stated time and belonging to one person.
 *
 * A conversation about your own site holds drafts, page content and whatever
 * somebody typed while thinking out loud. It is the most personal thing this
 * plugin stores, so three rules apply and each of them has a test:
 *
 * - **It belongs to one person.** Every read and every write is scoped to the
 *   current user, and the id is never enough on its own. Filtering the list
 *   without scoping the fetch would leave the messages readable by guessing a
 *   number
 * - **It does not live forever.** Thirty days by default, measured from the
 *   last thing said rather than from when it opened, so a thread somebody is
 *   still using is never deleted underneath them
 * - **Deleting it deletes all of it.** Rows in both tables, in one call
 */
class Conversations {

	/**
	 * How long a conversation is kept, in days, unless the site says otherwise.
	 *
	 * @var int
	 */
	const DEFAULT_RETENTION_DAYS = 30;

	/**
	 * The retention window in days.
	 *
	 * @return int
	 */
	public static function retention_days() {
		/**
		 * Filters how many days of conversation history are kept.
		 *
		 * Measured from the last message in a conversation, not from when it
		 * started.
		 *
		 * @since 0.9.5
		 *
		 * @param int $days Retention window in days.
		 */
		return (int) apply_filters( 'pkmcp_conversation_retention_days', self::DEFAULT_RETENTION_DAYS );
	}

	/**
	 * Open a conversation.
	 *
	 * @return int Row id, or 0 when nobody is signed in.
	 */
	public function start() {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return 0;
		}

		global $wpdb;

		$now = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert(
			Installer::table( 'conversations' ),
			array(
				'user_id'    => $user_id,
				'title'      => '',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Say something in a conversation.
	 *
	 * @param int    $conversation_id Conversation row id.
	 * @param string $role            'user', 'assistant' or 'tool'.
	 * @param string $content         What was said.
	 * @param array  $meta            Tool calls or anything else worth keeping.
	 * @return int Message row id, or 0 when the conversation is not this person's.
	 */
	public function add( $conversation_id, $role, $content, array $meta = array() ) {
		$conversation = $this->find( $conversation_id );

		if ( null === $conversation ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->insert(
			Installer::table( 'messages' ),
			array(
				'conversation_id' => (int) $conversation_id,
				'role'            => (string) $role,
				'content'         => (string) $content,
				'meta'            => empty( $meta ) ? null : wp_json_encode( $meta ),
				'created_at'      => current_time( 'mysql', true ),
			)
		);

		$id = (int) $wpdb->insert_id;

		$this->touch( (int) $conversation_id, $conversation, $role, $content );

		return $id;
	}

	/**
	 * One conversation, if it belongs to the person asking.
	 *
	 * @param int $conversation_id Conversation row id.
	 * @return array<string, mixed>|null
	 */
	public function find( $conversation_id ) {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return null;
		}

		global $wpdb;

		$table = Installer::table( 'conversations' );

		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE id = %d AND user_id = %d LIMIT 1',
			$table,
			(int) $conversation_id,
			$user_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		return null === $row ? null : $row;
	}

	/**
	 * This person's conversations, most recently used first.
	 *
	 * @param int $limit How many.
	 * @return array<int, array<string, mixed>>
	 */
	public function recent( $limit = 20 ) {
		$user_id = get_current_user_id();

		if ( $user_id <= 0 ) {
			return array();
		}

		global $wpdb;

		$table = Installer::table( 'conversations' );

		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE user_id = %d ORDER BY updated_at DESC LIMIT %d',
			$table,
			$user_id,
			(int) $limit
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Everything said in one conversation, oldest first.
	 *
	 * Scoped through find(), so an id belonging to somebody else returns
	 * nothing rather than their messages.
	 *
	 * @param int $conversation_id Conversation row id.
	 * @return array<int, array<string, mixed>>
	 */
	public function messages( $conversation_id ) {
		if ( null === $this->find( $conversation_id ) ) {
			return array();
		}

		global $wpdb;

		$table = Installer::table( 'messages' );

		$sql = $wpdb->prepare(
			'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id ASC',
			$table,
			(int) $conversation_id
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete a conversation and everything in it.
	 *
	 * @param int $conversation_id Conversation row id.
	 * @return void
	 */
	public function remove( $conversation_id ) {
		if ( null === $this->find( $conversation_id ) ) {
			return;
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->delete( Installer::table( 'messages' ), array( 'conversation_id' => (int) $conversation_id ) );
		$wpdb->delete( Installer::table( 'conversations' ), array( 'id' => (int) $conversation_id ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Thin conversations older than the retention window.
	 *
	 * Runs for the whole site rather than for one person, because it is a cron
	 * job and there is nobody signed in when it runs.
	 *
	 * @param int|null $days Retention window, or null for the configured one.
	 * @return int How many conversations were removed.
	 */
	public function prune( $days = null ) {
		global $wpdb;

		$days   = null === $days ? self::retention_days() : (int) $days;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		$conversations = Installer::table( 'conversations' );
		$messages      = Installer::table( 'messages' );

		$find = $wpdb->prepare( 'SELECT id FROM %i WHERE updated_at < %s', $conversations, $cutoff );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared on the line above; the sniff cannot follow a variable.
		$ids = $wpdb->get_col( $find );

		if ( empty( $ids ) ) {
			return 0;
		}

		$ids = array_map( 'intval', $ids );

		/*
		 * A placeholder per id rather than an imploded list.
		 *
		 * The ids are already integers, so the imploded version was safe. It
		 * was also the one shape in this file a reader had to check rather than
		 * recognise, and the shape that turns into an injection the day
		 * somebody changes what fills the array. `%d` for each one costs a line
		 * and removes the question.
		 */
		$slots = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The interpolation is the placeholder list built directly above, never a value.
		$drop_messages = $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ({$slots})", array_merge( array( $messages ), $ids ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $drop_messages );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The interpolation is the placeholder list built directly above, never a value.
		$drop_conversations = $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$slots})", array_merge( array( $conversations ), $ids ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $drop_conversations );

		return count( $ids );
	}

	/**
	 * Move the clock forward, and name the conversation on the first question.
	 *
	 * A list of threads called "Conversation 4" is a list nobody can use, and
	 * the first thing somebody asked is what they actually remember about it.
	 *
	 * @param int                  $conversation_id Conversation row id.
	 * @param array<string, mixed> $conversation    The row as it was.
	 * @param string               $role            Who spoke.
	 * @param string               $content         What they said.
	 * @return void
	 */
	private function touch( $conversation_id, array $conversation, $role, $content ) {
		global $wpdb;

		$fields = array( 'updated_at' => current_time( 'mysql', true ) );

		if ( 'user' === $role && '' === (string) $conversation['title'] ) {
			$fields['title'] = $this->title_from( $content );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update( Installer::table( 'conversations' ), $fields, array( 'id' => $conversation_id ) );
	}

	/**
	 * A short title from the first question.
	 *
	 * @param string $content What was asked.
	 * @return string
	 */
	private function title_from( $content ) {
		$title = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $content ) ) );

		if ( mb_strlen( $title ) <= 80 ) {
			return $title;
		}

		return rtrim( mb_substr( $title, 0, 77 ) ) . '...';
	}
}
