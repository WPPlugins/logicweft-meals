<?php
/**
 * The one notice after activation.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Admin;

use LogicWeft\Meals\Setup\SetupPage;
use LogicWeft\Meals\Install\Roles;

/**
 * A single dismissible "set up your meal plans" notice after activation, shown only on the Dashboard, Plugins and
 * plugin screens, until dismissed or until setup is finished. It links to the setup wizard. Nothing
 * else nags.
 */
final class ActivationNotice {

	public const OPTION = 'lwmeals_activation_notice';
	private const NONCE = 'lwmeals_dismiss_activation';

	/**
	 * Hooks the notice and its dismiss action.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_post_lwmeals_dismiss_activation', array( self::class, 'dismiss' ) );
	}

	/**
	 * Prints the notice where allowed.
	 */
	public static function render(): void {
		if ( ! get_option( self::OPTION ) || ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) || ! self::allowed_screen() ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=lwmeals_dismiss_activation' ), self::NONCE );
		$start   = admin_url( 'admin.php?page=' . SetupPage::SLUG );
		wp_admin_notice(
			sprintf(
				'%1$s <a href="%2$s">%3$s</a> · <a href="%4$s">%5$s</a>',
				esc_html__( 'LogicWeft Meals is active. The setup takes under 10 minutes: your kind of business, a first plan and where you deliver.', 'logicweft-meals' ),
				esc_url( $start ),
				esc_html__( 'Set up your meal plans', 'logicweft-meals' ),
				esc_url( $dismiss ),
				esc_html__( 'Dismiss', 'logicweft-meals' )
			),
			array( 'type' => 'info' )
		);
	}

	/**
	 * Dismisses it for the site.
	 */
	public static function dismiss(): void {
		check_admin_referer( self::NONCE );
		if ( current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			delete_option( self::OPTION );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Dashboard, Plugins and plugin screens only.
	 */
	public static function allowed_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}
		return in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || Menu::is_plugin_screen();
	}
}
