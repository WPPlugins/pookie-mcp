<?php
/**
 * Shared shape for every Pookie MCP ability.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP\Abilities;

defined( 'ABSPATH' ) || exit;

/**
 * Base class. Concrete abilities supply a slug, copy, schemas and a run method.
 */
abstract class AbstractAbility {

	/**
	 * Namespace every ability of ours sits under.
	 *
	 * @var string
	 */
	const NS = 'pookie-mcp/';

	/**
	 * Category slug every ability of ours belongs to.
	 *
	 * @var string
	 */
	const CATEGORY = 'pookie-mcp';

	/**
	 * The only post types any tool may read or write.
	 *
	 * Templates, global styles, navigation menus, privacy requests and every
	 * custom type are out of reach on purpose. A content assistant has no
	 * business near them, and each one is a way to change how the whole site
	 * behaves rather than what one page says.
	 *
	 * @var array<int, string>
	 */
	const POST_TYPES = array( 'post', 'page' );

	/**
	 * Bare tool name, for example 'wp_list_posts'.
	 *
	 * @return string
	 */
	abstract public function slug();

	/**
	 * Short human-readable label.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * What the tool does, written for the agent choosing it.
	 *
	 * @return string
	 */
	abstract public function description();

	/**
	 * Capability required to run it.
	 *
	 * @return string
	 */
	abstract public function capability();

	/**
	 * Do the work.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return mixed
	 */
	abstract public function run( $input );

	/**
	 * JSON Schema for the input.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
		);
	}

	/**
	 * JSON Schema for the output.
	 *
	 * Declared on every tool, because agents pick correctly far more often when
	 * the shape of the answer is known before the call.
	 *
	 * @return array<string, mixed>
	 */
	public function output_schema() {
		return array( 'type' => 'object' );
	}

	/**
	 * Whether this tool changes anything.
	 *
	 * @return bool
	 */
	public function is_write() {
		return false;
	}

	/**
	 * Which profile group this tool belongs to.
	 *
	 * One of read or content. A profile is built from
	 * groups rather than from a list of tool names, so a tool added later joins
	 * the right profiles by declaring what kind of thing it is, and nobody has
	 * to remember to add it in four places.
	 *
	 * A test walks every registered tool and fails on a group no profile knows
	 * about, because a tool outside every group is unreachable and invisible.
	 *
	 * @return string
	 */
	public function group() {
		return 'read';
	}

	/**
	 * Whether this tool destroys something that cannot be brought back.
	 *
	 * No tool in this plugin does. Creating a draft adds something nobody has
	 * seen yet, and a proposal changes nothing until a person applies it. The
	 * method stays so the `destructiveHint` annotation is declared rather than
	 * assumed, and so a future tool has to answer the question.
	 *
	 * @return bool
	 */
	public function is_destructive() {
		return false;
	}

	/**
	 * What this tool does when nobody has configured anything.
	 *
	 * Reads run. Writes stop and ask unless the tool says otherwise. A tool
	 * that can never be allowed to run unattended enforces that itself in
	 * `decide()`, so a setting cannot widen it.
	 *
	 * @return string One of allow, ask or deny.
	 */
	public function default_policy() {
		return $this->is_write() ? 'ask' : 'allow';
	}

	/**
	 * Final say on allow, ask or deny for one call.
	 *
	 * Receives what the policy layers resolved and may only narrow it. The
	 * default keeps it as it is.
	 *
	 * @param string               $resolved Decision from the policy layers.
	 * @param array<string, mixed> $input    Validated input.
	 * @return string One of allow, ask or deny.
	 */
	public function decide( $resolved, array $input ) {
		unset( $input );

		return (string) $resolved;
	}

	/**
	 * Check input against the declared schema, then sanitize it.
	 *
	 * Runs in the dispatcher before anything else sees the input, on every
	 * WordPress version this plugin supports. Core repeats the check inside
	 * `WP_Ability::execute()`, which is a second layer and not the one relied
	 * on.
	 *
	 * @param mixed $input Raw input from the caller.
	 * @return array<string, mixed>|\WP_Error Sanitized input, or why it was refused.
	 */
	public function validate( $input ) {
		if ( null === $input ) {
			$input = array();
		}

		if ( ! is_array( $input ) ) {
			return new \WP_Error(
				'pkmcp_invalid_input',
				__( 'The arguments must be an object.', 'pookie-mcp' )
			);
		}

		$schema = $this->input_schema();
		$valid  = rest_validate_value_from_schema( $input, $schema, 'input' );

		if ( is_wp_error( $valid ) ) {
			return new \WP_Error(
				'pkmcp_invalid_input',
				$valid->get_error_message()
			);
		}

		$clean = rest_sanitize_value_from_schema( $input, $schema, 'input' );

		if ( is_wp_error( $clean ) ) {
			return new \WP_Error(
				'pkmcp_invalid_input',
				$clean->get_error_message()
			);
		}

		return is_array( $clean ) ? $clean : array();
	}

	/**
	 * A bounded string property for an input schema.
	 *
	 * Every string a caller can send has a maximum length. A schema without one
	 * accepts a request the size of the server's memory limit.
	 *
	 * @param int    $max         Longest accepted value, in characters.
	 * @param string $description What the field is, for the agent.
	 * @return array<string, mixed>
	 */
	protected static function string( $max, $description ) {
		return array(
			'type'        => 'string',
			'maxLength'   => (int) $max,
			'description' => $description,
		);
	}

	/**
	 * An object id property for an input schema.
	 *
	 * @param string $description What the id points at, for the agent.
	 * @return array<string, mixed>
	 */
	protected static function id( $description ) {
		return array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => $description,
		);
	}

	/**
	 * A list of term ids for an input schema.
	 *
	 * @param string $description Which taxonomy, for the agent.
	 * @return array<string, mixed>
	 */
	protected static function term_ids( $description ) {
		return array(
			'type'        => 'array',
			'items'       => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'maxItems'    => 20,
			'uniqueItems' => true,
			'description' => $description,
		);
	}

	/**
	 * Run a query with an extra WHERE clause on that one query only.
	 *
	 * Filtering rows after the query hides them from the result, but not from
	 * the row count, so "is there another page" would still reveal that a row
	 * the caller cannot open matched the search. Narrowing the query itself
	 * keeps the count to rows the caller is allowed to see. Filters are forced
	 * on, so a pre_get_posts that suppresses them cannot drop the clause. A
	 * search plugin that answers through posts_pre_query still skips it, and
	 * the read_post check on every row then remains the only guard.
	 *
	 * @param array<string, mixed> $args  WP_Query arguments.
	 * @param string               $where Prepared clause starting with AND, or '' for none.
	 * @return \WP_Query
	 */
	protected static function scoped_query( array $args, $where ) {
		$query = new \WP_Query();

		if ( '' === $where ) {
			$query->query( $args );

			return $query;
		}

		$args['suppress_filters'] = false;

		$scope = static function ( $clause, $current ) use ( $query, $where ) {
			return $current === $query ? $clause . $where : $clause;
		};

		add_filter( 'posts_where', $scope, 10, 2 );

		try {
			$query->query( $args );
		} finally {
			remove_filter( 'posts_where', $scope, 10 );
		}

		return $query;
	}

	/**
	 * Whether calling it twice with the same input is the same as calling once.
	 *
	 * @return bool
	 */
	public function is_idempotent() {
		return true;
	}

	/**
	 * Permission callback handed to core.
	 *
	 * This is gate 4. Core runs it inside WP_Ability::check_permissions(), so
	 * the capability check travels the same path core uses for its own
	 * abilities rather than a parallel one of ours.
	 *
	 * @param mixed $input Raw input.
	 * @return bool
	 */
	public function can( $input = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Core passes the input to every permission callback; tools that check a specific object read it in their override.
		return current_user_can( $this->capability() );
	}

	/**
	 * Whether the current account may make this exact call, and why not.
	 *
	 * The dispatcher asks this before a call is run or turned into a proposal,
	 * so a request the caller could never make is refused rather than queued
	 * for somebody else to approve. Tools with per-object checks override it
	 * to say which check failed.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return true|\WP_Error
	 */
	public function authorize( array $input ) {
		if ( $this->can( $input ) ) {
			return true;
		}

		return new \WP_Error(
			'pkmcp_forbidden',
			__( 'The account behind this connection is not allowed to do that.', 'pookie-mcp' ),
			array(
				'status'      => 403,
				'deny_reason' => 'capability',
			)
		);
	}

	/**
	 * Fully qualified ability name, as core requires it.
	 *
	 * Core validates ability names against `/^[a-z0-9-]+\/[a-z0-9-]+$/`, so
	 * underscores are rejected outright and registration silently returns null.
	 * MCP tool names, by convention and across every competitor, use
	 * underscores. Both are therefore kept and translated at this boundary:
	 * the wire name stays `wp_list_posts`, the ability name becomes
	 * `pookie-mcp/wp-list-posts`.
	 *
	 * @return string
	 */
	public function name() {
		return self::ability_name( $this->slug() );
	}

	/**
	 * Convert an MCP tool name into a core ability name.
	 *
	 * @param string $slug Bare tool name, underscored.
	 * @return string
	 */
	public static function ability_name( $slug ) {
		return self::NS . str_replace( '_', '-', $slug );
	}

	/**
	 * Convert a core ability name back into an MCP tool name.
	 *
	 * @param string $ability Fully qualified ability name.
	 * @return string|null Bare tool name, or null when the ability is not ours.
	 */
	public static function tool_name( $ability ) {
		if ( 0 !== strpos( $ability, self::NS ) ) {
			return null;
		}

		return str_replace( '-', '_', substr( $ability, strlen( self::NS ) ) );
	}

	/**
	 * Register with core.
	 *
	 * @return void
	 */
	public function register() {
		wp_register_ability(
			$this->name(),
			array(
				'label'               => $this->label(),
				'description'         => $this->description(),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->input_schema(),
				'output_schema'       => $this->output_schema(),
				'execute_callback'    => array( $this, 'run' ),
				'permission_callback' => array( $this, 'can' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => ! $this->is_write(),
						'destructive' => $this->is_destructive(),
						'idempotent'  => $this->is_idempotent(),
					),
					// Reachable through our MCP endpoint only. Exposing a second
					// public REST surface nobody asked for would mean two doors
					// to guard instead of one.
					'show_in_rest' => false,
				),
			)
		);
	}
}
