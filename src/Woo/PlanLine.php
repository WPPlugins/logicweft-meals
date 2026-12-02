<?php
/**
 * The meal plan data of a cart item and its order line.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Values;
use WC_Order;
use WC_Order_Item_Product;

/**
 * What `POST public/cart` puts on the plan's cart item (key `lwmeals`) and checkout copies to the order line (hidden
 * item meta `_lwmeals_plan`, JSON): the plan, the first delivery, the slot, the zone matched for the postcode, the
 * preference keys and the postcode it was matched for.
 */
final class PlanLine {

	public const CART_KEY  = 'lwmeals';
	public const ITEM_META = '_lwmeals_plan';

	/**
	 * Creates the line.
	 *
	 * @param int       $plan_id     Plan product.
	 * @param LocalDate $start_on    First delivery.
	 * @param int|null  $slot_id     Slot.
	 * @param int|null  $zone_id     Zone.
	 * @param string[]  $preferences Preference keys.
	 * @param string    $country     Country it was checked for.
	 * @param string    $postcode    Postcode it was checked for.
	 */
	public function __construct(
		public readonly int $plan_id,
		public readonly LocalDate $start_on,
		public readonly ?int $slot_id,
		public readonly ?int $zone_id,
		public readonly array $preferences,
		public readonly string $country = '',
		public readonly string $postcode = '',
	) {}

	/**
	 * From stored data, or null when it is not a plan line.
	 *
	 * @param mixed $data Data.
	 */
	public static function from_array( $data ): ?self {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$start = LocalDate::maybe( $data['start_on'] ?? null );
		$plan  = (int) ( $data['plan'] ?? 0 );
		if ( null === $start || $plan < 1 ) {
			return null;
		}
		try {
			$prefs = Values::keys( is_array( $data['preferences'] ?? null ) ? $data['preferences'] : '' );
		} catch ( InvalidArgumentException $e ) {
			$prefs = array();
		}
		$slot = (int) ( $data['slot_id'] ?? 0 );
		$zone = (int) ( $data['zone_id'] ?? 0 );
		return new self( $plan, $start, $slot > 0 ? $slot : null, $zone > 0 ? $zone : null, $prefs, (string) ( $data['country'] ?? '' ), (string) ( $data['postcode'] ?? '' ) );
	}

	/**
	 * As stored.
	 *
	 * @return array{plan: int, start_on: string, slot_id: int|null, zone_id: int|null, preferences: string[], country: string, postcode: string}
	 */
	public function to_array(): array {
		return array(
			'plan'        => $this->plan_id,
			'start_on'    => $this->start_on->to_string(),
			'slot_id'     => $this->slot_id,
			'zone_id'     => $this->zone_id,
			'preferences' => $this->preferences,
			'country'     => $this->country,
			'postcode'    => $this->postcode,
		);
	}

	/**
	 * The plan line of an order, or null.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function from_order( WC_Order $order ): ?self {
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$raw  = $item->get_meta( self::ITEM_META );
			$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
			$line = self::from_array( $data );
			if ( null !== $line ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * The plan line of a cart, or null.
	 *
	 * @param array<string, mixed> $cart_item Cart item.
	 */
	public static function from_cart_item( array $cart_item ): ?self {
		return self::from_array( $cart_item[ self::CART_KEY ] ?? null );
	}
}
