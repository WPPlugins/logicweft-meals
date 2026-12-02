<?php
/**
 * What the demo is made of.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Demo;

/**
 * The demo's meals for each kind of business (name, price as an extra, allergen keys, diet label keys, preference
 * keys the dish does not suit), its customers and their streets. Allergens and diet labels are product data; the
 * customers' preferences are plain choices from the business's list (no health data).
 */
final class DemoData {

	/**
	 * Eight meals for a business type.
	 *
	 * @param string $type Business type.
	 * @return array<int, array{0: string, 1: string, 2: string[], 3: string[], 4: string[]}>
	 */
	public static function meals( string $type ): array {
		$lists = array(
			'tiffin' => array(
				array( __( 'Dal tadka, jeera rice and roti', 'logicweft-meals' ), '120.00', array( 'gluten' ), array( 'veg' ), array() ),
				array( __( 'Rajma chawal', 'logicweft-meals' ), '120.00', array(), array( 'veg', 'vegan' ), array() ),
				array( __( 'Paneer butter masala and paratha', 'logicweft-meals' ), '150.00', array( 'milk', 'gluten' ), array( 'veg' ), array( 'no_onion_or_garlic' ) ),
				array( __( 'Chole and bhature', 'logicweft-meals' ), '130.00', array( 'gluten' ), array( 'veg' ), array( 'less_spicy' ) ),
				array( __( 'Vegetable pulao and raita', 'logicweft-meals' ), '120.00', array( 'milk' ), array( 'veg' ), array() ),
				array( __( 'Sambar, rice and poriyal', 'logicweft-meals' ), '120.00', array(), array( 'veg', 'vegan' ), array() ),
				array( __( 'Egg curry and rice', 'logicweft-meals' ), '140.00', array( 'eggs' ), array( 'egg' ), array( 'jain', 'no_egg' ) ),
				array( __( 'Kadhi pakora and rice', 'logicweft-meals' ), '120.00', array( 'milk' ), array( 'veg' ), array( 'jain' ) ),
			),
			'diet'   => array(
				array( __( 'Overnight oats with berries', 'logicweft-meals' ), '6.50', array( 'gluten', 'milk' ), array( 'veg' ), array( 'no_dairy' ) ),
				array( __( 'Grilled chicken, quinoa and greens', 'logicweft-meals' ), '9.50', array(), array( 'nonveg', 'gluten_free' ), array( 'vegetarian' ) ),
				array( __( 'Salmon, sweet potato and broccoli', 'logicweft-meals' ), '11.00', array( 'fish' ), array( 'nonveg', 'gluten_free' ), array( 'vegetarian', 'no_fish' ) ),
				array( __( 'Tofu and vegetable stir-fry', 'logicweft-meals' ), '8.50', array( 'soy', 'sesame' ), array( 'vegan' ), array() ),
				array( __( 'Lentil and spinach soup', 'logicweft-meals' ), '6.00', array( 'celery' ), array( 'vegan', 'gluten_free' ), array() ),
				array( __( 'Turkey chilli with brown rice', 'logicweft-meals' ), '9.00', array(), array( 'nonveg' ), array( 'vegetarian' ) ),
				array( __( 'Greek yoghurt and nut granola', 'logicweft-meals' ), '5.50', array( 'milk', 'tree_nuts' ), array( 'veg' ), array( 'no_dairy', 'no_nuts' ) ),
				array( __( 'Chickpea and roasted vegetable salad', 'logicweft-meals' ), '8.00', array( 'sesame' ), array( 'vegan' ), array() ),
			),
		);
		$prep  = array(
			array( __( 'Chicken teriyaki bowl', 'logicweft-meals' ), '8.50', array( 'soy', 'sesame', 'gluten' ), array( 'nonveg' ), array( 'vegetarian' ) ),
			array( __( 'Vegetable chilli', 'logicweft-meals' ), '7.50', array(), array( 'vegan', 'gluten_free' ), array() ),
			array( __( 'Salmon and greens', 'logicweft-meals' ), '9.90', array( 'fish' ), array( 'nonveg', 'gluten_free' ), array( 'vegetarian' ) ),
			array( __( 'Paneer tikka bowl', 'logicweft-meals' ), '8.00', array( 'milk' ), array( 'veg' ), array( 'no_dairy' ) ),
			array( __( 'Beef ragu with penne', 'logicweft-meals' ), '8.90', array( 'gluten', 'celery' ), array( 'nonveg' ), array( 'no_beef', 'vegetarian' ) ),
			array( __( 'Satay noodles', 'logicweft-meals' ), '7.90', array( 'peanuts', 'soy', 'gluten' ), array( 'vegan' ), array( 'no_nuts' ) ),
			array( __( 'Chicken katsu curry', 'logicweft-meals' ), '8.50', array( 'gluten', 'eggs' ), array( 'nonveg' ), array( 'vegetarian' ) ),
			array( __( 'Lentil dal with rice', 'logicweft-meals' ), '7.00', array(), array( 'vegan', 'gluten_free' ), array() ),
		);
		return $lists[ $type ] ?? $prep;
	}

	/**
	 * The demo's customers (first and last name).
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function customers(): array {
		return array(
			array( 'Asha', 'Rao' ),
			array( 'Tom', 'Becker' ),
			array( 'Mei', 'Lin' ),
			array( 'Kwame', 'Mensah' ),
			array( 'Sofia', 'Garcia' ),
			array( 'Liam', 'Byrne' ),
			array( 'Fatima', 'Khan' ),
			array( 'Noah', 'Williams' ),
		);
	}

	/**
	 * A customer's demo email (example.com, never delivered).
	 *
	 * @param int $index Customer.
	 */
	public static function email( int $index ): string {
		$customers = self::customers();
		$customer  = $customers[ $index % count( $customers ) ];
		return strtolower( $customer[0] . '.' . $customer[1] ) . '.meals-demo@example.com';
	}

	/**
	 * A customer's demo phone number (a fictional range).
	 *
	 * @param int $index Customer.
	 */
	public static function phone( int $index ): string {
		return sprintf( '01632 960%03d', 300 + $index );
	}

	/**
	 * Streets for the demo addresses.
	 *
	 * @return string[]
	 */
	public static function streets(): array {
		return array( 'Mill Lane', 'Station Road', 'Church Street', 'Park Avenue', 'Queen Street', 'Orchard Close', 'Bridge Street', 'Elm Grove' );
	}
}
