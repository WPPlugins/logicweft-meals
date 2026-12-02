<?php
/**
 * Plugin Name:          LogicWeft Meals – Meal Subscriptions, Weekly Menus and Tiffin Plans for WooCommerce
 * Plugin URI:           https://logicweft.com/plugins
 * Description:          Meal plan subscriptions on WooCommerce for meal prep companies, tiffin services and diet meal plans: weekly menus, meal picks, skips and pauses before a cut-off, pay each cycle, and an Operator App for the kitchen, packers and drivers.
 * Version:              1.0.0
 * Author:               LogicWeft
 * Author URI:           https://logicweft.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          logicweft-meals
 * Domain Path:          /languages
 * Requires at least:    6.6
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.5
 * WC tested up to:      11.3
 *
 * @package LogicWeft\Meals
 */

defined( 'ABSPATH' ) || exit;

define( 'LWMEALS_VERSION', '1.0.0' );
define( 'LWMEALS_FILE', __FILE__ );
define( 'LWMEALS_PATH', plugin_dir_path( __FILE__ ) );
define( 'LWMEALS_URL', plugin_dir_url( __FILE__ ) );

require_once LWMEALS_PATH . 'logicweft-meals-autoload.php';

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', LWMEALS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', LWMEALS_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! \LogicWeft\Meals\Requirements::met() ) {
			return; // Requirements shows its single admin notice.
		}
		\LogicWeft\Meals\Plugin::boot();
	}
);

register_activation_hook( __FILE__, array( \LogicWeft\Meals\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \LogicWeft\Meals\Install\Installer::class, 'deactivate' ) );
