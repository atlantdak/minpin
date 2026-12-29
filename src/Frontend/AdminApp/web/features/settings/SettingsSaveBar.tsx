// The save bar under the settings screen — always there, also on the section
// list: "No changes" with a disabled button, or "N unsaved changes in
// Booking · Discard · Save changes". It lives in the pinned page footer,
// outside `.settings-page`, so its phone rules are a @media query.
import * as React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { SettingField } from '@core/schemas/settings.schema';
import { PageFooter } from '@web/shell/PageFooterSlot';
import { StickyActionBar } from '@web/components/patterns/StickyActionBar';
import { IconCheckCircle2 } from '@web/components/ui/Icons';
import { shortLabel } from './lib/shortLabels';

export interface SettingsSaveBarProps {
  /** Name of the open section ("Booking"). */
  groupLabel: string;
  /** Changed keys of the open section. */
  changed: string[];
  fields: Record<string, SettingField>;
  saving: boolean;
  onDiscard: () => void;
  onSave: () => void;
}

export function SettingsSaveBar({ groupLabel, changed, fields, saving, onDiscard, onSave }: SettingsSaveBarProps) {
  const count = changed.length;
  const saveLabel = saving ? __('Saving…', 'minpin') : __('Save changes', 'minpin');

  // The dirty variant ("N unsaved changes…") only ever applies when there is
  // something changed to report (count > 0). A save in flight with count
  // already back at 0 — e.g. onSuccess clearing the draft before onSettled
  // finishes invalidating — stays in the clean layout, just with "Saving…"
  // on the (still disabled) button, instead of misreporting "0 unsaved
  // changes" (review fix 3).
  if (count === 0) {
    return (
      <PageFooter>
        <StickyActionBar
          className="set-sbar"
          info={
            <span className="set-bar__info">
              <IconCheckCircle2 size={16} />
              {__('No changes', 'minpin')}
            </span>
          }
          actions={[{ id: 'save', label: saveLabel, onClick: onSave, variant: 'primary', disabled: true }]}
        />
      </PageFooter>
    );
  }

  const names = changed.map((key) => shortLabel(key, fields)).join(', ');
  return (
    <PageFooter>
      <StickyActionBar
        className="set-sbar"
        dirty
        info={
          <span className="set-bar__info" title={sprintf(/* translators: %s: short names of the changed settings. */ __('Changed: %s', 'minpin'), names)}>
            <span className="set-chg" aria-hidden="true" />
            <span>
              {sprintf(
                /* translators: %d: how many settings are changed and not saved. */
                _n('%d unsaved change', '%d unsaved changes', count, 'minpin'),
                count,
              )}
            </span>
            <span className="set-hide-phone">
              {sprintf(/* translators: %s: the name of a settings section, e.g. "Booking". */ __('in %s', 'minpin'), groupLabel)}
            </span>
          </span>
        }
        actions={[
          { id: 'discard', label: __('Discard', 'minpin'), onClick: onDiscard, variant: 'subtle', disabled: saving },
          { id: 'save', label: saveLabel, onClick: onSave, variant: 'primary', disabled: saving },
        ]}
      />
    </PageFooter>
  );
}
