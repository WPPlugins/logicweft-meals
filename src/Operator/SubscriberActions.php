<?php
/**
 * Changes a manager makes to a subscription on the customer's behalf.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use WP_Error;

/**
 * What `POST ops/subscribers/{id}/{action}` runs (docs/rest.md): skip, unskip, pause, resume, plan, cancel,
 * details, picks and note, with the same bodies as the customer's `me/*` routes plus `force` (take a full kitchen day
 * or slot on purpose, audited). The subscription services own the state machine, the capacity guard and the cut-offs;
 * the Operator App only calls them through this interface (Services::subscriber_actions()).
 */
interface SubscriberActions {

	public const ACTIONS = array( 'skip', 'unskip', 'pause', 'resume', 'plan', 'cancel', 'details', 'picks', 'note' );

	/**
	 * Whether this implementation can run an action.
	 *
	 * @param string $action One of ACTIONS.
	 */
	public function supports( string $action ): bool;

	/**
	 * Runs an action for the current user; null when it was done, else the error to answer with (`409
	 * lwmeals_conflict` with `data.current`, `409 lwmeals_past_cutoff`, `409 lwmeals_kitchen_full`, `422
	 * lwmeals_transition`, …).
	 *
	 * @param int                  $subscription_id Subscription.
	 * @param string               $action          One of ACTIONS.
	 * @param array<string, mixed> $body            Request body, sanitized.
	 */
	public function run( int $subscription_id, string $action, array $body ): ?WP_Error;
}
