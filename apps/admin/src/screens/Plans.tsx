import { Alert, Badge, Button, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, fieldError, LoadError, Loading, Panel, SaveError, Select, TextInput, weekdays } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { PlanRow, PlanRules, PlansPayload } from '../types';

/** The body PUT admin/plans/{id}/rules expects. */
export function rulesBody(r: PlanRules): Record<string, unknown> {
  return {
    kind: r.kind,
    cycle_length: r.cycle_length,
    meals_per_delivery: Number(r.meals_per_delivery),
    delivery_days: [...r.delivery_days].sort((a, b) => a - b),
    cutoff_mode: r.cutoff_mode,
    cutoff_days: Number(r.cutoff_days),
    cutoff_time: r.cutoff_time,
    default_rule: r.default_rule,
    skip_policy: r.skip_policy,
    delivery_value: r.delivery_value ?? '',
    extras: r.extras,
    active: r.active,
    version: r.version,
  };
}

/** Meal plans: every plan product with its rules; plans are created as WooCommerce products of the type "Meal plan". */
export function Plans() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<PlansPayload>('admin/plans'), 'plans');
  const [editing, setEditing] = useState<{ plan: PlanRow; rules: PlanRules } | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const data = load.data;
  const days = weekdays(config.locale, config.weekStart);
  const dayName = (id: number) => days.find((d) => d.id === id)?.label ?? String(id);
  const dateFmt = new Intl.DateTimeFormat(config.locale, { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });

  const open = (plan: PlanRow) => {
    setErrors({});
    setMessage('');
    setConflict(false);
    setNotice('');
    setEditing({ plan, rules: { ...plan.rules } });
  };

  const save = async () => {
    if (!editing) return;
    setBusy(true);
    try {
      const saved = await api.send<PlanRules>('PUT', `admin/plans/${editing.plan.id}/rules`, rulesBody(editing.rules));
      setEditing(null);
      setNotice(saved.applies_from ? t('rulesSavedFrom', saved.applies_from) : t('rulesSaved'));
      load.reload();
    } catch (e) {
      setErrors(e instanceof ApiError ? e.fields : {});
      setConflict(e instanceof ApiError && e.isConflict);
      setMessage(errorText(e, t));
    } finally {
      setBusy(false);
    }
  };

  const r = editing?.rules;
  const set = (patch: Partial<PlanRules>) => editing && setEditing({ ...editing, rules: { ...editing.rules, ...patch } });

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('plansIntro')}</p>
      <div className={cx('admin__toolbar')}>
        <a className={cx('btn', 'btn--primary')} href={data.new_url}>
          {t('addPlan')}
        </a>
      </div>
      {notice && <Alert tone="info" title={notice} />}
      {editing && r && (
        <Panel title={t('rulesFor', editing.plan.name)} onClose={() => setEditing(null)}>
          <SaveError message={message} conflict={conflict} onReload={() => { setEditing(null); setMessage(''); load.reload(); }} />
          <form
            className={cx('admin__form')}
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <Select label={t('kind')} hint={t('kindHint')} value={r.kind} onChange={(v) => set({ kind: v as PlanRules['kind'] })} options={[{ value: 'choose', label: t('kind_choose') }, { value: 'fixed', label: t('kind_fixed') }]} />
            <Select label={t('cycle')} value={r.cycle_length} onChange={(v) => set({ cycle_length: v as PlanRules['cycle_length'] })} options={[{ value: 'week', label: t('cycle_week') }, { value: 'month', label: t('cycle_month') }]} />
            <TextInput label={t('mealsPerDelivery')} type="number" min={1} max={50} value={r.meals_per_delivery} onChange={(v) => set({ meals_per_delivery: Number(v) })} error={fieldError(errors, 'meals_per_delivery', t)} />
            <fieldset className={cx('admin__fieldset')}>
              <legend>{t('deliveryDays')}</legend>
              {errors.delivery_days && <p className={cx('field__hint')}>{fieldError(errors, 'delivery_days', t)}</p>}
              {days.map((d) => (
                <Check key={d.id} label={d.label} checked={r.delivery_days.includes(d.id)} onChange={(on) => set({ delivery_days: on ? [...r.delivery_days, d.id] : r.delivery_days.filter((x) => x !== d.id) })} />
              ))}
            </fieldset>
            <Select label={t('cutoff')} hint={t('cutoffHint')} value={r.cutoff_mode} onChange={(v) => set({ cutoff_mode: v as PlanRules['cutoff_mode'] })} options={[{ value: 'week', label: t('cutoff_week') }, { value: 'delivery', label: t('cutoff_delivery') }]} />
            <div className={cx('admin__inline')}>
              <TextInput label={t('daysBefore')} type="number" min={0} max={14} value={r.cutoff_days} onChange={(v) => set({ cutoff_days: Number(v) })} error={fieldError(errors, 'cutoff_days', t)} />
              <TextInput label={t('atTime', config.timezone)} type="time" value={r.cutoff_time} onChange={(v) => set({ cutoff_time: v })} error={fieldError(errors, 'cutoff_time', t)} />
            </div>
            <Select label={t('defaultRule')} value={r.default_rule} onChange={(v) => set({ default_rule: v as PlanRules['default_rule'] })} options={[{ value: 'chef', label: t('rule_chef') }, { value: 'repeat', label: t('rule_repeat') }]} />
            <Select label={t('skipPolicy')} value={r.skip_policy} onChange={(v) => set({ skip_policy: v as PlanRules['skip_policy'] })} options={[{ value: 'reduce', label: t('skip_reduce') }, { value: 'credit', label: t('skip_credit') }]} />
            <TextInput label={t('deliveryValue')} hint={t('deliveryValueHint')} inputMode="decimal" value={r.delivery_value ?? ''} onChange={(v) => set({ delivery_value: v })} error={fieldError(errors, 'delivery_value', t)} />
            <Check label={t('extras')} hint={t('extrasHint')} checked={r.extras} onChange={(v) => set({ extras: v })} />
            <Check label={t('planActive')} hint={t('planActiveHint')} checked={r.active} onChange={(v) => set({ active: v })} />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy || r.delivery_days.length === 0}>
                {t('saveRules')}
              </Button>
              <Button variant="ghost" type="button" onClick={() => setEditing(null)}>
                {t('cancel')}
              </Button>
            </div>
          </form>
        </Panel>
      )}
      {data.plans.length === 0 ? (
        <p className={cx('admin__muted')}>{t('noPlans')}</p>
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('plan')}</th>
              <th scope="col">{t('price')}</th>
              <th scope="col">{t('rules')}</th>
              <th scope="col">{t('firstDelivery')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {data.plans.map((p) => (
              <tr key={p.id}>
                <td>
                  <strong>{p.name}</strong> {p.status !== 'publish' && <Badge>{t('notPublished')}</Badge>} {!p.rules.active && <Badge tone="warn">{t('closedToNew')}</Badge>}
                </td>
                <td>{p.rules.cycle_length === 'month' ? t('pricePerMonth', p.price.formatted) : t('pricePerWeek', p.price.formatted)}</td>
                <td>
                  {p.has_rules ? (
                    <>
                      {p.rules.kind === 'fixed' ? t('kind_fixed') : t('kind_choose')} · {t('mealsEach', p.rules.meals_per_delivery)} · {p.rules.delivery_days.map(dayName).join(', ')}
                    </>
                  ) : (
                    <Badge tone="warn">{t('noRulesYet')}</Badge>
                  )}
                </td>
                <td>{p.first_delivery ? dateFmt.format(new Date(`${p.first_delivery.date}T00:00:00Z`)) : '—'}</td>
                <td>
                  <div className={cx('admin__inline')}>
                    <Button size="sm" variant="secondary" onClick={() => open(p)}>
                      {t('editRules')}
                    </Button>
                    <a className={cx('btn', 'btn--ghost', 'btn--sm')} href={`${config.links.menus}&plan=${p.id}`}>
                      {t('planMenus')}
                    </a>
                    <a className={cx('btn', 'btn--ghost', 'btn--sm')} href={p.edit_url}>
                      {t('editProduct')}
                    </a>
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </div>
  );
}
