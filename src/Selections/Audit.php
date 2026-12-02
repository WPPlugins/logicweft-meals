<?php
/**
 * Audit log entries.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditEntry;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\WpdbAuditStore;

/**
 * Writes the shared core's audit rows (`wp_lwmeals_audit_log`) for subscription, cycle and delivery state changes,
 * manager changes, mark paid, deliberate overbooking and counter repairs. The business date is the site's local date.
 */
final class Audit {

	/**
	 * Records an entry.
	 *
	 * @param string      $action    e.g. "subscription.state" (lowercase, digits, "_" and ".").
	 * @param string      $entity    e.g. "subscription".
	 * @param int|null    $entity_id Id.
	 * @param mixed       $before    State before (no personal data).
	 * @param mixed       $after     State after (no personal data).
	 * @param string|null $reason    Reason code.
	 * @param string|null $text      Reason text.
	 * @throws DatabaseError On a failed insert.
	 */
	public static function record( string $action, string $entity, ?int $entity_id, mixed $before, mixed $after, ?string $reason = null, ?string $text = null ): void {
		global $wpdb;
		$now  = Clock::now();
		$code = null === $reason ? null : substr( (string) preg_replace( '/[^a-z0-9_]/', '_', strtolower( $reason ) ), 0, 32 );
		$id   = ( new WpdbAuditStore( $wpdb, Tables::name( 'audit_log' ), 'scope_id' ) )->add(
			new AuditEntry(
				Schema::LIBRARY_KEY,
				$now->setTimezone( wp_timezone() )->format( 'Y-m-d' ),
				get_current_user_id() > 0 ? get_current_user_id() : null,
				null,
				null,
				$action,
				$entity,
				$entity_id,
				$before,
				$after,
				'' === $code ? null : $code,
				null === $text ? null : mb_substr( $text, 0, 255 ),
				null,
				null,
				$now
			)
		);
		if ( 0 === $id && '' !== (string) $wpdb->last_error ) {
			throw DatabaseError::last();
		}
	}
}
