<?php
/**
 * WordPress function overrides for the isolated namespace test.
 *
 * @package BrightNucleus\Dependency
 */

namespace BrightNucleus\Dependency;

/**
 * Recognize an external script unknown to the global registry.
 *
 * @param string $handle Script handle.
 * @param string $status Registry or queue to check.
 * @return bool
 */
function wp_script_is( $handle, $status ) {
	return 'external' === $handle && in_array( $status, array( 'registered', 'enqueued' ), true );
}

/**
 * Recognize an external style unknown to the global registry.
 *
 * @param string $handle Style handle.
 * @param string $status Registry or queue to check.
 * @return bool
 */
function wp_style_is( $handle, $status ) {
	return 'external' === $handle && in_array( $status, array( 'registered', 'enqueued' ), true );
}

/**
 * Record the hook and callback.
 *
 * @param string   $hook          Hook name.
 * @param callable $callback      Manager callback.
 * @param int      $priority      Hook priority.
 * @param int      $accepted_args Number of accepted arguments.
 */
function add_action( $hook, $callback, $priority, $accepted_args ) {
	$GLOBALS['bn_assets']['overrides'][ $hook ] = array( $callback, $priority, $accepted_args );
}

/**
 * Record the object name.
 *
 * @param string $handle Script handle.
 * @param string $name   JavaScript object name.
 * @param array  $data   Object data.
 */
function wp_localize_script( $handle, $name, $data ) {
	$GLOBALS['bn_assets']['overrides'][ $handle ][ $name ] = $data;
}

/**
 * Record the inline script.
 *
 * @param string $handle Script handle.
 * @param string $code   Script contents.
 */
function wp_add_inline_script( $handle, $code ) {
	$GLOBALS['bn_assets']['overrides'][ $handle ]['inline'] = $code;
}
