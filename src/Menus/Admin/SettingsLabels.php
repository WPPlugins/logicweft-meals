<?php
/**
 * Words for the settings schema.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus\Admin;

use LogicWeft\Meals\Settings\Settings;

/**
 * Labels, help and choice labels for every core setting (copied from Dispatch's SettingsLabels), so the Settings
 * screen shows every field of Settings::fields(); add-on fields bring their own `label`, `help` and
 * `choice_labels`. A unit test checks that every core field has words here.
 */
final class SettingsLabels {

	/**
	 * One field for the Settings screen.
	 *
	 * @param string               $key   Setting key.
	 * @param array<string, mixed> $field Schema field.
	 * @return array<string, mixed>
	 */
	public static function describe( string $key, array $field ): array {
		$words   = self::core()[ $key ] ?? array();
		$labels  = (array) ( $field['choice_labels'] ?? array() ) + self::choices();
		$choices = array();
		foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
			$choice    = (string) $choice;
			$choices[] = array(
				'value' => $choice,
				'label' => (string) ( $labels[ $choice ] ?? ucfirst( str_replace( array( '_', '-' ), ' ', $choice ) ) ),
			);
		}
		return array_filter(
			array(
				'key'     => $key,
				'type'    => (string) ( $field['type'] ?? 'text' ),
				'tab'     => (string) ( $field['tab'] ?? 'general' ),
				'default' => $field['default'] ?? null,
				'min'     => $field['min'] ?? null,
				'max'     => $field['max'] ?? null,
				'empty'   => empty( $field['empty'] ) ? null : true,
				'choices' => array() === $choices ? null : $choices,
				'label'   => (string) ( $field['label'] ?? $words[0] ?? ucfirst( str_replace( '_', ' ', $key ) ) ),
				'help'    => (string) ( $field['help'] ?? $words[1] ?? '' ),
			),
			static fn( $v ): bool => null !== $v
		);
	}

	/**
	 * Core fields: key => [label, help].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function core(): array {
		return array(
			Settings::BUSINESS_TYPE            => array( __( 'Business type', 'logicweft-meals' ), __( 'What you run. The setup wizard uses it to suggest plans and cut-offs.', 'logicweft-meals' ) ),
			Settings::PUBLIC_RATE_LIMIT        => array( __( 'Requests per visitor (10 minutes)', 'logicweft-meals' ), __( 'Protects adding a plan to the cart from abuse. 0 turns the limit off.', 'logicweft-meals' ) ),
			Settings::DELETE_DATA_ON_UNINSTALL => array( __( 'Delete all data on uninstall', 'logicweft-meals' ), __( 'Removes plans\' rules, menus, subscriptions, deliveries and settings when the plugin is deleted. WooCommerce orders and products stay.', 'logicweft-meals' ) ),
			Settings::WEEK_STARTS_ON           => array( __( 'Menu weeks start on', 'logicweft-meals' ), __( 'The first day of each weekly menu and weekly cycle. Choose it before you plan menus: menus already planned keep the week they were planned for.', 'logicweft-meals' ) ),
			Settings::WEEKS_SHOWN              => array( __( 'Weeks shown to customers', 'logicweft-meals' ), __( 'Weeks of upcoming deliveries in My meal plan and of published menus on plan pages.', 'logicweft-meals' ) ),
			Settings::DEFAULT_CUTOFF_MODE      => array( __( 'Cut-off for new plans', 'logicweft-meals' ), __( 'Once a week, before the week\'s first delivery, or before each delivery.', 'logicweft-meals' ) ),
			Settings::DEFAULT_CUTOFF_DAYS      => array( __( 'Cut-off days before, for new plans', 'logicweft-meals' ), __( 'Picks, skips and pauses close this many days before.', 'logicweft-meals' ) ),
			Settings::DEFAULT_CUTOFF_TIME      => array( __( 'Cut-off time, for new plans', 'logicweft-meals' ), __( 'Local time on the cut-off day.', 'logicweft-meals' ) ),
			Settings::DEFAULT_RULE             => array( __( 'Meals not picked by the cut-off, for new plans', 'logicweft-meals' ), __( 'How a delivery is filled when the customer picked fewer meals than the plan includes.', 'logicweft-meals' ) ),
			Settings::SKIP_POLICY              => array( __( 'A skipped delivery, for new plans', 'logicweft-meals' ), __( 'Take its value off the next order, or add it to the customer\'s credit.', 'logicweft-meals' ) ),
			Settings::PRORATE_FIRST_CYCLE      => array( __( 'Prorate the first cycle', 'logicweft-meals' ), __( 'A customer who starts mid-cycle pays only for the deliveries left in it.', 'logicweft-meals' ) ),
			Settings::ALLOW_PAUSE              => array( __( 'Customers can pause', 'logicweft-meals' ), __( 'Pause deliveries for a range of dates from My meal plan.', 'logicweft-meals' ) ),
			Settings::ALLOW_PLAN_CHANGE        => array( __( 'Customers can change plan', 'logicweft-meals' ), __( 'The new plan starts with the next cycle.', 'logicweft-meals' ) ),
			Settings::ALLOW_CANCEL             => array( __( 'Customers can cancel', 'logicweft-meals' ), __( 'Deliveries already paid for still go out.', 'logicweft-meals' ) ),
			Settings::INVOICE_DAYS_BEFORE      => array( __( 'Create the cycle order (days before)', 'logicweft-meals' ), __( 'The next cycle\'s order is created this many days before it starts, and the customer is asked to pay.', 'logicweft-meals' ) ),
			Settings::GRACE_DAYS               => array( __( 'Days to pay before the plan lapses', 'logicweft-meals' ), __( 'An unpaid cycle is void after this many days and the subscription lapses.', 'logicweft-meals' ) ),
			Settings::PAID_STATUSES            => array( __( 'Order statuses that count as paid', 'logicweft-meals' ), __( 'A cycle\'s deliveries are made once its order reaches one of these.', 'logicweft-meals' ) ),
			Settings::ALLOW_RESTART            => array( __( 'Customers can restart a lapsed plan', 'logicweft-meals' ), __( 'Restarting creates a new cycle and its order.', 'logicweft-meals' ) ),
			Settings::KITCHEN_CAPACITY         => array( __( 'Meals per kitchen day', 'logicweft-meals' ), __( '0 means no limit. Change single days on the Kitchen days screen.', 'logicweft-meals' ) ),
			Settings::PREFERENCE_OPTIONS       => array( __( 'Food preferences', 'logicweft-meals' ), __( 'One per line, for example No nuts or Jain. Customers choose from this list; mark dishes that do not suit one in the meal\'s Meal tab. Renaming a line makes it a new preference.', 'logicweft-meals' ) ),
			Settings::CANCEL_REASONS           => array( __( 'Cancellation reasons', 'logicweft-meals' ), __( 'One per line. Customers choose one when they cancel.', 'logicweft-meals' ) ),
			Settings::REQUIRE_SLOT             => array( __( 'Customers choose a delivery slot', 'logicweft-meals' ), __( 'A delivery slot must be chosen when subscribing.', 'logicweft-meals' ) ),
			Settings::DEFAULT_SLOT_CAPACITY    => array( __( 'Deliveries per slot for new slots', 'logicweft-meals' ), __( '0 means no limit. The starting value when you add a slot.', 'logicweft-meals' ) ),
			Settings::CASH_ON_DELIVERY         => array( __( 'Drivers record cash', 'logicweft-meals' ), __( 'For cash on delivery orders, the driver records the cash collected.', 'logicweft-meals' ) ),
			Settings::COMPLETE_ORDERS          => array( __( 'Complete orders when delivered', 'logicweft-meals' ), __( 'A cycle order becomes Completed when its last delivery is done.', 'logicweft-meals' ) ),
			Settings::PICK_REMINDER_HOURS      => array( __( 'Pick reminder (hours before the cut-off)', 'logicweft-meals' ), __( 'Reminds customers who have not picked their meals. 0 turns it off.', 'logicweft-meals' ) ),
			Settings::SEND_OUT_FOR_DELIVERY    => array( __( 'Send "Out for delivery" emails', 'logicweft-meals' ), __( 'Sent when the driver starts the route.', 'logicweft-meals' ) ),
			Settings::QUIET_HOURS_START        => array( __( 'Quiet hours start', 'logicweft-meals' ), __( 'Reminder emails wait until quiet hours end. Leave both empty to send at any time.', 'logicweft-meals' ) ),
			Settings::QUIET_HOURS_END          => array( __( 'Quiet hours end', 'logicweft-meals' ), '' ),
			Settings::APP_SLUG                 => array( __( 'Operator App address', 'logicweft-meals' ), __( 'The app opens at yoursite.com/this-address/. Staff sign in with their WordPress account.', 'logicweft-meals' ) ),
		);
	}

	/**
	 * Choice labels.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		return array(
			'meal_prep'  => __( 'Meal prep', 'logicweft-meals' ),
			'tiffin'     => __( 'Tiffin service', 'logicweft-meals' ),
			'diet'       => __( 'Diet meal plans', 'logicweft-meals' ),
			'other'      => __( 'Other', 'logicweft-meals' ),
			'week'       => __( 'Once a week', 'logicweft-meals' ),
			'delivery'   => __( 'Before each delivery', 'logicweft-meals' ),
			'chef'       => __( 'Chef\'s choice', 'logicweft-meals' ),
			'repeat'     => __( 'Repeat last week\'s picks', 'logicweft-meals' ),
			'reduce'     => __( 'Take it off the next order', 'logicweft-meals' ),
			'credit'     => __( 'Add it to the customer\'s credit', 'logicweft-meals' ),
			'processing' => __( 'Processing', 'logicweft-meals' ),
			'completed'  => __( 'Completed', 'logicweft-meals' ),
			'on-hold'    => __( 'On hold', 'logicweft-meals' ),
		);
	}
}
