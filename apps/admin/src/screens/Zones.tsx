import { Alert, Badge, Button, Field, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, fieldError, LoadError, Loading, Panel, SaveError, TextInput } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { Zone, ZonesPayload } from '../types';

interface Draft {
  id: number;
  version: number;
  name: string;
  postcodes: string;
  fee: string;
  min_order: string;
  sort: string;
  active: boolean;
}

/** The body PUT/POST admin/zones expects: one postcode pattern per non-empty line. */
export function zoneBody(d: Draft): Record<string, unknown> {
  return {
    name: d.name.trim(),
    postcodes: d.postcodes
      .split('\n')
      .map((l) => l.trim())
      .filter((l) => l !== ''),
    fee: d.fee.trim() || '0',
    min_order: d.min_order.trim() || '0',
    sort: Number(d.sort || 0),
    active: d.active,
    ...(d.id ? { version: d.version } : {}),
  };
}

/** Delivery zones: postcodes in WooCommerce's shipping-zone syntax, a fee per delivery and a minimum per cycle. */
export function Zones() {
  const { api, t } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<ZonesPayload>('admin/zones'), 'zones');
  const [draft, setDraft] = useState<Draft | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [invalid, setInvalid] = useState<string[]>([]);
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const data = load.data;
  const money = (amount: string) => `${data.currency.symbol}${Number(amount).toFixed(data.currency.decimals)}`;

  const open = (zone: Zone | null) => {
    setErrors({});
    setInvalid([]);
    setMessage('');
    setConflict(false);
    setNotice('');
    setDraft(
      zone
        ? { ...zone, postcodes: zone.postcodes.join('\n'), sort: String(zone.sort) }
        : { id: 0, version: 0, name: '', postcodes: '', fee: '0', min_order: '0', sort: String(data.zones.length), active: true },
    );
  };

  const fail = (e: unknown) => {
    setErrors(e instanceof ApiError ? e.fields : {});
    setInvalid(e instanceof ApiError && Array.isArray(e.data.invalid) ? (e.data.invalid as string[]) : []);
    setConflict(e instanceof ApiError && e.isConflict);
    setMessage(errorText(e, t));
  };

  const save = async () => {
    if (!draft) return;
    setBusy(true);
    try {
      if (draft.id) await api.send('PUT', `admin/zones/${draft.id}`, zoneBody(draft));
      else await api.send('POST', 'admin/zones', zoneBody(draft));
      setDraft(null);
      setNotice(t('zoneSaved'));
      load.reload();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };

  const remove = async (zone: Zone) => {
    if (!window.confirm(t('confirmDeleteZone', zone.name))) return;
    setBusy(true);
    setMessage('');
    try {
      await api.send('DELETE', `admin/zones/${zone.id}`, { version: zone.version });
      setNotice(t('zoneDeleted'));
      load.reload();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('zonesIntro')}</p>
      <div className={cx('admin__toolbar')}>
        <Button onClick={() => open(null)}>{t('addZone')}</Button>
      </div>
      {notice && <Alert tone="info" title={notice} />}
      {!draft && <SaveError message={message} conflict={conflict} onReload={() => { setMessage(''); load.reload(); }} />}
      {draft && (
        <Panel title={draft.id ? t('editZone') : t('addZone')} onClose={() => setDraft(null)}>
          <SaveError message={message} conflict={conflict} onReload={() => { setDraft(null); setMessage(''); load.reload(); }} />
          <form
            className={cx('admin__form')}
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <TextInput label={t('zoneName')} required value={draft.name} onChange={(v) => setDraft({ ...draft, name: v })} error={fieldError(errors, 'name', t)} />
            <Field label={t('postcodes')} hint={invalid.length > 0 ? t('badPostcodes', invalid.join(', ')) : fieldError(errors, 'postcodes', t) || t('postcodesHint')} required>
              <textarea
                className={cx('input')}
                rows={6}
                aria-invalid={errors.postcodes ? true : undefined}
                value={draft.postcodes}
                onChange={(e) => setDraft({ ...draft, postcodes: e.target.value })}
              />
            </Field>
            <TextInput label={t('zoneFee', data.currency.symbol)} inputMode="decimal" value={draft.fee} onChange={(v) => setDraft({ ...draft, fee: v })} error={fieldError(errors, 'fee', t)} />
            <TextInput label={t('zoneMinimum', data.currency.symbol)} hint={t('zoneMinimumHint')} inputMode="decimal" value={draft.min_order} onChange={(v) => setDraft({ ...draft, min_order: v })} error={fieldError(errors, 'min_order', t)} />
            <TextInput label={t('sortOrder')} hint={t('zoneOrderHint')} type="number" min={0} value={draft.sort} onChange={(v) => setDraft({ ...draft, sort: v })} />
            <Check label={t('zoneActive')} checked={draft.active} onChange={(v) => setDraft({ ...draft, active: v })} />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy}>
                {t('saveZone')}
              </Button>
              <Button variant="ghost" type="button" onClick={() => setDraft(null)}>
                {t('cancel')}
              </Button>
            </div>
          </form>
        </Panel>
      )}
      {data.zones.length === 0 ? (
        <p className={cx('admin__muted')}>{t('noZones')}</p>
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('zoneName')}</th>
              <th scope="col">{t('postcodes')}</th>
              <th scope="col">{t('zoneFeeShort')}</th>
              <th scope="col">{t('zoneMinimumShort')}</th>
              <th scope="col">{t('status')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {data.zones.map((z) => (
              <tr key={z.id}>
                <td>{z.name}</td>
                <td>
                  {z.postcodes.slice(0, 6).join(', ')}
                  {z.postcodes.length > 6 ? ` ${t('andMore', z.postcodes.length - 6)}` : ''}
                </td>
                <td>{money(z.fee)}</td>
                <td>{money(z.min_order)}</td>
                <td>{z.active ? <Badge tone="success-soft">{t('on')}</Badge> : <Badge>{t('off')}</Badge>}</td>
                <td>
                  <div className={cx('admin__inline')}>
                    <Button size="sm" variant="secondary" onClick={() => open(z)}>
                      {t('edit')}
                    </Button>
                    <Button size="sm" variant="danger" disabled={busy} onClick={() => void remove(z)}>
                      {t('delete')}
                    </Button>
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
