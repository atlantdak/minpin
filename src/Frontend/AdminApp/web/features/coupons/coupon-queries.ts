// Web-level query hooks that inject RestClient from context.
// Thin wrappers around @core/queries/useCoupons.
import { useRestClient } from '@web/providers/RestClientProvider';
import {
  useCoupons as _useCoupons,
  useCoupon as _useCoupon,
  useCreateCoupon as _useCreateCoupon,
  useUpdateCoupon as _useUpdateCoupon,
  useDeleteCoupon as _useDeleteCoupon,
} from '@core/queries/useCoupons';

export function useCoupons(params: Record<string, string | number | boolean | undefined> = {}) {
  return _useCoupons(useRestClient(), params);
}

export function useCoupon(id: number | undefined) {
  return _useCoupon(useRestClient(), id);
}

export function useCreateCoupon() {
  return _useCreateCoupon(useRestClient());
}

export function useUpdateCoupon() {
  return _useUpdateCoupon(useRestClient());
}

export function useDeleteCoupon() {
  return _useDeleteCoupon(useRestClient());
}
