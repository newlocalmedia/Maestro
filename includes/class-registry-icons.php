<?php
/**
 * The picker's WordPress icon set, read from core's icon registry (7.1+).
 *
 * Every registered icon (core's library plus any collection a plugin
 * registers) becomes an ordinary `data`-form icon: wp_get_icon()'s SVG,
 * base64-encoded. That is the form the Bootstrap set already uses, so the
 * stored value, Config::sanitize_icon(), Replay's mask path (#172) and
 * export/import need nothing new, and a saved icon keeps rendering if the
 * plugin that registered it goes away.
 *
 * The registry sanitises each icon to <svg>, <path> and <polygon>, so every
 * icon is monochrome path data, which the mask paints in the admin scheme's
 * colours.
 *
 * Route (namespace maestro/v1):
 *   GET /icons -> { icons: [ { label, terms, src } ] }, the Bootstrap file's shape
 *
 * @package Maestro
 */

namespace Maestro;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the registry icon list and serves it to the picker.
 *
 * @package Maestro
 */
class Registry_Icons {

	/**
	 * The fill Bootstrap icons bake in: what a browser without CSS masks shows.
	 */
	const FALLBACK_FILL = '#a7aaad';

	/**
	 * WordPress's own icon collections: always registered on 7.2+, so the
	 * picker can store their icons by name.
	 */
	const CORE_COLLECTIONS = array( 'core', 'core-admin' );

	/**
	 * The list, built once per request.
	 *
	 * @var array|null
	 */
	private $icons = null;

	/**
	 * Register the REST-init hook. Called once, from boot(); other instances
	 * (Assets' own, tests) only build the list.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Whether this WordPress has an icon registry (7.1+).
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_get_icon' )
			&& class_exists( 'WP_Icons_Registry' )
			&& class_exists( 'WP_Icon_Collections_Registry' );
	}

	/**
	 * Whether this WordPress draws an icon registry name stored in the menu
	 * (`core-admin/pin`) as inline SVG: menu-header.php does from 7.2. Before
	 * that, core treats the name as an image URL and prints a broken <img>.
	 *
	 * @return bool
	 */
	public static function renders_names() {
		return self::available()
			&& function_exists( 'wp_is_valid_icon_name' )
			&& method_exists( 'WP_Icons_Registry', 'get_admin_icon_name_for_dashicon' );
	}

	/**
	 * The icon to put in the menu for a stored registry name (#287), with a
	 * fallback for a site that runs an older WordPress than the one the name
	 * was picked on, or lost the plugin that registered it.
	 *
	 *   - 7.2+, name registered: the name itself; core prints the inline SVG.
	 *   - 7.1, name registered: its SVG as a data URI, which Replay paints
	 *     through the #172 mask, so it looks the same.
	 *   - `core-admin/{x}` that is not registered (7.1 has no core-admin
	 *     collection) but `core/{x}` is: that icon, by the same two rules.
	 *     7.2 registers both names from one file.
	 *   - Anything else, including WordPress before 7.1: '' and the row keeps
	 *     its own icon, rather than a blank or a broken image.
	 *
	 * @param string $name Icon registry name.
	 * @return string Icon value for $menu[6], or '' to leave the row's icon alone.
	 */
	public static function resolve_name( $name ) {
		$name = (string) $name;
		if ( ! self::available() || ! Config::is_icon_name( $name ) ) {
			return '';
		}
		$candidates = array( $name );
		if ( 0 === strpos( $name, 'core-admin/' ) ) {
			$candidates[] = 'core/' . substr( $name, strlen( 'core-admin/' ) );
		}
		$registry = \WP_Icons_Registry::get_instance();
		foreach ( $candidates as $candidate ) {
			if ( ! $registry->is_registered( $candidate ) ) {
				continue;
			}
			if ( self::renders_names() ) {
				return $candidate;
			}
			$src = self::data_uri( wp_get_icon( $candidate, array( 'size' => null ) ) );
			return strlen( $src ) <= Config::MAX_DATA_URI_BYTES ? $src : '';
		}
		return '';
	}

	/**
	 * Register the /icons route.
	 *
	 * @return void
	 */
	public function register_routes() {
		if ( ! self::available() ) {
			return;
		}
		register_rest_route(
			Rest::NS,
			'/icons',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_icons' ),
				'permission_callback' => function () {
					return current_user_can( capability() );
				},
			)
		);
	}

	/**
	 * REST callback.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_icons() {
		return rest_ensure_response( array( 'icons' => $this->icons() ) );
	}

	/**
	 * Whether a stored icon value is one of the registry's icons.
	 *
	 * @param string $icon Icon value from $menu[6].
	 * @return bool
	 */
	public function has( $icon ) {
		if ( ! self::available() ) {
			return false;
		}
		if ( Config::is_icon_name( $icon ) ) {
			return '' !== self::resolve_name( $icon );
		}
		foreach ( $this->icons() as $entry ) {
			if ( $entry['src'] === $icon ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every registered icon as a picker entry, in registration order.
	 *
	 * An icon that yields no <svg>, or whose data URI would exceed what
	 * Config::sanitize_icon() stores, is left out rather than offered and then
	 * dropped on save.
	 *
	 * An icon whose SVG matches one already listed is left out too. WordPress
	 * 7.2 registers most admin icons twice, as core/{name} and
	 * core-admin/{name}, from the same file; the picker would otherwise show
	 * each one twice. The first registration wins, so core's own name and
	 * label are kept, and an icon that is only in core-admin (such as Pin)
	 * is still offered.
	 *
	 * On 7.2+, an icon from WordPress's own collections (core, core-admin)
	 * also carries its `name`, which the picker stores instead of the data URI
	 * (#287): core then draws it the way it draws its own menu icons, and
	 * Replay falls back to the data URI if the site goes back below 7.2. A
	 * plugin's icon keeps the data URI only, so it still shows after that
	 * plugin is gone.
	 *
	 * @return array[] Each { label, terms, src, name? }.
	 */
	public function icons() {
		if ( null !== $this->icons ) {
			return $this->icons;
		}
		$this->icons = array();
		if ( ! self::available() ) {
			return $this->icons;
		}

		$collections = array();
		foreach ( \WP_Icon_Collections_Registry::get_instance()->get_all_registered() as $collection ) {
			if ( isset( $collection['slug'] ) ) {
				$collections[ (string) $collection['slug'] ] = isset( $collection['label'] ) ? (string) $collection['label'] : (string) $collection['slug'];
			}
		}

		$seen  = array();
		$names = self::renders_names();
		foreach ( \WP_Icons_Registry::get_instance()->get_registered_icons() as $icon ) {
			if ( empty( $icon['name'] ) ) {
				continue;
			}
			$name = (string) $icon['name'];
			$src  = self::data_uri( wp_get_icon( $name, array( 'size' => null ) ) );
			if ( '' === $src || strlen( $src ) > Config::MAX_DATA_URI_BYTES || isset( $seen[ $src ] ) ) {
				continue;
			}
			$seen[ $src ] = true;

			$parts      = explode( '/', $name, 2 );
			$slug       = isset( $icon['collection'] ) ? (string) $icon['collection'] : $parts[0];
			$collection = isset( $collections[ $slug ] ) ? $collections[ $slug ] : $slug;
			$label      = isset( $icon['label'] ) && '' !== (string) $icon['label'] ? (string) $icon['label'] : $name;
			$words      = str_replace( array( '/', '-' ), ' ', $name );

			$entry = array(
				// A plugin's collection is named in the tooltip; core's is the tab itself.
				'label' => 'core' === $slug
					/* translators: 1: icon name, 2: icon collection name. */
					? $label : sprintf( __( '%1$s (%2$s)', 'maestro-menu-editor' ), $label, $collection ),
				'terms' => strtolower( $words . ' ' . $collection ),
				'src'   => $src,
			);
			if ( $names && in_array( $parts[0], self::CORE_COLLECTIONS, true ) && Config::is_icon_name( $name ) ) {
				$entry['name'] = $name;
			}
			$this->icons[] = $entry;
		}
		return $this->icons;
	}

	/**
	 * An SVG from wp_get_icon() as a base64 data URI, with the fallback fill.
	 *
	 * The registry strips `fill` from the <svg> element, so without one a
	 * browser that cannot mask would paint the icon black. The fill is the
	 * same grey Bootstrap icons carry; with a mask it is never seen.
	 *
	 * @param string $svg SVG markup.
	 * @return string Data URI, or '' when there is no <svg>.
	 */
	public static function data_uri( $svg ) {
		$svg = (string) $svg;
		if ( '' === $svg ) {
			return '';
		}
		$processor = new \WP_HTML_Tag_Processor( $svg );
		if ( ! $processor->next_tag( 'svg' ) ) {
			return '';
		}
		if ( null === $processor->get_attribute( 'xmlns' ) ) {
			$processor->set_attribute( 'xmlns', 'http://www.w3.org/2000/svg' ); // An SVG image needs its namespace.
		}
		$processor->set_attribute( 'fill', self::FALLBACK_FILL );
		// Decorative attributes from wp_get_icon() mean nothing inside an image.
		$processor->remove_attribute( 'aria-hidden' );
		$processor->remove_attribute( 'focusable' );

		return 'data:image/svg+xml;base64,' . base64_encode( trim( $processor->get_updated_html() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes an SVG for a data URI, as core's own menu icons are.
	}
}
