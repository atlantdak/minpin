import React from 'react';

export type ButtonVariant = 'primary' | 'outline' | 'ghost' | 'danger' | 'danger-outline';
// 'control': the shared control height (--ctl-md: 40 fine / 44 coarse pointer)
// of search inputs, chips and toolbar buttons — used by the page header.
export type ButtonSize = 'sm' | 'md' | 'lg' | 'control';

export interface ButtonProps
  extends Omit<React.ButtonHTMLAttributes<HTMLButtonElement>, 'type'> {
  variant?: ButtonVariant;
  size?: ButtonSize;
  iconOnly?: boolean;
  loading?: boolean;
  disabled?: boolean;
  type?: 'button' | 'submit' | 'reset';
  className?: string;
  children?: React.ReactNode;
}

function cn(...parts: Array<string | false | null | undefined>): string {
  return parts.filter(Boolean).join(' ');
}

// The look of the buttons of WordPress 7: corners of 2px, 13px medium text, an outline in the accent color.
// `bk-button` carries the grey look of a button that is off (admin-spa.css); a loading one keeps its colour.
const BASE =
  'bk-button inline-flex items-center justify-center gap-2 rounded-control font-medium text-body transition-colors disabled:cursor-not-allowed focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-mark';

// Заливка (-fill), а не метка (-mark): метка в тёмной теме намеренно светлее,
// и белый текст на ней даёт 2.8–3.8:1. Заливки посчитаны на 4.85:1 к белому и
// одинаковы в обеих темах — белому всё равно, какая вокруг страница.
const VARIANTS: Record<ButtonVariant, string> = {
  primary: 'bg-brand-fill text-white hover:bg-brand-fill-hover',
  outline: 'ring-1 ring-inset ring-brand-mark bg-transparent text-brand-ink hover:bg-brand-mark/4',
  ghost: 'text-brand-ink hover:bg-brand-mark/4',
  danger: 'bg-error-fill text-white hover:bg-error-fill-hover',
  'danger-outline': 'ring-1 ring-inset ring-error-mark bg-transparent text-error-ink hover:bg-error-tint',
};

// One height for every button: 40px, 44px under a finger (--ctl-md); `lg` is a step higher.
// box: height applied only when NOT iconOnly; pad: horizontal padding; iconBox: the square.
const SIZES: Record<ButtonSize, { box: string; pad: string; iconBox: string }> = {
  sm: { box: 'h-(--ctl-md)', pad: 'px-4', iconBox: 'w-(--ctl-md) h-(--ctl-md)' },
  md: { box: 'h-(--ctl-md)', pad: 'px-4', iconBox: 'w-(--ctl-md) h-(--ctl-md)' },
  lg: { box: 'h-(--ctl-lg)', pad: 'px-5', iconBox: 'w-(--ctl-lg) h-(--ctl-lg)' },
  control: { box: 'h-(--ctl-md)', pad: 'px-4', iconBox: 'w-(--ctl-md) h-(--ctl-md)' },
};

function Spinner() {
  return (
    <svg
      className="animate-spin h-4 w-4"
      viewBox="0 0 24 24"
      fill="none"
      aria-hidden="true"
    >
      <circle
        cx="12"
        cy="12"
        r="10"
        stroke="currentColor"
        strokeOpacity="0.25"
        strokeWidth="4"
      />
      <path
        d="M4 12a8 8 0 018-8"
        stroke="currentColor"
        strokeWidth="4"
        strokeLinecap="round"
      />
    </svg>
  );
}

export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(
  function Button(
    {
      variant = 'primary',
      size = 'md',
      iconOnly = false,
      loading = false,
      disabled = false,
      type = 'button',
      className,
      children,
      ...rest
    },
    ref,
  ) {
    const sizeSpec = SIZES[size];
    const isDisabled = disabled || loading;
    return (
      <button
        ref={ref}
        type={type}
        disabled={isDisabled}
        aria-disabled={isDisabled || undefined}
        aria-busy={loading || undefined}
        className={cn(
          BASE,
          VARIANTS[variant],
          (variant === 'ghost' || iconOnly) && 'bk-button--bare',
          iconOnly ? sizeSpec.iconBox : cn(sizeSpec.box, sizeSpec.pad),
          className,
        )}
        {...rest}
      >
        {loading ? <Spinner /> : null}
        {iconOnly && loading ? null : children}
      </button>
    );
  },
);

Button.displayName = 'Button';
