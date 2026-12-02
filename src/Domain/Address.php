<?php
/**
 * A delivery address.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Where a subscription's meals go, copied from the order's shipping address (and its phone) and stored as JSON on
 * the subscription and, as a snapshot, on each delivery. Values are stored as given; sanitize before building one.
 */
final class Address {

	public const FIELDS = array( 'first_name', 'last_name', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

	/**
	 * Creates the address.
	 *
	 * @param string $first_name First name.
	 * @param string $last_name  Last name.
	 * @param string $phone      Phone.
	 * @param string $address_1  Address line 1.
	 * @param string $address_2  Address line 2.
	 * @param string $city       City.
	 * @param string $state      State or county code.
	 * @param string $postcode   Postcode.
	 * @param string $country    ISO country code.
	 */
	public function __construct(
		public readonly string $first_name = '',
		public readonly string $last_name = '',
		public readonly string $phone = '',
		public readonly string $address_1 = '',
		public readonly string $address_2 = '',
		public readonly string $city = '',
		public readonly string $state = '',
		public readonly string $postcode = '',
		public readonly string $country = '',
	) {}

	/**
	 * From an array with the FIELDS keys (missing keys are empty).
	 *
	 * @param array<string, mixed> $data Data.
	 */
	public static function from_array( array $data ): self {
		$v = array();
		foreach ( self::FIELDS as $key ) {
			$v[ $key ] = is_scalar( $data[ $key ] ?? null ) ? (string) $data[ $key ] : '';
		}
		return new self( $v['first_name'], $v['last_name'], $v['phone'], $v['address_1'], $v['address_2'], $v['city'], $v['state'], $v['postcode'], $v['country'] );
	}

	/**
	 * From the stored JSON; empty for NULL or broken JSON.
	 *
	 * @param mixed $json Stored value.
	 */
	public static function from_json( $json ): self {
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		return self::from_array( is_array( $data ) ? $data : array() );
	}

	/**
	 * As an array with the FIELDS keys.
	 *
	 * @return array<string, string>
	 */
	public function to_array(): array {
		return array(
			'first_name' => $this->first_name,
			'last_name'  => $this->last_name,
			'phone'      => $this->phone,
			'address_1'  => $this->address_1,
			'address_2'  => $this->address_2,
			'city'       => $this->city,
			'state'      => $this->state,
			'postcode'   => $this->postcode,
			'country'    => $this->country,
		);
	}

	/**
	 * As JSON for storage.
	 */
	public function to_json(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure domain code with no WordPress calls; plain strings only.
		return (string) json_encode( $this->to_array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
}
