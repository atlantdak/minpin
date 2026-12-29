// An address of the site to enter at another service.
import * as React from 'react';
import { __ } from '@wordpress/i18n';
import { Button } from '@web/components/ui/Button';
import { copyFrom } from './lib/copyText';

export function CopyAddress({ id, label, copyLabel, value }: { id: string; label: string; copyLabel: string; value: string }) {
  const input = React.useRef<HTMLInputElement>(null);
  const [result, setResult] = React.useState('');

  const copy = async () => {
    if (!input.current) return;
    setResult((await copyFrom(input.current)) ? __('Copied', 'minpin') : __('Couldn’t copy. Select the address and copy it yourself.', 'minpin'));
  };

  return (
    <>
      <label className="field__label set-field__label" htmlFor={id}>
        {label}
      </label>
      <div className="set-secret">
        <input
          ref={input}
          id={id}
          type="text"
          readOnly
          className="bk-input mono"
          value={value}
          onFocus={(e) => (e.target as HTMLInputElement).select()}
        />
        <Button variant="outline" size="sm" aria-label={copyLabel} onClick={() => void copy()}>
          {__('Copy', 'minpin')}
        </Button>
        <span className="set-secret__state" role="status">
          {result}
        </span>
      </div>
    </>
  );
}
