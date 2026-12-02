<?php
/**
 * Meals and plans as the apps see them.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Domain\Values;
use WC_Product;

/**
 * The `MealCard` shape of docs/rest.md (shared by the admin planner, the storefront and the Operator App) and the
 * `{ amount, formatted, currency }` money shape. Reads products through WooCommerce CRUD only.
 */
final class MealCards {

	/**
	 * A meal product, or null when the id is not one.
	 *
	 * @param int $id Product id.
	 */
	public static function meal( int $id ): ?MealProduct {
		$product = $id > 0 ? wc_get_product( $id ) : null;
		return $product instanceof MealProduct ? $product : null;
	}

	/**
	 * A plan product, or null when the id is not one.
	 *
	 * @param int $id Product id.
	 */
	public static function plan( int $id ): ?PlanProduct {
		$product = $id > 0 ? wc_get_product( $id ) : null;
		return $product instanceof PlanProduct ? $product : null;
	}

	/**
	 * A meal as a MealCard; `default` and `extra` come from its menu item when given.
	 *
	 * @param MealProduct   $meal Meal.
	 * @param MenuItem|null $item Menu item.
	 * @return array<string, mixed>
	 */
	public static function card( MealProduct $meal, ?MenuItem $item = null ): array {
		return array(
			'id'             => $meal->get_id(),
			'name'           => $meal->get_name(),
			'image'          => self::image( $meal ),
			'description'    => wp_strip_all_tags( (string) $meal->get_short_description() ),
			'allergens'      => $meal->allergens(),
			'diet_labels'    => $meal->diet_labels(),
			'unsuitable_for' => $meal->unsuitable_for(),
			'price'          => self::money( self::decimal( (string) $meal->get_price() ) ),
			'status'         => $meal->get_status(),
			'default'        => null !== $item && $item->is_default,
			'extra'          => null !== $item && $item->extra,
		);
	}

	/**
	 * The preference keys a meal does not suit, read from product meta (for MenuItem rows).
	 *
	 * @param int $meal_id Meal id.
	 * @return string[]
	 */
	public static function unsuitable_for( int $meal_id ): array {
		return Values::keys( (string) get_post_meta( $meal_id, ProductMeta::UNSUITABLE_FOR, true ) );
	}

	/**
	 * An amount as `{ amount, formatted, currency }`.
	 *
	 * @param string $decimal Decimal string.
	 * @return array{amount: string, formatted: string, currency: string}
	 */
	public static function money( string $decimal ): array {
		$currency = get_woocommerce_currency();
		return array(
			'amount'    => $decimal,
			'formatted' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $decimal, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' ),
			'currency'  => $currency,
		);
	}

	/**
	 * A product price as a normalised decimal string ("0" when empty or invalid).
	 *
	 * @param string $price Price.
	 */
	public static function decimal( string $price ): string {
		try {
			return Values::decimal( '' === trim( $price ) ? '0' : $price );
		} catch ( InvalidArgumentException ) {
			return '0';
		}
	}

	/**
	 * The product image, or null.
	 *
	 * @param WC_Product $product Product.
	 * @return array{src: string, srcset: string, alt: string}|null
	 */
	public static function image( WC_Product $product ): ?array {
		$id = (int) $product->get_image_id();
		if ( $id < 1 ) {
			return null;
		}
		$src = wp_get_attachment_image_src( $id, 'woocommerce_thumbnail' );
		if ( ! is_array( $src ) ) {
			return null;
		}
		return array(
			'src'    => (string) $src[0],
			'srcset' => (string) wp_get_attachment_image_srcset( $id, 'woocommerce_thumbnail' ),
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}
}
