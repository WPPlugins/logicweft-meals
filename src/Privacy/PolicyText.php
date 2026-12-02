<?php
/**
 * Suggested privacy policy text.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Privacy;

/**
 * The text shown under Settings → Privacy → Policy guide, for the owner to adapt: what is kept with a meal plan,
 * food preferences, the plan's emails, staff and drivers, cash on delivery, and export and erasure.
 */
final class PolicyText {

	/**
	 * `admin_init`: registers the text.
	 */
	public static function add(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'LogicWeft Meals', 'logicweft-meals' ), wp_kses_post( self::content() ) );
		}
	}

	/**
	 * The suggested text (HTML).
	 */
	public static function content(): string {
		$p = static fn( string $text ): string => '<p>' . esc_html( $text ) . '</p>';
		return '<h2>' . esc_html__( 'Meal plans', 'logicweft-meals' ) . '</h2>'
			. '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Change it to match how your business makes and delivers meals.', 'logicweft-meals' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'logicweft-meals' ) . '</strong></p>'
			. $p( __( 'When you subscribe to a meal plan, we keep the plan, your delivery address and phone number, the delivery time you chose, the meals you pick for each day, any days you skip or weeks you pause, and, if you cancel, the reason you chose. Each billing period is a normal order in our shop, which you pay; we never store your card details.', 'logicweft-meals' ) )
			. $p( __( 'You can choose food preferences from our list (for example "No nuts"), so we never send you a dish that does not suit them. We do not ask for or keep health information.', 'logicweft-meals' ) )
			. $p( __( 'We email you about your plan: when it starts, when a new menu is out, when your week is locked, when a payment is due, and when it is paused, resumed or cancelled. We keep a short record of these emails (which email, when, and a shortened form of your address) to avoid sending them twice; it is deleted automatically after a while.', 'logicweft-meals' ) )
			. $p( __( 'Our kitchen sees the meals and food preferences for each day. Our packers and drivers see your name, phone number, address and delivery notes for the day of delivery so they can reach you. If a driver taps "Open in maps" or "Call", your address or number is opened in the app on their own device. For cash on delivery we record the cash collected and who collected it, to balance the day\'s takings.', 'logicweft-meals' ) )
			. $p( __( 'You can ask for a copy of the data we hold about you, or ask us to erase it. When we erase it, your address, phone number and food preferences are removed from past deliveries and from plans that have ended, together with the record of emails we sent you. A plan that is still running keeps them until it ends. The dates, meal counts and amounts stay, without your details, so our kitchen and takings records stay correct. Orders and invoices are kept as the law requires.', 'logicweft-meals' ) );
	}
}
