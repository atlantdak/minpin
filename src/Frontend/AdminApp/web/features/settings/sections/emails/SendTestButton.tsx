// "Send test": the button and its dialog. A wrong value of the draft is named
// first; the caller brings the owner to it.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalogItem } from '@core/schemas/emails.schema';
import type { SettingField } from '@core/schemas/settings.schema';
import { useCan } from '@web/capabilities/useCan';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { Button } from '@web/components/ui/Button';
import { IconSend } from '@web/components/ui/Icons';
import type { FieldContext } from '../../GenericSection';
import { shortLabel } from '../../lib/shortLabels';
import type { DraftToSend } from './lib/draftToSend';
import { SendTestDialog } from './SendTestDialog';

export interface SendTestButtonProps {
  email: EmailCatalogItem;
  toSend: DraftToSend;
  ctx: FieldContext;
  fields: Record<string, SettingField>;
  onInvalid: (key: string) => void;
}

export function SendTestButton({ email, toSend, ctx, fields, onInvalid }: SendTestButtonProps) {
  const { addNotice } = useAppNotices();
  const [testing, setTesting] = React.useState(false);
  // The route asks for more than the settings screen does.
  const canSendTest = useCan('manage_options');
  if (!canSendTest) return null;

  const openTest = () => {
    if (toSend.invalid.length === 0) {
      setTesting(true);
      return;
    }
    toSend.invalid.forEach((key) => ctx.touch(key));
    addNotice({
      status: 'error',
      content: sprintf(
        /* translators: %s: names of the fields with a problem. */
        __('Fix this before sending a test: %s.', 'minpin'),
        toSend.invalid.map((key) => shortLabel(key, fields)).join(', '),
      ),
    });
    onInvalid(toSend.invalid[0]);
  };

  return (
    <>
      <Button variant="outline" size="sm" className="em-ed-hd__test" onClick={openTest}>
        <IconSend size={16} />
        {__('Send test', 'minpin')}
      </Button>
      <SendTestDialog
        open={testing}
        email={email}
        values={toSend.values}
        defaultAddress={String(ctx.draft.admin_email || fields.admin_email?.fallback || '')}
        onClose={() => setTesting(false)}
      />
    </>
  );
}
