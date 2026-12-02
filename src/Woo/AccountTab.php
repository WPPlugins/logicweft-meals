<?php
/**
 * My Account → My meal plan.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

/**
 * The `meal-plan` My Account endpoint (docs/spec.md "Customer pages"): upcoming deliveries with Skip, Pause, Resume,
 * Change plan, Cancel, the meal picker, address and slot, preferences and billing, all in the storefront app over the
 * `me/*` routes. The endpoint is a WooCommerce query var and a rewrite endpoint; Meals flushes the rules once when
 * the endpoint is new.
 */
final class AccountTab {

	public const ENDPOINT = 'meal-plan';
	private const FLUSHED = 'lwmeals_account_endpoint';
	private const RULES   = 'meal-plan:2';

	/**
	 * Hooks the endpoint, menu item and content.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( self::class, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'render' ) );
		add_action( 'init', array( self::class, 'endpoint' ) );
		add_action( 'init', array( self::class, 'maybe_flush' ), 99 );
	}

	/**
	 * The endpoint's rewrite rule (WooCommerce reads its query vars before plugins hook in, so Meals adds the rule).
	 */
	public static function endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		if ( function_exists( 'WC' ) && is_array( WC()->query->query_vars ) ) {
			WC()->query->query_vars[ self::ENDPOINT ] = self::ENDPOINT;
		}
	}

	/**
	 * Adds the endpoint to WooCommerce's query vars.
	 *
	 * @param mixed $vars Query vars.
	 * @return array<string, string>
	 */
	public static function query_vars( $vars ): array {
		$vars                   = is_array( $vars ) ? $vars : array();
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * "My meal plan" after the dashboard.
	 *
	 * @param mixed $items Menu items.
	 * @return array<string, string>
	 */
	public static function menu( $items ): array {
		$items = is_array( $items ) ? $items : array();
		$out   = array();
		foreach ( $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'dashboard' === $key ) {
				$out[ self::ENDPOINT ] = __( 'My meal plan', 'logicweft-meals' );
			}
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out = array( self::ENDPOINT => __( 'My meal plan', 'logicweft-meals' ) ) + $out;
		}
		return $out;
	}

	/**
	 * The page title.
	 */
	public static function title(): string {
		return __( 'My meal plan', 'logicweft-meals' );
	}

	/**
	 * The tab's content: the app's mount point.
	 */
	public static function render(): void {
		echo wp_kses( Storefront::mount( 'my-plan' ), Storefront::allowed_html() );
	}

	/**
	 * The tab's URL.
	 */
	public static function url(): string {
		return function_exists( 'wc_get_account_endpoint_url' ) ? (string) wc_get_account_endpoint_url( self::ENDPOINT ) : home_url( '/' );
	}

	/**
	 * Flushes the rewrite rules once, so the new endpoint resolves.
	 */
	public static function maybe_flush(): void {
		if ( self::RULES !== get_option( self::FLUSHED ) ) {
			flush_rewrite_rules( false );
			update_option( self::FLUSHED, self::RULES, false );
		}
	}
}
