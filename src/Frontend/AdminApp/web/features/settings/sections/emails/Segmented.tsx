// A few choices side by side, one of them on. Real radios: the arrow keys move
// between them.
import * as React from 'react';

export interface SegmentedOption<T extends string> {
  value: T;
  label: string;
  icon?: React.ReactNode;
}

export interface SegmentedProps<T extends string> {
  /** Unique on the page: the name of the radios. */
  name: string;
  options: SegmentedOption<T>[];
  value: T;
  onChange: (value: T) => void;
  label?: string;
  labelledBy?: string;
  id?: string;
  /** Draw only the icons; the words stay for screen readers. */
  iconsOnly?: boolean;
  /** Fill the row, every choice of the same width. */
  block?: boolean;
  disabled?: boolean;
}

export function Segmented<T extends string>({
  name, options, value, onChange, label, labelledBy, id, iconsOnly = false, block = false, disabled = false,
}: SegmentedProps<T>) {
  return (
    <div
      id={id}
      tabIndex={id ? -1 : undefined}
      className={block ? 'em-seg em-seg--block' : 'em-seg'}
      role="radiogroup"
      aria-label={label}
      aria-labelledby={labelledBy}
    >
      {options.map((option) => (
        <label key={option.value} className="em-seg__opt" title={iconsOnly ? option.label : undefined}>
          <input
            type="radio"
            name={name}
            value={option.value}
            checked={value === option.value}
            disabled={disabled}
            aria-label={iconsOnly ? option.label : undefined}
            onChange={() => onChange(option.value)}
          />
          <span>
            {option.icon}
            {iconsOnly ? null : option.label}
          </span>
        </label>
      ))}
    </div>
  );
}
