// "Preview": the email with the unsaved changes and a sample booking.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import type { EmailPreviewState } from '@core/queries/useEmailTools';
import { FormSection } from '@web/components/patterns/FormSection';
import { useMediaQuery } from '@web/hooks/useMediaQuery';
import type { Sender } from './InboxLine';
import { PreviewBody } from './PreviewBody';
import type { PreviewDevice } from './PreviewFrame';
import { Segmented } from './Segmented';

export interface EmailPreviewCardProps {
  email: EmailCatalogItem;
  sender: Sender;
  state: EmailPreviewState;
}

export function EmailPreviewCard({ email, sender, state }: EmailPreviewCardProps) {
  const isPhone = useMediaQuery('(max-width: 767px)');
  const [device, setDevice] = React.useState<PreviewDevice>(isPhone ? 'phone' : 'desktop');

  return (
    <FormSection
      title={__('Preview', 'minpin')}
      description={__('With a sample booking and your unsaved changes.', 'minpin')}
      className="em-flush em-preview"
      headerExtra={
        <Segmented
          name="em-preview-device"
          label={__('Preview size', 'minpin')}
          value={device}
          onChange={setDevice}
          options={[
            { value: 'desktop', label: __('Desktop', 'minpin') },
            { value: 'phone', label: __('Phone', 'minpin') },
          ]}
        />
      }
    >
      <PreviewBody email={email} sender={sender} state={state} device={device} />
    </FormSection>
  );
}
