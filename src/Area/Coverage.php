<?php
/**
 * Whether a destination gets delivery.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Area;

use LogicWeft\Meals\Domain\Zone;

/**
 * The zone of a destination and whether it is covered, through `lwmeals_delivery_covers`. `covered` is null when
 * the postcode is empty (not known yet). Used by the coverage check, the cart and address changes (Phase 3).
 */
final class Coverage {

	/**
	 * Matches a destination.
	 *
	 * @param array{country?: string, state?: string, postcode?: string, city?: string} $destination Destination.
	 * @return array{covered: ?bool, zone: ?Zone}
	 */
	public static function check( array $destination ): array {
		$postcode = trim( (string) ( $destination['postcode'] ?? '' ) );
		$zone     = '' === $postcode ? null : ZoneMatcher::match( $postcode, ( new ZoneRepository() )->active() );
		$covered  = '' === $postcode ? null : null !== $zone;
		/**
		 * Whether a destination gets delivery.
		 *
		 * @since 0.1.0
		 * @param bool|null   $covered     Covered; null when not known yet.
		 * @param array       $destination country, state, postcode, city.
		 * @param Zone|null   $zone        The matched zone.
		 */
		$filtered = apply_filters( 'lwmeals_delivery_covers', $covered, $destination, $zone ); // Hooks::DELIVERY_COVERS.
		return array(
			'covered' => null === $filtered ? null : (bool) $filtered,
			'zone'    => $zone,
		);
	}
}
