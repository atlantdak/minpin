// src/Frontend/AdminApp/web/components/ui/Icons.tsx
import React from 'react';

interface IconProps {
  size?: number;
  color?: string;
  className?: string;
  'aria-hidden'?: boolean;
}

function icon(path: React.ReactNode, viewBox = '0 0 24 24') {
  return function Icon({ size = 18, color = 'currentColor', className, 'aria-hidden': ariaHidden = true }: IconProps) {
    return (
      <svg
        width={size}
        height={size}
        viewBox={viewBox}
        fill="none"
        stroke={color}
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
        className={className}
        aria-hidden={ariaHidden}
      >
        {path}
      </svg>
    );
  };
}

// ── Navigation ───────────────────────────────────────────────
export const IconLayoutGrid = icon(<>
  <rect x="3" y="3" width="7" height="7" rx="1"/>
  <rect x="14" y="3" width="7" height="7" rx="1"/>
  <rect x="3" y="14" width="7" height="7" rx="1"/>
  <rect x="14" y="14" width="7" height="7" rx="1"/>
</>);

export const IconCalendar = icon(<>
  <rect x="3" y="4" width="18" height="18" rx="2"/>
  <path d="M16 2v4M8 2v4M3 10h18"/>
  <path d="M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/>
</>);

export const IconCalendarClock = icon(<>
  <path d="M21 7.5V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h3.5"/>
  <path d="M16 2v4M8 2v4M3 10h5"/>
  <circle cx="17.5" cy="17.5" r="4.5"/>
  <path d="M17.5 15.5v2l1.5 1"/>
</>);

export const IconCalendarSearch = icon(<>
  <path d="M8 3v3M16 3v3M4 9h16"/>
  <path d="M20 11.5V6a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h6"/>
  <circle cx="17" cy="17" r="3"/>
  <path d="m22 22-2.8-2.8"/>
</>);

export const IconCalendarPlus = icon(<>
  <path d="M8 3v3M16 3v3M4 9h16"/>
  <rect x="4" y="5" width="16" height="16" rx="1.5"/>
  <path d="M12 12v6M9 15h6"/>
</>);

export const IconServer = icon(<>
  <rect x="4" y="4" width="16" height="6.5" rx="1.5"/>
  <rect x="4" y="13.5" width="16" height="6.5" rx="1.5"/>
  <path d="M8 7.25h.01M8 16.75h.01M12 7.25h4M12 16.75h4"/>
</>);

export const IconTag = icon(<>
  <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
  <line x1="7" y1="7" x2="7.01" y2="7"/>
</>);

export const IconUsers = icon(<>
  <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
  <circle cx="9" cy="7" r="4"/>
  <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
</>);

export const IconMapPin = icon(<>
  <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
  <circle cx="12" cy="10" r="3"/>
</>);

export const IconUser = icon(<>
  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
  <circle cx="12" cy="7" r="4"/>
</>);

export const IconTicket = icon(<>
  <path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>
  <path d="M13 5v2M13 11v2M13 17v2"/>
</>);

export const IconClock = icon(<>
  <circle cx="12" cy="12" r="10"/>
  <polyline points="12 6 12 12 16 14"/>
</>);

export const IconChartBar = icon(<>
  <path d="M4 20h16"/>
  <path d="M7 16v-5M12 16V5M17 16V8"/>
</>);

// ── Actions ──────────────────────────────────────────────────
export const IconPlus = icon(<>
  <line x1="12" y1="5" x2="12" y2="19"/>
  <line x1="5" y1="12" x2="19" y2="12"/>
</>);

export const IconDownload = icon(<>
  <path d="M12 4v11"/>
  <polyline points="7 10 12 15 17 10"/>
  <path d="M5 20h14"/>
</>);

export const IconBraces = icon(<>
  <path d="M8 3H7a2 2 0 0 0-2 2v5a2 2 0 0 1-2 2 2 2 0 0 1 2 2v5c0 1.1.9 2 2 2h1"/>
  <path d="M16 21h1a2 2 0 0 0 2-2v-5c0-1.1.9-2 2-2a2 2 0 0 1-2-2V5a2 2 0 0 0-2-2h-1"/>
</>);

export const IconSend = icon(<>
  <path d="m22 2-7 20-4-9-9-4Z"/>
  <path d="M22 2 11 13"/>
</>);

export const IconStar = icon(<>
  <path d="m12 2.5 2.9 6 6.6.9-4.8 4.6 1.2 6.5-5.9-3.2-5.9 3.2 1.2-6.5L2.5 9.4l6.6-.9Z"/>
</>);

export const IconRotateCcw = icon(<>
  <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
  <path d="M3 3v5h5"/>
</>);

export const IconEdit2 = icon(<>
  <path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/>
</>);

/** A bookings-list view (the toolbar's Views menu). */
export const IconBookmark = icon(<>
  <path d="M7 4h10a1 1 0 0 1 1 1v15l-6-4-6 4V5a1 1 0 0 1 1-1z"/>
</>);

export const IconTrash2 = icon(<>
  <polyline points="3 6 5 6 21 6"/>
  <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
  <line x1="10" y1="11" x2="10" y2="17"/>
  <line x1="14" y1="11" x2="14" y2="17"/>
</>);

export const IconSearch = icon(<>
  <circle cx="11" cy="11" r="8"/>
  <line x1="21" y1="21" x2="16.65" y2="16.65"/>
</>);

export const IconX = icon(<>
  <line x1="18" y1="6" x2="6" y2="18"/>
  <line x1="6" y1="6" x2="18" y2="18"/>
</>);

export const IconFilter = icon(<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>);

export const IconChevronDown = icon(<polyline points="6 9 12 15 18 9"/>);

export const IconChevronRight = icon(<polyline points="9 18 15 12 9 6"/>);

export const IconMoreHorizontal = icon(<>
  <circle cx="12" cy="12" r="1"/>
  <circle cx="19" cy="12" r="1"/>
  <circle cx="5" cy="12" r="1"/>
</>);

export const IconLogOut = icon(<>
  <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
  <polyline points="16 17 21 12 16 7"/>
  <line x1="21" y1="12" x2="9" y2="12"/>
</>);

export const IconArrowLeft = icon(<>
  <line x1="19" y1="12" x2="5" y2="12"/>
  <polyline points="12 19 5 12 12 5"/>
</>);

// ── UI chrome ────────────────────────────────────────────────
export const IconBell = icon(<>
  <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
  <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
</>);

export const IconHelpCircle = icon(<>
  <circle cx="12" cy="12" r="10"/>
  <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
  <line x1="12" y1="17" x2="12.01" y2="17"/>
</>);

export const IconExternalLink = icon(<>
  <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
  <polyline points="15 3 21 3 21 9"/>
  <line x1="10" y1="14" x2="21" y2="3"/>
</>);

export const IconMaximize = icon(<>
  <path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3"/>
</>);

export const IconMinimize = icon(<>
  <path d="M8 3v3a2 2 0 0 1-2 2H3M16 3v3a2 2 0 0 0 2 2h3M8 21v-3a2 2 0 0 0-2-2H3M16 21v-3a2 2 0 0 1 2-2h3"/>
</>);

export const IconMenu = icon(<>
  <line x1="3" y1="12" x2="21" y2="12"/>
  <line x1="3" y1="6" x2="21" y2="6"/>
  <line x1="3" y1="18" x2="21" y2="18"/>
</>);

export const IconSettings = icon(<>
  <circle cx="12" cy="12" r="3"/>
  <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
</>);

export const IconZap = icon(<polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>);

// ── Status / feedback ────────────────────────────────────────
export const IconCheckCircle2 = icon(<>
  <circle cx="12" cy="12" r="10"/>
  <path d="M7 12.5l3.5 3.5 6.5-7"/>
</>);

export const IconCheck = icon(<polyline points="20 6 9 17 4 12"/>);

/** The bookings toolbar's Sort button (lucide "arrow-up-down"). */
export const IconArrowUpDown = icon(<>
  <path d="m21 16-4 4-4-4"/>
  <path d="M17 20V4"/>
  <path d="m3 8 4-4 4 4"/>
  <path d="M7 4v16"/>
</>);

export const IconAlertCircle = icon(<>
  <circle cx="12" cy="12" r="10"/>
  <line x1="12" y1="8" x2="12" y2="12"/>
  <line x1="12" y1="16" x2="12.01" y2="16"/>
</>);

export const IconAlertTriangle = icon(<>
  <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
  <line x1="12" y1="9" x2="12" y2="13"/>
  <line x1="12" y1="17" x2="12.01" y2="17"/>
</>);

export const IconInfo = icon(<>
  <circle cx="12" cy="12" r="10"/>
  <line x1="12" y1="16" x2="12" y2="12"/>
  <line x1="12" y1="8" x2="12.01" y2="8"/>
</>);

export const IconLoader2 = icon(<>
  <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
</>);

// ── Empty state module icons ──────────────────────────────────
export const IconPackageOpen = icon(<>
  <path d="M20.91 8.84 8.56 2.23a1.93 1.93 0 0 0-1.12 0L3.1 4.13a2.12 2.12 0 0 0-.05 3.69l12.22 6.93a2 2 0 0 0 1.94 0L21 12.51a2.12 2.12 0 0 0-.09-3.67Z"/>
  <path d="m3.09 8.84 12.35-6.61a1.93 1.93 0 0 1 1.12 0l4.26 2.26"/>
  <line x1="12" y1="22" x2="12" y2="11.5"/>
  <path d="M20 13.5v3.37a2.06 2.06 0 0 1-1.11 1.83l-6 3.08a1.93 1.93 0 0 1-1.78 0l-6-3.08A2.06 2.06 0 0 1 4 16.87V13.5"/>
</>);

export const IconCalendarX2 = icon(<>
  <path d="M8 2v4M16 2v4"/>
  <rect x="3" y="4" width="18" height="18" rx="2"/>
  <path d="M3 10h18"/>
  <path d="m14 14-4 4M10 14l4 4"/>
</>);

export const IconUserX = icon(<>
  <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/>
  <circle cx="9" cy="7" r="4"/>
  <line x1="17" y1="8" x2="23" y2="14"/>
  <line x1="23" y1="8" x2="17" y2="14"/>
</>);

export const IconMapPinOff = icon(<>
  <path d="M5.43 5.43A8 8 0 0 0 12 20s4-4 4-8a8 8 0 0 0-.47-2.75"/>
  <path d="M19.57 5.43A8 8 0 0 0 4.43 19.57"/>
  <circle cx="12" cy="12" r="2"/>
  <line x1="2" y1="2" x2="22" y2="22"/>
</>);

// ── Dashboard / layout ───────────────────────────────────────
export const IconGripVertical = icon(<>
  <circle cx="9"  cy="5"  r="1" fill="currentColor" stroke="none"/>
  <circle cx="9"  cy="12" r="1" fill="currentColor" stroke="none"/>
  <circle cx="9"  cy="19" r="1" fill="currentColor" stroke="none"/>
  <circle cx="15" cy="5"  r="1" fill="currentColor" stroke="none"/>
  <circle cx="15" cy="12" r="1" fill="currentColor" stroke="none"/>
  <circle cx="15" cy="19" r="1" fill="currentColor" stroke="none"/>
</>);

export const IconLayoutDashboard = icon(<>
  <rect x="3"  y="3"  width="7" height="9" rx="1"/>
  <rect x="14" y="3"  width="7" height="5" rx="1"/>
  <rect x="14" y="12" width="7" height="9" rx="1"/>
  <rect x="3"  y="16" width="7" height="5" rx="1"/>
</>);

export const IconCreditCard = icon(<>
  <rect x="2" y="5" width="20" height="14" rx="2"/>
  <line x1="2" y1="10" x2="22" y2="10"/>
</>);

export const IconActivity = icon(<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>);

export const IconTrendingUp = icon(<>
  <polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/>
  <polyline points="17 6 23 6 23 12"/>
</>);

export const IconEye = icon(<>
  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
  <circle cx="12" cy="12" r="3"/>
</>);

export const IconEyeOff = icon(<>
  <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
  <line x1="1" y1="1" x2="23" y2="23"/>
</>);

// ── Theme icons ──────────────────────────────────────────────
export const IconSun = icon(<>
  <circle cx="12" cy="12" r="4"/>
  <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>
</>);

export const IconMoon = icon(<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>);

// "Follow the system" — the half-filled disc, the conventional glyph for it.
export const IconContrast = icon(<>
  <circle cx="12" cy="12" r="9"/>
  <path d="M12 3a9 9 0 0 1 0 18z" fill="currentColor" stroke="none"/>
</>);

// ── Form icons ───────────────────────────────────────────────
export const IconMail = icon(<>
  <rect x="2" y="4" width="20" height="16" rx="2"/>
  <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
</>);

export const IconPhone = icon(<>
  <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.15 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.06 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.09 8.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 21 16z"/>
</>);

export const IconLink = icon(<>
  <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/>
  <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
</>);

export const IconGlobe = icon(<>
  <circle cx="12" cy="12" r="10"/>
  <line x1="2" y1="12" x2="22" y2="12"/>
  <path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>
</>);

// ── Settings sections ────────────────────────────────────────
export const IconCode = icon(<>
  <polyline points="16 18 22 12 16 6"/>
  <polyline points="8 6 2 12 8 18"/>
</>);

export const IconPuzzle = icon(
  <path d="M15.39 4.39a1 1 0 0 0 1.68-.474 2.5 2.5 0 1 1 3.014 3.015 1 1 0 0 0-.474 1.68l1.683 1.682a2.414 2.414 0 0 1 0 3.414L19.61 15.39a1 1 0 0 1-1.68-.474 2.5 2.5 0 1 0-3.014 3.015 1 1 0 0 1 .474 1.68l-1.683 1.682a2.414 2.414 0 0 1-3.414 0L8.61 19.61a1 1 0 0 0-1.68.474 2.5 2.5 0 1 1-3.014-3.015 1 1 0 0 0 .474-1.68l-1.683-1.682a2.414 2.414 0 0 1 0-3.414L4.39 8.61a1 1 0 0 1 1.68.474 2.5 2.5 0 1 0 3.014-3.015 1 1 0 0 1-.474-1.68l1.683-1.682a2.414 2.414 0 0 1 3.414 0z"/>,
);

export const IconClipboardList = icon(<>
  <rect x="8" y="2" width="8" height="4" rx="1" ry="1"/>
  <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
  <path d="M12 11h4"/>
  <path d="M12 16h4"/>
  <path d="M8 11h.01"/>
  <path d="M8 16h.01"/>
</>);

export const IconMessage = icon(<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />);

export const IconVideo = icon(<><path d="m16 13 5.2 3.5a.5.5 0 0 0 .8-.4V7.9a.5.5 0 0 0-.8-.4L16 10.5" /><rect x="2" y="6" width="14" height="12" rx="2" /></>);

export const IconReceipt = icon(<><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z" /><path d="M8 8h8M8 12h8M8 16h5" /></>);
