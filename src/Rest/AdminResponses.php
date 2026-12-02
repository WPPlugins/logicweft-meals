<?php
/**
 * Shared pieces of the admin routes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Meals\Domain\LocalDate;
use WP_Error;
use WP_REST_Response;

/**
 * Errors, common arguments and no-cache responses for `admin/*` (docs/rest.md conventions, copied from Dispatch): a
 * stale `version` is `409 lwmeals_conflict` with `data.current`; invalid fields are `400 lwmeals_bad_request` with
 * `data.fields` (field => code); a missing row is `404 lwmeals_not_found`.
 */
final class AdminResponses {

	/**
	 * A response with no-cache headers.
	 *
	 * @param mixed $data   Body.
	 * @param int   $status Status.
	 */
	public static function ok( mixed $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}

	/**
	 * Someone else changed this.
	 *
	 * @param mixed $current The current object's payload, or null when it was deleted.
	 */
	public static function conflict( mixed $current ): WP_Error {
		return new WP_Error(
			'lwmeals_conflict',
			__( 'Someone else changed this. The latest version is shown.', 'logicweft-meals' ),
			array(
				'status'  => 409,
				'current' => $current,
			)
		);
	}

	/**
	 * Invalid fields.
	 *
	 * @param array<string, string> $fields Field => code.
	 * @param array<string, mixed>  $extra  More data.
	 */
	public static function invalid( array $fields, array $extra = array() ): WP_Error {
		return new WP_Error(
			'lwmeals_bad_request',
			__( 'Check the highlighted fields.', 'logicweft-meals' ),
			array(
				'status' => 400,
				'fields' => $fields,
			) + $extra
		);
	}

	/**
	 * No such row.
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'lwmeals_not_found', __( 'That item no longer exists.', 'logicweft-meals' ), array( 'status' => 404 ) );
	}

	/**
	 * The `{id}` path argument.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
				'validate_callback' => static fn( $value ): bool => is_numeric( $value ) && (int) $value > 0,
			),
		);
	}

	/**
	 * A `Y-m-d` argument.
	 *
	 * @param bool $required Required.
	 * @return array<string, mixed>
	 */
	public static function date_arg( bool $required = false ): array {
		return array(
			'type'              => 'string',
			'required'          => $required,
			'sanitize_callback' => static fn( $value ): string => substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, 10 ),
			'validate_callback' => static fn( $value ): bool => null !== LocalDate::maybe( is_scalar( $value ) ? (string) $value : '' ) && 10 === strlen( (string) $value ),
		);
	}

	/**
	 * A route definition.
	 *
	 * @param string                              $method   HTTP method.
	 * @param callable                            $callback Callback.
	 * @param callable                            $perm     Permission callback.
	 * @param array<string, array<string, mixed>> $args     Args.
	 * @return array<string, mixed>
	 */
	public static function route( string $method, callable $callback, callable $perm, array $args = array() ): array {
		return array(
			'methods'             => $method,
			'callback'            => $callback,
			'permission_callback' => $perm,
			'args'                => $args,
		);
	}

	/**
	 * A UTC moment as ISO 8601 with the site's offset.
	 *
	 * @param DateTimeImmutable $moment Moment.
	 */
	public static function iso( DateTimeImmutable $moment ): string {
		return $moment->setTimezone( wp_timezone() )->format( 'c' );
	}

	/**
	 * A UTC `Y-m-d H:i:s` database value as ISO 8601 with the site's offset, or null.
	 *
	 * @param string|null $mysql Value.
	 */
	public static function iso_mysql( ?string $mysql ): ?string {
		if ( null === $mysql || '' === $mysql || str_starts_with( $mysql, '0000' ) ) {
			return null;
		}
		$moment = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $mysql, new DateTimeZone( 'UTC' ) );
		return false === $moment ? null : self::iso( $moment );
	}
}
