<?php
/**
 * Cycle length.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * How long one billing cycle is: a week from the business's first weekday, or a calendar month. Stored as its value (VARCHAR).
 */
enum CycleLength: string {

	case WEEK  = 'week';
	case MONTH = 'month';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::WEEK->value  => __( 'Weekly', 'logicweft-meals' ),
			self::MONTH->value => __( 'Monthly', 'logicweft-meals' ),
		);
	}

	/**
	 * Every value.
	 *
	 * @return string[]
	 */
	public static function values(): array {
		return array_map( static fn( self $c ): string => $c->value, self::cases() );
	}
}
