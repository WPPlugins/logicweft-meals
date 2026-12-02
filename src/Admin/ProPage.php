<?php
/**
 * The "Meals Pro" page.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Admin;

use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;

/**
 * The plugin's one Pro page (WordPress.org guideline 11): a submenu under Meals with a short list of what the
 * separate Pro plugin adds and one link to logicweft.com. No prices, remote images, tracking or notices; nothing
 * else in this plugin mentions Pro. Hidden when Pro is active or when `lwmeals_show_pro_page` returns false.
 * The list names only what Pro 1.0 is planned to ship (docs/spec.md); a line comes off if it does not ship.
 */
final class ProPage {

	public const SLUG = 'lwmeals-pro';

	public const URL = 'https://logicweft.com/pricing';

	/**
	 * Hooks the submenu (late, so it is the last entry under Meals).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add' ), 99 );
	}

	/**
	 * Whether the page shows: not when LogicWeft Meals Pro is active.
	 */
	public static function visible(): bool {
		$show = ! class_exists( '\\LogicWeft\\MealsPro\\Plugin' );
		/**
		 * Whether to show the Meals → Meals Pro page. False hides it, e.g. for an agency's client sites.
		 *
		 * @since 0.1.0
		 * @param bool $show True unless LogicWeft Meals Pro is active.
		 */
		return (bool) apply_filters( 'lwmeals_show_pro_page', $show ); // Hooks::SHOW_PRO_PAGE.
	}

	/**
	 * Adds the submenu.
	 */
	public static function add(): void {
		if ( ! self::visible() ) {
			return;
		}
		add_submenu_page(
			Api::MENU_SLUG,
			__( 'LogicWeft Meals Pro', 'logicweft-meals' ),
			__( 'Meals Pro', 'logicweft-meals' ),
			Roles::CAP_MANAGE_SETTINGS,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * What Pro adds: title => one line.
	 *
	 * @return array<string, string>
	 */
	public static function features(): array {
		return array(
			__( 'Automatic renewals', 'logicweft-meals' ) => __( 'Charge each cycle to the customer\'s saved card or mandate through Stripe or Razorpay, with retries.', 'logicweft-meals' ),
			__( 'Meal labels and nutrition', 'logicweft-meals' ) => __( 'Print labels with ingredients, allergens and a use-by date, and show calories and macros per meal.', 'logicweft-meals' ),
			__( 'WhatsApp and SMS', 'logicweft-meals' )   => __( 'Send pick reminders, payment links and delivery updates through your own provider.', 'logicweft-meals' ),
			__( 'Retention', 'logicweft-meals' )          => __( 'Win-back emails after a pause or cancellation, and churn and revenue reports with CSV export.', 'logicweft-meals' ),
		);
	}

	/**
	 * Renders the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Roles::CAP_MANAGE_SETTINGS ) ) {
			return;
		}
		echo '<div class="wrap lwmeals-admin lwmeals-pro-page">';
		echo '<h1>' . esc_html__( 'LogicWeft Meals Pro', 'logicweft-meals' ) . '</h1>';
		echo '<p>' . esc_html__( 'LogicWeft Meals is complete on its own. Pro is a separate, paid plugin for meal businesses that want cards charged automatically or more tools as they grow. It adds:', 'logicweft-meals' ) . '</p>';
		echo '<ul class="ul-disc lwmeals-pro-page__list">';
		foreach ( self::features() as $title => $line ) {
			echo '<li><strong>' . esc_html( $title ) . '</strong> — ' . esc_html( $line ) . '</li>';
		}
		echo '</ul>';
		echo '<p>' . esc_html__( 'Your plans, menus, subscribers and orders stay where they are: Pro adds to them, and if you remove it, everything in LogicWeft Meals keeps working.', 'logicweft-meals' ) . '</p>';
		printf(
			'<p><a class="button button-primary" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a></p>',
			esc_url( self::URL ),
			esc_html__( 'Read about Pro on logicweft.com', 'logicweft-meals' ),
			/* translators: accessibility text for a link that opens in a new tab. */
			esc_html__( '(opens in a new tab)', 'logicweft-meals' )
		);
		echo '</div>';
	}
}
