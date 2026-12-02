import { Alert, Badge, Button, useClasses } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useState } from 'react';
import { ApiError } from '../api';
import { LoadError, Loading, SaveError } from '../common';
import { errorText, useAdmin, useLoad } from '../context';
import type { KitchenDay, KitchenDaysPayload } from '../types';

/** `Y-m-d` plus days, in UTC so daylight saving never shifts the date. */
export function addDays(date: string, days: number): string {
  const d = new Date(`${date}T00:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

interface Row {
  capacity: string;
  closed: boolean;
  reason: string;
}

/** Kitchen days: meals per day (overriding the setting) and closed days such as public holidays, four weeks at a time. */
export function KitchenDays() {
  const { api, t, config } = useAdmin();
  const cx = useClasses();
  const [from, setFrom] = useState(config.today);
  const load = useLoad(() => api.get<KitchenDaysPayload>('admin/kitchen-days', { from, to: addDays(from, 27) }), `kitchen-${from}`);
  const [rows, setRows] = useState<Record<string, Row>>({});
  const [busy, setBusy] = useState('');
  const [message, setMessage] = useState('');
  const [conflict, setConflict] = useState(false);
  const [notice, setNotice] = useState('');

  useEffect(() => {
    if (!load.data) return;
    const next: Record<string, Row> = {};
    load.data.days.forEach((d) => {
      next[d.date] = { capacity: String(d.capacity), closed: d.closed, reason: d.reason };
    });
    setRows(next);
  }, [load.data]);

  if (load.error) return <LoadError message={load.error} onRetry={load.reload} />;
  if (!load.data) return <Loading />;
  const data = load.data;
  const fmt = new Intl.DateTimeFormat(config.locale, { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });

  const save = async (day: KitchenDay, confirm = false) => {
    const row = rows[day.date];
    if (!row) return;
    setBusy(day.date);
    setMessage('');
    setNotice('');
    try {
      await api.send('PUT', `admin/kitchen-days/${day.date}`, {
        capacity: Number(row.capacity || 0),
        closed: row.closed,
        reason: row.reason,
        version: day.version,
        ...(confirm ? { confirm: true } : {}),
      });
      setNotice(t('daySaved', fmt.format(new Date(`${day.date}T00:00:00Z`))));
      load.reload();
    } catch (e) {
      if (e instanceof ApiError && e.code === 'lwmeals_confirm' && window.confirm(e.message)) {
        setBusy('');
        await save(day, true);
        return;
      }
      setConflict(e instanceof ApiError && e.isConflict);
      setMessage(errorText(e, t));
    } finally {
      setBusy('');
    }
  };

  return (
    <div className={cx('admin__stack')}>
      <p className={cx('admin__muted')}>{t('kitchenIntro', data.default_capacity === 0 ? t('noLimit') : data.default_capacity)}</p>
      <div className={cx('admin__toolbar')}>
        <div className={cx('admin__toolbar-group')}>
          <Button variant="secondary" size="sm" onClick={() => setFrom(addDays(from, -28))}>
            {t('earlier')}
          </Button>
          <Button variant="secondary" size="sm" onClick={() => setFrom(config.today)}>
            {t('today')}
          </Button>
          <Button variant="secondary" size="sm" onClick={() => setFrom(addDays(from, 28))}>
            {t('later')}
          </Button>
        </div>
      </div>
      {notice && <Alert tone="info" title={notice} />}
      <SaveError message={message} conflict={conflict} onReload={() => { setMessage(''); load.reload(); }} />
      <table className={cx('admin__table')}>
        <thead>
          <tr>
            <th scope="col">{t('day')}</th>
            <th scope="col">{t('mealsPerDay')}</th>
            <th scope="col">{t('taken')}</th>
            <th scope="col">{t('closedDay')}</th>
            <th scope="col">{t('reason')}</th>
            <th scope="col">{t('actions')}</th>
          </tr>
        </thead>
        <tbody>
          {data.days.map((d) => {
            const row = rows[d.date] ?? { capacity: String(d.capacity), closed: d.closed, reason: d.reason };
            const set = (patch: Partial<Row>) => setRows((all) => ({ ...all, [d.date]: { ...row, ...patch } }));
            const label = fmt.format(new Date(`${d.date}T00:00:00Z`));
            const dirty = row.capacity !== String(d.capacity) || row.closed !== d.closed || row.reason !== d.reason;
            return (
              <tr key={d.date}>
                <td>
                  {label} {d.closed && <Badge tone="warn">{t('closed')}</Badge>}
                </td>
                <td>
                  <input
                    className={cx('input', 'admin__narrow')}
                    type="number"
                    min={0}
                    aria-label={t('mealsOn', label)}
                    value={row.capacity}
                    onChange={(e) => set({ capacity: e.target.value })}
                  />
                </td>
                <td>{d.taken}</td>
                <td>
                  <input type="checkbox" aria-label={t('closeDay', label)} checked={row.closed} onChange={(e) => set({ closed: e.target.checked })} />
                </td>
                <td>
                  <input className={cx('input')} type="text" maxLength={190} aria-label={t('reasonFor', label)} disabled={!row.closed} value={row.reason} onChange={(e) => set({ reason: e.target.value })} />
                </td>
                <td>
                  <Button size="sm" variant={dirty ? 'primary' : 'secondary'} disabled={!dirty || busy !== ''} onClick={() => void save(d)}>
                    {t('save')}
                  </Button>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}
