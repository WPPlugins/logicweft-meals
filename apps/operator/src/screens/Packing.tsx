import { Alert, Badge, Button } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { can, t, type Config } from '../config';
import { useApp, usePending, useRegistry, useResource } from '../context';
import { bySlot, withDelivery } from '../deliveries';
import type { DeliveryAction, PrintAction } from '../registry';
import type { PackingResponse, StaffDelivery } from '../types';
import { ConflictAlert, DateField, FlagBadges, LoadState, StateBadge } from '../ui/bits';
import { runChange } from '../ui/change';
import { useNotice } from '../ui/notice';
import { PrintButton } from '../ui/PrintButton';

/** The meals of a box, extras marked. */
export function MealList({ config, delivery }: { config: Config; delivery: StaffDelivery }) {
  return (
    <ul className="lwmeals-op-meals">
      {delivery.meals.map((m) => (
        <li key={`${m.meal_id}-${m.extra ? 'x' : 'm'}`} className="lwmeals-op-line-item">
          <span className="lwmeals-body-strong lwmeals-tnum">{m.qty} ×</span>
          <span className="lwmeals-op-line">{m.name}</span>
          {m.extra && <Badge tone="info-soft">{t(config, 'extra')}</Badge>}
        </li>
      ))}
    </ul>
  );
}

/** Add-on buttons on a delivery card. */
export function DeliveryActions({ config, delivery, actions, reload }: { config: Config; delivery: StaffDelivery; actions: DeliveryAction[]; reload: () => void }) {
  const notify = useNotice();
  const visible = actions.filter((a) => (!a.capability || can(config, a.capability)) && (!a.when || a.when(delivery)));
  return (
    <>
      {visible.map((a) => (
        <Button
          key={a.id}
          variant="secondary"
          size="staff"
          onClick={() =>
            void Promise.resolve(a.run(delivery, { reload })).then((out) => {
              if (out && out.message) notify(out.message);
            })
          }
        >
          {a.label}
        </Button>
      ))}
    </>
  );
}

/**
 * Packing (packer, manager): the day's boxes grouped by slot, each with its meals and preference flags; tick to mark
 * packed (queued offline), print bag slips with a QR code per box.
 */
export default function Packing(_props: ScreenProps) {
  const { config, queue, registry } = useApp();
  const notify = useNotice();
  const pending = usePending(queue);
  const query = new URLSearchParams(window.location.search);
  const [date, setDate] = useState(/^\d{4}-\d{2}-\d{2}$/.test(query.get('date') ?? '') ? (query.get('date') as string) : config.today);
  const [slot, setSlot] = useState<string>(query.get('slot') ?? '');
  const [conflict, setConflict] = useState(false);
  const actions = useRegistry<DeliveryAction>(registry, (r) => r.deliveryActions());
  const prints = useRegistry<PrintAction>(registry, (r) => r.printActions()).filter((p) => !p.capability || can(config, p.capability));
  const list = useResource<PackingResponse>(`${ns('ops/packing')}?date=${date}${slot !== '' ? `&slot=${slot}` : ''}`);

  if (!list.data) return <LoadState config={config} error={list.error} onRetry={list.reload} />;
  const data = list.data;
  const replace = (card: StaffDelivery) => list.set({ ...data, deliveries: withDelivery(data.deliveries, card) });

  const toggle = async (d: StaffDelivery) => {
    const to = d.state === 'scheduled' ? 'packed' : 'scheduled';
    const result = await runChange(config, () => queue.state(d.id, to, d.version));
    if (result.kind === 'done') replace(result.delivery);
    else if (result.kind === 'queued') {
      replace({ ...d, state: to });
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      replace(result.delivery);
      setConflict(true);
    } else notify(result.message, 'danger');
  };

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-pack-title">
      <header className="lwmeals-op-head lwmeals-op-head--row">
        <h1 id="lwmeals-pack-title" className="lwmeals-title">{t(config, 'packingTitle')}</h1>
        <div className="lwmeals-op-toolbar">
          <DateField label={t(config, 'dateLabel')} value={date} onChange={setDate} />
          <label className="lwmeals-op-date">
            <span className="lwmeals-label">{t(config, 'slot')}</span>
            <select className="lwmeals-input" value={slot} onChange={(e) => setSlot(e.target.value)}>
              <option value="">{t(config, 'allSlots')}</option>
              {data.slots.map((s) => (
                <option key={s.slot?.id ?? 0} value={String(s.slot?.id ?? 0)}>
                  {(s.slot?.label ?? t(config, 'noSlot')) + ' · ' + t(config, 'packedOf', s.packed, s.total)}
                </option>
              ))}
            </select>
          </label>
          <PrintButton label={t(config, 'printSlips')} params={{ kind: 'slips', date, slot }} />
          {prints.map((p) => (
            <Button key={p.id} variant="secondary" size="staff" onClick={() => p.run({ screen: 'packing', date, slot: slot === '' ? null : Number(slot), ids: data.deliveries.map((d) => d.id) })}>
              {p.label}
            </Button>
          ))}
        </div>
      </header>
      {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}
      {data.deliveries.length === 0 && <Alert tone="neutral" title={t(config, 'nothingToPack')} />}
      {bySlot(data.deliveries).map((group) => (
        <section key={group.key} className="lwmeals-op-stack" aria-label={group.slot?.label ?? t(config, 'noSlot')}>
          <h2 className="lwmeals-heading">
            {group.slot?.label ?? t(config, 'noSlot')} · {t(config, 'packedOf', group.packed, group.deliveries.length)}
          </h2>
          <ul className="lwmeals-op-list lwmeals-op-boxes">
            {group.deliveries.map((d) => {
              const ticked = d.state !== 'scheduled';
              const locked = d.state !== 'scheduled' && d.state !== 'packed';
              return (
                <li key={d.id} className="lwmeals-card lwmeals-op-box" data-state={d.state}>
                  <div className="lwmeals-op-box__head">
                    <label className="lwmeals-op-check">
                      <input type="checkbox" checked={ticked} disabled={locked} onChange={() => void toggle(d)} />
                      <span className="lwmeals-body-strong">{d.customer.name}</span>
                    </label>
                    <StateBadge config={config} state={d.state} />
                    {pending.has(d.id) && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
                    <FlagBadges config={config} flags={d.flags} />
                  </div>
                  <MealList config={config} delivery={d} />
                  {d.preferences.length > 0 && (
                    <p className="lwmeals-op-prefs">
                      <span className="lwmeals-label">{t(config, 'preferences')}: </span>
                      {d.preferences.map((p) => <Badge key={p.key} tone="warn">{p.label}</Badge>)}
                    </p>
                  )}
                  {d.note && <p className="lwmeals-small"><span className="lwmeals-label">{t(config, 'note')}: </span>{d.note}</p>}
                  <div className="lwmeals-op-actions">
                    <PrintButton label={t(config, 'printSlip')} params={{ kind: 'slips', date, ids: String(d.id) }} variant="ghost" />
                    <DeliveryActions config={config} delivery={d} actions={actions} reload={list.reload} />
                  </div>
                </li>
              );
            })}
          </ul>
        </section>
      ))}
    </section>
  );
}
