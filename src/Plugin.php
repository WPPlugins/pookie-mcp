<?php
/**
 * Plugin container and wiring.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP;

use Sovlix\PookieMCP\Abilities\Registry;
use Sovlix\PookieMCP\Audit\Logger;
use Sovlix\PookieMCP\Policy\Gatekeeper;
use Sovlix\PookieMCP\Privacy\Statement;
use Sovlix\PookieMCP\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Single entry point. Holds shared services and registers hooks.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Ability registry.
	 *
	 * @var Registry|null
	 */
	private $abilities = null;

	/**
	 * REST controller.
	 *
	 * @var Controller|null
	 */
	private $rest = null;

	/**
	 * Policy gatekeeper.
	 *
	 * @var Gatekeeper|null
	 */
	private $gatekeeper = null;

	/**
	 * Audit logger.
	 *
	 * @var Logger|null
	 */
	private $audit = null;

	/**
	 * Change journal.
	 *
	 * @var \Sovlix\PookieMCP\Journal\Journal|null
	 */
	private $journal = null;

	/**
	 * Get the shared instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor, use instance().
	 */
	private function __construct() {}

	/**
	 * Register hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		Installer::maybe_upgrade();

		// No load_plugin_textdomain call. WordPress loads translations when the
		// first string is asked for, reading the Domain Path header itself, and
		// this plugin requires a version well past that change. Calling it by
		// hand loads every translation on every request instead.

		// Categories and abilities have separate init hooks, and the category
		// must exist first or every ability registration fails its category
		// check. Core fires categories first, so ordering is handled for us.
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		$this->rest()->register_filters();

		// WordPress asks plugins to contribute to the site's privacy policy,
		// and a plugin that can send anything anywhere has something to say
		// there. The same list feeds the Privacy screen.
		add_action( 'admin_init', array( Statement::class, 'register' ) );

		// The Export and Erase Personal Data tools answer a data-subject
		// request against the stored conversations, which are the one thing
		// here that is personal to a named person.
		add_action( 'admin_init', array( \Sovlix\PookieMCP\Privacy\PersonalData::class, 'register' ) );

		// The agent account signs in with an Application Password only. Its
		// password is random and never shown, and this refuses it at the
		// login form as well, so the account cannot be used interactively.
		add_filter( 'wp_authenticate_user', array( \Sovlix\PookieMCP\Auth\Agent::class, 'block_login' ), 20 );

		// Its Application Passwords work on the Pookie MCP endpoint and nowhere
		// else: every other REST route, and XML-RPC, refuse the agent account.
		add_filter( 'rest_pre_dispatch', array( \Sovlix\PookieMCP\Auth\Agent::class, 'scope_rest' ), 5, 3 );
		add_filter( 'wp_authenticate_application_password_errors', array( \Sovlix\PookieMCP\Auth\Agent::class, 'scope_xmlrpc' ), 10, 2 );

		if ( is_admin() ) {
			$admin = new \Sovlix\PookieMCP\Admin\Menu();
			$admin->register();
		}

		// The dispatcher runs every gate itself, on every supported WordPress
		// version. This is a second layer on WordPress 7.1 and later, where
		// core offers a pre-execute filter: anything that reaches one of our
		// abilities through core while a connection is bound meets the same
		// gates. The gatekeeper only acts when a connection is bound, which
		// our transport and Ask Pookie do and nothing else, so abilities other
		// plugins invoke are never touched.
		add_filter( 'wp_pre_execute_ability', array( $this, 'apply_gates' ), 10, 2 );

		// Old journal rows carry whole post bodies and become the largest
		// table on the site if nothing thins them. Daily, and the retention
		// window is filterable so a site that wants a longer history can have
		// one without editing the plugin.
		add_action( 'pkmcp_prune_journal', array( $this, 'prune_journal' ) );

		if ( ! wp_next_scheduled( 'pkmcp_prune_journal' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'pkmcp_prune_journal' );
		}

		// Conversations are thinned on their own schedule and their own window,
		// because what somebody typed and what actually changed are different
		// things with different privacy weight.
		add_action( 'pkmcp_prune_conversations', array( $this, 'prune_conversations' ) );

		if ( ! wp_next_scheduled( 'pkmcp_prune_conversations' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'pkmcp_prune_conversations' );
		}

		// Idle sessions, answered proposals and old audit rows. Each is small,
		// and every MCP request adds to them, so without this they only grow.
		add_action( 'pkmcp_prune_sessions', array( $this, 'prune_records' ) );

		if ( ! wp_next_scheduled( 'pkmcp_prune_sessions' ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', 'pkmcp_prune_sessions' );
		}
	}

	/**
	 * Short-circuit an ability execution when a gate refuses.
	 *
	 * @param mixed  $pre     Sentinel value. Returned unchanged to allow execution.
	 * @param string $name    Ability name.
	 * @return mixed Sentinel to continue, or WP_Error to refuse.
	 */
	public function apply_gates( $pre, $name ) {
		return $this->gatekeeper()->filter( $pre, $name );
	}

	/**
	 * Register the ability category this plugin owns.
	 *
	 * @return void
	 */
	public function register_categories() {
		$this->abilities()->register_categories();
	}

	/**
	 * Register every ability this plugin provides.
	 *
	 * @return void
	 */
	public function register_abilities() {
		$this->abilities()->register_all();
	}

	/**
	 * Register the single REST route.
	 *
	 * @return void
	 */
	public function register_routes() {
		$this->rest()->register_routes();
	}

	/**
	 * Ability registry, created on first use.
	 *
	 * @return Registry
	 */
	public function abilities() {
		if ( null === $this->abilities ) {
			$this->abilities = new Registry();
		}

		return $this->abilities;
	}

	/**
	 * REST controller, created on first use.
	 *
	 * @return Controller
	 */
	public function rest() {
		if ( null === $this->rest ) {
			$this->rest = new Controller();
		}

		return $this->rest;
	}

	/**
	 * Policy gatekeeper, created on first use.
	 *
	 * @return Gatekeeper
	 */
	public function gatekeeper() {
		if ( null === $this->gatekeeper ) {
			$this->gatekeeper = new Gatekeeper();
		}

		return $this->gatekeeper;
	}

	/**
	 * Audit logger, created on first use.
	 *
	 * @return Logger
	 */
	public function audit() {
		if ( null === $this->audit ) {
			$this->audit = new Logger();
		}

		return $this->audit;
	}

	/**
	 * Cron callback: thin the journal.
	 *
	 * @return void
	 */
	public function prune_journal() {
		/**
		 * Filters how many days of change history are kept.
		 *
		 * @since 0.7.0
		 *
		 * @param int $days Retention window in days.
		 */
		$days = (int) apply_filters( 'pkmcp_journal_retention_days', 30 );

		$this->journal()->prune( $days );
	}

	/**
	 * Cron callback: thin sessions, answered proposals and the audit log.
	 *
	 * @return void
	 */
	public function prune_records() {
		\Sovlix\PookieMCP\Mcp\Session::prune();

		( new \Sovlix\PookieMCP\Approval\Approvals() )->prune( 30 );

		/**
		 * Filters how many days of audit log are kept.
		 *
		 * @since 1.0.0
		 *
		 * @param int $days Retention window in days.
		 */
		$days = (int) apply_filters( 'pkmcp_audit_retention_days', 90 );

		( new \Sovlix\PookieMCP\Audit\Logger() )->prune( $days );
	}

	/**
	 * Cron callback: thin old conversations.
	 *
	 * @return void
	 */
	public function prune_conversations() {
		( new \Sovlix\PookieMCP\Assistant\Conversations() )->prune();
	}

	/**
	 * Change journal, created on first use.
	 *
	 * @return \Sovlix\PookieMCP\Journal\Journal
	 */
	public function journal() {
		if ( null === $this->journal ) {
			$this->journal = new \Sovlix\PookieMCP\Journal\Journal();
		}

		return $this->journal;
	}
	/**
	 * Whether the server is switched on.
	 *
	 * Checked on every request. The plugin ships off, so this is false until an
	 * administrator turns it on.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return '1' === get_option( Installer::ENABLED_OPTION, '0' );
	}
}
