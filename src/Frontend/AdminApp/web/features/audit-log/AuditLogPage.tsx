// Who changed what on this site: a list by day, the same at every width.
import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Page } from '@web/components/layout/Page';
import { LoadError } from '@web/components/feedback/LoadError';
import { Pagination } from '@web/components/patterns/Pagination';
import { ActiveFiltersBar } from '@web/components/patterns/ActiveFiltersBar';
import { EmptyState } from '@web/components/feedback/EmptyState';
import { Badge } from '@web/components/ui/Badge';
import { useBootPayload } from '@web/providers/BootProvider';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { Link } from '@web/router/Link';
import { useAuditLog, useAuditLogChoices } from '@/features/audit-log/useAuditLog';
import type { AuditLogFilters as Filters, AuditLogItem } from '@core/schemas/auditLog.schema';
import { formatSiteLongDate, utcIsoToSiteWallTime } from '@core/time/siteTime';
import { AuditLogFilters } from './AuditLogFilters';
import { actionName, authorName, changeLines, recordName, recordRoute, recordTitle } from './auditLogText';
import { wallClock } from '@core/time/siteClock';

/** filter => its name in the address */
const PARAMS: Record<keyof Filters, string> = { author: 'author', entity_type: 'record', action: 'act', from: 'from', to: 'to' };
const NAMES = Object.keys(PARAMS) as (keyof Filters)[];

const RED = new Set(['denied', 'refund_failed', 'payment_refund_failed', 'payment_mismatch']);

function Row({ item, time }: { item: AuditLogItem; time: string }) {
  const route = recordRoute(item);
  const title = recordTitle(item.entity);
  const lines = changeLines(item.changes);

  return (
    <li className="audit-row">
      <div className="audit-row__main">
        <div className="audit-row__title">
          {route ? <Link to={route} className="audit-row__link">{title}</Link> : <span>{title}</span>}
          <Badge tone={RED.has(item.action) ? 'error' : 'neutral'}>{actionName(item.action)}</Badge>
        </div>
        {item.attempt && (
          <div className="audit-row__line">{`${__('Attempted action', 'minpin')}: ${actionName(item.attempt)}`}</div>
        )}
        {lines.map((line) => <div key={line} className="audit-row__line">{line}</div>)}
        {lines.length === 0 && item.description && <div className="audit-row__line">{item.description}</div>}
        <div className="audit-row__who">
          <span className="audit-row__author">{authorName(item.actor)}</span>
          {item.ip && <span>{`IP ${item.ip}`}</span>}
        </div>
      </div>
      <time className="audit-row__time" dateTime={item.created_at_gmt}>{time}</time>
    </li>
  );
}

export function AuditLogPage() {
  const { env } = useBootPayload();
  const timeZone = env.timezone || 'UTC';
  const locale = env.localeBcp47 ?? 'en-US';
  const params = useRoute()?.params ?? {};
  const setRoute = useSetRoute();
  const [perPage, setPerPage] = useState(25);

  const filters: Filters = {};
  for (const name of NAMES) {
    if (params[PARAMS[name]]) filters[name] = params[PARAMS[name]];
  }
  const page = Math.max(1, Number(params.paged) || 1);

  const { data, isLoading, isError, error, isFetching, refetch } = useAuditLog(filters, page, perPage);
  const choices = useAuditLogChoices().data;

  function go(next: Filters, paged = 1) {
    const out: Record<string, string> = paged > 1 ? { paged: String(paged) } : {};
    for (const name of NAMES) {
      const value = next[name];
      if (value) out[PARAMS[name]] = value;
    }
    setRoute({ params: out });
  }

  function chipValue(name: keyof Filters, value: string): string {
    if (name === 'entity_type') return recordName(value);
    if (name === 'action') return actionName(value);
    if (name !== 'author') return formatSiteLongDate(`${value}T12:00:00Z`, 'UTC', locale);
    if (value === 'customer') return __('Customers', 'minpin');
    if (value === 'system') return __('System', 'minpin');
    return choices?.authors.find((a) => String(a.id) === value)?.name ?? `#${value}`;
  }

  const chipLabels: Record<keyof Filters, string> = {
    author: __('Who', 'minpin'),
    entity_type: __('Record', 'minpin'),
    action: __('Action', 'minpin'),
    from: __('From', 'minpin'),
    to: __('To', 'minpin'),
  };
  const chips = NAMES.filter((name) => filters[name])
    .map((name) => ({ id: name, label: chipLabels[name], value: chipValue(name, filters[name] as string) }));

  const days: { day: string; title: string; rows: { item: AuditLogItem; time: string }[] }[] = [];
  for (const item of data?.items ?? []) {
    const { date, time } = utcIsoToSiteWallTime(item.created_at_gmt, timeZone);
    if (days[days.length - 1]?.day !== date) {
      days.push({ day: date, title: formatSiteLongDate(item.created_at_gmt, timeZone, locale), rows: [] });
    }
    days[days.length - 1].rows.push({ item, time: wallClock(time) });
  }

  return (
    <Page
      title={__('Audit log', 'minpin')}
      subtitle={__('Who changed what on this site', 'minpin')}
      breadcrumbs={[
        { label: __('Overview', 'minpin'), to: { module: 'home', view: 'overview' } },
        { label: __('Audit log', 'minpin') },
      ]}
      toolbar={(
        <AuditLogFilters
          value={filters}
          choices={choices}
          onChange={(patch) => go({ ...filters, ...patch })}
          onClearAll={() => go({})}
        />
      )}
    >
      <ActiveFiltersBar
        filters={chips}
        onRemove={(id) => go({ ...filters, [id]: undefined })}
        onClearAll={() => go({})}
      />
      {isError ? (
        <LoadError error={error} onRetry={() => void refetch()} isRetrying={isFetching} />
      ) : (
        <div className="audit-log" aria-busy={isLoading}>
          {isLoading && [0, 1, 2, 3, 4].map((i) => (
            <div key={i} className="audit-row" aria-hidden="true">
              <div className="audit-row__main">
                <span className="sk-block" style={{ height: 14, width: '55%' }} />
                <span className="sk-block" style={{ height: 12, width: '35%' }} />
              </div>
            </div>
          ))}
          {!isLoading && days.length === 0 && (chips.length > 0 ? (
            <EmptyState
              pose="think"
              title={__('Nothing found', 'minpin')}
              description={__('No records match these filters.', 'minpin')}
              actions={[{ label: __('Clear all', 'minpin'), onClick: () => go({}), variant: 'outline' }]}
            />
          ) : (
            <EmptyState
              pose="wave"
              title={__('No records yet', 'minpin')}
              description={__('Every change made on this site from now on will show up here.', 'minpin')}
            />
          ))}
          {days.map(({ day, title, rows }) => (
            <section key={day} aria-labelledby={`audit-${day}`}>
              <h2 id={`audit-${day}`} className="audit-log__day">{title}</h2>
              <ul className="audit-log__list">
                {rows.map(({ item, time }) => <Row key={item.id} item={item} time={time} />)}
              </ul>
            </section>
          ))}
        </div>
      )}
      {!isError && data && data.total > 0 && (
        <Pagination
          page={page}
          pageCount={data.total_pages}
          totalItems={data.total}
          pageSize={perPage}
          onPageChange={(next) => go(filters, next)}
          onPageSizeChange={(size) => { setPerPage(size); go(filters); }}
          timezoneLabel={timeZone}
        />
      )}
    </Page>
  );
}
