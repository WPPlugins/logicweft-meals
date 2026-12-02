<?php
/**
 * The Operator App's JavaScript module registry and the add-on enqueue hook.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Extend\Api;

/**
 * `window.LwmealsOps` (docs/hooks.md "Operator App"): a source-less classic script, `lwmeals-operator`, whose
 * inline code defines registerRoute, registerDeliveryAction, registerSubscriberPanel, registerTodayCard and
 * registerPrintAction as queues. The handle depends on WordPress's react, react-dom and react-jsx-runtime, so they
 * print first and the app module and add-on bundles share one React. Classic scripts in the head run before any
 * script module, so an add-on bundle that depends on `lwmeals-operator` can register at once; the app module
 * drains the queues when it starts and swaps in live functions. The app loads cleanly with nothing registered.
 */
final class Registry {

	/**
	 * WordPress's React, which the apps use instead of bundling their own. WordPress 6.6+ registers all three.
	 */
	public const REACT_HANDLES = array( 'react', 'react-dom', 'react-jsx-runtime' );

	/**
	 * Registers the registry script (afresh: one request renders one shell).
	 */
	public static function register_script(): void {
		$handle = Api::OPERATOR_SCRIPT_HANDLE;
		wp_deregister_script( $handle );
		wp_scripts()->done = array_values( array_diff( wp_scripts()->done, array( $handle ) ) );
		wp_register_script( $handle, false, self::REACT_HANDLES, LWMEALS_VERSION, false );
		wp_add_inline_script( $handle, self::bootstrap() );
	}

	/**
	 * The registry's queueing code; the global and version are JSON-encoded, so they cannot close the script tag.
	 */
	public static function bootstrap(): string {
		return '(function(w,g,v){var o=w[g]=w[g]||{};if(o.__queue){return;}'
			. 'var q=o.__queue={routes:[],deliveryActions:[],subscriberPanels:[],todayCards:[],printActions:[]};'
			. 'function add(k){return function(item){q[k].push(item);};}'
			. 'o.apiVersion=v;o.registerRoute=add("routes");o.registerDeliveryAction=add("deliveryActions");'
			. 'o.registerSubscriberPanel=add("subscriberPanels");o.registerTodayCard=add("todayCards");o.registerPrintAction=add("printActions");'
			. 'o.React=w.React;o.ReactDOM=w.ReactDOM;'
			. '})(window,' . wp_json_encode( Api::OPERATOR_JS_GLOBAL ) . ',' . wp_json_encode( Api::VERSION ) . ');';
	}

	/**
	 * Registers the registry, lets add-ons enqueue their bundles and styles, and returns the handles to print in
	 * order: the registry first, then what the add-ons enqueued.
	 *
	 * @return array{scripts: string[], styles: string[]}
	 */
	public static function enqueue(): array {
		self::register_script();
		$before_scripts = wp_scripts()->queue;
		$before_styles  = wp_styles()->queue;

		/**
		 * The Operator App shell is printing its assets: enqueue a module bundle that depends on
		 * `lwmeals-operator` (Extend\Api::OPERATOR_SCRIPT_HANDLE) and registers into `window.LwmealsOps`.
		 *
		 * @since 0.1.0
		 */
		do_action( 'lwmeals_operator_enqueue' ); // Hooks::OPERATOR_ENQUEUE.

		return array(
			'scripts' => array_values( array_unique( array_merge( array( Api::OPERATOR_SCRIPT_HANDLE ), array_diff( wp_scripts()->queue, $before_scripts ) ) ) ),
			'styles'  => array_values( array_diff( wp_styles()->queue, $before_styles ) ),
		);
	}
}
