// "Check the connection" and the like: tries out the saved settings of a section.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { useQueryClient } from '@tanstack/react-query';
import { SECTION_LOG_KEY } from '@core/queries/useSectionLog';
import type { SettingSection } from '@core/schemas/settings.schema';
import { Button } from '@web/components/ui/Button';
import { useRestClient } from '@web/providers/RestClientProvider';

interface Props {
  check: NonNullable<SettingSection['check']>;
  isChanged: boolean;
  id: string;
}

export function SectionCheck({ check, isChanged, id }: Props) {
  const client = useRestClient();
  const qc = useQueryClient();
  const [phone, setPhone] = React.useState('');
  const [running, setRunning] = React.useState(false);
  const [result, setResult] = React.useState<{ ok: boolean; text: string } | null>(null);

  const run = async () => {
    setRunning(true);
    setResult(null);
    try {
      const answer = await client.post<{ message?: unknown }>(check.path, check.phone ? { phone } : {});
      setResult({ ok: true, text: typeof answer.message === 'string' ? answer.message : __('Everything works.', 'minpin') });
    } catch (e) {
      setResult({ ok: false, text: (e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin') });
    } finally {
      setRunning(false);
      // The log on the same screen has a new row.
      void qc.invalidateQueries({ queryKey: [SECTION_LOG_KEY] });
    }
  };

  const button = (
    <Button type="submit" variant="outline" loading={running} disabled={isChanged}>
      {check.label}
    </Button>
  );

  return (
    <form
      className="field--full set-check"
      onSubmit={(e) => {
        e.preventDefault();
        // Enter in the field asks for a submit even while the button waits.
        if (!running && !isChanged) void run();
      }}
    >
      {check.phone ? (
        <div className="field set-check__phone">
          <label className="field__label" htmlFor={id}>{check.phone.label}</label>
          <div className="set-secret">
            <input
              id={id}
              className="bk-input"
              type="tel"
              autoComplete="tel"
              maxLength={30}
              required
              value={phone}
              onInput={(e) => setPhone((e.target as HTMLInputElement).value)}
              aria-describedby={`${id}-help`}
            />
            {button}
          </div>
          <p className="field__help set-help" id={`${id}-help`}>{check.phone.help}</p>
        </div>
      ) : button}
      <div className="set-check__answer">
        <div role="status">
          {isChanged ? (
            <span className="set-secret__state">{__('Save the changes first.', 'minpin')}</span>
          ) : result?.ok ? (
            <p className="set-note set-note--info">{result.text}</p>
          ) : null}
        </div>
        {result && !result.ok && !isChanged ? <p className="set-note set-note--error" role="alert">{result.text}</p> : null}
      </div>
    </form>
  );
}
