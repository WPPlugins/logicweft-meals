<?php
/**
 * The published menu on a plan's product page.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus;

use LogicWeft\Meals\Catalog\Allergens;
use LogicWeft\Meals\Catalog\DietLabels;
use LogicWeft\Meals\Catalog\MealCards;
use LogicWeft\Meals\Catalog\PlanProduct;
use LogicWeft\Meals\Catalog\PlanRulesRepository;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Settings\Settings;

/**
 * A "Menu" tab on each plan's product page with the published menus from this week on (`weeks_shown` weeks): each
 * delivery day's dishes with their diet labels and allergens, and the extras. Server-rendered and escaped; it reads
 * only on a plan's own page. Drafts are never shown.
 */
final class PlanMenuTab {

	/**
	 * Hooks the tab.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_product_tabs', array( self::class, 'tabs' ), 20 );
	}

	/**
	 * Adds the tab on plan products with a published menu ahead.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function tabs( $tabs ): array {
		$tabs    = (array) $tabs;
		$product = $GLOBALS['product'] ?? null;
		if ( ! $product instanceof PlanProduct || array() === self::weeks( $product->get_id() ) ) {
			return $tabs;
		}
		$tabs['lwmeals_menu'] = array(
			'title'    => __( 'Menu', 'logicweft-meals' ),
			'priority' => 5,
			'callback' => array( self::class, 'render' ),
		);
		return $tabs;
	}

	/**
	 * Published weeks from this week on: week start => [menu, items].
	 *
	 * @param int $plan_id Plan.
	 * @return array<string, array{menu: \LogicWeft\Meals\Domain\Menu, items: MenuItem[]}>
	 */
	public static function weeks( int $plan_id ): array {
		static $cache = array();
		if ( isset( $cache[ $plan_id ] ) ) {
			return $cache[ $plan_id ];
		}
		$calendar = Calendar::site();
		$from     = $calendar->engine()->week_start( $calendar->today() );
		$weeks    = max( 1, min( 12, (int) Settings::get( Settings::WEEKS_SHOWN ) ) );
		$repo     = new MenuRepository();
		$menus    = $repo->weeks( $plan_id, $from, $from->add_days( 7 * ( $weeks - 1 ) ), true );
		$items    = $repo->items_of( array_map( static fn( array $m ): int => $m['menu']->id, array_values( $menus ) ) );
		$out      = array();
		foreach ( $menus as $week => $menu ) {
			$out[ $week ] = array(
				'menu'  => $menu['menu'],
				'items' => $items[ $menu['menu']->id ] ?? array(),
			);
		}
		$cache[ $plan_id ] = $out;
		return $out;
	}

	/**
	 * Prints the tab.
	 */
	public static function render(): void {
		$product = $GLOBALS['product'] ?? null;
		if ( ! $product instanceof PlanProduct ) {
			return;
		}
		$plan      = ( new PlanRulesRepository() )->get( $product->get_id() );
		$service   = new MenuService();
		$allergens = Allergens::labels();
		$diets     = DietLabels::labels();
		$day_fmt   = (string) get_option( 'date_format', 'F j, Y' );
		echo '<div class="lwmeals-plan-menu">';
		foreach ( self::weeks( $product->get_id() ) as $week => $data ) {
			$start = new LocalDate( $week );
			/* translators: %s: the date the week starts */
			echo '<h2>' . esc_html( sprintf( __( 'Week of %s', 'logicweft-meals' ), wp_date( $day_fmt, $start->at( '12:00', wp_timezone() )->getTimestamp() ) ) ) . '</h2>';
			foreach ( $service->delivery_dates( $plan, $start ) as $date ) {
				$dishes = array_filter( $data['items'], static fn( MenuItem $i ): bool => ! $i->extra && $i->offered_on( $date ) );
				if ( array() === $dishes ) {
					continue;
				}
				echo '<h3>' . esc_html( (string) wp_date( 'l j F', $date->at( '12:00', wp_timezone() )->getTimestamp() ) ) . '</h3><ul class="lwmeals-plan-menu__dishes">';
				foreach ( $dishes as $item ) {
					self::dish( $item, $allergens, $diets );
				}
				echo '</ul>';
			}
			$extras = array_filter( $data['items'], static fn( MenuItem $i ): bool => $i->extra );
			if ( array() !== $extras ) {
				echo '<h3>' . esc_html__( 'Extras', 'logicweft-meals' ) . '</h3><ul class="lwmeals-plan-menu__extras">';
				foreach ( $extras as $item ) {
					self::dish( $item, $allergens, $diets, true );
				}
				echo '</ul>';
			}
		}
		echo '</div>';
	}

	/**
	 * Prints one dish.
	 *
	 * @param MenuItem              $item      Item.
	 * @param array<string, string> $allergens Allergen labels.
	 * @param array<string, string> $diets     Diet labels.
	 * @param bool                  $price     Whether to show the price (extras).
	 */
	private static function dish( MenuItem $item, array $allergens, array $diets, bool $price = false ): void {
		$meal = MealCards::meal( $item->meal_id );
		if ( null === $meal || 'publish' !== $meal->get_status() ) {
			return;
		}
		echo '<li><strong>' . esc_html( $meal->get_name() ) . '</strong>';
		if ( $price && '' !== (string) $meal->get_price() ) {
			echo ' ' . wp_kses_post( wc_price( (float) $meal->get_price() ) );
		}
		$labels = array_values( array_intersect_key( $diets, array_flip( $meal->diet_labels() ) ) );
		if ( array() !== $labels ) {
			echo ' <span class="lwmeals-plan-menu__labels">' . esc_html( implode( ', ', $labels ) ) . '</span>';
		}
		$contains = array_values( array_intersect_key( $allergens, array_flip( $meal->allergens() ) ) );
		if ( array() !== $contains ) {
			/* translators: %s: allergens, comma separated */
			echo '<br /><small>' . esc_html( sprintf( __( 'Contains: %s', 'logicweft-meals' ), implode( ', ', $contains ) ) ) . '</small>';
		}
		echo '</li>';
	}
}
