<?php
/**
 * Plan kind.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * The kind of plan: the customer picks from the menu (`choose`), or the menu is the selection (`fixed`). Stored as its value (VARCHAR).
 */
enum PlanKind: string {

	case CHOOSE = 'choose';
	case FIXED  = 'fixed';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::CHOOSE->value => __( 'Choose your own', 'logicweft-meals' ),
			self::FIXED->value  => __( 'Fixed menu', 'logicweft-meals' ),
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
