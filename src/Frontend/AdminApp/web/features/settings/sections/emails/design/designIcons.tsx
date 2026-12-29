// Icons of the email design, drawn like components/ui/Icons (24px grid, 2px lines).
import * as React from 'react';

export interface DesignIconProps {
  size?: number;
}

function icon(path: React.ReactNode) {
  return function DesignIcon({ size = 16 }: DesignIconProps) {
    return (
      <svg
        width={size}
        height={size}
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden="true"
      >
        {path}
      </svg>
    );
  };
}

export const IconMonitor = icon(
  <>
    <rect x="2" y="3" width="20" height="14" rx="2" />
    <line x1="8" y1="21" x2="16" y2="21" />
    <line x1="12" y1="17" x2="12" y2="21" />
  </>,
);
export const IconSmartphone = icon(
  <>
    <rect x="5" y="2" width="14" height="20" rx="2" />
    <line x1="12" y1="18" x2="12.01" y2="18" />
  </>,
);
export const IconImage = icon(
  <>
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <circle cx="9" cy="9" r="2" />
    <path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21" />
  </>,
);
export const IconHeading = icon(
  <>
    <path d="M6 12h12M6 20V4M18 20V4" />
  </>,
);
export const IconText = icon(
  <>
    <path d="M17 6.1H3M21 12.1H3M15.1 18H3" />
  </>,
);
export const IconTable = icon(
  <>
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <path d="M3 9h18M3 15h18M9 3v18" />
  </>,
);
export const IconButtonShape = icon(
  <>
    <rect x="3" y="7" width="18" height="10" rx="5" />
    <path d="M8 12h8" />
  </>,
);
export const IconDivider = icon(
  <>
    <line x1="4" y1="12" x2="20" y2="12" />
    <path d="M4 7h.01M20 7h.01M4 17h.01M20 17h.01" />
  </>,
);
export const IconFooter = icon(
  <>
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <path d="M3 15h18" />
    <path d="M8 18.5h8" />
  </>,
);
export const IconLayout = icon(
  <>
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <path d="M3 9h18M9 21V9" />
  </>,
);
export const IconPalette = icon(
  <>
    <circle cx="13.5" cy="6.5" r=".5" fill="currentColor" />
    <circle cx="17.5" cy="10.5" r=".5" fill="currentColor" />
    <circle cx="8.5" cy="7.5" r=".5" fill="currentColor" />
    <circle cx="6.5" cy="12.5" r=".5" fill="currentColor" />
    <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z" />
  </>,
);
export const IconLock = icon(
  <>
    <rect x="4" y="11" width="16" height="10" rx="2" />
    <path d="M8 11V7a4 4 0 0 1 8 0v4" />
  </>,
);
export const IconAlignLeft = icon(
  <>
    <line x1="21" y1="6" x2="3" y2="6" />
    <line x1="15" y1="12" x2="3" y2="12" />
    <line x1="17" y1="18" x2="3" y2="18" />
  </>,
);
export const IconAlignCenter = icon(
  <>
    <line x1="21" y1="6" x2="3" y2="6" />
    <line x1="17" y1="12" x2="7" y2="12" />
    <line x1="19" y1="18" x2="5" y2="18" />
  </>,
);
export const IconAlignRight = icon(
  <>
    <line x1="21" y1="6" x2="3" y2="6" />
    <line x1="21" y1="12" x2="9" y2="12" />
    <line x1="21" y1="18" x2="7" y2="18" />
  </>,
);
export const IconChevronUp = icon(<path d="m18 15-6-6-6 6" />);
export const IconChevronLeft = icon(<path d="m15 18-6-6 6-6" />);
