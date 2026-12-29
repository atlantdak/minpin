// The email design as the screens change it: the settings of the design in the
// draft of the group.
import * as React from 'react';
import type { EmailCatalog } from '@core/schemas/emails.schema';
import { fieldsOf, type SettingField, type SettingsGroupSchema, type SettingsValues } from '@core/schemas/settings.schema';
import type { FieldContext } from '../../../GenericSection';
import { valuesEqual } from '../../../lib/draft';
import { isDesignKey } from './designKeys';

export interface Design {
  /** The context of the fields: a change through it is a change of the design. */
  ctx: FieldContext;
  fields: Record<string, SettingField>;
  catalog: EmailCatalog;
  /** Several settings at once. */
  set: (changes: SettingsValues) => void;
  /** The values of the design now, for "Undo". */
  snapshot: () => SettingsValues;
}

export function useDesign(group: SettingsGroupSchema, ctx: FieldContext, catalog: EmailCatalog): Design {
  const fields = React.useMemo(() => fieldsOf(group), [group]);
  const latest = React.useRef(ctx);
  latest.current = ctx;

  return React.useMemo(() => {
    const keys = Object.keys(fields).filter(isDesignKey);
    const set = (changes: SettingsValues) => {
      const { draft, setValue } = latest.current;
      const next = { ...draft, ...changes };
      for (const key of keys) {
        if (!valuesEqual(next[key], draft[key])) setValue(key, next[key]);
      }
      // Two changes before the next render build on each other.
      latest.current = { ...latest.current, draft: next };
    };
    return {
      ctx: { ...ctx, setValue: (key, value) => set({ [key]: value }) },
      fields,
      catalog,
      set,
      snapshot: () => Object.fromEntries(keys.map((key) => [key, latest.current.draft[key]])),
    };
  }, [fields, catalog, ctx]);
}
