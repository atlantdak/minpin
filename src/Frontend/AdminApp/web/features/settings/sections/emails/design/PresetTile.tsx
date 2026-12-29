// A ready style: a small picture in its own colors, its name and who it suits.
// The colors are those of the emails, so they are the only ones set inline.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { IconCheck } from '@web/components/ui/Icons';
import type { EmailPreset } from './designKeys';

const SIDES: Record<string, React.CSSProperties> = {
  left: { marginLeft: 0, marginRight: 'auto' },
  center: { marginLeft: 'auto', marginRight: 'auto' },
  right: { marginLeft: 'auto', marginRight: 0 },
};

export interface PresetTileProps {
  preset: EmailPreset;
  chosen: boolean;
  /** The chosen style no longer looks as it came. */
  edited: boolean;
  onChoose: () => void;
}

export function PresetTile({ preset, chosen, edited, onChoose }: PresetTileProps) {
  const look = Object.fromEntries(Object.entries(preset.values).map(([key, value]) => [key, String(value)]));
  const accent = look.email_base_color;
  const card = look.email_body_bg_color;
  const radius = Math.min(Number(look.design_card_radius), 8);
  const isBand = look.design_heading_style === 'band';
  const isLine = look.design_heading_style === 'line';
  const words = isBand ? card : isLine ? accent : look.email_text_color;
  return (
    <button type="button" className={chosen ? 'eb-preset is-on' : 'eb-preset'} aria-pressed={chosen} onClick={onChoose}>
      <span className="eb-preset__pic" style={{ background: look.email_bg_color }} aria-hidden="true">
        <span className="eb-preset__card" style={{ background: card, borderRadius: `${radius}px ${radius}px 0 0` }}>
          <span
            className="eb-preset__hd"
            style={{ background: isBand ? accent : undefined, borderTop: isLine ? `3px solid ${accent}` : undefined }}
          >
            <span style={{ background: words, ...SIDES[look.design_heading_align] }} />
          </span>
          <span className="eb-preset__ln" style={{ width: '70%', background: look.email_text_color }} />
          <span className="eb-preset__ln" style={{ width: '52%', background: look.email_text_color }} />
          <span className="eb-preset__bd">
            <span
              className="eb-preset__btn"
              style={{
                ...SIDES[look.design_button_align],
                width: look.design_button_width === 'full' ? '100%' : undefined,
                borderRadius: `${Math.min(Number(look.design_button_radius), 6)}px`,
                background: look.design_button_style === 'filled' ? look.design_button_color : undefined,
                border: look.design_button_style === 'outline' ? `1.5px solid ${look.design_button_color}` : undefined,
              }}
            />
          </span>
        </span>
      </span>
      <span className="eb-preset__name">
        <span>
          {preset.label}
          {chosen && edited ? <small> · {__('changed', 'minpin')}</small> : null}
        </span>
        {chosen ? <IconCheck size={16} /> : null}
      </span>
      <span className="eb-preset__for">{preset.description}</span>
    </button>
  );
}
