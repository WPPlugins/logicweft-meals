<?php
/**
 * The clock.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The current time in UTC, frozen in tests, and the database's UTC DATETIME format.
 */
final class Clock {

	/**
	 * Frozen time, or null for the real clock.
	 *
	 * @var DateTimeImmutable|null
	 */
	private static ?DateTimeImmutable $frozen = null;

	/**
	 * The current time in UTC.
	 */
	public static function now(): DateTimeImmutable {
		return self::$frozen ?? new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
	}

	/**
	 * The frozen time, or null when the clock is real (to put it back after freezing it for a while).
	 */
	public static function frozen(): ?DateTimeImmutable {
		return self::$frozen;
	}

	/**
	 * Freezes the clock (null unfreezes).
	 *
	 * @param DateTimeImmutable|null $at Time.
	 */
	public static function freeze( ?DateTimeImmutable $at ): void {
		self::$frozen = null === $at ? null : $at->setTimezone( new DateTimeZone( 'UTC' ) );
	}

	/**
	 * A time as a UTC DATETIME string for the database.
	 *
	 * @param DateTimeImmutable $at Time.
	 */
	public static function sql( DateTimeImmutable $at ): string {
		return $at->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A UTC DATETIME string as a time.
	 *
	 * @param string $value Database value.
	 */
	public static function from_sql( string $value ): DateTimeImmutable {
		return new DateTimeImmutable( $value, new DateTimeZone( 'UTC' ) );
	}
}
