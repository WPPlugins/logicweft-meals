import { Alert, Badge } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { can, t, type Config } from '../config';
import { useApp, useRegistry, useResource } from '../context';
import type { TodayCard } from '../registry';
import type { AlertItem, TodayResponse } from '../types';
import type { WordKey } from '../words';
import { Boundary } from '../ui/Boundary';
import { DateField, LoadState, Tile } from '../ui/bits';

const ALERT_WORD: Record<string, WordKey> = {
  no_fit: 'alertNoFit',
  kitchen_full: 'alertKitchenFull',
  slot_full: 'alertSlotFull',
  payments_overdue: 'alertPaymentsOverdue',
  day_not_closed: 'alertDayNotClosed',
};

function AlertRow({ config, alert, go }: { config: Config; alert: AlertItem; go: (path: string) => void }) {
  const word = ALERT_WORD[alert.rule];
  return (
    <button type="button" className="lwmeals-op-alertrow" data-tone={alert.severity} onClick={() => go(alert.link)}>
      <span className="lwmeals-body-strong">{word ? t(config, word, alert.count) : `${alert.rule}: ${alert.count}`}</span>
      <span className="lwmeals-small">{t(config, 'open')} <span className="lwmeals-op-arrow" aria-hidden="true">→</span></span>
    </button>
  );
}

/**
 * Today (owner, manager): the day's deliveries by slot and how far packing and the routes are, the meals to cook,
 * payments due, new and cancelled subscribers and alerts (no dish fits, kitchen or slot full, payments overdue, day
 * not closed). Add-ons add cards with `LwmealsOps.registerTodayCard()`.
 */
export function Today(_props: ScreenProps) {
  const { config, registry, go } = useApp();
  const [date, setDate] = useState(config.today);
  const day = useResource<TodayResponse>(`${ns('ops/today')}?date=${date}`);
  const cards = useRegistry<TodayCard>(registry, (r) => r.todayCards()).filter((c) => !c.capability || can(config, c.capability));

  if (!day.data) return <LoadState config={config} error={day.error} onRetry={day.reload} />;
  const data = day.data;
  const deliveries = data.slots.reduce((n, s) => n + s.deliveries.total, 0);

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-today-title">
      <header className="lwmeals-op-head lwmeals-op-head--row">
        <h1 id="lwmeals-today-title" className="lwmeals-title">{t(config, 'todayTitle')}</h1>
        <DateField label={t(config, 'dateLabel')} value={date} onChange={setDate} />
      </header>
      {data.closed && <Alert tone="info" title={t(config, 'dayIsClosed')} />}
      {data.alerts.length > 0 && (
        <section className="lwmeals-op-section" aria-label={t(config, 'alerts')}>
          {data.alerts.map((alert) => <AlertRow key={alert.id} config={config} alert={alert} go={go} />)}
        </section>
      )}
      <div className="lwmeals-op-tiles">
        <Tile label={t(config, 'deliveriesToday')} value={deliveries} />
        <Tile label={t(config, 'mealsLabel')} value={data.meals.total} />
        <Tile label={t(config, 'paymentsTitle')} value={data.payments.amount_due.formatted} sub={`${t(config, 'paymentsDue', data.payments.due)} · ${t(config, 'paymentsOverdue', data.payments.overdue)}`} />
        <Tile label={t(config, 'subscribersTitle')} value={data.subscribers.new} sub={`${t(config, 'newSubscribers', data.subscribers.new)} · ${t(config, 'cancelledSubscribers', data.subscribers.cancelled)}`} />
      </div>
      <div className="lwmeals-op-columns">
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-today-slots">
          <h2 id="lwmeals-today-slots" className="lwmeals-heading">{t(config, 'deliveriesToday')}</h2>
          {data.slots.length === 0 ? (
            <p className="lwmeals-muted">{t(config, 'noDeliveriesToday')}</p>
          ) : (
            <ul className="lwmeals-op-list">
              {data.slots.map((group) => (
                <li key={group.slot?.id ?? 'none'}>
                  <button type="button" className="lwmeals-op-member lwmeals-op-link" onClick={() => go(`/packing?date=${date}${group.slot ? `&slot=${group.slot.id}` : ''}`)}>
                    <span className="lwmeals-op-row__main">
                      <span className="lwmeals-body-strong">{group.slot ? group.slot.label : t(config, 'noSlot')}</span>
                      <span className="lwmeals-small lwmeals-muted">
                        {t(config, 'slotProgress', group.deliveries.packed, group.deliveries.out, group.deliveries.delivered, group.deliveries.total)}
                      </span>
                    </span>
                    {group.deliveries.failed > 0 && <Badge tone="danger">{t(config, 'failedCount', group.deliveries.failed)}</Badge>}
                    <span className="lwmeals-small">{t(config, 'meals', group.meals)}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-today-meals">
          <h2 id="lwmeals-today-meals" className="lwmeals-heading">{t(config, 'mealsToCook')}</h2>
          {data.meals.dishes.length === 0 ? (
            <p className="lwmeals-muted">{t(config, 'noMealsToday')}</p>
          ) : (
            <ul className="lwmeals-op-list">
              {data.meals.dishes.map((dish) => (
                <li key={dish.meal_id} className="lwmeals-op-line-item">
                  <span className="lwmeals-body-strong lwmeals-tnum">{dish.qty}</span>
                  <span className="lwmeals-op-line">{dish.name}</span>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
      {cards.map((card) => {
        const Card = card.component;
        return (
          <Boundary key={card.id}>
            <Card date={date} />
          </Boundary>
        );
      })}
    </section>
  );
}
