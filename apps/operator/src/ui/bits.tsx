import { Alert, Badge, Button } from '@logicweft/wc-ops-core-ui/components';
import { useEffect, useRef, type ReactNode } from 'react';
import { ApiError } from '../api';
import { FLAG, STATE, SUBSCRIPTION } from '../deliveries';
import { t, type Config } from '../config';
import type { DeliveryState, Flag, SubscriptionState } from '../types';

/** A loading or error state for a screen's data. */
export function LoadState({ config, error, onRetry }: { config: Config; error: Error | null; onRetry: () => void }) {
  if (!error) return <p className="lwmeals-op-loading lwmeals-muted">{t(config, 'loading')}</p>;
  return (
    <Alert
      tone="danger"
      title={t(config, 'loadError')}
      description={error.message}
      actions={
        <Button variant="secondary" size="staff" onClick={onRetry}>
          {t(config, 'retry')}
        </Button>
      }
    />
  );
}

/** "Someone else changed this", shown after a 409 with the current state already on screen. */
export function ConflictAlert({ config, onDismiss }: { config: Config; onDismiss: () => void }) {
  return (
    <Alert
      tone="warn"
      title={t(config, 'conflict')}
      description={t(config, 'conflictText')}
      actions={
        <Button variant="ghost" size="staff" onClick={onDismiss}>
          {t(config, 'close')}
        </Button>
      }
    />
  );
}

export function Tile({ label, value, sub }: { label: string; value: ReactNode; sub?: ReactNode }) {
  return (
    <div className="lwmeals-card lwmeals-op-tile">
      <span className="lwmeals-label lwmeals-muted">{label}</span>
      <span className="lwmeals-display-l lwmeals-tnum">{value}</span>
      {sub !== undefined && <span className="lwmeals-small lwmeals-muted">{sub}</span>}
    </div>
  );
}

export function stateWord(config: Config, state: DeliveryState): string {
  const entry = STATE[state];
  return entry ? t(config, entry[0]) : state;
}

export function StateBadge({ config, state }: { config: Config; state: DeliveryState }) {
  const entry = STATE[state];
  return <Badge tone={entry ? entry[1] : 'neutral'}>{stateWord(config, state)}</Badge>;
}

export function FlagBadges({ config, flags }: { config: Config; flags: Flag[] }) {
  return (
    <>
      {flags.map((flag) => {
        const entry = FLAG[flag];
        return (
          <Badge key={flag} tone={entry ? entry[1] : 'neutral'}>
            {entry ? t(config, entry[0]) : flag}
          </Badge>
        );
      })}
    </>
  );
}

export function SubscriptionBadge({ config, state }: { config: Config; state: SubscriptionState }) {
  const entry = SUBSCRIPTION[state];
  return <Badge tone={entry ? entry[1] : 'neutral'}>{entry ? t(config, entry[0]) : state}</Badge>;
}

/** The message of a failed write: the server's words, or "needs a connection" for a network failure. */
export function errorText(config: Config, error: unknown): string {
  if (error instanceof ApiError) return error.message || t(config, 'actionFailed');
  return t(config, 'needsConnection');
}

/** The current object from a 409 lwmeals_conflict, if the server sent it. */
export function conflictCurrent<T>(error: unknown): T | null {
  return error instanceof ApiError && error.isConflict && error.data.current ? (error.data.current as T) : null;
}

/** An error alert that scrolls itself into view. */
export function ErrorAlert({ text }: { text: string }) {
  const ref = useRef<HTMLDivElement | null>(null);
  useEffect(() => {
    ref.current?.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
  }, [text]);
  return (
    <div ref={ref} role="alert">
      <Alert tone="danger" title={text} />
    </div>
  );
}

/** A date picker on the business's calendar. */
export function DateField({ label, value, onChange, max }: { label: string; value: string; onChange: (date: string) => void; max?: string }) {
  return (
    <label className="lwmeals-op-date">
      <span className="lwmeals-label">{label}</span>
      <input className="lwmeals-input" type="date" value={value} max={max} onChange={(e) => e.target.value && onChange(e.target.value)} />
    </label>
  );
}
