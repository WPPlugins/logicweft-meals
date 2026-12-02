import { wp } from './globals';

// WordPress's react-dom build exposes createRoot and hydrateRoot on the ReactDOM global.
const ReactDOM = wp.ReactDOM;
export default ReactDOM;
export const { createRoot, hydrateRoot } = ReactDOM;
