// One field for any key: the server finds the add-on it is for, and a key of the bundle goes to all of them.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { activateLicense, useRefreshAddons } from '@core/queries/useAddons';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { FieldError } from '../../fields/FieldShell';

const ID = 'addons-license-key';

export function LicenseKey() {
  const client = useRestClient();
  const refresh = useRefreshAddons();
  const { addNotice } = useAppNotices();
  const [key, setKey] = React.useState('');
  const [isBusy, setBusy] = React.useState(false);
  const [error, setError] = React.useState<string | null>(null);

  const activate = async () => {
    setBusy(true);
    setError(null);
    try {
      const names = await activateLicense(client, key.trim());
      setKey('');
      /* translators: %s: names of add-ons, separated by commas. */
      addNotice('success', sprintf(__('License activated: %s.', 'minpin'), names.join(', ')));
      await refresh();
    } catch (e) {
      setError((e instanceof Error && e.message) || __('Something went wrong. Please try again.', 'minpin'));
    } finally {
      setBusy(false);
    }
  };

  return (
    <FormSection
      title={__('License key', 'minpin')}
      description={__('A license brings updates and support. Without it the add-ons keep working in full.', 'minpin')}
    >
      <form
        className="field field--full"
        onSubmit={(e) => {
          e.preventDefault();
          if (!isBusy && key.trim() !== '') void activate();
        }}
      >
        <label className="field__label" htmlFor={ID}>{__('Key from the purchase email', 'minpin')}</label>
        <div className="set-secret">
          <input
            id={ID}
            className={error ? 'bk-input bk-input--error mono' : 'bk-input mono'}
            type="text"
            maxLength={256}
            autoComplete="off"
            autoCapitalize="off"
            spellCheck={false}
            required
            value={key}
            onInput={(e) => setKey((e.target as HTMLInputElement).value)}
            aria-invalid={error ? 'true' : undefined}
            aria-describedby={error ? `${ID}-error ${ID}-help` : `${ID}-help`}
          />
          <Button type="submit" className="addons__activate" loading={isBusy}>{__('Activate', 'minpin')}</Button>
        </div>
        {error ? <FieldError id={`${ID}-error`} message={error} /> : null}
        <p className="field__help set-help" id={`${ID}-help`}>
          {__('Switch on the add-ons you bought first. One key of the bundle is enough for all of them.', 'minpin')}
          {' '}
          {__('The key is checked by Freemius, the shop of the add-ons. It receives the key, the address of this site, the version of the add-on, your name and email, and later learns when the add-on is updated, switched off or deleted.', 'minpin')}
        </p>
      </form>
    </FormSection>
  );
}
