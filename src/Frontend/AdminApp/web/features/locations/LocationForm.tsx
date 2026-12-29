// src/Frontend/AdminApp/web/features/locations/LocationForm.tsx
import React, { useEffect } from 'react';
import { __, sprintf, _x } from '@wordpress/i18n';
import { useForm, Controller } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Page } from '@web/components/layout/Page';
import { FormSection } from '@web/components/patterns/FormSection';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { SaveState } from '@web/components/patterns/SaveState';
import { ColorPicker } from '@web/components/ui/ColorPicker';
import { Link } from '@web/router/Link';
import { FormColumns, GroupField, InputField, ToggleField } from '@web/features/catalog/fields';
import { namesFor, useEmployeeLocations, usePeople } from '@web/features/catalog/catalog-queries';
import { listNames, whoWorksAt } from '@core/catalog/facts';
import { useSetRoute } from '@web/router/RouterProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUnsavedChanges } from '@web/providers/DirtyNavigationContext';
import { ErrorState } from '@web/components/feedback/ErrorState';
import {
  useLocation,
  useCreateLocation,
  useUpdateLocation,
} from './location-queries';
import {
  locationFormSchema,
  LOCATION_DEFAULTS,
  type LocationFormData,
} from '@core/schemas/locations.schema';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { PageFooter } from '@web/shell/PageFooterSlot';
import type { UseFormReturn } from 'react-hook-form';

interface Props { id?: string; }

// ── Sections ──────────────────────────────────────────────────

function AddressSection({ form: { control } }: { form: UseFormReturn<LocationFormData> }) {
  return (
    <FormSection level={2} title={__('Address and contact', 'minpin')} description={__('Where the visit happens', 'minpin')}>
      <InputField control={control} name="name" label={_x('Name', 'of a service, location or view', 'minpin')} full required placeholder={__('e.g. Main Studio, Downtown Office', 'minpin')} />
      <InputField control={control} name="address" label={__('Address', 'minpin')} full rows={3} placeholder={__('Street, City, State, ZIP', 'minpin')} />
      <InputField control={control} name="description" label={__('Description', 'minpin')} full rows={3} placeholder={__('How to find it, parking, entrance…', 'minpin')} help={__('Shown to customers in the booking form', 'minpin')} />
      <GroupField name="color" label={__('Calendar color', 'minpin')} help={__('Marks this place in schedule views', 'minpin')}>
        <Controller control={control} name="color" render={({ field }) => (
          <ColorPicker value={field.value} onChange={field.onChange} />
        )} />
      </GroupField>
    </FormSection>
  );
}

/** A location has no hours of its own: it is open when someone works there. */
function HoursSection({ id }: { id?: number }) {
  const { nameOf } = usePeople();
  const workplaces = useEmployeeLocations().data;
  const people = id && workplaces ? whoWorksAt(workplaces, id) : null;
  const names = people && namesFor(people, nameOf);
  return (
    <FormSection level={2} title={__('Opening hours', 'minpin')} description={__('Follow the hours of the people who work here', 'minpin')}>
      {names && (
        <p className="cat-note">
          {names.length > 0 ? `${__('Works here:', 'minpin')} ${listNames(names, 5)}` : __('Nobody works here yet. Choose this place in someone’s schedule.', 'minpin')}
        </p>
      )}
      <div>
        <Link
          to={{ module: 'schedules', view: 'editor', entityId: null, params: people?.length ? { employee: String(people[0]) } : {} }}
          className="btn btn--outline"
        >
          {__('Open schedule', 'minpin')}
        </Link>
      </div>
    </FormSection>
  );
}

// ── Root component ────────────────────────────────────────────

export function LocationForm({ id: idStr }: Props) {
  const setRoute = useSetRoute();
  const { addNotice } = useAppNotices();

  const id = idStr != null ? Number(idStr) : undefined;
  const isEdit = !!id;

  const { data: existing, isLoading, isError, error, refetch } = useLocation(id);
  const createLocation = useCreateLocation();
  const updateLocation = useUpdateLocation();

  const form = useForm<LocationFormData>({
    resolver: zodResolver(locationFormSchema),
    defaultValues: LOCATION_DEFAULTS,
  });

  useEffect(() => {
    if (existing) {
      form.reset({
        name: existing.name,
        description: existing.description,
        address: existing.address,
        status: existing.status_bool ?? (existing.status === 'published'),
        sort_order: existing.sort_order,
        color: existing.color ?? '#3858e9',
      });
    }
  }, [existing, form]);

  const onSubmit = form.handleSubmit((data: LocationFormData) => {
    if (isEdit && id) {
      updateLocation.mutate(
        { id, data },
        {
          onSuccess: () => {
            form.reset(form.getValues());
            addNotice('success', __('Location saved', 'minpin'));
          },
          onError: (err) => addNotice('error', err.message),
        },
      );
    } else {
      createLocation.mutate(data, {
        onSuccess: (created) => {
          addNotice('success', __('Location created', 'minpin'));
          setRoute({ module: 'locations', view: 'edit', entityId: created.id });
        },
        onError: (err) => addNotice('error', err.message),
      });
    }
  });

  useUnsavedChanges(form.formState.isDirty && !createLocation.isPending);

  const isSaving = createLocation.isPending || updateLocation.isPending;
  const title = isEdit ? existing?.name ?? __('Location', 'minpin') : __('New location', 'minpin');

  if (isEdit && isLoading) {
    return (
      <Page title={__('Location', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Locations', 'minpin'), to: { module: 'locations', view: 'list' } },
        { label: __('Location', 'minpin') },
      ]}>
        <FormSkeleton aside />
      </Page>
    );
  }

  if (isEdit && isError && !existing) {
    return (
      <Page title={__('Location', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Locations', 'minpin'), to: { module: 'locations', view: 'list' } },
        { label: __('Location', 'minpin') },
      ]}>
        <ErrorState
          title={__('This location could not be opened.', 'minpin')}
          message={error?.message}
          onRetry={() => void refetch()}
        />
      </Page>
    );
  }

  return (
    <Page
      title={title}
      subtitle={isEdit ? sprintf(/* translators: %d: number of the record. */ __('Editing location #%d', 'minpin'), id as number) : __('Create a new location', 'minpin')}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Locations', 'minpin'), to: { module: 'locations', view: 'list' } },
        { label: title },
      ]}
    >
      <form onSubmit={onSubmit} noValidate>
        <FormColumns
          main={<AddressSection form={form} />}
          aside={(
            <>
              <FormSection level={2} title={__('Visibility', 'minpin')}>
                <ToggleField control={form.control} name="status" label={__('Status', 'minpin')} on={__('Active', 'minpin')} off={__('Inactive', 'minpin')} help={__('Customers can choose active places', 'minpin')} />
                <InputField control={form.control} name="sort_order" label={__('Sort order', 'minpin')} numeric min={0} help={__('Lower numbers come first', 'minpin')} />
              </FormSection>
              <HoursSection id={id} />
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
                onClick: () => setRoute({ module: 'locations', view: 'list' }),
                variant: 'subtle',
              },
              {
                id: 'save',
                label: isSaving ? __('Saving…', 'minpin') : isEdit ? __('Save location', 'minpin') : __('Create location', 'minpin'),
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
