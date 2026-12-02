<?php
/**
 * Cutoff mode.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Whether picks, skips and pauses close once per menu week (before its first delivery) or before each delivery. Stored as its value (VARCHAR).
 */
enum CutoffMode: string {

	case WEEK     = 'week';
	case DELIVERY = 'delivery';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::WEEK->value     => __( 'Once a week', 'logicweft-meals' ),
			self::DELIVERY->value => __( 'Before each delivery', 'logicweft-meals' ),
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
