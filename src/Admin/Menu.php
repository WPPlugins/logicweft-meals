<?php
/**
 * The admin menu.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Admin;

use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;

/**
 * The top-level "Meals" menu. Each area (plans, menu planner, kitchen days, zones, slots, settings) adds a submenu to
 * Api::MENU_SLUG from its own class; add-ons add their screens the same way. The top page is an overview with
 * links into the areas.
 */
final class Menu {

	/**
	 * Hooks the menu.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add' ), 9 );
	}

	/**
	 * Adds the top-level page.
	 */
	public static function add(): void {
		add_menu_page(
			__( 'LogicWeft Meals', 'logicweft-meals' ),
			__( 'Meals', 'logicweft-meals' ),
			Roles::CAP_VIEW_SUBSCRIPTIONS,
			Api::MENU_SLUG,
			array( self::class, 'render' ),
			'dashicons-carrot',
			56
		);
		add_submenu_page( Api::MENU_SLUG, __( 'Overview', 'logicweft-meals' ), __( 'Overview', 'logicweft-meals' ), Roles::CAP_VIEW_SUBSCRIPTIONS, Api::MENU_SLUG, array( self::class, 'render' ) );
	}

	/**
	 * Renders the overview page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::CAP_VIEW_SUBSCRIPTIONS ) ) {
			return;
		}
		echo '<div class="wrap lwmeals-admin"><h1>' . esc_html__( 'LogicWeft Meals', 'logicweft-meals' ) . '</h1>';
		echo '<p>' . esc_html__( 'Meal plan subscriptions with weekly menus, meal picks, skips and pauses, pay each cycle, and kitchen, packing and delivery work, on WooCommerce.', 'logicweft-meals' ) . '</p>';
		/**
		 * Prints overview panels (each area adds its own).
		 *
		 * @since 0.1.0
		 */
		do_action( 'lwmeals_admin_overview' ); // Hooks::ADMIN_OVERVIEW.
		echo '</div>';
	}

	/**
	 * Whether the current admin screen belongs to the plugin (notices are limited to these, the Dashboard,
	 * Plugins and WooCommerce screens).
	 */
	public static function is_plugin_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		return str_contains( (string) $screen->id, Api::MENU_SLUG );
	}
}
