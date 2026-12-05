<?php
/**
 * Per-connection rate limit.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * A fixed one-minute window per connection.
 *
 * Counted per JSON-RPC message, so a batch of ten costs ten. Stored in a
 * transient, which lands in the object cache when a site has one and in the
 * options table when it does not. The count is approximate under heavy
 * concurrency, which is acceptable for a ceiling whose job is to stop a runaway
 * loop rather than to bill anybody.
 */
final class RateLimit {

	/**
	 * Messages allowed per connection per minute.
	 *
	 * @var int
	 */
	const PER_MINUTE = 120;

	/**
	 * Record messages for a connection and say whether they fit.
	 *
	 * @param int $connection_id Connection id.
	 * @param int $messages      How many messages this request carries.
	 * @return bool True when within the limit.
	 */
	public static function hit( $connection_id, $messages = 1 ) {
		$key   = 'pkmcp_rate_' . (int) $connection_id . '_' . gmdate( 'YmdHi' );
		$count = (int) get_transient( $key );
		$count = $count + max( 1, (int) $messages );

		set_transient( $key, $count, 2 * MINUTE_IN_SECONDS );

		return $count <= self::limit();
	}

	/**
	 * The limit in force.
	 *
	 * Filterable downward or upward by a site owner, and never below one.
	 *
	 * @return int
	 */
	public static function limit() {
		/**
		 * Filters how many messages one connection may send per minute.
		 *
		 * @since 1.1.0
		 *
		 * @param int $limit Messages per minute.
		 */
		return max( 1, (int) apply_filters( 'pkmcp_rate_limit', self::PER_MINUTE ) );
	}
}
