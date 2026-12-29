import React, { createContext, useContext } from 'react';
import type { RestClient } from '@core/api/restClient';

const RestClientContext = createContext<RestClient | null>(null);

export function RestClientProvider({
  client,
  children,
}: {
  client: RestClient;
  children: React.ReactNode;
}) {
  return (
    <RestClientContext.Provider value={client}>
      {children}
    </RestClientContext.Provider>
  );
}

export function useRestClient(): RestClient {
  const ctx = useContext(RestClientContext);
  if (!ctx) throw new Error('useRestClient must be used within RestClientProvider');
  return ctx;
}
