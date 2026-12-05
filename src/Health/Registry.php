<?php
/**
 * The health check registry.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the checks, runs them, and decides whether the server is ready.
 *
 * Three surfaces consume this: the Health tab, the preflight step of the
 * wizard, and the diagnostic report a person pastes into a support thread.
 * They differ in presentation and agree on the data, so the data is built once
 * here.
 */
class Registry {

	/**
	 * Registered checks, keyed by id.
	 *
	 * @var array<string, AbstractCheck>
	 */
	private $checks = array();

	/**
	 * Build the registry.
	 *
	 * @param array<int, AbstractCheck>|null $checks Checks to register, or null for the shipped set.
	 */
	public function __construct( $checks = null ) {
		foreach ( is_array( $checks ) ? $checks : self::defaults() as $check ) {
			$this->add( $check );
		}
	}

	/**
	 * The checks this plugin ships.
	 *
	 * Ordered the way the screen reads them: what the site is configured to do
	 * first, then whether the outside world can actually reach it. A person
	 * scanning the list should meet the cheap causes before the deep ones.
	 *
	 * @return array<int, AbstractCheck>
	 */
	public static function defaults() {
		// One client for the whole run, so the REST index is fetched once
		// rather than once per check that asks about it.
		$loopback = new Loopback();

		return array(
			new Checks\Versions(),
			new Checks\Secrets(),
			new Checks\Tables(),
			new Checks\Https(),
			new Checks\RestReachable( $loopback ),
			new Checks\JsonPurity( $loopback ),
			new Checks\Firewall( $loopback ),
			new Checks\LoopbackHandshake( $loopback ),
		);
	}

	/**
	 * Register a check. A later check with the same id replaces an earlier one.
	 *
	 * @param AbstractCheck $check Check to add.
	 * @return void
	 */
	public function add( AbstractCheck $check ) {
		$this->checks[ $check->id() ] = $check;
	}

	/**
	 * Every check, including any added by another plugin.
	 *
	 * @return array<string, AbstractCheck>
	 */
	public function all() {
		$checks = $this->checks;

		/**
		 * Filters the health checks that run.
		 *
		 * A host or an add-on can add a check about its own environment. The
		 * list is validated afterwards rather than trusted, because a filter
		 * that returns a string must not become a fatal error on the one
		 * screen a person opens when the site is already broken.
		 *
		 * @since 0.9.0
		 *
		 * @param array<int|string, mixed> $checks Registered checks.
		 */
		$filtered = apply_filters( 'pkmcp_health_checks', array_values( $checks ) );

		if ( ! is_array( $filtered ) ) {
			return $checks;
		}

		$out = array();

		foreach ( $filtered as $check ) {
			if ( $check instanceof AbstractCheck ) {
				$out[ $check->id() ] = $check;
			}
		}

		return $out;
	}

	/**
	 * Run the checks.
	 *
	 * @param array<int, string> $only Ids to run, or empty for all.
	 * @return array<string, Check>
	 */
	public function run( array $only = array() ) {
		$results = array();

		foreach ( $this->all() as $id => $check ) {
			if ( ! empty( $only ) && ! in_array( $id, $only, true ) ) {
				continue;
			}

			$results[ $id ] = $this->run_one( $check );
		}

		return $results;
	}

	/**
	 * Run one check, surviving whatever it does.
	 *
	 * A check that throws becomes a warning naming the exception. The
	 * alternative is a fatal on the diagnostics screen, which would take away
	 * the one tool somebody has at the exact moment they need it.
	 *
	 * @param AbstractCheck $check Check to run.
	 * @return Check
	 */
	private function run_one( AbstractCheck $check ) {
		try {
			$result = $check->run();

			if ( $result instanceof Check ) {
				return $result;
			}

			return Check::warn(
				$check->id(),
				$check->label(),
				'no result',
				__( 'This check did not answer, so nothing can be said about it either way.', 'pookie-mcp' ),
				'check_error'
			);
		} catch ( Throwable $e ) {
			return Check::warn(
				$check->id(),
				$check->label(),
				get_class( $e ) . ': ' . $e->getMessage(),
				__( 'This check could not run. The rest of the results are still accurate.', 'pookie-mcp' ),
				'check_error'
			);
		}
	}

	/**
	 * Option holding the last run.
	 *
	 * @var string
	 */
	const LAST_OPTION = 'pkmcp_health_last';

	/**
	 * Run and remember, so the screen does not repeat the work on every load.
	 *
	 * Rerunning one check merges into what is already stored rather than
	 * replacing it. The retest control acts on a single finding, and a retest
	 * that blanked every other row would change what somebody is reading while
	 * they read it.
	 *
	 * @param array<int, string> $only Ids to run, or empty for all.
	 * @return array<string, Check>
	 */
	public function run_and_store( array $only = array() ) {
		$results = $this->run( $only );
		$stored  = array();

		if ( ! empty( $only ) ) {
			$previous = $this->last();
			$stored   = null === $previous ? array() : $previous['results'];
		}

		foreach ( $results as $id => $result ) {
			$stored[ $id ] = $result->to_array();
		}

		update_option(
			self::LAST_OPTION,
			array(
				'at'      => time(),
				'results' => $stored,
			),
			false
		);

		return $results;
	}

	/**
	 * The last stored run, as plain arrays.
	 *
	 * @return array{at:int,results:array<string, array<string, mixed>>}|null
	 */
	public function last() {
		$stored = get_option( self::LAST_OPTION );

		if ( ! is_array( $stored ) || empty( $stored['results'] ) ) {
			return null;
		}

		return array(
			'at'      => isset( $stored['at'] ) ? (int) $stored['at'] : 0,
			'results' => (array) $stored['results'],
		);
	}

	/**
	 * Whether a connection can be expected to work.
	 *
	 * Never Ready while a required check is failing. A badge that is sometimes
	 * green when the thing is broken is worse than no badge.
	 *
	 * @param array<string, Check> $results Results from run().
	 * @return bool
	 */
	public function is_ready( array $results ) {
		$checks = $this->all();

		foreach ( $results as $id => $result ) {
			if ( ! $result->is_fail() ) {
				continue;
			}

			if ( ! isset( $checks[ $id ] ) || $checks[ $id ]->is_required() ) {
				return false;
			}
		}

		return true;
	}
}
