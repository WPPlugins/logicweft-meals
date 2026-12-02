<?php
/**
 * The Operator App's change feed: `wp_lwmeals_events`.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Selections\Clock;
use InvalidArgumentException;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\Feed\ChangeFeed;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\Feed\FeedSource;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; this class is its only reader and writer, and the feed must be current.

/**
 * The change feed's store (wc-ops-core ADR-001 §5), as in LogicWeft Dispatch. Changes call record() after they
 * commit: `delivery.state`, `delivery.route`, `production.frozen`, `subscription.note`, `day.closed`,
 * `day.reopened`; subscription, cycle and selection changes add theirs (`subscription.state`, `cycle.state`,
 * `selection.changed`). Payloads hold ids, states, dates and numbers only, never names, addresses or notes. Events
 * older than RETENTION_DAYS are pruned daily.
 */
final class Events implements FeedSource {

	public const RETENTION_DAYS = 14;

	public const PRUNED_OPTION = 'lwmeals_events_pruned_seq';

	public const PRUNE_HOOK = 'lwmeals_prune_events';

	public const GROUP = 'lwmeals';

	/**
	 * Hooks the daily prune.
	 */
	public static function register(): void {
		add_action( self::PRUNE_HOOK, array( new self(), 'prune' ) );
		add_action(
			'init',
			static function (): void {
				if ( function_exists( 'as_has_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) && ! as_has_scheduled_action( self::PRUNE_HOOK, array(), self::GROUP ) ) {
					as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::PRUNE_HOOK, array(), self::GROUP );
				}
			}
		);
	}

	/**
	 * Full table name.
	 */
	private static function table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'events' );
	}

	/**
	 * Stores one event after its change committed and returns its sequence number.
	 *
	 * @param string               $type      `domain.action`, e.g. "delivery.state".
	 * @param string               $entity    Entity name, e.g. "delivery".
	 * @param int|null             $entity_id Entity id.
	 * @param array<string, mixed> $payload   Ids, states and numbers only.
	 * @throws InvalidArgumentException On a malformed type or entity.
	 */
	public static function record( string $type, string $entity, ?int $entity_id, array $payload = array() ): int {
		if ( 1 !== preg_match( '/' . ChangeFeed::TYPE_PATTERN . '/', $type ) || strlen( $type ) > 48 ) {
			throw new InvalidArgumentException( 'Event types are "domain.action".' );
		}
		if ( 1 !== preg_match( '/^[a-z_]{1,32}$/', $entity ) ) {
			throw new InvalidArgumentException( 'Invalid event entity.' );
		}
		global $wpdb;
		$user = get_current_user_id();
		$wpdb->insert(
			self::table(),
			array(
				'type'          => $type,
				'entity'        => $entity,
				'entity_id'     => $entity_id,
				'payload_json'  => (string) wp_json_encode( $payload ),
				'actor_user_id' => $user > 0 ? $user : null,
				'created_at'    => Clock::sql( Clock::now() ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * The highest sequence number.
	 *
	 * @param int $scope Part of the shared library's FeedSource interface; not used.
	 */
	public function latest_seq( int $scope ): int {
		unset( $scope );
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i', self::table() ) );
	}

	/**
	 * Events after a sequence number, oldest first.
	 *
	 * @param int      $scope Part of the shared library's FeedSource interface; not used.
	 * @param int      $since Sequence number to start after.
	 * @param string[] $types Only these types; empty for all.
	 * @param int      $limit At most this many.
	 * @return array<int, array<string, mixed>>
	 */
	public function since( int $scope, int $since, array $types, int $limit ): array {
		unset( $scope );
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE seq > %d ORDER BY seq ASC LIMIT %d', self::table(), $since, $limit ),
			ARRAY_A
		);
		$events = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( array() !== $types && ! in_array( (string) $row['type'], $types, true ) ) {
				continue;
			}
			$payload  = json_decode( (string) $row['payload_json'], true );
			$events[] = array(
				'seq'        => (int) $row['seq'],
				'type'       => (string) $row['type'],
				'entity'     => (string) $row['entity'],
				'entity_id'  => (int) $row['entity_id'],
				'payload'    => is_array( $payload ) ? $payload : array(),
				'created_at' => (string) $row['created_at'],
			);
		}
		return $events;
	}

	/**
	 * The highest sequence number pruned so far.
	 */
	public function pruned_seq(): int {
		return (int) get_option( self::PRUNED_OPTION, 0 );
	}

	/**
	 * Deletes events older than the retention, remembering the highest deleted seq so clients behind it reset.
	 */
	public function prune(): void {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
		$max    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(seq) FROM %i WHERE created_at < %s', self::table(), $cutoff ) );
		if ( $max <= 0 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE seq <= %d', self::table(), $max ) );
		update_option( self::PRUNED_OPTION, max( $max, $this->pruned_seq() ), false );
	}
}
