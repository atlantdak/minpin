// src/Frontend/AdminApp/web/components/layout/PhoneTitle.tsx
import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { IconArrowLeft } from '@web/components/ui/Icons';

export interface PhoneTitleProps {
  title: string;
  meta?: React.ReactNode;
  /** The way back: the parent's name and the link that leads there. */
  back?: {
    label: string;
    link: (props: { className: string; children: React.ReactNode }) => React.ReactElement;
  };
}

/**
 * The page's name in the phone's top bar. With a way back, the arrow and the
 * name are one link: a finger aims at the words as often as at the arrow.
 */
export function PhoneTitle({ title, meta, back }: PhoneTitleProps) {
  const names = (
    <div className="page-hd__names">
      <h1 className="page-hd__title page-hd__title--bar">{title}</h1>
      {meta}
    </div>
  );
  if (!back) return names;
  return back.link({
    className: 'page-hd__back',
    children: (
      <>
        <IconArrowLeft size={20} />
        <span className="sr-only">{sprintf(/* translators: %s: name of the parent page, e.g. "Bookings". */ __('Back to %s', 'minpin'), back.label)}</span>
        {names}
      </>
    ),
  });
}
