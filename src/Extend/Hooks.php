<?php
/**
 * Public hook names.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Extend;

/**
 * Every public action and filter name, so code fires and listens through one constant and docs/hooks.md lists the
 * same set (a unit test keeps them equal). Fire hooks by their literal name next to a `// Hooks::NAME` comment so
 * WPCS checks the prefix. Treat as public API: deprecate before removing. Names for later phases are reserved here
 * so parallel phases agree on them; arguments for every hook: docs/hooks.md.
 */
final class Hooks {

	// Lifecycle.
	public const LOADED      = 'lwmeals_loaded';
	public const ACTIVATED   = 'lwmeals_activated';
	public const DEACTIVATED = 'lwmeals_deactivated';

	// Menu actions.
	public const MENU_PUBLISHED      = 'lwmeals_menu_published';
	public const KITCHEN_DAY_CHANGED = 'lwmeals_kitchen_day_changed';

	// Subscription actions, fired after commit.
	public const SUBSCRIPTION_CREATED       = 'lwmeals_subscription_created';
	public const SUBSCRIPTION_STATE_CHANGED = 'lwmeals_subscription_state_changed';
	public const SUBSCRIPTION_PAUSED        = 'lwmeals_subscription_paused';
	public const SUBSCRIPTION_RESUMED       = 'lwmeals_subscription_resumed';
	public const SUBSCRIPTION_CANCELLED     = 'lwmeals_subscription_cancelled';
	public const PLAN_CHANGED               = 'lwmeals_plan_changed';
	public const DELIVERY_SKIPPED           = 'lwmeals_delivery_skipped';
	public const DELIVERY_UNSKIPPED         = 'lwmeals_delivery_unskipped';

	// Selection actions, fired after commit.
	public const MEALS_PICKED = 'lwmeals_meals_picked';
	public const WEEK_LOCKED  = 'lwmeals_week_locked';

	// Cycle and billing actions, fired after commit.
	public const CYCLE_CREATED       = 'lwmeals_cycle_created';
	public const CYCLE_STATE_CHANGED = 'lwmeals_cycle_state_changed';
	public const CYCLE_PAYMENT_DUE   = 'lwmeals_cycle_payment_due';
	public const CYCLE_PAID          = 'lwmeals_cycle_paid';
	public const CYCLE_LAPSED        = 'lwmeals_cycle_lapsed';
	public const DELIVERIES_CREATED  = 'lwmeals_deliveries_created';

	// Delivery actions, fired after commit.
	public const DELIVERY_STATE_CHANGED = 'lwmeals_delivery_state_changed';
	public const DELIVERY_PACKED        = 'lwmeals_delivery_packed';
	public const OUT_FOR_DELIVERY       = 'lwmeals_out_for_delivery';
	public const DELIVERED              = 'lwmeals_delivered';
	public const DELIVERY_FAILED        = 'lwmeals_delivery_failed';

	// Policy filters.
	public const CUTOFF_AT              = 'lwmeals_cutoff_at';
	public const DELIVERY_DATES         = 'lwmeals_delivery_dates';
	public const DEFAULT_MEALS          = 'lwmeals_default_meals';
	public const KITCHEN_CAPACITY       = 'lwmeals_kitchen_capacity';
	public const SLOT_CAPACITY          = 'lwmeals_slot_capacity';
	public const AVAILABLE_SLOTS        = 'lwmeals_available_slots';
	public const DELIVERY_COVERS        = 'lwmeals_delivery_covers';
	public const DELIVERY_FEE           = 'lwmeals_delivery_fee';
	public const CYCLE_ORDER_LINES      = 'lwmeals_cycle_order_lines';
	public const SEND_PAYMENT_DUE_EMAIL = 'lwmeals_send_payment_due_email';
	public const DELIVERY_COMPLETING    = 'lwmeals_delivery_completing';

	// Registries.
	public const SETTINGS_TABS       = 'lwmeals_settings_tabs';
	public const SETTINGS_SCHEMA     = 'lwmeals_settings_schema';
	public const ALLERGENS           = 'lwmeals_allergens';
	public const DIET_LABELS         = 'lwmeals_diet_labels';
	public const SUBSCRIPTION_PANELS = 'lwmeals_subscription_panels';
	public const DAY_CLOSE_SOURCES   = 'lwmeals_day_close_sources';
	public const SETUP_STEPS         = 'lwmeals_setup_steps';
	public const SETUP_LABELS        = 'lwmeals_setup_labels';
	public const SETUP_RENDER_STEP   = 'lwmeals_setup_render_step';
	public const DEMO_PARTS          = 'lwmeals_demo_parts';

	// Admin.
	public const ADMIN_OVERVIEW = 'lwmeals_admin_overview';
	public const SHOW_PRO_PAGE  = 'lwmeals_show_pro_page';

	// Operator App.
	public const OPERATOR_ENQUEUE = 'lwmeals_operator_enqueue';
	public const APP_SLUG         = 'lwmeals_app_slug';

	/**
	 * Every public hook name.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_values( ( new \ReflectionClass( self::class ) )->getConstants() );
	}
}
