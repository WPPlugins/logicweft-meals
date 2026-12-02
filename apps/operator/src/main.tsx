import '../../ui/tokens.css';
import '../../ui/components.css';
import './app.css';
import { workerNames, warmWhenControlled } from '@logicweft/wc-ops-core-ui';
import * as components from '@logicweft/wc-ops-core-ui/components';
import * as React from 'react';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { api, ns } from './api';
import { App } from './App';
import { readConfig } from './config';
import { OpsQueue } from './offline/queue';
import { idbQueue } from './offline/store';
import { installRegistry } from './registry';

const config = readConfig();
const queue = new OpsQueue({ config, store: idbQueue() });
// Add-on bundles registered on window.LwmealsOps before this module ran; drain them and hand them the app's own
// React and shared components, so a module never bundles a second React.
const registry = installRegistry(window, config.registryGlobal, {
  React,
  components,
  api: (path: string, init?: Parameters<typeof api>[2]) => api(config, ns(path), init),
});

const root = document.getElementById('lwmeals-operator');
if (root) {
  createRoot(root).render(
    <StrictMode>
      <App config={config} queue={queue} registry={registry} />
    </StrictMode>,
  );
}

if (config.swUrl && 'serviceWorker' in navigator) {
  void navigator.serviceWorker.register(config.swUrl, { scope: config.appPath }).then(() => {
    // Once the worker controls the page, fetch WordPress's React through it so a cold start offline has it.
    warmWhenControlled(navigator.serviceWorker, workerNames('lwmeals'), () => {
      document.querySelectorAll<HTMLScriptElement>('script[src*="/wp-includes/js/dist/vendor/react"]').forEach((script) => {
        void fetch(script.src, { credentials: 'same-origin' }).catch(() => undefined);
      });
    });
  });
}
