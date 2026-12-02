import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';
import { defineConfig, type Alias, type Plugin } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';

/**
 * React and Workbox name documentation hosts in their error messages (they never fetch them). The zip check allows
 * no unreviewed URL host in shipped JS (CLAUDE.md), so the message keeps its code and drops the link.
 */
function stripDocUrls(): Plugin {
  const urls = [/https:\/\/reactjs\.org\/docs\/error-decoder\.html\?invariant=/g, /https:\/\/bit\.ly\/[A-Za-z0-9_-]+/g];
  const replace = (code: string) => urls.reduce((out, url) => out.replace(url, 'react-error:'), code);
  return {
    name: 'lwmeals-strip-doc-urls',
    enforce: 'post',
    generateBundle(_options, bundle) {
      for (const chunk of Object.values(bundle)) {
        if (chunk.type !== 'chunk') continue;
        chunk.code = replace(chunk.code);
      }
    },
  };
}

/**
 * The production build uses WordPress's React (script handles react, react-dom, react-jsx-runtime), which the shell
 * prints first, instead of bundling its own copy (Plugin Check `inlined_react`). Vitest keeps the npm package.
 */
const wordpressReact: Alias[] = [
  { find: /^react\/jsx-runtime$/, replacement: fileURLToPath(new URL('./src/wp/jsx-runtime.ts', import.meta.url)) },
  { find: /^react-dom\/client$/, replacement: fileURLToPath(new URL('./src/wp/react-dom-client.ts', import.meta.url)) },
  { find: /^react-dom$/, replacement: fileURLToPath(new URL('./src/wp/react-dom.ts', import.meta.url)) },
  { find: /^react$/, replacement: fileURLToPath(new URL('./src/wp/react.ts', import.meta.url)) },
];

// Built into assets/operator; wc-ops-core's shell reads .vite/manifest.json and prints the entry. The web manifest is
// a REST route, so the plugin only builds the service worker (src/sw.ts → sw.js), which precaches the app.
export default defineConfig(({ command, mode }) => ({
  base: './',
  resolve: { alias: command === 'build' && mode !== 'test' ? wordpressReact : [] },
  plugins: [
    react(),
    stripDocUrls(),
    VitePWA({
      strategies: 'injectManifest',
      srcDir: 'src',
      filename: 'sw.ts',
      injectRegister: false,
      manifest: false,
      injectManifest: { globPatterns: ['**/*.{js,css,png}'], rollupFormat: 'iife', plugins: [stripDocUrls()] },
    }),
  ],
  build: {
    outDir: fileURLToPath(new URL('../../assets/operator', import.meta.url)),
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    target: 'es2020',
    rollupOptions: { input: { main: fileURLToPath(new URL('./src/main.tsx', import.meta.url)) } },
  },
  test: { environment: 'jsdom', setupFiles: ['./src/test-setup.ts'] },
}));
