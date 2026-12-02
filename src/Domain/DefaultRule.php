<?php
/**
 * Default rule.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * How the gaps are filled at the cut-off when a customer has not picked: the chef's defaults, or last week's picks. Stored as its value (VARCHAR).
 */
enum DefaultRule: string {

	case CHEF   = 'chef';
	case REPEAT = 'repeat';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::CHEF->value   => __( 'Chef\'s choice', 'logicweft-meals' ),
			self::REPEAT->value => __( 'Repeat last week\'s picks', 'logicweft-meals' ),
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
