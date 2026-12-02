<?php
/**
 * Plan rules from a form or a request.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\CutoffMode;
use LogicWeft\Meals\Domain\CycleLength;
use LogicWeft\Meals\Domain\DefaultRule;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\SkipPolicy;
use LogicWeft\Meals\Domain\Values;

/**
 * Builds PlanRules from sanitized values over the current rules, collecting field errors (field => code:
 * `invalid`, `range`, `required`) instead of throwing, so the product editor and the REST route report the same.
 * Pure: no WordPress calls.
 */
final class PlanRulesInput {

	/**
	 * The editable fields.
	 */
	public const FIELDS = array( 'kind', 'cycle_length', 'meals_per_delivery', 'delivery_days', 'cutoff_mode', 'cutoff_days', 'cutoff_time', 'default_rule', 'skip_policy', 'delivery_value', 'extras', 'active' );

	/**
	 * Rules from values (missing keys keep the current value), or field errors.
	 *
	 * @param array<string, mixed> $values  Values by field.
	 * @param PlanRules            $current Current or starting rules.
	 * @return PlanRules|array<string, string>
	 */
	public static function build( array $values, PlanRules $current ) {
		$get    = static fn( string $key, mixed $fallback ): mixed => array_key_exists( $key, $values ) && null !== $values[ $key ] ? $values[ $key ] : $fallback;
		$errors = array();

		$kind   = PlanKind::tryFrom( (string) $get( 'kind', $current->kind->value ) );
		$length = CycleLength::tryFrom( (string) $get( 'cycle_length', $current->cycle_length->value ) );
		$mode   = CutoffMode::tryFrom( (string) $get( 'cutoff_mode', $current->cutoff_mode->value ) );
		$rule   = DefaultRule::tryFrom( (string) $get( 'default_rule', $current->default_rule->value ) );
		$skip   = SkipPolicy::tryFrom( (string) $get( 'skip_policy', $current->skip_policy->value ) );
		foreach ( array(
			'kind'         => $kind,
			'cycle_length' => $length,
			'cutoff_mode'  => $mode,
			'default_rule' => $rule,
			'skip_policy'  => $skip,
		) as $field => $value ) {
			if ( null === $value ) {
				$errors[ $field ] = 'invalid';
			}
		}

		$meals = self::int( $get( 'meals_per_delivery', $current->meals_per_delivery ) );
		if ( null === $meals || $meals < 1 || $meals > PlanRules::MAX_MEALS_PER_DELIVERY ) {
			$errors['meals_per_delivery'] = 'range';
		}
		$cutoff_days = self::int( $get( 'cutoff_days', $current->cutoff_days ) );
		if ( null === $cutoff_days || $cutoff_days < 0 || $cutoff_days > PlanRules::MAX_CUTOFF_DAYS ) {
			$errors['cutoff_days'] = 'range';
		}
		$time = (string) $get( 'cutoff_time', $current->cutoff_time );
		if ( ! Values::is_time( $time ) ) {
			$errors['cutoff_time'] = 'invalid';
		}
		try {
			$days = Values::weekdays( $get( 'delivery_days', $current->delivery_days ) );
			if ( array() === $days ) {
				$errors['delivery_days'] = 'required';
			}
		} catch ( InvalidArgumentException ) {
			$days                    = array();
			$errors['delivery_days'] = 'invalid';
		}
		$value = $get( 'delivery_value', $current->delivery_value ?? '' );
		try {
			$value = Values::maybe_decimal( is_string( $value ) ? trim( $value ) : $value );
		} catch ( InvalidArgumentException ) {
			$value                    = null;
			$errors['delivery_value'] = 'invalid';
		}

		if ( array() !== $errors || null === $kind || null === $length || null === $mode || null === $rule || null === $skip || null === $meals || null === $cutoff_days ) {
			return $errors;
		}
		return new PlanRules(
			$current->plan_id,
			$kind,
			$length,
			$meals,
			$days,
			$mode,
			$cutoff_days,
			$time,
			$rule,
			$skip,
			$value,
			self::bool( $get( 'extras', $current->extras ) ),
			self::bool( $get( 'active', $current->active ) ),
			$current->version
		);
	}

	/**
	 * Rules as the admin screens and REST see them (docs/rest.md `PlanRules`).
	 *
	 * @param PlanRules $rules Rules.
	 * @return array<string, mixed>
	 */
	public static function shape( PlanRules $rules ): array {
		return array(
			'plan_id'            => $rules->plan_id,
			'kind'               => $rules->kind->value,
			'cycle_length'       => $rules->cycle_length->value,
			'meals_per_delivery' => $rules->meals_per_delivery,
			'delivery_days'      => $rules->delivery_days,
			'cutoff_mode'        => $rules->cutoff_mode->value,
			'cutoff_days'        => $rules->cutoff_days,
			'cutoff_time'        => $rules->cutoff_time,
			'default_rule'       => $rules->default_rule->value,
			'skip_policy'        => $rules->skip_policy->value,
			'delivery_value'     => $rules->delivery_value,
			'extras'             => $rules->extras,
			'active'             => $rules->active,
			'version'            => $rules->version,
		);
	}

	/**
	 * An integer from a number or numeric string, else null.
	 *
	 * @param mixed $value Value.
	 */
	private static function int( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^\d{1,6}$/', trim( $value ) ) ? (int) trim( $value ) : null;
	}

	/**
	 * A boolean from a form or JSON value.
	 *
	 * @param mixed $value Value.
	 */
	private static function bool( mixed $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
	}
}
