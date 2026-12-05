<?php
/**
 * Class loading.
 *
 * @package Pookie
 */

namespace Sovlix\PookieMCP;

defined( 'ABSPATH' ) || exit;

/**
 * Loads this plugin's classes, and only this plugin's classes.
 *
 * The plugin has no third-party packages, so a Composer vendor folder would be
 * a hundred files shipped to provide one class map. It is also the difference
 * between a partial upload saying "its files are incomplete" and a site dying
 * on a missing class, which is a worse afternoon for whoever has to fix it.
 */
final class Autoloader {

	/**
	 * The namespace this plugin owns, with its trailing separator.
	 *
	 * @var string
	 */
	const PREFIX = 'Sovlix\\PookieMCP\\';

	/**
	 * Start answering for the plugin namespace.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load one class, if it is ours.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		$path = self::resolve( $class_name );

		// A missing file is not an error here. Another autoloader may know the
		// class, and throwing would take the site down for a typo.
		if ( false !== $path && is_readable( $path ) ) {
			require_once $path;
		}
	}

	/**
	 * The file a class name maps to, if this autoloader owns it.
	 *
	 * Separate from load() so the mapping can be tested without including
	 * anything, and so the refusals below are a thing with a name rather than
	 * an early return nobody can see.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return string|false Absolute path, or false when the name is not ours.
	 */
	public static function resolve( $class_name ) {
		$class_name = (string) $class_name;

		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return false;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );

		/*
		 * A name is a name, and a name has no path in it.
		 *
		 * Class names are not usually attacker controlled, but they can be:
		 * any code calling class_exists() on a string from a request hands one
		 * straight to this method, and every backslash here becomes a
		 * directory separator two lines further down. Refusing anything that
		 * is not a plain identifier chain costs one check.
		 */
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $relative ) ) {
			return false;
		}

		return PKMCP_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
	}
}
