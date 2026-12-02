<?php
/**
 * The plans, menu planner, kitchen days, delivery zones, delivery slots and settings screens.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus\Admin;

use LogicWeft\Meals\Catalog\Allergens;
use LogicWeft\Meals\Catalog\DietLabels;
use LogicWeft\Meals\Catalog\Labels;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Vendor\WcOpsCore\Assets\Assets;
use LogicWeft\Meals\Vendor\WcOpsCore\Assets\ViteManifest;

/**
 * Submenus under Meals (Api::MENU_SLUG), adapted from Dispatch's admin screens: each is a mount for the apps/admin
 * React app, enqueued through the core's Assets layer only on these screens, with WordPress's React; its config
 * (REST root, nonce, words) is an inline script.
 */
final class Screens {

	public const CONFIG_GLOBAL = 'LwmealsAdmin';

	private const PREFIX = 'lwmeals-';

	/**
	 * Hook suffix of each added page => screen id.
	 *
	 * @var array<string, string>
	 */
	private static array $hooks = array();

	/**
	 * Screen id => [page title, menu title, capability].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function screens(): array {
		return array(
			'plans'        => array( __( 'Meal plans', 'logicweft-meals' ), __( 'Plans', 'logicweft-meals' ), Roles::CAP_MANAGE_MENUS ),
			'menus'        => array( __( 'Menu planner', 'logicweft-meals' ), __( 'Menu planner', 'logicweft-meals' ), Roles::CAP_MANAGE_MENUS ),
			'kitchen-days' => array( __( 'Kitchen days', 'logicweft-meals' ), __( 'Kitchen days', 'logicweft-meals' ), Roles::CAP_MANAGE_MENUS ),
			'zones'        => array( __( 'Delivery zones', 'logicweft-meals' ), __( 'Delivery zones', 'logicweft-meals' ), Roles::CAP_MANAGE_MENUS ),
			'slots'        => array( __( 'Delivery slots', 'logicweft-meals' ), __( 'Delivery slots', 'logicweft-meals' ), Roles::CAP_MANAGE_MENUS ),
			'settings'     => array( __( 'Settings', 'logicweft-meals' ), __( 'Settings', 'logicweft-meals' ), Roles::CAP_MANAGE_SETTINGS ),
		);
	}

	/**
	 * Hooks the menu and assets.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Adds the submenus.
	 */
	public static function menu(): void {
		foreach ( self::screens() as $id => [ $title, $menu, $cap ] ) {
			$hook = add_submenu_page( Api::MENU_SLUG, $title, $menu, $cap, self::PREFIX . $id, array( self::class, 'render' ) );
			if ( is_string( $hook ) ) {
				self::$hooks[ $hook ] = $id;
			}
		}
	}

	/**
	 * The screen id for an admin page hook suffix, or '' when it is not one of these.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function screen_for( string $hook ): string {
		return self::$hooks[ $hook ] ?? '';
	}

	/**
	 * A screen's admin URL.
	 *
	 * @param string $id Screen id.
	 */
	public static function url( string $id ): string {
		return admin_url( 'admin.php?page=' . self::PREFIX . $id );
	}

	/**
	 * Prints the mount for the current screen.
	 */
	public static function render(): void {
		$id = self::screen_for( (string) current_action() );
		if ( '' === $id || ! current_user_can( self::screens()[ $id ][2] ) ) {
			return;
		}
		echo '<div class="wrap lwmeals-admin-wrap"><h1 class="wp-heading-inline">' . esc_html( self::screens()[ $id ][0] ) . '</h1>';
		echo '<div id="lwmeals-admin" class="lwmeals-app lwmeals-admin" data-screen="' . esc_attr( $id ) . '">';
		echo '<p class="lwmeals-admin__loading">' . esc_html__( 'Loading…', 'logicweft-meals' ) . '</p>';
		echo '<noscript>' . esc_html__( 'This screen needs JavaScript.', 'logicweft-meals' ) . '</noscript>';
		echo '</div></div>';
	}

	/**
	 * Enqueues the admin app on these screens only.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue( $hook ): void {
		$id = self::screen_for( (string) $hook );
		if ( '' === $id || ! current_user_can( self::screens()[ $id ][2] ) ) {
			return;
		}
		$assets = new Assets( 'lwmeals', LWMEALS_VERSION, new ViteManifest( plugin_dir_path( LWMEALS_FILE ) . 'assets/', plugin_dir_url( LWMEALS_FILE ) . 'assets/' ) );
		// React from WordPress (handles since 6.6), never bundled: the build maps its imports to these globals.
		foreach ( array( 'react', 'react-dom', 'react-jsx-runtime' ) as $handle ) {
			wp_enqueue_script( $handle );
		}
		$assets->config( 'admin', self::CONFIG_GLOBAL, self::config( $id ) );
		$assets->app( 'admin' );
	}

	/**
	 * Runtime config for the app.
	 *
	 * @param string $screen Screen id.
	 * @return array<string, mixed>
	 */
	public static function config( string $screen ): array {
		$links = array();
		foreach ( array_keys( self::screens() ) as $id ) {
			$links[ $id ] = esc_url_raw( self::url( $id ) );
		}
		return array(
			'screen'     => $screen,
			'restRoot'   => esc_url_raw( rest_url( Api::REST_NAMESPACE . '/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'locale'     => str_replace( '_', '-', determine_locale() ),
			'weekStart'  => (int) Settings::get( Settings::WEEK_STARTS_ON ),
			'today'      => Calendar::site()->today()->value,
			'timezone'   => wp_timezone_string(),
			'links'      => $links,
			'newProduct' => esc_url_raw( admin_url( 'post-new.php?post_type=product' ) ),
			'lists'      => array(
				'allergens'   => Allergens::labels(),
				'diet_labels' => DietLabels::labels(),
				'preferences' => Labels::preferences(),
			),
			'labels'     => AdminStrings::all(),
		);
	}
}
