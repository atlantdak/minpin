import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { OVERVIEW_QUERY_KEY } from './useOverview';
import { FormPageSchema, type FormPage } from '@core/schemas/formPage.schema';

const KEY = ['form-page'];

export function useFormPage(client: RestClient) {
  return useQuery<FormPage>({
    queryKey: KEY,
    queryFn: async () => FormPageSchema.parse(await client.get<unknown>('/form-page')),
    // Pages are edited on other screens of WordPress.
    staleTime: 0,
  });
}

export function useCreateFormPage(client: RestClient) {
  const cache = useQueryClient();
  return useMutation<FormPage, Error, void>({
    mutationFn: async () => FormPageSchema.parse(await client.post<unknown>('/form-page', {})),
    onSuccess: (page) => {
      cache.setQueryData(KEY, page);
      void cache.invalidateQueries({ queryKey: [OVERVIEW_QUERY_KEY] });
    },
    // Someone else has made it meanwhile: show that one.
    onError: () => void cache.invalidateQueries({ queryKey: KEY }),
  });
}
