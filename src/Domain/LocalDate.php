<?php
/**
 * A calendar date in the business's time zone.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A business-local calendar day (`Y-m-d`) with no time and no time zone: delivery days, cut-off days, menu weeks
 * and cycle periods are counted in these, so a daylight-saving change never moves one. Arithmetic runs on a UTC
 * midnight internally, where every day has 24 hours. Convert to a moment only with at(), in the site's zone.
 */
final class LocalDate {

	/**
	 * The date, `Y-m-d`.
	 *
	 * @var string
	 */
	public readonly string $value;

	/**
	 * Creates the date.
	 *
	 * @param string $value `Y-m-d`, a real calendar date.
	 * @throws InvalidArgumentException When it is not.
	 */
	public function __construct( string $value ) {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
		if ( false === $parsed || $parsed->format( 'Y-m-d' ) !== $value ) {
			throw new InvalidArgumentException( 'A date must be a real Y-m-d calendar date.' );
		}
		$this->value = $value;
	}

	/**
	 * The date, or null for an empty or invalid value (database rows with NULL).
	 *
	 * @param mixed $value Raw value.
	 */
	public static function maybe( $value ): ?self {
		if ( ! is_string( $value ) || '' === $value || str_starts_with( $value, '0000' ) ) {
			return null;
		}
		try {
			return new self( substr( $value, 0, 10 ) );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * The local date of a moment in a time zone.
	 *
	 * @param DateTimeImmutable $moment Moment.
	 * @param DateTimeZone      $zone   The site's time zone.
	 */
	public static function of( DateTimeImmutable $moment, DateTimeZone $zone ): self {
		return new self( $moment->setTimezone( $zone )->format( 'Y-m-d' ) );
	}

	/**
	 * This date plus a number of days (negative goes back).
	 *
	 * @param int $days Days.
	 */
	public function add_days( int $days ): self {
		return new self( $this->midnight()->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' ) );
	}

	/**
	 * ISO weekday, 1 (Monday) to 7 (Sunday).
	 */
	public function weekday(): int {
		return (int) $this->midnight()->format( 'N' );
	}

	/**
	 * The first day of the week this date is in, for a week that starts on an ISO weekday.
	 *
	 * @param int $starts_on ISO weekday the week starts on, 1 to 7.
	 * @throws InvalidArgumentException When $starts_on is out of range.
	 */
	public function week_start( int $starts_on ): self {
		if ( $starts_on < 1 || $starts_on > 7 ) {
			throw new InvalidArgumentException( 'A week starts on an ISO weekday, 1 to 7.' );
		}
		return $this->add_days( -( ( $this->weekday() - $starts_on + 7 ) % 7 ) );
	}

	/**
	 * The first day of this date's month.
	 */
	public function month_start(): self {
		return new self( substr( $this->value, 0, 8 ) . '01' );
	}

	/**
	 * The last day of this date's month.
	 */
	public function month_end(): self {
		return new self( $this->midnight()->format( 'Y-m-t' ) );
	}

	/**
	 * Whole days from this date to another (negative when the other is earlier).
	 *
	 * @param LocalDate $other Other date.
	 */
	public function days_until( LocalDate $other ): int {
		return (int) round( ( $other->midnight()->getTimestamp() - $this->midnight()->getTimestamp() ) / 86400 );
	}

	/**
	 * -1, 0 or 1 as this date is before, equal to or after another.
	 *
	 * @param LocalDate $other Other date.
	 */
	public function compare( LocalDate $other ): int {
		return $this->value <=> $other->value;
	}

	/**
	 * Whether two dates are the same day.
	 *
	 * @param LocalDate $other Other date.
	 */
	public function equals( LocalDate $other ): bool {
		return $this->value === $other->value;
	}

	/**
	 * Whether this date is inside [from, to], both inclusive.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 */
	public function between( LocalDate $from, LocalDate $to ): bool {
		return $this->compare( $from ) >= 0 && $this->compare( $to ) <= 0;
	}

	/**
	 * The moment this date shows a wall-clock time in a time zone, as PHP resolves it: a time skipped by a
	 * daylight-saving change lands after the gap, a repeated one on its first occurrence. The cycle engine applies
	 * its own rules for cut-offs on top (docs/spec.md "Cut-offs").
	 *
	 * @param string       $time `H:i`.
	 * @param DateTimeZone $zone The site's time zone.
	 * @throws InvalidArgumentException When $time is not `H:i`.
	 */
	public function at( string $time, DateTimeZone $zone ): DateTimeImmutable {
		if ( 1 !== preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			throw new InvalidArgumentException( 'A time must be H:i.' );
		}
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $this->value . ' ' . $time, $zone );
		if ( false === $moment ) {
			throw new InvalidArgumentException( 'A time must be H:i.' );
		}
		return $moment;
	}

	/**
	 * The date as `Y-m-d`.
	 */
	public function to_string(): string {
		return $this->value;
	}

	/**
	 * UTC midnight of this date, for arithmetic.
	 */
	private function midnight(): DateTimeImmutable {
		return new DateTimeImmutable( $this->value . 'T00:00:00', new DateTimeZone( 'UTC' ) );
	}
}
