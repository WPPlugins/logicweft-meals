<?php
/**
 * The business's days.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Selections\Clock;
use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Meals\Deliveries\Transaction;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Operator\Events;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditWriter;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\BusinessDate;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\BusinessDays;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayStart;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\WpdbAuditStore;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\WpdbDayStore;

/**
 * The core's BusinessDays and AuditWriter over the plugin's tables (`wp_lwmeals_business_days`,
 * `wp_lwmeals_audit_log`), as in LogicWeft Dispatch. A business day runs from midnight to midnight in the WordPress
 * time zone, the same calendar day a delivery's `delivery_date` names, so a day close covers exactly that day's
 * deliveries. Both share Deliveries\Transaction, so audit rows are written in the change's transaction and events
 * after its commit.
 */
final class Days {

	/**
	 * When a business day starts, business-local.
	 */
	public const DAY_START = '00:00';

	/**
	 * The business's time zone.
	 */
	public static function timezone(): DateTimeZone {
		return wp_timezone();
	}

	/**
	 * When a day starts.
	 */
	public static function day_start(): DayStart {
		return new DayStart( self::timezone(), self::DAY_START );
	}

	/**
	 * Today's business date.
	 */
	public static function today(): string {
		return BusinessDate::for_instant( Clock::now(), self::timezone(), self::DAY_START );
	}

	/**
	 * A date relative to another: Days::shift( '2026-12-08', 1 ) is the next day.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days to add (negative to go back).
	 */
	public static function shift( string $date, int $days ): string {
		return ( new DateTimeImmutable( $date . 'T00:00:00', new DateTimeZone( 'UTC' ) ) )->modify( sprintf( '%+d day', $days ) )->format( 'Y-m-d' );
	}

	/**
	 * Whether a value is a real Y-m-d date.
	 *
	 * @param string $date Date.
	 */
	public static function is_date( string $date ): bool {
		$at = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		return false !== $at && $at->format( 'Y-m-d' ) === $date;
	}

	/**
	 * A business date's start and end in UTC (`Y-m-d H:i:s`), end exclusive.
	 *
	 * @param string $business_date Y-m-d.
	 * @return array{0: string, 1: string}
	 */
	public static function bounds( string $business_date ): array {
		$utc  = new DateTimeZone( 'UTC' );
		$from = new DateTimeImmutable( $business_date . ' ' . self::DAY_START, self::timezone() );
		return array( $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), $from->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Full table name.
	 *
	 * @param string $table Short name.
	 */
	public static function table( string $table ): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, $table );
	}

	/**
	 * The core's business days.
	 */
	public static function business_days(): BusinessDays {
		global $wpdb;
		return new BusinessDays(
			new WpdbDayStore( $wpdb, self::table( 'business_days' ) ),
			static fn(): DayStart => self::day_start(),
			static fn(): bool => true,
			static fn(): bool => Transaction::active(),
			static function ( string $type, int $scope, int $id, array $payload ): void {
				unset( $scope ); // The core's callback signature.
				Transaction::after_commit(
					static function () use ( $type, $id, $payload ): void {
						Events::record( $type, 'business_day', $id, $payload );
					}
				);
			}
		);
	}

	/**
	 * The core's audit writer over `wp_lwmeals_audit_log`.
	 */
	public static function audit(): AuditWriter {
		global $wpdb;
		return new AuditWriter( new WpdbAuditStore( $wpdb, self::table( 'audit_log' ) ), self::business_days(), static fn(): bool => Transaction::active() );
	}

	/**
	 * An audit context for the current user now.
	 *
	 * @param int|null    $user_id Acting user; the current user by default.
	 * @param string|null $op_id   Idempotency op id from the app, if any.
	 */
	public static function context( ?int $user_id = null, ?string $op_id = null ): AuditContext {
		return new AuditContext( Schema::LIBRARY_KEY, $user_id ?? get_current_user_id(), Clock::now(), null, $op_id );
	}
}
