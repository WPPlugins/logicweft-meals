<?php
/**
 * The setup wizard and the demo, on the core's Setup and Demo.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup;

use Closure;
use LogicWeft\Meals\Cli\Commands;
use LogicWeft\Meals\Demo\CatalogPart;
use LogicWeft\Meals\Demo\SubscribersPart;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Requirements;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Setup\Steps\BusinessStep;
use LogicWeft\Meals\Setup\Steps\DeliveryStep;
use LogicWeft\Meals\Setup\Steps\DemoStep;
use LogicWeft\Meals\Setup\Steps\FinishStep;
use LogicWeft\Meals\Setup\Steps\PlanStep;
use LogicWeft\Meals\Setup\Steps\StaffStep;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoRunner;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\Readiness;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupProgress;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupSteps;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\Wizard;

/**
 * Builds the core's wizard and demo runner (as LogicWeft Dispatch does): steps business, plan, delivery, staff, demo
 * and finish (the final one), add-on steps through `lwmeals_setup_steps`; demo parts catalog and subscribers through
 * `lwmeals_demo_parts`. The plan rules, menus, zones, slots, subscriptions and the capacity guard run their own
 * transactions and fire their hooks after their own commit, so the core's transaction callable runs the callback as
 * it is; a failed demo part is undone by the runner from what it recorded.
 */
final class Setup {

	public const PREFIX = 'lwmeals';

	public const FINAL_STEP = 'finish';

	public const CAPABILITY = Roles::CAP_MANAGE_SETTINGS;

	/**
	 * The wizard, built once.
	 *
	 * @var Wizard|null
	 */
	private static ?Wizard $wizard = null;

	/**
	 * The demo runner, built once.
	 *
	 * @var DemoRunner|null
	 */
	private static ?DemoRunner $demo = null;

	/**
	 * Hooks the wizard screen, the overview panel and the WP-CLI commands.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			SetupPage::register();
		}
		Commands::register();
	}

	/**
	 * Setup progress (`lwmeals_setup`, `lwmeals_setup_complete`).
	 */
	public static function progress(): SetupProgress {
		return new SetupProgress( self::PREFIX, self::FINAL_STEP );
	}

	/**
	 * Whether setup is finished.
	 */
	public static function complete(): bool {
		return self::progress()->complete();
	}

	/**
	 * The wizard.
	 */
	public static function wizard(): Wizard {
		self::$wizard ??= new Wizard(
			self::progress(),
			static function ( SetupSteps $steps ): void {
				$steps->register( new BusinessStep() );
				$steps->register( new PlanStep() );
				$steps->register( new DeliveryStep() );
				$steps->register( new StaffStep() );
				$steps->register( new DemoStep() );
				/**
				 * Lets add-ons add setup steps (LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep); the Finish step stays last.
				 *
				 * @since 1.0.0
				 * @param SetupSteps $steps The steps.
				 */
				do_action( 'lwmeals_setup_steps', $steps ); // Hooks::SETUP_STEPS.
				$steps->register( new FinishStep() );
			},
			self::transaction(),
			static fn( string $capability ): bool => current_user_can( self::CAPABILITY ) && current_user_can( $capability )
		);
		return self::$wizard;
	}

	/**
	 * The demo.
	 */
	public static function demo(): DemoRunner {
		self::$demo ??= new DemoRunner(
			self::PREFIX,
			static function (): array {
				$parts = array( new CatalogPart(), new SubscribersPart() );
				/**
				 * Demo parts (LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoPart) in seeding order; add-ons append theirs after these.
				 * Parts are removed in reverse order.
				 *
				 * @since 1.0.0
				 * @param \LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoPart[] $parts Parts.
				 */
				return array_values( (array) apply_filters( 'lwmeals_demo_parts', $parts ) ); // Hooks::DEMO_PARTS.
			},
			self::transaction()
		);
		return self::$demo;
	}

	/**
	 * The readiness checks: the core's, then the business's own (plans, menus, zones, slots).
	 */
	public static function readiness(): Readiness {
		return new Readiness( Requirements::WC, Requirements::WP, Requirements::PHP, Closure::fromCallable( array( Checks::class, 'business' ) ) );
	}

	/**
	 * The core's command context for a user.
	 *
	 * @param int $user_id User id.
	 */
	public static function context( int $user_id ): AuditContext {
		return new AuditContext( Schema::LIBRARY_KEY, $user_id, Clock::now() );
	}

	/**
	 * The demo's manifest ids of one kind.
	 *
	 * @param string $kind Kind.
	 * @return int[]
	 */
	public static function demo_ids( string $kind ): array {
		$manifest = get_option( self::demo()->option(), array() );
		return is_array( $manifest ) && is_array( $manifest[ $kind ] ?? null ) ? array_values( array_map( 'intval', $manifest[ $kind ] ) ) : array();
	}

	/**
	 * Runs the callback as it is (see the class comment).
	 *
	 * @return Closure(Closure(): mixed): mixed
	 */
	private static function transaction(): Closure {
		return static fn( Closure $callback ): mixed => $callback();
	}

	/**
	 * Forgets the built objects (tests).
	 */
	public static function reset(): void {
		self::$wizard = null;
		self::$demo   = null;
	}
}
