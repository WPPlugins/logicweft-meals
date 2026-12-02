<?php
/**
 * WP-CLI commands.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cli;

use LogicWeft\Meals\Selections\Reconcile;
use LogicWeft\Meals\Selections\WeekLock;
use LogicWeft\Meals\Setup\Setup;
use LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoCommand;
use WP_CLI;

/**
 * `wp lwmeals demo seed|remove|reset|status` (the core's DemoCommand, with `create` as another name for `seed`),
 * `wp lwmeals lock` (the cut-off job now) and `wp lwmeals reconcile` (recount the kitchen-day and slot counters).
 * Each needs `--user` with the capability its screen needs.
 */
final class Commands {

	/**
	 * Registers the commands under WP-CLI only.
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( WP_CLI::class ) ) {
			return;
		}
		$demo = new DemoCommand( Setup::demo(), 'lwmeals demo', Setup::CAPABILITY, Setup::context( ... ) );
		$demo->register();
		WP_CLI::add_command(
			'lwmeals demo create',
			static function ( array $args, array $assoc_args ) use ( $demo ): void {
				$demo->seed( $args, $assoc_args );
			},
			array( 'shortdesc' => 'Loads the demo (nothing when it is loaded). Run with --user.' )
		);
		WP_CLI::add_command( 'lwmeals lock', array( self::class, 'lock' ), array( 'shortdesc' => 'Runs the cut-off job now: fills the defaults of every week or delivery whose cut-off has passed.' ) );
		WP_CLI::add_command(
			'lwmeals reconcile',
			array( self::class, 'reconcile' ),
			array(
				'shortdesc' => 'Recounts the kitchen-day and delivery-slot counters of today and tomorrow and repairs any drift.',
				'synopsis'  => array(
					array(
						'type'        => 'flag',
						'name'        => 'all',
						'description' => 'Recount from yesterday to 28 days ahead, as the nightly run does.',
						'optional'    => true,
					),
				),
			)
		);
	}

	/**
	 * `wp lwmeals lock`.
	 */
	public static function lock(): void {
		WP_CLI::success( sprintf( 'Locked %d subscriptions.', ( new WeekLock() )->run() ) );
	}

	/**
	 * `wp lwmeals reconcile [--all]`.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Flags.
	 */
	public static function reconcile( array $args, array $assoc_args ): void {
		unset( $args );
		$fixed = isset( $assoc_args['all'] ) ? ( new Reconcile() )->nightly() : ( new Reconcile() )->hourly();
		WP_CLI::success( 0 === $fixed ? 'All counters are correct.' : sprintf( 'Repaired %d counters.', $fixed ) );
	}
}
