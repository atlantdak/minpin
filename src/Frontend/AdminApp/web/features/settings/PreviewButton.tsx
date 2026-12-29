// Shows a file the server makes with the settings as they are on the screen, saved or not.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { SettingSection, SettingsValues } from '@core/schemas/settings.schema';
import { saveFile } from '@web/files/saveFile';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { Button } from '@web/components/ui/Button';

interface Props {
  preview: NonNullable<SettingSection['preview']>;
  /** The unsaved values. */
  changes: SettingsValues;
}

export function PreviewButton({ preview, changes }: Props) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const [loading, setLoading] = React.useState(false);

  async function show() {
    // Opened at once: after the answer the browser would take it for a pop-up.
    const tab = window.open('', '_blank');
    setLoading(true);
    try {
      const { blob, name } = await client.file('POST', preview.path, { values: changes });
      if (tab) tab.location.href = URL.createObjectURL(blob);
      else saveFile(blob, name || 'preview');
    } catch (error) {
      tab?.close();
      addNotice({
        status: 'error',
        content: (error instanceof Error && error.message) || __('Something went wrong. Try again.', 'minpin'),
      });
    } finally {
      setLoading(false);
    }
  }

  return (
    <div className="field field--full set-preview">
      <Button variant="outline" loading={loading} onClick={() => void show()}>{preview.label}</Button>
    </div>
  );
}
