import React from 'react';
import { __ } from '@wordpress/i18n';
import { useProfile } from '@core/queries/useProfile';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { Page } from '@web/components/layout/Page';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useRoute } from '@web/router/RouterProvider';
import { ProfilePage } from './ProfilePage';

export function ProfileFeature() {
  const route = useRoute();
  const { data, error, refetch } = useProfile(useRestClient());
  if (data) return <ProfilePage profile={data} confirmKey={route?.params.confirm_email ?? null} />;
  return (
    <Page title={__('Your profile', 'minpin')}>
      {error ? (
        <ErrorState title={__('Your profile could not be loaded.', 'minpin')} message={error.message} onRetry={() => void refetch()} />
      ) : (
        <FormSkeleton />
      )}
    </Page>
  );
}
