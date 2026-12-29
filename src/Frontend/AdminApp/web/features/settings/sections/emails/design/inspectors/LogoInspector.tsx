// The logo: a picture from the Media Library. An address saved in the old
// settings keeps working and is shown as the current logo.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { useMediaPicker } from '@web/components/media/useMediaPicker';
import { Button } from '@web/components/ui/Button';
import { IconAlertTriangle, IconInfo } from '@web/components/ui/Icons';
import { FieldError } from '../../../../fields/FieldShell';
import { IconImage } from '../designIcons';
import { DesignField, DesignNote, RangeField, SegField } from '../fields';
import { currentLogo, isLogoMissing } from '../logo';
import type { InspectorProps } from './types';

const LOGO_ID = 'design_logo_id';

export function LogoInspector({ design, change }: InspectorProps) {
  const { ctx, catalog } = design;
  const { draft } = ctx;
  const controlId = `${ctx.idPrefix}-${LOGO_ID}`;
  const logo = currentLogo(draft, catalog);
  const [refused, setRefused] = React.useState<string | null>(null);
  const picker = useMediaPicker({
    title: __('Choose a logo for your emails', 'minpin'),
    button: __('Use as logo', 'minpin'),
    onPick: (picture) => {
      setRefused(null);
      design.set({ [LOGO_ID]: picture.id });
    },
    onError: setRefused,
    svgError: __('Emails can’t show SVG. Choose a PNG or JPG.', 'minpin'),
  });
  const choose = () => picker.open(Number(draft[LOGO_ID]) || 0);

  // "Remove" goes away with the logo: the focus moves to the button that is left.
  const [removed, setRemoved] = React.useState(false);
  React.useEffect(() => {
    if (!removed) return;
    document.getElementById(controlId)?.focus();
    setRemoved(false);
  }, [removed, controlId]);
  const remove = () => {
    change({ [LOGO_ID]: 0, email_logo_url: '' }, __('Logo removed.', 'minpin'));
    setRefused(null);
    setRemoved(true);
  };

  const error = refused ?? ctx.errors[LOGO_ID] ?? null;
  const describedBy = error ? `${controlId}-error` : undefined;
  // The picture is seen on the color it will stand on.
  const behind = draft.design_logo_placement === 'card' ? draft.email_body_bg_color : draft.email_bg_color;

  return (
    <>
      {isLogoMissing(draft, ctx.base, catalog) ? (
        <DesignNote tone="warn" icon={<IconAlertTriangle size={16} />}>
          {__('Your logo was deleted from the Media Library, so emails go out without it. Choose another one.', 'minpin')}
        </DesignNote>
      ) : null}
      {logo ? (
        <div className="eb-logo">
          <span className="eb-logo__pic" style={{ background: String(behind) }}>
            <img src={logo.url} alt="" />
          </span>
          <span className="eb-logo__txt">
            <span className="eb-logo__name" title={logo.url}>{logo.name}</span>
            <span className="eb-logo__meta">
              {logo.source === 'brand' ? __('The logo of your brand', 'minpin') : null}
              {logo.source === 'url' ? __('From a web address', 'minpin') : null}
              {logo.source === 'media' ? logo.meta || __('From the Media Library', 'minpin') : null}
            </span>
            <span className="eb-logo__act">
              <button type="button" id={controlId} className="set-linkb eb-link" disabled={!picker.available} aria-describedby={describedBy} onClick={choose}>
                {__('Replace', 'minpin')}
              </button>
              {logo.source === 'brand' ? null : (
                <button type="button" className="set-linkb eb-link" onClick={remove}>
                  {__('Remove', 'minpin')}
                </button>
              )}
            </span>
          </span>
        </div>
      ) : (
        <div className="eb-logo eb-logo--empty">
          <IconImage size={22} />
          <span className="eb-logo__meta">
            {__('PNG or JPG, at least twice as wide as shown. A transparent background works best.', 'minpin')}
          </span>
          <Button id={controlId} variant="outline" size="sm" disabled={!picker.available} aria-describedby={describedBy} onClick={choose}>
            {__('Choose from Media Library', 'minpin')}
          </Button>
        </div>
      )}
      {error ? <FieldError id={`${controlId}-error`} message={error} /> : null}
      {picker.available ? null : (
        <DesignNote icon={<IconInfo size={16} />}>
          {__('Your account can’t upload files. Ask a site administrator to choose the logo.', 'minpin')}
        </DesignNote>
      )}
      {logo ? <RangeField design={design} name="design_logo_width" /> : null}
      <SegField design={design} name="design_logo_align" icons />
      <SegField design={design} name="design_logo_placement" />
      <DesignField design={design} name="design_logo_link" help={catalog.site.link} />
    </>
  );
}
