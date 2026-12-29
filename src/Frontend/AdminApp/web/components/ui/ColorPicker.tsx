// src/Frontend/AdminApp/web/components/ui/ColorPicker.tsx
import React, { useId } from 'react';
import { __, sprintf } from '@wordpress/i18n';

const PRESETS = [
  '#3858e9', '#1788FB', '#06b6d4', '#22c55e',
  '#84cc16', '#f59e0b', '#f97316', '#ef4444',
  '#ec4899', '#a855f7', '#6366f1', '#14b8a6',
];

interface Props {
  value: string;
  onChange: (hex: string) => void;
}

export function ColorPicker({ value, onChange }: Props) {
  const customId = useId();
  const normalized = value.toLowerCase();

  return (
    <div className="color-picker">
      <div className="color-picker__swatches">
        {PRESETS.map((hex) => {
          const isSelected = normalized === hex.toLowerCase();
          return (
            <button
              key={hex}
              type="button"
              className={`color-picker__swatch${isSelected ? ' color-picker__swatch--selected' : ''}`}
              style={{ backgroundColor: hex }}
              onClick={() => onChange(hex)}
              title={hex}
              aria-label={sprintf(/* translators: %s: color code. */ __('Color %s', 'minpin'), hex)}
              aria-pressed={isSelected}
            >
              {isSelected && (
                <svg width="10" height="10" viewBox="0 0 10 10" fill="none" aria-hidden="true">
                  <path d="M1.5 5L4 7.5L8.5 2.5" stroke="white" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"/>
                </svg>
              )}
            </button>
          );
        })}

        {/* Custom color swatch */}
        <label
          className={`color-picker__swatch color-picker__custom${
            !PRESETS.map(h => h.toLowerCase()).includes(normalized)
              ? ' color-picker__swatch--selected'
              : ''
          }`}
          htmlFor={customId}
          title={__('Custom color', 'minpin')}
          aria-label={__('Pick a custom color', 'minpin')}
        >
          <span
            className="color-picker__custom-dot"
            style={{ backgroundColor: PRESETS.map(h => h.toLowerCase()).includes(normalized) ? '#dcdcde' : value }}
          />
          <input
            id={customId}
            type="color"
            value={value}
            onChange={(e) => onChange(e.target.value)}
            className="color-picker__native"
            aria-label={__('Custom color', 'minpin')}
          />
        </label>
      </div>

      <div className="color-picker__preview">
        <span className="color-picker__preview-dot" style={{ backgroundColor: value }} />
        <span className="color-picker__preview-hex">{value.toUpperCase()}</span>
      </div>
    </div>
  );
}
