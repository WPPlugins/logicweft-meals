<?php
/**
 * The Operator App on wc-ops-core's shell.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Printing\PrintPage;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Vendor\WcOpsCore\Assets\ViteManifest;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\AppDefinition;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\ManifestData;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\ManifestEndpoint;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\OperatorApp;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\ShellStrings;

/**
 * `/{app_slug}/` (default `/meals-app/`, filter `lwmeals_app_slug`): the staff PWA (docs/spec.md "Operator App"),
 * set up as in LogicWeft Dispatch. The core serves the shell, login and staff gate, service worker and manifest; this
 * class gives it Meals's names, words, screens, config and its own shell template, which adds the `LwmealsOps`
 * registry and fires `lwmeals_operator_enqueue` so add-ons print their module bundles after it.
 */
final class App {

	public const CONFIG_GLOBAL = 'LWMEALS_OPERATOR';

	public const ROOT_ID = 'lwmeals-operator';

	/**
	 * The wp-admin page of the menu planner (Phase 2's screen, D-013), linked from the app's More screen.
	 */
	public const MENU_PLANNER_PAGE = 'lwmeals-menus';

	/**
	 * Surface colour of the splash screen (apps/ui tokens `--lwmeals-surface`).
	 */
	private const BACKGROUND_COLOR = '#faf7f2';

	/**
	 * Brand colour (apps/ui tokens `--lwmeals-brand`).
	 */
	private const BRAND_COLOR = '#1e6b4f';

	/**
	 * The app, once built.
	 *
	 * @var OperatorApp|null
	 */
	private static ?OperatorApp $app = null;

	/**
	 * Hooks the shell, the manifest route and the no-cache rules.
	 */
	public static function register(): void {
		self::app()->register();
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_action( 'template_redirect', array( self::class, 'mark_no_cache' ), -1 );
	}

	/**
	 * The core's app for Meals.
	 */
	public static function app(): OperatorApp {
		if ( null === self::$app ) {
			self::$app = new OperatorApp( self::definition() );
		}
		return self::$app;
	}

	/**
	 * Meals's app definition.
	 */
	public static function definition(): AppDefinition {
		return new AppDefinition(
			prefix: 'lwmeals',
			rest_namespace: Api::REST_NAMESPACE,
			slug: array( self::class, 'slug' )( ... ),
			staff_capabilities: array( Roles::CAP_USE_OPERATOR_APP ),
			assets: self::assets(),
			version: LWMEALS_VERSION,
			config_global: self::CONFIG_GLOBAL,
			config: array( self::class, 'config' )( ... ),
			manifest: array( self::class, 'manifest' )( ... ),
			strings: array( self::class, 'strings' )( ... ),
			screens: array( Screens::class, 'register' )( ... ),
			root_id: self::ROOT_ID,
			body_class: 'lwmeals-operator-page',
			template: self::root_path() . 'templates/operator/shell.php',
		);
	}

	/**
	 * The built app (assets/operator).
	 */
	public static function assets(): ViteManifest {
		// A developer's Vite server, only on a local development site (WP_ENVIRONMENT_TYPE 'local').
		$dev = 'local' === wp_get_environment_type() && defined( 'LWMEALS_VITE_DEV' ) && is_string( LWMEALS_VITE_DEV ) ? LWMEALS_VITE_DEV : null;
		return new ViteManifest( self::root_path() . 'assets/', self::root_url() . 'assets/', $dev );
	}

	/**
	 * The plugin folder, with a trailing slash.
	 */
	public static function root_path(): string {
		return dirname( __DIR__, 2 ) . '/';
	}

	/**
	 * The plugin folder's URL, with a trailing slash.
	 */
	public static function root_url(): string {
		return plugin_dir_url( dirname( __DIR__, 2 ) . '/logicweft-meals.php' );
	}

	/**
	 * The app's URL slug: the `app_slug` setting, filterable.
	 */
	public static function slug(): string {
		/**
		 * The Operator App's URL slug (default from the `app_slug` setting, "meals-app").
		 *
		 * @since 0.1.0
		 * @param string $slug Slug.
		 */
		$slug = (string) apply_filters( 'lwmeals_app_slug', (string) Settings::get( Settings::APP_SLUG ) ); // Hooks::APP_SLUG.
		return sanitize_title( $slug );
	}

	/**
	 * Whether a request path is the app's (works before the query is parsed).
	 *
	 * @param string $request_path Request path, e.g. "/meals-app/today".
	 */
	public static function is_app_path( string $request_path ): bool {
		$app = untrailingslashit( self::app()->app_path() );
		return str_starts_with( $request_path, $app . '/' ) || $request_path === $app;
	}

	/**
	 * Tells page caches to leave the app alone (the core already sends no-store on its responses).
	 */
	public static function mark_no_cache(): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		if ( '' !== (string) get_query_var( self::app()->query_var() ) || self::is_app_path( $path ) ) {
			NoCache::send();
		}
	}

	/**
	 * The user's Meals capabilities.
	 *
	 * @return string[]
	 */
	public static function user_caps(): array {
		return array_values( array_filter( Roles::capabilities(), static fn( string $cap ): bool => current_user_can( $cap ) ) );
	}

	/**
	 * Meals's config keys: the user, the capabilities that decide actions inside a screen, print links, wp-admin links
	 * (the menu planner is a wp-admin screen, D-013), the food preference labels and words.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$user = wp_get_current_user();
		$caps = self::user_caps();
		return array(
			'user'           => array(
				'id'   => $user->ID,
				'name' => $user->display_name,
				'role' => self::role_label( $caps ),
			),
			'caps'           => $caps,
			'logoutUrl'      => wp_specialchars_decode( wp_logout_url( self::app()->app_url() ) ), // wp_logout_url() returns it HTML-escaped; the config is JSON.
			'adminUrl'       => current_user_can( Roles::CAP_MANAGE_SETTINGS ) ? admin_url( 'admin.php?page=' . Api::MENU_SLUG ) : null,
			'printUrl'       => admin_url( 'admin-post.php' ),
			'printAction'    => PrintPage::ACTION,
			'printNonce'     => wp_create_nonce( PrintPage::ACTION ),
			'locale'         => str_replace( '_', '-', get_user_locale() ),
			'timezone'       => wp_timezone_string(),
			'today'          => Days::today(),
			'weekStartsOn'   => (int) Settings::get( Settings::WEEK_STARTS_ON ),
			'currency'       => get_woocommerce_currency(),
			'cashOnDelivery' => (bool) Settings::get( Settings::CASH_ON_DELIVERY ),
			'menusUrl'       => current_user_can( Roles::CAP_MANAGE_MENUS ) ? admin_url( 'admin.php?page=' . self::MENU_PLANNER_PAGE ) : null,
			'preferences'    => Settings::preferences(),
			'cancelReasons'  => Settings::cancel_reasons(),
			'pollMs'         => 15000,
			'registryGlobal' => Api::OPERATOR_JS_GLOBAL,
			'strings'        => Words::all(),
		);
	}

	/**
	 * The user's role in words, by capability.
	 *
	 * @param string[] $caps The user's Meals capabilities.
	 */
	public static function role_label( array $caps ): string {
		if ( in_array( Roles::CAP_MANAGE_SETTINGS, $caps, true ) ) {
			return __( 'Business owner', 'logicweft-meals' );
		}
		if ( in_array( Roles::CAP_MANAGE_SUBSCRIPTIONS, $caps, true ) ) {
			return __( 'Meals manager', 'logicweft-meals' );
		}
		if ( in_array( Roles::CAP_PACK, $caps, true ) ) {
			return __( 'Packer', 'logicweft-meals' );
		}
		if ( in_array( Roles::CAP_DELIVER, $caps, true ) ) {
			return __( 'Driver', 'logicweft-meals' );
		}
		return __( 'Kitchen', 'logicweft-meals' );
	}

	/**
	 * Manifest names, colours and icons.
	 */
	public static function manifest(): ManifestData {
		$icons = self::root_url() . 'assets/operator/';
		return new ManifestData(
			name: __( 'Meals', 'logicweft-meals' ),
			short_name: __( 'Meals', 'logicweft-meals' ),
			theme_color: self::BRAND_COLOR,
			background_color: self::BACKGROUND_COLOR,
			icons: array(
				array(
					'src'   => $icons . 'icon-192.png',
					'sizes' => '192x192',
					'type'  => 'image/png',
				),
				array(
					'src'     => $icons . 'icon-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any maskable',
				),
			),
		);
	}

	/**
	 * The shell's words, in the user's locale.
	 */
	public static function strings(): ShellStrings {
		return new ShellStrings(
			title: __( 'Meals', 'logicweft-meals' ),
			needs_javascript: __( 'Turn on JavaScript to use the Meals app.', 'logicweft-meals' ),
			not_built: __( 'The Meals app is not built. Run pnpm build.', 'logicweft-meals' ),
			forbidden_title: __( 'No access to the Meals app', 'logicweft-meals' ),
			forbidden_text: __( 'Your account is not a staff account. Ask the business owner to give you a staff role.', 'logicweft-meals' ),
			forbidden_link: __( 'Log in as someone else', 'logicweft-meals' ),
		);
	}

	/**
	 * `GET lwmeals/v1/public/manifest`: public, as browsers fetch a manifest without credentials (core ADR-001 §3).
	 */
	public static function register_routes(): void {
		$endpoint = new ManifestEndpoint( self::app() );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/manifest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $endpoint, 'respond' ),
				'permission_callback' => '__return_true',
				'args'                => ManifestEndpoint::args(),
			)
		);
	}
}
