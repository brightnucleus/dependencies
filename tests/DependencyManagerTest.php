<?php
/**
 * Asset registration and enqueue tests.
 *
 * @package BrightNucleus\Dependency
 */

namespace BrightNucleus\Dependency\Tests;

use BrightNucleus\Config\ConfigFactory;
use BrightNucleus\Dependency\DependencyManager;
use BrightNucleus\Dependency\ScriptHandler;
use BrightNucleus\Dependency\StyleHandler;
use BrightNucleus\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Exercise both handlers through the actual Invoker parameter mapping. */
final class DependencyManagerTest extends TestCase {

	/** Start each case with empty WordPress registries and queues. */
	protected function setUp(): void {
		$GLOBALS['bn_assets'] = array(
			'scripts'      => array(),
			'styles'       => array(),
			'script_queue' => array(),
			'style_queue'  => array(),
			'localized'    => array(),
			'hooks'        => array(),
		);
	}

	/** Discard recorded calls and hook callbacks. */
	protected function tearDown(): void {
		unset( $GLOBALS['bn_assets'] );
	}

	/**
	 * Overrides must stay local to this process so other tests use global functions.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_wordpress_calls_honor_namespaced_functions(): void {
		require __DIR__ . '/namespaced-functions.php';

		foreach ( array( new ScriptHandler(), new StyleHandler() ) as $handler ) {
			self::assertTrue( $handler->is_registered( 'external' ) );
			self::assertTrue( $handler->is_enqueued( 'external' ) );
		}

		$script  = array(
			'handle'     => 'example',
			'src'        => '/example.js',
			'localize'   => array(
				'name' => 'exampleData',
				'data' => array( 'enabled' => true ),
			),
			'add_inline' => 'example();',
		);
		$manager = new DependencyManager( ConfigFactory::create( array( 'scripts' => array( $script ) ) ) );
		$manager->register();
		$calls = $GLOBALS['bn_assets']['overrides'];
		$hook  = array( array( $manager, 'enqueue' ), 10, 1 );
		self::assertSame( $hook, $calls['wp_enqueue_scripts'] );
		self::assertSame( $hook, $calls['admin_enqueue_scripts'] );
		self::assertSame( $script['localize']['data'], $calls['example']['exampleData'] );
		self::assertSame( $script['add_inline'], $calls['example']['inline'] );
	}

	/** A WordPress admin hook suffix has the same meaning on both enqueue paths. */
	public function test_manual_enqueue_accepts_a_hook_suffix(): void {
		$script  = array(
			'handle'    => 'editor',
			'src'       => '/editor.js',
			'is_needed' => static fn( $context ) => 'edit.php' === $context['wp_context'],
		);
		$manager = new DependencyManager( ConfigFactory::create( array( 'scripts' => array( $script ) ) ), false );
		$manager->register();
		$manager->enqueue_handle( 'editor', 'index.php' );
		self::assertSame( array(), $GLOBALS['bn_assets']['script_queue'] );
		$manager->enqueue_handle( 'editor', 'edit.php' );
		self::assertSame( array( 'editor' ), array_column( $GLOBALS['bn_assets']['script_queue'], 0 ) );
	}

	/** Preserve distinct callback results when a manual request precedes the enqueue hook. */
	public function test_mixed_enqueue_attaches_identical_inline_code_only_once(): void {
		$scripts = array(
			array(
				'handle'     => 'static',
				'src'        => '/static.js',
				'add_inline' => 'start();',
			),
			array(
				'handle'     => 'dynamic',
				'src'        => '/dynamic.js',
				'add_inline' => static fn( $context ) => $context['code'],
			),
		);
		$manager = new DependencyManager( ConfigFactory::create( array( 'scripts' => $scripts ) ) );
		$manager->register( array( 'code' => 'start();' ) );
		$manager->enqueue_handle( 'static' );
		$manager->enqueue_handle( 'dynamic', array( 'code' => 'update();' ) );
		$GLOBALS['bn_assets']['hooks']['wp_enqueue_scripts'][10]();
		self::assertSame( array( 'start();' ), $GLOBALS['bn_assets']['inline']['static'] );
		self::assertSame( array( 'start();', 'update();' ), $GLOBALS['bn_assets']['inline']['dynamic'] );

		// Deregistration removes inline code along with the script.
		unset( $GLOBALS['bn_assets']['scripts']['static'], $GLOBALS['bn_assets']['inline']['static'] );
		$manager->register( array( 'code' => 'update();' ) );
		self::assertSame( array( 'start();' ), $GLOBALS['bn_assets']['inline']['static'] );
	}

	/** Only the first request supplies localization context. */
	public function test_deferred_assets_keep_metadata_and_enqueue_only_once(): void {
		$config  = ConfigFactory::create(
			array(
				'scripts' => array(
					array(
						'src'       => '/menu.js',
						'handle'    => 'menu',
						'in_footer' => true,
						'ver'       => '1.2',
						'deps'      => array( 'jquery' ),
						'localize'  => array(
							'name' => 'menuData',
							'data' => static fn( $context ) => array( 'page' => $context['page'] ),
						),
					),
				),
				'styles'  => array(
					array(
						'handle' => 'print',
						'src'    => '/print.css',
						'media'  => 'print',
						'deps'   => array( 'base' ),
						'ver'    => '2',
					),
				),
			)
		);
		$manager = new DependencyManager( $config, false );
		$manager->register();
		$calls = &$GLOBALS['bn_assets'];
		self::assertSame( array(), $calls['hooks'] );
		self::assertSame( array(), $calls['script_queue'] );
		self::assertSame( array(), $calls['style_queue'] );
		self::assertSame( array(), $calls['localized'] );
		self::assertSame( array( 'menu', '/menu.js', array( 'jquery' ), '1.2', true ), $calls['scripts']['menu'] );
		self::assertSame( array( 'print', '/print.css', array( 'base' ), '2', 'print' ), $calls['styles']['print'] );

		foreach ( array( 'first', 'second' ) as $page ) {
			self::assertTrue( $manager->enqueue_handle( 'menu', array( 'page' => $page ) ) );
			self::assertTrue( $manager->enqueue_handle( 'print' ) );
		}
		self::assertSame( array( $calls['scripts']['menu'] ), $calls['script_queue'] );
		self::assertSame( array( $calls['styles']['print'] ), $calls['style_queue'] );
		self::assertSame( array( array( 'menu', 'menuData', array( 'page' => 'first' ) ) ), $calls['localized'] );
	}

	/** Manual and automatic requests in either order must share localized data. */
	public function test_automatic_hooks_and_manual_enqueue_share_each_localization(): void {
		$scripts = array();
		foreach ( array( 'header', 'footer' ) as $handle ) {
			$scripts[] = array(
				'handle'    => $handle,
				'src'       => "/$handle.js",
				'priority'  => 20,
				'localize'  => array(
					'name' => $handle . 'Data',
					'data' => array( 'position' => $handle ),
				),
				'is_needed' => static fn( $context ) => 'edit.php' === ( $context['wp_context'] ?? '' ),
			);
		}
		$manager = new DependencyManager( ConfigFactory::create( array( 'scripts' => $scripts ) ) );
		$manager->register();
		$calls = &$GLOBALS['bn_assets'];
		self::assertSame(
			array(
				array( 'header', 'headerData', array( 'position' => 'header' ) ),
				array( 'footer', 'footerData', array( 'position' => 'footer' ) ),
			),
			$calls['localized']
		);
		$calls['hooks']['wp_enqueue_scripts'][20]();
		self::assertSame( array(), $calls['script_queue'] );
		$manager->enqueue_handle( 'header', array( 'wp_context' => 'edit.php' ) );
		self::assertSame( array( 'header' ), array_column( $calls['script_queue'], 0 ) );
		$calls['hooks']['admin_enqueue_scripts'][20]( 'edit.php' );
		$manager->enqueue_handle( 'footer' );
		self::assertSame( array( 'header', 'footer' ), array_column( $calls['script_queue'], 0 ) );
		self::assertCount( 2, $calls['localized'] );
	}

	/** A modern strategy must survive a legacy flag in the same configuration. */
	public function test_explicit_script_args_take_precedence_on_modern_wordpress(): void {
		$options = array(
			'strategy'  => 'defer',
			'in_footer' => false,
		);
		$script  = array(
			'handle'    => 'modern',
			'src'       => '/modern.js',
			'in_footer' => true,
			'args'      => $options,
		);
		$handler = new ScriptHandler();
		$handler->register( $script );
		$handler->enqueue( $script );
		self::assertSame( $options, $GLOBALS['bn_assets']['scripts']['modern'][4] );
		self::assertSame( $options, $GLOBALS['bn_assets']['script_queue'][0][4] );
	}

	/**
	 * An omitted configuration must report the same error as an empty one.
	 *
	 * @dataProvider missing_handles
	 * @param ScriptHandler|StyleHandler $handler   Handler under test.
	 * @param string                     $callback Expected WordPress function.
	 * @param array                      $arguments Arguments to enqueue().
	 */
	public function test_missing_handle_uses_the_invocation_error( $handler, $callback, $arguments ): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( $callback );
		$handler->enqueue( ...$arguments );
	}

	/** Cover omitted, null and empty configurations for scripts and styles. */
	public static function missing_handles(): array {
		$handlers  = array(
			'script' => new ScriptHandler(),
			'style'  => new StyleHandler(),
		);
		$arguments = array(
			'omitted' => array(),
			'null'    => array( null ),
			'empty'   => array( array() ),
		);
		$cases     = array();
		foreach ( $handlers as $type => $handler ) {
			foreach ( $arguments as $name => $args ) {
				$cases[ "$type $name" ] = array( $handler, "wp_enqueue_$type", $args );
			}
		}
		return $cases;
	}
}
