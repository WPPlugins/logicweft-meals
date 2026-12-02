<?php
/**
 * Removes the demo's rows from the plugin's own tables.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Demo;

use LogicWeft\Meals\Selections\Tables;

/**
 * The plugin's tables have no foreign keys, so the demo's removal deletes a demo plan's menus and a demo
 * subscription's cycles, selections, deliveries, holds, production rows, events and audit rows here, by id. The
 * kitchen-day and slot counters are recounted afterwards (Selections\Reconcile).
 */
final class DemoRows {

	/**
	 * Deletes a plan's menus and their items.
	 *
	 * @param int $plan_id Plan.
	 */
	public static function delete_menus( int $plan_id ): void {
		global $wpdb;
		$menus = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE plan_id = %d', Tables::name( 'menus' ), $plan_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		foreach ( array_map( 'intval', $menus ) as $menu ) {
			$wpdb->delete( Tables::name( 'menu_items' ), array( 'menu_id' => $menu ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		}
		$wpdb->delete( Tables::name( 'menus' ), array( 'plan_id' => $plan_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		$wpdb->delete( Tables::name( 'production' ), array( 'plan_id' => $plan_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
	}

	/**
	 * Deletes a subscription and everything recorded for it.
	 *
	 * @param int $subscription_id Subscription.
	 */
	public static function delete_subscription( int $subscription_id ): void {
		global $wpdb;
		$cycles     = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE subscription_id = %d', Tables::name( 'cycles' ), $subscription_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		$deliveries = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE subscription_id = %d', Tables::name( 'deliveries' ), $subscription_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		foreach ( array( 'cycles', 'selections', 'deliveries', 'holds' ) as $table ) {
			$wpdb->delete( Tables::name( $table ), array( 'subscription_id' => $subscription_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		}
		$wpdb->delete( Tables::name( 'subscriptions' ), array( 'id' => $subscription_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
		$entities = array(
			'subscription' => array( $subscription_id ),
			'cycle'        => $cycles,
			'delivery'     => $deliveries,
		);
		foreach ( $entities as $entity => $list ) {
			foreach ( $list as $id ) {
				foreach ( array( 'events', 'audit_log' ) as $table ) {
					$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; removing the demo's rows.
						Tables::name( $table ),
						array(
							'entity'    => $entity,
							'entity_id' => $id,
						),
						array( '%s', '%d' )
					);
				}
			}
		}
	}

	/**
	 * How many of these subscriptions still exist.
	 *
	 * @param int[] $ids Subscription ids.
	 */
	public static function count_subscriptions( array $ids ): int {
		global $wpdb;
		$count = 0;
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', Tables::name( 'subscriptions' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; checking the demo is gone.
		}
		return $count;
	}
}
