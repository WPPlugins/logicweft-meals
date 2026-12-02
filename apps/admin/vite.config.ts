import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';
import { wordpressReact } from './wp-react';

export default defineConfig({
  base: './',
  plugins: [wordpressReact(), react()],
  build: {
    outDir: fileURLToPath(new URL('../../assets/admin', import.meta.url)),
    emptyOutDir: true,
    manifest: true,
    sourcemap: false,
    rollupOptions: { input: fileURLToPath(new URL('./src/main.tsx', import.meta.url)) },
  },
  test: { environment: 'jsdom' },
});
