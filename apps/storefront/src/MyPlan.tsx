import { Alert, Badge, Button, Chip, Field } from '@logicweft/wc-ops-core-ui/components';
import { useCallback, useEffect, useState } from 'react';
import { api, ApiError } from './api';
import { config } from './config';
import { addDays, day, humanize, moment } from './format';
import { __, sprintf } from './i18n';
import { Picker } from './Picker';
import type { DeliveryCard, PlanCard, SlotCard, SubscriptionCard, SubscriptionDetail } from './types';


/**
 * My Account → My meal plan (docs/spec.md "Customer pages"): upcoming deliveries with Skip until the cut-off, the
 * meal picker, Pause for a date range, Resume, Change plan, Cancel with a reason, delivery time and food preferences,
 * and billing (cycle orders, Pay now when due, credit). Every button is one `me/*` call; a refused change shows the
 * server's message, and a stale page reloads.
 */
export function MyPlan() {
  const [subs, setSubs] = useState<SubscriptionCard[] | null>(null);
  const [error, setError] = useState('');
  const [open, setOpen] = useState<number | null>(null);

  useEffect(() => {
    api
      .subscriptions()
      .then((r) => {
        setSubs(r.subscriptions);
        setOpen(r.subscriptions[0]?.id ?? null);
      })
      .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)));
  }, []);

  if (error) return <Alert tone="danger" title={error} />;
  if (!subs) return <p className="lwmeals-loading">{__('Loading your meal plan…', 'logicweft-meals')}</p>;
  if (subs.length === 0) return <p>{__('You have no meal plan yet.', 'logicweft-meals')}</p>;

  return (
    <div className="lwmeals-my-plan">
      {subs.length > 1 ? (
        <div className="lwmeals-filters" role="group" aria-label={__('Your meal plans', 'logicweft-meals')}>
          {subs.map((s) => (
            <Chip key={s.id} selected={open === s.id} onClick={() => setOpen(s.id)}>
              {s.plan?.name ?? `#${s.id}`} · {s.state_label}
            </Chip>
          ))}
        </div>
      ) : null}
      {open !== null ? <Subscription key={open} id={open} /> : null}
    </div>
  );
}

function Subscription({ id }: { id: number }) {
  const [detail, setDetail] = useState<SubscriptionDetail | null>(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const [panel, setPanel] = useState<'' | 'pause' | 'plan' | 'cancel' | 'details'>('');

  const load = useCallback(() => {
    api
      .subscription(id)
      .then(setDetail)
      .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)));
  }, [id]);

  useEffect(load, [load]);

  if (!detail) return error ? <Alert tone="danger" title={error} /> : <p className="lwmeals-loading">{__('Loading…', 'logicweft-meals')}</p>;

  const run = async (change: () => Promise<SubscriptionCard>, done: string) => {
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await change();
      setNotice(done);
      setPanel('');
      load();
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
      if (e instanceof ApiError && e.code === 'lwmeals_conflict') load();
    } finally {
      setBusy(false);
    }
  };

  const can = (action: SubscriptionCard['actions'][number]) => detail.actions.includes(action);
  const firstOpen = detail.upcoming.find((d) => !d.locked)?.date ?? detail.upcoming[0]?.date ?? detail.started_on;

  return (
    <section className="lwmeals-subscription" aria-labelledby={`lwmeals-sub-${id}`}>
      <header className="lwmeals-subscription__head">
        <h3 id={`lwmeals-sub-${id}`}>{detail.plan?.name ?? __('Meal plan', 'logicweft-meals')}</h3>
        <Badge tone={detail.state === 'active' ? 'success' : detail.state === 'cancelled' || detail.state === 'lapsed' ? 'neutral' : 'warn'}>{detail.state_label}</Badge>
      </header>

      {detail.due ? (
        <Alert
          tone="warn"
          title={sprintf(__('Payment due: %s', 'logicweft-meals'), detail.due.amount.formatted)}
          description={detail.due.cutoff_at ? sprintf(__('Pay by %s so your deliveries go ahead.', 'logicweft-meals'), moment(detail.due.cutoff_at)) : undefined}
          actions={
            <a className="lwmeals-btn lwmeals-btn--primary" href={detail.due.pay_url}>
              {__('Pay now', 'logicweft-meals')}
            </a>
          }
        />
      ) : null}
      {detail.paused ? <Alert tone="info" title={sprintf(__('Paused from %1$s to %2$s', 'logicweft-meals'), day(detail.paused.from), day(detail.paused.until))} /> : null}
      {detail.pending_plan ? <Alert tone="info" title={sprintf(__('From your next cycle: %s', 'logicweft-meals'), detail.pending_plan.name)} /> : null}
      {detail.credit.amount !== '0' ? <p>{sprintf(__('Credit: %s, taken off your next orders.', 'logicweft-meals'), detail.credit.formatted)}</p> : null}
      {error ? <Alert tone="danger" title={error} /> : null}
      {notice ? <Alert tone="info" title={notice} /> : null}

      <div className="lwmeals-actions">
        {can('pause') ? (
          <Button variant="secondary" onClick={() => setPanel(panel === 'pause' ? '' : 'pause')}>
            {__('Pause', 'logicweft-meals')}
          </Button>
        ) : null}
        {can('resume') ? (
          <Button variant="secondary" disabled={busy} onClick={() => void run(() => api.resume(id, detail.version), __('Your meal plan is back on.', 'logicweft-meals'))}>
            {__('Resume', 'logicweft-meals')}
          </Button>
        ) : null}
        {can('change_plan') ? (
          <Button variant="secondary" onClick={() => setPanel(panel === 'plan' ? '' : 'plan')}>
            {__('Change plan', 'logicweft-meals')}
          </Button>
        ) : null}
        {can('restart') ? (
          <Button variant="primary" disabled={busy} onClick={() => void run(() => api.restart(id, detail.version), __('Your meal plan is restarted. Pay to start your deliveries.', 'logicweft-meals'))}>
            {__('Restart my plan', 'logicweft-meals')}
          </Button>
        ) : null}
        {detail.state !== 'cancelled' ? (
          <Button variant="ghost" onClick={() => setPanel(panel === 'details' ? '' : 'details')}>
            {__('Delivery details', 'logicweft-meals')}
          </Button>
        ) : null}
        {can('cancel') ? (
          <Button variant="danger" onClick={() => setPanel(panel === 'cancel' ? '' : 'cancel')}>
            {__('Cancel', 'logicweft-meals')}
          </Button>
        ) : null}
      </div>

      {panel === 'pause' ? <PauseForm first={firstOpen} busy={busy} onPause={(from, until) => void run(() => api.pause(id, from, until, detail.version), __('Your meal plan is paused.', 'logicweft-meals'))} /> : null}
      {panel === 'plan' ? <PlanForm current={detail.plan?.id ?? 0} busy={busy} onChange={(plan) => void run(() => api.changePlan(id, plan, detail.version), __('Your new plan starts with your next cycle.', 'logicweft-meals'))} /> : null}
      {panel === 'cancel' ? <CancelForm busy={busy} onCancel={(reason) => void run(() => api.cancel(id, reason, detail.version), __('Your meal plan is cancelled.', 'logicweft-meals'))} /> : null}
      {panel === 'details' ? <DetailsForm detail={detail} busy={busy} onSave={(body) => void run(() => api.details(id, { ...body, version: detail.version }), __('Your delivery details are saved.', 'logicweft-meals'))} /> : null}

      <h4>{__('Upcoming deliveries', 'logicweft-meals')}</h4>
      <ul className="lwmeals-deliveries">
        {detail.upcoming.map((d) => (
          <DeliveryRow
            key={d.date}
            d={d}
            canSkip={can('skip')}
            busy={busy}
            onSkip={() => void run(() => api.skip(id, d.date, detail.version), sprintf(__('%s is skipped.', 'logicweft-meals'), day(d.date)))}
            onUnskip={() => void run(() => api.unskip(id, d.date, detail.version), sprintf(__('%s is back on.', 'logicweft-meals'), day(d.date)))}
          />
        ))}
      </ul>

      {can('pick') ? (
        <>
          <h4>{__('Pick your meals', 'logicweft-meals')}</h4>
          <Picker
            subscription={id}
            initialWeek={firstOpen}
            onSaved={(version) => {
              setDetail((prev) => (prev ? { ...prev, version } : prev));
              load();
            }}
          />
        </>
      ) : null}

      <h4>{__('Billing', 'logicweft-meals')}</h4>
      <ul className="lwmeals-cycles">
        {detail.cycles.map((c) => (
          <li key={c.id}>
            <span>
              {sprintf(__('%1$s to %2$s', 'logicweft-meals'), day(c.starts_on, { day: 'numeric', month: 'short' }), day(c.ends_on, { day: 'numeric', month: 'short' }))} · {c.amount.formatted} · {c.state_label}
            </span>
            {c.order?.pay_url ? (
              <a href={c.order.pay_url}>{__('Pay now', 'logicweft-meals')}</a>
            ) : c.order ? (
              <a href={c.order.view_url}>{sprintf(__('Order %s', 'logicweft-meals'), c.order.number)}</a>
            ) : null}
            {c.extras_order?.pay_url ? <a href={c.extras_order.pay_url}>{__('Pay for extras', 'logicweft-meals')}</a> : null}
          </li>
        ))}
      </ul>
    </section>
  );
}

function DeliveryRow({ d, canSkip, busy, onSkip, onUnskip }: { d: DeliveryCard; canSkip: boolean; busy: boolean; onSkip: () => void; onUnskip: () => void }) {
  const title = day(d.date);
  return (
    <li className="lwmeals-delivery" data-date={d.date}>
      <span className="lwmeals-delivery__day">{title}</span>
      <span className="lwmeals-muted">
        {d.closed
          ? __('Kitchen closed', 'logicweft-meals')
          : d.paused
            ? __('Paused', 'logicweft-meals')
            : d.skipped
              ? __('Skipped', 'logicweft-meals')
              : d.meals.length > 0
                ? d.meals.map((m) => `${m.name} × ${m.qty}`).join(', ')
                : __('Meals not picked yet', 'logicweft-meals')}
      </span>
      {!d.locked && canSkip && !d.closed && !d.paused ? (
        d.skipped ? (
          <Button size="sm" variant="ghost" disabled={busy} onClick={onUnskip} aria-label={sprintf(__('Undo skip on %s', 'logicweft-meals'), title)}>
            {__('Undo skip', 'logicweft-meals')}
          </Button>
        ) : (
          <Button size="sm" variant="ghost" disabled={busy} onClick={onSkip} aria-label={sprintf(__('Skip %s', 'logicweft-meals'), title)}>
            {__('Skip', 'logicweft-meals')}
          </Button>
        )
      ) : d.locked ? (
        <span className="lwmeals-muted">{__('Locked', 'logicweft-meals')}</span>
      ) : null}
    </li>
  );
}

function PauseForm({ first, busy, onPause }: { first: string; busy: boolean; onPause: (from: string, until: string) => void }) {
  const [from, setFrom] = useState(first);
  const [until, setUntil] = useState(addDays(first, 6));
  return (
    <form
      className="lwmeals-form"
      onSubmit={(e) => {
        e.preventDefault();
        onPause(from, until);
      }}
    >
      <Field label={__('Pause from', 'logicweft-meals')}>
        <input type="date" name="from" className="lwmeals-input" value={from} min={first} onChange={(e) => setFrom(e.target.value)} required />
      </Field>
      <Field label={__('Until (inclusive)', 'logicweft-meals')}>
        <input type="date" name="until" className="lwmeals-input" value={until} min={from} onChange={(e) => setUntil(e.target.value)} required />
      </Field>
      <Button type="submit" variant="primary" disabled={busy}>
        {__('Pause deliveries', 'logicweft-meals')}
      </Button>
    </form>
  );
}

function PlanForm({ current, busy, onChange }: { current: number; busy: boolean; onChange: (plan: number) => void }) {
  const [plans, setPlans] = useState<PlanCard[]>([]);
  const [plan, setPlan] = useState(0);
  useEffect(() => {
    api
      .plans()
      .then((r) => setPlans(r.plans.filter((p) => p.id !== current)))
      .catch(() => setPlans([]));
  }, [current]);
  return (
    <form
      className="lwmeals-form"
      onSubmit={(e) => {
        e.preventDefault();
        if (plan > 0) onChange(plan);
      }}
    >
      <Field label={__('New plan', 'logicweft-meals')} hint={__('It starts with your next cycle.', 'logicweft-meals')}>
        <select className="lwmeals-input" value={plan} onChange={(e) => setPlan(Number(e.target.value))}>
          <option value={0}>{__('Choose a plan', 'logicweft-meals')}</option>
          {plans.map((p) => (
            <option key={p.id} value={p.id}>
              {p.name} · {p.price.formatted}
            </option>
          ))}
        </select>
      </Field>
      <Button type="submit" variant="primary" disabled={busy || plan === 0}>
        {__('Change plan', 'logicweft-meals')}
      </Button>
    </form>
  );
}

function CancelForm({ busy, onCancel }: { busy: boolean; onCancel: (reason: string) => void }) {
  const reasons = config().cancelReasons;
  const [reason, setReason] = useState('');
  return (
    <form
      className="lwmeals-form"
      onSubmit={(e) => {
        e.preventDefault();
        onCancel(reason);
      }}
    >
      <Field label={__('Why are you cancelling? (optional)', 'logicweft-meals')}>
        <select className="lwmeals-input" value={reason} onChange={(e) => setReason(e.target.value)}>
          <option value="">{__('No reason', 'logicweft-meals')}</option>
          {Object.entries(reasons).map(([key, label]) => (
            <option key={key} value={key}>
              {label}
            </option>
          ))}
        </select>
      </Field>
      <p className="lwmeals-muted">{__('Deliveries you have already paid for still come.', 'logicweft-meals')}</p>
      <Button type="submit" variant="danger-filled" disabled={busy}>
        {__('Cancel my meal plan', 'logicweft-meals')}
      </Button>
    </form>
  );
}

function DetailsForm({ detail, busy, onSave }: { detail: SubscriptionDetail; busy: boolean; onSave: (body: { slot_id?: number; preferences: string[] }) => void }) {
  const cfg = config();
  const [slots, setSlots] = useState<SlotCard[]>([]);
  const [slot, setSlot] = useState(detail.slot?.id ?? 0);
  const [prefs, setPrefs] = useState<string[]>(detail.preferences);
  useEffect(() => {
    if (!detail.plan) return;
    api
      .coverage(detail.address.postcode, detail.address.country || cfg.country, detail.plan.id)
      .then((r) => setSlots(r.slots))
      .catch(() => setSlots([]));
  }, [detail, cfg.country]);
  return (
    <form
      className="lwmeals-form"
      onSubmit={(e) => {
        e.preventDefault();
        onSave(slot > 0 && slot !== detail.slot?.id ? { slot_id: slot, preferences: prefs } : { preferences: prefs });
      }}
    >
      <p>
        {[detail.address.address_1, detail.address.city, detail.address.postcode].filter(Boolean).join(', ')}
      </p>
      {slots.length > 0 ? (
        <fieldset className="lwmeals-choices">
          <legend>{__('Delivery time', 'logicweft-meals')}</legend>
          {slots.map((s) => (
            <Chip key={s.id} selected={slot === s.id} onClick={() => setSlot(s.id)}>
              {s.label}
            </Chip>
          ))}
        </fieldset>
      ) : null}
      <fieldset className="lwmeals-choices">
        <legend>{__('Food preferences', 'logicweft-meals')}</legend>
        {Object.entries(cfg.preferences).map(([key, label]) => (
          <Chip key={key} selected={prefs.includes(key)} onClick={() => setPrefs(prefs.includes(key) ? prefs.filter((p) => p !== key) : [...prefs, key])}>
            {label || humanize(key)}
          </Chip>
        ))}
      </fieldset>
      <Button type="submit" variant="primary" disabled={busy}>
        {__('Save details', 'logicweft-meals')}
      </Button>
    </form>
  );
}
