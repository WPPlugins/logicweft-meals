<?php
/**
 * Day close: carry-over notes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\LedgerSource;

/**
 * The note the closing staff member leaves for the next day; shown with the previous closed day's note.
 */
final class NotesSource implements LedgerSource {

	public const ID = 'notes';

	public const MAX = 2000;

	/**
	 * The note for the close in progress.
	 *
	 * @var string
	 */
	private string $pending = '';

	/**
	 * Sets the note the next close stores.
	 *
	 * @param string $notes Notes.
	 */
	public function use_notes( string $notes ): void {
		$this->pending = mb_substr( trim( $notes ), 0, self::MAX );
	}

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * No checks.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<int, \LogicWeft\Meals\Vendor\WcOpsCore\DayClose\Check>
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope, $business_date );
		return array();
	}

	/**
	 * This day's note and the previous closed day's.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array{text: string, carry_over: array{business_date: string, notes: string}|null}
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		return array(
			'text'       => $this->pending,
			'carry_over' => DayNotes::carry_over( $business_date ),
		);
	}

	/**
	 * Stores the note on the day.
	 *
	 * @param int                  $scope         Scope.
	 * @param string               $business_date Y-m-d.
	 * @param array<string, mixed> $options       Options.
	 */
	public function close( int $scope, string $business_date, array $options ): void {
		unset( $scope, $options );
		if ( '' !== $this->pending ) {
			DayNotes::save( $business_date, $this->pending );
		}
	}
}
