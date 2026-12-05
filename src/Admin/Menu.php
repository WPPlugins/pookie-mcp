<?php
/**
 * Admin screens.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Admin;

use Sovlix\PookieMCP\Approval\Approvals;
use Sovlix\PookieMCP\Auth\Connection;
use Sovlix\PookieMCP\Policy\Policy;
use Sovlix\PookieMCP\Policy\Profiles;
use Sovlix\PookieMCP\Journal\Diff;
use Sovlix\PookieMCP\Journal\Journal;
use Sovlix\PookieMCP\Auth\Agent;
use Sovlix\PookieMCP\Auth\ConnectionRepository;
use Sovlix\PookieMCP\Journal\Undo;
use Sovlix\PookieMCP\Setup\Clients;
use Sovlix\PookieMCP\Health\Registry as HealthRegistry;
use Sovlix\PookieMCP\Health\Report;
use Sovlix\PookieMCP\Installer;
use Sovlix\PookieMCP\Plugin;
use Sovlix\PookieMCP\Privacy\Statement;
use Sovlix\PookieMCP\Assistant\Assistant;
use Sovlix\PookieMCP\Assistant\Context;
use Sovlix\PookieMCP\Assistant\Conversations;
use Sovlix\PookieMCP\Assistant\CoreModel;
use Sovlix\PookieMCP\Assistant\LocalConnection;
use Sovlix\PookieMCP\Assistant\Turn;
use Sovlix\PookieMCP\Setup\Wizard;

defined( 'ABSPATH' ) || exit;

/**
 * The admin screens and every form handler behind them.
 *
 * Every handler checks a nonce and `manage_options` before reading input.
 * Handlers that create the agent account, or issue or revoke an Application
 * Password, also require `create_users`, because they create or arm a user
 * account.
 */
class Menu {

	/**
	 * Menu slug.
	 *
	 * @var string
	 */
	const SLUG = 'pookie-mcp';

	/**
	 * Capability required for every screen here.
	 *
	 * @var string
	 */
	const CAP = 'manage_options';

	/**
	 * Hook the admin.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_pkmcp_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_pkmcp_create_agent', array( $this, 'handle_create_agent' ) );
		add_action( 'admin_post_pkmcp_create_connection', array( $this, 'handle_create_connection' ) );
		add_action( 'admin_post_pkmcp_revoke', array( $this, 'handle_revoke' ) );
		add_action( 'admin_post_pkmcp_apply_proposal', array( $this, 'handle_apply' ) );
		add_action( 'admin_post_pkmcp_reject_proposal', array( $this, 'handle_reject' ) );
		add_action( 'admin_post_pkmcp_undo', array( $this, 'handle_undo' ) );
		add_action( 'admin_post_pkmcp_save_permissions', array( $this, 'handle_save_permissions' ) );
		add_action( 'admin_post_pkmcp_undo_batch', array( $this, 'handle_undo_batch' ) );
		add_action( 'admin_post_pkmcp_save_profile', array( $this, 'handle_save_profile' ) );
		add_action( 'admin_post_pkmcp_health_recheck', array( $this, 'handle_recheck' ) );
		add_action( 'admin_post_pkmcp_fix_tables', array( $this, 'handle_fix_tables' ) );
		add_action( 'admin_post_pkmcp_setup_next', array( $this, 'handle_setup_next' ) );
		add_action( 'admin_post_pkmcp_setup_agent', array( $this, 'handle_setup_agent' ) );
		add_action( 'admin_post_pkmcp_setup_skip', array( $this, 'handle_setup_skip' ) );
		add_action( 'admin_post_pkmcp_ask', array( $this, 'handle_ask' ) );
		add_action( 'admin_post_pkmcp_assistant_profile', array( $this, 'handle_assistant_profile' ) );
		add_action( 'wp_ajax_pkmcp_first_call', array( $this, 'handle_first_call' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Load the stylesheet on our screens only.
	 *
	 * Never globally. A utility framework loaded across all of wp-admin is how
	 * a plugin gets uninstalled, and the prefix protects other plugins from us
	 * rather than us from them.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}

		$css = PKMCP_PATH . 'assets/css/pookie-mcp.css';

		if ( is_readable( $css ) ) {
			wp_enqueue_style(
				'pookie-mcp-admin',
				PKMCP_URL . 'assets/css/pookie-mcp.css',
				array(),
				(string) filemtime( $css )
			);
		}

		// Core's diff table styles, for the full change on a proposal.
		if ( false !== strpos( (string) $hook, self::SLUG . '-proposals' ) ) {
			wp_enqueue_style( 'revisions' );
		}

		// Shared behaviour, on every one of our screens. It replaces the inline
		// onclick attributes that a content security policy would have killed
		// without a word.
		$this->enqueue_script_for( $hook, self::SLUG, 'admin' );

		$this->enqueue_script_for( $hook, self::SLUG . '-health', 'health' );
		$this->enqueue_script_for( $hook, self::SLUG . '-ask', 'chat' );

		if ( $this->enqueue_script_for( $hook, self::SLUG . '-setup', 'wizard' ) ) {
			wp_localize_script(
				'pookie-mcp-wizard',
				'pkmcpSetup',
				array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) )
			);
		}
	}

	/**
	 * Load one script, on one screen.
	 *
	 * @param string $hook   Current admin page hook.
	 * @param string $screen Page slug the script belongs to.
	 * @param string $name   Script file name without its extension.
	 * @return bool Whether it was enqueued.
	 */
	private function enqueue_script_for( $hook, $screen, $name ) {
		if ( false === strpos( (string) $hook, $screen ) ) {
			return false;
		}

		$path = PKMCP_PATH . 'assets/js/' . $name . '.js';

		if ( ! is_readable( $path ) ) {
			return false;
		}

		wp_enqueue_script(
			'pookie-mcp-' . $name,
			PKMCP_URL . 'assets/js/' . $name . '.js',
			array(),
			(string) filemtime( $path ),
			true
		);

		return true;
	}

	/**
	 * Run the checks again, all of them or one.
	 *
	 * @return void
	 */
	public function handle_recheck() {
		$this->guard( 'pkmcp_health_recheck' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$only = isset( $_POST['check'] ) ? sanitize_key( wp_unslash( $_POST['check'] ) ) : '';

		( new HealthRegistry() )->run_and_store( '' === $only ? array() : array( $only ) );

		$this->back( self::SLUG . '-health', 'rechecked' );
	}

	/**
	 * Recreate any missing tables.
	 *
	 * @return void
	 */
	public function handle_fix_tables() {
		$this->guard( 'pkmcp_fix_tables' );

		Installer::repair();

		( new HealthRegistry() )->run_and_store( array( 'tables' ) );

		$this->back( self::SLUG . '-health', 'tables' );
	}

	/**
	 * Register the menu pages.
	 *
	 * @return void
	 */
	public function add_menu() {
		$main = add_menu_page(
			__( 'Pookie MCP', 'pookie-mcp' ),
			__( 'Pookie MCP', 'pookie-mcp' ),
			self::CAP,
			self::SLUG,
			array( $this, 'render_connections' ),
			'dashicons-rest-api',
			76
		);

		// Before the admin header is printed, which is the last moment a
		// redirect can still be sent.
		add_action( 'load-' . $main, array( $this, 'route_first_visit' ) );

		add_submenu_page(
			self::SLUG,
			__( 'Connections', 'pookie-mcp' ),
			__( 'Connections', 'pookie-mcp' ),
			self::CAP,
			self::SLUG,
			array( $this, 'render_connections' )
		);

		// Directly under Connections, because asking is the thing most people
		// come here to do once they are connected.
		add_submenu_page(
			self::SLUG,
			__( 'Ask Pookie', 'pookie-mcp' ),
			__( 'Ask Pookie', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-ask',
			array( $this, 'render_chat' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'History', 'pookie-mcp' ),
			__( 'History', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-history',
			array( $this, 'render_history' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Proposals', 'pookie-mcp' ),
			$this->proposals_menu_title(),
			self::CAP,
			self::SLUG . '-proposals',
			array( $this, 'render_proposals' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Activity', 'pookie-mcp' ),
			__( 'Activity', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-activity',
			array( $this, 'render_activity' )
		);

		add_submenu_page(
			self::SLUG,
			__( 'Health', 'pookie-mcp' ),
			__( 'Health', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-health',
			array( $this, 'render_health' )
		);

		// Last, and visible rather than hidden behind a link. "Nothing is sent
		// anywhere without you asking for it" is the claim this plugin is sold
		// on, and a claim somebody cannot go and check is marketing.
		add_submenu_page(
			self::SLUG,
			__( 'Privacy', 'pookie-mcp' ),
			__( 'Privacy', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-privacy',
			array( $this, 'render_privacy' )
		);

		// Setup has no menu row of its own. It is where a first-time visitor
		// lands, and a permanent "Setup" item beside the real screens would
		// suggest there is something still unfinished long after there is not.
		$setup = add_submenu_page(
			'',
			__( 'Set up Pookie MCP', 'pookie-mcp' ),
			__( 'Set up Pookie MCP', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-setup',
			array( $this, 'render_setup' )
		);

		// Reachable from a connection row, not from the menu, because a
		// permissions screen with no connection chosen has nothing to show.
		$permissions = add_submenu_page(
			'',
			__( 'Permissions', 'pookie-mcp' ),
			__( 'Permissions', 'pookie-mcp' ),
			self::CAP,
			self::SLUG . '-permissions',
			array( $this, 'render_permissions' )
		);

		// A page with no menu row has no title core can find, so it is named
		// here. Without it the browser tab is blank and core passes null on.
		$titles = array(
			$setup       => __( 'Set up Pookie MCP', 'pookie-mcp' ),
			$permissions => __( 'Permissions', 'pookie-mcp' ),
		);

		foreach ( $titles as $hook => $text ) {
			if ( ! $hook ) {
				continue;
			}

			add_action(
				'load-' . $hook,
				static function () use ( $text ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads the page title from this global, and a page without a menu row has no other way to set it.
					$GLOBALS['title'] = $text;
				}
			);
		}
	}

	/**
	 * Send a first-time visitor to setup.
	 *
	 * Runs on the page's load hook. Doing this while the page renders is too
	 * late: the admin header has already been sent, the redirect fails, and
	 * the visitor sees an empty screen.
	 *
	 * @return void
	 */
	public function route_first_visit() {
		if ( current_user_can( self::CAP ) && ! Wizard::has_been_completed() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '-setup' ) );
			exit;
		}
	}

	/**
	 * Turn the server on or off.
	 *
	 * @return void
	 */
	public function handle_save() {
		$this->guard( 'pkmcp_save' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$enabled = isset( $_POST['pkmcp_enabled'] ) ? '1' : '0';

		// Turning the server on is as sensitive as creating a connection.
		// Turning it off is always allowed, so any administrator can stop it.
		if ( '1' === $enabled && ! current_user_can( 'create_users' ) ) {
			wp_die( esc_html__( 'Your account cannot create user accounts, so it cannot manage Pookie MCP connections.', 'pookie-mcp' ) );
		}
		update_option( Installer::ENABLED_OPTION, $enabled );

		$this->back( self::SLUG, 'saved' );
	}

	/**
	 * Create the agent account.
	 *
	 * @return void
	 */
	public function handle_create_agent() {
		$this->guard_users( 'pkmcp_create_agent' );

		$agent = Agent::create();

		$this->back( self::SLUG, is_wp_error( $agent ) ? 'agent_failed' : 'agent_created' );
	}

	/**
	 * Create a connection for one client, with a new Application Password.
	 *
	 * @return void
	 */
	public function handle_create_connection() {
		$this->guard_users( 'pkmcp_create_connection' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard_users() at the top of this handler, which PHPCS cannot follow.
		$client  = isset( $_POST['client'] ) ? sanitize_key( wp_unslash( $_POST['client'] ) ) : '';
		$profile = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$created = $this->make_connection( $client, $profile );

		$this->back( self::SLUG, is_wp_error( $created ) ? 'connection_failed' : 'connection_created' );
	}

	/**
	 * Create a connection and hold its password for one display.
	 *
	 * The password is kept for two minutes in a transient keyed to the
	 * administrator who made it, and deleted the first time it is shown. It
	 * is never put in a URL, where it would land in server logs and browser
	 * history, and never in the connections table.
	 *
	 * @param string $client  Client id.
	 * @param string $profile Profile slug.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function make_connection( $client, $profile ) {
		$found   = Clients::find( $client );
		$found   = null === $found ? Clients::find( 'other' ) : $found;
		$profile = Profiles::exists( $profile ) ? $profile : Profiles::DEFAULT_PROFILE;

		$created = ( new ConnectionRepository() )->create( $found['name'], $profile );

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		set_transient(
			'pkmcp_new_connection_' . get_current_user_id(),
			array(
				'id'       => $created['id'],
				'client'   => $found['id'],
				'username' => $created['username'],
				'password' => $created['password'],
			),
			2 * MINUTE_IN_SECONDS
		);

		return $created;
	}

	/**
	 * Take the one-time connection details, if there are any.
	 *
	 * @return array<string, mixed>|null
	 */
	private function take_new_connection() {
		$key   = 'pkmcp_new_connection_' . get_current_user_id();
		$fresh = get_transient( $key );

		if ( ! is_array( $fresh ) ) {
			return null;
		}

		delete_transient( $key );

		return $fresh;
	}

	/**
	 * Revoke a connection: delete its Application Password and mark it revoked.
	 *
	 * @return void
	 */
	public function handle_revoke() {
		$this->guard_users( 'pkmcp_revoke' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard_users() at the top of this handler, which PHPCS cannot follow.
		$id = isset( $_POST['connection_id'] ) ? absint( wp_unslash( $_POST['connection_id'] ) ) : 0;

		$done = $id > 0 && ( new ConnectionRepository() )->revoke( $id );

		$this->back( self::SLUG, $done ? 'revoked' : 'error' );
	}

	/**
	 * Menu title carrying a count of what is waiting.
	 *
	 * @return string
	 */
	private function proposals_menu_title() {
		$waiting = ( new Approvals() )->pending_count();

		if ( 0 === $waiting ) {
			return __( 'Proposals', 'pookie-mcp' );
		}

		return sprintf(
			/* translators: %s: number of proposals waiting */
			__( 'Proposals %s', 'pookie-mcp' ),
			'<span class="awaiting-mod"><span class="pending-count">' . esc_html( number_format_i18n( $waiting ) ) . '</span></span>'
		);
	}

	/**
	 * Apply a proposal, as the person signed in.
	 *
	 * @return void
	 */
	public function handle_apply() {
		$this->guard( 'pkmcp_apply_proposal' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$id = isset( $_POST['proposal_id'] ) ? absint( wp_unslash( $_POST['proposal_id'] ) ) : 0;

		$result = ( new Approvals() )->apply( $id );

		if ( is_wp_error( $result ) ) {
			set_transient( 'pkmcp_proposal_error_' . get_current_user_id(), $result->get_error_message(), 60 );
		}

		$this->back( self::SLUG . '-proposals', is_wp_error( $result ) ? 'error' : 'applied' );
	}

	/**
	 * Reject a proposal.
	 *
	 * @return void
	 */
	public function handle_reject() {
		$this->guard( 'pkmcp_reject_proposal' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$id = isset( $_POST['proposal_id'] ) ? absint( wp_unslash( $_POST['proposal_id'] ) ) : 0;

		$result = ( new Approvals() )->deny( $id );

		$this->back( self::SLUG . '-proposals', is_wp_error( $result ) ? 'error' : 'rejected' );
	}

	/**
	 * Undo one change from the Activity screen or a conversation.
	 *
	 * @return void
	 */
	public function handle_undo() {
		$this->guard( 'pkmcp_undo' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$id  = isset( $_POST['change_id'] ) ? absint( wp_unslash( $_POST['change_id'] ) ) : 0;
		$got = isset( $_POST['return_to'] ) ? absint( wp_unslash( $_POST['return_to'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = ( new Undo() )->undo( $id );

		if ( is_wp_error( $result ) ) {
			set_transient( 'pkmcp_undo_error_' . get_current_user_id(), $result->get_error_message(), 60 );
		}

		// Undo pressed in a conversation comes back to that conversation.
		if ( $got > 0 ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'         => self::SLUG . '-ask',
						'conversation' => $got,
						'notice'       => is_wp_error( $result ) ? 'undo_failed' : 'undone',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		$this->back( self::SLUG . '-activity', is_wp_error( $result ) ? 'undo_failed' : 'undone' );
	}

	/**
	 * Proposals screen.
	 *
	 * @return void
	 */
	public function render_proposals() {
		$this->require_cap();

		$approvals = new Approvals();
		$pending   = $approvals->pending();
		$error     = get_transient( 'pkmcp_proposal_error_' . get_current_user_id() );

		if ( $error ) {
			delete_transient( 'pkmcp_proposal_error_' . get_current_user_id() );
		}

		require PKMCP_PATH . 'src/Admin/views/proposals.php';
	}

	/**
	 * Activity screen.
	 *
	 * @return void
	 */
	public function render_activity() {
		$this->require_cap();

		$journal = new Journal();
		$changes = $journal->recent( 50 );
		$prompts = self::starter_prompts();

		$labels = $this->tool_labels();
		$error  = get_transient( 'pkmcp_undo_error_' . get_current_user_id() );

		if ( $error ) {
			delete_transient( 'pkmcp_undo_error_' . get_current_user_id() );
		}

		require PKMCP_PATH . 'src/Admin/views/activity.php';
	}


	/**
	 * Reverse everything one agent turn did.
	 *
	 * A person thinks in terms of "undo what that conversation did", not a row
	 * count, which is what the batch id is for.
	 *
	 * @return void
	 */
	public function handle_undo_batch() {
		$this->guard( 'pkmcp_undo_batch' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$batch = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '';

		if ( '' === $batch ) {
			$this->back( self::SLUG . '-activity', 'undo_failed' );
		}

		$outcome = ( new Undo() )->undo_batch( $batch );

		if ( $outcome['skipped'] > 0 ) {
			// Partial is reported, never hidden.
			set_transient(
				'pkmcp_undo_error_' . get_current_user_id(),
				sprintf(
					/* translators: %d: how many could not be reversed */
					_n(
						'%d change was not put back, because it was edited since or your account cannot change it.',
						'%d changes were not put back, because they were edited since or your account cannot change them.',
						$outcome['skipped'],
						'pookie-mcp'
					),
					$outcome['skipped']
				),
				60
			);

			$this->back( self::SLUG . '-activity', 'undo_failed' );
		}

		$this->back( self::SLUG . '-activity', 'undone' );
	}
	/**
	 * Permissions screen for one connection.
	 *
	 * @return void
	 */
	public function render_permissions() {
		$this->require_cap();

		global $wpdb;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
		$connection_id = isset( $_GET['connection'] ) ? absint( wp_unslash( $_GET['connection'] ) ) : 0;

		$table = Installer::table( 'connections' );

		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $connection_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		$connection = null === $row ? null : new Connection( $row );
		$abilities  = Plugin::instance()->abilities()->all();

		require PKMCP_PATH . 'src/Admin/views/permissions.php';
	}

	/**
	 * Save per-tool permissions for one connection.
	 *
	 * @return void
	 */
	public function handle_save_permissions() {
		$this->guard_users( 'pkmcp_save_permissions' );

		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$connection_id = isset( $_POST['connection_id'] ) ? absint( wp_unslash( $_POST['connection_id'] ) ) : 0;
		// Every value is a tool's answer key. Policy::merge() also sanitises
		// each tool name and drops anything that is not a known tool with an
		// answer that tool offers.
		$submitted = isset( $_POST['policy'] ) && is_array( $_POST['policy'] ) ? map_deep( wp_unslash( $_POST['policy'] ), 'sanitize_key' ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$row      = ( new ConnectionRepository() )->row( $connection_id );
		$existing = is_array( $row ) && ! empty( $row['policies'] ) ? json_decode( (string) $row['policies'], true ) : array();
		$policies = Policy::merge( is_array( $existing ) ? $existing : array(), (array) $submitted );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
		$wpdb->update(
			Installer::table( 'connections' ),
			array( 'policies' => empty( $policies ) ? null : (string) wp_json_encode( $policies ) ),
			array( 'id' => $connection_id )
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => self::SLUG . '-permissions',
					'connection' => $connection_id,
					'notice'     => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);

		exit;
	}
	/**
	 * Connections screen.
	 *
	 * @return void
	 */
	public function render_connections() {
		$this->require_cap();

		// A first-time visitor was already sent to setup by
		// route_first_visit(), before anything was printed.

		global $wpdb;

		$table = Installer::table( 'connections' );

		// External assistants only. Ask Pookie has its own screen, and the
		// health self-test exists for a few hundred milliseconds.
		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s ORDER BY id DESC LIMIT 100', $table, ConnectionRepository::AGENT );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared on the line above; the sniff cannot follow a variable.
		$connections = $wpdb->get_results( $sql, ARRAY_A );

		$enabled   = Plugin::instance()->is_enabled();
		$endpoint  = rest_url( 'pookie-mcp/v1/mcp' );
		$agent     = Agent::find();
		$can_users = current_user_can( 'create_users' );
		$app_ready = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
		$fresh     = $this->take_new_connection();

		require PKMCP_PATH . 'src/Admin/views/connections.php';
	}

	/**
	 * History screen.
	 *
	 * @return void
	 */
	public function render_history() {
		$this->require_cap();

		global $wpdb;

		$table = Installer::table( 'audit' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
		$outcome = isset( $_GET['outcome'] ) ? sanitize_text_field( wp_unslash( $_GET['outcome'] ) ) : '';
		$outcome = in_array( $outcome, array( 'success', 'denied', 'error' ), true ) ? $outcome : '';

		if ( '' === $outcome ) {
			$sql = $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 200', $table );
		} else {
			$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE outcome = %s ORDER BY id DESC LIMIT 200', $table, $outcome );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared on the line above; the sniff cannot follow a variable.
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		$totals = $wpdb->prepare( 'SELECT outcome, COUNT(*) AS total FROM %i GROUP BY outcome', $table );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared on the line above; the sniff cannot follow a variable.
		$counts = $wpdb->get_results( $totals, ARRAY_A );

		$labels = $this->tool_labels();

		require PKMCP_PATH . 'src/Admin/views/history.php';
	}

	/**
	 * Refuse anyone without the capability.
	 *
	 * @return void
	 */
	private function require_cap() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Your account cannot manage Pookie MCP.', 'pookie-mcp' ) );
		}
	}

	/**
	 * Check nonce and capability for a form post.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function guard( $action ) {
		check_admin_referer( $action );
		$this->require_cap();
	}

	/**
	 * Check nonce, `manage_options` and `create_users` for a form post.
	 *
	 * Used by every handler that creates the agent account, issues or
	 * revokes one of its Application Passwords, or changes what a connection
	 * may do. Widening a connection is as sensitive as creating one.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function guard_users( $action ) {
		$this->guard( $action );

		if ( ! current_user_can( 'create_users' ) ) {
			wp_die( esc_html__( 'Your account cannot create user accounts, so it cannot manage Pookie MCP connections.', 'pookie-mcp' ) );
		}
	}

	/**
	 * Render the setup flow.
	 *
	 * @return void
	 */
	public function render_setup() {
		$this->require_cap();

		$wizard = new Wizard();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
		$step = $wizard->step( isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '' );

		$state   = $wizard->state();
		$context = array();

		if ( Wizard::CHECK === $step ) {
			$registry = new HealthRegistry();
			$last     = $registry->last();

			// The check runs the moment somebody arrives, which is why the old
			// Welcome screen could be deleted. A result from the last few
			// minutes is reused, so stepping back and forward does not make
			// them wait through it twice.
			if ( null === $last || ( time() - $last['at'] ) > 5 * MINUTE_IN_SECONDS ) {
				$registry->run_and_store();
				$last = $registry->last();
			}

			// Nothing stored even after a run means there were no checks to
			// run. An empty list reads as ready rather than as a fatal error.
			$last = null === $last ? array(
				'at'      => time(),
				'results' => array(),
			) : $last;

			$context['checks'] = $last['results'];
			$context['ready']  = true;

			foreach ( $registry->all() as $id => $check ) {
				if ( isset( $context['checks'][ $id ] ) && 'fail' === $context['checks'][ $id ]['status'] && $check->is_required() ) {
					$context['ready'] = false;
					break;
				}
			}
		}

		if ( Wizard::AGENT === $step ) {
			$context['agent']     = Agent::find();
			$context['can_users'] = current_user_can( 'create_users' );
			$context['continue']  = null !== $context['agent'];
		}

		if ( Wizard::CONNECT === $step ) {
			// Showing a step changes nothing. The server is switched on by the
			// nonce-checked form that moves the wizard here.
			$context['address']   = rest_url( 'pookie-mcp/v1/mcp' );
			$context['fresh']     = $this->take_new_connection();
			$context['agent']     = Agent::find();
			$context['can_users'] = current_user_can( 'create_users' );
			$context['app_ready'] = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
			$context['made']      = ! empty( $state['connection_id'] );
		}

		if ( Wizard::DONE === $step ) {
			Wizard::mark_completed();

			$context['prompts']     = self::starter_prompts();
			$context['watch_nonce'] = wp_create_nonce( 'pkmcp_first_call' );
			$context['since']       = isset( $state['started_at'] ) ? (int) $state['started_at'] : ( time() - HOUR_IN_SECONDS );
		}

		require PKMCP_PATH . 'src/Admin/views/wizard/shell.php';
	}

	/**
	 * Five things to try, easy to ambitious, matched to this site.
	 *
	 * A blank window is where a non-technical person gives up, so every empty
	 * state here hands over something to press instead. **They are matched to
	 * what the site actually has**, because "List my 5 most recent posts" on a
	 * site with no posts teaches somebody that the assistant does not work.
	 *
	 * @return array<int, string>
	 */
	private static function starter_prompts() {
		$prompts = array();

		$posts     = wp_count_posts();
		$pages     = wp_count_posts( 'page' );
		$drafts    = isset( $posts->draft ) ? (int) $posts->draft : 0;
		$published = isset( $posts->publish ) ? (int) $posts->publish : 0;

		if ( $published > 0 ) {
			$prompts[] = __( 'List my 5 most recent posts.', 'pookie-mcp' );
			$prompts[] = __( 'Find every post that mentions our old pricing.', 'pookie-mcp' );
			$prompts[] = __( 'Propose a clearer title for my latest post.', 'pookie-mcp' );
		} else {
			$prompts[] = __( 'Draft a first post introducing this site.', 'pookie-mcp' );
		}

		if ( $drafts > 0 ) {
			$prompts[] = __( 'What am I still sitting on in drafts?', 'pookie-mcp' );
		}

		if ( isset( $pages->publish ) && (int) $pages->publish > 0 ) {
			$prompts[] = __( 'Which of my pages have no excerpt?', 'pookie-mcp' );
		}

		$prompts[] = __( 'Draft a post from these notes and pick a featured image.', 'pookie-mcp' );

		return array_slice( array_values( array_unique( $prompts ) ), 0, 5 );
	}

	/**
	 * Move to the next step, keeping whatever this one chose.
	 *
	 * @return void
	 */
	public function handle_setup_next() {
		$this->guard( 'pkmcp_setup_next' );

		$wizard = new Wizard();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$step    = $wizard->step( isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '' );
		$profile = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : '';
		$client  = isset( $_POST['client'] ) ? sanitize_key( wp_unslash( $_POST['client'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$state = $wizard->state();

		if ( Wizard::CHECK === $step ) {
			$wizard->remember( array( 'started_at' => time() ) );
		}

		// The agent step cannot be passed without an agent account.
		if ( Wizard::AGENT === $step && null === Agent::find() ) {
			$this->setup_to( Wizard::AGENT );
		}

		// On the connect step the primary action creates the connection, then
		// the same step shows the password once. Continue moves on only after.
		if ( Wizard::CONNECT === $step && empty( $state['connection_id'] ) ) {
			if ( ! current_user_can( 'create_users' ) ) {
				wp_die( esc_html__( 'Your account cannot create user accounts, so it cannot manage Pookie MCP connections.', 'pookie-mcp' ) );
			}

			$created = $this->make_connection( $client, $profile );

			if ( ! is_wp_error( $created ) ) {
				$wizard->remember( array( 'connection_id' => $created['id'] ) );

				// A connection that cannot be reached is no use. Covers arriving
				// on this step by a link rather than through the agent step.
				update_option( Installer::ENABLED_OPTION, '1' );
			}

			$this->setup_to( Wizard::CONNECT, is_wp_error( $created ) ? 'connection_failed' : '' );
		}

		$next = $wizard->next( $step );

		// The plugin ships switched off so that installing it can never be the
		// thing that exposes a site. Moving on to the connect step is the moment
		// the intent is unambiguous, so the server is switched on here, from a
		// nonce-checked form and never from a link. The address is useless
		// without the agent account's Application Password. Like every other
		// way of turning it on, it needs the create_users capability too.
		if ( Wizard::CONNECT === $next && current_user_can( 'create_users' ) ) {
			update_option( Installer::ENABLED_OPTION, '1' );
		}

		if ( '' === $next ) {
			// Finishing clears the state, so opening setup again starts clean
			// rather than resuming a flow that is already over.
			$wizard->forget();

			$this->back( self::SLUG, 'connected' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page' => self::SLUG . '-setup',
					'step' => $next,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Create the agent account from inside setup.
	 *
	 * @return void
	 */
	public function handle_setup_agent() {
		$this->guard_users( 'pkmcp_setup_agent' );

		$agent = Agent::create();

		$this->setup_to( Wizard::AGENT, is_wp_error( $agent ) ? 'agent_failed' : 'agent_created' );
	}

	/**
	 * Send the person to one setup step.
	 *
	 * @param string $step   Step slug.
	 * @param string $notice Optional notice key.
	 * @return void
	 */
	private function setup_to( $step, $notice = '' ) {
		$args = array(
			'page' => self::SLUG . '-setup',
			'step' => $step,
		);

		if ( '' !== $notice ) {
			$args['notice'] = $notice;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Leave setup without finishing it.
	 *
	 * @return void
	 */
	public function handle_setup_skip() {
		check_admin_referer( 'pkmcp_setup_skip' );
		$this->require_cap();

		// Leaving is a decision, so it counts as done. Sending somebody back
		// into a flow they have just walked out of is the behaviour that makes
		// people uninstall a plugin rather than configure it.
		Wizard::mark_completed();
		( new Wizard() )->forget();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Has anything called us yet.
	 *
	 * Polled by the last step. It reads the audit log rather than the journal,
	 * because the first call is usually a read and a read leaves no journal row.
	 *
	 * @return void
	 */
	public function handle_first_call() {
		check_ajax_referer( 'pkmcp_first_call' );

		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array(), 403 );
		}

		global $wpdb;

		$since = isset( $_GET['since'] ) ? absint( wp_unslash( $_GET['since'] ) ) : 0;
		$table = Installer::table( 'audit' );

		// The only interpolated value is our own table name, built from
		// $wpdb->prefix and a literal. Everything from the request is bound.
		$sql = $wpdb->prepare(
			'SELECT client_name, tool, duration_ms FROM %i WHERE outcome = %s AND tool IS NOT NULL AND created_at >= %s ORDER BY id DESC LIMIT 1',
			$table,
			'success',
			gmdate( 'Y-m-d H:i:s', $since )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This plugin owns the table, so there is no core API to use and nothing to invalidate. Prepared on the line above; the sniff cannot follow a variable.
		$row = $wpdb->get_row( $sql, ARRAY_A );

		if ( ! $row ) {
			wp_send_json_success( array( 'found' => false ) );
		}

		$client = '' === (string) $row['client_name'] ? __( 'An assistant', 'pookie-mcp' ) : (string) $row['client_name'];

		wp_send_json_success(
			array(
				'found'   => true,
				'client'  => $client,
				'tool'    => (string) $row['tool'],
				'ms'      => (int) $row['duration_ms'],
				'summary' => sprintf(
					/* translators: 1: the assistant's name, 2: the tool it called, 3: how long the call took in milliseconds */
					__( '%1$s called %2$s in %3$d ms', 'pookie-mcp' ),
					$client,
					(string) $row['tool'],
					(int) $row['duration_ms']
				),
			)
		);
	}

	/**
	 * Render Ask Pookie.
	 *
	 * @return void
	 */
	public function render_chat() {
		$this->require_cap();

		$assistant     = new Assistant();
		$conversations = new Conversations();

		$state = $assistant->availability();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
		$current = isset( $_GET['conversation'] ) ? absint( wp_unslash( $_GET['conversation'] ) ) : 0;

		if ( $current <= 0 || null === $conversations->find( $current ) ) {
			$recent  = $conversations->recent( 1 );
			$current = empty( $recent ) ? $conversations->start() : (int) $recent[0]['id'];
		}

		$messages          = $conversations->messages( $current );
		$conversation_list = $conversations->recent( 20 );
		$connection        = ( new LocalConnection() )->get();
		$profile           = null === $connection ? Profiles::DEFAULT_PROFILE : $connection->profile();
		$prompts           = self::starter_prompts();
		$nonce             = wp_create_nonce( 'pkmcp_ask' );

		// Named for the view, which reads better as $conversations for the list.
		$conversations = $conversation_list;

		require PKMCP_PATH . 'src/Admin/views/chat.php';
	}

	/**
	 * Ask a question.
	 *
	 * A plain form post rather than a fetch, so the screen works with
	 * JavaScript off. The script upgrades it to stay on the page.
	 *
	 * @return void
	 */
	public function handle_ask() {
		$this->guard( 'pkmcp_ask' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$conversation = isset( $_POST['conversation'] ) ? absint( wp_unslash( $_POST['conversation'] ) ) : 0;
		$question     = isset( $_POST['question'] ) ? sanitize_textarea_field( wp_unslash( $_POST['question'] ) ) : '';
		$include      = ! empty( $_POST['include_screen'] );
		$from         = isset( $_POST['from'] ) && is_array( $_POST['from'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['from'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$conversations = new Conversations();

		if ( $conversation <= 0 || null === $conversations->find( $conversation ) ) {
			$conversation = $conversations->start();
		}

		// One sentence naming the screen, never the screen itself.
		$screen = $include ? Context::screen( $from ) : '';

		if ( '' !== trim( $question ) ) {
			( new Turn( new CoreModel() ) )->ask( $conversation, $question, $screen );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => self::SLUG . '-ask',
					'conversation' => $conversation,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Change what the assistant is allowed to do.
	 *
	 * @return void
	 */
	public function handle_assistant_profile() {
		$this->guard( 'pkmcp_assistant_profile' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$profile = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : '';

		( new LocalConnection() )->set_profile( $profile );

		$this->back( self::SLUG . '-ask', 'saved' );
	}

	/**
	 * Change one connection's access level.
	 *
	 * The read-only ceiling moves with the profile, so the two settings cannot
	 * end up disagreeing about the same connection. Picked tools are left
	 * alone: they can only narrow a profile, so a narrower profile makes them
	 * redundant rather than wrong.
	 *
	 * @return void
	 */
	public function handle_save_profile() {
		$this->guard_users( 'pkmcp_save_profile' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce and capability are both checked by guard() at the top of this handler, which PHPCS cannot follow.
		$id      = isset( $_POST['connection_id'] ) ? absint( wp_unslash( $_POST['connection_id'] ) ) : 0;
		$profile = isset( $_POST['profile'] ) ? sanitize_key( wp_unslash( $_POST['profile'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( $id > 0 && Profiles::exists( $profile ) ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin owns the table, so there is no core API to use and no object cache to invalidate.
			$wpdb->update(
				Installer::table( 'connections' ),
				array(
					'profile'   => $profile,
					'read_only' => Profiles::READ === $profile ? 1 : 0,
				),
				array( 'id' => $id )
			);
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => self::SLUG . '-permissions',
					'connection' => $id,
					'notice'     => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the Health screen.
	 *
	 * The checks are run on the first visit and remembered afterwards, because
	 * five of the twelve make HTTP requests and a screen that repeats them on
	 * every page load is a screen people stop opening.
	 *
	 * @return void
	 */
	public function render_health() {
		$this->require_cap();

		$registry = new HealthRegistry();
		$last     = $registry->last();

		if ( null === $last ) {
			$registry->run_and_store();
			$last = $registry->last();
		}

		$last = null === $last ? array(
			'at'      => time(),
			'results' => array(),
		) : $last;

		$checks   = $last['results'];
		$taken_at = $last['at'];

		// Readiness is recomputed from the stored rows rather than stored
		// alongside them, so a required flag changed in a release applies to
		// results taken before it.
		$ready = true;

		foreach ( $registry->all() as $id => $check ) {
			if ( isset( $checks[ $id ] ) && 'fail' === $checks[ $id ]['status'] && $check->is_required() ) {
				$ready = false;
				break;
			}
		}

		$report = Report::text( $checks );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading a query argument to decide what to show. It changes nothing, so there is nothing to forge.
		$notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';

		require PKMCP_PATH . 'src/Admin/views/health.php';
	}

	/**
	 * Privacy screen.
	 *
	 * @return void
	 */
	public function render_privacy() {
		$this->require_cap();

		$destinations = Statement::destinations();
		$inbound      = Statement::inbound();

		// The one action here edits the site's privacy policy, which is a
		// different capability from using this plugin. Somebody who cannot do
		// it is shown the list without a button that would refuse them.
		$can_edit = current_user_can( 'manage_privacy_options' );

		require PKMCP_PATH . 'src/Admin/views/privacy.php';
	}

	/**
	 * Every tool's own label, keyed by its machine name.
	 *
	 * The words the permissions screen uses, so the same call is called the
	 * same thing wherever somebody meets it. A row that leads with
	 * `wp_propose_update` is a row written for us.
	 *
	 * @return array<string, string>
	 */
	private function tool_labels() {
		$labels = array();

		foreach ( Plugin::instance()->abilities()->all() as $slug => $ability ) {
			$labels[ $slug ] = $ability->label();
		}

		return $labels;
	}

	/**
	 * Send the user back to a screen with a notice.
	 *
	 * @param string $page   Page slug.
	 * @param string $notice Notice key.
	 * @return void
	 */
	private function back( $page, $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => $page,
					'notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
