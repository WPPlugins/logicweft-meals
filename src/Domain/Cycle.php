<?php
/**
 * One billing cycle of a subscription.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_cycles`: one period of a subscription and the WooCommerce order that pays for it. `state`
 * changes only through CycleState. `cutoff_at` (UTC) is the cycle's first cut-off, its payment deadline. Amounts are
 * decimal strings.
 */
final class Cycle {

	/**
	 * Creates the cycle.
	 *
	 * @param int                    $id                Row id (0 before it is saved).
	 * @param int                    $subscription_id   Subscription.
	 * @param int                    $seq               1 for the first cycle, then 2, 3, ….
	 * @param int                    $plan_id           The plan this cycle is for.
	 * @param CyclePeriod            $period            The days it covers.
	 * @param string                 $state             A CycleState value.
	 * @param LocalDate|null         $first_delivery_on First delivery date in the period.
	 * @param DateTimeImmutable|null $cutoff_at         Payment deadline, UTC.
	 * @param int|null               $order_id          The cycle's WooCommerce order.
	 * @param int|null               $extras_order_id   The order for extras picked after payment.
	 * @param string                 $amount            Order total, a decimal string.
	 * @param string                 $credit_applied    Credit taken off, a decimal string.
	 * @param string                 $skipped_value     Value of skipped deliveries, a decimal string.
	 * @param int                    $version           Row version.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $subscription_id,
		public readonly int $seq,
		public readonly int $plan_id,
		public readonly CyclePeriod $period,
		public readonly string $state,
		public readonly ?LocalDate $first_delivery_on = null,
		public readonly ?DateTimeImmutable $cutoff_at = null,
		public readonly ?int $order_id = null,
		public readonly ?int $extras_order_id = null,
		public readonly string $amount = '0',
		public readonly string $credit_applied = '0',
		public readonly string $skipped_value = '0',
		public readonly int $version = 1,
	) {
		if ( ! CycleState::exists( $state ) ) {
			throw new InvalidArgumentException( 'Unknown cycle state.' );
		}
		if ( $seq < 1 || $plan_id < 1 ) {
			throw new InvalidArgumentException( 'A cycle needs a sequence number and a plan.' );
		}
		foreach ( array( $amount, $credit_applied, $skipped_value ) as $money ) {
			if ( Values::decimal( $money ) !== $money ) {
				throw new InvalidArgumentException( 'Cycle amounts must be normalised decimal strings.' );
			}
		}
		if ( null !== $first_delivery_on && ! $period->contains( $first_delivery_on ) ) {
			throw new InvalidArgumentException( 'The first delivery must be inside the cycle.' );
		}
	}

	/**
	 * Builds the cycle from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$starts = LocalDate::maybe( $row['starts_on'] ?? null );
		$ends   = LocalDate::maybe( $row['ends_on'] ?? null );
		if ( null === $starts || null === $ends ) {
			throw new InvalidArgumentException( 'A cycle needs its first and last day.' );
		}
		$cutoff = is_string( $row['cutoff_at'] ?? null ) && '' !== $row['cutoff_at'] && ! str_starts_with( $row['cutoff_at'], '0000' )
			? new DateTimeImmutable( $row['cutoff_at'], new DateTimeZone( 'UTC' ) )
			: null;
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(int) ( $row['subscription_id'] ?? 0 ),
			(int) ( $row['seq'] ?? 0 ),
			(int) ( $row['plan_id'] ?? 0 ),
			new CyclePeriod( $starts, $ends ),
			(string) ( $row['state'] ?? '' ),
			LocalDate::maybe( $row['first_delivery_on'] ?? null ),
			$cutoff,
			Subscription::maybe_id( $row['order_id'] ?? null ),
			Subscription::maybe_id( $row['extras_order_id'] ?? null ),
			Values::decimal( (string) ( $row['amount'] ?? '0' ) ),
			Values::decimal( (string) ( $row['credit_applied'] ?? '0' ) ),
			Values::decimal( (string) ( $row['skipped_value'] ?? '0' ) ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Whether the cycle is paid, so its deliveries may exist.
	 */
	public function is_paid(): bool {
		return CycleState::PAID === $this->state;
	}
}
