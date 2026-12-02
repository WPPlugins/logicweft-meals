<?php
/**
 * The plugin's tables.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Install;

use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\Schema as DayCloseSchema;
use LogicWeft\Meals\Vendor\WcOpsCore\Messaging\Schema as MessagingSchema;

/**
 * `CREATE TABLE` statements for dbDelta: every table the plugin owns (docs/spec.md "Data model"). Pure PHP, so the
 * statements are unit tested without WordPress. States and kinds are VARCHAR, never ENUM; times are UTC DATETIME
 * with the business-local date alongside; money is decimal(19,4), read and written as decimal strings. Meals and
 * plans are WooCommerce products and every cycle is a WooCommerce order: their meta keys are Domain\ProductMeta and
 * Domain\OrderMeta, never a table here. One kitchen per site: no kitchen or location columns. Add-ons never alter
 * these tables; they keep their own.
 *
 * Schema changes are numbered: bump VERSION, edit the statements (dbDelta adds new columns and keys on the next
 * upgrade) and add a Migrations step for any data change. Running the same version twice changes nothing.
 */
final class Schema {

	/**
	 * Schema version, stored in the `lwmeals_db_version` option after a successful install.
	 */
	public const VERSION = 1;

	/**
	 * The fixed key the shared operations library requires on its business-day and audit rows (its `scope_id`
	 * column). It is the same on every site and is never shown or chosen.
	 */
	public const LIBRARY_KEY = 1;

	/**
	 * Short table names, without `$wpdb->prefix` and the plugin prefix.
	 */
	public const TABLES = array(
		'plan_rules',
		'menus',
		'menu_items',
		'kitchen_days',
		'slots',
		'slot_load',
		'zones',
		'subscriptions',
		'cycles',
		'selections',
		'deliveries',
		'holds',
		'production',
		'events',
		'business_days',
		'audit_log',
		'message_log',
	);

	/**
	 * The plugin's table prefix, e.g. "wp_lwmeals".
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`, e.g. "wp_".
	 */
	public static function prefix( string $wpdb_prefix ): string {
		return $wpdb_prefix . 'lwmeals';
	}

	/**
	 * Full table names keyed by short name.
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`.
	 * @return array<string, string>
	 */
	public static function names( string $wpdb_prefix ): array {
		$names = array();
		foreach ( self::TABLES as $table ) {
			$names[ $table ] = self::prefix( $wpdb_prefix ) . '_' . $table;
		}
		return $names;
	}

	/**
	 * One full table name.
	 *
	 * @param string $wpdb_prefix `$wpdb->prefix`.
	 * @param string $table       Short name from TABLES.
	 */
	public static function table( string $wpdb_prefix, string $table ): string {
		return self::names( $wpdb_prefix )[ $table ];
	}

	/**
	 * Every statement, one table each, formatted for dbDelta (two spaces before PRIMARY KEY, one key per line).
	 *
	 * @param string $wpdb_prefix     `$wpdb->prefix`.
	 * @param string $charset_collate `$wpdb->get_charset_collate()`.
	 * @return string[]
	 */
	public static function statements( string $wpdb_prefix, string $charset_collate ): array {
		$t = self::names( $wpdb_prefix );
		$c = $charset_collate;

		return array_merge(
			array(
				// One row per plan product. delivery_days are ISO weekdays (1 = Monday .. 7 = Sunday); cutoff_time is
				// business-local. delivery_value NULL means the cycle price divided by its planned deliveries.
				"CREATE TABLE {$t['plan_rules']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  plan_id bigint(20) unsigned NOT NULL,
  kind varchar(16) NOT NULL DEFAULT 'choose',
  cycle_length varchar(16) NOT NULL DEFAULT 'week',
  meals_per_delivery smallint(5) unsigned NOT NULL DEFAULT 1,
  delivery_days varchar(20) NOT NULL DEFAULT '1,2,3,4,5',
  cutoff_mode varchar(16) NOT NULL DEFAULT 'week',
  cutoff_days tinyint(3) unsigned NOT NULL DEFAULT 2,
  cutoff_time time NOT NULL DEFAULT '23:59:00',
  default_rule varchar(16) NOT NULL DEFAULT 'chef',
  skip_policy varchar(16) NOT NULL DEFAULT 'reduce',
  delivery_value decimal(19,4) NULL,
  extras tinyint(1) unsigned NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY plan_id (plan_id)
) {$c};",
				// One menu per plan per week; week_start is the business-local first day of the week.
				"CREATE TABLE {$t['menus']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  plan_id bigint(20) unsigned NOT NULL,
  week_start date NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'draft',
  published_at datetime NULL,
  published_by bigint(20) unsigned NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY plan_week (plan_id,week_start),
  KEY status_week (status,week_start)
) {$c};",
				// A meal on a week's menu; delivery_date NULL means any delivery day of that week.
				"CREATE TABLE {$t['menu_items']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  menu_id bigint(20) unsigned NOT NULL,
  meal_id bigint(20) unsigned NOT NULL,
  delivery_date date NULL,
  is_default tinyint(1) unsigned NOT NULL DEFAULT 0,
  default_rank smallint(5) unsigned NOT NULL DEFAULT 0,
  extra tinyint(1) unsigned NOT NULL DEFAULT 0,
  sort smallint(5) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY menu_date (menu_id,delivery_date),
  KEY meal_id (meal_id)
) {$c};",
				// Meals per kitchen day (capacity 0 = no limit) and closed days. taken changes only inside the
				// capacity transaction (one conditional UPDATE). Rows are created when a day is first used.
				"CREATE TABLE {$t['kitchen_days']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  date_local date NOT NULL,
  capacity int(10) unsigned NOT NULL DEFAULT 0,
  taken int(10) unsigned NOT NULL DEFAULT 0,
  closed tinyint(1) unsigned NOT NULL DEFAULT 0,
  reason varchar(190) NOT NULL DEFAULT '',
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY date_local (date_local)
) {$c};",
				// Named delivery windows ("Lunch 12:00–13:30"), business-local times, on ISO weekdays.
				"CREATE TABLE {$t['slots']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  label varchar(190) NOT NULL,
  starts time NOT NULL,
  ends time NOT NULL,
  weekdays varchar(20) NOT NULL DEFAULT '1,2,3,4,5,6,7',
  capacity smallint(5) unsigned NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  sort smallint(5) unsigned NOT NULL DEFAULT 0,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY active_sort (active,sort)
) {$c};",
				// Deliveries per slot per date. booked changes only inside the capacity transaction; rows copy the
				// slot's capacity when first used.
				"CREATE TABLE {$t['slot_load']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slot_id bigint(20) unsigned NOT NULL,
  date_local date NOT NULL,
  capacity smallint(5) unsigned NOT NULL DEFAULT 0,
  booked smallint(5) unsigned NOT NULL DEFAULT 0,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slot_date (slot_id,date_local),
  KEY date_local (date_local)
) {$c};",
				// Delivery zones: postcode patterns (one per line, WooCommerce shipping-zone syntax), a fee per
				// delivery and a minimum per cycle, all edited on the Delivery zones screen.
				"CREATE TABLE {$t['zones']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL,
  postcodes text NOT NULL,
  fee decimal(19,4) NOT NULL DEFAULT 0,
  min_order decimal(19,4) NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  sort smallint(5) unsigned NOT NULL DEFAULT 0,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY active_sort (active,sort)
) {$c};",
				// One customer on one plan. state changes only through Domain\SubscriptionState. preferences are
				// keys from the business's preference list; no health data.
				"CREATE TABLE {$t['subscriptions']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  customer_id bigint(20) unsigned NOT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  state varchar(20) NOT NULL DEFAULT 'pending',
  slot_id bigint(20) unsigned NULL,
  zone_id bigint(20) unsigned NULL,
  address_json longtext NULL,
  preferences varchar(255) NOT NULL DEFAULT '',
  started_on date NOT NULL,
  next_cycle_on date NULL,
  current_cycle_id bigint(20) unsigned NULL,
  paused_from date NULL,
  paused_until date NULL,
  pending_plan_id bigint(20) unsigned NULL,
  credit decimal(19,4) NOT NULL DEFAULT 0,
  skip_carry decimal(19,4) NOT NULL DEFAULT 0,
  cancel_reason varchar(64) NOT NULL DEFAULT '',
  cancelled_at datetime NULL,
  staff_note text NULL,
  first_order_id bigint(20) unsigned NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY state_next (state,next_cycle_on),
  KEY customer_id (customer_id),
  KEY plan_id (plan_id),
  KEY first_order_id (first_order_id)
) {$c};",
				// One billing period of a subscription and its WooCommerce order. cutoff_at (UTC) is the cycle's first
				// cut-off: its payment deadline. state changes only through Domain\CycleState.
				"CREATE TABLE {$t['cycles']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subscription_id bigint(20) unsigned NOT NULL,
  seq int(10) unsigned NOT NULL DEFAULT 1,
  plan_id bigint(20) unsigned NOT NULL,
  starts_on date NOT NULL,
  ends_on date NOT NULL,
  first_delivery_on date NULL,
  cutoff_at datetime NULL,
  state varchar(20) NOT NULL DEFAULT 'scheduled',
  order_id bigint(20) unsigned NULL,
  extras_order_id bigint(20) unsigned NULL,
  amount decimal(19,4) NOT NULL DEFAULT 0,
  credit_applied decimal(19,4) NOT NULL DEFAULT 0,
  skipped_value decimal(19,4) NOT NULL DEFAULT 0,
  invoiced_at datetime NULL,
  paid_at datetime NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY subscription_start (subscription_id,starts_on),
  KEY state_start (state,starts_on),
  KEY order_id (order_id),
  KEY extras_order_id (extras_order_id)
) {$c};",
				// The meals for one delivery date of a subscription, picked, defaulted, fixed by the menu or set by a
				// manager. Written in the same transaction as the kitchen-day capacity update.
				"CREATE TABLE {$t['selections']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subscription_id bigint(20) unsigned NOT NULL,
  cycle_id bigint(20) unsigned NOT NULL,
  delivery_date date NOT NULL,
  meal_id bigint(20) unsigned NOT NULL,
  qty smallint(5) unsigned NOT NULL DEFAULT 1,
  source varchar(16) NOT NULL DEFAULT 'picked',
  extra tinyint(1) unsigned NOT NULL DEFAULT 0,
  price decimal(19,4) NULL,
  created_by bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY subscription_date_meal (subscription_id,delivery_date,meal_id,extra),
  KEY date_meal (delivery_date,meal_id),
  KEY cycle_id (cycle_id)
) {$c};",
				// One drop to one address on one date, written only for a paid cycle of an active subscription.
				// state changes only through Domain\DeliveryState. handled_by is the user who delivered or failed it.
				"CREATE TABLE {$t['deliveries']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subscription_id bigint(20) unsigned NOT NULL,
  cycle_id bigint(20) unsigned NOT NULL,
  delivery_date date NOT NULL,
  slot_id bigint(20) unsigned NULL,
  slot_start_utc datetime NULL,
  slot_end_utc datetime NULL,
  zone_id bigint(20) unsigned NULL,
  address_json longtext NULL,
  preferences varchar(255) NOT NULL DEFAULT '',
  meals smallint(5) unsigned NOT NULL DEFAULT 0,
  state varchar(20) NOT NULL DEFAULT 'scheduled',
  flags varchar(190) NOT NULL DEFAULT '',
  route_seq int(10) unsigned NOT NULL DEFAULT 0,
  handled_by bigint(20) unsigned NULL,
  packed_at datetime NULL,
  out_at datetime NULL,
  done_at datetime NULL,
  fail_reason varchar(190) NOT NULL DEFAULT '',
  cash_due decimal(19,4) NULL,
  cash_collected decimal(19,4) NULL,
  token_hash char(64) NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY subscription_date (subscription_id,delivery_date),
  KEY date_slot_state (delivery_date,slot_id,state),
  KEY cycle_id (cycle_id),
  KEY token_hash (token_hash)
) {$c};",
				// Skips (one date: starts_on = ends_on) and pauses (a date range), business-local and inclusive.
				"CREATE TABLE {$t['holds']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subscription_id bigint(20) unsigned NOT NULL,
  kind varchar(16) NOT NULL,
  starts_on date NOT NULL,
  ends_on date NOT NULL,
  reason varchar(190) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY subscription_start (subscription_id,starts_on),
  KEY kind_ends (kind,ends_on)
) {$c};",
				// Kitchen totals frozen at each cut-off, per plan, dish and preference ('' = all boxes). Live totals
				// minus these are the visible adjustments.
				"CREATE TABLE {$t['production']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  delivery_date date NOT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  meal_id bigint(20) unsigned NOT NULL,
  preference varchar(64) NOT NULL DEFAULT '',
  qty int(10) unsigned NOT NULL DEFAULT 0,
  frozen_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY date_plan_meal_pref (delivery_date,plan_id,meal_id,preference)
) {$c};",
				// Change feed for the Operator App (wc-ops-core ADR-001 §5) and the history customers see.
				"CREATE TABLE {$t['events']} (
  seq bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(48) NOT NULL,
  entity varchar(32) NOT NULL,
  entity_id bigint(20) unsigned NULL,
  payload_json longtext NULL,
  actor_user_id bigint(20) unsigned NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (seq),
  KEY entity (entity,entity_id),
  KEY created_at (created_at)
) {$c};",
				DayCloseSchema::business_days( $t['business_days'], $c ),
				DayCloseSchema::audit_log( $t['audit_log'], $c ),
			),
			// The message log only: the plugin's emails are about the customer's own plan and need no opt-out table.
			array_values(
				array_filter(
					MessagingSchema::tables( self::prefix( $wpdb_prefix ), $c ),
					static fn( string $statement ): bool => ! str_contains( $statement, MessagingSchema::names( self::prefix( $wpdb_prefix ) )['optouts'] )
				)
			)
		);
	}
}
