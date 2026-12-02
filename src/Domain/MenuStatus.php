<?php
/**
 * Menu status.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Whether a week's menu is still being planned or shown to customers. Stored as its value (VARCHAR).
 */
enum MenuStatus: string {

	case DRAFT     = 'draft';
	case PUBLISHED = 'published';

	/**
	 * Translated names keyed by value. Static on purpose: PHPCompatibility reads `$this` in an enum as outside an
	 * object, so enums here carry no instance methods.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::DRAFT->value     => __( 'Draft', 'logicweft-meals' ),
			self::PUBLISHED->value => __( 'Published', 'logicweft-meals' ),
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
