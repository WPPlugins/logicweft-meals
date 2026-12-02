<?php
/**
 * The change feed as one staff member may read it.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Vendor\WcOpsCore\Operator\Feed\FeedSource;

/**
 * Wraps the events store for `GET ops/feed`. Every Operator App role polls the feed to know when to refetch its
 * screen, and the app reads only an event's sequence number and type. A user who may not view subscriptions gets
 * subscription and cycle events with no id or payload, and other events without subscription ids or reasons.
 */
final class StaffFeed implements FeedSource {

	/**
	 * Entities whose events describe one subscriber.
	 */
	private const SUBSCRIBER_ENTITIES = array( 'subscription', 'cycle' );

	/**
	 * Payload keys kept from users who may not view subscriptions.
	 */
	private const HIDDEN_KEYS = array( 'subscription_id', 'reason', 'fields', 'order_id' );

	/**
	 * Wraps a feed source.
	 *
	 * @param FeedSource $source                 The events store.
	 * @param bool       $can_view_subscriptions Whether the reader may view subscriptions.
	 */
	public function __construct( private readonly FeedSource $source, private readonly bool $can_view_subscriptions ) {
	}

	/**
	 * The highest sequence number.
	 *
	 * @param int $scope Scope.
	 */
	public function latest_seq( int $scope ): int {
		return $this->source->latest_seq( $scope );
	}

	/**
	 * Events after a sequence number, cut down to what the reader may see.
	 *
	 * @param int      $scope Scope.
	 * @param int      $since Sequence number to start after.
	 * @param string[] $types Only these types; empty for all.
	 * @param int      $limit At most this many.
	 * @return array<int, array<string, mixed>>
	 */
	public function since( int $scope, int $since, array $types, int $limit ): array {
		$events = $this->source->since( $scope, $since, $types, $limit );
		if ( $this->can_view_subscriptions ) {
			return $events;
		}
		return array_values( array_map( array( self::class, 'redact' ), $events ) );
	}

	/**
	 * The highest pruned sequence number.
	 */
	public function pruned_seq(): int {
		return $this->source->pruned_seq();
	}

	/**
	 * One event as a user who may not view subscriptions sees it.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, mixed>
	 */
	public static function redact( array $event ): array {
		if ( in_array( $event['entity'] ?? '', self::SUBSCRIBER_ENTITIES, true ) ) {
			$event['entity_id'] = 0;
			$event['payload']   = array();
			return $event;
		}
		$payload          = is_array( $event['payload'] ?? null ) ? $event['payload'] : array();
		$event['payload'] = array_diff_key( $payload, array_flip( self::HIDDEN_KEYS ) );
		return $event;
	}
}
