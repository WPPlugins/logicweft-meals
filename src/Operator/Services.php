<?php
/**
 * The services the Operator App runs subscriber changes through.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use WP_Error;

/**
 * One place that holds the subscriber actions, so the subscription services hand in theirs at integration
 * (`Services::use_subscriber_actions( new … )` in Plugin.php) without the Operator App changing. The staff note is
 * always the app's own (StaffNotes); an action the given implementation does not support falls back to it.
 */
final class Services {

	/**
	 * Subscriber actions handed in.
	 *
	 * @var SubscriberActions|null
	 */
	private static ?SubscriberActions $actions = null;

	/**
	 * The subscriber actions: the handed-in implementation first, the staff note after it.
	 */
	public static function subscriber_actions(): SubscriberActions {
		$given = self::$actions;
		$notes = new StaffNotes();
		if ( null === $given ) {
			return $notes;
		}
		return new class( $given, $notes ) implements SubscriberActions {
			/**
			 * Builds the chain.
			 *
			 * @param SubscriberActions $first  Handed-in implementation.
			 * @param SubscriberActions $second The staff note.
			 */
			public function __construct( private readonly SubscriberActions $first, private readonly SubscriberActions $second ) {
			}

			/**
			 * Whether either supports it.
			 *
			 * @param string $action Action.
			 */
			public function supports( string $action ): bool {
				return $this->first->supports( $action ) || $this->second->supports( $action );
			}

			/**
			 * Runs it on the first that supports it.
			 *
			 * @param int                  $subscription_id Subscription.
			 * @param string               $action          Action.
			 * @param array<string, mixed> $body            Body.
			 */
			public function run( int $subscription_id, string $action, array $body ): ?WP_Error {
				return ( $this->first->supports( $action ) ? $this->first : $this->second )->run( $subscription_id, $action, $body );
			}
		};
	}

	/**
	 * Uses another implementation for the subscriber actions (null for the app's own).
	 *
	 * @param SubscriberActions|null $actions Implementation.
	 */
	public static function use_subscriber_actions( ?SubscriberActions $actions ): void {
		self::$actions = $actions;
	}
}
