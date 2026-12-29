// The signed-in user's own account. Each card saves on its own: a new email and
// a new password have their own rules, so there is no common save bar.
import React, { useEffect, useRef, useState } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { ApiError } from '@core/api/restClient';
import { useChangeProfile, type ProfileChange } from '@core/queries/useProfile';
import type { Profile } from '@core/schemas/profile.schema';
import { Page } from '@web/components/layout/Page';
import { FormSection } from '@web/components/patterns/FormSection';
import { TextField } from '@web/components/patterns/TextField';
import { Button } from '@web/components/ui/Button';
import { IconInfo } from '@web/components/ui/Icons';
import { useUpdateBoot } from '@web/providers/BootProvider';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useSetRoute } from '@web/router/RouterProvider';

const PASSWORD_MIN = 8;

type Doing = ProfileChange['do'];

export function ProfilePage({ profile, confirmKey }: { profile: Profile; confirmKey: string | null }) {
  const change = useChangeProfile(useRestClient());
  const setRoute = useSetRoute();
  const { addNotice } = useAppNotices();
  const updateBoot = useUpdateBoot();
  const [name, setName] = useState(profile.name);
  const [email, setEmail] = useState('');
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [shown, setShown] = useState(false);
  const [failed, setFailed] = useState<{ doing: Doing; field: string | null; message: string } | null>(null);
  const [doing, setDoing] = useState<Doing | null>(null);

  const send = async (request: ProfileChange, done: string): Promise<boolean> => {
    setDoing(request.do);
    setFailed(null);
    try {
      const saved = await change.mutateAsync(request);
      // The account menu shows them on every screen.
      updateBoot({ currentUser: { name: saved.name, email: saved.email } });
      addNotice('success', done);
      return true;
    } catch (error) {
      const message = error instanceof Error ? error.message : String(error);
      const field = error instanceof ApiError && typeof error.data?.field === 'string' ? error.data.field : null;
      setFailed({ doing: request.do, field, message });
      if (request.do === 'confirm-email' || request.do === 'cancel-email' || request.do === 'end-sessions') addNotice('error', message);
      return false;
    } finally {
      setDoing(null);
    }
  };

  const confirmed = useRef(false);
  useEffect(() => {
    if (!confirmKey || confirmed.current) return;
    confirmed.current = true;
    // The key works once: it has no place in the address or the history.
    setRoute({ module: 'profile', view: 'edit', tab: null, entityId: null, params: {} }, { replace: true });
    void send({ do: 'confirm-email', key: confirmKey }, __('Your new email is confirmed.', 'minpin'));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [confirmKey]);

  const submit = (action: () => Promise<unknown>) => (event: React.FormEvent) => {
    event.preventDefault();
    if (doing === null) void action();
  };
  /** The server's reason under the field it names; without a field, under `first`. */
  const errorOf = (action: Doing, field: string, first = false): string | null =>
    failed?.doing === action && (failed.field === field || (first && failed.field === null)) ? failed.message : null;

  const newName = name.trim();
  const newEmail = email.trim();

  return (
    <Page title={__('Your profile', 'minpin')}>
      <FormSection level={2} title={__('About you', 'minpin')}>
        <form className="field--full profile-form" noValidate onSubmit={submit(() => send({ do: 'rename', name: newName }, __('Your name is saved.', 'minpin')))}>
          <TextField
            id="profile-name"
            label={__('Name', 'minpin')}
            value={name}
            autoComplete="name"
            onChange={setName}
            error={errorOf('rename', 'name', true)}
          />
          <dl className="profile-facts">
            <div><dt>{__('Username', 'minpin')}</dt><dd>{profile.login}</dd></div>
            <div><dt>{__('Role', 'minpin')}</dt><dd>{profile.roles.join(', ')}</dd></div>
          </dl>
          <div className="profile-form__act">
            <Button type="submit" loading={doing === 'rename'} disabled={newName === '' || newName === profile.name}>{__('Save name', 'minpin')}</Button>
          </div>
        </form>
      </FormSection>

      <FormSection
        level={2}
        title={__('Email', 'minpin')}
        /* translators: %s: an email address. */
        description={sprintf(__('You sign in with %s and get letters about your account there.', 'minpin'), profile.email)}
      >
        {profile.new_email ? (
          <div className="field--full set-note set-note--info profile-wait" role="status">
            <IconInfo size={16} />
            <div>
              <p>
                {/* translators: %s: an email address. */}
                {sprintf(__('Open the link we sent to %s to finish the change. No email? Check the address: it may already be in use.', 'minpin'), profile.new_email)}
              </p>
              <Button
                variant="outline"
                loading={doing === 'cancel-email'}
                onClick={() => void send({ do: 'cancel-email' }, __('Your email stays as it was.', 'minpin'))}
              >
                {__('Cancel the change', 'minpin')}
              </Button>
            </div>
          </div>
        ) : null}
        <form
          className="field--full profile-form"
          noValidate
          onSubmit={submit(async () => {
            /* translators: %s: an email address. */
            if (await send({ do: 'request-email', email: newEmail }, sprintf(__('Check the inbox of %s.', 'minpin'), newEmail))) setEmail('');
          })}
        >
          <TextField
            id="profile-email"
            label={__('New email', 'minpin')}
            type="email"
            autoComplete="email"
            value={email}
            onChange={setEmail}
            help={__('It changes after you open the link we send there.', 'minpin')}
            error={errorOf('request-email', 'email', true)}
          />
          <div className="profile-form__act">
            <Button type="submit" loading={doing === 'request-email'} disabled={newEmail === ''}>{__('Send link', 'minpin')}</Button>
          </div>
        </form>
      </FormSection>

      <FormSection level={2} title={__('Password', 'minpin')} description={__('A new password signs you out on all other devices.', 'minpin')}>
        <form
          className="field--full profile-form"
          noValidate
          onSubmit={submit(async () => {
            if (await send({ do: 'change-password', current, next }, __('Your password is changed.', 'minpin'))) {
              setCurrent('');
              setNext('');
              setShown(false);
            }
          })}
        >
          {/* Tells a password manager whose password this is. */}
          <input type="text" className="visually-hidden" autoComplete="username" value={profile.login} readOnly tabIndex={-1} aria-hidden="true" />
          <TextField
            id="profile-password"
            label={__('Current password', 'minpin')}
            type={shown ? 'text' : 'password'}
            autoComplete="current-password"
            value={current}
            onChange={setCurrent}
            error={errorOf('change-password', 'current_password', true)}
          />
          <TextField
            id="profile-new-password"
            label={__('New password', 'minpin')}
            type={shown ? 'text' : 'password'}
            autoComplete="new-password"
            value={next}
            onChange={setNext}
            help={__('At least 8 characters. A few unrelated words are easy to remember and hard to guess.', 'minpin')}
            error={errorOf('change-password', 'new_password')}
          />
          <label className="profile-show">
            <input type="checkbox" checked={shown} onChange={() => setShown(!shown)} />
            {__('Show passwords', 'minpin')}
          </label>
          <div className="profile-form__act">
            <Button type="submit" loading={doing === 'change-password'} disabled={current === '' || next.trim().length < PASSWORD_MIN}>
              {__('Change password', 'minpin')}
            </Button>
          </div>
        </form>
      </FormSection>

      <FormSection level={2} title={__('Other devices', 'minpin')}>
        <div className="field--full profile-form">
          <p>
            {profile.other_sessions === 0
              ? __('You are signed in only here.', 'minpin')
              /* translators: %d: number of devices. */
              : sprintf(_n('You are also signed in on %d other device.', 'You are also signed in on %d other devices.', profile.other_sessions, 'minpin'), profile.other_sessions)}
          </p>
          {profile.other_sessions > 0 ? (
            <div className="profile-form__act">
              <Button
                variant="outline"
                loading={doing === 'end-sessions'}
                onClick={() => void send({ do: 'end-sessions' }, __('You are signed out everywhere else.', 'minpin'))}
              >
                {__('Sign out everywhere else', 'minpin')}
              </Button>
            </div>
          ) : null}
        </div>
      </FormSection>
    </Page>
  );
}
