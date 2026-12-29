// Query hooks for service categories: one short list, always read whole and in the owner's order.
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { ServiceCategorySchema, type ServiceCategory } from '@core/schemas/serviceCategories.schema';

export const SERVICE_CATEGORIES_KEY = 'service-categories';
const ENDPOINT = '/service-categories';

const parseList = (raw: unknown[]): ServiceCategory[] => raw.map((row) => ServiceCategorySchema.parse(row));

export function useServiceCategories(client: RestClient) {
  return useQuery<ServiceCategory[]>({
    queryKey: [SERVICE_CATEGORIES_KEY],
    queryFn: async () => parseList(await client.get<unknown[]>(ENDPOINT)),
  });
}

export function useServiceCategoryMutations(client: RestClient) {
  const qc = useQueryClient();
  const reload = () => qc.invalidateQueries({ queryKey: [SERVICE_CATEGORIES_KEY] });

  const create = useMutation<unknown, Error, string>({
    mutationFn: (name) => client.post(ENDPOINT, { name }),
    onSuccess: reload,
  });
  const rename = useMutation<unknown, Error, { id: number; name: string }>({
    mutationFn: ({ id, name }) => client.put(`${ENDPOINT}/${id}`, { name }),
    onSuccess: reload,
  });
  const reorder = useMutation<ServiceCategory[], Error, number[]>({
    mutationFn: async (ids) => parseList(await client.put<unknown[]>(`${ENDPOINT}/order`, { ids })),
    onSuccess: (list) => qc.setQueryData([SERVICE_CATEGORIES_KEY], list),
    // Somebody else changed the list meanwhile: show what it is now.
    onError: reload,
  });
  const remove = useMutation<unknown, Error, number>({
    mutationFn: (id) => client.delete(`${ENDPOINT}/${id}`),
    // The services of the category have lost it too.
    onSuccess: () => Promise.all([reload(), qc.invalidateQueries({ queryKey: ['services'] })]),
  });

  return { create, rename, reorder, remove };
}
