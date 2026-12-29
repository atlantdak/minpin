import React from 'react';

export type BadgeTone = 'success' | 'warning' | 'error' | 'info' | 'brand' | 'violet' | 'neutral';
export type BadgeSize = 'sm' | 'md';
export type BadgeVariant = 'light' | 'solid';

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement> {
  tone?: BadgeTone;
  size?: BadgeSize;
  variant?: BadgeVariant;
  withDot?: boolean;
}

function cn(...parts: Array<string | false | null | undefined>): string {
  return parts.filter(Boolean).join(' ');
}

// Единый контракт бейджа: высота 24px,
// поля 0 9px, --t-meta/500 (было 600 — три реализации бейджа расходились по
// весу и полям на разных экранах; сведено к одному значению для всех).
const BASE = 'inline-flex items-center gap-1.5 rounded-full font-medium text-meta';

const SIZES: Record<BadgeSize, string> = {
  // Одна высота на оба размера: контракт не описывает вариацию по size,
  // а sm/md остаются в API ради обратной совместимости вызовов.
  sm: 'h-6 px-[9px]',
  md: 'h-6 px-[9px]',
};

// Мягкий вариант: пара tint + ink. Прежняя пара шкалы (-50 фон + -600 текст)
// не брала 4.5:1 ДАЖЕ в светлой теме — замерено 3.34–4.44 по пяти тонам, —
// а в тёмной оставалась светлым пятном, потому что шкала темы не знает.
const LIGHT_TONES: Record<BadgeTone, string> = {
  success: 'bg-success-tint text-success-ink',
  warning: 'bg-warning-tint text-warning-ink',
  error:   'bg-error-tint text-error-ink',
  info:    'bg-info-tint text-info-ink',
  brand:   'bg-brand-tint text-brand-ink',
  violet:  'bg-violet-tint text-violet-ink',
  neutral: 'bg-surface-sunken text-ink-subtle',
};

// Сплошной вариант: заливка (-fill) под белым текстом, 4.85:1 в обеих темах.
// Нейтральный тон заливки не имеет, поэтому берётся инверсия плоскости:
// ink/surface меняются местами вместе с темой сами.
const SOLID_TONES: Record<BadgeTone, string> = {
  success: 'bg-success-fill text-white',
  warning: 'bg-warning-fill text-white',
  error:   'bg-error-fill text-white',
  info:    'bg-info-fill text-white',
  brand:   'bg-brand-fill text-white',
  // Своей заливки у категории нет: инверсия, как у нейтрального.
  violet:  'bg-violet-ink text-surface',
  neutral: 'bg-ink text-surface',
};

const DOT_BG: Record<BadgeTone, string> = {
  success: 'bg-success-mark',
  warning: 'bg-warning-mark',
  error:   'bg-error-mark',
  info:    'bg-info-mark',
  brand:   'bg-brand-mark',
  violet:  'bg-violet-mark',
  neutral: 'bg-ink-muted',
};

export const Badge = React.forwardRef<HTMLSpanElement, BadgeProps>(
  function Badge(
    { tone = 'neutral', size = 'sm', variant = 'light', withDot = false, className, children, ...rest },
    ref,
  ) {
    const toneClass = variant === 'solid' ? SOLID_TONES[tone] : LIGHT_TONES[tone];
    return (
      <span
        ref={ref}
        className={cn(BASE, SIZES[size], toneClass, className)}
        {...rest}
      >
        {withDot ? (
          <span
            className={cn('h-1.5 w-1.5 rounded-full', DOT_BG[tone])}
            aria-hidden="true"
          />
        ) : null}
        {children}
      </span>
    );
  },
);

Badge.displayName = 'Badge';
