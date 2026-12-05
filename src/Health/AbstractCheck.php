<?php
/**
 * Base class for a health check.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * One question about this site, asked in a way that produces evidence.
 *
 * A check never writes. Health is the screen somebody opens when things are
 * already wrong, and a diagnostic that changes the thing it is diagnosing
 * cannot be run twice with confidence. Fixes are separate, explicit and
 * individually pressed.
 */
abstract class AbstractCheck {

	/**
	 * Stable slug. Never change one after shipping: the fix map keys on it.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Two or three words naming the thing checked, not the verdict.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Run it.
	 *
	 * @return Check
	 */
	abstract public function run();

	/**
	 * Whether a failure here blocks readiness.
	 *
	 * Required means a connection genuinely cannot work while this is failing.
	 * Anything less is a warning, because a Ready badge that also appears when
	 * something is broken stops carrying information.
	 *
	 * @return bool
	 */
	public function is_required() {
		return true;
	}

	/**
	 * Clean result.
	 *
	 * @param string $evidence What was measured.
	 * @return Check
	 */
	protected function pass( $evidence ) {
		return Check::pass( $this->id(), $this->label(), $evidence );
	}

	/**
	 * Worth knowing, not blocking.
	 *
	 * @param string   $evidence    What was measured.
	 * @param string   $detail      What it means.
	 * @param string   $fingerprint Named cause.
	 * @param Fix|null $fix         Offered fix.
	 * @return Check
	 */
	protected function warn( $evidence, $detail, $fingerprint, ?Fix $fix = null ) {
		return Check::warn( $this->id(), $this->label(), $evidence, $detail, $fingerprint, $fix );
	}

	/**
	 * Broken.
	 *
	 * @param string   $evidence    What was measured.
	 * @param string   $detail      What it means.
	 * @param string   $fingerprint Named cause.
	 * @param Fix|null $fix         Offered fix.
	 * @return Check
	 */
	protected function fail( $evidence, $detail, $fingerprint, ?Fix $fix = null ) {
		return Check::fail( $this->id(), $this->label(), $evidence, $detail, $fingerprint, $fix );
	}
}
