<?php
/**
 * A failed query.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use RuntimeException;

/**
 * Thrown when a capacity or subscription query fails, so the transaction rolls back instead of committing half a change.
 */
final class DatabaseError extends RuntimeException {

	/**
	 * The error of the last $wpdb query.
	 */
	public static function last(): self {
		global $wpdb;
		$message = (string) $wpdb->last_error;
		return new self( '' === $message ? 'Database query failed.' : $message );
	}

	/**
	 * An error with a message.
	 *
	 * @param string $message Message (for the log; never shown to customers).
	 */
	public static function of( string $message ): self {
		return new self( $message );
	}

	/**
	 * Whether retrying the transaction may succeed: a deadlock, a lock wait timeout, or MariaDB's snapshot isolation
	 * (`innodb_snapshot_isolation`, on by default since 11.6) refusing a lock on a row that changed after the
	 * transaction's first plain read.
	 */
	public function retryable(): bool {
		$message = strtolower( $this->getMessage() );
		return str_contains( $message, 'deadlock' ) || str_contains( $message, 'lock wait timeout' ) || str_contains( $message, 'record has changed since last read' );
	}
}
