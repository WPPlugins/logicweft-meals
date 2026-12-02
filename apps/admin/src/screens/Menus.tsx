import { Alert, Badge, Button, Field, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { ApiError } from '../api';
import { LoadError, Loading, SaveError } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { MealCard, MealsPayload, MenuItemRow, MenusPayload, MenuWeek, PlanRules, PlansPayload } from '../types';
import { addDays } from './KitchenDays';

/** The plan in the address (`&plan=12`), or 0. */
export function planFromUrl(search: string): number {
  const id = Number(new URLSearchParams(search).get('plan') ?? 0);
  return Number.isInteger(id) && id > 0 ? id : 0;
}

/** The body PUT admin/menus/{id}/items expects, in display order. */
export function itemsBody(items: MenuItemRow[], version: number): { version: number; items: Omit<MenuItemRow, 'meal'>[] } {
  return {
    version,
    items: items.map((i, sort) => ({
      meal_id: i.meal_id,
      delivery_date: i.delivery_date,
      is_default: i.extra ? false : i.is_default,
      default_rank: i.default_rank,
      extra: i.extra,
      sort,
    })),
  };
}

/** The delivery dates no included dish is offered on (the server refuses to publish until there are none). */
export function missingDates(week: MenuWeek, items: MenuItemRow[]): string[] {
  return week.days
    .filter((d) => !d.closed)
    .map((d) => d.date)
    .filter((date) => !items.some((i) => !i.extra && (i.delivery_date === null || i.delivery_date === date)));
}

/** Menu planner (docs/decisions.md D-013): a plan's menus two weeks at a time, with defaults, extras, copy and publish. */
export function Menus() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const plans = useLoad(() => api.get<PlansPayload>('admin/plans'), 'plans');
  const [plan, setPlan] = useState(() => planFromUrl(window.location.search));
  const [from, setFrom] = useState(config.today);
  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');
  const meals = useLoad(() => api.get<MealsPayload>('admin/meals', { search: query }), `meals-${query}`);
  const menus = useLoad(
    () => (plan ? api.get<MenusPayload>('admin/menus', { plan, from, weeks: 2 }) : Promise.resolve(null)),
    `menus-${plan}-${from}`,
  );

  useEffect(() => {
    const first = plans.data?.plans[0];
    if (!plan && first) setPlan(first.id);
  }, [plans.data, plan]);

  if (plans.error) return <LoadError message={plans.error} onRetry={plans.reload} />;
  if (!plans.data) return <Loading />;
  if (plans.data.plans.length === 0) {
    return (
      <div className={cx('admin__stack')}>
        <p className={cx('admin__muted')}>{t('noPlansForMenus')}</p>
        <a className={cx('btn', 'btn--primary')} href={plans.data.new_url}>
          {t('addPlan')}
        </a>
      </div>
    );
  }

  return (
    <div className={cx('admin__stack')}>
      <div className={cx('admin__toolbar')}>
        <div className={cx('admin__toolbar-group')}>
          <Field label={t('plan')}>
            <select className={cx('input')} value={plan} onChange={(e) => setPlan(Number(e.target.value))}>
              {plans.data.plans.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.name}
                </option>
              ))}
            </select>
          </Field>
        </div>
        <div className={cx('admin__toolbar-group')}>
          <Button variant="secondary" size="sm" onClick={() => setFrom(addDays(menus.data?.from ?? from, -14))}>
            {t('earlier')}
          </Button>
          <Button variant="secondary" size="sm" onClick={() => setFrom(config.today)}>
            {t('thisWeek')}
          </Button>
          <Button variant="secondary" size="sm" onClick={() => setFrom(addDays(menus.data?.from ?? from, 14))}>
            {t('later')}
          </Button>
        </div>
      </div>
      <form
        className={cx('admin__inline')}
        onSubmit={(e) => {
          e.preventDefault();
          setQuery(search.trim());
        }}
      >
        <input className={cx('input')} type="search" aria-label={t('searchMeals')} placeholder={t('searchMeals')} value={search} onChange={(e) => setSearch(e.target.value)} />
        <Button type="submit" variant="secondary" size="sm">
          {t('search')}
        </Button>
        {meals.data && meals.data.items.length === 0 && (
          <span className={cx('admin__muted')}>
            {t('noMeals')} <a href={meals.data.new_url}>{t('addMeal')}</a>
          </span>
        )}
      </form>
      {menus.error && <LoadError message={menus.error} onRetry={menus.reload} />}
      {!menus.data ? (
        <Loading />
      ) : (
        menus.data.weeks.map((w) => (
          <WeekEditor key={`${w.week_start}-${w.menu?.version ?? 0}`} week={w} rules={menus.data!.rules} meals={meals.data?.items ?? []} onChanged={menus.reload} />
        ))
      )}
    </div>
  );
}

function WeekEditor({ week, rules, meals, onChanged }: { week: MenuWeek; rules: PlanRules; meals: MealCard[]; onChanged: () => void }) {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const [items, setItems] = useState<MenuItemRow[]>(week.items);
  const [adding, setAdding] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [notice, setNotice] = useState('');
  const dayFmt = new Intl.DateTimeFormat(config.locale, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
  const weekFmt = new Intl.DateTimeFormat(config.locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
  const timeFmt = new Intl.DateTimeFormat(config.locale, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: config.timezone });
  const label = (date: string) => dayFmt.format(new Date(`${date}T00:00:00Z`));
  const dirty = JSON.stringify(itemsBody(items, 0)) !== JSON.stringify(itemsBody(week.items, 0));
  const missing = missingDates(week, items);
  const mealName = (id: number) => items.find((i) => i.meal_id === id)?.meal?.name ?? meals.find((m) => m.id === id)?.name ?? `#${id}`;
  const menu = week.menu;

  const run = async (work: () => Promise<unknown>, done: string) => {
    setBusy(true);
    setMessage('');
    setNotice('');
    try {
      await work();
      setNotice(done);
      onChanged();
    } catch (e) {
      setConflict(e instanceof ApiError && e.isConflict);
      if (e instanceof ApiError && e.code === 'lwmeals_menu_incomplete') {
        setMessage(t('menuIncomplete', ((e.data.dates as string[]) ?? []).map(label).join(', ')));
      } else if (e instanceof ApiError && Object.keys(e.fields).length > 0) {
        setMessage([...new Set(Object.values(e.fields))].map((code) => t(`error_${code}`)).join(' '));
      } else {
        setMessage(errorText(e, t));
      }
    } finally {
      setBusy(false);
    }
  };

  const create = (copy: boolean) =>
    run(async () => {
      const made = await api.send<MenuWeek>('POST', 'admin/menus', { plan_id: rules.plan_id, week_start: week.week_start });
      if (copy && made.menu) await api.send('POST', `admin/menus/${made.menu.id}/copy`, { from_week: addDays(week.week_start, -7), version: made.menu.version });
    }, t('menuCreated'));

  const update = (index: number, patch: Partial<MenuItemRow>) => setItems((all) => all.map((i, n) => (n === index ? { ...i, ...patch } : i)));
  const move = (index: number, by: number) =>
    setItems((all) => {
      const next = [...all];
      const [it] = next.splice(index, 1);
      if (it) next.splice(Math.max(0, Math.min(next.length, index + by)), 0, it);
      return next;
    });

  const add = () => {
    const meal = meals.find((m) => m.id === Number(adding));
    if (!meal) return;
    setItems((all) => [...all, { meal_id: meal.id, delivery_date: null, is_default: false, default_rank: 0, extra: false, sort: all.length, meal }]);
    setAdding('');
  };

  return (
    <section className={cx('admin__week')} aria-label={t('weekOf', weekFmt.format(new Date(`${week.week_start}T00:00:00Z`)))}>
      <header className={cx('admin__toolbar')}>
        <h2 className={cx('admin__h2')}>{t('weekOf', weekFmt.format(new Date(`${week.week_start}T00:00:00Z`)))}</h2>
        {menu ? (
          menu.status === 'published' ? (
            <Badge tone="success">{t('published')}</Badge>
          ) : (
            <Badge tone="warn">{t('draft')}</Badge>
          )
        ) : (
          <Badge>{t('noMenu')}</Badge>
        )}
      </header>
      <ul className={cx('admin__days')}>
        {week.days.map((d) => (
          <li key={d.date}>
            <strong>{label(d.date)}</strong>
            {d.closed ? (
              <Badge tone="warn">{d.reason ? t('closedBecause', d.reason) : t('closed')}</Badge>
            ) : (
              <span className={cx('admin__muted')}>{d.cutoff_at ? t('cutoffAt', timeFmt.format(new Date(d.cutoff_at))) : ''}</span>
            )}
            {!d.closed && d.capacity > 0 && <span className={cx('admin__muted')}>{t('placesTaken', d.taken, d.capacity)}</span>}
          </li>
        ))}
      </ul>
      {notice && <Alert tone="info" title={notice} />}
      <SaveError message={message} conflict={conflict} onReload={() => { setMessage(''); onChanged(); }} />
      {!menu ? (
        <div className={cx('admin__actions')}>
          <Button disabled={busy} onClick={() => void create(false)}>
            {t('createMenu')}
          </Button>
          <Button variant="secondary" disabled={busy} onClick={() => void create(true)}>
            {t('createFromLastWeek')}
          </Button>
        </div>
      ) : (
        <>
          {items.length === 0 ? (
            <p className={cx('admin__muted')}>{t('noDishes')}</p>
          ) : (
            <table className={cx('admin__table')}>
              <thead>
                <tr>
                  <th scope="col">{t('dish')}</th>
                  <th scope="col">{t('offeredOn')}</th>
                  <th scope="col">{t('chefsChoice')}</th>
                  {rules.extras && <th scope="col">{t('paidExtra')}</th>}
                  <th scope="col">{t('actions')}</th>
                </tr>
              </thead>
              <tbody>
                {items.map((i, n) => (
                  <tr key={`${i.meal_id}-${i.delivery_date ?? 'all'}-${i.extra ? 'x' : 'i'}-${n}`}>
                    <td>
                      {mealName(i.meal_id)}
                      {i.meal && i.meal.unsuitable_for.length > 0 && (
                        <span className={cx('admin__muted')}> · {t('notFor', i.meal.unsuitable_for.map((k) => config.lists.preferences[k] ?? k).join(', '))}</span>
                      )}
                    </td>
                    <td>
                      <select className={cx('input')} aria-label={t('offeredOnFor', mealName(i.meal_id))} value={i.delivery_date ?? ''} onChange={(e) => update(n, { delivery_date: e.target.value || null })}>
                        <option value="">{t('everyDeliveryDay')}</option>
                        {week.days.map((d) => (
                          <option key={d.date} value={d.date}>
                            {label(d.date)}
                          </option>
                        ))}
                      </select>
                    </td>
                    <td>
                      <div className={cx('admin__inline')}>
                        <input type="checkbox" aria-label={t('chefsChoiceFor', mealName(i.meal_id))} disabled={i.extra} checked={i.is_default && !i.extra} onChange={(e) => update(n, { is_default: e.target.checked })} />
                        {i.is_default && !i.extra && (
                          <input
                            className={cx('input', 'admin__narrow')}
                            type="number"
                            min={0}
                            max={999}
                            aria-label={t('rankFor', mealName(i.meal_id))}
                            value={i.default_rank}
                            onChange={(e) => update(n, { default_rank: Number(e.target.value) })}
                          />
                        )}
                      </div>
                    </td>
                    {rules.extras && (
                      <td>
                        <input type="checkbox" aria-label={t('paidExtraFor', mealName(i.meal_id))} checked={i.extra} onChange={(e) => update(n, { extra: e.target.checked })} />
                        {i.extra && i.meal && <span className={cx('admin__muted')}> {i.meal.price.formatted}</span>}
                      </td>
                    )}
                    <td>
                      <div className={cx('admin__inline')}>
                        <Button size="sm" variant="ghost" disabled={n === 0} aria-label={t('moveUp', mealName(i.meal_id))} onClick={() => move(n, -1)}>
                          ↑
                        </Button>
                        <Button size="sm" variant="ghost" disabled={n === items.length - 1} aria-label={t('moveDown', mealName(i.meal_id))} onClick={() => move(n, 1)}>
                          ↓
                        </Button>
                        <Button size="sm" variant="danger" onClick={() => setItems((all) => all.filter((_, k) => k !== n))}>
                          {t('remove')}
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <div className={cx('admin__inline')}>
            <select className={cx('input')} aria-label={t('addDish')} value={adding} onChange={(e) => setAdding(e.target.value)}>
              <option value="">{t('chooseDish')}</option>
              {meals.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                  {m.status !== 'publish' ? ` (${t('notPublished')})` : ''}
                </option>
              ))}
            </select>
            <Button variant="secondary" size="sm" disabled={!adding} onClick={add}>
              {t('addDish')}
            </Button>
          </div>
          {missing.length > 0 && <Alert tone="warn" title={t('menuIncomplete', missing.map(label).join(', '))} />}
          <div className={cx('admin__actions')}>
            <Button disabled={busy || !dirty} onClick={() => void run(() => api.send('PUT', `admin/menus/${menu.id}/items`, itemsBody(items, menu.version)), t('menuSaved'))}>
              {t('saveMenu')}
            </Button>
            <Button
              variant="secondary"
              disabled={busy || dirty || missing.length > 0}
              onClick={() => void run(() => api.send('POST', `admin/menus/${menu.id}/publish`, { version: menu.version }), t('menuPublished'))}
            >
              {menu.status === 'published' ? t('publishAgain') : t('publish')}
            </Button>
            <Button
              variant="ghost"
              disabled={busy}
              onClick={() => {
                if (items.length === 0 || window.confirm(t('confirmCopy'))) {
                  void run(() => api.send('POST', `admin/menus/${menu.id}/copy`, { from_week: addDays(week.week_start, -7), version: menu.version }), t('menuCopied'));
                }
              }}
            >
              {t('copyLastWeek')}
            </Button>
            {dirty && <span className={cx('admin__muted')}>{t('unsavedMenu')}</span>}
            {menu.status === 'published' && menu.published_at && !dirty && <span className={cx('admin__muted')}>{t('publishedAt', timeFmt.format(new Date(menu.published_at)))}</span>}
          </div>
        </>
      )}
    </section>
  );
}
