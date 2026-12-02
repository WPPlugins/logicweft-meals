// Writes src/Operator/Words.php from src/words.ts (`pnpm words`). Every placeholder needs a translators note in ABOUT.
import { readFileSync, writeFileSync } from 'node:fs';

const text = readFileSync('src/words.ts', 'utf8');
const body = text.slice(text.indexOf('= {') + 3, text.lastIndexOf('} as const'));
const entries = [];
for (const line of body.split('\n')) {
  const m = line.match(/^\s+([A-Za-z0-9]+): '((?:[^'\\]|\\.)*)',$/);
  if (m) entries.push([m[1], m[2].replace(/\\'/g, "'")]);
}
const ABOUT = {
  pendingSync: ['number of changes'], synced: ['number of changes'], syncDropped: ['number of changes'],
  meals: ['number of meals'], deliveriesCount: ['number of deliveries'],
  slotProgress: ['boxes packed', 'boxes out', 'boxes delivered', 'boxes in all'], failedCount: ['number of deliveries'],
  paymentsDue: ['number of cycles'], paymentsOverdue: ['number of cycles'], newSubscribers: ['number of subscribers'],
  cancelledSubscribers: ['number of subscribers'], alertNoFit: ['number of deliveries'], alertKitchenFull: ['number of deliveries'],
  alertSlotFull: ['number of deliveries'], alertPaymentsOverdue: ['number of cycles'], ofWhich: ['number of boxes', 'food preference, e.g. "No nuts"'],
  frozenAt: ['date and time'], frozenQty: ['number of meals'], adjustment: ['change, e.g. "+3"'], packedOf: ['boxes packed', 'boxes in all'],
  stop: ['stop number'], cashDue: ['amount'], cashCollected: ['amount'], delivered: ['customer name'], failed: ['customer name'],
  stateSaved: ['customer name'], pageOf: ['page number', 'number of pages'], subscriberTitle: ['subscription number'],
  pendingPlan: ['plan name'], paused: ['first day', 'last day'], due: ['amount'], cycleRow: ['cycle number', 'first day', 'last day'],
  order: ['order number'], dcHeading: ['date'], dcClosed: ['date'], cashMissing: ['number of deliveries'],
  paymentsReceived: ['number of payments', 'amount'], paymentsOutstanding: ['number of cycles', 'amount', 'number overdue'],
  chkOpenDeliveries: ['number of deliveries'], chkFailedDeliveries: ['number of deliveries'], chkCashMissing: ['number of deliveries'],
  chkCashOut: ['number of deliveries'], chkCashDifference: ['number of people'], carryOver: ['date'], signedInAs: ['user name and role'],
  signOutPending: ['number of changes'], version: ['version number'],
};
const lines = entries.map(([key, value]) => {
  const ph = [...value.matchAll(/%(?:(\d+)\$)?([sd])/g)];
  let note = null;
  if (ph.length > 0) {
    const about = ABOUT[key];
    if (!about) throw new Error(`No translators note for ${key}`);
    note = ph.length === 1 ? `/* translators: %${ph[0][2]}: ${about[0]}. */` : `/* translators: ${ph.map((p, i) => `${p[1] ?? i + 1}: ${about[i]}`).join(', ')}. */`;
  }
  const php = value.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
  const row = `\t\t\t'${key}' => __( '${php}', 'logicweft-meals' ),`;
  return note ? `\t\t\t${note}\n${row}` : row;
});
writeFileSync('../../src/Operator/Words.php', `<?php
/**
 * The Operator App's words, translated.
 *
 * @package LogicWeft\\Meals
 */

declare(strict_types=1);

namespace LogicWeft\\Meals\\Operator;

/**
 * Same keys and English text as apps/operator/src/words.ts (written by \`pnpm words\`; a Vitest test keeps them in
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
${lines.join('\n')}
		);
	}
}
`);
