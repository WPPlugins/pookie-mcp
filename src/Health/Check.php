<?php
/**
 * The result of one health check.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Health;

defined( 'ABSPATH' ) || exit;

/**
 * One answer, in the shape every consumer expects.
 *
 * Three surfaces render these: the Health tab, the preflight step of the
 * wizard, and the copyable diagnostic report. They agree on seven fields and
 * nothing else, so the contract lives here rather than in each of them.
 *
 * The field that earns its place is `evidence`. A green tick beside "REST API"
 * tells a person nothing they can act on or repeat; "200 in 84ms" tells them
 * what was measured and lets them compare it after a change. Every check
 * carries evidence, including the ones that pass.
 */
final class Check {

	/**
	 * Nothing wrong.
	 *
	 * @var string
	 */
	const PASS = 'pass';

	/**
	 * Worth knowing, does not block a connection.
	 *
	 * @var string
	 */
	const WARN = 'warn';

	/**
	 * Broken. A required check in this state means the server is not ready.
	 *
	 * @var string
	 */
	const FAIL = 'fail';

	/**
	 * Stable slug, keyed on by the fix map.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Two or three words naming the thing checked, never the verdict.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * One of PASS, WARN or FAIL.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * What it means for the person reading. Empty when passing.
	 *
	 * @var string
	 */
	private $detail;

	/**
	 * The measured value.
	 *
	 * @var string
	 */
	private $evidence;

	/**
	 * Machine slug naming the cause. Empty when passing.
	 *
	 * @var string
	 */
	private $fingerprint;

	/**
	 * What to press about it.
	 *
	 * @var Fix|null
	 */
	private $fix;

	/**
	 * Use the named constructors.
	 *
	 * @param string   $id          Stable slug.
	 * @param string   $label       Short name of the thing checked.
	 * @param string   $status      One of the three constants.
	 * @param string   $evidence    Measured value.
	 * @param string   $detail      Plain sentence, when not passing.
	 * @param string   $fingerprint Named cause, when not passing.
	 * @param Fix|null $fix         Offered fix, if any.
	 */
	private function __construct( $id, $label, $status, $evidence, $detail = '', $fingerprint = '', ?Fix $fix = null ) {
		$this->id          = (string) $id;
		$this->label       = (string) $label;
		$this->status      = (string) $status;
		$this->evidence    = (string) $evidence;
		$this->detail      = (string) $detail;
		$this->fingerprint = (string) $fingerprint;
		$this->fix         = $fix;
	}

	/**
	 * Nothing wrong, and here is what was measured.
	 *
	 * @param string $id       Stable slug.
	 * @param string $label    Short name.
	 * @param string $evidence Measured value.
	 * @return Check
	 */
	public static function pass( $id, $label, $evidence ) {
		return new self( $id, $label, self::PASS, $evidence );
	}

	/**
	 * Worth knowing about, but a connection can still be made.
	 *
	 * @param string   $id          Stable slug.
	 * @param string   $label       Short name.
	 * @param string   $evidence    Measured value.
	 * @param string   $detail      What it means.
	 * @param string   $fingerprint Named cause.
	 * @param Fix|null $fix         Offered fix.
	 * @return Check
	 */
	public static function warn( $id, $label, $evidence, $detail, $fingerprint, ?Fix $fix = null ) {
		return new self( $id, $label, self::WARN, $evidence, $detail, $fingerprint, $fix );
	}

	/**
	 * Broken.
	 *
	 * @param string   $id          Stable slug.
	 * @param string   $label       Short name.
	 * @param string   $evidence    Measured value.
	 * @param string   $detail      What it means.
	 * @param string   $fingerprint Named cause.
	 * @param Fix|null $fix         Offered fix.
	 * @return Check
	 */
	public static function fail( $id, $label, $evidence, $detail, $fingerprint, ?Fix $fix = null ) {
		return new self( $id, $label, self::FAIL, $evidence, $detail, $fingerprint, $fix );
	}

	/**
	 * The check's slug.
	 *
	 * @return string
	 */
	public function id() {
		return $this->id;
	}

	/**
	 * The status.
	 *
	 * @return string
	 */
	public function status() {
		return $this->status;
	}

	/**
	 * Whether this result is clean.
	 *
	 * @return bool
	 */
	public function is_pass() {
		return self::PASS === $this->status;
	}

	/**
	 * Whether this result is a failure.
	 *
	 * @return bool
	 */
	public function is_fail() {
		return self::FAIL === $this->status;
	}

	/**
	 * The contract, always all seven keys.
	 *
	 * Absent values are an empty string or null rather than a missing key, so
	 * nothing downstream has to test for existence before reading.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return array(
			'id'          => $this->id,
			'label'       => $this->label,
			'status'      => $this->status,
			'detail'      => $this->detail,
			'evidence'    => $this->evidence,
			'fingerprint' => $this->fingerprint,
			'fix'         => $this->fix ? $this->fix->to_array() : null,
		);
	}
}
