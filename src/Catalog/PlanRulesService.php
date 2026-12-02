<?php
/**
 * Saving plan rules.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Slots\VersionConflict;

/**
 * Validates and saves a plan's rules (the product editor's Meal plan tab and `PUT admin/plans/{id}/rules`), and
 * audits the change. Rules are read when each cycle is created, so a change reaches live subscriptions from their
 * next cycle; `applies_from()` says when that is.
 */
final class PlanRulesService {

	/**
	 * Saves rules from values.
	 *
	 * @param int                  $plan_id Plan product id.
	 * @param array<string, mixed> $values  Values by PlanRulesInput field.
	 * @param int                  $version Version the change was made from (0 = no row yet).
	 * @return PlanRules|array<string, string>|VersionConflict The saved rules, field errors, or the conflict.
	 */
	public function save( int $plan_id, array $values, int $version ) {
		$repo    = new PlanRulesRepository();
		$current = $repo->get( $plan_id );
		if ( $current->version !== $version ) {
			return new VersionConflict( $current );
		}
		$rules = PlanRulesInput::build( $values, $current );
		if ( is_array( $rules ) ) {
			return $rules;
		}
		try {
			$saved = $repo->save( $rules, $version );
		} catch ( VersionConflict $e ) {
			return $e;
		}
		( new StoreAuditTrail() )->record( 0 === $version ? 'plan_rules.created' : 'plan_rules.updated', 'plan_rules', $plan_id, 0 === $version ? null : PlanRulesInput::shape( $current ), PlanRulesInput::shape( $saved ) );
		return $saved;
	}

	/**
	 * The first day a rules change reaches live subscriptions of a plan (their earliest next cycle), or null.
	 *
	 * @param int $plan_id Plan product id.
	 */
	public static function applies_from( int $plan_id ): ?LocalDate {
		return ( new PlanRulesRepository() )->next_cycle_of_live( $plan_id );
	}

	/**
	 * Field labels for error messages.
	 *
	 * @return array<string, string>
	 */
	public static function field_labels(): array {
		return array(
			'kind'               => __( 'Kind', 'logicweft-meals' ),
			'cycle_length'       => __( 'Billing cycle', 'logicweft-meals' ),
			'meals_per_delivery' => __( 'Meals per delivery', 'logicweft-meals' ),
			'delivery_days'      => __( 'Delivery days', 'logicweft-meals' ),
			'cutoff_mode'        => __( 'Cut-off', 'logicweft-meals' ),
			'cutoff_days'        => __( 'Days before', 'logicweft-meals' ),
			'cutoff_time'        => __( 'At (local time)', 'logicweft-meals' ),
			'default_rule'       => __( 'Meals not picked by the cut-off', 'logicweft-meals' ),
			'skip_policy'        => __( 'A skipped delivery', 'logicweft-meals' ),
			'delivery_value'     => __( 'Value of one delivery', 'logicweft-meals' ),
			'extras'             => __( 'Extras', 'logicweft-meals' ),
			'active'             => __( 'Open to new customers', 'logicweft-meals' ),
		);
	}
}
