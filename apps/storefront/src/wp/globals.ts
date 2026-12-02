/**
 * WordPress's own React (script handles `react`, `react-dom`, `react-jsx-runtime`, WordPress 6.6+), which
 * Woo\Storefront declares as dependencies of the storefront app. The production build aliases `react`, `react-dom`,
 * `react-dom/client` and `react/jsx-runtime` to the files in this folder (vite.config.ts), so the bundle carries
 * no copy of React and follows WordPress when it upgrades (Plugin Check `inlined_react`).
 * Tests and the dev server use the npm packages.
 */
import type * as ReactNS from 'react';
import type * as ReactDOMNS from 'react-dom';
import type * as ReactDOMClientNS from 'react-dom/client';
import type * as JSXRuntimeNS from 'react/jsx-runtime';

interface WordPressReact {
  React: typeof ReactNS;
  ReactDOM: typeof ReactDOMNS & typeof ReactDOMClientNS;
  ReactJSXRuntime: typeof JSXRuntimeNS;
}

export const wp = window as unknown as WordPressReact;
