<?php
/**
 * The customer emails.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Menu;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Selections\EventLog;
use LogicWeft\Meals\Selections\SelectionRepository;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\CycleRepository;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use WC_Order;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Category;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\ChannelRegistry;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Email\EmailChannel;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\EmailText;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\MergeFields;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Message;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\MessageEvent;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\MessageSettings;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\MessagingDefinition;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Messenger;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Recipient;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Schema as MessagingSchema;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\WpdbSendLog;

/**
 * The meal plan emails (docs/spec.md "Emails"), sent through the core's Messenger and its WooCommerce email channel:
 * they are WooCommerce emails (editable under WooCommerce → Settings → Emails) and reminders wait out quiet hours.
 * Messages carry references only (Action Scheduler args); resolve() rebuilds each when it is sent and drops it when
 * it no longer applies (a payment-due email for a cycle that was paid meanwhile, a lock for a cancelled plan).
 */
final class Emails {

	public const PREFIX           = 'lwmeals';
	public const WELCOME          = 'welcome';
	public const PICK_MEALS       = 'pick_meals';
	public const WEEK_LOCKED      = 'week_locked';
	public const PAYMENT_DUE      = 'payment_due';
	public const OUT_FOR_DELIVERY = 'out_for_delivery';
	public const PAUSED           = 'paused';
	public const RESUMED          = 'resumed';
	public const CANCELLED        = 'cancelled';

	/**
	 * The messenger, once built.
	 *
	 * @var Messenger|null
	 */
	private static ?Messenger $messenger = null;

	/**
	 * Whether emails are held back (the demo seeds through the real services and sends nothing).
	 *
	 * @var bool
	 */
	private static bool $muted = false;

	/**
	 * Holds every Meals email back (true) or lets them go again (false).
	 *
	 * @param bool $muted Muted.
	 */
	public static function mute( bool $muted ): void {
		self::$muted = $muted;
	}

	/**
	 * Hooks the messenger and the menu, delivery and reminder triggers.
	 */
	public static function register(): void {
		// The events carry translated labels, so the messenger is built on init (translations load then).
		add_action( 'init', static fn() => self::messenger()->register(), 1 );
		add_action( 'lwmeals_menu_published', array( self::class, 'on_menu_published' ), 10, 1 ); // Hooks::MENU_PUBLISHED.
		add_action( 'lwmeals_out_for_delivery', array( self::class, 'on_out' ), 10, 1 ); // Hooks::OUT_FOR_DELIVERY.
	}

	/**
	 * The messenger.
	 */
	public static function messenger(): Messenger {
		if ( null === self::$messenger ) {
			self::$messenger = new Messenger( self::definition() );
		}
		return self::$messenger;
	}

	/**
	 * Queues an email (after the caller's change committed).
	 *
	 * @param string $event           Event.
	 * @param string $subject_type    `cycle`, `event` (an events row), `menu`, `reminder` (a menu) or `delivery`.
	 * @param int    $subject_id      Its id.
	 * @param int    $subscription_id The subscription it is for.
	 */
	public static function queue( string $event, string $subject_type, int $subject_id, int $subscription_id ): void {
		if ( self::$muted || $subject_id < 1 || $subscription_id < 1 ) {
			return;
		}
		$message = self::resolve( $event, $subject_type, $subject_id, 'subscription:' . $subscription_id );
		if ( null !== $message ) {
			self::messenger()->notify( $message );
		}
	}

	/**
	 * "Pick your meals" to every live subscriber of a choose-your-own plan whose menu was published.
	 *
	 * @param Menu|mixed $menu Menu.
	 */
	public static function on_menu_published( $menu ): void {
		if ( ! $menu instanceof Menu ) {
			return;
		}
		$plan = Engine::catalog()->plan( $menu->plan_id );
		if ( null === $plan || PlanKind::FIXED === $plan->rules->kind ) {
			return;
		}
		$after = 0;
		$repo  = new SubscriptionRepository();
		do {
			$batch = $repo->in_states( array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAYMENT_DUE ), 200, $after );
			foreach ( $batch as $sub ) {
				$after = $sub->id;
				if ( $sub->plan_id === $menu->plan_id ) {
					self::queue( self::PICK_MEALS, 'menu', $menu->id, $sub->id );
				}
			}
			$more = 200 === count( $batch );
		} while ( $more );
	}

	/**
	 * "Out for delivery" when the driver starts the route (setting `send_out_for_delivery`).
	 *
	 * @param mixed $delivery Delivery.
	 */
	public static function on_out( $delivery ): void {
		if ( $delivery instanceof \LogicWeft\Meals\Domain\Delivery && (bool) Settings::get( Settings::SEND_OUT_FOR_DELIVERY ) ) {
			self::queue( self::OUT_FOR_DELIVERY, 'delivery', $delivery->id, $delivery->subscription_id );
		}
	}

	/**
	 * The events.
	 *
	 * @return MessageEvent[]
	 */
	public static function events(): array {
		$email = array( EmailChannel::ID );
		return array(
			new MessageEvent( self::WELCOME, __( 'Welcome', 'logicweft-meals' ), Category::TRANSACTIONAL, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: welcome', 'logicweft-meals' ), __( 'Sent when a new subscriber\'s first cycle is paid.', 'logicweft-meals' ), __( 'Welcome to {site_title}', 'logicweft-meals' ), __( 'Your meal plan has started', 'logicweft-meals' ) ) ),
			new MessageEvent( self::PICK_MEALS, __( 'Pick your meals', 'logicweft-meals' ), Category::REMINDER, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: pick your meals', 'logicweft-meals' ), __( 'Sent when a week\'s menu is published, and before the cut-off when nothing is picked. Held during quiet hours.', 'logicweft-meals' ), __( 'Pick your meals for the week of {lwmeals_week}', 'logicweft-meals' ), __( 'This week\'s menu is out', 'logicweft-meals' ) ) ),
			new MessageEvent( self::WEEK_LOCKED, __( 'Your week is locked', 'logicweft-meals' ), Category::REMINDER, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: week locked', 'logicweft-meals' ), __( 'Sent at the cut-off with the meals and delivery days. Held during quiet hours.', 'logicweft-meals' ), __( 'Your meals for the week of {lwmeals_week}', 'logicweft-meals' ), __( 'Your week is locked', 'logicweft-meals' ) ) ),
			new MessageEvent( self::PAYMENT_DUE, __( 'Payment due', 'logicweft-meals' ), Category::TRANSACTIONAL, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: payment due', 'logicweft-meals' ), __( 'Sent when a cycle\'s order is created and unpaid, and again when it becomes overdue.', 'logicweft-meals' ), __( 'Payment due for your meal plan', 'logicweft-meals' ), __( 'Your next meal plan cycle', 'logicweft-meals' ) ) ),
			new MessageEvent( self::OUT_FOR_DELIVERY, __( 'Out for delivery', 'logicweft-meals' ), Category::REMINDER, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: out for delivery', 'logicweft-meals' ), __( 'Sent when the driver starts the route (setting "Send out for delivery"). Held during quiet hours.', 'logicweft-meals' ), __( 'Your meals are on their way', 'logicweft-meals' ), __( 'Out for delivery', 'logicweft-meals' ) ) ),
			new MessageEvent( self::PAUSED, __( 'Paused', 'logicweft-meals' ), Category::TRANSACTIONAL, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: paused', 'logicweft-meals' ), __( 'Sent when a meal plan is paused.', 'logicweft-meals' ), __( 'Your meal plan is paused', 'logicweft-meals' ), __( 'Paused', 'logicweft-meals' ) ) ),
			new MessageEvent( self::RESUMED, __( 'Resumed', 'logicweft-meals' ), Category::TRANSACTIONAL, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: resumed', 'logicweft-meals' ), __( 'Sent when a pause ends early.', 'logicweft-meals' ), __( 'Your meal plan is back on', 'logicweft-meals' ), __( 'Resumed', 'logicweft-meals' ) ) ),
			new MessageEvent( self::CANCELLED, __( 'Cancelled', 'logicweft-meals' ), Category::TRANSACTIONAL, $email, true, Recipient::CLIENT, new EmailText( __( 'Meal plan: cancelled', 'logicweft-meals' ), __( 'Sent when a meal plan is cancelled.', 'logicweft-meals' ), __( 'Your meal plan is cancelled', 'logicweft-meals' ), __( 'Cancelled', 'logicweft-meals' ) ) ),
		);
	}

	/**
	 * Default message text, with `{field}` merge fields.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function templates(): array {
		$texts = array(
			self::WELCOME          => __( 'Hi {customer_name}, thank you: your {plan_name} has started. Your first delivery is on {first_delivery}.', 'logicweft-meals' ) . "\n\n" . __( 'Pick your meals, skip a day or pause any time before the cut-off in My meal plan: {account_url}', 'logicweft-meals' ),
			self::PICK_MEALS       => __( 'Hi {customer_name}, the menu for the week of {week} is out. Choose your meals by {cutoff}; after that we choose for you.', 'logicweft-meals' ) . "\n\n" . __( 'Pick your meals: {account_url}', 'logicweft-meals' ),
			self::WEEK_LOCKED      => __( 'Hi {customer_name}, your meals for the week of {week} are set:', 'logicweft-meals' ) . "\n\n{meals}",
			self::PAYMENT_DUE      => __( 'Hi {customer_name}, the next cycle of your {plan_name} ({period}) is ready: {amount}. Please pay by {cutoff} so your deliveries go ahead.', 'logicweft-meals' ) . "\n\n" . __( 'Pay now: {pay_url}', 'logicweft-meals' ),
			self::OUT_FOR_DELIVERY => __( 'Hi {customer_name}, your meals for today are on their way.', 'logicweft-meals' ),
			self::PAUSED           => __( 'Hi {customer_name}, your {plan_name} is paused from {pause_from} to {pause_until}. You can resume early in My meal plan: {account_url}', 'logicweft-meals' ),
			self::RESUMED          => __( 'Hi {customer_name}, your {plan_name} is back on. See your upcoming deliveries in My meal plan: {account_url}', 'logicweft-meals' ),
			self::CANCELLED        => __( 'Hi {customer_name}, your {plan_name} is cancelled. Deliveries you have already paid for still come. We hope to see you again.', 'logicweft-meals' ),
		);
		return array_map( static fn( string $text ): array => array( EmailChannel::ID => $text ), $texts );
	}

	/**
	 * Merge fields.
	 *
	 * @param MergeFields $fields Fields.
	 */
	public static function fields( MergeFields $fields ): void {
		$samples = array(
			'customer_name'  => __( 'Sam', 'logicweft-meals' ),
			'plan_name'      => __( 'Lunch tiffin, veg', 'logicweft-meals' ),
			'first_delivery' => __( 'Tuesday 1 December', 'logicweft-meals' ),
			'week'           => __( '7 December', 'logicweft-meals' ),
			'cutoff'         => __( 'Saturday 5 December, 11:59 pm', 'logicweft-meals' ),
			'meals'          => __( 'Tuesday: Paneer tikka bowl × 2', 'logicweft-meals' ),
			'period'         => __( '7 to 13 December', 'logicweft-meals' ),
			'amount'         => '£75.00',
			'pay_url'        => home_url( '/' ),
			'account_url'    => home_url( '/' ),
			'pause_from'     => __( '14 December', 'logicweft-meals' ),
			'pause_until'    => __( '20 December', 'logicweft-meals' ),
		);
		foreach ( $samples as $name => $sample ) {
			$fields->register( $name, static fn( Message $message ): string => (string) ( $message->context[ $name ] ?? '' ), (string) $sample );
		}
	}

	/**
	 * Rebuilds a message when it is sent, or null when it no longer applies.
	 *
	 * @param string $event Event.
	 * @param string $type  Subject type.
	 * @param int    $id    Subject id.
	 * @param string $ref   Recipient ref (`subscription:{id}`).
	 */
	public static function resolve( string $event, string $type, int $id, string $ref ): ?Message {
		if ( 1 !== preg_match( '/^subscription:(\d+)$/', $ref, $m ) ) {
			return null;
		}
		$sub = ( new SubscriptionRepository() )->find( (int) $m[1] );
		if ( null === $sub ) {
			return null;
		}
		$user = get_userdata( $sub->customer_id );
		if ( false === $user || '' === (string) $user->user_email ) {
			return null;
		}
		$plan    = Engine::catalog()->plan( $sub->plan_id );
		$first   = strtok( trim( (string) get_user_meta( $sub->customer_id, 'billing_first_name', true ) ), ' ' );
		$first   = false === $first ? strtok( trim( (string) $user->display_name ), ' ' ) : $first;
		$context = array(
			'customer_name' => false === $first ? __( 'there', 'logicweft-meals' ) : $first,
			'plan_name'     => null === $plan ? __( 'meal plan', 'logicweft-meals' ) : $plan->name,
			'account_url'   => AccountTab::url(),
		);
		$key     = $type . ':' . $id . ':' . $event;
		$cycle   = null;
		switch ( $event ) {
			case self::WELCOME:
			case self::PAYMENT_DUE:
				$cycle = 'cycle' === $type ? ( new CycleRepository() )->find( $id ) : null;
				if ( null === $cycle || $cycle->subscription_id !== $sub->id ) {
					return null;
				}
				if ( self::PAYMENT_DUE === $event ) {
					if ( ! CycleState::is_payable( $cycle->state ) || null === $cycle->order_id ) {
						return null;
					}
					$order = wc_get_order( $cycle->order_id );
					if ( ! $order instanceof WC_Order || $order->is_paid() ) {
						return null;
					}
					$key               .= ':' . $cycle->state;
					$context['pay_url'] = $order->get_checkout_payment_url();
					$context['amount']  = wp_strip_all_tags( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) );
					$context['period']  = self::period( $cycle );
					$context['cutoff']  = null === $cycle->cutoff_at ? '' : self::moment( $cycle->cutoff_at );
				} else {
					$context['first_delivery'] = null === $cycle->first_delivery_on ? '' : self::day( $cycle->first_delivery_on );
				}
				break;
			case self::PICK_MEALS:
				$menu = ( 'menu' === $type || 'reminder' === $type ) && null !== $plan ? self::menu_by_id( $id ) : null;
				if ( null === $menu || $menu->plan_id !== $sub->plan_id || ! in_array( $sub->state, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAYMENT_DUE ), true ) || null === $plan ) {
					return null;
				}
				$schedule = new Schedule();
				$dates    = $schedule->customer_dates( $sub->id, $plan->rules, new \LogicWeft\Meals\Domain\CyclePeriod( $menu->week_start, $menu->week_start->add_days( 6 ) ) );
				if ( array() === $dates || ! $schedule->is_open( $plan->rules, $dates[0] ) ) {
					return null;
				}
				$context['week']   = self::day( $menu->week_start );
				$context['cutoff'] = self::moment( $schedule->cutoff( $plan->rules, $dates[0] ) );
				break;
			case self::WEEK_LOCKED:
			case self::PAUSED:
			case self::RESUMED:
			case self::CANCELLED:
				$row = 'event' === $type ? EventLog::find( $id ) : null;
				if ( null === $row || 'subscription' !== $row['entity'] || $row['entity_id'] !== $sub->id ) {
					return null;
				}
				if ( self::WEEK_LOCKED === $event ) {
					if ( SubscriptionState::CANCELLED === $sub->state ) {
						return null;
					}
					$week             = LocalDate::maybe( (string) ( $row['payload']['key'] ?? '' ) );
					$week             = null === $week ? null : Schedule::week_start( $week );
					$context['week']  = null === $week ? '' : self::day( $week );
					$context['meals'] = null === $week ? '' : self::meals( $sub, $week );
				} elseif ( self::PAUSED === $event ) {
					$context['pause_from']  = self::day( LocalDate::maybe( (string) ( $row['payload']['from'] ?? '' ) ) );
					$context['pause_until'] = self::day( LocalDate::maybe( (string) ( $row['payload']['until'] ?? '' ) ) );
				}
				break;
			case self::OUT_FOR_DELIVERY:
				if ( 'delivery' !== $type ) {
					return null;
				}
				break;
			default:
				return null;
		}
		$recipient                 = new Recipient( 'subscription:' . $sub->id, Recipient::CLIENT, (string) $context['customer_name'], (string) $user->user_email, $sub->address->phone, (string) get_user_locale( $sub->customer_id ), $sub->customer_id );
		$context['cycle_order_id'] = null === $cycle ? 0 : (int) $cycle->order_id;
		return new Message( $event, $recipient, $type, $id, $key, $context );
	}

	/**
	 * A cycle's days, "7 to 13 December".
	 *
	 * @param Cycle $cycle Cycle.
	 */
	private static function period( Cycle $cycle ): string {
		/* translators: 1: first day, 2: last day. */
		return sprintf( __( '%1$s to %2$s', 'logicweft-meals' ), self::day( $cycle->period->starts_on ), self::day( $cycle->period->ends_on ) );
	}

	/**
	 * A day in the site's language, "Tuesday 1 December".
	 *
	 * @param LocalDate|null $date Day.
	 */
	public static function day( ?LocalDate $date ): string {
		return null === $date ? '' : wp_date( 'l j F', $date->at( '12:00', Schedule::zone() )->getTimestamp(), Schedule::zone() );
	}

	/**
	 * A moment in the site's time zone, "Thursday 3 December, 11:59 pm".
	 *
	 * @param \DateTimeImmutable $at Moment.
	 */
	private static function moment( \DateTimeImmutable $at ): string {
		return wp_date( 'l j F, ' . get_option( 'time_format' ), $at->getTimestamp(), Schedule::zone() );
	}

	/**
	 * The week's meals, one line per day.
	 *
	 * @param Subscription $sub  Subscription.
	 * @param LocalDate    $week Week start.
	 */
	private static function meals( Subscription $sub, LocalDate $week ): string {
		$lines = array();
		$by    = array();
		foreach ( ( new SelectionRepository() )->between( $sub->id, $week, $week->add_days( 6 ) ) as $selection ) {
			$meal = Engine::catalog()->meal( $selection->meal_id );
			$by[ $selection->delivery_date->to_string() ][] = ( null === $meal ? '#' . $selection->meal_id : $meal->name ) . ' × ' . $selection->qty;
		}
		foreach ( $by as $date => $names ) {
			$lines[] = self::day( new LocalDate( $date ) ) . ': ' . implode( ', ', $names );
		}
		return implode( "\n", $lines );
	}

	/**
	 * A menu by id.
	 *
	 * @param int $id Menu.
	 */
	private static function menu_by_id( int $id ): ?Menu {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', \LogicWeft\Meals\Selections\Tables::name( 'menus' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		return is_array( $row ) ? Menu::from_row( $row ) : null;
	}

	/**
	 * The core's definition.
	 */
	private static function definition(): MessagingDefinition {
		global $wpdb;
		$tables = MessagingSchema::names( Schema::prefix( $wpdb->prefix ) );
		$events = self::events();
		return new MessagingDefinition(
			self::PREFIX,
			$events,
			static fn(): MessageSettings => self::settings(),
			static function ( MergeFields $fields ): void {
				self::fields( $fields );
			},
			static function ( ChannelRegistry $channels ) use ( $events ): void {
				$channels->register(
					new EmailChannel(
						self::PREFIX,
						array_combine( array_map( static fn( MessageEvent $e ): string => $e->id, $events ), $events ),
						self::messenger()->fields(),
						'logicweft-meals/',
						dirname( __DIR__, 2 ) . '/templates/',
						static function ( Message $message ): ?WC_Order {
							$order = (int) ( $message->context['cycle_order_id'] ?? 0 ) > 0 ? wc_get_order( (int) $message->context['cycle_order_id'] ) : null;
							return $order instanceof WC_Order ? $order : null;
						}
					)
				);
			},
			static fn(): array => self::templates(),
			static fn( string $event, string $type, int $id, string $ref ): ?Message => self::resolve( $event, $type, $id, $ref ),
			new WpdbSendLog( $wpdb, $tables['log'] ),
			new NoOptOuts(),
			wp_salt( 'auth' )
		);
	}

	/**
	 * Messaging settings: quiet hours in the site's time zone (an empty start or end means none).
	 */
	public static function settings(): MessageSettings {
		$start = (string) Settings::get( Settings::QUIET_HOURS_START );
		$end   = (string) Settings::get( Settings::QUIET_HOURS_END );
		if ( '' === $start || '' === $end ) {
			$start = '00:00';
			$end   = '00:00';
		}
		return new MessageSettings( array(), $start, $end, wp_timezone(), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
	}
}
