import React, { useState, useEffect, useCallback, useMemo, useRef } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { CustomerTypeahead } from '../customers/CustomerTypeahead';
import { InlineCreatePopover } from '../customers/InlineCreatePopover';
import { CustomerMatchBanner } from '../customers/CustomerMatchBanner';
import { ReservationBuilder } from './ReservationBuilder';
import { EMPTY_DRAFT } from './emptyReservationDraft';
import { defaultNewBookingStatus, type NewBookingStatus } from './newBookingStatus';
import { BookingSummary } from './BookingSummary';
import { CouponField } from './CouponField';
import { BookingNotesFields } from './BookingNotes';
import { AddonFields } from './AddonFields';
import { answersRefused, answersToSend, fieldsFor, unfinished, type AddonAnswers } from './addonAnswers';
import type { FilesUpdate } from './FileQuestion';
import { AddressCustomer } from './AddressCustomer';
import { StepCard } from './StepCard';
import { TypedCustomerFields } from './TypedCustomerFields';
import { EMPTY_TYPED_CUSTOMER, typedCustomerName, typedCustomerPayload, typedCustomerNeed, type TypedCustomer } from './typedCustomer';
import { BookingBooked } from './BookingBooked';
import { visitWhen } from './visitText';
import type { VisitWish } from './VisitTime';
import { Avatar } from '@web/components/ui/Avatar';
import { Button } from '@web/components/ui/Button';
import { IconChevronRight } from '@web/components/ui/Icons';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import { centsToAmount, moneyToCents } from '@core/format/money';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { ChipGroup } from '@web/components/ui/Chip';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { PageFooter } from '@web/shell/PageFooterSlot';
import { PageHeader } from '@web/components/layout/PageHeader';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import { useValidateCoupon } from '@web/features/coupons/useValidateCoupon';
import { useCreateBooking } from '@/features/bookings/useCreateBooking';
import { reservationDraftToDto, type ReservationDto } from '@/features/bookings/reservationDraftToDto';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { isSending, type AttachedFile } from '../../../../shared/attachedFiles';
import { useDirtyForm } from '@web/hooks/useDirtyForm';
import { stillNeeded } from './stillNeeded';
import { useCreateBookingValidation } from './hooks/useCreateBookingValidation';
import { handleApiError } from '@core/errors';
import type { ApiError } from '@core/api/restClient';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { parseBookingWriteError, type BookingWriteError } from '@/features/bookings/bookingWriteErrors';
import { breakConfirmMessage, reservationRowErrors, slotBusyMessage, type RowError } from './bookingWriteErrorMessages';
import type { CustomerEntity } from '@core/schemas/customer.schema';
import { BOOKING_STATUS_META, type ReservationDraft } from '@core/schemas/booking.schema';
import type { CouponValidationResult } from './CouponField';
import { couponDiscountOf } from './couponDiscount';
import { shownPhone } from '@web/features/customers/shownPhone';

/**
 * New booking: four numbered steps (service, employee and time, customer, details) beside a summary
 * that says what is still needed. On a phone one step is open at a time and the bar below the page
 * carries the total and the buttons. When the booking is made the page becomes BookingBooked.
 *
 * Validation: useCreateBookingValidation aggregates issues. The Create button always works: with
 * something missing it opens the first such step and says there what it needs.
 * ⌘+Enter: global keydown listener does the same as the button.
 * Dirty guard: useDirtyForm + registerGuard prevent accidental navigation.
 * Customer: a search over the customer list, or a new customer saved at once. A viewer without that
 * list (scoped, or no minpin_manage_customers) types the name and contacts, sent with the booking.
 * Status (Stage 3, Task 12): starts from the Settings › Booking confirmation mode — Confirmed when
 * bookings are confirmed immediately, Pending otherwise; the admin may switch it before creating.
 *
 * Submit flow:
 *  - POST /bookings via useCreateBooking.mutateAsync.
 *  - The button says so while it runs; BookingBooked on 201.
 *
 * Error handling:
 *  - minpin_reservation_unavailable / minpin_reservation_in_break → message on the row named by
 *    data.errors[].reservation_index (the position in the request's reservations = the row).
 *  - minpin_reservation_in_break with data.can_override → "Book during a break?" dialog; "Book anyway"
 *    repeats the create with confirm_break_overlap: true (a new Idempotency-Key, as every call).
 *  - minpin_slot_busy → error notice; the admin tries again.
 *  - minpin_idempotency_conflict → idempotency conflict banner with Replace button.
 *  - minpin_idempotency_in_progress → handled internally by useCreateBooking retry loop.
 *  - Other errors → toast via handleApiError + addNotice.
 */

type CustomerMode = 'existing' | 'new';

/** The summary column stands beside the steps from here; below it the bar under the page has the buttons. */
const RAIL_QUERY = '(min-width: 1024px)';

const NO_NOTES = { customer: '', internal: '' };

/**
 * The form as the page opens — the unsaved-changes baseline. ReservationBuilder seeds one blank
 * reservation and reports it on mount, so the baseline holds that draft too: comparing against no
 * reservations made every untouched page ask "You have unsaved changes" on leave and reload.
 * The starting status depends on the boot payload, so the component adds it (see `baseline`).
 */
const emptyForm = {
  customer: null as CustomerEntity | null,
  reservations: [{ ...EMPTY_DRAFT }] as ReservationDraft[],
  couponCode: '',
  notes: NO_NOTES,
  typedCustomer: EMPTY_TYPED_CUSTOMER,
  answers: {} as AddonAnswers,
};

interface NewBookingProps {
  /** The customer to start with, from the address. */
  customerId?: number;
  /** The place in the calendar this page was opened from. */
  wish?: VisitWish;
  /** Where Cancel and the trail lead. */
  back?: AppRoutePatch;
}

/** Names a visit in the ids of the issues. */
const visitKey = (visit: ReservationDraft, index: number) => String((visit as { id?: string | number }).id ?? `draft-${index}`);

const TO_LIST: AppRoutePatch = { view: 'list' };

export function BookingNewView(props: NewBookingProps) {
  const setRoute = useSetRoute();
  const params = useRoute()?.params ?? {};
  const [again, setAgain] = useState(false);
  const [made, setMade] = useState<number | null>(null);
  // Kept in the address, so a reload shows the booking made and not an empty form.
  const booked = Number(params.booked) || null;
  if (booked !== null) {
    return (
      <BookingBooked
        bookingId={booked}
        justMade={made === booked}
        back={props.back}
        onAnother={() => {
          const { booked: _made, ...rest } = params;
          setAgain(true);
          setRoute({ params: rest });
        }}
      />
    );
  }
  // The place the first booking took is no wish for the second.
  return <NewBookingForm {...props} wish={again ? undefined : props.wish} onBooked={(id) => { setMade(id); setRoute({ params: { ...params, booked: String(id) } }, { replace: true }); }} />;
}

function NewBookingForm({ customerId, wish, back = TO_LIST, onBooked }: NewBookingProps & { onBooked: (id: number) => void }) {
  const setRoute = useSetRoute();
  const validateCoupon = useValidateCoupon();
  const createBooking = useCreateBooking();
  const { addNotice } = useAppNotices();
  const { registerGuard, requestNavigation, setDirty } = useDirtyNavigation();
  // Manual reservation times are in the row's time zone (its timezone, else the site zone the boot
  // payload carries) (spec F52).
  const boot = useOptionalBootPayload();
  const siteTimeZone = boot?.env.timezone ?? 'UTC';
  const confirmationMode = boot?.settingsSummary?.confirmationMode;
  const initialStatus = defaultNewBookingStatus(confirmationMode);
  // The server refuses customer_id and the customer list to these viewers.
  const typesCustomer = boot?.viewer !== undefined
    && (boot.viewer.scoped !== false || !boot.viewer.capabilities?.minpin_manage_customers);
  const locale = boot?.env.localeBcp47 ?? 'en-US';
  const currency = boot?.settingsSummary?.currency ?? 'USD';
  const money = useMoneyFormatter();
  const hasRail = useMediaQuery(RAIL_QUERY);

  // ── Form state ───────────────────────────────────────────────────────────────
  const [selectedCustomer, setSelectedCustomer] = useState<CustomerEntity | undefined>();
  /** Chosen by the address, not by the user: part of the untouched form. */
  const [addressCustomer, setAddressCustomer] = useState<CustomerEntity | null>(null);
  const [typedCustomer, setTypedCustomer] = useState<TypedCustomer>(EMPTY_TYPED_CUSTOMER);
  const [openStep, setOpenStep] = useState(1);
  const [customerMode, setCustomerMode] = useState<CustomerMode>('existing');
  const [matchedCustomer, setMatchedCustomer] = useState<CustomerEntity | undefined>();
  // Starts as the builder's seed, so the page is not dirty for the render before the builder reports it.
  // A copy, never the shared baseline object: an in-place edit must not change the baseline itself.
  const [reservations, setReservations] = useState<ReservationDraft[]>(() => emptyForm.reservations.map((draft) => ({ ...draft })));
  const [couponCode, setCouponCode] = useState('');
  const [coupon, setCoupon] = useState<CouponValidationResult | undefined>();
  const couponDiscount = coupon && couponDiscountOf(coupon, reservations);
  const couponVisits = useMemo(
    () => reservations.map((r) => ({ service_id: r.service_id, date: r.date || null })).filter((v) => v.service_id > 0),
    [reservations],
  );
  const [notes, setNotes] = useState(NO_NOTES);
  const [status, setStatus] = useState<NewBookingStatus>(initialStatus);
  // The page may be older than the add-ons: a refusal brings the current questions.
  const [addonFields, setAddonFields] = useState(boot?.formFields ?? []);
  const [answers, setAnswers] = useState<AddonAnswers>(emptyForm.answers);
  const [answerErrors, setAnswerErrors] = useState<Record<string, string>>({});
  const questions = useMemo(() => fieldsFor(addonFields, reservations.map((r) => r.service_id)), [addonFields, reservations]);

  // The latest ones: several files of one question may arrive between two renders.
  const latestAnswers = useRef(answers);
  const handleAnswer = (name: string, answer: AddonAnswers[string] | FilesUpdate) => {
    const next = typeof answer === 'function' ? answer((latestAnswers.current[name] ?? []) as AttachedFile[]) : answer;
    latestAnswers.current = { ...latestAnswers.current, [name]: next };
    setAnswers(latestAnswers.current);
    if (!isSending(next)) setAnswerErrors(({ [name]: _fixed, ...others }) => others);
  };

  // Error states
  /** Server errors per reservation row (F44). */
  const [rowErrors, setRowErrors] = useState<Map<number, RowError>>(new Map());
  /** A break this admin may book into — drives the "Book during a break?" dialog (D18). */
  const [breakToConfirm, setBreakToConfirm] = useState<Extract<BookingWriteError, { kind: 'reservation_in_break' }> | null>(null);
  const [idempotencyConflict, setIdempotencyConflict] = useState(false);

  // ── Dirty tracking ───────────────────────────────────────────────────────────
  const formState = {
    // useDirtyForm keeps the first baseline: the customer of the address loads later and counts as untouched.
    customer: selectedCustomer?.id === addressCustomer?.id ? null : selectedCustomer ?? 'removed',
    reservations,
    couponCode,
    notes,
    typedCustomer,
    answers,
    status,
  };
  // The page opens with the mode's status — an untouched form in the "immediately" mode is not dirty.
  const baseline = useMemo(() => ({ ...emptyForm, status: initialStatus }), [initialStatus]);
  const { isDirty } = useDirtyForm<object>(formState, baseline);

  useEffect(() => {
    if (!isDirty) return undefined;
    const unregister = registerGuard(() =>
      Promise.resolve(window.confirm(__('You have unsaved changes. Leave anyway?', 'minpin'))),
    );
    return unregister;
  }, [isDirty, registerGuard]);

  // Browser-level guard (tab close / refresh / hard external nav).
  useEffect(() => {
    setDirty(isDirty);
    return () => setDirty(false);
  }, [isDirty, setDirty]);

  // ── Validation ───────────────────────────────────────────────────────────────
  const validationForm = {
    customer: selectedCustomer ? { id: selectedCustomer.id } : null,
    typedCustomer: typesCustomer ? typedCustomer : undefined,
    reservations: reservations.map((r, i) => ({
      id: visitKey(r, i),
      service_id: r.service_id,
      date: r.date,
      start_time: r.start_time,
      end_time: r.end_time,
    })),
  };
  const { issues, canSubmit } = useCreateBookingValidation(validationForm);

  // What Create, or a line of the summary, was pressed for while it is still missing.
  const [asked, setAsked] = useState<{ id: string; press: number } | null>(null);
  const askFor = useCallback((id: string) => {
    setAsked((prev) => ({ id, press: (prev?.press ?? 0) + 1 }));
    setOpenStep(id === 'customer' ? 3 : id.endsWith('.service') ? 1 : 2);
  }, []);
  const askedIssue = asked && issues.find((issue) => issue.id === asked.id);
  const missing = askedIssue ? { text: stillNeeded([askedIssue]) ?? '', press: asked.press } : null;
  const firstNeed = issues.find((issue) => issue.severity === 'error')?.id;

  // ── Submit ───────────────────────────────────────────────────────────────────
  const handleSubmit = useCallback(async (options: { confirmBreakOverlap?: boolean } = {}) => {
    if (!canSubmit) {
      if (firstNeed) askFor(firstNeed);
      return;
    }

    setRowErrors(new Map());
    setIdempotencyConflict(false);
    const waiting = unfinished(questions, answers);
    setAnswerErrors(waiting);
    if (Object.keys(waiting).length > 0) {
      setOpenStep(4);
      return;
    }

    let reservationDtos: ReservationDto[];
    try {
      reservationDtos = reservations.map((draft) => reservationDraftToDto(draft, siteTimeZone));
    } catch (err) {
      if (!(err instanceof RangeError)) throw err;
      addNotice({
        status: 'error',
        content: __('A manual time does not exist in the selected time zone (the clocks change at that hour). Choose another time.', 'minpin'),
      });
      return;
    }

    const firstServiceId = reservationDtos[0]?.service_id ?? 0;

    try {
      // Typed but never applied: without this the booking could be saved at the full price in silence.
      if (couponCode.trim() !== '' && !coupon) {
        const checked = await validateCoupon(couponCode.trim(), couponVisits);
        if (!checked.valid) {
          setOpenStep(4);
          addNotice({ status: 'error', content: checked.error_message ?? __('Invalid coupon code.', 'minpin') });
          return;
        }
      }

      const id = await createBooking.mutateAsync({
        status,
        service_id: firstServiceId,
        // Never both, and never an empty customer_id: a scoped viewer is refused for the key alone.
        ...(typesCustomer
          ? { customer: typedCustomerPayload(typedCustomer) }
          : { customer_id: selectedCustomer?.id }),
        reservations: reservationDtos,
        coupon_code: couponCode || undefined,
        customer_notes: notes.customer.trim() || undefined,
        internal_notes: notes.internal.trim() || undefined,
        form_fields: answersToSend(questions, answers),
        ...(options.confirmBreakOverlap ? { confirm_break_overlap: true } : {}),
      });

      // The page says it itself; a toast would cover its buttons.
      onBooked(id);
    } catch (err) {
      const apiErr = err as ApiError;
      const code = apiErr?.code;
      const writeError = parseBookingWriteError(err);
      const refused = answersRefused(err);
      if (refused) {
        setAddonFields(refused.fields);
        setAnswerErrors(refused.errors);
        setOpenStep(4);
      }

      if (writeError.kind === 'reservation_in_break' && writeError.canOverride) {
        setBreakToConfirm(writeError);
      } else if (writeError.kind === 'reservation_in_break' || writeError.kind === 'reservation_unavailable') {
        setRowErrors(reservationRowErrors(writeError));
      } else if (writeError.kind === 'slot_busy') {
        addNotice({ status: 'error', content: slotBusyMessage() });
      } else if (code === 'minpin_idempotency_conflict') {
        setIdempotencyConflict(true);
      } else {
        const result = handleApiError(apiErr, { resource: 'booking', action: 'create' });
        addNotice({ status: 'error', content: result.message ?? __('An error occurred.', 'minpin') });
      }
    }
  }, [canSubmit, firstNeed, askFor, status, reservations, siteTimeZone, selectedCustomer, couponCode, coupon, couponVisits, validateCoupon, notes, typesCustomer, typedCustomer, questions, answers, createBooking, addNotice, onBooked]);

  // ── ⌘+Enter ──────────────────────────────────────────────────────────────────
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') {
        e.preventDefault();
        void handleSubmit();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [handleSubmit]);

  // ── Customer handlers ────────────────────────────────────────────────────────
  const handleCustomerCreate = (customer: CustomerEntity, status: number) => {
    setSelectedCustomer(customer);
    setCustomerMode('existing');
    setOpenStep(4);
    if (status === 200) {
      setMatchedCustomer(customer);
    }
  };

  const handleCouponValidated = (info: CouponValidationResult) => {
    if (info.valid) {
      setCoupon(info);
    } else {
      setCoupon(undefined);
    }
  };

  const handleCouponChange = (v: string) => {
    setCouponCode(v);
    if (!v.trim()) {
      setCoupon(undefined);
    }
  };

  const handleCancel = () => {
    if (isDirty) {
      requestNavigation(() => setRoute(back));
    } else {
      setRoute(back);
    }
  };

  // ── What the page says about itself ──────────────────────────────────────────
  const needed = stillNeeded(issues);
  const customerName = typesCustomer ? typedCustomerName(typedCustomer) : selectedCustomer?.name ?? '';
  const lines = [
    ...reservations.flatMap((r, i) => [
      { label: __('Service', 'minpin'), value: r.service_name || null, missing: __('Pick a service', 'minpin'), onMissing: () => askFor(`${visitKey(r, i)}.service`) },
      ...(r.employee_name || r.service_id > 0
        ? [{ label: __('Employee', 'minpin'), value: r.employee_name || null, missing: '—' }]
        : []),
      ...(r.capacity > 1 ? [{ label: __('People', 'minpin'), value: String(r.capacity), missing: '—' }] : []),
      { label: __('When', 'minpin'), value: visitWhen(r, locale), missing: __('Pick a time', 'minpin'), onMissing: () => askFor(r.service_id > 0 ? `${visitKey(r, i)}.time` : `${visitKey(r, i)}.service`) },
    ]),
    {
      label: __('Customer', 'minpin'),
      value: customerName || null,
      missing: typesCustomer ? __('Add a customer', 'minpin') : __('Pick a customer', 'minpin'),
      onMissing: () => askFor('customer'),
    },
  ];
  const priced = reservations.length > 0 && reservations.every((r) => r.price != null);
  const total = Math.max(0, reservations.reduce((sum, r) => sum + moneyToCents(r.price), 0) - moneyToCents(couponDiscount));

  const actionBar = (
    <StickyActionBar
      dirty={isDirty}
      info={(
        <span className="nb-bar">
          <span>{needed ?? <><kbd>⌘</kbd>+<kbd>Enter</kbd></>}</span>
          {priced && !hasRail && <b>{money(centsToAmount(total), reservations[0].currency ?? currency)}</b>}
        </span>
      )}
      actions={[
        { id: 'cancel', label: __('Cancel', 'minpin'), variant: 'subtle', onClick: handleCancel },
        {
          id: 'create',
          label: createBooking.isPending ? __('Processing…', 'minpin') : __('Create booking', 'minpin'),
          variant: 'primary',
          disabled: createBooking.isPending,
          onClick: () => void handleSubmit(),
        },
      ]}
    />
  );

  return (
    <div className="minpin-booking-new-view">
      <PageHeader
        title={__('New booking', 'minpin')}
        breadcrumbs={[
          { label: __('Overview', 'minpin'), to: { module: 'home' } },
          { label: __('Bookings', 'minpin'), to: back },
          { label: __('New booking', 'minpin') },
        ]}
      />

      {customerId !== undefined && !typesCustomer && (
        <AddressCustomer
          id={customerId}
          onLoad={(customer) => {
            setAddressCustomer(customer);
            setSelectedCustomer((chosen) => chosen ?? customer);
          }}
        />
      )}

      {/* Idempotency conflict banner */}
      {idempotencyConflict && (
        <div role="alert" className="minpin-idempotency-conflict-banner">
          <p>
            {__('A booking with identical details was recently submitted.', 'minpin')}
          </p>
          <button
            type="button"
            className="btn btn--outline"
            onClick={() => {
              setIdempotencyConflict(false);
              void handleSubmit();
            }}
          >
            {__('Replace', 'minpin')}
          </button>
          <button
            type="button"
            className="btn btn--subtle"
            onClick={() => setIdempotencyConflict(false)}
          >
            {__('Dismiss', 'minpin')}
          </button>
        </div>
      )}

      <div className="n2-grid">
        <div className="n2-main">
          {/* Steps 1 and 2. Server errors show on their visits (F44); editing the visits clears them. */}
          <ReservationBuilder
            onChange={(next) => {
              setReservations(next);
              setRowErrors((prev) => (prev.size === 0 ? prev : new Map()));
            }}
            rowErrors={rowErrors}
            openStep={openStep}
            onOpenStep={setOpenStep}
            missing={missing && askedIssue && askedIssue.id !== 'customer' ? {
              ...missing,
              visit: Math.max(0, reservations.findIndex((r, i) => askedIssue.id.startsWith(`${visitKey(r, i)}.`))),
              step: askedIssue.id.endsWith('.service') ? 1 : 2,
            } : null}
            wish={wish}
          />

          <StepCard
            number={3}
            title={__('Customer', 'minpin')}
            hint={customerName || (typesCustomer ? __('Who is coming and how to reach them', 'minpin') : __('Find someone or add a new one', 'minpin'))}
            done={typesCustomer ? typedCustomerNeed(typedCustomer) === null : selectedCustomer !== undefined}
            open={openStep === 3}
            onOpen={() => setOpenStep(3)}
            needs={askedIssue?.id === 'customer' ? missing : null}
          >
            {typesCustomer ? (
              <TypedCustomerFields value={typedCustomer} onChange={setTypedCustomer} />
            ) : (
              <>
                <CustomerMatchBanner customer={matchedCustomer} onDismiss={() => setMatchedCustomer(undefined)} />
                {selectedCustomer ? (
                  <div className="nb-chosen">
                    <Avatar name={selectedCustomer.name} />
                    <span className="nb-visit__text">
                      <b>{selectedCustomer.name}</b>
                      <small>{[selectedCustomer.email, shownPhone(selectedCustomer)].filter(Boolean).join(', ')}</small>
                    </span>
                    <Button
                      variant="outline"
                      size="control"
                      aria-label={__('Change customer', 'minpin')}
                      onClick={() => {
                        setSelectedCustomer(undefined);
                        setMatchedCustomer(undefined);
                      }}
                    >
                      {__('Change', 'minpin')}
                    </Button>
                  </div>
                ) : (
                  <>
                    <CustomerTypeahead
                      value={selectedCustomer}
                      onSelect={(c) => {
                        setSelectedCustomer(c);
                        setCustomerMode('existing');
                        setOpenStep(4);
                      }}
                      onCreateNew={() => setCustomerMode('new')}
                    />
                    <button
                      type="button"
                      className="nb-more"
                      aria-expanded={customerMode === 'new' ? 'true' : 'false'}
                      onClick={() => setCustomerMode((mode) => (mode === 'new' ? 'existing' : 'new'))}
                    >
                      <IconChevronRight size={16} />
                      {__('New customer', 'minpin')}
                    </button>
                    {customerMode === 'new' && (
                      <InlineCreatePopover onCreate={handleCustomerCreate} onCancel={() => setCustomerMode('existing')} />
                    )}
                  </>
                )}
              </>
            )}
          </StepCard>

          <StepCard
            number={4}
            title={__('Details', 'minpin')}
            hint={__('Coupon, status, notes. All optional.', 'minpin')}
            open={openStep === 4}
            onOpen={() => setOpenStep(4)}
          >
            <div className="nb-details">
              <CouponField
                value={couponCode}
                onChange={handleCouponChange}
                onValidated={handleCouponValidated}
                checkedFor={JSON.stringify(couponVisits)}
                onApplyValidate={(code) => validateCoupon(code, couponVisits)}
              />
              <div className="nb-status">
                <span className="field__label" id="nb-status-label">{__('Status', 'minpin')}</span>
                <ChipGroup
                  ariaLabel={__('Booking status', 'minpin')}
                  activeId={status}
                  onSelect={(id) => setStatus(id as NewBookingStatus)}
                  items={[
                    { id: 'confirmed', label: BOOKING_STATUS_META.confirmed.label },
                    { id: 'pending', label: BOOKING_STATUS_META.pending.label },
                  ]}
                />
                <p className="nb-note nb-note--left">
                  {confirmationMode === 'auto'
                    ? __('New bookings start as Confirmed because bookings are confirmed immediately (Settings › Booking).', 'minpin')
                    : confirmationMode === 'manual'
                      ? __('New bookings start as Pending because you confirm bookings manually (Settings › Booking).', 'minpin')
                      : __('New bookings start as Pending. Check how bookings are confirmed in Settings › Booking.', 'minpin')}
                </p>
              </div>
              {questions.length > 0 && (
                <AddonFields
                  fields={questions}
                  answers={answers}
                  errors={answerErrors}
                  onAnswer={handleAnswer}
                />
              )}
              <BookingNotesFields value={notes} onChange={setNotes} />
            </div>
          </StepCard>
        </div>

        <aside className="n2-rail nb-rail" aria-label={__('Summary', 'minpin')}>
          <h2 className="nb-step__title">{__('Summary', 'minpin')}</h2>
          <BookingSummary
            lines={lines}
            reservations={reservations}
            currency={reservations[0]?.currency ?? currency}
            couponDiscount={couponDiscount}
            reservationsCount={reservations.length > 1 ? reservations.length : undefined}
          />
          {hasRail && actionBar}
        </aside>
      </div>

      {!hasRail && <PageFooter>{actionBar}</PageFooter>}

      <ConfirmDialog
        isOpen={breakToConfirm !== null}
        title={__('Book during a break?', 'minpin')}
        message={breakToConfirm ? breakConfirmMessage(breakToConfirm) : ''}
        confirmLabel={__('Book anyway', 'minpin')}
        cancelLabel={__('Cancel', 'minpin')}
        onConfirm={() => {
          setBreakToConfirm(null);
          void handleSubmit({ confirmBreakOverlap: true });
        }}
        onCancel={() => {
          // Declining keeps the form; the row says which reservation hits the break.
          if (breakToConfirm) setRowErrors(reservationRowErrors(breakToConfirm));
          setBreakToConfirm(null);
        }}
      />
    </div>
  );
}
