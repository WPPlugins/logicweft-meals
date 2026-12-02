/** `react-dom` in the production build: WordPress's `react-dom` script (global `ReactDOM`); see react.ts. */
import type * as ReactDOMNamespace from 'react-dom';

const D = (globalThis as unknown as { ReactDOM: typeof ReactDOMNamespace }).ReactDOM;

export default D;
export const { createPortal, flushSync, unstable_batchedUpdates } = D;
