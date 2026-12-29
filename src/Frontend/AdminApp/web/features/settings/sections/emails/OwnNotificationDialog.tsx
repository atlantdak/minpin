// Makes a notification of the owner's own or changes one: what it is about,
// who gets it and through which channel. Its words are written on its screen.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { ApiError } from '@core/api/restClient';
import { useEmployees } from '@core/queries/useEmployees';
import { saveOwnNotification, useRefreshNotifications, type OwnNotificationInput } from '@core/queries/useEmailTools';
import { useServices } from '@core/queries/useServices';
import type { EmailCatalog, OwnNotification } from '@core/schemas/emails.schema';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconAlertCircle } from '@web/components/ui/Icons';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FieldError } from '../../fields/FieldShell';
import { audienceName } from './emailStatus';

export interface OwnNotificationDialogProps {
  /** 'new': one to be made; null: closed. */
  target: OwnNotification | 'new' | null;
  catalog: EmailCatalog;
  onClose: () => void;
  onSaved: (saved: OwnNotification) => void;
}

const ID = 'em-own';
const EMPTY: OwnNotificationInput = { name: '', event: 'booked', audience: 'customer', channel: 'email', services: [], employees: [] };

function errorsOf(error: unknown): Record<string, string> {
  const errors = error instanceof ApiError ? error.data?.errors : null;
  return errors && typeof errors === 'object' ? (errors as Record<string, string>) : {};
}

export function OwnNotificationDialog({ target, catalog, onClose, onSaved }: OwnNotificationDialogProps) {
  const client = useRestClient();
  const refresh = useRefreshNotifications();
  const nameField = React.useRef<HTMLInputElement>(null);
  const [values, setValues] = React.useState<OwnNotificationInput>(EMPTY);
  const [errors, setErrors] = React.useState<Record<string, string>>({});
  const [failure, setFailure] = React.useState<string | null>(null);
  const [saving, setSaving] = React.useState(false);

  React.useLayoutEffect(() => {
    if (target === null) return;
    setValues(target === 'new' ? EMPTY : target);
    setErrors({});
    setFailure(null);
    setSaving(false);
  }, [target]);

  const isNew = target === 'new' || target === null;
  const change = (part: Partial<OwnNotificationInput>) => {
    setValues((before) => ({ ...before, ...part }));
    setErrors({});
  };
  const channel = catalog.channels.find(({ id }) => id === values.channel) ?? catalog.channels[0];

  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    if (saving) return;
    if (values.name.trim() === '') {
      setErrors({ name: __('Give it a name. Only your team sees it.', 'minpin') });
      nameField.current?.focus();
      return;
    }
    setSaving(true);
    setFailure(null);
    try {
      const saved = await saveOwnNotification(client, target === 'new' || target === null ? null : target.id, values);
      await refresh();
      onSaved(saved);
    } catch (error) {
      const found = errorsOf(error);
      setErrors(found);
      setFailure(Object.keys(found).length > 0 ? null : error instanceof Error ? error.message : String(error));
      setSaving(false);
    }
  };

  const select = (field: 'event' | 'audience' | 'channel', label: string, options: { id: string; label: string }[], onChange: (id: string) => void) => (
    <div className="field set-field">
      <label className="field__label set-field__label" htmlFor={`${ID}-${field}`}>{label}</label>
      <select
        id={`${ID}-${field}`}
        className="bk-select"
        value={values[field]}
        disabled={saving}
        aria-describedby={errors[field] ? `${ID}-${field}-error` : undefined}
        onChange={(e) => onChange((e.target as HTMLSelectElement).value)}
      >
        {options.map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
      </select>
      {errors[field] ? <FieldError id={`${ID}-${field}-error`} message={errors[field]} /> : null}
    </div>
  );

  return (
    <Dialog
      open={target !== null}
      onClose={() => {
        if (!saving) onClose();
      }}
      initialFocusRef={nameField}
      title={isNew ? __('New notification', 'minpin') : __('Change the notification', 'minpin')}
      description={isNew ? __('It stays off until you have written its text and turned it on.', 'minpin') : undefined}
      footer={
        <>
          <Button variant="outline" disabled={saving} onClick={onClose}>{__('Cancel', 'minpin')}</Button>
          <Button type="submit" form={ID} loading={saving}>{isNew ? __('Create', 'minpin') : __('Save', 'minpin')}</Button>
        </>
      }
    >
      <form id={ID} className="team-form" noValidate onSubmit={(event) => void save(event)}>
        <div className="field set-field">
          <label className="field__label set-field__label" htmlFor={`${ID}-name`}>{__('Name', 'minpin')}</label>
          <input
            ref={nameField}
            id={`${ID}-name`}
            className={errors.name ? 'bk-input bk-input--error' : 'bk-input'}
            maxLength={100}
            value={values.name}
            readOnly={saving}
            aria-required="true"
            aria-invalid={errors.name ? 'true' : undefined}
            aria-describedby={errors.name ? `${ID}-name-error` : undefined}
            onChange={(e) => change({ name: (e.target as HTMLInputElement).value })}
          />
          {errors.name ? <FieldError id={`${ID}-name-error`} message={errors.name} /> : null}
        </div>
        {select('event', __('When to send', 'minpin'), catalog.events, (event) => change({ event }))}
        {isNew && catalog.channels.length > 1
          ? select('channel', __('How to send', 'minpin'), catalog.channels, (id) => {
              const audiences = catalog.channels.find((one) => one.id === id)?.audiences ?? [];
              setValues((before) => ({ ...before, channel: id, audience: audiences.includes(before.audience) ? before.audience : audiences[0] }));
              setErrors({});
            })
          : null}
        {isNew
          ? select('audience', __('Who gets it', 'minpin'), channel.audiences.map((id) => ({ id, label: audienceName(id) })), (audience) =>
              change({ audience: audience as OwnNotification['audience'] }))
          : null}
        {target !== null ? <Conditions values={values} errors={errors} disabled={saving} onChange={change} /> : null}
        {failure ? (
          <p className="set-note set-note--error" role="alert">
            <IconAlertCircle size={16} />
            <span>{failure}</span>
          </p>
        ) : null}
      </form>
    </Dialog>
  );
}

interface ConditionsProps {
  values: OwnNotificationInput;
  errors: Record<string, string>;
  disabled: boolean;
  onChange: (part: Partial<OwnNotificationInput>) => void;
}

/** Mounted while the dialog is open: the lists are not read before. */
function Conditions({ values, errors, disabled, onChange }: ConditionsProps) {
  const client = useRestClient();
  const services = useServices(client).data?.items;
  const employees = useEmployees(client).data?.items;
  return (
    <>
      <Choice
        id={`${ID}-services`}
        all={__('Any service', 'minpin')}
        some={__('Only these services', 'minpin')}
        items={services}
        chosen={values.services}
        error={errors.services}
        disabled={disabled}
        onChange={(ids) => onChange({ services: ids })}
      />
      <Choice
        id={`${ID}-employees`}
        all={__('Any employee', 'minpin')}
        some={__('Only visits to these employees', 'minpin')}
        items={employees}
        chosen={values.employees}
        error={errors.employees}
        disabled={disabled}
        onChange={(ids) => onChange({ employees: ids })}
      />
    </>
  );
}

interface ChoiceProps {
  id: string;
  all: string;
  some: string;
  items: { id: number; name: string }[] | undefined;
  chosen: number[];
  error?: string;
  disabled: boolean;
  onChange: (ids: number[]) => void;
}

function Choice({ id, all, some, items, chosen, error, disabled, onChange }: ChoiceProps) {
  const [open, setOpen] = React.useState(chosen.length > 0);
  if (items?.length === 0 && chosen.length === 0) return null;
  return (
    <div className="field set-field">
      <select
        id={id}
        className="bk-select"
        aria-label={some}
        value={open ? 'some' : 'all'}
        disabled={disabled || !items}
        onChange={(e) => {
          const isOpen = (e.target as HTMLSelectElement).value === 'some';
          setOpen(isOpen);
          if (!isOpen) onChange([]);
        }}
      >
        <option value="all">{all}</option>
        <option value="some">{some}</option>
      </select>
      {open && items ? (
        <div className="set-checks" role="group" aria-label={some}>
          {items.map((item) => (
            <label key={item.id} className="set-checks__it">
              <input
                type="checkbox"
                checked={chosen.includes(item.id)}
                disabled={disabled}
                onChange={(e) =>
                  onChange((e.target as HTMLInputElement).checked ? [...chosen, item.id] : chosen.filter((one) => one !== item.id))
                }
              />
              <span>{item.name}</span>
            </label>
          ))}
        </div>
      ) : null}
      {open && chosen.length === 0 ? <p className="field__help">{__('None chosen: it goes out for all of them.', 'minpin')}</p> : null}
      {error ? <FieldError id={`${id}-error`} message={error} /> : null}
    </div>
  );
}
