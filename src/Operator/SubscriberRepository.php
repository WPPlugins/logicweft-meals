<?php
/**
 * Reads subscriptions for the Operator App.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Install\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The plugin's own tables; staff see subscriptions as they are now. IN lists and optional filters add their placeholders with the values they spread.

/**
 * Search, one subscription, its cycles, holds, upcoming deliveries and history, and today's counts. Writes only the
 * staff note (versioned); every other change goes through the subscription services (SubscriberActions).
 */
final class SubscriberRepository {

	public const PER_PAGE = 20;

	/**
	 * Full table name.
	 *
	 * @param string $table Short name.
	 */
	private static function table( string $table ): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, $table );
	}

	/**
	 * A page of subscriptions, newest first; cancelled last.
	 *
	 * @param string $search Name, email, phone, postcode or id.
	 * @param string $state  A SubscriptionState, or "".
	 * @param int    $page   1-based page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public static function search( string $search, string $state, int $page ): array {
		global $wpdb;
		$state  = '' !== $state && SubscriptionState::exists( $state ) ? $state : '';
		$search = trim( $search );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$id     = ctype_digit( $search ) ? (int) $search : 0;
		$total  = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i s LEFT JOIN %i u ON u.ID = s.customer_id WHERE (%s = '' OR s.state = %s) AND (%s = '' OR u.display_name LIKE %s OR u.user_email LIKE %s OR s.address_json LIKE %s OR s.id = %d)",
				self::table( 'subscriptions' ),
				$wpdb->users,
				$state,
				$state,
				$search,
				$like,
				$like,
				$like,
				$id
			)
		);
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.*, u.display_name AS customer_name, u.user_email AS customer_email FROM %i s LEFT JOIN %i u ON u.ID = s.customer_id WHERE (%s = '' OR s.state = %s) AND (%s = '' OR u.display_name LIKE %s OR u.user_email LIKE %s OR s.address_json LIKE %s OR s.id = %d) ORDER BY s.state = %s, s.id DESC LIMIT %d OFFSET %d",
				self::table( 'subscriptions' ),
				$wpdb->users,
				$state,
				$state,
				$search,
				$like,
				$like,
				$like,
				$id,
				SubscriptionState::CANCELLED,
				self::PER_PAGE,
				max( 0, $page - 1 ) * self::PER_PAGE
			),
			ARRAY_A
		);
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * One subscription with its customer's name and email, or null.
	 *
	 * @param int $id Subscription id.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT s.*, u.display_name AS customer_name, u.user_email AS customer_email FROM %i s LEFT JOIN %i u ON u.ID = s.customer_id WHERE s.id = %d', self::table( 'subscriptions' ), $wpdb->users, $id ),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * The last cycles of a subscription, newest first.
	 *
	 * @param int $id    Subscription id.
	 * @param int $limit How many.
	 * @return array<int, array<string, mixed>>
	 */
	public static function cycles( int $id, int $limit = 12 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d ORDER BY starts_on DESC LIMIT %d', self::table( 'cycles' ), $id, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Cycles waiting for payment, by subscription: subscription id => the oldest such cycle row.
	 *
	 * @param int[] $ids Subscription ids.
	 * @return array<int, array<string, mixed>>
	 */
	public static function due_cycles( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE state IN (%s, %s) AND subscription_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY starts_on', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only.
				self::table( 'cycles' ),
				'awaiting_payment',
				'overdue',
				...$ids
			),
			ARRAY_A
		);
		$due  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$due[ (int) $row['subscription_id'] ] ??= $row;
		}
		return $due;
	}

	/**
	 * Holds (skips and pauses) ending today or later, by start.
	 *
	 * @param int    $id    Subscription id.
	 * @param string $today Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	public static function holds( int $id, string $today ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND ends_on >= %s ORDER BY starts_on LIMIT 60', self::table( 'holds' ), $id, $today ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delivery rows of a subscription between two dates.
	 *
	 * @param int    $id   Subscription id.
	 * @param string $from First date.
	 * @param string $to   Last date.
	 * @return array<int, array<string, mixed>>
	 */
	public static function deliveries( int $id, string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND delivery_date BETWEEN %s AND %s ORDER BY delivery_date', self::table( 'deliveries' ), $id, $from, $to ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The subscription's change feed entries, newest first.
	 *
	 * @param int $id    Subscription id.
	 * @param int $limit How many.
	 * @return array<int, array<string, mixed>>
	 */
	public static function history( int $id, int $limit = 30 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type, payload_json, actor_user_id, created_at FROM %i WHERE entity = %s AND entity_id = %d ORDER BY seq DESC LIMIT %d', self::table( 'events' ), 'subscription', $id, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Zone names by id.
	 *
	 * @return array<int, string>
	 */
	public static function zone_names(): array {
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i', self::table( 'zones' ) ), ARRAY_A );
		$names = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$names[ (int) $row['id'] ] = (string) $row['name'];
		}
		return $names;
	}

	/**
	 * Subscriptions created and cancelled between two UTC times.
	 *
	 * @param string $from UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $to   UTC, exclusive.
	 * @return array{new: int, cancelled: int}
	 */
	public static function counts_between( string $from, string $to ): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT SUM(created_at >= %s AND created_at < %s) AS new_count, SUM(cancelled_at >= %s AND cancelled_at < %s) AS cancelled_count FROM %i', $from, $to, $from, $to, self::table( 'subscriptions' ) ),
			ARRAY_A
		);
		return array(
			'new'       => (int) ( $row['new_count'] ?? 0 ),
			'cancelled' => (int) ( $row['cancelled_count'] ?? 0 ),
		);
	}

	/**
	 * Writes the staff note if the row is still at $version; returns whether it did.
	 *
	 * @param int    $id      Subscription id.
	 * @param int    $version Version seen.
	 * @param string $text    Note.
	 */
	public static function write_note( int $id, int $version, string $text ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET staff_note = %s, version = version + 1, updated_at = %s WHERE id = %d AND version = %d', self::table( 'subscriptions' ), $text, gmdate( 'Y-m-d H:i:s' ), $id, $version ) );
	}
}
