<?php
/**
 * Setup step: the kind of business.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup\Steps;

use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Setup\Presets;
use LogicWeft\Meals\Setup\Setup;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * The business type (`business_type`), the first day of the menu week (`week_starts_on`, chosen before any menu is
 * planned, D-106) and the kitchen's meals per day. With "Use the starting values" ticked, the type's preset (Presets)
 * fills the settings for new plans and the food preference list, and the next steps offer its plan and slot. The time
 * zone and currency are WordPress's and WooCommerce's own; this step shows them with a link.
 */
final class BusinessStep implements SetupStep {

	/**
	 * Remembered in the setup progress: the type whose preset was applied last.
	 */
	public const PRESET = 'preset';

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'business';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_SETTINGS;
	}

	/**
	 * Setup needs a business type.
	 */
	public function required(): bool {
		return true;
	}

	/**
	 * Fields.
	 *
	 * @return array<string, string|array<string, mixed>>
	 */
	public function args(): array {
		return array(
			'business_type'    => array(
				'type'     => 'key',
				'enum'     => Settings::BUSINESS_TYPES,
				'required' => true,
			),
			'week_starts_on'   => array(
				'type' => 'int',
				'min'  => 1,
				'max'  => 7,
			),
			'kitchen_capacity' => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 100000,
			),
			'preset'           => 'bool',
		);
	}

	/**
	 * Current values.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		return array(
			'business_type'    => (string) Settings::get( Settings::BUSINESS_TYPE ),
			'week_starts_on'   => (int) Settings::get( Settings::WEEK_STARTS_ON ),
			'kitchen_capacity' => (int) Settings::get( Settings::KITCHEN_CAPACITY ),
			'timezone'         => wp_timezone_string(),
			'currency'         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'applied'          => (string) Setup::progress()->value( self::PRESET ),
		);
	}

	/**
	 * Saves the type, the week start, the capacity and, when asked, the preset.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 */
	public function save( AuditContext $context, array $data ): void {
		$type   = (string) $data['business_type'];
		$values = array( Settings::BUSINESS_TYPE => $type );
		if ( isset( $data['week_starts_on'] ) ) {
			$values[ Settings::WEEK_STARTS_ON ] = (int) $data['week_starts_on'];
		}
		if ( isset( $data['kitchen_capacity'] ) ) {
			$values[ Settings::KITCHEN_CAPACITY ] = (int) $data['kitchen_capacity'];
		}
		if ( true === ( $data['preset'] ?? false ) ) {
			$values += Presets::for_type( $type )['settings'];
			Setup::progress()->remember( self::PRESET, $type );
		}
		Settings::update( $values );
		Settings::flush();
	}
}
