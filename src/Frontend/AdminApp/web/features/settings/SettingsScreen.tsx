// The settings screen: sections from the REST description, the open section
// in the address (`tab`), drafts per section, and the save bar underneath.
// Wide and narrow layouts are both in the markup; the `pane` container of
// `.settings-page` picks one (admin-spa.css, "SETTINGS SCREEN").
import * as React from 'react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { useRoute, useSetRoute } from '@web/router/RouterProvider';
import { useDocumentTitle } from '@web/router/documentTitle';
import { useRestClient } from '@web/providers/RestClientProvider';
import { useSettingsIndex } from '@core/queries/useSettings';
import { fieldsOf, type SettingValue } from '@core/schemas/settings.schema';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import { Sk, Skeleton } from '@web/components/feedback/Skeleton';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { SettingsHeader } from './SettingsHeader';
import { SettingsNav } from './SettingsNav';
import { SettingsSaveBar } from './SettingsSaveBar';
import { GenericSection } from './GenericSection';
import { sectionModule } from './sectionRegistry';
import { useSettingsDrafts } from './useSettingsDrafts';
import { SECRET_ENTERED, createSecretVault } from './lib/secrets';
import { useSaveShortcut } from './useSaveShortcut';
import { useLeaveGuard } from './useLeaveGuard';
import { LeaveDialog } from './LeaveDialog';
import { changedErrors, editableChanged, useSaveHooks, useSaveSection, useSectionFeedback } from './useSaveSection';

const errorText = (error: unknown): string | undefined => (error instanceof Error ? error.message : undefined);

export function SettingsScreen() {
  const client = useRestClient();
  const route = useRoute();
  const setRoute = useSetRoute();
  const index = useSettingsIndex(client);

  // Regular groups in the server's order, then the developer ones.
  const groups = useMemo(() => {
    const schema = index.data?.schema ?? [];
    return [...schema.filter((g) => !g.developer), ...schema.filter((g) => g.developer)];
  }, [index.data]);

  const tab = route?.tab ?? null;
  const tabGroup = tab ? groups.find((g) => g.id === tab) ?? null : null;
  const [lastOpen, setLastOpen] = useState<string | null>(null);
  useEffect(() => {
    if (tabGroup) setLastOpen(tabGroup.id);
  }, [tabGroup]);

  const current =
    tabGroup ??
    (!tab && lastOpen ? groups.find((g) => g.id === lastOpen) ?? null : null) ??
    groups.find((g) => !g.developer) ??
    groups[0] ??
    null;
  const currentId = current?.id ?? null;
  const isIndex = !tab;
  const subscreen = (tabGroup && route && sectionModule(tabGroup.id).subscreen?.(tabGroup, route.params)) || null;

  // Tab title: the plain "Settings" from the narrow/no-tab index, the open
  // section's own label once one is open (review fix 10).
  useDocumentTitle(isIndex ? __('Settings', 'minpin') : (subscreen?.title ?? current?.label ?? __('Settings', 'minpin')));

  // A section that is not in the description: the address must not stay wrong.
  useEffect(() => {
    if (!index.data || !tab || tabGroup || !current) return;
    setRoute({ tab: current.id, params: {} }, { replace: true });
  }, [index.data, tab, tabGroup, current, setRoute]);

  const drafts = useSettingsDrafts(currentId);
  const feedback = useSectionFeedback();
  const { hooks, slots } = useSaveHooks();
  const secrets = useRef(createSecretVault()).current;
  const { save, saving } = useSaveSection({ groups, currentId, drafts, feedback, slots, secrets });

  const fields = useMemo(() => (current ? fieldsOf(current) : {}), [current]);
  const { base, draft } = drafts;
  const changed = current && base && draft ? editableChanged(current, base, draft) : [];
  const errors = current && base && draft ? feedback.visible(current.id, changedErrors(current, base, draft)) : {};

  const setValue = useCallback(
    (key: string, value: SettingValue) => {
      if (!currentId) return;
      if (fields[key]?.secret && value !== '' && value !== drafts.base?.[key]) {
        secrets.put(currentId, key, String(value));
        drafts.setValue(key, SECRET_ENTERED);
      } else {
        secrets.forget(currentId, key);
        drafts.setValue(key, value);
      }
      feedback.clearServerError(currentId, key);
      if (typeof value === 'boolean') {
        // A switch may be the answer to what the server said about the fields next to it.
        const section = current?.sections.find((s) => s.fields.some((f) => f.key === key));
        section?.fields.forEach((f) => feedback.clearServerError(currentId, f.key));
      }
    },
    [currentId, current, fields, secrets, drafts, feedback],
  );
  const touch = useCallback((key: string) => currentId && feedback.touch(currentId, key), [currentId, feedback]);

  // Drop a group's draft with its touches, errors and the section's own flags.
  const { discard: discardDraft } = drafts;
  const discardGroup = useCallback(
    (groupId: string) => {
      discardDraft(groupId);
      secrets.forget(groupId);
      feedback.reset(groupId);
      if (groupId === currentId) slots.current.reset?.();
    },
    [discardDraft, secrets, feedback, currentId, slots],
  );
  const discard = () => {
    if (currentId) discardGroup(currentId);
  };

  const dirtyGroups = drafts.dirtyGroups();
  const leave = useLeaveGuard({ dirtyGroups, currentId, discardGroup, save });
  const leavingGroup = leave.leavingGroupId ? groups.find((g) => g.id === leave.leavingGroupId) ?? null : null;
  const leavingValues = leavingGroup ? drafts.valuesOf(leavingGroup.id) : null;

  const saveCurrent = () => {
    if (currentId) void save(currentId);
  };
  useSaveShortcut(changed.length > 0 && !saving, saveCurrent);

  let content: React.ReactNode;
  if (index.isError) {
    content = (
      <ErrorState title={__('Settings could not be loaded.', 'minpin')} message={errorText(index.error)} onRetry={() => void index.refetch()} />
    );
  } else if (index.isLoading || !current) {
    content = (
      <div className="set">
        <Skeleton className="snav">
          <div className="snav__grp">
            {[50, 70, 60, 55, 70, 45].map((w, i) => <div key={i} className="snav__it"><Sk w={`${w}%`} /></div>)}
          </div>
        </Skeleton>
        <div className="set__content">
          <Skeleton className="sec-hd"><Sk w={260} h={20} /></Skeleton>
          <FormSkeleton />
        </div>
      </div>
    );
  } else {
    const module = sectionModule(current.id);
    const Body = module.Body ?? GenericSection;
    content = (
      <div className={subscreen ? 'set set--sub' : 'set'}>
        {subscreen ? null : (
          <SettingsNav groups={groups} currentId={current.id} isIndex={isIndex} isDirty={drafts.isDirty} />
        )}
        <div className="set__content">
          {subscreen ? null : (
            <div className="sec-hd">
              <h2>{current.label}</h2>
              {current.description ? <p>{current.description}</p> : null}
            </div>
          )}
          {drafts.isError ? (
            <ErrorState
              title={__('This section could not be loaded.', 'minpin')}
              message={errorText(drafts.error)}
              onRetry={drafts.refetch}
            />
          ) : base && draft ? (
            <Body
              key={current.id}
              group={current}
              base={base}
              draft={draft}
              setValue={setValue}
              touch={touch}
              errors={errors}
              hooks={hooks}
            />
          ) : (
            <FormSkeleton />
          )}
        </div>
      </div>
    );
  }

  return (
    <div className={`page settings-page ${isIndex ? 'page--set-idx' : 'page--set-sec'}`}>
      <SettingsHeader group={current} isIndex={isIndex} subscreen={subscreen} />
      {content}
      {/* A section without fields (Team and access) has nothing to save. */}
      {current && Object.keys(fields).length === 0 ? null : (
        <SettingsSaveBar
          groupLabel={current?.label ?? ''}
          changed={changed}
          fields={fields}
          saving={saving}
          onDiscard={discard}
          onSave={saveCurrent}
        />
      )}
      <LeaveDialog
        open={leavingGroup !== null}
        groupLabel={leavingGroup?.label ?? ''}
        changed={leavingGroup && leavingValues ? editableChanged(leavingGroup, leavingValues.base, leavingValues.draft) : []}
        fields={leavingGroup ? fieldsOf(leavingGroup) : {}}
        onStay={leave.stay}
        onDiscard={leave.discardAndGo}
        onSave={() => void leave.saveAndGo()}
      />
    </div>
  );
}
