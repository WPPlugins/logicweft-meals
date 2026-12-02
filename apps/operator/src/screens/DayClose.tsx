import { Alert, Button, Field } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { t, type Config } from '../config';
import { useApp, useResource, useSend } from '../context';
import { validCash } from '../deliveries';
import { dayOf, noonOf } from '../format';
import type { Check, DayCloseResponse } from '../types';
import type { WordKey } from '../words';
import { DateField, ErrorAlert, errorText, LoadState, Tile } from '../ui/bits';
import { useNotice } from '../ui/notice';

const CHECK_WORD: Record<string, WordKey> = {
  open_deliveries: 'chkOpenDeliveries',
  failed_deliveries: 'chkFailedDeliveries',
  cash_missing: 'chkCashMissing',
  cash_out: 'chkCashOut',
  cash_difference: 'chkCashDifference',
};

function CheckLine({ config, check }: { config: Config; check: Check }) {
  if (check.count === 0) return null;
  const word = CHECK_WORD[check.id];
  return <Alert tone={check.severity === 'block' ? 'danger' : 'warn'} title={word ? t(config, word, check.count) : `${check.id}: ${check.count}`} />;
}

/**
 * Day close (owner, manager; docs/spec.md) through the core's DayClose with Meals's sources: deliveries made and
 * failed, cash collected by each person who delivered against what they hand in (counted here, kept with the closed
 * day), cycle payments received and outstanding, the previous day's note and one for tomorrow. Closing locks the
 * day; reopening needs a reason. Printable with the browser's print.
 */
export default function DayClose(_props: ScreenProps) {
  const { config, online } = useApp();
  const send = useSend();
  const notify = useNotice();
  const query = new URLSearchParams(window.location.search).get('date') ?? '';
  const [date, setDate] = useState(/^\d{4}-\d{2}-\d{2}$/.test(query) ? query : config.today);
  const day = useResource<DayCloseResponse>(`${ns('ops/day-close')}?date=${date}`);
  const [counted, setCounted] = useState<Record<number, string>>({});
  const [notes, setNotes] = useState('');
  const [reason, setReason] = useState('');
  const [working, setWorking] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!day.data) return <LoadState config={config} error={day.error} onRetry={day.reload} />;
  const data = day.data;
  const carry = data.summary.notes?.carry_over ?? null;
  const closed = data.state === 'closed';
  const people = data.cash?.people ?? [];
  const countedList = Object.entries(counted)
    .filter(([, amount]) => validCash(amount))
    .map(([user, amount]) => ({ user_id: Number(user), amount: amount.trim().replace(',', '.') }));

  const run = async (path: string, body: Record<string, unknown>, done: WordKey) => {
    setWorking(true);
    setError(null);
    try {
      day.set(await send<DayCloseResponse>(ns(path), { method: 'POST', body }));
      notify(t(config, done));
      setReason('');
    } catch (e) {
      setError(errorText(config, e));
      day.reload();
    } finally {
      setWorking(false);
    }
  };

  return (
    <section className="lwmeals-op-screen lwmeals-op-dayclose" aria-labelledby="lwmeals-dc-title">
      <header className="lwmeals-op-head lwmeals-op-head--row">
        <div>
          <p className="lwmeals-label lwmeals-muted lwmeals-op-print-only">{t(config, 'reportTitle')}</p>
          <h1 id="lwmeals-dc-title" className="lwmeals-title">{closed ? t(config, 'dcClosed', data.date_text) : t(config, 'dcHeading', data.date_text)}</h1>
        </div>
        <div className="lwmeals-op-toolbar lwmeals-op-no-print">
          <DateField label={t(config, 'dateLabel')} value={date} max={data.today} onChange={(d) => { setCounted({}); setDate(d); }} />
          <Button variant="secondary" size="staff" onClick={() => window.print()}>{t(config, 'print')}</Button>
        </div>
      </header>
      {error && <ErrorAlert text={error} />}

      {data.deliveries && (
        <div className="lwmeals-op-tiles">
          <Tile label={t(config, 'dcDeliveries')} value={data.deliveries.total} sub={data.deliveries.skipped > 0 ? `${t(config, 'dcSkipped')}: ${data.deliveries.skipped}` : undefined} />
          <Tile label={t(config, 'dcDelivered')} value={data.deliveries.delivered} />
          <Tile label={t(config, 'dcFailed')} value={data.deliveries.failed} />
          <Tile label={t(config, 'dcOpen')} value={data.deliveries.open} />
        </div>
      )}

      {data.cash && (
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-dc-cash">
          <h2 id="lwmeals-dc-cash" className="lwmeals-heading">{t(config, 'cashTitle')}</h2>
          {people.length === 0 ? (
            <p className="lwmeals-muted">{t(config, 'cashNone')}</p>
          ) : (
            <div className="lwmeals-op-scroll">
              <table className="lwmeals-op-table">
                <thead>
                  <tr>
                    <th scope="col">{t(config, 'person')}</th>
                    <th scope="col">{t(config, 'cashExpected')}</th>
                    <th scope="col">{t(config, 'cashCollectedLabel')}</th>
                    <th scope="col">{t(config, 'cashCounted')}</th>
                    <th scope="col">{t(config, 'cashDifference')}</th>
                  </tr>
                </thead>
                <tbody>
                  {people.map((p) => (
                    <tr key={p.user_id}>
                      <th scope="row">{p.name} <span className="lwmeals-small lwmeals-muted">({p.deliveries})</span></th>
                      <td className="lwmeals-money">{p.expected.formatted}</td>
                      <td className="lwmeals-money">{p.collected.formatted}</td>
                      <td>
                        {closed ? (
                          p.counted?.formatted ?? '—'
                        ) : (
                          <input
                            className="lwmeals-input lwmeals-op-cash"
                            inputMode="decimal"
                            aria-label={`${t(config, 'cashCounted')}: ${p.name}`}
                            value={counted[p.user_id] ?? p.counted?.amount ?? ''}
                            onChange={(e) => setCounted({ ...counted, [p.user_id]: e.target.value.replace(/[^0-9.,]/g, '') })}
                          />
                        )}
                      </td>
                      <td className="lwmeals-money">{p.difference?.formatted ?? '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <Alert tone={data.cash.balanced ? 'info' : 'warn'} title={data.cash.balanced ? t(config, 'cashBalanced') : t(config, 'cashNotBalanced')} />
          {data.cash.missing.length > 0 && <Alert tone="warn" title={t(config, 'cashMissing', data.cash.missing.length)} />}
        </section>
      )}

      {data.payments && (
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-dc-payments">
          <h2 id="lwmeals-dc-payments" className="lwmeals-heading">{t(config, 'paymentsTitle')}</h2>
          <p>{t(config, 'paymentsReceived', data.payments.received.count, data.payments.received.amount.formatted)}</p>
          <p>{t(config, 'paymentsOutstanding', data.payments.outstanding.count, data.payments.outstanding.amount.formatted, data.payments.outstanding.overdue)}</p>
        </section>
      )}

      {carry && <Alert tone="info" title={t(config, 'carryOver', dayOf(noonOf(carry.business_date), config))} description={carry.notes} />}

      {closed ? (
        <>
          {data.summary.notes?.text && <Alert tone="neutral" title={t(config, 'notesLabel')} description={data.summary.notes.text} />}
          <form
            className="lwmeals-op-stack lwmeals-op-no-print"
            onSubmit={(event) => {
              event.preventDefault();
              if (reason.trim()) void run('ops/day-close/reopen', { date: data.business_date, reason: reason.trim() }, 'dayReopened');
            }}
          >
            <Field label={t(config, 'reopenReason')} hint={t(config, 'reopenHint')}>
              <input className="lwmeals-input" value={reason} maxLength={190} required onChange={(e) => setReason(e.target.value)} />
            </Field>
            <Button type="submit" variant="secondary" size="staff" block disabled={working || !online || !reason.trim()}>{t(config, 'reopenDay')}</Button>
          </form>
        </>
      ) : (
        <div className="lwmeals-op-stack lwmeals-op-no-print">
          {data.checks.some((c) => c.count > 0) && (
            <section className="lwmeals-op-stack" aria-label={t(config, 'beforeClosing')}>
              <h2 className="lwmeals-heading">{t(config, 'beforeClosing')}</h2>
              {data.checks.map((check) => <CheckLine key={check.id} config={config} check={check} />)}
            </section>
          )}
          <Field label={t(config, 'notesLabel')} hint={t(config, 'notesHint')}>
            <textarea className="lwmeals-input" rows={3} maxLength={2000} value={notes} onChange={(e) => setNotes(e.target.value)} />
          </Field>
          {!online && <Alert tone="warn" title={t(config, 'dcOffline')} />}
          <Button size="staff" block disabled={working || !online} onClick={() => void run('ops/day-close', { date: data.business_date, counted: countedList, notes }, 'dayClosed')}>
            {t(config, 'closeDay')}
          </Button>
        </div>
      )}
    </section>
  );
}
