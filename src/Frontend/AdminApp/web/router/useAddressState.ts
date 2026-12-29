// src/Frontend/AdminApp/web/router/useAddressState.ts
import { useEffect, useRef, useState } from 'react';
import { useRoute, useSetRoute } from './RouterProvider';

/** Typing waits this long: a browser limits how often the address may change. */
const WRITE_DELAY_MS = 300;

const EMPTY: Record<string, string> = {};

/**
 * What a list shows (search, status, page), kept in the address, so a reload, a shared link and
 * the way back from a record open the same list. A value equal to its default is left out.
 *
 * The address entry is replaced, not added: the browser's Back leaves the list instead of walking
 * through every letter typed. Values come from the address as they are: the caller checks them.
 */
export function useAddressState<T extends Record<string, string>>(defaults: T): [T, (patch: Partial<T>) => void] {
  const params = useRoute()?.params ?? EMPTY;
  const setRoute = useSetRoute();
  const names = Object.keys(defaults) as (keyof T & string)[];
  const address = Object.fromEntries(names.map((n) => [n, params[n] || defaults[n]])) as T;
  const key = JSON.stringify(address);

  const [values, setValues] = useState(address);
  // Two changes in one event: the second starts from the first.
  const current = useRef(address);
  const written = useRef(key);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  // The address changed from outside (Back, a link): follow it, but not our own write.
  useEffect(() => {
    if (key === written.current) return;
    written.current = key;
    if (timer.current) clearTimeout(timer.current);
    current.current = JSON.parse(key) as T;
    setValues(current.current);
  }, [key]);

  // A write that is still waiting must not land on the next page.
  useEffect(() => () => { if (timer.current) clearTimeout(timer.current); }, []);

  const latest = useRef({ params, setRoute });
  latest.current = { params, setRoute };

  const change = (patch: Partial<T>) => {
    const next = { ...current.current, ...patch };
    current.current = next;
    setValues(next);
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => {
      written.current = JSON.stringify(next);
      const out = { ...latest.current.params };
      for (const n of names) {
        if (next[n] === defaults[n]) delete out[n];
        else out[n] = next[n];
      }
      latest.current.setRoute({ params: out }, { replace: true });
    }, WRITE_DELAY_MS);
  };

  return [values, change];
}

/** A page number out of the address. */
export const pageOf = (value: string): number => Math.max(1, Math.floor(Number(value)) || 1);
