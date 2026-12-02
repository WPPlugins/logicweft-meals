<?php
/**
 * LogicWeft Meals's day close.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use Closure;
use LogicWeft\Meals\Deliveries\Transaction;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Operator\Events;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayClose;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\LedgerSources;

/**
 * The core's DayClose (wc-ops-core ADR-003) with Meals's sources: deliveries, cash by the person who delivered,
 * cycle payments received and outstanding, and notes. It runs in Deliveries\Transaction, so `day.closed` reaches the
 * change feed after its commit. Add-ons add sources on `lwmeals_day_close_sources`; reopening needs a reason and is
 * audited.
 */
final class MealsDayClose {

	/**
	 * The core service.
	 *
	 * @var DayClose
	 */
	private DayClose $close;

	/**
	 * Builds it.
	 *
	 * @param NotesSource                         $notes   The notes source (the close passes the note through it).
	 * @param CashSource                          $cash    The cash source (the close passes the counted cash through it).
	 * @param (Closure(LedgerSources): void)|null $sources Registers extra sources (tests); add-ons use the hook.
	 */
	public function __construct( private readonly NotesSource $notes = new NotesSource(), private readonly CashSource $cash = new CashSource(), ?Closure $sources = null ) {
		$notes       = $this->notes;
		$cash        = $this->cash;
		$this->close = new DayClose(
			Days::business_days(),
			Days::audit(),
			static function ( LedgerSources $registry ) use ( $notes, $cash, $sources ): void {
				$registry->register( new DeliveriesSource() );
				$registry->register( $cash );
				$registry->register( new PaymentsSource() );
				$registry->register( $notes );
				if ( null !== $sources ) {
					$sources( $registry );
				}
				/**
				 * Registers day close ledger sources (`LogicWeft\Meals\Vendor\WcOpsCore\DayClose\LedgerSource`, prefixed in the zip): their
				 * checks, summary sections and what a close marks. The plugin registers deliveries, cash, payments and
				 * notes.
				 *
				 * @since 0.1.0
				 * @param LedgerSources $registry The registry.
				 */
				do_action( 'lwmeals_day_close_sources', $registry ); // Hooks::DAY_CLOSE_SOURCES.
			},
			static fn( Closure $work ): mixed => Transaction::run( $work ),
			static function ( string $type, int $scope, int $id, array $payload ): void {
				unset( $scope ); // The core's callback signature.
				Transaction::after_commit(
					static function () use ( $type, $id, $payload ): void {
						Events::record( $type, 'business_day', $id, $payload );
					}
				);
			},
			static fn( array $summary ): array => array(
				'deliveries' => (int) ( $summary[ DeliveriesSource::ID ]['total'] ?? 0 ),
				'delivered'  => (int) ( $summary[ DeliveriesSource::ID ]['delivered'] ?? 0 ),
				'failed'     => (int) ( $summary[ DeliveriesSource::ID ]['failed'] ?? 0 ),
				'cash'       => (string) ( $summary[ CashSource::ID ]['collected'] ?? '0' ),
			),
		);
	}

	/**
	 * The close screen's data.
	 *
	 * @param string             $business_date Y-m-d.
	 * @param array<int, string> $counted       Cash counted per person so far (shown before closing).
	 * @return array<string, mixed>
	 * @throws \LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayCloseConflict On a malformed date.
	 */
	public function preview( string $business_date, array $counted = array() ): array {
		$this->cash->use_counted( $counted );
		return $this->close->preview( Schema::LIBRARY_KEY, $business_date );
	}

	/**
	 * Closes a day.
	 *
	 * @param string                   $business_date Y-m-d.
	 * @param array<int|string, mixed> $counted       Cash counted from each person: user id => amount.
	 * @param string                   $notes         Carry-over notes for the next day.
	 * @return array<string, mixed>
	 * @throws \LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayCloseConflict When the core refuses the close.
	 */
	public function close( string $business_date, array $counted = array(), string $notes = '' ): array {
		$this->notes->use_notes( $notes );
		$this->cash->use_counted( $counted );
		return $this->close->close( Days::context(), $business_date );
	}

	/**
	 * Reopens a closed day with a reason (audited) and returns its close screen data.
	 *
	 * @param string $business_date Y-m-d.
	 * @param string $reason        Why.
	 * @return array<string, mixed>
	 * @throws \LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayCloseConflict When the day is not closed or there is no reason.
	 */
	public function reopen( string $business_date, string $reason ): array {
		$this->close->reopen( Days::context(), $business_date, $reason );
		return $this->preview( $business_date );
	}
}
