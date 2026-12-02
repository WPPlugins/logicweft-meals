<?php
/**
 * Demo part: customers who subscribed, paid, picked, skipped and are being delivered to.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Demo;

use DateInterval;
use DateTimeImmutable;
use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Deliveries\StatusChange;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\Picks;
use LogicWeft\Meals\Selections\Reconcile;
use LogicWeft\Meals\Selections\WeekLock;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Setup\Setup;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Ports\PlanProduct;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use LogicWeft\Meals\Subscriptions\SubscriptionService;
use LogicWeft\Meals\Woo\Emails;
use LogicWeft\Meals\Woo\PlanLine;
use RuntimeException;
use Throwable;
use WC_Order;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\AuditContext;
use LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoPart;
use LogicWeft\Meals\Vendor\WcOpsCore\Demo\DemoRecorder;
use WP_User;

/**
 * Eight demo customers subscribe to the demo plan through the same path as checkout: a first-cycle order with the plan
 * line and the Meals delivery rate, the subscription created from it (Subscriptions\SubscriptionService), and the
 * payment through WooCommerce (one in cash on delivery, one left unpaid). Their week is the menu week holding today's
 * date (or the next one when its deliveries are over): the shop clock (Selections\Clock) is set to before that week's
 * first cut-off while they subscribe, pick (Selections\Picks, through the capacity guard) and skip, then to now for the
 * cut-off job (Selections\WeekLock: defaults, frozen production). Deliveries before today are delivered, today's are
 * at every stage (Deliveries\StatusChange, with the cash). Nothing is emailed.
 */
final class SubscribersPart implements DemoPart {

	public const CUSTOMERS = 8;

	private const CASH = 0;

	private const UNPAID = 7;

	/**
	 * The clock as it was before seeding (frozen in tests, real otherwise), put back after each step.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $was = null;

	/**
	 * Part id.
	 */
	public function id(): string {
		return 'subscribers';
	}

	/**
	 * Kinds of ids it records.
	 *
	 * @return string[]
	 */
	public function kinds(): array {
		return array( 'users', 'orders', 'subscriptions' );
	}

	/**
	 * Seeds the subscribers with every email held back.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @throws RuntimeException When the demo plan is missing.
	 */
	public function seed( AuditContext $context, DemoRecorder $recorder ): void {
		$mute   = static fn(): bool => false;
		$emails = self::woocommerce_emails();
		foreach ( $emails as $id ) {
			add_filter( 'woocommerce_email_enabled_' . $id, $mute, 999 );
		}
		add_filter( 'pre_wp_mail', $mute, 999 );
		Emails::mute( true );
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		$this->was = Clock::frozen();
		try {
			$this->subscribe_all( $context, $recorder );
		} finally {
			Clock::freeze( $this->was );
			Emails::mute( false );
			remove_filter( 'pre_wp_mail', $mute, 999 );
			foreach ( $emails as $id ) {
				remove_filter( 'woocommerce_email_enabled_' . $id, $mute, 999 );
			}
		}
	}

	/**
	 * Subscribes, pays, picks, skips, locks and delivers.
	 *
	 * @param AuditContext $context  Context.
	 * @param DemoRecorder $recorder Recorder.
	 * @throws RuntimeException When the demo plan is missing.
	 */
	private function subscribe_all( AuditContext $context, DemoRecorder $recorder ): void {
		$plan_ids = Setup::demo_ids( 'plans' );
		Engine::refresh();
		$plan = array() === $plan_ids ? null : Engine::catalog()->plan( $plan_ids[0] );
		if ( null === $plan ) {
			throw new RuntimeException( 'The demo plan is missing.' );
		}
		$calendar = Calendar::site();
		$today    = $calendar->today();
		$week     = $this->week( $plan, $today );
		$dates    = $this->dates( $plan, $week );
		if ( array() === $dates ) {
			throw new RuntimeException( 'The demo plan has no delivery days.' );
		}
		$first  = $dates[0];
		$cutoff = $calendar->cutoff( $plan->rules, $first, array() );
		Clock::freeze( $cutoff->sub( new DateInterval( 'P1D' ) ) );

		$zone = Engine::catalog()->zone_for( self::country(), self::postcode() );
		$slot = Engine::catalog()->slots()[0] ?? null;
		$keys = array_keys( Settings::preferences() );
		$subs = array();
		for ( $i = 0; $i < self::CUSTOMERS; $i++ ) {
			$user  = $this->customer( $recorder, $i );
			$pref  = 2 === $i && array() !== $keys ? array( $keys[0] ) : array();
			$line  = new PlanLine( $plan->id(), $first, null === $slot ? null : $slot->id, null === $zone ? null : $zone->id, $pref, self::country(), self::postcode() );
			$order = $this->order( $recorder, $plan, $line, $user, $i, null === $zone ? '0' : $zone->fee );
			$sub   = ( new SubscriptionService() )->create_from_order( $order );
			if ( null === $sub ) {
				continue;
			}
			$recorder->record( 'subscriptions', $sub->id );
			if ( self::UNPAID !== $i ) {
				$fresh = wc_get_order( $order->get_id() );
				if ( $fresh instanceof WC_Order ) {
					$fresh->payment_complete();
				}
			}
			$subs[ $i ] = $sub->id;
		}

		$repo = new SubscriptionRepository();
		if ( PlanKind::FIXED !== $plan->rules->kind ) {
			foreach ( array( 1, 2, 3, 4 ) as $i ) {
				$sub = isset( $subs[ $i ] ) ? $repo->find( $subs[ $i ] ) : null;
				if ( null !== $sub ) {
					$this->pick( $plan, $sub->id, $sub->version, $week, $dates, $i, $sub->customer_id );
				}
			}
		}
		$skipper = isset( $subs[5] ) ? $repo->find( $subs[5] ) : null;
		if ( null !== $skipper && count( $dates ) > 1 ) {
			try {
				( new SubscriptionService() )->skip( $skipper->id, $dates[ count( $dates ) - 1 ], $skipper->version, $skipper->customer_id );
			} catch ( Throwable ) {
				unset( $skipper ); // A skip the rules refuse leaves that delivery as it is.
			}
		}

		// The cut-off job at each cut-off that has passed, as it would have run then: defaults, frozen production.
		$now = $this->was ?? new DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
		foreach ( $dates as $date ) {
			$at = $calendar->cutoff( $plan->rules, $date, array() );
			if ( $at < $now ) {
				Clock::freeze( $at->add( new DateInterval( 'PT1M' ) ) );
				( new WeekLock() )->run();
			}
		}
		Clock::freeze( $this->was );
		$this->deliver( $context, $subs, $today );
		( new Reconcile() )->run( $week, $week->add_days( 6 ) );
	}

	/**
	 * The menu week the demo runs in: this week, or the next one when this week's deliveries are over.
	 *
	 * @param PlanProduct $plan  Plan.
	 * @param LocalDate   $today Today.
	 */
	private function week( PlanProduct $plan, LocalDate $today ): LocalDate {
		$calendar = Calendar::site();
		$week     = $calendar->engine()->week_start( $today );
		foreach ( $this->dates( $plan, $week ) as $date ) {
			if ( $date->compare( $today ) >= 0 ) {
				return $week;
			}
		}
		return $week->add_days( 7 );
	}

	/**
	 * The plan's open delivery dates in a menu week.
	 *
	 * @param PlanProduct $plan Plan.
	 * @param LocalDate   $week Week start.
	 * @return LocalDate[]
	 */
	private function dates( PlanProduct $plan, LocalDate $week ): array {
		$calendar = Calendar::site();
		$period   = new \LogicWeft\Meals\Domain\CyclePeriod( $week, $week->add_days( 6 ) );
		return $calendar->delivery_dates( $plan->rules, $period, $calendar->closed( $week, $week->add_days( 6 ) ) );
	}

	/**
	 * A demo customer account (flagged, so removing the demo deletes it).
	 *
	 * @param DemoRecorder $recorder Recorder.
	 * @param int          $index    Customer.
	 * @throws RuntimeException When the account cannot be created.
	 */
	private function customer( DemoRecorder $recorder, int $index ): int {
		$person = DemoData::customers()[ $index ];
		$email  = DemoData::email( $index );
		$found  = get_user_by( 'email', $email );
		if ( $found instanceof WP_User ) {
			return (int) $found->ID; // Left from an earlier demo that was not removed: reused, not flagged again.
		}
		$id = wp_insert_user(
			array(
				'user_login'   => sanitize_user( strtolower( $person[0] . '.' . $person[1] ) . '.meals-demo', true ),
				'user_pass'    => wp_generate_password( 24 ),
				'user_email'   => $email,
				'first_name'   => $person[0],
				'last_name'    => $person[1],
				'display_name' => $person[0] . ' ' . $person[1],
				'role'         => 'customer',
			)
		);
		if ( ! is_int( $id ) ) {
			throw new RuntimeException( 'A demo customer could not be created.' );
		}
		$recorder->flag( 'users', 'user', $id );
		return $id;
	}

	/**
	 * A first-cycle order as the checkout makes it: the plan line with its data and the Meals delivery rate.
	 *
	 * @param DemoRecorder $recorder Recorder.
	 * @param PlanProduct  $plan     Plan.
	 * @param PlanLine     $line     Plan line.
	 * @param int          $user     Customer.
	 * @param int          $index    Customer index.
	 * @param string       $fee      Fee per delivery.
	 */
	private function order( DemoRecorder $recorder, PlanProduct $plan, PlanLine $line, int $user, int $index, string $fee ): WC_Order {
		$first   = ( new Billing() )->first_cycle( $plan, $line->start_on );
		$person  = DemoData::customers()[ $index ];
		$streets = DemoData::streets();
		$order   = new WC_Order();
		$order->set_created_via( 'lwmeals-demo' );
		$order->set_customer_id( $user );
		$order->set_currency( get_woocommerce_currency() );
		$item = new WC_Order_Item_Product();
		$item->set_product( wc_get_product( $plan->id() ) );
		$item->set_quantity( 1 );
		$item->set_subtotal( $first['price'] );
		$item->set_total( $first['price'] );
		$item->add_meta_data( PlanLine::ITEM_META, (string) wp_json_encode( $line->to_array() ), true );
		$order->add_item( $item );
		$ship = new WC_Order_Item_Shipping();
		$ship->set_method_id( 'lwmeals_delivery' );
		$ship->set_method_title( __( 'Meal delivery', 'logicweft-meals' ) );
		$ship->set_total( Billing::pricing()->delivery_fee( $fee, $first['deliveries'] ) );
		$order->add_item( $ship );
		$address = array(
			'first_name' => $person[0],
			'last_name'  => $person[1],
			'address_1'  => ( 3 + 7 * $index ) . ' ' . $streets[ $index % count( $streets ) ],
			'city'       => (string) WC()->countries->get_base_city(),
			'postcode'   => self::postcode(),
			'country'    => self::country(),
			'state'      => (string) WC()->countries->get_base_state(),
			'phone'      => DemoData::phone( $index ),
		);
		$order->set_address( $address + array( 'email' => DemoData::email( $index ) ), 'billing' );
		$order->set_address( $address, 'shipping' );
		$cash = self::CASH === $index;
		$order->set_payment_method( $cash ? 'cod' : '' );
		$order->set_payment_method_title( $cash ? __( 'Cash on delivery', 'logicweft-meals' ) : __( 'Paid online (demo)', 'logicweft-meals' ) );
		$order->calculate_totals( false );
		$order->set_status( 'pending' );
		$recorder->flag_object( 'orders', $order );
		$fresh = wc_get_order( $order->get_id() );
		return $fresh instanceof WC_Order ? $fresh : $order;
	}

	/**
	 * Picks for every day of the week, through the capacity guard.
	 *
	 * @param PlanProduct $plan    Plan.
	 * @param int         $id      Subscription.
	 * @param int         $version Version.
	 * @param LocalDate   $week    Week start.
	 * @param LocalDate[] $dates   Delivery dates.
	 * @param int         $index   Customer index (varies the meals).
	 * @param int         $user    Customer.
	 */
	private function pick( PlanProduct $plan, int $id, int $version, LocalDate $week, array $dates, int $index, int $user ): void {
		$menu  = Engine::catalog()->menu( $plan->id(), $week );
		$sub   = ( new SubscriptionRepository() )->find( $id );
		$prefs = null === $sub ? array() : $sub->preferences;
		$items = null === $menu ? array() : array_values( array_filter( Engine::catalog()->menu_items( $menu ), static fn( $i ): bool => ! $i->extra && $i->suits( $prefs ) ) );
		if ( array() === $items ) {
			return;
		}
		$days = array();
		foreach ( $dates as $n => $date ) {
			$picks = array();
			for ( $m = 0; $m < $plan->rules->meals_per_delivery; $m++ ) {
				$meal           = $items[ ( $index + $n + $m * 3 ) % count( $items ) ]->meal_id;
				$picks[ $meal ] = ( $picks[ $meal ] ?? 0 ) + 1;
			}
			$days[] = array(
				'date'   => $date,
				'picks'  => $picks,
				'extras' => array(),
			);
		}
		try {
			( new Picks() )->save_week( $id, $week, $version, $days, false, $user );
		} catch ( Throwable ) {
			return; // A day the kitchen is full for keeps the chef's choice at the cut-off.
		}
	}

	/**
	 * Moves the deliveries on: before today delivered, today's at every stage.
	 *
	 * @param AuditContext    $context Context.
	 * @param array<int, int> $subs    Customer index => subscription id.
	 * @param LocalDate       $today   Today.
	 */
	private function deliver( AuditContext $context, array $subs, LocalDate $today ): void {
		$repo  = new DeliveryRepository();
		$stage = 0;
		$path  = array(
			array( DeliveryState::PACKED, DeliveryState::OUT, DeliveryState::DELIVERED ),
			array( DeliveryState::PACKED, DeliveryState::OUT ),
			array( DeliveryState::PACKED ),
			array(),
		);
		foreach ( $subs as $sub_id ) {
			foreach ( $repo->between( $sub_id, $today->add_days( -40 ), $today ) as $delivery ) {
				if ( DeliveryState::SCHEDULED !== $delivery->state ) {
					continue;
				}
				$order = $delivery->delivery_date->compare( $today );
				if ( $order > 0 ) {
					continue;
				}
				$steps = $path[0];
				if ( 0 === $order ) {
					$steps = $path[ $stage % count( $path ) ];
					++$stage;
				}
				if ( $order < 0 ) {
					Clock::freeze( new DateTimeImmutable( $delivery->delivery_date->value . ' 13:00:00', wp_timezone() ) );
				}
				try {
					$this->advance( $context, $delivery, $steps );
				} finally {
					Clock::freeze( $this->was );
				}
			}
		}
	}

	/**
	 * Runs a delivery through its steps as the user loading the demo.
	 *
	 * @param AuditContext $context Context.
	 * @param Delivery     $delivery Delivery.
	 * @param string[]     $steps    States in order.
	 */
	private function advance( AuditContext $context, Delivery $delivery, array $steps ): void {
		$base = array(
			'caps'    => null,
			'user_id' => $context->user_id,
		);
		foreach ( $steps as $to ) {
			if ( DeliveryState::DELIVERED === $to ) {
				StatusChange::delivered( $delivery->id, null, null === $delivery->cash_due ? null : $delivery->cash_due, $base );
			} else {
				StatusChange::apply( $delivery->id, $to, null, $base );
			}
		}
	}

	/**
	 * The store's country.
	 */
	private static function country(): string {
		$country = function_exists( 'WC' ) ? (string) WC()->countries->get_base_country() : '';
		return '' === $country ? 'GB' : $country;
	}

	/**
	 * The store's postcode (the demo zone covers it).
	 */
	private static function postcode(): string {
		$postcode = function_exists( 'WC' ) ? trim( (string) WC()->countries->get_base_postcode() ) : '';
		return '' === $postcode ? 'DEMO1' : $postcode;
	}

	/**
	 * WooCommerce's email ids, to hold them back while seeding.
	 *
	 * @return string[]
	 */
	private static function woocommerce_emails(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		$ids = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( $email instanceof \WC_Email ) {
				$ids[] = (string) $email->id;
			}
		}
		return $ids;
	}

	/**
	 * Removes the demo's subscriptions, orders and customers, then recounts the kitchen and slot counters.
	 *
	 * @param AuditContext         $context Context.
	 * @param array<string, int[]> $ids     Recorded ids.
	 */
	public function remove( AuditContext $context, array $ids ): void {
		$dates = array();
		foreach ( $ids['subscriptions'] ?? array() as $id ) {
			foreach ( ( new DeliveryRepository() )->between( (int) $id, new LocalDate( '2000-01-01' ), new LocalDate( '2099-12-31' ) ) as $delivery ) {
				$dates[] = $delivery->delivery_date->value;
			}
			DemoRows::delete_subscription( (int) $id );
		}
		$flag = Setup::demo()->flag();
		foreach ( $ids['orders'] ?? array() as $id ) {
			$order = wc_get_order( (int) $id );
			if ( $order instanceof WC_Order && $flag->is_object( $order ) ) {
				$order->delete( true );
			}
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $ids['users'] ?? array() as $id ) {
			if ( $flag->is( 'user', (int) $id ) ) {
				wp_delete_user( (int) $id );
			}
		}
		if ( array() !== $dates ) {
			sort( $dates );
			( new Reconcile() )->run( new LocalDate( $dates[0] ), new LocalDate( $dates[ count( $dates ) - 1 ] ) );
		}
		unset( $context );
	}

	/**
	 * What is left of the part.
	 *
	 * @param array<string, int[]> $ids Recorded ids.
	 */
	public function remaining( array $ids ): int {
		$flag = Setup::demo()->flag();
		$left = DemoRows::count_subscriptions( $ids['subscriptions'] ?? array() );
		foreach ( $ids['orders'] ?? array() as $id ) {
			$order = wc_get_order( (int) $id );
			$left += $order instanceof WC_Order && $flag->is_object( $order ) ? 1 : 0;
		}
		foreach ( $ids['users'] ?? array() as $id ) {
			$left += get_userdata( (int) $id ) instanceof WP_User && $flag->is( 'user', (int) $id ) ? 1 : 0;
		}
		return $left;
	}
}
