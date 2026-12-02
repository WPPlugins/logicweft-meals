<?php
/**
 * Roles and capabilities.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Install;

/**
 * The five business roles (docs/spec.md "Roles and capabilities"). Administrators and WooCommerce shop managers get
 * every capability. Every REST route and admin action checks one of these capabilities, never a role name. map()
 * is pure for tests.
 */
final class Roles {

	public const VERSION        = 1;
	public const VERSION_OPTION = 'lwmeals_roles_version';

	public const OWNER   = 'lwmeals_owner';
	public const MANAGER = 'lwmeals_manager';
	public const KITCHEN = 'lwmeals_kitchen';
	public const PACKER  = 'lwmeals_packer';
	public const DRIVER  = 'lwmeals_driver';

	public const CAP_MANAGE_SETTINGS      = 'lwmeals_manage_settings';
	public const CAP_MANAGE_MENUS         = 'lwmeals_manage_menus';
	public const CAP_VIEW_SUBSCRIPTIONS   = 'lwmeals_view_subscriptions';
	public const CAP_MANAGE_SUBSCRIPTIONS = 'lwmeals_manage_subscriptions';
	public const CAP_VIEW_PRODUCTION      = 'lwmeals_view_production';
	public const CAP_PACK                 = 'lwmeals_pack';
	public const CAP_DELIVER              = 'lwmeals_deliver';
	public const CAP_CLOSE_DAY            = 'lwmeals_close_day';
	public const CAP_USE_OPERATOR_APP     = 'lwmeals_use_operator_app';

	/**
	 * Roles besides ours that get every capability of this plugin.
	 */
	public const FULL_ACCESS_ROLES = array( 'administrator', 'shop_manager' );

	/**
	 * WooCommerce order capabilities for the owner and manager, who work with orders in wp-admin too.
	 */
	private const ORDER_CAPS = array( 'read_shop_order', 'edit_shop_order', 'edit_shop_orders', 'edit_others_shop_orders', 'edit_published_shop_orders', 'read_private_shop_orders' );

	/**
	 * Every capability of this plugin.
	 *
	 * @return string[]
	 */
	public static function capabilities(): array {
		return array(
			self::CAP_MANAGE_SETTINGS,
			self::CAP_MANAGE_MENUS,
			self::CAP_VIEW_SUBSCRIPTIONS,
			self::CAP_MANAGE_SUBSCRIPTIONS,
			self::CAP_VIEW_PRODUCTION,
			self::CAP_PACK,
			self::CAP_DELIVER,
			self::CAP_CLOSE_DAY,
			self::CAP_USE_OPERATOR_APP,
		);
	}

	/**
	 * Role => capabilities (each granted true).
	 *
	 * @return array<string, string[]>
	 */
	public static function map(): array {
		$manager = array_values( array_diff( self::capabilities(), array( self::CAP_MANAGE_SETTINGS ) ) );
		return array(
			self::OWNER   => array_merge( array( 'read', 'manage_woocommerce', 'view_woocommerce_reports' ), self::ORDER_CAPS, self::capabilities() ),
			self::MANAGER => array_merge( array( 'read' ), self::ORDER_CAPS, $manager ),
			self::KITCHEN => array( 'read', self::CAP_VIEW_PRODUCTION, self::CAP_USE_OPERATOR_APP ),
			self::PACKER  => array( 'read', self::CAP_VIEW_PRODUCTION, self::CAP_PACK, self::CAP_USE_OPERATOR_APP ),
			self::DRIVER  => array( 'read', self::CAP_DELIVER, self::CAP_USE_OPERATOR_APP ),
		);
	}

	/**
	 * Translated role names.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::OWNER   => __( 'Business owner', 'logicweft-meals' ),
			self::MANAGER => __( 'Meals manager', 'logicweft-meals' ),
			self::KITCHEN => __( 'Kitchen', 'logicweft-meals' ),
			self::PACKER  => __( 'Packer', 'logicweft-meals' ),
			self::DRIVER  => __( 'Driver', 'logicweft-meals' ),
		);
	}

	/**
	 * Creates or refreshes the roles and gives administrators and shop managers every capability. Idempotent.
	 */
	public static function install(): void {
		$labels = self::labels();
		foreach ( self::map() as $role => $caps ) {
			remove_role( $role ); // Refresh: a later version may change a role's capabilities.
			add_role( $role, $labels[ $role ], array_fill_keys( $caps, true ) );
		}
		foreach ( self::FULL_ACCESS_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::capabilities() as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
		update_option( self::VERSION_OPTION, self::VERSION, true );
	}

	/**
	 * Reinstalls the roles when this version changed them.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Removes the roles and the capabilities given to administrators and shop managers.
	 */
	public static function uninstall(): void {
		foreach ( array_keys( self::map() ) as $role ) {
			remove_role( $role );
		}
		foreach ( self::FULL_ACCESS_ROLES as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				foreach ( self::capabilities() as $cap ) {
					$role->remove_cap( $cap );
				}
			}
		}
		delete_option( self::VERSION_OPTION );
	}
}
