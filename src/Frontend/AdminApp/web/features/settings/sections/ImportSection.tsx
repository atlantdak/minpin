// "Move from another plugin": Amelia, Bookly, LatePoint or MotoPress Appointment with records on this site.
// The server moves them in portions, so a large salon does not run into a time limit;
// the page asks for the next one until all is moved, and can be left at any moment.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import { moveNext, useImportSources, useRefreshEverything } from '@core/queries/useImport';
import type { ImportSource } from '@core/schemas/import.schema';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { FormSection } from '@web/components/patterns/FormSection';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle, IconInfo } from '@web/components/ui/Icons';
import { useOptionalBootPayload } from '@web/providers/BootProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FieldError } from '../fields/FieldShell';

const KINDS = ['services', 'employees', 'customers', 'bookings'] as const;

const KIND_NAMES: Record<(typeof KINDS)[number], string> = {
  services: __('Services', 'minpin'),
  employees: __('Employees', 'minpin'),
  customers: __('Customers', 'minpin'),
  bookings: __('Bookings', 'minpin'),
};

const sum = (source: ImportSource, of: (count: ImportSource['bookings']) => number) => KINDS.reduce((all, kind) => all + of(source[kind]), 0);

function SourceCard({ initial }: { initial: ImportSource }) {
  const client = useRestClient();
  const refresh = useRefreshEverything();
  const locale = useOptionalBootPayload()?.env.localeBcp47 ?? 'en-US';
  const [source, setSource] = React.useState(initial);
  const [isBusy, setBusy] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);
  // A cached list comes first, the fresh one after it; during a move the answers of the move are newer.
  React.useEffect(() => { if (!isBusy) setSource(initial); }, [initial]); // eslint-disable-line react-hooks/exhaustive-deps -- only a fresh list replaces it
  const isOpen = React.useRef(true);
  React.useEffect(() => () => { isOpen.current = false; }, []);

  const { name, done, started, currency } = source;
  const total = sum(source, (count) => count.total);
  const ready = sum(source, (count) => Math.min(count.total, count.moved + count.skipped));
  const skipped = source.bookings.skipped;
  const isEmpty = total === 0;

  const move = async () => {
    setBusy(true);
    setError(null);
    try {
      let next: ImportSource;
      do {
        next = await moveNext(client, source.id);
        if (isOpen.current) setSource(next);
      } while (!next.done && isOpen.current);
    } catch (e) {
      setError((e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin'));
    }
    await refresh();
    setBusy(false);
  };

  return (
    <FormSection
      title={name}
      headerExtra={done && !isEmpty ? <Badge tone="success">{__('Moved', 'minpin')}</Badge> : undefined}
    >
      <table className="field--full import-table">
        <thead>
          <tr>
            <th scope="col">{__('Records', 'minpin')}</th>
            {/* translators: %s: name of another booking plugin. */}
            <th scope="col">{sprintf(__('In %s', 'minpin'), name)}</th>
            <th scope="col">{__('Moved', 'minpin')}</th>
          </tr>
        </thead>
        <tbody>
          {KINDS.map((kind) => (
            <tr key={kind}>
              <th scope="row">{KIND_NAMES[kind]}</th>
              <td>{source[kind].total.toLocaleString(locale)}</td>
              <td>{source[kind].moved.toLocaleString(locale)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {isBusy ? (
        <div className="field--full">
          <progress className="welcome__bar import-bar" max={total} value={ready} aria-label={sprintf(/* translators: %s: name of another booking plugin. */ __('Moving from %s', 'minpin'), name)} />
          <p className="field__help">{__('Keep this page open. If you leave, you can go on from the same place later.', 'minpin')}</p>
        </div>
      ) : null}
      {currency && !done ? (
        <p className="field--full set-note set-note--warn">
          <IconAlertTriangle size={16} />
          <span>
            {sprintf(
              /* translators: 1: name of another booking plugin, 2: its currency, like USD, 3: name of the product. */
              __('The currency of %1$s is %2$s, and in %3$s it is another one. Amounts are moved as they are, so set the same currency in “Booking” first.', 'minpin'),
              name, currency, brand().name,
            )}
          </span>
        </p>
      ) : null}
      {done && skipped > 0 ? (
        <p className="field--full field__help">
          {/* translators: %d: how many records. */}
          {sprintf(__('Left out: %d. These are places on a waiting list, events, bookings that were not finished, and records without a time, a service or an employee.', 'minpin'), skipped)}
        </p>
      ) : null}
      {done && !isEmpty ? (
        <p className="field--full set-note set-note--info">
          <IconInfo size={16} />
          <span>
            {sprintf(
              /* translators: %s: name of another booking plugin. */
              __('Check the services, hours and bookings, put the new form on your page and then switch %s off. Until then both plugins take bookings and send reminders.', 'minpin'),
              name,
            )}
          </span>
        </p>
      ) : null}
      {error ? <div className="field--full"><FieldError id={`import-${source.id}-error`} message={error} /></div> : null}
      {!done ? (
        <div className="field--full import-foot">
          <Button variant="primary" loading={isBusy} onClick={() => void move()}>
            {started
              ? __('Go on', 'minpin')
              /* translators: %s: name of another booking plugin. */
              : sprintf(__('Move from %s', 'minpin'), name)}
          </Button>
        </div>
      ) : null}
    </FormSection>
  );
}

export function ImportSection() {
  const { data, isError, error, refetch } = useImportSources(useRestClient());

  if (isError && !data) {
    return (
      <ErrorState
        title={__('The records of other plugins could not be read.', 'minpin')}
        message={error instanceof Error ? error.message : undefined}
        onRetry={() => void refetch()}
      />
    );
  }
  if (!data) return <FormSkeleton />;

  return (
    <>
      <p className="import-lead">
        {__('Services, employees with their hours, customers and bookings come here. Nobody gets a message about it, and nothing changes in the other plugin. Payments come as records only: refund them where they were made.', 'minpin')}
      </p>
      {data.map((source) => <SourceCard key={source.id} initial={source} />)}
    </>
  );
}
