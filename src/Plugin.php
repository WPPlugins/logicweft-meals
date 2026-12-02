<?php
/**
 * The plugin.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals;

use LogicWeft\Meals\Admin\ActivationNotice;
use LogicWeft\Meals\Admin\Menu;
use LogicWeft\Meals\Admin\ProPage;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Installer;

/**
 * Boots the plugin once its requirements are met. Each area registers itself here, one line each, under its
 * phase's comment (docs/progress.md "Ownership"); then `lwmeals_loaded` tells add-ons the API is ready.
 */
final class Plugin {

	/**
	 * Whether boot() ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hooks everything; safe to call twice.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Installer::maybe_upgrade(); // Translations: WordPress.org language packs load automatically.
		if ( Installer::failed() ) {
			// Without every table nothing would work: register only the notice that explains it.
			if ( is_admin() ) {
				Admin\InstallNotice::register();
			}
			return;
		}

		// Phase 2: catalog, menus and cycle engine.
		Catalog\Registrar::register();
		// Phase 3: subscriptions, checkout and billing.
		Woo\Module::register();
		// Phase 4: Operator App.
		Operator\Module::register();
		// Integration: the cycle engine for subscriptions and billing (D-019), their services for the Operator App (D-301).
		Subscriptions\Engine::use( Cycles\Calendar::site(), new Cycles\DefaultMeals() );
		Operator\Services::use_subscriber_actions( new Subscriptions\StaffActions() );
		// Phase 5: setup, demo, privacy.
		Setup\Setup::register();
		Privacy\Privacy::register();

		ProPage::register();
		if ( is_admin() ) {
			Menu::register();
			ActivationNotice::register();
		}

		/**
		 * LogicWeft Meals is booted. Add-ons check Api::is_compatible() and register their hooks here.
		 *
		 * @since 0.1.0
		 * @param string $api_version Extend\Api::VERSION.
		 */
		do_action( 'lwmeals_loaded', Api::VERSION ); // Hooks::LOADED; fired by literal name so WPCS checks the prefix.
	}
}
