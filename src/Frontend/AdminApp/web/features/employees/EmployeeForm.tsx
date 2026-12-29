// src/Frontend/AdminApp/web/features/employees/EmployeeForm.tsx
import React, { useEffect, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useForm, useFieldArray, Controller } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { Page } from '@web/components/layout/Page';
import { FormSection } from '@web/components/patterns/FormSection';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { SaveState } from '@web/components/patterns/SaveState';
import { ColorPicker } from '@web/components/ui/ColorPicker';
import { Avatar } from '@web/components/ui/Avatar';
import { FormColumns, GroupField, InputField, ToggleField } from '@web/features/catalog/fields';
import { PictureField } from '@web/features/catalog/PictureField';
import { WorkingHoursCard } from '@web/features/schedules/WorkingHoursCard';
import { useSetRoute } from '@web/router/RouterProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useUnsavedChanges } from '@web/providers/DirtyNavigationContext';
import {
  useEmployee,
  useCreateEmployee,
  useUpdateEmployee,
} from './employee-queries';
import { EmployeeAccountPanel } from './EmployeeAccountPanel';
import { EmployeeCalendarPanel } from './EmployeeCalendarPanel';
import {
  employeeFormSchema,
  EMPLOYEE_DEFAULTS,
  restrictEmployeeFormData,
  type EmployeeEntity,
  type EmployeeFormData,
} from '@core/schemas/employees.schema';
import { EntityStatusBadge } from '@web/components/feedback/EntityStatusBadge';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { useCan } from '@web/capabilities/useCan';
import { useIsScopedViewer } from '@web/capabilities/useScopedViewer';
import { PageFooter } from '@web/shell/PageFooterSlot';
import type { UseFormReturn } from 'react-hook-form';

interface Props { id?: string; }

// ── KV row list ───────────────────────────────────────────────

interface KvSectionProps {
  title: string;
  addLabel: string;
  fields: { id: string; key: string; value: string }[];
  onAppend: () => void;
  onRemove: (index: number) => void;
  register: UseFormReturn<EmployeeFormData>['register'];
  baseName: 'contacts' | 'social_networks' | 'additional_info';
}

function KvSection({ title, addLabel, fields, onAppend, onRemove, register, baseName }: KvSectionProps) {
  return (
    <div className="minpin-kv-section">
      {fields.map((field, index) => (
        <div key={field.id} className="minpin-kv-row">
          <input
            {...register(`${baseName}.${index}.key`)}
            aria-label={sprintf(/* translators: 1: name of the list, 2: number of the row. */ __('%1$s %2$d: label', 'minpin'), title, index + 1)}
            placeholder={__('Label', 'minpin')}
            className="field__input"
          />
          <input
            {...register(`${baseName}.${index}.value`)}
            aria-label={sprintf(/* translators: 1: name of the list, 2: number of the row. */ __('%1$s %2$d: value', 'minpin'), title, index + 1)}
            placeholder={__('Value', 'minpin')}
            className="field__input"
          />
          <button
            type="button"
            className="minpin-kv-remove"
            onClick={() => onRemove(index)}
            aria-label={sprintf(/* translators: 1: name of the list, 2: number of the row. */ __('Remove %1$s %2$d', 'minpin'), title, index + 1)}
          >
            ×
          </button>
        </div>
      ))}
      <button type="button" className="minpin-kv-add" onClick={onAppend}>
        {addLabel}
      </button>
    </div>
  );
}

// ── Sections ──────────────────────────────────────────────────

interface BasicInfoSectionProps {
  form: UseFormReturn<EmployeeFormData>;
  /** Email and phone: with minpin_read_employee_contacts, or on the viewer's own record. */
  showEmailPhone: boolean;
}

function BasicInfoSection({ form: { control }, showEmailPhone }: BasicInfoSectionProps) {
  return (
    <FormSection level={2} title={__('Basic info', 'minpin')} description={__('What customers and your team see', 'minpin')}>
      <InputField control={control} name="name" label={__('Name', 'minpin')} full required placeholder={__('Full name', 'minpin')} />
      {showEmailPhone && (
        <>
          <InputField control={control} name="email" label={__('Email', 'minpin')} type="email" placeholder="employee@example.com" />
          <InputField control={control} name="phone" label={__('Phone', 'minpin')} type="tel" placeholder="+1 555 000 0000" />
        </>
      )}
      <InputField control={control} name="bio" label={__('Bio', 'minpin')} full rows={3} placeholder={__('Short bio shown on the booking page', 'minpin')} />
      <PictureField control={control} name="avatar_url" label={__('Photo', 'minpin')} help={__('Shown to customers in the booking form', 'minpin')} round />
      <GroupField name="color" label={__('Calendar color', 'minpin')} help={__('Marks this person in schedule views', 'minpin')}>
        <Controller control={control} name="color" render={({ field }) => (
          <ColorPicker value={field.value} onChange={field.onChange} />
        )} />
      </GroupField>
    </FormSection>
  );
}

const DETAIL_LISTS = [
  ['contacts', __('Contacts', 'minpin'), __('+ Add contact', 'minpin')],
  ['social_networks', __('Social networks', 'minpin'), __('+ Add social network', 'minpin')],
  ['additional_info', __('Additional info', 'minpin'), __('+ Add info', 'minpin')],
] as const;

function DetailList({ form, name, title, addLabel }: { form: UseFormReturn<EmployeeFormData>; name: KvSectionProps['baseName']; title: string; addLabel: string }) {
  const { fields, append, remove } = useFieldArray({ control: form.control, name });
  return (
    <GroupField name={name} label={title}>
      <KvSection
        title={title}
        addLabel={addLabel}
        fields={fields}
        onAppend={() => append({ key: '', value: '' })}
        onRemove={remove}
        register={form.register}
        baseName={name}
      />
    </GroupField>
  );
}

function AdditionalSection({ form }: { form: UseFormReturn<EmployeeFormData> }) {
  return (
    <FormSection level={2} title={__('More details', 'minpin')} description={__('Extra contacts, social links and notes', 'minpin')}>
      {DETAIL_LISTS.map(([name, title, addLabel]) => <DetailList key={name} form={form} name={name} title={title} addLabel={addLabel} />)}
    </FormSection>
  );
}

function ColleagueCard({ employee }: { employee: EmployeeEntity }) {
  return (
    <FormColumns
      main={(
        <FormSection level={2}
          title={(
            <span className="cat-lead">
              <span aria-hidden="true"><Avatar name={employee.name} src={employee.avatar_url} size="lg" /></span>
              <span className="cat-lead__text">{employee.name}</span>
            </span>
          )}
          headerExtra={<EntityStatusBadge status={employee.status_enum} />}
        >
          {employee.bio && <p className="cat-note field--full">{employee.bio}</p>}
          <p className="cat-note field--full">
            {__('You can view this profile but not change it. Shifts at your locations are edited under Schedules.', 'minpin')}
          </p>
        </FormSection>
      )}
      aside={<WorkingHoursCard employeeId={employee.id} branch />}
    />
  );
}

// ── Root component ────────────────────────────────────────────

export function EmployeeForm({ id: idStr }: Props) {
  const setRoute = useSetRoute();
  const { addNotice } = useAppNotices();

  const id = idStr != null ? Number(idStr) : undefined;
  const isEdit = !!id;

  const scoped = useIsScopedViewer();
  const canReadContacts = useCan('minpin_read_employee_contacts');
  const byLocation = useCan('minpin_read_location_bookings');
  const { data: existing, isLoading, isError, error, refetch } = useEmployee(id);
  const hasEmailPhone = existing?.has_email_phone ?? false;
  const createEmployee = useCreateEmployee();
  const updateEmployee = useUpdateEmployee();

  const form = useForm<EmployeeFormData>({
    resolver: zodResolver(employeeFormSchema),
    defaultValues: EMPLOYEE_DEFAULTS,
  });

  // The employee id whose server values were last loaded into the form.
  // The detail query refetches while the form is open (e.g. after linking or
  // unlinking the account, which changes wp_user_id). Such a refetch must not
  // throw away the admin's unsaved edits: for the same employee, only fields
  // the admin has not touched take the server values.
  const loadedIdRef = useRef<number | null>(null);

  useEffect(() => {
    if (existing) {
      const sameEmployee = loadedIdRef.current === existing.id;
      loadedIdRef.current = existing.id;
      form.reset({
        name: existing.name,
        email: existing.email || '',
        phone: existing.phone || '',
        bio: existing.bio || '',
        avatar_url: existing.avatar_url || '',
        status: existing.status_bool ?? (existing.status === 'published'),
        sort_order: existing.sort_order,
        color: existing.color ?? '#3858e9',
        contacts: existing.contacts || [],
        social_networks: existing.social_networks || [],
        additional_info: existing.additional_info || [],
      }, sameEmployee ? { keepDirtyValues: true } : undefined);
    }
  }, [existing, form]);

  const onSubmit = form.handleSubmit((formData: EmployeeFormData) => {
    // Only the keys this viewer may write and has read: a scoped viewer's PATCH carries
    // personal fields only (anything else is a 403), and fields the server withheld are
    // never sent back empty.
    const data = restrictEmployeeFormData(formData, { scoped, canReadContacts, hasEmailPhone });
    if (isEdit && id) {
      updateEmployee.mutate(
        { id, data },
        {
          onSuccess: () => {
            form.reset(form.getValues());
            addNotice('success', __('Employee saved', 'minpin'));
          },
          onError: (err) => addNotice('error', err.message),
        },
      );
    } else {
      createEmployee.mutate(data, {
        onSuccess: (created) => {
          addNotice('success', __('Employee created', 'minpin'));
          setRoute({ module: 'employees', view: 'edit', entityId: created.id });
        },
        onError: (err) => addNotice('error', err.message),
      });
    }
  });

  useUnsavedChanges(form.formState.isDirty && !createEmployee.isPending);

  const isSaving = createEmployee.isPending || updateEmployee.isPending;
  const title = isEdit ? existing?.name ?? __('Employee', 'minpin') : __('New employee', 'minpin');

  // A scoped viewer cannot create employees (EmployeesController::create_item is a 403):
  // send them back to the list, where their own card is the only row.
  const redirectToList = !isEdit && scoped;
  useEffect(() => {
    if (redirectToList) setRoute({ module: 'employees', view: 'list' }, { replace: true });
  }, [redirectToList, setRoute]);
  if (redirectToList) return null;

  if (isEdit && isLoading) {
    return (
      <Page title={__('Employee', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Employees', 'minpin'), to: { module: 'employees', view: 'list' } },
        { label: __('Employee', 'minpin') },
      ]}>
        <FormSkeleton aside />
      </Page>
    );
  }

  // A record the viewer may not open (a colleague, for a scoped viewer) is a 404: show it
  // instead of an empty form whose Save would fail.
  if (isEdit && isError && !existing) {
    return (
      <Page title={__('Employee', 'minpin')} breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Employees', 'minpin'), to: { module: 'employees', view: 'list' } },
        { label: __('Employee', 'minpin') },
      ]}>
        <ErrorState
          title={__('This employee could not be opened.', 'minpin')}
          message={error?.message}
          onRetry={() => void refetch()}
        />
      </Page>
    );
  }

  // A branch manager reads the people of their locations; saving is a 403. The server sends the
  // account link to a scoped viewer on their own record only.
  if (isEdit && existing && scoped && byLocation && existing.wp_user_id == null) {
    return (
      <Page
        title={existing.name}
        subtitle={__('Works at your locations', 'minpin')}
        breadcrumbs={[
          { label: __('Overview', 'minpin'), to: { module: 'home' } },
          { label: __('Employees', 'minpin'), to: { module: 'employees', view: 'list' } },
          { label: existing.name },
        ]}
      >
        <ColleagueCard employee={existing} />
      </Page>
    );
  }

  return (
    <Page
      title={title}
      subtitle={isEdit ? sprintf(/* translators: %d: number of the record. */ __('Editing employee #%d', 'minpin'), id as number) : __('Create a new employee', 'minpin')}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home' } },
        { label: __('Employees', 'minpin'), to: { module: 'employees', view: 'list' } },
        { label: title },
      ]}
    >
      {/* noValidate: the Account panel's input lives inside this form but is
          not employee data; native constraint checks must never block Save.
          The schema (zod) validates the employee fields. */}
      <form onSubmit={onSubmit} noValidate>
        <FormColumns
          main={(
            <>
              <BasicInfoSection form={form} showEmailPhone={canReadContacts || hasEmailPhone} />
              {canReadContacts && <AdditionalSection form={form} />}
            </>
          )}
          aside={(
            <>
              {/* A scoped viewer edits personal fields only: no Status, no Sort order. */}
              {!scoped && (
                <FormSection level={2} title={__('Visibility', 'minpin')}>
                  <ToggleField control={form.control} name="status" label={__('Status', 'minpin')} on={__('Active', 'minpin')} off={__('Inactive', 'minpin')} help={__('Customers can choose active people', 'minpin')} />
                  <InputField control={form.control} name="sort_order" label={__('Sort order', 'minpin')} numeric min={0} help={__('Lower numbers come first', 'minpin')} />
                </FormSection>
              )}
              {isEdit && existing && <WorkingHoursCard employeeId={existing.id} />}
              {isEdit && existing && <EmployeeCalendarPanel employeeId={existing.id} />}
              {/* Outside the react-hook-form state: the account link has its own audited
                  route, so saving the employee never sends wp_user_id. */}
              {isEdit && existing && !scoped && (
                <EmployeeAccountPanel employeeId={existing.id} linkedUserId={existing.wp_user_id ?? null} />
              )}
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
                onClick: () => setRoute({ module: 'employees', view: 'list' }),
                variant: 'subtle',
              },
              {
                id: 'save',
                label: isSaving ? __('Saving…', 'minpin') : isEdit ? __('Save employee', 'minpin') : __('Create employee', 'minpin'),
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
