import { Alert, Badge, Button, Chip, Stepper } from '@logicweft/wc-ops-core-ui/components';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { api, ApiError } from './api';
import { addDays, day, humanize, moment } from './format';
import { __, sprintf } from './i18n';
import type { MealCard, PicksDay, PicksWeek } from './types';


type Counts = Record<string, Record<number, number>>;

/** The picks of a week as date → meal → qty. */
export function countsOf(week: PicksWeek, extras = false): Counts {
  const out: Counts = {};
  for (const d of week.days) {
    const row: Record<number, number> = {};
    for (const line of extras ? d.extras : d.picks) row[line.meal_id] = (row[line.meal_id] ?? 0) + line.qty;
    out[d.date] = row;
  }
  return out;
}

/** How many meals are picked on the days that can still change, and how many those days need. */
export function progress(week: PicksWeek, counts: Counts): { picked: number; needed: number } {
  let picked = 0;
  let needed = 0;
  for (const d of week.days) {
    if (d.locked || d.skipped || d.closed) continue;
    needed += week.required_per_delivery;
    picked += Object.values(counts[d.date] ?? {}).reduce((a, b) => a + b, 0);
  }
  return { picked, needed };
}

/**
 * The meal picker (docs/spec.md "Pick meals"): the week's menu per delivery day with a stepper per meal, a counter
 * ("7 of 10 picked"), the cut-off in the customer's time zone, extras with their price, filters by diet label, and
 * the locked week after the cut-off showing what will arrive.
 */
export function Picker({ subscription, initialWeek, labels, onSaved }: { subscription: number; initialWeek: string; labels?: Record<string, string>; onSaved?: (version: number) => void }) {
  const [weekStart, setWeekStart] = useState(initialWeek);
  const [week, setWeek] = useState<PicksWeek | null>(null);
  const [counts, setCounts] = useState<Counts>({});
  const [extras, setExtras] = useState<Counts>({});
  const [filter, setFilter] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [saving, setSaving] = useState(false);

  const load = useCallback(
    (w: string) => {
      setError('');
      setNotice('');
      api
        .picks(subscription, w)
        .then((r) => {
          setWeek(r);
          setCounts(countsOf(r));
          setExtras(countsOf(r, true));
        })
        .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)));
    },
    [subscription],
  );

  useEffect(() => load(weekStart), [load, weekStart]);

  const meals = useMemo(() => new Map((week?.menu ?? []).map((m) => [m.id, m])), [week]);
  const extraMeals = useMemo(() => new Map((week?.extras_menu ?? []).map((m) => [m.id, m])), [week]);
  const dietLabels = useMemo(() => Array.from(new Set((week?.menu ?? []).flatMap((m) => m.diet_labels))), [week]);

  if (error && !week) return <Alert tone="danger" title={error} />;
  if (!week) return <p className="lwmeals-loading">{__('Loading the menu…', 'logicweft-meals')}</p>;

  const { picked, needed } = progress(week, counts);
  const fixed = week.plan_kind === 'fixed';

  const setQty = (date: string, meal: number, qty: number, isExtra: boolean) => {
    const set = isExtra ? setExtras : setCounts;
    set((prev) => ({ ...prev, [date]: { ...(prev[date] ?? {}), [meal]: qty } }));
  };

  const save = async () => {
    setSaving(true);
    setError('');
    setNotice('');
    const open = week.days.filter((d) => !d.locked && !d.skipped && !d.closed);
    const incomplete = open.some((d) => Object.values(counts[d.date] ?? {}).reduce((a, b) => a + b, 0) !== week.required_per_delivery);
    try {
      const saved = await api.savePicks(subscription, {
        week: week.week_start,
        version: week.version,
        draft: incomplete,
        days: open.map((d) => ({
          date: d.date,
          picks: Object.entries(counts[d.date] ?? {})
            .filter(([, q]) => q > 0)
            .map(([meal_id, qty]) => ({ meal_id: Number(meal_id), qty })),
          extras: Object.entries(extras[d.date] ?? {})
            .filter(([, q]) => q > 0)
            .map(([meal_id, qty]) => ({ meal_id: Number(meal_id), qty })),
        })),
      });
      setWeek(saved);
      setCounts(countsOf(saved));
      setExtras(countsOf(saved, true));
      setNotice(incomplete ? __('Saved. We choose the rest for you at the cut-off.', 'logicweft-meals') : __('Your meals are saved.', 'logicweft-meals'));
      onSaved?.(saved.version);
    } catch (e) {
      if (e instanceof ApiError && e.code === 'lwmeals_conflict') load(week.week_start);
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setSaving(false);
    }
  };

  return (
    <section className="lwmeals-picker" aria-label={__('Pick your meals', 'logicweft-meals')}>
      <header className="lwmeals-picker__head">
        <Button variant="ghost" size="sm" onClick={() => setWeekStart(addDays(week.week_start, -7))} aria-label={__('Previous week', 'logicweft-meals')}>
          ‹
        </Button>
        <h3>{sprintf(__('Week of %s', 'logicweft-meals'), day(week.week_start, { day: 'numeric', month: 'long' }))}</h3>
        <Button variant="ghost" size="sm" onClick={() => setWeekStart(addDays(week.week_start, 7))} aria-label={__('Next week', 'logicweft-meals')}>
          ›
        </Button>
      </header>

      {!week.published ? <Alert tone="neutral" title={__('This week\'s menu is not out yet.', 'logicweft-meals')} /> : null}
      {week.published && !fixed && needed > 0 ? (
        <p className="lwmeals-counter" aria-live="polite">
          <strong>{sprintf(__('%1$d of %2$d picked', 'logicweft-meals'), picked, needed)}</strong>
          {week.cutoff_at ? <span className="lwmeals-muted"> · {sprintf(__('Choose by %s', 'logicweft-meals'), moment(week.cutoff_at))}</span> : null}
        </p>
      ) : null}
      {week.published && week.locked ? <Alert tone="info" title={fixed ? __('Your meals for this week', 'logicweft-meals') : __('This week is locked. Here is what will arrive.', 'logicweft-meals')} /> : null}

      {dietLabels.length > 0 && !week.locked ? (
        <div className="lwmeals-filters" role="group" aria-label={__('Filter by label', 'logicweft-meals')}>
          <Chip selected={filter === ''} onClick={() => setFilter('')}>
            {__('All', 'logicweft-meals')}
          </Chip>
          {dietLabels.map((key) => (
            <Chip key={key} selected={filter === key} onClick={() => setFilter(filter === key ? '' : key)}>
              {labels?.[key] ?? humanize(key)}
            </Chip>
          ))}
        </div>
      ) : null}

      {week.days.map((d) => (
        <DayPicks
          key={d.date}
          d={d}
          meals={meals}
          extraMeals={extraMeals}
          required={week.required_per_delivery}
          counts={counts[d.date] ?? {}}
          extras={extras[d.date] ?? {}}
          extrasOn={week.extras_on}
          filter={filter}
          onChange={(meal, qty, isExtra) => setQty(d.date, meal, qty, isExtra)}
        />
      ))}

      {error ? <Alert tone="danger" title={error} /> : null}
      {notice ? <Alert tone="info" title={notice} /> : null}
      {week.published && !week.locked && !fixed ? (
        <Button variant="primary" block disabled={saving} onClick={() => void save()}>
          {saving ? __('Saving…', 'logicweft-meals') : __('Save my meals', 'logicweft-meals')}
        </Button>
      ) : null}
    </section>
  );
}

function DayPicks({
  d,
  meals,
  extraMeals,
  required,
  counts,
  extras,
  extrasOn,
  filter,
  onChange,
}: {
  d: PicksDay;
  meals: Map<number, MealCard>;
  extraMeals: Map<number, MealCard>;
  required: number;
  counts: Record<number, number>;
  extras: Record<number, number>;
  extrasOn: boolean;
  filter: string;
  onChange: (meal: number, qty: number, isExtra: boolean) => void;
}) {
  const total = Object.values(counts).reduce((a, b) => a + b, 0);
  const title = day(d.date);
  if (d.closed) {
    return (
      <div className="lwmeals-day">
        <h4>{title}</h4>
        <p className="lwmeals-muted">{__('The kitchen is closed this day.', 'logicweft-meals')}</p>
      </div>
    );
  }
  if (d.skipped) {
    return (
      <div className="lwmeals-day">
        <h4>{title}</h4>
        <Badge tone="neutral">{__('Skipped', 'logicweft-meals')}</Badge>
      </div>
    );
  }
  const offered = d.offered.map((id) => meals.get(id)).filter((m): m is MealCard => m !== undefined && (filter === '' || m.diet_labels.includes(filter)));
  return (
    <div className="lwmeals-day" data-date={d.date}>
      <h4>
        {title} <span className="lwmeals-muted">{sprintf(__('%1$d of %2$d', 'logicweft-meals'), total, required)}</span>
      </h4>
      {d.locked ? (
        <ul className="lwmeals-locked">
          {d.picks.length === 0 ? <li className="lwmeals-muted">{__('Chosen for you at the cut-off', 'logicweft-meals')}</li> : null}
          {d.picks.map((p) => (
            <li key={p.meal_id}>
              {meals.get(p.meal_id)?.name ?? `#${p.meal_id}`} × {p.qty}
            </li>
          ))}
        </ul>
      ) : (
        <ul className="lwmeals-meals">
          {offered.map((meal) => (
            <li key={meal.id} className="lwmeals-meal">
              {meal.image ? <img src={meal.image.src} srcSet={meal.image.srcset} alt={meal.image.alt} loading="lazy" /> : null}
              <span className="lwmeals-meal__name">{meal.name}</span>
              {meal.allergens.length > 0 ? <span className="lwmeals-muted lwmeals-meal__allergens">{sprintf(__('Contains: %s', 'logicweft-meals'), meal.allergens.map(humanize).join(', '))}</span> : null}
              <Stepper
                value={counts[meal.id] ?? 0}
                max={(counts[meal.id] ?? 0) + Math.max(0, required - total)}
                onChange={(qty) => onChange(meal.id, qty, false)}
                label={sprintf(__('%1$s on %2$s', 'logicweft-meals'), meal.name, title)}
                decreaseLabel={sprintf(__('One less %s', 'logicweft-meals'), meal.name)}
                increaseLabel={sprintf(__('One more %s', 'logicweft-meals'), meal.name)}
              />
            </li>
          ))}
          {extrasOn
            ? d.offered_extras
                .map((id) => extraMeals.get(id))
                .filter((m): m is MealCard => m !== undefined)
                .map((meal) => (
                  <li key={`x${meal.id}`} className="lwmeals-meal lwmeals-meal--extra">
                    <span className="lwmeals-meal__name">
                      {meal.name} <span className="lwmeals-muted">{sprintf(__('extra, %s', 'logicweft-meals'), meal.price.formatted)}</span>
                    </span>
                    <Stepper
                      value={extras[meal.id] ?? 0}
                      max={10}
                      onChange={(qty) => onChange(meal.id, qty, true)}
                      label={sprintf(__('Extra %1$s on %2$s', 'logicweft-meals'), meal.name, title)}
                      decreaseLabel={sprintf(__('One less extra %s', 'logicweft-meals'), meal.name)}
                      increaseLabel={sprintf(__('One more extra %s', 'logicweft-meals'), meal.name)}
                    />
                  </li>
                ))
            : null}
        </ul>
      )}
    </div>
  );
}
