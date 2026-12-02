<?php
/**
 * The notice shown when the database tables could not be created.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Admin;

use LogicWeft\Meals\Install\Installer;

/**
 * When the install could not create every table (Installer::failed()), the plugin registers nothing else and this
 * error notice names the missing tables, on the Dashboard, Plugins and WooCommerce screens, for users who can
 * activate plugins. The install is tried again on the next dashboard request.
 */
final class InstallNotice {

	/**
	 * Hooks the notice.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
	}

	/**
	 * Prints the notice.
	 */
	public static function render(): void {
		$missing = Installer::missing_from_last_install();
		if ( array() === $missing || ! current_user_can( 'activate_plugins' ) || ! self::allowed_screen() ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p>%3$s</p></div>',
			esc_html__( 'LogicWeft Meals could not create its database tables.', 'logicweft-meals' ),
			esc_html(
				sprintf(
					/* translators: %s: comma-separated database table names. */
					__( 'Missing: %s.', 'logicweft-meals' ),
					implode( ', ', $missing )
				)
			),
			esc_html__( 'Plans, menus and subscriptions stay off until they exist. It tries again each time you open the dashboard; if this notice stays, ask your host to check that the database user can create tables.', 'logicweft-meals' )
		);
	}

	/**
	 * Dashboard, Plugins and WooCommerce screens.
	 */
	private static function allowed_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return null !== $screen && ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || str_starts_with( (string) $screen->id, 'woocommerce' ) );
	}
}
