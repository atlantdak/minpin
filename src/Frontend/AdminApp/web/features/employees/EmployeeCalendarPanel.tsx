// "Google Calendar" panel on the employee screen: connects the calendar of this employee, shows how
// it works, and turns on closing the time that is busy in Google. It has routes of its own, so
// nothing here is part of the employee form.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import type { CalendarAction } from '@core/queries/useEmployeeCalendar';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useCalendarAction, useEmployeeCalendar } from './employee-queries';

/** Overridden in tests: jsdom cannot leave the page. */
export const browser = { go: (url: string) => window.location.assign(url) };

const NOTE = { success: 'success', info: 'info', warning: 'warn', error: 'error', neutral: 'muted' } as const;

export function EmployeeCalendarPanel({ employeeId }: { employeeId: number }) {
  const { addNotice } = useAppNotices();
  const { data, isError, refetch } = useEmployeeCalendar(employeeId);
  const run = useCalendarAction(employeeId);
  const [asking, setAsking] = React.useState(false);
  // Chosen before connecting; afterwards the server knows.
  const [wantsBusy, setWantsBusy] = React.useState(false);
  const id = `minpin-employee-calendar-${employeeId}`;

  const send = (action: CalendarAction) =>
    run.mutate(action, {
      onSuccess: ({ url, message }) => {
        if (url && /^https:\/\//i.test(url)) browser.go(url);
        else if (message) addNotice('success', message);
      },
      onError: (e) => addNotice('error', e.message),
    });

  const body = () => {
    if (isError) {
      return (
        <div className="field field--full" role="alert">
          <p>{__('The state of the calendar could not be loaded.', 'minpin')}</p>
          <div><Button variant="outline" onClick={() => void refetch()}>{__('Try again', 'minpin')}</Button></div>
        </div>
      );
    }
    if (!data) return <p className="field field--full" role="status">{__('Loading…', 'minpin')}</p>;
    if (!data.ready && !data.connected) {
      return (
        <p className="field field--full">
          {data.settings_url ? (
            <>
              {__('First set up Google Calendar for the site.', 'minpin')}{' '}
              <a className="cat-link" href={data.settings_url}>{__('Open the settings', 'minpin')}</a>
            </>
          ) : __('Google Calendar is not set up on this site yet. Ask the site administrator to do it.', 'minpin')}
        </p>
      );
    }
    const isBusyOn = data.connected ? data.read_busy : wantsBusy;
    const connect = () => send({ action: 'connect', body: { busy: isBusyOn } });
    return (
      <>
        <div className="field field--full cal-panel" role="status">
          {data.email ? <p className="cal-panel__email">{data.email}</p> : null}
          {data.connected || data.tone === 'error' ? <p className={`set-note set-note--${NOTE[data.tone]}`}>{data.status}</p> : null}
          {data.note ? <p className="set-note set-note--warn">{data.note}</p> : null}
        </div>
        {data.connected ? null : (
          <p className="field field--full field__help">
            {sprintf(/* translators: %s: name of the product. */ __('%s adds a calendar of its own to the Google account and keeps the confirmed visits there. It does not see the events of other calendars.', 'minpin'), brand().name)}
          </p>
        )}
        <div className="field field--full">
          <label className="field__toggle-wrap">
            <input
              id={id}
              type="checkbox"
              checked={isBusyOn}
              disabled={run.isPending || data.reconnect}
              aria-describedby={`${id}-help`}
              onChange={(e) => {
                const on = (e.target as HTMLInputElement).checked;
                if (data.connected) send({ action: 'busy', body: { on } });
                else setWantsBusy(on);
              }}
            />
            <span className="field__toggle" />
            <span className="field__toggle-label">{__('Close the time that is busy in Google', 'minpin')}</span>
          </label>
          <span className="field__help" id={`${id}-help`}>
            {sprintf(/* translators: %s: name of the product. */ __('Customers cannot book while there is an event in the main calendar of the account. %s learns only the time, not what the event is.', 'minpin'), brand().name)}
          </span>
        </div>
        <div className="field field--full cal-panel__actions">
          {data.connected ? (
            <Button variant="outline" disabled={run.isPending} onClick={() => setAsking(true)}>{__('Disconnect', 'minpin')}</Button>
          ) : null}
          {data.can_retry ? (
            <Button variant="primary" disabled={run.isPending} onClick={() => send({ action: 'retry' })}>{__('Try again', 'minpin')}</Button>
          ) : null}
          {!data.connected || data.reconnect ? (
            <Button variant="primary" loading={run.isPending} onClick={connect}>
              {data.connected ? __('Connect again', 'minpin') : __('Connect Google', 'minpin')}
            </Button>
          ) : null}
        </div>
      </>
    );
  };

  return (
    <FormSection level={2}
      title={__('Google Calendar', 'minpin')}
      description={__('Visits of this employee in their own calendar', 'minpin')}
    >
      {body()}
      <ConfirmDialog
        isOpen={asking}
        title={__('Disconnect Google Calendar?', 'minpin')}
        message={sprintf(/* translators: %s: name of the product. */ __('The %s calendar with all its visits will be deleted in Google. Bookings stay as they are.', 'minpin'), brand().name)}
        confirmLabel={__('Disconnect', 'minpin')}
        destructive
        warning={null}
        onConfirm={() => { setAsking(false); send({ action: 'disconnect' }); }}
        onCancel={() => setAsking(false)}
      />
    </FormSection>
  );
}
