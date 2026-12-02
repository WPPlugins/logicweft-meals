<?php
/**
 * Selection source.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Where a selection came from: the customer, the defaults at the cut-off, a fixed menu, or a manager. Stored as its value (VARCHAR).
 */
enum SelectionSource: string {

	case PICKED  = 'picked';
	case DEFAULT = 'default';
	case FIXED   = 'fixed';
	case MANAGER = 'manager';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::PICKED->value  => __( 'Picked', 'logicweft-meals' ),
			self::DEFAULT->value => __( 'Default', 'logicweft-meals' ),
			self::FIXED->value   => __( 'Fixed menu', 'logicweft-meals' ),
			self::MANAGER->value => __( 'Changed by staff', 'logicweft-meals' ),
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
