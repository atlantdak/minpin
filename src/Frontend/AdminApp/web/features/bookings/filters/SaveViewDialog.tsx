/**
 * SaveViewDialog — Task 4 (bookings-list-filters).
 *
 * mode "save": name the current filter set and see what the view will show
 * (every set filter, with a line on how a relative date moves).
 * mode "rename": the name field alone.
 * Presentational — the caller persists (useSavedViews) and shows the notice.
 */
import React, { useEffect, useRef, useState } from 'react';
import { __, _x, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { IconInfo } from '@web/components/ui/Icons';
import type { BookingFilterParams } from '../descriptor';
import type { BookingWhen } from './bookingDateRange';
import { viewSummaryGroups, type AppliedChipsCtx } from './bookingPresets';

/** Server limit (UserPreferencesSchema: label 1-60 characters after trim). */
export const VIEW_NAME_MAX = 60;

const NAME_ID = 'bookings-view-name';
const ERROR_ID = 'bookings-view-name-error';
const FORM_ID = 'bookings-view-form';

export interface SaveViewDialogProps {
  open: boolean;
  mode: 'save' | 'rename';
  /** Name the field starts with each time the dialog opens. */
  initialName: string;
  /** Already bound to the view being renamed (so its own name is allowed). */
  isNameTaken: (name: string) => boolean;
  /** Called with the trimmed name; only when it is non-empty and free. */
  onSubmit: (name: string) => void;
  onClose: () => void;
  /** Filters the view will pin — summarised in save mode, labelled like the applied chips. */
  params?: BookingFilterParams;
  ctx?: AppliedChipsCtx;
}

function whenHint(when: BookingWhen): string {
  switch (when) {
    case 'today':
      return __('Always the current day', 'minpin');
    case 'upcoming':
      return __('From the day you open it', 'minpin');
    case 'tomorrow':
      return __('Always the day after the one you open it', 'minpin');
    case 'next7':
      return __('Counted from the day you open it', 'minpin');
    case 'past':
      return __('Visit time is already over', 'minpin');
  }
}

export function SaveViewDialog({
  open,
  mode,
  initialName,
  isNameTaken,
  onSubmit,
  onClose,
  params = {},
  ctx,
}: SaveViewDialogProps) {
  const [name, setName] = useState(initialName);
  const inputRef = useRef<HTMLInputElement>(null);

  // A fresh name every time the dialog opens (not on every parent re-render).
  useEffect(() => {
    if (!open) return;
    setName(initialName);
    // The focus trap puts focus in the field; selecting lets a typed name replace the suggestion.
    const frame = requestAnimationFrame(() => inputRef.current?.select());
    return () => cancelAnimationFrame(frame);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const trimmed = name.trim();
  const taken = trimmed !== '' && isNameTaken(trimmed);
  const canSubmit = trimmed !== '' && !taken;

  function submit(): void {
    if (canSubmit) onSubmit(trimmed);
  }

  const isSave = mode === 'save';
  const summary = isSave ? viewSummaryGroups(params, ctx) : [];

  return (
    <Dialog
      open={open}
      onClose={onClose}
      size="md"
      title={isSave ? __('Save as view', 'minpin') : __('Rename view', 'minpin')}
      description={
        isSave
          ? __('Adds these filters to Views, so you get the same list in one tap.', 'minpin')
          : undefined
      }
      initialFocusRef={inputRef}
      footer={
        <>
          <Button variant="outline" onClick={onClose}>
            {__('Cancel', 'minpin')}
          </Button>
          <Button type="submit" form={FORM_ID} variant="primary" disabled={!canSubmit}>
            {isSave ? __('Save view', 'minpin') : __('Rename', 'minpin')}
          </Button>
        </>
      }
    >
      <form
        id={FORM_ID}
        className="save-view-dialog"
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          submit();
        }}
      >
        <div className="field">
          <label className="field__label" htmlFor={NAME_ID}>
            {_x('Name', 'of a service, location or view', 'minpin')}
          </label>
          <input
            ref={inputRef}
            id={NAME_ID}
            type="text"
            autoComplete="off"
            maxLength={VIEW_NAME_MAX}
            className={`field__input${taken ? ' field__input--error' : ''}`}
            value={name}
            onChange={(e) => setName((e.target as HTMLInputElement).value)}
            onKeyDown={(e) => {
              if (e.key !== 'Enter') return;
              // Handled here, not by implicit form submission: one path, and it
              // never submits while the name is empty or taken.
              e.preventDefault();
              submit();
            }}
            aria-invalid={taken ? true : undefined}
            aria-describedby={taken ? ERROR_ID : undefined}
          />
          {taken && (
            <p id={ERROR_ID} className="field__error" role="alert">
              {__('You already have a view with this name.', 'minpin')}
            </p>
          )}
        </div>

        {isSave && (
          <>
            <div className="save-view-dialog__summary">
              <div className="save-view-dialog__summary-title">{__('This view shows', 'minpin')}</div>
              <dl>
                {summary.map((group) => (
                  <React.Fragment key={group.id}>
                    <dt>{group.keyLabel}</dt>
                    <dd>
                      {group.valueLabel}
                      {group.id === 'date' && params.when && <small>{whenHint(params.when)}</small>}
                    </dd>
                  </React.Fragment>
                ))}
              </dl>
            </div>
            <p className="save-view-dialog__hint">
              <IconInfo size={15} />
              {sprintf(/* translators: %s: name of the product. */ __('Saved to your account — it also appears when you open %s on your phone.', 'minpin'), brand().name)}
            </p>
          </>
        )}
      </form>
    </Dialog>
  );
}
