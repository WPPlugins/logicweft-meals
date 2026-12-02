<?php
/**
 * Planning and publishing weekly menus.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus;

use LogicWeft\Meals\Catalog\MealCards;
use LogicWeft\Meals\Catalog\PlanRulesRepository;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Menu;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Slots\VersionConflict;

/**
 * The menu planner's commands (`admin/menus/*`): create a week's draft, replace its items, copy another week, publish.
 * Items are checked against the plan: meal products only, a day of the menu's week that is one of the plan's
 * delivery days, extras only when the plan offers them. Publishing needs an included dish on every delivery date of
 * the week, and fires `lwmeals_menu_published` after the write. Every change is audited.
 */
final class MenuService {

	/**
	 * Creates the service.
	 *
	 * @param MenuRepository $menus    Menus.
	 * @param Calendar       $calendar The site's cycle engine.
	 */
	public function __construct(
		private readonly MenuRepository $menus = new MenuRepository(),
		private readonly ?Calendar $calendar = null,
	) {
	}

	/**
	 * The calendar.
	 */
	private function calendar(): Calendar {
		return $this->calendar ?? Calendar::site();
	}

	/**
	 * Whether a date is the first day of a menu week on this site.
	 *
	 * @param LocalDate $date Date.
	 */
	public function is_week_start( LocalDate $date ): bool {
		return $this->calendar()->engine()->week_start( $date )->equals( $date );
	}

	/**
	 * The week of a menu.
	 *
	 * @param LocalDate $week_start First day.
	 */
	public static function week( LocalDate $week_start ): CyclePeriod {
		return new CyclePeriod( $week_start, $week_start->add_days( 6 ) );
	}

	/**
	 * The plan's delivery dates in a week, without closed days.
	 *
	 * @param PlanRules $plan       Plan.
	 * @param LocalDate $week_start First day.
	 * @return LocalDate[]
	 */
	public function delivery_dates( PlanRules $plan, LocalDate $week_start ): array {
		$week = self::week( $week_start );
		return $this->calendar()->delivery_dates( $plan, $week, $this->calendar()->closed( $week->starts_on, $week->ends_on ) );
	}

	/**
	 * Creates a week's draft.
	 *
	 * @param int       $plan_id    Plan.
	 * @param LocalDate $week_start First day of the week.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}|null Null when it exists.
	 */
	public function create( int $plan_id, LocalDate $week_start ): ?array {
		$created = $this->menus->create( $plan_id, $week_start );
		if ( null !== $created ) {
			( new StoreAuditTrail() )->record(
				'menu.created',
				'menu',
				$created['menu']->id,
				null,
				array(
					'plan_id'    => $plan_id,
					'week_start' => $week_start->value,
				)
			);
		}
		return $created;
	}

	/**
	 * Items from input, checked against the plan and the week.
	 *
	 * @param Menu                             $menu  Menu.
	 * @param array<int, array<string, mixed>> $input Items: meal_id, delivery_date (Y-m-d or null), is_default, default_rank, extra, sort.
	 * @return array{items: MenuItem[], errors: array<string, string>} Items, and errors (`items.N.field` => code).
	 */
	public function items_from( Menu $menu, array $input ): array {
		$plan   = ( new PlanRulesRepository() )->get( $menu->plan_id );
		$week   = self::week( $menu->week_start );
		$errors = array();
		$items  = array();
		$seen   = array();
		if ( count( $input ) > MenuRepository::MAX_ITEMS ) {
			return array(
				'items'  => array(),
				'errors' => array( 'items' => 'too_many' ),
			);
		}
		foreach ( array_values( $input ) as $i => $raw ) {
			$meal_id = (int) ( $raw['meal_id'] ?? 0 );
			if ( null === MealCards::meal( $meal_id ) ) {
				$errors[ "items.{$i}.meal_id" ] = 'not_meal';
				continue;
			}
			$date = null;
			if ( isset( $raw['delivery_date'] ) && '' !== $raw['delivery_date'] ) {
				$date = LocalDate::maybe( (string) $raw['delivery_date'] );
				if ( null === $date || ! $week->contains( $date ) || ! $plan->delivers_on( $date->weekday() ) ) {
					$errors[ "items.{$i}.delivery_date" ] = 'not_delivery_day';
					continue;
				}
			}
			$extra = ! empty( $raw['extra'] );
			if ( $extra && ! $plan->extras ) {
				$errors[ "items.{$i}.extra" ] = 'extras_off';
				continue;
			}
			$key = $meal_id . '|' . ( $date->value ?? '' ) . '|' . ( $extra ? 1 : 0 );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$items[]      = new MenuItem(
				$menu->id,
				$meal_id,
				$date,
				! $extra && ! empty( $raw['is_default'] ),
				max( 0, min( 999, (int) ( $raw['default_rank'] ?? 0 ) ) ),
				$extra,
				max( 0, min( 9999, (int) ( $raw['sort'] ?? $i ) ) ),
				MealCards::unsuitable_for( $meal_id )
			);
		}
		return array(
			'items'  => array() === $errors ? $items : array(),
			'errors' => $errors,
		);
	}

	/**
	 * Replaces a week's items.
	 *
	 * @param Menu       $menu    Menu as read.
	 * @param int        $version Version the change was made from.
	 * @param MenuItem[] $items   Checked items.
	 * @throws VersionConflict When someone else changed the menu.
	 */
	public function replace( Menu $menu, int $version, array $items ): Menu {
		$before = $this->menus->items( $menu->id );
		$saved  = $this->menus->replace_items( $menu->id, $version, $items );
		( new StoreAuditTrail() )->record( 'menu.items_saved', 'menu', $menu->id, self::audit_items( $before ), self::audit_items( $items ) );
		return $saved;
	}

	/**
	 * Copies another week's items into a menu, dates shifted by whole weeks; items on days the plan no longer
	 * delivers are left out.
	 *
	 * @param Menu      $menu      Target menu.
	 * @param LocalDate $from_week First day of the source week.
	 * @param int       $version   Version of the target the change was made from.
	 * @return Menu|null The menu, or null when the source week has no menu.
	 * @throws VersionConflict When someone else changed the target.
	 */
	public function copy( Menu $menu, LocalDate $from_week, int $version ): ?Menu {
		$source = $this->menus->for_week( $menu->plan_id, $from_week );
		if ( null === $source ) {
			return null;
		}
		$plan  = ( new PlanRulesRepository() )->get( $menu->plan_id );
		$shift = $from_week->days_until( $menu->week_start );
		$items = array();
		foreach ( $this->menus->items( $source['menu']->id ) as $item ) {
			$date = null === $item->delivery_date ? null : $item->delivery_date->add_days( $shift );
			if ( null !== $date && ! $plan->delivers_on( $date->weekday() ) ) {
				continue;
			}
			$items[] = new MenuItem( $menu->id, $item->meal_id, $date, $item->is_default, $item->default_rank, $item->extra && $plan->extras, $item->sort, $item->unsuitable_for );
		}
		return $this->replace( $menu, $version, $items );
	}

	/**
	 * The delivery dates of a menu's week that no included dish is offered on.
	 *
	 * @param Menu       $menu  Menu.
	 * @param MenuItem[] $items Its items.
	 * @return string[] `Y-m-d`.
	 */
	public function missing_dates( Menu $menu, array $items ): array {
		$plan    = ( new PlanRulesRepository() )->get( $menu->plan_id );
		$missing = array();
		foreach ( $this->delivery_dates( $plan, $menu->week_start ) as $date ) {
			$covered = false;
			foreach ( $items as $item ) {
				if ( ! $item->extra && $item->offered_on( $date ) ) {
					$covered = true;
					break;
				}
			}
			if ( ! $covered ) {
				$missing[] = $date->value;
			}
		}
		return $missing;
	}

	/**
	 * Publishes a menu (again) and fires `lwmeals_menu_published`.
	 *
	 * @param Menu $menu    Menu as read.
	 * @param int  $version Version the change was made from.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}
	 * @throws VersionConflict When someone else changed it.
	 */
	public function publish( Menu $menu, int $version ): array {
		$published = $this->menus->publish( $menu->id, $version, get_current_user_id() );
		$items     = $this->menus->items( $menu->id );
		( new StoreAuditTrail() )->record(
			'menu.published',
			'menu',
			$menu->id,
			array( 'status' => $menu->status->value ),
			array(
				'status' => 'published',
				'items'  => count( $items ),
			)
		);
		/**
		 * A week's menu for a plan was published (or published again after a change).
		 *
		 * @since 0.1.0
		 * @param Menu       $menu  Menu.
		 * @param MenuItem[] $items Items.
		 */
		do_action( 'lwmeals_menu_published', $published['menu'], $items ); // Hooks::MENU_PUBLISHED.
		return $published;
	}

	/**
	 * Items for the audit log.
	 *
	 * @param MenuItem[] $items Items.
	 * @return array<int, array<string, mixed>>
	 */
	private static function audit_items( array $items ): array {
		return array_map(
			static fn( MenuItem $i ): array => array(
				'meal_id' => $i->meal_id,
				'date'    => $i->delivery_date?->value,
				'default' => $i->is_default,
				'extra'   => $i->extra,
			),
			array_values( $items )
		);
	}
}
