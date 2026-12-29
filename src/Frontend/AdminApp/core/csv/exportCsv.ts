// exportCsv.ts — a list of the server as one CSV file.
//
// GET …/export answers in portions cut by record id. The file is offered only once every portion
// has arrived: a failed one rejects the whole export, so a half-filled file is never saved.
import type { RestClient } from '@core/api/restClient';

interface ExportPortion {
  csv: string;
  count: number;
  /** Where the next portion starts; null at the end of the file. */
  next_cursor: number | null;
}

export interface CsvFile {
  /** Text of the file in order; the first part starts with the byte order mark. */
  parts: string[];
  count: number;
}

function isPortion(value: unknown): value is ExportPortion {
  if (typeof value !== 'object' || value === null) return false;
  const { csv, count, next_cursor: next } = value as Record<string, unknown>;
  return typeof csv === 'string' && typeof count === 'number' && (next === null || typeof next === 'number');
}

/** `path` is the export route, `query` the filters of the list without the leading "?". */
export async function exportCsv(client: Pick<RestClient, 'get'>, path: string, query: string, signal?: AbortSignal): Promise<CsvFile> {
  const parts: string[] = [];
  let count = 0;
  let cursor: number | null = null;
  do {
    const search: string = [query, cursor === null ? '' : `cursor=${cursor}`].filter(Boolean).join('&');
    const portion: unknown = await client.get<unknown>(`${path}${search ? `?${search}` : ''}`, signal);
    signal?.throwIfAborted();
    if (!isPortion(portion)) throw new Error(`Unexpected answer from ${path}.`);
    if (portion.next_cursor !== null && cursor !== null && portion.next_cursor >= cursor) {
      throw new Error(`${path} does not move forward.`);
    }
    parts.push(portion.csv);
    count += portion.count;
    cursor = portion.next_cursor;
  } while (cursor !== null);

  return { parts, count };
}
