<?php
/**
 * Remove everything this plugin created.
 *
 * Runs only when a user deletes the plugin, never on deactivation, so an
 * administrator can deactivate to troubleshoot without losing the audit trail.
 *
 * On a network it runs **once**, in the context of one site, and the tables are
 * per site because they are built from `$wpdb->prefix`. So it walks the network
 * itself. Nothing in WordPress does that for you, and a network of forty blogs
 * would otherwise keep thirty-nine sets of conversations and audit rows
 * belonging to a plugin somebody deleted on purpose.
 *
 * @package Pookie
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove everything belonging to the site that is currently switched to.
 *
 * @return void
 */
function pkmcp_uninstall_site() {
	global $wpdb;

	// Every table this plugin creates. Kept in the same order as Installer so
	// the two can be read side by side, and a table added there without being
	// added here leaves rows behind on an uninstall, which WordPress.org treats
	// as a defect and users experience as a plugin that never really left. A
	// test holds this list to the one the installer builds.
	$tables = array(
		$wpdb->prefix . 'pkmcp_journal',
		$wpdb->prefix . 'pkmcp_approvals',
		$wpdb->prefix . 'pkmcp_sessions',
		$wpdb->prefix . 'pkmcp_audit',
		$wpdb->prefix . 'pkmcp_connections',
		$wpdb->prefix . 'pkmcp_messages',
		$wpdb->prefix . 'pkmcp_conversations',
	);

	foreach ( $tables as $table ) {
		// The table name goes through %i, the identifier placeholder. Dropping
		// its own tables is what an uninstall is for, hence SchemaChange.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- This plugin owns these tables and is being deleted.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}

	pkmcp_uninstall_agents();

	$options = array(
		'pkmcp_enabled',
		'pkmcp_schema_version',
		'pkmcp_installed_at',
		'pkmcp_setup_completed',
		'pkmcp_health_last',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// The marker on drafts the agent created. The drafts stay, because they
	// are content somebody may want; only the plugin's own note on them goes.
	delete_post_meta_by_key( '_pkmcp_created_by_connection' );

	/*
	 * Transients, swept by prefix rather than named one at a time.
	 *
	 * Several of them carry a user id in the name, so there is no list to
	 * write: a site with forty administrators can hold forty of them. They
	 * expire on their own, which is exactly why this gets forgotten, and until
	 * they do they are rows in the options table belonging to a plugin that is
	 * no longer installed. A test holds every transient this plugin sets to the
	 * pkmcp_ prefix, so this sweep is complete by construction rather than
	 * by memory.
	 */
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Core has no API to delete transients by prefix.
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( '_transient_pkmcp_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_pkmcp_' ) . '%'
		)
	);

	// Scheduled events are stored per site, so they are cleared per site too.
	wp_clear_scheduled_hook( 'pkmcp_prune_sessions' );
	wp_clear_scheduled_hook( 'pkmcp_prune_journal' );
	wp_clear_scheduled_hook( 'pkmcp_prune_conversations' );
}

/**
 * Disarm the agent accounts and remove their role.
 *
 * The accounts themselves are kept, because they are the recorded author of
 * drafts somebody may still want. Every Application Password they hold is
 * deleted, which is the only way they could sign in, and the role is removed,
 * which leaves them with no capabilities at all.
 *
 * @return void
 */
function pkmcp_uninstall_agents() {
	// By role, and by the marker in user meta, which also finds an agent
	// account that has already lost its role on this site.
	$agents = array_unique(
		array_merge(
			get_users(
				array(
					'role'   => 'pkmcp_agent',
					'fields' => 'ID',
				)
			),
			get_users(
				array(
					'meta_key' => 'pkmcp_agent', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once, when the plugin is deleted.
					'fields'   => 'ID',
				)
			)
		)
	);

	foreach ( $agents as $agent_id ) {
		if ( class_exists( 'WP_Application_Passwords' ) ) {
			WP_Application_Passwords::delete_all_application_passwords( (int) $agent_id );
		}

		$agent = get_userdata( (int) $agent_id );

		if ( $agent ) {
			$agent->remove_role( 'pkmcp_agent' );

			// Deactivating already removed the role from the site, and then
			// remove_role() no longer recognises it, so the stored key is
			// removed directly as well.
			$agent->remove_cap( 'pkmcp_agent' );
		}

		delete_user_meta( (int) $agent_id, 'pkmcp_agent' );
	}

	remove_role( 'pkmcp_agent' );
}

if ( ! is_multisite() ) {
	pkmcp_uninstall_site();

	return;
}

/*
 * Paged, because a network can be large and loading every site at once to
 * delete a handful of tables is how an uninstall runs out of memory on the one
 * install where it most needs to finish.
 */
$pkmcp_batch  = 100;
$pkmcp_offset = 0;

do {
	$pkmcp_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => $pkmcp_batch,
			'offset' => $pkmcp_offset,
		)
	);

	$pkmcp_found = count( $pkmcp_sites );

	foreach ( $pkmcp_sites as $pkmcp_site ) {
		switch_to_blog( $pkmcp_site );
		pkmcp_uninstall_site();
		restore_current_blog();
	}

	$pkmcp_offset += $pkmcp_batch;
} while ( $pkmcp_found === $pkmcp_batch );
