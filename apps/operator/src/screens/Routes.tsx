import { Alert, Badge, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { t, type Config } from '../config';
import { useApp, usePending, useRegistry, useResource, useSend } from '../context';
import { mapsUrl, moveStop, needsCash, telUrl, validCash, withDelivery } from '../deliveries';
import type { DeliveryAction } from '../registry';
import type { RoutesResponse, StaffDelivery } from '../types';
import type { WordKey } from '../words';
import { ConflictAlert, DateField, errorText, FlagBadges, LoadState, StateBadge } from '../ui/bits';
import { runChange, type ChangeResult } from '../ui/change';
import { useNotice } from '../ui/notice';
import { DeliveryActions, MealList } from './Packing';

const REASONS: WordKey[] = ['failNobodyHome', 'failWrongAddress', 'failRefused', 'failOther'];

type Mode = { kind: 'delivered' | 'failed'; stop: StaffDelivery } | null;

/** The delivered (with cash) or failed (with a reason) form for one stop. */
function Finish({ config, mode, onDone, onCancel }: { config: Config; mode: NonNullable<Mode>; onDone: (result: ChangeResult) => void; onCancel: () => void }) {
  const { queue } = useApp();
  const { stop } = mode;
  const cash = needsCash(stop, config.cashOnDelivery);
  const [amount, setAmount] = useState(stop.cash_due?.amount ?? '');
  const [reason, setReason] = useState<WordKey>('failNobodyHome');
  const [other, setOther] = useState('');
  const [busy, setBusy] = useState(false);

  const submit = async () => {
    setBusy(true);
    const result =
      mode.kind === 'delivered'
        ? await runChange(config, () => queue.delivered(stop.id, stop.version, cash ? { cash: amount.trim().replace(',', '.') } : {}))
        : await runChange(config, () => queue.failed(stop.id, stop.version, reason === 'failOther' && other.trim() ? other.trim() : t(config, reason)));
    setBusy(false);
    onDone(result);
  };

  return (
    <div className="lwmeals-op-stack lwmeals-op-finish">
      {mode.kind === 'delivered' ? (
        <>
          {cash && stop.cash_due && (
            <Field label={t(config, 'cashAmount')} hint={t(config, 'cashDue', stop.cash_due.formatted)}>
              <input className="lwmeals-input" inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value.replace(/[^0-9.,]/g, ''))} />
            </Field>
          )}
          <Button size="staff" block disabled={busy || (cash && !validCash(amount))} onClick={() => void submit()}>
            {t(config, 'confirmDelivered')}
          </Button>
        </>
      ) : (
        <>
          <fieldset className="lwmeals-op-reasons">
            <legend className="lwmeals-label">{t(config, 'failReason')}</legend>
            {REASONS.map((r) => (
              <label key={r} className="lwmeals-op-check">
                <input type="radio" name={`reason-${stop.id}`} checked={reason === r} onChange={() => setReason(r)} /> {t(config, r)}
              </label>
            ))}
          </fieldset>
          {reason === 'failOther' && (
            <Field label={t(config, 'reason')}>
              <input className="lwmeals-input" maxLength={190} value={other} onChange={(e) => setOther(e.target.value)} />
            </Field>
          )}
          <Button variant="danger" size="staff" block disabled={busy || (reason === 'failOther' && !other.trim())} onClick={() => void submit()}>
            {t(config, 'confirmFailed')}
          </Button>
        </>
      )}
      <Button variant="ghost" size="staff" block onClick={onCancel}>
        {t(config, 'cancel')}
      </Button>
    </div>
  );
}

/**
 * Routes (driver, manager): the day's stops in manual order (move up or down, saved for the day; needs a connection),
 * call (`tel:`) or navigate (the device's maps app, only on tap), take a packed box out, mark it delivered with the
 * cash collected or failed with a reason. Out, delivered and failed queue offline and sync later. Who marks a stop
 * delivered is recorded for day close's cash by person.
 */
export default function Routes(_props: ScreenProps) {
  const { config, queue, registry, online } = useApp();
  const notify = useNotice();
  const send = useSend();
  const pending = usePending(queue);
  const actions = useRegistry<DeliveryAction>(registry, (r) => r.deliveryActions());
  const [date, setDate] = useState(config.today);
  const route = useResource<RoutesResponse>(`${ns('ops/routes')}?date=${date}`);
  const [mode, setMode] = useState<Mode>(null);
  const [conflict, setConflict] = useState(false);
  const [saving, setSaving] = useState(false);

  if (!route.data) return <LoadState config={config} error={route.error} onRetry={route.reload} />;
  const data = route.data;
  const replace = (card: StaffDelivery) => route.set({ ...data, stops: withDelivery(data.stops, { ...card, seq: data.stops.find((s) => s.id === card.id)?.seq ?? 0 }) });

  const handle = (stop: StaffDelivery, result: ChangeResult, word: WordKey, optimistic: StaffDelivery['state']) => {
    setMode(null);
    if (result.kind === 'done') {
      replace(result.delivery);
      notify(t(config, word, stop.customer.name));
    } else if (result.kind === 'queued') {
      replace({ ...stop, state: optimistic });
      notify(t(config, 'savedOffline'), 'warn');
    } else if (result.kind === 'conflict') {
      replace(result.delivery);
      setConflict(true);
    } else {
      notify(result.message, 'danger');
    }
  };

  const takeOut = async (stop: StaffDelivery) => handle(stop, await runChange(config, () => queue.state(stop.id, 'out', stop.version)), 'stateSaved', 'out');

  const takeAllOut = async () => {
    for (const stop of data.stops.filter((s) => s.state === 'packed')) await takeOut(stop);
  };

  const reorder = async (id: number, by: -1 | 1) => {
    if (!online) {
      notify(t(config, 'routeOffline'), 'warn');
      return;
    }
    const order = moveStop(data.stops.map((s) => s.id), id, by);
    setSaving(true);
    try {
      route.set(await send<RoutesResponse>(ns('ops/routes'), { method: 'PUT', body: { date, order } }));
      notify(t(config, 'routeSaved'));
    } catch (error) {
      notify(errorText(config, error), 'danger');
    } finally {
      setSaving(false);
    }
  };

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-routes-title">
      <header className="lwmeals-op-head lwmeals-op-head--row">
        <h1 id="lwmeals-routes-title" className="lwmeals-title">{t(config, 'routesTitle')}</h1>
        <div className="lwmeals-op-toolbar">
          <DateField label={t(config, 'dateLabel')} value={date} onChange={setDate} />
          {data.stops.some((s) => s.state === 'packed') && (
            <Button size="staff" onClick={() => void takeAllOut()}>{t(config, 'startRoute')}</Button>
          )}
        </div>
      </header>
      {conflict && <ConflictAlert config={config} onDismiss={() => setConflict(false)} />}
      {data.stops.length === 0 ? (
        <Alert tone="neutral" title={t(config, 'noStops')} />
      ) : (
        <ol className="lwmeals-op-list">
          {data.stops.map((stop, index) => {
            const tel = telUrl(stop.phone ?? stop.customer.phone);
            const open = mode?.stop.id === stop.id ? mode : null;
            const done = stop.state === 'delivered';
            return (
              <li key={stop.id} className="lwmeals-card lwmeals-op-delivery" data-state={stop.state}>
                <div className="lwmeals-op-delivery__head">
                  <span className="lwmeals-op-pos lwmeals-tnum">{t(config, 'stop', stop.seq)}</span>
                  <span className="lwmeals-small lwmeals-muted">{stop.slot?.label}</span>
                  <StateBadge config={config} state={stop.state} />
                  {pending.has(stop.id) && <Badge tone="warn">{t(config, 'pendingRow')}</Badge>}
                  <FlagBadges config={config} flags={stop.flags} />
                </div>
                <div className="lwmeals-op-row__main">
                  <span className="lwmeals-body-strong">{stop.customer.name}</span>
                  {stop.address.lines.map((line) => <span key={line} className="lwmeals-op-line">{line}</span>)}
                </div>
                <MealList config={config} delivery={stop} />
                {stop.preferences.length > 0 && <p className="lwmeals-small">{stop.preferences.map((p) => p.label).join(' · ')}</p>}
                {stop.note && <p className="lwmeals-small"><span className="lwmeals-label">{t(config, 'note')}: </span>{stop.note}</p>}
                {stop.cash_due && !done && config.cashOnDelivery && <Alert tone="warn" title={t(config, 'cashDue', stop.cash_due.formatted)} />}
                {stop.cash_collected && <span className="lwmeals-small">{t(config, 'cashCollected', stop.cash_collected.formatted)}</span>}
                {stop.state === 'failed' && stop.fail_reason && <span className="lwmeals-small">{stop.fail_reason}</span>}
                <div className="lwmeals-op-actions">
                  {tel && (
                    <a className="lwmeals-btn lwmeals-btn--secondary lwmeals-btn--staff" href={tel}>
                      <span>{t(config, 'call')}</span>
                    </a>
                  )}
                  {stop.maps_query && (
                    <a className="lwmeals-btn lwmeals-btn--secondary lwmeals-btn--staff" href={mapsUrl(stop.maps_query)}>
                      <span>{t(config, 'navigate')}</span>
                    </a>
                  )}
                  {(stop.state === 'packed' || stop.state === 'failed') && (
                    <Button size="staff" variant="secondary" onClick={() => void takeOut(stop)}>{t(config, 'takeOut')}</Button>
                  )}
                  {(stop.state === 'out' || stop.state === 'packed') && !open && (
                    <>
                      <Button size="staff" onClick={() => setMode({ kind: 'delivered', stop })}>{t(config, 'markDelivered')}</Button>
                      <Button variant="danger" size="staff" onClick={() => setMode({ kind: 'failed', stop })}>{t(config, 'markFailed')}</Button>
                    </>
                  )}
                  <DeliveryActions config={config} delivery={stop} actions={actions} reload={route.reload} />
                  <Button variant="ghost" size="staff" disabled={saving || index === 0} aria-label={`${t(config, 'moveUp')}: ${stop.customer.name}`} onClick={() => void reorder(stop.id, -1)}>
                    {t(config, 'moveUp')}
                  </Button>
                  <Button variant="ghost" size="staff" disabled={saving || index === data.stops.length - 1} aria-label={`${t(config, 'moveDown')}: ${stop.customer.name}`} onClick={() => void reorder(stop.id, 1)}>
                    {t(config, 'moveDown')}
                  </Button>
                </div>
                {open && (
                  <Finish
                    config={config}
                    mode={open}
                    onCancel={() => setMode(null)}
                    onDone={(result) => handle(stop, result, open.kind === 'delivered' ? 'delivered' : 'failed', open.kind === 'delivered' ? 'delivered' : 'failed')}
                  />
                )}
              </li>
            );
          })}
        </ol>
      )}
    </section>
  );
}
