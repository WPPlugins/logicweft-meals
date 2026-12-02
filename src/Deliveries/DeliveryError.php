<?php
/**
 * A refused delivery change.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Domain\Delivery;
use RuntimeException;

/**
 * Why a change was refused; the REST layer turns the reason into a `WP_Error` (Rest\OpsErrors). `$current` is the
 * delivery as it is now, for a 409 "Someone else changed this". The message is a fixed literal and never printed.
 */
final class DeliveryError extends RuntimeException {

	public const NOT_FOUND  = 'not_found';
	public const TRANSITION = 'transition';
	public const CONFLICT   = 'conflict';
	public const FORBIDDEN  = 'forbidden';
	public const REFUSED    = 'refused';
	public const BAD_CASH   = 'bad_cash';
	public const NO_REASON  = 'no_reason';
	public const BAD_ROUTE  = 'bad_route';

	/**
	 * Creates the error.
	 *
	 * @param string        $reason  One of the constants.
	 * @param Delivery|null $current The delivery as it is now.
	 * @param string        $detail  A translated message from an add-on (REFUSED), or "".
	 * @param string        $error_code The refusing filter's error code (REFUSED), or "".
	 */
	public function __construct( public readonly string $reason, public readonly ?Delivery $current = null, public readonly string $detail = '', public readonly string $error_code = '' ) {
		parent::__construct( 'The delivery change was refused.' );
	}
}
