/**
 * Context provided to handleApiError() describing what action triggered the error.
 * Used for telemetry and to select inline vs toast error placement.
 */
export interface ApiErrorContext {
  /** e.g. 'booking', 'refund', 'reservation', 'customer' */
  resource: string;
  /** e.g. 'create', 'update', 'transition', 'delete' */
  action: string;
  /** Reservation id or row index for inline errors on a specific row */
  row_ref?: string | number;
}

/**
 * UI reaction to an API error per spec §6.2 reaction table.
 *
 * - toast-error:             Display an error toast at top of screen.
 * - inline-error:            Display error inline within the field/row.
 * - banner:                  Display a persistent banner in the pane.
 * - retry:                   Disable action button + show countdown (429 / Retry-After).
 * - refresh-allowed-actions: Silently refetch booking and re-render FSM action bar.
 */
export type Reaction =
  | 'toast-error'
  | 'inline-error'
  | 'banner'
  | 'retry'
  | 'refresh-allowed-actions';

/**
 * Structured result returned by handleApiError().
 * Consumers use `reaction` to decide display behavior and `data` for additional context
 * (e.g. remaining refund amount, allowed FSM transitions, conflict slot list).
 */
export interface ApiErrorResult {
  /** minpin_* error code, or 'unknown' for unrecognized errors */
  kind: string;
  /** UI reaction from the reaction table (§6.2) */
  reaction: Reaction;
  /** Human-readable message from the API envelope */
  message?: string;
  /** Additional data from the API envelope (e.g. { remaining: '30.00' }) */
  data?: Record<string, unknown>;
}
