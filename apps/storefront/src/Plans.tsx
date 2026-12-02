import { Alert, Button, Chip, Field } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { api, ApiError } from './api';
import { config } from './config';
import { day, humanize, moment } from './format';
import { __, sprintf } from './i18n';
import type { CoverageResponse, Labels, PlanCard } from './types';


/** One line about a plan: "10 meals a week · Monday to Friday". */
export function planSummary(plan: PlanCard): string {
  const meals = plan.meals_per_delivery * plan.delivery_days.length;
  const cycle = plan.cycle_length === 'month' ? __('a month', 'logicweft-meals') : __('a week', 'logicweft-meals');
  /* translators: 1: meals per delivery, 2: deliveries a week. */
  const per = sprintf(__('%1$d meals per delivery, %2$d deliveries a week', 'logicweft-meals'), plan.meals_per_delivery, plan.delivery_days.length);
  return plan.kind === 'fixed' ? `${per} · ${__('fixed menu', 'logicweft-meals')}` : `${sprintf(__('%d meals a week', 'logicweft-meals'), meals)} · ${per} · ${cycle}`;
}

/**
 * The plans block (`lwmeals/plans`, `[lwmeals_plans]`): plan cards, then for the chosen plan the postcode check, the
 * delivery time, the first delivery and food preferences, and "Continue to checkout" (`POST public/cart`).
 */
export function Plans() {
  const [plans, setPlans] = useState<PlanCard[] | null>(null);
  const [labels, setLabels] = useState<Labels | null>(null);
  const [error, setError] = useState('');
  const [chosen, setChosen] = useState<PlanCard | null>(null);

  useEffect(() => {
    api
      .plans()
      .then((r) => {
        setPlans(r.plans);
        setLabels(r.labels);
      })
      .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)));
  }, []);

  if (error) return <Alert tone="danger" title={__('The meal plans could not be loaded.', 'logicweft-meals')} description={error} />;
  if (!plans) return <p className="lwmeals-loading">{__('Loading meal plans…', 'logicweft-meals')}</p>;
  if (plans.length === 0) return <p>{__('No meal plans are on offer right now.', 'logicweft-meals')}</p>;

  if (chosen) return <Subscribe plan={chosen} labels={labels} onBack={() => setChosen(null)} />;

  return (
    <ul className="lwmeals-plans" aria-label={__('Meal plans', 'logicweft-meals')}>
      {plans.map((plan) => (
        <li key={plan.id} className="lwmeals-plan-card">
          {plan.image ? <img src={plan.image.src} srcSet={plan.image.srcset} alt={plan.image.alt} loading="lazy" /> : null}
          <h3>{plan.name}</h3>
          <p className="lwmeals-muted">{planSummary(plan)}</p>
          <p className="lwmeals-price">
            {/* translators: 1: price, 2: "a week" or "a month". */}
            {sprintf(__('%1$s %2$s', 'logicweft-meals'), plan.price.formatted, plan.cycle_length === 'month' ? __('a month', 'logicweft-meals') : __('a week', 'logicweft-meals'))}
            {plan.price_per_meal ? <span className="lwmeals-muted"> · {sprintf(__('%s a meal', 'logicweft-meals'), plan.price_per_meal.formatted)}</span> : null}
          </p>
          {plan.diet_labels && plan.diet_labels.length > 0 ? (
            <p className="lwmeals-labels">
              {plan.diet_labels.map((key) => (
                <span key={key} className="lwmeals-label">
                  {labels?.diet_labels[key] ?? humanize(key)}
                </span>
              ))}
            </p>
          ) : null}
          {plan.first_delivery ? (
            <p className="lwmeals-muted">
              {sprintf(__('First delivery %s', 'logicweft-meals'), day(plan.first_delivery.date))}
            </p>
          ) : null}
          <Button variant="primary" block onClick={() => setChosen(plan)} aria-label={sprintf(__('Choose this plan: %s', 'logicweft-meals'), plan.name)}>
            {__('Choose this plan', 'logicweft-meals')}
          </Button>
        </li>
      ))}
    </ul>
  );
}

function Subscribe({ plan, labels, onBack }: { plan: PlanCard; labels: Labels | null; onBack: () => void }) {
  const cfg = config();
  const [postcode, setPostcode] = useState('');
  const [coverage, setCoverage] = useState<CoverageResponse | null>(null);
  const [checking, setChecking] = useState(false);
  const [slot, setSlot] = useState(0);
  const [start, setStart] = useState('');
  const [prefs, setPrefs] = useState<string[]>([]);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const preferences = labels?.preferences ?? cfg.preferences;

  const check = async () => {
    setChecking(true);
    setError('');
    try {
      const result = await api.coverage(postcode.trim(), cfg.country, plan.id);
      setCoverage(result);
      setSlot(result.slots.length === 1 ? (result.slots[0]?.id ?? 0) : 0);
      setStart(result.first_delivery?.date ?? '');
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setChecking(false);
    }
  };

  const submit = async () => {
    setBusy(true);
    setError('');
    try {
      const result = await api.cart({ plan: plan.id, postcode: postcode.trim(), country: cfg.country, slot_id: slot, start_on: start, preferences: prefs });
      window.location.assign(result.checkout_url);
    } catch (e) {
      setError(e instanceof ApiError || e instanceof Error ? e.message : String(e));
      setBusy(false);
    }
  };

  const needsSlot = cfg.requireSlot && (coverage?.slots.length ?? 0) > 0;
  const ready = coverage?.covered === true && start !== '' && (!needsSlot || slot > 0);

  return (
    <section className="lwmeals-subscribe" aria-labelledby="lwmeals-subscribe-title">
      <Button variant="ghost" size="sm" onClick={onBack}>
        {__('Back to all plans', 'logicweft-meals')}
      </Button>
      <h3 id="lwmeals-subscribe-title">{plan.name}</h3>
      <p className="lwmeals-muted">{planSummary(plan)}</p>

      <form
        className="lwmeals-postcode"
        onSubmit={(e) => {
          e.preventDefault();
          void check();
        }}
      >
        <Field label={__('Your postcode', 'logicweft-meals')} hint={__('We check that we deliver to you.', 'logicweft-meals')}>
          <input
            id="lwmeals-postcode"
            name="postcode"
            autoComplete="postal-code"
            value={postcode}
            onChange={(e) => {
              setPostcode(e.target.value);
              setCoverage(null);
            }}
            required
          />
        </Field>
        <Button type="submit" variant="secondary" disabled={checking || postcode.trim() === ''}>
          {checking ? __('Checking…', 'logicweft-meals') : __('Check postcode', 'logicweft-meals')}
        </Button>
      </form>

      {coverage?.covered === false ? <Alert tone="warn" title={__('We do not deliver to that postcode yet.', 'logicweft-meals')} /> : null}

      {coverage?.covered ? (
        <>
          <Alert
            tone="info"
            title={sprintf(__('We deliver to %s.', 'logicweft-meals'), coverage.zone?.name ?? postcode)}
            description={coverage.zone && coverage.zone.fee.amount !== '0' ? sprintf(__('Delivery %s each time.', 'logicweft-meals'), coverage.zone.fee.formatted) : __('Delivery is free.', 'logicweft-meals')}
          />
          {coverage.slots.length > 0 ? (
            <fieldset className="lwmeals-choices">
              <legend>{__('Delivery time', 'logicweft-meals')}</legend>
              {coverage.slots.map((s) => (
                <Chip key={s.id} selected={slot === s.id} onClick={() => setSlot(s.id)}>
                  {s.label}
                </Chip>
              ))}
            </fieldset>
          ) : null}
          {coverage.first_delivery ? (
            <fieldset className="lwmeals-choices">
              <legend>{__('First delivery', 'logicweft-meals')}</legend>
              {coverage.first_delivery.dates.slice(0, 7).map((d) => (
                <Chip key={d} selected={start === d} onClick={() => setStart(d)}>
                  {day(d, { weekday: 'short', day: 'numeric', month: 'short' })}
                </Chip>
              ))}
              {coverage.first_delivery.cutoff_at ? (
                <p className="lwmeals-muted">{sprintf(__('Order by %s for the first date.', 'logicweft-meals'), moment(coverage.first_delivery.cutoff_at))}</p>
              ) : null}
            </fieldset>
          ) : (
            <Alert tone="warn" title={__('There are no delivery dates open right now.', 'logicweft-meals')} />
          )}
          {Object.keys(preferences).length > 0 ? (
            <fieldset className="lwmeals-choices">
              <legend>{__('Food preferences (optional)', 'logicweft-meals')}</legend>
              {Object.entries(preferences).map(([key, label]) => (
                <Chip key={key} selected={prefs.includes(key)} onClick={() => setPrefs(prefs.includes(key) ? prefs.filter((p) => p !== key) : [...prefs, key])}>
                  {label}
                </Chip>
              ))}
            </fieldset>
          ) : null}
          {error ? <Alert tone="danger" title={error} /> : null}
          <Button variant="primary" block disabled={!ready || busy} onClick={() => void submit()}>
            {busy ? __('Adding to cart…', 'logicweft-meals') : __('Continue to checkout', 'logicweft-meals')}
          </Button>
        </>
      ) : error ? (
        <Alert tone="danger" title={error} />
      ) : null}
    </section>
  );
}
