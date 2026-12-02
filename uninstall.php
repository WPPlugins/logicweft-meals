<?php
/**
 * Uninstall: nothing is removed unless the owner turned on "Delete all data on uninstall"; then the plugin's
 * tables, options, transients, user meta and roles go. WooCommerce orders and products always stay.
 *
 * @package LogicWeft\Meals
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/logicweft-meals-autoload.php';

\LogicWeft\Meals\Install\Installer::uninstall();
