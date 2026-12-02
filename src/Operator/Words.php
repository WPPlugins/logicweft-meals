<?php
/**
 * The Operator App's words, translated.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

/**
 * Same keys and English text as apps/operator/src/words.ts (written by `pnpm words`; a Vitest test keeps them in
 * step). Built in the user's locale and sent in the config, so the app needs no JavaScript translation files.
 */
final class Words {

	/**
	 * Every word, by key.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'screens'              => __( 'Screens', 'logicweft-meals' ),
			'noPermission'         => __( 'You cannot open this screen', 'logicweft-meals' ),
			'noPermissionText'     => __( 'Your role does not include it. Pick a screen below or ask the business owner.', 'logicweft-meals' ),
			'loading'              => __( 'Loading…', 'logicweft-meals' ),
			'loadError'            => __( 'This could not be loaded', 'logicweft-meals' ),
			'retry'                => __( 'Try again', 'logicweft-meals' ),
			'offline'              => __( 'Offline', 'logicweft-meals' ),
			'offlineBanner'        => __( 'You are offline. Packing ticks, deliveries and failed deliveries are saved on this device and sent when the connection returns. Changes to subscribers and the route order need a connection.', 'logicweft-meals' ),
			/* translators: %d: number of changes. */
			'pendingSync'          => __( 'Pending sync: %d', 'logicweft-meals' ),
			'pendingRow'           => __( 'Pending sync', 'logicweft-meals' ),
			/* translators: %d: number of changes. */
			'synced'               => __( 'Changes synced: %d', 'logicweft-meals' ),
			/* translators: %d: number of changes. */
			'syncDropped'          => __( 'Changes not synced because someone else changed the delivery: %d. Check the list.', 'logicweft-meals' ),
			'conflict'             => __( 'Someone else changed this', 'logicweft-meals' ),
			'conflictText'         => __( 'The latest state is shown. Check it and try again.', 'logicweft-meals' ),
			'actionFailed'         => __( 'That change was not saved', 'logicweft-meals' ),
			'needsConnection'      => __( 'This needs a connection. Try again when you are back online.', 'logicweft-meals' ),
			'savedOffline'         => __( 'Saved on this device. It will sync when the connection returns.', 'logicweft-meals' ),
			'back'                 => __( 'Back', 'logicweft-meals' ),
			'close'                => __( 'Close', 'logicweft-meals' ),
			'cancel'               => __( 'Cancel', 'logicweft-meals' ),
			'save'                 => __( 'Save', 'logicweft-meals' ),
			'search'               => __( 'Search', 'logicweft-meals' ),
			'print'                => __( 'Print', 'logicweft-meals' ),
			'dateLabel'            => __( 'Day', 'logicweft-meals' ),
			'weekLabel'            => __( 'Week', 'logicweft-meals' ),
			'dayView'              => __( 'Day', 'logicweft-meals' ),
			'weekView'             => __( 'Week', 'logicweft-meals' ),
			'previous'             => __( 'Previous', 'logicweft-meals' ),
			'next'                 => __( 'Next', 'logicweft-meals' ),
			'allSlots'             => __( 'All slots', 'logicweft-meals' ),
			'noSlot'               => __( 'No slot', 'logicweft-meals' ),
			/* translators: %d: number of meals. */
			'meals'                => __( 'Meals: %d', 'logicweft-meals' ),
			'mealsLabel'           => __( 'Meals', 'logicweft-meals' ),
			'stScheduled'          => __( 'To pack', 'logicweft-meals' ),
			'stSkipped'            => __( 'Skipped', 'logicweft-meals' ),
			'stPacked'             => __( 'Packed', 'logicweft-meals' ),
			'stOut'                => __( 'Out for delivery', 'logicweft-meals' ),
			'stDelivered'          => __( 'Delivered', 'logicweft-meals' ),
			'stFailed'             => __( 'Delivery failed', 'logicweft-meals' ),
			'stCancelled'          => __( 'Cancelled', 'logicweft-meals' ),
			'flagNoFit'            => __( 'No dish fits', 'logicweft-meals' ),
			'flagSlotFull'         => __( 'Slot full', 'logicweft-meals' ),
			'flagKitchenFull'      => __( 'Kitchen full', 'logicweft-meals' ),
			'flagAdjusted'         => __( 'Changed after the cut-off', 'logicweft-meals' ),
			'extra'                => __( 'Extra', 'logicweft-meals' ),
			'todayTitle'           => __( 'Today', 'logicweft-meals' ),
			'deliveriesToday'      => __( 'Deliveries', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'deliveriesCount'      => __( 'Deliveries: %d', 'logicweft-meals' ),
			/* translators: 1: boxes packed, 2: boxes out, 3: boxes delivered, 4: boxes in all. */
			'slotProgress'         => __( '%1$d packed, %2$d out, %3$d delivered of %4$d', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'failedCount'          => __( 'Failed: %d', 'logicweft-meals' ),
			'mealsToCook'          => __( 'Meals to cook', 'logicweft-meals' ),
			'noMealsToday'         => __( 'Nothing to cook for this day.', 'logicweft-meals' ),
			'noDeliveriesToday'    => __( 'No deliveries for this day.', 'logicweft-meals' ),
			'paymentsTitle'        => __( 'Payments', 'logicweft-meals' ),
			/* translators: %d: number of cycles. */
			'paymentsDue'          => __( 'Waiting for payment: %d', 'logicweft-meals' ),
			/* translators: %d: number of cycles. */
			'paymentsOverdue'      => __( 'Overdue: %d', 'logicweft-meals' ),
			'amountDue'            => __( 'Amount due', 'logicweft-meals' ),
			'subscribersTitle'     => __( 'Subscribers', 'logicweft-meals' ),
			/* translators: %d: number of subscribers. */
			'newSubscribers'       => __( 'New today: %d', 'logicweft-meals' ),
			/* translators: %d: number of subscribers. */
			'cancelledSubscribers' => __( 'Cancelled today: %d', 'logicweft-meals' ),
			'alerts'               => __( 'Alerts', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'alertNoFit'           => __( 'Deliveries where no dish fits the preferences: %d', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'alertKitchenFull'     => __( 'Deliveries flagged kitchen full: %d', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'alertSlotFull'        => __( 'Deliveries flagged slot full: %d', 'logicweft-meals' ),
			/* translators: %d: number of cycles. */
			'alertPaymentsOverdue' => __( 'Cycle payments overdue: %d', 'logicweft-meals' ),
			'alertDayNotClosed'    => __( 'A day is not closed yet', 'logicweft-meals' ),
			'dayIsClosed'          => __( 'This day is closed', 'logicweft-meals' ),
			'open'                 => __( 'Open', 'logicweft-meals' ),
			'productionTitle'      => __( 'Production', 'logicweft-meals' ),
			'dish'                 => __( 'Dish', 'logicweft-meals' ),
			'qty'                  => __( 'Qty', 'logicweft-meals' ),
			/* translators: 1: number of boxes, 2: food preference, e.g. "No nuts". */
			'ofWhich'              => __( 'of which %1$d %2$s', 'logicweft-meals' ),
			/* translators: %s: date and time. */
			'frozenAt'             => __( 'Frozen at the cut-off: %s', 'logicweft-meals' ),
			'notFrozen'            => __( 'Live totals: the cut-off has not passed yet.', 'logicweft-meals' ),
			/* translators: %d: number of meals. */
			'frozenQty'            => __( 'At the cut-off: %d', 'logicweft-meals' ),
			/* translators: %s: change, e.g. "+3". */
			'adjustment'           => __( 'Since the cut-off: %s', 'logicweft-meals' ),
			'weekTotals'           => __( 'Week totals', 'logicweft-meals' ),
			'nothingToCook'        => __( 'Nothing to cook for these days.', 'logicweft-meals' ),
			'printPrepSheet'       => __( 'Print prep sheet', 'logicweft-meals' ),
			'packingTitle'         => __( 'Packing', 'logicweft-meals' ),
			/* translators: 1: boxes packed, 2: boxes in all. */
			'packedOf'             => __( '%1$d of %2$d packed', 'logicweft-meals' ),
			'markPacked'           => __( 'Packed', 'logicweft-meals' ),
			'unpack'               => __( 'Not packed', 'logicweft-meals' ),
			'printSlips'           => __( 'Print bag slips', 'logicweft-meals' ),
			'printSlip'            => __( 'Print slip', 'logicweft-meals' ),
			'nothingToPack'        => __( 'No boxes for this slot.', 'logicweft-meals' ),
			'preferences'          => __( 'Preferences', 'logicweft-meals' ),
			'note'                 => __( 'Note', 'logicweft-meals' ),
			'routesTitle'          => __( 'Routes', 'logicweft-meals' ),
			/* translators: %d: stop number. */
			'stop'                 => __( 'Stop %d', 'logicweft-meals' ),
			'call'                 => __( 'Call', 'logicweft-meals' ),
			'navigate'             => __( 'Navigate', 'logicweft-meals' ),
			'takeOut'              => __( 'Out for delivery', 'logicweft-meals' ),
			'startRoute'           => __( 'Take out every packed box', 'logicweft-meals' ),
			'markDelivered'        => __( 'Delivered', 'logicweft-meals' ),
			'markFailed'           => __( 'Failed', 'logicweft-meals' ),
			/* translators: %s: amount. */
			'cashDue'              => __( 'Collect %s in cash', 'logicweft-meals' ),
			/* translators: %s: amount. */
			'cashCollected'        => __( 'Cash collected: %s', 'logicweft-meals' ),
			'cashAmount'           => __( 'Cash collected', 'logicweft-meals' ),
			'confirmDelivered'     => __( 'Confirm delivered', 'logicweft-meals' ),
			'confirmFailed'        => __( 'Confirm failed', 'logicweft-meals' ),
			'failReason'           => __( 'Why did it fail?', 'logicweft-meals' ),
			'failNobodyHome'       => __( 'Nobody home', 'logicweft-meals' ),
			'failWrongAddress'     => __( 'Wrong address', 'logicweft-meals' ),
			'failRefused'          => __( 'Refused', 'logicweft-meals' ),
			'failOther'            => __( 'Other', 'logicweft-meals' ),
			'reason'               => __( 'Reason', 'logicweft-meals' ),
			/* translators: %s: customer name. */
			'delivered'            => __( 'Delivered: %s', 'logicweft-meals' ),
			/* translators: %s: customer name. */
			'failed'               => __( 'Marked failed: %s', 'logicweft-meals' ),
			/* translators: %s: customer name. */
			'stateSaved'           => __( 'Saved: %s', 'logicweft-meals' ),
			'moveUp'               => __( 'Move up', 'logicweft-meals' ),
			'moveDown'             => __( 'Move down', 'logicweft-meals' ),
			'routeSaved'           => __( 'Route order saved', 'logicweft-meals' ),
			'routeOffline'         => __( 'Saving the route order needs a connection.', 'logicweft-meals' ),
			'noStops'              => __( 'No deliveries for this day.', 'logicweft-meals' ),
			'searchSubscribers'    => __( 'Name, email, phone or postcode', 'logicweft-meals' ),
			'allStates'            => __( 'Every state', 'logicweft-meals' ),
			'noSubscribers'        => __( 'No subscribers match.', 'logicweft-meals' ),
			/* translators: 1: page number, 2: number of pages. */
			'pageOf'               => __( 'Page %1$d of %2$d', 'logicweft-meals' ),
			/* translators: %d: subscription number. */
			'subscriberTitle'      => __( 'Subscriber #%d', 'logicweft-meals' ),
			'plan'                 => __( 'Plan', 'logicweft-meals' ),
			/* translators: %s: plan name. */
			'pendingPlan'          => __( 'From the next cycle: %s', 'logicweft-meals' ),
			'slot'                 => __( 'Slot', 'logicweft-meals' ),
			'zone'                 => __( 'Zone', 'logicweft-meals' ),
			'address'              => __( 'Address', 'logicweft-meals' ),
			/* translators: 1: first day, 2: last day. */
			'paused'               => __( 'Paused %1$s – %2$s', 'logicweft-meals' ),
			'credit'               => __( 'Credit', 'logicweft-meals' ),
			/* translators: %s: amount. */
			'due'                  => __( 'Payment due: %s', 'logicweft-meals' ),
			'upcoming'             => __( 'Upcoming deliveries', 'logicweft-meals' ),
			'noUpcoming'           => __( 'No deliveries written yet. Deliveries are written once a cycle is paid.', 'logicweft-meals' ),
			'cycles'               => __( 'Cycles', 'logicweft-meals' ),
			/* translators: 1: cycle number, 2: first day, 3: last day. */
			'cycleRow'             => __( 'Cycle %1$d: %2$s – %3$s', 'logicweft-meals' ),
			/* translators: %s: order number. */
			'order'                => __( 'Order #%s', 'logicweft-meals' ),
			'holds'                => __( 'Skips and pauses', 'logicweft-meals' ),
			'skip'                 => __( 'Skip', 'logicweft-meals' ),
			'pause'                => __( 'Pause', 'logicweft-meals' ),
			'history'              => __( 'History', 'logicweft-meals' ),
			'noHistory'            => __( 'No changes yet.', 'logicweft-meals' ),
			'staffNote'            => __( 'Staff note', 'logicweft-meals' ),
			'staffNoteHint'        => __( 'Shown to staff only.', 'logicweft-meals' ),
			'noteSaved'            => __( 'Note saved', 'logicweft-meals' ),
			'actions'              => __( 'Change on the customer’s behalf', 'logicweft-meals' ),
			'actSkip'              => __( 'Skip a day', 'logicweft-meals' ),
			'actUnskip'            => __( 'Undo a skip', 'logicweft-meals' ),
			'actPause'             => __( 'Pause', 'logicweft-meals' ),
			'actResume'            => __( 'Resume', 'logicweft-meals' ),
			'actCancel'            => __( 'Cancel subscription', 'logicweft-meals' ),
			'actMarkPaid'          => __( 'Mark paid', 'logicweft-meals' ),
			'actionDate'           => __( 'Day', 'logicweft-meals' ),
			'pauseFrom'            => __( 'From', 'logicweft-meals' ),
			'pauseUntil'           => __( 'Until', 'logicweft-meals' ),
			'cancelReason'         => __( 'Reason', 'logicweft-meals' ),
			'noReason'             => __( 'No reason given', 'logicweft-meals' ),
			'forceCapacity'        => __( 'Add even though the day is full', 'logicweft-meals' ),
			'changeSaved'          => __( 'Change saved', 'logicweft-meals' ),
			'markPaidNote'         => __( 'Note for the order (optional)', 'logicweft-meals' ),
			'customer'             => __( 'Customer', 'logicweft-meals' ),
			'email'                => __( 'Email', 'logicweft-meals' ),
			'phone'                => __( 'Phone', 'logicweft-meals' ),
			'sbPending'            => __( 'Pending', 'logicweft-meals' ),
			'sbActive'             => __( 'Active', 'logicweft-meals' ),
			'sbPaused'             => __( 'Paused', 'logicweft-meals' ),
			'sbPaymentDue'         => __( 'Payment due', 'logicweft-meals' ),
			'sbLapsed'             => __( 'Lapsed', 'logicweft-meals' ),
			'sbCancelled'          => __( 'Cancelled', 'logicweft-meals' ),
			/* translators: %s: date. */
			'dcHeading'            => __( 'Close %s', 'logicweft-meals' ),
			/* translators: %s: date. */
			'dcClosed'             => __( '%s is closed', 'logicweft-meals' ),
			'reportTitle'          => __( 'Day close report', 'logicweft-meals' ),
			'dcDeliveries'         => __( 'Deliveries', 'logicweft-meals' ),
			'dcDelivered'          => __( 'Delivered', 'logicweft-meals' ),
			'dcFailed'             => __( 'Failed', 'logicweft-meals' ),
			'dcOpen'               => __( 'Still open', 'logicweft-meals' ),
			'dcSkipped'            => __( 'Skipped', 'logicweft-meals' ),
			'cashTitle'            => __( 'Cash by person', 'logicweft-meals' ),
			'cashExpected'         => __( 'Expected', 'logicweft-meals' ),
			'cashCollectedLabel'   => __( 'Recorded', 'logicweft-meals' ),
			'cashCounted'          => __( 'Counted', 'logicweft-meals' ),
			'cashDifference'       => __( 'Difference', 'logicweft-meals' ),
			'cashBalanced'         => __( 'Cash balances for every person.', 'logicweft-meals' ),
			'cashNotBalanced'      => __( 'Cash does not balance yet.', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'cashMissing'          => __( 'Delivered with no cash recorded: %d', 'logicweft-meals' ),
			'cashNone'             => __( 'No cash on delivery this day.', 'logicweft-meals' ),
			'person'               => __( 'Person', 'logicweft-meals' ),
			/* translators: 1: number of payments, 2: amount. */
			'paymentsReceived'     => __( 'Cycle payments received: %1$d (%2$s)', 'logicweft-meals' ),
			/* translators: 1: number of cycles, 2: amount, 3: number overdue. */
			'paymentsOutstanding'  => __( 'Outstanding now: %1$d (%2$s), overdue %3$d', 'logicweft-meals' ),
			'beforeClosing'        => __( 'Before closing', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'chkOpenDeliveries'    => __( 'Deliveries still open: %d', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'chkFailedDeliveries'  => __( 'Failed deliveries: %d', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'chkCashMissing'       => __( 'Deliveries with no cash recorded: %d', 'logicweft-meals' ),
			/* translators: %d: number of deliveries. */
			'chkCashOut'           => __( 'Cash deliveries still out: %d', 'logicweft-meals' ),
			/* translators: %d: number of people. */
			'chkCashDifference'    => __( 'People whose counted cash differs: %d', 'logicweft-meals' ),
			/* translators: %s: date. */
			'carryOver'            => __( 'Note from %s', 'logicweft-meals' ),
			'notesLabel'           => __( 'Note for tomorrow', 'logicweft-meals' ),
			'notesHint'            => __( 'Shown when the next day is closed.', 'logicweft-meals' ),
			'closeDay'             => __( 'Close the day', 'logicweft-meals' ),
			'dayClosed'            => __( 'Day closed', 'logicweft-meals' ),
			'reopenReason'         => __( 'Reason for reopening', 'logicweft-meals' ),
			'reopenHint'           => __( 'Saved in the audit log.', 'logicweft-meals' ),
			'reopenDay'            => __( 'Reopen the day', 'logicweft-meals' ),
			'dayReopened'          => __( 'Day reopened', 'logicweft-meals' ),
			'dcOffline'            => __( 'Closing the day needs a connection.', 'logicweft-meals' ),
			'moreTitle'            => __( 'More', 'logicweft-meals' ),
			/* translators: %s: user name and role. */
			'signedInAs'           => __( 'Signed in as %s', 'logicweft-meals' ),
			'menuPlanner'          => __( 'Menu planner and settings', 'logicweft-meals' ),
			'menuPlannerHint'      => __( 'Plans, menus, kitchen days, zones and slots are set up in wp-admin.', 'logicweft-meals' ),
			'settings'             => __( 'Business settings', 'logicweft-meals' ),
			'signOut'              => __( 'Sign out', 'logicweft-meals' ),
			/* translators: %d: number of changes. */
			'signOutPending'       => __( 'Changes waiting to sync: %d. Signing out deletes them from this device.', 'logicweft-meals' ),
			/* translators: %s: version number. */
			'version'              => __( 'Version %s', 'logicweft-meals' ),
		);
	}
}
