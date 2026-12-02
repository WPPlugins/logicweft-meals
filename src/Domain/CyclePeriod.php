<?php
/**
 * The days one cycle covers.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A cycle's business-local days, first and last inclusive. Built by the cycle engine (CycleCalendar::period()).
 */
final class CyclePeriod {

	/**
	 * Creates the period.
	 *
	 * @param LocalDate $starts_on First day.
	 * @param LocalDate $ends_on   Last day, on or after the first.
	 * @throws InvalidArgumentException When it ends before it starts.
	 */
	public function __construct(
		public readonly LocalDate $starts_on,
		public readonly LocalDate $ends_on,
	) {
		if ( $ends_on->compare( $starts_on ) < 0 ) {
			throw new InvalidArgumentException( 'A cycle cannot end before it starts.' );
		}
	}

	/**
	 * Whether a day is inside the period.
	 *
	 * @param LocalDate $date Day.
	 */
	public function contains( LocalDate $date ): bool {
		return $date->between( $this->starts_on, $this->ends_on );
	}

	/**
	 * Number of days, both ends included.
	 */
	public function length(): int {
		return $this->starts_on->days_until( $this->ends_on ) + 1;
	}

	/**
	 * Every day, first to last.
	 *
	 * @return LocalDate[]
	 */
	public function days(): array {
		$days  = array();
		$count = $this->length();
		for ( $i = 0; $i < $count; $i++ ) {
			$days[] = $this->starts_on->add_days( $i );
		}
		return $days;
	}
}
