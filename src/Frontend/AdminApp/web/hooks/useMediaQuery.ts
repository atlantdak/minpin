import { useState, useEffect } from 'react';

function hasMatchMedia(): boolean {
  return typeof window !== 'undefined' && typeof window.matchMedia === 'function';
}

export function useMediaQuery(query: string): boolean {
  const [matches, setMatches] = useState<boolean>(() => (hasMatchMedia() ? window.matchMedia(query).matches : false));

  useEffect(() => {
    // Guarded, not assumed: jsdom (this project's test environment) does not
    // implement matchMedia at all unless a test stubs it, so an unguarded
    // call here would throw in every test that renders a matchMedia-driven
    // component without remembering to stub it first.
    if (!hasMatchMedia()) return;
    const mql = window.matchMedia(query);
    setMatches(mql.matches);
    const handler = (e: MediaQueryListEvent) => setMatches(e.matches);
    mql.addEventListener('change', handler);
    return () => mql.removeEventListener('change', handler);
  }, [query]);

  return matches;
}
