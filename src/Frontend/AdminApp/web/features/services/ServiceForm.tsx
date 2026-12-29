// src/Frontend/AdminApp/web/features/services/ServiceForm.tsx
import React, { useEffect } from 'react';
import { __, sprintf, _x } from '@wordpress/i18n';
import { useForm, Controller } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Page } from '@web/components/layout/Page';
import { FormSection } from '@web/components/patterns/FormSection';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { SaveState } from '@web/components/patterns/SaveState';
import { ColorPicker } from '@web/components/ui/ColorPicker';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { FormColumns, GroupField, InputField, SelectField, ToggleField } from '@web/features/catalog/fields';
import { PictureField } from '@web/features/catalog/PictureField';
import { usePeople } from '@web/features/catalog/catalog-queries';
import { useCurrencySign } from '@web/features/catalog/useCurrencySign';
import { durationLabel } from '@core/catalog/facts';
import { useSetRoute } from '@web/router/RouterProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUnsavedChanges } from '@web/providers/DirtyNavigationContext';
import { ErrorState } from '@web/components/feedback/ErrorState';
import {
  useService,
  useCreateService,
  useUpdateService,
  useServiceCategories,
} from './service-queries';
import {
  serviceFormSchema,
  SERVICE_DEFAULTS,
  type ServiceFormData,
} from '@core/schemas/services.schema';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { PageFooter } from '@web/shell/PageFooterSlot';
import { PeopleTerms } from './PeopleTerms';
import type { UseFormReturn } from 'react-hook-form';

interface Props { id?: string; }

// ── Sections ──────────────────────────────────────────────────

function CategoryField({ form }: { form: UseFormReturn<ServiceFormData> }) {
  const { data: categories, isError } = useServiceCategories();
  return (
    <div className="field">
      <label className="field__label" htmlFor="service-category">{__('Category', 'minpin')}</label>
      <Controller control={form.control} name="category_id" render={({ field }) => (
        <select
          id="service-category"
          className="field__select svc-category-select"
          // Before the list is here the stored category has no option to show.
          value={categories && field.value ? String(field.value) : ''}
          disabled={!categories}
          onChange={(e) => field.onChange(Number((e.target as HTMLSelectElement).value) || null)}
        >
          <option value="">{__('Without category', 'minpin')}</option>
          {categories?.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
        </select>
      )} />
      {isError && (
        <span className="field__help">{__('Categories could not be loaded. The service keeps its category.', 'minpin')}</span>
      )}
      {categories?.length === 0 && (
        <span className="field__help">{__('Add categories with the Categories button on the services list.', 'minpin')}</span>
      )}
    </div>
  );
}

type FormProps = { form: UseFormReturn<ServiceFormData> };

function GeneralSection({ form }: FormProps) {
  const { control } = form;
  return (
    <FormSection level={2} title={__('General', 'minpin')} description={__('What customers see in the booking form', 'minpin')}>
      <InputField control={control} name="name" label={_x('Name', 'of a service, location or view', 'minpin')} full required placeholder={__('e.g. Deep Tissue Massage', 'minpin')} />
      <InputField control={control} name="description" label={__('Description', 'minpin')} full rows={3} placeholder={__('Short description shown to customers at booking', 'minpin')} />
      <PictureField control={control} name="image_url" label={__('Picture', 'minpin')} help={__('Shown beside the service in the booking form', 'minpin')} />
      <InputField control={control} name="price" label={__('Price', 'minpin')} prefix={useCurrencySign()} inputMode="decimal" placeholder="0.00" />
      <InputField control={control} name="duration" label={__('Duration', 'minpin')} required numeric min={1} suffix={__('min', 'minpin')} placeholder="30" />
      <CategoryField form={form} />
      <GroupField name="color" label={__('Calendar color', 'minpin')} help={__('Marks this service in schedule views', 'minpin')}>
        <Controller control={control} name="color" render={({ field }) => (
          <ColorPicker value={field.value} onChange={field.onChange} />
        )} />
      </GroupField>
    </FormSection>
  );
}

function RulesSection({ form: { control } }: FormProps) {
  return (
    <FormSection level={2} title={__('Booking rules', 'minpin')} description={__('Breaks around the visit and how early people can book', 'minpin')}>
      <InputField control={control} name="buffer_before" label={__('Break before', 'minpin')} numeric min={0} suffix={__('min', 'minpin')} help={__('Time to get ready', 'minpin')} />
      <InputField control={control} name="buffer_after" label={__('Break after', 'minpin')} numeric min={0} suffix={__('min', 'minpin')} help={__('Time to clean up', 'minpin')} />
      <InputField control={control} name="min_booking_advance" label={__('Book at least', 'minpin')} numeric nullable min={0} suffix={__('min', 'minpin')} placeholder={__('No minimum', 'minpin')} help={__('Before the visit', 'minpin')} />
      <InputField control={control} name="max_booking_advance" label={__('Book up to', 'minpin')} numeric nullable min={1} suffix={__('min', 'minpin')} placeholder={__('No limit', 'minpin')} help={__('Ahead of the visit', 'minpin')} />
      <InputField control={control} name="time_step_override" label={__('Show a free time every', 'minpin')} numeric min={0} suffix={__('min', 'minpin')} help={__('0 uses the step from Settings', 'minpin')} />
    </FormSection>
  );
}

function PaymentSection({ form }: FormProps) {
  const { control } = form;
  const sign = useCurrencySign();
  const deposit = form.watch('deposit_type');
  const percent = deposit === 'percentage';
  return (
    <FormSection level={2} title={__('Payment and group', 'minpin')} description={__('Deposit and visits for several people', 'minpin')}>
      <SelectField
        control={control}
        name="deposit_type"
        label={__('Deposit', 'minpin')}
        options={[
          ['disabled', __('No deposit', 'minpin')],
          ['fixed', __('Fixed amount', 'minpin')],
          ['percentage', __('Percentage of total', 'minpin')],
        ]}
      />
      {deposit !== 'disabled' && (
        <InputField
          control={control}
          name="deposit_amount"
          label={percent ? __('Deposit percentage', 'minpin') : __('Deposit amount', 'minpin')}
          prefix={percent ? undefined : sign}
          suffix={percent ? '%' : undefined}
          inputMode="decimal"
          placeholder="0"
        />
      )}
      <ToggleField control={control} name="is_group_service" label={__('Group service', 'minpin')} full on={__('Several people can book the same time', 'minpin')} />
      {form.watch('is_group_service') && (
        <>
          <InputField control={control} name="min_capacity" label={__('Fewest people', 'minpin')} numeric min={1} />
          <InputField control={control} name="max_capacity" label={__('Most people', 'minpin')} numeric min={1} />
          <ToggleField control={control} name="multiply_price" label={__('Price for each person', 'minpin')} on={__('Multiply the price by the number of people', 'minpin')} />
          <InputField control={control} name="quantity_label" label={__('What to call them', 'minpin')} placeholder={__('Guests', 'minpin')} help={__('Shown when booking, for example “Guests” or “Seats”', 'minpin')} />
        </>
      )}
    </FormSection>
  );
}

function NotesSection({ form: { control } }: FormProps) {
  return (
    <FormSection level={2} title={__('Notes for emails to customers', 'minpin')} description={__('How to prepare, what to bring. The standard texts of the confirmation and the reminder have them; in your own text they stand where you put {notification_notice_1} and {notification_notice_2}', 'minpin')}>
      <InputField control={control} name="notification_notice_1" label={__('First note', 'minpin')} full rows={3} />
      <InputField control={control} name="notification_notice_2" label={__('Second note', 'minpin')} full rows={3} />
    </FormSection>
  );
}

function PreviewSection({ form }: FormProps) {
  const money = useMoneyFormatter();
  const currency = useOptionalBootPayload()?.settingsSummary.currency ?? 'USD';
  const price = form.watch('price');
  const minutes = form.watch('duration');
  const description = form.watch('description');
  return (
    <FormSection level={2} title={__('On your website', 'minpin')} description={__('Updates as you type', 'minpin')}>
      <div className="cat-preview">
        {form.watch('image_url') && <img className="cat-preview__img" src={form.watch('image_url')} alt="" />}
        <div className="cat-preview__top">
          <span>{form.watch('name') || __('Service name', 'minpin')}</span>
          <span className="tabular-nums">{Number.isFinite(Number(price)) ? money(String(Number(price)), currency) : '—'}</span>
        </div>
        <p className="cat-preview__time">{minutes > 0 ? durationLabel(minutes) : '—'}</p>
        {description && <p className="cat-preview__text">{description}</p>}
      </div>
    </FormSection>
  );
}

function PeopleSection({ form }: FormProps) {
  const { people, isLoading, isError } = usePeople();
  const offered = people.filter((p) => p.status_enum !== 'trashed');
  return (
    <FormSection level={2} title={__('Who does it', 'minpin')} titleId="minpin-svc-people" description={__('Customers choose from these people', 'minpin')}>
      {isLoading ? (
        <p className="cat-note">{__('Loading employees…', 'minpin')}</p>
      ) : isError ? (
        <p className="cat-note">{__('Employees could not be loaded. The service keeps the people it has.', 'minpin')}</p>
      ) : offered.length === 0 ? (
        <p className="cat-note">{__('No employees yet. Add them under Employees.', 'minpin')}</p>
      ) : (
        <Controller control={form.control} name="employees" render={({ field }) => (
          <Controller control={form.control} name="employee_overrides" render={({ field: terms }) => (
            <PeopleTerms
              people={offered}
              chosen={field.value}
              onChoose={field.onChange}
              terms={terms.value || []}
              onTerms={terms.onChange}
              service={{
                price: form.watch('price'),
                duration: form.watch('duration'),
                is_group_service: form.watch('is_group_service'),
                min_capacity: form.watch('min_capacity'),
                max_capacity: form.watch('max_capacity'),
              }}
              labelledBy="minpin-svc-people"
            />
          )} />
        )} />
      )}
    </FormSection>
  );
}

// ── Root component ────────────────────────────────────────────

export function ServiceForm({ id: idStr }: Props) {
  const setRoute = useSetRoute();
  const { addNotice } = useAppNotices();

  const id = idStr != null ? Number(idStr) : undefined;
  const isEdit = !!id;

  const { data: existing, isLoading, isError, error, refetch } = useService(id);
  const createService = useCreateService();
  const updateService = useUpdateService();

  const form = useForm<ServiceFormData>({
    resolver: zodResolver(serviceFormSchema),
    defaultValues: SERVICE_DEFAULTS,
  });

  useEffect(() => {
    if (existing) {
      form.reset({
        name: existing.name,
        description: existing.description ?? '',
        image_url: existing.image_url ?? '',
        price: existing.price,
        duration: existing.duration,
        color: existing.color || SERVICE_DEFAULTS.color,
        status: existing.status_bool ?? (existing.status === 'published'),
        category_id: existing.category_id ?? null,
        employees: existing.employees,
        employee_overrides: existing.employee_overrides ?? [],
        sort_order: existing.sort_order,
        buffer_before: existing.buffer_before,
        buffer_after: existing.buffer_after,
        min_booking_advance: existing.min_booking_advance ?? null,
        max_booking_advance: existing.max_booking_advance ?? null,
        time_step_override: existing.time_step_override ?? 0,
        is_group_service: existing.is_group_service ?? false,
        min_capacity: existing.min_capacity,
        max_capacity: existing.max_capacity,
        multiply_price: existing.multiply_price ?? false,
        quantity_label: existing.quantity_label ?? '',
        deposit_type: existing.deposit_type ?? 'disabled',
        deposit_amount: existing.deposit_amount ?? '0',
        notification_notice_1: existing.notification_notice_1 ?? '',
        notification_notice_2: existing.notification_notice_2 ?? '',
      });
    }
  }, [existing, form]);

  const onSubmit = form.handleSubmit(({ employees, employee_overrides, ...others }: ServiceFormData) => {
    const rest = { ...others, employee_overrides: employee_overrides.filter((o) => employees.includes(o.employee_id)) };
    // The server rewrites every link of the service when it gets the list, so an untouched one stays out.
    const before = existing?.employees ?? [];
    const samePeople = employees.length === before.length && employees.every((e) => before.includes(e));
    const data = samePeople ? rest : { ...rest, employees };
    if (isEdit && id) {
      updateService.mutate(
        { id, data },
        {
          onSuccess: () => {
            form.reset(form.getValues());
            addNotice('success', __('Service saved', 'minpin'));
          },
          onError: (err) => addNotice('error', err.message),
        },
      );
    } else {
      createService.mutate(data, {
        onSuccess: (created) => {
          addNotice('success', __('Service created', 'minpin'));
          setRoute({ module: 'services', view: 'edit', entityId: created.id });
        },
        onError: (err) => addNotice('error', err.message),
      });
    }
  });

  useUnsavedChanges(form.formState.isDirty && !createService.isPending);

  const isSaving = createService.isPending || updateService.isPending;
  const title = isEdit ? existing?.name ?? __('Service', 'minpin') : __('New service', 'minpin');

  if (isEdit && isLoading) {
    return (
      <Page title={__('Service', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Services', 'minpin'), to: { module: 'services', view: 'list' } },
        { label: __('Service', 'minpin') },
      ]}>
        <FormSkeleton aside />
      </Page>
    );
  }

  if (isEdit && isError && !existing) {
    return (
      <Page title={__('Service', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Services', 'minpin'), to: { module: 'services', view: 'list' } },
        { label: __('Service', 'minpin') },
      ]}>
        <ErrorState
          title={__('This service could not be opened.', 'minpin')}
          message={error?.message}
          onRetry={() => void refetch()}
        />
      </Page>
    );
  }

  return (
    <Page
      title={title}
      subtitle={isEdit ? sprintf(/* translators: %d: number of the record. */ __('Editing service #%d', 'minpin'), id as number) : __('Create a new service', 'minpin')}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Services', 'minpin'), to: { module: 'services', view: 'list' } },
        { label: title },
      ]}
    >
      <form onSubmit={onSubmit} noValidate>
        <FormColumns
          main={(
            <>
              <GeneralSection form={form} />
              <RulesSection form={form} />
              <PaymentSection form={form} />
              <NotesSection form={form} />
            </>
          )}
          aside={(
            <>
              <PreviewSection form={form} />
              <FormSection level={2} title={__('Visibility', 'minpin')}>
                <ToggleField control={form.control} name="status" label={__('Status', 'minpin')} on={__('Active', 'minpin')} off={__('Inactive', 'minpin')} help={__('Customers can book active services', 'minpin')} />
                <InputField control={form.control} name="sort_order" label={__('Sort order', 'minpin')} numeric min={0} help={__('Lower numbers come first', 'minpin')} />
              </FormSection>
              <PeopleSection form={form} />
            </>
          )}
        />

        <PageFooter>
          <StickyActionBar
            dirty={form.formState.isDirty}
            info={<SaveState dirty={form.formState.isDirty} isNew={!isEdit} />}
            actions={[
              {
                id: 'cancel',
                label: __('Cancel', 'minpin'),
                onClick: () => setRoute({ module: 'services', view: 'list' }),
                variant: 'subtle',
              },
              {
                id: 'save',
                label: isSaving ? __('Saving…', 'minpin') : isEdit ? __('Save service', 'minpin') : __('Create service', 'minpin'),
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
