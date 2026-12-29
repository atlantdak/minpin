// kpiTiles.ts — the number tiles of the Overview: which there are, and the one line under each number.
// Pure, so the wording is tested without rendering.
import { __, _n, sprintf } from '@wordpress/i18n';
import type { AppRoutePatch } from '@core/routing/AppRoute';
import type { OverviewData } from '@core/schemas/overview.schema';
import { SCHEDULED_STATUSES, TO_CONFIRM_STATUSES } from '@web/features/bookings/filters/bookingPresets';
import { formatMinutes } from '@web/features/bookings/bookingRowFormat';

export interface KpiTile {
  id: string;
  label: string;
  value: string;
  note?: string;
  tone: 'up' | 'down' | 'warn' | 'plain';
  trend?: number[];
  /**
   * The list behind the number, only where it holds exactly the records counted. Tiles with it
   * need somebody's attention and stand together; a sum or a share has no list, so no link.
   */
  to?: AppRoutePatch;
}

type Note = Pick<KpiTile, 'note' | 'tone'>;

/** This week against the one before, in words. Percent only when there is something to divide by. */
export function weekChange(now: number, before: number): Note {
  if (now === before) return { note: __('Same as the week before', 'minpin'), tone: 'plain' };
  if (before <= 0) return { note: __('Nothing the week before', 'minpin'), tone: 'plain' };
  const percent = Math.round((Math.abs(now - before) / before) * 100);
  if (percent === 0) return { note: __('About the same as the week before', 'minpin'), tone: 'plain' };
  return now > before
    ? { note: sprintf(/* translators: %d: percent. */ __('%d%% up on the week before', 'minpin'), percent), tone: 'up' }
    : { note: sprintf(/* translators: %d: percent. */ __('%d%% down on the week before', 'minpin'), percent), tone: 'down' };
}

/** "40 min", "5 h", "3 days": how long, without false precision. */
export function waited(sinceIso: string, now: number): string {
  const minutes = Math.max(1, Math.floor((now - Date.parse(sinceIso)) / 60_000));
  if (minutes < 60) return formatMinutes(minutes);
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return formatMinutes(hours * 60);
  const days = Math.floor(hours / 24);
  return sprintf(/* translators: %d: number of days. */ _n('%d day', '%d days', days, 'minpin'), days);
}

const bookings = (params: Record<string, string>): AppRoutePatch => ({ module: 'bookings', view: 'list', params });

const hours = (minutes: number): string => String(Math.round((minutes / 60) * 10) / 10);

export function buildKpiTiles(data: OverviewData, now: number = Date.now()): KpiTile[] {
  const { board, revenue7d } = data;
  const tiles: KpiTile[] = data.kpis.map((kpi) => {
    const tile: KpiTile = {
      id: kpi.id,
      label: kpi.label,
      value: kpi.value,
      note: kpi.delta?.text,
      tone: kpi.delta?.kind === 'up' ? 'up' : kpi.delta?.kind === 'down' ? 'down' : 'plain',
    };
    if (kpi.id === 'bookings-today') tile.to = bookings({ when: 'today', status: SCHEDULED_STATUSES.join(',') });
    if (kpi.id === 'pending') {
      // The same words as the tab of the list it opens.
      tile.label = __('To confirm', 'minpin');
      tile.to = bookings({ status: TO_CONFIRM_STATUSES.join(',') });
    }
    if (!board) return tile;
    if (kpi.id === 'bookings-today') {
      // Visits that took place yesterday are counted there; the server's own delta leaves the
      // completed ones out, so a finished yesterday always looked empty.
      const yesterday = board.visits_by_day.at(-2)?.visits ?? 0;
      return {
        ...tile,
        tone: 'plain',
        note: sprintf(/* translators: %d: number of visits. */ _n('%d visit yesterday', '%d visits yesterday', yesterday, 'minpin'), yesterday),
        trend: board.visits_by_day.map((d) => d.visits),
      };
    }
    if (kpi.id === 'revenue-7d' && revenue7d && board.revenue_previous7d !== null) {
      const total = revenue7d.reduce((sum, p) => sum + p.revenue, 0);
      return { ...tile, ...weekChange(total, board.revenue_previous7d), trend: revenue7d.map((p) => p.revenue) };
    }
    if (kpi.id === 'pending') {
      return board.pending_since
        ? { ...tile, tone: 'warn', note: sprintf(/* translators: %s: how long, e.g. "40 min". */ __('Oldest has waited %s', 'minpin'), waited(board.pending_since, now)) }
        : { ...tile, tone: 'plain', note: __('Nothing to confirm', 'minpin') };
    }
    return tile;
  });

  if (board?.to_collect) {
    const { bookings: count, amount } = board.to_collect;
    tiles.push({
      id: 'to-collect',
      label: __('To collect today', 'minpin'),
      value: amount,
      note: count > 0
        ? sprintf(/* translators: %d: number of bookings. */ _n('%d booking not paid in full', '%d bookings not paid in full', count, 'minpin'), count)
        : __('Everything is paid', 'minpin'),
      tone: count > 0 ? 'warn' : 'plain',
      // Free bookings count as unpaid in the list; the amount leaves them out.
      to: bookings({ when: 'today', status: 'confirmed,on-hold,completed', payment_status: 'unpaid,partial', min_total: '0.01' }),
    });
  }
  if (board?.missed7d) {
    const { cancelled, no_show: missed } = board.missed7d;
    tiles.push({
      id: 'missed',
      label: __('Cancelled and no-shows (7d)', 'minpin'),
      value: String(cancelled + missed),
      note: sprintf(/* translators: 1: number of cancelled bookings, 2: number of bookings whose customer did not come. */ __('%1$d cancelled, %2$d no-show', 'minpin'), cancelled, missed),
      tone: 'plain',
      to: bookings({ slot_from: board.visits_by_day[0].date, slot_to: board.date, status: 'cancelled,no-show' }),
    });
  }
  if (board && board.booked_minutes !== null && board.working_minutes) {
    tiles.push({
      id: 'booked-time',
      label: __('Booked time today', 'minpin'),
      value: `${Math.round((board.booked_minutes / board.working_minutes) * 100)}%`,
      note: sprintf(/* translators: 1: booked hours, 2: working hours. */ __('%1$s of %2$s working hours', 'minpin'), hours(board.booked_minutes), hours(board.working_minutes)),
      tone: 'plain',
    });
  }
  if (board?.new_customers) {
    tiles.push({
      id: 'new-customers',
      label: __('New customers (7d)', 'minpin'),
      value: String(board.new_customers.count),
      ...weekChange(board.new_customers.count, board.new_customers.previous),
    });
  }
  return tiles;
}
