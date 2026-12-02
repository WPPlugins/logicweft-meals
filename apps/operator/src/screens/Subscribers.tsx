import { Alert, Badge, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { can, CAP, t, type Config } from '../config';
import { useApp, useRegistry, useResource, useSend } from '../context';
import { dayOf, noonOf } from '../format';
import type { SubscriberPanel } from '../registry';
import type { SubscriberDetail, SubscribersResponse } from '../types';
import type { WordKey } from '../words';
import { Boundary } from '../ui/Boundary';
import { conflictCurrent, ErrorAlert, errorText, LoadState, StateBadge, SubscriptionBadge } from '../ui/bits';
import { useNotice } from '../ui/notice';

const date = (config: Config, ymd: string) => dayOf(noonOf(ymd), config, 'short');

/** Search and a page of subscribers. */
function List({ config, go }: { config: Config; go: (path: string) => void }) {
  const query = new URLSearchParams(window.location.search);
  const [search, setSearch] = useState('');
  const [typed, setTyped] = useState('');
  const [state, setState] = useState(query.get('state') ?? '');
  const [page, setPage] = useState(1);
  const list = useResource<SubscribersResponse>(`${ns('ops/subscribers')}?search=${encodeURIComponent(search)}&state=${state}&page=${page}`);

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-subs-title">
      <header className="lwmeals-op-head">
        <h1 id="lwmeals-subs-title" className="lwmeals-title">{t(config, 'subscribersTitle')}</h1>
      </header>
      <form
        className="lwmeals-op-toolbar"
        role="search"
        onSubmit={(e) => {
          e.preventDefault();
          setPage(1);
          setSearch(typed.trim());
        }}
      >
        <Field label={t(config, 'search')}>
          <input className="lwmeals-input" type="search" value={typed} placeholder={t(config, 'searchSubscribers')} maxLength={100} onChange={(e) => setTyped(e.target.value)} />
        </Field>
        <label className="lwmeals-op-date">
          <span className="lwmeals-label">{t(config, 'allStates')}</span>
          <select className="lwmeals-input" value={state} onChange={(e) => { setPage(1); setState(e.target.value); }}>
            <option value="">{t(config, 'allStates')}</option>
            {Object.entries(list.data?.states ?? {}).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
          </select>
        </label>
        <Button type="submit" size="staff">{t(config, 'search')}</Button>
      </form>
      {!list.data ? (
        <LoadState config={config} error={list.error} onRetry={list.reload} />
      ) : list.data.items.length === 0 ? (
        <Alert tone="neutral" title={t(config, 'noSubscribers')} />
      ) : (
        <>
          <ul className="lwmeals-op-list">
            {list.data.items.map((s) => (
              <li key={s.id}>
                <button type="button" className="lwmeals-op-member lwmeals-op-link" onClick={() => go(`/subscribers/${s.id}`)}>
                  <span className="lwmeals-op-row__main">
                    <span className="lwmeals-body-strong">{s.customer.name || `#${s.id}`}</span>
                    <span className="lwmeals-small lwmeals-muted">{s.plan.name} · {s.address.lines.join(', ')}</span>
                  </span>
                  <SubscriptionBadge config={config} state={s.state} />
                  {s.due && <Badge tone="unpaid">{t(config, 'due', s.due.amount.formatted)}</Badge>}
                </button>
              </li>
            ))}
          </ul>
          {list.data.pages > 1 && (
            <div className="lwmeals-op-pager">
              <Button variant="secondary" size="staff" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t(config, 'previous')}</Button>
              <span className="lwmeals-heading">{t(config, 'pageOf', page, list.data.pages)}</span>
              <Button variant="secondary" size="staff" disabled={page >= list.data.pages} onClick={() => setPage(page + 1)}>{t(config, 'next')}</Button>
            </div>
          )}
        </>
      )}
    </section>
  );
}

type Action = 'skip' | 'unskip' | 'pause' | 'resume' | 'cancel';
const ACTION_WORD: Record<Action, WordKey> = { skip: 'actSkip', unskip: 'actUnskip', pause: 'actPause', resume: 'actResume', cancel: 'actCancel' };

/** One subscriber: details, upcoming deliveries, cycles, holds, history, the staff note and manager actions. */
function Detail({ config, id, go }: { config: Config; id: number; go: (path: string) => void }) {
  const { online, registry } = useApp();
  const send = useSend();
  const notify = useNotice();
  const sub = useResource<SubscriberDetail>(ns(`ops/subscribers/${id}`));
  const panels = useRegistry<SubscriberPanel>(registry, (r) => r.subscriberPanels());
  const [note, setNote] = useState<string | null>(null);
  const [action, setAction] = useState<Action | null>(null);
  const [day, setDay] = useState(config.today);
  const [until, setUntil] = useState(config.today);
  const [reason, setReason] = useState('');
  const [force, setForce] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!sub.data) return <LoadState config={config} error={sub.error} onRetry={sub.reload} />;
  const s = sub.data;
  const manage = can(config, CAP.manageSubscriptions);

  const post = async (path: string, body: Record<string, unknown>, done: WordKey) => {
    setBusy(true);
    setError(null);
    try {
      sub.set(await send<SubscriberDetail>(ns(path), { method: 'POST', body: { version: s.version, ...body } }));
      notify(t(config, done));
      setAction(null);
      setNote(null);
    } catch (e) {
      const current = conflictCurrent<SubscriberDetail>(e);
      if (current) sub.set(current);
      setError(current ? t(config, 'conflict') : errorText(config, e));
    } finally {
      setBusy(false);
    }
  };

  const bodyFor = (a: Action): Record<string, unknown> =>
    a === 'skip' || a === 'unskip' ? { date: day, force } : a === 'pause' ? { from: day, until } : a === 'cancel' ? { reason } : {};

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-sub-title">
      <header className="lwmeals-op-head lwmeals-op-head--row">
        <div>
          <Button variant="ghost" size="staff" onClick={() => go('/subscribers')}>
            <span className="lwmeals-op-arrow" aria-hidden="true">←</span> {t(config, 'back')}
          </Button>
          <h1 id="lwmeals-sub-title" className="lwmeals-title">{s.customer.name || t(config, 'subscriberTitle', s.id)}</h1>
        </div>
        <SubscriptionBadge config={config} state={s.state} />
      </header>
      {error && <ErrorAlert text={error} />}
      <div className="lwmeals-op-columns">
        <dl className="lwmeals-card lwmeals-op-facts">
          <dt className="lwmeals-label">{t(config, 'plan')}</dt>
          <dd>{s.plan.name}{s.pending_plan ? ` · ${t(config, 'pendingPlan', s.pending_plan.name)}` : ''}</dd>
          <dt className="lwmeals-label">{t(config, 'slot')}</dt>
          <dd>{s.slot?.label ?? t(config, 'noSlot')}{s.zone ? ` · ${s.zone.name}` : ''}</dd>
          <dt className="lwmeals-label">{t(config, 'address')}</dt>
          <dd>{s.address.lines.join('\n')}</dd>
          <dt className="lwmeals-label">{t(config, 'phone')}</dt>
          <dd>{s.customer.phone}</dd>
          <dt className="lwmeals-label">{t(config, 'email')}</dt>
          <dd>{s.customer.email}</dd>
          <dt className="lwmeals-label">{t(config, 'preferences')}</dt>
          <dd>{s.preferences.map((p) => p.label).join(', ') || '—'}</dd>
          <dt className="lwmeals-label">{t(config, 'credit')}</dt>
          <dd>{s.credit.formatted}</dd>
          {s.paused && (
            <>
              <dt className="lwmeals-label">{t(config, 'pause')}</dt>
              <dd>{t(config, 'paused', date(config, s.paused.from), date(config, s.paused.until))}</dd>
            </>
          )}
        </dl>
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-sub-note">
          <h2 id="lwmeals-sub-note" className="lwmeals-heading">{t(config, 'staffNote')}</h2>
          <Field label={t(config, 'staffNote')} hint={t(config, 'staffNoteHint')}>
            <textarea className="lwmeals-input" rows={3} maxLength={2000} value={note ?? s.staff_note} disabled={!manage} onChange={(e) => setNote(e.target.value)} />
          </Field>
          {manage && note !== null && note !== s.staff_note && (
            <Button size="staff" disabled={busy || !online} onClick={() => void post(`ops/subscribers/${s.id}/note`, { text: note }, 'noteSaved')}>{t(config, 'save')}</Button>
          )}
        </section>
      </div>

      {manage && s.actions.length > 0 && (
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-sub-actions">
          <h2 id="lwmeals-sub-actions" className="lwmeals-heading">{t(config, 'actions')}</h2>
          <div className="lwmeals-op-actions">
            {(['skip', 'unskip', 'pause', 'resume', 'cancel'] as Action[])
              .filter((a) => s.actions.includes(a))
              .map((a) => (
                <Button key={a} variant={a === 'cancel' ? 'danger' : 'secondary'} size="staff" aria-pressed={action === a} onClick={() => setAction(action === a ? null : a)}>
                  {t(config, ACTION_WORD[a])}
                </Button>
              ))}
            {s.due && s.actions.includes('mark_paid') && (
              <Button size="staff" disabled={busy || !online} onClick={() => void post(`ops/cycles/${s.due?.cycle_id}/mark-paid`, { version: s.due?.version }, 'changeSaved')}>
                {t(config, 'actMarkPaid')} · {s.due.amount.formatted}
              </Button>
            )}
          </div>
          {action && (
            <form
              className="lwmeals-op-stack"
              onSubmit={(e) => {
                e.preventDefault();
                void post(`ops/subscribers/${s.id}/${action}`, bodyFor(action), 'changeSaved');
              }}
            >
              {(action === 'skip' || action === 'unskip' || action === 'pause') && (
                <label className="lwmeals-op-date">
                  <span className="lwmeals-label">{action === 'pause' ? t(config, 'pauseFrom') : t(config, 'actionDate')}</span>
                  <input className="lwmeals-input" type="date" value={day} onChange={(e) => e.target.value && setDay(e.target.value)} />
                </label>
              )}
              {action === 'pause' && (
                <label className="lwmeals-op-date">
                  <span className="lwmeals-label">{t(config, 'pauseUntil')}</span>
                  <input className="lwmeals-input" type="date" value={until} min={day} onChange={(e) => e.target.value && setUntil(e.target.value)} />
                </label>
              )}
              {action === 'cancel' && (
                <label className="lwmeals-op-date">
                  <span className="lwmeals-label">{t(config, 'cancelReason')}</span>
                  <select className="lwmeals-input" value={reason} onChange={(e) => setReason(e.target.value)}>
                    <option value="">{t(config, 'noReason')}</option>
                    {Object.entries(config.cancelReasons).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                  </select>
                </label>
              )}
              {action === 'unskip' && (
                <label className="lwmeals-op-check">
                  <input type="checkbox" checked={force} onChange={(e) => setForce(e.target.checked)} /> {t(config, 'forceCapacity')}
                </label>
              )}
              {!online && <Alert tone="warn" title={t(config, 'needsConnection')} />}
              <Button type="submit" size="staff" variant={action === 'cancel' ? 'danger' : 'primary'} disabled={busy || !online}>{t(config, ACTION_WORD[action])}</Button>
            </form>
          )}
        </section>
      )}

      <section className="lwmeals-op-section" aria-labelledby="lwmeals-sub-upcoming">
        <h2 id="lwmeals-sub-upcoming" className="lwmeals-heading">{t(config, 'upcoming')}</h2>
        {s.upcoming.length === 0 ? (
          <p className="lwmeals-muted">{t(config, 'noUpcoming')}</p>
        ) : (
          <ul className="lwmeals-op-list">
            {s.upcoming.map((d) => (
              <li key={d.id} className="lwmeals-op-member">
                <span className="lwmeals-op-row__main">
                  <span className="lwmeals-body-strong">{date(config, d.date)}{d.slot ? ` · ${d.slot.label}` : ''}</span>
                  <span className="lwmeals-small">{d.meals.map((m) => `${m.qty} × ${m.name}`).join(', ')}</span>
                </span>
                <StateBadge config={config} state={d.state} />
              </li>
            ))}
          </ul>
        )}
      </section>

      {s.holds.length > 0 && (
        <section className="lwmeals-op-section" aria-labelledby="lwmeals-sub-holds">
          <h2 id="lwmeals-sub-holds" className="lwmeals-heading">{t(config, 'holds')}</h2>
          <ul className="lwmeals-op-list">
            {s.holds.map((h) => (
              <li key={`${h.kind}-${h.starts_on}`} className="lwmeals-op-member">
                <span className="lwmeals-body-strong">{t(config, h.kind === 'skip' ? 'skip' : 'pause')}</span>
                <span>{h.starts_on === h.ends_on ? date(config, h.starts_on) : `${date(config, h.starts_on)} – ${date(config, h.ends_on)}`}</span>
              </li>
            ))}
          </ul>
        </section>
      )}

      <section className="lwmeals-op-section" aria-labelledby="lwmeals-sub-cycles">
        <h2 id="lwmeals-sub-cycles" className="lwmeals-heading">{t(config, 'cycles')}</h2>
        <ul className="lwmeals-op-list">
          {s.cycles.map((c) => (
            <li key={c.id} className="lwmeals-op-member">
              <span className="lwmeals-op-row__main">
                <span className="lwmeals-body-strong">{t(config, 'cycleRow', c.seq, date(config, c.starts_on), date(config, c.ends_on))}</span>
                <span className="lwmeals-small lwmeals-muted">
                  {c.amount.formatted}
                  {c.order ? ` · ${t(config, 'order', c.order.number)} · ${c.order.status}` : ''}
                </span>
              </span>
              <Badge tone={c.state === 'paid' ? 'success-soft' : c.payable ? 'unpaid' : 'outline'}>{c.state}</Badge>
              {c.order?.view_url && <a className="lwmeals-btn lwmeals-btn--ghost lwmeals-btn--staff" href={c.order.view_url} target="_blank" rel="noopener noreferrer">{t(config, 'open')}</a>}
            </li>
          ))}
        </ul>
      </section>

      {s.panels.map((panel) => {
        const component = panels.find((p) => p.id === panel.id);
        if (!component) return null;
        const Panel = component.component;
        return (
          <section key={panel.id} className="lwmeals-card lwmeals-op-pad lwmeals-op-addon" aria-label={panel.title}>
            <h2 className="lwmeals-heading">{panel.title}</h2>
            <Boundary>
              <Panel subscriber={s} panel={panel} />
            </Boundary>
          </section>
        );
      })}

      <section className="lwmeals-op-section" aria-labelledby="lwmeals-sub-history">
        <h2 id="lwmeals-sub-history" className="lwmeals-heading">{t(config, 'history')}</h2>
        {s.history.length === 0 ? (
          <p className="lwmeals-muted">{t(config, 'noHistory')}</p>
        ) : (
          <ul className="lwmeals-op-list">
            {s.history.map((h, i) => (
              <li key={`${h.at}-${i}`} className="lwmeals-op-line-item">
                <span className="lwmeals-small lwmeals-muted">{dayOf(h.at, config, 'short')}</span>
                <span>{h.type}</span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </section>
  );
}

/**
 * Subscribers (manager): search, view a subscription and its cycles, and change it on the customer's behalf (skip,
 * pause, resume, cancel, mark a cycle paid, a staff note). Changes need a connection: they take kitchen and slot
 * places, so they are never queued offline.
 */
export default function Subscribers({ param }: ScreenProps) {
  const { config, go } = useApp();
  const id = Number(param);
  return Number.isInteger(id) && id > 0 ? <Detail key={id} config={config} id={id} go={go} /> : <List config={config} go={go} />;
}
