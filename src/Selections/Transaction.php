<?php
/**
 * Database transactions with after-commit callbacks.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use RuntimeException;
use Throwable;

/**
 * One InnoDB transaction around a command. Nested calls join the outer transaction. Callbacks registered with
 * after_commit() run once the outermost transaction committed, so hooks and emails never see a change that was
 * rolled back. A deadlock or lock wait timeout retries the whole command up to three times. After a ROLLBACK the
 * object cache is flushed before anything reads back.
 *
 * Never save a WooCommerce order inside run(): order storage may open its own transaction, which would commit
 * ours early. Save orders in an after_commit() callback or after run() returns.
 *
 * Runs at the server's isolation level (REPEATABLE READ by default). Correctness comes from the row locks and the
 * conditional UPDATE, so commands take their locks (`FOR UPDATE`, UPDATE) before any plain read: on MariaDB 11.6+
 * a lock on a row that changed after the first plain read is refused ("record has changed since last read"),
 * which retries the command. The 50-checkout race for the last 3 places is exact on MariaDB 11.8 this way.
 */
final class Transaction {

	/**
	 * Nesting depth.
	 *
	 * @var int
	 */
	private static int $depth = 0;

	/**
	 * Callbacks waiting for the commit.
	 *
	 * @var array<int, callable(): void>
	 */
	private static array $after = array();

	/**
	 * Runs a command in a transaction and returns its result.
	 *
	 * @template T
	 * @param callable(): T $command Command.
	 * @return T
	 * @throws DatabaseError When the commit fails.
	 * @throws Throwable What the command threw, after the rollback.
	 */
	public static function run( callable $command ) {
		global $wpdb;
		if ( self::$depth > 0 ) {
			return $command();
		}
		$attempt = 0;
		while ( true ) {
			++$attempt;
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Transaction control.
			self::$depth = 1;
			try {
				$result = $command();
				if ( false === $wpdb->query( 'COMMIT' ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Transaction control.
					throw DatabaseError::last();
				}
			} catch ( Throwable $error ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Transaction control.
				self::$depth = 0;
				self::$after = array();
				wp_cache_flush();
				if ( $error instanceof DatabaseError && $error->retryable() && $attempt < 3 ) {
					usleep( 20000 * $attempt );
					continue;
				}
				throw $error;
			}
			self::$depth = 0;
			$after       = self::$after;
			self::$after = array();
			foreach ( $after as $callback ) {
				$callback();
			}
			return $result;
		}
	}

	/**
	 * Whether a transaction is open.
	 */
	public static function active(): bool {
		return self::$depth > 0;
	}

	/**
	 * Runs a callback after the commit (now, when no transaction is open).
	 *
	 * @param callable(): void $callback Callback.
	 */
	public static function after_commit( callable $callback ): void {
		if ( 0 === self::$depth ) {
			$callback();
			return;
		}
		self::$after[] = $callback;
	}

	/**
	 * The affected rows of a write, `$wpdb->query( $wpdb->prepare( … ) )`; throws when the query failed.
	 *
	 * @param mixed $result What $wpdb->query() returned.
	 * @return int Rows affected.
	 * @throws DatabaseError On an error.
	 */
	public static function rows( $result ): int {
		if ( false === $result ) {
			throw DatabaseError::last();
		}
		return (int) $result;
	}

	/**
	 * For tests: whether nothing is pending.
	 */
	public static function idle(): bool {
		return 0 === self::$depth && array() === self::$after;
	}

	/**
	 * Never constructed.
	 *
	 * @throws RuntimeException Always.
	 */
	private function __construct() {
		throw new RuntimeException( 'Static only.' );
	}
}
