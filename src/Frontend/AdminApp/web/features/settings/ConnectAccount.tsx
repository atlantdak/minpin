// Connects an account of another service through OAuth: the steps at the service,
// the redirect address, the state and the button that starts or ends it.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { useQueryClient } from '@tanstack/react-query';
import { invalidateSettings } from '@core/queries/useSettings';
import type { SettingConnect } from '@core/schemas/settings.schema';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { CopyAddress } from './CopyAddress';

/** Overridden in tests: jsdom cannot leave the page. */
export const browser = { go: (url: string) => window.location.assign(url) };

export function ConnectSteps({ connect, id }: { connect: SettingConnect; id: string }) {
  if (connect.steps.length === 0 && !connect.address) return null;
  return (
    <div className="field field--full set-field">
      {connect.steps.length > 0 ? <ol className="set-steps">
        {connect.steps.map(({ text, url }) => (
          <li key={text}>
            {text}
            {url ? (
              <>
                {' '}
                <a href={url} target="_blank" rel="noopener noreferrer">
                  {url.replace('https://', '')}
                </a>
              </>
            ) : null}
          </li>
        ))}
      </ol> : null}
      {connect.address ? <CopyAddress id={id} label={__('Redirect address', 'minpin')} copyLabel={__('Copy the redirect address', 'minpin')} value={connect.address} /> : null}
    </div>
  );
}

export function ConnectAccount({ connect, isChanged }: { connect: SettingConnect; isChanged: boolean }) {
  const client = useRestClient();
  const qc = useQueryClient();
  const { addNotice } = useAppNotices();
  const [running, setRunning] = React.useState(false);
  const [asking, setAsking] = React.useState(false);
  const { button } = connect;

  const run = async (path: string) => {
    setAsking(false);
    setRunning(true);
    try {
      const answer = await client.post<{ url?: unknown; message?: unknown }>(path, {});
      if (typeof answer.url === 'string' && /^https:\/\//i.test(answer.url)) {
        browser.go(answer.url);
        return;
      }
      if (typeof answer.message === 'string') addNotice({ status: 'success', content: answer.message });
      await invalidateSettings(qc);
    } catch (e) {
      addNotice({ status: 'error', content: (e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin') });
    }
    setRunning(false);
  };

  return (
    <div className="field--full set-check">
      {button ? (
        <Button
          variant={button.confirm === null ? 'primary' : 'outline'}
          loading={running}
          disabled={isChanged}
          onClick={() => (button.confirm === null ? void run(button.path) : setAsking(true))}
        >
          {button.label}
        </Button>
      ) : null}
      <div role="status">
        {isChanged ? (
          <span className="set-secret__state">{__('Save the changes first.', 'minpin')}</span>
        ) : connect.tone === 'error' ? (
          <p className="set-note set-note--error">{connect.status}</p>
        ) : connect.status.length > 60 ? (
          // A badge has one line.
          <p className={`set-note set-note--${connect.tone === 'warning' ? 'warn' : connect.tone === 'success' ? 'success' : 'info'}`}>{connect.status}</p>
        ) : (
          <Badge tone={connect.tone}>{connect.status}</Badge>
        )}
      </div>
      {button ? (
        <ConfirmDialog
          isOpen={asking}
          title={`${button.label}?`}
          message={button.confirm ?? ''}
          confirmLabel={button.label}
          destructive
          warning={null}
          onConfirm={() => void run(button.path)}
          onCancel={() => setAsking(false)}
        />
      ) : null}
    </div>
  );
}
