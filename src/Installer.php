<?php
/**
 * Activation, deactivation and schema.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP;

use Sovlix\PookieMCP\Auth\Agent;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and maintains the plugin's own tables and options.
 */
class Installer {

	/**
	 * Schema version, bumped whenever a table changes.
	 *
	 * @var string
	 */
	const SCHEMA_VERSION = '8';

	/**
	 * Option holding the installed schema version.
	 *
	 * @var string
	 */
	const SCHEMA_OPTION = 'pkmcp_schema_version';

	/**
	 * Option holding whether the server answers requests at all.
	 *
	 * @var string
	 */
	const ENABLED_OPTION = 'pkmcp_enabled';

	/**
	 * Run on activation.
	 *
	 * The server is deliberately left switched off. Nothing is reachable from
	 * outside until an administrator turns it on, so installing the plugin can
	 * never be the thing that exposes a site.
	 *
	 * @return void
	 */
	public static function activate() {
		self::load_agent();
		self::install_tables();
		Agent::register_role();

		add_option( self::ENABLED_OPTION, '0' );
		add_option( 'pkmcp_installed_at', current_time( 'mysql', true ) );
		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Run on deactivation.
	 *
	 * Tables and connections survive, because deactivating to troubleshoot
	 * should not destroy the audit trail. Removal happens in uninstall.php.
	 *
	 * The agent role does not survive. With the plugin off, nothing keeps the
	 * agent's Application Passwords to the plugin's own endpoint, so the role
	 * is removed and the account holds no capabilities at all until the
	 * plugin is activated again, which recreates it.
	 *
	 * @return void
	 */
	public static function deactivate() {
		self::load_agent();
		Agent::remove_role();

		// Every event this plugin schedules, and a test holds this list to
		// the ones boot() actually creates. An event left behind fires
		// forever against a callback that no longer exists, and nothing
		// anywhere says so.
		wp_clear_scheduled_hook( 'pkmcp_prune_sessions' );
		wp_clear_scheduled_hook( 'pkmcp_prune_journal' );
		wp_clear_scheduled_hook( 'pkmcp_prune_conversations' );
	}

	/**
	 * Create or update tables if the schema version moved.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::SCHEMA_OPTION ) === self::SCHEMA_VERSION ) {
			return;
		}

		self::install_tables();
		Agent::register_role();
		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Load the agent class when the autoloader is not running yet.
	 *
	 * The activation hook runs before `plugins_loaded`, so the autoloader this
	 * plugin registers there has not been set up.
	 *
	 * @return void
	 */
	private static function load_agent() {
		if ( ! class_exists( Agent::class, false ) ) {
			require_once __DIR__ . '/Auth/Agent.php';
		}
	}

	/**
	 * Recreate anything missing, without touching what is there.
	 *
	 * The Health screen offers this as a button when a table has gone. dbDelta
	 * adds what is absent and leaves existing tables and their rows alone, so
	 * pressing it on a healthy site does nothing at all, which is exactly what
	 * a repair button should do when there is nothing to repair.
	 *
	 * @return void
	 */
	public static function repair() {
		self::install_tables();
		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Apply the schema through dbDelta.
	 *
	 * @return void
	 */
	private static function install_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$prefix  = $wpdb->prefix . 'pkmcp_';

		// dbDelta is whitespace sensitive: two spaces after PRIMARY KEY, one
		// space after KEY, and no backticks around the table name.
		$connections = "CREATE TABLE {$prefix}connections (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			label varchar(191) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT 'agent',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			profile varchar(32) NOT NULL DEFAULT 'read',
			read_only tinyint(1) NOT NULL DEFAULT 1,
			allowed_tools longtext DEFAULT NULL,
			policies longtext DEFAULT NULL,
			client_name varchar(191) DEFAULT NULL,
			app_password_uuid varchar(36) DEFAULT NULL,
			status varchar(12) NOT NULL DEFAULT 'active',
			last_used_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY app_password_uuid (app_password_uuid),
			KEY user_id (user_id),
			KEY status (status)
		) {$charset};";

		$audit = "CREATE TABLE {$prefix}audit (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			connection_id bigint(20) unsigned DEFAULT NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			client_name varchar(191) DEFAULT NULL,
			tool varchar(100) DEFAULT NULL,
			outcome varchar(12) NOT NULL DEFAULT 'success',
			deny_reason varchar(64) DEFAULT NULL,
			object_type varchar(32) DEFAULT NULL,
			object_id varchar(191) DEFAULT NULL,
			duration_ms int(10) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY connection_id (connection_id),
			KEY outcome (outcome)
		) {$charset};";

		$sessions = "CREATE TABLE {$prefix}sessions (
			id varchar(64) NOT NULL,
			connection_id bigint(20) unsigned NOT NULL DEFAULT 0,
			protocol varchar(20) NOT NULL DEFAULT '',
			client_name varchar(191) DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_seen_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY last_seen_at (last_seen_at)
		) {$charset};";

		// The journal is the recovery foundation, not a log. Every column here
		// exists because undo, the conflict check or attribution needs it.
		//
		// `surface` is present from the first row because one action layer
		// serves both MCP and the assistant (D16). Adding it later would leave
		// every row written before the assistant shipped unattributable.
		$journal = "CREATE TABLE {$prefix}journal (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			batch_id varchar(64) DEFAULT NULL,
			connection_id bigint(20) unsigned DEFAULT NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			surface varchar(16) NOT NULL DEFAULT 'mcp',
			tool varchar(100) NOT NULL DEFAULT '',
			object_type varchar(32) DEFAULT NULL,
			object_id varchar(191) DEFAULT NULL,
			before_state longtext DEFAULT NULL,
			after_hash char(64) DEFAULT NULL,
			reversible tinyint(1) NOT NULL DEFAULT 0,
			status varchar(12) NOT NULL DEFAULT 'applied',
			undo_of bigint(20) unsigned DEFAULT NULL,
			fingerprint char(64) DEFAULT NULL,
			result longtext DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY batch_id (batch_id),
			KEY object (object_type,object_id),
			KEY status (status),
			KEY fingerprint (fingerprint,created_at)
		) {$charset};";

		// An approval is a proposal a human has not answered yet. The
		// arguments are stored here rather than re-sent, and hashed, because an
		// approval that can be edited after the human reads it is permission to
		// do something they never saw.
		$approvals = "CREATE TABLE {$prefix}approvals (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			expires_at datetime NOT NULL,
			connection_id bigint(20) unsigned DEFAULT NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			client_name varchar(191) DEFAULT NULL,
			surface varchar(16) NOT NULL DEFAULT 'mcp',
			tool varchar(100) NOT NULL DEFAULT '',
			summary text DEFAULT NULL,
			arguments longtext DEFAULT NULL,
			arguments_hash char(64) NOT NULL DEFAULT '',
			subject_type varchar(32) DEFAULT NULL,
			subject_id varchar(191) DEFAULT NULL,
			subject_hash char(64) DEFAULT NULL,
			status varchar(12) NOT NULL DEFAULT 'pending',
			decided_at datetime DEFAULT NULL,
			decided_by bigint(20) unsigned DEFAULT NULL,
			change_id bigint(20) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY expires_at (expires_at)
		) {$charset};";

		// What was said in Ask Pookie. Separate from the journal on purpose: the
		// journal records what changed and how to put it back, and this records
		// what somebody typed. They have different retention windows, different
		// privacy weight and different reasons to exist.
		$conversations = "CREATE TABLE {$prefix}conversations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(191) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id,updated_at),
			KEY updated_at (updated_at)
		) {$charset};";

		$messages = "CREATE TABLE {$prefix}messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			role varchar(16) NOT NULL DEFAULT 'user',
			content longtext DEFAULT NULL,
			meta longtext DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id,id)
		) {$charset};";

		dbDelta( $conversations );
		dbDelta( $messages );
		dbDelta( $approvals );
		dbDelta( $journal );
		dbDelta( $connections );
		dbDelta( $audit );
		dbDelta( $sessions );
	}

	/**
	 * Fully qualified name of one of our tables.
	 *
	 * @param string $name Table name without prefix, for example 'audit'.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'pkmcp_' . $name;
	}
}
