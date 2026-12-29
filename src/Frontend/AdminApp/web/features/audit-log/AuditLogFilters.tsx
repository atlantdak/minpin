// One "Filters" button, as on Bookings: a popover on a wide screen, a bottom sheet on a phone.
import React, { useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Popover } from '@web/components/overlay/Popover';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconFilter } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import type { AuditLogChoices, AuditLogFilters as Filters } from '@core/schemas/auditLog.schema';
import { actionName, recordName } from './auditLogText';

interface Props {
  value: Filters;
  choices: AuditLogChoices | undefined;
  onChange: (patch: Partial<Filters>) => void;
  onClearAll: () => void;
}

type Option = [value: string, label: string];

const byLabel = (a: Option, b: Option): number => a[1].localeCompare(b[1]);

export function AuditLogFilters({ value, choices, onChange, onClearAll }: Props) {
  const [open, setOpen] = useState(false);
  const triggerRef = useRef<HTMLButtonElement>(null);
  const isPhone = useMediaQuery('(max-width: 767px)');
  const count = Object.values(value).filter(Boolean).length;
  const close = () => setOpen(false);

  const select = (name: 'author' | 'entity_type' | 'action', label: string, any: string, options: Option[]) => {
    const current = value[name];
    // A value from the address that the log does not hold (yet) still has to show in its field.
    const all = current && !options.some(([id]) => id === current) ? [...options, [current, current] as Option] : options;
    return (
      <label className="field">
        <span className="field__label">{label}</span>
        <select
          className="field__select"
          value={current ?? ''}
          onChange={(e) => onChange({ [name]: (e.target as HTMLSelectElement).value || undefined })}
        >
          <option value="">{any}</option>
          {all.map(([id, text]) => <option key={id} value={id}>{text}</option>)}
        </select>
      </label>
    );
  };
  const date = (name: 'from' | 'to', label: string) => (
    <label className="field">
      <span className="field__label">{label}</span>
      <input
        type="date"
        className="field__input"
        value={value[name] ?? ''}
        min={name === 'to' ? value.from : undefined}
        max={name === 'from' ? value.to : undefined}
        onChange={(e) => onChange({ [name]: (e.target as HTMLInputElement).value || undefined })}
      />
    </label>
  );

  const fields = (
    <div className="filters-panel__body audit-filters__fields">
      <section className="filters-panel__section filters-panel__range">
        {date('from', __('From', 'minpin'))}
        {date('to', __('To', 'minpin'))}
      </section>
      <section className="filters-panel__section">
        {select('author', __('Who', 'minpin'), __('Anyone', 'minpin'), [
          ...(choices?.authors ?? []).map((a): Option => [String(a.id), a.name]),
          ['customer', __('Customers', 'minpin')],
          ['system', __('System', 'minpin')],
        ])}
        {select('entity_type', __('Record', 'minpin'), __('Any record', 'minpin'),
          (choices?.entity_types ?? []).map((t): Option => [t, recordName(t)]).sort(byLabel))}
        {select('action', __('Action', 'minpin'), __('Any action', 'minpin'),
          (choices?.actions ?? []).map((a): Option => [a, actionName(a)]).sort(byLabel))}
      </section>
    </div>
  );

  return (
    <>
      <button
        ref={triggerRef}
        type="button"
        className={count > 0 ? 'filters-btn filters-btn--alone is-on' : 'filters-btn filters-btn--alone'}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-label={count > 0 ? sprintf(__('Filters, %d selected', 'minpin'), count) : __('Filters', 'minpin')}
        onClick={() => setOpen((v) => !v)}
      >
        <IconFilter size={16} aria-hidden={true} />
        <span className="filters-btn__label">{__('Filters', 'minpin')}</span>
        {count > 0 && <span className="filters-btn__badge" aria-hidden="true">{count}</span>}
      </button>
      {isPhone ? (
        <Dialog
          open={open}
          onClose={close}
          title={__('Filters', 'minpin')}
          returnFocusRef={triggerRef}
          footer={
            <>
              <Button variant="outline" onClick={onClearAll} disabled={count === 0}>{__('Clear all', 'minpin')}</Button>
              <Button variant="primary" onClick={close}>{__('Show records', 'minpin')}</Button>
            </>
          }
        >
          {fields}
        </Dialog>
      ) : (
        <Popover open={open} onClose={close} anchorRef={triggerRef} placement="bottom-start" label={__('Filters', 'minpin')} closeOnFocusOut>
          <div role="dialog" aria-label={__('Filters', 'minpin')} className="filters-panel filters-panel--popover audit-filters">
            {fields}
            <div className="filters-panel__footer">
              <button type="button" className="filters-panel__footer-clear" disabled={count === 0} onClick={onClearAll}>
                {__('Clear all', 'minpin')}
              </button>
            </div>
          </div>
        </Popover>
      )}
    </>
  );
}
