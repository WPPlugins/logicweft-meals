<?php
/**
 * The meal plan delivery method.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Billing\CycleOrders;
use WC_Shipping_Method;

/**
 * Meal plan delivery as a WooCommerce shipping method (D-011). It is not added to shipping zones and has no settings:
 * the fee per delivery is the delivery zone's, on the Delivery zones screen. WooCommerce counts it as an enabled
 * method, so a cart with a plan needs shipping (an address and a rate) even in a store with no shipping method of
 * its own; Shipping gives its rate only to packages that hold a plan, and keeps "needs shipping" for other carts as
 * WooCommerce decides it without this method.
 */
final class DeliveryMethod extends WC_Shipping_Method {

	/**
	 * Creates the method.
	 *
	 * @param int $instance_id Instance (always 0: not in zones).
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = CycleOrders::SHIPPING;
		$this->method_title       = __( 'Meal plan delivery', 'logicweft-meals' );
		$this->method_description = __( 'Charged on meal plan orders by LogicWeft Meals: the delivery zone\'s fee for each delivery of the cycle. Set the fees on the Meals → Delivery zones screen.', 'logicweft-meals' );
		$this->title              = $this->method_title;
		$this->enabled            = 'yes';
		$this->supports           = array();
	}

	/**
	 * The rate comes from Shipping::rates() (woocommerce_package_rates), which knows the plan and zone.
	 *
	 * @param array<string, mixed> $package Package.
	 */
	public function calculate_shipping( $package = array() ): void {
		unset( $package );
	}

	/**
	 * Settings are on the Delivery zones screen.
	 */
	public function init_form_fields(): void {
		$this->form_fields = array();
	}
}
