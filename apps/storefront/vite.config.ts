import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

const wp = (file: string) => fileURLToPath(new URL(`./src/wp/${file}`, import.meta.url));

// Built into assets/storefront as one classic script (IIFE) that the plans block, the menu block and My meal plan
// enqueue with WordPress's React as dependencies. PHP finds the file in .vite/manifest.json (Woo\Storefront). The build
// takes React from WordPress (src/wp); tests use the npm packages.
export default defineConfig(({ command }) => ({
  base: './',
  plugins: [react()],
  resolve:
    command === 'build'
      ? {
          alias: [
            { find: /^react\/jsx-runtime$/, replacement: wp('jsx-runtime.ts') },
            { find: /^react-dom\/client$/, replacement: wp('react-dom-client.ts') },
            { find: /^react-dom$/, replacement: wp('react-dom.ts') },
            { find: /^react$/, replacement: wp('react.ts') },
          ],
        }
      : {},
  // Names are kept (no identifier mangling), so the built file still calls __( '…', 'logicweft-meals' ): WP-CLI's
  // make-pot and WordPress.org's language packs find the picker's strings in assets/storefront, the file
  // wp_set_script_translations() loads translations for.
  esbuild: command === 'build' ? { minifyIdentifiers: false } : {},
  build: {
    outDir: fileURLToPath(new URL('../../assets/storefront', import.meta.url)),
    emptyOutDir: true,
    manifest: true,
    cssCodeSplit: false,
    target: 'es2019',
    rollupOptions: {
      input: fileURLToPath(new URL('./src/main.tsx', import.meta.url)),
      output: { format: 'iife', inlineDynamicImports: true, entryFileNames: 'storefront-[hash].js', assetFileNames: 'storefront-[hash][extname]' },
    },
  },
  test: { environment: 'jsdom', setupFiles: ['./src/test-setup.ts'] },
}));
