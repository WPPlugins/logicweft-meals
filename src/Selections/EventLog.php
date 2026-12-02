<?php
/**
 * Change-feed rows.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

/**
 * Writes `wp_lwmeals_events` rows (the core change feed's `domain.action` types) inside the transaction of the
 * change, so the Operator App's feed never shows a change that was rolled back.
 */
final class EventLog {

	/**
	 * Records one event.
	 *
	 * @param string               $type      e.g. "kitchen_day.load", "subscription.state".
	 * @param string               $entity    e.g. "kitchen_day", "subscription".
	 * @param int|null             $entity_id Id.
	 * @param array<string, mixed> $payload   Small payload (ids and numbers, never personal data).
	 * @return int The event's sequence number.
	 * @throws DatabaseError On a failed insert.
	 */
	public static function record( string $type, string $entity, ?int $entity_id, array $payload = array() ): int {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; written inside the change's transaction.
			Tables::name( 'events' ),
			array(
				'type'          => substr( $type, 0, 48 ),
				'entity'        => substr( $entity, 0, 32 ),
				'entity_id'     => $entity_id,
				'payload_json'  => array() === $payload ? null : wp_json_encode( $payload ),
				'actor_user_id' => get_current_user_id() > 0 ? get_current_user_id() : null,
				'created_at'    => Clock::sql( Clock::now() ),
			)
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * One event row, or null.
	 *
	 * @param int $seq Sequence number.
	 * @return array{seq: int, type: string, entity: string, entity_id: int|null, payload: array<string, mixed>, created_at: string}|null
	 */
	public static function find( int $seq ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE seq = %d', Tables::name( 'events' ), $seq ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		if ( ! is_array( $row ) ) {
			return null;
		}
		$payload = is_string( $row['payload_json'] ) ? json_decode( $row['payload_json'], true ) : null;
		return array(
			'seq'        => (int) $row['seq'],
			'type'       => (string) $row['type'],
			'entity'     => (string) $row['entity'],
			'entity_id'  => null === $row['entity_id'] ? null : (int) $row['entity_id'],
			'payload'    => is_array( $payload ) ? $payload : array(),
			'created_at' => (string) $row['created_at'],
		);
	}

	/**
	 * A subscription's customer-visible history, newest first.
	 *
	 * @param int $subscription_id Subscription.
	 * @param int $limit           Most rows.
	 * @return array<int, array{seq: int, type: string, payload: array<string, mixed>, created_at: string}>
	 */
	public static function history( int $subscription_id, int $limit = 30 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entity = %s AND entity_id = %d ORDER BY seq DESC LIMIT %d', Tables::name( 'events' ), 'subscription', $subscription_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$payload = is_string( $row['payload_json'] ) ? json_decode( $row['payload_json'], true ) : null;
			$out[]   = array(
				'seq'        => (int) $row['seq'],
				'type'       => (string) $row['type'],
				'payload'    => is_array( $payload ) ? $payload : array(),
				'created_at' => (string) $row['created_at'],
			);
		}
		return $out;
	}
}
