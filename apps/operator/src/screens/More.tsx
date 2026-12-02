import { forgetOfflineData, workerNames } from '@logicweft/wc-ops-core-ui';
import { Alert, Button } from '@logicweft/wc-ops-core-ui/components';
import type { ScreenProps } from '../App';
import { can, t } from '../config';
import { useApp, usePendingCount, useRegistry } from '../context';
import type { OpsRoute } from '../registry';

/**
 * More (everyone): the screens that do not fit the tab bar, add-on routes, links to the menu planner and settings in
 * wp-admin (the planner is a wp-admin screen, D-013), and sign out (which deletes anything still queued on this
 * device).
 */
export default function More(_props: ScreenProps) {
  const { config, queue, registry, go } = useApp();
  const pending = usePendingCount(queue);
  const routes = useRegistry<OpsRoute>(registry, (r) => r.routes()).filter((r) => can(config, r.capability));
  const screens = config.screens.filter((s) => s.slot === 'more' && s.id !== 'more');

  const signOut = async () => {
    await forgetOfflineData({ names: workerNames('lwmeals'), container: navigator.serviceWorker, caches: globalThis.caches, stores: [queue] });
    window.location.href = config.logoutUrl;
  };

  return (
    <section className="lwmeals-op-screen" aria-labelledby="lwmeals-more-title">
      <header className="lwmeals-op-head">
        <h1 id="lwmeals-more-title" className="lwmeals-title">{t(config, 'moreTitle')}</h1>
        <p className="lwmeals-muted">{t(config, 'signedInAs', `${config.user.name} · ${config.user.role}`)}</p>
      </header>
      {(screens.length > 0 || routes.length > 0) && (
        <ul className="lwmeals-op-list">
          {screens.map((s) => (
            <li key={s.id}>
              <Button variant="secondary" size="staff" block onClick={() => go(s.path)}>{s.label}</Button>
            </li>
          ))}
          {routes.map((r) => (
            <li key={r.id}>
              <Button variant="secondary" size="staff" block onClick={() => go(`/x${r.path}`)}>{r.title}</Button>
            </li>
          ))}
        </ul>
      )}
      {config.menusUrl && (
        <div className="lwmeals-op-stack">
          <a className="lwmeals-btn lwmeals-btn--secondary lwmeals-btn--staff lwmeals-btn--block" href={config.menusUrl}>
            <span>{t(config, 'menuPlanner')}</span>
          </a>
          <p className="lwmeals-small lwmeals-muted">{t(config, 'menuPlannerHint')}</p>
        </div>
      )}
      {config.adminUrl && config.adminUrl !== config.menusUrl && (
        <a className="lwmeals-btn lwmeals-btn--ghost lwmeals-btn--staff" href={config.adminUrl}>
          <span>{t(config, 'settings')}</span>
        </a>
      )}
      {pending > 0 && <Alert tone="warn" title={t(config, 'signOutPending', pending)} />}
      <Button variant="danger" size="staff" block onClick={() => void signOut()}>{t(config, 'signOut')}</Button>
      <p className="lwmeals-small lwmeals-muted">{t(config, 'version', config.version)}</p>
    </section>
  );
}
