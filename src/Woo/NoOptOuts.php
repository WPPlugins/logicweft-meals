<?php
/**
 * Opt-outs for order emails.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\OptOuts;

/**
 * The plugin sends only WooCommerce emails about the customer's own meal plan, which a customer does not opt out
 * of, so nothing is stored and nothing blocks a message.
 */
final class NoOptOuts implements OptOuts {

	/**
	 * Nothing blocks an order email.
	 *
	 * @param string $channel      Channel id.
	 * @param string $address_hash Salted hash.
	 * @param string $category     Message category.
	 */
	public function blocks( string $channel, string $address_hash, string $category ): bool {
		unset( $channel, $address_hash, $category );
		return false;
	}

	/**
	 * Nothing is stored.
	 *
	 * @param string $channel      Channel id.
	 * @param string $address_hash Salted hash.
	 * @param string $category     Category.
	 * @param string $source       Source.
	 * @param int    $now          Unix time.
	 */
	public function add( string $channel, string $address_hash, string $category, string $source, int $now ): void {
		unset( $channel, $address_hash, $category, $source, $now );
	}

	/**
	 * Nothing is stored.
	 *
	 * @param string $channel      Channel id.
	 * @param string $address_hash Salted hash.
	 * @param string $category     Category.
	 */
	public function remove( string $channel, string $address_hash, string $category ): void {
		unset( $channel, $address_hash, $category );
	}

	/**
	 * Nothing is stored, so nothing is erased.
	 *
	 * @param string $address_hash Salted hash.
	 */
	public function erase( string $address_hash ): int {
		unset( $address_hash );
		return 0;
	}
}
