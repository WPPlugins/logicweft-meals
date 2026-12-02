<?php
/**
 * Demo part: meals, a plan, its menus, a delivery zone and a slot.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Demo;

use LogicWeft\Meals\Area\ZoneMatcher;
use LogicWeft\Meals\Area\ZoneRepository;
use LogicWeft\Meals\Catalog\Allergens;
use LogicWeft\Meals\Catalog\DietLabels;
use LogicWeft\Meals\Catalog\Labels;
use LogicWeft\Meals\Catalog\MealProduct;
use LogicWeft\Meals\Catalog\PlanRulesRepository;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Menus\MenuService;
use LogicWeft\Meals\Rest\AdminSlotsController;
use LogicWeft\Meals\Rest\AdminZonesController;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Setup\Presets;
use LogicWeft\Meals\Setup\Setup;
use LogicWeft\Meals\Setup\Steps\PlanStep;
use LogicWeft\Meals\Slots\SlotRepository;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Slots\VersionConflict;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Woo\Emails;
use RuntimeException;
use WC_Product;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoRecorder;

/**
 * Eight meal products for the business type, one plan with the type's rules (Setup\Steps\PlanStep, through
 * PlanRulesService), this week's and next week's menus planned and published through Menus\MenuService, a delivery
 * zone covering the store's postcode and the preset's slot when there is no active one. Removed in reverse.
 */
final class CatalogPart implements DemoPart {

	public const WEEKS = 2;

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'catalog';
	}

	/**
	 * Kinds of ids it records.
	 *
	 * @return string[]
	 */
	public function kinds(): array {
		return array( 'products', 'plans', 'zones', 'slots' );
	}

	/**
	 * Seeds the catalog.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @throws RuntimeException When a menu cannot be planned.
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		$type  = (string) Settings::get( Settings::BUSINESS_TYPE );
		$meals = array();
		foreach ( DemoData::meals( $type ) as $row ) {
			$meal = new MealProduct();
			$meal->set_name( $row[0] );
			$meal->set_regular_price( $row[1] );
			$meal->set_status( 'publish' );
			$meal->set_catalog_visibility( 'hidden' );
			$meal->update_meta_data( ProductMeta::ALLERGENS, implode( ',', Labels::known( $row[2], Allergens::labels() ) ) );
			$meal->update_meta_data( ProductMeta::DIET_LABELS, implode( ',', Labels::known( $row[3], DietLabels::labels() ) ) );
			$meal->update_meta_data( ProductMeta::UNSUITABLE_FOR, implode( ',', Labels::known( $row[4], Labels::preferences() ) ) );
			$recorder->flag_object( 'products', $meal );
			$meals[] = (int) $meal->get_id();
		}

		$preset = Presets::for_type( $type );
		/* translators: %s: a plan's name. */
		$plan_id = PlanStep::create( sprintf( __( '%s (demo)', 'logicweft-meals' ), Presets::plan_name( $type ) ), $preset['price'] );
		$product = wc_get_product( $plan_id );
		if ( $product instanceof WC_Product ) {
			$recorder->flag_object( 'plans', $product );
		}

		$audit = new StoreAuditTrail();
		$zones = new ZoneRepository();
		$base  = function_exists( 'WC' ) ? (string) WC()->countries->get_base_postcode() : '';
		if ( '' === trim( $base ) || null === ZoneMatcher::match( $base, $zones->active() ) ) {
			$pattern = ZoneMatcher::patterns( array( '' === trim( $base ) ? 'DEMO1' : $base ) )['patterns'];
			$saved   = $zones->create( new Zone( 0, __( 'Demo area', 'logicweft-meals' ), array() === $pattern ? array( 'DEMO1' ) : $pattern, '2' ) );
			$audit->record( 'zone.created', 'zone', $saved->id, null, AdminZonesController::shape( $saved ) );
			$recorder->record( 'zones', $saved->id );
		}
		$slots = new SlotRepository();
		if ( array() === $slots->active() ) {
			$slot  = $preset['slot'];
			$saved = $slots->create( new DeliverySlot( 0, $slot['label'], $slot['starts'], $slot['ends'], $slot['weekdays'] ) );
			$audit->record( 'slot.created', 'slot', $saved->id, null, AdminSlotsController::shape( $saved ) );
			$recorder->record( 'slots', $saved->id );
		}
		Engine::refresh();

		Emails::mute( true ); // Publishing tells subscribers to pick; the demo sends nothing.
		try {
			$this->menus( $plan_id, $meals );
		} finally {
			Emails::mute( false );
		}
	}

	/**
	 * Plans and publishes this week's and next week's menus.
	 *
	 * @param int   $plan_id Plan.
	 * @param int[] $meals   Meal ids.
	 * @throws RuntimeException When a menu cannot be planned.
	 */
	private function menus( int $plan_id, array $meals ): void {
		$rules    = ( new PlanRulesRepository() )->get( $plan_id );
		$calendar = Calendar::site();
		$service  = new MenuService();
		$week     = $calendar->engine()->week_start( $calendar->today() );
		for ( $i = 0; $i < self::WEEKS; $i++ ) {
			$start   = $week->add_days( 7 * $i );
			$created = $service->create( $plan_id, $start );
			if ( null === $created ) {
				throw new RuntimeException( 'The demo menu exists already.' );
			}
			$menu  = $created['menu'];
			$input = array();
			if ( PlanKind::FIXED === $rules->kind ) {
				foreach ( $service->delivery_dates( $rules, $start ) as $n => $date ) {
					$input[] = array(
						'meal_id'       => $meals[ ( $n + 3 * $i ) % count( $meals ) ],
						'delivery_date' => $date->value,
						'sort'          => $n,
					);
				}
			} else {
				foreach ( $meals as $n => $meal ) {
					$input[] = array(
						'meal_id'      => $meal,
						'is_default'   => $n < 3,
						'default_rank' => $n + 1,
						'extra'        => false,
						'sort'         => $n,
					);
				}
			}
			$items = $service->items_from( $menu, $input );
			if ( array() !== $items['errors'] ) {
				throw new RuntimeException( 'The demo menu is not valid.' );
			}
			try {
				$saved = $service->replace( $menu, $menu->version, $items['items'] );
				$service->publish( $saved, $saved->version );
			} catch ( VersionConflict ) {
				throw new RuntimeException( 'The demo menu changed while it was planned.' );
			}
		}
		Engine::refresh();
	}

	/**
	 * Removes what the part made: menus and rules of the demo plan, the plan and meals, the zone and slot.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, int[]> $ids     Recorded ids.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		foreach ( $this->flagged( $ids['plans'] ?? array() ) as $plan ) {
			DemoRows::delete_menus( (int) $plan->get_id() );
			( new PlanRulesRepository() )->delete( (int) $plan->get_id() );
			$plan->delete( true );
		}
		foreach ( $this->flagged( $ids['products'] ?? array() ) as $product ) {
			$product->delete( true );
		}
		$audit = new StoreAuditTrail();
		foreach ( $ids['zones'] ?? array() as $id ) {
			$zone = ( new ZoneRepository() )->find( (int) $id );
			if ( null !== $zone ) {
				try {
					( new ZoneRepository() )->delete( $zone->id, $zone->version );
					$audit->record( 'zone.deleted', 'zone', $zone->id, AdminZonesController::shape( $zone ), null );
				} catch ( VersionConflict ) {
					continue; // Changed meanwhile; counted as left.
				}
			}
		}
		foreach ( $ids['slots'] ?? array() as $id ) {
			$slot = ( new SlotRepository() )->find( (int) $id );
			if ( null !== $slot ) {
				try {
					( new SlotRepository() )->delete( $slot->id, $slot->version );
					$audit->record( 'slot.deleted', 'slot', $slot->id, AdminSlotsController::shape( $slot ), null );
				} catch ( VersionConflict ) {
					continue;
				}
			}
		}
		Engine::refresh();
	}

	/**
	 * What is left of the part.
	 *
	 * @param array<string, int[]> $ids Recorded ids.
	 */
	public function remaining( array $ids ): int {
		$left = count( $this->flagged( $ids['products'] ?? array() ) ) + count( $this->flagged( $ids['plans'] ?? array() ) );
		foreach ( $ids['zones'] ?? array() as $id ) {
			$left += null === ( new ZoneRepository() )->find( (int) $id ) ? 0 : 1;
		}
		foreach ( $ids['slots'] ?? array() as $id ) {
			$left += null === ( new SlotRepository() )->find( (int) $id ) ? 0 : 1;
		}
		return $left;
	}

	/**
	 * Products of the demo that still exist.
	 *
	 * @param int[] $ids Ids.
	 * @return WC_Product[]
	 */
	private function flagged( array $ids ): array {
		$flag = Setup::demo()->flag();
		$out  = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( $product instanceof WC_Product && $flag->is_object( $product ) ) {
				$out[] = $product;
			}
		}
		return $out;
	}
}
