<?php
/**
 * Plan rules in the database.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\CutoffMode;
use LogicWeft\Meals\Domain\CycleLength;
use LogicWeft\Meals\Domain\DefaultRule;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\SkipPolicy;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Slots\VersionConflict;
use ValueError;
use wpdb;

/**
 * Reads and writes `wp_lwmeals_plan_rules`, one row per plan product. A plan without a row has the starting rules
 * from settings (`default_cutoff_*`, `default_rule`, `skip_policy`). Writes check the row version; a stale one
 * throws VersionConflict with the current rules. Every query is prepared.
 */
final class PlanRulesRepository {

	/**
	 * The rules of a plan, or null when it has no row yet.
	 *
	 * @param int $plan_id Plan product id.
	 */
	public function find( int $plan_id ): ?PlanRules {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE plan_id = %d', self::table(), $plan_id ), ARRAY_A );
		return is_array( $row ) ? self::rules( $row ) : null;
	}

	/**
	 * The rules of a plan, or its starting rules from settings.
	 *
	 * @param int $plan_id Plan product id.
	 */
	public function get( int $plan_id ): PlanRules {
		return $this->find( $plan_id ) ?? self::defaults( $plan_id );
	}

	/**
	 * Rules of several plans, by plan id (those with a row).
	 *
	 * @param int[] $plan_ids Plan product ids.
	 * @return array<int, PlanRules>
	 */
	public function many( array $plan_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $plan_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$db   = self::db();
		$rows = (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE plan_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', self::table(), ...$ids ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$rules = self::rules( (array) $row );
			if ( null !== $rules ) {
				$out[ $rules->plan_id ] = $rules;
			}
		}
		return $out;
	}

	/**
	 * A new plan's starting rules (settings), choose-your-own, weekly, Monday to Friday, one meal per delivery.
	 *
	 * @param int $plan_id Plan product id.
	 */
	public static function defaults( int $plan_id ): PlanRules {
		return new PlanRules(
			$plan_id,
			PlanKind::CHOOSE,
			CycleLength::WEEK,
			1,
			array( 1, 2, 3, 4, 5 ),
			CutoffMode::tryFrom( (string) Settings::get( Settings::DEFAULT_CUTOFF_MODE ) ) ?? CutoffMode::WEEK,
			max( 0, min( PlanRules::MAX_CUTOFF_DAYS, (int) Settings::get( Settings::DEFAULT_CUTOFF_DAYS ) ) ),
			self::time( (string) Settings::get( Settings::DEFAULT_CUTOFF_TIME ) ),
			DefaultRule::tryFrom( (string) Settings::get( Settings::DEFAULT_RULE ) ) ?? DefaultRule::CHEF,
			SkipPolicy::tryFrom( (string) Settings::get( Settings::SKIP_POLICY ) ) ?? SkipPolicy::REDUCE,
			null,
			false,
			true,
			0
		);
	}

	/**
	 * Saves rules: inserts the plan's first row (expected version 0) or updates when the row is still at $version.
	 *
	 * @param PlanRules $rules   Rules with the new values.
	 * @param int       $version Version the change was made from (0 = the plan had no row).
	 * @return PlanRules The saved rules.
	 * @throws VersionConflict When someone else changed them.
	 */
	public function save( PlanRules $rules, int $version ): PlanRules {
		$db   = self::db();
		$now  = current_time( 'mysql', true );
		$cols = self::columns( $rules );
		if ( 0 === $version ) {
			$inserted = $db->query(
				$db->prepare(
					'INSERT IGNORE INTO %i (plan_id, kind, cycle_length, meals_per_delivery, delivery_days, cutoff_mode, cutoff_days, cutoff_time, default_rule, skip_policy, delivery_value, extras, active, version, created_at, updated_at) VALUES (%d, %s, %s, %d, %s, %s, %d, %s, %s, %s, NULLIF(%s, \'\'), %d, %d, 1, %s, %s)',
					self::table(),
					$rules->plan_id,
					...array_values( $cols ),
					...array( $now, $now )
				)
			);
			$current  = $this->find( $rules->plan_id );
			if ( 1 !== $inserted || null === $current ) {
				$conflict = new VersionConflict( $current );
				throw $conflict;
			}
			return $current;
		}
		$changed = $db->query(
			$db->prepare(
				'UPDATE %i SET kind = %s, cycle_length = %s, meals_per_delivery = %d, delivery_days = %s, cutoff_mode = %s, cutoff_days = %d, cutoff_time = %s, default_rule = %s, skip_policy = %s, delivery_value = NULLIF(%s, \'\'), extras = %d, active = %d, version = version + 1, updated_at = %s WHERE plan_id = %d AND version = %d',
				self::table(),
				...array_values( $cols ),
				...array( $now, $rules->plan_id, $version )
			)
		);
		$current = $this->find( $rules->plan_id );
		if ( 1 !== $changed || null === $current ) {
			$conflict = new VersionConflict( $current );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * The earliest next cycle of the plan's live subscriptions (active, paused or payment due), or null.
	 *
	 * @param int $plan_id Plan product id.
	 */
	public function next_cycle_of_live( int $plan_id ): ?LocalDate {
		$db = self::db();
		return LocalDate::maybe(
			$db->get_var(
				$db->prepare(
					'SELECT MIN(next_cycle_on) FROM %i WHERE plan_id = %d AND state IN (%s, %s, %s)',
					Schema::table( $db->prefix, 'subscriptions' ),
					$plan_id,
					SubscriptionState::ACTIVE,
					SubscriptionState::PAUSED,
					SubscriptionState::PAYMENT_DUE
				)
			)
		);
	}

	/**
	 * Deletes a plan's rules (the product was deleted).
	 *
	 * @param int $plan_id Plan product id.
	 */
	public function delete( int $plan_id ): void {
		$db = self::db();
		$db->query( $db->prepare( 'DELETE FROM %i WHERE plan_id = %d', self::table(), $plan_id ) );
	}

	/**
	 * Column values in statement order.
	 *
	 * @param PlanRules $rules Rules.
	 * @return array<string, int|string>
	 */
	private static function columns( PlanRules $rules ): array {
		return array(
			'kind'               => $rules->kind->value,
			'cycle_length'       => $rules->cycle_length->value,
			'meals_per_delivery' => $rules->meals_per_delivery,
			'delivery_days'      => implode( ',', $rules->delivery_days ),
			'cutoff_mode'        => $rules->cutoff_mode->value,
			'cutoff_days'        => $rules->cutoff_days,
			'cutoff_time'        => $rules->cutoff_time . ':00',
			'default_rule'       => $rules->default_rule->value,
			'skip_policy'        => $rules->skip_policy->value,
			'delivery_value'     => $rules->delivery_value ?? '',
			'extras'             => $rules->extras ? 1 : 0,
			'active'             => $rules->active ? 1 : 0,
		);
	}

	/**
	 * Rules from a row; null when the row no longer makes valid rules.
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private static function rules( array $row ): ?PlanRules {
		try {
			return PlanRules::from_row( $row );
		} catch ( InvalidArgumentException | ValueError ) {
			return null;
		}
	}

	/**
	 * A valid `H:i`, or 23:59.
	 *
	 * @param string $time Time.
	 */
	private static function time( string $time ): string {
		return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '23:59';
	}

	/**
	 * The table name.
	 */
	private static function table(): string {
		return Schema::table( self::db()->prefix, 'plan_rules' );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
