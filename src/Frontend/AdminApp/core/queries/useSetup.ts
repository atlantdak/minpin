import { useQuery } from '@tanstack/react-query';
import type { RestClient } from '@core/api/restClient';
import { SetupPlanSchema, SetupPromptSchema, type SetupPlan } from '@core/schemas/setup.schema';

/** The request for the AI; the words about the business go after its last line. */
export function useSetupPrompt(client: RestClient) {
  return useQuery<string>({
    queryKey: ['setup'],
    queryFn: async () => SetupPromptSchema.parse(await client.get<unknown>('/setup')).prompt,
    staleTime: Infinity,
  });
}

/** Says what the file would create, or what is wrong in it. Changes nothing. */
export async function planSetup(client: RestClient, file: string): Promise<SetupPlan> {
  return SetupPlanSchema.parse(await client.post<unknown>('/setup/plan', { setup: file }));
}

export async function applySetup(client: RestClient, file: string): Promise<SetupPlan> {
  return SetupPlanSchema.parse(await client.post<unknown>('/setup/apply', { setup: file }));
}
