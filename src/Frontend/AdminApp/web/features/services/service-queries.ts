// Web-level query hooks that inject RestClient from context.
// Thin wrappers around @core/queries/useServices.
import { useRestClient } from '@web/providers/RestClientProvider';
import {
  useServices as _useServices,
  useService as _useService,
  useCreateService as _useCreateService,
  useUpdateService as _useUpdateService,
  useDeleteService as _useDeleteService,
} from '@core/queries/useServices';
import {
  useServiceCategories as _useServiceCategories,
  useServiceCategoryMutations as _useServiceCategoryMutations,
} from '@core/queries/useServiceCategories';

export function useServices(params: Record<string, string | number | boolean | undefined> = {}, options?: { keepRows?: boolean }) {
  return _useServices(useRestClient(), params, options);
}

export function useService(id: number | undefined) {
  return _useService(useRestClient(), id);
}

export function useCreateService() {
  return _useCreateService(useRestClient());
}

export function useUpdateService() {
  return _useUpdateService(useRestClient());
}

export function useDeleteService() {
  return _useDeleteService(useRestClient());
}

export function useServiceCategories() {
  return _useServiceCategories(useRestClient());
}

export function useServiceCategoryMutations() {
  return _useServiceCategoryMutations(useRestClient());
}
