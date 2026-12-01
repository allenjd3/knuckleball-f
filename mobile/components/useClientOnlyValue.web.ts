import { useSyncExternalStore } from 'react';

const subscribe = () => () => undefined;

/**
 * Returns `server` during static rendering and `client` once hydrated.
 */
export function useClientOnlyValue<S, C>(server: S, client: C): S | C {
  return useSyncExternalStore<S | C>(
    subscribe,
    () => client,
    () => server,
  );
}
