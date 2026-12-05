<?php
/**
 * Core privacy tools: export and erase a person's conversations.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Privacy;

use Sovlix\PookieMCP\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Wires Ask Pookie conversations into WordPress's own Export and Erase Personal
 * Data tools.
 *
 * A conversation about somebody's own site holds drafts, page content and
 * whatever they typed while thinking out loud. It is the most personal thing
 * this plugin stores, and it is keyed by user id, so a data-subject request can
 * be answered exactly: everything belonging to that email address, and nothing
 * belonging to anybody else.
 *
 * Conversations already expire after thirty days on their own
 * ({@see \Sovlix\PookieMCP\Assistant\Conversations}). This is the on-demand path
 * for the person who does not want to wait for that.
 */
final class PersonalData {

	/**
	 * Identifier for both the exporter and the eraser.
	 *
	 * @var string
	 */
	const KEY = 'pookie-mcp';

	/**
	 * Export/erase group id shown in the report.
	 *
	 * @var string
	 */
	const GROUP = 'pookie-mcp-conversations';

	/**
	 * How many conversations one page of a request handles.
	 *
	 * @var int
	 */
	const PER_PAGE = 50;

	/**
	 * Hook the callbacks in.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'add_eraser' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, mixed> $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public static function add_exporter( $exporters ) {
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'Pookie MCP conversations', 'pookie-mcp' ),
			'callback'               => array( __CLASS__, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, mixed> $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public static function add_eraser( $erasers ) {
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => __( 'Pookie MCP conversations', 'pookie-mcp' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export one page of a person's conversations.
	 *
	 * @param string $email_address The address the request was made for.
	 * @param int    $page          One-based page number.
	 * @return array{data:array<int, array<string, mixed>>, done:bool}
	 */
	public static function export( $email_address, $page = 1 ) {
		$page = max( 1, (int) $page );
		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		global $wpdb;

		$conversations = Installer::table( 'conversations' );
		$messages      = Installer::table( 'messages' );
		$offset        = ( $page - 1 ) * self::PER_PAGE;

		$sql = $wpdb->prepare(
			'SELECT id, title, created_at FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d',
			$conversations,
			(int) $user->ID,
			self::PER_PAGE,
			$offset
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();

		$data = array();

		foreach ( $rows as $row ) {
			$transcript = $wpdb->prepare(
				'SELECT role, content, created_at FROM %i WHERE conversation_id = %d ORDER BY id ASC',
				$messages,
				(int) $row['id']
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
			$lines = $wpdb->get_results( $transcript, ARRAY_A );
			$lines = is_array( $lines ) ? $lines : array();

			$data[] = array(
				'group_id'    => self::GROUP,
				'group_label' => __( 'Pookie MCP conversations', 'pookie-mcp' ),
				'item_id'     => 'conversation-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Title', 'pookie-mcp' ),
						'value' => '' === (string) $row['title'] ? __( 'Untitled', 'pookie-mcp' ) : $row['title'],
					),
					array(
						'name'  => __( 'Started', 'pookie-mcp' ),
						'value' => $row['created_at'],
					),
					array(
						'name'  => __( 'Transcript', 'pookie-mcp' ),
						'value' => self::flatten( $lines ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Erase one page of a person's conversations.
	 *
	 * @param string $email_address The address the request was made for.
	 * @param int    $page          One-based page number.
	 * @return array{items_removed:bool, items_retained:bool, messages:array<int, string>, done:bool}
	 */
	public static function erase( $email_address, $page = 1 ) {
		$page = max( 1, (int) $page );
		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		global $wpdb;

		$conversations = Installer::table( 'conversations' );
		$messages      = Installer::table( 'messages' );

		// Always page one: every erase removes the first PER_PAGE rows still
		// owned by this user, so the set shrinks each call until none remain.
		$sql = $wpdb->prepare(
			'SELECT id FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d',
			$conversations,
			(int) $user->ID,
			self::PER_PAGE
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$ids = $wpdb->get_col( $sql );
		$ids = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		if ( empty( $ids ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$slots = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The interpolation is the placeholder list built directly above, never a value.
		$drop_messages = $wpdb->prepare( "DELETE FROM %i WHERE conversation_id IN ({$slots})", array_merge( array( $messages ), $ids ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $drop_messages );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The interpolation is the placeholder list built directly above, never a value.
		$drop_conversations = $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$slots})", array_merge( array( $conversations ), $ids ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$wpdb->query( $drop_conversations );

		return array(
			'items_removed'  => true,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PER_PAGE,
		);
	}

	/**
	 * One conversation's messages as a single readable block.
	 *
	 * @param array<int, array<string, mixed>> $lines Message rows.
	 * @return string
	 */
	private static function flatten( array $lines ) {
		$out = array();

		foreach ( $lines as $line ) {
			$role = isset( $line['role'] ) ? (string) $line['role'] : 'user';
			$who  = 'assistant' === $role ? __( 'Pookie MCP', 'pookie-mcp' ) : ( 'tool' === $role ? __( 'Tool', 'pookie-mcp' ) : __( 'You', 'pookie-mcp' ) );

			$out[] = sprintf( '[%1$s] %2$s: %3$s', $line['created_at'], $who, (string) $line['content'] );
		}

		return implode( "\n", $out );
	}
}
