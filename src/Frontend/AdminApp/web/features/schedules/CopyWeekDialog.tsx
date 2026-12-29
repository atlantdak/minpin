// The week of one employee put on others. It replaces their week; their dates stay.
import React, { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Dialog } from '@web/components/overlay/Dialog';
import { Checklist } from '@web/features/catalog/fields';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useSaveSchedule } from './schedule-queries';
import { weekDataToEntries, type WeekData } from './schedule-schema';

interface Props {
  week: WeekData;
  from: { id: number; name: string };
  employees: { id: number; name: string }[];
  onClose: () => void;
}

export function CopyWeekDialog({ week, from, employees, onClose }: Props) {
  const [chosen, setChosen] = useState<number[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const save = useSaveSchedule();
  const { addNotice } = useAppNotices();
  const others = employees.filter((e) => e.id !== from.id);

  const copy = async () => {
    setBusy(true);
    setError(null);
    const entries = weekDataToEntries(week);
    const failed: number[] = [];
    let message = '';
    for (const employeeId of chosen) {
      try {
        await save.mutateAsync({ employeeId, entries });
      } catch (err) {
        failed.push(employeeId);
        message = (err as Error).message;
      }
    }
    setBusy(false);
    if (failed.length === 0) {
      addNotice('success', __('Working hours copied', 'minpin'));
      onClose();
      return;
    }
    // Only those who did not get it stay chosen, so a second try does not repeat the rest.
    setChosen(failed);
    const names = others.filter((e) => failed.includes(e.id)).map((e) => e.name).join(', ');
    setError(`${sprintf(/* translators: %s: names of employees. */ __('Not copied to: %s.', 'minpin'), names)} ${message}`);
  };

  return (
    <Dialog
      open
      onClose={onClose}
      title={__('Copy working hours', 'minpin')}
      description={sprintf(/* translators: %s: name of an employee. */ __('The week of %s will replace the week of the people you choose. Their days off and special hours stay.', 'minpin'), from.name)}
      footer={(
        <>
          <button type="button" className="btn btn--outline" onClick={onClose}>{__('Cancel', 'minpin')}</button>
          <button type="button" className="btn btn--primary" disabled={busy || chosen.length === 0} onClick={() => void copy()}>
            {busy ? __('Saving…', 'minpin') : __('Replace their hours', 'minpin')}
          </button>
        </>
      )}
    >
      <p className="visually-hidden" id="minpin-copy-week">{__('Copy to', 'minpin')}</p>
      <Checklist options={others} value={chosen} onChange={setChosen} labelledBy="minpin-copy-week" />
      {error && <p className="field__error" role="alert">{error}</p>}
    </Dialog>
  );
}
