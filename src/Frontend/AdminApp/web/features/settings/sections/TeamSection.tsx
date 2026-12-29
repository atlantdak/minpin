// "Team and access": who holds a MinPin role, giving, changing and removing it,
// and what each role can do. Nothing here is a setting: every change is saved
// at once, so the screen has no save bar.
import * as React from 'react';
import { useEffect, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { brand } from '@core/brand';
import { removeRole, useRefreshTeam, useRoleGuide, useTeamMembers } from '@core/queries/useTeam';
import type { TeamMember } from '@core/schemas/team.schema';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { ConfirmDialog } from '@web/components/feedback/ConfirmDialog';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { FilterBar } from '@web/components/patterns/FilterBar';
import { FormSection } from '@web/components/patterns/FormSection';
import { Pagination } from '@web/components/patterns/Pagination';
import { Button } from '@web/components/ui/Button';
import { IconPlus } from '@web/components/ui/Icons';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { EmployeeDialog } from './team/EmployeeDialog';
import { InviteDialog } from './team/InviteDialog';
import { MemberRow } from './team/MemberRow';
import { RoleDialog } from './team/RoleDialog';
import { RoleGuideCard } from './team/RoleGuideCard';
import { removalText } from './team/teamText';

const messageOf = (error: unknown): string => (error instanceof Error ? error.message : String(error));

export function TeamSection() {
  const client = useRestClient();
  const { addNotice } = useAppNotices();
  const refresh = useRefreshTeam();
  const [page, setPage] = useState(1);
  const guide = useRoleGuide(client);
  const [text, setText] = useState('');
  const search = useDebouncedValue(text.trim(), 250);
  useEffect(() => setPage(1), [search]);
  const members = useTeamMembers(client, page, search);
  /** null: closed; 'new': the user is chosen in the dialog. */
  const [editing, setEditing] = useState<TeamMember | 'new' | null>(null);
  const [inviting, setInviting] = useState(false);
  const [linking, setLinking] = useState<TeamMember | null>(null);
  const [removing, setRemoving] = useState<TeamMember | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const failed = guide.isError ? guide : members.isError ? members : null;
  if (failed) {
    return (
      <ErrorState
        title={__('The team could not be loaded.', 'minpin')}
        message={messageOf(failed.error)}
        onRetry={() => void failed.refetch()}
      />
    );
  }
  if (!guide.data || !members.data) return <FormSkeleton />;

  const { roles, can } = guide.data;
  const { items, total, per_page: perPage } = members.data;
  const pageCount = Math.max(1, Math.ceil(total / perPage));

  const remove = async (member: TeamMember) => {
    setRemoving(null);
    setBusyId(member.id);
    try {
      await removeRole(client, member);
      /* translators: %s: a user's name. */
      addNotice('success', sprintf(__('%s no longer has access.', 'minpin'), member.name));
      // The last one on the last page: that page is gone.
      if (items.length === 1 && page > 1) setPage(page - 1);
    } catch (error) {
      addNotice('error', messageOf(error));
    } finally {
      setBusyId(null);
      refresh();
    }
  };

  return (
    <>
      <FormSection
        className="team-card"
        title={__('People with access', 'minpin')}
        description={sprintf(/* translators: %s: name of the product. */ __('Everybody with a %s role, and the administrators of the site.', 'minpin'), brand().name)}
        headerExtra={
          <div className="team__add">
            <Button variant={can.invite ? 'outline' : 'primary'} onClick={() => setEditing('new')}>{__('Give a role', 'minpin')}</Button>
            {can.invite ? (
              <Button onClick={() => setInviting(true)}>
                <IconPlus size={16} />
                {__('Invite', 'minpin')}
              </Button>
            ) : null}
          </div>
        }
      >
        {can.search ? (
          <div className="field--full">
            <FilterBar searchValue={text} searchPlaceholder={__('Name or email', 'minpin')} onSearchChange={setText} />
          </div>
        ) : null}
        <ul className="field--full team">
          {items.map((member) => (
            <MemberRow
              key={member.id}
              member={member}
              roles={roles}
              isBusy={busyId === member.id}
              onChange={() => setEditing(member)}
              onRemove={() => setRemoving(member)}
              onLink={() => setLinking(member)}
              onSaved={refresh}
            />
          ))}
        </ul>
        {items.length === 0 ? <p className="field--full team__meta" role="status">{__('Nobody found in the team.', 'minpin')}</p> : null}
        {pageCount > 1 ? (
          <Pagination
            className="field--full"
            page={page}
            pageCount={pageCount}
            totalItems={total}
            pageSize={perPage}
            pageSizes={[perPage]}
            onPageChange={setPage}
            onPageSizeChange={() => undefined}
          />
        ) : null}
        <p className="field--full team__links">
          {can.invite
            ? __('“Give a role” is for people who already have an account on this site, “Invite” for new ones.', 'minpin')
            : __('Only people who already have an account on this site can get a role here.', 'minpin')}
        </p>
      </FormSection>
      <RoleGuideCard guide={guide.data} />
      <RoleDialog
        target={editing}
        roles={roles}
        onClose={() => setEditing(null)}
        onSaved={refresh}
      />
      {inviting ? (
        <InviteDialog
          roles={roles}
          onClose={() => setInviting(false)}
          onInvited={(member) => {
            refresh();
            if (member?.problem === 'no_employee') setLinking(member);
          }}
        />
      ) : null}
      {linking ? <EmployeeDialog member={linking} onClose={() => setLinking(null)} onSaved={refresh} /> : null}
      <ConfirmDialog
        isOpen={removing !== null}
        /* translators: %s: a user's name. */
        title={removing ? sprintf(__('Remove the access of %s?', 'minpin'), removing.name) : ''}
        message={removing ? removalText(removing).map((line) => <p key={line}>{line}</p>) : null}
        warning={null}
        confirmLabel={__('Remove access', 'minpin')}
        cancelLabel={__('Cancel', 'minpin')}
        destructive
        onConfirm={() => removing && void remove(removing)}
        onCancel={() => setRemoving(null)}
      />
    </>
  );
}
