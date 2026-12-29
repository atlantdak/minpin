// The signed-in user's own account. Every change answers with the whole profile.
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { ProfileSchema, type Profile } from '@core/schemas/profile.schema';

const KEY = ['profile'];

export function useProfile(client: RestClient) {
  return useQuery<Profile>({
    queryKey: KEY,
    queryFn: async () => ProfileSchema.parse(await client.get<unknown>('/profile')),
    staleTime: 0,
  });
}

export type ProfileChange =
  | { do: 'rename'; name: string }
  | { do: 'request-email'; email: string }
  | { do: 'cancel-email' }
  | { do: 'confirm-email'; key: string }
  | { do: 'change-password'; current: string; next: string }
  | { do: 'end-sessions' };

export function sendProfileChange(client: RestClient, change: ProfileChange): Promise<unknown> {
  switch (change.do) {
    case 'rename':
      return client.put('/profile', { name: change.name });
    case 'request-email':
      return client.post('/profile/email', { email: change.email });
    case 'cancel-email':
      return client.delete('/profile/email');
    case 'confirm-email':
      return client.post('/profile/email/confirm', { key: change.key });
    case 'change-password':
      return client.post('/profile/password', { current_password: change.current, new_password: change.next });
    case 'end-sessions':
      return client.delete('/profile/sessions');
  }
}

export function useChangeProfile(client: RestClient) {
  const qc = useQueryClient();
  return useMutation<Profile, Error, ProfileChange>({
    mutationFn: async (change) => ProfileSchema.parse(await sendProfileChange(client, change)),
    onSuccess: (profile) => qc.setQueryData(KEY, profile),
  });
}
