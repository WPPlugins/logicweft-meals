<?php
/**
 * REST shapes of plans, meals, subscriptions, deliveries and cycles.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use LogicWeft\Meals\Catalog\Allergens;
use LogicWeft\Meals\Catalog\DietLabels;
use DateTimeImmutable;
use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\HoldKind;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Selections\EventLog;
use LogicWeft\Meals\Selections\KitchenDays;
use LogicWeft\Meals\Selections\Picks;
use LogicWeft\Meals\Selections\SelectionRepository;
use LogicWeft\Meals\Selections\SlotLoad;
use LogicWeft\Meals\Selections\WeekLock;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\Ports\MealProduct;
use LogicWeft\Meals\Subscriptions\Ports\PlanProduct;
use WC_Order;

/**
 * The JSON shapes of docs/rest.md "Shared shapes" (`PlanCard`, `MealCard`, `SlotCard`, `SubscriptionCard`,
 * `DeliveryCard`, `CycleCard`) and the picks week, built from the services' data. Times are ISO 8601 with the site's
 * offset; money is `{ amount, formatted, currency }` with decimal strings.
 */
final class Cards {

	/**
	 * Constructor.
	 *
	 * @param Schedule            $schedule   Dates.
	 * @param CycleRepository     $cycles     Cycles.
	 * @param DeliveryRepository  $deliveries Deliveries.
	 * @param SelectionRepository $selections Selections.
	 * @param HoldRepository      $holds      Holds.
	 */
	public function __construct(
		private readonly Schedule $schedule = new Schedule(),
		private readonly CycleRepository $cycles = new CycleRepository(),
		private readonly DeliveryRepository $deliveries = new DeliveryRepository(),
		private readonly SelectionRepository $selections = new SelectionRepository(),
		private readonly HoldRepository $holds = new HoldRepository(),
	) {}

	/**
	 * Money in the store currency.
	 *
	 * @param string $amount Decimal string (a leading "-" allowed).
	 * @return array{amount: string, formatted: string, currency: string}
	 */
	public static function money( string $amount ): array {
		return array(
			'amount'    => $amount,
			'formatted' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' ),
			'currency'  => get_woocommerce_currency(),
		);
	}

	/**
	 * A time in the site's offset.
	 *
	 * @param DateTimeImmutable|null $at Moment.
	 */
	public static function time( ?DateTimeImmutable $at ): ?string {
		return null === $at ? null : $at->setTimezone( Schedule::zone() )->format( DATE_ATOM );
	}

	/**
	 * An image.
	 *
	 * @param int $id Attachment id.
	 * @return array{src: string, srcset: string, alt: string}|null
	 */
	public static function image( int $id ): ?array {
		if ( $id < 1 ) {
			return null;
		}
		$src = wp_get_attachment_image_url( $id, 'woocommerce_thumbnail' );
		if ( false === $src ) {
			return null;
		}
		return array(
			'src'    => $src,
			'srcset' => (string) wp_get_attachment_image_srcset( $id, 'woocommerce_thumbnail' ),
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}

	/**
	 * `PlanCard`.
	 *
	 * @param PlanProduct $plan Plan.
	 * @return array<string, mixed>
	 */
	public function plan( PlanProduct $plan ): array {
		$rules     = $plan->rules;
		$first     = Engine::ready() ? $this->schedule->first_delivery( $rules ) : null;
		$planned   = Engine::ready() ? $this->schedule->planned( $rules, $first ?? Schedule::today() ) : 0;
		$value     = $planned > 0 || null !== $rules->delivery_value ? Billing::pricing()->delivery_value( $rules, $plan->price, max( 1, $planned ) ) : $plan->price;
		$per_meal  = \LogicWeft\Meals\Domain\Values::decimal( \LogicWeft\Meals\Vendor\WcOpsCore\Money\Money::of( $value )->scale( 1, max( 1, $rules->meals_per_delivery ) )->to_decimal( max( 0, min( 4, wc_get_price_decimals() ) ) ) );
		$first_out = null;
		if ( null !== $first ) {
			$first_out = array(
				'date'      => $first->to_string(),
				'cutoff_at' => self::time( $this->schedule->cutoff( $rules, $first ) ),
				'price'     => self::money( ( new Billing() )->first_cycle( $plan, $first )['price'] ),
			);
		}
		return array(
			'id'                 => $plan->id(),
			'name'               => $plan->name,
			'image'              => self::image( $plan->image_id ),
			'description'        => wp_kses_post( $plan->description ),
			'kind'               => $rules->kind->value,
			'cycle_length'       => $rules->cycle_length->value,
			'meals_per_delivery' => $rules->meals_per_delivery,
			'delivery_days'      => $rules->delivery_days,
			'price'              => self::money( $plan->price ),
			'price_per_meal'     => self::money( $per_meal ),
			'diet_labels'        => $plan->diet_labels,
			'cutoff'             => array(
				'mode' => $rules->cutoff_mode->value,
				'days' => $rules->cutoff_days,
				'time' => $rules->cutoff_time,
			),
			'extras'             => $rules->extras,
			'first_delivery'     => $first_out,
		);
	}

	/**
	 * `MealCard`.
	 *
	 * @param MealProduct   $meal Meal.
	 * @param MenuItem|null $item Its menu item, if on a menu.
	 * @return array<string, mixed>
	 */
	public static function meal( MealProduct $meal, ?MenuItem $item = null ): array {
		return array(
			'id'             => $meal->id,
			'name'           => $meal->name,
			'image'          => self::image( $meal->image_id ),
			'description'    => wp_kses_post( $meal->description ),
			'allergens'      => $meal->allergens,
			'diet_labels'    => $meal->diet_labels,
			'unsuitable_for' => $meal->unsuitable_for,
			'price'          => self::money( $meal->price ),
			'default'        => null !== $item && $item->is_default,
			'extra'          => null !== $item && $item->extra,
			'date'           => null === $item || null === $item->delivery_date ? null : $item->delivery_date->to_string(),
		);
	}

	/**
	 * `SlotCard`.
	 *
	 * @param DeliverySlot   $slot Slot.
	 * @param LocalDate|null $date The date whose places are shown.
	 * @return array<string, mixed>
	 */
	public static function slot( DeliverySlot $slot, ?LocalDate $date = null ): array {
		return array(
			'id'       => $slot->id,
			'label'    => $slot->label,
			'starts'   => $slot->starts,
			'ends'     => $slot->ends,
			'weekdays' => $slot->weekdays,
			'capacity' => $slot->capacity,
			'left'     => null === $date ? null : ( new SlotLoad() )->left( $slot, $date ),
		);
	}

	/**
	 * The labels the storefront shows for keys.
	 *
	 * @return array{allergens: array<string, string>, diet_labels: array<string, string>, preferences: array<string, string>}
	 */
	public static function labels(): array {
		return array(
			'allergens'   => Allergens::labels(),
			'diet_labels' => DietLabels::labels(),
			'preferences' => Settings::preferences(),
		);
	}

	/**
	 * `SubscriptionCard`.
	 *
	 * @param Subscription $sub Subscription.
	 * @return array<string, mixed>
	 */
	public function subscription( Subscription $sub ): array {
		$plan    = Engine::catalog()->plan( $sub->plan_id );
		$pending = null === $sub->pending_plan_id ? null : Engine::catalog()->plan( $sub->pending_plan_id );
		$slot    = null === $sub->slot_id ? null : Engine::catalog()->slot( $sub->slot_id );
		$zone    = null === $sub->zone_id ? null : Engine::catalog()->zone( $sub->zone_id );
		$due     = $this->due( $sub );
		return array(
			'id'            => $sub->id,
			'state'         => $sub->state,
			'state_label'   => SubscriptionState::labels()[ $sub->state ] ?? $sub->state,
			'plan'          => null === $plan ? null : $this->plan_brief( $plan ),
			'slot'          => null === $slot ? null : self::slot( $slot ),
			'zone'          => null === $zone ? null : array(
				'id'   => $zone->id,
				'name' => $zone->name,
			),
			'address'       => $sub->address->to_array(),
			'preferences'   => $sub->preferences,
			'started_on'    => $sub->started_on->to_string(),
			'next_cycle_on' => null === $sub->next_cycle_on ? null : $sub->next_cycle_on->to_string(),
			'paused'        => null === $sub->paused_from || null === $sub->paused_until ? null : array(
				'from'  => $sub->paused_from->to_string(),
				'until' => $sub->paused_until->to_string(),
			),
			'pending_plan'  => null === $pending ? null : $this->plan_brief( $pending ),
			'credit'        => self::money( $sub->credit ),
			'due'           => $due,
			'actions'       => $this->actions( $sub, null !== $due ),
			'version'       => $sub->version,
		);
	}

	/**
	 * A plan in a subscription card: the `PlanCard` fields without the first-delivery lookup.
	 *
	 * @param PlanProduct $plan Plan.
	 * @return array<string, mixed>
	 */
	private function plan_brief( PlanProduct $plan ): array {
		return array(
			'id'                 => $plan->id(),
			'name'               => $plan->name,
			'image'              => self::image( $plan->image_id ),
			'kind'               => $plan->rules->kind->value,
			'cycle_length'       => $plan->rules->cycle_length->value,
			'meals_per_delivery' => $plan->rules->meals_per_delivery,
			'delivery_days'      => $plan->rules->delivery_days,
			'price'              => self::money( $plan->price ),
			'extras'             => $plan->rules->extras,
			'cutoff'             => array(
				'mode' => $plan->rules->cutoff_mode->value,
				'days' => $plan->rules->cutoff_days,
				'time' => $plan->rules->cutoff_time,
			),
		);
	}

	/**
	 * The unpaid cycle to pay now, or null.
	 *
	 * @param Subscription $sub Subscription.
	 * @return array<string, mixed>|null
	 */
	private function due( Subscription $sub ): ?array {
		foreach ( $this->cycles->for_subscription( $sub->id, 6 ) as $cycle ) {
			if ( ! CycleState::is_payable( $cycle->state ) || null === $cycle->order_id ) {
				continue;
			}
			$order = wc_get_order( $cycle->order_id );
			if ( $order instanceof WC_Order && $order->needs_payment() ) {
				return array(
					'cycle_id'  => $cycle->id,
					'amount'    => self::money( $cycle->amount ),
					'pay_url'   => $order->get_checkout_payment_url(),
					'cutoff_at' => self::time( $cycle->cutoff_at ),
				);
			}
		}
		return null;
	}

	/**
	 * What the customer may do now (settings and state applied).
	 *
	 * @param Subscription $sub Subscription.
	 * @param bool         $due Whether a cycle can be paid now.
	 * @return string[]
	 */
	public function actions( Subscription $sub, bool $due ): array {
		$open  = in_array( $sub->state, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE ), true );
		$plan  = Engine::catalog()->plan( $sub->plan_id );
		$out   = array();
		$pause = null !== $sub->paused_until && $sub->paused_until->compare( Schedule::today() ) >= 0;
		if ( $open && null !== $plan && PlanKind::CHOOSE === $plan->rules->kind ) {
			$out[] = 'pick';
		}
		if ( $open ) {
			$out[] = 'skip';
		}
		if ( $open && ! $pause && SubscriptionState::PAUSED !== $sub->state && (bool) Settings::get( Settings::ALLOW_PAUSE ) ) {
			$out[] = 'pause';
		}
		if ( $open && null !== $sub->paused_from ) {
			$out[] = 'resume';
		}
		if ( $open && (bool) Settings::get( Settings::ALLOW_PLAN_CHANGE ) ) {
			$out[] = 'change_plan';
		}
		if ( SubscriptionState::CANCELLED !== $sub->state && (bool) Settings::get( Settings::ALLOW_CANCEL ) ) {
			$out[] = 'cancel';
		}
		if ( SubscriptionState::LAPSED === $sub->state && (bool) Settings::get( Settings::ALLOW_RESTART ) ) {
			$out[] = 'restart';
		}
		if ( $due ) {
			$out[] = 'pay';
		}
		return $out;
	}

	/**
	 * The subscription with its upcoming deliveries, last cycles and history (`GET me/subscriptions/{id}`).
	 *
	 * @param Subscription $sub Subscription.
	 * @return array<string, mixed>
	 */
	public function detail( Subscription $sub ): array {
		$weeks            = max( 1, min( 12, (int) Settings::get( Settings::WEEKS_SHOWN ) ) );
		$from             = Schedule::today();
		$to               = Schedule::week_start( $from )->add_days( 7 * $weeks - 1 );
		$card             = $this->subscription( $sub );
		$card['upcoming'] = in_array( $sub->state, array( SubscriptionState::CANCELLED, SubscriptionState::LAPSED ), true ) ? $this->delivered_only( $sub, $from, $to ) : $this->upcoming( $sub, $from, $to );
		$card['cycles']   = array_map( array( $this, 'cycle' ), $this->cycles->for_subscription( $sub->id, 12 ) );
		$card['history']  = array_map(
			static fn( array $row ): array => array(
				'at'      => self::time( new DateTimeImmutable( $row['created_at'], new \DateTimeZone( 'UTC' ) ) ),
				'type'    => $row['type'],
				'message' => self::history_message( $row['type'], $row['payload'] ),
			),
			array_values( array_filter( EventLog::history( $sub->id, 40 ), static fn( array $row ): bool => '' !== self::history_message( $row['type'], $row['payload'] ) ) )
		);
		return $card;
	}

	/**
	 * Upcoming delivery dates (`DeliveryCard`s), including dates without a delivery row yet.
	 *
	 * @param Subscription $sub  Subscription.
	 * @param LocalDate    $from First day.
	 * @param LocalDate    $to   Last day.
	 * @return array<int, array<string, mixed>>
	 */
	public function upcoming( Subscription $sub, LocalDate $from, LocalDate $to ): array {
		if ( ! Engine::ready() ) {
			return array();
		}
		$plan = Engine::catalog()->plan( $sub->plan_id );
		if ( null === $plan ) {
			return array();
		}
		$start = $from->compare( $sub->started_on ) < 0 ? $sub->started_on : $from;
		if ( $to->compare( $start ) < 0 ) {
			return array();
		}
		$holds = $this->holds->for_subscription( $sub->id, $start, $to );
		$rows  = array();
		foreach ( $this->deliveries->between( $sub->id, $start, $to ) as $delivery ) {
			$rows[ $delivery->delivery_date->to_string() ] = $delivery;
		}
		$by = array();
		foreach ( $this->selections->between( $sub->id, $start, $to ) as $selection ) {
			$by[ $selection->delivery_date->to_string() ][] = $selection;
		}
		$slot  = null === $sub->slot_id ? null : Engine::catalog()->slot( $sub->slot_id );
		$dates = Engine::calendar()->delivery_dates( $plan->rules, new CyclePeriod( $start, $to ), array() );
		$out   = array();
		foreach ( $dates as $date ) {
			$key      = $date->to_string();
			$delivery = $rows[ $key ] ?? null;
			$cutoff   = $this->schedule->cutoff( $plan->rules, $date );
			$skip     = null;
			foreach ( $holds as $hold ) {
				if ( $hold->covers( $date ) ) {
					$skip = $hold;
				}
			}
			$out[] = array(
				'id'        => null === $delivery ? null : $delivery->id,
				'date'      => $key,
				'state'     => null === $delivery ? ( null === $skip ? 'planned' : DeliveryState::SKIPPED ) : $delivery->state,
				'slot'      => null === $slot ? null : self::slot( $slot ),
				'meals'     => self::meal_lines( $by[ $key ] ?? array() ),
				'cutoff_at' => self::time( $cutoff ),
				'locked'    => $cutoff <= \LogicWeft\Meals\Selections\Clock::now(),
				'skipped'   => null !== $skip,
				'paused'    => null !== $skip && HoldKind::PAUSE === $skip->kind,
				'closed'    => $this->schedule->is_closed( $date ),
				'flags'     => null === $delivery ? array() : $delivery->flags,
				'version'   => null === $delivery ? null : $delivery->version,
			);
		}
		return $out;
	}

	/**
	 * Deliveries still to come of a cancelled or lapsed subscription (only rows that exist).
	 *
	 * @param Subscription $sub  Subscription.
	 * @param LocalDate    $from First day.
	 * @param LocalDate    $to   Last day.
	 * @return array<int, array<string, mixed>>
	 */
	private function delivered_only( Subscription $sub, LocalDate $from, LocalDate $to ): array {
		$out = array();
		foreach ( $this->deliveries->between( $sub->id, $from, $to ) as $delivery ) {
			if ( DeliveryState::CANCELLED === $delivery->state ) {
				continue;
			}
			$out[] = array(
				'id'        => $delivery->id,
				'date'      => $delivery->delivery_date->to_string(),
				'state'     => $delivery->state,
				'slot'      => null,
				'meals'     => self::meal_lines( $this->selections->on( $sub->id, $delivery->delivery_date ) ),
				'cutoff_at' => null,
				'locked'    => true,
				'skipped'   => DeliveryState::SKIPPED === $delivery->state,
				'paused'    => false,
				'closed'    => false,
				'flags'     => $delivery->flags,
				'version'   => $delivery->version,
			);
		}
		return $out;
	}

	/**
	 * Selections as `{ meal_id, name, qty, source, extra }`.
	 *
	 * @param Selection[] $selections Selections.
	 * @return array<int, array<string, mixed>>
	 */
	public static function meal_lines( array $selections ): array {
		return array_map(
			static function ( Selection $s ): array {
				$meal = Engine::catalog()->meal( $s->meal_id );
				return array(
					'meal_id' => $s->meal_id,
					'name'    => null === $meal ? '#' . $s->meal_id : $meal->name,
					'qty'     => $s->qty,
					'source'  => $s->source->value,
					'extra'   => $s->extra,
				);
			},
			$selections
		);
	}

	/**
	 * `CycleCard`.
	 *
	 * @param Cycle $cycle Cycle.
	 * @return array<string, mixed>
	 */
	public function cycle( Cycle $cycle ): array {
		$order  = null === $cycle->order_id ? null : wc_get_order( $cycle->order_id );
		$extras = null === $cycle->extras_order_id ? null : wc_get_order( $cycle->extras_order_id );
		return array(
			'id'             => $cycle->id,
			'seq'            => $cycle->seq,
			'starts_on'      => $cycle->period->starts_on->to_string(),
			'ends_on'        => $cycle->period->ends_on->to_string(),
			'state'          => $cycle->state,
			'state_label'    => CycleState::labels()[ $cycle->state ] ?? $cycle->state,
			'amount'         => self::money( $cycle->amount ),
			'credit_applied' => self::money( $cycle->credit_applied ),
			'skipped_value'  => self::money( $cycle->skipped_value ),
			'order'          => $order instanceof WC_Order ? self::order( $order ) : null,
			'extras_order'   => $extras instanceof WC_Order ? self::order( $extras ) : null,
			'cutoff_at'      => self::time( $cycle->cutoff_at ),
			'version'        => $cycle->version,
		);
	}

	/**
	 * An order reference.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	private static function order( WC_Order $order ): array {
		return array(
			'id'       => $order->get_id(),
			'number'   => (string) $order->get_order_number(),
			'status'   => $order->get_status(),
			'pay_url'  => $order->needs_payment() ? $order->get_checkout_payment_url() : null,
			'view_url' => $order->get_view_order_url(),
		);
	}

	/**
	 * The picks week (`GET me/subscriptions/{id}/picks`).
	 *
	 * @param Subscription $sub  Subscription.
	 * @param LocalDate    $week Any day of the week.
	 * @return array<string, mixed>
	 */
	public function picks( Subscription $sub, LocalDate $week ): array {
		$start  = Schedule::week_start( $week );
		$end    = $start->add_days( 6 );
		$plan   = Engine::catalog()->plan( $sub->plan_id );
		$menu   = null === $plan ? null : Engine::catalog()->menu( $plan->id(), $start );
		$items  = null !== $menu && $menu->is_published() ? Engine::catalog()->menu_items( $menu ) : array();
		$fixed  = null !== $plan && PlanKind::FIXED === $plan->rules->kind;
		$days   = array();
		$locked = true;
		$first  = null;
		if ( null !== $plan && Engine::ready() ) {
			$holds = $this->holds->for_subscription( $sub->id, $start, $end );
			$by    = array();
			foreach ( $this->selections->between( $sub->id, $start, $end ) as $selection ) {
				$by[ $selection->delivery_date->to_string() ][] = $selection;
			}
			$from  = $start->compare( $sub->started_on ) < 0 ? $sub->started_on : $start;
			$dates = $end->compare( $from ) < 0 ? array() : Engine::calendar()->delivery_dates( $plan->rules, new CyclePeriod( $from, $end ), array() );
			foreach ( $dates as $date ) {
				$key    = $date->to_string();
				$cutoff = $this->schedule->cutoff( $plan->rules, $date );
				$open   = $cutoff > \LogicWeft\Meals\Selections\Clock::now();
				$first  = $first ?? $cutoff;
				$locked = $locked && ! $open;
				$sel    = $by[ $key ] ?? array();
				$days[] = array(
					'date'           => $key,
					'closed'         => $this->schedule->is_closed( $date ),
					'skipped'        => HoldRepository::held( $holds, $date ),
					'cutoff_at'      => self::time( $cutoff ),
					'locked'         => ! $open || $fixed,
					'picks'          => array_values(
						array_map(
							static fn( Selection $s ): array => array(
								'meal_id' => $s->meal_id,
								'qty'     => $s->qty,
								'source'  => $s->source->value,
							),
							array_filter( $sel, static fn( Selection $s ): bool => ! $s->extra )
						)
					),
					'extras'         => array_values(
						array_map(
							static fn( Selection $s ): array => array(
								'meal_id' => $s->meal_id,
								'qty'     => $s->qty,
								'price'   => self::money( (string) $s->price ),
							),
							array_filter( $sel, static fn( Selection $s ): bool => $s->extra )
						)
					),
					'offered'        => array_keys( Picks::index( $items, $date, false ) ),
					'offered_extras' => array_keys( Picks::index( $items, $date, true ) ),
				);
			}
		}
		$menu_cards   = array();
		$extras_cards = array();
		foreach ( $items as $item ) {
			$meal = Engine::catalog()->meal( $item->meal_id );
			if ( null === $meal ) {
				continue;
			}
			if ( $item->extra ) {
				$extras_cards[ $item->meal_id ] = self::meal( $meal, $item );
			} elseif ( ! isset( $menu_cards[ $item->meal_id ] ) ) {
				$menu_cards[ $item->meal_id ] = self::meal( $meal, $item );
			}
		}
		return array(
			'week_start'            => $start->to_string(),
			'cutoff_at'             => self::time( $first ),
			'locked'                => $locked || $fixed,
			'published'             => null !== $menu && $menu->is_published(),
			'required_per_delivery' => null === $plan ? 0 : $plan->rules->meals_per_delivery,
			'plan_kind'             => null === $plan ? PlanKind::CHOOSE->value : $plan->rules->kind->value,
			'extras_on'             => null !== $plan && $plan->rules->extras,
			'days'                  => $days,
			'menu'                  => array_values( $menu_cards ),
			'extras_menu'           => array_values( $extras_cards ),
			'locked_weeks'          => null === $first ? false : WeekLock::locked( $sub->id, $start->to_string() ),
			'timezone'              => wp_timezone_string(),
			'version'               => $sub->version,
		);
	}

	/**
	 * A customer-facing line for a history event, or "" to leave it out.
	 *
	 * @param string               $type    Event type.
	 * @param array<string, mixed> $payload Payload.
	 */
	private static function history_message( string $type, array $payload ): string {
		$date = static fn( string $key ): string => \LogicWeft\Meals\Woo\Emails::day( LocalDate::maybe( (string) ( $payload[ $key ] ?? '' ) ) );
		switch ( $type ) {
			case 'subscription.created':
				return __( 'Meal plan ordered', 'logicweft-meals' );
			case 'subscription.state':
				$labels = SubscriptionState::labels();
				/* translators: %s: new state, e.g. "Active". */
				return sprintf( __( 'Now: %s', 'logicweft-meals' ), (string) ( $labels[ (string) ( $payload['to'] ?? '' ) ] ?? '' ) );
			case 'delivery.skipped':
				/* translators: %s: day. */
				return sprintf( __( 'Skipped %s', 'logicweft-meals' ), $date( 'date' ) );
			case 'delivery.unskipped':
				/* translators: %s: day. */
				return sprintf( __( 'Delivery back on %s', 'logicweft-meals' ), $date( 'date' ) );
			case 'subscription.paused':
				/* translators: 1: first day, 2: last day. */
				return sprintf( __( 'Paused %1$s to %2$s', 'logicweft-meals' ), $date( 'from' ), $date( 'until' ) );
			case 'subscription.resumed':
				return __( 'Resumed', 'logicweft-meals' );
			case 'selection.saved':
				return __( 'Meals picked', 'logicweft-meals' );
			case WeekLock::EVENT:
				/* translators: %s: week start. */
				return sprintf( __( 'Meals locked for %s', 'logicweft-meals' ), $date( 'key' ) );
			default:
				return '';
		}
	}

	/**
	 * Meals left on a kitchen day (for the picker's "nearly full" hint): null = no limit.
	 *
	 * @param LocalDate $date Day.
	 */
	public static function kitchen_left( LocalDate $date ): ?int {
		return ( new KitchenDays() )->left( $date );
	}

	/**
	 * Deliveries in a cycle, for order display.
	 *
	 * @param Cycle $cycle Cycle.
	 * @return Delivery[]
	 */
	public function cycle_deliveries( Cycle $cycle ): array {
		return $this->deliveries->for_cycle( $cycle->id );
	}
}
