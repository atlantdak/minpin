// Sparkline.tsx — the shape of the last seven days beside a number. Decorative: the words under the
// number and the chart below carry the same facts, so it is hidden from screen readers.
import React from 'react';

const WIDTH = 72;
const HEIGHT = 24;

export function Sparkline({ values }: { values: number[] }) {
  const top = Math.max(...values);
  const low = Math.min(...values);
  // A flat week has no shape to show.
  if (values.length < 2 || top === low) return null;
  const points = values
    .map((v, i) => `${((i / (values.length - 1)) * WIDTH).toFixed(1)},${(HEIGHT - 3 - ((v - low) / (top - low)) * (HEIGHT - 6)).toFixed(1)}`)
    .join(' ');
  return (
    <svg className="ov-spark" width={WIDTH} height={HEIGHT} viewBox={`0 0 ${WIDTH} ${HEIGHT}`} aria-hidden="true" focusable="false">
      <polyline points={points} fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
