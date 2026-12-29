// The log of a settings section, e.g. what became of the text messages.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { ApiError } from '@core/api/restClient';
import { useSectionLog } from '@core/queries/useSectionLog';
import type { LogCell, LogRow, SettingLog } from '@core/schemas/settings.schema';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { EntityListView } from '@web/components/patterns/EntityListView';
import { Badge } from '@web/components/ui/Badge';
import { useRestClient } from '@web/providers/RestClientProvider';
import { Link } from '@web/router/Link';

function Cell({ cell }: { cell: LogCell | undefined }) {
  if (!cell?.text) return <>—</>;
  const { text, tone, note, link, booking_id: bookingId, employee_id: employeeId } = cell;
  const main = bookingId ? (
    <Link to={{ module: 'bookings', view: 'detail', entityId: bookingId }} className="cat-link">{text}</Link>
  ) : employeeId ? (
    <Link to={{ module: 'employees', view: 'edit', entityId: employeeId }} className="cat-link">{text}</Link>
  ) : tone ? <Badge tone={tone}>{text}</Badge> : text;
  return (
    <>
      {main}
      {note || link ? (
        <div className="elv__row-sub set-log__note">
          {note}{' '}
          {link ? <a className="cat-link set-log__link" href={link.url} target="_blank" rel="noopener noreferrer">{link.label}</a> : null}
        </div>
      ) : null}
    </>
  );
}

export function SectionLog({ log }: { log: SettingLog }) {
  const [page, setPage] = React.useState(1);
  const { data, isLoading, isError, error, refetch } = useSectionLog(useRestClient(), log.path, page);

  if (isError) {
    return (
      <ErrorState
        title={__('The log could not be loaded.', 'minpin')}
        message={error instanceof ApiError ? error.message : undefined}
        onRetry={() => void refetch()}
      />
    );
  }

  const rows: LogRow[] = data?.rows ?? [];
  const totalPages = data?.totalPages ?? 1;
  const [[leadKey, leadLabel], ...rest] = Object.entries(log.columns);

  return (
    <div className="set-log">
      <EntityListView<LogRow>
        rows={rows}
        total={rows.length}
        isLoading={isLoading}
        leadLabel={leadLabel}
        lead={(row) => ({ title: <Cell cell={row.cells[leadKey]} /> })}
        columns={rest.map(([key, label]) => ({
          key,
          label,
          render: (row) => <Cell cell={row.cells[key]} />,
          // A note needs the whole width of a card.
          card: rows.some((row) => row.cells[key]?.note) ? 'wide' as const : undefined,
        }))}
        emptyState={<EmptyState pose="flat" title={log.empty} />}
        pagination={{ page: Math.min(page, totalPages), pageSize: rows.length, totalPages, onChange: setPage }}
      />
    </div>
  );
}
