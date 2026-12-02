<?php
/**
 * Setup step: where and when you deliver.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup\Steps;

use InvalidArgumentException;
use LogicWeft\Meals\Area\ZoneMatcher;
use LogicWeft\Meals\Area\ZoneRepository;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Rest\AdminSlotsController;
use LogicWeft\Meals\Rest\AdminZonesController;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Setup\Presets;
use LogicWeft\Meals\Slots\SlotRepository;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupRefusal;
use LogicWeft\Meals\Vendor\WcOpsCore\Setup\SetupStep;

/**
 * A first delivery zone (postcodes in WooCommerce's shipping-zone syntax and a fee per delivery, D-015) and a first
 * delivery slot (from the business type's preset), saved through the same repositories and audit trail as the
 * Delivery zones and Delivery slots screens. Zones and slots that exist are listed and left alone. May be skipped.
 */
final class DeliveryStep implements SetupStep {

	/**
	 * Step id.
	 */
	public function id(): string {
		return 'delivery';
	}

	/**
	 * Capability on top of the setup one.
	 */
	public function capability(): string {
		return Roles::CAP_MANAGE_MENUS;
	}

	/**
	 * Setup can finish without it (the checks say what is missing).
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
			'zone_name'     => array(
				'type' => 'text',
				'max'  => 100,
			),
			'postcodes'     => array(
				'type' => 'textarea',
				'max'  => 4000,
			),
			'fee'           => 'decimal',
			'slot'          => 'bool',
			'slot_label'    => array(
				'type' => 'text',
				'max'  => 100,
			),
			'slot_starts'   => array(
				'type' => 'text',
				'max'  => 5,
			),
			'slot_ends'     => array(
				'type' => 'text',
				'max'  => 5,
			),
			'slot_weekdays' => array(
				'type'  => 'list',
				'max'   => 7,
				'items' => array(
					'type' => 'int',
					'min'  => 1,
					'max'  => 7,
				),
			),
			'slot_capacity' => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 10000,
			),
		);
	}

	/**
	 * Current values: what exists and the preset's slot.
	 *
	 * @param int $scope Scope.
	 * @return array<string, mixed>
	 */
	public function values( int $scope ): array {
		$slot = Presets::for_type( (string) Settings::get( Settings::BUSINESS_TYPE ) )['slot'];
		return array(
			'zones'         => array_map( static fn( Zone $z ): string => $z->name, ( new ZoneRepository() )->all() ),
			'slots'         => array_map( static fn( DeliverySlot $s ): string => $s->label, ( new SlotRepository() )->all() ),
			'slot_label'    => $slot['label'],
			'slot_starts'   => $slot['starts'],
			'slot_ends'     => $slot['ends'],
			'slot_weekdays' => $slot['weekdays'],
			'slot_capacity' => (int) Settings::get( Settings::DEFAULT_SLOT_CAPACITY ),
		);
	}

	/**
	 * Saves the zone (when it has postcodes) and the slot (when asked).
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, mixed> $data    Sanitized data.
	 * @throws SetupRefusal When a field is not valid.
	 */
	public function save( AuditContext $context, array $data ): void {
		$lines = preg_split( '/[\r\n,]+/', (string) ( $data['postcodes'] ?? '' ) );
		$found = ZoneMatcher::patterns( is_array( $lines ) ? $lines : array() );
		$zone  = null;
		$slot  = null;
		if ( array() !== $found['invalid'] ) {
			$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'postcodes' => 'invalid' ) ) );
			throw $refusal;
		}
		if ( array() !== $found['patterns'] ) {
			$name = trim( (string) ( $data['zone_name'] ?? '' ) );
			try {
				$zone = new Zone( 0, '' === $name ? __( 'Delivery area', 'logicweft-meals' ) : $name, $found['patterns'], Values::decimal( (string) ( $data['fee'] ?? '0' ) ) );
			} catch ( InvalidArgumentException ) {
				$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'fee' => 'invalid' ) ) );
				throw $refusal;
			}
		}
		if ( true === ( $data['slot'] ?? false ) ) {
			try {
				$slot = new DeliverySlot(
					0,
					trim( (string) ( $data['slot_label'] ?? '' ) ),
					(string) ( $data['slot_starts'] ?? '' ),
					(string) ( $data['slot_ends'] ?? '' ),
					Values::weekdays( (array) ( $data['slot_weekdays'] ?? array() ) ),
					(int) ( $data['slot_capacity'] ?? 0 )
				);
			} catch ( InvalidArgumentException ) {
				$refusal = new SetupRefusal( SetupRefusal::INVALID, array( 'errors' => array( 'slot' => 'invalid' ) ) );
				throw $refusal;
			}
		}
		$audit = new StoreAuditTrail();
		if ( null !== $zone ) {
			$saved = ( new ZoneRepository() )->create( $zone );
			$audit->record( 'zone.created', 'zone', $saved->id, null, AdminZonesController::shape( $saved ) );
		}
		if ( null !== $slot ) {
			$saved = ( new SlotRepository() )->create( $slot );
			$audit->record( 'slot.created', 'slot', $saved->id, null, AdminSlotsController::shape( $saved ) );
		}
		Engine::refresh();
	}
}
