<?php
/**
 * Words for the admin app.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus\Admin;

/**
 * Every word apps/admin shows, translated here and passed in its config (copied from Dispatch's AdminStrings).
 * Placeholders (%s, %d) are filled in by the app. apps/admin/src/strings.test.ts keeps these keys equal to the ones
 * the app uses.
 */
final class AdminStrings {

	/**
	 * Key => translated text.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			// Shared.
			'actions'                => __( 'Actions', 'logicweft-meals' ),
			'cancel'                 => __( 'Cancel', 'logicweft-meals' ),
			'close'                  => __( 'Close', 'logicweft-meals' ),
			'closed'                 => __( 'Closed', 'logicweft-meals' ),
			'conflict'               => __( 'Someone else changed this. Reload to see the latest version, then make your change again.', 'logicweft-meals' ),
			'conflictTitle'          => __( 'Someone else changed this', 'logicweft-meals' ),
			'day'                    => __( 'Day', 'logicweft-meals' ),
			'delete'                 => __( 'Delete', 'logicweft-meals' ),
			'earlier'                => __( 'Earlier', 'logicweft-meals' ),
			'edit'                   => __( 'Edit', 'logicweft-meals' ),
			'error'                  => __( 'Something went wrong. Try again.', 'logicweft-meals' ),
			'error_extras_off'       => __( 'This plan does not offer extras. Turn extras on in the plan\'s rules first.', 'logicweft-meals' ),
			'error_invalid'          => __( 'Check this value.', 'logicweft-meals' ),
			'error_not_delivery_day' => __( 'A dish can only be offered on one of the plan\'s delivery days in this week.', 'logicweft-meals' ),
			'error_not_meal'         => __( 'Only products of the type Meal can be on a menu.', 'logicweft-meals' ),
			'error_not_plan'         => __( 'That product is not a meal plan.', 'logicweft-meals' ),
			'error_not_week_start'   => __( 'Choose the first day of a menu week.', 'logicweft-meals' ),
			'error_order'            => __( 'This must be after the start.', 'logicweft-meals' ),
			'error_range'            => __( 'This is out of range.', 'logicweft-meals' ),
			'error_required'         => __( 'This is required.', 'logicweft-meals' ),
			'error_too_many'         => __( 'A week can have up to 200 dishes.', 'logicweft-meals' ),
			'later'                  => __( 'Later', 'logicweft-meals' ),
			'loadFailed'             => __( 'This screen could not load', 'logicweft-meals' ),
			'loading'                => __( 'Loading…', 'logicweft-meals' ),
			'noLimit'                => __( 'No limit', 'logicweft-meals' ),
			'notPublished'           => __( 'Not published', 'logicweft-meals' ),
			'off'                    => __( 'Off', 'logicweft-meals' ),
			'on'                     => __( 'On', 'logicweft-meals' ),
			'reason'                 => __( 'Reason', 'logicweft-meals' ),
			'reloadLatest'           => __( 'Reload the latest version', 'logicweft-meals' ),
			'remove'                 => __( 'Remove', 'logicweft-meals' ),
			'retry'                  => __( 'Try again', 'logicweft-meals' ),
			'save'                   => __( 'Save', 'logicweft-meals' ),
			'saveFailed'             => __( 'Not saved', 'logicweft-meals' ),
			'search'                 => __( 'Search', 'logicweft-meals' ),
			'sortOrder'              => __( 'Order', 'logicweft-meals' ),
			'status'                 => __( 'Status', 'logicweft-meals' ),
			'time'                   => __( 'Time', 'logicweft-meals' ),
			'today'                  => __( 'Today', 'logicweft-meals' ),
			'zeroNoLimit'            => __( '0 means no limit.', 'logicweft-meals' ),
			// Plans.
			'addPlan'                => __( 'Add a meal plan', 'logicweft-meals' ),
			/* translators: %s: time zone name */
			'atTime'                 => __( 'At (%s)', 'logicweft-meals' ),
			'closedToNew'            => __( 'Closed to new customers', 'logicweft-meals' ),
			'cutoff'                 => __( 'Cut-off', 'logicweft-meals' ),
			'cutoffHint'             => __( 'Once a week: before the week\'s first delivery. Before each delivery: tiffin-style, skip tomorrow until tonight.', 'logicweft-meals' ),
			'cutoff_delivery'        => __( 'Before each delivery', 'logicweft-meals' ),
			'cutoff_week'            => __( 'Once a week', 'logicweft-meals' ),
			'cycle'                  => __( 'Billing cycle', 'logicweft-meals' ),
			'cycle_month'            => __( 'Monthly', 'logicweft-meals' ),
			'cycle_week'             => __( 'Weekly', 'logicweft-meals' ),
			'daysBefore'             => __( 'Days before', 'logicweft-meals' ),
			'defaultRule'            => __( 'Meals not picked by the cut-off', 'logicweft-meals' ),
			'deliveryDays'           => __( 'Delivery days', 'logicweft-meals' ),
			'deliveryValue'          => __( 'Value of one delivery', 'logicweft-meals' ),
			'deliveryValueHint'      => __( 'What a skipped delivery is worth. Leave empty to use the cycle price divided by its deliveries.', 'logicweft-meals' ),
			'editProduct'            => __( 'Edit product', 'logicweft-meals' ),
			'editRules'              => __( 'Edit rules', 'logicweft-meals' ),
			'extras'                 => __( 'Offer paid extras', 'logicweft-meals' ),
			'extrasHint'             => __( 'Dishes marked as extras on the menu can be added at their own price.', 'logicweft-meals' ),
			'firstDelivery'          => __( 'First delivery for a new customer', 'logicweft-meals' ),
			'kind'                   => __( 'Kind', 'logicweft-meals' ),
			'kindHint'               => __( 'Choose your own: customers pick from the week\'s menu. Fixed: the menu is what everyone gets.', 'logicweft-meals' ),
			'kind_choose'            => __( 'Choose your own', 'logicweft-meals' ),
			'kind_fixed'             => __( 'Fixed menu', 'logicweft-meals' ),
			/* translators: %d: number of meals */
			'mealsEach'              => __( '%d per delivery', 'logicweft-meals' ),
			'mealsPerDelivery'       => __( 'Meals per delivery', 'logicweft-meals' ),
			'noPlans'                => __( 'No meal plans yet. Add a product and choose the type Meal plan.', 'logicweft-meals' ),
			'noRulesYet'             => __( 'Rules not saved yet', 'logicweft-meals' ),
			'plan'                   => __( 'Plan', 'logicweft-meals' ),
			'planActive'             => __( 'Open to new customers', 'logicweft-meals' ),
			'planActiveHint'         => __( 'Untick to stop new subscriptions; current subscribers keep the plan.', 'logicweft-meals' ),
			'planMenus'              => __( 'Menus', 'logicweft-meals' ),
			'plansIntro'             => __( 'A meal plan is a WooCommerce product of the type Meal plan; its price is the price of one cycle. Set how it runs here or in the product\'s Meal plan tab.', 'logicweft-meals' ),
			'price'                  => __( 'Price', 'logicweft-meals' ),
			/* translators: %s: price */
			'pricePerMonth'          => __( '%s a month', 'logicweft-meals' ),
			/* translators: %s: price */
			'pricePerWeek'           => __( '%s a week', 'logicweft-meals' ),
			'rule_chef'              => __( 'Chef\'s choice', 'logicweft-meals' ),
			'rule_repeat'            => __( 'Repeat last week\'s picks', 'logicweft-meals' ),
			'rules'                  => __( 'Rules', 'logicweft-meals' ),
			/* translators: %s: plan name */
			'rulesFor'               => __( 'Rules for %s', 'logicweft-meals' ),
			'rulesSaved'             => __( 'Rules saved.', 'logicweft-meals' ),
			/* translators: %s: date */
			'rulesSavedFrom'         => __( 'Rules saved. Current subscribers get them from their next cycle (the first starts %s).', 'logicweft-meals' ),
			'saveRules'              => __( 'Save rules', 'logicweft-meals' ),
			'skipPolicy'             => __( 'A skipped delivery', 'logicweft-meals' ),
			'skip_credit'            => __( 'Add it to the customer\'s credit', 'logicweft-meals' ),
			'skip_reduce'            => __( 'Take it off the next order', 'logicweft-meals' ),
			// Menu planner.
			'addDish'                => __( 'Add dish', 'logicweft-meals' ),
			'addMeal'                => __( 'Add a meal', 'logicweft-meals' ),
			'chefsChoice'            => __( 'Chef\'s choice (rank)', 'logicweft-meals' ),
			/* translators: %s: dish name */
			'chefsChoiceFor'         => __( 'Chef\'s choice: %s', 'logicweft-meals' ),
			'chooseDish'             => __( 'Choose a dish…', 'logicweft-meals' ),
			/* translators: %s: why the day is closed */
			'closedBecause'          => __( 'Closed: %s', 'logicweft-meals' ),
			'confirmCopy'            => __( 'Replace this week\'s dishes with last week\'s?', 'logicweft-meals' ),
			'copyLastWeek'           => __( 'Copy last week', 'logicweft-meals' ),
			'createFromLastWeek'     => __( 'Create from last week', 'logicweft-meals' ),
			'createMenu'             => __( 'Create menu', 'logicweft-meals' ),
			/* translators: %s: date and time */
			'cutoffAt'               => __( 'Cut-off %s', 'logicweft-meals' ),
			'dish'                   => __( 'Dish', 'logicweft-meals' ),
			'draft'                  => __( 'Draft', 'logicweft-meals' ),
			'everyDeliveryDay'       => __( 'Every delivery day', 'logicweft-meals' ),
			'menuCopied'             => __( 'Last week\'s dishes copied. Check them, then publish.', 'logicweft-meals' ),
			'menuCreated'            => __( 'Menu created.', 'logicweft-meals' ),
			/* translators: %s: list of days */
			'menuIncomplete'         => __( 'Add an included dish for: %s.', 'logicweft-meals' ),
			'menuPublished'          => __( 'Menu published. Customers see it now.', 'logicweft-meals' ),
			'menuSaved'              => __( 'Menu saved.', 'logicweft-meals' ),
			/* translators: %s: dish name */
			'moveDown'               => __( 'Move %s down', 'logicweft-meals' ),
			/* translators: %s: dish name */
			'moveUp'                 => __( 'Move %s up', 'logicweft-meals' ),
			'noDishes'               => __( 'No dishes yet. Add dishes below, or copy last week.', 'logicweft-meals' ),
			'noMeals'                => __( 'No meals found.', 'logicweft-meals' ),
			'noMenu'                 => __( 'No menu', 'logicweft-meals' ),
			'noPlansForMenus'        => __( 'Add a meal plan first; each plan has its own weekly menu.', 'logicweft-meals' ),
			/* translators: %s: food preferences */
			'notFor'                 => __( 'not for %s', 'logicweft-meals' ),
			'offeredOn'              => __( 'Offered on', 'logicweft-meals' ),
			/* translators: %s: dish name */
			'offeredOnFor'           => __( 'Day %s is offered on', 'logicweft-meals' ),
			'paidExtra'              => __( 'Paid extra', 'logicweft-meals' ),
			/* translators: %s: dish name */
			'paidExtraFor'           => __( 'Paid extra: %s', 'logicweft-meals' ),
			/* translators: 1: meals taken, 2: meals the kitchen can make */
			'placesTaken'            => __( '%1$d of %2$d meals taken', 'logicweft-meals' ),
			'publish'                => __( 'Publish', 'logicweft-meals' ),
			'publishAgain'           => __( 'Publish changes', 'logicweft-meals' ),
			'published'              => __( 'Published', 'logicweft-meals' ),
			/* translators: %s: date and time */
			'publishedAt'            => __( 'Published %s', 'logicweft-meals' ),
			/* translators: %s: dish name */
			'rankFor'                => __( 'Rank of %s', 'logicweft-meals' ),
			'saveMenu'               => __( 'Save menu', 'logicweft-meals' ),
			'searchMeals'            => __( 'Search meals', 'logicweft-meals' ),
			'thisWeek'               => __( 'This week', 'logicweft-meals' ),
			'unsavedMenu'            => __( 'Unsaved changes. Save the menu before you publish.', 'logicweft-meals' ),
			/* translators: %s: the date the week starts */
			'weekOf'                 => __( 'Week of %s', 'logicweft-meals' ),
			// Kitchen days.
			/* translators: %s: date. */
			'closeDay'               => __( 'Close %s', 'logicweft-meals' ),
			'closedDay'              => __( 'Closed', 'logicweft-meals' ),
			/* translators: %s: day */
			'daySaved'               => __( '%s saved.', 'logicweft-meals' ),
			/* translators: %s: meals per day from settings, or "No limit" */
			'kitchenIntro'           => __( 'Meals the kitchen can make each day (the default is %s, in Settings → Kitchen), and days it is closed, such as public holidays. Nothing is delivered on a closed day.', 'logicweft-meals' ),
			'mealsPerDay'            => __( 'Meals (0 = no limit)', 'logicweft-meals' ),
			/* translators: %s: day */
			'mealsOn'                => __( 'Meals on %s', 'logicweft-meals' ),
			/* translators: %s: day */
			'reasonFor'              => __( 'Why %s is closed', 'logicweft-meals' ),
			'taken'                  => __( 'Taken', 'logicweft-meals' ),
			// Zones.
			'addZone'                => __( 'Add a zone', 'logicweft-meals' ),
			/* translators: %d: how many more are not shown. */
			'andMore'                => __( 'and %d more', 'logicweft-meals' ),
			/* translators: %s: entries that are not postcodes */
			'badPostcodes'           => __( 'These are not postcodes: %s', 'logicweft-meals' ),
			/* translators: %s: zone name */
			'confirmDeleteZone'      => __( 'Delete the zone %s?', 'logicweft-meals' ),
			'editZone'               => __( 'Edit zone', 'logicweft-meals' ),
			'noZones'                => __( 'No delivery zones yet. Customers can subscribe only where a zone covers their postcode.', 'logicweft-meals' ),
			'postcodes'              => __( 'Postcodes', 'logicweft-meals' ),
			'postcodesHint'          => __( 'One per line. Use SW1* for every postcode starting SW1 and 560001...560099 for a range.', 'logicweft-meals' ),
			'saveZone'               => __( 'Save zone', 'logicweft-meals' ),
			'zoneActive'             => __( 'Use this zone', 'logicweft-meals' ),
			'zoneDeleted'            => __( 'Zone deleted.', 'logicweft-meals' ),
			/* translators: %s: currency symbol */
			'zoneFee'                => __( 'Fee per delivery (%s)', 'logicweft-meals' ),
			'zoneFeeShort'           => __( 'Fee per delivery', 'logicweft-meals' ),
			/* translators: %s: currency symbol */
			'zoneMinimum'            => __( 'Minimum per cycle (%s)', 'logicweft-meals' ),
			'zoneMinimumHint'        => __( '0 means no minimum.', 'logicweft-meals' ),
			'zoneMinimumShort'       => __( 'Minimum per cycle', 'logicweft-meals' ),
			'zoneName'               => __( 'Zone name', 'logicweft-meals' ),
			'zoneOrderHint'          => __( 'When zones overlap, the first one in this order wins.', 'logicweft-meals' ),
			'zoneSaved'              => __( 'Zone saved.', 'logicweft-meals' ),
			'zonesIntro'             => __( 'Where you deliver. A customer\'s postcode is matched to the first zone that covers it; its fee is charged per delivery.', 'logicweft-meals' ),
			// Slots.
			'addSlot'                => __( 'Add a slot', 'logicweft-meals' ),
			/* translators: %s: slot name */
			'confirmDeleteSlot'      => __( 'Delete the slot %s?', 'logicweft-meals' ),
			'editSlot'               => __( 'Edit slot', 'logicweft-meals' ),
			'ends'                   => __( 'Ends', 'logicweft-meals' ),
			'noSlots'                => __( 'No delivery slots yet.', 'logicweft-meals' ),
			'saveSlot'               => __( 'Save slot', 'logicweft-meals' ),
			'slotActive'             => __( 'Offer this slot', 'logicweft-meals' ),
			'slotActiveHint'         => __( 'Untick to stop new customers choosing it; current subscribers keep it.', 'logicweft-meals' ),
			'slotCapacity'           => __( 'Deliveries per day', 'logicweft-meals' ),
			'slotDays'               => __( 'Days', 'logicweft-meals' ),
			'slotDeleted'            => __( 'Slot deleted.', 'logicweft-meals' ),
			'slotLabel'              => __( 'Name', 'logicweft-meals' ),
			'slotLabelHint'          => __( 'Shown to customers, for example Lunch 12:00–13:30.', 'logicweft-meals' ),
			'slotSaved'              => __( 'Slot saved.', 'logicweft-meals' ),
			/* translators: %s: time zone name */
			'slotsIntro'             => __( 'Delivery windows customers choose once for their subscription. Times are in %s.', 'logicweft-meals' ),
			'starts'                 => __( 'Starts', 'logicweft-meals' ),
			// Settings.
			'noSettings'             => __( 'No settings in this tab.', 'logicweft-meals' ),
			'saveSettings'           => __( 'Save settings', 'logicweft-meals' ),
			'settingsSaved'          => __( 'Settings saved.', 'logicweft-meals' ),
			'settingsTabs'           => __( 'Settings sections', 'logicweft-meals' ),
			/* translators: %d: number of changed settings */
			'unsaved'                => __( '%d unsaved changes', 'logicweft-meals' ),
		);
	}
}
