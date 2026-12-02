<?php
/**
 * Plugin settings.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Settings;

/**
 * Every setting with its default, in one autoloaded option (`lwmeals_settings`, a few hundred bytes). The field
 * list is a schema: the settings screen renders every field and the REST settings route validates against it, so
 * every option has a screen. Add-ons add fields with the `lwmeals_settings_schema` filter and tabs with
 * `lwmeals_settings_tabs`.
 *
 * Plan rules, kitchen days, delivery slots and zones are their own tables; the plan values here are the starting
 * values of a new plan's rules.
 */
final class Settings {

	public const OPTION = 'lwmeals_settings';

	// General.
	public const BUSINESS_TYPE            = 'business_type';
	public const PUBLIC_RATE_LIMIT        = 'public_rate_limit';
	public const DELETE_DATA_ON_UNINSTALL = 'delete_data_on_uninstall';
	public const WEEK_STARTS_ON           = 'week_starts_on';
	public const WEEKS_SHOWN              = 'weeks_shown';
	// Plans (starting values of a new plan).
	public const DEFAULT_CUTOFF_MODE = 'default_cutoff_mode';
	public const DEFAULT_CUTOFF_DAYS = 'default_cutoff_days';
	public const DEFAULT_CUTOFF_TIME = 'default_cutoff_time';
	public const DEFAULT_RULE        = 'default_rule';
	public const SKIP_POLICY         = 'skip_policy';
	public const PRORATE_FIRST_CYCLE = 'prorate_first_cycle';
	public const ALLOW_PAUSE         = 'allow_pause';
	public const ALLOW_PLAN_CHANGE   = 'allow_plan_change';
	public const ALLOW_CANCEL        = 'allow_cancel';
	// Billing.
	public const INVOICE_DAYS_BEFORE = 'invoice_days_before';
	public const GRACE_DAYS          = 'grace_days';
	public const PAID_STATUSES       = 'paid_statuses';
	public const ALLOW_RESTART       = 'allow_restart';
	// Kitchen.
	public const KITCHEN_CAPACITY   = 'kitchen_capacity';
	public const PREFERENCE_OPTIONS = 'preference_options';
	public const CANCEL_REASONS     = 'cancel_reasons';
	// Delivery.
	public const REQUIRE_SLOT          = 'require_slot';
	public const DEFAULT_SLOT_CAPACITY = 'default_slot_capacity';
	public const CASH_ON_DELIVERY      = 'cash_on_delivery';
	public const COMPLETE_ORDERS       = 'complete_orders';
	// Emails.
	public const PICK_REMINDER_HOURS   = 'pick_reminder_hours';
	public const SEND_OUT_FOR_DELIVERY = 'send_out_for_delivery';
	public const QUIET_HOURS_START     = 'quiet_hours_start';
	public const QUIET_HOURS_END       = 'quiet_hours_end';
	// Operator App.
	public const APP_SLUG = 'app_slug';

	/**
	 * Business types the setup wizard's presets start from.
	 */
	public const BUSINESS_TYPES = array( 'meal_prep', 'tiffin', 'diet', 'other' );

	/**
	 * WooCommerce order statuses (without "wc-") that may count a cycle as paid (docs/decisions.md D-018).
	 */
	public const PAYABLE_STATUSES = array( 'processing', 'completed', 'on-hold' );

	/**
	 * Cached merged values for this request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Tabs: id => label.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		$tabs = array(
			'general'  => __( 'General', 'logicweft-meals' ),
			'plans'    => __( 'Plans', 'logicweft-meals' ),
			'billing'  => __( 'Billing', 'logicweft-meals' ),
			'kitchen'  => __( 'Kitchen', 'logicweft-meals' ),
			'delivery' => __( 'Delivery', 'logicweft-meals' ),
			'emails'   => __( 'Emails', 'logicweft-meals' ),
			'app'      => __( 'Operator App', 'logicweft-meals' ),
		);
		/**
		 * Settings tabs. Add-ons add their tabs here instead of their own settings pages.
		 *
		 * @since 0.1.0
		 * @param array<string, string> $tabs Tab id => label.
		 */
		return (array) apply_filters( 'lwmeals_settings_tabs', $tabs ); // Hooks::SETTINGS_TABS.
	}

	/**
	 * The field schema without labels: key => {type, default, tab, min?, max?, choices?, empty?}. Pure, so defaults
	 * and sanitizing are unit tested without translations. Times are business-local `H:i`; `empty` allows "" (off);
	 * `lines` are one entry per line (preference options are stored on subscriptions by key: sanitize_title()).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function core_fields(): array {
		return array(
			self::BUSINESS_TYPE            => array(
				'type'    => 'choice',
				'default' => 'other',
				'choices' => self::BUSINESS_TYPES,
				'tab'     => 'general',
			),
			self::PUBLIC_RATE_LIMIT        => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 0,
				'max'     => 1000,
				'tab'     => 'general',
			),
			self::DELETE_DATA_ON_UNINSTALL => array(
				'type'    => 'bool',
				'default' => false,
				'tab'     => 'general',
			),
			self::WEEK_STARTS_ON           => array(
				'type'    => 'int',
				'default' => 1,
				'min'     => 1,
				'max'     => 7,
				'tab'     => 'general',
			),
			self::WEEKS_SHOWN              => array(
				'type'    => 'int',
				'default' => 4,
				'min'     => 1,
				'max'     => 12,
				'tab'     => 'general',
			),
			self::DEFAULT_CUTOFF_MODE      => array(
				'type'    => 'choice',
				'default' => 'week',
				'choices' => array( 'week', 'delivery' ),
				'tab'     => 'plans',
			),
			self::DEFAULT_CUTOFF_DAYS      => array(
				'type'    => 'int',
				'default' => 2,
				'min'     => 0,
				'max'     => 14,
				'tab'     => 'plans',
			),
			self::DEFAULT_CUTOFF_TIME      => array(
				'type'    => 'time',
				'default' => '23:59',
				'tab'     => 'plans',
			),
			self::DEFAULT_RULE             => array(
				'type'    => 'choice',
				'default' => 'chef',
				'choices' => array( 'chef', 'repeat' ),
				'tab'     => 'plans',
			),
			self::SKIP_POLICY              => array(
				'type'    => 'choice',
				'default' => 'reduce',
				'choices' => array( 'reduce', 'credit' ),
				'tab'     => 'plans',
			),
			self::PRORATE_FIRST_CYCLE      => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'plans',
			),
			self::ALLOW_PAUSE              => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'plans',
			),
			self::ALLOW_PLAN_CHANGE        => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'plans',
			),
			self::ALLOW_CANCEL             => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'plans',
			),
			self::INVOICE_DAYS_BEFORE      => array(
				'type'    => 'int',
				'default' => 3,
				'min'     => 0,
				'max'     => 14,
				'tab'     => 'billing',
			),
			self::GRACE_DAYS               => array(
				'type'    => 'int',
				'default' => 7,
				'min'     => 1,
				'max'     => 60,
				'tab'     => 'billing',
			),
			self::PAID_STATUSES            => array(
				'type'    => 'multi',
				'default' => array( 'processing', 'completed' ),
				'choices' => self::PAYABLE_STATUSES,
				'tab'     => 'billing',
			),
			self::ALLOW_RESTART            => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'billing',
			),
			self::KITCHEN_CAPACITY         => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 100000,
				'tab'     => 'kitchen',
			),
			self::PREFERENCE_OPTIONS       => array(
				'type'    => 'lines',
				'default' => array( 'No nuts', 'No pork', 'No beef', 'No egg', 'Jain' ),
				'max'     => 50,
				'tab'     => 'kitchen',
			),
			self::CANCEL_REASONS           => array(
				'type'    => 'lines',
				'default' => array( 'Too expensive', 'Not enough choice', 'Moving away', 'Taking a break', 'Other' ),
				'max'     => 30,
				'tab'     => 'kitchen',
			),
			self::REQUIRE_SLOT             => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'delivery',
			),
			self::DEFAULT_SLOT_CAPACITY    => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 10000,
				'tab'     => 'delivery',
			),
			self::CASH_ON_DELIVERY         => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'delivery',
			),
			self::COMPLETE_ORDERS          => array(
				'type'    => 'bool',
				'default' => true,
				'tab'     => 'delivery',
			),
			self::PICK_REMINDER_HOURS      => array(
				'type'    => 'int',
				'default' => 24,
				'min'     => 0,
				'max'     => 168,
				'tab'     => 'emails',
			),
			self::SEND_OUT_FOR_DELIVERY    => array(
				'type'    => 'bool',
				'default' => false,
				'tab'     => 'emails',
			),
			self::QUIET_HOURS_START        => array(
				'type'    => 'time',
				'default' => '21:00',
				'empty'   => true,
				'tab'     => 'emails',
			),
			self::QUIET_HOURS_END          => array(
				'type'    => 'time',
				'default' => '08:00',
				'empty'   => true,
				'tab'     => 'emails',
			),
			self::APP_SLUG                 => array(
				'type'    => 'slug',
				'default' => 'meals-app',
				'tab'     => 'app',
			),
		);
	}

	/**
	 * The full schema: core fields plus add-on fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		/**
		 * Settings fields, the same shape as Settings::core_fields(). Add-ons add fields under their own keys and tabs;
		 * changing a core field's type or default is not supported.
		 *
		 * @since 0.1.0
		 * @param array<string, array<string, mixed>> $fields Key => field.
		 */
		$fields = apply_filters( 'lwmeals_settings_schema', self::core_fields() ); // Hooks::SETTINGS_SCHEMA.
		return (array) $fields;
	}

	/**
	 * Defaults keyed by setting.
	 *
	 * @param array<string, array<string, mixed>>|null $fields Schema; the full schema when null.
	 * @return array<string, mixed>
	 */
	public static function defaults( ?array $fields = null ): array {
		$fields ??= self::fields();
		return array_map( static fn( array $f ) => $f['default'], $fields );
	}

	/**
	 * One setting's value (stored, else default); null for an unknown key.
	 *
	 * @param string $key Setting.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Every value, stored over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::fields() ) : array() );
		}
		return self::$cache;
	}

	/**
	 * Saves some values after sanitizing each by its schema; unknown keys are dropped.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed> Everything as now stored.
	 */
	public static function update( array $values ): array {
		$fields = self::fields();
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $values as $key => $value ) {
			if ( isset( $fields[ $key ] ) ) {
				$stored[ $key ] = self::sanitize( $fields[ $key ], $value );
			}
		}
		update_option( self::OPTION, $stored, true );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Sanitizes one value by its field. Pure apart from WordPress's sanitizers.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Raw value.
	 * @return mixed
	 */
	public static function sanitize( array $field, $value ) {
		switch ( $field['type'] ) {
			case 'bool':
				return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
			case 'int':
				$int = is_numeric( $value ) ? (int) $value : (int) $field['default'];
				return max( (int) ( $field['min'] ?? PHP_INT_MIN ), min( (int) ( $field['max'] ?? PHP_INT_MAX ), $int ) );
			case 'slug':
				$slug = sanitize_title( is_scalar( $value ) ? (string) $value : '' );
				return '' === $slug ? $field['default'] : substr( $slug, 0, 60 );
			case 'choice':
				return in_array( $value, (array) $field['choices'], true ) ? $value : $field['default'];
			case 'multi':
				$picked = is_array( $value ) ? $value : array();
				return array_values( array_filter( (array) $field['choices'], static fn( $choice ): bool => in_array( $choice, $picked, true ) ) );
			case 'time':
				$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $raw && ! empty( $field['empty'] ) ) {
					return '';
				}
				return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $raw ) ? $raw : $field['default'];
			case 'decimal':
				return self::decimal( $field, $value );
			case 'lines':
				$lines = is_array( $value ) ? $value : preg_split( '/\R/', is_scalar( $value ) ? (string) $value : '' );
				$lines = array_values( array_filter( array_map( static fn( $l ) => substr( sanitize_text_field( is_scalar( $l ) ? (string) $l : '' ), 0, 190 ), (array) $lines ), static fn( string $l ): bool => '' !== $l ) );
				return array_slice( array_values( array_unique( $lines ) ), 0, (int) ( $field['max'] ?? 50 ) );
			case 'textarea':
				return substr( sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ), 0, (int) ( $field['max'] ?? 1000 ) );
			default:
				return substr( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ), 0, 500 );
		}
	}

	/**
	 * Drops the per-request cache (tests, and after another writer changed the option).
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * The business's food preference list, key => label. Subscriptions store the keys (sanitize_title() of the label),
	 * so renaming a line keeps its key only if the title stays the same.
	 *
	 * @return array<string, string>
	 */
	public static function preferences(): array {
		return self::keyed( (array) self::get( self::PREFERENCE_OPTIONS ) );
	}

	/**
	 * Cancellation reasons, key => label.
	 *
	 * @return array<string, string>
	 */
	public static function cancel_reasons(): array {
		return self::keyed( (array) self::get( self::CANCEL_REASONS ) );
	}

	/**
	 * Lines keyed by sanitize_title(); empty keys dropped, the first label of a key kept.
	 *
	 * @param array<int|string, mixed> $lines Labels.
	 * @return array<string, string>
	 */
	public static function keyed( array $lines ): array {
		$keyed = array();
		foreach ( $lines as $line ) {
			$label = is_scalar( $line ) ? (string) $line : '';
			$key   = str_replace( '-', '_', sanitize_title( $label ) );
			if ( '' !== $key && ! isset( $keyed[ $key ] ) ) {
				$keyed[ $key ] = $label;
			}
		}
		return $keyed;
	}

	/**
	 * An exact amount as a decimal string inside the field's bounds, never a float.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Raw value.
	 */
	private static function decimal( array $field, $value ): string {
		$raw = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
		if ( 1 !== preg_match( '/^\d{1,12}(\.\d{1,4})?$/', $raw ) ) {
			return (string) $field['default'];
		}
		if ( isset( $field['min'] ) && self::compare( $raw, (string) $field['min'] ) < 0 ) {
			$raw = (string) $field['min'];
		}
		if ( isset( $field['max'] ) && self::compare( $raw, (string) $field['max'] ) > 0 ) {
			$raw = (string) $field['max'];
		}
		$raw = ltrim( $raw, '0' );
		$raw = ( '' === $raw || '.' === $raw[0] ) ? '0' . $raw : $raw;
		return str_contains( $raw, '.' ) ? rtrim( rtrim( $raw, '0' ), '.' ) : $raw;
	}

	/**
	 * Compares two non-negative decimal strings without floats.
	 *
	 * @param string $a Left.
	 * @param string $b Right.
	 * @return int -1, 0 or 1.
	 */
	private static function compare( string $a, string $b ): int {
		[ $ai, $af ] = array_pad( explode( '.', $a, 2 ), 2, '' );
		[ $bi, $bf ] = array_pad( explode( '.', $b, 2 ), 2, '' );
		$ai          = ltrim( $ai, '0' );
		$bi          = ltrim( $bi, '0' );
		if ( strlen( $ai ) !== strlen( $bi ) ) {
			return strlen( $ai ) <=> strlen( $bi );
		}
		$len = max( strlen( $af ), strlen( $bf ) );
		return strcmp( $ai . str_pad( $af, $len, '0' ), $bi . str_pad( $bf, $len, '0' ) ) <=> 0;
	}
}
