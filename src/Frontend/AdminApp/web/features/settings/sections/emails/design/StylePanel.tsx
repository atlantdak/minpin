// The Style tab: the ready styles, and what belongs to the whole email.
import * as React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import type { SettingsValues } from '@core/schemas/settings.schema';
import { DesignField, RangeField, SegField } from './fields';
import { presetEdited } from './designKeys';
import { PresetTile } from './PresetTile';
import type { Design } from './useDesign';

export interface StylePanelProps {
  design: Design;
  change: (changes: SettingsValues, notice: string) => void;
}

export function StylePanel({ design, change }: StylePanelProps) {
  const { ctx, catalog, fields } = design;
  const edited = presetEdited(ctx.draft, catalog);
  const choose = (key: string) => {
    const preset = catalog.presets[key];
    if (key === ctx.draft.design_style && !edited) return;
    const values = Object.fromEntries(Object.entries(preset.values).filter(([name]) => fields[name]));
    /* translators: %s: the name of a style, e.g. "Calm". */
    if (edited) change(values, sprintf(__('Style “%s” replaced your changes.', 'minpin'), preset.label));
    else design.set(values);
  };
  return (
    <>
      <div className="eb-sec">
        <h3 className="eb-sec__t">{__('Ready styles', 'minpin')}</h3>
        <div className="eb-presets" role="group" id={`${ctx.idPrefix}-design_style`} aria-label={__('Ready styles', 'minpin')} tabIndex={-1}>
          {Object.entries(catalog.presets).map(([key, preset]) => (
            <PresetTile key={key} preset={preset} chosen={ctx.draft.design_style === key} edited={edited} onChoose={() => choose(key)} />
          ))}
        </div>
        <p className="eb-hint">{__('A style changes colors, fonts and shapes. Your logo, button words and footer stay.', 'minpin')}</p>
      </div>
      <div className="eb-sec">
        <h3 className="eb-sec__t">{__('Page', 'minpin')}</h3>
        <div className="eb-fields">
          <DesignField
            design={design}
            name="email_bg_color"
            help={__('Around the email. Email apps on phones may show it edge to edge.', 'minpin')}
          />
          <DesignField design={design} name="email_body_bg_color" />
          <RangeField design={design} name="design_card_radius" help={__('Outlook on Windows shows square corners.', 'minpin')} />
        </div>
      </div>
      <div className="eb-sec">
        <h3 className="eb-sec__t">{__('Fonts', 'minpin')}</h3>
        <div className="eb-fields">
          <DesignField design={design} name="design_font" />
          <DesignField
            design={design}
            name="design_heading_font"
            help={__('Only fonts every email app has. Web fonts often don’t load in email.', 'minpin')}
          />
        </div>
      </div>
      <div className="eb-sec">
        <h3 className="eb-sec__t">{__('Dark mode in email apps', 'minpin')}</h3>
        <div className="eb-fields">
          <SegField
            design={design}
            name="design_dark_mode"
            help={__('Apple Mail and Outlook follow this. Gmail on phones re-colors emails its own way.', 'minpin')}
          />
        </div>
      </div>
    </>
  );
}
