<?php
/**
 * Changes in the audit log.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Slots;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Meals\Install\Schema;
use Throwable;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditEntry;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\WpdbAuditStore;

/**
 * Writes to the plugin's audit-log table through the core's audit store, dated by the business-local calendar day,
 * as the current user (copied from Dispatch). A failed write never stops the change itself; it is logged to the
 * WooCommerce log instead.
 */
final class StoreAuditTrail implements AuditTrail {

	/**
	 * Records a change.
	 *
	 * @param string      $action    Action.
	 * @param string      $entity    Entity.
	 * @param int|null    $entity_id Row id.
	 * @param mixed       $before    Before.
	 * @param mixed       $after     After.
	 * @param string|null $reason    Staff note.
	 */
	public function record( string $action, string $entity, ?int $entity_id, mixed $before, mixed $after, ?string $reason = null ): void {
		global $wpdb;
		$now  = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$user = get_current_user_id();
		try {
			( new WpdbAuditStore( $wpdb, Schema::table( $wpdb->prefix, 'audit_log' ) ) )->add(
				new AuditEntry(
					Schema::LIBRARY_KEY,
					$now->setTimezone( wp_timezone() )->format( 'Y-m-d' ),
					$user > 0 ? $user : null,
					null,
					null,
					$action,
					$entity,
					$entity_id,
					$before,
					$after,
					null,
					null === $reason || '' === $reason ? null : mb_substr( $reason, 0, 255 ),
					null,
					null,
					$now
				)
			);
		} catch ( Throwable $e ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning( 'Audit entry not written: ' . $e->getMessage(), array( 'source' => 'logicweft-meals' ) );
			}
		}
	}
}
