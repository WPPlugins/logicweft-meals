import { Alert, Button } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { api } from './api';
import { config } from './config';
import { addDays, day, humanize } from './format';
import { __, sprintf } from './i18n';
import { Picker } from './Picker';
import type { MenuResponse, SubscriptionCard } from './types';


/**
 * The menu block (`lwmeals/menu`): a subscriber of the plan gets the meal picker; everyone else sees the published
 * weekly menu (`GET public/menu`) with allergens and labels.
 */
export function MenuView({ plan }: { plan: number }) {
  const [sub, setSub] = useState<SubscriptionCard | null | undefined>(config().loggedIn ? undefined : null);
  const [menu, setMenu] = useState<MenuResponse | null>(null);
  const [week, setWeek] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    if (!config().loggedIn) return;
    api
      .subscriptions()
      .then((r) => setSub(r.subscriptions.find((s) => s.actions.includes('pick') && (plan === 0 || s.plan?.id === plan)) ?? null))
      .catch(() => setSub(null));
  }, [plan]);

  useEffect(() => {
    if (sub !== null || plan === 0) return;
    api
      .menu(plan, week)
      .then(setMenu)
      .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)));
  }, [sub, plan, week]);

  if (sub === undefined) return <p className="lwmeals-loading">{__('Loading the menu…', 'logicweft-meals')}</p>;
  if (sub) return <Picker subscription={sub.id} initialWeek={sub.next_cycle_on ?? sub.started_on} />;
  if (plan === 0) return <p>{__('Choose a plan in this block\'s settings to show its menu.', 'logicweft-meals')}</p>;
  if (error) return <Alert tone="danger" title={error} />;
  if (!menu) return <p className="lwmeals-loading">{__('Loading the menu…', 'logicweft-meals')}</p>;

  return (
    <section className="lwmeals-menu" aria-label={__('Weekly menu', 'logicweft-meals')}>
      <header className="lwmeals-picker__head">
        <Button variant="ghost" size="sm" onClick={() => setWeek(addDays(menu.week_start, -7))} aria-label={__('Previous week', 'logicweft-meals')}>
          ‹
        </Button>
        <h3>{sprintf(__('Week of %s', 'logicweft-meals'), day(menu.week_start, { day: 'numeric', month: 'long' }))}</h3>
        <Button variant="ghost" size="sm" onClick={() => setWeek(addDays(menu.week_start, 7))} aria-label={__('Next week', 'logicweft-meals')}>
          ›
        </Button>
      </header>
      {!menu.published ? <Alert tone="neutral" title={__('This week\'s menu is not out yet.', 'logicweft-meals')} /> : null}
      {menu.days.map((d) => (
        <div key={d.date} className="lwmeals-day">
          <h4>{day(d.date)}</h4>
          {d.closed ? (
            <p className="lwmeals-muted">{__('The kitchen is closed this day.', 'logicweft-meals')}</p>
          ) : (
            <ul className="lwmeals-meals">
              {d.items.map((meal) => (
                <li key={meal.id} className="lwmeals-meal">
                  {meal.image ? <img src={meal.image.src} srcSet={meal.image.srcset} alt={meal.image.alt} loading="lazy" /> : null}
                  <span className="lwmeals-meal__name">{meal.name}</span>
                  {meal.allergens.length > 0 ? <span className="lwmeals-muted">{sprintf(__('Contains: %s', 'logicweft-meals'), meal.allergens.map(humanize).join(', '))}</span> : null}
                </li>
              ))}
            </ul>
          )}
        </div>
      ))}
      {menu.extras.length > 0 ? (
        <>
          <h4>{__('Extras', 'logicweft-meals')}</h4>
          <ul className="lwmeals-meals">
            {menu.extras.map((meal) => (
              <li key={meal.id} className="lwmeals-meal">
                <span className="lwmeals-meal__name">{meal.name}</span> <span className="lwmeals-muted">{meal.price.formatted}</span>
              </li>
            ))}
          </ul>
        </>
      ) : null}
    </section>
  );
}
