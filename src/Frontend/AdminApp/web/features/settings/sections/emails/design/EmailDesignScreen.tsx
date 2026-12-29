// "Email design" (prototype screenDesign): one look for every email. On the
// left the blocks or the settings of one of them, on the right the preview.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { EmailCatalog } from '@core/schemas/emails.schema';
import type { SettingsGroupSchema, SettingsValues } from '@core/schemas/settings.schema';
import { useEmailPreview } from '@core/queries/useEmailTools';
import { useAppNotices } from '@web/providers/NoticesProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { Button } from '@web/components/ui/Button';
import { IconEdit2, IconEye, IconRotateCcw } from '@web/components/ui/Icons';
import type { FieldContext } from '../../../GenericSection';
import type { EmailBlock } from '../../../routeParams';
import { emailStatus } from '../emailStatus';
import { senderOf } from '../InboxLine';
import { draftToSend } from '../lib/draftToSend';
import { Segmented } from '../Segmented';
import { SendTestButton } from '../SendTestButton';
import { useEmailsNav } from '../useEmailsNav';
import './emailDesign.css';
import { IconLayout, IconPalette } from './designIcons';
import { DesignPreview } from './DesignPreview';
import { BlockInspector } from './BlockInspector';
import { BlockList, blockLinkId } from './BlockList';
import { blockTitle } from './blocks';
import { DESIGN_ORDER, movedBlock, resetValues, sameLook } from './designKeys';
import { ResetDesignDialog } from './ResetDesignDialog';
import { StylePanel } from './StylePanel';
import { useDesign } from './useDesign';

export interface EmailDesignScreenProps {
  group: SettingsGroupSchema;
  ctx: FieldContext;
  catalog: EmailCatalog;
  /** What the address asks for. */
  block?: EmailBlock;
  panel?: 'style';
  preview?: string;
  /** "Show me": the setting that takes the focus next. */
  wanted?: string | null;
  /** Brings the owner to a setting, on whatever tab it is. */
  onShow: (key: string) => void;
}

/** The email in the preview: the asked one, else the first that goes out now. */
function previewedEmail(catalog: EmailCatalog, ctx: FieldContext, key: string | undefined) {
  const { emails } = catalog;
  return (
    emails.find((email) => email.key === key) ??
    emails.find((email) => emailStatus(email, catalog, ctx.draft[email.key] === true) === 'sends') ??
    emails[0]
  );
}

export function EmailDesignScreen({ group, ctx, catalog, block, panel, preview: previewKey, wanted = null, onShow }: EmailDesignScreenProps) {
  const nav = useEmailsNav();
  const design = useDesign(group, ctx, catalog);
  const latest = React.useRef(design);
  latest.current = design;
  const email = previewedEmail(catalog, ctx, previewKey);
  const [dark, setDark] = React.useState(false);
  const [view, setView] = React.useState<'edit' | 'preview'>('edit');
  // The setting must be in sight to take the focus.
  React.useEffect(() => {
    if (wanted) setView('edit');
  }, [wanted]);

  // On a phone the preview opens at its top, and the settings where they were left.
  const layout = React.useRef<HTMLDivElement>(null);
  const editedAt = React.useRef(0);
  const scroller = () => document.querySelector('.app-main__scroll');
  const showView = (next: 'edit' | 'preview') => {
    if (next === 'preview') editedAt.current = scroller()?.scrollTop ?? 0;
    setView(next);
  };
  const shownView = React.useRef(view);
  React.useLayoutEffect(() => {
    if (shownView.current === view) return;
    shownView.current = view;
    if (view === 'preview') layout.current?.scrollIntoView?.({ block: 'start' });
    else scroller()?.scrollTo?.({ top: editedAt.current });
  }, [view]);

  // A block opens on its title; the list takes the focus back to its row.
  const title = React.useRef<HTMLHeadingElement>(null);
  const previousBlock = React.useRef(block);
  React.useEffect(() => {
    const cameFrom = previousBlock.current;
    previousBlock.current = block;
    if (cameFrom === block || wanted) return;
    if (block) title.current?.focus();
    else if (cameFrom) document.getElementById(blockLinkId(cameFrom))?.focus();
  }, [block, wanted]);

  const toSend = draftToSend(group, ctx.base, ctx.draft);
  const state = useEmailPreview(useRestClient(), email.key, toSend.values, { annotate: true, dark });

  const order = ctx.draft[DESIGN_ORDER] as string[];
  const [moved, setMoved] = React.useState('');
  const move = (id: EmailBlock, to: number) => {
    const next = movedBlock(order, id, to);
    if (next === order) return;
    design.set({ [DESIGN_ORDER]: next });
    /* translators: 1: a part of the email, e.g. "Logo", 2: its place, 3: number of parts. */
    setMoved(sprintf(__('%1$s: place %2$d of %3$d.', 'minpin'), blockTitle(id), to + 1, order.length));
  };

  const { addNotice } = useAppNotices();
  const change = (changes: SettingsValues, notice: string) => {
    const before = design.snapshot();
    design.set(changes);
    addNotice({
      status: 'success',
      content: notice,
      actions: [
        {
          label: __('Undo', 'minpin'),
          onClick: () => latest.current.set(Object.fromEntries(Object.keys(changes).map((key) => [key, before[key]]))),
        },
      ],
    });
  };

  const defaults = resetValues(design.fields, ctx.draft, catalog);
  const isStandard = Object.entries(defaults).every(([key, value]) => sameLook(ctx.draft[key], value));
  const [resetting, setResetting] = React.useState(false);

  return (
    <>
      <p className="visually-hidden" role="status">{moved}</p>
      <div className="em-ed-hd">
        <div className="em-ed-hd__txt">
          <span>{__('One look for every email. Changes reach all of them when you save.', 'minpin')}</span>
        </div>
        <div className="em-ed-hd__act">
          <SendTestButton email={email} toSend={toSend} ctx={ctx} fields={design.fields} onInvalid={onShow} />
          <Button variant="outline" size="sm" disabled={isStandard} onClick={() => setResetting(true)}>
            <IconRotateCcw size={16} />
            {__('Reset to default', 'minpin')}
          </Button>
        </div>
      </div>
      <div ref={layout} className="ebld" data-view={wanted ? 'edit' : view}>
        <aside
          className="ebld__panel"
          aria-label={__('Design settings', 'minpin')}
          onKeyDown={(event) => {
            if (event.key !== 'Escape' || event.defaultPrevented || !block) return;
            event.preventDefault();
            nav.openDesign(undefined, email.key);
          }}
        >
          {block ? (
            <BlockInspector
              design={design}
              block={block}
              email={email}
              backLink={nav.designLink(undefined, email.key)}
              onMove={move}
              change={change}
              titleRef={title}
            />
          ) : (
            <>
              <div className="ebld__tabs">
                <Segmented
                  name="eb-panel"
                  label={__('Design settings', 'minpin')}
                  block
                  value={panel ?? 'blocks'}
                  onChange={(next) => nav.openDesign(undefined, email.key, { panel: next === 'style' ? 'style' : undefined, replace: true })}
                  options={[
                    { value: 'blocks', label: __('Blocks', 'minpin'), icon: <IconLayout /> },
                    { value: 'style', label: __('Style', 'minpin'), icon: <IconPalette /> },
                  ]}
                />
              </div>
              {panel === 'style' ? (
                <StylePanel design={design} change={change} />
              ) : (
                <div className="eb-sec">
                  <h3 className="eb-sec__t">
                    {__('Top to bottom', 'minpin')}
                    <small>{__('Drag to reorder', 'minpin')}</small>
                  </h3>
                  <BlockList design={design} linkTo={(id) => nav.designLink(id, email.key)} onMove={move} />
                  <p className="eb-hint">{__('Choose a block to change it. The preview outlines it.', 'minpin')}</p>
                </div>
              )}
            </>
          )}
        </aside>
        <div className="ebld__canvas">
          <DesignPreview
            email={email}
            catalog={catalog}
            draft={ctx.draft}
            sender={senderOf(design.fields, ctx.draft)}
            state={state}
            block={block}
            dark={dark}
            onDark={setDark}
            onEmail={(key) => nav.openDesign(block, key, { panel, replace: true })}
          />
        </div>
        <div className="ebld__switch">
          <Segmented
            name="eb-view"
            label={__('Show', 'minpin')}
            block
            value={view}
            onChange={showView}
            options={[
              { value: 'edit', label: __('Edit', 'minpin'), icon: <IconEdit2 size={16} /> },
              { value: 'preview', label: __('Preview', 'minpin'), icon: <IconEye size={16} /> },
            ]}
          />
        </div>
      </div>
      <ResetDesignDialog
        open={resetting}
        onClose={() => setResetting(false)}
        onReset={() => {
          setResetting(false);
          change(defaults, __('The email design is back to the standard look.', 'minpin'));
        }}
      />
    </>
  );
}
