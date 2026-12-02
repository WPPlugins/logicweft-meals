<?php
/**
 * Keeps page caches and CDNs away from the Operator App and its REST responses.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Extend\Api;
use WP_HTTP_Response;
use WP_REST_Request;

/**
 * As Plattivo's Infrastructure\NoCache, plus Cloudflare APO. Besides WordPress's no-cache headers, the signals the
 * common caches read: `DONOTCACHEPAGE` (WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache and most host
 * caches), `X-LiteSpeed-Cache-Control: no-cache` (LiteSpeed's server cache), `CF-Edge-Cache: no-cache` (Cloudflare
 * APO) and `Cache-Control: no-store, private`. Every REST response in the plugin's namespace gets the same headers
 * whoever's controller answers them: public answers carry cut-offs, first delivery dates and prices that change, and
 * LiteSpeed's REST cache ignores the standard Cache-Control header.
 */
final class NoCache {

	/**
	 * Headers every app and staff REST response carries.
	 *
	 * @var array<string, string>
	 */
	public const HEADERS = array(
		'Cache-Control'             => 'no-store, no-cache, must-revalidate, max-age=0, private',
		'X-LiteSpeed-Cache-Control' => 'no-cache',
		'CF-Edge-Cache'             => 'no-cache',
	);

	/**
	 * Hooks the REST headers.
	 */
	public static function register(): void {
		add_filter( 'rest_post_dispatch', array( self::class, 'rest_headers' ), 10, 3 );
	}

	/**
	 * Marks this page request uncacheable and sends the headers.
	 */
	public static function send(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The caching plugins' shared constant.
		}
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		foreach ( self::HEADERS as $name => $value ) {
			header( $name . ': ' . $value );
		}
	}

	/**
	 * Whether a REST route is a staff one.
	 *
	 * @param string $route Route, e.g. "/lwmeals/v1/ops/today".
	 */
	public static function is_private_route( string $route ): bool {
		$base = '/' . Api::REST_NAMESPACE . '/';
		foreach ( array( 'ops/', 'admin/' ) as $prefix ) {
			if ( str_starts_with( $route, $base . $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a REST route is one of the plugin's.
	 *
	 * @param string $route Route, e.g. "/lwmeals/v1/public/plans".
	 */
	public static function is_plugin_route( string $route ): bool {
		return str_starts_with( $route, '/' . Api::REST_NAMESPACE . '/' );
	}

	/**
	 * Adds the headers to the plugin's REST responses.
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_headers( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof WP_HTTP_Response && $request instanceof WP_REST_Request && self::is_plugin_route( $request->get_route() ) ) {
			foreach ( self::HEADERS as $name => $value ) {
				$response->header( $name, $value );
			}
		}
		return $response;
	}
}
