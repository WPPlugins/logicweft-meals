<?php
/**
 * The catalog read from the plugin's tables and WooCommerce products.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions\Ports;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Menu;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Area\ZoneMatcher;
use LogicWeft\Meals\Area\ZoneRepository;
use LogicWeft\Meals\Slots\SlotRepository;
use LogicWeft\Meals\Selections\Tables;
use WC_Product;

/**
 * Catalog over `plan_rules`, `menus`, `menu_items` and the plan and meal products, with the delivery zones and slots
 * of `Area\ZoneRepository` and `Slots\SlotRepository`. Zones match through `Area\ZoneMatcher` (WooCommerce's
 * shipping-zone syntax: `SW1*`, `560001...560099`); the first active zone in order wins. Results are kept for the
 * request.
 */
final class TableCatalog implements Catalog {

	/**
	 * Plans read on this request.
	 *
	 * @var array<int, PlanProduct|null>
	 */
	private array $plans = array();

	/**
	 * Meals read on this request.
	 *
	 * @var array<int, MealProduct|null>
	 */
	private array $meals = array();

	/**
	 * Zones, once read.
	 *
	 * @var Zone[]|null
	 */
	private ?array $zones = null;

	/**
	 * Slots, once read.
	 *
	 * @var DeliverySlot[]|null
	 */
	private ?array $slots = null;

	/**
	 * {@inheritDoc}
	 *
	 * @param int $plan_id Plan product id.
	 */
	public function plan( int $plan_id ): ?PlanProduct {
		if ( array_key_exists( $plan_id, $this->plans ) ) {
			return $this->plans[ $plan_id ];
		}
		global $wpdb;
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE plan_id = %d AND active = 1', Tables::name( 'plan_rules' ), $plan_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		$product = is_array( $row ) ? wc_get_product( $plan_id ) : null;
		$plan    = null;
		if ( is_array( $row ) && $product instanceof WC_Product && 'publish' === $product->get_status() ) {
			try {
				$plan = new PlanProduct(
					PlanRules::from_row( $row ),
					$product->get_name(),
					self::price( $product ),
					(int) $product->get_image_id(),
					(string) $product->get_short_description(),
					Values::keys( self::meta_list( $product, ProductMeta::DIET_LABELS ) )
				);
			} catch ( InvalidArgumentException $e ) {
				$plan = null;
			}
		}
		$this->plans[ $plan_id ] = $plan;
		return $plan;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return PlanProduct[]
	 */
	public function plans(): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT plan_id FROM %i WHERE active = %d', Tables::name( 'plan_rules' ), 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		$out = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$plan = $this->plan( (int) $id );
			if ( null !== $plan ) {
				$out[] = $plan;
			}
		}
		usort(
			$out,
			static function ( PlanProduct $a, PlanProduct $b ): int {
				$pa = wc_get_product( $a->id() );
				$pb = wc_get_product( $b->id() );
				$oa = $pa instanceof WC_Product ? $pa->get_menu_order() : 0;
				$ob = $pb instanceof WC_Product ? $pb->get_menu_order() : 0;
				return array( $oa, $a->name ) <=> array( $ob, $b->name );
			}
		);
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $meal_id Product id.
	 */
	public function meal( int $meal_id ): ?MealProduct {
		if ( array_key_exists( $meal_id, $this->meals ) ) {
			return $this->meals[ $meal_id ];
		}
		$product = wc_get_product( $meal_id );
		$meal    = null;
		if ( $product instanceof WC_Product && 'trash' !== $product->get_status() ) {
			$meal = new MealProduct(
				$meal_id,
				$product->get_name(),
				self::price( $product ),
				(int) $product->get_image_id(),
				(string) $product->get_short_description(),
				Values::keys( self::meta_list( $product, ProductMeta::ALLERGENS ) ),
				Values::keys( self::meta_list( $product, ProductMeta::DIET_LABELS ) ),
				Values::keys( self::meta_list( $product, ProductMeta::UNSUITABLE_FOR ) )
			);
		}
		$this->meals[ $meal_id ] = $meal;
		return $meal;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int       $plan_id    Plan.
	 * @param LocalDate $week_start First day of the week.
	 */
	public function menu( int $plan_id, LocalDate $week_start ): ?Menu {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE plan_id = %d AND week_start = %s', Tables::name( 'menus' ), $plan_id, $week_start->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		return is_array( $row ) ? Menu::from_row( $row ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Menu $menu Menu.
	 * @return MenuItem[]
	 */
	public function menu_items( Menu $menu ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE menu_id = %d ORDER BY sort, id', Tables::name( 'menu_items' ), $menu->id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$meal = $this->meal( (int) $row['meal_id'] );
			if ( null === $meal ) {
				continue;
			}
			$row['unsuitable_for'] = implode( ',', $meal->unsuitable_for );
			$out[]                 = MenuItem::from_row( $row );
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $country  Country code.
	 * @param string $postcode Postcode.
	 */
	public function zone_for( string $country, string $postcode ): ?Zone {
		unset( $country ); // Zone patterns are postcodes in WooCommerce's syntax; the store's country applies.
		if ( '' === trim( $postcode ) ) {
			return null;
		}
		return ZoneMatcher::match( $postcode, array_values( array_filter( $this->zones(), static fn( Zone $z ): bool => $z->active ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $zone_id Zone.
	 */
	public function zone( int $zone_id ): ?Zone {
		foreach ( $this->zones() as $zone ) {
			if ( $zone->id === $zone_id ) {
				return $zone;
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return DeliverySlot[]
	 */
	public function slots(): array {
		return array_values( array_filter( $this->all_slots(), static fn( DeliverySlot $s ): bool => $s->active ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $slot_id Slot.
	 */
	public function slot( int $slot_id ): ?DeliverySlot {
		foreach ( $this->all_slots() as $slot ) {
			if ( $slot->id === $slot_id ) {
				return $slot;
			}
		}
		return null;
	}

	/**
	 * Every zone, in order.
	 *
	 * @return Zone[]
	 */
	private function zones(): array {
		if ( null === $this->zones ) {
			$this->zones = ( new ZoneRepository() )->all();
		}
		return $this->zones;
	}

	/**
	 * Every slot, in order.
	 *
	 * @return DeliverySlot[]
	 */
	private function all_slots(): array {
		if ( null === $this->slots ) {
			$this->slots = ( new SlotRepository() )->all();
		}
		return $this->slots;
	}

	/**
	 * A product's price as a normalised decimal string ("0" when it has none).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function price( WC_Product $product ): string {
		$raw = wc_format_decimal( (string) $product->get_price(), wc_get_price_decimals() );
		try {
			return Values::decimal( '' === $raw ? '0' : $raw );
		} catch ( InvalidArgumentException $e ) {
			return '0';
		}
	}

	/**
	 * A key-list meta value (an array or a comma-separated string).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Meta key.
	 * @return string[]|string
	 */
	private static function meta_list( WC_Product $product, string $key ) {
		$value = $product->get_meta( $key );
		return is_array( $value ) ? array_map( 'strval', $value ) : ( is_scalar( $value ) ? (string) $value : '' );
	}
}
