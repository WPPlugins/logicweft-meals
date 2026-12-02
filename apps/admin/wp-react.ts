/**
 * Build-time only: React comes from WordPress (script handles `react`, `react-dom`, `react-jsx-runtime`, WordPress
 * 6.6+), not from the bundle. Plugin Check refuses bundles that inline React ("inlined_react"), because a copy
 * pinned in the plugin breaks when WordPress upgrades React. Each import of react, react-dom, react-dom/client or
 * react/jsx-runtime becomes a tiny module that re-exports the window global WordPress's script defines; PHP enqueues
 * those handles before the app's module (Menus\Admin\Screens::enqueue). Tests still run against the npm React.
 */
import { createRequire } from 'node:module';
import type { Plugin } from 'vite';

const require = createRequire(import.meta.url);
const PREFIX = '\0lwmeals-wp:';

function names(pkg: string): string[] {
  const mod = require(pkg) as Record<string, unknown>;
  return Object.keys(mod).filter((k) => k !== 'default' && k !== '__esModule' && /^[A-Za-z_$][\w$]*$/.test(k));
}

const GLOBALS: Record<string, { global: string; exports: () => string[] }> = {
  react: { global: 'React', exports: () => names('react') },
  'react-dom': { global: 'ReactDOM', exports: () => names('react-dom') },
  'react-dom/client': { global: 'ReactDOM', exports: () => ['createRoot', 'hydrateRoot'] },
  'react/jsx-runtime': { global: 'ReactJSXRuntime', exports: () => ['jsx', 'jsxs', 'Fragment'] },
  'react/jsx-dev-runtime': { global: 'ReactJSXRuntime', exports: () => ['jsx', 'jsxs', 'Fragment'] },
};

export function wordpressReact(): Plugin {
  return {
    name: 'lwmeals-wordpress-react',
    apply: 'build',
    enforce: 'pre',
    resolveId(id) {
      return id in GLOBALS ? PREFIX + id : null;
    },
    load(id) {
      if (!id.startsWith(PREFIX)) return null;
      const entry = GLOBALS[id.slice(PREFIX.length)];
      if (!entry) return null;
      const list = entry.exports();
      return [
        `const lib = window[${JSON.stringify(entry.global)}];`,
        'export default lib;',
        `export const { ${list.join(', ')} } = lib;`,
      ].join('\n');
    },
  };
}
