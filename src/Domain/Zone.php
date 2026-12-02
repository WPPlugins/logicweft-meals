<?php
/**
 * A delivery zone.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_zones`, every field edited on the Delivery zones screen: postcode patterns in WooCommerce's
 * shipping-zone syntax (`SW1*`, `560001...560099`, exact codes), a fee per delivery and a minimum per cycle, both
 * decimal strings. Matching a postcode is Area's job (Phase 2).
 */
final class Zone {

	/**
	 * Creates the zone.
	 *
	 * @param int      $id        Row id (0 before it is saved).
	 * @param string   $name      Name.
	 * @param string[] $postcodes Patterns, one per entry.
	 * @param string   $fee       Fee per delivery.
	 * @param string   $min_order Minimum cycle order.
	 * @param bool     $active    Used for matching.
	 * @param int      $sort      Order; the first matching active zone wins.
	 * @param int      $version   Row version.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly array $postcodes,
		public readonly string $fee = '0',
		public readonly string $min_order = '0',
		public readonly bool $active = true,
		public readonly int $sort = 0,
		public readonly int $version = 1,
	) {
		if ( '' === trim( $name ) ) {
			throw new InvalidArgumentException( 'A zone needs a name.' );
		}
		if ( Values::decimal( $fee ) !== $fee || Values::decimal( $min_order ) !== $min_order ) {
			throw new InvalidArgumentException( 'Zone amounts must be normalised decimal strings.' );
		}
	}

	/**
	 * Builds the zone from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$lines = preg_split( '/\R/', (string) ( $row['postcodes'] ?? '' ) );
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['name'] ?? '' ),
			array_values( array_filter( array_map( 'trim', false === $lines ? array() : $lines ), static fn( string $l ): bool => '' !== $l ) ),
			Values::decimal( (string) ( $row['fee'] ?? '0' ) ),
			Values::decimal( (string) ( $row['min_order'] ?? '0' ) ),
			(bool) ( $row['active'] ?? true ),
			(int) ( $row['sort'] ?? 0 ),
			(int) ( $row['version'] ?? 1 ),
		);
	}
}
