// How the booking form gets onto the website: a page with it in one press, or the code to paste anywhere.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import { useCreateFormPage, useFormPage } from '@core/queries/useFormPage';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { FormSection } from '@web/components/patterns/FormSection';
import { Button } from '@web/components/ui/Button';
import { CopyAddress } from '../../CopyAddress';

export function PlaceFormCard() {
  const client = useRestClient();
  const { data } = useFormPage(client);
  const create = useCreateFormPage(client);
  const { addNotice } = useAppNotices();

  const make = () => create.mutate(undefined, {
    onSuccess: () => addNotice({ status: 'success', content: __('The page with the booking form is on your website.', 'minpin') }),
    onError: (error) => addNotice({ status: 'error', content: error.message }),
  });

  return (
    <FormSection
      title={__('Put the form on your website', 'minpin')}
      description={sprintf(/* translators: %s: name of the product. */ __('In the WordPress editor add the block “%s Appointment Form”, or paste the code where the form should be.', 'minpin'), brand().name)}
    >
      <div className="field field--full">
        <CopyAddress id="set-form-code" label={__('Code of the form', 'minpin')} copyLabel={__('Copy the code of the form', 'minpin')} value="[minpin_appointment_form]" />
      </div>
      {data?.page && (
        <p className="field--full set-links">
          {__('Your form is on the page', 'minpin')}{' '}
          <a className="set-linkb" href={data.page.url} target="_blank" rel="noopener noreferrer">{data.page.title || data.page.url}</a>
          {data.page.edit_url && (
            <a className="set-linkb" href={data.page.edit_url}>{__('Edit the page', 'minpin')}</a>
          )}
        </p>
      )}
      {data && !data.page && data.can_create && (
        <div className="field field--full">
          <Button variant="outline" loading={create.isPending} onClick={make}>{__('Create a page with the form', 'minpin')}</Button>
          <p className="field__help set-help">{__('It is published at once under the title “Book an appointment”. You can change it later.', 'minpin')}</p>
        </div>
      )}
    </FormSection>
  );
}
