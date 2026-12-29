// "Set up with AI": the owner copies a request to any AI chat, brings the answer back and sees what
// it would create. The website itself talks to nobody; the server checks the file (minpin/v1/setup).
import * as React from 'react';
import { __, _x, sprintf } from '@wordpress/i18n';
import { ApiError } from '@core/api/restClient';
import { useRefreshEverything } from '@core/queries/useImport';
import { applySetup, planSetup, useSetupPrompt } from '@core/queries/useSetup';
import type { SetupItem, SetupPlan } from '@core/schemas/setup.schema';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { FormSection } from '@web/components/patterns/FormSection';
import { Badge } from '@web/components/ui/Badge';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle, IconCheckCircle2, IconInfo } from '@web/components/ui/Icons';
import { useUpdateBoot } from '@web/providers/BootProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { Link } from '@web/router/Link';
import { FieldError } from '../fields/FieldShell';
import { copyFrom } from '../lib/copyText';

const KINDS: [SetupItem['kind'], string][] = [
  ['currency', __('Currency', 'minpin')],
  ['location', __('Locations', 'minpin')],
  ['category', __('Service categories', 'minpin')],
  ['employee', __('Employees', 'minpin')],
  ['service', __('Services', 'minpin')],
  ['form', __('Booking form', 'minpin')],
];

/** More than the server takes (SetupFile::MAX_BYTES): not worth reading. */
const MAX_BYTES = 200000;

/** A read-only text with a button that copies it. */
function CopyText({ id, label, value, rows, copyLabel }: { id: string; label: string; value: string; rows: number; copyLabel: string }) {
  const area = React.useRef<HTMLTextAreaElement>(null);
  const [result, setResult] = React.useState('');
  React.useEffect(() => setResult(''), [value]);

  const copy = async () => {
    if (!area.current) return;
    setResult((await copyFrom(area.current)) ? __('Copied', 'minpin') : __('Couldn’t copy. Select the text and copy it yourself.', 'minpin'));
  };

  return (
    <div className="field field--full">
      <label className="field__label" htmlFor={id}>{label}</label>
      <textarea ref={area} id={id} className="bk-textarea ai-text" readOnly rows={rows} value={value} />
      <div className="ai-foot">
        <span className="field__help" role="status">{result}</span>
        <Button variant="outline" onClick={() => void copy()}>{copyLabel}</Button>
      </div>
    </div>
  );
}

function PlanList({ plan, isDone }: { plan: SetupPlan; isDone: boolean }) {
  return (
    <>
      {KINDS.map(([kind, title]) => {
        const items = plan.items.filter((item) => item.kind === kind);
        if (items.length === 0) return null;
        return (
          <div key={kind} className="field--full ai-kind">
            <h4 id={`ai-${kind}`}>{title}</h4>
            <ul aria-labelledby={`ai-${kind}`}>
              {items.map((item) => (
                <li key={item.name}>
                  <div>
                    <b>{item.name}</b>
                    {item.details ? <span>{item.details}</span> : null}
                    {item.note ? <span className="ai-note">{item.note}</span> : null}
                  </div>
                  {item.action === 'create'
                    ? <Badge tone="success">{isDone ? _x('Created', 'a service or an employee, just now', 'minpin') : _x('New', 'a service or an employee that will be created', 'minpin')}</Badge>
                    : <Badge>{__('Already on the site', 'minpin')}</Badge>}
                </li>
              ))}
            </ul>
          </div>
        );
      })}
      {plan.notes.map((note) => (
        <p key={note} className="field--full set-note set-note--info"><IconInfo size={16} /><span>{note}</span></p>
      ))}
    </>
  );
}

export function SetupSection() {
  const client = useRestClient();
  const refresh = useRefreshEverything();
  const updateBoot = useUpdateBoot();
  const { data: prompt, isError, error, refetch } = useSetupPrompt(client);
  const [about, setAbout] = React.useState('');
  const [answer, setAnswer] = React.useState('');
  const [plan, setPlan] = React.useState<SetupPlan | null>(null);
  const [isDone, setDone] = React.useState(false);
  const [busy, setBusy] = React.useState<'plan' | 'apply' | null>(null);
  const [failure, setFailure] = React.useState<string | null>(null);
  const picker = React.useRef<HTMLInputElement>(null);
  const result = React.useRef<HTMLDivElement>(null);
  // The result is below the button, on a phone out of sight.
  React.useEffect(() => {
    if (plan) result.current?.focus();
  }, [plan, isDone]);

  if (isError && !prompt) {
    return (
      <ErrorState
        title={__('The request for the AI could not be loaded.', 'minpin')}
        message={error instanceof Error ? error.message : undefined}
        onRetry={() => void refetch()}
      />
    );
  }
  if (!prompt) return <FormSkeleton />;

  const change = (text: string) => {
    setAnswer(text);
    setPlan(null);
    setDone(false);
    setFailure(null);
  };

  const pick = async (file: File | undefined) => {
    if (!file) return;
    if (file.size > MAX_BYTES) {
      change('');
      setFailure(__('This file is too large for a setup file. Choose the .json file from the AI.', 'minpin'));
      return;
    }
    change(await file.text());
  };

  const run = async (step: 'plan' | 'apply') => {
    setBusy(step);
    setFailure(null);
    try {
      const next = await (step === 'plan' ? planSetup : applySetup)(client, answer);
      setPlan(next);
      if (step === 'apply') {
        setDone(true);
        const currency = next.items.find((item) => item.kind === 'currency' && item.action === 'create');
        if (currency) updateBoot({ settingsSummary: { currency: currency.name, currencySymbol: currency.details || currency.name } });
        await refresh();
      }
    } catch (e) {
      const errors = e instanceof ApiError ? e.data?.errors : null;
      if (Array.isArray(errors)) setPlan({ ok: false, errors: errors.map(String), items: [], notes: [], create: 0 });
      else setFailure((e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin'));
    }
    setBusy(null);
  };

  const mistakes = plan && !plan.ok ? plan.errors : [];
  const isReady = Boolean(plan?.ok);

  return (
    <>
      <p className="import-lead">
        {__('Describe your business to any AI chat, and it writes a file with your services, employees and hours. You check it here before anything is created. Your website sends nothing to the AI or anywhere else: you copy the texts yourself.', 'minpin')}
      </p>

      <FormSection title={__('1. Give this request to an AI', 'minpin')} description={__('Copy it into the AI chat you use. The request is in English, and the AI answers in your language.', 'minpin')}>
        <div className="field field--full">
          <label className="field__label" htmlFor="ai-about">{__('A few words about your business', 'minpin')}</label>
          <textarea
            id="ai-about"
            className="bk-textarea"
            rows={4}
            value={about}
            placeholder={__('Barbershop in Dublin. Ben works Monday to Friday 9 to 18, Adam from Tuesday to Saturday. A haircut takes 45 minutes and costs 32 euros…', 'minpin')}
            aria-describedby="ai-about-help"
            onChange={(e) => setAbout((e.target as HTMLTextAreaElement).value)}
          />
          <p className="field__help" id="ai-about-help">
            {__('What you do, who works with you and when, the services with their length and price. The AI asks about the rest. Do not write passwords or details of customers.', 'minpin')}
          </p>
        </div>
        <CopyText id="ai-prompt" label={__('Request for the AI', 'minpin')} rows={5} value={about.trim() === '' ? prompt : `${prompt}${about.trim()}\n`} copyLabel={__('Copy the request', 'minpin')} />
      </FormSection>

      <FormSection title={__('2. Bring the answer back', 'minpin')} description={__('Paste the whole answer of the AI, or choose the .json file it gave you.', 'minpin')}>
        <div className="field field--full">
          <label className="field__label" htmlFor="ai-answer">{__('Answer of the AI', 'minpin')}</label>
          <textarea
            id="ai-answer"
            className={mistakes.length > 0 ? 'bk-textarea bk-input--error ai-text' : 'bk-textarea ai-text'}
            rows={8}
            spellCheck={false}
            value={answer}
            disabled={busy !== null}
            aria-invalid={mistakes.length > 0 || undefined}
            aria-describedby={mistakes.length > 0 ? 'ai-mistakes' : undefined}
            onChange={(e) => change((e.target as HTMLTextAreaElement).value)}
          />
        </div>
        {failure ? <div className="field--full"><FieldError id="ai-failure" message={failure} /></div> : null}
        <div className="field--full ai-foot">
          <input
            ref={picker}
            type="file"
            accept=".json,.txt,application/json,text/plain"
            hidden
            aria-label={__('File from the AI', 'minpin')}
            onChange={(e) => {
              const input = e.target as HTMLInputElement;
              void pick(input.files?.[0]);
              // The same file can be chosen again.
              input.value = '';
            }}
          />
          <Button variant="outline" disabled={busy !== null} onClick={() => picker.current?.click()}>{__('Choose a file', 'minpin')}</Button>
          <Button variant={isReady ? 'outline' : 'primary'} loading={busy === 'plan'} disabled={answer.trim() === '' || busy !== null} onClick={() => void run('plan')}>
            {__('Check the answer', 'minpin')}
          </Button>
        </div>
      </FormSection>

      <div ref={result} tabIndex={-1} className="ai-result" role="group" aria-label={__('Result of the check', 'minpin')}>
        {mistakes.length > 0 ? (
          <FormSection title={__('The file has to be corrected', 'minpin')} description={__('Nothing was created. Copy this text to the AI, and paste its new answer above.', 'minpin')}>
            <ul className="field--full ai-mistakes" id="ai-mistakes">
              {mistakes.map((mistake, i) => <li key={i}>{mistake}</li>)}
            </ul>
            <CopyText
              id="ai-fix"
              label={__('Text for the AI', 'minpin')}
              rows={4}
              value={`${__('Please correct these mistakes and send the whole file again:', 'minpin')}\n${mistakes.map((mistake) => `- ${mistake}`).join('\n')}`}
              copyLabel={__('Copy the mistakes', 'minpin')}
            />
          </FormSection>
        ) : (
          <FormSection
            title={isDone ? __('3. Done', 'minpin') : __('3. Check and create', 'minpin')}
            description={isReady ? undefined : __('Here you will see what will be created. Nothing changes before you press “Create”.', 'minpin')}
            collapsed={!isReady}
          >
            {plan && isReady ? (
              <>
                {isDone ? (
                  <p className="field--full set-note set-note--success">
                    <IconCheckCircle2 size={16} />
                    <span>{sprintf(/* translators: %d: number of records. */ __('Created: %d. Look through the prices and hours once more.', 'minpin'), plan.create)}</span>
                  </p>
                ) : plan.create === 0 ? (
                  <p className="field--full set-note set-note--info">
                    <IconInfo size={16} />
                    <span>{__('Everything in this file is on your site already, so there is nothing to create.', 'minpin')}</span>
                  </p>
                ) : (
                  <p className="field--full set-note set-note--warn">
                    <IconAlertTriangle size={16} />
                    <span>{__('An AI can be wrong. Look through the names, prices and hours. What is on your site already stays as it is.', 'minpin')}</span>
                  </p>
                )}
                <PlanList plan={plan} isDone={isDone} />
                {isDone ? (
                  <p className="field--full set-links ai-next">
                    <Link to={{ module: 'services' }} className="set-linkb">{__('Services', 'minpin')}</Link>
                    <Link to={{ module: 'schedules' }} className="set-linkb">{__('Working hours', 'minpin')}</Link>
                    <Link to={{ module: 'settings', tab: 'form' }} className="set-linkb">{__('Put the form on your website', 'minpin')}</Link>
                  </p>
                ) : plan.create > 0 ? (
                  <div className="field--full import-foot">
                    <Button variant="primary" loading={busy === 'apply'} disabled={busy !== null} onClick={() => void run('apply')}>
                      {__('Create', 'minpin')}
                    </Button>
                  </div>
                ) : null}
              </>
            ) : null}
          </FormSection>
        )}
      </div>
    </>
  );
}
