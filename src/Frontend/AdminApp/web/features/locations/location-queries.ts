// Web-level query hooks that inject RestClient from context.
// Thin wrappers around @core/queries/useLocations.
import { useRestClient } from '@web/providers/RestClientProvider';
import {
  useLocations as _useLocations,
  useLocation as _useLocation,
  useCreateLocation as _useCreateLocation,
  useUpdateLocation as _useUpdateLocation,
  useDeleteLocation as _useDeleteLocation,
} from '@core/queries/useLocations';

export function useLocations(params: Record<string, string | number | boolean | undefined> = {}, options?: { keepRows?: boolean }) {
  return _useLocations(useRestClient(), params, options);
}

export function useLocation(id: number | undefined) {
  return _useLocation(useRestClient(), id);
}

export function useCreateLocation() {
  return _useCreateLocation(useRestClient());
}

export function useUpdateLocation() {
  return _useUpdateLocation(useRestClient());
}

export function useDeleteLocation() {
  return _useDeleteLocation(useRestClient());
}
