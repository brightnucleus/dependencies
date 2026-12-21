<?php
/**
 * Record WordPress calls without loading core. Invoker reflects the parameter
 * names, including the fifth script argument renamed in WordPress 6.3.
 *
 * @package BrightNucleus\Dependency
 */

// Load the package even when PHPUnit is installed globally.
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

/**
 * Record a script without enqueueing it.
 *
 * @param string      $handle Script name.
 * @param string      $src    Script URL.
 * @param array       $deps   Dependencies.
 * @param string|bool $ver    Version.
 * @param array|bool  $args   Loading options or footer flag.
 */
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $args = array() ) {
	$GLOBALS['bn_assets']['scripts'][ $handle ] = array( $handle, $src, $deps, $ver, $args );
}

/**
 * Record a stylesheet without enqueueing it.
 *
 * @param string      $handle Style name.
 * @param string      $src    Stylesheet URL.
 * @param array       $deps   Dependencies.
 * @param string|bool $ver    Version.
 * @param string      $media  Media query.
 */
function wp_register_style( $handle, $src, $deps = array(), $ver = false, $media = 'all' ) {
	$GLOBALS['bn_assets']['styles'][ $handle ] = array( $handle, $src, $deps, $ver, $media );
}

/**
 * Record every script request, including duplicates.
 *
 * @param string      $handle Script name.
 * @param string      $src    Script URL.
 * @param array       $deps   Dependencies.
 * @param string|bool $ver    Version.
 * @param array|bool  $args   Loading options or footer flag.
 */
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $args = array() ) {
	$GLOBALS['bn_assets']['script_queue'][] = array( $handle, $src, $deps, $ver, $args );
}

/**
 * Record every style request, including duplicates.
 *
 * @param string      $handle Style name.
 * @param string      $src    Stylesheet URL.
 * @param array       $deps   Dependencies.
 * @param string|bool $ver    Version.
 * @param string      $media  Media query.
 */
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {
	$GLOBALS['bn_assets']['style_queue'][] = array( $handle, $src, $deps, $ver, $media );
}

/**
 * Check the script registry or queue.
 *
 * @param string $handle Script name.
 * @param string $status Registered or enqueued.
 * @return bool
 */
function wp_script_is( $handle, $status ) {
	return 'registered' === $status
		? isset( $GLOBALS['bn_assets']['scripts'][ $handle ] )
		: in_array( $handle, array_column( $GLOBALS['bn_assets']['script_queue'], 0 ), true );
}

/**
 * Check the style registry or queue.
 *
 * @param string $handle Style name.
 * @param string $status Registered or enqueued.
 * @return bool
 */
function wp_style_is( $handle, $status ) {
	return 'registered' === $status
		? isset( $GLOBALS['bn_assets']['styles'][ $handle ] )
		: in_array( $handle, array_column( $GLOBALS['bn_assets']['style_queue'], 0 ), true );
}

/**
 * Preserve the order and data of localization calls.
 *
 * @param string $handle Script name.
 * @param string $name   JavaScript object name.
 * @param array  $data   Object data.
 * @return bool
 */
function wp_localize_script( $handle, $name, $data ) {
	$GLOBALS['bn_assets']['localized'][] = array( $handle, $name, $data );
	return true;
}

/**
 * Record inline scripts accepted by the registry.
 *
 * @param string $handle Script name.
 * @param string $code   Script contents.
 * @return bool
 */
function wp_add_inline_script( $handle, $code ) {
	if ( ! wp_script_is( $handle, 'registered' ) ) {
		return false;
	}
	$GLOBALS['bn_assets']['inline'][ $handle ][] = $code;
	return true;
}

/**
 * Capture the manager callback at each hook priority.
 *
 * @param string   $hook          Hook name.
 * @param callable $callback      Manager callback.
 * @param int      $priority      Hook priority.
 * @param int      $accepted_args Number of context arguments to pass.
 */
function add_action( $hook, $callback, $priority, $accepted_args ) {
	$GLOBALS['bn_assets']['hooks'][ $hook ][ $priority ] = static function ( ...$args ) use ( $callback, $accepted_args ) {
		$callback( ...array_slice( $args, 0, $accepted_args ) );
	};
}
