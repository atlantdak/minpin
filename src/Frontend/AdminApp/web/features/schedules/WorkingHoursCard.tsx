import React from 'react';
import { __ } from '@wordpress/i18n';
import { FormSection } from '@web/components/patterns/FormSection';
import { Link } from '@web/router/Link';
import { useSchedule } from './schedule-queries';
import { entriesToWeekData } from './schedule-schema';
import { weekSummary } from './week';

/** The saved week of one employee in a line, and the way to change it. `branch`: a colleague of a branch manager. */
export function WorkingHoursCard({ employeeId, branch = false }: { employeeId: number; branch?: boolean }) {
  const { data, isError } = useSchedule(employeeId);
  const summary = data ? weekSummary(entriesToWeekData(data), branch) : isError ? __('The hours could not be loaded.', 'minpin') : '…';
  return (
    <FormSection level={2} title={__('Working hours', 'minpin')} description={summary}>
      <div>
        <Link to={{ module: 'schedules', view: 'editor', entityId: null, params: { employee: String(employeeId) } }} className="btn btn--outline">
          {__('Open schedule', 'minpin')}
        </Link>
      </div>
    </FormSection>
  );
}
