// The Customer emails section: which of its screens the address asks for, and
// where the keyboard focus goes when they change.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import type { EmailCatalog } from '@core/schemas/emails.schema';
import { useEmailCatalog } from '@core/queries/useEmailTools';
import { useRoute } from '@web/router/RouterProvider';
import { useRestClient } from '@web/providers/RestClientProvider';
import { ErrorState } from '@web/components/feedback/ErrorState';
import { FormSkeleton } from '@web/components/feedback/FormSkeleton';
import type { FieldContext } from '../GenericSection';
import type { SectionBodyProps } from '../sectionRegistry';
import type { EmailBlock } from '../routeParams';
import { placeOfKey } from './emails/design/designKeys';
import { EmailDesignScreen } from './emails/design/EmailDesignScreen';
import { EmailEditScreen } from './emails/EmailEditScreen';
import { EmailsListScreen } from './emails/EmailsListScreen';
import { emailSubscreen, hasDesign, isDesignOpen, openEmailKey } from './emails/openEmail';
import { DESIGN_LINK_ID, editLinkId, useEmailsNav } from './emails/useEmailsNav';

/** The design as a screen; the others are keys of emails and null, the list. */
const DESIGN = 'design';

export function EmailsSection({ group, base, draft, setValue, touch, errors, hooks }: SectionBodyProps) {
  const catalog = useEmailCatalog(useRestClient());
  const nav = useEmailsNav();
  const params = useRoute()?.params ?? {};
  const open = isDesignOpen(group, params) ? DESIGN : openEmailKey(group, params);
  const ctx: FieldContext = { base, draft, setValue, touch, errors, idPrefix: `set-${group.id}` };

  // "Show me" of a save error: the screen with the field, then the field.
  const [wanted, setWanted] = React.useState<string | null>(null);
  const latest = React.useRef({ nav, preview: params.preview });
  latest.current = { nav, preview: params.preview };
  const reveal = React.useCallback(
    (key: string) => {
      const section = group.sections.find((s) => s.fields.some((field) => field.key === key));
      const place = placeOfKey(key);
      const { nav: go, preview } = latest.current;
      if (place && hasDesign(group)) go.openDesign(place.block, preview, place);
      else if (section && openEmailKey(group, { email: section.id })) go.openEmail(section.id);
      else go.openList();
      setWanted(key);
    },
    [group],
  );
  React.useEffect(() => {
    hooks.setReveal(reveal);
    return () => hooks.setReveal(null);
  }, [hooks, reveal]);

  // Otherwise the new screen itself takes the focus; back in the list — the
  // link the owner came by.
  const screenRef = React.useRef<HTMLDivElement>(null);
  const previous = React.useRef(open);
  React.useEffect(() => {
    const cameFrom = previous.current;
    previous.current = open;
    const field = wanted ? document.getElementById(`${ctx.idPrefix}-${wanted}`) : null;
    if (field) {
      field.focus();
      setWanted(null);
      return;
    }
    // A wanted field that is not here yet comes with the next screen.
    if (cameFrom === open) return;
    setWanted(null);
    if (open) {
      document.querySelector('.app-main__scroll')?.scrollTo?.({ top: 0 });
      screenRef.current?.focus({ preventScroll: true });
    } else if (cameFrom) {
      document.getElementById(cameFrom === DESIGN ? DESIGN_LINK_ID : editLinkId(cameFrom))?.focus();
    }
  }, [open, wanted, ctx.idPrefix, params.block, params.panel]);

  if (!open) return <EmailsListScreen group={group} ctx={ctx} catalog={catalog} />;

  const screenOf = (loaded: EmailCatalog): React.ReactNode => {
    if (open === DESIGN) {
      return (
        <EmailDesignScreen
          group={group}
          ctx={ctx}
          catalog={loaded}
          block={params.block as EmailBlock | undefined}
          panel={params.panel === 'style' ? 'style' : undefined}
          preview={params.preview}
          wanted={wanted}
          onShow={reveal}
        />
      );
    }
    const email = loaded.emails.find((item) => item.key === open);
    return email ? <EmailEditScreen key={open} group={group} ctx={ctx} email={email} catalog={loaded} /> : null;
  };
  const screen = catalog.data ? screenOf(catalog.data) : null;
  return (
    <div className="em-screen" ref={screenRef} role="region" aria-label={emailSubscreen(group, params)?.title} tabIndex={-1}>
      {screen ??
        (catalog.isError ? (
          <ErrorState
            title={open === DESIGN ? __('The email design could not be loaded.', 'minpin') : __('This email could not be loaded.', 'minpin')}
            message={catalog.error instanceof Error ? catalog.error.message : undefined}
            onRetry={() => void catalog.refetch()}
          />
        ) : (
          <FormSkeleton />
        ))}
    </div>
  );
}
