<?php
/**
 * Starting values for each kind of business.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup;

use LogicWeft\Meals\Settings\Settings;

/**
 * What the wizard's business types fill in (`business_type`: meal prep, tiffin, diet plans, other): the settings for
 * new plans (cut-off, default meals, skip money), the food preference list, cash on delivery, the first plan's rules
 * and the first delivery slot. Every value is an ordinary setting, plan rule or slot the owner can change later.
 */
final class Presets {

	/**
	 * Business type => label and what its preset offers, in the site's language.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function labels(): array {
		return array(
			'meal_prep' => array( __( 'Meal prep company', 'logicweft-meals' ), __( 'A weekly plan of 5 meals, delivered Monday and Thursday evenings; customers choose from the week\'s menu until 2 days before.', 'logicweft-meals' ) ),
			'tiffin'    => array( __( 'Tiffin service', 'logicweft-meals' ), __( 'A monthly lunch tiffin, one meal a day Monday to Saturday from a set menu; skip a day until 8 pm the day before; cash on delivery.', 'logicweft-meals' ) ),
			'diet'      => array( __( 'Diet meal plans', 'logicweft-meals' ), __( 'A weekly plan of 3 meals a day, delivered Monday to Friday mornings; customers choose until 2 days before, the chef fills the rest.', 'logicweft-meals' ) ),
			'other'     => array( __( 'Another kind of business', 'logicweft-meals' ), __( 'A weekly plan of 2 meals a day, Monday to Friday at lunchtime; customers choose until 2 days before.', 'logicweft-meals' ) ),
		);
	}

	/**
	 * The preset of a business type.
	 *
	 * @param string $type Business type.
	 * @return array{settings: array<string, mixed>, plan: array<string, mixed>, price: string, slot: array{label: string, starts: string, ends: string, weekdays: int[]}}
	 */
	public static function for_type( string $type ): array {
		$presets          = array(
			'meal_prep' => array(
				'settings' => array(
					Settings::DEFAULT_CUTOFF_MODE => 'week',
					Settings::DEFAULT_CUTOFF_DAYS => 2,
					Settings::DEFAULT_CUTOFF_TIME => '23:59',
					Settings::DEFAULT_RULE        => 'chef',
					Settings::SKIP_POLICY         => 'credit',
					Settings::PREFERENCE_OPTIONS  => array( __( 'No nuts', 'logicweft-meals' ), __( 'No pork', 'logicweft-meals' ), __( 'No beef', 'logicweft-meals' ), __( 'No dairy', 'logicweft-meals' ), __( 'Vegetarian', 'logicweft-meals' ) ),
				),
				'plan'     => array(
					'kind'               => 'choose',
					'cycle_length'       => 'week',
					'meals_per_delivery' => 5,
					'delivery_days'      => array( 1, 4 ),
					'cutoff_mode'        => 'week',
					'cutoff_days'        => 2,
					'cutoff_time'        => '23:59',
					'default_rule'       => 'chef',
					'extras'             => true,
				),
				'price'    => '64.00',
				'slot'     => array(
					'label'    => __( 'Evening 17:00–20:00', 'logicweft-meals' ),
					'starts'   => '17:00',
					'ends'     => '20:00',
					'weekdays' => array( 1, 4 ),
				),
			),
			'tiffin'    => array(
				'settings' => array(
					Settings::DEFAULT_CUTOFF_MODE => 'delivery',
					Settings::DEFAULT_CUTOFF_DAYS => 1,
					Settings::DEFAULT_CUTOFF_TIME => '20:00',
					Settings::DEFAULT_RULE        => 'chef',
					Settings::SKIP_POLICY         => 'credit',
					Settings::CASH_ON_DELIVERY    => true,
					Settings::PREFERENCE_OPTIONS  => array( __( 'Jain', 'logicweft-meals' ), __( 'No onion or garlic', 'logicweft-meals' ), __( 'No egg', 'logicweft-meals' ), __( 'Less spicy', 'logicweft-meals' ) ),
				),
				'plan'     => array(
					'kind'               => 'fixed',
					'cycle_length'       => 'month',
					'meals_per_delivery' => 1,
					'delivery_days'      => array( 1, 2, 3, 4, 5, 6 ),
					'cutoff_mode'        => 'delivery',
					'cutoff_days'        => 1,
					'cutoff_time'        => '20:00',
					'default_rule'       => 'chef',
					'extras'             => false,
				),
				'price'    => '3000.00',
				'slot'     => array(
					'label'    => __( 'Lunch 12:00–13:30', 'logicweft-meals' ),
					'starts'   => '12:00',
					'ends'     => '13:30',
					'weekdays' => array( 1, 2, 3, 4, 5, 6 ),
				),
			),
			'diet'      => array(
				'settings' => array(
					Settings::DEFAULT_CUTOFF_MODE => 'week',
					Settings::DEFAULT_CUTOFF_DAYS => 2,
					Settings::DEFAULT_CUTOFF_TIME => '18:00',
					Settings::DEFAULT_RULE        => 'chef',
					Settings::SKIP_POLICY         => 'reduce',
					Settings::PREFERENCE_OPTIONS  => array( __( 'Vegetarian', 'logicweft-meals' ), __( 'No dairy', 'logicweft-meals' ), __( 'No nuts', 'logicweft-meals' ), __( 'No fish', 'logicweft-meals' ) ),
				),
				'plan'     => array(
					'kind'               => 'choose',
					'cycle_length'       => 'week',
					'meals_per_delivery' => 3,
					'delivery_days'      => array( 1, 2, 3, 4, 5 ),
					'cutoff_mode'        => 'week',
					'cutoff_days'        => 2,
					'cutoff_time'        => '18:00',
					'default_rule'       => 'chef',
					'extras'             => true,
				),
				'price'    => '139.00',
				'slot'     => array(
					'label'    => __( 'Morning 07:00–09:00', 'logicweft-meals' ),
					'starts'   => '07:00',
					'ends'     => '09:00',
					'weekdays' => array( 1, 2, 3, 4, 5 ),
				),
			),
		);
		$presets['other'] = array(
			'settings' => array(
				Settings::DEFAULT_CUTOFF_MODE => 'week',
				Settings::DEFAULT_CUTOFF_DAYS => 2,
				Settings::DEFAULT_CUTOFF_TIME => '23:59',
				Settings::DEFAULT_RULE        => 'chef',
				Settings::SKIP_POLICY         => 'reduce',
			),
			'plan'     => array(
				'kind'               => 'choose',
				'cycle_length'       => 'week',
				'meals_per_delivery' => 2,
				'delivery_days'      => array( 1, 2, 3, 4, 5 ),
				'cutoff_mode'        => 'week',
				'cutoff_days'        => 2,
				'cutoff_time'        => '23:59',
				'default_rule'       => 'chef',
				'extras'             => true,
			),
			'price'    => '60.00',
			'slot'     => array(
				'label'    => __( 'Lunch 12:00–14:00', 'logicweft-meals' ),
				'starts'   => '12:00',
				'ends'     => '14:00',
				'weekdays' => array( 1, 2, 3, 4, 5 ),
			),
		);
		return $presets[ $type ] ?? $presets['other'];
	}

	/**
	 * A plan name for a business type.
	 *
	 * @param string $type Business type.
	 */
	public static function plan_name( string $type ): string {
		return match ( $type ) {
			'meal_prep' => __( 'Weekly meal prep, 10 meals', 'logicweft-meals' ),
			'tiffin'    => __( 'Monthly lunch tiffin', 'logicweft-meals' ),
			'diet'      => __( 'Balanced week, 3 meals a day', 'logicweft-meals' ),
			default     => __( 'Weekly lunch plan', 'logicweft-meals' ),
		};
	}
}
