<?php
/**
 * The subscriber screen's staff note, and the actions the subscription services take over.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\Transaction;
use WP_Error;

/**
 * The Operator App's own SubscriberActions: the staff note (`subscriptions.staff_note`, versioned, audited). Every
 * other action belongs to the subscription services, which Services::use_subscriber_actions() puts in front of this
 * one; until then they answer 501 `lwmeals_unavailable`.
 */
final class StaffNotes implements SubscriberActions {

	public const MAX = 2000;

	/**
	 * Only the note.
	 *
	 * @param string $action Action.
	 */
	public function supports( string $action ): bool {
		return 'note' === $action;
	}

	/**
	 * Saves the note.
	 *
	 * @param int                  $subscription_id Subscription.
	 * @param string               $action          Action.
	 * @param array<string, mixed> $body            `{ text, version }`.
	 */
	public function run( int $subscription_id, string $action, array $body ): ?WP_Error {
		if ( 'note' !== $action ) {
			return new WP_Error( 'lwmeals_unavailable', __( 'This change cannot be made from the app.', 'logicweft-meals' ), array( 'status' => 501 ) );
		}
		$text    = mb_substr( trim( (string) ( $body['text'] ?? '' ) ), 0, self::MAX );
		$version = (int) ( $body['version'] ?? 0 );
		$row     = SubscriberRepository::get( $subscription_id );
		if ( null === $row ) {
			return new WP_Error( 'lwmeals_not_found', __( 'That subscriber was not found.', 'logicweft-meals' ), array( 'status' => 404 ) );
		}
		$saved = Transaction::run(
			static function () use ( $subscription_id, $version, $text, $row ): bool {
				if ( ! SubscriberRepository::write_note( $subscription_id, $version, $text ) ) {
					return false;
				}
				Days::audit()->record( Days::context(), 'staff_note', 'subscription', $subscription_id, array( 'version' => (int) $row['version'] ), array( 'version' => (int) $row['version'] + 1 ) );
				return true;
			}
		);
		if ( ! $saved ) {
			return new WP_Error( 'lwmeals_conflict', __( 'Someone else changed this subscriber. Check it and try again.', 'logicweft-meals' ), array( 'status' => 409 ) );
		}
		Events::record( 'subscription.note', 'subscription', $subscription_id, array( 'version' => (int) $row['version'] + 1 ) );
		return null;
	}
}
