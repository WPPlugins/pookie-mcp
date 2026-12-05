<?php
/**
 * The agent account external assistants act as.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Auth;

use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * A dedicated WordPress user with a deliberately small role.
 *
 * **An external assistant never acts as the administrator who connected it.**
 * It acts as this account, whose role holds `read`, `edit_posts` and
 * `edit_pages` and nothing else. WordPress's own capability checks then do the
 * rest: the account cannot publish, delete, edit anybody else's work, upload
 * files, post unfiltered HTML, or touch a setting, whatever an assistant asks
 * for and whatever any setting in this plugin says.
 *
 * The account signs in only with an Application Password. Its real password is
 * random, never shown, and refused at the login form.
 */
final class Agent {

	/**
	 * Role slug.
	 *
	 * @var string
	 */
	const ROLE = 'pkmcp_agent';

	/**
	 * User meta key marking an account Pookie MCP created.
	 *
	 * @var string
	 */
	const META = 'pkmcp_agent';

	/**
	 * Base login name.
	 *
	 * @var string
	 */
	const LOGIN = 'pookie-mcp-agent';

	/**
	 * The role's complete capability list.
	 *
	 * @var array<string, bool>
	 */
	const CAPS = array(
		'read'       => true,
		'edit_posts' => true,
		'edit_pages' => true,
	);

	/**
	 * Capabilities the agent account must never hold, from any source.
	 *
	 * Checked on every request, so a role editor or another plugin granting
	 * one of these turns the connection off rather than widening it.
	 *
	 * @var array<int, string>
	 */
	const FORBIDDEN = array(
		'manage_options',
		'unfiltered_html',
		'upload_files',
		'publish_posts',
		'publish_pages',
		'edit_others_posts',
		'edit_others_pages',
		'edit_published_posts',
		'edit_published_pages',
		'delete_posts',
		'delete_pages',
		'delete_others_posts',
		'delete_published_posts',
		'edit_users',
		'create_users',
		'promote_users',
		'install_plugins',
		'activate_plugins',
		'edit_plugins',
		'edit_themes',
		'switch_themes',
		'edit_theme_options',
		'moderate_comments',
		'manage_categories',
		'import',
		'export',
		'read_private_posts',
		'read_private_pages',
		'edit_private_posts',
		'edit_private_pages',
		'delete_private_posts',
		'delete_private_pages',
		'delete_others_pages',
		'delete_published_pages',
		'list_users',
		'remove_users',
		'delete_users',
		'edit_files',
		'edit_dashboard',
		'unfiltered_upload',
		'install_themes',
		'delete_themes',
		'delete_plugins',
		'update_plugins',
		'update_themes',
		'update_core',
		'manage_links',
	);

	/**
	 * Create the role, or bring an existing one back to exactly CAPS.
	 *
	 * Run on activation and on every schema upgrade. A capability somebody
	 * added to the role by hand is removed again, because the role's whole
	 * value is that it is small.
	 *
	 * @return void
	 */
	public static function register_role() {
		$role = get_role( self::ROLE );

		if ( null === $role ) {
			add_role( self::ROLE, __( 'Pookie MCP agent', 'pookie-mcp' ), self::CAPS );

			return;
		}

		foreach ( array_keys( (array) $role->capabilities ) as $cap ) {
			if ( ! isset( self::CAPS[ $cap ] ) ) {
				$role->remove_cap( $cap );
			}
		}

		foreach ( array_keys( self::CAPS ) as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove the role. On deactivation and uninstall.
	 *
	 * @return void
	 */
	public static function remove_role() {
		remove_role( self::ROLE );
	}

	/**
	 * The agent account, if one exists.
	 *
	 * @return WP_User|null
	 */
	public static function find() {
		$users = get_users(
			array(
				'role'       => self::ROLE,
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed lookup on an admin screen, never on the front end.
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'number'     => 1,
				'orderby'    => 'ID',
				'order'      => 'ASC',
			)
		);

		return empty( $users ) ? null : $users[0];
	}

	/**
	 * Create the agent account, or return the one that already exists.
	 *
	 * No email address is set, so WordPress never sends this account mail and
	 * nobody can reset its password by email. The password is random and is
	 * discarded the moment the account exists.
	 *
	 * @return WP_User|WP_Error
	 */
	public static function create() {
		$existing = self::find();

		if ( null !== $existing ) {
			return $existing;
		}

		self::register_role();

		$login  = self::LOGIN;
		$suffix = 2;

		while ( username_exists( $login ) && $suffix < 100 ) {
			$login = self::LOGIN . '-' . $suffix;
			++$suffix;
		}

		if ( username_exists( $login ) ) {
			return new WP_Error( 'pkmcp_agent_name_taken', __( 'No free name was found for the agent account.', 'pookie-mcp' ) );
		}

		$user_id = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_pass'            => wp_generate_password( 64, true, true ),
				'user_email'           => '',
				'display_name'         => __( 'Pookie MCP agent', 'pookie-mcp' ),
				'nickname'             => __( 'Pookie MCP agent', 'pookie-mcp' ),
				'role'                 => self::ROLE,
				'show_admin_bar_front' => 'false',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		update_user_meta( (int) $user_id, self::META, '1' );

		$user = get_userdata( (int) $user_id );

		return $user instanceof WP_User ? $user : new WP_Error( 'pkmcp_agent_missing', __( 'The agent account could not be read back.', 'pookie-mcp' ) );
	}

	/**
	 * Whether a user is a valid agent account right now.
	 *
	 * The role must be the only role, nothing beyond the role's own
	 * capabilities may be stored on the account, and none of the forbidden
	 * capabilities may be granted from any source, including a filter.
	 *
	 * @param WP_User|null $user User to check.
	 * @return bool
	 */
	public static function is_agent( $user ) {
		if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
			return false;
		}

		if ( array( self::ROLE ) !== array_values( (array) $user->roles ) ) {
			return false;
		}

		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			return false;
		}

		// Nothing beyond the role's own capabilities may be stored on the
		// account, whether a role editor added it to the role or to the user.
		$held    = array_keys( array_filter( (array) $user->allcaps ) );
		$allowed = array_merge( array_keys( self::CAPS ), array( self::ROLE ) );

		if ( array() !== array_diff( $held, $allowed ) ) {
			return false;
		}

		// A filter on user_has_cap can grant a capability that is stored
		// nowhere, so the dangerous ones are also asked about directly.
		foreach ( self::FORBIDDEN as $cap ) {
			if ( user_can( $user, $cap ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a user is one of our agent accounts on any site of the network.
	 *
	 * The role is per site, but the marker in user meta is shared by the whole
	 * network, so the account stays locked to the endpoint on a site where it
	 * holds no role at all.
	 *
	 * @param mixed $user User to check.
	 * @return bool
	 */
	public static function is_agent_account( $user ) {
		if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
			return false;
		}

		return self::has_agent_role( $user ) || '' !== (string) get_user_meta( $user->ID, self::META, true );
	}

	/**
	 * Whether a user holds the agent role, whatever else they hold.
	 *
	 * @param mixed $user User to check.
	 * @return bool
	 */
	public static function has_agent_role( $user ) {
		return $user instanceof WP_User && in_array( self::ROLE, (array) $user->roles, true );
	}

	/**
	 * Keep the agent account's credentials to the Pookie MCP endpoint.
	 *
	 * An Application Password is accepted by every WordPress REST route, not
	 * only by ours. The agent account is meant to reach seven tools and
	 * nothing else, so any other REST route, the batch route included, is
	 * refused for it. Hooked to `rest_pre_dispatch`, which runs after the
	 * route is known and before any callback.
	 *
	 * @param mixed            $result  Short-circuit value so far.
	 * @param mixed            $server  REST server.
	 * @param \WP_REST_Request $request Incoming request.
	 * @return mixed
	 */
	public static function scope_rest( $result, $server, $request ) {
		if ( null !== $result || ! ( $request instanceof \WP_REST_Request ) ) {
			return $result;
		}

		if ( ! self::is_agent_account( wp_get_current_user() ) ) {
			return $result;
		}

		if ( '/' . \Sovlix\PookieMCP\Rest\Controller::NS . '/mcp' === untrailingslashit( (string) $request->get_route() ) ) {
			return $result;
		}

		return new WP_Error(
			'pkmcp_agent_scope',
			__( 'The Pookie MCP agent account can only use the Pookie MCP endpoint.', 'pookie-mcp' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Refuse the agent account's Application Passwords over XML-RPC.
	 *
	 * Hooked to `wp_authenticate_application_password_errors`, which runs for
	 * every Application Password sign-in, REST and XML-RPC alike.
	 *
	 * @param WP_Error $error Errors collected so far.
	 * @param mixed    $user  User the password belongs to.
	 * @return WP_Error
	 */
	public static function scope_xmlrpc( $error, $user ) {
		if ( $error instanceof WP_Error && defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && self::is_agent_account( $user ) ) {
			$error->add(
				'pkmcp_agent_scope',
				__( 'The Pookie MCP agent account can only use the Pookie MCP endpoint.', 'pookie-mcp' )
			);
		}

		return $error;
	}

	/**
	 * Refuse the login form to the agent account.
	 *
	 * Hooked to `wp_authenticate_user`, which runs for username and password
	 * sign-in but not for Application Passwords.
	 *
	 * @param WP_User|WP_Error $user User being signed in.
	 * @return WP_User|WP_Error
	 */
	public static function block_login( $user ) {
		if ( self::is_agent_account( $user ) ) {
			return new WP_Error(
				'pkmcp_agent_login',
				__( 'This account is used by AI assistants through Pookie MCP and cannot sign in here.', 'pookie-mcp' )
			);
		}

		return $user;
	}
}
