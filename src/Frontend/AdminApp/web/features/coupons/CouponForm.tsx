// src/Frontend/AdminApp/web/features/coupons/CouponForm.tsx
import React, { useEffect } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useForm, Controller } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Page } from '@web/components/layout/Page';
import { FormSection } from '@web/components/patterns/FormSection';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { SaveState } from '@web/components/patterns/SaveState';
import { Checklist, FormColumns, InputField, SelectField } from '@web/features/catalog/fields';
import { useCurrencySign } from '@web/features/catalog/useCurrencySign';
import { couponCode } from '@core/catalog/facts';
import { useSetRoute } from '@web/router/RouterProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUnsavedChanges } from '@web/providers/DirtyNavigationContext';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useServices } from '@core/queries/useServices';
import { useCoupon, useCreateCoupon, useUpdateCoupon } from './coupon-queries';
import {
  couponFormSchema,
  COUPON_DEFAULTS,
  fromFormValues,
  type CouponFormValues,
} from '@core/schemas/coupons.schema';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { PageFooter } from '@web/shell/PageFooterSlot';
import type { UseFormReturn } from 'react-hook-form';

interface Props { id?: string; }

// ── Sections ──────────────────────────────────────────────────

function DetailsSection({ form }: { form: UseFormReturn<CouponFormValues> }) {
  return (
    <FormSection level={2} title={__('Coupon', 'minpin')} description={__('The code customers type when booking', 'minpin')}>
      <InputField
        control={form.control}
        name="code"
        label={__('Code', 'minpin')}
        full
        className="cat-code"
        placeholder="SUMMER20"
        help={__('Leave empty on a new coupon and a code is made for you.', 'minpin')}
        extra={(
          <button type="button" className="btn btn--outline" onClick={() => form.setValue('code', couponCode(), { shouldDirty: true, shouldValidate: true })}>
            {__('Generate', 'minpin')}
          </button>
        )}
      />
      <InputField control={form.control} name="description" label={__('Description', 'minpin')} full rows={2} help={__('Only your team sees this', 'minpin')} />
    </FormSection>
  );
}

function DiscountSection({ form }: { form: UseFormReturn<CouponFormValues> }) {
  const percent = form.watch('discount_type') === 'percentage';
  const sign = useCurrencySign();
  const { control } = form;
  return (
    <FormSection level={2} title={__('Discount', 'minpin')} description={__('How much it takes off', 'minpin')}>
      <SelectField control={control} name="discount_type" label={__('Type', 'minpin')} options={[['fixed', __('Fixed amount', 'minpin')], ['percentage', __('Percentage', 'minpin')]]} />
      <InputField control={control} name="amount" label={__('Amount', 'minpin')} required type="number" min={0} step="0.01" prefix={percent ? undefined : sign} suffix={percent ? '%' : undefined} placeholder={percent ? '10' : '5.00'} />
      <InputField control={control} name="date_expires" label={__('Expires', 'minpin')} type="date" help={__('Leave empty for no end date', 'minpin')} />
      <InputField control={control} name="max_usage" label={__('Usage limit', 'minpin')} type="number" min={0} step={1} placeholder={__('Unlimited', 'minpin')} help={__('How many bookings can use it', 'minpin')} />
    </FormSection>
  );
}

function VisitDatesSection({ form }: { form: UseFormReturn<CouponFormValues> }) {
  return (
    <FormSection level={2} title={__('Visit dates', 'minpin')} description={__('Which visits it is for, whenever they are booked', 'minpin')}>
      <InputField control={form.control} name="min_date" label={__('Visit not before', 'minpin')} type="date" help={__('Leave empty for any day', 'minpin')} />
      <InputField control={form.control} name="max_date" label={__('Visit not after', 'minpin')} type="date" help={__('Leave empty for any day', 'minpin')} />
    </FormSection>
  );
}

function ServicesSection({ form }: { form: UseFormReturn<CouponFormValues> }) {
  const client = useRestClient();
  const { data, isLoading } = useServices(client, { per_page: 100 });
  const saved = form.formState.defaultValues?.service_ids ?? [];
  const services = (data?.items ?? []).filter((s) => s.status_enum === 'published' || saved.includes(s.id));

  return (
    <FormSection level={2} title={__('Applies to', 'minpin')} titleId="minpin-coupon-services" description={__('Leave all empty for every service', 'minpin')}>
      {isLoading ? (
        <p className="cat-note">{__('Loading services…', 'minpin')}</p>
      ) : services.length === 0 ? (
        <p className="cat-note">{__('No services yet.', 'minpin')}</p>
      ) : (
        <Controller control={form.control} name="service_ids" render={({ field }) => (
          <Checklist options={services} value={field.value} onChange={field.onChange} labelledBy="minpin-coupon-services" />
        )} />
      )}
    </FormSection>
  );
}

// ── Root component ────────────────────────────────────────────

export function CouponForm({ id: idStr }: Props) {
  const setRoute = useSetRoute();
  const { addNotice } = useAppNotices();

  const id = idStr != null ? Number(idStr) : undefined;
  const isEdit = !!id;

  const { data: existing, isLoading, isError, error, refetch } = useCoupon(id);
  const createCoupon = useCreateCoupon();
  const updateCoupon = useUpdateCoupon();

  const form = useForm<CouponFormValues>({
    resolver: zodResolver(couponFormSchema),
    defaultValues: COUPON_DEFAULTS,
  });

  useEffect(() => {
    if (existing) {
      form.reset({
        code: existing.code,
        description: existing.description ?? '',
        discount_type: existing.discount_type,
        amount: existing.amount,
        service_ids: existing.service_ids ?? [],
        date_expires: existing.date_expires ? existing.date_expires.slice(0, 10) : '',
        min_date: existing.min_date?.slice(0, 10) ?? '',
        max_date: existing.max_date?.slice(0, 10) ?? '',
        // 0 means unlimited (CouponValidationService), same as no limit — show blank either way.
        max_usage: existing.max_usage ? String(existing.max_usage) : '',
      });
    }
  }, [existing, form]);

  const onSubmit = form.handleSubmit((values: CouponFormValues) => {
    const data = fromFormValues(values);
    if (isEdit && id) {
      updateCoupon.mutate(
        { id, data },
        {
          onSuccess: () => {
            form.reset(form.getValues());
            addNotice('success', __('Coupon saved', 'minpin'));
          },
          onError: (err) => addNotice('error', err.message),
        },
      );
    } else {
      createCoupon.mutate(data, {
        onSuccess: (created) => {
          addNotice('success', __('Coupon created', 'minpin'));
          setRoute({ module: 'coupons', view: 'edit', entityId: created.id });
        },
        onError: (err) => addNotice('error', err.message),
      });
    }
  });

  useUnsavedChanges(form.formState.isDirty && !createCoupon.isPending);

  const isSaving = createCoupon.isPending || updateCoupon.isPending;
  const title = isEdit ? existing?.code ?? __('Coupon', 'minpin') : __('New coupon', 'minpin');

  if (isEdit && isLoading) {
    return (
      <Page title={__('Coupon', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Coupons', 'minpin'), to: { module: 'coupons', view: 'list' } },
        { label: __('Coupon', 'minpin') },
      ]}>
        <FormSkeleton aside />
      </Page>
    );
  }

  if (isEdit && isError && !existing) {
    return (
      <Page title={__('Coupon', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Coupons', 'minpin'), to: { module: 'coupons', view: 'list' } },
        { label: __('Coupon', 'minpin') },
      ]}>
        <ErrorState
          title={__('This coupon could not be opened.', 'minpin')}
          message={error?.message}
          onRetry={() => void refetch()}
        />
      </Page>
    );
  }

  return (
    <Page
      title={title}
      subtitle={isEdit ? sprintf(/* translators: %d: number of the record. */ __('Editing coupon #%d', 'minpin'), id as number) : __('Create a new coupon', 'minpin')}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Coupons', 'minpin'), to: { module: 'coupons', view: 'list' } },
        { label: title },
      ]}
    >
      <form onSubmit={onSubmit} noValidate>
        <FormColumns
          main={<><DetailsSection form={form} /><DiscountSection form={form} /><VisitDatesSection form={form} /></>}
          aside={<ServicesSection form={form} />}
        />

        <PageFooter>
          <StickyActionBar
            dirty={form.formState.isDirty}
            info={<SaveState dirty={form.formState.isDirty} isNew={!isEdit} />}
            actions={[
              {
                id: 'cancel',
                label: __('Cancel', 'minpin'),
                onClick: () => setRoute({ module: 'coupons', view: 'list' }),
                variant: 'subtle',
              },
              {
                id: 'save',
                label: isSaving ? __('Saving…', 'minpin') : isEdit ? __('Save coupon', 'minpin') : __('Create coupon', 'minpin'),
                variant: 'primary',
                onClick: onSubmit,
                disabled: isSaving,
              },
            ]}
          />
        </PageFooter>
      </form>
    </Page>
  );
}
