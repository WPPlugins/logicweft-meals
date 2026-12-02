<?php
/**
 * Rate limiting of public write requests.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Settings\Settings;
use WP_Error;

/**
 * Counts public write requests per visitor over ten minutes (setting `public_rate_limit`, 0 turns it off). The
 * visitor is the address the web server saw (proxy headers are not trusted); an IPv6 address counts by its /64, as
 * in Plattivo and Studio.
 */
final class PublicRateLimit {

	public const WINDOW = 600;

	/**
	 * Counts one request; true while within the budget, else a 429 error.
	 *
	 * @param string $route   Route key, e.g. "cart".
	 * @param string $address Client address.
	 * @return true|WP_Error
	 */
	public static function hit( string $route, string $address ) {
		$limit = (int) Settings::get( Settings::PUBLIC_RATE_LIMIT );
		if ( $limit < 1 ) {
			return true;
		}
		$key   = 'lwmeals_rl_' . $route . '_' . substr( hash( 'sha256', wp_salt( 'nonce' ) . self::visitor( $address ) ), 0, 24 );
		$count = (int) get_transient( $key ) + 1;
		if ( $count > $limit ) {
			return new WP_Error( 'lwmeals_rate_limited', __( 'Too many attempts. Wait a few minutes and try again.', 'logicweft-meals' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count, self::WINDOW );
		return true;
	}

	/**
	 * The visitor key of an address: IPv4 as is, IPv6 as its /64 network, else "unknown". Pure.
	 *
	 * @param string $address Address.
	 */
	public static function visitor( string $address ): string {
		$address = trim( $address );
		if ( false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $address;
		}
		if ( false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $address );
			if ( false !== $packed ) {
				if ( str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
					return (string) inet_ntop( substr( $packed, 12 ) ); // IPv4-mapped.
				}
				return (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
			}
		}
		return 'unknown';
	}

	/**
	 * The request's REMOTE_ADDR, validated, or an empty string.
	 */
	public static function remote_address(): string {
		$raw   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$valid = filter_var( $raw, FILTER_VALIDATE_IP );
		return false === $valid ? '' : (string) $valid;
	}
}
