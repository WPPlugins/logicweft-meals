<?php
/**
 * Setup step: the first meal plan.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup\Steps;

use InvalidArgumentException;
use LogicWeft\Meals\Catalog\PlanProduct;
use LogicWeft\Meals\Catalog\PlanRulesService;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Setup\Checks;
use LogicWeft\Meals\Setup\Presets;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * Creates a first meal plan: a WooCommerce product of the meal plan type with its rules saved through
 * Catalog\PlanRulesService (versioned, audited, D-101), starting from the business type's preset. Plans that exist
 * are listed and left alone. May be skipped; plans are added and edited later under Meals → Plans and in the product
 * editor.
 */
final class PlanStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'plan';
	}

	/**
	 * Capability on top of the setup one (a plan is a product).
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_MENUS;
	}

	/**
	 * Setup can finish without it.
	 */
	public function required(): bool {
		return false;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'create'             => 'bool',
			'name'               => array(
				'type' => 'text',
				'max'  => 120,
			),
			'price'              => 'decimal',
			'meals_per_delivery' => array(
				'type' => 'int',
				'min'  => 1,
				'max'  => 20,
			),
			'delivery_days'      => array(
				'type'  => 'list',
				'max'   => 7,
				'items' => array(
					'type' => 'int',
					'min'  => 1,
					'max'  => 7,
				),
			),
		);
	}

	/**
	 * Current values: the plans that exist and the preset's starting values.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$type   = (string) Settings::get( Settings::BUSINESS_TYPE );
		$preset = Presets::for_type( $type );
		return array(
			'plans'              => Checks::plan_names(),
			'name'               => Presets::plan_name( $type ),
			'price'              => $preset['price'],
			'kind'               => $preset['plan']['kind'],
			'cycle_length'       => $preset['plan']['cycle_length'],
			'meals_per_delivery' => $preset['plan']['meals_per_delivery'],
			'delivery_days'      => $preset['plan']['delivery_days'],
		);
	}

	/**
	 * Creates the plan when asked.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When the name, price or days are missing.
	 */
	public function save( AuditContext $context, array $data ): void {
		if ( true !== ( $data['create'] ?? false ) ) {
			return;
		}
		$name = trim( (string) ( $data['name'] ?? '' ) );
		if ( '' === $name ) {
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'name' => 'required' ) ) );
			throw $refusal;
		}
		try {
			$price = Values::decimal( (string) ( $data['price'] ?? '' ) );
		} catch ( InvalidArgumentException ) {
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'price' => 'invalid' ) ) );
			throw $refusal;
		}
		$days = Values::weekdays( (array) ( $data['delivery_days'] ?? array() ) );
		if ( array() === $days ) {
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'delivery_days' => 'required' ) ) );
			throw $refusal;
		}
		self::create(
			$name,
			$price,
			array(
				'meals_per_delivery' => (int) ( $data['meals_per_delivery'] ?? 1 ),
				'delivery_days'      => $days,
			)
		);
	}

	/**
	 * Creates a published plan product with the business type's rules (and the given overrides); returns its id.
	 *
	 * @param string               $name      Name.
	 * @param string               $price     Price of one full cycle.
	 * @param array<string, mixed> $overrides Rule values over the preset's.
	 * @param string               $status    Product status.
	 * @throws SetupRefusal When the rules are not valid.
	 */
	public static function create( string $name, string $price, array $overrides = array(), string $status = 'publish' ): int {
		$preset  = Presets::for_type( (string) Settings::get( Settings::BUSINESS_TYPE ) );
		$product = new PlanProduct();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->set_status( $status );
		$product->set_catalog_visibility( 'visible' );
		$id    = (int) $product->save();
		$saved = ( new PlanRulesService() )->save( $id, $overrides + $preset['plan'], 0 );
		if ( is_array( $saved ) || ! $saved instanceof \LogicWeft\Meals\Domain\PlanRules ) {
			$product->delete( true );
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => is_array( $saved ) ? $saved : array( 'rules' => 'invalid' ) ) );
			throw $refusal;
		}
		Engine::refresh();
		return $id;
	}
}
