/** `react-dom/client` in the production build: WordPress's `react-dom` script carries createRoot; see react.ts. */
import type * as Client from 'react-dom/client';

const D = (globalThis as unknown as { ReactDOM: typeof Client }).ReactDOM;

export const { createRoot, hydrateRoot } = D;
