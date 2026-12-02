<?php
/**
 * Numbered data migrations.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Install;

/**
 * Data changes that dbDelta cannot make (backfills, renames of values). Each step is keyed by the schema version
 * it upgrades to and runs once, after dbDelta, when the stored `lwmeals_db_version` is below that number. Steps
 * must be idempotent: a failed upgrade reruns them.
 */
final class Migrations {

	/**
	 * Steps keyed by target schema version. Version 1 is the initial schema and needs none.
	 *
	 * @return array<int, callable(): void>
	 */
	public static function steps(): array {
		return array();
	}

	/**
	 * The steps to run when upgrading from one version to another, in order.
	 *
	 * @param int $from Stored version (0 on a fresh install).
	 * @param int $to   Target version.
	 * @return array<int, callable(): void>
	 */
	public static function pending( int $from, int $to ): array {
		$pending = array();
		foreach ( self::steps() as $version => $step ) {
			if ( $version > $from && $version <= $to ) {
				$pending[ $version ] = $step;
			}
		}
		ksort( $pending );
		return $pending;
	}
}
