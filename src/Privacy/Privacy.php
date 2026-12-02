<?php
/**
 * Personal data export and erasure.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Privacy;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Domain\Address;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\HoldKind;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Selections\Tables;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\HoldRepository;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use LogicWeft\Meals\Woo\Emails;
use WP_User;

/**
 * WordPress's personal data tools for what Meals keeps about a customer (docs/spec.md "Privacy"): their meal plans
 * (plan, state, address and phone, delivery slot, food preferences, skips and pauses, cancellation reason), their
 * deliveries (date, state, meals, cash collected, address) and the record of the plan's emails. Erasing removes the
 * address, phone and preferences from finished deliveries and from ended plans (cancelled or lapsed), the staff note,
 * and the email record; a live plan keeps what it needs to deliver until it ends. Counts, dates, states and money stay
 * so the kitchen's and the day close's totals stay correct. Orders are WooCommerce's.
 */
final class Privacy {

	public const PAGE = 20;

	/**
	 * Delivery states after which the address is no longer needed.
	 */
	private const FINISHED = array( DeliveryState::DELIVERED, DeliveryState::FAILED, DeliveryState::CANCELLED, DeliveryState::SKIPPED );

	/**
	 * Hooks the exporters, the eraser and the policy text.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( PolicyText::class, 'add' ) );
	}

	/**
	 * Adds the exporters.
	 *
	 * @param mixed $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function exporters( $exporters ): array {
		$exporters                          = is_array( $exporters ) ? $exporters : array();
		$exporters['lwmeals-subscriptions'] = array(
			'exporter_friendly_name' => __( 'Meal plans', 'logicweft-meals' ),
			'callback'               => array( self::class, 'export_subscriptions' ),
		);
		$exporters['lwmeals-deliveries']    = array(
			'exporter_friendly_name' => __( 'Meal plan deliveries', 'logicweft-meals' ),
			'callback'               => array( self::class, 'export_deliveries' ),
		);
		$exporters['lwmeals-messages']      = array(
			'exporter_friendly_name' => __( 'Meal plan emails', 'logicweft-meals' ),
			'callback'               => array( self::class, 'export_messages' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param mixed $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function erasers( $erasers ): array {
		$erasers                          = is_array( $erasers ) ? $erasers : array();
		$erasers['lwmeals-subscriptions'] = array(
			'eraser_friendly_name' => __( 'Meal plans, deliveries and emails', 'logicweft-meals' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports the customer's meal plans.
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_subscriptions( $email, $page = 1 ): array {
		$subs   = self::subscriptions( (string) $email, max( 1, (int) $page ) );
		$states = SubscriptionState::labels();
		$prefs  = Settings::preferences();
		$kinds  = HoldKind::labels();
		$data   = array();
		foreach ( $subs as $sub ) {
			$plan  = Engine::catalog()->plan( $sub->plan_id );
			$slot  = null === $sub->slot_id ? null : Engine::catalog()->slot( $sub->slot_id );
			$holds = array();
			foreach ( ( new HoldRepository() )->for_subscription( $sub->id ) as $hold ) {
				$holds[] = ( $kinds[ $hold->kind->value ] ?? $hold->kind->value ) . ' ' . $hold->starts_on->value . ( $hold->ends_on->value === $hold->starts_on->value ? '' : '–' . $hold->ends_on->value );
			}
			$data[] = array(
				'group_id'          => 'lwmeals-subscriptions',
				'group_label'       => __( 'Meal plans', 'logicweft-meals' ),
				'group_description' => __( 'Your meal plans, where and when they are delivered, your food preferences, skips and pauses.', 'logicweft-meals' ),
				'item_id'           => 'lwmeals-subscription-' . $sub->id,
				'data'              => self::pairs(
					array(
						__( 'Plan', 'logicweft-meals' )  => null === $plan ? '#' . $sub->plan_id : $plan->name,
						__( 'State', 'logicweft-meals' ) => $states[ $sub->state ] ?? $sub->state,
						__( 'Started on', 'logicweft-meals' ) => $sub->started_on->value,
						__( 'Delivery address', 'logicweft-meals' ) => self::address( $sub->address ),
						__( 'Phone', 'logicweft-meals' ) => $sub->address->phone,
						__( 'Delivery time', 'logicweft-meals' ) => null === $slot ? '' : $slot->label,
						__( 'Food preferences', 'logicweft-meals' ) => implode( ', ', array_map( static fn( string $k ): string => $prefs[ $k ] ?? $k, $sub->preferences ) ),
						__( 'Skips and pauses', 'logicweft-meals' ) => implode( '; ', $holds ),
						__( 'Cancellation reason', 'logicweft-meals' ) => $sub->cancel_reason,
					)
				),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $subs ) < self::PAGE,
		);
	}

	/**
	 * Exports the customer's deliveries (one page of plans at a time).
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_deliveries( $email, $page = 1 ): array {
		$subs   = self::subscriptions( (string) $email, max( 1, (int) $page ) );
		$states = DeliveryState::labels();
		$data   = array();
		foreach ( $subs as $sub ) {
			foreach ( self::deliveries( $sub ) as $delivery ) {
				$data[] = array(
					'group_id'    => 'lwmeals-deliveries',
					'group_label' => __( 'Meal plan deliveries', 'logicweft-meals' ),
					'item_id'     => 'lwmeals-delivery-' . $delivery->id,
					'data'        => self::pairs(
						array(
							__( 'Date', 'logicweft-meals' )           => $delivery->delivery_date->value,
							__( 'State', 'logicweft-meals' )          => $states[ $delivery->state ] ?? $delivery->state,
							__( 'Meals', 'logicweft-meals' )          => (string) $delivery->meals,
							__( 'Delivery address', 'logicweft-meals' ) => self::address( $delivery->address ),
							__( 'Cash collected', 'logicweft-meals' ) => (string) $delivery->cash_collected,
						)
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $subs ) < self::PAGE,
		);
	}

	/**
	 * Exports the record of the plan's emails.
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_messages( $email, $page = 1 ): array {
		global $wpdb;
		$subs  = self::subscriptions( (string) $email, max( 1, (int) $page ) );
		$names = array();
		foreach ( Emails::events() as $event ) {
			$names[ $event->id ] = $event->label;
		}
		$data = array();
		foreach ( $subs as $sub ) {
			$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; a privacy export.
				$wpdb->prepare( 'SELECT id, event, address_hint, status, created_at FROM %i WHERE msg_key LIKE %s ORDER BY id', self::log_table(), '%#' . $wpdb->esc_like( 'subscription:' . $sub->id ) ),
				ARRAY_A
			);
			foreach ( $rows as $row ) {
				$data[] = array(
					'group_id'    => 'lwmeals-messages',
					'group_label' => __( 'Meal plan emails', 'logicweft-meals' ),
					'item_id'     => 'lwmeals-message-' . (int) $row['id'],
					'data'        => self::pairs(
						array(
							__( 'Email', 'logicweft-meals' )   => $names[ (string) $row['event'] ] ?? (string) $row['event'],
							__( 'Sent to', 'logicweft-meals' ) => (string) $row['address_hint'],
							__( 'Result', 'logicweft-meals' )  => (string) $row['status'],
							__( 'When', 'logicweft-meals' )    => self::local( $row['created_at'] ),
						)
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $subs ) < self::PAGE,
		);
	}

	/**
	 * Erases what Meals keeps about the customer, as far as it can (see the class comment).
	 *
	 * @param mixed $email Email address.
	 * @param mixed $page  Page (1-based).
	 * @return array{items_removed: int, items_retained: int, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		global $wpdb;
		$subs     = self::subscriptions( (string) $email, max( 1, (int) $page ) );
		$removed  = 0;
		$retained = 0;
		$live     = false;
		foreach ( $subs as $sub ) {
			foreach ( self::deliveries( $sub ) as $delivery ) {
				if ( ! in_array( $delivery->state, self::FINISHED, true ) ) {
					++$retained;
					continue;
				}
				if ( array() !== array_filter( $delivery->address->to_array() ) || array() !== $delivery->preferences ) {
					$removed += (int) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; a privacy erasure.
						Tables::name( 'deliveries' ),
						array(
							'address_json' => null,
							'preferences'  => '',
						),
						array( 'id' => $delivery->id )
					);
				}
			}
			if ( in_array( $sub->state, array( SubscriptionState::CANCELLED, SubscriptionState::LAPSED ), true ) ) {
				$removed += (int) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; a privacy erasure.
					Tables::name( 'subscriptions' ),
					array(
						'address_json' => null,
						'preferences'  => '',
						'staff_note'   => null,
					),
					array( 'id' => $sub->id )
				);
			} else {
				$live = true;
				++$retained;
			}
		}
		$done = count( $subs ) < self::PAGE;
		if ( $done ) {
			$removed += Emails::messenger()->erase_for( (string) $email );
		}
		$messages = array();
		if ( $live ) {
			$messages[] = __( 'A meal plan that is still running keeps its delivery address, phone and food preferences until it ends, so its meals can be made and delivered. Cancel it first to erase them.', 'logicweft-meals' );
		}
		if ( array() !== $subs ) {
			$messages[] = __( 'The dates, states, meal counts and money of each plan and delivery were kept without personal data, so kitchen totals and the day close stay correct. Orders are handled by WooCommerce.', 'logicweft-meals' );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * The customer's subscriptions, one page.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return Subscription[]
	 */
	private static function subscriptions( string $email, int $page ): array {
		$user = '' === $email ? false : get_user_by( 'email', $email );
		if ( ! $user instanceof WP_User ) {
			return array();
		}
		$all = ( new SubscriptionRepository() )->for_customer( (int) $user->ID );
		usort( $all, static fn( Subscription $a, Subscription $b ): int => $a->id <=> $b->id );
		return array_slice( $all, ( $page - 1 ) * self::PAGE, self::PAGE );
	}

	/**
	 * A subscription's deliveries.
	 *
	 * @param Subscription $sub Subscription.
	 * @return Delivery[]
	 */
	private static function deliveries( Subscription $sub ): array {
		return ( new DeliveryRepository() )->between( $sub->id, new LocalDate( '2000-01-01' ), new LocalDate( '2099-12-31' ) );
	}

	/**
	 * An address on one line.
	 *
	 * @param Address $address Address.
	 */
	private static function address( Address $address ): string {
		$parts = array( trim( $address->first_name . ' ' . $address->last_name ), $address->address_1, $address->address_2, $address->city, $address->state, $address->postcode, $address->country );
		return implode( ', ', array_filter( $parts, static fn( string $p ): bool => '' !== $p ) );
	}

	/**
	 * The message log table.
	 */
	private static function log_table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'message_log' );
	}

	/**
	 * Name/value pairs without empty values.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<int, array{name: string, value: string}>
	 */
	private static function pairs( array $values ): array {
		$out = array();
		foreach ( $values as $name => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$out[] = array(
				'name'  => (string) $name,
				'value' => (string) $value,
			);
		}
		return $out;
	}

	/**
	 * A stored UTC time in the site's time zone.
	 *
	 * @param mixed $utc `Y-m-d H:i:s` in UTC.
	 */
	private static function local( mixed $utc ): string {
		if ( ! is_string( $utc ) || '' === $utc || str_starts_with( $utc, '0000' ) ) {
			return '';
		}
		$time = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc, new DateTimeZone( 'UTC' ) );
		return false === $time ? $utc : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time->getTimestamp() );
	}
}
