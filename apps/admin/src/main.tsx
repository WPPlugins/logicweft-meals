/** Admin entry: mounts the screen PHP printed (#lwmeals-admin[data-screen]). */
import '@lwmeals/ui/tokens.css';
import '@lwmeals/ui/components.css';
import './styles.css';
import { UiPrefix } from '@logicweft/wc-ops-core-ui/components';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { createApi } from './api';
import { App } from './App';
import { makeT, readConfig } from './config';
import { AdminContext } from './context';

export function mount(root: HTMLElement | null = document.getElementById('lwmeals-admin')): boolean {
  const config = readConfig();
  if (!root || !config) return false;
  const value = { config, api: createApi(config), t: makeT(config.labels) };
  createRoot(root).render(
    <StrictMode>
      <UiPrefix value="lwmeals">
        <AdminContext.Provider value={value}>
          <App />
        </AdminContext.Provider>
      </UiPrefix>
    </StrictMode>,
  );
  return true;
}

mount();
