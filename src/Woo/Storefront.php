<?php
/**
 * The customer pages' app: plans block, menu block and My meal plan.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Rest\Permissions;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Vendor\WcOpsCore\Assets\ViteManifest;

/**
 * Registers apps/storefront (built to assets/storefront as one classic script found through its Vite manifest, with
 * WordPress's React as dependencies) and its config (`window.LwmealsStorefront`, an inline script), the dynamic
 * blocks `lwmeals/plans` and `lwmeals/menu` with the shortcode `[lwmeals_plans]`, and an editor script so both
 * blocks appear in the inserter. Pages without a Meals block or the My meal plan tab load nothing.
 */
final class Storefront {

	public const HANDLE        = 'lwmeals-storefront';
	public const EDITOR_HANDLE = 'lwmeals-storefront-editor';

	/**
	 * Hooks the blocks and the shortcode.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'blocks' ) );
		add_shortcode( 'lwmeals_plans', array( self::class, 'shortcode' ) );
	}

	/**
	 * Registers the blocks and their editor script.
	 */
	public static function blocks(): void {
		$editor = self::register_script() ? self::EDITOR_HANDLE : null;
		register_block_type(
			'lwmeals/plans',
			array(
				'api_version'     => '3',
				'title'           => __( 'Meal plans', 'logicweft-meals' ),
				'category'        => 'woocommerce',
				'editor_script'   => $editor,
				'render_callback' => static fn(): string => self::mount( 'plans' ),
				'supports'        => array( 'html' => false ),
			)
		);
		register_block_type(
			'lwmeals/menu',
			array(
				'api_version'     => '3',
				'title'           => __( 'Weekly menu and meal picker', 'logicweft-meals' ),
				'category'        => 'woocommerce',
				'editor_script'   => $editor,
				'attributes'      => array(
					'plan' => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
				'render_callback' => static fn( $attributes ): string => self::mount( 'menu', array( 'plan' => (string) (int) ( is_array( $attributes ) ? ( $attributes['plan'] ?? 0 ) : 0 ) ) ),
				'supports'        => array( 'html' => false ),
			)
		);
	}

	/**
	 * `[lwmeals_plans]`.
	 */
	public static function shortcode(): string {
		return self::mount( 'plans' );
	}

	/**
	 * Enqueues the app and returns its mount point.
	 *
	 * @param string                $app  `plans`, `menu` or `my-plan`.
	 * @param array<string, string> $data Data attributes.
	 */
	public static function mount( string $app, array $data = array() ): string {
		self::enqueue();
		$attrs = ' data-lwmeals-app="' . esc_attr( $app ) . '"';
		foreach ( $data as $name => $value ) {
			$attrs .= ' data-' . esc_attr( sanitize_key( $name ) ) . '="' . esc_attr( $value ) . '"';
		}
		return '<div class="lwmeals-root lwmeals-app lwmeals-storefront"' . $attrs . '><p class="lwmeals-loading">' . esc_html__( 'Loading…', 'logicweft-meals' ) . '</p></div>';
	}

	/**
	 * The markup a mount point may contain (for wp_kses()).
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'div' => array(
				'class'  => true,
				'data-*' => true,
			),
			'p'   => array( 'class' => true ),
		);
	}

	/**
	 * Registers the script and styles; false when the app is not built.
	 */
	public static function register_script(): bool {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return true;
		}
		$root     = dirname( __DIR__, 2 ) . '/';
		$manifest = new ViteManifest( $root . 'assets/', plugins_url( 'assets/', $root . 'logicweft-meals.php' ) );
		$entry    = $manifest->entry( 'storefront', 'src/main.tsx' );
		if ( null === $entry ) {
			return false;
		}
		$deps    = array( 'react', 'react-dom', 'react-jsx-runtime', 'wp-i18n' );
		$version = defined( 'LWMEALS_VERSION' ) ? (string) constant( 'LWMEALS_VERSION' ) : '0';
		wp_register_script( self::HANDLE, $entry['module'], $deps, $version, true );
		wp_set_script_translations( self::HANDLE, 'logicweft-meals' );
		wp_add_inline_script( self::HANDLE, 'window.LwmealsStorefront = ' . wp_json_encode( self::config( false ) ) . ';', 'before' );
		wp_register_script( self::EDITOR_HANDLE, $entry['module'], array_merge( $deps, array( 'wp-blocks', 'wp-element' ) ), $version, true );
		wp_set_script_translations( self::EDITOR_HANDLE, 'logicweft-meals' );
		wp_add_inline_script( self::EDITOR_HANDLE, 'window.LwmealsStorefront = ' . wp_json_encode( self::config( true ) ) . ';', 'before' );
		$styles = $entry['styles'];
		$built  = wp_json_file_decode( $root . 'assets/storefront/.vite/manifest.json', array( 'associative' => true ) );
		if ( is_array( $built ) && isset( $built['style.css']['file'] ) && is_string( $built['style.css']['file'] ) ) {
			$styles[] = $manifest->asset_url( 'storefront', $built['style.css']['file'] );
		}
		foreach ( $styles as $i => $url ) {
			wp_register_style( self::HANDLE . '-' . $i, $url, array(), $version ); // One stylesheet: the app's and the generated lwmeals- UI (cssCodeSplit off).
		}
		return true;
	}

	/**
	 * Enqueues the app.
	 */
	public static function enqueue(): void {
		if ( ! self::register_script() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE );
		$i = 0;
		while ( wp_style_is( self::HANDLE . '-' . $i, 'registered' ) ) {
			wp_enqueue_style( self::HANDLE . '-' . $i );
			++$i;
		}
	}

	/**
	 * The app's config.
	 *
	 * @param bool $editor For the block editor.
	 * @return array<string, mixed>
	 */
	public static function config( bool $editor ): array {
		return array(
			'editor'        => $editor,
			'rest'          => esc_url_raw( rest_url( Api::REST_NAMESPACE . '/' ) ),
			'nonce'         => wp_create_nonce( Permissions::PUBLIC_NONCE_ACTION ),
			'restNonce'     => wp_create_nonce( 'wp_rest' ),
			'timezone'      => wp_timezone_string(),
			'locale'        => str_replace( '_', '-', determine_locale() ),
			'currency'      => get_woocommerce_currency(),
			'country'       => (string) WC()->countries->get_base_country(),
			'loggedIn'      => is_user_logged_in(),
			'accountUrl'    => AccountTab::url(),
			'loginUrl'      => wc_get_page_permalink( 'myaccount' ),
			'checkoutUrl'   => wc_get_checkout_url(),
			'requireSlot'   => (bool) Settings::get( Settings::REQUIRE_SLOT ),
			'preferences'   => Settings::preferences(),
			'cancelReasons' => Settings::cancel_reasons(),
		);
	}
}
