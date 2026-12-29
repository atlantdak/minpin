// MoveVisit.tsx — asks before a dragged visit is saved at its new place.
//
// The write is the booking page's own: PUT /bookings/{id} with every visit of the booking (a visit
// left out would be removed), so the server checks the rights, the working hours, the breaks and
// whether the time is free. Until it agrees nothing moves; a refusal is shown here.
import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { ReservationEntity } from '@core/schemas/booking.schema';
import { siteWallTimeToUtcIso } from '@core/time/siteTime';
import { useBooking } from '@/features/bookings/booking-queries';
import { useUpdateBooking } from '@/features/bookings/useUpdateBooking';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { statusChangeErrorMessage } from '../bookingWriteErrorMessages';
import { useBookableEmployees } from '../hooks/useBookableEmployees';
import { useBreakOverlapConfirmation } from '../useBreakOverlapConfirmation';
import { clockText, formatDay, minuteOf, wallTime } from './calendarDates';
import type { CalendarVisit } from './useCalendar';
import type { Names } from './visitWords';

export interface Move {
  visit: CalendarVisit;
  day: string;
  minute: number;
  employeeId: number;
}

interface Props {
  move: Move;
  names: Names;
  timeZone: string;
  timeFormat: string;
  locale: string;
  onClose: () => void;
}

export function MoveVisit({ move, names, timeZone, timeFormat, locale, onClose }: Props) {
  const { visit, day, minute, employeeId } = move;
  const booking = useBooking(visit.booking_id);
  const update = useUpdateBooking(visit.booking_id);
  const people = useBookableEmployees(visit.service_id).items;
  const { askToBookDuringBreak, dialog } = useBreakOverlapConfirmation();
  const { addNotice } = useAppNotices();
  const [saving, setSaving] = useState(false);
  const [refused, setRefused] = useState<string | null>(null);

  // The pressed button is disabled while saving and loses the focus; the keyboard goes on from the answer.
  const answer = useRef<HTMLParagraphElement>(null);
  useEffect(() => { if (refused !== null && !saving) answer.current?.focus(); }, [refused, saving]);

  const place = (d: string, m: number, employee: number) =>
    `${formatDay(d, locale, { weekday: 'short', day: 'numeric', month: 'short' })}, ${clockText(m, timeFormat)}, ${names.employee(employee)}`;
  // The server checks the person's hours but not whether they do the service.
  const cannot = employeeId !== visit.employee_id && people !== undefined && !people.some((p) => p.id === employeeId)
    ? sprintf(/* translators: 1: employee, 2: service. */ __('%1$s doesn’t do “%2$s”. Choose someone else.', 'minpin'), names.employee(employeeId), names.service(visit.service_id))
    : null;

  async function save(duringBreak = false): Promise<void> {
    setRefused(null);
    setSaving(true);
    try {
      // The booking as it is now, not as the calendar last saw it.
      const fresh = (await booking.refetch({ throwOnError: true })).data;
      const rows = (fresh?.reservations ?? []) as unknown as ReservationEntity[];
      const row = rows.find((r) => r.id === visit.id);
      if (!row?.start_gmt || Date.parse(row.start_gmt) !== Date.parse(visit.start_gmt) || row.employee_id !== visit.employee_id) {
        setRefused(__('This visit was changed by someone else. Close this window and look at the calendar again.', 'minpin'));
        return;
      }
      const start = siteWallTimeToUtcIso(day, wallTime(minute), timeZone);
      const end = new Date(Date.parse(start) + visit.minutes * 60_000).toISOString().replace(/\.\d{3}Z$/, 'Z');
      await update.mutateAsync({
        reservations: rows.map((r) => (r.id === visit.id ? { ...r, employee_id: employeeId, start_gmt: start, end_gmt: end } : r)),
        ...(duringBreak ? { confirm_break_overlap: true } : {}),
      });
      addNotice({ status: 'success', content: sprintf(/* translators: 1: customer, 2: new day, time and employee. */ __('%1$s moved to %2$s.', 'minpin'), visit.customer, place(day, minute, employeeId)) });
      onClose();
    } catch (err) {
      if (err instanceof RangeError) {
        setRefused(__('This time does not exist: the clocks go forward at that hour. Choose another time.', 'minpin'));
        return;
      }
      const question = duringBreak ? null : askToBookDuringBreak(err);
      if (question) {
        if (await question) await save(true);
        return;
      }
      const serverMessage = (err as { message?: unknown } | null)?.message;
      setRefused(
        statusChangeErrorMessage(err)
          ?? (typeof serverMessage === 'string' && serverMessage !== '' ? serverMessage : __('The visit was not moved. Try again.', 'minpin')),
      );
    } finally {
      setSaving(false);
    }
  }

  return (
    <>
      <Dialog
        // One question at a time.
        open={!dialog.props.isOpen}
        onClose={onClose}
        size="sm"
        title={__('Move this visit?', 'minpin')}
        footer={(
          <>
            <Button variant="outline" onClick={onClose}>{__('Cancel', 'minpin')}</Button>
            <Button variant="primary" loading={saving} disabled={saving || cannot !== null || people === undefined} onClick={() => void save()}>
              {__('Move', 'minpin')}
            </Button>
          </>
        )}
      >
        <div className="cal-move">
          <b>{visit.customer}, {names.service(visit.service_id)}</b>
          <dl>
            <div><dt>{__('Current time', 'minpin')}</dt><dd>{place(visit.start.slice(0, 10), minuteOf(visit.start.slice(11)), visit.employee_id)}</dd></div>
            <div><dt>{__('New time', 'minpin')}</dt><dd>{place(day, minute, employeeId)}</dd></div>
          </dl>
          {(refused ?? cannot) !== null && <p ref={answer} tabIndex={-1} className="minpin-field-error" role="alert">{refused ?? cannot}</p>}
          <p className="cal-note">{__('The customer gets an email about the change if that notification is turned on.', 'minpin')}</p>
        </div>
      </Dialog>
      {dialog}
    </>
  );
}
