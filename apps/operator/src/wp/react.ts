/**
 * `react` in the production build: WordPress's own copy (script handle `react`, global `React`), which the shell
 * prints before the app (decision D-025, Plugin Check `inlined_react`). Tests and the dev server use the npm package.
 */
import type * as ReactNamespace from 'react';

const R = (globalThis as unknown as { React: typeof ReactNamespace }).React;

export default R;
export const {
  Children,
  Component,
  Fragment,
  Profiler,
  PureComponent,
  StrictMode,
  Suspense,
  cloneElement,
  createContext,
  createElement,
  createRef,
  forwardRef,
  isValidElement,
  lazy,
  memo,
  startTransition,
  useCallback,
  useContext,
  useDebugValue,
  useDeferredValue,
  useEffect,
  useId,
  useImperativeHandle,
  useInsertionEffect,
  useLayoutEffect,
  useMemo,
  useReducer,
  useRef,
  useState,
  useSyncExternalStore,
  useTransition,
  version,
} = R;
