<?php
/**
 * A refused change.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use RuntimeException;
use WP_Error;

/**
 * Thrown by the subscription, selection and billing services when a change is refused (docs/rest.md "Common errors"):
 * an `lwmeals_*` code, a translated message for the customer or staff, the HTTP status and extra data. REST
 * controllers turn it into a WP_Error.
 */
final class ServiceError extends RuntimeException {

	/**
	 * Creates the error.
	 *
	 * @param string               $error_code `lwmeals_*` code.
	 * @param string               $message    Translated message.
	 * @param int                  $status     HTTP status.
	 * @param array<string, mixed> $data       Extra data.
	 */
	public function __construct( public readonly string $error_code, string $message, public readonly int $status = 400, public readonly array $data = array() ) {
		parent::__construct( $message );
	}

	/**
	 * Creates an error (a factory, so callers throw it without building the message inline).
	 *
	 * @param string               $error_code `lwmeals_*` code.
	 * @param string               $message    Translated message.
	 * @param int                  $status     HTTP status.
	 * @param array<string, mixed> $data       Extra data.
	 */
	public static function make( string $error_code, string $message, int $status = 400, array $data = array() ): self {
		return new self( $error_code, $message, $status, $data );
	}

	/**
	 * `409 lwmeals_conflict` with the current object.
	 *
	 * @param mixed $current The object as it is now (REST shape), or null.
	 */
	public static function conflict( $current = null ): self {
		return new self( 'lwmeals_conflict', __( 'Someone else changed this. Here is how it looks now.', 'logicweft-meals' ), 409, null === $current ? array() : array( 'current' => $current ) );
	}

	/**
	 * `422 lwmeals_transition`.
	 */
	public static function transition(): self {
		return new self( 'lwmeals_transition', __( 'That change is not possible now.', 'logicweft-meals' ), 422 );
	}

	/**
	 * `409 lwmeals_past_cutoff`.
	 *
	 * @param array<string, mixed> $data Extra data (`dates`).
	 */
	public static function past_cutoff( array $data = array() ): self {
		return new self( 'lwmeals_past_cutoff', __( 'The cut-off for that day has passed.', 'logicweft-meals' ), 409, $data );
	}

	/**
	 * `403 lwmeals_forbidden`.
	 */
	public static function forbidden(): self {
		return new self( 'lwmeals_forbidden', __( 'You do not have permission to do that.', 'logicweft-meals' ), 403 );
	}

	/**
	 * `404 lwmeals_not_found`.
	 */
	public static function not_found(): self {
		return new self( 'lwmeals_not_found', __( 'That meal plan was not found.', 'logicweft-meals' ), 404 );
	}

	/**
	 * The error as a WP_Error.
	 */
	public function to_wp_error(): WP_Error {
		return new WP_Error( $this->error_code, $this->getMessage(), array_merge( $this->data, array( 'status' => $this->status ) ) );
	}
}
