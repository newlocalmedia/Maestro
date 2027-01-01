<?php
/**
 * Integration tests for storing an icon registry name such as
 * `core-admin/pin` (#287): saved as is, drawn by core on WordPress 7.2+,
 * and resolved to a fallback where core can't draw it.
 *
 * @package Maestro
 */

namespace Maestro\Tests\Integration;

use Maestro\Assets;
use Maestro\Config;
use Maestro\Registry_Icons;
use Maestro\Replay;
use ReflectionMethod;
use WP_UnitTestCase;

class RegistryIconNameTest extends WP_UnitTestCase {

	const SVG = '<svg viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/></svg>';

	public function set_up() {
		parent::set_up();
		global $menu;
		$menu = array(
			5  => array( 'Posts', 'edit_posts', 'edit.php', '', 'menu-top menu-icon-post', 'menu-posts', 'dashicons-admin-post' ),
			10 => array( 'Media', 'upload_files', 'upload.php', '', 'menu-top menu-icon-media', 'menu-media', 'dashicons-admin-media' ),
		);
		delete_option( 'maestro_config' );
	}

	public function test_a_registry_name_is_stored_as_is() {
		( new Config() )->save( array( 'items' => array( 'edit.php' => array( 'icon' => 'core-admin/pin' ) ) ) );
		$config = ( new Config() )->get();
		$this->assertSame( 'core-admin/pin', $config['items']['edit.php']['icon'] );
	}

	public function test_a_malformed_name_is_dropped() {
		( new Config() )->save( array( 'items' => array( 'edit.php' => array( 'icon' => 'core/Pin' ) ) ) );
		$config = ( new Config() )->get();
		$this->assertArrayNotHasKey( 'icon', $config['items']['edit.php'] ?? array() );
	}

	public function test_an_unknown_name_leaves_the_row_its_own_icon() {
		global $menu;
		( new Config() )->save( array( 'items' => array( 'edit.php' => array( 'icon' => 'maestro-gone/nothing' ) ) ) );

		( new Replay( new Config() ) )->replay();

		$this->assertSame( 'dashicons-admin-post', $menu[5][6], 'No broken image and no blank: the row keeps its icon.' );
		$this->assertStringContainsString( 'menu-icon-post', $menu[5][4] );
		$this->assertStringNotContainsString( 'maestro-mask-icon', $menu[5][4] );
	}

	public function test_a_registered_name_is_drawn_by_core_or_falls_back_to_its_data_uri() {
		global $menu;
		$this->require_registry();
		wp_register_icon_collection( 'maestro-test', array( 'label' => 'Maestro Test' ) );
		wp_register_icon( 'maestro-test/square', array( 'label' => 'Square', 'content' => self::SVG ) );

		try {
			( new Config() )->save( array( 'items' => array( 'edit.php' => array( 'icon' => 'maestro-test/square' ) ) ) );
			$replay = new Replay( new Config() );
			$replay->replay();

			if ( Registry_Icons::renders_names() ) {
				// 7.2+: menu-header.php prints the inline SVG itself.
				$this->assertSame( 'maestro-test/square', $menu[5][6] );
				$this->assertStringNotContainsString( 'maestro-mask-icon', $menu[5][4] );
			} else {
				// 7.1: the same icon as a data URI, painted through the mask.
				$expected = Registry_Icons::data_uri( wp_get_icon( 'maestro-test/square', array( 'size' => null ) ) );
				$this->assertSame( $expected, $menu[5][6] );
				$this->assertStringContainsString( 'maestro-mask-icon', $menu[5][4] );
				$this->assertStringNotContainsString( 'menu-icon-post', $menu[5][4] );
			}
		} finally {
			wp_unregister_icon( 'maestro-test/square' );
			wp_unregister_icon_collection( 'maestro-test' );
		}
	}

	public function test_core_admin_name_falls_back_to_the_core_icon_of_the_same_name() {
		$this->require_registry();
		$registry = \WP_Icons_Registry::get_instance();
		if ( $registry->is_registered( 'core-admin/pin' ) ) {
			$this->assertSame( Registry_Icons::renders_names() ? 'core-admin/pin' : Registry_Icons::data_uri( wp_get_icon( 'core-admin/pin', array( 'size' => null ) ) ), Registry_Icons::resolve_name( 'core-admin/pin' ) );
			return;
		}
		// 7.1 has no core-admin collection; core/{name} stands in.
		$core = null;
		foreach ( $registry->get_registered_icons() as $icon ) {
			if ( 0 === strpos( (string) $icon['name'], 'core/' ) ) {
				$core = substr( (string) $icon['name'], 5 );
				break;
			}
		}
		$this->assertNotNull( $core, 'Core registers icons on 7.1.' );
		$this->assertSame(
			Registry_Icons::data_uri( wp_get_icon( 'core/' . $core, array( 'size' => null ) ) ),
			Registry_Icons::resolve_name( 'core-admin/' . $core )
		);
	}

	public function test_core_icons_carry_their_name_only_where_core_draws_names() {
		$this->require_registry();
		$icons = ( new Registry_Icons() )->icons();
		$named = array_filter(
			$icons,
			function ( $icon ) {
				return isset( $icon['name'] );
			}
		);
		if ( ! Registry_Icons::renders_names() ) {
			$this->assertSame( array(), $named, 'Before 7.2 the picker stores data URIs only.' );
			return;
		}
		$this->assertNotEmpty( $named );
		foreach ( $named as $icon ) {
			$this->assertMatchesRegularExpression( '#^core(-admin)?/#', $icon['name'] );
			$this->assertSame( $icon['name'], Config::sanitize_icon( $icon['name'] ) );
		}
	}

	public function test_a_plugin_icon_keeps_its_data_uri_in_the_picker() {
		$this->require_registry();
		wp_register_icon_collection( 'maestro-test', array( 'label' => 'Maestro Test' ) );
		wp_register_icon( 'maestro-test/square', array( 'label' => 'Square', 'content' => self::SVG ) );
		try {
			foreach ( ( new Registry_Icons() )->icons() as $icon ) {
				if ( 'Square (Maestro Test)' === $icon['label'] ) {
					$this->assertArrayNotHasKey( 'name', $icon, 'Survives the plugin being removed.' );
					return;
				}
			}
			$this->fail( 'The plugin icon is offered.' );
		} finally {
			wp_unregister_icon( 'maestro-test/square' );
			wp_unregister_icon_collection( 'maestro-test' );
		}
	}

	public function test_icon_set_of_places_a_registry_name_on_the_wordpress_tab() {
		$this->require_registry();
		wp_register_icon_collection( 'maestro-test', array( 'label' => 'Maestro Test' ) );
		wp_register_icon( 'maestro-test/square', array( 'label' => 'Square', 'content' => self::SVG ) );
		try {
			$method = new ReflectionMethod( Assets::class, 'icon_set_of' );
			$method->setAccessible( true );
			$assets = new Assets( new Config(), new Replay( new Config() ) );
			$this->assertSame( 'registry', $method->invoke( $assets, 'maestro-test/square' ) );
			$this->assertSame( '', $method->invoke( $assets, 'maestro-gone/nothing' ) );
		} finally {
			wp_unregister_icon( 'maestro-test/square' );
			wp_unregister_icon_collection( 'maestro-test' );
		}
	}

	private function require_registry() {
		if ( ! Registry_Icons::available() ) {
			$this->markTestSkipped( 'The icon registry needs WordPress 7.1.' );
		}
	}
}
