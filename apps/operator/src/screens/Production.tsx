import { Alert, Badge, SegmentedControl } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import type { ScreenProps } from '../App';
import { ns } from '../api';
import { can, t, type Config } from '../config';
import { useApp, useRegistry, useResource } from '../context';
import { signed } from '../deliveries';
import { dayOf, noonOf, timeOf } from '../format';
import type { PrintAction } from '../registry';
import type { Dish, ProductionResponse } from '../types';
import { DateField, LoadState } from '../ui/bits';
import { PrintButton } from '../ui/PrintButton';

/** One dish: "Paneer tikka bowl × 84", "of which 6 No nuts", and what changed since the cut-off. */
export function DishRow({ config, dish }: { config: Config; dish: Dish }) {
  return (
    <li className="lwmeals-op-dish">
      <span className="lwmeals-display-m lwmeals-tnum lwmeals-op-dish__qty">{dish.qty}</span>
      <span className="lwmeals-op-row__main">
        <span className="lwmeals-body-strong">{dish.name}</span>
        {dish.by_preference.length > 0 && (
          <span className="lwmeals-small">{dish.by_preference.map((p) => t(config, 'ofWhich', p.qty, p.label)).join(' · ')}</span>
        )}
        {dish.frozen_qty !== null && <span className="lwmeals-small lwmeals-muted">{t(config, 'frozenQty', dish.frozen_qty)}</span>}
      </span>
      {dish.frozen_qty !== null && dish.adjustment !== 0 && <Badge tone="warn">{t(config, 'adjustment', signed(dish.adjustment))}</Badge>}
    </li>
  );
}

/**
 * Production (kitchen, packer, manager; docs/spec.md "Production rules"): totals per dish for a day or a week, split
 * by preference flags (they label the box, they never change the dish), frozen at each cut-off; anything changed
 * since shows as a visible adjustment. Prints the prep sheet.
 */
export default function Production(_props: ScreenProps) {
  const { config, registry } = useApp();
  const [date, setDate] = useState(config.today);
  const [view, setView] = useState<'day' | 'week'>('day');
  const prints = useRegistry<PrintAction>(registry, (r) => r.printActions()).filter((p) => !p.capability || can(config, p.capability));
  const data = useResource<ProductionResponse>(`${ns('ops/production')}?${view === 'week' ? 'week' : 'date'}=${date}`);

  if (!data.data) return <LoadState config={config} error={data.error} onRetry={data.reload} />;
  const res = data.data;
  const days = res.days.filter((d) => d.dishes.length > 0);

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-prod-title">
      <header className="lwmeals-op-head lwmeals-op-head--row">
        <h1 id="lwmeals-prod-title" className="lwmeals-title">{t(config, 'productionTitle')}</h1>
        <div className="lwmeals-op-toolbar">
          <SegmentedControl
            label={t(config, 'productionTitle')}
            items={[
              { id: 'day', label: t(config, 'dayView') },
              { id: 'week', label: t(config, 'weekView') },
            ]}
            value={view}
            onChange={(id) => setView(id === 'week' ? 'week' : 'day')}
          />
          <DateField label={view === 'week' ? t(config, 'weekLabel') : t(config, 'dateLabel')} value={date} onChange={setDate} />
          <PrintButton label={t(config, 'printPrepSheet')} params={{ kind: 'prep', date, week: view === 'week' ? '1' : '' }} />
          {prints.map((p) => (
            <button key={p.id} type="button" className="lwmeals-btn lwmeals-btn--secondary lwmeals-btn--staff" onClick={() => p.run({ screen: 'production', date, slot: null, ids: [] })}>
              {p.label}
            </button>
          ))}
        </div>
      </header>
      <Alert tone={res.frozen_at ? 'info' : 'neutral'} title={res.frozen_at ? t(config, 'frozenAt', `${dayOf(res.frozen_at, config, 'short')} ${timeOf(res.frozen_at, config)}`) : t(config, 'notFrozen')} />
      {days.length === 0 && <Alert tone="neutral" title={t(config, 'nothingToCook')} />}
      {view === 'week' && res.totals.length > 0 && (
        <section className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-labelledby="lwmeals-prod-week">
          <h2 id="lwmeals-prod-week" className="lwmeals-heading">{t(config, 'weekTotals')}</h2>
          <ul className="lwmeals-op-list">
            {res.totals.map((d) => (
              <li key={d.meal_id} className="lwmeals-op-line-item">
                <span className="lwmeals-body-strong lwmeals-tnum">{d.qty}</span>
                <span className="lwmeals-op-line">{d.name}</span>
                {d.adjustment !== 0 && <Badge tone="warn">{t(config, 'adjustment', signed(d.adjustment))}</Badge>}
              </li>
            ))}
          </ul>
        </section>
      )}
      {days.map((day) => (
        <section key={day.date} className="lwmeals-card lwmeals-op-stack lwmeals-op-pad" aria-label={dayOf(noonOf(day.date), config)}>
          <h2 className="lwmeals-heading">
            {dayOf(noonOf(day.date), config)} · {t(config, 'meals', day.total)}
          </h2>
          <ul className="lwmeals-op-list">
            {day.dishes.map((dish) => <DishRow key={dish.meal_id} config={config} dish={dish} />)}
          </ul>
        </section>
      ))}
    </section>
  );
}
