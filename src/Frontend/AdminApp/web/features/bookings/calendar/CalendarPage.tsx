// CalendarPage.tsx — the bookings as a day, a week or a month.
//
// Everything the viewer chose is in the address: date, span, who (the person on a phone) and the
// filters, so a reload or the way back from a booking shows the same place. Without a span in the
// address the one saved in the profile (preferredCalendarView) opens.
import React, { useEffect, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useMutatePreferences, usePreferences } from '@core/queries/usePreferences';
import { siteWallTimeToUtcIso, utcIsoToSiteWallTime } from '@core/time/siteTime';
import { reservationTimeZone } from '@/features/bookings/reservationDraftToDto';
import { useCan } from '@web/capabilities/useCan';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { PageHeader } from '@web/components/layout/PageHeader';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle, IconChevronRight, IconPlus } from '@web/components/ui/Icons';
import { Segmented } from '@web/components/ui/Segmented';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { SHELL_PHONE } from '@web/shell/breakpoints';
import { BookingStatusEnum } from '@core/schemas/booking.schema';
import { BookingsViewSwitch } from './BookingsViewSwitch';
import { CalendarLegend } from './CalendarLegend';
import { CalendarChips, CalendarFilters } from './CalendarFilters';
import { daysOf, formatDay, isDay, minuteOf, spanTitle, step, wallTime, type CalendarSpan } from './calendarDates';
import type { Block } from './calendarLayout';
import { DayView } from './DayView';
import { datesOn, datesText, isClosure } from './specialDates';
import { MonthView } from './MonthView';
import { MoveVisit, type Move } from './MoveVisit';
import { useCalendar, type CalendarFilters as Filters } from './useCalendar';
import { VisitCard } from './VisitCard';
import type { CalendarViewProps, Place } from './viewProps';
import { namesOf, visitCount } from './visitWords';
import { WeekView } from './WeekView';

/** From here there is room for seven columns with names in them. */
const WIDE = '(min-width: 1000px)';

/** The site's day and minute, moving on by itself. */
function useSiteNow(timeZone: string): { today: string; minute: number } {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = setInterval(() => setNow(new Date()), 30_000);
    return () => clearInterval(timer);
  }, []);
  const { date, time } = utcIsoToSiteWallTime(now.toISOString(), timeZone);
  return { today: date, minute: minuteOf(time) };
}

const positive = (value: string | undefined): number | undefined => (Number(value) > 0 ? Math.trunc(Number(value)) : undefined);

export function CalendarPage() {
  const params = useRoute()?.params ?? {};
  const setRoute = useSetRoute();
  const boot = useOptionalBootPayload();
  const canManage = useCan('minpin_manage_bookings');
  const { addNotice } = useAppNotices();
  const preferred = usePreferences().data?.preferredCalendarView ?? 'week';
  const savePreferences = useMutatePreferences();
  const phone = useMediaQuery(SHELL_PHONE);
  const wide = useMediaQuery(WIDE);

  const timeZone = reservationTimeZone({}, boot?.env.timezone ?? 'UTC');
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const timeFormat = boot?.settingsSummary?.timeFormat || 'H:i';
  const firstWeekday = Number(boot?.settingsSummary?.startOfWeek ?? 1);
  const { today, minute } = useSiteNow(timeZone);

  const span: CalendarSpan = params.span === 'day' || params.span === 'week' || params.span === 'month' ? params.span : preferred;
  const day = isDay(params.date) ? params.date : today;
  const who = positive(params.who) ?? null;
  const statuses = (params.status ?? '').split(',').filter((s) => BookingStatusEnum.safeParse(s).success);
  const filters: Filters = {
    employee_id: positive(params.employee_id),
    location_id: positive(params.location_id),
    service_id: positive(params.service_id),
    status: statuses.length > 0 ? statuses : undefined,
  };
  const days = daysOf(span, day, firstWeekday);
  const calendar = useCalendar(days[0], days[days.length - 1], filters);

  const [opened, setOpened] = useState<{ block: Block; anchor: HTMLElement } | null>(null);
  const [move, setMove] = useState<Move | null>(null);

  function go(patch: Record<string, string | undefined>): void {
    const next = Object.entries({ ...params, ...patch }).filter((entry): entry is [string, string] => Boolean(entry[1]));
    setRoute({ params: Object.fromEntries(next) });
  }
  function chooseSpan(next: string): void {
    go({ span: next });
    if (next !== preferred) savePreferences.mutate({ preferredCalendarView: next as CalendarSpan });
  }
  function changeFilters(patch: Partial<Filters>): void {
    go(Object.fromEntries(Object.entries(patch).map(([key, value]) => [key, Array.isArray(value) ? value.join(',') : value?.toString()])));
  }
  const here = { ...params, date: day, span, from: 'calendar' };
  function openBooking(id: number): void {
    setRoute({ view: 'detail', entityId: id, params: here });
  }
  function openNew(place: Partial<Place> = {}): void {
    const at = place.day ?? day;
    if (place.minute != null) {
      try {
        siteWallTimeToUtcIso(at, wallTime(place.minute), timeZone);
      } catch {
        addNotice({ status: 'error', content: __('This time does not exist: the clocks go forward at that hour. Choose another time.', 'minpin') });
        return;
      }
    }
    setRoute({
      view: 'new',
      entityId: null,
      params: {
        ...here,
        date: at,
        ...(place.minute != null ? { time: wallTime(place.minute) } : {}),
        ...(place.employeeId ? { with: String(place.employeeId) } : {}),
      },
    });
  }

  const data = calendar.data;
  const title = spanTitle(span, day, firstWeekday, locale);
  const shownVisits = data?.visits.filter((v) => span !== 'month' || v.start.startsWith(day.slice(0, 7))).length;

  let body: React.ReactNode;
  if (!data) {
    body = calendar.isError
      ? <ErrorState title={__('The calendar could not be loaded', 'minpin')} message={calendar.error.message} onRetry={() => void calendar.refetch()} />
      : (
        <Skeleton label={__('Loading the calendar…', 'minpin')} className="cal-sk">
          {Array.from({ length: 8 }, (_, i) => <div key={i} className="cal-sk__row"><Sk w={44} /><Sk h={56} /></div>)}
        </Skeleton>
      );
  } else {
    const view: CalendarViewProps = {
      data, names: namesOf(data), today, minute, timeZone, timeFormat, locale,
      onOpen: (block, anchor) => setOpened({ block, anchor }),
      onOpenDay: (date, employeeId) => go({ span: 'day', date, who: employeeId ? String(employeeId) : undefined }),
      ...(canManage ? {
        onNew: openNew,
        onMove: (visit, place) => { setOpened(null); setMove({ visit, ...place }); },
      } : {}),
    };
    body = (
      <>
        {span === 'day' && <p className="cal-note">{datesText(datesOn(data.dates, day).filter(isClosure)).join(', ')}</p>}
        {span === 'day' && <DayView {...view} day={day} phone={phone} who={who} onWho={(id) => go({ who: id ? String(id) : undefined })} />}
        {span === 'week' && <WeekView {...view} days={days} narrow={!wide} />}
        {span === 'month' && <MonthView {...view} days={days} month={day.slice(0, 7)} narrow={!wide} />}
        <CalendarLegend visits={span === 'month' && !wide ? [] : data.visits} month={span === 'month'} hours={span === 'month' || (span === 'week' ? wide : !phone || who !== null)} />
        {opened && (
          <VisitCard
            block={opened.block}
            anchor={opened.anchor}
            names={view.names}
            timeFormat={timeFormat}
            locale={locale}
            onClose={() => setOpened(null)}
            onOpenBooking={openBooking}
          />
        )}
        {move && <MoveVisit move={move} names={view.names} timeZone={timeZone} timeFormat={timeFormat} locale={locale} onClose={() => setMove(null)} />}
      </>
    );
  }

  return (
    <section className="cal" aria-label={__('Bookings calendar', 'minpin')}>
      {phone && <div className="cal-switch"><BookingsViewSwitch value="calendar" /></div>}
      <PageHeader
        title={__('Bookings', 'minpin')}
        subtitle={shownVisits === undefined ? '\u00A0' : visitCount(shownVisits)}
        breadcrumbs={[{ label: __('Overview', 'minpin'), to: { module: 'home' } }, { label: __('Bookings', 'minpin') }]}
        rightSlot={phone ? undefined : <BookingsViewSwitch value="calendar" />}
        primaryActions={canManage ? [{
          id: 'create-booking', label: __('New booking', 'minpin'), icon: <IconPlus size={14} />, onClick: () => openNew(),
        }] : []}
        toolbar={(
          <div className="cal-bar">
            <div className="cal-nav">
              <Button variant="outline" size="control" iconOnly aria-label={__('Earlier', 'minpin')} onClick={() => go({ date: step(span, day, -1) })}><IconChevronRight size={18} className="cal-nav__back" /></Button>
              <label className="cal-nav__date">
                <span aria-live="polite">{phone && span === 'day' ? formatDay(day, locale, { weekday: 'short', day: 'numeric', month: 'short' }) : title}</span>
                <input
                  type="date"
                  aria-label={__('Go to date', 'minpin')}
                  value={day}
                  onChange={(e) => {
                    const value = (e.target as HTMLInputElement).value;
                    // A year being typed digit by digit is not a choice yet.
                    if (isDay(value) && value >= '2000') go({ date: value });
                  }}
                />
              </label>
              <Button variant="outline" size="control" iconOnly aria-label={__('Later', 'minpin')} onClick={() => go({ date: step(span, day, 1) })}><IconChevronRight size={18} /></Button>
            </div>
            <Button variant="outline" size="control" className="cal-today" onClick={() => go({ date: undefined })}>{__('Today', 'minpin')}</Button>
            <div className="cal-span">
              <Segmented
                ariaLabel={__('Calendar view', 'minpin')}
                value={span}
                onChange={chooseSpan}
                options={[{ id: 'day', label: __('Day', 'minpin') }, { id: 'week', label: __('Week', 'minpin') }, { id: 'month', label: __('Month', 'minpin') }]}
              />
            </div>
            <CalendarFilters value={filters} onChange={changeFilters} />
          </div>
        )}
      />
      <div className="cal-chips"><CalendarChips value={filters} onChange={changeFilters} /></div>
      {data?.incomplete_from && (
        <p className="cal-warning" role="status">
          <IconAlertTriangle size={16} />
          {sprintf(/* translators: %s: a date. */ __('Too many visits to show at once: from %s on some are missing. Choose an employee or a shorter period.', 'minpin'), formatDay(data.incomplete_from, locale, { day: 'numeric', month: 'long' }))}
        </p>
      )}
      {data && calendar.isError && (
        <p className="cal-warning" role="status">
          <IconAlertTriangle size={16} />
          {__('The calendar could not be refreshed. New bookings may be missing.', 'minpin')}
        </p>
      )}
      <div className="cal-body" aria-busy={calendar.isLoading || undefined}>{body}</div>
    </section>
  );
}
