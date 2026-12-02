<?php
/**
 * The bag slip's QR token.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

/**
 * What a bag slip's QR code carries (docs/spec.md "Behaviour requirements"): a random-looking token, never a name,
 * address or order id. The token is a keyed hash of the delivery's id and creation time with a site secret, so a
 * reprinted slip carries the same code and nobody can make one without the secret; the table keeps only its sha256
 * (`deliveries.token_hash`), which a scan looks up. Pure apart from the secret, so the format is unit tested.
 */
final class SlipToken {

	/**
	 * What the QR code holds before the token.
	 */
	public const PREFIX = 'lwmeals:';

	/**
	 * The token: 40 hex characters.
	 *
	 * @param int    $delivery_id Delivery id.
	 * @param string $created_at  The delivery's created_at.
	 * @param string $secret      Site secret (wp_salt( 'auth' ) by default).
	 */
	public static function token( int $delivery_id, string $created_at, ?string $secret = null ): string {
		$secret ??= wp_salt( 'auth' );
		return substr( hash_hmac( 'sha256', 'lwmeals-slip|' . $delivery_id . '|' . $created_at, $secret ), 0, 40 );
	}

	/**
	 * The stored hash of a token.
	 *
	 * @param string $token Token.
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', strtolower( $token ) );
	}

	/**
	 * The QR payload.
	 *
	 * @param string $token Token.
	 */
	public static function payload( string $token ): string {
		return self::PREFIX . $token;
	}

	/**
	 * The token in a scanned or typed value, or null when it is not one.
	 *
	 * @param string $value Scanned text.
	 */
	public static function parse( string $value ): ?string {
		$value = strtolower( trim( $value ) );
		if ( str_starts_with( $value, self::PREFIX ) ) {
			$value = substr( $value, strlen( self::PREFIX ) );
		}
		return 1 === preg_match( '/^[a-f0-9]{40}$/', $value ) ? $value : null;
	}
}
