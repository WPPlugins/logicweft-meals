<?php
/**
 * Hold kind.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * A delivery date the customer is not taking (`skip`), or a range of them (`pause`). Stored as its value (VARCHAR).
 */
enum HoldKind: string {

	case SKIP  = 'skip';
	case PAUSE = 'pause';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::SKIP->value  => __( 'Skipped', 'logicweft-meals' ),
			self::PAUSE->value => __( 'Paused', 'logicweft-meals' ),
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
