// exportBookings.ts — the bookings of the current filters as one CSV file.
import type { RestClient } from '@core/api/restClient';
import { exportCsv, type CsvFile } from '@core/csv/exportCsv';
import { buildBookingQueryString } from './buildQuery';
import type { BookingFilterParams } from './descriptor';

/** `params` are the list's request params; its page, page size and sort don't apply to a file. */
export async function exportBookingsCsv(client: Pick<RestClient, 'get'>, params: BookingFilterParams, signal?: AbortSignal): Promise<CsvFile> {
  const { page: _page, per_page: _perPage, orderby: _orderby, order: _order, ...filters } = params;
  return exportCsv(client, '/bookings/export', buildBookingQueryString(filters), signal);
}
