// Keys typed into secret fields. The draft of a section holds only SECRET_ENTERED;
// the key itself waits here, outside React state and the query cache, until the
// request is built. Saved keys never come from the server: it answers with a mask.
import type { SettingsValues } from '@core/schemas/settings.schema';

/** What a draft holds instead of a typed key. */
export const SECRET_ENTERED = '\u0000entered';

export interface SecretVault {
  put(groupId: string, key: string, secret: string): void;
  forget(groupId: string, key?: string): void;
  /** The changes with the typed keys in place of SECRET_ENTERED — only for the request. */
  reveal(groupId: string, changes: SettingsValues): SettingsValues;
}

export function createSecretVault(): SecretVault {
  const byGroup = new Map<string, Map<string, string>>();
  return {
    put(groupId, key, secret) {
      if (!byGroup.has(groupId)) byGroup.set(groupId, new Map());
      byGroup.get(groupId)!.set(key, secret);
    },
    forget(groupId, key) {
      if (key === undefined) byGroup.delete(groupId);
      else byGroup.get(groupId)?.delete(key);
    },
    reveal(groupId, changes) {
      const out: SettingsValues = {};
      for (const [key, value] of Object.entries(changes)) {
        if (value !== SECRET_ENTERED) out[key] = value;
        else {
          const secret = byGroup.get(groupId)?.get(key);
          if (secret !== undefined) out[key] = secret;
        }
      }
      return out;
    },
  };
}
