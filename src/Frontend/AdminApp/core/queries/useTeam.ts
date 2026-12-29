// Team and access: the holders of MinPin roles, the search among the site's users, the guide to the roles.
import { useCallback } from 'react';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import {
  InvitationSchema, RoleGuideSchema, TeamMemberSchema, TeamPageSchema, TeamSearchSchema,
  type Invitation, type RoleGuide, type TeamMember, type TeamPage,
} from '@core/schemas/team.schema';

const KEY = 'team';
export const MIN_SEARCH = 2;

export function useRoleGuide(client: RestClient) {
  return useQuery<RoleGuide>({
    queryKey: [KEY, 'roles'],
    queryFn: async () => RoleGuideSchema.parse(await client.get<unknown>('/team/roles')),
    staleTime: Infinity,
  });
}

export function useTeamMembers(client: RestClient, page: number, search: string) {
  return useQuery<TeamPage>({
    queryKey: [KEY, 'members', page, search],
    queryFn: async () => TeamPageSchema.parse(await client.get<unknown>(`/team/members?page=${page}&search=${encodeURIComponent(search)}`)),
    placeholderData: keepPreviousData,
    // Links and schedules are edited on other screens.
    staleTime: 0,
  });
}

export function useTeamSearch(client: RestClient, text: string) {
  return useQuery<TeamMember[]>({
    queryKey: [KEY, 'search', text],
    queryFn: async () => TeamSearchSchema.parse(await client.get<unknown>(`/team/users?search=${encodeURIComponent(text)}`)).items,
    enabled: text.length >= MIN_SEARCH,
    staleTime: 0,
  });
}

/** One user of this site; no answer for a viewer who does not manage the team. */
export function useTeamUser(client: RestClient, id: number | null) {
  return useQuery<TeamMember>({
    queryKey: [KEY, 'user', id],
    queryFn: async () => TeamMemberSchema.parse(await client.get<unknown>(`/team/users/${id}`)),
    enabled: id !== null,
    retry: false,
    staleTime: 0,
  });
}

/** Re-reads the members and drops found users: both show roles. */
export function useRefreshTeam(): () => void {
  const qc = useQueryClient();
  return useCallback(() => {
    void qc.invalidateQueries({ queryKey: [KEY, 'members'] });
    void qc.invalidateQueries({ queryKey: [KEY, 'user'] });
    qc.removeQueries({ queryKey: [KEY, 'search'] });
  }, [qc]);
}

export async function giveRole(client: RestClient, userId: number, role: string): Promise<TeamMember> {
  return TeamMemberSchema.parse(await client.put<unknown>(`/team/members/${userId}`, { role }));
}

/** Says what the user was shown to be left with; the server refuses when that is no longer so. */
export async function removeRole(client: RestClient, member: TeamMember): Promise<TeamMember> {
  return TeamMemberSchema.parse(await client.delete<unknown>(`/team/members/${member.id}?outcome=${member.after_removal}`));
}

export async function invite(client: RestClient, person: { name: string; email: string; role: string }): Promise<Invitation> {
  return InvitationSchema.parse(await client.post<unknown>('/team/members', person));
}

export async function saveAccount(client: RestClient, userId: number, fields: { name?: string; email?: string }): Promise<TeamMember> {
  return TeamMemberSchema.parse(await client.put<unknown>(`/team/users/${userId}`, fields));
}

export async function sendPasswordLink(client: RestClient, userId: number): Promise<void> {
  await client.post(`/team/users/${userId}/password-link`);
}

export async function endSessions(client: RestClient, userId: number): Promise<void> {
  await client.delete(`/team/users/${userId}/sessions`);
}
