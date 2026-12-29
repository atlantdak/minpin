// Gives a MinPin role to a user of this site, or replaces the one they have.
// Opened from a person's row the user is known; from "Give a role" they are
// found by name or email first.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { MIN_SEARCH, giveRole, useTeamSearch } from '@core/queries/useTeam';
import type { GuideRole, TeamMember } from '@core/schemas/team.schema';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { Dialog } from '@web/components/overlay/Dialog';
import { Button } from '@web/components/ui/Button';
import { Combobox, type ComboboxItem } from '@web/components/ui/Combobox';
import { IconAlertCircle, IconInfo } from '@web/components/ui/Icons';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { RoleCards } from './RoleCards';
import { ADMINISTRATOR, changeText, lockText, roleName } from './teamText';

export interface RoleDialogProps {
  /** Whose role; 'new': a user to be found; null: closed. */
  target: TeamMember | 'new' | null;
  roles: GuideRole[];
  onClose: () => void;
  onSaved: () => void;
}

const USER = 'team-user';
const TYPING_PAUSE = 250;
/** The server has already searched. */
const asFound = (_text: string, items: ComboboxItem[]) => items;

export function RoleDialog({ target, roles, onClose, onSaved }: RoleDialogProps) {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const [user, setUser] = React.useState<TeamMember | null>(null);
  const [role, setRole] = React.useState('');
  const [text, setText] = React.useState('');
  const [error, setError] = React.useState<string | null>(null);
  const [saving, setSaving] = React.useState(false);
  const firstField = React.useRef<HTMLElement | null>(null);

  const typed = text.trim();
  const query = useDebouncedValue(typed, TYPING_PAUSE);
  const search = useTeamSearch(client, target === 'new' ? query : '');
  const found = typed.length >= MIN_SEARCH && query === typed ? search.data ?? [] : [];

  React.useLayoutEffect(() => {
    firstField.current = target === 'new' ? document.getElementById(USER) : null;
    if (target === null) return;
    setUser(target === 'new' ? null : target);
    setRole(target === 'new' ? '' : target.roles[0] ?? '');
    setText('');
    setError(null);
    setSaving(false);
  }, [target]);

  const has = user?.roles.filter((key) => key !== ADMINISTRATOR) ?? [];
  const isSame = has.length === 1 && has[0] === role;

  let emptyText = __('Nobody found on this site.', 'minpin');
  if (typed.length < MIN_SEARCH) emptyText = __('Type at least 2 letters.', 'minpin');
  else if (query !== typed || search.isFetching) emptyText = __('Searching…', 'minpin');
  else if (search.isError) emptyText = __('The search failed. Try again.', 'minpin');

  const save = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!user || !role || isSame || saving) return;
    setSaving(true);
    setError(null);
    try {
      const saved = await giveRole(client, user.id, role);
      onClose();
      /* translators: 1: a user's name, 2: a role. */
      addNotice('success', sprintf(__('%1$s: the role is now “%2$s”.', 'minpin'), saved.name, roleName(roles, role)));
    } catch (failure) {
      setSaving(false);
      setError(failure instanceof Error ? failure.message : String(failure));
    }
    onSaved();
  };

  const consequences = user && role && !isSame ? changeText(user, role, roles) : [];

  return (
    <Dialog
      open={target !== null}
      onClose={() => {
        if (!saving) onClose();
      }}
      initialFocusRef={firstField}
      /* translators: %s: a user's name. */
      title={target === 'new' || target === null ? __('Give a role', 'minpin') : sprintf(__('Role of %s', 'minpin'), target.name)}
      footer={
        <>
          <Button variant="outline" disabled={saving} onClick={onClose}>{__('Cancel', 'minpin')}</Button>
          <Button type="submit" form="team-role-form" loading={saving} disabled={!user || !role || isSame}>
            {__('Save role', 'minpin')}
          </Button>
        </>
      }
    >
      <form id="team-role-form" className="team-form" onSubmit={(event) => void save(event)}>
        {target === 'new' ? (
          <div className="field">
            <label className="field__label" htmlFor={USER}>{__('User', 'minpin')}</label>
            <Combobox
              id={USER}
              ariaLabel={__('User', 'minpin')}
              placeholder={__('Name or email', 'minpin')}
              disabled={saving}
              items={found.map((person) => ({
                id: String(person.id),
                label: person.name,
                disabled: person.locked !== null,
                detail: person.locked
                  ? lockText(person.locked)
                  : [person.email, ...person.roles.map((key) => roleName(roles, key)), ...person.other_roles].filter(Boolean).join(' · '),
              }))}
              filter={asFound}
              emptyText={emptyText}
              selectedLabel={user?.name ?? ''}
              onChange={setText}
              onSelect={(item) => {
                const person = found.find(({ id }) => String(id) === item.id) ?? null;
                setUser(person);
                setRole(person?.roles[0] ?? '');
                setError(null);
              }}
              renderItem={(item) => (
                <span className="team-form__found">
                  <b>{item.label}</b>
                  <small>{item.detail}</small>
                </span>
              )}
            />
          </div>
        ) : null}
        <RoleCards roles={roles} value={role} disabled={saving} onChange={setRole} />
        <div aria-live="polite">
          {consequences.length > 0 ? (
            <div className="set-note set-note--info">
              <IconInfo size={16} />
              <span>{consequences.map((line) => <span key={line} className="team-form__line">{line}</span>)}</span>
            </div>
          ) : null}
        </div>
        {error ? (
          <p className="set-note set-note--error" role="alert">
            <IconAlertCircle size={16} />
            <span>{error}</span>
          </p>
        ) : null}
      </form>
    </Dialog>
  );
}
