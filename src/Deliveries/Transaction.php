<?php
/**
 * One database transaction for a delivery, production or day close change, with work that waits for the commit.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use Closure;
use LogicWeft\Meals\Selections\Transaction as SharedTransaction;

/**
 * The plugin's one transaction helper (`Selections\Transaction`) under the name the delivery, production and day
 * close code uses, so a delivery change inside a subscription change (or the other way round) joins the same
 * transaction and its after-commit work runs once, after the outermost commit. Hooks fire after commit, never inside;
 * a rollback drops the queued work and flushes the object cache before anything reads back.
 */
final class Transaction {

	/**
	 * Whether a transaction is open.
	 */
	public static function active(): bool {
		return SharedTransaction::active();
	}

	/**
	 * Runs $work in a transaction and returns what it returns (nested calls join the outer transaction).
	 *
	 * @param Closure $work Work.
	 * @return mixed
	 */
	public static function run( Closure $work ): mixed {
		return SharedTransaction::run( $work );
	}

	/**
	 * Runs $callback after the outermost commit (at once when no transaction is open).
	 *
	 * @param callable $callback Work.
	 */
	public static function after_commit( callable $callback ): void {
		SharedTransaction::after_commit( $callback );
	}
}
