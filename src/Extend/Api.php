<?php
/**
 * The public extension API version and fixed names.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Extend;

/**
 * What an add-on may rely on. An add-on declares the API range it supports and checks it with is_compatible() on
 * `lwmeals_loaded`. VERSION follows semver and is separate from the plugin version: a minor bump adds hooks or
 * methods, a major bump removes or changes them (after a deprecation release). Before API 1.0 it is 0.x and may
 * still change. Every hook is listed in docs/hooks.md.
 */
final class Api {

	public const VERSION = '0.1.0';

	public const REST_NAMESPACE = 'lwmeals/v1';

	/**
	 * Top-level admin menu slug; add-ons add their screens as submenus of it.
	 */
	public const MENU_SLUG = 'logicweft-meals';

	/**
	 * Operator App script handle; a module bundle from another plugin declares it as a dependency so it loads after the shell.
	 */
	public const OPERATOR_SCRIPT_HANDLE = 'lwmeals-operator';

	/**
	 * The Operator App's JS module registry global: registerRoute, registerDeliveryAction,
	 * registerSubscriberPanel, registerTodayCard, registerPrintAction.
	 */
	public const OPERATOR_JS_GLOBAL = 'LwmealsOps';

	/**
	 * Whether this API version is inside [min, below) — e.g. is_compatible( '0.1.0', '1.0.0' ).
	 *
	 * @param string      $min   Lowest supported version, inclusive.
	 * @param string|null $below First unsupported version, exclusive; null for no upper bound.
	 * @param string      $have  Version to test; this API's by default.
	 */
	public static function is_compatible( string $min, ?string $below = null, string $have = self::VERSION ): bool {
		if ( version_compare( $have, $min, '<' ) ) {
			return false;
		}
		return null === $below || version_compare( $have, $below, '<' );
	}
}
