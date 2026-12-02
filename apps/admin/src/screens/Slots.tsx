import { Alert, Badge, Button, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useState } from 'react';
import { ApiError } from '../api';
import { Check, fieldError, LoadError, Loading, Panel, SaveError, TextInput, weekdays } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { Slot, SlotsPayload } from '../types';

interface Draft {
  id: number;
  version: number;
  label: string;
  starts: string;
  ends: string;
  weekdays: number[];
  capacity: string;
  sort: string;
  active: boolean;
}

/** The body PUT/POST admin/slots expects. */
export function slotBody(d: Draft): Record<string, unknown> {
  return {
    label: d.label.trim(),
    starts: d.starts,
    ends: d.ends,
    weekdays: [...d.weekdays].sort((a, b) => a - b),
    capacity: Number(d.capacity || 0),
    sort: Number(d.sort || 0),
    active: d.active,
    ...(d.id ? { version: d.version } : {}),
  };
}

/** Delivery slots: named windows customers choose once for their subscription, with deliveries per date. */
export function Slots() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const load = useLoad(() => api.get<SlotsPayload>('admin/slots'), 'slots');
  const [draft, setDraft] = useState<Draft | null>(null);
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

  const open = (slot: Slot | null) => {
    setErrors({});
    setMessage('');
    setConflict(false);
    setNotice('');
    setDraft(
      slot
        ? { ...slot, capacity: String(slot.capacity), sort: String(slot.sort) }
        : { id: 0, version: 0, label: '', starts: '12:00', ends: '13:30', weekdays: [1, 2, 3, 4, 5], capacity: String(data.default_capacity), sort: String(data.slots.length), active: true },
    );
  };

  const fail = (e: unknown) => {
    setErrors(e instanceof ApiError ? e.fields : {});
    setConflict(e instanceof ApiError && e.isConflict);
    setMessage(errorText(e, t));
  };

  const save = async () => {
    if (!draft) return;
    setBusy(true);
    try {
      if (draft.id) await api.send('PUT', `admin/slots/${draft.id}`, slotBody(draft));
      else await api.send('POST', 'admin/slots', slotBody(draft));
      setDraft(null);
      setNotice(t('slotSaved'));
      load.reload();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };

  const remove = async (slot: Slot) => {
    if (!window.confirm(t('confirmDeleteSlot', slot.label))) return;
    setBusy(true);
    setMessage('');
    try {
      await api.send('DELETE', `admin/slots/${slot.id}`, { version: slot.version });
      setNotice(t('slotDeleted'));
      load.reload();
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('slotsIntro', data.timezone)}</p>
      <div className={cx('admin__toolbar')}>
        <Button onClick={() => open(null)}>{t('addSlot')}</Button>
      </div>
      {notice && <Alert tone="info" title={notice} />}
      {!draft && <SaveError message={message} conflict={conflict} onReload={() => { setMessage(''); load.reload(); }} />}
      {draft && (
        <Panel title={draft.id ? t('editSlot') : t('addSlot')} onClose={() => setDraft(null)}>
          <SaveError message={message} conflict={conflict} onReload={() => { setDraft(null); setMessage(''); load.reload(); }} />
          <form
            className={cx('admin__form')}
            onSubmit={(e) => {
              e.preventDefault();
              void save();
            }}
          >
            <TextInput label={t('slotLabel')} hint={t('slotLabelHint')} required value={draft.label} onChange={(v) => setDraft({ ...draft, label: v })} error={fieldError(errors, 'label', t)} />
            <div className={cx('admin__inline')}>
              <TextInput label={t('starts')} type="time" required value={draft.starts} onChange={(v) => setDraft({ ...draft, starts: v })} error={fieldError(errors, 'starts', t)} />
              <TextInput label={t('ends')} type="time" required value={draft.ends} onChange={(v) => setDraft({ ...draft, ends: v })} error={fieldError(errors, 'ends', t)} />
            </div>
            <fieldset className={cx('admin__fieldset')}>
              <legend>{t('slotDays')}</legend>
              {errors.weekdays && <p className={cx('field__hint')}>{fieldError(errors, 'weekdays', t)}</p>}
              {days.map((d) => (
                <Check
                  key={d.id}
                  label={d.label}
                  checked={draft.weekdays.includes(d.id)}
                  onChange={(on) => setDraft({ ...draft, weekdays: on ? [...draft.weekdays, d.id] : draft.weekdays.filter((w) => w !== d.id) })}
                />
              ))}
            </fieldset>
            <TextInput label={t('slotCapacity')} hint={t('zeroNoLimit')} type="number" min={0} value={draft.capacity} onChange={(v) => setDraft({ ...draft, capacity: v })} error={fieldError(errors, 'capacity', t)} />
            <TextInput label={t('sortOrder')} type="number" min={0} value={draft.sort} onChange={(v) => setDraft({ ...draft, sort: v })} />
            <Check label={t('slotActive')} hint={t('slotActiveHint')} checked={draft.active} onChange={(v) => setDraft({ ...draft, active: v })} />
            <div className={cx('admin__actions')}>
              <Button type="submit" disabled={busy}>
                {t('saveSlot')}
              </Button>
              <Button variant="ghost" type="button" onClick={() => setDraft(null)}>
                {t('cancel')}
              </Button>
            </div>
          </form>
        </Panel>
      )}
      {data.slots.length === 0 ? (
        <p className={cx('admin__muted')}>{t('noSlots')}</p>
      ) : (
        <table className={cx('admin__table')}>
          <thead>
            <tr>
              <th scope="col">{t('slotLabel')}</th>
              <th scope="col">{t('time')}</th>
              <th scope="col">{t('slotDays')}</th>
              <th scope="col">{t('slotCapacity')}</th>
              <th scope="col">{t('status')}</th>
              <th scope="col">{t('actions')}</th>
            </tr>
          </thead>
          <tbody>
            {data.slots.map((s) => (
              <tr key={s.id}>
                <td>{s.label}</td>
                <td>
                  {s.starts}–{s.ends}
                </td>
                <td>{s.weekdays.map(dayName).join(', ')}</td>
                <td>{s.capacity === 0 ? t('noLimit') : s.capacity}</td>
                <td>{s.active ? <Badge tone="success-soft">{t('on')}</Badge> : <Badge>{t('off')}</Badge>}</td>
                <td>
                  <div className={cx('admin__inline')}>
                    <Button size="sm" variant="secondary" onClick={() => open(s)}>
                      {t('edit')}
                    </Button>
                    <Button size="sm" variant="danger" disabled={busy} onClick={() => void remove(s)}>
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
