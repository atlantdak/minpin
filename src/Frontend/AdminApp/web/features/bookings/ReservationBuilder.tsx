// ReservationBuilder.tsx — the first two steps of New booking: the service, then who and when.
//
// Holds every visit of the booking and hands the whole list up on each change. One visit is worked on
// at a time; with more than one they are listed on top, each with its Edit and Remove. A booking keeps
// at least one visit. Starts with one blank visit (EMPTY_DRAFT), reported on mount.
import React, { useEffect, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { ReservationDraft } from '@core/schemas/booking.schema';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { PICKABLE } from '@core/queries/pickable';
import { termsFor } from '@core/catalog/terms';
import type { ServiceEntity } from '@core/schemas/services.schema';
import { useServices } from '@web/features/services/service-queries';
import { useBookableServices } from '@web/features/bookings/hooks/useBookableEmployees';
import { SkTiles, Skeleton } from '@web/components/feedback/Skeleton';
import { Button } from '@web/components/ui/Button';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { IconPlus, IconTrash2 } from '@web/components/ui/Icons';
import { formatMinutes } from './bookingRowFormat';
import { EMPTY_DRAFT } from './emptyReservationDraft';
import { peopleRange, visitPrice } from './PeopleField';
import { StepCard, type Needs } from './StepCard';
import { NO_TIME, VisitTime, type VisitDraft, type VisitWish } from './VisitTime';
import { isVisitReady, visitWhen } from './visitText';

/** Past this many services the list gets a search field. */
const SEARCH_FROM = 9;
const NO_SERVICES: ServiceEntity[] = [];

interface Props {
  /** The full list, on every change and once on mount. */
  onChange: (reservations: ReservationDraft[]) => void;
  /** Server errors by visit index (spec F44). */
  rowErrors?: Map<number, { code: string; message: string }>;
  /** Which step of the page is open on a phone. */
  openStep?: number;
  onOpenStep?: (step: number) => void;
  /** What is missing, when Create was pressed too early: the visit, its step (1 or 2) and the words. */
  missing?: (Needs & { visit: number; step: number }) | null;
  /** What the first visit should become once its service is known. */
  wish?: VisitWish;
}

export function ReservationBuilder({ onChange, rowErrors, openStep = 1, onOpenStep = () => {}, missing = null, wish }: Props) {
  const boot = useOptionalBootPayload();
  const siteTimeZone = boot?.env.timezone ?? 'UTC';
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const currency = boot?.settingsSummary?.currency ?? 'USD';
  const money = useMoneyFormatter();

  const [visits, setVisits] = useState<VisitDraft[]>([{ ...EMPTY_DRAFT }]);
  const [active, setActive] = useState(0);
  const [search, setSearch] = useState('');
  const { data: servicesPage, isError: servicesFailed } = useServices(PICKABLE);
  const services = useBookableServices(servicesPage?.items ?? NO_SERVICES);

  useEffect(() => {
    onChange(visits);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // The server named a visit it cannot take: that visit opens.
  const failed = rowErrors && rowErrors.size > 0 ? Math.min(...rowErrors.keys()) : null;
  useEffect(() => {
    if (failed === null) return;
    setActive(failed);
    onOpenStep(2);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [rowErrors]);

  useEffect(() => {
    if (missing) setActive(missing.visit);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [missing?.press]);
  const needsOf = (step: number) => (missing?.step === step && missing.visit === active ? missing : null);

  const change = (next: VisitDraft[]) => {
    setVisits(next);
    onChange(next);
  };
  const visit = visits[active] ?? visits[0];
  const patch = (fields: Partial<VisitDraft>) => {
    const next = visits.map((v, i) => (i === active ? { ...v, ...fields } : v));
    change(next);
    if (fields.start_gmt && isVisitReady(next[active])) onOpenStep(3);
  };
  const service = services.find((s) => s.id === visit.service_id);

  const add = () => {
    // The next visit is most often the same service with the same person: only the time is new.
    change([...visits, { ...visit, date: '', ...NO_TIME }]);
    setActive(visits.length);
    onOpenStep(2);
  };
  const remove = (index: number) => {
    const next = visits.filter((_, i) => i !== index);
    change(next);
    setActive(Math.min(index < active ? active - 1 : active, next.length - 1));
  };

  const wanted = search.trim().toLowerCase();
  const found = wanted === '' ? services : services.filter((s) => s.name.toLowerCase().includes(wanted));
  const terms = service && termsFor(service, visit.employee_id);
  const serviceText = service && terms
    ? `${service.name}, ${formatMinutes(terms.duration_minutes)}, ${money(terms.price, currency)}`
    : __('What is booked', 'minpin');
  const firstWish = active === 0 ? wish : undefined;
  const whenText = visitWhen(visit, locale)
    ?? (firstWish && visit.service_id === 0 ? visitWhen({ date: firstWish.date, start_time: firstWish.time ?? '' }, locale) : null);
  const error = rowErrors?.get(active);

  return (
    <div className="minpin-reservation-builder">
      {visits.length > 1 && (
        <section className="nb-step" aria-label={__('Visits in this booking', 'minpin')}>
          <ul className="nb-visits">
            {visits.map((v, i) => (
              <li key={i} className="nb-visit" aria-current={i === active ? 'true' : undefined}>
                <span className="nb-visit__text">
                  <b>{v.service_name || sprintf(__('Visit %d', 'minpin'), i + 1)}</b>
                  <small>{[visitWhen(v, locale) ?? __('Pick a time', 'minpin'), v.employee_name].filter(Boolean).join(', ')}</small>
                  {i !== active && rowErrors?.get(i) && <small className="nb-visit__error">{rowErrors.get(i)?.message}</small>}
                </span>
                {i !== active && (
                  <Button
                    variant="ghost"
                    size="control"
                    aria-label={sprintf(__('Edit visit %d', 'minpin'), i + 1)}
                    onClick={() => { setActive(i); onOpenStep(2); }}
                  >
                    {__('Edit', 'minpin')}
                  </Button>
                )}
                <Button
                  variant="ghost"
                  size="control"
                  iconOnly
                  aria-label={sprintf(__('Remove visit %d', 'minpin'), i + 1)}
                  onClick={() => remove(i)}
                >
                  <IconTrash2 size={18} />
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}

      <StepCard
        number={1}
        title={__('Service', 'minpin')}
        hint={serviceText}
        done={visit.service_id > 0}
        open={openStep === 1}
        onOpen={() => onOpenStep(1)}
        needs={needsOf(1)}
      >
        {services.length >= SEARCH_FROM && (
          <input
            type="search"
            className="bk-input nb-search"
            aria-label={__('Find a service', 'minpin')}
            placeholder={__('Find a service', 'minpin')}
            value={search}
            onInput={(e) => setSearch((e.target as HTMLInputElement).value)}
          />
        )}
        {!servicesPage && !servicesFailed && <Skeleton label={__('Loading services…', 'minpin')}><SkTiles count={6} /></Skeleton>}
        {servicesFailed && <p className="nb-note" role="alert">{__('Services could not be loaded. Reload the page to try again.', 'minpin')}</p>}
        {servicesPage && found.length === 0 && (
          <p className="nb-note">{services.length === 0 ? __('There are no services yet. Add one in Services first.', 'minpin') : __('No service has this name.', 'minpin')}</p>
        )}
        <div className="nb-tiles" role="group" aria-label={__('Service', 'minpin')}>
          {found.map((s) => (
            <button
              key={s.id}
              type="button"
              className="nb-tile"
              aria-pressed={visit.service_id === s.id ? 'true' : 'false'}
              data-preload-service={s.id}
              onClick={() => {
                if (visit.service_id !== s.id) {
                  patch({
                    service_id: s.id,
                    service_name: s.name,
                    capacity: peopleRange(s).min,
                    price: visitPrice(s, peopleRange(s).min),
                    currency,
                    employee_id: undefined,
                    employee_name: undefined,
                    location_id: undefined,
                    location_name: undefined,
                    ...NO_TIME,
                  });
                }
                onOpenStep(2);
              }}
            >
              <b>{s.name}</b>
              <small>{`${formatMinutes(s.duration_minutes)}, ${money(s.price, currency)}`}</small>
            </button>
          ))}
        </div>
      </StepCard>

      <StepCard
        number={2}
        title={__('Employee and time', 'minpin')}
        hint={[visit.employee_name, whenText].filter(Boolean).join(', ') || __('Only people who do it, only free time', 'minpin')}
        done={isVisitReady(visit)}
        open={openStep === 2}
        onOpen={() => onOpenStep(2)}
        needs={needsOf(2)}
      >
        {error && <p className="minpin-field-error" role="alert">{error.message}</p>}
        {visit.service_id > 0
          ? <VisitTime key={`${active}-${visit.service_id}`} draft={visit} service={service} siteTimeZone={siteTimeZone} locale={locale} wish={firstWish} onChange={patch} />
          : <p className="nb-note">{__('Pick a service first.', 'minpin')}</p>}
        {isVisitReady(visit) && (
          <Button variant="outline" size="control" className="nb-add" onClick={add}>
            <IconPlus size={18} />
            {__('Add another visit', 'minpin')}
          </Button>
        )}
      </StepCard>
    </div>
  );
}
