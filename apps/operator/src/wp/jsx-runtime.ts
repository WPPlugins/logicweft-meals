/** `react/jsx-runtime` in the production build: WordPress's `react-jsx-runtime` script (WordPress 6.6+); see react.ts. */
import type * as Runtime from 'react/jsx-runtime';

const J = (globalThis as unknown as { ReactJSXRuntime: typeof Runtime }).ReactJSXRuntime;

export const { jsx, jsxs, Fragment } = J;
