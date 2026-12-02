<?php
/**
 * Skip policy.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * What a skipped delivery is worth to the customer: taken off the next cycle's order, or added to their credit. Stored as its value (VARCHAR).
 */
enum SkipPolicy: string {

	case REDUCE = 'reduce';
	case CREDIT = 'credit';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::REDUCE->value => __( 'Take it off the next order', 'logicweft-meals' ),
			self::CREDIT->value => __( 'Add it to the customer\'s credit', 'logicweft-meals' ),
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
