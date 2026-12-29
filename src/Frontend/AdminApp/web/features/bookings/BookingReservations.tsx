// src/Frontend/AdminApp/web/features/bookings/BookingReservations.tsx
//
// The reservations of the booking page (Bookings round 2, Task 1). Saved reservations are read-only
// rows; one of them — or a new one — is changed at a time in ReservationEditor, and pressing its
// primary button saves the booking at once (PUT /bookings/{id}). There is no page-level save bar.
//
// A failed save keeps the editor open with the message of the row being saved (F44, D18); a break
// the admin may book into is asked about first and re-sent with confirm_break_overlap.
//
// The editor and the remove question follow a reservation BY ID, never by row number: the booking can
// be refetched while either is open (a focus refetch, another admin), and a row number would then
// point at a different reservation. Every write is built from the booking as it is at that moment.

import React, { useEffect, useRef, useState } from 'react';
import type { BookingEntity, ReservationEntity } from '@core/schemas/booking.schema';
import { useUpdateBooking } from '@/features/bookings/useUpdateBooking';
import { reservationTimeZone, withReservationGmt } from '@/features/bookings/reservationDraftToDto';
import { parseBookingWriteError, type BookingWriteError } from '@/features/bookings/bookingWriteErrors';
import { handleApiError } from '@core/errors/handleApiError';
import type { ApiError } from '@core/api/restClient';
import { centsToAmount, parseMoneyToCents } from '@core/format/money';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useDirtyNavigation } from '@web/providers/DirtyNavigationContext';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { Button } from '@web/components/ui/Button';
import { useMoneyFormatter } from '@web/components/ui/MoneyDisplay';
import { IconEdit2, IconMapPin, IconPlus, IconTag, IconTrash2, IconUsers } from '@web/components/ui/Icons';
import { breakConfirmMessage, reservationRowErrors, slotBusyMessage } from './bookingWriteErrorMessages';
import { formatMinutes, reservationMinutes } from './bookingRowFormat';
import { formatReservationDate } from './reservationFormat';
import { peopleText } from './PeopleField';
import { ReservationEditor, type ReservationEditorDraft } from './ReservationEditor';
import { __, sprintf } from '@wordpress/i18n';
import { wallClock, wallRange } from '@core/time/siteClock';

interface Props {
  booking: BookingEntity;
  siteTimeZone: string;
  locale: string;
  /** The viewer may not change bookings: the rows alone, no Edit / Remove / Add. */
  readOnly?: boolean;
}

type Row = ReservationEntity | ReservationEditorDraft;

type WriteKind = 'add' | 'update' | 'remove';

/** What the open editor works on: a new reservation, or a saved one named by its id. */
type Target = 'new' | { id: number };

/** One PUT: the reservations it carries, the row the admin was saving, and what it was built from. */
interface PendingWrite {
  rows: Row[];
  rowIndex: number;
  kind: 'add' | 'update';
  target: Target;
  draft: ReservationEditorDraft;
}

/** The row to highlight once the refetched booking arrives. */
type FlashWatch =
  | { kind: 'updated'; id: number; before: unknown }
  | { kind: 'added'; knownIds: number[] };

type ReservationError = Extract<BookingWriteError, { kind: 'reservation_unavailable' | 'reservation_in_break' }>;
type BreakError = Extract<BookingWriteError, { kind: 'reservation_in_break' }>;

/** How long a just-saved row keeps its highlight (the CSS fade is 1.8s). */
const FLASH_MS = 1900;

/** The message for the row being saved; when none maps to it, the first one. */
function reservationMessage(error: ReservationError, rows: ReadonlyArray<{ id?: number | null }>, rowIndex: number | null): string {
  const messages = reservationRowErrors(error, rows);
  const own = rowIndex !== null ? messages.get(rowIndex) : undefined;
  const first = [...messages.entries()].sort(([a], [b]) => a - b)[0]?.[1];
  return (own ?? first)?.message ?? __('This time is no longer available.', 'minpin');
}

/** What the admin reads when a booking write fails. */
function writeErrorMessage(err: unknown, rows: ReadonlyArray<{ id?: number | null }>, rowIndex: number | null): string {
  const writeError = parseBookingWriteError(err);
  if (writeError.kind === 'reservation_in_break' || writeError.kind === 'reservation_unavailable') {
    return reservationMessage(writeError, rows, rowIndex);
  }
  if (writeError.kind === 'slot_busy') return slotBusyMessage();
  // DST / time-zone codes and anything else: the server's message.
  const apiError = (typeof err === 'object' && err !== null ? err : { code: '', message: '' }) as ApiError;
  const result = handleApiError(apiError, { resource: 'booking', action: 'update' });
  return result.message || __('Failed to update booking', 'minpin');
}

/**
 * A saved reservation with the editor's draft on top, keeping its id. Its instants stay while date,
 * times and zone are unchanged — the zone compared as the one its times are shown in, so a reservation
 * without its own zone still matches the site-zone draft; otherwise they are the picked slot's, or none
 * so the typed wall time is converted (withReservationGmt).
 */
function mergeEdit(saved: ReservationEntity, draft: ReservationEditorDraft, siteTimeZone: string): Row {
  const sameSlot = draft.date === saved.date
    && draft.start_time === saved.start_time.slice(0, 5)
    && draft.end_time === saved.end_time.slice(0, 5)
    && draft.timezone === reservationTimeZone(saved, siteTimeZone);
  return {
    ...saved,
    ...draft,
    id: saved.id,
    start_gmt: sameSlot ? saved.start_gmt : draft.start_gmt,
    end_gmt: sameSlot ? saved.end_gmt : draft.end_gmt,
  };
}

export function BookingReservations({ booking, siteTimeZone, locale, readOnly = false }: Props) {
  const reservations = booking.reservations;
  // The nested schema types timezone_source loosely; the API sends the same objects as ReservationEntity.
  const saved = (reservations ?? []) as unknown as ReservationEntity[];
  const updateMutation = useUpdateBooking(booking.id);
  const { addNotice } = useAppNotices();
  const money = useMoneyFormatter();

  const [editing, setEditing] = useState<Target | null>(null);
  const [editorKey, setEditorKey] = useState(0);
  const [editorDirty, setEditorDirty] = useState(false);
  const [editorError, setEditorError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [flashId, setFlashId] = useState<number | null>(null);
  const [removeId, setRemoveId] = useState<number | null>(null);
  const [breakWrite, setBreakWrite] = useState<{ error: BreakError; write: PendingWrite } | null>(null);
  const [showDiscard, setShowDiscard] = useState(false);

  const editingId = editing !== null && editing !== 'new' ? editing.id : null;
  const editingIndex = editingId !== null ? saved.findIndex((r) => r.id === editingId) : -1;
  const toRemove = removeId !== null ? saved.find((r) => r.id === removeId) : undefined;

  // A refetch that dropped the reservation being edited or removed closes its editor or question,
  // instead of letting them act on whichever reservation now stands in its place.
  useEffect(() => {
    if (editingId !== null && editingIndex === -1) {
      closeEditor();
      setBreakWrite(null);
    }
    if (removeId !== null && toRemove === undefined) setRemoveId(null);
  }, [editingId, editingIndex, removeId, toRemove]);

  // ── Highlight of the saved row ───────────────────────────────────────────
  // useUpdateBooking resolves before the booking is refetched, so the highlight waits for the
  // refetched reservations: the updated row (a new reservations list holding its id) or the added one
  // (an id the booking did not have before the save). It never lights up the stale row.
  const flashWatch = useRef<FlashWatch | null>(null);
  const flashTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  useEffect(() => () => {
    if (flashTimer.current) clearTimeout(flashTimer.current);
  }, []);
  useEffect(() => {
    const watch = flashWatch.current;
    if (!watch) return;
    const ids = saved.map((r) => r.id);
    const id = watch.kind === 'updated'
      ? (reservations !== watch.before && ids.includes(watch.id) ? watch.id : undefined)
      : ids.find((candidate) => !watch.knownIds.includes(candidate));
    if (id === undefined) return;
    flashWatch.current = null;
    setFlashId(id);
    if (flashTimer.current) clearTimeout(flashTimer.current);
    flashTimer.current = setTimeout(() => setFlashId(null), FLASH_MS);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [reservations]);

  // ── Leaving with an unsaved reservation ──────────────────────────────────
  const { registerGuard, setDirty } = useDirtyNavigation();
  const unsaved = editing !== null && editorDirty;
  const unsavedRef = useRef(unsaved);
  unsavedRef.current = unsaved;
  const guardResolveRef = useRef<((ok: boolean) => void) | null>(null);

  useEffect(() => {
    const unregister = registerGuard((): Promise<boolean> => {
      if (!unsavedRef.current) return Promise.resolve(true);
      return new Promise<boolean>((resolve) => {
        guardResolveRef.current = resolve;
        setShowDiscard(true);
      });
    });
    return unregister;
  }, [registerGuard]);

  // Browser-level guard (tab close / refresh / hard external navigation).
  useEffect(() => {
    setDirty(unsaved);
    return () => setDirty(false);
  }, [unsaved, setDirty]);

  function resolveGuard(ok: boolean) {
    const resolve = guardResolveRef.current;
    guardResolveRef.current = null;
    resolve?.(ok);
  }

  // ── Editor ───────────────────────────────────────────────────────────────
  function openEditor(target: Target) {
    if (editing !== null) return;
    setEditing(target);
    setEditorDirty(false);
    setEditorError(null);
    setEditorKey((key) => key + 1);
  }

  function closeEditor() {
    setEditing(null);
    setEditorDirty(false);
    setEditorError(null);
  }

  function successMessage(kind: WriteKind, response: unknown): string {
    // PUT /bookings/{id} answers with the write pipeline's short booking (no customer snapshot,
    // reservations without dates), which the full entity schema rejects — so read only the total.
    const answeredTotal = (response as { totals?: { total?: unknown } } | null)?.totals?.total;
    const total = typeof answeredTotal === 'string' && answeredTotal !== '' ? money(answeredTotal, booking.currency) : null;
    switch (kind) {
      case 'add':
        return total !== null
          ? sprintf(__('Visit added. Total is now %s.', 'minpin'), total)
          : __('Visit added.', 'minpin');
      case 'update':
        return total !== null
          ? sprintf(__('Visit updated. Total is now %s.', 'minpin'), total)
          : __('Visit updated.', 'minpin');
      default:
        return total !== null
          ? sprintf(__('Visit removed. Total is now %s.', 'minpin'), total)
          : __('Visit removed.', 'minpin');
    }
  }

  /**
   * The PUT for a draft, built from the reservations as they are now. Null when the reservation being
   * edited is no longer in the booking.
   *
   * @throws RangeError when a typed time does not exist in the row's time zone.
   */
  function buildWrite(target: Target, draft: ReservationEditorDraft): PendingWrite | null {
    const rowIndex = target === 'new' ? saved.length : saved.findIndex((r) => r.id === target.id);
    if (rowIndex < 0) return null;
    const combined: Row[] = target === 'new'
      ? [...saved, draft]
      : saved.map((row, index) => (index === rowIndex ? mergeEdit(row, draft, siteTimeZone) : row));
    return {
      rows: combined.map((row) => withReservationGmt(row, siteTimeZone)),
      rowIndex,
      kind: target === 'new' ? 'add' : 'update',
      target,
      draft,
    };
  }

  async function send(write: PendingWrite, confirmBreakOverlap = false) {
    setBusy(true);
    setEditorError(null);
    try {
      const response = await updateMutation.mutateAsync({
        reservations: write.rows,
        ...(confirmBreakOverlap ? { confirm_break_overlap: true } : {}),
      });
      setBusy(false);
      closeEditor();
      flashWatch.current = write.target === 'new'
        ? { kind: 'added', knownIds: saved.map((r) => r.id) }
        : { kind: 'updated', id: write.target.id, before: reservations };
      addNotice({ status: 'success', content: successMessage(write.kind, response) });
    } catch (err) {
      setBusy(false);
      const writeError = parseBookingWriteError(err);
      if (writeError.kind === 'reservation_in_break' && writeError.canOverride && !confirmBreakOverlap) {
        setBreakWrite({ error: writeError, write });
        return;
      }
      setEditorError(writeErrorMessage(err, write.rows, write.rowIndex));
    }
  }

  function submit(target: Target, draft: ReservationEditorDraft, confirmBreakOverlap = false) {
    let write: PendingWrite | null;
    try {
      write = buildWrite(target, draft);
    } catch (err) {
      if (!(err instanceof RangeError)) throw err;
      setEditorError(__('A manual time does not exist in the selected time zone (the clocks change at that hour). Choose another time.', 'minpin'));
      return;
    }
    if (write === null) {
      closeEditor();
      return;
    }
    void send(write, confirmBreakOverlap);
  }

  function handleSave(draft: ReservationEditorDraft) {
    if (editing !== null) submit(editing, draft);
  }

  // ── Removing ─────────────────────────────────────────────────────────────
  async function handleRemove(id: number) {
    setRemoveId(null);
    if (!saved.some((r) => r.id === id)) return;
    const rows = saved.filter((r) => r.id !== id);
    setBusy(true);
    try {
      const response = await updateMutation.mutateAsync({ reservations: rows });
      addNotice({ status: 'success', content: successMessage('remove', response) });
    } catch (err) {
      addNotice({ status: 'error', content: writeErrorMessage(err, rows, null) });
    } finally {
      setBusy(false);
    }
  }

  function removeMessage(r: ReservationEntity): string {
    const parts = [
      sprintf(
        __('%1$s on %2$s at %3$s will be removed from booking #%4$d.', 'minpin'),
        r.service_name || `#${r.service_id}`,
        formatReservationDate(r.date, locale),
        wallClock(r.start_time),
        booking.id,
      ),
    ];
    const totalCents = parseMoneyToCents(booking.totals?.total);
    const priceCents = parseMoneyToCents(r.price);
    if (parseMoneyToCents(booking.totals?.discount)) {
      // How the discount spreads over the rest is the server's to say.
      parts.push(__('The total and the discount are worked out again for the visits that stay.', 'minpin'));
    } else if (totalCents !== null && priceCents !== null) {
      parts.push(sprintf(
        __('The total changes from %1$s to %2$s.', 'minpin'),
        money(centsToAmount(totalCents), booking.currency),
        money(centsToAmount(totalCents - priceCents), booking.currency),
      ));
    }
    parts.push(__('Payments stay as they are.', 'minpin'));
    return parts.join(' ');
  }

  // ── Render ───────────────────────────────────────────────────────────────
  const locked = editing !== null || busy;
  const lockTitle = editing !== null ? __('Finish the open visit first', 'minpin') : undefined;

  const editor = editing === 'new' || editingIndex >= 0 ? (
    <ReservationEditor
      key={editorKey}
      mode={editing === 'new' ? 'new' : 'edit'}
      bookingId={booking.id}
      initial={editingIndex >= 0 ? saved[editingIndex] : undefined}
      currency={booking.currency}
      siteTimeZone={siteTimeZone}
      saving={busy}
      error={editorError}
      onCancel={closeEditor}
      onSave={handleSave}
      onDirtyChange={setEditorDirty}
    />
  ) : null;

  return (
    <>
      <div className="res-list" data-testid="booking-reservations">
        {saved.map((r, index) => {
          if (r.id === editingId) return <React.Fragment key={r.id}>{editor}</React.Fragment>;
          const minutes = reservationMinutes(r);
          const timeLine = [wallRange(r.start_time, r.end_time), minutes !== null ? formatMinutes(minutes) : null, reservationTimeZone(r, siteTimeZone)]
            .filter(Boolean)
            .join(' · ');
          return (
            <div key={r.id} className={`res-row${flashId === r.id ? ' is-new' : ''}`} data-testid="reservation-row">
              <div className="res-row__hd">
                <div className="res-row__when">
                  <div className="res-row__date">{formatReservationDate(r.date, locale)}</div>
                  <div className="res-row__time">{timeLine}</div>
                </div>
                {!readOnly && (
                  <div className="res-row__actions">
                    <Button
                      variant="ghost"
                      size="sm"
                      className="res-row__act"
                      disabled={locked}
                      title={lockTitle}
                      aria-label={sprintf(__('Edit visit %d', 'minpin'), index + 1)}
                      onClick={() => openEditor({ id: r.id })}
                    >
                      <IconEdit2 size={14} />
                      {__('Edit visit', 'minpin')}
                    </Button>
                    {saved.length > 1 && (
                      <Button
                        variant="ghost"
                        size="sm"
                        iconOnly
                        className="res-row__act res-row__act--icon"
                        disabled={locked}
                        title={lockTitle}
                        aria-label={sprintf(__('Remove visit %d', 'minpin'), index + 1)}
                        onClick={() => setRemoveId(r.id)}
                      >
                        <IconTrash2 size={16} />
                      </Button>
                    )}
                  </div>
                )}
              </div>
              <dl className="res-row__meta">
                <div className="res-row__meta-item">
                  <dt>{__('Service', 'minpin')}</dt>
                  <dd>
                    <IconTag size={18} />
                    <span>
                      <b>{r.service_id > 0 ? r.service_name || `#${r.service_id}` : '—'}</b>
                      <small>{[minutes !== null ? formatMinutes(minutes) : null, r.capacity > 1 ? peopleText(r.capacity) : null, money(r.price, r.currency || booking.currency)].filter(Boolean).join(', ')}</small>
                    </span>
                  </dd>
                </div>
                <div className="res-row__meta-item">
                  <dt>{__('Employee', 'minpin')}</dt>
                  <dd>
                    <IconUsers size={18} />
                    <span>
                      <b>{r.employee_id ? r.employee_name || `#${r.employee_id}` : '—'}</b>
                      <small aria-hidden="true">{__('Employee', 'minpin')}</small>
                    </span>
                  </dd>
                </div>
                <div className="res-row__meta-item">
                  <dt>{__('Location', 'minpin')}</dt>
                  <dd>
                    <IconMapPin size={18} />
                    <span>
                      <b>{r.location_id ? r.location_name || `#${r.location_id}` : '—'}</b>
                      <small aria-hidden="true">{__('Location', 'minpin')}</small>
                    </span>
                  </dd>
                </div>
              </dl>
            </div>
          );
        })}

        {!readOnly && (editing === 'new' ? editor : (
          <button
            type="button"
            className="res-add"
            disabled={locked}
            title={lockTitle}
            onClick={() => openEditor('new')}
          >
            <IconPlus size={17} />
            {saved.length === 0 ? __('Add a visit', 'minpin') : __('Add another visit', 'minpin')}
          </button>
        ))}
      </div>

      <ConfirmDialog
        isOpen={breakWrite !== null}
        title={__('Book during a break?', 'minpin')}
        message={breakWrite ? breakConfirmMessage(breakWrite.error) : ''}
        confirmLabel={__('Book anyway', 'minpin')}
        cancelLabel={__('Cancel', 'minpin')}
        onConfirm={() => {
          const pending = breakWrite;
          setBreakWrite(null);
          // Rebuilt from the current booking: a refetch since the first attempt is not overwritten.
          if (pending) submit(pending.write.target, pending.write.draft, true);
        }}
        onCancel={() => {
          const pending = breakWrite;
          setBreakWrite(null);
          if (pending) setEditorError(reservationMessage(pending.error, pending.write.rows, pending.write.rowIndex));
        }}
      />

      <ConfirmDialog
        isOpen={toRemove !== undefined}
        destructive
        warning={null}
        title={__('Remove this visit?', 'minpin')}
        message={toRemove ? removeMessage(toRemove) : ''}
        confirmLabel={__('Remove visit', 'minpin')}
        cancelLabel={__('Keep it', 'minpin')}
        onConfirm={() => {
          if (removeId !== null) void handleRemove(removeId);
        }}
        onCancel={() => setRemoveId(null)}
      />

      <ConfirmDialog
        isOpen={showDiscard}
        title={__('Discard this visit?', 'minpin')}
        message={__('You haven’t saved the visit you’re editing. Discard it and leave?', 'minpin')}
        confirmLabel={__('Discard', 'minpin')}
        cancelLabel={__('Keep editing', 'minpin')}
        onConfirm={() => {
          setShowDiscard(false);
          closeEditor();
          // The app-wide guard (sidebar/breadcrumb Link) navigates by itself once resolved.
          resolveGuard(true);
        }}
        onCancel={() => {
          setShowDiscard(false);
          resolveGuard(false);
        }}
      />
    </>
  );
}
