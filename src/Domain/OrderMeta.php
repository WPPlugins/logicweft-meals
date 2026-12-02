<?php
/**
 * Order meta keys.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * The plugin's meta on WooCommerce orders, read and written only through `WC_Order` CRUD (HPOS and the older
 * storage alike), never as post meta. Each cycle order points back to its subscription and cycle.
 */
final class OrderMeta {

	public const SUBSCRIPTION_ID = '_lwmeals_subscription_id';
	public const CYCLE_ID        = '_lwmeals_cycle_id';
	public const ORDER_KIND      = '_lwmeals_order_kind';
	public const CYCLE_START     = '_lwmeals_cycle_start';

	public const KIND_FIRST  = 'first';
	public const KIND_CYCLE  = 'cycle';
	public const KIND_EXTRAS = 'extras';

	/**
	 * Every key.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( self::SUBSCRIPTION_ID, self::CYCLE_ID, self::ORDER_KIND, self::CYCLE_START );
	}

	/**
	 * Every order kind.
	 *
	 * @return string[]
	 */
	public static function kinds(): array {
		return array( self::KIND_FIRST, self::KIND_CYCLE, self::KIND_EXTRAS );
	}
}
