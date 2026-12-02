<?php
/**
 * The cycle engine and catalog subscriptions use.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use LogicException;
use LogicWeft\Meals\Domain\CycleCalendar;
use LogicWeft\Meals\Domain\DefaultPicker;
use LogicWeft\Meals\Subscriptions\Ports\Catalog;
use LogicWeft\Meals\Subscriptions\Ports\TableCatalog;

/**
 * Holds the cycle engine (Domain\CycleCalendar and Domain\DefaultPicker, docs/decisions.md D-019) and the catalog for
 * subscriptions, the picker, checkout and billing. The plugin wires the engine at boot with use(); tests wire their
 * own. Until it is wired, ready() is false and the customer routes answer that meal plans are not available yet.
 */
final class Engine {

	/**
	 * Calendar.
	 *
	 * @var CycleCalendar|null
	 */
	private static ?CycleCalendar $calendar = null;

	/**
	 * Default picker.
	 *
	 * @var DefaultPicker|null
	 */
	private static ?DefaultPicker $picker = null;

	/**
	 * Catalog.
	 *
	 * @var Catalog|null
	 */
	private static ?Catalog $catalog = null;

	/**
	 * Wires the engine (and optionally the catalog; TableCatalog by default).
	 *
	 * @param CycleCalendar|null $calendar Calendar.
	 * @param DefaultPicker|null $picker   Default picker.
	 * @param Catalog|null       $catalog  Catalog.
	 */
	public static function use( ?CycleCalendar $calendar, ?DefaultPicker $picker, ?Catalog $catalog = null ): void {
		self::$calendar = $calendar;
		self::$picker   = $picker;
		self::$catalog  = $catalog;
	}

	/**
	 * Whether the engine is wired.
	 */
	public static function ready(): bool {
		return null !== self::$calendar && null !== self::$picker;
	}

	/**
	 * The calendar.
	 *
	 * @throws LogicException When the engine is not wired.
	 */
	public static function calendar(): CycleCalendar {
		if ( null === self::$calendar ) {
			throw new LogicException( 'The cycle engine is not wired.' );
		}
		return self::$calendar;
	}

	/**
	 * The default picker.
	 *
	 * @throws LogicException When the engine is not wired.
	 */
	public static function picker(): DefaultPicker {
		if ( null === self::$picker ) {
			throw new LogicException( 'The cycle engine is not wired.' );
		}
		return self::$picker;
	}

	/**
	 * The catalog.
	 */
	public static function catalog(): Catalog {
		if ( null === self::$catalog ) {
			self::$catalog = new TableCatalog();
		}
		return self::$catalog;
	}

	/**
	 * Drops the catalog's per-request cache (after tests or admin edits on the same request).
	 */
	public static function refresh(): void {
		if ( self::$catalog instanceof TableCatalog ) {
			self::$catalog = new TableCatalog();
		}
	}
}
